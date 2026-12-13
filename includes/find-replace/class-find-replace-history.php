<?php
/**
 * Find-and-replace History wiring (rebuilt 3.23.0 fork).
 *
 * Type elementor-text: undo restores the exact before bytes of
 * both fields through the DB swap, with no Elementor save, so save
 * paths cannot make an older entry conflict. Loaded at runtime
 * because History undoes outside the MCP surface.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-find-replace-db.php';

class EMCP_Tools_Find_Replace_History {

	const TYPE = 'elementor-text';

	private static $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_filter( 'emcp_tools_change_apply_rollback', array( __CLASS__, 'filter_apply' ), 10, 3 );
		add_filter( 'emcp_tools_change_rollback_leases', array( __CLASS__, 'filter_leases' ), 10, 2 );
	}

	/**
	 * Route elementor-text undo to the byte restore.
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
		$post_id = (int) ( $rb['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new WP_Error( 'rollback_failed', __( 'Cannot undo this replacement.', 'emcp-tools' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error(
				'cannot_rollback_target',
				__( 'You do not have permission to edit the replacement target.', 'emcp-tools' )
			);
		}
		return EMCP_Tools_Find_Replace_Db::restore_for_undo(
			$post_id,
			(string) ( $rb['after_data'] ?? '' ),
			(string) ( $rb['before_data'] ?? '' ),
			(string) ( $rb['after_content'] ?? '' ),
			(string) ( $rb['before_content'] ?? '' ),
			$force
		);
	}

	/**
	 * Leases held for this undo.
	 *
	 * @param string[] $keys  Leases named so far.
	 * @param array    $entry Ledger entry.
	 * @return string[]
	 */
	public static function filter_leases( array $keys, array $entry ): array {
		$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( self::TYPE === ( $rb['type'] ?? '' ) && isset( $rb['post_id'] ) ) {
			$keys[] = 'elementor-post-' . (int) $rb['post_id'];
		}
		return $keys;
	}
}

EMCP_Tools_Find_Replace_History::boot();
