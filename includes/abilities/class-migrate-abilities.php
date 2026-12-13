<?php
/**
 * Backup, Sync & Migrate MCP abilities (Pro).
 *
 * @package EMCP_Tools
 * @since   3.12.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EMCP_Tools_Migrate_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_INCLUDE_FILES = 'include_files';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_PERMISSION = 'check_permission';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_REMOTE_URL = 'remote_url';
    private const STR_EMCP_TOOLS_PACKAGER = 'EMCP_Tools_Packager';
    private const STR_EMCP_TOOLS_MIGRATION_ENGINE = 'EMCP_Tools_Migration_Engine';
    private const STR_ENGINE_UNAVAILABLE = 'engine_unavailable';
    private const STR_BEFORE_ROWS = 'before_rows';
    public function get_ability_names(): array {
		return array(
			'emcp-tools/create-backup',
			'emcp-tools/list-backups',
			'emcp-tools/migrate-site',
			'emcp-tools/sync-to-live',
			'emcp-tools/url-search-replace',
		);
	}

	public function check_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/create-backup',
			array(
				'label'               => __( 'Create Site Backup', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Create a portable .emcp backup archive containing the database and site structure.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'name'         => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Optional backup name.', 'emcp-tools' ) ),
						self::STR_INCLUDE_FILES => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Also bundle site files (uploads/plugins/themes). Off by default — the DB dump is always included.', 'emcp-tools' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_PERMISSION ),
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create_backup' ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/list-backups',
			array(
				'label'               => __( 'List Site Backups', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'List all available .emcp backup archives.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_INPUT_SCHEMA        => array( 'type' => 'object', self::STR_PROPERTIES => array() ),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_PERMISSION ),
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_backups' ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/migrate-site',
			array(
				'label'               => __( 'Migrate Site', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Push this site (as a .emcp archive) to a remote destination running the EMCP connector. Streams the archive in HMAC-signed 2 MB packets over the connector REST API and waits for the destination restore. Address a paired target with target_id, or pass remote_url + secret_key for a one-off push. direction is always "push" in this build.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'target_id'     => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'ID of a paired destination (from the Backup & Migrate admin). Takes precedence over remote_url.', 'emcp-tools' ) ),
						self::STR_REMOTE_URL    => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Destination site URL (the connector is installed there).', 'emcp-tools' ) ),
						'secret_key'    => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Shared secret (must match EMCP_CONNECTOR_SECRET on the destination).', 'emcp-tools' ) ),
						'direction'     => array( 'type' => 'string', 'enum' => array( 'push', 'pull' ), self::STR_DESCRIPTION => __( '"push" uploads to the connector; "pull" reaches execute and returns a clear unsupported error.', 'emcp-tools' ) ),
						'backup_id'     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Reuse an existing backup filename instead of building a fresh one.', 'emcp-tools' ) ),
						self::STR_INCLUDE_FILES => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Bundle site files when building a fresh backup (default false).', 'emcp-tools' ) ),
						'confirm'       => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Restoring over the destination replaces its database — must be true.', 'emcp-tools' ) ),
					),
					'required'   => array( 'confirm' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_PERMISSION ),
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_migrate' ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/sync-to-live',
			array(
				'label'               => __( 'Sync to Live', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Push a scope of this site (full, or selected tables and/or file roots) to a live destination running the EMCP connector 1.2.0+, and wait for the scoped restore. The destination imports only the archived tables/files and rewrites URLs only over those tables. Address a paired target with target_id, or pass remote_url + secret_key.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'target_id'  => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'ID of a paired destination (from the Backup & Migrate admin). Takes precedence over remote_url.', 'emcp-tools' ) ),
						self::STR_REMOTE_URL => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Destination site URL (the connector is installed there).', 'emcp-tools' ) ),
						'secret_key' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Shared secret (must match EMCP_CONNECTOR_SECRET on the destination).', 'emcp-tools' ) ),
						'scope'      => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'What to sync. Omit the whole scope for a full site. Each of tables / file_roots is "all", "none", or a list — an empty list maps to "none". tables lists DB tables; file_roots lists uploads/plugins/themes (or a wp-content-relative path).', 'emcp-tools' ),
							self::STR_PROPERTIES  => array(
								'tables'     => array(
									'oneOf' => array(
										array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
										array( 'type' => 'string', 'enum' => array( 'all', 'none' ) ),
									),
								),
								'file_roots' => array(
									'oneOf' => array(
										array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
										array( 'type' => 'string', 'enum' => array( 'all', 'none' ) ),
									),
								),
							),
						),
						'confirm'    => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Overwrites the selected tables/files on the destination — must be true.', 'emcp-tools' ) ),
					),
					'required'   => array( 'confirm' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_PERMISSION ),
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_sync' ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/url-search-replace',
			array(
				'label'               => __( 'URL Search & Replace', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Run a serialization-safe URL search-replace across the database (old_url → new_url). Useful after restoring/migrating to rewrite stored URLs in place. Ledger-recorded so the rewrites stay reversible in History.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'old_url' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'The URL to replace.', 'emcp-tools' ) ),
						'new_url' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'The replacement URL.', 'emcp-tools' ) ),
						'confirm' => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Rewrites rows across the database — must be true.', 'emcp-tools' ) ),
					),
					'required'   => array( 'old_url', 'new_url', 'confirm' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_PERMISSION ),
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_url_search_replace' ),
			)
		);
	}

	private static function ensure_engines(): void {
		if ( ! class_exists( 'EMCP_Tools_Pro_Loader' ) ) {
			return;
		}
		foreach ( array(
			'includes/migrate/class-packager.php',
			'includes/migrate/class-migration-engine.php',
			'includes/migrate/class-migrate-targets.php',
			'includes/migrate/class-sync-engine.php',
		) as $rel ) {
			$file = EMCP_Tools_Pro_Loader::path( $rel );
			if ( '' !== $file ) {
				require_once $file;
			}
		}
	}

	public function execute_create_backup( array $args ): array {
		self::ensure_engines();
		if ( ! class_exists( self::STR_EMCP_TOOLS_PACKAGER ) ) {
			return array( 'success' => false, 'message' => __( 'Packager engine is not available.', 'emcp-tools' ) );
		}
		$name          = sanitize_file_name( (string) ( $args['name'] ?? '' ) );
		$include_files = ! empty( $args[self::STR_INCLUDE_FILES] );
		$file          = EMCP_Tools_Packager::create_archive( $name, array( self::STR_INCLUDE_FILES => $include_files ) );
		if ( ! $file ) {
			return array( 'success' => false, 'message' => __( 'Failed to create backup archive.', 'emcp-tools' ) );
		}
		$manifest = EMCP_Tools_Packager::read_manifest( basename( $file ) );
		return array(
			'success'      => true,
			'filename'     => basename( $file ),
			'path'         => $file,
			'size'         => size_format( filesize( $file ) ),
			self::STR_INCLUDE_FILES=> (bool) $include_files,
			'db_stats'     => isset( $manifest['db_stats'] ) ? $manifest['db_stats'] : array(),
		);
	}

	public function execute_list_backups(): array {
		self::ensure_engines();
		if ( ! class_exists( self::STR_EMCP_TOOLS_PACKAGER ) ) {
			return array( 'backups' => array() );
		}
		return array( 'backups' => EMCP_Tools_Packager::list_archives() );
	}

	/**
	 * Resolve which destination an action targets (paired target or raw URL +
	 * secret). Delegates to the shared engine resolver.
	 *
	 * @param array $args Tool input.
	 * @return array{endpoint:string,secret:string,label:string,target_url:string}|WP_Error
	 */
	private function resolve_destination( array $args ) {
		if ( ! class_exists( self::STR_EMCP_TOOLS_MIGRATION_ENGINE ) ) {
			return new WP_Error( self::STR_ENGINE_UNAVAILABLE, __( 'The migrate engine is not available.', 'emcp-tools' ) );
		}
		return EMCP_Tools_Migration_Engine::destination_from_input( $args );
	}

	/**
	 * Push the site to a remote EMCP connector.
	 *
	 * @param array $args Tool input (target_id or remote_url+secret_key, direction, backup_id, include_files, confirm).
	 * @return array|WP_Error
	 */
	public function execute_migrate( array $args ) {
		self::ensure_engines();
		if ( ! class_exists( self::STR_EMCP_TOOLS_PACKAGER ) || ! class_exists( self::STR_EMCP_TOOLS_MIGRATION_ENGINE ) ) {
			return new WP_Error( self::STR_ENGINE_UNAVAILABLE, __( 'The migrate engine is not available.', 'emcp-tools' ) );
		}
		if ( empty( $args['confirm'] ) || true !== $args['confirm'] ) {
			return new WP_Error( 'confirm_required', __( 'migrate-site overwrites the destination — provide confirm:true.', 'emcp-tools' ) );
		}
		$direction = strtolower( (string) ( $args['direction'] ?? 'push' ) );
		if ( 'pull' === $direction ) {
			return new WP_Error( 'unsupported', __( 'Pull migration is not implemented in this build — run migrate-site on the source site to push.', 'emcp-tools' ) );
		}
		if ( 'push' !== $direction ) {
			return new WP_Error( 'invalid_direction', __( 'direction must be "push".', 'emcp-tools' ) );
		}

		$dest = $this->resolve_destination( $args );
		if ( is_wp_error( $dest ) ) {
			return $dest;
		}

		// Build or reuse an archive (shared build-or-reuse helper).
		$path = EMCP_Tools_Migration_Engine::archive_for_push( $args );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$result = EMCP_Tools_Migration_Engine::push_archive( array(
			'path'        => $path,
			'endpoint'    => $dest['endpoint'],
			'secret'      => $dest['secret'],
			'transfer_id' => EMCP_Tools_Migration_Engine::transfer_id(),
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['message']    = __( 'Archive pushed and restored on the destination.', 'emcp-tools' );
		$result[self::STR_REMOTE_URL] = $dest['target_url'];
		return $result;
	}

	/**
	 * Push a scoped archive (full or selective) to a live destination.
	 *
	 * @param array $args Tool input (target_id or remote_url+secret_key, scope, confirm).
	 * @return array|WP_Error
	 */
	public function execute_sync( array $args ) {
		self::ensure_engines();
		if ( ! class_exists( 'EMCP_Tools_Sync_Engine' ) || ! class_exists( self::STR_EMCP_TOOLS_MIGRATION_ENGINE ) ) {
			return new WP_Error( self::STR_ENGINE_UNAVAILABLE, __( 'The sync engine is not available.', 'emcp-tools' ) );
		}

		$dest = $this->resolve_destination( $args );
		if ( is_wp_error( $dest ) ) {
			return $dest;
		}
		$opts = array(
			'confirm'  => ! empty( $args['confirm'] ),
			'endpoint' => $dest['endpoint'],
			'secret'   => $dest['secret'],
			'poll'     => true,
		);
		if ( isset( $args['scope'] ) && is_array( $args['scope'] ) ) {
			$opts['scope'] = $args['scope'];
		}

		$result = EMCP_Tools_Sync_Engine::sync_to_target( $opts );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['message'] = __( 'Scoped archive pushed and restored on the destination.', 'emcp-tools' );
		return $result;
	}

	/**
	 * Local serialized-safe URL search-replace across the database.
	 *
	 * @param array $args Tool input (old_url, new_url, confirm).
	 * @return array|WP_Error
	 */
	public function execute_url_search_replace( array $args ) {
		if ( empty( $args['confirm'] ) || true !== $args['confirm'] ) {
			return new WP_Error( 'confirm_required', __( 'Must provide confirm: true to run URL search-replace.', 'emcp-tools' ) );
		}
		if ( ! class_exists( 'EMCP_Tools_Serialized_Search_Replace' ) ) {
			return new WP_Error( self::STR_ENGINE_UNAVAILABLE, __( 'The search-replace engine is not available.', 'emcp-tools' ) );
		}
		$old = (string) ( $args['old_url'] ?? '' );
		$new = (string) ( $args['new_url'] ?? '' );
		if ( '' === $old || '' === $new || $old === $new ) {
			return new WP_Error( 'invalid_urls', __( 'Provide two distinct, non-empty URLs (old_url and new_url).', 'emcp-tools' ) );
		}

		global $wpdb;
		$engine     = 'EMCP_Tools_Serialized_Search_Replace';
		$tables     = $engine::data_tables( $wpdb );
		$per_table  = array();
		$total      = 0;
		$partial    = false;
		$ledger     = class_exists( 'EMCP_Tools_Change_Recorder' );
		$before_cap = $ledger ? 200 : 0;

		foreach ( $tables as $table ) {
			$r = $engine::walk_table( $wpdb, $table, $old, $new, 0, $before_cap );
			if ( $r['affected'] > 0 ) {
				$per_table[ $table ] = $r['affected'];
				$total              += $r['affected'];
				if ( $r['partial'] ) {
					$partial = true;
				}
				if ( $ledger ) {
					$this->record_url_replace( $table, $r, $old, $new );
				}
			}
		}

		return array(
			'success'          => true,
			'url'              => array( 'old' => $old, 'new' => $new ),
			'total_rows_updated' => $total,
			'per_table'        => $per_table,
			'partial'          => $partial,
		);
	}

	/**
	 * Record one table's search-replace as a reversible ledger entry.
	 *
	 * @param string $table Table name.
	 * @param array  $r     walk_table() result (affected/pk/before_rows/partial).
	 * @param string $old   Old URL.
	 * @param string $new   New URL.
	 */
	private function record_url_replace( string $table, array $r, string $old, string $new ): void {
		if ( '' === (string) $r['pk'] || empty( $r[self::STR_BEFORE_ROWS] ) ) {
			return;
		}
		EMCP_Tools_Change_Recorder::record_db( array(
			'domain'   => 'database',
			'action'   => 'search-replace',
			'target'   => $table,
			'summary'  => sprintf(
				/* translators: 1: old URL, 2: new URL, 3: affected row count, 4: table name. */
				__( 'URL search-replace (%1$s → %2$s) updated %3$d row(s) in %4$s', 'emcp-tools' ),
				$old,
				$new,
				$r['affected'],
				$table
			),
			'rollback' => array(
				'type'        => 'db-before-image',
				'op'          => 'update',
				'table'       => $table,
				'key_cols'    => array( $r['pk'] ),
				self::STR_BEFORE_ROWS => $r[self::STR_BEFORE_ROWS],
				'partial'     => ( ! empty( $r['partial'] ) || count( $r[self::STR_BEFORE_ROWS] ) >= 200 ),
			),
		) );
	}
}
