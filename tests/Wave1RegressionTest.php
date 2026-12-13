<?php
/**
 * Regression tests for Wave 1 PR #9 CodeRabbit remediation.
 *
 * @package EMCP_Tools\Tests
 */

namespace EMCP_Tools\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-pro-loader.php';
require_once dirname( __DIR__ ) . '/includes/class-php-snippet-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-schema-head.php';
require_once dirname( __DIR__ ) . '/includes/abilities/class-uncode-integration.php';

final class Wave1RegressionTest extends TestCase {

	public function test_pro_loader_wire_runtime_hooks_does_not_call_nonexistent_sitekit_boot(): void {
		require_once dirname( __DIR__ ) . '/includes/abilities/sitekit/class-sitekit-search-console-api.php';
		$this->assertFalse( method_exists( \EMCP_Tools_Sitekit_Search_Console_Api::class, 'boot' ) );
		$src = file_get_contents( dirname( __DIR__ ) . '/includes/class-pro-loader.php' );
		$this->assertStringNotContainsString( 'EMCP_Tools_Sitekit_Search_Console_Api::boot()', (string) $src );
	}

	public function test_uncode_integration_implements_theme_interface_methods(): void {
		$uncode = new \EMCP_Tools_Uncode_Integration();
		$this->assertSame( 'uncode', $uncode->id() );
		$this->assertIsBool( $uncode->is_available() );
	}

	public function test_php_snippet_validator_detects_blocked_callback_after_curly_interpolation(): void {
		$code   = '$x = "id"; array_filter(["{$x}"], "system");';
		$result = \EMCP_Tools_PHP_Snippet_Validator::validate( $code );
		$this->assertFalse( $result['safe'], 'Blocked callback after {$x} interpolation must be rejected.' );
	}

	public function test_schema_head_escapes_script_closing_tag(): void {
		$src = file_get_contents( dirname( __DIR__ ) . '/includes/class-schema-head.php' );
		$this->assertStringContainsString( 'JSON_HEX_TAG', (string) $src );
	}

	public function test_admin_body_class_passes_mfold_argument(): void {
		$src = file_get_contents( dirname( __DIR__ ) . '/includes/admin/class-admin.php' );
		$this->assertStringContainsString( "EMCP_Tools_Admin_Frame::body_class( \$classes, (string) get_user_setting( 'mfold', '' ) )", (string) $src );
	}
}
