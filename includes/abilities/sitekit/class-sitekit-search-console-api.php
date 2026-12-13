<?php
/**
 * Site Kit Search Console API (rebuilt 3.23.0 fork).
 *
 * Every Site Kit call sits behind the EMCP_Tools_Sitekit_SC_Driver
 * seam so tests can swap in a fake. Only two Site Kit datapoints
 * are used: get_data('searchanalytics') for one report and
 * set_data('searchanalytics-batch') for up to five, because the
 * granted scope is the full webmasters scope and nothing narrower
 * is safe to assume.
 *
 * Traps honoured from the upstream design: Site Kit replaces an
 * unparseable date with the last 28 days (so every date is
 * validated first); a non-owner with a shared role is sent to the
 * owner's token (so the shared-read cap is denied for the call);
 * Site Kit deletes the caller's token on invalid_grant (so caches
 * are cleared and fresh objects built per call); get_property_id()
 * is protected (so propertyID comes from settings); Google's
 * client replaces a falsy batch key with a random string (so
 * batches go out as r1..r5); the batch wrapper keeps only the
 * status (so one single-report retry distinguishes quota from
 * permission); transport errors carry the request URI (so only a
 * 400 forwards Google's scrubbed text).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-sitekit-api.php';

/**
 * Driver seam: one report or one batch, nothing else.
 */
interface EMCP_Tools_Sitekit_SC_Driver {

	/**
	 * Run one searchanalytics report.
	 *
	 * @param string $property Search Console property id.
	 * @param array  $report   Report arguments (startDate, endDate, dimensions, dimensionFilterGroups, rowLimit).
	 * @return array|WP_Error Rows in Google's shape.
	 */
	public function report( string $property, array $report );

	/**
	 * Run a batch of reports.
	 *
	 * @param string $property Search Console property id.
	 * @param array  $reports  Map r1..r5 => report arguments, each carrying identifier.
	 * @return array|WP_Error Map identifier => rows|WP_Error.
	 */
	public function batch( string $property, array $reports );
}

class EMCP_Tools_Sitekit_Search_Console_Api {

	private const STR_PROPERTYID = 'propertyID';
    private const STR_START_DATE = 'start_date';
    private const STR_DIMENSIONS = 'dimensions';
    private const STR_EXPRESSION = 'expression';
    private const STR_SEARCH_CONSOLE_BACKOFF = 'search_console_backoff';
    private const STR_GOOGLE_RATE_LIMITED_SEARCH_CONSO = 'Google rate-limited Search Console for this property. Wait a few minutes and retry.';
    private const STR_RETRY_AFTER = 'retry_after';
    /** Floor for the Search Console surface (sitekit-read stays 1.190.0). */
	const TESTED_VERSION = '1.192.0';

	const CACHE_TTL   = 3600;
	const BACKOFF_TTL = 900;

	/** Dimensions a caller may group by. */
	const DIMENSIONS = array( 'date', 'query', 'page', 'country', 'device', 'searchAppearance' );

	/** @var EMCP_Tools_Sitekit_SC_Driver|null */
	private static $driver;

	/** Swap the driver (tests). */
	public static function use_driver( ?EMCP_Tools_Sitekit_SC_Driver $driver ): void {
		self::$driver = $driver;
	}

	/** The active driver. */
	public static function driver(): EMCP_Tools_Sitekit_SC_Driver {
		if ( null === self::$driver ) {
			self::$driver = new EMCP_Tools_Sitekit_SC_Native_Driver();
		}
		return self::$driver;
	}

	/** Whether the installed Site Kit meets the Search Console floor. */
	public static function supported(): bool {
		$v = EMCP_Tools_Sitekit_Api::version();
		if ( '' === $v ) {
			return true;
		}
		return version_compare( $v, self::TESTED_VERSION, '>=' );
	}

