<?php
/**
 * Flatsome UX Builder writer.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates Flatsome UX Builder page content.
 */
final class EMCP_Tools_Flatsome_Writer {

	public static function boot(): void {}

	public static function save_content( int $post_id, string $content ) {
		if ( $post_id <= 0 || ! function_exists( 'wp_update_post' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$slashed = function_exists( 'wp_slash' ) ? wp_slash( $content ) : $content;
		$res     = wp_update_post( array( 'ID' => $post_id, 'post_content' => $slashed ), true );
		return is_wp_error( $res ) ? $res : array( 'post_id' => $post_id, 'saved' => true );
	}
}
