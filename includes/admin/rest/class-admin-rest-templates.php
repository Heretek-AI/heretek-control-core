<?php
/**
 * Templates screen REST controller.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST endpoints for the local Templates library.
 */
final class EMCP_Tools_Admin_REST_Templates extends EMCP_Tools_Admin_REST_Controller {

	/**
	 * Register Templates REST routes.
	 */
	public function register_routes(): void {
		$this->route(
			'templates',
			array(
				'methods'  => 'GET',
				'callback' => array( $this, 'get' ),
				'args'     => array(
					'search'   => array( 'type' => 'string', 'default' => '' ),
					'category' => array( 'type' => 'string', 'default' => '' ),
					'page'     => array( 'type' => 'integer', 'default' => 1 ),
				),
			)
		);
		$this->route(
			'templates/apply',
			array(
				'methods'  => 'POST',
				'callback' => array( $this, 'apply' ),
			)
		);
		$this->route(
			'templates/import',
			array(
				'methods'  => 'POST',
				'callback' => array( $this, 'import' ),
			)
		);
	}

	/**
	 * Register the Templates React screen.
	 */
	public static function register_screen(): void {
		EMCP_Tools_Admin_Screens::register(
			'templates',
			array(
				'script' => 'screen-templates',
				'tabs'   => array( 'templates' ),
				'boot'   => static function (): array {
					return ( new EMCP_Tools_Admin_Templates_Data() )->payload();
				},
			)
		);
	}

	/**
	 * GET /templates
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get( $request ): WP_REST_Response {
		return new WP_REST_Response(
			( new EMCP_Tools_Admin_Templates_Data() )->payload(
				array(
					'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
					'category' => sanitize_key( (string) $request->get_param( 'category' ) ),
					'page'     => max( 1, (int) $request->get_param( 'page' ) ),
				)
			)
		);
	}

	/**
	 * POST /templates/apply
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply( $request ) {
		if ( ! EMCP_Tools_Admin_Templates_Data::ensure_pro_templates() ) {
			return new WP_Error( 'templates_unavailable', __( 'Templates service is not available.', 'emcp-tools' ), array( 'status' => 503 ) );
		}

		$category = sanitize_key( (string) $request->get_param( 'category' ) );
		$slug     = sanitize_key( (string) $request->get_param( 'slug' ) );
		$post_id  = (int) $request->get_param( 'postId' );
		$title    = sanitize_text_field( (string) $request->get_param( 'title' ) );

		if ( '' === $category || '' === $slug ) {
			return new WP_Error( 'invalid_template', __( 'Template category and slug are required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$tpl = EMCP_Tools_Pro_Templates::find_template( $category, $slug );
		if ( ! is_array( $tpl ) ) {
			return new WP_Error( 'template_not_found', __( 'Requested template was not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		$is_bricks = 'bricks' === strtolower( (string) ( $tpl['builder'] ?? '' ) );

		if ( $post_id <= 0 && ! $is_bricks ) {
			$default = (string) ( $tpl['title'] ?? $tpl['name'] ?? $slug );
			$post_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_status' => 'draft',
					'post_title'  => '' !== $title ? $title : $default,
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
		}

		$result = EMCP_Tools_Pro_Templates::apply_template( $category, $slug, $post_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$final_post_id = $post_id;
		if ( is_array( $result ) && ! empty( $result['post_id'] ) ) {
			$final_post_id = (int) $result['post_id'];
		}

		return new WP_REST_Response(
			array(
				'postId'  => $final_post_id,
				'editUrl' => $final_post_id > 0 ? get_edit_post_link( $final_post_id, 'raw' ) : '',
				'result'  => $result,
			)
		);
	}

	/**
	 * POST /templates/import
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import( $request ) {
		if ( ! EMCP_Tools_Admin_Templates_Data::ensure_pro_templates() ) {
			return new WP_Error( 'templates_unavailable', __( 'Templates service is not available.', 'emcp-tools' ), array( 'status' => 503 ) );
		}

		$category = sanitize_key( (string) $request->get_param( 'category' ) );
		$slug     = sanitize_key( (string) $request->get_param( 'slug' ) );

		if ( '' === $category || '' === $slug ) {
			return new WP_Error( 'invalid_template', __( 'Template category and slug are required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$result = EMCP_Tools_Pro_Templates::import_to_library( $category, $slug );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'imported' => $result ) );
	}
}