	/**
	 * The caller's Search Console property id, or '' when not connected.
	 *
	 * get_property_id() is protected upstream; settings hold it.
	 */
	public static function property_id(): string {
		$settings = get_option( 'googlesitekit_search-console_settings' );
		if ( is_array( $settings ) && isset( $settings[self::STR_PROPERTYID] ) && is_string( $settings[self::STR_PROPERTYID] ) ) {
			return trim( $settings[self::STR_PROPERTYID] );
		}
		return '';
	}

	/**
	 * Validate and normalise a report request.
	 *
	 * Site Kit silently replaces an unparseable date with the last
	 * 28 days, so every date is validated here first and refused
	 * when bad, never silently shifted.
	 *
	 * @param array $args {start_date, end_date, dimensions?, filters?, row_limit?}
	 * @return array|WP_Error Normalised report.
	 */
	public static function validate_report( array $args ) {
		$start = isset( $args[self::STR_START_DATE] ) ? (string) $args[self::STR_START_DATE] : '';
		$end   = isset( $args['end_date'] ) ? (string) $args['end_date'] : '';

		foreach ( array( self::STR_START_DATE => $start, 'end_date' => $end ) as $field => $value ) {
			if ( '' === $value ) {
				return new WP_Error(
					'search_console_date_required',
					sprintf(
						/* translators: %s: field name */
						__( 'Pass %s (Y-m-d).', 'emcp-tools' ),
						$field
					)
				);
			}
			$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			if ( false === $parsed || $parsed->format( 'Y-m-d' ) !== $value ) {
				return new WP_Error(
					'search_console_date_invalid',
					sprintf(
						/* translators: %s: field name */
						__( '%s must be a valid Y-m-d date; Site Kit would otherwise substitute the last 28 days.', 'emcp-tools' ),
						$field
					)
				);
			}
		}

		if ( $end < $start ) {
			return new WP_Error(
				'search_console_date_range',
				__( 'end_date must not be before start_date.', 'emcp-tools' )
			);
		}

		$dimensions = array();
		if ( isset( $args[self::STR_DIMENSIONS] ) ) {
			if ( ! is_array( $args[self::STR_DIMENSIONS] ) ) {
				return new WP_Error( 'search_console_dimensions', __( 'dimensions must be a list.', 'emcp-tools' ) );
			}
			foreach ( $args[self::STR_DIMENSIONS] as $dim ) {
				$dim = (string) $dim;
				if ( ! in_array( $dim, self::DIMENSIONS, true ) ) {
					return new WP_Error(
						'search_console_dimension_unknown',
						sprintf(
							/* translators: %s: dimension name */
							__( 'Unknown dimension "%s". Allowed: %s.', 'emcp-tools' ),
							$dim,
							implode( ', ', self::DIMENSIONS )
						)
					);
				}
				if ( ! in_array( $dim, $dimensions, true ) ) {
					$dimensions[] = $dim;
				}
			}
		}
		if ( ! $dimensions ) {
			$dimensions = array( 'date' );
		}

		$filters = array();
		if ( isset( $args['filters'] ) && is_array( $args['filters'] ) ) {
			foreach ( $args['filters'] as $filter ) {
				if ( ! is_array( $filter ) || ! isset( $filter['dimension'] ) || ! isset( $filter[self::STR_EXPRESSION] ) ) {
					return new WP_Error(
						'search_console_filter_invalid',
						__( 'Every filter needs dimension and expression.', 'emcp-tools' )
					);
				}
				$filters[] = array(
					'dimension'  => (string) $filter['dimension'],
					'operator'   => isset( $filter['operator'] ) ? (string) $filter['operator'] : 'contains',
					self::STR_EXPRESSION => (string) $filter[self::STR_EXPRESSION],
				);
			}
		}

		$row_limit = 1000;
		if ( isset( $args['row_limit'] ) ) {
			$row_limit = max( 1, min( 25000, (int) $args['row_limit'] ) );
		}

		$report = array(
			'startDate' => $start,
			'endDate'   => $end,
			self::STR_DIMENSIONS => $dimensions,
			'rowLimit'  => $row_limit,
		);
		if ( $filters ) {
			foreach ( $filters as $f ) {
				if ( 'page' !== $f['dimension'] || ! in_array( $f['operator'], array( 'equals', 'contains' ), true ) ) {
					return new WP_Error(
						'search_console_filter_unsupported',
						sprintf(
							/* translators: 1: dimension, 2: operator */
							__( 'Site Kit Search Console only supports page URL filtering here; filter %1$s (%2$s) is not supported.', 'emcp-tools' ),
							$f['dimension'],
							$f['operator']
						)
					);
				}
			}
			if ( count( $filters ) > 1 ) {
				return new WP_Error(
					'search_console_filter_unsupported',
					__( 'Site Kit Search Console supports at most one page URL filter per report.', 'emcp-tools' )
				);
			}
			$report['url'] = $filters[0][self::STR_EXPRESSION];
		}

		return $report;
	}

