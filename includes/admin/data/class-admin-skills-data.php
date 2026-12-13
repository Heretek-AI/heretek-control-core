<?php
/**
 * Skills admin screen data builder.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Skills boot & list payload.
 */
final class EMCP_Tools_Admin_Skills_Data {

	/**
	 * Build the Skills screen payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$bundled = array();
		if ( class_exists( 'EMCP_Tools_Skill_Catalog' ) ) {
			foreach ( EMCP_Tools_Skill_Catalog::get_all() as $slug => $meta ) {
				if ( ! empty( $meta['custom'] ) ) {
					continue;
				}
				$bundled[] = array(
					'slug'        => (string) $slug,
					'name'        => (string) ( $meta['name'] ?? $slug ),
					'description' => (string) ( $meta['description'] ?? '' ),
				);
			}
		}

		$custom = class_exists( 'EMCP_Tools_Custom_Skills' )
			? array_values( EMCP_Tools_Custom_Skills::all() )
			: array();

		$download_url = ( class_exists( 'EMCP_Tools_Pro_Skills' ) && EMCP_Tools_Pro_Skills::skills_dir_exists() )
			? EMCP_Tools_Pro_Skills::download_url()
			: '';

		return array(
			'bundled'     => $bundled,
			'custom'      => $custom,
			'downloadUrl' => $download_url,
		);
	}
}
