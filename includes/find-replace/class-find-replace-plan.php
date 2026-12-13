<?php
/**
 * Find-and-replace plan record (rebuilt 3.23.0 fork).
 *
 * The dry run stores its plan in a transient (30 min); a confirm
 * writes only from the record, page by page, repeated until
 * remaining reaches 0.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Find_Replace_Plan {

	const TTL = 1800; // 30 minutes.

	/** Transient key for a plan id. */
	public static function key( string $id ): string {
		return 'emcp_fr_plan_' . $id;
	}

	/** New plan id (32 hex). */
	public static function new_id(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Store a plan.
	 *
	 * @param string $id    Plan id.
	 * @param array  $plan  {find, replace, scope, expect, pages:[{post_id, occurrences}], created}
	 * @return bool
	 */
	public static function store( string $id, array $plan ): bool {
		if ( ! function_exists( 'set_transient' ) ) {
			return false;
		}
		return (bool) set_transient( self::key( $id ), $plan, self::TTL );
	}

	/** Load a plan, or null when expired/missing. */
	public static function load( string $id ): ?array {
		if ( '' === $id || ! preg_match( '#^[a-f0-9]{32}$#', $id ) || ! function_exists( 'get_transient' ) ) {
			return null;
		}
		$plan = get_transient( self::key( $id ) );
		return is_array( $plan ) ? $plan : null;
	}

	/** Save a mutated plan back (same expiry window). */
	public static function save( string $id, array $plan ): bool {
		return self::store( $id, $plan );
	}

	/** Delete a plan. */
	public static function delete( string $id ): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::key( $id ) );
		}
	}

	/** Pages still to write (not done). */
	public static function remaining_pages( array $plan ): array {
		$out = array();
		foreach ( (array) ( $plan['pages'] ?? array() ) as $page ) {
			if ( empty( $page['done'] ) ) {
				$out[] = $page;
			}
		}
		return $out;
	}
}
