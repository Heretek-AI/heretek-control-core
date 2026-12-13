<?php
/**
 * Breakdance Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/breakdance/class-breakdance-tree.php';

/**
 * Registers Breakdance read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Breakdance_Integration {

	const MIN_VERSION = '1.7.0';

	/**
	 * Active Breakdance version if installed.
	 */
	public static function active_version(): ?string {
		if ( defined( '__BREAKDANCE_VERSION' ) ) {
			return (string) __BREAKDANCE_VERSION;
		}
		if ( defined( 'BREAKDANCE_VERSION' ) ) {
			return (string) BREAKDANCE_VERSION;
		}
		return null;
	}

	/**
	 * Whether Breakdance is active and meets the minimum version floor.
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
			'emcp-tools/breakdance-read',
			'emcp-tools/breakdance-write',
		);
	}

	/**
	 * Admin catalog category definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function admin_categories(): array {
		return array(
			'breakdance' => array(
				'platform' => 'breakdance',
				'label'    => __( 'Breakdance', 'emcp-tools' ),
				'pro'      => true,
				'tools'    => array(
					'emcp-tools/breakdance-read'  => array(
						'label'       => __( 'Breakdance Read', 'emcp-tools' ),
						'description' => __( 'Inspect Breakdance version, page trees, and templates.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/breakdance-write' => array(
						'label'       => __( 'Breakdance Write', 'emcp-tools' ),
						'description' => __( 'Update Breakdance page element trees.', 'emcp-tools' ),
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
			'emcp-tools/breakdance-read',
			array(
				'label'               => __( 'Breakdance Read', 'emcp-tools' ),
				'description'         => __( 'Read Breakdance Builder context, page trees, and templates.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'get-context', 'get-page', 'list-templates' ),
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
			'emcp-tools/breakdance-write',
			array(
				'label'               => __( 'Breakdance Write', 'emcp-tools' ),
				'description'         => __( 'Update Breakdance Builder page trees.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array( 'type' => 'string', 'enum' => array( 'update-page' ) ),
						'post_id'   => array( 'type' => 'integer' ),
						'tree'      => array( 'type' => 'object' ),
					),
					'required'   => array( 'operation', 'post_id', 'tree' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'check_write_permission' ),
				'execute_callback'    => array( $this, 'execute_write' ),
			)
		);
	}

	/**
	 * Execute Breakdance read operations.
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
		if ( 'list-templates' === $op ) {
			$posts = function_exists( 'get_posts' )
				? get_posts( array( 'post_type' => 'breakdance_template', 'post_status' => 'any', 'posts_per_page' => 100 ) )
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
			return array(
				'post_id' => $post_id,
				'tree'    => EMCP_Tools_Breakdance_Tree::get_tree( $post_id ),
			);
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Breakdance read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Execute Breakdance write operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_write( array $input ) {
		$op      = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( 'update-page' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported Breakdance write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( $post_id <= 0 ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		$saved = EMCP_Tools_Breakdance_Tree::save_tree( $post_id, (array) ( $input['tree'] ?? array() ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array(
			'post_id' => $post_id,
			'tree'    => $saved,
		);
	}
}
