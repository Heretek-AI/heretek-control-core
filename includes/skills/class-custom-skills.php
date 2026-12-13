<?php
/**
 * Site-local Custom Agent Skills store.
 *
 * Stores user-authored SKILL.md playbooks in a WordPress option and exposes
 * them through EMCP_Tools_Skill_Catalog via the `emcp_tools_skill_sources`
 * filter so connected MCP agents can list and read them alongside bundled skills.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom Skills store.
 */
final class EMCP_Tools_Custom_Skills {

	const OPTION_KEY = 'emcp_tools_custom_skills';
	const SLUG_PREFIX = 'custom/';

	/**
	 * Wire filter hooks.
	 */
	public static function init(): void {
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'emcp_tools_skill_sources', array( __CLASS__, 'merge_into_catalog' ) );
		}
	}

	/**
	 * List all custom skills.
	 *
	 * @return array<string, array{slug:string, name:string, description:string, content:string, updated_at:int}>
	 */
	public static function all(): array {
		$raw = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $slug => $item ) {
			$clean = sanitize_key( (string) $slug );
			if ( '' === $clean || ! is_array( $item ) ) {
				continue;
			}
			$out[ $clean ] = array(
				'slug'        => $clean,
				'name'        => (string) ( $item['name'] ?? $clean ),
				'description' => (string) ( $item['description'] ?? '' ),
				'content'     => (string) ( $item['content'] ?? '' ),
				'updated_at'  => (int) ( $item['updated_at'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Fetch a single custom skill by slug (with or without `custom/` prefix).
	 *
	 * @param string $slug Skill slug.
	 * @return array|null
	 */
	public static function get( string $slug ): ?array {
		$key = self::strip_prefix( $slug );
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Create or update a custom skill.
	 *
	 * @param array $input { slug, name, description, content }.
	 * @return array|WP_Error
	 */
	public static function save( array $input ) {
		$slug = self::strip_prefix( (string) ( $input['slug'] ?? '' ) );
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_slug', __( 'Skill slug is required (lowercase letters, numbers, hyphens).', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'invalid_name', __( 'Skill name is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$description = sanitize_text_field( (string) ( $input['description'] ?? '' ) );
		$content     = (string) ( $input['content'] ?? '' );
		if ( '' === trim( $content ) ) {
			return new WP_Error( 'empty_content', __( 'Skill markdown content cannot be empty.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$all          = self::all();
		$all[ $slug ] = array(
			'slug'        => $slug,
			'name'        => $name,
			'description' => $description,
			'content'     => $content,
			'updated_at'  => time(),
		);
		update_option( self::OPTION_KEY, $all, false );

		return $all[ $slug ];
	}

	/**
	 * Delete a custom skill by slug.
	 *
	 * @param string $slug Skill slug.
	 * @return bool
	 */
	public static function delete( string $slug ): bool {
		$key = self::strip_prefix( $slug );
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return false;
		}
		unset( $all[ $key ] );
		update_option( self::OPTION_KEY, $all, false );
		return true;
	}

	/**
	 * Merge custom skills into EMCP_Tools_Skill_Catalog::get_all().
	 *
	 * @param array $catalog Existing catalog.
	 * @return array
	 */
	public static function merge_into_catalog( array $catalog ): array {
		foreach ( self::all() as $slug => $skill ) {
			$full_slug             = self::SLUG_PREFIX . $slug;
			$catalog[ $full_slug ] = array(
				'slug'        => $full_slug,
				'name'        => $skill['name'],
				'description' => $skill['description'],
				'path'        => '',
				'custom'      => true,
			);
		}
		return $catalog;
	}

	/**
	 * Strip leading `custom/` prefix if present.
	 *
	 * @param string $slug Raw slug.
	 */
	private static function strip_prefix( string $slug ): string {
		$slug = trim( $slug );
		if ( 0 === strpos( $slug, self::SLUG_PREFIX ) ) {
			return substr( $slug, strlen( self::SLUG_PREFIX ) );
		}
		return $slug;
	}
}
