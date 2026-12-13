<?php
/**
 * FluentSMTP API & MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';

final class EMCP_Tools_Fluentsmtp_Api {

	const TESTED_VERSION = '2.2.80';

	public static function licensed(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	public static function active(): bool {
		return defined( 'FLUENTMAIL' ) || defined( 'FLUENTMAIL_PLUGIN_VERSION' );
	}
}

final class EMCP_Tools_Fluentsmtp_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'fluentsmtp';
	}

	protected static function plugin_label(): string {
		return 'FluentSMTP';
	}

	public function register(): void {
		$this->register_plugin_tools(
			array( 'get-setup', 'list-connections', 'list-email-logs' ),
			array( 'update-settings' )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( EMCP_Tools_Fluentsmtp_Api::active(), defined( 'FLUENTMAIL_PLUGIN_VERSION' ) ? (string) FLUENTMAIL_PLUGIN_VERSION : '' );
		}
		if ( 'list-connections' === $op ) {
			$settings = (array) get_option( 'fluentmail-settings', array() );
			return array( 'connections' => (array) ( $settings['connections'] ?? array() ) );
		}
		if ( 'list-email-logs' === $op ) {
			return array( 'logs' => self::query_table_rows( 'fsmpt_email_logs', (int) ( $input['limit'] ?? 50 ) ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported FluentSMTP read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-settings' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported FluentSMTP write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$data = (array) ( $input['data'] ?? array() );
		$cur  = (array) get_option( 'fluentmail-settings', array() );
		if ( isset( $data['misc'] ) && is_array( $data['misc'] ) ) {
			$cur['misc'] = array_merge( (array) ( $cur['misc'] ?? array() ), $data['misc'] );
		}
		update_option( 'fluentmail-settings', $cur );
		return array( 'saved' => true );
	}
}
