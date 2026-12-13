<?php
/**
 * Comic Easel Read Operations.
 *
 * Implements read operations for the comic CPT, multi-image strips (comic-html-below),
 * source tracking (source_tweet_id, source_url), navigation, chapters, characters,
 * and locations.
 *
 * @package EMCP_Tools
 * @since   3.15.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class EMCP_Tools_Comic_Read_Operations
 */
class EMCP_Tools_Comic_Read_Operations {

	private const STR_CUSTOM_POST_TYPE_SLUG_NAME = 'custom_post_type_slug_name';
    private const STR_WP_GET_ATTACHMENT_IMAGE_SRC = 'wp_get_attachment_image_src';
    private const STR_POSTS_PER_PAGE = 'posts_per_page';
    private const STR_ATTACHMENT_ID = 'attachment_id';
    private const STR_CHARACTERS = 'characters';
    private const STR_TOTAL_PAGES = 'total_pages';
    private const STR_SOURCE_TWEET_ID = 'source_tweet_id';
    private const STR_SOURCE_URL = 'source_url';
    private const STR_POST_STATUS = 'post_status';
    private const STR_HIDE_EMPTY = 'hide_empty';
    private const STR_DESCRIPTION = 'description';
    private const STR_PROPERTIES = 'properties';
    /**
	 * Resolves the active comic post type slug.
	 *
	 * @return string
	 */
	public static function get_comic_slug(): string {
		if ( function_exists( 'ceo_pluginfo' ) ) {
			$slug = ceo_pluginfo( self::STR_CUSTOM_POST_TYPE_SLUG_NAME );
			if ( ! empty( $slug ) && is_string( $slug ) ) {
				return $slug;
			}
		}
		$cfg = get_option( 'comiceasel-config' );
		if ( is_array( $cfg ) && ! empty( $cfg[self::STR_CUSTOM_POST_TYPE_SLUG_NAME] ) && is_string( $cfg[self::STR_CUSTOM_POST_TYPE_SLUG_NAME] ) ) {
			return $cfg[self::STR_CUSTOM_POST_TYPE_SLUG_NAME];
		}
		return 'comic';
	}

	/**
	 * Resolves the featured image for a comic post.
	 *
	 * Returns the full-resolution image URL, attachment ID, dimensions, and alt text.
	 * If no post thumbnail is explicitly set, falls back to the comic's first image attachment.
	 *
	 * @param int $post_id Comic post ID.
	 * @return array { id: int, url: string, width: ?int, height: ?int, alt: string }
	 */
	public static function resolve_featured_image( int $post_id ): array {
		$featured_id  = (int) get_post_thumbnail_id( $post_id );
		$featured_url = '';
		$featured_w   = null;
		$featured_h   = null;
		$featured_alt = '';

		if ( $featured_id > 0 && function_exists( self::STR_WP_GET_ATTACHMENT_IMAGE_SRC ) ) {
			$src = wp_get_attachment_image_src( $featured_id, 'full' );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				$featured_url = $src[0];
				$featured_w   = (int) $src[1];
				$featured_h   = (int) $src[2];
			}
			$featured_alt = (string) get_post_meta( $featured_id, '_wp_attachment_image_alt', true );
		}

