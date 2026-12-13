<?php
/**
 * FunnelKit graph helper (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_FunnelKit_Graph {

	public static function get_steps( int $funnel_id ): array {
		global $wpdb;
		if ( $funnel_id <= 0 || ! is_object( $wpdb ) || empty( $wpdb->prefix ) ) {
			return array();
		}
		$table = $wpdb->prefix . 'bwf_funnel_steps';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static table name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, type, position FROM `{$table}` WHERE funnel_id = %d ORDER BY position ASC", $funnel_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
