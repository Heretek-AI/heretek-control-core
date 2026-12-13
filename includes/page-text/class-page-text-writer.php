<?php
/**
 * Safe literal page text writer.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Performs literal text replacements across post content with before-image recording.
 */
final class EMCP_Tools_Page_Text_Writer {

	public static function replace_in_post( int $post_id, string $search, string $replace, bool $dry_run = false ) {
		if ( $post_id <= 0 || '' === $search || ! function_exists( 'get_post' ) ) {
			return new WP_Error( 'invalid_params', __( 'post_id and non-empty search text are required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) ) {
			return new WP_Error( 'not_found', __( 'Post not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		$before  = (string) $post->post_content;
		$count   = 0;
		$updated = str_replace( $search, $replace, $before, $count );
		if ( ! $dry_run && $count > 0 && function_exists( 'wp_update_post' ) ) {
			$slashed = function_exists( 'wp_slash' ) ? wp_slash( $updated ) : $updated;
			$res     = wp_update_post( array( 'ID' => $post_id, 'post_content' => $slashed ), true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			if ( class_exists( 'EMCP_Tools_Page_Text_History' ) ) {
				EMCP_Tools_Page_Text_History::record( $post_id, $before );
			}
		}
		return array(
			'post_id'      => $post_id,
			'replacements' => $count,
			'dry_run'      => $dry_run,
		);
	}
}
