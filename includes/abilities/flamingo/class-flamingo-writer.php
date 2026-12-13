<?php
/**
 * Flamingo writer helper (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Flamingo_Writer {

	public static function boot(): void {}

	public static function trash_inbound( int $post_id ) {
		if ( $post_id <= 0 || ! function_exists( 'get_post' ) || ! function_exists( 'wp_trash_post' ) ) {
			return new WP_Error( 'invalid_id', __( 'A valid inbound message ID is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post = get_post( $post_id );
		if ( ! is_object( $post ) || 'flamingo_inbound' !== ( $post->post_type ?? '' ) ) {
			return new WP_Error( 'not_found', __( 'Flamingo inbound message not found.', 'emcp-tools' ), array( 'status' => 404 ) );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'delete_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to trash this message.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		$res = wp_trash_post( $post_id );
		return ( false === $res || null === $res ) ? new WP_Error( 'trash_failed', __( 'Could not trash Flamingo message.', 'emcp-tools' ), array( 'status' => 500 ) ) : array( 'trashed' => true, 'id' => $post_id );
	}
}
