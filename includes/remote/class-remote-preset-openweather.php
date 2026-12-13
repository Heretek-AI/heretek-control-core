<?php
/**
 * OpenWeatherMap current weather remote preset.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches normalized current weather data from OpenWeatherMap.
 */
final class EMCP_Tools_Remote_Preset_OpenWeather implements EMCP_Tools_Remote_Preset {

	public function id(): string {
		return 'openweather';
	}

	public function build_request( array $config ) {
		$api_key = trim( (string) ( $config['api_key'] ?? '' ) );
		if ( '' === $api_key ) {
			return new WP_Error( 'missing_api_key', __( 'OpenWeather preset requires an api_key.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$raw_units = (string) ( $config['units'] ?? 'metric' );
		$units     = in_array( $raw_units, array( 'metric', 'imperial', 'standard' ), true )
			? $raw_units
			: 'metric';

		$params = array(
			'appid' => $api_key,
			'units' => $units,
		);
		if ( isset( $config['lat'], $config['lon'] ) ) {
			$params['lat'] = (float) $config['lat'];
			$params['lon'] = (float) $config['lon'];
		} elseif ( ! empty( $config['q'] ) ) {
			$params['q'] = sanitize_text_field( (string) $config['q'] );
		} else {
			return new WP_Error( 'missing_location', __( 'OpenWeather preset requires lat/lon or q.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		return array(
			'url'           => 'https://api.openweathermap.org/data/2.5/weather?' . http_build_query( $params ),
			'headers'       => array( 'Accept' => 'application/json' ),
			'secret_values' => array( $api_key ),
		);
	}

	public function normalize( array $raw, array $config ) {
		$weather = is_array( $raw['weather'][0] ?? null ) ? $raw['weather'][0] : array();
		$main    = is_array( $raw['main'] ?? null ) ? $raw['main'] : array();
		return array(
			'city'        => (string) ( $raw['name'] ?? '' ),
			'temp'        => isset( $main['temp'] ) ? (float) $main['temp'] : null,
			'feels_like'  => isset( $main['feels_like'] ) ? (float) $main['feels_like'] : null,
			'humidity'    => isset( $main['humidity'] ) ? (int) $main['humidity'] : null,
			'description' => (string) ( $weather['description'] ?? '' ),
			'icon'        => (string) ( $weather['icon'] ?? '' ),
		);
	}
}

if ( class_exists( 'EMCP_Tools_Remote_Source' ) ) {
	EMCP_Tools_Remote_Source::register( new EMCP_Tools_Remote_Preset_OpenWeather() );
}
