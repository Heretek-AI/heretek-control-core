<?php
/**
 * WPBakery Page Builder document helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads WPBakery shortcode post content.
 */
final class EMCP_Tools_WPBakery_Document {

	public static function get_content( int $post_id ): string {
		if ( $post_id <= 0 || ! function_exists( 'get_post' ) ) {
			return '';
		}
		$post = get_post( $post_id );
		return is_object( $post ) ? (string) $post->post_content : '';
	}
}
