<?php
/**
 * Bricks Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/bricks/class-bricks-tree.php';

/**
 * Registers Bricks read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Bricks_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '1.9.0';

	protected static function builder_slug(): string {
		return 'bricks';
	}

	protected static function builder_label(): string {
		return __( 'Bricks Builder', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'BRICKS_VERSION' ) && version_compare( (string) BRICKS_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Bricks version, page element trees, templates, and global elements.', 'emcp-tools' ),
			__( 'Update Bricks page element trees (content, header, footer).', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-templates', 'list-global-elements' ),
			array( 'update-page' ),
			array(
				'area'     => array( 'type' => 'string', 'enum' => array( 'content', 'header', 'footer' ) ),
				'elements' => array( 'type' => 'array' ),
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
			return array( 'elements' => (array) get_option( EMCP_Tools_Bricks_Tree::OPTION_GLOBAL, array() ) );
		}
		if ( 'list-templates' === $op ) {
			return array( 'templates' => self::list_posts_summary( 'bricks_template' ) );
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
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-page' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported Bricks write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post_id = (int) ( $input['post_id'] ?? 0 );
		$perm    = self::require_edit_post( $post_id );
		if ( is_wp_error( $perm ) ) {
			return $perm;
		}
		$area  = sanitize_key( (string) ( $input['area'] ?? 'content' ) );
		$saved = EMCP_Tools_Bricks_Tree::save_elements( $post_id, (array) ( $input['elements'] ?? array() ), $area );
		return is_wp_error( $saved ) ? $saved : array( 'post_id' => $post_id, 'area' => $area, 'elements' => $saved );
	}
}
