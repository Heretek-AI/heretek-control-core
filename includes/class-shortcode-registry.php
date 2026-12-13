<?php
/**
 * Safe allowlisted shortcode registry for generated widgets.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Restricts shortcode execution inside generated widgets to an explicit allowlist.
 */
final class EMCP_Tools_Shortcode_Registry {

	private const DEFAULT_ALLOWED = array(
		'gallery',
		'audio',
		'video',
		'playlist',
		'caption',
		'embed',
		'contact-form-7',
		'products',
		'product_category',
		'wpforms',
		'gravityform',
	);

	/**
	 * Runtime-registered extra tags.
	 *
	 * @var string[]
	 */
	private static $extra = array();

	/**
	 * Register an additional allowlisted shortcode tag.
	 *
	 * @param string $tag Shortcode tag.
	 */
	public static function allow( string $tag ): void {
		$clean = sanitize_key( $tag );
		if ( '' !== $clean && ! in_array( $clean, self::$extra, true ) ) {
			self::$extra[] = $clean;
		}
	}

	/**
	 * Reset runtime-added tags (tests only).
	 */
	public static function reset_for_tests(): void {
		self::$extra = array();
	}

	/**
	 * Return the effective allowlist.
	 *
	 * @return string[]
	 */
	public static function allowed_tags(): array {
		$tags = array_values( array_unique( array_merge( self::DEFAULT_ALLOWED, self::$extra ) ) );
		if ( function_exists( 'apply_filters' ) ) {
			$tags = (array) apply_filters( 'emcp_tools_allowed_widget_shortcodes', $tags );
		}
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $tags ) ) ) );
	}

	/**
	 * Whether a shortcode tag is permitted for widget rendering.
	 *
	 * @param string $tag Shortcode tag.
	 * @return bool
	 */
	public static function is_allowed( string $tag ): bool {
		return in_array( sanitize_key( $tag ), self::allowed_tags(), true );
	}

	/**
	 * Render an allowlisted shortcode safely. Returns empty string if disallowed.
	 *
	 * @param string               $tag     Shortcode tag.
	 * @param array<string, mixed> $atts    Shortcode attributes.
	 * @param string               $content Optional inner content.
	 * @return string
	 */
	public static function render( string $tag, array $atts = array(), string $content = '' ): string {
		$clean_tag = sanitize_key( $tag );
		if ( '' === $clean_tag || ! self::is_allowed( $clean_tag ) ) {
			return '';
		}
		if ( ! function_exists( 'do_shortcode' ) ) {
			return '';
		}

		$pairs = array();
		foreach ( $atts as $key => $val ) {
			$attr_key = sanitize_key( (string) $key );
			if ( '' === $attr_key ) {
				continue;
			}
			$attr_val = str_replace( array( '"', '[', ']' ), '', sanitize_text_field( (string) $val ) );
			$pairs[]  = sprintf( '%s="%s"', $attr_key, $attr_val );
		}

		$attr_str     = empty( $pairs ) ? '' : ' ' . implode( ' ', $pairs );
		$safe_content = str_replace( array( '[', ']' ), '', $content );
		$markup       = '' !== $safe_content
			? sprintf( '[%1$s%2$s]%3$s[/%1$s]', $clean_tag, $attr_str, $safe_content )
			: sprintf( '[%1$s%2$s]', $clean_tag, $attr_str );

		return (string) do_shortcode( $markup );
	}
}
