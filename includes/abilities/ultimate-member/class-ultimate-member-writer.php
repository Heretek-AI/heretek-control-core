<?php
/**
 * Ultimate Member writer helper (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Ultimate_Member_Writer {

	public static function boot(): void {}

	public static function update_options( array $updates ): array {
		$cur = (array) get_option( 'um_options', array() );
		foreach ( $updates as $k => $v ) {
			$key = sanitize_key( (string) $k );
			if ( '' !== $key ) {
				$cur[ $key ] = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : $v;
			}
		}
		update_option( 'um_options', $cur );
		return $cur;
	}
}
