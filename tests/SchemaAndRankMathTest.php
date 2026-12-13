<?php
/**
 * Schema head/inspector, VacationRental builder, RankMath redirect rules/fixes.
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/class-schema-inspector.php';
require_once dirname( __DIR__ ) . '/includes/abilities/seo/class-seo-integration.php';
require_once dirname( __DIR__ ) . '/includes/abilities/seo/class-rankmath-redirects.php';
require_once dirname( __DIR__ ) . '/includes/abilities/seo/class-rankmath-integration.php';
require_once dirname( __DIR__ ) . '/includes/abilities/class-seo-abilities.php';

class SchemaAndRankMathTest extends \PHPUnit\Framework\TestCase {

	// ---------- Inspector ----------

	public function test_extract_finds_types_and_rating(): void {
		$html = '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"X","aggregateRating":{"@type":"AggregateRating","ratingValue":"4.5"}}</script>';
		$blocks = EMCP_Tools_Schema_Inspector::extract_blocks( $html );
		$this->assertCount( 1, $blocks );
		$this->assertContains( 'Product', $blocks[0]['types'] );
		$this->assertContains( 'AggregateRating', $blocks[0]['types'] );
		$this->assertTrue( $blocks[0]['has_rating'] );
		$this->assertTrue( $blocks[0]['valid'] );
	}

	public function test_graph_types_collected(): void {
		$json   = '{"@context":"https://schema.org","@graph":[{"@type":"WebSite"},{"@type":"Article"}]}';
		$block  = EMCP_Tools_Schema_Inspector::block_from_json( $json );
		$this->assertContains( 'WebSite', $block['types'] );
		$this->assertContains( 'Article', $block['types'] );
	}

	public function test_invalid_json_is_reported_not_thrown(): void {
		$block = EMCP_Tools_Schema_Inspector::block_from_json( '{oops' );
		$this->assertFalse( $block['valid'] );
		$this->assertSame( array(), $block['types'] );
	}

	public function test_duplicate_detection(): void {
		$blocks = array(
			array( 'types' => array( 'LocalBusiness' ), 'has_rating' => false ),
		);
		$this->assertTrue( EMCP_Tools_Schema_Inspector::has_duplicate( $blocks, 'LocalBusiness' ) );
		$this->assertFalse( EMCP_Tools_Schema_Inspector::has_duplicate( $blocks, 'Article' ) );

		$rated = array(
			array( 'types' => array( 'Product' ), 'has_rating' => true ),
		);
		$this->assertTrue( EMCP_Tools_Schema_Inspector::has_duplicate( $rated, 'AggregateRating' ) );
	}

	// ---------- VacationRental builder ----------

	private function extracted_stub(): array {
		return array(
			'headings' => array( array( 'level' => 1, 'text' => 'Beach House' ) ),
		);
	}

	private function seo_stub(): array {
		return array( 'title' => 'Beach House', 'description' => 'A house.', 'canonical' => 'https://example.com/beach-house/' );
	}

	public function test_vacation_rental_lists_missing_required_fields(): void {
		$result = EMCP_Tools_Seo_Abilities::build_jsonld(
			'VacationRental',
			$this->extracted_stub(),
			$this->seo_stub(),
			array( 'name' => 'Beach House' ),
			array(),
			'https://example.com/beach-house/'
		);
		$this->assertSame( 'VacationRental', $result['detected_type'] );
		$notes = implode( ' ', $result['notes'] );
		$this->assertStringContainsString( 'identifier', $notes );
		$this->assertStringContainsString( 'images', $notes );
		$this->assertStringContainsString( 'occupancy', $notes );
		$decoded = json_decode( $result['jsonld'], true );
		$this->assertSame( 'VacationRental', $decoded['@type'] );
	}

	public function test_vacation_rental_complete_has_no_missing_note(): void {
		$images = array();
		for ( $i = 1; $i <= 8; $i++ ) {
			$images[] = 'https://example.com/img' . $i . '.jpg';
		}
		$result = EMCP_Tools_Seo_Abilities::build_jsonld(
			'VacationRental',
			$this->extracted_stub(),
			$this->seo_stub(),
			array(
				'name'      => 'Beach House',
				'identifier' => 'BH-001',
				'images'    => $images,
				'latitude'  => 25.76170,
				'longitude' => -80.19180,
				'occupancy' => 6,
				'bedrooms'  => 3,
			),
			array(),
			'https://example.com/beach-house/'
		);
		$notes = implode( ' ', $result['notes'] );
		$this->assertStringNotContainsString( 'missing required fields', $notes );
		$decoded = json_decode( $result['jsonld'], true );
		$this->assertSame( 8, count( $decoded['image'] ) );
		$this->assertSame( 25.7617, $decoded['geo']['latitude'] );
		$this->assertSame( 6, $decoded['containsPlace']['occupancy']['value'] );
	}

	// ---------- RankMath redirects (pure rules) ----------

	public function test_self_redirect_refused(): void {
		$sources = array( array( 'pattern' => '/old-page/', 'type' => 'exact' ) );
		$this->assertTrue( EMCP_Tools_RankMath_Integration::rm_is_self_redirect( $sources, '/old-page' ) );
		$this->assertFalse( EMCP_Tools_RankMath_Integration::rm_is_self_redirect( $sources, '/new-page' ) );

		$valid = EMCP_Tools_RankMath_Integration::rm_validate_redirect( $sources, '/old-page', 301 );
		$this->assertInstanceOf( \WP_Error::class, $valid );
		$this->assertSame( 'redirect_loop', $valid->get_error_code() );
	}

	public function test_bad_code_refused(): void {
		$valid = EMCP_Tools_RankMath_Integration::rm_validate_redirect(
			array( array( 'pattern' => '/a', 'type' => 'exact' ) ),
			'/b',
			200
		);
		$this->assertInstanceOf( \WP_Error::class, $valid );
		$this->assertSame( 'redirect_code_invalid', $valid->get_error_code() );
	}

	public function test_unknown_source_type_refused(): void {
		$valid = EMCP_Tools_RankMath_Integration::rm_validate_redirect(
			array( array( 'pattern' => '/a', 'type' => 'fuzzy' ) ),
			'/b',
			301
		);
		$this->assertInstanceOf( \WP_Error::class, $valid );
		$this->assertSame( 'redirect_source_type_invalid', $valid->get_error_code() );
	}

	public function test_conflict_finds_overlapping_source_and_skips_self(): void {
		$existing = array(
			array(
				'id'      => 41,
				'sources' => array( array( 'pattern' => '/taken', 'type' => 'exact' ) ),
			),
			array(
				'id'      => 42,
				'sources' => array( array( 'pattern' => '/mine', 'type' => 'exact' ) ),
			),
		);

		$new = array( array( 'pattern' => '/taken/', 'type' => 'exact' ) );
		$this->assertSame( 41, EMCP_Tools_RankMath_Integration::rm_find_conflict( $new, $existing ) );

		$mine = array( array( 'pattern' => '/mine', 'type' => 'exact' ) );
		$this->assertNull( EMCP_Tools_RankMath_Integration::rm_find_conflict( $mine, $existing, 42 ) );
		$this->assertSame( 42, EMCP_Tools_RankMath_Integration::rm_find_conflict( $mine, $existing ) );

		$fresh = array( array( 'pattern' => '/brand-new', 'type' => 'exact' ) );
		$this->assertNull( EMCP_Tools_RankMath_Integration::rm_find_conflict( $fresh, $existing ) );
	}

	public function test_rankmath_serialized_sources_and_comparison_mapping(): void {
		$sources = array(
			array( 'pattern' => '/blog/', 'type' => 'startswith' ),
			array( 'pattern' => '.html', 'type' => 'endswith' ),
		);
		$encoded = EMCP_Tools_RankMath_Integration::rm_encode_sources( $sources );
		$this->assertStringContainsString( 'comparison', $encoded );
		$this->assertStringContainsString( 'start', $encoded );

		$decoded = EMCP_Tools_RankMath_Integration::rm_decode_sources( $encoded );
		$this->assertSame( 'startswith', $decoded[0]['type'] );
		$this->assertSame( 'endswith', $decoded[1]['type'] );

		// Raw serialized DB row triggers conflict detection.
		$existing = array( array( 'id' => 77, 'sources' => $encoded ) );
		$this->assertSame( 77, EMCP_Tools_RankMath_Integration::rm_find_conflict( array( array( 'pattern' => '/blog', 'type' => 'startswith' ) ), $existing ) );
		$this->assertSame( 'trashed', EMCP_Tools_RankMath_Integration::RM_REDIRECT_TRASHED );
	}
}
