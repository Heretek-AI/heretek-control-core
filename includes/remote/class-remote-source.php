<?php
/**
 * SSRF-guarded, transient-cached remote data source for generated widgets.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatches remote data presets with URL Guard SSRF protection, caching, and key redaction.
 */
final class EMCP_Tools_Remote_Source {

	const DEFAULT_TTL = 300;
	const MIN_TTL     = 30;
	const MAX_TTL     = 86400;

	/**
	 * Registered presets keyed by id.
	 *
	 * @var array<string, EMCP_Tools_Remote_Preset>
	 */
	private static $presets = array();

	/**
	 * Register a remote preset.
	 *
	 * @param EMCP_Tools_Remote_Preset $preset Preset instance.
	 */
	public static function register( EMCP_Tools_Remote_Preset $preset ): void {
		self::$presets[ sanitize_key( $preset->id() ) ] = $preset;
	}

	/**
	 * Get a registered preset by id.
	 *
	 * @param string $id Preset id.
	 * @return EMCP_Tools_Remote_Preset|null
	 */
	public static function get( string $id ): ?EMCP_Tools_Remote_Preset {
		return self::$presets[ sanitize_key( $id ) ] ?? null;
	}

	/**
	 * List all registered preset ids.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_keys( self::$presets );
	}

	/**
	 * Fetch normalized data through a preset with SSRF validation and transient caching.
	 *
	 * @param string               $preset_id Preset id.
	 * @param array<string, mixed> $config    Preset configuration (including optional ttl).
	 * @param callable|null        $http_get  Optional HTTP transport override for testing.
	 * @param callable|null        $resolver  Optional DNS resolver override for URL Guard testing.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function fetch(
		string $preset_id,
		array $config = array(),
		?callable $http_get = null,
		?callable $resolver = null
	) {
		$preset = self::get( $preset_id );
		if ( null === $preset ) {
			return new WP_Error( 'unknown_preset', __( 'Unknown remote data preset.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$req = $preset->build_request( $config );
		if ( is_wp_error( $req ) ) {
			return $req;
		}

		$url     = (string) ( $req['url'] ?? '' );
		$headers = (array) ( $req['headers'] ?? array() );
		$secrets = (array) ( $req['secret_values'] ?? array() );

		if ( '' === $url ) {
			return new WP_Error( 'empty_url', __( 'Remote request URL is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$pinned = null;
		if ( class_exists( 'EMCP_Tools_Url_Guard' ) ) {
			$pinned = EMCP_Tools_Url_Guard::validate_pinned( $url, $resolver );
			if ( is_wp_error( $pinned ) ) {
				return new WP_Error(
					'ssrf_blocked',
					self::redact_secrets( $pinned->get_error_message(), $secrets ),
					array( 'status' => 403 )
				);
			}
		}

		$target_url = is_array( $pinned ) ? $pinned['url'] : $url;
		$ttl        = max( self::MIN_TTL, min( self::MAX_TTL, (int) ( $config['ttl'] ?? self::DEFAULT_TTL ) ) );
		$cache_key  = 'emcp_remote_' . substr( hash( 'sha256', $preset_id . '|' . wp_json_encode( self::cache_fingerprint( $config ) ) ), 0, 24 );

		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$args = array(
			'timeout'     => 10,
			'redirection' => 0,
			'headers'     => $headers,
		);

		if ( null !== $http_get ) {
			$response = $http_get( $target_url, $args );
		} else {
			if ( ! is_array( $pinned ) || ! function_exists( 'curl_setopt' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
				return new WP_Error( 'pinning_unavailable', __( 'DNS pinning is required for remote requests.', 'emcp-tools' ), array( 'status' => 500 ) );
			}
			$pin_entry = sprintf( '%s:%d:%s', $pinned['host'], $pinned['port'], $pinned['ip'] );
			$pin_cb    = static function ( $handle ) use ( $pin_entry ): void {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $pin_entry ) );
			};
			add_action( 'http_api_curl', $pin_cb );
			try {
				$response = wp_remote_get( $target_url, $args );
			} finally {
				remove_action( 'http_api_curl', $pin_cb );
			}
		}

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'remote_fetch_failed',
				self::redact_secrets( $response->get_error_message(), $secrets ),
				array( 'status' => 502 )
			);
		}

		$code = function_exists( 'wp_remote_retrieve_response_code' )
			? (int) wp_remote_retrieve_response_code( $response )
			: (int) ( is_array( $response ) ? ( $response['response']['code'] ?? 0 ) : 0 );
		$body = function_exists( 'wp_remote_retrieve_body' )
			? (string) wp_remote_retrieve_body( $response )
			: (string) ( is_array( $response ) ? ( $response['body'] ?? '' ) : '' );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'remote_http_error',
				self::redact_secrets( sprintf( 'Upstream returned HTTP %d.', $code ), $secrets ),
				array( 'status' => 502 )
			);
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'invalid_json', __( 'Remote endpoint did not return valid JSON.', 'emcp-tools' ), array( 'status' => 502 ) );
		}

		$normalized = $preset->normalize( $decoded, $config );
		if ( is_wp_error( $normalized ) ) {
			return new WP_Error(
				$normalized->get_error_code(),
				self::redact_secrets( $normalized->get_error_message(), $secrets ),
				$normalized->get_error_data() ?: array( 'status' => 502 )
			);
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $cache_key, $normalized, $ttl );
		}

		return $normalized;
	}

	/**
	 * Redact secret values from error text.
	 *
	 * @param string   $message Raw error text.
	 * @param string[] $secrets Secret strings to scrub.
	 * @return string
	 */
	public static function redact_secrets( string $message, array $secrets ): string {
		foreach ( $secrets as $secret ) {
			$s = trim( (string) $secret );
			if ( '' !== $s ) {
				$message = str_replace( $s, '[REDACTED]', $message );
			}
		}
		return $message;
	}

	/**
	 * Strip secret keys from cache key input so raw API keys never enter cache metadata.
	 *
	 * @param array<string, mixed> $config Raw config.
	 * @return array<string, mixed>
	 */
	private static function cache_fingerprint( array $config ): array {
		$copy = $config;
		foreach ( array( 'api_key', 'token', 'secret', 'headers' ) as $sensitive ) {
			unset( $copy[ $sensitive ] );
		}
		ksort( $copy );
		return $copy;
	}
}
