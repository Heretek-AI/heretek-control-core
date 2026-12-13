<?php
/**
 * Yelp Fusion Reviews remote preset.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches normalized business reviews from Yelp Fusion API.
 */
final class EMCP_Tools_Remote_Preset_Yelp implements EMCP_Tools_Remote_Preset {

	public function id(): string {
		return 'yelp';
	}

	public function build_request( array $config ) {
		$api_key     = trim( (string) ( $config['api_key'] ?? '' ) );
		$business_id = sanitize_text_field( (string) ( $config['business_id'] ?? '' ) );
		if ( '' === $api_key || '' === $business_id ) {
			return new WP_Error( 'missing_params', __( 'Yelp preset requires business_id and api_key.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		return array(
			'url'           => 'https://api.yelp.com/v3/businesses/' . rawurlencode( $business_id ) . '/reviews',
			'headers'       => array(
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			),
			'secret_values' => array( $api_key ),
		);
	}

	public function normalize( array $raw, array $config ): array {
		$limit   = max( 1, min( 20, (int) ( $config['limit'] ?? 5 ) ) );
		$reviews = array();
		foreach ( array_slice( (array) ( $raw['reviews'] ?? array() ), 0, $limit ) as $rev ) {
			if ( ! is_array( $rev ) ) {
				continue;
			}
			$user      = is_array( $rev['user'] ?? null ) ? $rev['user'] : array();
			$reviews[] = array(
				'author'       => (string) ( $user['name'] ?? '' ),
				'rating'       => isset( $rev['rating'] ) ? (float) $rev['rating'] : 0.0,
				'text'         => (string) ( $rev['text'] ?? '' ),
				'url'          => (string) ( $rev['url'] ?? '' ),
				'time_created' => (string) ( $rev['time_created'] ?? '' ),
			);
		}
		return array(
			'total'   => (int) ( $raw['total'] ?? count( $reviews ) ),
			'reviews' => $reviews,
		);
	}
}

if ( class_exists( 'EMCP_Tools_Remote_Source' ) ) {
	EMCP_Tools_Remote_Source::register( new EMCP_Tools_Remote_Preset_Yelp() );
}
