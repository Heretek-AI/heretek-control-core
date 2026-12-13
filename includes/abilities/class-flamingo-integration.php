<?php
/**
 * Flamingo MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';
require_once __DIR__ . '/flamingo/class-flamingo-api.php';
require_once __DIR__ . '/flamingo/class-flamingo-writer.php';

final class EMCP_Tools_Flamingo_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'flamingo';
	}

	protected static function plugin_label(): string {
		return 'Flamingo';
	}

	public function register(): void {
		$this->register_plugin_tools(
			array( 'get-setup', 'list-contacts', 'list-inbound' ),
			array( 'trash-inbound' )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( EMCP_Tools_Flamingo_Api::active(), defined( 'FLAMINGO_VERSION' ) ? (string) FLAMINGO_VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-contacts' === $op ) {
			return array( 'contacts' => self::list_cpt_rows( 'flamingo_contact', $limit ) );
		}
		if ( 'list-inbound' === $op ) {
			return array( 'messages' => self::list_cpt_rows( 'flamingo_inbound', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Flamingo read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'trash-inbound' === $op ) {
			return EMCP_Tools_Flamingo_Writer::trash_inbound( (int) ( $input['id'] ?? 0 ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Flamingo write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
