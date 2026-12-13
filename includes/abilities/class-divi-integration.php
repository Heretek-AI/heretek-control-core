<?php
/**
 * Divi 5 MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/divi/class-divi-tree.php';
require_once dirname( __DIR__ ) . '/divi/class-divi-settings.php';
require_once dirname( __DIR__ ) . '/divi/class-divi-theme-builder.php';

/**
 * Registers Divi 5 read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Divi_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '5.13.0';

	protected static function builder_slug(): string {
		return 'divi';
	}

	protected static function builder_label(): string {
		return __( 'Divi 5', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'ET_BUILDER_VERSION' ) && version_compare( (string) ET_BUILDER_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Divi version, pages, library layouts, Theme Builder templates, and theme options.', 'emcp-tools' ),
			__( 'Update Divi 5 page content and Divi theme options.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-library', 'list-theme-builder', 'get-options' ),
			array( 'update-page', 'update-options' ),
			array(
				'content' => array( 'type' => 'string' ),
				'options' => array( 'type' => 'object' ),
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
			return array( 'options' => EMCP_Tools_Divi_Settings::update( (array) ( $input['options'] ?? array() ) ) );
		}
		if ( 'update-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			$perm    = self::require_edit_post( $post_id );
			if ( is_wp_error( $perm ) ) {
				return $perm;
			}
			return EMCP_Tools_Divi_Tree::save_page( $post_id, (string) ( $input['content'] ?? '' ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Divi write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
