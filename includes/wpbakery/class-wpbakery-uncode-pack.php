<?php
/**
 * WPBakery Uncode shortcode pack metadata.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists Uncode-specific WPBakery shortcodes when active.
 */
final class EMCP_Tools_WPBakery_Uncode_Pack {

	public static function is_active(): bool {
		return 'uncode' === strtolower( (string) ( function_exists( 'get_template' ) ? get_template() : '' ) );
	}
}
