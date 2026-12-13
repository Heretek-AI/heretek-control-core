<?php
/**
 * FluentCRM MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_FluentCRM_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'fluentcrm';
	}

	protected static function plugin_label(): string {
		return 'FluentCRM';
	}

	public static function fluentcrm_active(): bool {
		return defined( 'FLUENTCRM' ) || defined( 'FLUENTCRM_PLUGIN_VERSION' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-contacts', 'list-tags', 'list-lists', 'list-campaigns' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::fluentcrm_active(), defined( 'FLUENTCRM_PLUGIN_VERSION' ) ? (string) FLUENTCRM_PLUGIN_VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-contacts' === $op ) {
			return array( 'contacts' => self::query_table_rows( 'fc_subscribers', $limit ) );
		}
		if ( 'list-tags' === $op ) {
			return array( 'tags' => self::query_table_rows( 'fc_tags', $limit ) );
		}
		if ( 'list-lists' === $op ) {
			return array( 'lists' => self::query_table_rows( 'fc_lists', $limit ) );
		}
		if ( 'list-campaigns' === $op ) {
			return array( 'campaigns' => self::query_table_rows( 'fc_campaigns', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported FluentCRM read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
