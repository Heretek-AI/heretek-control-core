<?php
/**
 * FunnelKit Write MCP ability (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-plugin-integration-base.php';
require_once __DIR__ . '/class-funnelkit-history.php';

final class EMCP_Tools_FunnelKit_Write extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'funnelkit-funnel';
	}

	protected static function plugin_label(): string {
		return 'FunnelKit Funnel';
	}

	public function get_ability_names(): array {
		return array( 'emcp-tools/funnelkit-write' );
	}

	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/funnelkit-write',
			array(
				'label'               => __( 'FunnelKit Write', 'emcp-tools' ),
				'description'         => __( 'Update FunnelKit funnel metadata.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array( 'type' => 'string', 'enum' => array( 'update-funnel-title' ) ),
						'id'        => array( 'type' => 'integer' ),
						'title'     => array( 'type' => 'string' ),
					),
					'required'   => array( 'operation', 'id' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'check_write_permission' ),
				'execute_callback'    => array( $this, 'execute_write' ),
			)
		);
	}

	public static function job_status( $status, $job ) {
		return $status;
	}

	public function execute_write( array $input ) {
		global $wpdb;
		$id    = (int) ( $input['id'] ?? 0 );
		$title = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		if ( $id <= 0 || '' === $title || ! is_object( $wpdb ) ) {
			return new WP_Error( 'invalid_params', __( 'Funnel id and title are required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		EMCP_Tools_FunnelKit_History::record( 'update-funnel-title', array( 'id' => $id, 'title' => $title ) );
		$wpdb->update( $wpdb->prefix . 'bwf_funnels', array( 'title' => $title ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		return array( 'id' => $id, 'title' => $title );
	}
}
