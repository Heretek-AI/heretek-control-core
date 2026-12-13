<?php
/**
 * Code Snippets integration dispatcher (rebuilt 3.23.0 fork).
 *
 * code-snippets-read / code-snippets-write. Drafts only: nothing
 * here ever activates a snippet; an administrator activates it in
 * Code Snippets. Writes ship switched off.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-code-snippets-api.php';
require_once __DIR__ . '/class-code-snippets-writer.php';

class EMCP_Tools_Code_Snippets_Integration {

	private const STR_EMCP_TOOLS_CODE_SNIPPETS_READ = 'emcp-tools/code-snippets-read';
    private const STR_EMCP_TOOLS_CODE_SNIPPETS_WRITE = 'emcp-tools/code-snippets-write';
    private const STR_DESCRIPTION = 'description';
    /** Whether the tools may register (plugin present; licence is the fork stub). */
	public static function available(): bool {
		return EMCP_Tools_Code_Snippets_Api::active() && EMCP_Tools_Code_Snippets_Api::supported();
	}

	public function get_ability_names(): array {
		return array( self::STR_EMCP_TOOLS_CODE_SNIPPETS_READ, self::STR_EMCP_TOOLS_CODE_SNIPPETS_WRITE );
	}

	private static function ops( string $mode ): array {
		if ( 'read' === $mode ) {
			return array(
				'get-setup'      => 'Plugin version, floor, file-mode state and counts, locally.',
				'list-snippets'  => 'List snippets (id, name, scope, active, priority).',
				'get-snippet'    => 'Read one snippet with its exact code and version.',
			);
		}
		return array(
			'create-snippet'    => 'Create an inactive draft snippet. Undoable.',
			'update-snippet'    => 'Edit an inactive snippet fields. Undoable.',
			'deactivate-snippet' => 'Deactivate a snippet (native). Recorded irreversible.',
			'trash-snippet'     => 'Move a snippet to trash. Undoable.',
			'untrash-snippet'   => 'Restore a trashed snippet. Undoable.',
			'delete-snippet'    => 'Permanently delete (needs confirm:true). Undoable.',
		);
	}

	public function register(): void {
		$read_names  = array_keys( self::ops( 'read' ) );
		$write_names = array_keys( self::ops( 'write' ) );

		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_CODE_SNIPPETS_READ,
			array(
				'label'               => __( 'Code Snippets Read', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Read the setup, the snippet list and one snippet with its exact code. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
					implode( ', ', $read_names )
				),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'enum'        => $read_names,
							self::STR_DESCRIPTION => __( 'The read operation to run.', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => array( 'object', 'null' ),
							self::STR_DESCRIPTION => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_read' ),
				'execute_callback'    => array( $this, 'execute_read' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);

		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_CODE_SNIPPETS_WRITE,
			array(
				'label'               => __( 'Code Snippets Write', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Create and edit inactive snippets, deactivate, trash, untrash and delete. Nothing here ever activates a snippet. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
					implode( ', ', $write_names )
				),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'enum'        => $write_names,
							self::STR_DESCRIPTION => __( 'The write operation to run.', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => array( 'object', 'null' ),
							self::STR_DESCRIPTION => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_write' ),
				'execute_callback'    => array( $this, 'execute_write' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	private static function required_cap(): string {
		if ( function_exists( '\Code_Snippets\code_snippets' ) ) {
			$plugin = \Code_Snippets\code_snippets();
			if ( is_object( $plugin ) && method_exists( $plugin, 'get_cap' ) ) {
				return (string) $plugin->get_cap();
			}
		}
		return ( function_exists( 'is_multisite' ) && is_multisite() ) ? 'manage_network_snippets' : 'manage_options';
	}

	public function can_read(): bool {
		return current_user_can( self::required_cap() );
	}

	public function can_write(): bool {
		return current_user_can( self::required_cap() );
	}

	/** @param array $args Operation envelope. @return array|WP_Error */
	public function execute_read( array $args ) {
		$op = trim( (string) ( $args['operation'] ?? '' ) );
		$in = isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array();

		if ( '' === $op ) {
			return $this->catalog( self::STR_EMCP_TOOLS_CODE_SNIPPETS_READ, 'read' );
		}

		switch ( $op ) {
			case 'get-setup':
				$rows = EMCP_Tools_Code_Snippets_Api::list_rows( false );
				if ( is_wp_error( $rows ) ) {
					return $rows;
				}
				return array(
					'active'         => EMCP_Tools_Code_Snippets_Api::active(),
					'version'        => EMCP_Tools_Code_Snippets_Api::version(),
					'tested_version' => EMCP_Tools_Code_Snippets_Api::TESTED_VERSION,
					'supported'      => EMCP_Tools_Code_Snippets_Api::supported(),
					'file_mode'      => EMCP_Tools_Code_Snippets_Api::file_mode(),
					'count'          => count( $rows ),
					'active_count'   => count( array_filter( $rows, static function ( $r ) { return 1 === (int) ( $r['active'] ?? 0 ); } ) ),
				);

			case 'list-snippets':
				$rows = EMCP_Tools_Code_Snippets_Api::list_rows( false );
				if ( is_wp_error( $rows ) ) {
					return $rows;
				}
				return array(
					'snippets' => array_map(
						static function ( $row ) {
							return array(
								'id'       => (int) ( $row['id'] ?? 0 ),
								'name'     => isset( $row['name'] ) ? (string) $row['name'] : '',
								'scope'    => isset( $row['scope'] ) ? (string) $row['scope'] : '',
								'active'   => 1 === (int) ( $row['active'] ?? 0 ),
								'trashed'  => -1 === (int) ( $row['active'] ?? 0 ),
								'priority' => isset( $row['priority'] ) ? (int) $row['priority'] : 10,
							);
						},
						$rows
					),
					'count'    => count( $rows ),
				);

			case 'get-snippet':
				$id = isset( $in['id'] ) ? (int) $in['id'] : 0;
				if ( $id <= 0 ) {
					return new WP_Error( 'snippet_id_required', __( 'Pass the snippet id.', 'emcp-tools' ) );
				}
				$row = EMCP_Tools_Code_Snippets_Api::get_row( $id );
				if ( is_wp_error( $row ) ) {
					return $row;
				}
				if ( null === $row ) {
					return new WP_Error( 'snippet_not_found', __( 'No such snippet.', 'emcp-tools' ) );
				}
				$present            = EMCP_Tools_Code_Snippets_Api::present( $row );
				$present['version'] = EMCP_Tools_Code_Snippets_Api::version_of( $row );
				return $present;

			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown code-snippets-read operation "%s". Call without operation for the catalog.', 'emcp-tools' ),
						$op
					)
				);
		}
	}

	/** @param array $args Operation envelope. @return array|WP_Error */
	public function execute_write( array $args ) {
		$op = trim( (string) ( $args['operation'] ?? '' ) );
		$in = isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array();

		if ( '' === $op ) {
			return $this->catalog( self::STR_EMCP_TOOLS_CODE_SNIPPETS_WRITE, 'write' );
		}

		return EMCP_Tools_Code_Snippets_Writer::run( $op, $in );
	}

	private function catalog( string $tool, string $mode ): array {
		$operations = array();
		foreach ( self::ops( $mode ) as $name => $description ) {
			$operations[ $name ] = array(
				'mode'        => $mode,
				self::STR_DESCRIPTION => $description,
			);
		}
		return array(
			'tool'        => $tool,
			self::STR_DESCRIPTION => 'code-snippets',
			'operations'  => $operations,
		);
	}
}
