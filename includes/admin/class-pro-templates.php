<?php
/**
 * Fetches and caches the premium templates library from emcptools.com.
 *
 * Mirror of class-pro-prompts.php for templates. Same auth flow, different
 * endpoint and bundle shape. Each template's `data` field is an Elementor
 * element tree that can be imported into a new or existing page.
 *
 * @package EMCP_Tools
 * @since   1.7.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Premium templates service.
 *
 * @since 1.7.1
 */
class EMCP_Tools_Pro_Templates {

	private const STR_EMCP_TOOLS_FS = 'emcp_tools_fs';
    private const STR_CATEGORIES = 'categories';
    private const STR_FETCHED_AT = 'fetched_at';
    private const STR_TEMPLATE_NOT_FOUND = 'template_not_found';
    private const STR_PAGE_SETTINGS = 'page_settings';
    /**
	 * Transient key for the cached bundle (legacy whole-bundle cache).
	 *
	 * @var string
	 */
	const CACHE_KEY = 'emcp_tools_pro_templates_bundle';

	/**
	 * Per-template store manifest key (version 2).
	 *
	 * The manifest holds fetched_at plus an index (categories and
	 * templates without heavy fields). Each template's full entry
	 * lives in ITEM_KEY rows named by content hash, so listing and
	 * reading one template never decode the whole library.
	 */
	const STORE_KEY = 'emcp_tools_pro_templates_store_v2';

	/** Legacy chunk rows from 3.20 to 3.22 (migrated on first read). */
	const CHUNK_KEY = 'emcp_tools_pro_templates_chunks';

	/** Heavy fields kept out of the index. */
	const HEAVY = array( 'data', 'page_settings', 'classes', 'variables', 'theme_style', 'assets' );

	/** Per-template row prefix. */
	const ITEM_KEY = 'emcp_tools_pro_templates_item_';

	/** Slice size for item rows (bytes of ASCII JSON). */
	const SLICE = 524288;

	/**
	 * Transient TTL in seconds. 24 hours.
	 *
	 * @var int
	 */
	const CACHE_TTL = 86400;

	/**
	 * Default endpoint. Filterable via `emcp_tools_pro_templates_endpoint`.
	 *
	 * @var string
	 */
	const DEFAULT_ENDPOINT = 'https://emcptools.com/api/emcp/templates.json';

	/**
	 * Whether the current site can access premium templates.
	 *
	 * @since 1.7.1
	 *
	 * @return bool
	 */
	public static function user_has_access(): bool {
		if ( ! function_exists( self::STR_EMCP_TOOLS_FS ) ) {
			return false;
		}
		return emcp_tools_fs()->can_use_premium_code();
	}

	/**
	 * Returns the cached or bundled templates without remote fetching.
	 *
	 * @since 3.21.3
	 *
	 * @return array|null
	 */
	public static function cached_bundle() {
		$local_bundle = EMCP_TOOLS_DIR . 'assets/templates/templates-bundle.json';
		if ( file_exists( $local_bundle ) && is_readable( $local_bundle ) ) {
			$data = json_decode( (string) file_get_contents( $local_bundle ), true );
			if ( is_array( $data ) && ! empty( $data[self::STR_CATEGORIES] ) ) {
				return $data;
			}
		}

		$index = self::index_bundle();
		if ( null !== $index ) {
			return $index;
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && ! empty( $cached[self::STR_CATEGORIES] ) ) {
			return $cached;
		}

		return null;
	}

	/**
	 * The stored index (manifest) bundle, or null when no store exists.
	 *
	 * Index templates carry no heavy fields; find_template() reads
	 * the full entry on demand.
	 */
	public static function index_bundle() {
		$manifest = get_transient( self::STORE_KEY );
		if ( is_array( $manifest ) && isset( $manifest['index'] ) && is_array( $manifest['index'] ) ) {
			return $manifest['index'];
		}

		// Migrate a legacy chunked store on first read.
		if ( self::migrate_legacy_chunks() ) {
			$manifest = get_transient( self::STORE_KEY );
			if ( is_array( $manifest ) && isset( $manifest['index'] ) && is_array( $manifest['index'] ) ) {
				return $manifest['index'];
			}
		}

		return null;
	}

