<?php
/**
 * Divi theme options helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and updates `et_divi` theme options.
 */
final class EMCP_Tools_Divi_Settings {

	const OPTION_KEY = 'et_divi';

	/**
	 * Read Divi theme options.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		return (array) get_option( self::OPTION_KEY, array() );
	}

	/**
	 * Merge sanitized option updates into `et_divi`.
	 *
	 * @param array<string, mixed> $updates Key/value pairs to update.
	 * @return array<string, mixed>
	 */
	public static function update( array $updates ): array {
		$current = self::get_all();
		foreach ( $updates as $k => $v ) {
			$key = sanitize_key( (string) $k );
			if ( '' === $key ) {
				continue;
			}
			$current[ $key ] = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : $v;
		}
		update_option( self::OPTION_KEY, $current );
		return $current;
	}
}
