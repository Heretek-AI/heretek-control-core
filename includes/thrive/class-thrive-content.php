<?php
/**
 * Thrive Architect content helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Thrive Architect (`tve_updated_post`) content.
 */
final class EMCP_Tools_Thrive_Content {

	const META_UPDATED = 'tve_updated_post';

	public static function get_content( int $post_id ): string {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return '';
		}
		return (string) get_post_meta( $post_id, self::META_UPDATED, true );
	}

	public static function save_content( int $post_id, string $html ) {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$slashed = function_exists( 'wp_slash' ) ? wp_slash( $html ) : $html;
		update_post_meta( $post_id, self::META_UPDATED, $slashed );
		return array( 'post_id' => $post_id, 'saved' => true );
	}
}