	/** Migrate 3.20 to 3.22 chunk rows into the per-template store. */
	private static function migrate_legacy_chunks(): bool {
		$chunks = get_transient( self::CHUNK_KEY );
		if ( ! is_array( $chunks ) || ! $chunks ) {
			return false;
		}
		$json = implode( '', array_map( 'strval', $chunks ) );
		$bundle = json_decode( $json, true );
		if ( ! is_array( $bundle ) || ! isset( $bundle[self::STR_CATEGORIES] ) ) {
			return false;
		}
		$ok = self::ingest( $bundle, false );
		if ( $ok ) {
			delete_transient( self::CHUNK_KEY );
		}
		return $ok;
	}

	/**
	 * Store a decoded bundle in the per-template store.
	 *
	 * Rows are named by content hash; the manifest write is the
	 * switch. Rows only the old manifest named are deleted after
	 * it. A failed save removes what it wrote and leaves the
	 * previous library readable.
	 *
	 * @param array $bundle    Decoded bundle.
	 * @param bool  $rewrite_all Rewrite every row (manual Sync heal).
	 * @return bool
	 */
	private static function ingest( array $bundle, bool $rewrite_all = false ): bool {
		$old = get_transient( self::STORE_KEY );
		$old_items = is_array( $old ) && isset( $old['items'] ) && is_array( $old['items'] ) ? $old['items'] : array();

		$old_keys = array();
		foreach ( $old_items as $keys ) {
			foreach ( (array) $keys as $k ) {
				$old_keys[ (string) $k ] = true;
			}
		}

		$index = array(
			self::STR_FETCHED_AT => isset( $bundle[self::STR_FETCHED_AT] ) ? (int) $bundle[self::STR_FETCHED_AT] : time(),
			self::STR_CATEGORIES => array(),
		);
		$items      = array();
		$written    = array();
		$by_cat_tpl = array();

		foreach ( (array) ( $bundle[self::STR_CATEGORIES] ?? array() ) as $category ) {
			if ( ! is_array( $category ) ) {
				continue;
			}
			$cat_slug = isset( $category['slug'] ) ? (string) $category['slug'] : '';
			$cat_out  = array(
				'slug'      => $cat_slug,
				'label'     => isset( $category['label'] ) ? (string) $category['label'] : '',
				'templates' => array(),
			);
			foreach ( (array) ( $category['templates'] ?? array() ) as $template ) {
				if ( ! is_array( $template ) ) {
					continue;
				}
				$light = $template;
				foreach ( self::HEAVY as $field ) {
					unset( $light[ $field ] );
				}
				$cat_out['templates'][] = $light;

				$json = wp_json_encode( $template );
				if ( ! is_string( $json ) || '' === $json ) {
					continue;
				}
				$hash     = hash( 'sha256', $json );
				$tpl_slug = isset( $template['slug'] ) ? (string) $template['slug'] : '';
				if ( '' !== $cat_slug && '' !== $tpl_slug ) {
					$by_cat_tpl[ $cat_slug ][ $tpl_slug ] = $hash;
				}
				$base   = self::ITEM_KEY . $hash . '_';
				$keys   = array();
				$slices = str_split( $json, self::SLICE );
				foreach ( $slices as $i => $slice ) {
					$key = $base . $i;
					$keys[] = $key;
					$unchanged = ! $rewrite_all && isset( $old_items[ $hash ] ) && in_array( $key, (array) $old_items[ $hash ], true );
					if ( ! $unchanged ) {
						if ( ! set_transient( $key, $slice, self::CACHE_TTL ) ) {
							foreach ( $written as $k ) {
								if ( ! isset( $old_keys[ $k ] ) ) {
									delete_transient( $k );
								}
							}
							return false;
						}
						$written[] = $key;
						if ( function_exists( 'wp_cache_delete' ) ) {
							wp_cache_delete( $key, 'transient' );
						}
					}
				}
				$items[ $hash ] = $keys;
			}
			$index[self::STR_CATEGORIES][] = $cat_out;
		}

		$manifest = array(
			'version'    => 2,
			self::STR_FETCHED_AT => $index[self::STR_FETCHED_AT],
			'index'      => $index,
			'items'      => $items,
			'lookup'     => $by_cat_tpl,
		);
		if ( ! set_transient( self::STORE_KEY, $manifest, self::CACHE_TTL ) ) {
			foreach ( $written as $k ) {
				if ( ! isset( $old_keys[ $k ] ) ) {
					delete_transient( $k );
				}
			}
			return false;
		}

		// Delete rows only the old manifest named.
		foreach ( $old_items as $hash => $keys ) {
			if ( isset( $items[ $hash ] ) ) {
				continue;
			}
			foreach ( (array) $keys as $key ) {
				delete_transient( (string) $key );
			}
		}

		return true;
	}

