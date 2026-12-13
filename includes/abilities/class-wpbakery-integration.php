<?php
/**
 * WPBakery Page Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/wpbakery/class-wpbakery-document.php';
require_once dirname( __DIR__ ) . '/wpbakery/class-wpbakery-native.php';
require_once dirname( __DIR__ ) . '/wpbakery/class-wpbakery-saver.php';
require_once dirname( __DIR__ ) . '/wpbakery/class-wpbakery-history.php';
require_once dirname( __DIR__ ) . '/wpbakery/class-wpbakery-uncode-pack.php';

/**
 * Registers WPBakery read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_WPBakery_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '7.0';

	protected static function builder_slug(): string {
		return 'wpbakery';
	}

	protected static function builder_label(): string {
		return __( 'WPBakery', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'WPB_VC_VERSION' ) && version_compare( (string) WPB_VC_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect WPBakery version, registered shortcodes, and page content.', 'emcp-tools' ),
			__( 'Update WPBakery shortcode page content.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-shortcodes' ),
			array( 'update-page' ),
			array( 'content' => array( 'type' => 'string' ) )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return self::context_payload( self::supported(), self::MIN_VERSION, defined( 'WPB_VC_VERSION' ) ? (string) WPB_VC_VERSION : null );
		}
		if ( 'list-shortcodes' === $op ) {
			return array( 'shortcodes' => EMCP_Tools_WPBakery_Native::list_shortcodes() );
		}
		if ( 'get-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return array( 'post_id' => $post_id, 'content' => EMCP_Tools_WPBakery_Document::get_content( $post_id ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported WPBakery read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		return self::handle_update_page(
			$input,
			static function ( int $post_id, array $req ) {
				EMCP_Tools_WPBakery_History::record( $post_id, EMCP_Tools_WPBakery_Document::get_content( $post_id ) );
				return EMCP_Tools_WPBakery_Saver::save_content( $post_id, (string) ( $req['content'] ?? '' ) );
			}
		);
	}
}
