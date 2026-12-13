<?php
/**
 * Oxygen 6 MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-conditions.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-design.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-library.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-tree.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-styles.php';

/**
 * Registers Oxygen 6 read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Oxygen_Integration {

	const MIN_VERSION = '6.1.3';

	/**
	 * Active Oxygen version if installed.
	 */
	public static function active_version(): ?string {
		if ( defined( 'OXYGEN_VERSION' ) ) {
			return (string) OXYGEN_VERSION;
		}
		if ( defined( 'CT_VERSION' ) ) {
			return (string) CT_VERSION;
		}
		return null;
	}

	/**
	 * Whether Oxygen 6.1.3+ is active (version floor, no ceiling).
	 */
	public static function supported(): bool {
		$ver = self::active_version();
		return null !== $ver && version_compare( $ver, self::MIN_VERSION, '>=' );
	}

	/**
	 * Registered ability names.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array(
			'emcp-tools/oxygen-read',
			'emcp-tools/oxygen-write',
		);
	}

	/**
	 * Admin catalog category definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function admin_categories(): array {
		return array(
			'oxygen' => array(
				'platform' => 'oxygen',
				'label'    => __( 'Oxygen 6', 'emcp-tools' ),
				'pro'      => true,
				'tools'    => array(
					'emcp-tools/oxygen-read'  => array(
						'label'       => __( 'Oxygen Read', 'emcp-tools' ),
						'description' => __( 'Inspect Oxygen 6 version, page trees, responsive classes, components, and design-system tokens.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/oxygen-write' => array(
						'label'       => __( 'Oxygen Write', 'emcp-tools' ),
						'description' => __( 'Update Oxygen 6 page trees, global classes, and template conditions.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'writes' ),
					),
				),
			),
		);
	}

	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function check_write_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/oxygen-read',
			array(
				'label'               => __( 'Oxygen Read', 'emcp-tools' ),
				'description'         => __( 'Read Oxygen 6 context, page trees, classes, components, templates, and design tokens.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'get-context', 'get-page', 'get-classes', 'get-design-tokens', 'list-templates', 'list-components', 'get-conditions' ),
						),
						'post_id'   => array( 'type' => 'integer' ),
					),
					'required'   => array( 'operation' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'annotations' => array( 'readonly' => true ) ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'execute_callback'    => array( $this, 'execute_read' ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/oxygen-write',
			array(
				'label'               => __( 'Oxygen Write', 'emcp-tools' ),
				'description'         => __( 'Update Oxygen 6 page trees, global classes, or template conditions.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation'  => array(
							'type' => 'string',
							'enum' => array( 'update-page', 'update-classes', 'update-conditions' ),
						),
						'post_id'    => array( 'type' => 'integer' ),
						'tree'       => array( 'type' => 'object' ),
						'classes'    => array( 'type' => 'object' ),
						'conditions' => array( 'type' => 'array' ),
					),
					'required'   => array( 'operation' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'check_write_permission' ),
				'execute_callback'    => array( $this, 'execute_write' ),
			)
		);
	}

	/**
	 * Execute Oxygen read operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return array(
				'supported'      => self::supported(),
				'min_version'    => self::MIN_VERSION,
				'active_version' => self::active_version(),
			);
		}
		if ( 'get-classes' === $op ) {
			return array( 'classes' => EMCP_Tools_Oxygen_Styles::get_classes() );
		}
		if ( 'get-design-tokens' === $op ) {
			return array( 'tokens' => EMCP_Tools_Oxygen_Design::get_tokens() );
		}
		if ( 'list-templates' === $op ) {
			return array( 'templates' => EMCP_Tools_Oxygen_Library::list_templates() );
		}
		if ( 'list-components' === $op ) {
			return array( 'components' => EMCP_Tools_Oxygen_Library::list_components() );
		}
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( 'get-conditions' === $op ) {
			return array(
				'post_id'    => $post_id,
				'conditions' => EMCP_Tools_Oxygen_Conditions::get_conditions( $post_id ),
			);
		}
		if ( 'get-page' === $op ) {
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return array(
				'post_id' => $post_id,
				'tree'    => EMCP_Tools_Oxygen_Tree::get_tree( $post_id ),
			);
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Oxygen read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Execute Oxygen write operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-classes' === $op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'forbidden', __( 'Updating Oxygen classes requires manage_options.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			return array(
				'classes' => EMCP_Tools_Oxygen_Styles::save_classes( (array) ( $input['classes'] ?? array() ) ),
			);
		}

		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ), array( 'status' => 403 ) );
		}

		if ( 'update-conditions' === $op ) {
			$ok = EMCP_Tools_Oxygen_Conditions::save_conditions( $post_id, (array) ( $input['conditions'] ?? array() ) );
			return array( 'post_id' => $post_id, 'saved' => $ok );
		}

		if ( 'update-page' === $op ) {
			$saved = EMCP_Tools_Oxygen_Tree::save_tree( $post_id, (array) ( $input['tree'] ?? array() ) );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			return array( 'post_id' => $post_id, 'tree' => $saved );
		}

		return new WP_Error( 'invalid_operation', __( 'Unsupported Oxygen write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