	/**
	 * Run one validated report through the driver, with back-off.
	 *
	 * @param string $property Property id.
	 * @param array  $report   Validated report.
	 * @param int    $user_id  Caller.
	 * @return array|WP_Error
	 */
	public static function run_report( string $property, array $report, int $user_id ) {
		$backoff_key = self::backoff_key( $user_id, $property );
		$until       = get_transient( $backoff_key );
		if ( is_numeric( $until ) && (int) $until > time() ) {
			return new WP_Error(
				self::STR_SEARCH_CONSOLE_BACKOFF,
				__( self::STR_GOOGLE_RATE_LIMITED_SEARCH_CONSO, 'emcp-tools' ),
				array( self::STR_RETRY_AFTER => (int) $until - time() )
			);
		}

		$result = self::guarded(
			static function () use ( $property, $report ) {
				return self::driver()->report( $property, $report );
			}
		);

		if ( is_wp_error( $result ) ) {
			if ( self::is_quota_error( $result ) ) {
				set_transient( $backoff_key, time() + self::BACKOFF_TTL, self::BACKOFF_TTL );
			}
			return $result;
		}

		return is_array( $result ) ? $result : array();
	}

	/**
	 * Run up to five reports in one batch.
	 *
	 * Keys go out as r1..r5 (a falsy key such as "0" is replaced by
	 * Google's client with a random string) and each request
	 * carries its identifier. On a quota-looking failure one
	 * single-report retry per call tells quota from permission.
	 *
	 * @param string $property Property id.
	 * @param array  $reports  List of validated reports (max 5).
	 * @param int    $user_id  Caller.
	 * @return array|WP_Error
	 */
	public static function run_batch( string $property, array $reports, int $user_id ) {
		if ( count( $reports ) > 5 ) {
			return new WP_Error(
				'search_console_batch_too_large',
				__( 'compare-performance accepts at most five reports per call.', 'emcp-tools' )
			);
		}

		$backoff_key = self::backoff_key( $user_id, $property );
		$until       = get_transient( $backoff_key );
		if ( is_numeric( $until ) && (int) $until > time() ) {
			return new WP_Error(
				self::STR_SEARCH_CONSOLE_BACKOFF,
				__( self::STR_GOOGLE_RATE_LIMITED_SEARCH_CONSO, 'emcp-tools' ),
				array( self::STR_RETRY_AFTER => (int) $until - time() )
			);
		}

		$keyed = array();
		$i     = 0;
		foreach ( $reports as $report ) {
			++$i;
			$key             = 'r' . $i;
			$report_req      = $report;
			$report_req['identifier'] = $key;
			$keyed[ $key ]   = $report_req;
		}

		$result = self::guarded(
			static function () use ( $property, $keyed ) {
				return self::driver()->batch( $property, $keyed );
			}
		);

		$has_item_error = false;
		if ( is_array( $result ) ) {
			foreach ( $result as $item ) {
				if ( is_wp_error( $item ) ) {
					$has_item_error = true;
					break;
				}
			}
		}

		if ( is_wp_error( $result ) || $has_item_error ) {
			// One single-report retry: quota and permission look alike in a batch.
			$first = reset( $keyed );
			$retry = self::guarded(
				static function () use ( $property, $first ) {
					return self::driver()->report( $property, $first );
				}
			);
			if ( is_wp_error( $retry ) && self::is_quota_error( $retry ) ) {
				set_transient( $backoff_key, time() + self::BACKOFF_TTL, self::BACKOFF_TTL );
				return new WP_Error(
					self::STR_SEARCH_CONSOLE_BACKOFF,
					__( self::STR_GOOGLE_RATE_LIMITED_SEARCH_CONSO, 'emcp-tools' ),
					array( self::STR_RETRY_AFTER => self::BACKOFF_TTL )
				);
			}
			return $result;
		}

		return is_array( $result ) ? $result : array();
	}

