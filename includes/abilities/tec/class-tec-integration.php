<?php
/**
 * The Events Calendar MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_TEC_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'tec';
	}

	protected static function plugin_label(): string {
		return 'The Events Calendar';
	}

	public static function tec_active(): bool {
		return class_exists( 'Tribe__Events__Main' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-events', 'list-venues', 'list-organizers' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::tec_active(), defined( 'Tribe__Events__Main::VERSION' ) ? (string) Tribe__Events__Main::VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-events' === $op ) {
			return array( 'events' => self::list_cpt_rows( 'tribe_events', $limit ) );
		}
		if ( 'list-venues' === $op ) {
			return array( 'venues' => self::list_cpt_rows( 'tribe_venue', $limit ) );
		}
		if ( 'list-organizers' === $op ) {
			return array( 'organizers' => self::list_cpt_rows( 'tribe_organizer', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported The Events Calendar read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
