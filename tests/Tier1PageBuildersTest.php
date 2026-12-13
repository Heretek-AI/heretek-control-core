<?php
/**
 * Unit tests for Tier 1 Page Builder integrations (Bricks, Breakdance, Divi, Oxygen).
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

require_once EMCP_TOOLS_DIR . 'includes/abilities/class-bricks-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-breakdance-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-divi-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-oxygen-integration.php';

/**
 * Tier 1 Page Builders tests.
 */
final class Tier1PageBuildersTest extends TestCase {

	public function test_bricks_tree_normalization_and_catalog(): void {
		$normalized = EMCP_Tools_Bricks_Tree::normalize_elements(
			array(
				array(
					'id'       => 'abc123',
					'name'     => 'section',
					'parent'   => '0',
					'children' => array( 'def456' ),
					'settings' => array( 'padding' => '40px' ),
				),
			)
		);
		$this->assertIsArray( $normalized );
		$this->assertCount( 1, $normalized );
		$this->assertSame( 'section', $normalized[0]['name'] );

		$invalid = EMCP_Tools_Bricks_Tree::normalize_elements( array( array( 'name' => 'section' ) ) );
		$this->assertInstanceOf( WP_Error::class, $invalid );

		$cats = EMCP_Tools_Bricks_Integration::admin_categories();
		$this->assertArrayHasKey( 'bricks', $cats );
		$this->assertArrayHasKey( 'emcp-tools/bricks-read', $cats['bricks']['tools'] );
		$this->assertArrayHasKey( 'emcp-tools/bricks-write', $cats['bricks']['tools'] );
	}

	public function test_breakdance_divi_and_oxygen_catalog_and_context(): void {
		$bd = new EMCP_Tools_Breakdance_Integration();
		$this->assertSame( array( 'emcp-tools/breakdance-read', 'emcp-tools/breakdance-write' ), $bd->get_ability_names() );
		$bd_ctx = $bd->execute_read( array( 'operation' => 'get-context' ) );
		$this->assertSame( EMCP_Tools_Breakdance_Integration::MIN_VERSION, $bd_ctx['min_version'] );
		$this->assertArrayHasKey( 'breakdance', EMCP_Tools_Breakdance_Integration::admin_categories() );

		$divi = new EMCP_Tools_Divi_Integration();
		$this->assertSame( array( 'emcp-tools/divi-read', 'emcp-tools/divi-write' ), $divi->get_ability_names() );
		$divi_ctx = $divi->execute_read( array( 'operation' => 'get-context' ) );
		$this->assertSame( EMCP_Tools_Divi_Integration::MIN_VERSION, $divi_ctx['min_version'] );
		$this->assertArrayHasKey( 'divi', EMCP_Tools_Divi_Integration::admin_categories() );

		$oxy = new EMCP_Tools_Oxygen_Integration();
		$this->assertSame( array( 'emcp-tools/oxygen-read', 'emcp-tools/oxygen-write' ), $oxy->get_ability_names() );
		$oxy_ctx = $oxy->execute_read( array( 'operation' => 'get-context' ) );
		$this->assertSame( EMCP_Tools_Oxygen_Integration::MIN_VERSION, $oxy_ctx['min_version'] );
		$this->assertArrayHasKey( 'oxygen', EMCP_Tools_Oxygen_Integration::admin_categories() );
	}
}
