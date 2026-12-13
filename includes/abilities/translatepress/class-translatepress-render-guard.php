<?php
/**
 * TranslatePress render guard & history helpers.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Translatepress_Render_Guard {

	public static function boot(): void {}

	public static function is_active(): bool {
		return class_exists( 'TRP_Translate_Press' ) || defined( 'TRP_PLUGIN_VERSION' );
	}
}
