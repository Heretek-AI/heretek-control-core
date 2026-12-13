<?php
/**
 * Thrive Architect MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/thrive/class-thrive-content.php';

/**
 * Registers Thrive Architect read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Thrive_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '3.20.0';

	protected static function builder_slug(): string {
		return 'thrive';
	}

	protected static function builder_label(): string {
		return __( 'Thrive Architect', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'TVE_VERSION' ) && version_compare( (string) TVE_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Thrive Architect version and page HTML.', 'emcp-tools' ),
			__( 'Update Thrive Architect page HTML.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page' ),
			array( 'update-page' ),
			array( 'html' => array( 'type' => 'string' ) )
		);
	}

	public function execute_read( array $input ) {
		return self::handle_read(
			$input,
			self::context_payload( self::supported(), self::MIN_VERSION, defined( 'TVE_VERSION' ) ? (string) TVE_VERSION : null ),
			static fn( int $post_id ): array => array( 'post_id' => $post_id, 'html' => EMCP_Tools_Thrive_Content::get_content( $post_id ) )
		);
	}

	public function execute_write( array $input ) {
		return self::handle_update_page(
			$input,
			static function ( int $post_id, array $req ) {
				return EMCP_Tools_Thrive_Content::save_content( $post_id, (string) ( $req['html'] ?? '' ) );
			}
		);
	}
}
