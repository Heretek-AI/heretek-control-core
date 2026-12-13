<?php
/**
 * Find-and-replace byte swap (rebuilt 3.23.0 fork).
 *
 * Every put-back and every undo goes through here, never trusting
 * a lease: one transaction locks the meta row and post_content
 * FOR UPDATE, compares bytes in PHP (never affected-row counts:
 * an identical UPDATE reports 0), and restores both fields or
 * neither.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Find_Replace_Db {

	private const STR_ELEMENTOR_DATA = 'elementor_data';
    private const STR_META_VALUE = 'meta_value';
    private const STR_POST_CONTENT = 'post_content';
    /** Meta key holding the Elementor tree. */
	const META_KEY = '_elementor_data';

	/**
	 * Lock the meta row and post row; returns both raw values.
	 *
	 * @param int $post_id Post id.
	 * @return array{meta_id:int|null, elementor_data:string|null, post_content:string|null}|WP_Error
	 */
	public static function lock_rows( int $post_id ) {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return new WP_Error( 'db_unavailable', __( 'Database unavailable.', 'emcp-tools' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$meta = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s FOR UPDATE",
				$post_id,
				self::META_KEY
			),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			return new WP_Error( 'db_lock_failed', $wpdb->last_error );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$post = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT post_content FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE",
				$post_id
			),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			return new WP_Error( 'db_lock_failed', $wpdb->last_error );
		}

		return array(
			'meta_id'        => isset( $meta['meta_id'] ) ? (int) $meta['meta_id'] : null,
			self::STR_ELEMENTOR_DATA => isset( $meta[self::STR_META_VALUE] ) ? (string) $meta[self::STR_META_VALUE] : null,
			self::STR_POST_CONTENT   => isset( $post[self::STR_POST_CONTENT] ) ? (string) $post[self::STR_POST_CONTENT] : null,
		);
	}

	/**
	 * Put back exact bytes, but only when the current bytes are the
	 * ones this call wrote (compared in PHP, under lock).
	 *
	 * @param int    $post_id       Post id.
	 * @param string $expect_data   Bytes this call stored in _elementor_data.
	 * @param string $before_data   Bytes to restore.
	 * @param string $expect_content post_content this call stored.
	 * @param string $before_content Bytes to restore.
	 * @return true|WP_Error
	 */
	public static function swap( int $post_id, string $expect_data, string $before_data, string $expect_content, string $before_content ) {
		$run = static function () use ( $post_id, $expect_data, $before_data, $expect_content, $before_content ) {
			$rows = self::lock_rows( $post_id );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			if ( null === $rows['meta_id'] ) {
				return new WP_Error( 'meta_missing', __( 'This page has no _elementor_data row to restore.', 'emcp-tools' ) );
			}
			// Byte comparison in PHP; MySQL counts identical UPDATEs as 0 rows.
			if ( (string) $rows[self::STR_ELEMENTOR_DATA] !== $expect_data || (string) $rows[self::STR_POST_CONTENT] !== $expect_content ) {
				return new WP_Error(
					'swap_refused',
					__( 'The page changed since this write, so nothing was put back.', 'emcp-tools' )
				);
			}
			return self::write_bytes( $post_id, $rows['meta_id'], $before_data, $before_content );
		};

		if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
			$result = EMCP_Tools_Change_Log::transaction( $run );
			return is_wp_error( $result ) ? $result : true;
		}
		return $run();
	}

	/**
	 * Restore exact before-bytes for an undo, refusing on drift
	 * unless forced. The undo hash covers both fields.
	 *
	 * @param int    $post_id        Post id.
	 * @param string $after_data     Bytes the write stored.
	 * @param string $before_data    Bytes to restore.
	 * @param string $after_content  post_content the write stored.
	 * @param string $before_content Bytes to restore.
	 * @param bool   $force          Skip the drift check.
	 * @return true|WP_Error
	 */
	public static function restore_for_undo( int $post_id, string $after_data, string $before_data, string $after_content, string $before_content, bool $force = false ) {
		$run = static function () use ( $post_id, $after_data, $before_data, $after_content, $before_content, $force ) {
			$rows = self::lock_rows( $post_id );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			if ( null === $rows['meta_id'] ) {
				return new WP_Error( 'meta_missing', __( 'This page has no _elementor_data row to restore.', 'emcp-tools' ) );
			}
			if ( ! $force
				&& ( (string) $rows[self::STR_ELEMENTOR_DATA] !== $after_data || (string) $rows[self::STR_POST_CONTENT] !== $after_content ) ) {
				return new WP_Error(
					'conflict',
					__( 'This page changed since the replacement. Pass force to overwrite anyway.', 'emcp-tools' )
				);
			}
			return self::write_bytes( $post_id, $rows['meta_id'], $before_data, $before_content );
		};

		if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
			$result = EMCP_Tools_Change_Log::transaction( $run );
			return is_wp_error( $result ) ? $result : true;
		}
		return $run();
	}

	/** Write both fields by locked row id; read back in PHP. */
	private static function write_bytes( int $post_id, int $meta_id, string $data, string $content ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->postmeta, array( self::STR_META_VALUE => $data ), array( 'meta_id' => $meta_id ) );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'db_write_failed', $wpdb->last_error );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->posts, array( self::STR_POST_CONTENT => $content ), array( 'ID' => $post_id ) );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'db_write_failed', $wpdb->last_error );
		}
		self::clear_caches( $post_id );
		return true;
	}

	/** Stored bytes for both fields (read-back). */
	public static function read_bytes( int $post_id ): array {
		global $wpdb;
		$data = '';
		$content = '';
		if ( isset( $wpdb ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$v = $wpdb->get_var(
				$wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $post_id, self::META_KEY )
			);
			$data = is_string( $v ) ? $v : '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$c = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );
			$content = is_string( $c ) ? $c : '';
		}
		return array( self::STR_ELEMENTOR_DATA => $data, self::STR_POST_CONTENT => $content );
	}

	/** Clear post, meta and Elementor caches for one post. */
	public static function clear_caches( int $post_id ): void {
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $post_id );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'post_meta' );
			wp_cache_delete( $post_id, 'posts' );
		}
		if ( function_exists( 'delete_post_meta' ) ) {
			delete_post_meta( $post_id, '_elementor_element_cache' );
			delete_post_meta( $post_id, '_elementor_css' );
		}
		if ( class_exists( 'EMCP_Tools_Elementor_Cache' ) ) {
			EMCP_Tools_Elementor_Cache::clear_post( $post_id );
		}
	}
}
