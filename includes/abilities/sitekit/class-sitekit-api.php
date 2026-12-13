<?php
/**
 * Site Kit API boundary (rebuilt 3.23.0 fork).
 *
 * Minimal base the Search Console dispatcher stands on: licence and
 * active checks, version floor, and the local-only status reads
 * (authentication, setup, module state) that never call Google.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Sitekit_Api {

	/** Site Kit version the local reads were qualified against. */
	const TESTED_VERSION = '1.190.0';

	/** Whether the Site Kit plugin files are present. */
	public static function present(): bool {
		return defined( 'GOOGLESITEKIT_VERSION' ) || class_exists( 'Google\Site_Kit_Plugin' ) || function_exists( 'googlesitekit' );
	}

	/** Site Kit version string, or '' when unknown. */
	public static function version(): string {
		if ( defined( 'GOOGLESITEKIT_VERSION' ) ) {
			return (string) GOOGLESITEKIT_VERSION;
		}
		return '';
	}

	/** Whether Site Kit is active and usable. */
	public static function active(): bool {
		return self::present();
	}

	/** Whether this fork may use the Site Kit surface (fork licence stub answers true). */
	public static function licensed(): bool {
		if ( ! function_exists( 'emcp_tools_fs' ) ) {
			return false;
		}
		$fs = emcp_tools_fs();
		return is_object( $fs ) && method_exists( $fs, 'can_use_premium_code' ) && $fs->can_use_premium_code();
	}

	/** Whether the installed version meets the qualified floor. */
	public static function supported(): bool {
		$v = self::version();
		if ( '' === $v ) {
			return true;
		}
		return version_compare( $v, self::TESTED_VERSION, '>=' );
	}

	/**
	 * Local-only status: authentication, setup and module state.
	 *
	 * Reads Site Kit options only; never touches Google.
	 *
	 * @return array
	 */
	public static function local_status(): array {
		$setup   = get_option( 'googlesitekit_setup' );
		$active  = get_option( 'googlesitekit_active_modules' );
		$slugs   = array();
		if ( is_array( $active ) ) {
			$slugs = array_values( array_map( 'strval', $active ) );
		} else {
			$legacy = get_option( 'googlesitekit_modules' );
			if ( is_array( $legacy ) ) {
				$slugs = array_keys( $legacy );
			}
		}

		return array(
			'active'         => self::active(),
			'version'        => self::version(),
			'tested_version' => self::TESTED_VERSION,
			'supported'      => self::supported(),
			'setup'          => is_array( $setup ) ? $setup : array(),
			'modules'        => $slugs,
		);
	}
}
