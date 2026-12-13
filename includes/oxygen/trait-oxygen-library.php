<?php
/**
 * Oxygen 6 reusable components/library trait.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared component listing helpers for Oxygen 6 library.
 */
trait EMCP_Tools_Oxygen_Library_Trait {

	/**
	 * List Oxygen reusable components / templates by post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<int, array<string, mixed>>
	 */
	protected static function list_post_type( string $post_type ): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => sanitize_key( $post_type ),
				'post_status'    => 'any',
				'posts_per_page' => 100,
			)
		);
		$rows  = array();
		foreach ( (array) $posts as $p ) {
			if ( is_object( $p ) ) {
				$rows[] = array(
					'id'     => (int) $p->ID,
					'title'  => (string) $p->post_title,
					'status' => (string) $p->post_status,
				);
			}
		}
		return $rows;
	}
}
