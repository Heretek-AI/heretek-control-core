<?php
/**
 * Breakdance page tree helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Breakdance `_breakdance_data` trees.
 */
final class EMCP_Tools_Breakdance_Tree {

	const META_DATA = '_breakdance_data';

	/**
	 * Read decoded Breakdance tree for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public static function get_tree( int $post_id ): array {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, self::META_DATA, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Save Breakdance tree for a post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $tree    Breakdance tree payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function save_tree( int $post_id, array $tree ) {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( ! isset( $tree['root'] ) || ! is_array( $tree['root'] ) ) {
			return new WP_Error( 'invalid_tree', __( 'Breakdance tree must contain a root object.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$encoded = wp_json_encode( $tree );
		if ( false === $encoded ) {
			return new WP_Error( 'encode_failed', __( 'Could not encode Breakdance tree.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		update_post_meta( $post_id, self::META_DATA, $encoded );
		return $tree;
	}
}
