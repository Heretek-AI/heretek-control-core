<?php
/**
 * Bricks template History (rebuilt 3.23.0 fork).
 *
 * Type bricks-template. Undo removes only template-added items
 * (recorded in option emcp_tools_bricks_template_added) that this
 * entry added or used and nothing still uses, whatever order undos
 * run in: an unreferenced class/variable another live apply holds
 * is kept. Images record the applied posts using them. Undo
 * conflicts once the page changed (content, status, title, slug or
 * parent), and is refused (force included, linked_page) while the
 * page is the front page, the posts page or in a menu.
 *
 * Also wires the deferred image-sizes cron event.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-bricks-template-merge.php';
require_once __DIR__ . '/class-bricks-template-assets.php';

class EMCP_Tools_Bricks_Template_History {

	private const STR_BRICKS_PAGE_CONTENT_2 = '_bricks_page_content_2';
    private const STR_GET_POST_META = 'get_post_meta';
    const TYPE = 'bricks-template';

	/** Option holding the added-items registry. */
	const ADDED_OPTION = 'emcp_tools_bricks_template_added';

	private static $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_filter( 'emcp_tools_change_apply_rollback', array( __CLASS__, 'filter_apply' ), 10, 3 );
		add_filter( 'emcp_tools_change_rollback_leases', array( __CLASS__, 'filter_leases' ), 10, 2 );
		add_filter( 'emcp_tools_change_details', array( __CLASS__, 'filter_details' ), 10, 2 );
		add_action( EMCP_Tools_Bricks_Template_Assets::SIZES_EVENT, array( __CLASS__, 'run_sizes' ) );
	}

	/** Cron entry: generate deferred sizes. */
	public static function run_sizes(): void {
		EMCP_Tools_Bricks_Template_Assets::generate_sizes();
	}

	/** The added-items registry: {classes:[ids], variables:[names], images:{att:[posts]}}. */
	public static function registry(): array {
		$v = get_option( self::ADDED_OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/** Persist the registry. */
	public static function save_registry( array $registry ): void {
		update_option( self::ADDED_OPTION, $registry );
	}

	/**
	 * Record what one apply added/used.
	 *
	 * @param string[] $classes   Class ids added.
	 * @param string[] $variables Variable names added.
	 * @param array    $images    Attachment id => post id using it.
	 */
	public static function record_added( array $classes, array $variables, array $images ): void {
		$reg = self::registry();
		$reg['classes']   = array_values( array_unique( array_merge( (array) ( $reg['classes'] ?? array() ), $classes ) ) );
		$reg['variables'] = array_values( array_unique( array_merge( (array) ( $reg['variables'] ?? array() ), $variables ) ) );
		$reg['images']    = isset( $reg['images'] ) && is_array( $reg['images'] ) ? $reg['images'] : array();
		foreach ( $images as $att => $post_id ) {
			$reg['images'][ (int) $att ] = (int) $post_id;
		}
		self::save_registry( $reg );
	}

	/**
	 * Route bricks-template undo.
	 *
	 * @param true|WP_Error|null $result Incoming result.
	 * @param array              $rb     Rollback ref.
	 * @param bool               $force  Force flag.
	 * @return true|WP_Error|null
	 */
	public static function filter_apply( $result, array $rb, bool $force = false ) {
		if ( null !== $result ) {
			return $result;
		}
		if ( self::TYPE !== ( $rb['type'] ?? '' ) ) {
			return null;
		}
		return self::undo( $rb, $force );
	}

	/** Leases for this undo (global classes/variables/theme styles). */
	public static function filter_leases( array $keys, array $entry ): array {
		$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( self::TYPE === ( $rb['type'] ?? '' ) ) {
			$keys[] = 'bricks-global-classes';
			$keys[] = 'bricks-variables';
			$keys[] = 'bricks-theme-styles';
		}
		return $keys;
	}

	/** Details shown on the entry. */
	public static function filter_details( array $details, array $entry ): array {
		$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( self::TYPE !== ( $rb['type'] ?? '' ) ) {
			return $details;
		}
		$details[] = array(
			'label' => __( 'Mode', 'emcp-tools' ),
			'value' => isset( $rb['mode'] ) ? (string) $rb['mode'] : '',
		);
		return $details;
	}

	/**
	 * Undo one bricks-template apply.
	 *
	 * @param array $rb    Rollback ref {mode, post_id, before:{post fields}, added:{classes,variables}, theme_style_id, images}.
	 * @param bool  $force Skip the conflict check only (never linked_page).
	 * @return true|WP_Error
	 */
	public static function undo( array $rb, bool $force = false ) {
		$post_id = (int) ( $rb['post_id'] ?? 0 );
		$mode    = (string) ( $rb['mode'] ?? '' );

		if ( $post_id > 0 ) {
			$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
			if ( ! $post ) {
				return new WP_Error( 'rollback_failed', __( 'The applied page no longer exists.', 'emcp-tools' ) );
			}
			// Refused even with force while linked.
			$linked = self::linkage( $post_id );
			if ( $linked ) {
				return new WP_Error(
					'linked_page',
					sprintf(
						/* translators: %s: linkage description */
						__( 'This page is linked (%s) and cannot be removed by an undo. Unlink it first.', 'emcp-tools' ),
						$linked
					)
				);
			}
			// Conflict: page changed since the apply.
			if ( ! $force && isset( $rb['before']['post'] ) && is_array( $rb['before']['post'] ) ) {
				$before = $rb['before']['post'];
				$now    = array(
					'post_content'          => (string) ( $post->post_content ?? '' ),
					'post_status'           => (string) ( $post->post_status ?? '' ),
					'post_title'            => (string) ( $post->post_title ?? '' ),
					'post_name'             => (string) ( $post->post_name ?? '' ),
					'post_parent'           => (int) ( $post->post_parent ?? 0 ),
					self::STR_BRICKS_PAGE_CONTENT_2 => function_exists( self::STR_GET_POST_META ) ? wp_json_encode( get_post_meta( $post_id, self::STR_BRICKS_PAGE_CONTENT_2, true ) ) : '',
				);
				foreach ( $now as $key => $value ) {
					if ( array_key_exists( $key, $before ) && (string) $before[ $key ] !== (string) $value ) {
						return new WP_Error(
							'conflict',
							__( 'This page changed since the template was applied. Pass force to overwrite anyway.', 'emcp-tools' )
						);
					}
				}
			}
		}

		// Remove only what this entry added and nothing else still uses.
		$added_classes   = isset( $rb['added']['classes'] ) && is_array( $rb['added']['classes'] ) ? $rb['added']['classes'] : array();
		$added_variables = isset( $rb['added']['variables'] ) && is_array( $rb['added']['variables'] ) ? $rb['added']['variables'] : array();
		$theme_style_id  = isset( $rb['theme_style_id'] ) ? (string) $rb['theme_style_id'] : '';

		self::remove_unused_classes( $added_classes, $post_id );
		self::remove_unused_variables( $added_variables, $post_id );

		if ( '' !== $theme_style_id ) {
			self::remove_theme_style_if_unused( $theme_style_id, $post_id );
		}

		// Page removal by mode.
		if ( 'page' === $mode && $post_id > 0 ) {
			if ( function_exists( 'wp_delete_post' ) ) {
				wp_delete_post( $post_id, true );
			}
		} elseif ( 'library' === $mode && $post_id > 0 ) {
			if ( function_exists( 'wp_delete_post' ) ) {
				wp_delete_post( $post_id, true );
			}
		}

		// Images: delete only those no other live apply uses; otherwise remove this post's ownership row.
		$images = isset( $rb['images'] ) && is_array( $rb['images'] ) ? $rb['images'] : array();
		foreach ( $images as $att_id ) {
			$att_id = (int) $att_id;
			if ( $att_id <= 0 ) {
				continue;
			}
			if ( self::image_still_used( $att_id, $post_id ) ) {
				if ( $post_id > 0 && function_exists( 'delete_post_meta' ) ) {
					delete_post_meta( $att_id, '_emcp_template_used_by', $post_id );
				}
				continue;
			}
			if ( function_exists( 'wp_delete_attachment' ) ) {
				wp_delete_attachment( $att_id, true );
			}
		}

		return true;
	}

	/** Front page / posts page / in-menu description, or '' when unlinked. */
	public static function linkage( int $post_id ): string {
		if ( function_exists( 'get_option' ) ) {
			if ( (int) get_option( 'page_on_front', 0 ) === $post_id ) {
				return __( 'front page', 'emcp-tools' );
			}
			if ( (int) get_option( 'page_for_posts', 0 ) === $post_id ) {
				return __( 'posts page', 'emcp-tools' );
			}
		}
		global $wpdb;
		if ( isset( $wpdb ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$in_menu = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object_id' AND meta_value = %d",
					$post_id
				)
			);
			if ( is_numeric( $in_menu ) && (int) $in_menu > 0 ) {
				return __( 'in a menu', 'emcp-tools' );
			}
		}
		return '';
	}

	/** Remove added classes nothing (outside this page) still uses. */
	public static function remove_unused_classes( array $class_ids, int $excluding_post_id ): void {
		if ( ! $class_ids ) {
			return;
		}
		$classes = self::bricks_classes();
		$keep    = self::classes_in_use_elsewhere( $excluding_post_id );
		$merged  = array();
		foreach ( $classes as $class ) {
			if ( ! is_array( $class ) ) {
				continue;
			}
			$id = isset( $class['id'] ) ? (string) $class['id'] : '';
			if ( in_array( $id, $class_ids, true ) && ! isset( $keep[ $id ] ) ) {
				continue; // Drop: added by this apply, used nowhere else.
			}
			$merged[] = $class;
		}
		self::save_bricks_classes( $merged );
	}

	/** Class ids referenced by any post except one, or declared by another live apply. */
	public static function classes_in_use_elsewhere( int $excluding_post_id ): array {
		$used = array();
		foreach ( self::all_posts_with_bricks( $excluding_post_id ) as $post ) {
			$nodes = self::post_bricks_nodes( $post );
			if ( $nodes ) {
				self::collect_classes( $nodes, $used );
			}
		}
		// Another live apply that declared (but may not reference) a class keeps it.
		foreach ( self::live_applies() as $entry ) {
			$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
			if ( (int) ( $rb['post_id'] ?? 0 ) === $excluding_post_id ) {
				continue;
			}
			$declared = array_merge(
				(array) ( $rb['added']['classes'] ?? array() ),
				(array) ( $rb['declared']['classes'] ?? array() )
			);
			foreach ( $declared as $cid ) {
				$used[ (string) $cid ] = true;
			}
		}
		return $used;
	}

	/** Remove added variables nothing references. */
	public static function remove_unused_variables( array $names, int $excluding_post_id ): void {
		if ( ! $names ) {
			return;
		}
		$vars = self::bricks_variables();
		$keep = self::variables_in_use_elsewhere( $excluding_post_id );
		$merged = array();
		foreach ( $vars as $var ) {
			if ( ! is_array( $var ) ) {
				continue;
			}
			$name = isset( $var['name'] ) ? (string) $var['name'] : '';
			if ( in_array( $name, $names, true ) && ! isset( $keep[ $name ] ) ) {
				continue;
			}
			$merged[] = $var;
		}
		self::save_bricks_variables( $merged );
	}

	/** Variable names referenced outside one post (var(--name) or --name:). */
	public static function variables_in_use_elsewhere( int $excluding_post_id ): array {
		$used = array();
		$all  = self::bricks_variables();
		$names = array();
		foreach ( $all as $var ) {
			if ( is_array( $var ) && isset( $var['name'] ) ) {
				$names[] = (string) $var['name'];
			}
		}
		foreach ( self::all_posts_with_bricks( $excluding_post_id ) as $post ) {
			$haystack = self::post_bricks_haystack( $post );
			foreach ( $names as $name ) {
				if ( EMCP_Tools_Bricks_Template_Merge::references_variable( $haystack, $name ) ) {
					$used[ $name ] = true;
				}
			}
		}
		foreach ( self::live_applies() as $entry ) {
			$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
			if ( (int) ( $rb['post_id'] ?? 0 ) === $excluding_post_id ) {
				continue;
			}
			$declared = array_merge(
				(array) ( $rb['added']['variables'] ?? array() ),
				(array) ( $rb['declared']['variables'] ?? array() )
			);
			foreach ( $declared as $name ) {
				$used[ (string) $name ] = true;
			}
		}
		return $used;
	}

	/** Remove a theme style when no other post uses it. */
	public static function remove_theme_style_if_unused( string $style_id, int $excluding_post_id ): void {
		$styles = self::bricks_theme_styles();
		if ( ! $styles ) {
			return;
		}
		foreach ( self::all_posts_with_bricks( $excluding_post_id ) as $post ) {
			$haystack = self::post_bricks_haystack( $post );
			if ( '' !== $style_id && false !== strpos( $haystack, $style_id ) ) {
				return; // Still referenced elsewhere.
			}
		}
		$merged = array();
		foreach ( $styles as $style ) {
			if ( ! is_array( $style ) ) {
				continue;
			}
			$id = isset( $style['id'] ) ? (string) $style['id'] : '';
			if ( $id === $style_id ) {
				continue;
			}
			$merged[] = $style;
		}
		self::save_bricks_theme_styles( $merged );
	}

	/** Whether an image is still used by a post other than one. */
	public static function image_still_used( int $att_id, int $excluding_post_id ): bool {
		if ( ! function_exists( self::STR_GET_POST_META ) ) {
			return false;
		}
		$used_by = get_post_meta( $att_id, '_emcp_template_used_by', false );
		$ids     = is_array( $used_by ) ? array_map( 'intval', $used_by ) : array();
		foreach ( $ids as $pid ) {
			if ( $pid > 0 && $pid !== $excluding_post_id ) {
				$post = function_exists( 'get_post' ) ? get_post( $pid ) : null;
				if ( $post && 'trash' !== (string) ( $post->post_status ?? '' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Collect class ids referenced in a content tree. */
	public static function collect_classes( $node, array &$used ): void {
		if ( ! is_array( $node ) ) {
			return;
		}
		foreach ( $node as $key => $value ) {
			if ( ( 'classes' === $key || '_cssClasses' === $key || '_cssGlobalClasses' === $key ) && is_array( $value ) ) {
				foreach ( $value as $cid ) {
					$used[ (string) $cid ] = true;
				}
			}
			if ( is_array( $value ) ) {
				self::collect_classes( $value, $used );
			}
		}
	}

	/** Live (not rolled back) bricks-template entries from History. */
	public static function live_applies(): array {
		if ( ! class_exists( 'EMCP_Tools_Change_Log' ) || ! method_exists( 'EMCP_Tools_Change_Log', 'all' ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) EMCP_Tools_Change_Log::all() as $entry ) {
			$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
			if ( self::TYPE === ( $rb['type'] ?? '' ) && empty( $entry['rolled_back'] ) ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/** Read Bricks element nodes from native meta, falling back to post_content. */
	private static function post_bricks_nodes( $post ): array {
		$id = isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $id > 0 && function_exists( self::STR_GET_POST_META ) ) {
			$native = get_post_meta( $id, self::STR_BRICKS_PAGE_CONTENT_2, true );
			if ( is_array( $native ) && ! empty( $native ) ) {
				return $native;
			}
			if ( is_string( $native ) && '' !== $native ) {
				$decoded = json_decode( $native, true );
				if ( is_array( $decoded ) ) {
					return $decoded;
				}
			}
		}
		$content = isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( '' === $content ) {
			return array();
		}
		$decoded = json_decode( $content, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/** Combined searchable text from native Bricks content, settings, and post_content. */
	private static function post_bricks_haystack( $post ): string {
		$parts = array( isset( $post->post_content ) ? (string) $post->post_content : '' );
		$id    = isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $id > 0 && function_exists( self::STR_GET_POST_META ) ) {
			$native = get_post_meta( $id, self::STR_BRICKS_PAGE_CONTENT_2, true );
			if ( ! empty( $native ) ) {
				$parts[] = is_string( $native ) ? $native : (string) wp_json_encode( $native );
			}
			$settings = get_post_meta( $id, '_bricks_page_settings', true );
			if ( ! empty( $settings ) ) {
				$parts[] = is_string( $settings ) ? $settings : (string) wp_json_encode( $settings );
			}
		}
		return implode( "\n", $parts );
	}

	/** All posts carrying Bricks content except one (paginated to completion). */
	public static function all_posts_with_bricks( int $excluding_post_id = 0 ): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$out   = array();
		$paged = 1;
		while ( true ) {
			$posts = get_posts( array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => 200,
				'paged'          => $paged,
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			) );
			if ( ! is_array( $posts ) || empty( $posts ) ) {
				break;
			}
			foreach ( $posts as $post ) {
				$id = isset( $post->ID ) ? (int) $post->ID : 0;
				if ( $id > 0 && $id !== $excluding_post_id ) {
					$out[] = $post;
				}
			}
			if ( count( $posts ) < 200 ) {
				break;
			}
			++$paged;
		}
		return $out;
	}

	// ---- Bricks global stores (option-backed, guarded) ----

	public static function bricks_classes(): array {
		$v = get_option( 'bricks_global_classes', array() );
		return is_array( $v ) ? $v : array();
	}

	public static function save_bricks_classes( array $classes ): void {
		update_option( 'bricks_global_classes', $classes );
		if ( function_exists( 'update_option' ) ) {
			update_option( 'bricks_global_classes_timestamp', time() );
			update_option( 'bricks_global_classes_user', get_current_user_id() );
		}
	}

	public static function bricks_variables(): array {
		$v = get_option( 'bricks_global_variables', array() );
		return is_array( $v ) ? $v : array();
	}

	public static function save_bricks_variables( array $vars ): void {
		update_option( 'bricks_global_variables', $vars );
	}

	public static function bricks_theme_styles(): array {
		$v = get_option( 'bricks_theme_styles', array() );
		return is_array( $v ) ? $v : array();
	}

	public static function save_bricks_theme_styles( array $styles ): void {
		update_option( 'bricks_theme_styles', $styles );
	}
}
