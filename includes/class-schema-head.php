<?php
/**
 * Page-head JSON-LD store (rebuilt 3.23.0 fork).
 *
 * Placement "head" stores JSON-LD on the post and prints it in the
 * page head, so any post type (booking plugin property pages
 * included) can carry schema. Placement "widget" stays with the
 * SEO abilities' managed HTML widget. Every write is undoable
 * through History type schema-head.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Schema_Head {

	private const STR_GET_POST_META = 'get_post_meta';
    private const STR_AFTER_HASH = 'after_hash';
    const TYPE = 'schema-head';

	/** Post meta key holding the JSON-LD string. */
	const META_KEY = '_emcp_schema_head_jsonld';

	private static $booted = false;

	/** Wire head printing and undo routing once. */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'wp_head', array( __CLASS__, 'print_for_post' ), 5 );
		add_filter( 'emcp_tools_change_apply_rollback', array( __CLASS__, 'filter_apply' ), 10, 3 );
	}

	/** Print the stored JSON-LD for the queried post, when any. */
	public static function print_for_post(): void {
		if ( ! function_exists( 'get_queried_object' ) || ! function_exists( self::STR_GET_POST_META ) ) {
			return;
		}
		$obj = get_queried_object();
		if ( ! ( $obj instanceof WP_Post ) ) {
			return;
		}
		$post_id = (int) $obj->ID;
		if ( $post_id <= 0 ) {
			return;
		}
		$jsonld = self::get( $post_id );
		if ( '' === $jsonld ) {
			return;
		}
		$decoded = json_decode( $jsonld, true );
		if ( ! is_array( $decoded ) ) {
			return;
		}
		$safe = wp_json_encode( $decoded, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $safe ) || '' === $safe ) {
			return;
		}
		echo '<script type="application/ld+json">' . "\n" . $safe . "\n" . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- re-encoded JSON-LD with JSON_HEX_TAG.
	}

	/** Stored JSON-LD for a post, or ''. */
	public static function get( int $post_id ): string {
		if ( ! function_exists( self::STR_GET_POST_META ) ) {
			return '';
		}
		$v = get_post_meta( $post_id, self::META_KEY, true );
		return is_string( $v ) ? $v : '';
	}

	/**
	 * Store or clear head JSON-LD, undoably.
	 *
	 * @param int         $post_id Post id.
	 * @param string|null $jsonld  JSON-LD to store, or null/'' to remove.
	 * @param string      $summary History summary.
	 * @return true|WP_Error
	 */
	public static function put( int $post_id, $jsonld, string $summary ) {
		if ( ! function_exists( self::STR_GET_POST_META ) || ! function_exists( 'update_post_meta' ) || ! function_exists( 'delete_post_meta' ) ) {
			return new WP_Error( 'schema_head_unavailable', __( 'Post meta is unavailable.', 'emcp-tools' ) );
		}

		$before = self::get( $post_id );
		$after  = null === $jsonld ? '' : (string) $jsonld;

		if ( $before === $after ) {
			return true;
		}

		if ( '' === $after ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, function_exists( 'wp_slash' ) ? wp_slash( $after ) : $after );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'post_meta' );
		}
		if ( self::get( $post_id ) !== $after ) {
			return new WP_Error( 'schema_head_persist_failed', __( 'Could not persist page head schema metadata.', 'emcp-tools' ) );
		}

		if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
			EMCP_Tools_Change_Log::record( array(
				'domain'   => 'seo',
				'action'   => 'schema-head',
				'target'   => '#' . $post_id,
				'summary'  => $summary,
				'rollback' => array(
					'type'       => self::TYPE,
					'post_id'    => $post_id,
					'before'     => $before,
					self::STR_AFTER_HASH => hash( 'sha256', $after ),
				),
			) );
		}

		return true;
	}

	/**
	 * Route schema-head undo.
	 *
	 * @param true|WP_Error|null $result Incoming result.
	 * @param array              $rb     Rollback ref.
	 * @param bool               $force  Force flag.
	 * @return true|WP_Error|null
	 */
	public static function filter_apply( $result, array $rb, bool $force = false ) {
		if ( null !== $result || self::TYPE !== ( $rb['type'] ?? '' ) ) {
			return $result;
		}
		$post_id = (int) ( $rb['post_id'] ?? 0 );
		$before  = isset( $rb['before'] ) ? (string) $rb['before'] : '';
		if ( $post_id <= 0 ) {
			return new WP_Error( 'rollback_failed', __( 'Cannot undo this schema change.', 'emcp-tools' ) );
		}
		if ( ! $force && isset( $rb[self::STR_AFTER_HASH] ) && hash( 'sha256', self::get( $post_id ) ) !== (string) $rb[self::STR_AFTER_HASH] ) {
			return new WP_Error(
				'conflict',
				__( 'This page schema changed since the edit. Pass force to overwrite anyway.', 'emcp-tools' )
			);
		}
		if ( '' === $before ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, function_exists( 'wp_slash' ) ? wp_slash( $before ) : $before );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'post_meta' );
		}
		if ( self::get( $post_id ) !== $before ) {
			return new WP_Error( 'rollback_failed', __( 'Could not restore page head schema metadata.', 'emcp-tools' ) );
		}
		return true;
	}
}
