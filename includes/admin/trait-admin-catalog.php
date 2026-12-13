<?php
/**
 * Curated tool metadata for the Tools admin screen.
 *
 * Internal implementation of EMCP_Tools_Admin; loaded by class-admin.php.
 * Delegates to EMCP_Tools_Catalog_Registry so domain catalogs stay modular.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/catalog/class-catalog-registry.php';

/**
 * Curated tool metadata for the Tools admin screen.
 */
trait EMCP_Tools_Admin_Catalog_Trait {

	/**
	 * The curated admin tool catalog: every tool grouped by category with its
	 * label, description, and badges for the Tools admin screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array> Grouped tools.
	 */
	private function get_tool_catalog(): array {
		return EMCP_Tools_Catalog_Registry::get_all(
			self::spectra_file_generation_notice(),
			static fn( string $method ): bool => method_exists( self::class, $method ) ? (bool) self::$method() : false
		);
	}
}
