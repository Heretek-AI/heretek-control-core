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

	public static function trash_inbound( int $post_id ) {
		if ( $post_id <= 0 || ! function_exists( 'wp_trash_post' ) ) {
			return new WP_Error( 'invalid_id', __( 'A valid inbound message ID is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$res = wp_trash_post( $post_id );
		return false === $res ? new WP_Error( 'trash_failed', __( 'Could not trash Flamingo message.', 'emcp-tools' ), array( 'status' => 500 ) ) : array( 'trashed' => true, 'id' => $post_id );
	}
}
