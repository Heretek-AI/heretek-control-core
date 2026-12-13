<?php
/**
 * Rank Math redirects and robots defaults (rebuilt 3.23.0 fork).
 *
 * Trait consumed by EMCP_Tools_RankMath_Integration. Redirects live
 * in Rank Math's own table ({prefix}rank_math_redirections) behind
 * its Redirections module; writes go through EMCP_Tools_DB_Change
 * so every change is undoable, and the Pro loader purges Rank
 * Math's redirect cache after a History restore.
 *
 * Rules (upstream #195): a redirect whose sources overlap another
 * one is refused instead of silently overwriting it (Rank Math's
 * own save would); a redirect to one of its own sources is refused;
 * delete moves to Rank Math's trash unless permanent+confirm.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait EMCP_Tools_RankMath_Redirects_Trait {

	/** Redirect statuses: 'trashed', 'active', 'inactive' (Rank Math 1.0.277.1 convention). */
	const RM_REDIRECT_TRASHED = 'trashed';

	/** Redirect table name. */
	protected function rm_redirects_table(): string {
		global $wpdb;
		$prefix = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'rank_math_redirections';
	}

	/** Whether the Redirections module is on. */
	protected function rm_redirections_on(): bool {
		$modules = get_option( 'rank-math-modules', array() );
		if ( is_array( $modules ) && isset( $modules['redirection-manager'] ) ) {
			return (bool) $modules['redirection-manager'];
		}
		// Not recorded: treat as on only when the table exists.
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null !== $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( $this->rm_redirects_table() ) . "'" );
	}

	/** Whether one of its own sources matches the destination (loop guard). */
	public static function rm_is_self_redirect( array $sources, string $destination ): bool {
		$dest = self::rm_normalise_path( $destination );
		foreach ( $sources as $source ) {
			if ( isset( $source['pattern'] ) && self::rm_normalise_path( (string) $source['pattern'] ) === $dest ) {
				return true;
			}
		}
		return false;
	}

	/** Normalise a redirect path for comparison. */
	public static function rm_normalise_path( string $path ): string {
		$path = trim( $path );
		if ( '' === $path ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $path ) ) {
			$path = '/' . ltrim( $path, '/' );
		}
		return rtrim( $path, '/' );
	}

	/**
	 * Validate redirect sources and destination.
	 *
	 * @param array  $sources     List of {pattern, type} (type: exact|contains|startswith|endswith|regex).
	 * @param string $destination Destination URL or post id reference.
	 * @param int    $code        HTTP code 301|302|307|410|451.
	 * @return true|WP_Error
	 */
	public static function rm_validate_redirect( array $sources, string $destination, int $code ) {
		if ( ! in_array( $code, array( 301, 302, 307, 410, 451 ), true ) ) {
			return new WP_Error(
				'redirect_code_invalid',
				__( 'Redirect code must be one of 301, 302, 307, 410 or 451.', 'emcp-tools' )
			);
		}
		if ( ! $sources ) {
			return new WP_Error( 'redirect_sources_required', __( 'Pass at least one source.', 'emcp-tools' ) );
		}
		foreach ( $sources as $source ) {
			if ( ! is_array( $source ) || ! isset( $source['pattern'] ) || '' === trim( (string) $source['pattern'] ) ) {
				return new WP_Error( 'redirect_source_invalid', __( 'Every source needs a non-empty pattern.', 'emcp-tools' ) );
			}
			$type = isset( $source['type'] ) ? (string) $source['type'] : 'exact';
			if ( ! in_array( $type, array( 'exact', 'contains', 'startswith', 'endswith', 'regex' ), true ) ) {
				return new WP_Error(
					'redirect_source_type_invalid',
					sprintf(
						/* translators: %s: source type */
						__( 'Unknown source type "%s". Allowed: exact, contains, startswith, endswith, regex.', 'emcp-tools' ),
						$type
					)
				);
			}
		}
		if ( '' === trim( $destination ) ) {
			return new WP_Error( 'redirect_destination_required', __( 'Pass a destination.', 'emcp-tools' ) );
		}
		if ( self::rm_is_self_redirect( $sources, $destination ) ) {
			return new WP_Error(
				'redirect_loop',
				__( 'A redirect cannot point at one of its own sources.', 'emcp-tools' )
			);
		}
		return true;
	}

	/**
	 * Whether a source pattern overlaps an existing redirect row.
	 *
	 * Overlap rule: an exact source that equals an existing redirect's
	 * source (any matcher) is refused, because Rank Math's own save
	 * would silently take it over. Pattern matchers (contains etc.)
	 * compare by normalised pattern equality.
	 *
	 * @param array $sources    New sources.
	 * @param array $existing   Existing redirect rows (decoded sources).
	 * @param int   $exclude_id Redirect id being updated (skip self).
	 * @return int|null Conflicting redirect id, or null.
	 */
	/** Decode Rank Math sources from serialized PHP, JSON, or already-decoded array. */
	public static function rm_decode_sources( $raw ): array {
		if ( is_string( $raw ) ) {
			$trimmed = trim( $raw );
			if ( '' === $trimmed ) {
				return array();
			}
			if ( function_exists( 'is_serialized' ) && is_serialized( $trimmed ) ) {
				$decoded = @unserialize( $trimmed, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.PHP.NoSilencedErrors
			} else {
				$decoded = json_decode( $trimmed, true );
			}
		} elseif ( is_array( $raw ) ) {
			$decoded = $raw;
		} else {
			return array();
		}
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$out = array();
		foreach ( $decoded as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			if (isset( $s['type'] )) {
                $type = (string) $s['type'];
            } elseif (isset( $s['comparison'] )) {
                $type = (string) $s['comparison'];
            } else {
                $type = 'exact';
            }
			if ( 'start' === $type ) {
				$type = 'startswith';
			} elseif ( 'end' === $type ) {
				$type = 'endswith';
			}
			$out[] = array(
				'pattern' => isset( $s['pattern'] ) ? (string) $s['pattern'] : '',
				'type'    => $type,
			);
		}
		return $out;
	}

	/** Encode tool sources into Rank Math's native serialized {pattern, comparison} format. */
	public static function rm_encode_sources( array $sources ): string {
		$native = array();
		foreach ( $sources as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$type = isset( $s['type'] ) ? (string) $s['type'] : 'exact';
			if ( 'startswith' === $type ) {
				$comparison = 'start';
			} elseif ( 'endswith' === $type ) {
				$comparison = 'end';
			} else {
				$comparison = $type;
			}
			$native[] = array(
				'pattern'    => (string) ( $s['pattern'] ?? '' ),
				'comparison' => $comparison,
				'ignore'     => '',
			);
		}
		return function_exists( 'maybe_serialize' ) ? maybe_serialize( $native ) : serialize( $native ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function rm_find_conflict( array $sources, array $existing, int $exclude_id = 0 ) {
		$new_exact = array();
		foreach ( $sources as $s ) {
			$type    = isset( $s['type'] ) ? (string) $s['type'] : 'exact';
			$pattern = self::rm_normalise_path( (string) $s['pattern'] );
			$new_exact[] = $type . '|' . $pattern;
		}
		foreach ( $existing as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id === $exclude_id || $id <= 0 ) {
				continue;
			}
			foreach ( self::rm_decode_sources( $row['sources'] ?? array() ) as $s ) {
				$type    = isset( $s['type'] ) ? (string) $s['type'] : 'exact';
				$pattern = self::rm_normalise_path( (string) ( $s['pattern'] ?? '' ) );
				if ( in_array( $type . '|' . $pattern, $new_exact, true ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	/** Decode one redirect row into the read shape. */
	protected function rm_present_redirect( array $row ): array {
		$decoded     = self::rm_decode_sources( $row['sources'] ?? '' );
		$destination = '';
		foreach ( array( 'url_to', 'url', 'destination' ) as $col ) {
			if ( isset( $row[ $col ] ) && '' !== trim( (string) $row[ $col ] ) ) {
				$destination = (string) $row[ $col ];
				break;
			}
		}
		return array(
			'id'          => (int) ( $row['id'] ?? 0 ),
			'sources'     => $decoded,
			'destination' => $destination,
			'code'        => isset( $row['header_code'] ) ? (int) $row['header_code'] : 301,
			'status'      => isset( $row['status'] ) ? (string) $row['status'] : '',
			'hits'        => isset( $row['hits'] ) ? (int) $row['hits'] : 0,
		);
	}

	/** Read redirect rows (optionally one id). */
	protected function rm_read_redirects( ?int $id = null ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}
		$table = $this->rm_redirects_table();
		if ( null !== $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A );
		}
		return is_array( $rows ) ? $rows : array();
	}

	/** op: list-redirects */
	public function rm_op_list_redirects( array $args ) {
		if ( ! $this->rm_redirections_on() ) {
			return new WP_Error( 'redirections_off', __( 'Rank Math Redirections module is off. Turn it on in Rank Math > Status.', 'emcp-tools' ) );
		}
		$rows = $this->rm_read_redirects();
		return array(
			'redirects' => array_map( array( $this, 'rm_present_redirect' ), $rows ),
			'count'     => count( $rows ),
		);
	}

	/** op: get-redirect */
	public function rm_op_get_redirect( array $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'redirect_id_required', __( 'Pass the redirect id.', 'emcp-tools' ) );
		}
		$rows = $this->rm_read_redirects( $id );
		if ( ! $rows ) {
			return new WP_Error( 'redirect_not_found', __( 'No such redirect.', 'emcp-tools' ) );
		}
		return $this->rm_present_redirect( $rows[0] );
	}

	/** op: create-redirect */
	public function rm_op_create_redirect( array $args ) {
		if ( ! $this->rm_redirections_on() ) {
			return new WP_Error( 'redirections_off', __( 'Rank Math Redirections module is off.', 'emcp-tools' ) );
		}
		$sources     = isset( $args['sources'] ) && is_array( $args['sources'] ) ? $args['sources'] : array();
		$destination = isset( $args['destination'] ) ? (string) $args['destination'] : '';
		$code        = isset( $args['code'] ) ? (int) $args['code'] : 301;

		$valid = self::rm_validate_redirect( $sources, $destination, $code );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$conflict = self::rm_find_conflict( $sources, $this->rm_read_redirects() );
		if ( null !== $conflict ) {
			return new WP_Error(
				'redirect_conflict',
				sprintf(
					/* translators: %d: redirect id */
					__( 'One of these sources already belongs to redirect #%d. Delete or update that redirect first instead of silently taking it over.', 'emcp-tools' ),
					$conflict
				),
				array( 'conflicting_id' => $conflict )
			);
		}

		$table = $this->rm_redirects_table();
		$data  = array(
			'sources'     => self::rm_encode_sources( $sources ),
			'url_to'      => $destination,
			'header_code' => $code,
			'status'      => 'active',
		);

		$result = EMCP_Tools_DB_Change::write( array(
			'table' => $table,
			'op'    => 'insert',
			'where' => array(),
			'data'  => $data,
			'run'   => static function () use ( $table, $data ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok = $wpdb->insert( $table, $data );
				if ( false === $ok || ! empty( $wpdb->last_error ) ) {
					return new WP_Error( 'db_write_failed', ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not insert redirect.', 'emcp-tools' ) );
				}
				return array( 'insert_id' => (int) $wpdb->insert_id );
			},
			'entry' => array(
				'domain'  => 'seo',
				'action'  => 'create-redirect',
				'target'  => 'rankmath:redirect',
				'summary' => __( 'Created Rank Math redirect', 'emcp-tools' ),
			),
		) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = isset( $result['insert_id'] ) ? (int) $result['insert_id'] : 0;
		$rows = $id > 0 ? $this->rm_read_redirects( $id ) : array();
		if (isset( $result['change_id'] ) && '' !== (string) $result['change_id']) {
            return array_merge( $rows ? $this->rm_present_redirect( $rows[0] ) : array( 'id' => $id ), array( 'history_id' => $result['change_id'] ) );
        } elseif ($rows) {
            return $this->rm_present_redirect( $rows[0] );
        } else {
            return array( 'id' => $id );
        }
	}

	/** op: update-redirect */
	public function rm_op_update_redirect( array $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'redirect_id_required', __( 'Pass the redirect id.', 'emcp-tools' ) );
		}
		$rows = $this->rm_read_redirects( $id );
		if ( ! $rows ) {
			return new WP_Error( 'redirect_not_found', __( 'No such redirect.', 'emcp-tools' ) );
		}
		$present = $this->rm_present_redirect( $rows[0] );

		$sources     = isset( $args['sources'] ) && is_array( $args['sources'] ) ? $args['sources'] : $present['sources'];
		$destination = isset( $args['destination'] ) ? (string) $args['destination'] : $present['destination'];
		$code        = isset( $args['code'] ) ? (int) $args['code'] : $present['code'];

		$valid = self::rm_validate_redirect( $sources, $destination, $code );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$conflict = self::rm_find_conflict( $sources, $this->rm_read_redirects(), $id );
		if ( null !== $conflict ) {
			return new WP_Error(
				'redirect_conflict',
				sprintf(
					/* translators: %d: redirect id */
					__( 'One of these sources already belongs to redirect #%d.', 'emcp-tools' ),
					$conflict
				),
				array( 'conflicting_id' => $conflict )
			);
		}

		$table = $this->rm_redirects_table();
		$data  = array(
			'sources'     => self::rm_encode_sources( $sources ),
			'url_to'      => $destination,
			'header_code' => $code,
		);
		$where = array( 'id' => $id );

		$result = EMCP_Tools_DB_Change::write( array(
			'table' => $table,
			'op'    => 'update',
			'where' => $where,
			'data'  => $data,
			'run'   => static function () use ( $table, $data, $where ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok = $wpdb->update( $table, $data, $where );
				if ( false === $ok || ! empty( $wpdb->last_error ) ) {
					return new WP_Error( 'db_write_failed', ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not update redirect.', 'emcp-tools' ) );
				}
				return true;
			},
			'entry' => array(
				'domain'  => 'seo',
				'action'  => 'update-redirect',
				'target'  => 'rankmath:redirect:' . $id,
				'summary' => sprintf(
					/* translators: %d: redirect id */
					__( 'Updated Rank Math redirect #%d', 'emcp-tools' ),
					$id
				),
			),
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$rows = $this->rm_read_redirects( $id );
		return $rows ? $this->rm_present_redirect( $rows[0] ) : $present;
	}

	/**
	 * op: delete-redirect.
	 *
	 * Default: move to Rank Math's trash (status -1). Permanent needs
	 * permanent:true and confirm:true (this op checks confirm itself).
	 */
	public function rm_op_delete_redirect( array $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'redirect_id_required', __( 'Pass the redirect id.', 'emcp-tools' ) );
		}
		$permanent = ! empty( $args['permanent'] );
		if ( $permanent && empty( $args['confirm'] ) ) {
			return new WP_Error(
				'confirm_required',
				__( 'Permanent delete needs confirm:true. Without it the redirect moves to trash and can be restored.', 'emcp-tools' )
			);
		}
		$rows = $this->rm_read_redirects( $id );
		if ( ! $rows ) {
			return new WP_Error( 'redirect_not_found', __( 'No such redirect.', 'emcp-tools' ) );
		}

		$table = $this->rm_redirects_table();
		$where = array( 'id' => $id );

		if ( $permanent ) {
			$result = EMCP_Tools_DB_Change::write( array(
				'table' => $table,
				'op'    => 'delete',
				'where' => $where,
				'data'  => array(),
				'run'   => static function () use ( $table, $where ) {
					global $wpdb;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$ok = $wpdb->delete( $table, $where );
					if ( false === $ok || ! empty( $wpdb->last_error ) ) {
						return new WP_Error( 'db_write_failed', ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not delete redirect.', 'emcp-tools' ) );
					}
					return true;
				},
				'entry' => array(
					'domain'  => 'seo',
					'action'  => 'delete-redirect',
					'target'  => 'rankmath:redirect:' . $id,
					'summary' => sprintf(
						/* translators: %d: redirect id */
						__( 'Deleted Rank Math redirect #%d permanently', 'emcp-tools' ),
						$id
					),
				),
			) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return array( 'id' => $id, 'deleted' => true, 'permanent' => true );
		}

		$trash_data = array( 'status' => (string) self::RM_REDIRECT_TRASHED );
		$result = EMCP_Tools_DB_Change::write( array(
			'table' => $table,
			'op'    => 'update',
			'where' => $where,
			'data'  => $trash_data,
			'run'   => static function () use ( $table, $trash_data, $where ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$ok = $wpdb->update( $table, $trash_data, $where );
				if ( false === $ok || ! empty( $wpdb->last_error ) ) {
					return new WP_Error( 'db_write_failed', ! empty( $wpdb->last_error ) ? $wpdb->last_error : __( 'Could not trash redirect.', 'emcp-tools' ) );
				}
				return true;
			},
			'entry' => array(
				'domain'  => 'seo',
				'action'  => 'trash-redirect',
				'target'  => 'rankmath:redirect:' . $id,
				'summary' => sprintf(
					/* translators: %d: redirect id */
					__( 'Trashed Rank Math redirect #%d', 'emcp-tools' ),
					$id
				),
			),
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array( 'id' => $id, 'trashed' => true );
	}

	/** op: get-post-type-robots */
	public function rm_op_get_post_type_robots( array $args ) {
		$post_type = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '';
		if ( '' === $post_type ) {
			return new WP_Error( 'post_type_required', __( 'Pass the post type.', 'emcp-tools' ) );
		}
		$all     = $this->rm_robots_defaults();
		$current = $all[ $post_type ] ?? null;
		return array(
			'post_type' => $post_type,
			'robots'    => $current,
		);
	}

	/** op: set-post-type-robots */
	public function rm_op_set_post_type_robots( array $args ) {
		$post_type = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '';
		if ( '' === $post_type ) {
			return new WP_Error( 'post_type_required', __( 'Pass the post type.', 'emcp-tools' ) );
		}
		if ( ! post_type_exists( $post_type ) ) {
			return new WP_Error( 'post_type_unknown', __( 'No such post type.', 'emcp-tools' ) );
		}
		if ( ! isset( $args['robots'] ) || ! is_array( $args['robots'] ) ) {
			return new WP_Error( 'robots_required', __( 'Pass robots as an array of directive strings.', 'emcp-tools' ) );
		}
		$allowed    = array( 'index', 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' );
		$directives = array();
		foreach ( $args['robots'] as $dir ) {
			if ( ! is_string( $dir ) ) {
				return new WP_Error( 'robots_invalid', __( 'Robots directives must be strings.', 'emcp-tools' ) );
			}
			$clean = strtolower( trim( $dir ) );
			if ( ! in_array( $clean, $allowed, true ) ) {
				return new WP_Error(
					'robots_invalid',
					sprintf(
						/* translators: %s: directive */
						__( 'Unknown robots directive "%s". Allowed: index, noindex, nofollow, noarchive, noimageindex, nosnippet.', 'emcp-tools' ),
						$dir
					)
				);
			}
			$directives[] = $clean;
		}
		$directives = array_values( array_unique( $directives ) );

		$lease = class_exists( 'EMCP_Tools_Lease' ) && isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ? new EMCP_Tools_Lease() : null;
		$owner = 'rm-' . getmypid() . '-' . ( function_exists( 'wp_generate_password' ) ? wp_generate_password( 8, false ) : 'lock' );
		$lname = 'rankmath-options-titles';
		if ( $lease && ! $lease->acquire( $lname, $owner, 60 ) ) {
			return new WP_Error( 'rankmath_busy', __( 'Another process is updating Rank Math title options. Try again.', 'emcp-tools' ), array( 'status' => 409 ) );
		}

		try {
			$before = get_option( 'rank-math-options-titles', array() );
			if ( ! is_array( $before ) ) {
				$before = array();
			}
			$key        = 'pt_' . $post_type . '_robots';
			$custom_key = 'pt_' . $post_type . '_custom_robots';
			$after      = $before;
			$after[ $key ]        = $directives;
			$after[ $custom_key ] = 'on';

			if ( $after !== $before ) {
				update_option( 'rank-math-options-titles', $after );
				if ( function_exists( 'wp_cache_delete' ) ) {
					wp_cache_delete( 'rank-math-options-titles', 'options' );
				}
				$stored = get_option( 'rank-math-options-titles', array() );
				if ( ! is_array( $stored )
					|| ( $stored[ $key ] ?? null ) !== $directives
					|| ( $stored[ $custom_key ] ?? null ) !== 'on' ) {
					return new WP_Error( 'robots_persist_failed', __( 'Could not persist Rank Math robots defaults.', 'emcp-tools' ) );
				}
			}

			if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
				$rb = array(
					'type'       => 'option',
					'option'     => 'rank-math-options-titles',
					'before'     => $before,
					'had_before' => true,
					'after_hash' => hash( 'sha256', (string) wp_json_encode( $after ) ),
				);
				EMCP_Tools_Change_Log::record( array(
					'domain'   => 'seo',
					'action'   => 'set-post-type-robots',
					'target'   => 'rankmath:robots:' . $post_type,
					'summary'  => sprintf(
						/* translators: %s: post type */
						__( 'Set Rank Math robots defaults for %s', 'emcp-tools' ),
						$post_type
					),
					'rollback' => $rb,
				) );
			}

			return array(
				'post_type'     => $post_type,
				'robots'        => $directives,
				'custom_robots' => 'on',
			);
		} finally {
			if ( $lease ) {
				$lease->release( $lname, $owner );
			}
		}
	}

	/** All stored per-post-type robots defaults. */
	protected function rm_robots_defaults(): array {
		$titles = get_option( 'rank-math-options-titles', array() );
		if ( ! is_array( $titles ) ) {
			return array();
		}
		$out = array();
		foreach ( $titles as $key => $value ) {
			if ( is_string( $key ) && 0 === strpos( $key, 'pt_' ) && substr( $key, -7 ) === '_robots' ) {
				$out[ substr( $key, 3, -7 ) ] = $value;
			}
		}
		return $out;
	}
}
