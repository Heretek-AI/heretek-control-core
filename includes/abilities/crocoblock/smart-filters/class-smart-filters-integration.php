<?php
/**
 * Crocoblock JetSmartFilters MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_Smart_Filters_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'jet-smart-filters';
	}

	protected static function plugin_label(): string {
		return 'JetSmartFilters';
	}

	public static function available(): bool {
		return class_exists( 'Jet_Smart_Filters' ) || defined( 'JET_SMART_FILTERS_VERSION' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-filters' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::available(), defined( 'JET_SMART_FILTERS_VERSION' ) ? (string) JET_SMART_FILTERS_VERSION : '' );
		}
		if ( 'list-filters' === $op ) {
			return array( 'filters' => self::list_cpt_rows( 'jet-smart-filters', (int) ( $input['limit'] ?? 50 ) ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported JetSmartFilters read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}

if ( ! class_exists( 'EMCP_Tools_JetSmartFilters_Integration' ) ) {
	class_alias( 'EMCP_Tools_Smart_Filters_Integration', 'EMCP_Tools_JetSmartFilters_Integration' );
}
