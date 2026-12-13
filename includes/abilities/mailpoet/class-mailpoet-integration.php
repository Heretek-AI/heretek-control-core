<?php
/**
 * MailPoet MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_MailPoet_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'mailpoet';
	}

	protected static function plugin_label(): string {
		return 'MailPoet';
	}

	public static function mailpoet_active(): bool {
		return class_exists( '\MailPoet\API\API' ) || defined( 'MAILPOET_VERSION' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-lists', 'list-forms', 'list-newsletters' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::mailpoet_active(), defined( 'MAILPOET_VERSION' ) ? (string) MAILPOET_VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-lists' === $op ) {
			return array( 'lists' => self::query_table_rows( 'mailpoet_segments', $limit ) );
		}
		if ( 'list-forms' === $op ) {
			return array( 'forms' => self::query_table_rows( 'mailpoet_forms', $limit ) );
		}
		if ( 'list-newsletters' === $op ) {
			return array( 'newsletters' => self::query_table_rows( 'mailpoet_newsletters', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported MailPoet read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
