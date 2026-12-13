<?php
/**
 * Divi 5 page tree & builder status helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Divi 5 block-serialized page content.
 */
final class EMCP_Tools_Divi_Tree {

	const META_USE_BUILDER = '_et_pb_use_builder';

	/**
	 * Read Divi page content and builder flag.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_page( int $post_id ) {
		if ( $post_id <= 0 || ! function_exists( 'get_post' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		$use_builder = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, self::META_USE_BUILDER, true ) : '';
		return array(
			'post_id'     => $post_id,
			'use_builder' => ( 'on' === $use_builder ),
			'content'     => (string) $post->post_content,
		);
	}

	/**
	 * Update Divi page content and enable Divi Builder flag.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Divi 5 serialized block markup.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function save_page( int $post_id, string $content ) {
		if ( $post_id <= 0 || ! function_exists( 'wp_update_post' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$res = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $content,
			),
			true
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $post_id, self::META_USE_BUILDER, 'on' );
		}
		return array(
			'post_id'     => $post_id,
			'use_builder' => true,
		);
	}
}
