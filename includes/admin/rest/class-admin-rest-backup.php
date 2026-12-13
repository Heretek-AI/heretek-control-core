<?php
/**
 * Backup & Migrate screen REST controller.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backup & Migrate REST controller.
 */
final class EMCP_Tools_Admin_REST_Backup extends EMCP_Tools_Admin_REST_Controller {

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		$this->route( 'backup', array( 'methods' => 'GET', 'callback' => array( $this, 'get' ) ) );
		$this->route( 'backup/create', array( 'methods' => 'POST', 'callback' => array( $this, 'create' ) ) );
		$this->route( 'backup/restore', array( 'methods' => 'POST', 'callback' => array( $this, 'restore' ) ) );
		$this->route(
			'backup/archive/(?P<name>[A-Za-z0-9._-]+)',
			array(
				'methods'  => 'DELETE',
				'callback' => array( $this, 'delete_archive' ),
			)
		);
		$this->route( 'backup/targets/redeem', array( 'methods' => 'POST', 'callback' => array( $this, 'redeem_target' ) ) );
		$this->route(
			'backup/targets/(?P<id>\d+)',
			array(
				'methods'  => 'DELETE',
				'callback' => array( $this, 'delete_target' ),
			)
		);
		$this->route( 'backup/push', array( 'methods' => 'POST', 'callback' => array( $this, 'push' ) ) );
	}

	/**
	 * Register the Backup & Migrate React screen.
	 */
	public static function register_screen(): void {
		EMCP_Tools_Admin_Screens::register(
			'backup',
			array(
				'script' => 'screen-backup',
				'tabs'   => array( 'migrate' ),
				'boot'   => static function (): array {
					return EMCP_Tools_Admin_Backup_Data::payload();
				},
			)
		);
	}

	/**
	 * List archives, targets, and restore log.
	 */
	public function get() {
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}

	/**
	 * Create a new backup archive.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Packager' ) ) {
			return new WP_Error( 'packager_missing', __( 'Backup packager is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$name = sanitize_file_name( (string) ( $request->get_param( 'name' ) ?? '' ) );
		$type = sanitize_key( (string) ( $request->get_param( 'type' ) ?: 'full' ) );
		$opts = array(
			'include_db'      => in_array( $type, array( 'full', 'db' ), true ),
			'include_files'   => in_array( $type, array( 'full', 'files' ), true ),
			'include_content' => 'content' === $type,
		);
		$res  = EMCP_Tools_Packager::create_archive( $name, $opts );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}

	/**
	 * Restore a backup archive.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function restore( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Restore_Engine' ) ) {
			return new WP_Error( 'restore_missing', __( 'Restore engine is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$filename = sanitize_file_name( (string) $request->get_param( 'filename' ) );
		if ( '' === $filename ) {
			return new WP_Error( 'invalid_filename', __( 'Archive filename is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$res = EMCP_Tools_Restore_Engine::restore( $filename, array( 'confirm' => true ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}

	/**
	 * Delete a backup archive.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_archive( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Packager' ) ) {
			return new WP_Error( 'packager_missing', __( 'Backup packager is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$name = sanitize_file_name( self::route_param( $request, 'name' ) );
		if ( '' === $name || ! EMCP_Tools_Packager::delete_archive( $name ) ) {
			return new WP_Error( 'not_found', __( 'Archive not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}

	/**
	 * Redeem a remote target pairing code.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function redeem_target( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Migrate_Targets' ) ) {
			return new WP_Error( 'targets_missing', __( 'Migrate targets store is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$url   = esc_url_raw( (string) $request->get_param( 'url' ) );
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );
		$label = sanitize_text_field( (string) $request->get_param( 'label' ) );
		$res   = EMCP_Tools_Migrate_Targets::redeem_pairing_code( $url, $code, $label );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}

	/**
	 * Delete a saved migration target.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_target( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Migrate_Targets' ) ) {
			return new WP_Error( 'targets_missing', __( 'Migrate targets store is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$id = (int) self::route_param( $request, 'id' );
		if ( ! EMCP_Tools_Migrate_Targets::delete( $id ) ) {
			return new WP_Error( 'not_found', __( 'Target not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}

	/**
	 * Push a backup archive to a saved target.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function push( $request ) {
		if ( ! class_exists( 'EMCP_Tools_Migration_Engine' ) ) {
			return new WP_Error( 'migration_missing', __( 'Migration engine is unavailable.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		$res = EMCP_Tools_Migration_Engine::push_archive(
			array(
				'target_id' => (int) $request->get_param( 'target_id' ),
				'archive'   => sanitize_file_name( (string) $request->get_param( 'archive' ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( EMCP_Tools_Admin_Backup_Data::payload() );
	}
}
