<?php
/**
 * Sandbox Export screen data builder.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sandbox Export boot payload.
 */
final class EMCP_Tools_Admin_Sandbox_Export_Data {

	/**
	 * Build the Sandbox Export screen payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		if ( ! class_exists( 'EMCP_Tools_Plugin_Exporter' ) && class_exists( 'EMCP_Tools_Pro_Loader' ) ) {
			$exporter = EMCP_Tools_Pro_Loader::path( 'includes/export/class-plugin-exporter.php' );
			if ( '' !== $exporter ) {
				require_once $exporter;
			}
		}

		$items = class_exists( 'EMCP_Tools_Plugin_Exporter' )
			? EMCP_Tools_Plugin_Exporter::collect_items()
			: array();

		$active_count = 0;
		foreach ( $items as $item ) {
			if ( ! empty( $item['active'] ) ) {
				++$active_count;
			}
		}

		return array(
			'items'        => array_map(
				static function ( array $item ): array {
					return array(
						'id'     => $item['id'],
						'kind'   => $item['kind'],
						'slug'   => $item['slug'],
						'title'  => $item['title'],
						'active' => $item['active'],
					);
				},
				$items
			),
			'counts'       => array(
				'total'  => count( $items ),
				'active' => $active_count,
			),
			'zipAvailable' => class_exists( 'ZipArchive' ),
			'defaultName'  => 'Exported Sandbox Suite',
			'defaultSlug'  => 'emcp-exported-sandbox',
		);
	}
}
