<?php
/**
 * Avada / Fusion Builder page tree helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Avada Fusion Builder shortcode content.
 */
final class EMCP_Tools_Avada_Tree {

	const META_STATUS = 'fusion_builder_status';

	public static function get_page( int $post_id ) {
		if ( $post_id <= 0 || ! function_exists( 'get_post' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		return array(
			'post_id' => $post_id,
			'active'  => 'active' === ( function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, self::META_STATUS, true ) : '' ),
			'content' => (string) $post->post_content,
		);
	}

	public static function save_page( int $post_id, string $content ) {
		if ( $post_id <= 0 || ! function_exists( 'wp_update_post' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$slashed = function_exists( 'wp_slash' ) ? wp_slash( $content ) : $content;
		$res     = wp_update_post( array( 'ID' => $post_id, 'post_content' => $slashed ), true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$active = true;
		if ( function_exists( 'update_post_meta' ) ) {
			$meta_ok = update_post_meta( $post_id, self::META_STATUS, 'active' );
			$active  = false !== $meta_ok || ( function_exists( 'get_post_meta' ) && 'active' === get_post_meta( $post_id, self::META_STATUS, true ) );
		}
		return array( 'post_id' => $post_id, 'active' => $active );
	}
}
