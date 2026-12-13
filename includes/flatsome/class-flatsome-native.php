<?php
/**
 * Flatsome UX Builder native helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads Flatsome UX Builder shortcode documents and theme mods.
 */
final class EMCP_Tools_Flatsome_Native {

	public static function is_active(): bool {
		return function_exists( 'ux_builder_is_active' ) || defined( 'UX_BUILDER_VERSION' ) || 'flatsome' === strtolower( (string) ( function_exists( 'get_template' ) ? get_template() : '' ) );
	}

	public static function get_content( int $post_id ): string {
		if ( $post_id <= 0 || ! function_exists( 'get_post' ) ) {
			return '';
		}
		$post = get_post( $post_id );
		return is_object( $post ) ? (string) $post->post_content : '';
	}
}
