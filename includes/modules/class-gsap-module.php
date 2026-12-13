<?php
/**
 * GSAP Animation module (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the GSAP Animation module and selective front-end hooks.
 */
final class EMCP_Tools_GSAP_Module extends EMCP_Tools_Module {

	public function id(): string {
		return 'gsap';
	}

	public function title(): string {
		return __( 'GSAP Animations', 'emcp-tools' );
	}

	public function description(): string {
		return __( 'Self-hosted GSAP + ScrollTrigger motion runtime with prefers-reduced-motion support and MCP animation tools.', 'emcp-tools' );
	}

	public function tier(): string {
		return 'pro';
	}

	public function default_active(): bool {
		return false;
	}

	public function is_available(): bool {
		return class_exists( 'EMCP_Tools_GSAP_Assets' );
	}

	public static function is_enabled(): bool {
		$active = (array) get_option( self::OPTION_ACTIVE, array() );
		return in_array( 'gsap', $active, true );
	}

	public function register(): void {
		if ( ! class_exists( 'EMCP_Tools_GSAP_Assets' ) ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( 'EMCP_Tools_GSAP_Assets', 'register_scripts' ), 5 );
		add_action( 'wp_enqueue_scripts', array( 'EMCP_Tools_GSAP_Assets', 'maybe_enqueue_frontend' ), 20 );
	}
}
