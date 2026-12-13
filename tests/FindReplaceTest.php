<?php
/**
 * Find-and-replace matcher/plan/scope rules (rebuilt fork).
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/find-replace/class-find-replace-matcher.php';
require_once dirname( __DIR__ ) . '/includes/find-replace/class-find-replace-scope.php';
require_once dirname( __DIR__ ) . '/includes/find-replace/class-find-replace-plan.php';

class FindReplaceTest extends \PHPUnit\Framework\TestCase {

	public function test_count_and_replace(): void {
		$this->assertSame( 3, EMCP_Tools_Find_Replace_Matcher::count( 'a a a', 'a' ) );
		list( $out, $n ) = EMCP_Tools_Find_Replace_Matcher::replace( 'hello world hello', 'hello', 'hi' );
		$this->assertSame( 'hi world hi', $out );
		$this->assertSame( 2, $n );
		$this->assertSame( 0, EMCP_Tools_Find_Replace_Matcher::count( 'abc', '' ) );
	}

	public function test_would_add_markup_on_removed_space_joining_tag(): void {
		$before = 'a < b';
		$after  = 'a <b';
		$this->assertTrue( EMCP_Tools_Find_Replace_Matcher::would_add_markup( $before, $after ) );
		$this->assertFalse( EMCP_Tools_Find_Replace_Matcher::would_add_markup( 'Hello world', 'Hello there' ) );
		$this->assertTrue( EMCP_Tools_Find_Replace_Matcher::would_add_markup( 'Hello <b>x</b>', 'Hello x' ) );
	}

	public function test_would_add_shortcode(): void {
		$this->assertTrue( EMCP_Tools_Find_Replace_Matcher::would_add_shortcode( 'plain text', 'plain [gallery] text' ) );
		$this->assertFalse( EMCP_Tools_Find_Replace_Matcher::would_add_shortcode( 'has [gallery]', 'has [gallery] now' ) );
		$this->assertTrue( EMCP_Tools_Find_Replace_Matcher::would_add_shortcode( '[gallery] old', '[gallery] [gallery]' ) );
		$this->assertFalse( EMCP_Tools_Find_Replace_Matcher::would_add_shortcode( 'no codes', 'no codes here' ) );
	}

	public function test_would_add_markup_allows_empty_text_span_and_rejects_attribute_edits(): void {
		$this->assertFalse( EMCP_Tools_Find_Replace_Matcher::would_add_markup( '<b>obsolete</b>', '<b></b>' ) );
		$this->assertTrue( EMCP_Tools_Find_Replace_Matcher::would_add_markup( '<b class="x">PLACEHOLDER</b>', '<b class="x" title="new"></b>' ) );
	}

	public function test_multibyte_excerpt_uses_character_offsets(): void {
		$prefix  = str_repeat( '中', 100 );
		$excerpt = EMCP_Tools_Find_Replace_Matcher::excerpt( $prefix . 'TARGET' . $prefix, 'TARGET', 5 );
		$this->assertStringContainsString( 'TARGET', $excerpt );
	}

	public function test_scope_defaults_and_includes(): void {
		$this->assertSame( 'elementor', EMCP_Tools_Find_Replace_Scope::normalise( 'bogus' ) );
		$this->assertSame( 'elementor', EMCP_Tools_Find_Replace_Scope::normalise( null ) );
		$this->assertTrue( EMCP_Tools_Find_Replace_Scope::includes_post_type( 'elementor', 'page' ) );
		$this->assertFalse( EMCP_Tools_Find_Replace_Scope::includes_post_type( 'elementor', 'elementor_library' ) );
		$this->assertTrue( EMCP_Tools_Find_Replace_Scope::includes_post_type( 'elementor+templates', 'elementor_library' ) );
		$this->assertFalse( EMCP_Tools_Find_Replace_Scope::includes_post_type( 'elementor+templates', 'elementor_global_widget' ) );
		$this->assertTrue( EMCP_Tools_Find_Replace_Scope::includes_post_type( 'all', 'elementor_global_widget' ) );
	}

	public function test_plan_round_trip_and_remaining(): void {
		$id   = EMCP_Tools_Find_Replace_Plan::new_id();
		$this->assertMatchesRegularExpression( '#^[a-f0-9]{32}$#', $id );

		$plan = array(
			'find'    => 'old',
			'replace' => 'new',
			'scope'   => 'elementor',
			'pages'   => array(
				array( 'post_id' => 11, 'occurrences' => 2, 'done' => false ),
				array( 'post_id' => 12, 'occurrences' => 1, 'done' => true ),
			),
			'created' => time(),
		);
		$this->assertTrue( EMCP_Tools_Find_Replace_Plan::store( $id, $plan ) );

		$loaded = EMCP_Tools_Find_Replace_Plan::load( $id );
		$this->assertIsArray( $loaded );
		$this->assertSame( 'old', $loaded['find'] );

		$remaining = EMCP_Tools_Find_Replace_Plan::remaining_pages( $loaded );
		$this->assertCount( 1, $remaining );
		$this->assertSame( 11, $remaining[0]['post_id'] );

		EMCP_Tools_Find_Replace_Plan::delete( $id );
		$this->assertNull( EMCP_Tools_Find_Replace_Plan::load( $id ) );

		// Malformed ids never reach storage.
		$this->assertNull( EMCP_Tools_Find_Replace_Plan::load( '../etc/passwd' ) );
		$this->assertNull( EMCP_Tools_Find_Replace_Plan::load( '' ) );
	}

	public function test_dry_run_rejects_identical_replacement(): void {
		require_once dirname( __DIR__ ) . '/includes/find-replace/class-find-replace.php';
		$result = EMCP_Tools_Find_Replace::dry_run( 'same', 'same' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'replace_same', $result->get_error_code() );

		$empty = EMCP_Tools_Find_Replace::dry_run( '', 'x' );
		$this->assertInstanceOf( \WP_Error::class, $empty );
		$this->assertSame( 'find_empty', $empty->get_error_code() );

		// Leading/trailing whitespace change is NOT identical.
		$ws = EMCP_Tools_Find_Replace::dry_run( 'same', ' same', 'elementor', array() );
		$this->assertIsArray( $ws );
		$this->assertArrayHasKey( 'plan_id', $ws );
	}

	public function test_capture_rejects_empty_observation(): void {
		require_once dirname( __DIR__ ) . '/includes/find-replace/class-find-replace-capture.php';
		$capture = new EMCP_Tools_Find_Replace_Capture();
		$capture->start( 999 );
		$capture->stop();
		$this->assertFalse( $capture->is_ours( '[]', '' ) );
	}
}
