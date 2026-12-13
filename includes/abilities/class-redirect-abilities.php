<?php
/**
 * Redirect Manager MCP abilities.
 *
 * CRUD over the {prefix}emcp_redirects store plus a read-only broken-internal-
 * link scan. Reads (list-redirects/find-broken-links) are enabled by default;
 * the three writes ship disabled-by-default. All require manage_options. Every
 * write routes through EMCP_Tools_Change_Recorder so it is reversible in the
 * History tab.
 *
 * @package EMCP_Tools
 * @since   3.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the Redirect Manager abilities.
 *
 * @since 3.11.0
 */
class EMCP_Tools_Redirect_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_MANAGE_PERMISSION = 'check_manage_permission';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_EMCP_TOOLS_REDIRECT_STORE = 'EMCP_Tools_Redirect_Store';
    private const STR_UNAVAILABLE = 'unavailable';
    private const STR_REDIRECT_STORE_UNAVAILABLE = 'Redirect store unavailable.';
    private const STR_TARGET_POST_ID = 'target_post_id';
    private const STR_STATUS_CODE = 'status_code';
    private const STR_IGNORE_QUERY = 'ignore_query';
    private const STR_EMCP_TOOLS_CHANGE_RECORDER = 'EMCP_Tools_Change_Recorder';
    private const STR_SOURCE_PATH = 'source_path';
    private const STR_SUGGESTION = 'suggestion';
    /**
	 * The suggestion queue option + cap.
	 */
	const SUGGESTIONS_OPTION = 'emcp_tools_redirect_suggestions';
	const SUGGESTIONS_CAP    = 50;

	/**
	 * Names of the abilities actually registered by register().
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Returns the names of all abilities registered by this group.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers this group's MCP abilities.
	 */
	public function register(): void {
		$this->register_list_redirects();
		$this->register_create_redirect();
		$this->register_update_redirect();
		$this->register_delete_redirect();
		$this->register_find_broken_links();
	}

	/**
	 * Management permission — admin only.
	 *
	 * @return bool
	 */
	public function check_manage_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	// ---------------------------------------------------------------------
	// list-redirects
	// ---------------------------------------------------------------------

	private function register_list_redirects(): void {
		$this->ability_names[] = 'emcp-tools/list-redirects';
		emcp_tools_register_ability(
			'emcp-tools/list-redirects',
			array(
				'label'               => __( 'List Redirects', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists the site\'s managed 301/302 redirects (source path → target, status code, enabled, hit count). Filter by enabled or a search string; paginated. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_redirects' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'enabled'  => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Filter by enabled state. Omit for all.', 'emcp-tools' ) ),
						'search'   => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Match source or target.', 'emcp-tools' ) ),
						'per_page' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( '1-500. Default 100.', 'emcp-tools' ) ),
						'page'     => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Default 1.', 'emcp-tools' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'redirects' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'total'     => array( 'type' => 'integer' ),
				) ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_list_redirects( $input ) {
		if ( ! class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ) {
			return new \WP_Error( self::STR_UNAVAILABLE, __( self::STR_REDIRECT_STORE_UNAVAILABLE, 'emcp-tools' ) );
		}
		$per_page = max( 1, min( 500, absint( $input['per_page'] ?? 100 ) ) );
		$page     = max( 1, absint( $input['page'] ?? 1 ) );
		$filters  = array( 'limit' => $per_page, 'offset' => ( $page - 1 ) * $per_page );
		if ( array_key_exists( 'enabled', $input ) ) {
			$filters['enabled'] = (bool) $input['enabled'];
		}
		if ( ! empty( $input['search'] ) ) {
			$filters['search'] = sanitize_text_field( (string) $input['search'] );
		}
		return array(
			'redirects' => EMCP_Tools_Redirect_Store::all( $filters ),
			'total'     => EMCP_Tools_Redirect_Store::count( $filters ),
		);
	}

	// ---------------------------------------------------------------------
	// create-redirect
	// ---------------------------------------------------------------------

	private function register_create_redirect(): void {
		$this->ability_names[] = 'emcp-tools/create-redirect';
		emcp_tools_register_ability(
			'emcp-tools/create-redirect',
			array(
				'label'               => __( 'Create Redirect', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Creates a 301/302 redirect from a source path to a target URL or post. Use this after deleting or renaming a page so the old URL still resolves. Warns (but allows) when the source shadows a live published page.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create_redirect' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'source'         => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'The old path to redirect from, e.g. /old-page.', 'emcp-tools' ) ),
						'target'         => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Destination URL (absolute or site-relative). Provide this OR target_post_id.', 'emcp-tools' ) ),
						self::STR_TARGET_POST_ID => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Destination post ID (its permalink is resolved live). Provide this OR target.', 'emcp-tools' ) ),
						self::STR_STATUS_CODE    => array( 'type' => 'integer', 'enum' => array( 301, 302 ), self::STR_DESCRIPTION => __( 'Default 301 (permanent).', 'emcp-tools' ) ),
						self::STR_IGNORE_QUERY   => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Match regardless of query string. Default true. False matches only the query string given in source (for example /page?ref=ad).', 'emcp-tools' ) ),
					),
					'required'   => array( 'source' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'redirect' => array( 'type' => 'object' ), 'warning' => array( 'type' => 'string' ),
				) ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_create_redirect( $input ) {
		if ( ! class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ) {
			return new \WP_Error( self::STR_UNAVAILABLE, __( self::STR_REDIRECT_STORE_UNAVAILABLE, 'emcp-tools' ) );
		}
		$row = EMCP_Tools_Redirect_Store::create( array(
			'source'         => (string) ( $input['source'] ?? '' ),
			'target'         => isset( $input['target'] ) ? (string) $input['target'] : null,
			self::STR_TARGET_POST_ID => isset( $input[self::STR_TARGET_POST_ID] ) ? absint( $input[self::STR_TARGET_POST_ID] ) : null,
			self::STR_STATUS_CODE    => (int) ( $input[self::STR_STATUS_CODE] ?? 301 ),
			self::STR_IGNORE_QUERY   => array_key_exists( self::STR_IGNORE_QUERY, $input ) ? (bool) $input[self::STR_IGNORE_QUERY] : true,
		) );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'save_failed', __( 'The redirect could not be saved.', 'emcp-tools' ) );
		}
		if ( class_exists( self::STR_EMCP_TOOLS_CHANGE_RECORDER ) ) {
			EMCP_Tools_Change_Recorder::record_redirect(
				'create',
				array( 'id' => (int) $row['id'] ),
				sprintf( 'Created redirect %s', $row[self::STR_SOURCE_PATH] ),
				(string) $row[self::STR_SOURCE_PATH]
			);
		}
		$result = array( 'redirect' => $row );
		$warn   = EMCP_Tools_Redirect_Store::shadow_warning( (string) $row[self::STR_SOURCE_PATH] );
		if ( '' !== $warn ) {
			$result['warning'] = $warn;
		}
		return $result;
	}

	// ---------------------------------------------------------------------
	// update-redirect
	// ---------------------------------------------------------------------

	private function register_update_redirect(): void {
		$this->ability_names[] = 'emcp-tools/update-redirect';
		emcp_tools_register_ability(
			'emcp-tools/update-redirect',
			array(
				'label'               => __( 'Update Redirect', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Updates an existing redirect by id. Only supplied fields change (source, target/target_post_id, status_code, ignore_query, enabled).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update_redirect' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'             => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Redirect id.', 'emcp-tools' ) ),
						'source'         => array( 'type' => 'string' ),
						'target'         => array( 'type' => 'string' ),
						self::STR_TARGET_POST_ID => array( 'type' => 'integer' ),
						self::STR_STATUS_CODE    => array( 'type' => 'integer', 'enum' => array( 301, 302 ) ),
						self::STR_IGNORE_QUERY   => array( 'type' => 'boolean' ),
						'enabled'        => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'redirect' => array( 'type' => 'object' ) ) ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_update_redirect( $input ) {
		if ( ! class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ) {
			return new \WP_Error( self::STR_UNAVAILABLE, __( self::STR_REDIRECT_STORE_UNAVAILABLE, 'emcp-tools' ) );
		}
		$id    = absint( $input['id'] ?? 0 );
		$prior = EMCP_Tools_Redirect_Store::get( $id );
		if ( ! $prior ) {
			return new \WP_Error( 'not_found', __( 'Redirect not found.', 'emcp-tools' ) );
		}
		$patch = array();
		foreach ( array( 'source', 'target', self::STR_TARGET_POST_ID, self::STR_STATUS_CODE, self::STR_IGNORE_QUERY, 'enabled' ) as $k ) {
			if ( array_key_exists( $k, $input ) ) {
				$patch[ $k ] = $input[ $k ];
			}
		}
		$row = EMCP_Tools_Redirect_Store::update( $id, $patch );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( class_exists( self::STR_EMCP_TOOLS_CHANGE_RECORDER ) ) {
			EMCP_Tools_Change_Recorder::record_redirect(
				'update',
				array( 'row' => $prior ),
				sprintf( 'Updated redirect %s', $row[self::STR_SOURCE_PATH] ),
				(string) $row[self::STR_SOURCE_PATH]
			);
		}
		return array( 'redirect' => $row );
	}

	// ---------------------------------------------------------------------
	// delete-redirect
	// ---------------------------------------------------------------------

	private function register_delete_redirect(): void {
		$this->ability_names[] = 'emcp-tools/delete-redirect';
		emcp_tools_register_ability(
			'emcp-tools/delete-redirect',
			array(
				'label'               => __( 'Delete Redirect', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Deletes a redirect by id. Reversible from the History tab. Destructive.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_delete_redirect' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'id' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Redirect id.', 'emcp-tools' ) ) ),
					'required'   => array( 'id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'success' => array( 'type' => 'boolean' ), 'id' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => true, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_delete_redirect( $input ) {
		if ( ! class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ) {
			return new \WP_Error( self::STR_UNAVAILABLE, __( self::STR_REDIRECT_STORE_UNAVAILABLE, 'emcp-tools' ) );
		}
		$id    = absint( $input['id'] ?? 0 );
		$prior = EMCP_Tools_Redirect_Store::get( $id );
		if ( ! $prior ) {
			return new \WP_Error( 'not_found', __( 'Redirect not found.', 'emcp-tools' ) );
		}
		$ok = EMCP_Tools_Redirect_Store::delete( $id );
		if ( $ok && class_exists( self::STR_EMCP_TOOLS_CHANGE_RECORDER ) ) {
			EMCP_Tools_Change_Recorder::record_redirect(
				'delete',
				array( 'row' => $prior ),
				sprintf( 'Deleted redirect %s', $prior[self::STR_SOURCE_PATH] ),
				(string) $prior[self::STR_SOURCE_PATH]
			);
		}
		return array( 'success' => (bool) $ok, 'id' => $id );
	}

	// ---------------------------------------------------------------------
	// find-broken-links
	// ---------------------------------------------------------------------

	private function register_find_broken_links(): void {
		$this->ability_names[] = 'emcp-tools/find-broken-links';
		emcp_tools_register_ability(
			'emcp-tools/find-broken-links',
			array(
				'label'               => __( 'Find Broken Links', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Scans published content for internal links that point at trashed/missing pages (dead), or at a path that already has a redirect (should link straight to the target). Read-only — proposes fixes, changes nothing. Bounded by max_posts/max_seconds.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_find_broken_links' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'max_posts'   => array( 'type' => 'integer', self::STR_DESCRIPTION => __( '1-2000. Default 200.', 'emcp-tools' ) ),
						'max_seconds' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( '1-60. Default 10.', 'emcp-tools' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'scanned'  => array( 'type' => 'integer' ),
					'findings' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'partial'  => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_find_broken_links( $input ) {
		return $this->scan_broken_links( is_array( $input ) ? $input : array() );
	}

	/**
	 * Walk published content and report internal links that are dead or already
	 * redirected. Bounded by max_posts + max_seconds (partial flag when a cap
	 * trips). Read-only.
	 *
	 * @param array $opts { max_posts:int, max_seconds:int }.
	 * @return array { scanned, findings, partial }.
	 */
	public function scan_broken_links( array $opts ): array {
		$max_posts   = max( 1, min( 2000, (int) ( $opts['max_posts'] ?? 200 ) ) );
		$max_seconds = max( 1, min( 60, (int) ( $opts['max_seconds'] ?? 10 ) ) );
		$start       = microtime( true );

		$sources = array();
		if ( class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ) {
			foreach ( EMCP_Tools_Redirect_Store::all( array( 'enabled' => true, 'limit' => 500 ) ) as $r ) {
				$sources[] = (string) $r[self::STR_SOURCE_PATH];
			}
		}

		$types = array_values( get_post_types( array( 'public' => true ), 'names' ) );
		$query = new WP_Query( array(
			'post_type'      => $types,
			'post_status'    => 'publish',
			'posts_per_page' => $max_posts,
			'no_found_rows'  => true,
			'fields'         => 'ids',
		) );

		$findings = array();
		$scanned  = 0;
		$partial  = false;
		foreach ( (array) $query->posts as $pid ) {
			if ( microtime( true ) - $start > $max_seconds ) {
				$partial = true;
				break;
			}
			++$scanned;
			$content = (string) get_post_field( 'post_content', (int) $pid );
			foreach ( $this->extract_hrefs( $content ) as $href ) {
				$c = $this->classify_href( $href, $sources );
				if ( in_array( $c['kind'], array( 'dead', 'redirected' ), true ) ) {
					$findings[] = array(
						'post_id'    => (int) $pid,
						'post_title' => get_the_title( (int) $pid ),
						'href'       => $href,
						'kind'       => $c['kind'],
						self::STR_SUGGESTION => $c[self::STR_SUGGESTION] ?? '',
					);
				}
			}
		}
		return array( 'scanned' => $scanned, 'findings' => $findings, 'partial' => $partial );
	}

	/**
	 * Extract href values from HTML/block content.
	 *
	 * @param string $content Post content.
	 * @return string[]
	 */
	private function extract_hrefs( string $content ): array {
		if ( ! preg_match_all( '#href=["\']([^"\']+)["\']#i', $content, $m ) ) {
			return array();
		}
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * Classify a single href. `$redirect_sources` is the set of enabled,
	 * normalized redirect source paths. Returns { kind, suggestion? } where kind
	 * is external | ok | dead | redirected.
	 *
	 * @param string   $href            Raw href.
	 * @param string[] $redirect_sources Enabled normalized source paths.
	 * @return array
	 */
	public function classify_href( string $href, array $redirect_sources ): array {
		$path = $this->internal_path( $href );
		if ( '' === $path ) {
			return array( 'kind' => 'external' );
		}
		if ( in_array( $path, $redirect_sources, true ) ) {
			return array( 'kind' => 'redirected', self::STR_SUGGESTION => __( 'This path already has a redirect — link straight to the target instead.', 'emcp-tools' ) );
		}
		$pid = function_exists( 'url_to_postid' ) ? (int) url_to_postid( home_url( $path ) ) : 0;
		if ( ! $pid ) {
			return array( 'kind' => 'dead', self::STR_SUGGESTION => __( 'Points at a URL with no published content — fix the link or add a redirect.', 'emcp-tools' ) );
		}
		$status = function_exists( 'get_post_status' ) ? get_post_status( $pid ) : 'publish';
		if ( ! in_array( $status, array( 'publish', 'inherit' ), true ) ) {
			return array( 'kind' => 'dead', self::STR_SUGGESTION => __( 'Points at trashed/unpublished content — fix the link or add a redirect.', 'emcp-tools' ) );
		}
		return array( 'kind' => 'ok' );
	}

	/**
	 * Return the normalized internal path of an href, or '' when it is external,
	 * an anchor, or a non-http scheme.
	 *
	 * @param string $href Raw href.
	 * @return string
	 */
	private function internal_path( string $href ): string {
		$href = trim( $href );
		if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) ) {
			return '';
		}
		$parts = wp_parse_url( $href );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! empty( $parts['host'] ) ) {
			if ( empty( $home['host'] ) || strtolower( $parts['host'] ) !== strtolower( (string) $home['host'] ) ) {
				return ''; // External host.
			}
		}
		if ( ! class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ) {
			return '';
		}
		return EMCP_Tools_Redirect_Store::normalize_path( $href );
	}

	// ---------------------------------------------------------------------
	// Suggestion queue (used by the content abilities on delete/rename)
	// ---------------------------------------------------------------------

	/**
	 * Push a suggested redirect onto the capped queue. De-dupes by old_path
	 * (newest wins). Never throws — a suggestion must not fail a delete/update.
	 *
	 * @param string $old_path       Normalized dead path.
	 * @param string $reason         'post-deleted' | 'slug-changed'.
	 * @param int    $source_post_id The post that produced this.
	 */
	public static function push_suggestion( string $old_path, string $reason, int $source_post_id ): void {
		try {
			$old_path = class_exists( self::STR_EMCP_TOOLS_REDIRECT_STORE ) ? EMCP_Tools_Redirect_Store::normalize_path( $old_path ) : $old_path;
			if ( '' === $old_path || '/' === $old_path ) {
				return;
			}
			$queue = get_option( self::SUGGESTIONS_OPTION, array() );
			if ( ! is_array( $queue ) ) {
				$queue = array();
			}
			// De-dupe: drop any existing entry for this path.
			$queue = array_values( array_filter( $queue, static function ( $s ) use ( $old_path ) {
				return ! ( is_array( $s ) && ( $s['old_path'] ?? '' ) === $old_path );
			} ) );
			$queue[] = array(
				'old_path'       => $old_path,
				'reason'         => $reason,
				'source_post_id' => $source_post_id,
				'suggested_at'   => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
			);
			if ( count( $queue ) > self::SUGGESTIONS_CAP ) {
				$queue = array_slice( $queue, -self::SUGGESTIONS_CAP );
			}
			update_option( self::SUGGESTIONS_OPTION, $queue, false );
		} catch ( \Throwable $e ) {
			// Never let a suggestion break the underlying write.
			return;
		}
	}
}
