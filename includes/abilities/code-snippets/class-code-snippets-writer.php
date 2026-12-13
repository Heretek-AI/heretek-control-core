<?php
/**
 * Code Snippets writer (rebuilt 3.23.0 fork).
 *
 * Drafts only: nothing here sets active = 1 or calls
 * save_snippet(). Every write runs preflight, takes lease
 * code-snippets-snippet-{id}, then one History transaction with
 * the row FOR UPDATE, every refusal rechecked inside the locks,
 * direct SQL, a raw read-back, and History. Code Snippets' action
 * fires once through after_commit(). File mode refuses every
 * write and undo. Deactivate is the one native call and is
 * recorded irreversible.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-code-snippets-api.php';
require_once __DIR__ . '/class-code-snippets-boundary.php';

class EMCP_Tools_Code_Snippets_Writer {

	private const STR_FILE_MODE_REFUSED = 'file_mode_refused';
    private const STR_SNIPPET_READBACK_FAILED = 'snippet_readback_failed';
    private const STR_CODE_SNIPPETS = 'code-snippets';
    private const STR_SNIPPET_ID_REQUIRED = 'snippet_id_required';
    private const STR_PASS_THE_SNIPPET_ID = 'Pass the snippet id.';
    private const STR_SNIPPET_ACTIVE_REFUSED = 'snippet_active_refused';
    private const STR_SNIPPET_LOCKED = 'snippet_locked';
    private const STR_THIS_SNIPPET_IS_LOCKED_IN_CODE_S = 'This snippet is locked in Code Snippets.';
    private const STR_CODE_SNIPPETS_BUSY = 'code_snippets_busy';
    private const STR_ROLLBACK_FAILED = 'rollback_failed';
    const TYPE = 'code-snippets-snippet';

	/** Lease name for a snippet id (0 for creates). */
	public static function lease_name( int $id ): string {
		return 'code-snippets-snippet-' . $id;
	}

	private static function owner(): string {
		return 'emcp-' . getmypid() . '-' . wp_generate_password( 8, false );
	}

	/** Preflight shared by every write. */
	private static function preflight() {
		if ( ! EMCP_Tools_Code_Snippets_Api::active() ) {
			return new WP_Error( 'plugin_inactive', __( 'Code Snippets is not active.', 'emcp-tools' ) );
		}
		if ( ! EMCP_Tools_Code_Snippets_Api::supported() ) {
			return new WP_Error(
				'unsupported_version',
				sprintf(
					/* translators: %s: required version */
					__( 'This integration needs Code Snippets %s or a later 4.x release.', 'emcp-tools' ),
					EMCP_Tools_Code_Snippets_Api::TESTED_VERSION
				)
			);
		}
		if ( EMCP_Tools_Code_Snippets_Api::file_mode() ) {
			return new WP_Error(
				self::STR_FILE_MODE_REFUSED,
				__( 'Code Snippets is running snippets from files. Writes are refused in file mode; switch back to database mode first.', 'emcp-tools' )
			);
		}
		return true;
	}

	/**
	 * Run one write operation.
	 *
	 * @param string $op   Operation name.
	 * @param array  $args Arguments (id for existing, fields for create/update).
	 * @return array|WP_Error
	 */
	public static function run( string $op, array $args ) {
		$pre = self::preflight();
		if ( is_wp_error( $pre ) ) {
			return $pre;
		}

		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;

		switch ( $op ) {
			case 'create-snippet':
				return self::create( $args );
			case 'update-snippet':
				return self::update( $id, $args );
			case 'deactivate-snippet':
				return self::deactivate( $id );
			case 'trash-snippet':
				return self::set_trashed( $id, true );
			case 'untrash-snippet':
				return self::set_trashed( $id, false );
			case 'delete-snippet':
				if ( true !== ( $args['confirm'] ?? null ) ) {
					return new WP_Error(
						'confirm_required',
						__( 'Permanent delete needs confirm:true. Without it, trash the snippet instead (undoable).', 'emcp-tools' )
					);
				}
				return self::delete( $id );
			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown code-snippets-write operation "%s".', 'emcp-tools' ),
						$op
					)
				);
		}
	}

	/** Validate create/update fields against the stored shape. */
	private static function validate_fields( array $args, ?array $existing ) {
		$out = array();

		if ( isset( $args['name'] ) ) {
			if ( ! is_string( $args['name'] ) || '' === trim( $args['name'] ) ) {
				return new WP_Error( 'snippet_name_invalid', __( 'name must be a non-empty string.', 'emcp-tools' ) );
			}
			$out['name'] = $args['name'];
		} elseif ( null === $existing ) {
			return new WP_Error( 'snippet_name_required', __( 'Pass a name.', 'emcp-tools' ) );
		}

		if ( isset( $args['code'] ) ) {
			if ( ! is_string( $args['code'] ) ) {
				return new WP_Error( 'snippet_code_invalid', __( 'code must be a string.', 'emcp-tools' ) );
			}
			if ( EMCP_Tools_Code_Snippets_Api::code_would_change( $args['code'] ) ) {
				return new WP_Error(
					'code_would_change',
					__( 'Code Snippets would change this code when storing it (opener, closer, fences or wrappers). Send the bare code exactly as it should be stored.', 'emcp-tools' )
				);
			}
			$out['code'] = $args['code'];
		} elseif ( null === $existing ) {
			$out['code'] = '';
		}

		if ( isset( $args['scope'] ) ) {
			$scope = (string) $args['scope'];
			if ( ! in_array( $scope, array( 'global', 'front-end', 'admin', 'login' ), true ) ) {
				return new WP_Error(
					'snippet_scope_invalid',
					sprintf(
						/* translators: %s: scope */
						__( 'Unknown scope "%s". Allowed: global, front-end, admin, login.', 'emcp-tools' ),
						$scope
					)
				);
			}
			$out['scope'] = $scope;
		}

		if ( isset( $args['priority'] ) ) {
			// Priority is uint: Op_Args int refuses 0, so 0 stays valid here.
			if ( ! is_numeric( $args['priority'] ) || (int) $args['priority'] < 0 ) {
				return new WP_Error( 'snippet_priority_invalid', __( 'priority must be a non-negative integer.', 'emcp-tools' ) );
			}
			$out['priority'] = (int) $args['priority'];
		}

		if ( isset( $args['tags'] ) ) {
			$out['tags'] = is_array( $args['tags'] ) ? implode( ', ', array_map( 'strval', $args['tags'] ) ) : (string) $args['tags'];
		}

		return $out;
	}

	/** Create an inactive draft snippet. */
	private static function create( array $args ) {
		$fields = self::validate_fields( $args, null );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$table = EMCP_Tools_Code_Snippets_Api::table();
		$data  = array_merge(
			array(
				'name'     => '',
				'code'     => '',
				'scope'    => 'global',
				'tags'     => '',
				'active'   => 0,
				'priority' => 10,
				'modified' => current_time( 'mysql' ),
			),
			$fields
		);
		$data['active'] = 0; // Drafts only, always.

		$result = EMCP_Tools_Change_Log::transaction(
			static function () use ( $table, $data ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok = $wpdb->insert( $table, $data );
				if ( false === $ok ) {
					return new WP_Error( 'snippet_insert_failed', __( 'Code Snippets did not save the snippet.', 'emcp-tools' ) );
				}
				$id = (int) $wpdb->insert_id;
				$row = EMCP_Tools_Code_Snippets_Api::lock_row( $id );
				if ( null === $row ) {
					return new WP_Error( self::STR_SNIPPET_READBACK_FAILED, __( 'The snippet could not be read back after saving.', 'emcp-tools' ) );
				}
				if ( ! empty( $row['active'] ) ) {
					return new WP_Error( 'snippet_activated_refused', __( 'A new snippet must never start active.', 'emcp-tools' ) );
				}
					$history_id = EMCP_Tools_Change_Log::record( array(
						'domain'   => self::STR_CODE_SNIPPETS,
						'action'   => 'create-snippet',
						'target'   => '#' . $id,
						'summary'  => sprintf(
							/* translators: %s: snippet name */
							__( 'Created Code Snippets snippet "%s" (inactive)', 'emcp-tools' ),
							$data['name']
						),
						'rollback' => array(
							'type'   => self::TYPE,
							'mode'   => 'created',
							'id'     => $id,
							'before' => null,
							'after'  => $row,
						),
					) );
					if ( '' === $history_id && ! EMCP_Tools_Change_Log::$suppress ) {
						return new WP_Error( 'history_record_failed', __( 'Could not record snippet creation in History.', 'emcp-tools' ) );
					}
					return array(
						'snippet'    => EMCP_Tools_Code_Snippets_Api::present( $row ),
						'history_id' => $history_id,
					);
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::after_commit_action( $result );
		return $result;
	}

	/** Update an existing snippet's editable fields (inactive drafts only). */
	private static function update( int $id, array $args ) {
		if ( $id <= 0 ) {
			return new WP_Error( self::STR_SNIPPET_ID_REQUIRED, __( self::STR_PASS_THE_SNIPPET_ID, 'emcp-tools' ) );
		}
		return self::mutate( $id, 'edited', static function ( array $row ) use ( $args ) {
			if ( 1 === (int) ( $row['active'] ?? 0 ) ) {
				return new WP_Error( self::STR_SNIPPET_ACTIVE_REFUSED, __( 'Deactivate the snippet before editing it.', 'emcp-tools' ) );
			}
			$fields = self::validate_fields( $args, $row );
			if ( is_wp_error( $fields ) ) {
				return $fields;
			}
			unset( $fields['active'] );
			return $fields;
		} );
	}

	/** Trash (active = -1) or untrash (active = 0) via native active column. */
	private static function set_trashed( int $id, bool $trash ) {
		if ( $id <= 0 ) {
			return new WP_Error( self::STR_SNIPPET_ID_REQUIRED, __( self::STR_PASS_THE_SNIPPET_ID, 'emcp-tools' ) );
		}
		$mode = $trash ? 'trashed' : 'untrashed';
		return self::mutate( $id, $mode, static function ( array $row ) use ( $trash ) {
			$active = (int) ( $row['active'] ?? 0 );
			if ( $trash && 1 === $active ) {
				return new WP_Error( self::STR_SNIPPET_ACTIVE_REFUSED, __( 'Deactivate the snippet before trashing it.', 'emcp-tools' ) );
			}
			if ( $trash && -1 === $active ) {
				return new WP_Error( 'snippet_already_trashed', __( 'The snippet is already in trash.', 'emcp-tools' ) );
			}
			if ( ! $trash && -1 !== $active ) {
				return new WP_Error( 'snippet_not_trashed', __( 'The snippet is not in trash.', 'emcp-tools' ) );
			}
			return array( 'active' => $trash ? -1 : 0 );
		} );
	}

	/** Permanent delete (direct SQL, inactive/trashed only). */
	private static function delete( int $id ) {
		if ( $id <= 0 ) {
			return new WP_Error( self::STR_SNIPPET_ID_REQUIRED, __( self::STR_PASS_THE_SNIPPET_ID, 'emcp-tools' ) );
		}
		return self::mutate( $id, 'deleted', static function ( array $row ) {
			if ( 1 === (int) ( $row['active'] ?? 0 ) ) {
				return new WP_Error( self::STR_SNIPPET_ACTIVE_REFUSED, __( 'Deactivate the snippet before deleting it.', 'emcp-tools' ) );
			}
			return array( '__delete' => true );
		} );
	}

	/**
	 * Deactivate is the one native call. Recorded irreversible:
	 * reactivation is an administrator's act in Code Snippets.
	 */
	private static function deactivate( int $id ) {
		if ( $id <= 0 ) {
			return new WP_Error( self::STR_SNIPPET_ID_REQUIRED, __( self::STR_PASS_THE_SNIPPET_ID, 'emcp-tools' ) );
		}
		if ( EMCP_Tools_Code_Snippets_Api::is_locked( $id ) ) {
			return new WP_Error( self::STR_SNIPPET_LOCKED, __( self::STR_THIS_SNIPPET_IS_LOCKED_IN_CODE_S, 'emcp-tools' ) );
		}
		$lease = new EMCP_Tools_Lease();
		$owner = self::owner();
		$name  = self::lease_name( $id );
		if ( ! $lease->acquire( $name, $owner, 120 ) ) {
			return new WP_Error(
				self::STR_CODE_SNIPPETS_BUSY,
				__( 'Another process is changing this snippet. Try again in a moment.', 'emcp-tools' ),
				array( 'status' => 409 )
			);
		}
		try {
			$row = EMCP_Tools_Code_Snippets_Api::get_row( $id );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			if ( null === $row ) {
				return new WP_Error( 'snippet_not_found', __( 'No such snippet.', 'emcp-tools' ) );
			}
			if ( ! function_exists( '\Code_Snippets\deactivate_snippet' ) ) {
				return new WP_Error( 'code_snippets_unavailable', __( 'Code Snippets native deactivation helper is unavailable.', 'emcp-tools' ) );
			}
			$network = function_exists( 'is_multisite' ) && is_multisite() && EMCP_Tools_Code_Snippets_Api::table() === ( $GLOBALS['wpdb']->base_prefix ?? '' ) . 'ms_snippets';
			$res     = \Code_Snippets\deactivate_snippet( $id, $network );
			if ( is_wp_error( $res ) || false === $res ) {
				return is_wp_error( $res ) ? $res : new WP_Error( 'snippet_deactivate_failed', __( 'Code Snippets refused to deactivate the snippet.', 'emcp-tools' ) );
			}
			EMCP_Tools_Code_Snippets_Api::clean_cache();
			$after = EMCP_Tools_Code_Snippets_Api::get_row( $id );
			if ( is_wp_error( $after ) || null === $after || 0 !== (int) ( $after['active'] ?? -1 ) ) {
				return new WP_Error( 'snippet_deactivate_failed', __( 'The snippet remained active after deactivation.', 'emcp-tools' ) );
			}

			if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
				EMCP_Tools_Change_Log::record( array(
					'domain'   => self::STR_CODE_SNIPPETS,
					'action'   => 'deactivate-snippet',
					'target'   => '#' . $id,
					'summary'  => sprintf(
						/* translators: %d: snippet id */
						__( 'Deactivated Code Snippets snippet #%d (activate it in Code Snippets to undo)', 'emcp-tools' ),
						$id
					),
					'rollback' => array( 'type' => 'irreversible', 'reason' => 'deactivate' ),
				) );
			}

			return array(
				'snippet' => EMCP_Tools_Code_Snippets_Api::present( $after ),
				'active'  => false,
			);
		} finally {
			$lease->release( $name, $owner );
		}
	}

	/**
	 * Shared locked mutation: lease, transaction, lock row, build
	 * fields from the locked row, write, read back, record History.
	 *
	 * @param int      $id     Snippet id.
	 * @param string   $mode   History mode.
	 * @param callable $build  fn(array $locked_row): array|WP_Error fields (or __delete).
	 * @return array|WP_Error
	 */
	private static function mutate( int $id, string $mode, callable $build ) {
		$lease = new EMCP_Tools_Lease();
		$owner = self::owner();
		$name  = self::lease_name( $id );

		if ( ! $lease->acquire( $name, $owner, 120 ) ) {
			return new WP_Error(
				self::STR_CODE_SNIPPETS_BUSY,
				__( 'Another process is changing this snippet. Try again in a moment.', 'emcp-tools' ),
				array( 'status' => 409 )
			);
		}

		EMCP_Tools_Code_Snippets_Boundary::reset();

		try {
			$result = EMCP_Tools_Change_Log::transaction(
				static function () use ( $id, $mode, $build ) {
					try {
						$row = EMCP_Tools_Code_Snippets_Api::lock_row( $id );
					} catch ( Throwable $e ) {
						return new WP_Error( 'snippet_lock_failed', $e->getMessage() );
					}
					if ( null === $row ) {
						return new WP_Error( 'snippet_not_found', __( 'No such snippet.', 'emcp-tools' ) );
					}
					// File mode and native lock rechecked inside the locks.
					if ( EMCP_Tools_Code_Snippets_Api::file_mode() ) {
						return new WP_Error(
							self::STR_FILE_MODE_REFUSED,
							__( 'Code Snippets is running snippets from files. Writes are refused in file mode.', 'emcp-tools' )
						);
					}
					if ( EMCP_Tools_Code_Snippets_Api::is_locked( $id ) ) {
						return new WP_Error(
							self::STR_SNIPPET_LOCKED,
							__( self::STR_THIS_SNIPPET_IS_LOCKED_IN_CODE_S, 'emcp-tools' )
						);
					}

					$fields = $build( $row );
					if ( is_wp_error( $fields ) ) {
						return $fields;
					}

					// A foreign listener ending this transaction refuses the commit and reconciles on exit.
					EMCP_Tools_Change_Log::before_commit(
						static function () {
							if ( EMCP_Tools_Code_Snippets_Boundary::$foreign_end_seen ) {
								return new WP_Error(
									'transaction_ended_externally',
									__( 'A snippet listener ended the transaction. Nothing was recorded; check the snippet table.', 'emcp-tools' )
								);
							}
							return true;
						}
					);
					EMCP_Tools_Change_Log::after_exit(
						static function ( $tx_result ) use ( $id, $row, $mode ) {
							if ( ! is_wp_error( $tx_result ) || 'transaction_ended_externally' !== $tx_result->get_error_code() ) {
								return $tx_result;
							}
							$live = EMCP_Tools_Code_Snippets_Api::get_row( $id );
							if ( is_wp_error( $live ) || $live === $row ) {
								return $tx_result;
							}
							EMCP_Tools_Change_Log::mark_unrecorded( array( 'target' => '#' . $id, 'action' => $mode . '-snippet' ) );
							return new WP_Error(
								'partial_write',
								__( 'A snippet listener committed the transaction externally; the snippet table changed without a full rollback.', 'emcp-tools' ),
								array( 'snippet_id' => $id )
							);
						}
					);

					global $wpdb;
					$table = EMCP_Tools_Code_Snippets_Api::table();
					$is_delete = ! empty( $fields['__delete'] );

					if ( $is_delete ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->delete( $table, array( 'id' => $id ) );
					} else {
						// Never activate (active=1) from a mutation; allow 0 (inactive) and -1 (trashed).
						if ( isset( $fields['active'] ) && ! in_array( (int) $fields['active'], array( -1, 0 ), true ) ) {
							unset( $fields['active'] );
						}
						if ( $fields ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery
							$wpdb->update( $table, $fields, array( 'id' => $id ) );
						}
					}
					if ( $wpdb->last_error ) {
						return new WP_Error( 'snippet_write_failed', $wpdb->last_error );
					}

					$after = null;
					if ( ! $is_delete ) {
						try {
							$after = EMCP_Tools_Code_Snippets_Api::lock_row( $id );
						} catch ( Throwable $e ) {
							return new WP_Error( self::STR_SNIPPET_READBACK_FAILED, $e->getMessage() );
						}
						if ( null === $after ) {
							return new WP_Error( self::STR_SNIPPET_READBACK_FAILED, __( 'The snippet could not be read back after saving.', 'emcp-tools' ) );
						}
					}

					$history_id = EMCP_Tools_Change_Log::record( array(
						'domain'   => self::STR_CODE_SNIPPETS,
						'action'   => $mode . '-snippet',
						'target'   => '#' . $id,
						'summary'  => sprintf(
							/* translators: 1: mode, 2: snippet id */
							__( '%1$s Code Snippets snippet #%2$d', 'emcp-tools' ),
							ucfirst( $mode ),
							$id
						),
						'rollback' => array(
							'type'   => self::TYPE,
							'mode'   => $mode,
							'id'     => $id,
							'before' => $row,
							'after'  => $after,
						),
					) );
					if ( '' === $history_id && ! EMCP_Tools_Change_Log::$suppress ) {
						return new WP_Error( 'history_record_failed', __( 'Could not record snippet change in History.', 'emcp-tools' ) );
					}

					return array(
						'snippet'    => $after ? EMCP_Tools_Code_Snippets_Api::present( $after ) : null,
						'history_id' => $history_id,
						'mode'       => $mode,
					);
				}
			);
		} finally {
			$lease->release( $name, $owner );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::after_commit_action( $result );
		return $result;
	}

	/** Code Snippets' own action and cache invalidation, once, after commit. */
	private static function after_commit_action( array $result ): void {
		EMCP_Tools_Code_Snippets_Api::clean_cache();
		$snippet = $result['snippet'] ?? null;
		if ( is_array( $snippet ) && isset( $snippet['id'] ) && function_exists( 'do_action' ) ) {
			do_action( 'code_snippets_after_save', (int) $snippet['id'] );
		}
	}

	/**
	 * Undo one code-snippets-snippet entry (direct SQL, under lease).
	 *
	 * @param array $rb    Rollback ref.
	 * @param bool  $force Skip conflict check when true.
	 * @return true|WP_Error
	 */
	public static function undo( array $rb, bool $force = false ) {
		$pre = self::preflight();
		if ( is_wp_error( $pre ) ) {
			return $pre;
		}
		$id     = (int) ( $rb['id'] ?? 0 );
		$mode   = (string) ( $rb['mode'] ?? '' );
		$before = isset( $rb['before'] ) && is_array( $rb['before'] ) ? $rb['before'] : null;
		$after  = array_key_exists( 'after', $rb ) ? $rb['after'] : null;
		if ( $id <= 0 ) {
			return new WP_Error( self::STR_ROLLBACK_FAILED, __( 'Cannot undo this snippet change.', 'emcp-tools' ) );
		}

		$held_by_history = class_exists( 'EMCP_Tools_Change_Log' ) && '' !== EMCP_Tools_Change_Log::rollback_lease_owner();
		$lease           = null;
		$owner           = '';
		$name            = self::lease_name( $id );
		if ( ! $held_by_history ) {
			$lease = new EMCP_Tools_Lease();
			$owner = self::owner();
			if ( ! $lease->acquire( $name, $owner, 120 ) ) {
				return new WP_Error(
					self::STR_CODE_SNIPPETS_BUSY,
					__( 'Another process is changing this snippet. Try the undo again in a moment.', 'emcp-tools' ),
					array( 'status' => 409 )
				);
			}
		}

		try {
			$result = EMCP_Tools_Change_Log::transaction(
				static function () use ( $id, $mode, $before, $after, $force ) {
					if ( EMCP_Tools_Code_Snippets_Api::file_mode() ) {
						return new WP_Error(
							self::STR_FILE_MODE_REFUSED,
							__( 'Code Snippets is running snippets from files. Undo is refused in file mode.', 'emcp-tools' )
						);
					}
					if ( EMCP_Tools_Code_Snippets_Api::is_locked( $id ) ) {
						return new WP_Error( self::STR_SNIPPET_LOCKED, __( self::STR_THIS_SNIPPET_IS_LOCKED_IN_CODE_S, 'emcp-tools' ) );
					}

					try {
						$live = EMCP_Tools_Code_Snippets_Api::lock_row( $id );
					} catch ( Throwable $e ) {
						return new WP_Error( 'snippet_lock_failed', $e->getMessage() );
					}

					if ( ! $force ) {
						if ( 'deleted' === $mode ) {
							if ( null !== $live ) {
								return new WP_Error( 'conflict', __( 'A snippet with this ID now exists. Pass force to overwrite.', 'emcp-tools' ) );
							}
						} elseif ( is_array( $after ) ) {
							if ( null === $live || EMCP_Tools_Code_Snippets_Api::version_of( $live ) !== EMCP_Tools_Code_Snippets_Api::version_of( $after ) ) {
								return new WP_Error( 'conflict', __( 'This snippet changed since the recorded edit. Pass force to overwrite.', 'emcp-tools' ) );
							}
						}
					}

					global $wpdb;
					$table = EMCP_Tools_Code_Snippets_Api::table();

					if ( 'created' === $mode ) {
						if ( null !== $live ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery
							$ok = $wpdb->delete( $table, array( 'id' => $id ) );
							if ( false === $ok || ! empty( $wpdb->last_error ) ) {
								return new WP_Error( self::STR_ROLLBACK_FAILED, ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not delete the created snippet.', 'emcp-tools' ) );
							}
						}
						EMCP_Tools_Code_Snippets_Api::clean_cache();
						return true;
					}
					if ( null === $before ) {
						return new WP_Error( self::STR_ROLLBACK_FAILED, __( 'No before-image is stored for this undo.', 'emcp-tools' ) );
					}
					if ( 'deleted' === $mode ) {
						$row = $before;
						unset( $row['id'] );
						$row['id'] = $id;
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$ok = $wpdb->insert( $table, $row );
						if ( false === $ok || ! empty( $wpdb->last_error ) ) {
							return new WP_Error( self::STR_ROLLBACK_FAILED, ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not restore the deleted snippet.', 'emcp-tools' ) );
						}
						EMCP_Tools_Code_Snippets_Api::clean_cache();
						return true;
					}
					// edited/trashed/untrashed: restore the exact before row.
					$row = $before;
					unset( $row['id'] );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$ok = $wpdb->update( $table, $row, array( 'id' => $id ) );
					if ( false === $ok || ! empty( $wpdb->last_error ) ) {
						return new WP_Error( self::STR_ROLLBACK_FAILED, ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not restore the snippet row.', 'emcp-tools' ) );
					}
					EMCP_Tools_Code_Snippets_Api::clean_cache();
					return true;
				}
			);
		} finally {
			if ( $lease && '' !== $owner ) {
				$lease->release( $name, $owner );
			}
		}

		return is_wp_error( $result ) ? $result : true;
	}
}
