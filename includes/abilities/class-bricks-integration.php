<?php
/**
 * Bricks Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/bricks/class-bricks-tree.php';

/**
 * Registers Bricks read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Bricks_Integration {

	const MIN_VERSION = '1.9.0';

	/**
	 * Whether Bricks is active and meets the minimum version floor.
	 */
	public static function supported(): bool {
		return defined( 'BRICKS_VERSION' ) && version_compare( (string) BRICKS_VERSION, self::MIN_VERSION, '>=' );
	}

	/**
	 * Registered ability names.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array(
			'emcp-tools/bricks-read',
			'emcp-tools/bricks-write',
		);
	}

	/**
	 * Admin catalog category definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function admin_categories(): array {
		return array(
			'bricks' => array(
				'platform' => 'bricks',
				'label'    => __( 'Bricks Builder', 'emcp-tools' ),
				'pro'      => true,
				'tools'    => array(
					'emcp-tools/bricks-read'  => array(
						'label'       => __( 'Bricks Read', 'emcp-tools' ),
						'description' => __( 'Inspect Bricks version, page element trees, templates, and global elements.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/bricks-write' => array(
						'label'       => __( 'Bricks Write', 'emcp-tools' ),
						'description' => __( 'Update Bricks page element trees (content, header, footer).', 'emcp-tools' ),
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
			'emcp-tools/bricks-read',
			array(
				'label'               => __( 'Bricks Read', 'emcp-tools' ),
				'description'         => __( 'Read Bricks Builder context, page element trees, and global elements.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'get-context', 'get-page', 'list-templates', 'list-global-elements' ),
						),
						'post_id'   => array( 'type' => 'integer' ),
						'area'      => array( 'type' => 'string', 'enum' => array( 'content', 'header', 'footer' ) ),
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
			'emcp-tools/bricks-write',
			array(
				'label'               => __( 'Bricks Write', 'emcp-tools' ),
				'description'         => __( 'Update Bricks Builder element trees on a page or template.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'update-page' ),
						),
						'post_id'   => array( 'type' => 'integer' ),
						'area'      => array( 'type' => 'string', 'enum' => array( 'content', 'header', 'footer' ) ),
						'elements'  => array( 'type' => 'array' ),
					),
					'required'   => array( 'operation', 'post_id', 'elements' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'check_write_permission' ),
				'execute_callback'    => array( $this, 'execute_write' ),
			)
		);
	}

	/**
	 * Execute Bricks read operations.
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
				'active_version' => defined( 'BRICKS_VERSION' ) ? (string) BRICKS_VERSION : null,
			);
		}
		if ( 'list-global-elements' === $op ) {
			return array(
				'elements' => (array) get_option( EMCP_Tools_Bricks_Tree::OPTION_GLOBAL, array() ),
			);
		}
		if ( 'list-templates' === $op ) {
			$posts = function_exists( 'get_posts' )
				? get_posts( array( 'post_type' => 'bricks_template', 'post_status' => 'any', 'posts_per_page' => 100 ) )
				: array();
			$rows  = array();
			foreach ( (array) $posts as $p ) {
				if ( is_object( $p ) ) {
					$rows[] = array( 'id' => (int) $p->ID, 'title' => (string) $p->post_title, 'status' => (string) $p->post_status );
				}
			}
			return array( 'templates' => $rows );
		}
		if ( 'get-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			$area = sanitize_key( (string) ( $input['area'] ?? 'content' ) );
			return array(
				'post_id'  => $post_id,
				'area'     => $area,
				'elements' => EMCP_Tools_Bricks_Tree::get_elements( $post_id, $area ),
			);
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Bricks read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Execute Bricks write operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_write( array $input ) {
		$op      = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( 'update-page' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported Bricks write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( $post_id <= 0 ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		$area  = sanitize_key( (string) ( $input['area'] ?? 'content' ) );
		$saved = EMCP_Tools_Bricks_Tree::save_elements( $post_id, (array) ( $input['elements'] ?? array() ), $area );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array(
			'post_id'  => $post_id,
			'area'     => $area,
			'elements' => $saved,
		);
	}
}
