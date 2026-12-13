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
		return self::handle_read(
			$input,
			self::context_payload( self::supported(), self::MIN_VERSION, defined( 'WPB_VC_VERSION' ) ? (string) WPB_VC_VERSION : null ),
			static fn( int $post_id ): array => array( 'post_id' => $post_id, 'content' => EMCP_Tools_WPBakery_Document::get_content( $post_id ) ),
			array( 'list-shortcodes' => static fn(): array => array( 'shortcodes' => EMCP_Tools_WPBakery_Native::list_shortcodes() ) )
		);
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
