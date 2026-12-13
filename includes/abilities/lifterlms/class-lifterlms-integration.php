<?php
/**
 * LifterLMS MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_LifterLMS_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'lifterlms';
	}

	protected static function plugin_label(): string {
		return 'LifterLMS';
	}

	public static function lifterlms_active(): bool {
		return defined( 'LLMS_VERSION' ) || function_exists( 'llms' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-courses', 'list-memberships' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::lifterlms_active(), defined( 'LLMS_VERSION' ) ? (string) LLMS_VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-courses' === $op ) {
			return array( 'courses' => self::list_cpt_rows( 'course', $limit ) );
		}
		if ( 'list-memberships' === $op ) {
			return array( 'memberships' => self::list_cpt_rows( 'llms_membership', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported LifterLMS read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
