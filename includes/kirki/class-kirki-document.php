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
		$clean = preg_replace( '/[^A-Za-z0-9_.-]/', '', $key );
		if ( ! is_string( $clean ) || '' === $clean || ! function_exists( 'set_theme_mod' ) ) {
			return false;
		}
		$sanitized = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value;
		set_theme_mod( $clean, $sanitized );
		if ( function_exists( 'get_theme_mod' ) ) {
			return get_theme_mod( $clean ) === $sanitized;
		}
		return true;
	}
}
