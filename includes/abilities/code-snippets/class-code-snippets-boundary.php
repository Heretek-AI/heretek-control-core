<?php
/**
 * Code Snippets transaction boundary guard (rebuilt 3.23.0 fork).
 *
 * A snippet listener that ends EMCP's transaction (COMMIT) would
 * silently break the History guarantee. This query filter at
 * PHP_INT_MAX spots transaction-ending statements that are not the
 * change log driver's own and flags the write; the writer then
 * refuses the commit through before_commit() and reconciles from
 * after_exit().
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Code_Snippets_Boundary {

	private static $booted = false;

	/** @var bool Whether a foreign transaction end was seen this call. */
	public static $foreign_end_seen = false;

	/** Wire the query filter once. */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_filter( 'query', array( __CLASS__, 'filter_query' ), PHP_INT_MAX );
	}

	/** Reset the flag for a new write. */
	public static function reset(): void {
		self::$foreign_end_seen = false;
	}

	/**
	 * Spot COMMIT/ROLLBACK statements from foreign code.
	 *
	 * @param string $query SQL about to run.
	 * @return string Unchanged query.
	 */
	public static function filter_query( string $query ): string {
		$trimmed = ltrim( $query );
		$upper   = strtoupper( substr( $trimmed, 0, 10 ) );
		$is_end  = ( 0 === strpos( $upper, 'COMMIT' ) )
			|| ( 0 === strpos( $upper, 'ROLLBACK' ) )
			|| ( 0 === strpos( $upper, 'START TRANS' ) );

		if ( $is_end && ! self::is_driver_statement( $query ) ) {
			self::$foreign_end_seen = true;
		}
		return $query;
	}

	/** Whether a statement belongs to the History transaction driver. */
	private static function is_driver_statement( string $query ): bool {
		if ( class_exists( 'EMCP_Tools_Change_WPDB_Transaction' ) && method_exists( 'EMCP_Tools_Change_WPDB_Transaction', 'sending' ) ) {
			return EMCP_Tools_Change_WPDB_Transaction::sending();
		}
		return false;
	}
}

EMCP_Tools_Code_Snippets_Boundary::boot();
