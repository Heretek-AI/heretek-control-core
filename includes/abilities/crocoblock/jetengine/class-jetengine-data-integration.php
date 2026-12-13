<?php
/**
 * Crocoblock JetEngine Data (CCT / Relations / Options) MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/class-plugin-integration-base.php';
require_once dirname( __DIR__ ) . '/shared/class-jet-runtime.php';

final class EMCP_Tools_JetEngine_Data_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'jetengine-data';
	}

	protected static function plugin_label(): string {
		return 'JetEngine Data';
	}

	public static function available(): bool {
		return EMCP_Tools_Jet_Runtime::jetengine_available();
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-relations', 'list-queries' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::available(), EMCP_Tools_Jet_Runtime::jetengine_version() );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-relations' === $op ) {
			return array( 'relations' => self::query_table_rows( 'jet_post_types', $limit ) );
		}
		if ( 'list-queries' === $op ) {
			return array( 'queries' => self::list_cpt_rows( 'jet-engine-query', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported JetEngine Data read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