		// Fallback: If no post thumbnail is set, search for the first attached image
		if ( empty( $featured_url ) && function_exists( 'get_posts' ) ) {
			$attachments = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_parent'    => $post_id,
					'post_mime_type' => 'image',
					self::STR_POSTS_PER_PAGE => 1,
					'order'          => 'ASC',
					'orderby'        => 'menu_order ID',
				)
			);
			if ( ! empty( $attachments ) ) {
				$att         = reset( $attachments );
				$featured_id = (int) ( $att->ID ?? 0 );
				if ( $featured_id > 0 && function_exists( self::STR_WP_GET_ATTACHMENT_IMAGE_SRC ) ) {
					$src = wp_get_attachment_image_src( $featured_id, 'full' );
					if ( is_array( $src ) && ! empty( $src[0] ) ) {
						$featured_url = $src[0];
						$featured_w   = (int) $src[1];
						$featured_h   = (int) $src[2];
					}
					$featured_alt = (string) get_post_meta( $featured_id, '_wp_attachment_image_alt', true );
				}
			}
		}

		return array(
			'id'     => $featured_id,
			'url'    => $featured_url,
			'width'  => $featured_w,
			'height' => $featured_h,
			'alt'    => $featured_alt,
		);
	}

	/**
	 * Get full details of a single comic post.
	 *
	 * @param array $args Arguments: { id?: int, slug?: string }
	 * @return array|\WP_Error
	 */
	public static function get_comic( array $args ) {
		$post = self::resolve_comic_post( $args );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$post_id = $post->ID;

		// Featured media (Page 1) with fallback to attachments
		$featured_media = self::resolve_featured_image( $post_id );
		$featured_id    = $featured_media['id'];
		$featured_url   = $featured_media['url'];
		$featured_w     = $featured_media['width'];
		$featured_h     = $featured_media['height'];
		$featured_alt   = $featured_media['alt'];

		// Multi-image field (Pages 2..N)
		$html_below = (string) get_post_meta( $post_id, 'comic-html-below', true );
		if ( '' === $html_below ) {
			$html_below = (string) get_post_meta( $post_id, 'ceo_html_below_comic', true );
		}
		$additional_images = EMCP_Tools_Comic_Html_Helper::parse_html_below( $html_below );

		// Assemble all_images in reading sequence
		$all_images = array();
		if ( ! empty( $featured_url ) ) {
			$all_images[] = array(
				'page'          => 1,
				'src'           => $featured_url,
				self::STR_ATTACHMENT_ID => $featured_id,
				'width'         => $featured_w,
				'height'        => $featured_h,
				'alt'           => $featured_alt,
				'is_featured'   => true,
			);
		}
		$page_num = count( $all_images ) + 1;
		foreach ( $additional_images as $img ) {
			$all_images[] = array(
				'page'          => $page_num++,
				'src'           => $img['src'],
				self::STR_ATTACHMENT_ID => $img[self::STR_ATTACHMENT_ID],
				'width'         => $img['width'],
				'height'        => $img['height'],
				'alt'           => $img['alt'],
				'is_featured'   => false,
			);
		}

		// Taxonomies
		$chapters   = self::get_term_summaries( $post_id, 'chapters' );
		$characters = self::get_term_summaries( $post_id, self::STR_CHARACTERS );
		$locations  = self::get_term_summaries( $post_id, 'locations' );
		$tags       = self::get_term_summaries( $post_id, 'post_tag' );

		// Navigation
		$nav = self::calculate_navigation( $post );

		// Author details
		$author_id   = (int) $post->post_author;
		$author_name = '';
		if ( function_exists( 'get_the_author_meta' ) ) {
			$author_name = (string) get_the_author_meta( 'display_name', $author_id );
		}

		return array(
			'id'                => $post_id,
			'slug'              => $post->post_name,
			'title'             => get_the_title( $post_id ),
			'url'               => get_permalink( $post_id ),
			'status'            => $post->post_status,
			'date'              => $post->post_date,
			'date_gmt'          => $post->post_date_gmt,
			'modified'          => $post->post_modified,
			'author'            => array(
				'id'   => $author_id,
				'name' => $author_name,
			),
			'content'           => $post->post_content,
			'excerpt'           => $post->post_excerpt,
			'featured_media'     => array(
				'id'     => $featured_id,
				'url'    => $featured_url,
				'width'  => $featured_w,
				'height' => $featured_h,
				'alt'    => $featured_alt,
			),
			'featured_image'     => array(
				'id'     => $featured_id,
				'url'    => $featured_url,
				'width'  => $featured_w,
				'height' => $featured_h,
				'alt'    => $featured_alt,
			),
			'featured_image_url' => $featured_url,
			'comic_html_below'  => $html_below,
			'additional_images' => $additional_images,
			'all_images'        => $all_images,
			self::STR_TOTAL_PAGES       => count( $all_images ),
			'source'            => array(
				self::STR_SOURCE_TWEET_ID => (string) get_post_meta( $post_id, self::STR_SOURCE_TWEET_ID, true ),
				self::STR_SOURCE_URL      => (string) get_post_meta( $post_id, self::STR_SOURCE_URL, true ),
			),
			'comic_meta'        => array(
				'hovertext'       => (string) get_post_meta( $post_id, 'comic-hovertext', true ),
				'transcript'      => (string) get_post_meta( $post_id, 'transcript', true ),
				'content_warning' => (string) get_post_meta( $post_id, 'comic-content-warning', true ),
				'html_above'      => (string) get_post_meta( $post_id, 'comic-html-above', true ),
			),
			'taxonomies'        => array(
				'chapters'   => $chapters,
				self::STR_CHARACTERS => $characters,
				'locations'  => $locations,
				'tags'       => $tags,
			),
			'navigation'        => $nav,
		);
	}

	/**
	 * List comics matching filters.
	 *
	 * @param array $args Filter arguments.
	 * @return array
	 */
	public static function list_comics( array $args ): array {
		$slug      = self::get_comic_slug();
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page  = min( 100, max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$status    = sanitize_key( (string) ( $args['status'] ?? 'publish' ) );
		$order     = strtoupper( (string) ( $args['order'] ?? 'ASC' ) ) === 'DESC' ? 'DESC' : 'ASC';
		$orderby   = sanitize_key( (string) ( $args['orderby'] ?? 'date' ) );
		$search    = sanitize_text_field( (string) ( $args['search'] ?? '' ) );

		$query_args = array(
			'post_type'      => $slug,
			self::STR_POST_STATUS    => ( 'any' === $status ) ? 'any' : $status,
			self::STR_POSTS_PER_PAGE => $per_page,
			'paged'          => $page,
			'order'          => $order,
			'orderby'        => $orderby,
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		// Taxonomy filters
		$tax_query = array();
		if ( ! empty( $args['chapter'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'chapters',
				'field'    => is_numeric( $args['chapter'] ) ? 'term_id' : 'slug',
				'terms'    => $args['chapter'],
			);
		}
		if ( ! empty( $args['character'] ) ) {
			$tax_query[] = array(
				'taxonomy' => self::STR_CHARACTERS,
				'field'    => is_numeric( $args['character'] ) ? 'term_id' : 'slug',
				'terms'    => $args['character'],
			);
		}
		if ( ! empty( $args['location'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'locations',
				'field'    => is_numeric( $args['location'] ) ? 'term_id' : 'slug',
				'terms'    => $args['location'],
			);
		}
		if ( ! empty( $args['tag'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'post_tag',
				'field'    => is_numeric( $args['tag'] ) ? 'term_id' : 'slug',
				'terms'    => $args['tag'],
			);
		}
		if ( ! empty( $tax_query ) ) {
			if ( count( $tax_query ) > 1 ) {
				$tax_query['relation'] = 'AND';
			}
			$query_args['tax_query'] = $tax_query;
		}

		$query  = new \WP_Query( $query_args );
		$comics = array();

		foreach ( $query->posts as $p ) {
			$p_id         = $p->ID;
			$featured     = self::resolve_featured_image( $p_id );
			$featured_url = $featured['url'];

			$thumb_id  = $featured['id'];
			$thumb_url = '';
			if ( $thumb_id > 0 && function_exists( self::STR_WP_GET_ATTACHMENT_IMAGE_SRC ) ) {
				$src = wp_get_attachment_image_src( $thumb_id, 'medium' );
				if ( is_array( $src ) && ! empty( $src[0] ) ) {
					$thumb_url = $src[0];
				}
			}
			if ( empty( $thumb_url ) ) {
				$thumb_url = $featured_url;
			}

			$html_below = (string) get_post_meta( $p_id, 'comic-html-below', true );
			$add_count  = count( EMCP_Tools_Comic_Html_Helper::parse_html_below( $html_below ) );
			$total_pgs  = ( ! empty( $featured_url ) ? 1 : 0 ) + $add_count;

			$comics[] = array(
				'id'                 => $p_id,
				'slug'               => $p->post_name,
				'title'              => get_the_title( $p_id ),
				'url'                => get_permalink( $p_id ),
				'date'               => $p->post_date,
				'status'             => $p->post_status,
				'thumbnail_url'      => $thumb_url,
				'featured_image'     => $featured,
				'featured_image_url' => $featured_url,
				self::STR_TOTAL_PAGES        => $total_pgs,
				self::STR_SOURCE_TWEET_ID    => (string) get_post_meta( $p_id, self::STR_SOURCE_TWEET_ID, true ),
				self::STR_SOURCE_URL         => (string) get_post_meta( $p_id, self::STR_SOURCE_URL, true ),
				'chapters'           => self::get_term_summaries( $p_id, 'chapters' ),
			);
		}

		return array(
			'comics'      => $comics,
			'total'       => (int) $query->found_posts,
			self::STR_TOTAL_PAGES => (int) $query->max_num_pages,
			'page'        => $page,
			'per_page'    => $per_page,
		);
	}

	/**
	 * Find a comic by source_tweet_id or source_url.
	 *
	 * Used by automation scripts and scrapers (e.g. n8n) for idempotency.
	 *
	 * @param array $args Arguments: { source_tweet_id?: string, source_url?: string }
	 * @return array|\WP_Error
	 */
	public static function find_by_source( array $args ) {
		$tweet_id   = isset( $args[self::STR_SOURCE_TWEET_ID] ) ? sanitize_text_field( (string) $args[self::STR_SOURCE_TWEET_ID] ) : '';
		$source_url = isset( $args[self::STR_SOURCE_URL] ) ? esc_url_raw( (string) $args[self::STR_SOURCE_URL] ) : '';

		if ( '' === $tweet_id && '' === $source_url ) {
			return new \WP_Error(
				'missing_source_param',
				__( 'Please provide either source_tweet_id or source_url to look up.', 'emcp-tools' )
			);
		}

		$meta_query = array( 'relation' => 'OR' );
		if ( '' !== $tweet_id ) {
			$meta_query[] = array(
				'key'     => self::STR_SOURCE_TWEET_ID,
				'value'   => $tweet_id,
				'compare' => '=',
			);
		}
		if ( '' !== $source_url ) {
			$meta_query[] = array(
				'key'     => self::STR_SOURCE_URL,
				'value'   => $source_url,
				'compare' => '=',
			);
		}

		$query = new \WP_Query(
			array(
				'post_type'      => self::get_comic_slug(),
				self::STR_POST_STATUS    => 'any',
				self::STR_POSTS_PER_PAGE => 1,
				'meta_query'     => $meta_query,
			)
		);

		if ( empty( $query->posts ) ) {
			return array(
				'found'   => false,
				'message' => __( 'No comic found matching source criteria.', 'emcp-tools' ),
			);
		}

		$post = reset( $query->posts );
		return array(
			'found' => true,
			'comic' => self::get_comic( array( 'id' => $post->ID ) ),
		);
	}

	/**
	 * Calculate full comic navigation links.
	 *
	 * @param \WP_Post $post Target comic post.
	 * @return array
	 */
	public static function calculate_navigation( \WP_Post $post ): array {
		global $wpdb;
		$slug = self::get_comic_slug();

		$current_date = $post->post_date;

		// First comic
		$first = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY post_date ASC LIMIT 1",
				$slug
			)
		);

		// Previous comic
		$prev = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_date < %s ORDER BY post_date DESC LIMIT 1",
				$slug,
				$current_date
			)
		);

		// Next comic
		$next = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_date > %s ORDER BY post_date ASC LIMIT 1",
				$slug,
				$current_date
			)
		);

		// Latest comic
		$latest = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY post_date DESC LIMIT 1",
				$slug
			)
		);

		// In-chapter navigation
		$chapter_terms = wp_get_object_terms( $post->ID, 'chapters', array( 'fields' => 'ids' ) );
		$in_chap_prev  = null;
		$in_chap_next  = null;

		if ( ! empty( $chapter_terms ) && ! is_wp_error( $chapter_terms ) ) {
			$chap_ids = implode( ',', array_map( 'absint', (array) $chapter_terms ) );

			$in_chap_prev = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_name FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
					 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					 WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_date < %s
					 AND tt.taxonomy = 'chapters' AND tt.term_id IN ($chap_ids)
					 ORDER BY p.post_date DESC LIMIT 1",
					$slug,
					$current_date
				)
			);

			$in_chap_next = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_name FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
					 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					 WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_date > %s
					 AND tt.taxonomy = 'chapters' AND tt.term_id IN ($chap_ids)
					 ORDER BY p.post_date ASC LIMIT 1",
					$slug,
					$current_date
				)
			);
		}

		return array(
			'first'            => $first ? self::format_nav_item( $first ) : null,
			'previous'         => $prev ? self::format_nav_item( $prev ) : null,
			'next'             => $next ? self::format_nav_item( $next ) : null,
			'latest'           => $latest ? self::format_nav_item( $latest ) : null,
			'in_chapter_prev'  => $in_chap_prev ? self::format_nav_item( $in_chap_prev ) : null,
			'in_chapter_next'  => $in_chap_next ? self::format_nav_item( $in_chap_next ) : null,
		);
	}

	/**
	 * List chapters taxonomy terms.
	 *
	 * @param array $args Arguments: { parent?: int }
	 * @return array
	 */
	public static function list_chapters( array $args = array() ): array {
		$get_args = array(
			'taxonomy'   => 'chapters',
			self::STR_HIDE_EMPTY => false,
		);
		if ( isset( $args['parent'] ) ) {
			$get_args['parent'] = absint( $args['parent'] );
		}

		$terms = get_terms( $get_args );
		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$list = array();
		foreach ( $terms as $term ) {
			$list[] = array(
				'id'          => $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'parent'      => $term->parent,
				'count'       => $term->count,
				self::STR_DESCRIPTION => $term->description,
				'url'         => get_term_link( $term ),
			);
		}
		return $list;
	}

	/**
	 * List characters taxonomy terms.
	 *
	 * @return array
	 */
	public static function list_characters(): array {
		$terms = get_terms( array( 'taxonomy' => self::STR_CHARACTERS, self::STR_HIDE_EMPTY => false ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$list = array();
		foreach ( $terms as $t ) {
			$list[] = array(
				'id'          => $t->term_id,
				'name'        => $t->name,
				'slug'        => $t->slug,
				'count'       => $t->count,
				self::STR_DESCRIPTION => $t->description,
				'url'         => get_term_link( $t ),
			);
		}
		return $list;
	}

	/**
	 * List locations taxonomy terms.
	 *
	 * @return array
	 */
	public static function list_locations(): array {
		$terms = get_terms( array( 'taxonomy' => 'locations', self::STR_HIDE_EMPTY => false ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$list = array();
		foreach ( $terms as $t ) {
			$list[] = array(
				'id'          => $t->term_id,
				'name'        => $t->name,
				'slug'        => $t->slug,
				'count'       => $t->count,
				self::STR_DESCRIPTION => $t->description,
				'url'         => get_term_link( $t ),
			);
		}
		return $list;
	}

	/**
	 * Read Comic Easel configuration options.
	 *
	 * @return array
	 */
	public static function get_settings(): array {
		$config = get_option( 'comiceasel-config', array() );
		return array(
			'comic_post_type_slug' => self::get_comic_slug(),
			'config'               => is_array( $config ) ? $config : array(),
		);
	}

	/**
	 * Single source of truth for the read dispatcher's per-operation argument schema.
	 *
	 * The integration class derives the tool `operation` enum, the discovery catalog,
	 * and (indirectly) the tool description from this map, so the documented contract
	 * can never drift from the fields these executors actually read.
	 *
	 * @return array{description:string,example:array,schema:array} keyed by operation name.
	 */
	public static function op_schema(): array {
		return array(
			'get-comic'       => array(
				self::STR_DESCRIPTION => __( 'Get full comic details: featured image (page 1), multi-image strip (pages 2..N), source metadata, taxonomies, author, and First/Previous/Next/Latest navigation.', 'emcp-tools' ),
				'example'     => array( 'id' => 123 ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'   => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Comic post ID.', 'emcp-tools' ) ),
						'slug' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Comic URL slug.', 'emcp-tools' ) ),
					),
				),
			),
			'list-comics'     => array(
				self::STR_DESCRIPTION => __( 'List comics with filtering by chapter, character, location, tag, status, and free-text search, in chronological story order.', 'emcp-tools' ),
				'example'     => array( 'status' => 'publish', 'per_page' => 20, 'order' => 'ASC' ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'page'      => array( 'type' => 'integer', 'default' => 1, self::STR_DESCRIPTION => __( 'Page number (1-based).', 'emcp-tools' ) ),
						'per_page'  => array( 'type' => 'integer', 'default' => 20, self::STR_DESCRIPTION => __( 'Results per page (1-100).', 'emcp-tools' ) ),
						'status'    => array( 'type' => 'string', 'default' => 'publish', self::STR_DESCRIPTION => __( 'Post status filter; "any" returns every status.', 'emcp-tools' ) ),
						'order'     => array( 'type' => 'string', 'enum' => array( 'ASC', 'DESC' ), 'default' => 'ASC', self::STR_DESCRIPTION => __( 'Chronological direction (ASC = story order).', 'emcp-tools' ) ),
						'orderby'   => array( 'type' => 'string', 'default' => 'date', self::STR_DESCRIPTION => __( 'Sort field (e.g. date, modified, title, ID).', 'emcp-tools' ) ),
						'search'    => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Free-text search on title/content.', 'emcp-tools' ) ),
						'chapter'   => array( 'type' => array( 'integer', 'string' ), self::STR_DESCRIPTION => __( 'Filter by chapter: term ID or slug.', 'emcp-tools' ) ),
						'character' => array( 'type' => array( 'integer', 'string' ), self::STR_DESCRIPTION => __( 'Filter by character: term ID or slug.', 'emcp-tools' ) ),
						'location'  => array( 'type' => array( 'integer', 'string' ), self::STR_DESCRIPTION => __( 'Filter by location: term ID or slug.', 'emcp-tools' ) ),
						'tag'       => array( 'type' => array( 'integer', 'string' ), self::STR_DESCRIPTION => __( 'Filter by tag: term ID or slug.', 'emcp-tools' ) ),
					),
				),
			),
			'find-by-source'  => array(
				self::STR_DESCRIPTION => __( 'Find an existing comic by source_tweet_id or source_url — the idempotency check scrapers / n8n run before create-comic. Supply at least one of the two.', 'emcp-tools' ),
				'example'     => array( self::STR_SOURCE_TWEET_ID => '1829012345678901234' ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_SOURCE_TWEET_ID => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Original X/Twitter status ID to match.', 'emcp-tools' ) ),
						self::STR_SOURCE_URL      => array( 'type' => 'string', 'format' => 'uri', self::STR_DESCRIPTION => __( 'Original X/Twitter status URL to match.', 'emcp-tools' ) ),
					),
				),
			),
			'get-navigation'  => array(
				self::STR_DESCRIPTION => __( 'Get First/Previous/Next/Latest and In-Chapter navigation links for a comic. Supply id or slug.', 'emcp-tools' ),
				'example'     => array( 'id' => 123 ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'   => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Comic post ID.', 'emcp-tools' ) ),
						'slug' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Comic URL slug.', 'emcp-tools' ) ),
					),
				),
			),
			'list-chapters'   => array(
				self::STR_DESCRIPTION => __( 'List all chapters / story arcs in hierarchy, with page counts and menu order.', 'emcp-tools' ),
				'example'     => array(),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'parent' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Only list children of this chapter term ID.', 'emcp-tools' ) ),
					),
				),
			),
			'list-characters' => array(
				self::STR_DESCRIPTION => __( 'List all comic characters with post counts.', 'emcp-tools' ),
				'example'     => array(),
				'schema'      => array( 'type' => 'object', self::STR_PROPERTIES => array() ),
			),
			'list-locations'  => array(
				self::STR_DESCRIPTION => __( 'List all comic locations.', 'emcp-tools' ),
				'example'     => array(),
				'schema'      => array( 'type' => 'object', self::STR_PROPERTIES => array() ),
			),
			'get-settings'    => array(
				self::STR_DESCRIPTION => __( 'Get Comic Easel plugin configuration and the active comic post-type slug.', 'emcp-tools' ),
				'example'     => array(),
				'schema'      => array( 'type' => 'object', self::STR_PROPERTIES => array() ),
			),
		);
	}

	// ── Private helpers ──────────────────────────────────────────────────

	/**
	 * Resolves a comic post from id or slug.
	 *
	 * @param array $args { id?: int, slug?: string }
	 * @return \WP_Post|\WP_Error
	 */
	private static function resolve_comic_post( array $args ) {
		$slug = self::get_comic_slug();

		if ( ! empty( $args['id'] ) ) {
			$post = get_post( absint( $args['id'] ) );
			if ( $post instanceof \WP_Post && $post->post_type === $slug ) {
				return $post;
			}
		}

		if ( ! empty( $args['slug'] ) ) {
			$post_name = sanitize_title( (string) $args['slug'] );
			$posts     = get_posts(
				array(
					'name'        => $post_name,
					'post_type'   => $slug,
					self::STR_POST_STATUS => 'any',
					'numberposts' => 1,
				)
			);
			if ( ! empty( $posts ) && $posts[0] instanceof \WP_Post ) {
				return $posts[0];
			}
		}

		return new \WP_Error( 'comic_not_found', __( 'Comic post not found.', 'emcp-tools' ) );
	}

	/**
	 * Get term summaries for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return array
	 */
	private static function get_term_summaries( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $t ) {
			$out[] = array(
				'id'     => $t->term_id,
				'name'   => $t->name,
				'slug'   => $t->slug,
				'parent' => $t->parent,
			);
		}
		return $out;
	}

	/**
	 * Format navigation post object into a link item.
	 *
	 * @param object $item DB row object.
	 * @return array
	 */
	private static function format_nav_item( $item ): array {
		return array(
			'id'    => (int) $item->ID,
			'title' => (string) $item->post_title,
			'slug'  => (string) $item->post_name,
			'url'   => get_permalink( (int) $item->ID ),
		);
	}
}
