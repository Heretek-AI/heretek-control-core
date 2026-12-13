<?php
/**
 * AI-safe transaction MCP abilities: the change ledger + rollback.
 *
 * @package EMCP_Tools
 * @since   3.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers list-changes / get-change / rollback-change.
 *
 * @since 3.3.0
 */
class EMCP_Tools_Transaction_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_MANAGE = 'check_manage';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_ROLLED_BACK = 'rolled_back';
    private const STR_REVERSIBLE = 'reversible';
    /**
	 * Ability names.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array(
			'emcp-tools/list-changes',
			'emcp-tools/get-change',
			'emcp-tools/rollback-change',
		);
	}

	/**
	 * Capability check (the ledger spans admin-grade fs/db targets).
	 *
	 * @return bool
	 */
	public function check_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register the three abilities.
	 */
	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/list-changes',
			array(
				'label'               => __( 'List Changes', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists recent AI-made changes (Elementor edits, filesystem writes, database writes) recorded in the change ledger, newest first, each with a summary, whether it is reversible, and whether it has already been rolled back. Filter by domain (elementor/filesystem/database), rolled_back, or reversible. Use get-change for full detail and rollback-change to undo one. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'domain'      => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Filter by a recorded domain, such as elementor, content, media, settings, globals, acf, users, seo, redirect, filesystem, database or wpcli.', 'emcp-tools' ) ),
						self::STR_ROLLED_BACK => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Only entries with this rolled-back state.', 'emcp-tools' ) ),
						self::STR_REVERSIBLE  => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Only entries that are (or are not) reversible.', 'emcp-tools' ) ),
						'limit'       => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Max entries (default 50).', 'emcp-tools' ) ),
					),
				),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/get-change',
			array(
				'label'               => __( 'Get Change', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Returns the full detail of one change-ledger entry by id, including its rollback reference (the before-image / backup pointer). Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_get' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Change id.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/rollback-change',
			array(
				'label'               => __( 'Roll Back Change', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Undoes one recorded change by id, restores a page\'s prior Elementor data, restores/removes a file from its backup, or inverses a database write from its before-image. Refuses with a "conflict" error if the target changed since the change was recorded (pass force:true to override and overwrite the newer state). Marks the entry rolled back (no double-rollback) and records a compensating entry. Only reverts changes EMCP itself recorded.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_rollback' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'    => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Change id to roll back.', 'emcp-tools' ) ),
						'force' => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Roll back even if the target changed since (overwrites the newer state). Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
			)
		);
	}

	/**
	 * list-changes.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute_list( $input ) {
		$domain = isset( $input['domain'] ) ? (string) $input['domain'] : '';
		$limit  = isset( $input['limit'] ) ? max( 1, (int) $input['limit'] ) : 50;
		$args   = array( 'limit' => 100 );
		if ( '' !== $domain ) {
			$args['domain'] = $domain;
		}
		if ( isset( $input[self::STR_ROLLED_BACK] ) ) {
			$args[self::STR_ROLLED_BACK] = (bool) $input[self::STR_ROLLED_BACK];
		}

		$out = array();
		// Newest first, page by page: the reversible filter can skip any number of rows.
		do {
			$page = EMCP_Tools_Change_Log::query( $args );
			foreach ( $page['items'] as $e ) {
				$row = $this->list_row( $e, $input );
				if ( null !== $row ) {
					$out[] = $row;
				}
				if ( count( $out ) >= $limit ) {
					break 2;
				}
			}
			$args['cursor'] = $page['next_cursor'];
		} while ( null !== $page['next_cursor'] );

		return array(
			'changes' => $out,
			'total'   => EMCP_Tools_Change_Log::count(),
		);
	}

	/**
	 * One list-changes row, or null when the filters drop it.
	 *
	 * @param array $e     Ledger entry.
	 * @param array $input Input.
	 */
	private function list_row( array $e, $input ): ?array {
		$blocker    = EMCP_Tools_Change_Log::rollback_blocker( $e );
		$reversible = ! is_wp_error( $blocker );
		if ( isset( $input[self::STR_ROLLED_BACK] ) && (bool) $input[self::STR_ROLLED_BACK] !== ! empty( $e[self::STR_ROLLED_BACK] ) ) {
			return null;
		}
		if ( isset( $input[self::STR_REVERSIBLE] ) && (bool) $input[self::STR_REVERSIBLE] !== $reversible ) {
			return null;
		}
		return array(
			'id'          => $e['id'] ?? '',
			'ts'          => $e['ts'] ?? 0,
			'user_login'  => $e['user_login'] ?? '',
			'domain'      => $e['domain'] ?? '',
			'action'      => $e['action'] ?? '',
			'target'      => $e['target'] ?? '',
			'summary'     => $e['summary'] ?? '',
			self::STR_ROLLED_BACK => ! empty( $e[self::STR_ROLLED_BACK] ),
			self::STR_REVERSIBLE  => $reversible,
			'rollback_unavailable_reason' => is_wp_error( $blocker ) ? $blocker->get_error_message() : '',
			'rollback'    => self::light_rollback( $e['rollback'] ?? null ),
		);
	}

	/**
	 * get-change.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function execute_get( $input ) {
		$id    = isset( $input['id'] ) ? (string) $input['id'] : '';
		$entry = EMCP_Tools_Change_Log::get( $id );
		if ( null === $entry ) {
			return new WP_Error( 'not_found', __( 'Change not found.', 'emcp-tools' ) );
		}
		/**
		 * Extra display fields for one History entry, [{label, value}]. Read-only: they never
		 * change the entry, its undo or whether it can be undone.
		 *
		 * @since 3.23.0
		 */
		$details = array_values( (array) apply_filters( 'emcp_tools_change_details', array(), $entry ) );
		/**
		 * The entry as get-change shows it. An owner hides secrets its before-image keeps for undo
		 * (meeting links, action tokens); the stored entry is never changed.
		 *
		 * @since 3.23.0
		 */
		$entry = (array) apply_filters( 'emcp_tools_change_entry_view', $entry );
		if ( $details ) {
			$entry['details'] = $details;
		}
		return $entry;
	}

	/**
	 * rollback-change.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public function execute_rollback( $input ) {
		$id    = isset( $input['id'] ) ? (string) $input['id'] : '';
		$force = ! empty( $input['force'] );
		return EMCP_Tools_Change_Log::rollback( $id, $force );
	}

	/**
	 * Strip heavy payloads (before_rows/before) from a rollback ref for list output.
	 *
	 * @param array|null $rollback Rollback ref.
	 * @return array|null
	 */
	private static function light_rollback( $rollback ) {
		if ( ! is_array( $rollback ) ) {
			return null;
		}
		unset( $rollback['before_rows'], $rollback['before'], $rollback['inserted_key'], $rollback['snapshot'], $rollback['values'] );
		return $rollback;
	}
}
