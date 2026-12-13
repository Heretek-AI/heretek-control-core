<?php
/**
 * Telemetry gating and Uncode option validation (rebuilt fork).
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/uncode/class-uncode-option-validator.php';
require_once dirname( __DIR__ ) . '/includes/modules/class-telemetry-module.php';

class TelemetryAndUncodeTest extends \PHPUnit\Framework\TestCase {

	// ---------- Uncode validator ----------

	public function test_color_validation(): void {
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate_color( '#fff' ) );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate_color( '#a1b2c3' ) );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate_color( 'rgb(1,2,3)' ) );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate_color( 'rgba(1,2,3,0.5)' ) );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate_color( 'var(--brand)' ) );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate_color( '' ) );
		$bad = EMCP_Tools_Uncode_Option_Validator::validate_color( 'not-a-color!' );
		$this->assertInstanceOf( \WP_Error::class, $bad );
	}

	public function test_number_bounds(): void {
		$setting = array( 'type' => 'number', 'min' => 0, 'max' => 10 );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate( $setting, 5 ) );
		$this->assertInstanceOf( \WP_Error::class, EMCP_Tools_Uncode_Option_Validator::validate( $setting, 11 ) );
		$this->assertInstanceOf( \WP_Error::class, EMCP_Tools_Uncode_Option_Validator::validate( $setting, 'abc' ) );
	}

	public function test_select_choices(): void {
		$setting = array( 'type' => 'select', 'choices' => array( 'a' => 'A', 'b' => 'B' ) );
		$this->assertTrue( EMCP_Tools_Uncode_Option_Validator::validate( $setting, 'a' ) );
		$this->assertInstanceOf( \WP_Error::class, EMCP_Tools_Uncode_Option_Validator::validate( $setting, 'z' ) );
	}

	public function test_unknown_option_refused_in_batch(): void {
		$result = EMCP_Tools_Uncode_Option_Validator::validate_batch(
			array( 'known' => array( 'type' => 'text' ) ),
			array( 'unknown' => 'x' )
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'option_unknown', $result->get_error_code() );
	}

	// ---------- Telemetry ----------

	public function test_local_counter_round_trip(): void {
		EMCP_Tools_Usage_Telemetry::bump_local( 'templates', 'bakery-hero', 'hero-sections' );
		EMCP_Tools_Usage_Telemetry::bump_local( 'templates', 'bakery-hero', 'hero-sections' );
		$this->assertSame( 2, EMCP_Tools_Usage_Telemetry::local_count( 'templates', 'bakery-hero', 'hero-sections' ) );
		$this->assertSame( 0, EMCP_Tools_Usage_Telemetry::local_count( 'templates', 'other', 'hero-sections' ) );
	}

	public function test_record_is_gated_by_module(): void {
		// Module off in the harness (no active-modules option): nothing is sent.
		$GLOBALS['emcp_test']['options']['emcp_tools_active_modules'] = array();
		$this->assertFalse( EMCP_Tools_Telemetry_Module::is_enabled() );
		$this->assertFalse( EMCP_Tools_Usage_Telemetry::record( 'templates', 'optout-slug', 'y' ) );
		// Local counter still records even when outbound telemetry is disabled.
		$this->assertSame( 1, EMCP_Tools_Usage_Telemetry::local_count( 'templates', 'optout-slug', 'y' ) );

		require_once dirname( __DIR__ ) . '/includes/admin/class-pro-usage.php';
		$summary = EMCP_Tools_Pro_Usage::local_summary();
		$this->assertGreaterThanOrEqual( 1, $summary['templates'] );

		$GLOBALS['emcp_test']['options']['emcp_tools_active_modules'] = array( 'usage-telemetry' );
		$this->assertTrue( EMCP_Tools_Telemetry_Module::is_enabled() );
		// wp_remote_post is stubbed/no-op in the harness; record returns true.
		$this->assertTrue( EMCP_Tools_Usage_Telemetry::record( 'templates', 'x', 'y' ) );
	}
}
