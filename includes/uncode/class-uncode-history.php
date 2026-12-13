<?php
/**
 * Uncode History wiring (rebuilt 3.23.0 fork).
 *
 * Type uncode-options: undo restores the named option keys.
 * Loaded at runtime because History undoes outside the MCP surface.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-uncode-options.php';

class EMCP_Tools_Uncode_History {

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
	 * Route uncode-options undo.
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
		if ( EMCP_Tools_Uncode_Options::TYPE !== ( $rb['type'] ?? '' ) ) {
			return null;
		}
		return EMCP_Tools_Uncode_Options::undo( $rb, $force );
	}

	/** Leases held for this undo. */
	public static function filter_leases( array $keys, array $entry ): array {
		$rb = isset( $entry['rollback'] ) && is_array( $entry['rollback'] ) ? $entry['rollback'] : array();
		if ( EMCP_Tools_Uncode_Options::TYPE === ( $rb['type'] ?? '' ) ) {
			$keys[] = 'uncode-options';
		}
		return $keys;
	}
}

EMCP_Tools_Uncode_History::boot();
