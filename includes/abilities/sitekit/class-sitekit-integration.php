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

	public function get_ability_names(): array {
		return array( 'emcp-tools/sitekit-read' );
	}

	public function register(): void {
		$ops = array( 'status', 'list-modules', 'get-module' );

		emcp_tools_register_ability(
			'emcp-tools/sitekit-read',
			array(
				'label'               => __( 'Site Kit Read', 'emcp-tools' ),
				'description'         => sprintf(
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
							'description' => __( 'The read operation to run.', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => 'object',
							'description' => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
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
				'tool'        => 'emcp-tools/sitekit-read',
				'description' => 'sitekit (local only)',
				'operations'  => array(
					'status'       => array( 'mode' => 'read', 'description' => 'Setup, version and support state, locally.' ),
					'list-modules' => array( 'mode' => 'read', 'description' => 'Module slugs recorded locally.' ),
					'get-module'   => array( 'mode' => 'read', 'description' => 'One module slug state (requires slug).' ),
				),
			);
		}

		switch ( $op ) {
			case 'status':
				return EMCP_Tools_Sitekit_Api::local_status();

			case 'list-modules':
				$status = EMCP_Tools_Sitekit_Api::local_status();
				return array( 'modules' => $status['modules'] );

			case 'get-module':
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
