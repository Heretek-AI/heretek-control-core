<?php
/**
 * FunnelKit Automations MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_FunnelKit_Automations extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'funnelkit-automations';
	}

	protected static function plugin_label(): string {
		return 'FunnelKit Automations';
	}

	public static function automations_active(): bool {
		return defined( 'BWFAN_VERSION' ) || class_exists( 'BWFAN_Core' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-automations', 'list-contacts' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::automations_active(), defined( 'BWFAN_VERSION' ) ? (string) BWFAN_VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-automations' === $op ) {
			return array( 'automations' => self::query_table_rows( 'bwfan_automations', $limit ) );
		}
		if ( 'list-contacts' === $op ) {
			return array( 'contacts' => self::query_table_rows( 'bwf_contact', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported FunnelKit Automations read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