	/**
	 * Run a Site Kit call with the shared-read cap denied and
	 * timeouts bounded, on fresh caches.
	 *
	 * Site Kit's selector sends a non-owner whose role is shared to
	 * the owner's token whether or not they connected; denying
	 * googlesitekit_read_shared_module_data for search-console
	 * during the call keeps reads on the caller's own connection.
	 *
	 * @param callable $fn Work.
	 * @return mixed
	 */
	public static function guarded( callable $fn ) {
		$deny = static function ( $caps, $cap, $user_id, $args ) {
			if ( 'googlesitekit_read_shared_module_data' === $cap && isset( $args[0] ) && 'search-console' === $args[0] ) {
				return array( 'do_not_allow' );
			}
			return $caps;
		};
		$timeouts = static function ( $config ) {
			$config['timeout']         = 15;
			$config['connect_timeout'] = 5;
			return $config;
		};

		add_filter( 'map_meta_cap', $deny, PHP_INT_MAX, 4 );
		add_filter( 'googlesitekit_http_client_config', $timeouts, PHP_INT_MAX );

		// A stdio process with a cached user_meta could refresh with a revoked token.
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_delete( get_current_user_id(), 'user_meta' );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		try {
			return $fn();
		} finally {
			remove_filter( 'map_meta_cap', $deny, PHP_INT_MAX );
			remove_filter( 'googlesitekit_http_client_config', $timeouts, PHP_INT_MAX );
		}
	}

	/** Whether an error looks like a Google quota refusal (403 quotaExceeded). */
	public static function is_quota_error( $error ): bool {
		if ( ! is_wp_error( $error ) ) {
			return false;
		}
		$data = $error->get_error_data();
		if ( is_array( $data ) && isset( $data['status'] ) && 403 === (int) $data['status'] ) {
			$message = strtolower( $error->get_error_message() );
			return false !== strpos( $message, 'quota' ) || false !== strpos( $message, 'rate' ) || false !== strpos( $message, 'limit' );
		}
		return false !== strpos( strtolower( $error->get_error_code() ), 'quota' );
	}

	/** Cache key: user, connection, property and arguments. */
	public static function cache_key( int $user_id, string $connection, string $property, array $report ): string {
		return 'emcp_sksc_' . hash( 'sha256', $user_id . '|' . $connection . '|' . $property . '|' . wp_json_encode( $report ) );
	}

	/** Back-off transient key. */
	public static function backoff_key( int $user_id, string $property ): string {
		return 'emcp_sksc_backoff_' . hash( 'sha256', $user_id . '|' . $property );
	}

