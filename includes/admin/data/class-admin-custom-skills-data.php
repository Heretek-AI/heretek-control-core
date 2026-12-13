<?php
/**
 * Custom Skills child-view data builder.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom Skills payload.
 */
final class EMCP_Tools_Admin_Custom_Skills_Data {

	/**
	 * Return site-local custom skills.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		return array(
			'items' => class_exists( 'EMCP_Tools_Custom_Skills' ) ? array_values( EMCP_Tools_Custom_Skills::all() ) : array(),
		);
	}
}
