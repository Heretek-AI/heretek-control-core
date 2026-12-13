<?php
/**
 * Divi Theme Builder & Library helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists Divi Theme Builder templates and Divi Library layouts.
 */
final class EMCP_Tools_Divi_Theme_Builder {

	/**
	 * List Divi Theme Builder templates (`et_template`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_templates(): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => 'et_template',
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

	/**
	 * List Divi Library layouts (`et_pb_layout`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_library(): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => 'et_pb_layout',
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
