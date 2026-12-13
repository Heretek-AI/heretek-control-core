<?php
/**
 * Oxygen 6 design system tokens helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads Oxygen global colors, fonts, and spacing tokens.
 */
final class EMCP_Tools_Oxygen_Design {

	const OPTION_DESIGN = 'oxygen_global_settings';

	/**
	 * Read Oxygen design-system tokens.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_tokens(): array {
		$raw = get_option( self::OPTION_DESIGN, array() );
		return is_array( $raw ) ? $raw : array();
	}
}
