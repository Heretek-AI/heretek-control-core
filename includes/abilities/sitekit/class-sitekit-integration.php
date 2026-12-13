<?php
/**
 * Site Kit integration (rebuilt 3.23.0 fork, local reads slice).
 *
 * sitekit-read: local setup and module state only, never Google.
 * Connected Google reports are not exposed by this tool; the
 * Search Console dispatcher below is the one Google surface.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-sitekit-api.php';

class EMCP_Tools_Sitekit_Integration {

	private const STR_EMCP_TOOLS_SITEKIT_READ = 'emcp-tools/sitekit-read';
    private const STR_LIST_MODULES = 'list-modules';
    private const STR_GET_MODULE = 'get-module';
    private const STR_DESCRIPTION = 'description';
    public function get_ability_names(): array {
		return array( self::STR_EMCP_TOOLS_SITEKIT_READ );
	}

	public function register(): void {
		$ops = array( 'status', self::STR_LIST_MODULES, self::STR_GET_MODULE );

		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_SITEKIT_READ,
			array(
				'label'               => __( 'Site Kit Read', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Read Site Kit authentication, setup and module state locally, without Google requests. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
					implode( ', ', $ops )
				),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'enum'        => $ops,
							self::STR_DESCRIPTION => __( 'The read operation to run.', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_read' ),
				'execute_callback'    => array( $this, 'execute' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function can_read(): bool {
		return current_user_can( 'manage_options' );
	}

	/** @param array $args Operation envelope. @return array|WP_Error */
	public function execute( array $args ) {
		$op = trim( (string) ( $args['operation'] ?? '' ) );
		$in = isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array();

		if ( '' === $op ) {
			return array(
				'tool'        => self::STR_EMCP_TOOLS_SITEKIT_READ,
				self::STR_DESCRIPTION => 'sitekit (local only)',
				'operations'  => array(
					'status'       => array( 'mode' => 'read', self::STR_DESCRIPTION => 'Setup, version and support state, locally.' ),
					self::STR_LIST_MODULES => array( 'mode' => 'read', self::STR_DESCRIPTION => 'Module slugs recorded locally.' ),
					self::STR_GET_MODULE   => array( 'mode' => 'read', self::STR_DESCRIPTION => 'One module slug state (requires slug).' ),
				),
			);
		}

		switch ( $op ) {
			case 'status':
				return EMCP_Tools_Sitekit_Api::local_status();

			case self::STR_LIST_MODULES:
				$status = EMCP_Tools_Sitekit_Api::local_status();
				return array( 'modules' => $status['modules'] );

			case self::STR_GET_MODULE:
				$slug = isset( $in['slug'] ) ? (string) $in['slug'] : '';
				if ( '' === $slug ) {
					return new WP_Error( 'module_slug_required', __( 'Pass the module slug.', 'emcp-tools' ) );
				}
				$status  = EMCP_Tools_Sitekit_Api::local_status();
				$modules = is_array( $status['modules'] ) ? $status['modules'] : array();
				return array(
					'slug'      => $slug,
					'present'   => in_array( $slug, $modules, true ),
					'connected' => in_array( $slug, $modules, true ),
				);

			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown sitekit-read operation "%s". Call without operation for the catalog.', 'emcp-tools' ),
						$op
					)
				);
		}
	}
}
