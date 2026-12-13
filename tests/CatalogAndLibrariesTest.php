<?php
/**
 * Unit tests for modular tool catalog registry and self-hosted local libraries.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

require_once EMCP_TOOLS_DIR . 'includes/admin/catalog/class-catalog-registry.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/class-pro-brand-kits.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/class-pro-prompts.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/class-pro-templates.php';

/**
 * Modular catalog & self-hosted library tests.
 */
final class CatalogAndLibrariesTest extends TestCase {

	public function test_catalog_registry_loads_all_domains_without_duplicate_slugs(): void {
		$avail   = static fn( string $method ): bool => false;
		$domains = array(
			'elementor'    => array_keys( emcp_tools_catalog_elementor() ),
			'wordpress'    => array_keys( emcp_tools_catalog_wordpress() ),
			'site-ops'     => array_keys( emcp_tools_catalog_site_ops() ),
			'integrations' => array_keys( emcp_tools_catalog_integrations( $avail, null ) ),
		);
		$seen_cats = array();
		foreach ( $domains as $domain => $cats ) {
			foreach ( $cats as $cat_id ) {
				$this->assertArrayNotHasKey( $cat_id, $seen_cats, "Duplicate category ID '{$cat_id}' in {$domain}" );
				$seen_cats[ $cat_id ] = $domain;
			}
		}

		$notice  = array( 'type' => 'warning', 'message' => 'Spectra notice' );
		$catalog = EMCP_Tools_Catalog_Registry::get_all( $notice );

		$this->assertArrayHasKey( 'query', $catalog );
		$this->assertArrayHasKey( 'gutenberg_blocks', $catalog );
		$this->assertArrayHasKey( 'redirects', $catalog );
		$this->assertArrayHasKey( 'wp_cf7', $catalog );
		$this->assertArrayHasKey( 'seo', $catalog );
		$this->assertArrayHasKey( 'widget_builder', $catalog );

		$seen = array();
		foreach ( $catalog as $cat_id => $category ) {
			$this->assertArrayHasKey( 'platform', $category, "Missing platform in {$cat_id}" );
			$this->assertArrayHasKey( 'label', $category, "Missing label in {$cat_id}" );
			$this->assertArrayHasKey( 'tools', $category, "Missing tools in {$cat_id}" );
			$this->assertIsArray( $category['tools'] );

			foreach ( $category['tools'] as $slug => $tool ) {
				$this->assertArrayNotHasKey( $slug, $seen, "Duplicate catalog slug: {$slug}" );
				$seen[ $slug ] = true;
				$this->assertArrayHasKey( 'label', $tool, "Missing label for {$slug}" );
				$this->assertArrayHasKey( 'description', $tool, "Missing description for {$slug}" );
			}
		}

		$this->assertGreaterThan( 200, count( $seen ) );
	}

	public function test_local_brand_kits_library_loads_without_remote_calls(): void {
		$this->assertTrue( EMCP_Tools_Pro_Brand_Kits::user_has_access() );
		$bundle = EMCP_Tools_Pro_Brand_Kits::get_bundle( true );
		$this->assertIsArray( $bundle );
		$this->assertNotEmpty( $bundle['categories'] );
		$this->assertGreaterThanOrEqual( 50, EMCP_Tools_Pro_Brand_Kits::count_cached_kits() );
	}

	public function test_local_prompts_library_loads_without_remote_calls(): void {
		$this->assertTrue( EMCP_Tools_Pro_Prompts::user_has_access() );
		$bundle = EMCP_Tools_Pro_Prompts::get_bundle( true );
		$this->assertIsArray( $bundle );
		$this->assertNotEmpty( $bundle['categories'] );
		$this->assertGreaterThanOrEqual( 60, EMCP_Tools_Pro_Prompts::cached_count() );
	}

	public function test_local_templates_library_loads_and_finds_template(): void {
		$this->assertTrue( EMCP_Tools_Pro_Templates::user_has_access() );
		$bundle = EMCP_Tools_Pro_Templates::get_bundle( true );
		$this->assertIsArray( $bundle );
		$this->assertNotEmpty( $bundle['categories'] );

		$tpl = EMCP_Tools_Pro_Templates::find_template( 'hero-sections', 'hero-saas-split' );
		$this->assertIsArray( $tpl );
		$this->assertSame( 'SaaS Product Hero', $tpl['title'] );
		$this->assertNotEmpty( $tpl['data'] );
	}
}