	/**
	 * Read one full template entry from the per-template store.
	 *
	 * @param string $category_slug Category slug.
	 * @param string $template_slug Template slug.
	 * @return array|null Full entry (heavy fields included), or null.
	 */
	public static function read_template( string $category_slug, string $template_slug ): ?array {
		$manifest = get_transient( self::STORE_KEY );
		if ( ! is_array( $manifest ) || ! isset( $manifest['items'] ) || ! is_array( $manifest['items'] ) ) {
			return null;
		}
		$direct_hash = $manifest['lookup'][ $category_slug ][ $template_slug ] ?? null;
		if ( is_string( $direct_hash ) && isset( $manifest['items'][ $direct_hash ] ) ) {
			$json = '';
			foreach ( (array) $manifest['items'][ $direct_hash ] as $key ) {
				$part = get_transient( (string) $key );
				if ( ! is_string( $part ) ) {
					return null;
				}
				$json .= $part;
			}
			$template = json_decode( $json, true );
			return is_array( $template ) ? $template : null;
		}
		if ( ! self::template_in_category( $manifest, $category_slug, $template_slug ) ) {
			return null;
		}
		foreach ( $manifest['items'] as $hash => $keys ) {
			$json = '';
			foreach ( (array) $keys as $key ) {
				$part = get_transient( (string) $key );
				if ( ! is_string( $part ) ) {
					continue 2;
				}
				$json .= $part;
			}
			$template = json_decode( $json, true );
			if ( is_array( $template ) && ( $template['slug'] ?? '' ) === $template_slug ) {
				return $template;
			}
		}
		return null;
	}

