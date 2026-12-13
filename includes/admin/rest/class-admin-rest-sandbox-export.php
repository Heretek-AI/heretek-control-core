<?php
/**
 * Sandbox Export REST controller.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST endpoints for exporting sandbox artifacts as a standalone plugin ZIP.
 */
final class EMCP_Tools_Admin_REST_Sandbox_Export extends EMCP_Tools_Admin_REST_Controller {

	/**
	 * Register Sandbox Export routes.
	 */
	public function register_routes(): void {
		$this->route(
			'sandbox/export',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'get' ),
			)
		);
		$this->route(
			'sandbox/export',
			array(
				'methods'  => 'POST',
				'callback' => array( $this, 'export_zip' ),
			)
		);
	}

	/**
	 * Register the Sandbox Export React screen (`widgets:export`).
	 */
	public static function register_screen(): void {
		EMCP_Tools_Admin_Screens::register(
			'sandbox-export',
			array(
				'script' => 'screen-sandbox-export',
				'tabs'   => array( 'widgets:export' ),
				'when'   => static function (): bool {
					return ! class_exists( 'EMCP_Tools_Plugin_Export_Module' ) || EMCP_Tools_Plugin_Export_Module::is_enabled();
				},
				'boot'   => array( 'EMCP_Tools_Admin_Sandbox_Export_Data', 'payload' ),
			)
		);
	}

	/**
	 * GET /sandbox/export
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get( $request ): WP_REST_Response {
		return new WP_REST_Response( EMCP_Tools_Admin_Sandbox_Export_Data::payload() );
	}

	/**
	 * POST /sandbox/export
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export_zip( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Plugin_Exporter' ) && class_exists( 'EMCP_Tools_Pro_Loader' ) ) {
			$exporter = EMCP_Tools_Pro_Loader::path( 'includes/export/class-plugin-exporter.php' );
			if ( '' !== $exporter ) {
				require_once $exporter;
			}
		}

		$result = EMCP_Tools_Plugin_Exporter::build_zip(
			array(
				'name'           => $request->get_param( 'name' ),
				'slug'           => $request->get_param( 'slug' ),
				'itemIds'        => (array) $request->get_param( 'itemIds' ),
				'includeSecrets' => (bool) $request->get_param( 'includeSecrets' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result );
	}
}
