<?php
/**
 * Bricks template merge rules (rebuilt fork): classes, variables, references.
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/admin/bricks-templates/class-bricks-template-merge.php';
require_once dirname( __DIR__ ) . '/includes/admin/bricks-templates/class-bricks-template-assets.php';

class BricksTemplateTest extends \PHPUnit\Framework\TestCase {

	public function test_existing_class_by_name_is_never_overwritten(): void {
		$site = array(
			array( 'id' => 'site-1', 'name' => 'hero-title', 'settings' => array( 'color' => 'red' ) ),
		);
		$tpl = array(
			array( 'id' => 'tpl-1', 'name' => 'hero-title', 'settings' => array( 'color' => 'blue' ) ),
		);
		$i   = 0;
		$out = EMCP_Tools_Bricks_Template_Merge::merge_classes( $site, $tpl, static function () use ( &$i ) {
			return 'new-' . ( ++$i );
		} );

		$this->assertCount( 1, $out['classes'] );
		$this->assertSame( 'red', $out['classes'][0]['settings']['color'] );
		$this->assertSame( array(), $out['added'] );
		$this->assertSame( array( 'tpl-1' => 'site-1' ), $out['remap'] );
	}

	public function test_new_class_is_adopted_and_remapped(): void {
		$site = array();
		$tpl  = array(
			array( 'id' => 'tpl-9', 'name' => 'card', 'settings' => array() ),
		);
		$out = EMCP_Tools_Bricks_Template_Merge::merge_classes( $site, $tpl, static function () {
			return 'unused';
		} );
		$this->assertSame( array( 'tpl-9' ), $out['added'] );
		$this->assertSame( array( 'tpl-9' => 'tpl-9' ), $out['remap'] );
	}

	public function test_taken_id_gets_fresh_id(): void {
		$site = array(
			array( 'id' => 'shared', 'name' => 'site-class' ),
		);
		$tpl = array(
			array( 'id' => 'shared', 'name' => 'tpl-class' ),
		);
		$out = EMCP_Tools_Bricks_Template_Merge::merge_classes( $site, $tpl, static function () {
			return 'fresh-1';
		} );
		$this->assertSame( array( 'fresh-1' ), $out['added'] );
		$this->assertSame( array( 'shared' => 'fresh-1' ), $out['remap'] );
		$this->assertCount( 2, $out['classes'] );
	}

	public function test_variables_merge_never_overwrites(): void {
		$site = array( array( 'name' => 'brand', 'value' => '#111' ) );
		$tpl  = array(
			array( 'name' => 'brand', 'value' => '#999' ),
			array( 'name' => 'accent', 'value' => '#222' ),
		);
		$out = EMCP_Tools_Bricks_Template_Merge::merge_variables( $site, $tpl );
		$this->assertSame( array( 'accent' ), $out['added'] );
		$this->assertSame( '#111', $out['variables'][0]['value'] );
	}

	public function test_remap_content_replaces_class_refs(): void {
		$tree = array(
			array(
				'id'       => 'e1',
				'elements' => array(
					array( 'id' => 'e2', 'classes' => array( 'tpl-1', 'keep-me' ) ),
				),
			),
		);
		$out = EMCP_Tools_Bricks_Template_Merge::remap_content( $tree, array( 'tpl-1' => 'site-1' ) );
		$this->assertSame( array( 'site-1', 'keep-me' ), $out[0]['elements'][0]['classes'] );
		$this->assertTrue( EMCP_Tools_Bricks_Template_Merge::content_references_class( $out, 'site-1' ) );
		$this->assertFalse( EMCP_Tools_Bricks_Template_Merge::content_references_class( $out, 'tpl-1' ) );
	}

	public function test_variable_reference_detection(): void {
		$this->assertTrue( EMCP_Tools_Bricks_Template_Merge::references_variable( 'color: var(--brand);', 'brand' ) );
		$this->assertTrue( EMCP_Tools_Bricks_Template_Merge::references_variable( ':root{--brand:#111}', 'brand' ) );
		$this->assertFalse( EMCP_Tools_Bricks_Template_Merge::references_variable( 'color: red;', 'brand' ) );
	}

	public function test_demo_image_url_gate(): void {
		$this->assertTrue( EMCP_Tools_Bricks_Template_Assets::is_demo_image_url( 'https://demo.emcptools.com/bricks/wp-content/uploads/2026/a.jpg' ) );
		$this->assertFalse( EMCP_Tools_Bricks_Template_Assets::is_demo_image_url( 'https://example.com/bricks/wp-content/uploads/a.jpg' ) );
		$this->assertFalse( EMCP_Tools_Bricks_Template_Assets::is_demo_image_url( 'https://demo.emcptools.com/other/a.jpg' ) );
		$this->assertFalse( EMCP_Tools_Bricks_Template_Assets::is_demo_image_url( 'https://demo.emcptools.com.evil.com/bricks/wp-content/uploads/a.jpg' ) );
	}

	public function test_svg_with_script_is_refused(): void {
		$tmp = tempnam( sys_get_temp_dir(), 'svg' );
		file_put_contents( $tmp, '<svg><script>alert(1)</script></svg>' );
		$this->assertNull( EMCP_Tools_Bricks_Template_Assets::sanitize_svg_file( $tmp ) );
		@unlink( $tmp );

		$tmp2 = tempnam( sys_get_temp_dir(), 'svg' );
		file_put_contents( $tmp2, '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1"/></svg>' );
		$this->assertSame( $tmp2, EMCP_Tools_Bricks_Template_Assets::sanitize_svg_file( $tmp2 ) );
		@unlink( $tmp2 );
	}

	public function test_remap_and_collect_supports_bricks_css_global_classes(): void {
		require_once dirname( __DIR__ ) . '/includes/admin/bricks-templates/class-bricks-template-history.php';
		$nodes = array(
			array(
				'id'       => 'el1',
				'name'     => 'heading',
				'settings' => array( '_cssGlobalClasses' => array( 'tpl-1', 'keep-2' ) ),
			),
		);
		$remapped = EMCP_Tools_Bricks_Template_Merge::remap_content( $nodes, array( 'tpl-1' => 'site-9' ) );
		$this->assertSame( array( 'site-9', 'keep-2' ), $remapped[0]['settings']['_cssGlobalClasses'] );
		$this->assertTrue( EMCP_Tools_Bricks_Template_Merge::content_references_class( $remapped, 'site-9' ) );

		$used = array();
		EMCP_Tools_Bricks_Template_History::collect_classes( $remapped, $used );
		$this->assertArrayHasKey( 'site-9', $used );
		$this->assertArrayHasKey( 'keep-2', $used );
	}

	public function test_pro_templates_read_template_scopes_by_category_and_skips_missing_slices(): void {
		require_once dirname( __DIR__ ) . '/includes/admin/class-pro-templates.php';
		$manifest = array(
			'version' => 2,
			'index'   => array(
				'categories' => array(
					array( 'slug' => 'cat-a', 'templates' => array( array( 'slug' => 'hero' ) ) ),
					array( 'slug' => 'cat-b', 'templates' => array( array( 'slug' => 'hero' ) ) ),
				),
			),
			'items'   => array(
				'hash-missing' => array( 'emcp_tpl_missing_0' ),
				'hash-a'       => array( 'emcp_tpl_test_a_0' ),
				'hash-b'       => array( 'emcp_tpl_test_b_0' ),
			),
			'lookup'  => array(
				'cat-a' => array( 'hero' => 'hash-a' ),
				'cat-b' => array( 'hero' => 'hash-b' ),
			),
		);
		set_transient( EMCP_Tools_Pro_Templates::STORE_KEY, $manifest, 3600 );
		set_transient( 'emcp_tpl_test_a_0', wp_json_encode( array( 'slug' => 'hero', 'title' => 'Hero A' ) ), 3600 );
		set_transient( 'emcp_tpl_test_b_0', wp_json_encode( array( 'slug' => 'hero', 'title' => 'Hero B' ) ), 3600 );

		$res_b = EMCP_Tools_Pro_Templates::read_template( 'cat-b', 'hero' );
		$this->assertIsArray( $res_b );
		$this->assertSame( 'Hero B', $res_b['title'] );

		delete_transient( EMCP_Tools_Pro_Templates::STORE_KEY );
		delete_transient( 'emcp_tpl_test_a_0' );
		delete_transient( 'emcp_tpl_test_b_0' );
	}
}
