<?php
/**
 * Templates admin screen data builder and command palette hook.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Templates boot payload and command palette integration.
 */
final class EMCP_Tools_Admin_Templates_Data {

	const PER_PAGE = 24;

	/**
	 * Hook template titles into the command palette library.
	 */
	public static function hook_palette(): void {
		add_filter( 'emcp_tools_palette_library', array( __CLASS__, 'append_palette_items' ) );
	}

	/**
	 * Ensure EMCP_Tools_Pro_Templates is loaded on REST requests.
	 *
	 * @return bool
	 */
	public static function ensure_pro_templates(): bool {
		if ( class_exists( 'EMCP_Tools_Pro_Templates' ) ) {
			return true;
		}
		if ( class_exists( 'EMCP_Tools_Pro_Loader' ) ) {
			$path = EMCP_Tools_Pro_Loader::path( 'includes/admin/class-pro-templates.php' );
			if ( '' !== $path && is_readable( $path ) ) {
				require_once $path;
			}
		}
		return class_exists( 'EMCP_Tools_Pro_Templates' );
	}

	/**
	 * Append template entries to the command palette library.
	 *
	 * @param array $items Existing palette items.
	 * @return array
	 */
	public static function append_palette_items( array $items ): array {
		if ( ! self::ensure_pro_templates() ) {
			return $items;
		}
		$bundle = EMCP_Tools_Pro_Templates::index_bundle();
		if ( ! is_array( $bundle ) || empty( $bundle['categories'] ) ) {
			$bundle = EMCP_Tools_Pro_Templates::get_bundle();
		}
		if ( ! is_array( $bundle ) || empty( $bundle['categories'] ) ) {
			return $items;
		}
		$base_url = admin_url( 'admin.php?page=emcp-tools-templates' );
		foreach ( (array) $bundle['categories'] as $cat ) {
			$cat_slug = (string) ( $cat['slug'] ?? '' );
			$cat_name = (string) ( $cat['label'] ?? $cat['name'] ?? $cat_slug );
			foreach ( (array) ( $cat['templates'] ?? array() ) as $tpl ) {
				$slug = (string) ( $tpl['slug'] ?? '' );
				if ( '' === $slug ) {
					continue;
				}
				$items[] = array(
					'kind'  => 'template',
					'label' => (string) ( $tpl['title'] ?? $tpl['name'] ?? $slug ),
					'hint'  => $cat_name,
					'url'   => $base_url . '&category=' . rawurlencode( $cat_slug ) . '&template=' . rawurlencode( $slug ),
				);
			}
		}
		return $items;
	}

	/**
	 * Build the Templates screen payload.
	 *
	 * @param array<string, mixed> $query Optional { search, category, page }.
	 * @return array<string, mixed>
	 */
	public function payload( array $query = array() ): array {
		$search   = strtolower( trim( (string) ( $query['search'] ?? '' ) ) );
		$category = sanitize_key( (string) ( $query['category'] ?? '' ) );
		$page     = max( 1, (int) ( $query['page'] ?? 1 ) );

		$bundle = null;
		if ( self::ensure_pro_templates() ) {
			$bundle = EMCP_Tools_Pro_Templates::index_bundle();
			if ( ! is_array( $bundle ) ) {
				$bundle = EMCP_Tools_Pro_Templates::get_bundle();
			}
		}

		$categories = array();
		$all_items  = array();

		if ( is_array( $bundle ) && ! empty( $bundle['categories'] ) ) {
			foreach ( (array) $bundle['categories'] as $cat ) {
				$cat_slug = (string) ( $cat['slug'] ?? '' );
				$cat_name = (string) ( $cat['label'] ?? $cat['name'] ?? $cat_slug );
				$tpls     = (array) ( $cat['templates'] ?? array() );
				$categories[] = array(
					'slug'  => $cat_slug,
					'name'  => $cat_name,
					'count' => count( $tpls ),
				);
				foreach ( $tpls as $tpl ) {
					$slug  = (string) ( $tpl['slug'] ?? '' );
					$title = (string) ( $tpl['title'] ?? $tpl['name'] ?? $slug );
					$desc  = (string) ( $tpl['description'] ?? '' );
					if ( '' !== $category && $category !== $cat_slug ) {
						continue;
					}
					if ( '' !== $search && false === strpos( strtolower( $title . ' ' . $desc . ' ' . $slug ), $search ) ) {
						continue;
					}
					$all_items[] = array(
						'slug'        => $slug,
						'category'    => $cat_slug,
						'categoryLabel' => $cat_name,
						'title'       => $title,
						'description' => $desc,
						'builder'     => (string) ( $tpl['builder'] ?? 'elementor' ),
						'tags'        => (array) ( $tpl['tags'] ?? array() ),
					);
				}
			}
		}

		$total  = count( $all_items );
		$pages  = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page   = min( $page, $pages );
		$offset = ( $page - 1 ) * self::PER_PAGE;

		return array(
			'items'      => array_slice( $all_items, $offset, self::PER_PAGE ),
			'categories' => $categories,
			'total'      => $total,
			'page'       => $page,
			'pages'      => $pages,
		);
	}
}
