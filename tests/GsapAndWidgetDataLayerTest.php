<?php
/**
 * Unit tests for GSAP Animation module/abilities and Widget Data Layer.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

require_once EMCP_TOOLS_DIR . 'includes/class-url-guard.php';
require_once EMCP_TOOLS_DIR . 'includes/gsap/class-gsap-assets.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-gsap-abilities.php';
require_once EMCP_TOOLS_DIR . 'includes/class-widget-query.php';
require_once EMCP_TOOLS_DIR . 'includes/class-shortcode-registry.php';
require_once EMCP_TOOLS_DIR . 'includes/remote/interface-remote-preset.php';
require_once EMCP_TOOLS_DIR . 'includes/remote/class-remote-source.php';
require_once EMCP_TOOLS_DIR . 'includes/remote/class-remote-preset-json.php';
require_once EMCP_TOOLS_DIR . 'includes/remote/class-remote-preset-openweather.php';
require_once EMCP_TOOLS_DIR . 'includes/remote/class-remote-preset-google-reviews.php';
require_once EMCP_TOOLS_DIR . 'includes/remote/class-remote-preset-yelp.php';

/**
 * GSAP + Widget Data Layer tests.
 */
final class GsapAndWidgetDataLayerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( EMCP_Tools_GSAP_Assets::OPTION_SETTINGS );
		EMCP_Tools_Shortcode_Registry::reset_for_tests();
	}

	public function test_gsap_settings_and_read_ability(): void {
		$defaults = EMCP_Tools_GSAP_Assets::get_settings();
		$this->assertTrue( $defaults['respect_reduced_motion'] );
		$this->assertFalse( $defaults['load_globally'] );

		$updated = EMCP_Tools_GSAP_Assets::update_settings(
			array(
				'enabled_plugins'        => array( 'scrolltrigger', 'flip', 'nonexistent' ),
				'respect_reduced_motion' => true,
				'load_globally'          => true,
			)
		);
		$this->assertSame( array( 'scrolltrigger', 'flip' ), $updated['enabled_plugins'] );
		$this->assertTrue( $updated['load_globally'] );

		$abilities = new EMCP_Tools_GSAP_Abilities();
		$setup     = $abilities->execute_read( array( 'operation' => 'get-setup' ) );
		$this->assertIsArray( $setup );
		$this->assertSame( EMCP_Tools_GSAP_Assets::VERSION, $setup['version'] );
		$this->assertContains( 'scrolltrigger', $setup['plugins'] );
	}

	public function test_widget_query_enforces_publish_status_and_blocks_private_meta(): void {
		$args = EMCP_Tools_Widget_Query::build_args(
			array(
				'post_type'      => 'post',
				'post_status'    => 'private',
				'posts_per_page' => 999,
				'orderby'        => 'malicious_sql',
				'tax_query'      => array(
					array( 'taxonomy' => 'category', 'terms' => array( 'news' ) ),
				),
				'meta_query'     => array(
					array( 'key' => ' _emcp_snippet_code', 'value' => 'secret' ),
					array( 'key' => 'featured', 'value' => '1', 'compare' => '=' ),
				),
			)
		);

		$this->assertSame( 'publish', $args['post_status'] );
		$this->assertSame( EMCP_Tools_Widget_Query::MAX_PER_PAGE, $args['posts_per_page'] );
		$this->assertSame( 'date', $args['orderby'] );
		$this->assertSame( 'slug', $args['tax_query'][0]['field'] );
		$this->assertCount( 1, $args['meta_query'] );
		$this->assertSame( 'featured', $args['meta_query'][0]['key'] );
	}

	public function test_shortcode_registry_enforces_allowlist(): void {
		$this->assertTrue( EMCP_Tools_Shortcode_Registry::is_allowed( 'gallery' ) );
		$this->assertFalse( EMCP_Tools_Shortcode_Registry::is_allowed( 'exec_php' ) );
		$this->assertSame( '', EMCP_Tools_Shortcode_Registry::render( 'exec_php' ) );

		EMCP_Tools_Shortcode_Registry::allow( 'custom_pricing' );
		$this->assertTrue( EMCP_Tools_Shortcode_Registry::is_allowed( 'custom_pricing' ) );
	}

	public function test_remote_presets_https_bearer_and_google_errors(): void {
		$json_http = EMCP_Tools_Remote_Source::fetch(
			'json',
			array(
				'url'          => 'http://example.com/data.json',
				'bearer_token' => 'secret-tok',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $json_http );
		$this->assertSame( 'insecure_url', $json_http->get_error_code() );

		$public_resolver = static fn( string $host ): array => array( '142.250.80.10' );
		$denied_http     = static fn(): array => array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"status":"REQUEST_DENIED","error_message":"Invalid key"}',
		);
		$places_err = EMCP_Tools_Remote_Source::fetch(
			'google-reviews',
			array(
				'place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4',
				'api_key'  => 'bad-key',
				'version'  => 'legacy',
			),
			$denied_http,
			$public_resolver
		);
		$this->assertInstanceOf( WP_Error::class, $places_err );
		$this->assertSame( 'google_places_error', $places_err->get_error_code() );
	}

	public function test_remote_source_blocks_ssrf_and_redacts_secrets(): void {
		$this->assertContains( 'json', EMCP_Tools_Remote_Source::all() );
		$this->assertContains( 'openweather', EMCP_Tools_Remote_Source::all() );
		$this->assertContains( 'google-reviews', EMCP_Tools_Remote_Source::all() );
		$this->assertContains( 'yelp', EMCP_Tools_Remote_Source::all() );

		// Loopback / AWS metadata IP must be rejected before HTTP transport runs.
		$called   = false;
		$http_get = static function () use ( &$called ) {
			$called = true;
			return array();
		};
		$res = EMCP_Tools_Remote_Source::fetch(
			'json',
			array( 'url' => 'http://169.254.169.254/latest/meta-data/' ),
			$http_get
		);
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'ssrf_blocked', $res->get_error_code() );
		$this->assertFalse( $called );

		// Secret redaction in error messages.
		$scrubbed = EMCP_Tools_Remote_Source::redact_secrets(
			'Request failed with key super-secret-token-99',
			array( 'super-secret-token-99' )
		);
		$this->assertStringNotContainsString( 'super-secret-token-99', $scrubbed );
		$this->assertStringContainsString( '[REDACTED]', $scrubbed );

		// JSON preset dot-path extraction with public IP resolver stub.
		$public_resolver = static fn( string $host ): array => array( '93.184.216.34' );
		$mock_http       = static fn( string $url, array $args ): array => array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"nested":{"items":[1,2,3]}}',
		);
		$data = EMCP_Tools_Remote_Source::fetch(
			'json',
			array(
				'url'  => 'https://example.com/api/data.json',
				'path' => 'nested.items',
			),
			$mock_http,
			$public_resolver
		);
		$this->assertIsArray( $data );
		$this->assertSame( array( 1, 2, 3 ), $data['data'] );
	}
}
