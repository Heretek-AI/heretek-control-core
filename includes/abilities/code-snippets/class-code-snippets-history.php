<?php
/**
 * Code Snippets History wiring (rebuilt 3.23.0 fork).
 *
 * Type code-snippets-snippet, modes created/edited/trashed/
 * untrashed/deleted. Undo is always direct SQL under the lease the
 * change log takes through emcp_tools_change_rollback_leases.
 * Deactivate is recorded irreversible and never routed here.
 * Booted at runtime because History undoes outside the MCP surface.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-code-snippets-writer.php';

class EMCP_Tools_Code_Snippets_History {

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
	 * Route code-snippets-snippet undo to the writer.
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
		if ( EMCP_Tools_Code_Snippets_Writer::TYPE !== ( $rb['type'] ?? '' ) ) {
			return null;
		}
		return EMCP_Tools_Code_Snippets_Writer::undo( $rb, $force );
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
		if ( EMCP_Tools_Code_Snippets_Writer::TYPE === ( $rb['type'] ?? '' ) && isset( $rb['id'] ) ) {
			$keys[] = EMCP_Tools_Code_Snippets_Writer::lease_name( (int) $rb['id'] );
		}
		return $keys;
	}
}

EMCP_Tools_Code_Snippets_History::boot();
