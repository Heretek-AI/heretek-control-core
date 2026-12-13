<?php
/**
 * Kirki Customizer document helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates Kirki theme mods.
 */
final class EMCP_Tools_Kirki_Document {

	public static function get_fields(): array {
		return class_exists( 'Kirki' ) && isset( Kirki::$fields ) && is_array( Kirki::$fields ) ? Kirki::$fields : array();
	}

	public static function get_mods(): array {
		return function_exists( 'get_theme_mods' ) ? (array) get_theme_mods() : array();
	}

	public static function set_mod( string $key, $value ): bool {
		$clean = sanitize_key( $key );
		if ( '' === $clean || ! function_exists( 'set_theme_mod' ) ) {
			return false;
		}
		set_theme_mod( $clean, is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value );
		return true;
	}
}
