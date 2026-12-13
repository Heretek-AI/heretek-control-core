<?php
/**
 * Beaver Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/beaver/class-beaver-document.php';

/**
 * Registers Beaver Builder read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Beaver_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '2.7.0';

	protected static function builder_slug(): string {
		return 'beaver';
	}

	protected static function builder_label(): string {
		return __( 'Beaver Builder', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'FL_BUILDER_VERSION' ) && version_compare( (string) FL_BUILDER_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Beaver Builder version, page layouts, and saved templates.', 'emcp-tools' ),
			__( 'Update Beaver Builder page layouts.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-templates' ),
			array( 'update-page' ),
			array( 'nodes' => array( 'type' => 'object' ) )
		);
	}

	public function execute_read( array $input ) {
		return self::handle_read(
			$input,
			self::context_payload( self::supported(), self::MIN_VERSION, defined( 'FL_BUILDER_VERSION' ) ? (string) FL_BUILDER_VERSION : null ),
			static fn( int $post_id ): array => array( 'post_id' => $post_id, 'nodes' => EMCP_Tools_Beaver_Document::get_layout( $post_id ) ),
			array( 'list-templates' => static fn(): array => array( 'templates' => self::list_posts_summary( 'fl-builder-template' ) ) )
		);
	}

	public function execute_write( array $input ) {
		return self::handle_update_page(
			$input,
			static function ( int $post_id, array $req ) {
				$saved = EMCP_Tools_Beaver_Document::save_layout( $post_id, (array) ( $req['nodes'] ?? array() ) );
				return is_wp_error( $saved ) ? $saved : array( 'post_id' => $post_id, 'nodes' => $saved );
			}
		);
	}
}
