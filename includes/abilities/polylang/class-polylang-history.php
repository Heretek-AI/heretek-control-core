<?php
/**
 * Polylang history owner.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Polylang_History {

	public static function boot(): void {}

	public static function record( string $action, array $snapshot ): void {
		if ( class_exists( 'EMCP_Tools_Change_Log' ) && method_exists( 'EMCP_Tools_Change_Log', 'record' ) ) {
			EMCP_Tools_Change_Log::record(
				array(
					'type'     => 'polylang',
					'action'   => $action,
					'snapshot' => $snapshot,
				)
			);
		}
	}
}