	/** Whether the index lists a template under a category. */
	private static function template_in_category( array $manifest, string $category, string $slug ): bool {
		foreach ( (array) ( $manifest['index'][self::STR_CATEGORIES] ?? array() ) as $cat ) {
			if ( ( $cat['slug'] ?? '' ) !== $category ) {
				continue;
			}
			foreach ( (array) ( $cat['templates'] ?? array() ) as $tpl ) {
				if ( ( $tpl['slug'] ?? '' ) === $slug ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Get the templates bundle. Returns cached copy when available.
	 *
	 * Bundle shape:
	 *   [
	 *     'fetched_at' => int,
	 *     'categories' => [
	 *       [
	 *         'slug'      => 'hero-sections',
	 *         'label'     => 'Hero Sections',
	 *         'templates' => [
	 *           [
	 *             'slug'          => 'bakery-hero',
	 *             'title'         => 'Bakery Hero',
	 *             'description'   => '...',
	 *             'thumbnail_url' => 'https://...' (optional),
	 *             'data'          => [ ... Elementor elements ... ],
	 *           ],
	 *         ],
	 *       ],
	 *     ],
	 *   ]
	 *
	 * @since 1.7.1
	 *
	 * @param bool $force_refresh Bypass the local cache.
	 * @return array|WP_Error
	 */
	public static function get_bundle( bool $force_refresh = false ) {
		$local_bundle = EMCP_TOOLS_DIR . 'assets/templates/templates-bundle.json';
		if ( file_exists( $local_bundle ) && is_readable( $local_bundle ) ) {
			$data = json_decode( (string) file_get_contents( $local_bundle ), true );
			if ( is_array( $data ) && ! empty( $data[self::STR_CATEGORIES] ) ) {
				return $data;
			}
		}

		if ( ! $force_refresh ) {
			$index = self::index_bundle();
			if ( null !== $index ) {
				return $index;
			}
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		return self::fetch_remote_bundle();
	}

	/**
	 * Find a specific template by its category and slug. Returns the template
	 * entry (with the `data` array) or null if not found.
	 *
	 * @since 1.7.1
	 *
	 * @param string $category_slug
	 * @param string $template_slug
	 * @return array|null
	 */
	public static function find_template( string $category_slug, string $template_slug ): ?array {
		// Per-template store first: one template's rows only.
		$stored = self::read_template( $category_slug, $template_slug );
		if ( null !== $stored ) {
			return $stored;
		}

		$bundle = self::get_bundle();
		if ( is_wp_error( $bundle ) || ! is_array( $bundle ) ) {
			return null;
		}
		foreach ( $bundle[self::STR_CATEGORIES] ?? array() as $category ) {
			if ( ( $category['slug'] ?? '' ) !== $category_slug ) {
				continue;
			}
			foreach ( $category['templates'] ?? array() as $template ) {
				if ( ( $template['slug'] ?? '' ) === $template_slug ) {
					return $template;
				}
			}
		}
		return null;
	}

	/**
	 * Hit the remote endpoint, validate the response, store it in cache.
	 *
	 * @since 1.7.1
	 *
	 * @return array|WP_Error
	 */
	private static function fetch_remote_bundle() {
		$license_key = self::get_license_key();
		$license_id  = self::get_license_id();
		if ( '' === $license_key || '' === $license_id ) {
			return new WP_Error( 'no_license_key', __( 'No active EMCP Tools Pro license was found on this site.', 'emcp-tools' ) );
		}

		$endpoint = apply_filters( 'emcp_tools_pro_templates_endpoint', self::DEFAULT_ENDPOINT );

		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept'                => 'application/json',
					'Authorization'         => 'Bearer ' . $license_key,
					'X-EMCP-License-Id'     => $license_id,
					'X-EMCP-Site'           => home_url(),
					'X-EMCP-Plugin-Version' => EMCP_TOOLS_VERSION,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 403 === $code ) {
			return new WP_Error(
				'forbidden',
				__( 'Premium Templates are unavailable on this site. Make sure your EMCP Tools Pro license is active and this site is on its activated-sites list. Contact support if the issue persists.', 'emcp-tools' )
			);
		}

		if ( 429 === $code ) {
			return new WP_Error(
				'rate_limited',
				__( 'Premium Templates endpoint is rate-limiting this site. Try again in a few minutes.', 'emcp-tools' )
			);
		}

		if ( 200 !== $code ) {
			return new WP_Error(
				'remote_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Templates endpoint returned HTTP %d. Please try again later or contact support.', 'emcp-tools' ),
					$code
				)
			);
		}

		$body   = wp_remote_retrieve_body( $response );
		$bundle = json_decode( $body, true );

		if ( ! is_array( $bundle ) || ! isset( $bundle[self::STR_CATEGORIES] ) || ! is_array( $bundle[self::STR_CATEGORIES] ) ) {
			return new WP_Error( 'invalid_payload', __( 'Templates endpoint returned an unexpected payload.', 'emcp-tools' ) );
		}

		$bundle[self::STR_FETCHED_AT] = time();

		// Store per template (manual Sync rewrites every row so a
		// damaged row heals); keep the legacy whole-bundle cache
		// only as a fallback when the store cannot be written.
		if ( ! self::ingest( $bundle, true ) ) {
			set_transient( self::CACHE_KEY, $bundle, self::CACHE_TTL );
		} else {
			delete_transient( self::CACHE_KEY );
		}

		return $bundle;
	}

	/**
	 * Returns the active license key from Freemius, or empty string.
	 *
	 * @since 1.7.1
	 *
	 * @return string
	 */
	private static function get_license_key(): string {
		if ( ! function_exists( self::STR_EMCP_TOOLS_FS ) ) {
			return '';
		}
		$license = emcp_tools_fs()->_get_license();
		if ( ! $license || empty( $license->secret_key ) ) {
			return '';
		}
		return (string) $license->secret_key;
	}

	/**
	 * Returns the active license's numeric Freemius ID, or empty string.
	 *
	 * @since 1.7.1
	 *
	 * @return string
	 */
	private static function get_license_id(): string {
		if ( ! function_exists( self::STR_EMCP_TOOLS_FS ) ) {
			return '';
		}
		$license = emcp_tools_fs()->_get_license();
		if ( ! $license || empty( $license->id ) ) {
			return '';
		}
		return (string) $license->id;
	}

	/**
	 * Clear the cached bundle.
	 *
	 * @since 1.7.1
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Apply a template to a target page (existing or new).
	 *
	 * Creates a new Elementor-enabled page if $target_post_id is 0, otherwise
	 * replaces the target page's Elementor data with the template's data.
	 *
	 * @since 1.7.1
	 *
	 * @param string $category_slug
	 * @param string $template_slug
	 * @param int    $target_post_id  0 to create a new page; otherwise an existing post ID.
	 * @return array|WP_Error { post_id, edit_url, view_url, action: 'created'|'replaced' }
	 */
	public static function apply_template( string $category_slug, string $template_slug, int $target_post_id ) {
		$template = self::find_template( $category_slug, $template_slug );
		if ( ! $template || empty( $template['data'] ) || ! is_array( $template['data'] ) ) {
			return new WP_Error( self::STR_TEMPLATE_NOT_FOUND, __( 'Template not found in the cached bundle. Try clicking Sync Library first.', 'emcp-tools' ) );
		}

		// Bricks entries go to the Bricks importer, never Elementor data.
		if ( 'bricks' === (string) ( $template['builder'] ?? '' ) ) {
			if ( ! class_exists( 'EMCP_Tools_Bricks_Template_Importer' ) ) {
				return new WP_Error( self::STR_TEMPLATE_NOT_FOUND, __( 'Bricks template support is unavailable in this build.', 'emcp-tools' ) );
			}
			$result = EMCP_Tools_Bricks_Template_Importer::apply( $template, 'page' );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( class_exists( 'EMCP_Tools_Usage_Telemetry' ) ) {
				EMCP_Tools_Usage_Telemetry::record( 'templates', $template_slug, $category_slug );
			}
			return array(
				'post_id'  => $result['post_id'],
				'edit_url' => $result['edit_url'],
				'view_url' => $result['view_url'],
				'action'   => 'created',
			);
		}

		$elementor_data = $template['data'];

		if ( $target_post_id > 0 ) {
			$post = get_post( $target_post_id );
			if ( ! $post ) {
				return new WP_Error( 'post_not_found', __( 'The target page no longer exists.', 'emcp-tools' ) );
			}
			if ( ! current_user_can( 'edit_post', $target_post_id ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to edit that page.', 'emcp-tools' ) );
			}
			$post_id = $target_post_id;
			$action  = 'replaced';
		} else {
			if ( ! current_user_can( 'edit_pages' ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to create pages.', 'emcp-tools' ) );
			}
			$post_id = wp_insert_post(
				array(
					'post_title'  => isset( $template['title'] ) ? (string) $template['title'] : __( 'Untitled Template', 'emcp-tools' ),
					'post_type'   => 'page',
					'post_status' => 'draft',
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			$action = 'created';
		}

		// Persist the Elementor element tree. wp_slash() so backslashes inside
		// the template content (rare but possible) don't get stripped by
		// update_post_meta().
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $elementor_data ) ) );
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_template_type', 'wp-page' );

		// Page-level settings (background, padding, hide_title, etc.) when the
		// template ships them — common in Elementor's native exports.
		if ( ! empty( $template[self::STR_PAGE_SETTINGS] ) && is_array( $template[self::STR_PAGE_SETTINGS] ) ) {
			update_post_meta( $post_id, '_elementor_page_settings', $template[self::STR_PAGE_SETTINGS] );
		}

		// Trigger Elementor's CSS regeneration if available.
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}

		// Anonymous usage telemetry (module-gated, fire-and-forget).
		if ( class_exists( 'EMCP_Tools_Usage_Telemetry' ) ) {
			EMCP_Tools_Usage_Telemetry::record( 'templates', $template_slug, $category_slug );
		}

		$edit_url = admin_url( 'post.php?post=' . $post_id . '&action=elementor' );
		$view_url = get_permalink( $post_id );

		return array(
			'post_id'  => $post_id,
			'edit_url' => $edit_url,
			'view_url' => $view_url ? $view_url : '',
			'action'   => $action,
		);
	}

	/**
	 * Import a template into Elementor's Saved Templates library.
	 *
	 * Creates an `elementor_library` CPT post — the same post type Elementor
	 * itself uses for templates saved via the editor's "Save as Template"
	 * action. After import, the template is visible at
	 * Elementor → Templates → Saved Templates and insertable from the
	 * editor's "Add Template" picker on any page.
	 *
	 * @since 1.7.1
	 *
	 * @param string $category_slug
	 * @param string $template_slug
	 * @return array|WP_Error { template_id, edit_url, library_url }
	 */
	public static function import_to_library( string $category_slug, string $template_slug ) {
		$template = self::find_template( $category_slug, $template_slug );
		if ( ! $template || empty( $template['data'] ) || ! is_array( $template['data'] ) ) {
			return new WP_Error( self::STR_TEMPLATE_NOT_FOUND, __( 'Template not found in the cached bundle. Try clicking Sync Library first.', 'emcp-tools' ) );
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to import templates.', 'emcp-tools' ) );
		}

		if ( ! post_type_exists( 'elementor_library' ) ) {
			return new WP_Error( 'no_library', __( 'Elementor template library post type is not available. Make sure Elementor is active.', 'emcp-tools' ) );
		}

		$title = isset( $template['title'] ) ? (string) $template['title'] : __( 'Untitled Template', 'emcp-tools' );

		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Tell Elementor this is a page-type template (full page layout).
		// Other valid types: 'section', 'widget'. Theme-builder types
		// require Elementor Pro.
		wp_set_object_terms( $post_id, 'page', 'elementor_library_type' );

		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $template['data'] ) ) );
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_template_type', 'page' );

		if ( ! empty( $template[self::STR_PAGE_SETTINGS] ) && is_array( $template[self::STR_PAGE_SETTINGS] ) ) {
			update_post_meta( $post_id, '_elementor_page_settings', $template[self::STR_PAGE_SETTINGS] );
		}

		// Trigger Elementor's CSS regeneration if available.
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}

		return array(
			'template_id' => $post_id,
			'edit_url'    => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
			'library_url' => admin_url( 'edit.php?post_type=elementor_library' ),
		);
	}
}
