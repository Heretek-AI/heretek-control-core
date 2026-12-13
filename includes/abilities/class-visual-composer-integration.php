<?php
/**
 * Visual Composer Website Builder MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';

/**
 * Registers Visual Composer read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Visual_Composer_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '45.0.0';

	protected static function builder_slug(): string {
		return 'visual-composer';
	}

	protected static function builder_label(): string {
		return __( 'Visual Composer', 'emcp-tools' );
	}

	public static function supported(): bool {
		return defined( 'VCV_VERSION' ) && version_compare( (string) VCV_VERSION, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Visual Composer version and page elements.', 'emcp-tools' ),
			__( 'Update Visual Composer page elements.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page' ),
			array( 'update-page' ),
			array( 'elements' => array( 'type' => 'object' ) )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return self::context_payload( self::supported(), self::MIN_VERSION, defined( 'VCV_VERSION' ) ? (string) VCV_VERSION : null );
		}
		if ( 'get-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return array(
				'post_id'  => $post_id,
				'elements' => self::read_json_meta( $post_id, 'vcv-pageContent' ),
			);
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Visual Composer read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		return self::handle_update_page(
			$input,
			static function ( int $post_id, array $req ) {
				$elements = (array) ( $req['elements'] ?? array() );
				update_post_meta( $post_id, 'vcv-pageContent', wp_json_encode( $elements ) );
				return array( 'post_id' => $post_id, 'elements' => $elements );
			}
		);
	}
}
