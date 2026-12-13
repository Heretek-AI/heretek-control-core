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

	public static function boot(): void {}

	public static function record( int $post_id, string $before_content ): void {
		if ( class_exists( 'EMCP_Tools_Change_Log' ) && method_exists( 'EMCP_Tools_Change_Log', 'record' ) ) {
			EMCP_Tools_Change_Log::record(
				array(
					'type'      => 'wpbakery',
					'action'    => 'update-page',
					'object_id' => $post_id,
					'before'    => $before_content,
				)
			);
		}
	}
}
