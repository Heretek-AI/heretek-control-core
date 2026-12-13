<?php
/**
 * Amelia History wiring (rebuilt 3.23.0 fork).
 *
 * Routes the amelia-notification rollback type to the writer's own
 * undo path, names its lease to the change log, and adds the
 * successful-receipt count since the edit to the entry view.
 *
 * Booted from the Pro loader runtime list: History runs outside
 * the MCP surface, so this must load on every request.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-amelia-writer.php';
require_once __DIR__ . '/class-amelia-api.php';
require_once __DIR__ . '/class-amelia-notification-rules.php';

class EMCP_Tools_Amelia_History {

	private static $booted = false;

	/** Wire the filters once. */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_filter( 'emcp_tools_change_apply_rollback', array( __CLASS__, 'filter_apply' ), 10, 3 );
		add_filter( 'emcp_tools_change_rollback_leases', array( __CLASS__, 'filter_leases' ), 10, 2 );
		add_filter( 'emcp_tools_change_details', array( __CLASS__, 'filter_details' ), 10, 2 );
	}

	/**
	 * Route amelia-notification undo to the writer.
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
		if ( EMCP_Tools_Amelia_Writer::TYPE !== ( $rb['type'] ?? '' ) ) {
			return null;
		}
		if ( ! EMCP_Tools_Amelia_Api::active() ) {
			return new WP_Error( 'rollback_failed', __( 'Amelia is not active.', 'emcp-tools' ) );
		}
		return EMCP_Tools_Amelia_Writer::undo_notification( $rb, $force );
	}

	/**
	 * Leases the change log must hold for this undo.
	 *
	 * @param string[] $keys  Leases named so far.
	 * @param array    $entry Ledger entry.
	 * @return string[]
	 */
	public static function filter_leases( array $keys, array $entry ): array {
		$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( EMCP_Tools_Amelia_Writer::TYPE === ( $rb['type'] ?? '' ) && isset( $rb['id'] ) ) {
			$keys[] = EMCP_Tools_Amelia_Writer::lease_name( (int) $rb['id'] );
		}
		return $keys;
	}

	/**
	 * Successful receipts since the edit, shown on the entry.
	 *
	 * @param array $details Details so far.
	 * @param array $entry   Ledger entry.
	 * @return array
	 */
	public static function filter_details( array $details, array $entry ): array {
		$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( EMCP_Tools_Amelia_Writer::TYPE !== ( $rb['type'] ?? '' ) ) {
			return $details;
		}
		$id = (int) ( $rb['id'] ?? 0 );
		if ( $id <= 0 || ! EMCP_Tools_Amelia_Api::active() ) {
			return $details;
		}
		$mark  = isset( $rb['log_mark'] ) ? (int) $rb['log_mark'] : null;
		$count = EMCP_Tools_Amelia_Api::receipt_count( $id, $mark );
		$details[] = array(
			'label' => __( 'Successful receipts since this edit', 'emcp-tools' ),
			'value' => $count,
		);
		return $details;
	}
}

EMCP_Tools_Amelia_History::boot();
