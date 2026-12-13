<?php
/**
 * TutorLMS MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';

final class EMCP_Tools_Tutor_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'tutor';
	}

	protected static function plugin_label(): string {
		return 'Tutor LMS';
	}

	public static function tutor_active(): bool {
		return defined( 'TUTOR_VERSION' ) || function_exists( 'tutor' );
	}

	public function register(): void {
		$this->register_plugin_tools( array( 'get-setup', 'list-courses', 'list-lessons' ), array() );
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::tutor_active(), defined( 'TUTOR_VERSION' ) ? (string) TUTOR_VERSION : '' );
		}
		$limit = (int) ( $input['limit'] ?? 50 );
		if ( 'list-courses' === $op ) {
			return array( 'courses' => self::list_cpt_rows( 'courses', $limit ) );
		}
		if ( 'list-lessons' === $op ) {
			return array( 'lessons' => self::list_cpt_rows( 'lesson', $limit ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Tutor LMS read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
