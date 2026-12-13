<?php
/**
 * Page text history owner.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers Page Text undo support with History.
 */
final class EMCP_Tools_Page_Text_History {

	public static function boot(): void {}

	public static function record( int $post_id, string $before_content ): void {
		if ( class_exists( 'EMCP_Tools_Change_Log' ) && method_exists( 'EMCP_Tools_Change_Log', 'record' ) ) {
			EMCP_Tools_Change_Log::record(
				array(
					'type'      => 'page-text',
					'action'    => 'replace',
					'object_id' => $post_id,
					'before'    => $before_content,
				)
			);
		}
	}
}
