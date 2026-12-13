<?php
/**
 * Oxygen 6 template display conditions helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Oxygen template display conditions.
 */
final class EMCP_Tools_Oxygen_Conditions {

	const META_CONDITIONS = '_oxygen_template_conditions';

	/**
	 * Read template conditions for a post.
	 *
	 * @param int $post_id Template post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_conditions( int $post_id ): array {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, self::META_CONDITIONS, true );
		return is_array( $raw ) ? array_values( $raw ) : array();
	}

	/**
	 * Save template conditions for a post.
	 *
	 * @param int   $post_id    Template post ID.
	 * @param array $conditions Condition rules.
	 * @return bool
	 */
	public static function save_conditions( int $post_id, array $conditions ): bool {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return false;
		}
		return false !== update_post_meta( $post_id, self::META_CONDITIONS, array_values( $conditions ) );
	}
}
