<?php
/**
 * Project Memory admin screen data builder.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Memory boot & list payload.
 */
final class EMCP_Tools_Admin_Memory_Data {

	/**
	 * Build the screen boot/refresh payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$items    = array();
		$approved = 0;
		$pending  = 0;

		if ( class_exists( 'EMCP_Tools_Memory_Store' ) ) {
			$posts = EMCP_Tools_Memory_Store::query(
				array(
					'post_status'    => array( 'publish', 'pending' ),
					'posts_per_page' => 200,
				)
			);
			foreach ( $posts as $post ) {
				$status = (string) $post->post_status;
				if ( 'publish' === $status ) {
					++$approved;
				} elseif ( 'pending' === $status ) {
					++$pending;
				}
				$items[] = array(
					'id'      => (int) $post->ID,
					'title'   => (string) $post->post_title,
					'body'    => (string) $post->post_content,
					'status'  => $status,
					'type'    => (string) get_post_meta( $post->ID, EMCP_Tools_Memory_Store::META_SEVERITY, true ) ?: 'rule',
					'target'  => (string) get_post_meta( $post->ID, EMCP_Tools_Memory_Store::META_TARGET, true ),
					'session' => (string) get_post_meta( $post->ID, EMCP_Tools_Memory_Store::META_SESSION, true ),
					'date'    => (string) $post->post_date_gmt,
				);
			}
		}

		return array(
			'items'    => $items,
			'counts'   => array(
				'approved' => $approved,
				'pending'  => $pending,
				'total'    => count( $items ),
			),
			'types'    => class_exists( 'EMCP_Tools_Memory_Store' ) ? EMCP_Tools_Memory_Store::TYPES : array( 'rule', 'fact', 'context', 'style', 'decision' ),
			'settings' => array(
				'auto_summarize'   => (bool) get_option( 'emcp_tools_memory_auto_summarize', true ),
				'require_approval' => (bool) get_option( 'emcp_tools_memory_require_approval', true ),
			),
		);
	}
}
