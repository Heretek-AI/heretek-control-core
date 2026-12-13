<?php
/**
 * Avada / Fusion Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/avada/class-avada-tree.php';

/**
 * Registers Avada read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Avada_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '7.11.0';

	protected static function builder_slug(): string {
		return 'avada';
	}

	protected static function builder_label(): string {
		return __( 'Avada Builder', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'AVADA_VERSION' ) && version_compare( (string) AVADA_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Avada version, Fusion Builder page content, and library templates.', 'emcp-tools' ),
			__( 'Update Avada Fusion Builder page content.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'list-templates' ),
			array( 'update-page' ),
			array( 'content' => array( 'type' => 'string' ) )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return self::context_payload( self::supported(), self::MIN_VERSION, defined( 'AVADA_VERSION' ) ? (string) AVADA_VERSION : null );
		}
		if ( 'list-templates' === $op ) {
			return array( 'templates' => self::list_posts_summary( 'fusion_template' ) );
		}
		if ( 'get-page' === $op ) {
			return EMCP_Tools_Avada_Tree::get_page( (int) ( $input['post_id'] ?? 0 ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Avada read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		return self::handle_update_page(
			$input,
			static function ( int $post_id, array $req ) {
				return EMCP_Tools_Avada_Tree::save_page( $post_id, (string) ( $req['content'] ?? '' ) );
			}
		);
	}
}
