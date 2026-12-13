<?php
/**
 * Flatsome UX Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/flatsome/class-flatsome-native.php';
require_once dirname( __DIR__ ) . '/flatsome/class-flatsome-writer.php';

/**
 * Registers Flatsome UX Builder read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Flatsome_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '3.18.0';

	protected static function builder_slug(): string {
		return 'flatsome';
	}

	protected static function builder_label(): string {
		return __( 'Flatsome UX Builder', 'emcp-tools' );
	}

	public static function supported(): bool {
		return EMCP_Tools_Flatsome_Native::is_active();
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Flatsome UX Builder pages and blocks.', 'emcp-tools' ),
			__( 'Update Flatsome UX Builder page content.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-blocks' ),
			array( 'update-page' ),
			array( 'content' => array( 'type' => 'string' ) )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return self::context_payload( self::supported(), self::MIN_VERSION, defined( 'UX_BUILDER_VERSION' ) ? (string) UX_BUILDER_VERSION : null );
		}
		if ( 'list-blocks' === $op ) {
			return array( 'blocks' => self::list_posts_summary( 'blocks' ) );
		}
		if ( 'get-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return array( 'post_id' => $post_id, 'content' => EMCP_Tools_Flatsome_Native::get_content( $post_id ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Flatsome read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		return self::handle_update_page(
			$input,
			static function ( int $post_id, array $req ) {
				return EMCP_Tools_Flatsome_Writer::save_content( $post_id, (string) ( $req['content'] ?? '' ) );
			}
		);
	}
}
