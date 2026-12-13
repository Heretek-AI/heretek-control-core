<?php
/**
 * Oxygen 6 responsive classes & stylesheets helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Oxygen 6 global classes.
 */
final class EMCP_Tools_Oxygen_Styles {

	const OPTION_CLASSES = 'oxygen_classes';

	/**
	 * Read all Oxygen global classes.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_classes(): array {
		$raw = get_option( self::OPTION_CLASSES, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Save Oxygen global classes.
	 *
	 * @param array<string, mixed> $classes Classes map.
	 * @return array<string, mixed>
	 */
	public static function save_classes( array $classes ): array {
		update_option( self::OPTION_CLASSES, $classes );
		return $classes;
	}
}
