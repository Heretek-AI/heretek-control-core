<?php
/**
 * Code Snippets boundary rules (rebuilt fork): would-change, version floor, guard.
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/abilities/code-snippets/class-code-snippets-api.php';
require_once dirname( __DIR__ ) . '/includes/abilities/code-snippets/class-code-snippets-boundary.php';

class CodeSnippetsTest extends \PHPUnit\Framework\TestCase {

	public function test_plain_code_is_unchanged(): void {
		$this->assertFalse( EMCP_Tools_Code_Snippets_Api::code_would_change( 'add_action( "init", "x" );' ) );
		$this->assertFalse( EMCP_Tools_Code_Snippets_Api::code_would_change( '' ) );
	}

	public function test_opener_and_closer_would_change(): void {
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( "<?php echo 1;" ) );
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( "echo 1; ?>" ) );
	}

	public function test_leading_newline_and_fence_would_change(): void {
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( chr( 10 ) . 'echo 1;' ) );
		$fence = '```php' . chr( 10 ) . 'echo 1;' . chr( 10 ) . '```';
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( $fence ) );
		$this->assertSame( 'echo 1;', EMCP_Tools_Code_Snippets_Api::code_would_change_to( $fence ) );
	}

	public function test_style_and_script_wrappers_would_change(): void {
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( '<style>body{}</style>' ) );
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( '<script>alert(1)</script>' ) );
	}

	public function test_inner_markup_is_not_a_wrapper(): void {
		// A script tag in the middle of PHP output is not stripped.
		$this->assertFalse( EMCP_Tools_Code_Snippets_Api::code_would_change( "echo '<script>x</script>';" ) );
	}

	public function test_version_floor_is_same_major_series(): void {
		// supported() reads the live constant; with no plugin loaded it answers true.
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::supported() );
		$this->assertSame( '4.1.1', EMCP_Tools_Code_Snippets_Api::TESTED_VERSION );
	}

	public function test_boundary_flags_foreign_commit_when_not_driver(): void {
		EMCP_Tools_Code_Snippets_Boundary::reset();
		$out = EMCP_Tools_Code_Snippets_Boundary::filter_query( 'COMMIT' );
		$this->assertSame( 'COMMIT', $out );
		$this->assertTrue( EMCP_Tools_Code_Snippets_Boundary::$foreign_end_seen );
	}

	public function test_boundary_ignores_selects(): void {
		EMCP_Tools_Code_Snippets_Boundary::reset();
		EMCP_Tools_Code_Snippets_Boundary::filter_query( 'SELECT * FROM wp_options' );
		$this->assertFalse( EMCP_Tools_Code_Snippets_Boundary::$foreign_end_seen );
	}

	public function test_boundary_flags_start_transaction(): void {
		EMCP_Tools_Code_Snippets_Boundary::reset();
		EMCP_Tools_Code_Snippets_Boundary::filter_query( 'START TRANSACTION' );
		$this->assertTrue( EMCP_Tools_Code_Snippets_Boundary::$foreign_end_seen );
	}

	public function test_short_opener_and_literal_question_mark(): void {
		$this->assertTrue( EMCP_Tools_Code_Snippets_Api::code_would_change( '<? echo 1;' ) );
		$this->assertFalse( EMCP_Tools_Code_Snippets_Api::code_would_change( '?echo 1;' ) );
	}

	public function test_present_distinguishes_active_and_trashed(): void {
		$trashed = EMCP_Tools_Code_Snippets_Api::present( array( 'id' => 1, 'active' => -1 ) );
		$this->assertFalse( $trashed['active'] );
		$this->assertTrue( $trashed['trashed'] );

		$active = EMCP_Tools_Code_Snippets_Api::present( array( 'id' => 2, 'active' => 1 ) );
		$this->assertTrue( $active['active'] );
		$this->assertFalse( $active['trashed'] );
	}
}
