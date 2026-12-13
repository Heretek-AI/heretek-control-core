<?php
/**
 * Rank Math redirects and robots defaults (rebuilt 3.23.0 fork).
 *
 * Trait consumed by EMCP_Tools_RankMath_Integration. Redirects live
 * in Rank Math's own table ({prefix}rank_math_redirections) behind
 * its Redirections module; writes go through EMCP_Tools_DB_Change
 * so every change is undoable, and the Pro loader purges Rank
 * Math's redirect cache after a History restore.
 *
 * Rules (upstream #195): a redirect whose sources overlap another
 * one is refused instead of silently overwriting it (Rank Math's
 * own save would); a redirect to one of its own sources is refused;
 * delete moves to Rank Math's trash unless permanent+confirm.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait EMCP_Tools_RankMath_Redirects_Trait {

	/** Redirect statuses: -1 trashed (Rank Math convention), 1 active, 0 paused. */
	const RM_REDIRECT_TRASHED = -1;

	/** Redirect table name. */
	protected function rm_redirects_table(): string {
		global $wpdb;
		$prefix = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'rank_math_redirections';
	}

	/** Whether the Redirections module is on. */
	protected function rm_redirections_on(): bool {
		$modules = get_option( 'rank-math-modules', array() );
		if ( is_array( $modules ) && isset( $modules['redirection-manager'] ) ) {
			return (bool) $modules['redirection-manager'];
		}
		// Not recorded: treat as on only when the table exists.
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null !== $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( $this->rm_redirects_table() ) . "'" );
	}

	/** Whether one of its own sources matches the destination (loop guard). */
	public static function rm_is_self_redirect( array $sources, string $destination ): bool {
		$dest = self::rm_normalise_path( $destination );
		foreach ( $sources as $source ) {
			if ( isset( $source['pattern'] ) && self::rm_normalise_path( (string) $source['pattern'] ) === $dest ) {
				return true;
			}
		}
		return false;
	}

	/** Normalise a redirect path for comparison. */
	public static function rm_normalise_path( string $path ): string {
		$path = trim( $path );
		if ( '' === $path ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $path ) ) {
			$path = '/' . ltrim( $path, '/' );
		}
		return rtrim( $path, '/' ) . ( '/' === trim( $path, '/' ) ? '' : '' );
	}

	/**
	 * Validate redirect sources and destination.
	 *
	 * @param array  $sources     List of {pattern, type} (type: exact|contains|startswith|endswith|regex).
	 * @param string $destination Destination URL or post id reference.
	 * @param int    $code        HTTP code 301|302|307|410|451.
	 * @return true|WP_Error
	 */
	public static function rm_validate_redirect( array $sources, string $destination, int $code ) {
		if ( ! in_array( $code, array( 301, 302, 307, 410, 451 ), true ) ) {
			return new WP_Error(
				'redirect_code_invalid',
				__( 'Redirect code must be one of 301, 302, 307, 410 or 451.', 'emcp-tools' )
			);
		}
		if ( ! $sources ) {
			return new WP_Error( 'redirect_sources_required', __( 'Pass at least one source.', 'emcp-tools' ) );
		}
		foreach ( $sources as $source ) {
			if ( ! is_array( $source ) || ! isset( $source['pattern'] ) || '' === trim( (string) $source['pattern'] ) ) {
				return new WP_Error( 'redirect_source_invalid', __( 'Every source needs a non-empty pattern.', 'emcp-tools' ) );
			}
			$type = isset( $source['type'] ) ? (string) $source['type'] : 'exact';
			if ( ! in_array( $type, array( 'exact', 'contains', 'startswith', 'endswith', 'regex' ), true ) ) {
				return new WP_Error(
					'redirect_source_type_invalid',
					sprintf(
						/* translators: %s: source type */
						__( 'Unknown source type "%s". Allowed: exact, contains, startswith, endswith, regex.', 'emcp-tools' ),
						$type
					)
				);
			}
		}
		if ( '' === trim( $destination ) ) {
			return new WP_Error( 'redirect_destination_required', __( 'Pass a destination.', 'emcp-tools' ) );
		}
		if ( self::rm_is_self_redirect( $sources, $destination ) ) {
			return new WP_Error(
				'redirect_loop',
				__( 'A redirect cannot point at one of its own sources.', 'emcp-tools' )
			);
		}
		return true;
	}

	/**
	 * Whether a source pattern overlaps an existing redirect row.
	 *
	 * Overlap rule: an exact source that equals an existing redirect's
	 * source (any matcher) is refused, because Rank Math's own save
	 * would silently take it over. Pattern matchers (contains etc.)
	 * compare by normalised pattern equality.
	 *
	 * @param array $sources    New sources.
	 * @param array $existing   Existing redirect rows (decoded sources).
	 * @param int   $exclude_id Redirect id being updated (skip self).
	 * @return int|null Conflicting redirect id, or null.
	 */
	public static function rm_find_conflict( array $sources, array $existing, int $exclude_id = 0 ) {
		$new_exact = array();
		foreach ( $sources as $s ) {
			$type    = isset( $s['type'] ) ? (string) $s['type'] : 'exact';
			$pattern = self::rm_normalise_path( (string) $s['pattern'] );
			$new_exact[] = $type . '|' . $pattern;
		}
		foreach ( $existing as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id === $exclude_id || $id <= 0 ) {
				continue;
			}
			foreach ( (array) ( $row['sources'] ?? array() ) as $s ) {
				if ( ! is_array( $s ) ) {
					continue;
				}
				$type    = isset( $s['type'] ) ? (string) $s['type'] : 'exact';
				$pattern = self::rm_normalise_path( (string) ( $s['pattern'] ?? '' ) );
				if ( in_array( $type . '|' . $pattern, $new_exact, true ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	/** Decode one redirect row into the read shape. */
	protected function rm_present_redirect( array $row ): array {
		$sources = isset( $row['sources'] ) ? (string) $row['sources'] : '';
		$decoded = json_decode( $sources, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}
		$destination = isset( $row['url'] ) ? (string) $row['url'] : '';
		if ( '' === trim( $destination ) && isset( $row['destination'] ) ) {
			$destination = (string) $row['destination'];
		}
		return array(
			'id'          => (int) ( $row['id'] ?? 0 ),
			'sources'     => $decoded,
			'destination' => $destination,
			'code'        => isset( $row['header_code'] ) ? (int) $row['header_code'] : 301,
			'status'      => isset( $row['status'] ) ? (string) $row['status'] : '',
			'hits'        => isset( $row['hits'] ) ? (int) $row['hits'] : 0,
		);
	}

	/** Read redirect rows (optionally one id). */
	protected function rm_read_redirects( ?int $id = null ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}
		$table = $this->rm_redirects_table();
		if ( null !== $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A );
		}
		return is_array( $rows ) ? $rows : array();
	}

	/** op: list-redirects */
	public function rm_op_list_redirects( array $args ) {
		if ( ! $this->rm_redirections_on() ) {
			return new WP_Error( 'redirections_off', __( 'Rank Math Redirections module is off. Turn it on in Rank Math > Status.', 'emcp-tools' ) );
		}
		$rows = $this->rm_read_redirects();
		return array(
			'redirects' => array_map( array( $this, 'rm_present_redirect' ), $rows ),
			'count'     => count( $rows ),
		);
	}

	/** op: get-redirect */
	public function rm_op_get_redirect( array $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'redirect_id_required', __( 'Pass the redirect id.', 'emcp-tools' ) );
		}
		$rows = $this->rm_read_redirects( $id );
		if ( ! $rows ) {
			return new WP_Error( 'redirect_not_found', __( 'No such redirect.', 'emcp-tools' ) );
		}
		return $this->rm_present_redirect( $rows[0] );
	}

	/** op: create-redirect */
	public function rm_op_create_redirect( array $args ) {
		if ( ! $this->rm_redirections_on() ) {
			return new WP_Error( 'redirections_off', __( 'Rank Math Redirections module is off.', 'emcp-tools' ) );
		}
		$sources     = isset( $args['sources'] ) && is_array( $args['sources'] ) ? $args['sources'] : array();
		$destination = isset( $args['destination'] ) ? (string) $args['destination'] : '';
		$code        = isset( $args['code'] ) ? (int) $args['code'] : 301;

		$valid = self::rm_validate_redirect( $sources, $destination, $code );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$conflict = self::rm_find_conflict( $sources, $this->rm_read_redirects() );
		if ( null !== $conflict ) {
			return new WP_Error(
				'redirect_conflict',
				sprintf(
					/* translators: %d: redirect id */
					__( 'One of these sources already belongs to redirect #%d. Delete or update that redirect first instead of silently taking it over.', 'emcp-tools' ),
					$conflict
				),
				array( 'conflicting_id' => $conflict )
			);
		}

		$data = array(
			'sources'     => wp_json_encode( $sources ),
			'url'         => $destination,
			'header_code' => $code,
			'status'      => 'active',
		);

		$result = EMCP_Tools_DB_Change::write( array(
			'table' => $this->rm_redirects_table(),
			'op'    => 'insert',
			'where' => array(),
			'data'  => $data,
			'entry' => array(
				'domain'  => 'seo',
				'action'  => 'create-redirect',
				'target'  => 'rankmath:redirect',
				'summary' => __( 'Created Rank Math redirect', 'emcp-tools' ),
			),
		) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = isset( $result['insert_id'] ) ? (int) $result['insert_id'] : 0;
		$rows = $id > 0 ? $this->rm_read_redirects( $id ) : array();
		return isset( $result['change_id'] ) && '' !== (string) $result['change_id']
			? array_merge( $rows ? $this->rm_present_redirect( $rows[0] ) : array( 'id' => $id ), array( 'history_id' => $result['change_id'] ) )
			: ( $rows ? $this->rm_present_redirect( $rows[0] ) : array( 'id' => $id ) );
	}

	/** op: update-redirect */
	public function rm_op_update_redirect( array $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'redirect_id_required', __( 'Pass the redirect id.', 'emcp-tools' ) );
		}
		$rows = $this->rm_read_redirects( $id );
		if ( ! $rows ) {
			return new WP_Error( 'redirect_not_found', __( 'No such redirect.', 'emcp-tools' ) );
		}
		$present = $this->rm_present_redirect( $rows[0] );

		$sources     = isset( $args['sources'] ) && is_array( $args['sources'] ) ? $args['sources'] : $present['sources'];
		$destination = isset( $args['destination'] ) ? (string) $args['destination'] : $present['destination'];
		$code        = isset( $args['code'] ) ? (int) $args['code'] : $present['code'];

		$valid = self::rm_validate_redirect( $sources, $destination, $code );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$conflict = self::rm_find_conflict( $sources, $this->rm_read_redirects(), $id );
		if ( null !== $conflict ) {
			return new WP_Error(
				'redirect_conflict',
				sprintf(
					/* translators: %d: redirect id */
					__( 'One of these sources already belongs to redirect #%d.', 'emcp-tools' ),
					$conflict
				),
				array( 'conflicting_id' => $conflict )
			);
		}

		$result = EMCP_Tools_DB_Change::write( array(
			'table' => $this->rm_redirects_table(),
			'op'    => 'update',
			'where' => array( 'id' => $id ),
			'data'  => array(
				'sources'     => wp_json_encode( $sources ),
				'url'         => $destination,
				'header_code' => $code,
			),
			'entry' => array(
				'domain'  => 'seo',
				'action'  => 'update-redirect',
				'target'  => 'rankmath:redirect:' . $id,
				'summary' => sprintf(
					/* translators: %d: redirect id */
					__( 'Updated Rank Math redirect #%d', 'emcp-tools' ),
					$id
				),
			),
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$rows = $this->rm_read_redirects( $id );
		return $rows ? $this->rm_present_redirect( $rows[0] ) : $present;
	}

	/**
	 * op: delete-redirect.
	 *
	 * Default: move to Rank Math's trash (status -1). Permanent needs
	 * permanent:true and confirm:true (this op checks confirm itself).
	 */
	public function rm_op_delete_redirect( array $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( $id <= 0 ) {
			return new WP_Error( 'redirect_id_required', __( 'Pass the redirect id.', 'emcp-tools' ) );
		}
		$permanent = ! empty( $args['permanent'] );
		if ( $permanent && empty( $args['confirm'] ) ) {
			return new WP_Error(
				'confirm_required',
				__( 'Permanent delete needs confirm:true. Without it the redirect moves to trash and can be restored.', 'emcp-tools' )
			);
		}
		$rows = $this->rm_read_redirects( $id );
		if ( ! $rows ) {
			return new WP_Error( 'redirect_not_found', __( 'No such redirect.', 'emcp-tools' ) );
		}

		if ( $permanent ) {
			$result = EMCP_Tools_DB_Change::write( array(
				'table' => $this->rm_redirects_table(),
				'op'    => 'delete',
				'where' => array( 'id' => $id ),
				'data'  => array(),
				'entry' => array(
					'domain'  => 'seo',
					'action'  => 'delete-redirect',
					'target'  => 'rankmath:redirect:' . $id,
					'summary' => sprintf(
						/* translators: %d: redirect id */
						__( 'Deleted Rank Math redirect #%d permanently', 'emcp-tools' ),
						$id
					),
				),
			) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return array( 'id' => $id, 'deleted' => true, 'permanent' => true );
		}

		$result = EMCP_Tools_DB_Change::write( array(
			'table' => $this->rm_redirects_table(),
			'op'    => 'update',
			'where' => array( 'id' => $id ),
			'data'  => array( 'status' => (string) self::RM_REDIRECT_TRASHED ),
			'entry' => array(
				'domain'  => 'seo',
				'action'  => 'trash-redirect',
				'target'  => 'rankmath:redirect:' . $id,
				'summary' => sprintf(
					/* translators: %d: redirect id */
					__( 'Trashed Rank Math redirect #%d', 'emcp-tools' ),
					$id
				),
			),
		) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array( 'id' => $id, 'trashed' => true );
	}

	/** op: get-post-type-robots */
	public function rm_op_get_post_type_robots( array $args ) {
		$post_type = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '';
		if ( '' === $post_type ) {
			return new WP_Error( 'post_type_required', __( 'Pass the post type.', 'emcp-tools' ) );
		}
		$all     = $this->rm_robots_defaults();
		$current = $all[ $post_type ] ?? null;
		return array(
			'post_type' => $post_type,
			'robots'    => $current,
		);
	}

	/** op: set-post-type-robots */
	public function rm_op_set_post_type_robots( array $args ) {
		$post_type = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '';
		if ( '' === $post_type ) {
			return new WP_Error( 'post_type_required', __( 'Pass the post type.', 'emcp-tools' ) );
		}
		if ( ! post_type_exists( $post_type ) ) {
			return new WP_Error( 'post_type_unknown', __( 'No such post type.', 'emcp-tools' ) );
		}
		if ( ! isset( $args['robots'] ) || ! is_array( $args['robots'] ) ) {
			return new WP_Error( 'robots_required', __( 'Pass robots as an array of index flags.', 'emcp-tools' ) );
		}

		$before = get_option( 'rank-math-options-titles', array() );
		if ( ! is_array( $before ) ) {
			$before = array();
		}
		$key    = 'pt_' . $post_type . '_robots';
		$after  = $before;
		$after[ $key ] = array_map( 'boolval', $args['robots'] );

		update_option( 'rank-math-options-titles', $after );

		if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
			$rb = array(
				'type'       => 'option',
				'option'     => 'rank-math-options-titles',
				'before'     => $before,
				'had_before' => true,
				'after_hash' => md5( wp_json_encode( $after ) ),
			);
			EMCP_Tools_Change_Log::record( array(
				'domain'   => 'seo',
				'action'   => 'set-post-type-robots',
				'target'   => 'rankmath:robots:' . $post_type,
				'summary'  => sprintf(
					/* translators: %s: post type */
					__( 'Set Rank Math robots defaults for %s', 'emcp-tools' ),
					$post_type
				),
				'rollback' => $rb,
			) );
		}

		return array(
			'post_type' => $post_type,
			'robots'    => $after[ $key ],
		);
	}

	/** All stored per-post-type robots defaults. */
	protected function rm_robots_defaults(): array {
		$titles = get_option( 'rank-math-options-titles', array() );
		if ( ! is_array( $titles ) ) {
			return array();
		}
		$out = array();
		foreach ( $titles as $key => $value ) {
			if ( is_string( $key ) && 0 === strpos( $key, 'pt_' ) && substr( $key, -7 ) === '_robots' ) {
				$out[ substr( $key, 3, -7 ) ] = $value;
			}
		}
		return $out;
	}
}
