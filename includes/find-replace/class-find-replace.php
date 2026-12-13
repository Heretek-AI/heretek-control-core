<?php
/**
 * Find and replace engine (rebuilt 3.23.0 fork).
 *
 * find_text(): every Elementor widget setting holding a text, with
 * excerpts, what can be replaced and what was skipped and why.
 *
 * replace_text(): dry run builds and stores a plan; confirm writes
 * page by page from the record (20 per call), each page recomputed
 * against the plan, saved through the data layer under capture,
 * verified byte for byte, and recorded as one History entry.
 * Atomic widgets are found but not replaced (atomic_unverified).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-find-replace-matcher.php';
require_once __DIR__ . '/class-find-replace-scope.php';
require_once __DIR__ . '/class-find-replace-plan.php';
require_once __DIR__ . '/class-find-replace-db.php';
require_once __DIR__ . '/class-find-replace-capture.php';

class EMCP_Tools_Find_Replace {

	const PAGES_PER_CALL = 20;

	/** Widget setting keys treated as text. */
	const TEXT_KEYS = array(
		'text', 'title', 'heading_title', 'content', 'description', 'subtitle',
		'button_text', 'label', 'caption', 'excerpt', 'html',
	);

	/**
	 * Find every setting holding $find across pages in scope.
	 *
	 * @param string      $find  Literal text.
	 * @param string      $scope Scope (normalised by Scope).
	 * @param int[]|null  $ids   Explicit post id list, or null for scope candidates.
	 * @return array {matches:[{post_id, element_id, widget_type, setting, occurrences, excerpt, atomic}], skipped:[{post_id, reason}], counts}
	 */
	public static function find_text( string $find, string $scope = 'elementor', ?array $ids = null ): array {
		$scope = EMCP_Tools_Find_Replace_Scope::normalise( $scope );
		$ids   = null === $ids ? EMCP_Tools_Find_Replace_Scope::candidate_post_ids( $scope ) : $ids;

		$matches = array();
		$skipped = array();

		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id <= 0 ) {
				continue;
			}
			$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
			if ( ! $post ) {
				$skipped[] = array( 'post_id' => $post_id, 'reason' => 'missing' );
				continue;
			}
			$type = isset( $post->post_type ) ? (string) $post->post_type : '';
			if ( ! EMCP_Tools_Find_Replace_Scope::includes_post_type( $scope, $type ) ) {
				$skipped[] = array( 'post_id' => $post_id, 'reason' => 'out_of_scope' );
				continue;
			}

			$tree = self::elementor_tree( $post_id );
			if ( null === $tree ) {
				$skipped[] = array( 'post_id' => $post_id, 'reason' => 'not_restorable' );
				continue;
			}

			foreach ( self::walk_widgets( $tree ) as $widget ) {
				$settings = isset( $widget['settings'] ) && is_array( $widget['settings'] ) ? $widget['settings'] : array();
				foreach ( $settings as $key => $value ) {
					if ( ! is_string( $value ) || '' === $value ) {
						continue;
					}
					$count = EMCP_Tools_Find_Replace_Matcher::count( $value, $find );
					if ( $count <= 0 ) {
						continue;
					}
					$is_atomic = self::is_atomic( $widget );
					$matches[] = array(
						'post_id'     => $post_id,
						'element_id'  => (string) ( $widget['id'] ?? '' ),
						'widget_type' => (string) ( $widget['widgetType'] ?? '' ),
						'setting'     => (string) $key,
						'occurrences' => $count,
						'excerpt'     => EMCP_Tools_Find_Replace_Matcher::excerpt( $value, $find ),
						'atomic'      => $is_atomic,
						'replaceable' => ! $is_atomic,
					);
				}
			}
		}

		return array(
			'matches' => $matches,
			'skipped' => $skipped,
			'counts'  => array(
				'pages'       => count( $ids ),
				'matches'     => count( $matches ),
				'occurrences' => array_sum( array_column( $matches, 'occurrences' ) ),
			),
		);
	}

	/**
	 * Dry-run a replacement: validate and store a plan.
	 *
	 * @param string $find      Literal text.
	 * @param string $replace   Replacement (encoded text, never markup/shortcode).
	 * @param string $scope     Scope.
	 * @param int[]|null $ids   Explicit ids, or null.
	 * @return array|WP_Error {plan_id, pages:[{post_id, occurrences}], total_occurrences, would_add_markup_pages}
	 */
	public static function dry_run( string $find, string $replace, string $scope = 'elementor', ?array $ids = null ) {
		if ( '' === trim( $find ) ) {
			return new WP_Error( 'find_empty', __( 'Pass the text to find.', 'emcp-tools' ) );
		}
		if ( trim( $replace ) === $find ) {
			return new WP_Error( 'replace_same', __( 'Replacement is identical to the search text.', 'emcp-tools' ) );
		}

		$found = self::find_text( $find, $scope, $ids );

		$pages = array();
		foreach ( $found['matches'] as $match ) {
			if ( empty( $match['replaceable'] ) ) {
				continue;
			}
			$pages[ $match['post_id'] ] = ( $pages[ $match['post_id'] ] ?? 0 ) + (int) $match['occurrences'];
		}

		$page_list = array();
		foreach ( $pages as $post_id => $occurrences ) {
			$page_list[] = array(
				'post_id'     => (int) $post_id,
				'occurrences' => (int) $occurrences,
				'done'        => false,
			);
		}

		$plan_id = EMCP_Tools_Find_Replace_Plan::new_id();
		$plan    = array(
			'find'    => $find,
			'replace' => $replace,
			'scope'   => EMCP_Tools_Find_Replace_Scope::normalise( $scope ),
			'pages'   => $page_list,
			'created' => time(),
		);
		if ( ! EMCP_Tools_Find_Replace_Plan::store( $plan_id, $plan ) ) {
			return new WP_Error( 'plan_store_failed', __( 'Could not store the replacement plan.', 'emcp-tools' ) );
		}

		return array(
			'plan_id'           => $plan_id,
			'find'              => $find,
			'replace'           => $replace,
			'scope'             => $plan['scope'],
			'pages'             => $page_list,
			'total_pages'       => count( $page_list ),
			'total_occurrences' => array_sum( $pages ),
			'skipped'           => $found['skipped'],
		);
	}

	/**
	 * Confirm a plan: write up to PAGES_PER_CALL pages from the record.
	 *
	 * @param string $plan_id Plan id from the dry run.
	 * @return array|WP_Error {written, skipped, remaining, results:[{post_id, status, history_id}]}
	 */
	public static function confirm( string $plan_id ) {
		$plan = EMCP_Tools_Find_Replace_Plan::load( $plan_id );
		if ( null === $plan ) {
			return new WP_Error(
				'plan_expired',
				__( 'This plan has expired or does not exist. Run the dry run again.', 'emcp-tools' )
			);
		}

		$lease = new EMCP_Tools_Lease();
		$owner = 'fr-' . getmypid() . '-' . wp_generate_password( 8, false );
		$name  = 'fr-plan-' . $plan_id;
		if ( ! $lease->acquire( $name, $owner, 600 ) ) {
			return new WP_Error(
				'fr_busy',
				__( 'Another process is writing this plan. Try again in a moment.', 'emcp-tools' ),
				array( 'status' => 409 )
			);
		}

		try {
			// Re-load under lease: a confirm writes only from the record.
			$plan = EMCP_Tools_Find_Replace_Plan::load( $plan_id );
			if ( null === $plan ) {
				return new WP_Error( 'plan_expired', __( 'This plan has expired.', 'emcp-tools' ) );
			}

			$pending = EMCP_Tools_Find_Replace_Plan::remaining_pages( $plan );
			$batch   = array_slice( $pending, 0, self::PAGES_PER_CALL );

			$results = array();
			foreach ( $batch as $page_entry ) {
				$post_id = (int) $page_entry['post_id'];
				$result  = self::write_page( $post_id, (string) $plan['find'], (string) $plan['replace'], (string) $plan['scope'] );
				$results[] = $result;

				// Mark done in the record (written or definitively skipped).
				foreach ( $plan['pages'] as &$p ) {
					if ( (int) $p['post_id'] === $post_id ) {
						$p['done']   = true;
						$p['result'] = $result['status'];
					}
				}
				unset( $p );
				EMCP_Tools_Find_Replace_Plan::save( $plan_id, $plan );
			}

			$remaining = EMCP_Tools_Find_Replace_Plan::remaining_pages( $plan );

			return array(
				'plan_id'   => $plan_id,
				'written'   => count( array_filter( $results, static function ( $r ) { return 'written' === $r['status']; } ) ),
				'skipped'   => count( array_filter( $results, static function ( $r ) { return 'written' !== $r['status']; } ) ),
				'remaining' => count( $remaining ),
				'results'   => $results,
			);
		} finally {
			$lease->release( $name, $owner );
		}
	}

	/**
	 * Write one page: recompute against the plan, save under capture,
	 * verify, record History.
	 *
	 * @return array {post_id, status, occurrences?, history_id?, reason?}
	 */
	private static function write_page( int $post_id, string $find, string $replace, string $scope ): array {
		$lease = new EMCP_Tools_Lease();
		$owner = 'fr-' . getmypid() . '-' . wp_generate_password( 8, false );
		$name  = 'elementor-post-' . $post_id;
		if ( ! $lease->acquire( $name, $owner, 120 ) ) {
			return array( 'post_id' => $post_id, 'status' => 'busy', 'reason' => 'lease_busy' );
		}

		try {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return array( 'post_id' => $post_id, 'status' => 'forbidden', 'reason' => 'cannot_edit_post' );
			}
			if ( ! EMCP_Tools_Find_Replace_Scope::is_restorable( $post_id ) ) {
				return array( 'post_id' => $post_id, 'status' => 'skipped', 'reason' => 'not_restorable' );
			}

			$before_bytes = EMCP_Tools_Find_Replace_Db::read_bytes( $post_id );
			$tree         = self::elementor_tree( $post_id );
			if ( null === $tree ) {
				return array( 'post_id' => $post_id, 'status' => 'skipped', 'reason' => 'no_elementor_data' );
			}

			// Recompute against the plan: count and transform a copy.
			$new_tree      = $tree;
			$total         = 0;
			$would_markup  = false;
			$would_short   = false;
			self::transform_tree( $new_tree, $find, $replace, $total, $would_markup, $would_short );

			if ( $total <= 0 ) {
				return array( 'post_id' => $post_id, 'status' => 'skipped', 'reason' => 'no_change' );
			}
			if ( $would_markup ) {
				return array( 'post_id' => $post_id, 'status' => 'refused', 'reason' => 'would_add_markup' );
			}
			if ( $would_short ) {
				return array( 'post_id' => $post_id, 'status' => 'refused', 'reason' => 'would_add_shortcode' );
			}

			if ( ! class_exists( 'EMCP_Tools_Data' ) ) {
				return array( 'post_id' => $post_id, 'status' => 'failed', 'reason' => 'data_layer_unavailable' );
			}
			$data = new EMCP_Tools_Data();

			$capture = new EMCP_Tools_Find_Replace_Capture();
			$capture->start( $post_id );
			try {
				$save = $data->save_page_data( $post_id, $new_tree );
			} catch ( Throwable $e ) {
				$capture->stop();
				return array( 'post_id' => $post_id, 'status' => 'failed', 'reason' => 'save_threw: ' . $e->getMessage() );
			}
			$capture->stop();

			if ( is_wp_error( $save ) ) {
				return array( 'post_id' => $post_id, 'status' => 'failed', 'reason' => $save->get_error_code() );
			}

			$after_bytes = EMCP_Tools_Find_Replace_Db::read_bytes( $post_id );

			// Verify: stored bytes must be exactly the recomputed tree.
			$after_tree = self::decode_tree( $after_bytes['elementor_data'] );
			if ( null === $after_tree || ! self::trees_equal( $new_tree, $after_tree ) ) {
				// Not ours to put back unless capture proves it.
				if ( ! $capture->is_ours( $after_bytes['elementor_data'], $after_bytes['post_content'] ) ) {
					return array( 'post_id' => $post_id, 'status' => 'failed', 'reason' => 'verify_failed' );
				}
				// Put back: ambiguous attribution, restore the before bytes we can prove.
				$put = EMCP_Tools_Find_Replace_Db::swap(
					$post_id,
					$after_bytes['elementor_data'],
					$before_bytes['elementor_data'],
					$after_bytes['post_content'],
					$before_bytes['post_content']
				);
				return array(
					'post_id' => $post_id,
					'status'  => 'failed',
					'reason'  => is_wp_error( $put ) ? 'verify_failed_putback_refused' : 'verify_failed',
				);
			}

			$history_id = '';
			if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
				$history_id = EMCP_Tools_Change_Log::record( array(
					'domain'   => 'elementor',
					'action'   => 'find-replace',
					'target'   => '#' . $post_id,
					'summary'  => sprintf(
						/* translators: 1: search text, 2: count */
						__( 'Replaced "%1$s" (%2$d occurrences)', 'emcp-tools' ),
						$find,
						$total
					),
					'rollback' => array(
						'type'           => EMCP_Tools_Find_Replace_History::TYPE,
						'post_id'        => $post_id,
						'before_data'    => $before_bytes['elementor_data'],
						'before_content' => $before_bytes['post_content'],
						'after_data'     => $after_bytes['elementor_data'],
						'after_content'  => $after_bytes['post_content'],
						'find'           => $find,
					),
				) );
			}

			return array(
				'post_id'     => $post_id,
				'status'      => 'written',
				'occurrences' => $total,
				'history_id'  => $history_id,
			);
		} finally {
			$lease->release( $name, $owner );
		}
	}

	/** Transform every replaceable widget setting in a tree copy. */
	private static function transform_tree( array &$tree, string $find, string $replace, int &$total, bool &$would_markup, bool &$would_short ): void {
		foreach ( $tree as &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$is_widget = isset( $node['elType'] ) && 'widget' === $node['elType'];
			if ( $is_widget && ! self::is_atomic( $node ) && isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
				foreach ( $node['settings'] as $key => $value ) {
					if ( ! is_string( $value ) ) {
						continue;
					}
					list( $new_value, $count ) = EMCP_Tools_Find_Replace_Matcher::replace( $value, $find, $replace );
					if ( $count <= 0 ) {
						continue;
					}
					$total += $count;
					if ( EMCP_Tools_Find_Replace_Matcher::would_add_markup( $value, $new_value ) ) {
						$would_markup = true;
					}
					if ( EMCP_Tools_Find_Replace_Matcher::would_add_shortcode( $value, $new_value ) ) {
						$would_short = true;
					}
					$node['settings'][ $key ] = $new_value;
				}
			}
			if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
				self::transform_tree( $node['elements'], $find, $replace, $total, $would_markup, $would_short );
			}
		}
		unset( $node );
	}

	/** All widget nodes in a tree (recursive). */
	private static function walk_widgets( array $tree ): array {
		$out = array();
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( isset( $node['elType'] ) && 'widget' === $node['elType'] ) {
				$out[] = $node;
			}
			if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$out = array_merge( $out, self::walk_widgets( $node['elements'] ) );
			}
		}
		return $out;
	}

	/** Atomic widgets carry $$type props; found but not replaced. */
	private static function is_atomic( array $widget ): bool {
		$settings = isset( $widget['settings'] ) && is_array( $widget['settings'] ) ? $widget['settings'] : array();
		foreach ( $settings as $value ) {
			if ( is_array( $value ) && isset( $value['$$type'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Decoded _elementor_data tree for a post, or null. */
	private static function elementor_tree( int $post_id ): ?array {
		$bytes = EMCP_Tools_Find_Replace_Db::read_bytes( $post_id );
		return self::decode_tree( $bytes['elementor_data'] );
	}

	/** Decode stored bytes to a tree. */
	public static function decode_tree( string $bytes ): ?array {
		if ( '' === trim( $bytes ) ) {
			return null;
		}
		$decoded = json_decode( $bytes, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/** Structural tree equality (order-sensitive). */
	public static function trees_equal( array $a, array $b ): bool {
		return $a === $b;
	}
}
