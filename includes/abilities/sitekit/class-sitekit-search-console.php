<?php
/**
 * Site Kit Search Console dispatcher (rebuilt 3.23.0 fork).
 *
 * sitekit-search-console-read reads Search Console performance
 * through the caller's own Site Kit connection only: never Site
 * Kit's shared dashboard, never another user's token. Results
 * include search queries and go to the AI provider; the tool
 * ships switched off.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-sitekit-search-console-api.php';

class EMCP_Tools_Sitekit_Search_Console {

	public function get_ability_names(): array {
		return array( 'emcp-tools/sitekit-search-console-read' );
	}

	public function register(): void {
		$ops = array( 'get-setup', 'search-performance', 'compare-performance' );

		emcp_tools_register_ability(
			'emcp-tools/sitekit-search-console-read',
			array(
				'label'               => __( 'Search Console Read', 'emcp-tools' ),
				'description'         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Read Search Console clicks, impressions, CTR and average position through your own Site Kit connection. Calls Google; results include search queries. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
					implode( ', ', $ops )
				),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'enum'        => $ops,
							'description' => __( 'The read operation to run. (Optional fields stay nullable: the Abilities schema check runs before the runner.)', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => array( 'object', 'null' ),
							'description' => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_read' ),
				'execute_callback'    => array( $this, 'execute' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function can_read(): bool {
		return current_user_can( 'manage_options' );
	}

	/** @param array $args Operation envelope. @return array|WP_Error */
	public function execute( array $args ) {
		$op = trim( (string) ( $args['operation'] ?? '' ) );
		$in = isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array();

		if ( '' === $op ) {
			return array(
				'tool'        => 'emcp-tools/sitekit-search-console-read',
				'description' => 'Search Console through Site Kit (caller connection only).',
				'operations'  => array(
					'get-setup'           => array( 'mode' => 'read', 'description' => 'Property, version floor and connection state, locally.' ),
					'search-performance'  => array( 'mode' => 'read', 'description' => 'One report: start_date, end_date, optional dimensions, filters, row_limit.' ),
					'compare-performance' => array( 'mode' => 'read', 'description' => 'Up to five reports in one call: reports list.' ),
				),
			);
		}

		$user_id = get_current_user_id();

		switch ( $op ) {
			case 'get-setup':
				return array(
					'active'         => EMCP_Tools_Sitekit_Api::active(),
					'version'        => EMCP_Tools_Sitekit_Api::version(),
					'tested_version' => EMCP_Tools_Sitekit_Search_Console_Api::TESTED_VERSION,
					'supported'      => EMCP_Tools_Sitekit_Search_Console_Api::supported(),
					'property'       => EMCP_Tools_Sitekit_Search_Console_Api::property_id(),
					'connected'      => EMCP_Tools_Sitekit_Search_Console_Api::property_id() !== ''
						&& EMCP_Tools_Sitekit_Search_Console_Api::has_refresh_token( $user_id ),
					'caller_only'    => true,
					'dimensions'     => EMCP_Tools_Sitekit_Search_Console_Api::DIMENSIONS,
				);

			case 'search-performance':
				$property = EMCP_Tools_Sitekit_Search_Console_Api::property_id();
				if ( '' === $property ) {
					return new WP_Error(
						'search_console_not_connected',
						__( 'No Search Console property is connected for this site. Connect Site Kit Search Console first.', 'emcp-tools' )
					);
				}
				if ( ! EMCP_Tools_Sitekit_Search_Console_Api::supported() ) {
					return new WP_Error(
						'search_console_version',
						sprintf(
							/* translators: %s: required Site Kit version */
							__( 'Search Console here needs Site Kit %s or later.', 'emcp-tools' ),
							EMCP_Tools_Sitekit_Search_Console_Api::TESTED_VERSION
						)
					);
				}

				$report = EMCP_Tools_Sitekit_Search_Console_Api::validate_report( $in );
				if ( is_wp_error( $report ) ) {
					return $report;
				}

				$cache_key = EMCP_Tools_Sitekit_Search_Console_Api::cache_key(
					$user_id,
					EMCP_Tools_Sitekit_Search_Console_Api::connection_fingerprint( $user_id ),
					$property,
					$report
				);
				if ( EMCP_Tools_Sitekit_Search_Console_Api::has_refresh_token( $user_id ) ) {
					$cached = get_transient( $cache_key );
					if ( is_array( $cached ) ) {
						return array(
							'property' => $property,
							'report'   => $report,
							'rows'     => $cached,
							'cached'   => true,
						);
					}
				}

				$rows = EMCP_Tools_Sitekit_Search_Console_Api::run_report( $property, $report, $user_id );
				if ( is_wp_error( $rows ) ) {
					return EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $rows );
				}

				if ( EMCP_Tools_Sitekit_Search_Console_Api::has_refresh_token( $user_id ) ) {
					set_transient( $cache_key, $rows, EMCP_Tools_Sitekit_Search_Console_Api::CACHE_TTL );
				}

				return array(
					'property' => $property,
					'report'   => $report,
					'rows'     => $rows,
					'cached'   => false,
				);

			case 'compare-performance':
				$property = EMCP_Tools_Sitekit_Search_Console_Api::property_id();
				if ( '' === $property ) {
					return new WP_Error(
						'search_console_not_connected',
						__( 'No Search Console property is connected for this site. Connect Site Kit Search Console first.', 'emcp-tools' )
					);
				}
				if ( ! EMCP_Tools_Sitekit_Search_Console_Api::supported() ) {
					return new WP_Error(
						'search_console_version',
						sprintf(
							/* translators: %s: required Site Kit version */
							__( 'Search Console here needs Site Kit %s or later.', 'emcp-tools' ),
							EMCP_Tools_Sitekit_Search_Console_Api::TESTED_VERSION
						)
					);
				}

				$list = isset( $in['reports'] ) && is_array( $in['reports'] ) ? $in['reports'] : null;
				if ( null === $list || ! $list ) {
					return new WP_Error(
						'search_console_reports_required',
						__( 'Pass reports: a list of one to five report argument sets.', 'emcp-tools' )
					);
				}
				if ( count( $list ) > 5 ) {
					return new WP_Error(
						'search_console_batch_too_large',
						__( 'compare-performance accepts at most five reports per call.', 'emcp-tools' )
					);
				}

				$validated = array();
				foreach ( $list as $item ) {
					if ( ! is_array( $item ) ) {
						return new WP_Error( 'search_console_report_invalid', __( 'Every report must be an argument set.', 'emcp-tools' ) );
					}
					$report = EMCP_Tools_Sitekit_Search_Console_Api::validate_report( $item );
					if ( is_wp_error( $report ) ) {
						return $report;
					}
					$validated[] = $report;
				}

				$results = EMCP_Tools_Sitekit_Search_Console_Api::run_batch( $property, $validated, $user_id );
				if ( is_wp_error( $results ) ) {
					return EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $results );
				}

				$out = array();
				$i   = 0;
				foreach ( $validated as $index => $report ) {
					++$i;
					$key       = 'r' . $i;
					$rows      = $results[ $key ] ?? null;
					$out[]     = array(
						'report' => $report,
						'rows'   => is_array( $rows ) ? $rows : array(),
						'error'  => is_wp_error( $rows ) ? EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $rows )->get_error_message() : null,
					);
				}

				return array(
					'property' => $property,
					'reports'  => $out,
				);

			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown sitekit-search-console-read operation "%s". Call without operation for the catalog.', 'emcp-tools' ),
						$op
					)
				);
		}
	}
}
