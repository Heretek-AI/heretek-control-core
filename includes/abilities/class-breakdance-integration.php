<?php
/**
 * Breakdance Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/breakdance/class-breakdance-tree.php';

/**
 * Registers Breakdance read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Breakdance_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '1.7.0';

	protected static function builder_slug(): string {
		return 'breakdance';
	}

	protected static function builder_label(): string {
		return __( 'Breakdance', 'emcp-tools' );
	}

	public static function active_version(): ?string {
		if ( defined( '__BREAKDANCE_VERSION' ) ) {
			return (string) __BREAKDANCE_VERSION;
		}
		return defined( 'BREAKDANCE_VERSION' ) ? (string) BREAKDANCE_VERSION : null;
	}

	public static function supported(): bool {
		$ver = self::active_version();
		return null !== $ver && version_compare( $ver, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Breakdance version, page trees, and templates.', 'emcp-tools' ),
			__( 'Update Breakdance page element trees.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-templates' ),
			array( 'update-page' ),
			array( 'tree' => array( 'type' => 'object' ) )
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
			return array( 'templates' => self::list_posts_summary( 'breakdance_template' ) );
		}
		if ( 'get-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return array( 'post_id' => $post_id, 'tree' => EMCP_Tools_Breakdance_Tree::get_tree( $post_id ) );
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
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-page' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported Breakdance write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post_id = (int) ( $input['post_id'] ?? 0 );
		$perm    = self::require_edit_post( $post_id );
		if ( is_wp_error( $perm ) ) {
			return $perm;
		}
		$saved = EMCP_Tools_Breakdance_Tree::save_tree( $post_id, (array) ( $input['tree'] ?? array() ) );
		return is_wp_error( $saved ) ? $saved : array( 'post_id' => $post_id, 'tree' => $saved );
	}
}
