<?php
/**
 * WPBakery history helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records WPBakery post content snapshots before writes.
 */
final class EMCP_Tools_WPBakery_History {

	public static function record( int $post_id, string $before_content ): void {
		if ( class_exists( 'EMCP_Tools_Change_Log' ) && method_exists( 'EMCP_Tools_Change_Log', 'record' ) ) {
			EMCP_Tools_Change_Log::record(
				'wpbakery',
				'update-page',
				array( 'post_id' => $post_id, 'before' => $before_content )
			);
		}
	}
}
