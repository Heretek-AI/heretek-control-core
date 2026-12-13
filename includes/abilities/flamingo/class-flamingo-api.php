<?php
/**
 * Flamingo API adapter (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Flamingo_Api {

	const TESTED_VERSION = '2.5';

	public static function licensed(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	public static function active(): bool {
		if ( ! class_exists( 'Flamingo_Contact' ) && ! defined( 'FLAMINGO_VERSION' ) ) {
			return false;
		}
		if ( defined( 'FLAMINGO_VERSION' ) && class_exists( 'EMCP_Tools_Version_Gate' ) ) {
			return EMCP_Tools_Version_Gate::accepts( (string) FLAMINGO_VERSION, self::TESTED_VERSION );
		}
		return true;
	}
}
