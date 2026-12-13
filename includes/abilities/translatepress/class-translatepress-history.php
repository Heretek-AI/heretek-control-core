<?php
/**
 * TranslatePress history owner.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Translatepress_History {

	public static function record( string $action, array $snapshot ): void {
		if ( class_exists( 'EMCP_Tools_Change_Log' ) && method_exists( 'EMCP_Tools_Change_Log', 'record' ) ) {
			EMCP_Tools_Change_Log::record( 'translatepress', $action, $snapshot );
		}
	}
}