	/**
	 * Connection fingerprint: hash of the profile email and the
	 * generation meta, never the stored refresh token (Site Kit
	 * re-encrypts it with a random IV on every hourly refresh).
	 *
	 * @param int $user_id Caller.
	 * @return string
	 */
	public static function connection_fingerprint( int $user_id ): string {
		$email = '';
		$user  = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( $user && isset( $user->user_email ) ) {
			$email = (string) $user->user_email;
		}
		$gen = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, 'emcp_sksc_gen', true ) : '';
		return hash( 'sha256', strtolower( $email ) . '|' . (string) $gen );
	}

	/** Whether the caller holds a refresh token (a connection with none is never cached). */
	public static function has_refresh_token( int $user_id ): bool {
		if ( function_exists( 'get_user_option' ) ) {
			$token = get_user_option( 'googlesitekit_refresh_token', $user_id );
			if ( is_string( $token ) && '' !== $token ) {
				return true;
			}
		}
		$token = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, 'googlesitekit_refresh_token', true ) : '';
		return is_string( $token ) && '' !== $token;
	}

	/**
	 * Scrub Google error text for forwarding.
	 *
	 * Only a 400 forwards Google's text; everything else gets fixed
	 * text, because transport errors carry the request URI (which
	 * holds the property).
	 *
	 * @param WP_Error $error Error.
	 * @return WP_Error
	 */
	public static function scrub_error( WP_Error $error ): WP_Error {
		$code = $error->get_error_code();
		if ( in_array( $code, array( 'search_console_bad_request', 'search_console_quota', self::STR_SEARCH_CONSOLE_BACKOFF, 'search_console_unavailable' ), true ) ) {
			return $error;
		}
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

		if ( 400 === $status ) {
			$text = preg_replace( '#https?://\S+#', '[url removed]', $error->get_error_message() );
			return new WP_Error( 'search_console_bad_request', $text ? $text : __( 'Google refused the report.', 'emcp-tools' ) );
		}

		if ( self::is_quota_error( $error ) ) {
			return new WP_Error(
				'search_console_quota',
				__( 'Google rate-limited Search Console. Wait a few minutes and retry.', 'emcp-tools' )
			);
		}

		return new WP_Error(
			'search_console_error',
			__( 'Search Console did not answer. Check the Site Kit connection status.', 'emcp-tools' )
		);
	}
}

/**
 * Native driver: talks to Site Kit's Search Console module objects.
 *
 * Kept deliberately small: it builds fresh module objects per call
 * (long-lived processes hold stale settings otherwise) and uses
 * only the two sanctioned datapoints.
 */
class EMCP_Tools_Sitekit_SC_Native_Driver implements EMCP_Tools_Sitekit_SC_Driver {

	public function report( string $property, array $report ) {
		$module = $this->module();
		if ( is_wp_error( $module ) ) {
			return $module;
		}
		try {
			$result = $module->get_data( 'searchanalytics', $report );
		} catch ( Throwable $e ) {
			return new WP_Error( 'search_console_exception', $e->getMessage() );
		}
		return $this->normalize( $result );
	}

	public function batch( string $property, array $reports ) {
		$module = $this->module();
		if ( is_wp_error( $module ) ) {
			return $module;
		}
		try {
			$result = $module->set_data( 'searchanalytics-batch', array( 'requests' => $reports ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'search_console_exception', $e->getMessage() );
		}
		return $this->normalize( $result );
	}

	/** Fresh Search Console module object, or WP_Error. */
	private function module() {
		if ( ! class_exists( 'Google\Site_Kit\Modules\Search_Console' ) ) {
			return new WP_Error(
				'search_console_unavailable',
				__( 'Site Kit Search Console module is not available in this build.', 'emcp-tools' )
			);
		}
		$class = 'Google\Site_Kit\Modules\Search_Console';
		try {
			if ( class_exists( 'Google\Site_Kit\Plugin' ) && method_exists( 'Google\Site_Kit\Plugin', 'instance' ) ) {
				$context = \Google\Site_Kit\Plugin::instance()->context();
				return new $class( $context );
			}
			if ( class_exists( 'Google\Site_Kit\Context' ) && defined( 'GOOGLESITEKIT_PLUGIN_MAIN_FILE' ) ) {
				$context = new \Google\Site_Kit\Context( GOOGLESITEKIT_PLUGIN_MAIN_FILE );
				return new $class( $context );
			}
			return new $class();
		} catch ( Throwable $e ) {
			return new WP_Error( 'search_console_unavailable', $e->getMessage() );
		}
	}

	/** Normalise a driver result to rows or a scrubbed error. */
	private function normalize( $result ) {
		if ( is_wp_error( $result ) ) {
			return EMCP_Tools_Sitekit_Search_Console_Api::scrub_error( $result );
		}
		return is_array( $result ) ? $result : array();
	}
}
