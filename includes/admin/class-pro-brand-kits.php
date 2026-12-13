<?php
/**
 * Fetches and caches the premium Brand Kits library from emcptools.com,
 * and orchestrates applying a kit to the active Elementor kit.
 *
 * Mirror of class-pro-templates.php for brand kits: same auth flow, same 24h
 * transient cache, different endpoint and bundle shape. `apply_kit()` is a thin
 * orchestrator that routes ALL writes through EMCP_Tools_System_Kit_Writer
 * (§ 4.2.1) — it never calls the abilities.
 *
 * See docs/BRAND_KITS_PLAN.md §§ 2.3, 3.2, 4.2.
 *
 * @package EMCP_Tools
 * @since   1.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Premium brand kits service.
 *
 * @since 1.8.0
 */
class EMCP_Tools_Pro_Brand_Kits {

	private const STR_EMCP_TOOLS_FS = 'emcp_tools_fs';
    private const STR_CATEGORIES = 'categories';
    /**
	 * Transient key for the cached bundle.
	 *
	 * @var string
	 */
	const CACHE_KEY = 'emcp_tools_pro_brand_kits_bundle';

	/**
	 * Transient TTL in seconds. 24 hours.
	 *
	 * @var int
	 */
	const CACHE_TTL = 86400;

	/**
	 * Durable option mirroring the last successful bundle. The transient is just
	 * a 24h freshness cache that can expire/evict; this option never expires, so
	 * the Brand Kits count + library keep showing the last synced set instead of
	 * resetting to 0. Stored non-autoloaded.
	 *
	 * @var string
	 */
	const STORE_KEY = 'emcp_tools_pro_brand_kits_store';

	/**
	 * Cron hook that re-fetches the bundle in the background when stale.
	 *
	 * @var string
	 */
	const REFRESH_HOOK = 'emcp_tools_refresh_pro_brand_kits';

	/** Option holding site-custom brand kits. */
	const CUSTOM_KEY = 'emcp_tools_custom_brand_kits';

	/**
	 * Whether the current site can access the brand kits library.
	 *
	 * @since 1.8.0
	 *
	 * @return bool
	 */
	public static function user_has_access(): bool {
		$local_bundle = EMCP_TOOLS_DIR . 'assets/brand-kits/pro-brand-kits.json';
		if ( is_readable( $local_bundle ) ) {
			return true;
		}
		return function_exists( self::STR_EMCP_TOOLS_FS ) && emcp_tools_fs()->can_use_premium_code();
	}

	/**
	 * Get the brand kits bundle from the self-hosted local JSON + site-custom kits.
	 *
	 * @since 1.8.0
	 *
	 * @param bool $force_refresh Bypass the transient cache.
	 * @return array|WP_Error
	 */
	public static function get_bundle( bool $force_refresh = false ) {
		if ( $force_refresh ) {
			self::flush_cache();
		}

		$local_bundle = EMCP_TOOLS_DIR . 'assets/brand-kits/pro-brand-kits.json';
		if ( file_exists( $local_bundle ) && is_readable( $local_bundle ) ) {
			$data = json_decode( (string) file_get_contents( $local_bundle ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $data ) && ! empty( $data[self::STR_CATEGORIES] ) ) {
				$custom = get_option( self::CUSTOM_KEY, array() );
				if ( is_array( $custom ) && ! empty( $custom ) ) {
					array_unshift(
						$data[self::STR_CATEGORIES],
						array(
							'slug'  => 'custom',
							'label' => __( 'Custom Kits', 'emcp-tools' ),
							'kits'  => array_values( $custom ),
						)
					);
				}
				return $data;
			}
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$stored = get_option( self::STORE_KEY );
		if ( is_array( $stored ) && ! empty( $stored[self::STR_CATEGORIES] ) ) {
			return $stored;
		}

		return new WP_Error( 'missing_bundle', __( 'Local Brand Kits library file is missing.', 'emcp-tools' ) );
	}

	/**
	 * Find a specific kit by category + slug, or by slug alone (first match).
	 *
	 * @since 1.8.0
	 *
	 * @param string $kit_slug      The kit slug.
	 * @param string $category_slug Optional category slug to disambiguate.
	 * @return array|null
	 */
	public static function find_kit( string $kit_slug, string $category_slug = '' ): ?array {
		$bundle = self::get_bundle();
		if ( is_wp_error( $bundle ) || ! is_array( $bundle ) ) {
			return null;
		}

		foreach ( $bundle[self::STR_CATEGORIES] ?? array() as $category ) {
			if ( '' !== $category_slug && ( $category['slug'] ?? '' ) !== $category_slug ) {
				continue;
			}
			foreach ( $category['kits'] ?? array() as $kit ) {
				if ( ( $kit['slug'] ?? '' ) === $kit_slug ) {
					return $kit;
				}
			}
		}

		return null;
	}

	/**
	 * Apply a kit (already resolved from the bundle) to the active Elementor
	 * kit. Thin orchestrator over the shared writer service.
	 *
	 * @since 1.8.0
	 *
	 * @param array $kit A kit entry from the bundle (see § 3.1 shape).
	 * @return array|WP_Error Summary of what was applied.
	 */
	public static function apply_kit( array $kit ) {
		if ( ! class_exists( 'EMCP_Tools_System_Kit_Writer' ) ) {
			return new WP_Error( 'no_writer', __( 'The kit writer service is unavailable.', 'emcp-tools' ) );
		}

		// Delegate to the neutral writer orchestrator (capability-gated per
		// write). Applying is a free feature as of 1.9.0; the Pro value is the
		// larger remote library + the MCP brand-kit tools, gated elsewhere.
		return EMCP_Tools_System_Kit_Writer::apply_kit( $kit );
	}

	/**
	 * Total kit count for the admin stats bar. Reads the local bundle without
	 * performing any remote HTTP request.
	 *
	 * @since 1.8.0
	 *
	 * @return int
	 */
	public static function count_cached_kits(): int {
		$bundle = self::get_bundle();
		if ( ! is_array( $bundle ) || empty( $bundle[self::STR_CATEGORIES] ) ) {
			return 0;
		}
		$total = 0;
		foreach ( $bundle[self::STR_CATEGORIES] as $category ) {
			if ( ! empty( $category['kits'] ) && is_array( $category['kits'] ) ) {
				$total += count( $category['kits'] );
			}
		}
		return $total;
	}

	/**
	 * Clear the cached bundle.
	 *
	 * @since 1.8.0
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}
}
