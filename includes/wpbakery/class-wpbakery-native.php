<?php
/**
 * WPBakery native shortcode catalog helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects registered WPBakery shortcodes (`WPBMap`).
 */
final class EMCP_Tools_WPBakery_Native {

	public static function list_shortcodes(): array {
		if ( class_exists( 'WPBMap' ) && method_exists( 'WPBMap', 'getAllShortCodes' ) ) {
			return array_keys( (array) WPBMap::getAllShortCodes() );
		}
		return array();
	}
}
