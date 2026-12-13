<?php
/**
 * Project Memory screen REST controller.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Memory REST controller.
 */
final class EMCP_Tools_Admin_REST_Memory extends EMCP_Tools_Admin_REST_Controller {

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		$this->route(
			'memory',
			array(
				array(
					'methods'  => 'GET',
					'callback' => array( $this, 'get' ),
				),
				array(
					'methods'  => 'POST',
					'callback' => array( $this, 'create' ),
				),
			)
		);
		$this->route(
			'memory/(?P<id>\d+)',
			array(
				array(
					'methods'  => 'POST',
					'callback' => array( $this, 'update' ),
				),
				array(
					'methods'  => 'DELETE',
					'callback' => array( $this, 'delete' ),
				),
			)
		);
		$this->route(
			'memory/settings',
			array(
				'methods'  => 'POST',
				'callback' => array( $this, 'save_settings' ),
			)
		);
	}

	/**
	 * Register the Memory React screen.
	 */
	public static function register_screen(): void {
		EMCP_Tools_Admin_Screens::register(
			'memory',
			array(
				'script' => 'screen-memory',
				'tabs'   => array( 'memory' ),
				'boot'   => static function (): array {
					return EMCP_Tools_Admin_Memory_Data::payload();
				},
			)
		);
	}

	/**
	 * Return full memory payload.
	 */
	public function get() {
		return rest_ensure_response( EMCP_Tools_Admin_Memory_Data::payload() );
	}

	/**
	 * Create a new approved or pending memory entry.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Memory_Store' ) ) {
			return new WP_Error( 'memory_unavailable', __( 'Project Memory store is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$title = trim( (string) $request->get_param( 'title' ) );
		$body  = trim( (string) $request->get_param( 'body' ) );
		if ( '' === $title || '' === $body ) {
			return new WP_Error( 'invalid_memory', __( 'Title and guidance text are required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$status = 'pending' === $request->get_param( 'status' ) ? 'pending' : 'publish';
		$type   = sanitize_key( (string) ( $request->get_param( 'type' ) ?: 'rule' ) );
		$res    = EMCP_Tools_Memory_Store::instance()->add_guidance(
			array(
				'title'  => $title,
				'body'   => $body,
				'status' => $status,
				'type'   => $type,
				'source' => 'admin',
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( EMCP_Tools_Admin_Memory_Data::payload() );
	}

	/**
	 * Update or approve a memory entry.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Memory_Store' ) ) {
			return new WP_Error( 'memory_unavailable', __( 'Project Memory store is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$id   = (int) self::route_param( $request, 'id' );
		$data = array();
		if ( null !== $request->get_param( 'title' ) ) {
			$data['title'] = (string) $request->get_param( 'title' );
		}
		if ( null !== $request->get_param( 'body' ) ) {
			$data['body'] = (string) $request->get_param( 'body' );
		}
		if ( null !== $request->get_param( 'status' ) ) {
			$status         = (string) $request->get_param( 'status' );
			$data['status'] = in_array( $status, array( 'publish', 'pending' ), true ) ? $status : 'publish';
		}
		if ( null !== $request->get_param( 'type' ) ) {
			$data['type'] = (string) $request->get_param( 'type' );
		}
		if ( ! EMCP_Tools_Memory_Store::instance()->update_guidance( $id, $data ) ) {
			return new WP_Error( 'not_found', __( 'Memory entry not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( EMCP_Tools_Admin_Memory_Data::payload() );
	}

	/**
	 * Delete a memory entry.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Memory_Store' ) ) {
			return new WP_Error( 'memory_unavailable', __( 'Project Memory store is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$id = (int) self::route_param( $request, 'id' );
		if ( ! EMCP_Tools_Memory_Store::reject( $id ) ) {
			return new WP_Error( 'not_found', __( 'Memory entry not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( EMCP_Tools_Admin_Memory_Data::payload() );
	}

	/**
	 * Save memory behavior settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_settings( $request ) {
		if ( null !== $request->get_param( 'auto_summarize' ) ) {
			update_option( 'emcp_tools_memory_auto_summarize', (bool) $request->get_param( 'auto_summarize' ) );
		}
		if ( null !== $request->get_param( 'require_approval' ) ) {
			update_option( 'emcp_tools_memory_require_approval', (bool) $request->get_param( 'require_approval' ) );
		}
		return rest_ensure_response( EMCP_Tools_Admin_Memory_Data::payload() );
	}
}
