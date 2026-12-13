<?php
/**
 * Bricks page tree & template data helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Bricks element trees stored in post meta.
 */
final class EMCP_Tools_Bricks_Tree {

	const META_CONTENT  = '_bricks_page_content_2';
	const META_HEADER   = '_bricks_page_header_2';
	const META_FOOTER   = '_bricks_page_footer_2';
	const OPTION_GLOBAL = '_bricks_global_elements';

	/**
	 * Resolve meta key for a Bricks area.
	 *
	 * @param string $area content|header|footer.
	 * @return string
	 */
	public static function meta_key_for( string $area = 'content' ): string {
		if ( 'header' === $area ) {
			return self::META_HEADER;
		}
		if ( 'footer' === $area ) {
			return self::META_FOOTER;
		}
		return self::META_CONTENT;
	}

	/**
	 * Read Bricks element nodes for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $area    content|header|footer.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_elements( int $post_id, string $area = 'content' ): array {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, self::meta_key_for( $area ), true );
		return is_array( $raw ) ? array_values( $raw ) : array();
	}

	/**
	 * Validate and normalize Bricks element nodes before saving.
	 *
	 * @param array<int, mixed> $elements Raw elements array.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function normalize_elements( array $elements ) {
		$out = array();
		foreach ( $elements as $idx => $node ) {
			if ( ! is_array( $node ) ) {
				return new WP_Error( 'invalid_node', sprintf( 'Bricks element at index %d must be an array.', $idx ), array( 'status' => 400 ) );
			}
			$id   = sanitize_key( (string) ( $node['id'] ?? '' ) );
			$name = sanitize_key( (string) ( $node['name'] ?? '' ) );
			if ( '' === $id || '' === $name ) {
				return new WP_Error( 'invalid_node', sprintf( 'Bricks element at index %d requires id and name.', $idx ), array( 'status' => 400 ) );
			}
			$out[] = array(
				'id'       => $id,
				'name'     => $name,
				'parent'   => (string) ( $node['parent'] ?? '0' ),
				'children' => array_values( array_map( 'strval', (array) ( $node['children'] ?? array() ) ) ),
				'settings' => is_array( $node['settings'] ?? null ) ? $node['settings'] : array(),
			);
		}
		return $out;
	}

	/**
	 * Persist normalized Bricks elements for a post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param array  $elements Raw element nodes.
	 * @param string $area     content|header|footer.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function save_elements( int $post_id, array $elements, string $area = 'content' ) {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$normalized = self::normalize_elements( $elements );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		update_post_meta( $post_id, self::meta_key_for( $area ), $normalized );
		return $normalized;
	}
}
