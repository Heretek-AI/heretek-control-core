<?php
/**
 * Generic JSON remote data preset.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches arbitrary JSON from an allowlisted HTTPS endpoint with optional dot-path extraction.
 */
final class EMCP_Tools_Remote_Preset_JSON implements EMCP_Tools_Remote_Preset {

	public function id(): string {
		return 'json';
	}

	public function build_request( array $config ) {
		$url = trim( (string) ( $config['url'] ?? '' ) );
		if ( '' === $url ) {
			return new WP_Error( 'missing_url', __( 'JSON preset requires a URL.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$headers = array( 'Accept' => 'application/json' );
		$secrets = array();
		if ( ! empty( $config['bearer_token'] ) ) {
			if ( 0 !== stripos( $url, 'https://' ) ) {
				return new WP_Error( 'insecure_url', __( 'Bearer tokens require an HTTPS endpoint.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			$tok                      = trim( (string) $config['bearer_token'] );
			$headers['Authorization'] = 'Bearer ' . $tok;
			$secrets[]                = $tok;
		}
		return array(
			'url'           => $url,
			'headers'       => $headers,
			'secret_values' => $secrets,
		);
	}

	public function normalize( array $raw, array $config ) {
		$path = trim( (string) ( $config['path'] ?? '' ) );
		$data = $raw;
		if ( '' !== $path ) {
			foreach ( explode( '.', $path ) as $segment ) {
				if ( is_array( $data ) && array_key_exists( $segment, $data ) ) {
					$data = $data[ $segment ];
				} else {
					$data = null;
					break;
				}
			}
		}
		return array( 'data' => $data );
	}
}

if ( class_exists( 'EMCP_Tools_Remote_Source' ) ) {
	EMCP_Tools_Remote_Source::register( new EMCP_Tools_Remote_Preset_JSON() );
}
