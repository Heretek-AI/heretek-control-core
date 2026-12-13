<?php
/**
 * Skills & Custom Skills REST controller.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Skills REST controller.
 */
final class EMCP_Tools_Admin_REST_Skills extends EMCP_Tools_Admin_REST_Controller {

	/**
	 * Register REST routes.
	 */
	public function register_routes(): void {
		$this->route( 'skills', array( 'methods' => 'GET', 'callback' => array( $this, 'get' ) ) );
		$this->route( 'skills/custom', array( 'methods' => 'POST', 'callback' => array( $this, 'save_custom' ) ) );
		$this->route(
			'skills/custom/(?P<slug>[a-z0-9-]+)',
			array(
				'methods'  => 'DELETE',
				'callback' => array( $this, 'delete_custom' ),
			)
		);
		$this->route(
			'skills/view/(?P<slug>[a-z0-9_/-]+)',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'view' ),
			)
		);
	}

	/**
	 * Register the Skills React screen.
	 */
	public static function register_screen(): void {
		EMCP_Tools_Admin_Screens::register(
			'skills',
			array(
				'script' => 'screen-skills',
				'tabs'   => array( 'skills', 'skills:custom' ),
				'boot'   => static function ( array $context ): array {
					$payload         = EMCP_Tools_Admin_Skills_Data::payload();
					$payload['view'] = (string) ( $context['view'] ?? '' );
					return $payload;
				},
			)
		);
	}

	/**
	 * List bundled and custom skills.
	 */
	public function get() {
		return rest_ensure_response( EMCP_Tools_Admin_Skills_Data::payload() );
	}

	/**
	 * Read full SKILL.md content for preview.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function view( $request ) {
		$slug = trim( (string) self::route_param( $request, 'slug' ) );
		if ( 0 === strpos( $slug, EMCP_Tools_Custom_Skills::SLUG_PREFIX ) ) {
			$custom = EMCP_Tools_Custom_Skills::get( $slug );
			if ( null === $custom ) {
				return new WP_Error( 'not_found', __( 'Custom skill not found.', 'emcp-tools' ), array( 'status' => 404 ) );
			}
			return rest_ensure_response( $custom );
		}

		if ( ! class_exists( 'EMCP_Tools_Skill_Catalog' ) ) {
			return new WP_Error( 'not_found', __( 'Skill catalog unavailable.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		$all = EMCP_Tools_Skill_Catalog::get_all();
		if ( empty( $all[ $slug ] ) || empty( $all[ $slug ]['path'] ) || ! is_readable( $all[ $slug ]['path'] ) ) {
			return new WP_Error( 'not_found', __( 'Skill not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		$item            = $all[ $slug ];
		$item['content'] = (string) file_get_contents( $item['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		unset( $item['path'] );
		return rest_ensure_response( $item );
	}

	/**
	 * Create or update a custom skill.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_custom( $request ) {
		$saved = EMCP_Tools_Custom_Skills::save(
			array(
				'slug'        => (string) $request->get_param( 'slug' ),
				'name'        => (string) $request->get_param( 'name' ),
				'description' => (string) $request->get_param( 'description' ),
				'content'     => (string) $request->get_param( 'content' ),
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return rest_ensure_response( EMCP_Tools_Admin_Skills_Data::payload() );
	}

	/**
	 * Delete a custom skill.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function delete_custom( $request ) {
		$slug = (string) self::route_param( $request, 'slug' );
		if ( ! EMCP_Tools_Custom_Skills::delete( $slug ) ) {
			return new WP_Error( 'not_found', __( 'Custom skill not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( EMCP_Tools_Admin_Skills_Data::payload() );
	}
}
