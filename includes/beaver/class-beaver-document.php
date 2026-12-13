<?php
/**
 * Beaver Builder document helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Beaver Builder `_fl_builder_data` layouts.
 */
final class EMCP_Tools_Beaver_Document {

	const META_DATA    = '_fl_builder_data';
	const META_ENABLED = '_fl_builder_enabled';

	public static function get_layout( int $post_id ): array {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, self::META_DATA, true );
		return is_array( $raw ) ? $raw : array();
	}

	public static function save_layout( int $post_id, array $nodes ) {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		update_post_meta( $post_id, self::META_DATA, $nodes );
		update_post_meta( $post_id, self::META_ENABLED, '1' );
		if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'delete_layout_cache_for_post' ) ) {
			FLBuilderModel::delete_layout_cache_for_post( $post_id );
		}
		if ( function_exists( 'do_action' ) ) {
			do_action( 'fl_builder_after_save_layout', $post_id, true, $nodes, array() );
		}
		return $nodes;
	}
}
