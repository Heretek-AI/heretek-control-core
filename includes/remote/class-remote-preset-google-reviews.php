<?php
/**
 * Google Places Reviews remote preset.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches normalized place rating and reviews from Google Places Details API.
 */
final class EMCP_Tools_Remote_Preset_Google_Reviews implements EMCP_Tools_Remote_Preset {

	public function id(): string {
		return 'google-reviews';
	}

	public function build_request( array $config ) {
		$api_key  = trim( (string) ( $config['api_key'] ?? '' ) );
		$place_id = sanitize_text_field( (string) ( $config['place_id'] ?? '' ) );
		if ( '' === $api_key || '' === $place_id ) {
			return new WP_Error( 'missing_params', __( 'Google Reviews preset requires place_id and api_key.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$params = array(
			'place_id' => $place_id,
			'fields'   => 'name,rating,user_ratings_total,reviews',
			'key'      => $api_key,
		);

		return array(
			'url'           => 'https://maps.googleapis.com/maps/api/place/details/json?' . http_build_query( $params ),
			'headers'       => array( 'Accept' => 'application/json' ),
			'secret_values' => array( $api_key ),
		);
	}

	public function normalize( array $raw, array $config ): array {
		$result  = is_array( $raw['result'] ?? null ) ? $raw['result'] : array();
		$limit   = max( 1, min( 20, (int) ( $config['limit'] ?? 5 ) ) );
		$reviews = array();
		foreach ( array_slice( (array) ( $result['reviews'] ?? array() ), 0, $limit ) as $rev ) {
			if ( ! is_array( $rev ) ) {
				continue;
			}
			$reviews[] = array(
				'author' => (string) ( $rev['author_name'] ?? '' ),
				'rating' => isset( $rev['rating'] ) ? (float) $rev['rating'] : 0.0,
				'text'   => (string) ( $rev['text'] ?? '' ),
				'time'   => (int) ( $rev['time'] ?? 0 ),
			);
		}
		return array(
			'name'          => (string) ( $result['name'] ?? '' ),
			'rating'        => isset( $result['rating'] ) ? (float) $result['rating'] : null,
			'total_reviews' => (int) ( $result['user_ratings_total'] ?? 0 ),
			'reviews'       => $reviews,
		);
	}
}

if ( class_exists( 'EMCP_Tools_Remote_Source' ) ) {
	EMCP_Tools_Remote_Source::register( new EMCP_Tools_Remote_Preset_Google_Reviews() );
}
