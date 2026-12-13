<?php
/**
 * Find-and-replace scope (rebuilt 3.23.0 fork).
 *
 * Which posts a find/replace may touch: Elementor posts by default;
 * templates and global widgets only when opted in. A post is
 * restorable only when both tables are InnoDB and exactly one
 * _elementor_data row exists for it.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Find_Replace_Scope {

	const DEFAULT_SCOPE = 'elementor';

	/**
	 * Normalise a scope argument.
	 *
	 * @param mixed $scope Requested scope.
	 * @return string One of elementor|elementor+templates|elementor+globals|all.
	 */
	public static function normalise( $scope ): string {
		$scope = is_string( $scope ) ? strtolower( trim( $scope ) ) : '';
		$allowed = array( 'elementor', 'elementor+templates', 'elementor+globals', 'all' );
		return in_array( $scope, $allowed, true ) ? $scope : self::DEFAULT_SCOPE;
	}

	/** Whether a post type is in scope. */
	public static function includes_post_type( string $scope, string $post_type ): bool {
		if ( 'elementor' === $scope ) {
			return ! in_array( $post_type, array( 'elementor_library', 'elementor_global_widget' ), true );
		}
		if ( 'elementor+templates' === $scope ) {
			return 'elementor_global_widget' !== $post_type;
		}
		if ( 'elementor+globals' === $scope ) {
			return 'elementor_library' !== $post_type;
		}
		return true; // all
	}

	/** Whether the posts table is InnoDB. */
	public static function posts_table_is_innodb(): bool {
		global $wpdb;
		return self::table_engine( $wpdb->posts ) === 'InnoDB';
	}

	/** Whether the postmeta table is InnoDB. */
	public static function postmeta_table_is_innodb(): bool {
		global $wpdb;
		return self::table_engine( $wpdb->postmeta ) === 'InnoDB';
	}

	/** Engine of one table, or '' when unknown. */
	public static function table_engine( string $table ): string {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$engine = $wpdb->get_var( "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . esc_sql( $table ) . "'" );
		return is_string( $engine ) ? $engine : '';
	}

	/**
	 * Whether a post can be restored byte for byte.
	 *
	 * Needs both tables InnoDB and exactly one _elementor_data row.
	 */
	public static function is_restorable( int $post_id ): bool {
		if ( ! self::posts_table_is_innodb() || ! self::postmeta_table_is_innodb() ) {
			return false;
		}
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_data'",
				$post_id
			)
		);
		return is_numeric( $count ) && 1 === (int) $count;
	}

	/** Post ids an Elementor find may visit, per scope. */
	public static function candidate_post_ids( string $scope ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data'"
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$ids = array();
		foreach ( $rows as $id ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}
			$post = function_exists( 'get_post' ) ? get_post( $id ) : null;
			$type = $post && isset( $post->post_type ) ? (string) $post->post_type : '';
			if ( '' === $type || self::includes_post_type( $scope, $type ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}
}
