<?php
/**
 * Fetches and caches the premium prompts library from emcptools.com.
 *
 * The prompt content lives on the server, not in the plugin zip. The plugin
 * sends the active Freemius license key via Authorization header to a
 * license-gated endpoint; the server validates with Freemius's API
 * (including the site-binding check) and returns the full bundle, which
 * the plugin caches for 24 hours.
 *
 * @package EMCP_Tools
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Premium prompts service.
 *
 * @since 1.7.0
 */
class EMCP_Tools_Pro_Prompts {

	private const STR_EMCP_TOOLS_FS = 'emcp_tools_fs';
    private const STR_CATEGORIES = 'categories';
    /**
	 * Transient key for the cached manifest + content bundle.
	 *
	 * @var string
	 */
	const CACHE_KEY = 'emcp_tools_pro_prompts_bundle';

	/**
	 * Transient TTL in seconds. 24 hours.
	 *
	 * @var int
	 */
	const CACHE_TTL = 86400;

	/**
	 * Durable option mirroring the last successful bundle. The transient is just
	 * a 24h freshness cache that can expire or be evicted (object cache); this
	 * option never expires, so the Prompts count + tab keep showing the last
	 * synced library instead of resetting to the bundled fallback. Stored
	 * non-autoloaded (it can be large).
	 *
	 * @var string
	 */
	const STORE_KEY = 'emcp_tools_pro_prompts_store';

	/**
	 * Cron hook that re-fetches the bundle in the background when the transient
	 * is stale, so an expired cache self-heals without a manual "Sync Library".
	 *
	 * @var string
	 */
	const REFRESH_HOOK = 'emcp_tools_refresh_pro_prompts';

	/** Option holding site-custom prompts. */
	const CUSTOM_KEY = 'emcp_tools_custom_prompts';

	/**
	 * Whether the current site can access the prompts library.
	 *
	 * @since 1.7.0
	 *
	 * @return bool
	 */
	public static function user_has_access(): bool {
		$local_bundle = EMCP_TOOLS_DIR . 'assets/prompts/prompts-bundle.json';
		if ( is_readable( $local_bundle ) ) {
			return true;
		}
		return function_exists( self::STR_EMCP_TOOLS_FS ) && emcp_tools_fs()->can_use_premium_code();
	}

	/**
	 * Load the bundled prompts JSON and merge any site-custom prompts.
	 *
	 * @return array|null
	 */
	private static function load_local_bundle(): ?array {
		$local_bundle = EMCP_TOOLS_DIR . 'assets/prompts/prompts-bundle.json';
		if ( ! file_exists( $local_bundle ) || ! is_readable( $local_bundle ) ) {
			return null;
		}
		$data = json_decode( (string) file_get_contents( $local_bundle ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $data ) || empty( $data[self::STR_CATEGORIES] ) ) {
			return null;
		}
		$custom = get_option( self::CUSTOM_KEY, array() );
		if ( is_array( $custom ) && ! empty( $custom ) ) {
			array_unshift(
				$data[self::STR_CATEGORIES],
				array(
					'slug'    => 'custom',
					'label'   => __( 'Custom Prompts', 'emcp-tools' ),
					'prompts' => array_values( $custom ),
				)
			);
		}
		return $data;
	}

	/**
	 * Returns the cached or bundled prompts without remote fetching.
	 *
	 * @since 3.21.3
	 *
	 * @return array|null
	 */
	public static function cached_bundle() {
		$local = self::load_local_bundle();
		if ( null !== $local ) {
			return $local;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && ! empty( $cached[self::STR_CATEGORIES] ) ) {
			return $cached;
		}

		$stored = get_option( self::STORE_KEY );
		if ( is_array( $stored ) && ! empty( $stored[self::STR_CATEGORIES] ) ) {
			return $stored;
		}

		return null;
	}

	/**
	 * Get the prompts bundle. Returns the cached copy when available.
	 *
	 * Bundle structure:
	 * [
	 *   'fetched_at' => int (unix timestamp),
	 *   'categories' => [
	 *     [
	 *       'slug'    => 'food-dining',
	 *       'label'   => 'Food & Dining',
	 *       'prompts' => [
	 *         [
	 *           'slug'        => 'bakery',
	 *           'title'       => 'Bakery',
	 *           'description' => 'Warm, charming landing page for an artisan bakery.',
	 *           'content'     => '<full markdown body>',
	 *         ],
	 *         ...
	 *       ],
	 *     ],
	 *     ...
	 *   ],
	 * ]
	 *
	 * @since 1.7.0
	 *
	 * @param bool $force_refresh Bypass the local cache.
	 * @return array|WP_Error Bundle on success, WP_Error on failure.
	 */
	public static function get_bundle( bool $force_refresh = false ) {
		if ( $force_refresh ) {
			self::flush_cache();
		}

		$local = self::load_local_bundle();
		if ( null !== $local ) {
			return $local;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$stored = get_option( self::STORE_KEY );
		if ( is_array( $stored ) && ! empty( $stored[self::STR_CATEGORIES] ) ) {
			return $stored;
		}

		return new WP_Error( 'missing_bundle', __( 'Local Prompts library file is missing.', 'emcp-tools' ) );
	}

	/**
	 * Non-blocking prompt count for the admin stats bar.
	 *
	 * @since 2.1.0
	 *
	 * @return int
	 */
	public static function cached_count(): int {
		$bundle = self::get_bundle();
		if ( ! is_array( $bundle ) || empty( $bundle[self::STR_CATEGORIES] ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $bundle[self::STR_CATEGORIES] as $category ) {
			if ( ! empty( $category['prompts'] ) && is_array( $category['prompts'] ) ) {
				$count += count( $category['prompts'] );
			}
		}
		return $count;
	}

	/**
	 * Clear the cached bundle.
	 *
	 * @since 1.7.0
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}
}
