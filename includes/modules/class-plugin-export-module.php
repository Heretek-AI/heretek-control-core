<?php
/**
 * Sandbox Plugin Export module (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Sandbox Export as Plugin capability.
 */
final class EMCP_Tools_Plugin_Export_Module extends EMCP_Tools_Module {

	public function id(): string {
		return 'plugin-export';
	}

	public function title(): string {
		return __( 'Sandbox Plugin Export', 'emcp-tools' );
	}

	public function description(): string {
		return __( 'Package active generated widgets, blocks, and PHP snippets into a standalone WordPress plugin ZIP.', 'emcp-tools' );
	}

	public function tier(): string {
		return 'pro';
	}

	public function default_active(): bool {
		return true;
	}

	public function is_available(): bool {
		return class_exists( 'ZipArchive' );
	}

	public static function is_enabled(): bool {
		$active = (array) get_option( self::OPTION_ACTIVE, array() );
		return in_array( 'plugin-export', $active, true ) || ! in_array( 'plugin-export', (array) get_option( 'emcp_tools_disabled_modules', array() ), true );
	}

	public function register(): void {
		$exporter = EMCP_Tools_Pro_Loader::path( 'includes/export/class-plugin-exporter.php' );
		if ( '' !== $exporter ) {
			require_once $exporter;
		}
		if ( is_admin() && class_exists( 'EMCP_Tools_Plugin_Exporter' ) ) {
			add_action( 'admin_post_emcp_tools_download_sandbox_export', array( 'EMCP_Tools_Plugin_Exporter', 'handle_download' ) );
		}
	}
}
