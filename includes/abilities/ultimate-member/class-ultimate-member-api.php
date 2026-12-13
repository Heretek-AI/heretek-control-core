<?php
/**
 * Ultimate Member API adapter (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Ultimate_Member_Api {

	const TESTED_VERSION = '2.8.0';

	public static function licensed(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	public static function active(): bool {
		if ( ! class_exists( 'UM' ) && ! defined( 'um_url' ) ) {
			return false;
		}
		$ver = defined( 'ultimatemember_version' ) ? (string) ultimatemember_version : '';
		if ( '' !== $ver && class_exists( 'EMCP_Tools_Version_Gate' ) ) {
			return EMCP_Tools_Version_Gate::accepts( $ver, self::TESTED_VERSION );
		}
		return true;
	}
}
