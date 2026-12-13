<?php
/**
 * Heretek Analytics Read Operations for MCP.
 *
 * Exposes GA4 status, custom dimension readiness, realtime active users,
 * dashboard KPIs, and taxonomy rankings (authors, characters, chapters, tags).
 *
 * @package EMCP_Tools
 * @since   3.21.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class EMCP_Tools_Analytics_Read_Operations
 */
class EMCP_Tools_Analytics_Read_Operations {

	private const STR_DESCRIPTION = 'description';
    private const STR_PROPERTIES = 'properties';
    private const STR_VERIFY_API = 'verify_api';
    private const STR_FORCE_REFRESH = 'force_refresh';
    private const STR_START_DATE = 'start_date';
    /**
	 * Operation schema catalog.
	 *
	 * @return array<string, array>
	 */
	public static function op_schema(): array {
		return array(
			'get-status' => array(
				self::STR_DESCRIPTION => 'Inspect Heretek Analytics GA4 configuration, credential verification, custom dimension provisioning status, and duplicate tag conflicts.',
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_VERIFY_API => array(
							'type'        => 'boolean',
							'default'     => false,
							self::STR_DESCRIPTION => 'Whether to perform a live GA4 metadata API ping to verify service account credentials.',
						),
					),
				),
				'example'     => array( self::STR_VERIFY_API => true ),
			),
			'get-realtime' => array(
				self::STR_DESCRIPTION => 'Fetch GA4 realtime telemetry: active users (last 30m and last 5m), top active pages, countries, and device categories.',
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_FORCE_REFRESH => array(
							'type'        => 'boolean',
							'default'     => false,
							self::STR_DESCRIPTION => 'Bypass the 60-second realtime transient cache.',
						),
					),
				),
				'example'     => array( self::STR_FORCE_REFRESH => true ),
			),
			'get-dashboard' => array(
				self::STR_DESCRIPTION => 'Fetch GA4 dashboard KPIs (sessions, users, pageviews, avg duration, engagement rate, bounce rate with period-over-period deltas) plus top pages, sources, countries, authors, and comic characters.',
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_START_DATE    => array(
							'type'        => 'string',
							'default'     => '-7days',
							self::STR_DESCRIPTION => 'Start date in YYYY-MM-DD or relative format such as -7days or -30days.',
						),
						'end_date'      => array(
							'type'        => 'string',
							'default'     => 'today',
							self::STR_DESCRIPTION => 'End date in YYYY-MM-DD or relative format such as today or yesterday.',
						),
						self::STR_FORCE_REFRESH => array(
							'type'        => 'boolean',
							'default'     => false,
							self::STR_DESCRIPTION => 'Bypass cached dashboard telemetry.',
						),
					),
				),
				'example'     => array(
					self::STR_START_DATE    => '-7days',
					'end_date'      => 'today',
					self::STR_FORCE_REFRESH => false,
				),
			),
			'get-taxonomy-ranking' => array(
				self::STR_DESCRIPTION => 'Fetch GA4 and hybrid-attributed performance rankings for authors, comic characters, comic chapters, or post tags.',
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'taxonomy'      => array(
							'type'        => 'string',
							'enum'        => array( 'author', 'character', 'chapter', 'tag' ),
							'default'     => 'author',
							self::STR_DESCRIPTION => 'Taxonomy or entity dimension to rank.',
						),
						self::STR_START_DATE    => array(
							'type'        => 'string',
							'default'     => '-30days',
							self::STR_DESCRIPTION => 'Start date in YYYY-MM-DD or relative format.',
						),
						'end_date'      => array(
							'type'        => 'string',
							'default'     => 'today',
							self::STR_DESCRIPTION => 'End date in YYYY-MM-DD or relative format.',
						),
						'limit'         => array(
							'type'        => 'integer',
							'default'     => 25,
							self::STR_DESCRIPTION => 'Maximum number of ranked rows to return (1 to 100).',
						),
						self::STR_FORCE_REFRESH => array(
							'type'        => 'boolean',
							'default'     => false,
							self::STR_DESCRIPTION => 'Bypass cached taxonomy ranking.',
						),
					),
				),
				'example'     => array(
					'taxonomy'   => 'character',
					self::STR_START_DATE => '-30days',
					'end_date'   => 'today',
					'limit'      => 20,
				),
			),
		);
	}

	/**
	 * Dispatch read operation.
	 *
	 * @param string $operation
	 * @param array  $args
	 * @return array|\WP_Error
	 */
	public static function execute( string $operation, array $args ) {
		if ( ! class_exists( 'Heretek_Rest_Reporting_Gateway' ) || ! function_exists( 'HeretekAnalytics' ) ) {
			return new \WP_Error( 'plugin_inactive', __( 'Heretek Analytics plugin is not active.', 'emcp-tools' ) );
		}

		switch ( $operation ) {
			case 'get-status':
				return self::get_status( $args );
			case 'get-realtime':
				return self::get_realtime( $args );
			case 'get-dashboard':
				return self::get_dashboard( $args );
			case 'get-taxonomy-ranking':
				return self::get_taxonomy_ranking( $args );
			default:
				return new \WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown analytics-read operation "%s". Call without operation to inspect the catalog.', 'emcp-tools' ),
						$operation
					)
				);
		}
	}

	/**
	 * Get Heretek Analytics status and conflict diagnostics.
	 *
	 * @param array $args
	 * @return array
	 */
	private static function get_status( array $args ): array {
		$gw   = new \Heretek_Rest_Reporting_Gateway();
		$auth = \HeretekAnalytics()->auth;
		$pid  = $auth->get_property_id();
		$v4   = $auth->get_manual_v4_id();
		$sa   = $auth->get_service_account_json();

		$sitekit_ga4 = get_option( 'googlesitekit_analytics-4_settings', array() );
		$sitekit_conflict = is_array( $sitekit_ga4 ) && ! empty( $sitekit_ga4['useSnippet'] );

		$api_verified = null;
		$api_error    = '';
		if ( ! empty( $args[self::STR_VERIFY_API] ) ) {
			$check = $gw->verify_credentials();
			if ( is_wp_error( $check ) ) {
				$api_verified = false;
				$api_error    = $check->get_error_message();
			} else {
				$api_verified = true;
			}
		}

		$dimensions = $gw->get_dimensions_status();

		return array(
			'plugin_version'         => defined( 'HERETEK_ANALYTICS_VERSION' ) ? HERETEK_ANALYTICS_VERSION : 'unknown',
			'configured'             => ! empty( $pid ) && ! empty( $sa ),
			'property_id'            => (string) $pid,
			'measurement_id'         => (string) $v4,
			'has_service_account'    => ! empty( $sa ),
			'api_verified'           => $api_verified,
			'api_error'              => $api_error,
			'sitekit_tag_conflict'   => $sitekit_conflict,
			'sitekit_conflict_note'  => $sitekit_conflict
				? 'Google Site Kit has useSnippet enabled, which injects a duplicate gtag.js tag and overwrites window.gtag. Run analytics-write with resolve-sitekit-conflict to disable duplicate Site Kit tagging.'
				: 'No duplicate Site Kit gtag.js snippet detected.',
			'dimensions_status'      => $dimensions,
		);
	}

	/**
	 * Fetch realtime summary.
	 *
	 * @param array $args
	 * @return array
	 */
	private static function get_realtime( array $args ): array {
		$gw = new \Heretek_Rest_Reporting_Gateway();
		return $gw->run_realtime_summary( ! empty( $args[self::STR_FORCE_REFRESH] ) );
	}

	/**
	 * Fetch dashboard KPIs and panels.
	 *
	 * @param array $args
	 * @return array
	 */
	private static function get_dashboard( array $args ): array {
		$gw    = new \Heretek_Rest_Reporting_Gateway();
		$start = isset( $args[self::STR_START_DATE] ) ? sanitize_text_field( (string) $args[self::STR_START_DATE] ) : '-7days';
		$end   = isset( $args['end_date'] ) ? sanitize_text_field( (string) $args['end_date'] ) : 'today';
		$force = ! empty( $args[self::STR_FORCE_REFRESH] );

		return $gw->get_dashboard_telemetry( $start, $end, $force );
	}

	/**
	 * Fetch taxonomy rankings.
	 *
	 * @param array $args
	 * @return array
	 */
	private static function get_taxonomy_ranking( array $args ): array {
		$gw       = new \Heretek_Rest_Reporting_Gateway();
		$taxonomy = isset( $args['taxonomy'] ) ? sanitize_key( (string) $args['taxonomy'] ) : 'author';
		if ( ! in_array( $taxonomy, array( 'author', 'character', 'chapter', 'tag' ), true ) ) {
			$taxonomy = 'author';
		}
		$start = isset( $args[self::STR_START_DATE] ) ? sanitize_text_field( (string) $args[self::STR_START_DATE] ) : '-30days';
		$end   = isset( $args['end_date'] ) ? sanitize_text_field( (string) $args['end_date'] ) : 'today';
		$limit = isset( $args['limit'] ) ? min( max( 1, (int) $args['limit'] ), 100 ) : 25;
		$force = ! empty( $args[self::STR_FORCE_REFRESH] );

		return $gw->get_taxonomy_telemetry( $taxonomy, $start, $end, $limit, $force );
	}
}
