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

	public static function record( int $post_id, string $before_content ): void {
		if ( class_exists( 'EMCP_Tools_Change_Log' ) && method_exists( 'EMCP_Tools_Change_Log', 'record' ) ) {
			EMCP_Tools_Change_Log::record( 'page-text', 'replace', array( 'post_id' => $post_id, 'before' => $before_content ) );
		}
	}
}
