<?php
/**
 * Site Kit Search Console (rebuilt fork): validation, allowlist, batch keys, scrubbing.
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/abilities/sitekit/class-sitekit-search-console-api.php';

class Fake_Sitekit_SC_Driver implements EMCP_Tools_Sitekit_SC_Driver {
	public $report_calls  = array();
	public $batch_calls   = array();
	public $report_result = array();
	public $batch_result  = array();

	public function report( string $property, array $report ) {
		$this->report_calls[] = array( $property, $report );
		return $this->report_result;
	}

	public function batch( string $property, array $reports ) {
		$this->batch_calls[] = array( $property, $reports );
		return $this->batch_result;
	}
}

class SitekitSearchConsoleTest extends \PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		parent::setUp();
		EMCP_Tools_Sitekit_Search_Console_Api::use_driver( new Fake_Sitekit_SC_Driver() );
	}

	protected function tearDown(): void {
		EMCP_Tools_Sitekit_Search_Console_Api::use_driver( null );
		parent::tearDown();
	}

	public function test_invalid_date_is_refused_not_shifted(): void {
		$result = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array( 'start_date' => 'not-a-date', 'end_date' => '2026-12-01' )
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'search_console_date_invalid', $result->get_error_code() );
	}

	public function test_missing_date_is_refused(): void {
		$result = EMCP_Tools_Sitekit_Search_Console_Api::validate_report( array( 'start_date' => '2026-12-01' ) );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'search_console_date_required', $result->get_error_code() );
	}

	public function test_end_before_start_is_refused(): void {
		$result = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array( 'start_date' => '2026-12-02', 'end_date' => '2026-12-01' )
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'search_console_date_range', $result->get_error_code() );
	}

	public function test_unknown_dimension_is_refused(): void {
		$result = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array(
				'start_date'  => '2026-12-01',
				'end_date'    => '2026-12-02',
				'dimensions'  => array( 'bogus' ),
			)
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'search_console_dimension_unknown', $result->get_error_code() );
	}

	public function test_valid_report_normalises(): void {
		$report = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array(
				'start_date' => '2026-11-01',
				'end_date'   => '2026-11-30',
				'dimensions' => array( 'query', 'page' ),
				'row_limit'  => 50,
			)
		);
		$this->assertIsArray( $report );
		$this->assertSame( '2026-11-01', $report['startDate'] );
		$this->assertSame( array( 'query', 'page' ), $report['dimensions'] );
		$this->assertSame( 50, $report['rowLimit'] );
	}

	public function test_allowlist_only_two_datapoints(): void {
		// The native driver must reference only the two sanctioned datapoints.
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/abilities/sitekit/class-sitekit-search-console-api.php' );
		$this->assertStringContainsString( "get_data( 'searchanalytics'", $source );
		$this->assertStringContainsString( "set_data( 'searchanalytics-batch'", $source );
		// No other get_data/set_data datapoint strings.
		preg_match_all( "/(?:get_data|set_data)\\(\\s*'([^']+)'/", $source, $m );
		$points = array_unique( $m[1] );
		$this->assertSame( array( 'searchanalytics', 'searchanalytics-batch' ), $points );
	}

	public function test_batch_keys_are_r1_to_r5_with_identifiers(): void {
		$driver                 = new Fake_Sitekit_SC_Driver();
		$driver->batch_result   = array(
			'r1' => array( array( 'keys' => array( '2026-12-01' ), 'clicks' => 3 ) ),
			'r2' => array( array( 'keys' => array( '2026-12-02' ), 'clicks' => 4 ) ),
		);
		EMCP_Tools_Sitekit_Search_Console_Api::use_driver( $driver );

		$base = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array( 'start_date' => '2026-12-01', 'end_date' => '2026-12-02' )
		);
		$result = EMCP_Tools_Sitekit_Search_Console_Api::run_batch( 'sc-domain:example.com', array( $base, $base ), 1 );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $driver->batch_calls );
		$sent = $driver->batch_calls[0][1];
		$this->assertSame( array( 'r1', 'r2' ), array_keys( $sent ) );
		$this->assertSame( 'r1', $sent['r1']['identifier'] );
		$this->assertSame( 'r2', $sent['r2']['identifier'] );
	}

	public function test_batch_over_five_is_refused(): void {
		$base   = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array( 'start_date' => '2026-12-01', 'end_date' => '2026-12-02' )
		);
		$result = EMCP_Tools_Sitekit_Search_Console_Api::run_batch(
			'sc-domain:example.com',
			array_fill( 0, 6, $base ),
			1
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'search_console_batch_too_large', $result->get_error_code() );
	}

	public function test_scrub_error_hides_uri_for_non_400(): void {
		$error  = new \WP_Error(
			'transport',
			'Transport failed at https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aexample.com/searchAnalytics/query',
			array( 'status' => 500 )
		);
		$scrubbed = EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $error );
		$this->assertStringNotContainsString( 'googleapis.com', $scrubbed->get_error_message() );
		$this->assertStringNotContainsString( 'example.com/searchAnalytics', $scrubbed->get_error_message() );
	}

	public function test_scrub_error_forwards_400_text_without_urls(): void {
		$error    = new \WP_Error(
			'bad',
			'Invalid dimension at https://example.com/secret?x=1 no data',
			array( 'status' => 400 )
		);
		$scrubbed = EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $error );
		$this->assertStringNotContainsString( 'example.com/secret', $scrubbed->get_error_message() );
		$this->assertStringContainsString( 'Invalid dimension', $scrubbed->get_error_message() );
	}

	public function test_quota_detection(): void {
		$quota = new \WP_Error( 'x', 'Quota exceeded for quota metric', array( 'status' => 403 ) );
		$this->assertTrue( EMCP_Tools_Sitekit_Search_Console_Api::is_quota_error( $quota ) );

		$perm = new \WP_Error( 'x', 'User does not have sufficient permission', array( 'status' => 403 ) );
		$this->assertFalse( EMCP_Tools_Sitekit_Search_Console_Api::is_quota_error( $perm ) );
	}

	public function test_unsupported_query_filter_is_refused(): void {
		$res = EMCP_Tools_Sitekit_Search_Console_Api::validate_report(
			array(
				'start_date' => '2026-12-01',
				'end_date'   => '2026-12-02',
				'filters'    => array( array( 'dimension' => 'query', 'operator' => 'equals', 'expression' => 'shoes' ) ),
			)
		);
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'search_console_filter_unsupported', $res->get_error_code() );
	}

	public function test_scrub_error_preserves_already_scrubbed_errors(): void {
		$err = new \WP_Error( 'search_console_backoff', 'Rate limited', array( 'retry_after' => 120 ) );
		$out = EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $err );
		$this->assertSame( 'search_console_backoff', $out->get_error_code() );
		$this->assertSame( array( 'retry_after' => 120 ), $out->get_error_data() );
	}
}
