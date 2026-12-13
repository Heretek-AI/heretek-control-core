<?php
/**
 * Ultimate Member MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';
require_once __DIR__ . '/ultimate-member/class-ultimate-member-api.php';
require_once __DIR__ . '/ultimate-member/class-ultimate-member-writer.php';

final class EMCP_Tools_Ultimate_Member_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'ultimate-member';
	}

	protected static function plugin_label(): string {
		return 'Ultimate Member';
	}

	public function register(): void {
		$this->register_plugin_tools(
			array( 'get-setup', 'list-forms', 'list-directories', 'get-options' ),
			array( 'update-options' )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( EMCP_Tools_Ultimate_Member_Api::active(), defined( 'ultimatemember_version' ) ? (string) ultimatemember_version : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-forms' === $op ) {
			return array( 'forms' => self::list_cpt_rows( 'um_form', $limit ) );
		}
		if ( 'list-directories' === $op ) {
			return array( 'directories' => self::list_cpt_rows( 'um_directory', $limit ) );
		}
		if ( 'get-options' === $op ) {
			return array( 'options' => (array) get_option( 'um_options', array() ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Ultimate Member read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-options' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported Ultimate Member write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		return array( 'options' => EMCP_Tools_Ultimate_Member_Writer::update_options( (array) ( $input['data'] ?? array() ) ) );
	}
}
