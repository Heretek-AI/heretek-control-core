<?php
/**
 * Polylang sync guard & history helpers.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Polylang_Sync_Guard {

	public static function boot(): void {}

	public static function is_active(): bool {
		return function_exists( 'pll_languages_list' ) || defined( 'POLYLANG_VERSION' );
	}
}
