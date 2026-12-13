<?php
/**
 * GSAP asset catalog and selective front-end runtime registration.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages GSAP script handles, settings, and per-post animation metadata.
 */
final class EMCP_Tools_GSAP_Assets {

	const OPTION_SETTINGS = 'emcp_tools_gsap_settings';
	const META_ANIMATIONS = '_emcp_gsap_animations';
	const VERSION         = '3.12.7';

	/**
	 * Catalog of supported GSAP scripts.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function catalog(): array {
		return array(
			'gsap'          => array(
				'handle' => 'emcp-gsap',
				'file'   => 'assets/vendor/gsap/gsap.min.js',
				'deps'   => array(),
				'label'  => __( 'GSAP Core', 'emcp-tools' ),
			),
			'scrolltrigger' => array(
				'handle' => 'emcp-gsap-scrolltrigger',
				'file'   => 'assets/vendor/gsap/ScrollTrigger.min.js',
				'deps'   => array( 'emcp-gsap' ),
				'label'  => __( 'ScrollTrigger', 'emcp-tools' ),
			),
			'flip'          => array(
				'handle' => 'emcp-gsap-flip',
				'file'   => 'assets/vendor/gsap/Flip.min.js',
				'deps'   => array( 'emcp-gsap' ),
				'label'  => __( 'Flip', 'emcp-tools' ),
			),
			'text'          => array(
				'handle' => 'emcp-gsap-text',
				'file'   => 'assets/vendor/gsap/TextPlugin.min.js',
				'deps'   => array( 'emcp-gsap' ),
				'label'  => __( 'TextPlugin', 'emcp-tools' ),
			),
		);
	}

	/**
	 * Read GSAP runtime settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$saved = (array) get_option( self::OPTION_SETTINGS, array() );
		return array_merge(
			array(
				'enabled_plugins'        => array( 'scrolltrigger' ),
				'respect_reduced_motion' => true,
				'load_globally'          => false,
			),
			$saved
		);
	}

	/**
	 * Persist GSAP runtime settings.
	 *
	 * @param array<string, mixed> $input Partial settings.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update_settings( array $input ) {
		$current = self::get_settings();
		$catalog = array_keys( self::catalog() );

		if ( isset( $input['enabled_plugins'] ) && is_array( $input['enabled_plugins'] ) ) {
			$current['enabled_plugins'] = array_values(
				array_intersect(
					array_map( 'sanitize_key', $input['enabled_plugins'] ),
					$catalog
				)
			);
		}
		if ( array_key_exists( 'respect_reduced_motion', $input ) ) {
			$current['respect_reduced_motion'] = (bool) $input['respect_reduced_motion'];
		}
		if ( array_key_exists( 'load_globally', $input ) ) {
			$current['load_globally'] = (bool) $input['load_globally'];
		}

		$existing = get_option( self::OPTION_SETTINGS, null );
		if ( $existing !== $current && ! update_option( self::OPTION_SETTINGS, $current, false ) ) {
			return new WP_Error( 'settings_save_failed', __( 'Could not persist GSAP settings.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		return $current;
	}

	/**
	 * Read saved GSAP animations for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_post_animations( int $post_id ): array {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, self::META_ANIMATIONS, true );
		return is_array( $raw ) ? array_values( $raw ) : array();
	}

	/**
	 * Save GSAP animations for a post.
	 *
	 * @param int   $post_id    Post ID.
	 * @param array $animations Animation definitions.
	 * @return bool
	 */
	public static function save_post_animations( int $post_id, array $animations ): bool {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return false;
		}
		$normalized = array_values( $animations );
		if ( function_exists( 'get_post_meta' ) && get_post_meta( $post_id, self::META_ANIMATIONS, true ) === $normalized ) {
			return true;
		}
		return false !== update_post_meta( $post_id, self::META_ANIMATIONS, $normalized );
	}

	/**
	 * Register self-hosted GSAP scripts when present on disk.
	 */
	public static function register_scripts(): void {
		if ( ! function_exists( 'wp_register_script' ) ) {
			return;
		}
		foreach ( self::catalog() as $item ) {
			$abs = EMCP_TOOLS_DIR . $item['file'];
			if ( is_readable( $abs ) ) {
				wp_register_script(
					$item['handle'],
					EMCP_TOOLS_URL . $item['file'],
					$item['deps'],
					self::VERSION,
					true
				);
			}
		}
	}

	/**
	 * Selectively enqueue GSAP and emit the inline reduced-motion-safe runner.
	 */
	public static function maybe_enqueue_frontend(): void {
		if ( ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}
		$settings   = self::get_settings();
		$post_id    = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		$animations = self::get_post_animations( $post_id );

		if ( empty( $animations ) && empty( $settings['load_globally'] ) ) {
			return;
		}

		wp_enqueue_script( 'emcp-gsap' );
		foreach ( (array) $settings['enabled_plugins'] as $plugin_key ) {
			$catalog = self::catalog();
			if ( isset( $catalog[ $plugin_key ] ) ) {
				wp_enqueue_script( $catalog[ $plugin_key ]['handle'] );
			}
		}

		if ( ! empty( $animations ) && function_exists( 'wp_add_inline_script' ) ) {
			$payload = wp_json_encode(
				array(
					'respectReducedMotion' => ! empty( $settings['respect_reduced_motion'] ),
					'animations'           => $animations,
				)
			);
			$runner  = "document.addEventListener('DOMContentLoaded',function(){"
				. "if(typeof window.gsap==='undefined'){return;}"
				. "var cfg={$payload};"
				. "if(cfg.respectReducedMotion&&window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches){return;}"
				. "if(window.ScrollTrigger){window.gsap.registerPlugin(window.ScrollTrigger);}"
				. "(cfg.animations||[]).forEach(function(a){"
				. "if(!a||!a.selector){return;}"
				. "var vars=Object.assign({duration:a.duration||0.7,delay:a.delay||0,ease:a.ease||'power2.out'},a.from||{opacity:0,y:24});"
				. "if(a.scrollTrigger){vars.scrollTrigger=Object.assign({trigger:a.selector,start:'top 85%'},a.scrollTrigger);}"
				. "window.gsap.from(a.selector,vars);"
				. "});});";
			wp_add_inline_script( 'emcp-gsap', $runner );
		}
	}
}
