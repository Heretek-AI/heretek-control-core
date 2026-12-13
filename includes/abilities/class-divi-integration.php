<?php
/**
 * Divi 5 MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/divi/class-divi-tree.php';
require_once dirname( __DIR__ ) . '/divi/class-divi-settings.php';
require_once dirname( __DIR__ ) . '/divi/class-divi-theme-builder.php';

/**
 * Registers Divi 5 read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Divi_Integration {

	const MIN_VERSION = '5.13.0';

	/**
	 * Whether Divi 5+ is active and meets the minimum version floor.
	 */
	public static function supported(): bool {
		return defined( 'ET_BUILDER_VERSION' ) && version_compare( (string) ET_BUILDER_VERSION, self::MIN_VERSION, '>=' );
	}

	/**
	 * Registered ability names.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array(
			'emcp-tools/divi-read',
			'emcp-tools/divi-write',
		);
	}

	/**
	 * Admin catalog category definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function admin_categories(): array {
		return array(
			'divi' => array(
				'platform' => 'divi',
				'label'    => __( 'Divi 5', 'emcp-tools' ),
				'pro'      => true,
				'tools'    => array(
					'emcp-tools/divi-read'  => array(
						'label'       => __( 'Divi Read', 'emcp-tools' ),
						'description' => __( 'Inspect Divi version, pages, library layouts, Theme Builder templates, and theme options.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/divi-write' => array(
						'label'       => __( 'Divi Write', 'emcp-tools' ),
						'description' => __( 'Update Divi 5 page content and Divi theme options.', 'emcp-tools' ),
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
			'emcp-tools/divi-read',
			array(
				'label'               => __( 'Divi Read', 'emcp-tools' ),
				'description'         => __( 'Read Divi 5 context, pages, library layouts, Theme Builder templates, and theme options.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'get-context', 'get-page', 'list-library', 'list-theme-builder', 'get-options' ),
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
			'emcp-tools/divi-write',
			array(
				'label'               => __( 'Divi Write', 'emcp-tools' ),
				'description'         => __( 'Update Divi 5 page content or Divi theme options.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'update-page', 'update-options' ),
						),
						'post_id'   => array( 'type' => 'integer' ),
						'content'   => array( 'type' => 'string' ),
						'options'   => array( 'type' => 'object' ),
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
	 * Execute Divi read operations.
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
				'active_version' => defined( 'ET_BUILDER_VERSION' ) ? (string) ET_BUILDER_VERSION : null,
			);
		}
		if ( 'list-library' === $op ) {
			return array( 'layouts' => EMCP_Tools_Divi_Theme_Builder::list_library() );
		}
		if ( 'list-theme-builder' === $op ) {
			return array( 'templates' => EMCP_Tools_Divi_Theme_Builder::list_templates() );
		}
		if ( 'get-options' === $op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'forbidden', __( 'Reading Divi theme options requires manage_options.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			return array( 'options' => EMCP_Tools_Divi_Settings::get_all() );
		}
		if ( 'get-page' === $op ) {
			return EMCP_Tools_Divi_Tree::get_page( (int) ( $input['post_id'] ?? 0 ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Divi read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Execute Divi write operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-options' === $op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'forbidden', __( 'Updating Divi theme options requires manage_options.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			return array(
				'options' => EMCP_Tools_Divi_Settings::update( (array) ( $input['options'] ?? array() ) ),
			);
		}
		if ( 'update-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			return EMCP_Tools_Divi_Tree::save_page( $post_id, (string) ( $input['content'] ?? '' ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Divi write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
