<?php
/**
 * Google Places Reviews remote preset (Places API New + explicit Legacy support).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches normalized place rating and reviews from Google Places API.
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

		$version = strtolower( (string) ( $config['version'] ?? 'new' ) );
		if ( 'legacy' === $version ) {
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

		return array(
			'url'           => 'https://places.googleapis.com/v1/places/' . rawurlencode( $place_id ),
			'headers'       => array(
				'Accept'           => 'application/json',
				'X-Goog-Api-Key'   => $api_key,
				'X-Goog-FieldMask' => 'displayName,rating,userRatingCount,reviews',
			),
			'secret_values' => array( $api_key ),
		);
	}

	public function normalize( array $raw, array $config ) {
		if ( ! empty( $raw['error']['message'] ) ) {
			return new WP_Error( 'google_places_error', sanitize_text_field( (string) $raw['error']['message'] ), array( 'status' => 502 ) );
		}

		if ( isset( $raw['status'] ) && ! in_array( (string) $raw['status'], array( 'OK', 'ZERO_RESULTS' ), true ) ) {
			$msg = ! empty( $raw['error_message'] )
				? sanitize_text_field( (string) $raw['error_message'] )
				: sprintf( 'Google Places returned status %s.', sanitize_text_field( (string) $raw['status'] ) );
			return new WP_Error( 'google_places_error', $msg, array( 'status' => 502 ) );
		}

		$limit = max( 1, min( 20, (int) ( $config['limit'] ?? 5 ) ) );

		// Legacy shape (`result.reviews`).
		if ( isset( $raw['result'] ) && is_array( $raw['result'] ) ) {
			$result  = $raw['result'];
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

		// Places API (New) shape.
		$reviews = array();
		foreach ( array_slice( (array) ( $raw['reviews'] ?? array() ), 0, $limit ) as $rev ) {
			if ( ! is_array( $rev ) ) {
				continue;
			}
			$author    = is_array( $rev['authorAttribution'] ?? null ) ? $rev['authorAttribution'] : array();
			$text_obj  = is_array( $rev['text'] ?? null ) ? $rev['text'] : array();
			$reviews[] = array(
				'author' => (string) ( $author['displayName'] ?? '' ),
				'rating' => isset( $rev['rating'] ) ? (float) $rev['rating'] : 0.0,
				'text'   => (string) ( $text_obj['text'] ?? '' ),
				'time'   => (string) ( $rev['publishTime'] ?? '' ),
			);
		}
		$display = is_array( $raw['displayName'] ?? null ) ? (string) ( $raw['displayName']['text'] ?? '' ) : (string) ( $raw['displayName'] ?? '' );

		return array(
			'name'          => $display,
			'rating'        => isset( $raw['rating'] ) ? (float) $raw['rating'] : null,
			'total_reviews' => (int) ( $raw['userRatingCount'] ?? 0 ),
			'reviews'       => $reviews,
		);
	}
}

if ( class_exists( 'EMCP_Tools_Remote_Source' ) ) {
	EMCP_Tools_Remote_Source::register( new EMCP_Tools_Remote_Preset_Google_Reviews() );
}
