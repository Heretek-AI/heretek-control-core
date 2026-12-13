<?php
/**
 * Remote data preset interface for generated widgets.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract for remote API presets consumed by EMCP_Tools_Remote_Source.
 */
interface EMCP_Tools_Remote_Preset {

	/**
	 * Unique preset identifier (e.g. 'json', 'openweather', 'google-reviews', 'yelp').
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Build an HTTP GET request descriptor: { url, headers, secret_values }.
	 *
	 * @param array<string, mixed> $config Caller configuration.
	 * @return array<string, mixed>|WP_Error
	 */
	public function build_request( array $config );

	/**
	 * Normalize decoded JSON response into a stable widget-friendly array or WP_Error.
	 *
	 * @param array<string, mixed> $raw    Decoded JSON body.
	 * @param array<string, mixed> $config Caller configuration.
	 * @return array<string, mixed>|WP_Error
	 */
	public function normalize( array $raw, array $config );
}
