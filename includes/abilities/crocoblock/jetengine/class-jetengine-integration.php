<?php
/**
 * Crocoblock JetEngine MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/class-plugin-integration-base.php';
require_once dirname( __DIR__ ) . '/shared/class-jet-runtime.php';

final class EMCP_Tools_JetEngine_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'jetengine';
	}

	protected static function plugin_label(): string {
		return 'JetEngine';
	}

	public static function available(): bool {
		return EMCP_Tools_Jet_Runtime::jetengine_available();
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-post-types', 'list-meta-boxes', 'list-taxonomies' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::available(), EMCP_Tools_Jet_Runtime::jetengine_version() );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-post-types' === $op ) {
			return array( 'post_types' => self::query_table_rows( 'jet_post_types', $limit ) );
		}
		if ( 'list-meta-boxes' === $op ) {
			return array( 'meta_boxes' => (array) get_option( 'jet_engine_meta_boxes', array() ) );
		}
		if ( 'list-taxonomies' === $op ) {
			return array( 'taxonomies' => self::query_table_rows( 'jet_taxonomies', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported JetEngine read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
