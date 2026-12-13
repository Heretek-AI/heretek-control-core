<?php
/**
 * Page JSON-LD inspector (rebuilt 3.23.0 fork).
 *
 * Lists the JSON-LD on a published page with its types, rating
 * markup and source, so new schema is not added twice. Sources:
 * the EMCP widget placement, the EMCP head placement, post content
 * scripts, and anything else found in the rendered head/body HTML.
 *
 * Pure parsing helpers are static and WordPress-free so they unit
 * test with fixtures.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Schema_Inspector {

	/**
	 * Extract JSON-LD blocks from HTML.
	 *
	 * @param string $html Rendered HTML.
	 * @return array[] Each: {json, decoded, types, has_rating, valid}.
	 */
	public static function extract_blocks( string $html ): array {
		$blocks = array();
		if ( '' === trim( $html ) ) {
			return $blocks;
		}

		if ( preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				$blocks[] = self::block_from_json( trim( $raw ) );
			}
		}

		return $blocks;
	}

	/** Build one block record from a JSON string. */
	public static function block_from_json( string $json ): array {
		$decoded = json_decode( $json, true );
		$valid   = is_array( $decoded );
		$types   = $valid ? self::types_of( $decoded ) : array();

		return array(
			'json'       => $json,
			'decoded'    => $valid ? $decoded : null,
			'types'      => $types,
			'has_rating' => $valid ? self::has_rating( $decoded ) : false,
			'valid'      => $valid,
		);
	}

	/** @type values of a decoded JSON-LD value, recursively. */
	public static function types_of( $value ): array {
		$types = array();
		if ( is_array( $value ) ) {
			if ( isset( $value['@type'] ) && is_string( $value['@type'] ) ) {
				$types[] = $value['@type'];
			} elseif ( isset( $value['@type'] ) && is_array( $value['@type'] ) ) {
				foreach ( $value['@type'] as $t ) {
					if ( is_string( $t ) ) {
						$types[] = $t;
					}
				}
			}
			foreach ( $value as $child ) {
				if ( is_array( $child ) ) {
					$types = array_merge( $types, self::types_of( $child ) );
				}
			}
		}
		return array_values( array_unique( $types ) );
	}

	/** Whether a decoded value carries rating markup. */
	public static function has_rating( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}
		$type = $value['@type'] ?? null;
		if (is_array( $type )) {
            $type_list = $type;
        } elseif (is_string( $type )) {
            $type_list = array( $type );
        } else {
            $type_list = array();
        }
		foreach ( $type_list as $t ) {
			if ( in_array( $t, array( 'AggregateRating', 'Review', 'Rating' ), true ) ) {
				return true;
			}
		}
		foreach ( $value as $child ) {
			if ( is_array( $child ) && self::has_rating( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether any block already carries one of $types (or rating markup when $types has rating). */
	public static function has_duplicate( array $blocks, string $type ): bool {
		foreach ( $blocks as $block ) {
			if ( in_array( $type, (array) ( $block['types'] ?? array() ), true ) ) {
				return true;
			}
			if ( 'AggregateRating' === $type && ! empty( $block['has_rating'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * JSON-LD blocks on one post, with sources.
	 *
	 * @param int $post_id Post id.
	 * @return array{post_id:int, blocks:array, sources:array}
	 */
	public static function for_post( int $post_id ): array {
		$sources = array();
		$blocks  = array();

		if ( function_exists( 'get_post_meta' ) ) {
			$head = get_post_meta( $post_id, EMCP_Tools_Schema_Head::META_KEY, true );
			if ( is_string( $head ) && '' !== $head ) {
				$blocks[]  = self::block_from_json( $head ) + array( 'source' => 'emcp-head' );
				$sources[] = 'emcp-head';
			}
		}

		$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
		$content = '';
		if ( $post && isset( $post->post_content ) ) {
			$content = (string) $post->post_content;
		}
		foreach ( self::extract_blocks( $content ) as $block ) {
			$blocks[]  = $block + array( 'source' => 'content' );
			$sources[] = 'content';
		}

		if ( function_exists( 'get_post_meta' ) ) {
			$raw_el = get_post_meta( $post_id, '_elementor_data', true );
			if (is_string( $raw_el ) && '' !== $raw_el) {
                $tree = json_decode( $raw_el, true );
            } elseif (is_array( $raw_el )) {
                $tree = $raw_el;
            } else {
                $tree = null;
            }
			if ( is_array( $tree ) ) {
				foreach ( self::extract_elementor_blocks( $tree ) as $block ) {
					$blocks[]  = $block + array( 'source' => 'elementor-widget' );
					$sources[] = 'elementor-widget';
				}
			}
		}

		return array(
			'post_id' => $post_id,
			'blocks'  => $blocks,
			'sources' => array_values( array_unique( $sources ) ),
		);
	}

	/** Extract JSON-LD blocks from Elementor HTML/text widgets (including managed schema widgets). */
	private static function extract_elementor_blocks( array $nodes ): array {
		$found = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
				foreach ( array( 'html', 'editor', 'text' ) as $k ) {
					if ( isset( $node['settings'][ $k ] ) && is_string( $node['settings'][ $k ] ) ) {
						foreach ( self::extract_blocks( $node['settings'][ $k ] ) as $block ) {
							$found[] = $block;
						}
					}
				}
			}
			if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$found = array_merge( $found, self::extract_elementor_blocks( $node['elements'] ) );
			}
		}
		return $found;
	}
}
