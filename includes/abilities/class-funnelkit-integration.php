<?php
/**
 * FunnelKit Read MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';
require_once __DIR__ . '/funnelkit/class-funnelkit-rows.php';
require_once __DIR__ . '/funnelkit/class-funnelkit-graph.php';

final class EMCP_Tools_FunnelKit_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'funnelkit';
	}

	protected static function plugin_label(): string {
		return 'FunnelKit';
	}

	public static function funnelkit_active(): bool {
		return defined( 'WFFN_VERSION' ) || class_exists( 'WFFN_Core' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-funnels', 'get-funnel-steps' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::funnelkit_active(), defined( 'WFFN_VERSION' ) ? (string) WFFN_VERSION : '' );
		}
		if ( 'list-funnels' === $op ) {
			return array( 'funnels' => EMCP_Tools_FunnelKit_Rows::list_funnels( (int) ( $input['limit'] ?? 50 ) ) );
		}
		if ( 'get-funnel-steps' === $op ) {
			return array( 'steps' => EMCP_Tools_FunnelKit_Graph::get_steps( (int) ( $input['id'] ?? 0 ) ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported FunnelKit read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
