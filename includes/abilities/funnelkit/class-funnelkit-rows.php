<?php
/**
 * FunnelKit rows helper (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_FunnelKit_Rows {

	public static function list_funnels( int $limit = 50 ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || empty( $wpdb->prefix ) ) {
			return array();
		}
		$table = $wpdb->prefix . 'bwf_funnels';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static table name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, status FROM `{$table}` LIMIT %d", max( 1, min( 200, $limit ) ) ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
