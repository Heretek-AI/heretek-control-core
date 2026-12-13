<?php
/**
 * Comic Easel Write Operations.
 *
 * Implements creation, updating, and deletion of comic posts, multi-image strips
 * (`comic-html-below`), source tracking (`source_tweet_id`, `source_url`),
 * chapters, and characters.
 *
 * @package EMCP_Tools
 * @since   3.15.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class EMCP_Tools_Comic_Write_Operations
 */
class EMCP_Tools_Comic_Write_Operations {

	private const STR_POST_TITLE = 'post_title';
    private const STR_Y_M_D_H_I_S = 'Y-m-d H:i:s';
    private const STR_POST_AUTHOR = 'post_author';
    private const STR_FEATURED_MEDIA_ID = 'featured_media_id';
    private const STR_FEATURED_MEDIA_URL = 'featured_media_url';
    private const STR_ADDITIONAL_IMAGES = 'additional_images';
    private const STR_HTTPS_I = '#^https?://#i';
    private const STR_S_PAGE_D = '%s - Page %d';
    private const STR_ADDITIONAL_IMAGE = 'additional_image: ';
    private const STR_COMIC_HTML_BELOW = 'comic_html_below';
    private const STR_COMIC_HTML_BELOW_2 = 'comic-html-below';
    private const STR_CEO_HTML_BELOW_COMIC = 'ceo_html_below_comic';
    private const STR_SOURCE_TWEET_ID = 'source_tweet_id';
    private const STR_SOURCE_URL = 'source_url';
    private const STR_COMIC_HTML_ABOVE = 'comic_html_above';
    private const STR_TRANSCRIPT = 'transcript';
    private const STR_CONTENT_WARNING = 'content_warning';
    private const STR_CHARACTERS = 'characters';
    private const STR_INVALID_ID = 'invalid_id';
    private const STR_A_VALID_COMIC_ID_IS_REQUIRED = 'A valid comic ID is required.';
    private const STR_COMIC_NOT_FOUND = 'comic_not_found';
    private const STR_COMIC_POST_NOT_FOUND = 'Comic post not found.';
    private const STR_APPEND_IMAGES = 'append_images';
    private const STR_DESCRIPTION = 'description';
    private const STR_MENU_ORDER = 'menu_order';
    private const STR_PROPERTIES = 'properties';
    private const STR_COMIC_POST_ID_REQUIRED = 'Comic post ID (required).';
    private const STR_EMCP_TOOLS_URL_GUARD = 'EMCP_Tools_Url_Guard';
    /**
	 * Create a comic post.
	 *
	 * @param array $args Creation parameters.
	 * @return array|\WP_Error
	 */
	public static function create_comic( array $args ) {
		$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		if ( '' === $title ) {
			return new \WP_Error( 'missing_title', __( 'Comic title is required.', 'emcp-tools' ) );
		}

		$slug = EMCP_Tools_Comic_Read_Operations::get_comic_slug();

		$post_data = array(
			'post_type'    => $slug,
			self::STR_POST_TITLE   => $title,
			'post_content' => isset( $args['content'] ) ? wp_kses_post( (string) $args['content'] ) : '',
			'post_status'  => sanitize_key( (string) ( $args['status'] ?? 'publish' ) ),
		);

		if ( ! empty( $args['date'] ) ) {
			$ts = is_numeric( $args['date'] ) ? (int) $args['date'] : strtotime( (string) $args['date'] );
			if ( $ts ) {
				$post_data['post_date']     = function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( gmdate( self::STR_Y_M_D_H_I_S, $ts ) ) : gmdate( self::STR_Y_M_D_H_I_S, $ts );
				$post_data['post_date_gmt'] = gmdate( self::STR_Y_M_D_H_I_S, $ts );
				$post_data['edit_date']     = true;
			} else {
				$post_data['post_date'] = sanitize_text_field( (string) $args['date'] );
				$post_data['edit_date'] = true;
			}
		}

		if ( ! empty( $args['author_id'] ) ) {
			$post_data[self::STR_POST_AUTHOR] = absint( $args['author_id'] );
		} elseif ( ! empty( $args['author'] ) ) {
			if ( is_numeric( $args['author'] ) ) {
				$post_data[self::STR_POST_AUTHOR] = absint( $args['author'] );
			} elseif ( is_string( $args['author'] ) && function_exists( 'get_user_by' ) ) {
				$user = get_user_by( 'login', $args['author'] );
				if ( ! $user ) {
					$user = get_user_by( 'slug', $args['author'] );
				}
				if ( $user instanceof \WP_User ) {
					$post_data[self::STR_POST_AUTHOR] = $user->ID;
				}
			}
		}

		$post_id = wp_insert_post( $post_data, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$warnings = array();

		// Handle featured media (Page 1)
		$featured_id = 0;
		if ( ! empty( $args[self::STR_FEATURED_MEDIA_ID] ) ) {
			$featured_id = absint( $args[self::STR_FEATURED_MEDIA_ID] );
		} elseif ( ! empty( $args[self::STR_FEATURED_MEDIA_URL] ) ) {
			$sideload = self::sideload_image_url( (string) $args[self::STR_FEATURED_MEDIA_URL], $post_id, $title . ' - Page 1' );
			if ( is_wp_error( $sideload ) ) {
				$warnings[] = 'featured_media: ' . $sideload->get_error_message();
			} else {
				$featured_id = (int) $sideload;
			}
		}
		if ( $featured_id > 0 ) {
			set_post_thumbnail( $post_id, $featured_id );
		}

		// Handle multi-image strip (comic-html-below)
		$additional_images = (array) ( $args[self::STR_ADDITIONAL_IMAGES] ?? array() );
		$resolved_images   = array();
		$page_counter      = 2;

		foreach ( $additional_images as $img_desc ) {
			if ( is_string( $img_desc ) && preg_match( self::STR_HTTPS_I, $img_desc ) ) {
				// Sideload remote image to media library
				$page_title = sprintf( self::STR_S_PAGE_D, $title, $page_counter++ );
				$att_id     = self::sideload_image_url( $img_desc, $post_id, $page_title );
				if ( is_wp_error( $att_id ) ) {
					$warnings[] = self::STR_ADDITIONAL_IMAGE . $att_id->get_error_message();
					$resolved_images[] = $img_desc; // keep as URL
				} else {
					$resolved_images[] = (int) $att_id;
				}
			} elseif ( is_array( $img_desc ) && ! empty( $img_desc['url'] ) && empty( $img_desc['id'] ) && preg_match( self::STR_HTTPS_I, (string) $img_desc['url'] ) ) {
				$page_title = ! empty( $img_desc['alt'] ) ? (string) $img_desc['alt'] : sprintf( self::STR_S_PAGE_D, $title, $page_counter++ );
				$att_id     = self::sideload_image_url( (string) $img_desc['url'], $post_id, $page_title );
				if ( is_wp_error( $att_id ) ) {
					$warnings[] = self::STR_ADDITIONAL_IMAGE . $att_id->get_error_message();
					$resolved_images[] = $img_desc;
				} else {
					$img_desc['id']    = (int) $att_id;
					$resolved_images[] = $img_desc;
				}
			} else {
				$resolved_images[] = $img_desc;
			}
		}

		$html_below = '';
		if ( ! empty( $resolved_images ) ) {
			$html_below = EMCP_Tools_Comic_Html_Helper::build_html_below( $resolved_images );
		}
		if ( isset( $args[self::STR_COMIC_HTML_BELOW] ) ) {
			$raw_below = EMCP_Tools_Comic_Html_Helper::sanitize_html_below( (string) $args[self::STR_COMIC_HTML_BELOW] );
			$html_below = ! empty( $html_below ) ? $html_below . "\n" . $raw_below : $raw_below;
		}

		if ( '' !== $html_below ) {
			// Write both keys for full Comic Easel and automation tool compatibility
			update_post_meta( $post_id, self::STR_COMIC_HTML_BELOW_2, $html_below );
			update_post_meta( $post_id, self::STR_CEO_HTML_BELOW_COMIC, $html_below );
		}

		// Source metadata
		if ( isset( $args[self::STR_SOURCE_TWEET_ID] ) ) {
			update_post_meta( $post_id, self::STR_SOURCE_TWEET_ID, sanitize_text_field( (string) $args[self::STR_SOURCE_TWEET_ID] ) );
		}
		if ( isset( $args[self::STR_SOURCE_URL] ) ) {
			update_post_meta( $post_id, self::STR_SOURCE_URL, esc_url_raw( (string) $args[self::STR_SOURCE_URL] ) );
		}

		// Comic presentation metadata
		if ( isset( $args[self::STR_COMIC_HTML_ABOVE] ) ) {
			update_post_meta( $post_id, 'comic-html-above', EMCP_Tools_Comic_Html_Helper::sanitize_html_below( (string) $args[self::STR_COMIC_HTML_ABOVE] ) );
		}
		if ( isset( $args['hovertext'] ) ) {
			update_post_meta( $post_id, 'comic-hovertext', sanitize_text_field( (string) $args['hovertext'] ) );
		}
		if ( isset( $args[self::STR_TRANSCRIPT] ) ) {
			update_post_meta( $post_id, self::STR_TRANSCRIPT, wp_kses_post( (string) $args[self::STR_TRANSCRIPT] ) );
		}
		if ( isset( $args[self::STR_CONTENT_WARNING] ) ) {
			update_post_meta( $post_id, 'comic-content-warning', sanitize_text_field( (string) $args[self::STR_CONTENT_WARNING] ) );
		}

		// Assign taxonomies
		self::assign_terms( $post_id, 'chapters', $args['chapters'] ?? array() );
		self::assign_terms( $post_id, self::STR_CHARACTERS, $args[self::STR_CHARACTERS] ?? array() );
		self::assign_terms( $post_id, 'locations', $args['locations'] ?? array() );
		self::assign_terms( $post_id, 'post_tag', $args['tags'] ?? array() );

		$result = EMCP_Tools_Comic_Read_Operations::get_comic( array( 'id' => $post_id ) );
		if ( is_array( $result ) && ! empty( $warnings ) ) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}

	/**
	 * Update an existing comic post.
	 *
	 * @param array $args Update parameters.
	 * @return array|\WP_Error
	 */
	public static function update_comic( array $args ) {
		$post_id = absint( $args['id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_INVALID_ID, __( self::STR_A_VALID_COMIC_ID_IS_REQUIRED, 'emcp-tools' ) );
		}

		$slug = EMCP_Tools_Comic_Read_Operations::get_comic_slug();
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || $post->post_type !== $slug ) {
			return new \WP_Error( self::STR_COMIC_NOT_FOUND, __( self::STR_COMIC_POST_NOT_FOUND, 'emcp-tools' ) );
		}

		$post_data = array( 'ID' => $post_id );
		if ( isset( $args['title'] ) ) {
			$post_data[self::STR_POST_TITLE] = sanitize_text_field( (string) $args['title'] );
		}
		if ( isset( $args['content'] ) ) {
			$post_data['post_content'] = wp_kses_post( (string) $args['content'] );
		}
		if ( isset( $args['status'] ) ) {
			$post_data['post_status'] = sanitize_key( (string) $args['status'] );
		}
		if ( isset( $args['date'] ) ) {
			$ts = is_numeric( $args['date'] ) ? (int) $args['date'] : strtotime( (string) $args['date'] );
			if ( $ts ) {
				$post_data['post_date']     = function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( gmdate( self::STR_Y_M_D_H_I_S, $ts ) ) : gmdate( self::STR_Y_M_D_H_I_S, $ts );
				$post_data['post_date_gmt'] = gmdate( self::STR_Y_M_D_H_I_S, $ts );
				$post_data['edit_date']     = true;
			} else {
				$post_data['post_date'] = sanitize_text_field( (string) $args['date'] );
				$post_data['edit_date'] = true;
			}
		}

		if ( ! empty( $args['author_id'] ) ) {
			$post_data[self::STR_POST_AUTHOR] = absint( $args['author_id'] );
		} elseif ( ! empty( $args['author'] ) ) {
			if ( is_numeric( $args['author'] ) ) {
				$post_data[self::STR_POST_AUTHOR] = absint( $args['author'] );
			} elseif ( is_string( $args['author'] ) && function_exists( 'get_user_by' ) ) {
				$user = get_user_by( 'login', $args['author'] );
				if ( ! $user ) {
					$user = get_user_by( 'slug', $args['author'] );
				}
				if ( $user instanceof \WP_User ) {
					$post_data[self::STR_POST_AUTHOR] = $user->ID;
				}
			}
		}

		if ( count( $post_data ) > 1 ) {
			wp_update_post( $post_data );
		}

		$warnings = array();

		// Update featured media
		if ( ! empty( $args[self::STR_FEATURED_MEDIA_ID] ) ) {
			set_post_thumbnail( $post_id, absint( $args[self::STR_FEATURED_MEDIA_ID] ) );
		} elseif ( ! empty( $args[self::STR_FEATURED_MEDIA_URL] ) ) {
			$sideload = self::sideload_image_url( (string) $args[self::STR_FEATURED_MEDIA_URL], $post_id, get_the_title( $post_id ) );
			if ( is_wp_error( $sideload ) ) {
				$warnings[] = 'featured_media: ' . $sideload->get_error_message();
			} else {
				set_post_thumbnail( $post_id, (int) $sideload );
			}
		}

		// Update multi-image strip
		$append_images = ! empty( $args[self::STR_APPEND_IMAGES] );
		if ( isset( $args[self::STR_ADDITIONAL_IMAGES] ) && is_array( $args[self::STR_ADDITIONAL_IMAGES] ) ) {
			$resolved_images = array();
			$page_counter    = 2;
			foreach ( $args[self::STR_ADDITIONAL_IMAGES] as $img_desc ) {
				if ( is_string( $img_desc ) && preg_match( self::STR_HTTPS_I, $img_desc ) ) {
					$page_title = sprintf( self::STR_S_PAGE_D, get_the_title( $post_id ), $page_counter++ );
					$att_id     = self::sideload_image_url( $img_desc, $post_id, $page_title );
					if ( is_wp_error( $att_id ) ) {
						$warnings[] = self::STR_ADDITIONAL_IMAGE . $att_id->get_error_message();
						$resolved_images[] = $img_desc;
					} else {
						$resolved_images[] = (int) $att_id;
					}
				} else {
					$resolved_images[] = $img_desc;
				}
			}

			if ( $append_images ) {
				$existing_html = (string) get_post_meta( $post_id, self::STR_COMIC_HTML_BELOW_2, true );
				$new_html      = EMCP_Tools_Comic_Html_Helper::append_to_html_below( $existing_html, $resolved_images );
			} else {
				$new_html = EMCP_Tools_Comic_Html_Helper::build_html_below( $resolved_images );
			}

			update_post_meta( $post_id, self::STR_COMIC_HTML_BELOW_2, $new_html );
			update_post_meta( $post_id, self::STR_CEO_HTML_BELOW_COMIC, $new_html );
		} elseif ( isset( $args[self::STR_COMIC_HTML_BELOW] ) ) {
			$clean_html = EMCP_Tools_Comic_Html_Helper::sanitize_html_below( (string) $args[self::STR_COMIC_HTML_BELOW] );
			update_post_meta( $post_id, self::STR_COMIC_HTML_BELOW_2, $clean_html );
			update_post_meta( $post_id, self::STR_CEO_HTML_BELOW_COMIC, $clean_html );
		}

		// Source metadata
		if ( isset( $args[self::STR_SOURCE_TWEET_ID] ) ) {
			update_post_meta( $post_id, self::STR_SOURCE_TWEET_ID, sanitize_text_field( (string) $args[self::STR_SOURCE_TWEET_ID] ) );
		}
		if ( isset( $args[self::STR_SOURCE_URL] ) ) {
			update_post_meta( $post_id, self::STR_SOURCE_URL, esc_url_raw( (string) $args[self::STR_SOURCE_URL] ) );
		}

		// Presentation metadata
		if ( isset( $args[self::STR_COMIC_HTML_ABOVE] ) ) {
			update_post_meta( $post_id, 'comic-html-above', EMCP_Tools_Comic_Html_Helper::sanitize_html_below( (string) $args[self::STR_COMIC_HTML_ABOVE] ) );
		}
		if ( isset( $args['hovertext'] ) ) {
			update_post_meta( $post_id, 'comic-hovertext', sanitize_text_field( (string) $args['hovertext'] ) );
		}
		if ( isset( $args[self::STR_TRANSCRIPT] ) ) {
			update_post_meta( $post_id, self::STR_TRANSCRIPT, wp_kses_post( (string) $args[self::STR_TRANSCRIPT] ) );
		}
		if ( isset( $args[self::STR_CONTENT_WARNING] ) ) {
			update_post_meta( $post_id, 'comic-content-warning', sanitize_text_field( (string) $args[self::STR_CONTENT_WARNING] ) );
		}

		// Taxonomies
		if ( isset( $args['chapters'] ) ) {
			self::assign_terms( $post_id, 'chapters', $args['chapters'] );
		}
		if ( isset( $args[self::STR_CHARACTERS] ) ) {
			self::assign_terms( $post_id, self::STR_CHARACTERS, $args[self::STR_CHARACTERS] );
		}
		if ( isset( $args['locations'] ) ) {
			self::assign_terms( $post_id, 'locations', $args['locations'] );
		}
		if ( isset( $args['tags'] ) ) {
			self::assign_terms( $post_id, 'post_tag', $args['tags'] );
		}

		$result = EMCP_Tools_Comic_Read_Operations::get_comic( array( 'id' => $post_id ) );
		if ( is_array( $result ) && ! empty( $warnings ) ) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}

	/**
	 * Delete a comic post.
	 *
	 * @param array $args Arguments: { id: int, force?: bool, confirm: bool }
	 * @return array|\WP_Error
	 */
	public static function delete_comic( array $args ) {
		$post_id = absint( $args['id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_INVALID_ID, __( self::STR_A_VALID_COMIC_ID_IS_REQUIRED, 'emcp-tools' ) );
		}

		if ( empty( $args['confirm'] ) ) {
			return new \WP_Error( 'confirm_required', __( 'Deleting a comic requires confirm: true.', 'emcp-tools' ) );
		}

		$slug = EMCP_Tools_Comic_Read_Operations::get_comic_slug();
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || $post->post_type !== $slug ) {
			return new \WP_Error( self::STR_COMIC_NOT_FOUND, __( self::STR_COMIC_POST_NOT_FOUND, 'emcp-tools' ) );
		}

		$force   = ! empty( $args['force'] );
		$deleted = $force ? wp_delete_post( $post_id, true ) : wp_trash_post( $post_id );

		if ( ! $deleted ) {
			return new \WP_Error( 'delete_failed', __( 'Could not delete comic post.', 'emcp-tools' ) );
		}

		return array(
			'id'      => $post_id,
			'deleted' => true,
			'trashed' => ! $force,
			'message' => $force ? __( 'Comic permanently deleted.', 'emcp-tools' ) : __( 'Comic moved to trash.', 'emcp-tools' ),
		);
	}

	/**
	 * Create a chapter term.
	 *
	 * @param array $args Arguments: { name: string, slug?: string, parent?: int, description?: string, menu_order?: int }
	 * @return array|\WP_Error
	 */
	public static function create_chapter( array $args ) {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_name', __( 'Chapter name is required.', 'emcp-tools' ) );
		}

		$term_args = array();
		if ( ! empty( $args['slug'] ) ) {
			$term_args['slug'] = sanitize_title( (string) $args['slug'] );
		}
		if ( ! empty( $args['parent'] ) ) {
			$term_args['parent'] = absint( $args['parent'] );
		}
		if ( isset( $args[self::STR_DESCRIPTION] ) ) {
			$term_args[self::STR_DESCRIPTION] = sanitize_textarea_field( (string) $args[self::STR_DESCRIPTION] );
		}

		$term = wp_insert_term( $name, 'chapters', $term_args );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		$term_id = (int) $term['term_id'];

		if ( isset( $args[self::STR_MENU_ORDER] ) ) {
			global $wpdb;
			$menu_order = intval( $args[self::STR_MENU_ORDER] );
			$wpdb->update( $wpdb->terms, array( self::STR_MENU_ORDER => $menu_order ), array( 'term_id' => $term_id ) );
			update_term_meta( $term_id, self::STR_MENU_ORDER, $menu_order );
		}

		$created = get_term( $term_id, 'chapters' );
		return array(
			'id'          => $term_id,
			'name'        => $created->name,
			'slug'        => $created->slug,
			'parent'      => $created->parent,
			self::STR_DESCRIPTION => $created->description,
			'url'         => get_term_link( $created ),
		);
	}

	/**
	 * Update a chapter term.
	 *
	 * @param array $args Arguments: { id: int, name?: string, slug?: string, parent?: int, description?: string, menu_order?: int }
	 * @return array|\WP_Error
	 */
	public static function update_chapter( array $args ) {
		$term_id = absint( $args['id'] ?? 0 );
		if ( $term_id <= 0 ) {
			return new \WP_Error( self::STR_INVALID_ID, __( 'A valid chapter ID is required.', 'emcp-tools' ) );
		}

		$term_args = array();
		if ( isset( $args['name'] ) ) {
			$term_args['name'] = sanitize_text_field( (string) $args['name'] );
		}
		if ( isset( $args['slug'] ) ) {
			$term_args['slug'] = sanitize_title( (string) $args['slug'] );
		}
		if ( isset( $args['parent'] ) ) {
			$term_args['parent'] = absint( $args['parent'] );
		}
		if ( isset( $args[self::STR_DESCRIPTION] ) ) {
			$term_args[self::STR_DESCRIPTION] = sanitize_textarea_field( (string) $args[self::STR_DESCRIPTION] );
		}

		$updated = wp_update_term( $term_id, 'chapters', $term_args );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		if ( isset( $args[self::STR_MENU_ORDER] ) ) {
			global $wpdb;
			$menu_order = intval( $args[self::STR_MENU_ORDER] );
			$wpdb->update( $wpdb->terms, array( self::STR_MENU_ORDER => $menu_order ), array( 'term_id' => $term_id ) );
			update_term_meta( $term_id, self::STR_MENU_ORDER, $menu_order );
		}

		$term = get_term( $term_id, 'chapters' );
		return array(
			'id'          => $term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'parent'      => $term->parent,
			self::STR_DESCRIPTION => $term->description,
			'url'         => get_term_link( $term ),
		);
	}

	/**
	 * Delete a chapter term.
	 *
	 * @param array $args Arguments: { id: int, confirm: bool }
	 * @return array|\WP_Error
	 */
	public static function delete_chapter( array $args ) {
		$term_id = absint( $args['id'] ?? 0 );
		if ( $term_id <= 0 ) {
			return new \WP_Error( self::STR_INVALID_ID, __( 'A valid chapter ID is required.', 'emcp-tools' ) );
		}

		if ( empty( $args['confirm'] ) ) {
			return new \WP_Error( 'confirm_required', __( 'Deleting a chapter requires confirm: true.', 'emcp-tools' ) );
		}

		$deleted = wp_delete_term( $term_id, 'chapters' );
		if ( is_wp_error( $deleted ) || ! $deleted ) {
			return new \WP_Error( 'delete_failed', __( 'Could not delete chapter term.', 'emcp-tools' ) );
		}

		return array(
			'id'      => $term_id,
			'deleted' => true,
			'message' => __( 'Chapter deleted successfully.', 'emcp-tools' ),
		);
	}

	/**
	 * Create a character term.
	 *
	 * @param array $args Arguments: { name: string, description?: string }
	 * @return array|\WP_Error
	 */
	public static function create_character( array $args ) {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_name', __( 'Character name is required.', 'emcp-tools' ) );
		}

		$term_args = array();
		if ( isset( $args[self::STR_DESCRIPTION] ) ) {
			$term_args[self::STR_DESCRIPTION] = sanitize_textarea_field( (string) $args[self::STR_DESCRIPTION] );
		}

		$term = wp_insert_term( $name, self::STR_CHARACTERS, $term_args );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		$created = get_term( (int) $term['term_id'], self::STR_CHARACTERS );
		return array(
			'id'          => $created->term_id,
			'name'        => $created->name,
			'slug'        => $created->slug,
			self::STR_DESCRIPTION => $created->description,
			'url'         => get_term_link( $created ),
		);
	}

	/**
	 * Set source tracking fields on an existing comic post.
	 *
	 * @param array $args Arguments: { id: int, source_tweet_id?: string, source_url?: string }
	 * @return array|\WP_Error
	 */
	public static function set_source( array $args ) {
		$post_id = absint( $args['id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_INVALID_ID, __( self::STR_A_VALID_COMIC_ID_IS_REQUIRED, 'emcp-tools' ) );
		}

		$slug = EMCP_Tools_Comic_Read_Operations::get_comic_slug();
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || $post->post_type !== $slug ) {
			return new \WP_Error( self::STR_COMIC_NOT_FOUND, __( self::STR_COMIC_POST_NOT_FOUND, 'emcp-tools' ) );
		}

		$updated = array();
		if ( isset( $args[self::STR_SOURCE_TWEET_ID] ) ) {
			$tid = sanitize_text_field( (string) $args[self::STR_SOURCE_TWEET_ID] );
			update_post_meta( $post_id, self::STR_SOURCE_TWEET_ID, $tid );
			$updated[self::STR_SOURCE_TWEET_ID] = $tid;
		}
		if ( isset( $args[self::STR_SOURCE_URL] ) ) {
			$surl = esc_url_raw( (string) $args[self::STR_SOURCE_URL] );
			update_post_meta( $post_id, self::STR_SOURCE_URL, $surl );
			$updated[self::STR_SOURCE_URL] = $surl;
		}

		return array(
			'id'      => $post_id,
			'updated' => $updated,
			'message' => __( 'Source tracking metadata updated.', 'emcp-tools' ),
		);
	}

	/**
	 * Single source of truth for the write dispatcher's per-operation argument schema.
	 *
	 * The integration class derives the tool `operation` enum, the discovery catalog,
	 * and (indirectly) the tool description from this map, so the documented contract
	 * can never drift from the fields these executors actually read. `arguments`
	 * schemas are advisory (the executors tolerate mixed shapes), but accurate.
	 *
	 * @return array{description:string,example:array,schema:array} keyed by operation name.
	 */
	public static function op_schema(): array {
		// Field schemas shared by create-comic and update-comic (both read these keys).
		$comic_fields = array(
			'content'           => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Comic description / body (HTML allowed; sanitized with wp_kses_post).', 'emcp-tools' ) ),
			'status'            => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'default' => 'publish', self::STR_DESCRIPTION => __( 'Publication status. Defaults to "publish"; use "draft" to queue for editorial review.', 'emcp-tools' ) ),
			'date'              => array( 'type' => array( 'string', 'integer' ), self::STR_DESCRIPTION => __( 'Backdate to the source timestamp: ISO 8601 (e.g. 2026-08-19T16:58:06.000Z), "Y-m-d H:i:s", or a unix timestamp. Omit to use the current time.', 'emcp-tools' ) ),
			'author_id'         => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'WordPress user ID to attribute the comic to.', 'emcp-tools' ) ),
			'author'            => array( 'type' => array( 'integer', 'string' ), self::STR_DESCRIPTION => __( 'Post author: a numeric user ID, or a WP user login/slug (resolved at write time).', 'emcp-tools' ) ),
			self::STR_FEATURED_MEDIA_ID => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Media Library attachment ID for page 1 (takes precedence over featured_media_url).', 'emcp-tools' ) ),
			self::STR_FEATURED_MEDIA_URL => array( 'type' => 'string', 'format' => 'uri', self::STR_DESCRIPTION => __( 'Remote image URL sideloaded as page 1 when featured_media_id is absent.', 'emcp-tools' ) ),
			self::STR_ADDITIONAL_IMAGES => array( 'type' => 'array', 'items' => array(), self::STR_DESCRIPTION => __( 'Pages 2..N. Each item is a Media Library attachment ID (int), an image URL (string, sideloaded), or an object { url, alt, width?, height? }. Rendered into comic-html-below.', 'emcp-tools' ) ),
			self::STR_COMIC_HTML_BELOW  => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Raw HTML rendered below the comic (advanced; usually prefer additional_images).', 'emcp-tools' ) ),
			self::STR_COMIC_HTML_ABOVE  => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Raw HTML rendered above the comic.', 'emcp-tools' ) ),
			'hovertext'         => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Title/alt hover text for the comic image.', 'emcp-tools' ) ),
			self::STR_TRANSCRIPT        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Text transcript of the comic (accessibility).', 'emcp-tools' ) ),
			self::STR_CONTENT_WARNING   => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Content-warning label (stored as comic-content-warning).', 'emcp-tools' ) ),
			'chapters'          => array( 'type' => 'array', 'items' => array(), self::STR_DESCRIPTION => __( 'Chapter / story-arc terms: term IDs, slugs, or names (missing names are created).', 'emcp-tools' ) ),
			self::STR_CHARACTERS        => array( 'type' => 'array', 'items' => array(), self::STR_DESCRIPTION => __( 'Character terms: term IDs, slugs, or names (missing names are created).', 'emcp-tools' ) ),
			'locations'         => array( 'type' => 'array', 'items' => array(), self::STR_DESCRIPTION => __( 'Location terms: term IDs, slugs, or names (missing names are created).', 'emcp-tools' ) ),
			'tags'              => array( 'type' => 'array', 'items' => array(), self::STR_DESCRIPTION => __( 'Post tags: term IDs, slugs, or names.', 'emcp-tools' ) ),
			self::STR_SOURCE_TWEET_ID   => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Original X/Twitter status ID — source tracking and scraper idempotency (find-by-source).', 'emcp-tools' ) ),
			self::STR_SOURCE_URL        => array( 'type' => 'string', 'format' => 'uri', self::STR_DESCRIPTION => __( 'Original X/Twitter status URL — source tracking.', 'emcp-tools' ) ),
		);

		return array(
			'create-comic'     => array(
				self::STR_DESCRIPTION => __( 'Create a comic post with a featured image (page 1), optional multi-image strip (additional_images, pages 2..N), source-tracking metadata, taxonomies, and presentation meta.', 'emcp-tools' ),
				'example'     => array(
					'title'             => 'Example Archive — 2026-08-19',
					'status'            => 'publish',
					'date'              => '2026-08-19T16:58:06.000Z',
					self::STR_FEATURED_MEDIA_ID => 15461,
					self::STR_ADDITIONAL_IMAGES => array( 15462, 'https://example.com/wp-content/uploads/2026/08/page3.png' ),
					'chapters'          => array( 'luckyyzinto-archive' ),
					self::STR_SOURCE_TWEET_ID   => '1829012345678901234',
					self::STR_SOURCE_URL        => 'https://x.com/luckyyzinto/status/1829012345678901234',
				),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'title' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Comic title (required; also used to name sideloaded attachment files).', 'emcp-tools' ) ),
					) + $comic_fields,
					'required' => array( 'title' ),
				),
			),
			'update-comic'     => array(
				self::STR_DESCRIPTION => __( 'Update an existing comic: post fields, featured image, additional_images (replace or append), source metadata, and taxonomies. Only supplied fields change.', 'emcp-tools' ),
				'example'     => array(
					'id'                => 123,
					self::STR_APPEND_IMAGES     => true,
					self::STR_ADDITIONAL_IMAGES => array( 'https://example.com/wp-content/uploads/2026/08/page4.png' ),
					'status'            => 'publish',
				),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'             => array( 'type' => 'integer', self::STR_DESCRIPTION => __( self::STR_COMIC_POST_ID_REQUIRED, 'emcp-tools' ) ),
						self::STR_APPEND_IMAGES  => array( 'type' => 'boolean', 'default' => false, self::STR_DESCRIPTION => __( 'When set with additional_images, append the new pages to the existing strip instead of replacing it.', 'emcp-tools' ) ),
						'title'          => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'New comic title.', 'emcp-tools' ) ),
					) + $comic_fields,
					'required' => array( 'id' ),
				),
			),
			'delete-comic'     => array(
				self::STR_DESCRIPTION => __( 'Trash (or permanently delete) a comic post. Requires confirm: true.', 'emcp-tools' ),
				'example'     => array( 'id' => 123, 'confirm' => true, 'force' => false ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'      => array( 'type' => 'integer', self::STR_DESCRIPTION => __( self::STR_COMIC_POST_ID_REQUIRED, 'emcp-tools' ) ),
						'force'   => array( 'type' => 'boolean', 'default' => false, self::STR_DESCRIPTION => __( 'Permanently delete instead of moving to trash.', 'emcp-tools' ) ),
						'confirm' => array( 'type' => 'boolean', 'default' => false, self::STR_DESCRIPTION => __( 'Must be true to delete.', 'emcp-tools' ) ),
					),
					'required' => array( 'id', 'confirm' ),
				),
			),
			'create-chapter'   => array(
				self::STR_DESCRIPTION => __( 'Create a chapter / story-arc term, optionally nested under a parent chapter and ordered via menu_order.', 'emcp-tools' ),
				'example'     => array( 'name' => 'Environmental Challenge', 'slug' => 'environmental-challenge', self::STR_DESCRIPTION => 'Story arc', self::STR_MENU_ORDER => 5 ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'name'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Chapter name (required).', 'emcp-tools' ) ),
						'slug'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'URL slug; auto-derived from name when omitted.', 'emcp-tools' ) ),
						'parent'      => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Parent chapter term ID for a nested arc.', 'emcp-tools' ) ),
						self::STR_DESCRIPTION => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Chapter description.', 'emcp-tools' ) ),
						self::STR_MENU_ORDER  => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Sort order within the chapter list.', 'emcp-tools' ) ),
					),
					'required' => array( 'name' ),
				),
			),
			'update-chapter'   => array(
				self::STR_DESCRIPTION => __( 'Update a chapter term: name, slug, parent, description, or menu_order.', 'emcp-tools' ),
				'example'     => array( 'id' => 12, 'name' => 'Environmental Challenge (R)', self::STR_MENU_ORDER => 6 ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'          => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Chapter term ID (required).', 'emcp-tools' ) ),
						'name'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'New chapter name.', 'emcp-tools' ) ),
						'slug'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'New URL slug.', 'emcp-tools' ) ),
						'parent'      => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'New parent chapter term ID (0 = top level).', 'emcp-tools' ) ),
						self::STR_DESCRIPTION => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'New description.', 'emcp-tools' ) ),
						self::STR_MENU_ORDER  => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'New sort order.', 'emcp-tools' ) ),
					),
					'required' => array( 'id' ),
				),
			),
			'delete-chapter'   => array(
				self::STR_DESCRIPTION => __( 'Delete a chapter term. Requires confirm: true.', 'emcp-tools' ),
				'example'     => array( 'id' => 12, 'confirm' => true ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'      => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Chapter term ID (required).', 'emcp-tools' ) ),
						'confirm' => array( 'type' => 'boolean', 'default' => false, self::STR_DESCRIPTION => __( 'Must be true to delete.', 'emcp-tools' ) ),
					),
					'required' => array( 'id', 'confirm' ),
				),
			),
			'create-character' => array(
				self::STR_DESCRIPTION => __( 'Create a character term.', 'emcp-tools' ),
				'example'     => array( 'name' => 'Lucky Yzinto', self::STR_DESCRIPTION => 'Main character' ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'name'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Character name (required).', 'emcp-tools' ) ),
						self::STR_DESCRIPTION => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Character description.', 'emcp-tools' ) ),
					),
					'required' => array( 'name' ),
				),
			),
			'set-source'       => array(
				self::STR_DESCRIPTION => __( 'Attach source_tweet_id / source_url to an existing comic post (used to backfill provenance after import).', 'emcp-tools' ),
				'example'     => array( 'id' => 123, self::STR_SOURCE_TWEET_ID => '1829012345678901234', self::STR_SOURCE_URL => 'https://x.com/luckyyzinto/status/1829012345678901234' ),
				'schema'      => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'             => array( 'type' => 'integer', self::STR_DESCRIPTION => __( self::STR_COMIC_POST_ID_REQUIRED, 'emcp-tools' ) ),
						self::STR_SOURCE_TWEET_ID => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Original X/Twitter status ID.', 'emcp-tools' ) ),
						self::STR_SOURCE_URL      => array( 'type' => 'string', 'format' => 'uri', self::STR_DESCRIPTION => __( 'Original X/Twitter status URL.', 'emcp-tools' ) ),
					),
					'required' => array( 'id' ),
				),
			),
		);
	}

	// ── Private helpers ──────────────────────────────────────────────────

	/**
	 * Assign taxonomy terms to a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @param mixed  $terms Term IDs, slugs, or names.
	 */
	private static function assign_terms( int $post_id, string $taxonomy, $terms ): void {
		if ( empty( $terms ) ) {
			return;
		}
		$term_array = is_array( $terms ) ? $terms : array( $terms );
		$ids        = array();

		foreach ( $term_array as $t ) {
			if ( is_numeric( $t ) ) {
				$ids[] = absint( $t );
			} elseif ( is_string( $t ) && '' !== trim( $t ) ) {
				$existing = get_term_by( 'name', $t, $taxonomy );
				if ( ! $existing ) {
					$existing = get_term_by( 'slug', $t, $taxonomy );
				}
				if ( $existing instanceof \WP_Term ) {
					$ids[] = $existing->term_id;
				} else {
					$created = wp_insert_term( $t, $taxonomy );
					if ( ! is_wp_error( $created ) && ! empty( $created['term_id'] ) ) {
						$ids[] = (int) $created['term_id'];
					}
				}
			}
		}

		if ( ! empty( $ids ) ) {
			wp_set_object_terms( $post_id, $ids, $taxonomy );
		}
	}

	/**
	 * Sideload a remote image URL into the WordPress media library with SSRF guarding.
	 *
	 * @param string $url Remote image URL.
	 * @param int    $post_id Parent comic post ID.
	 * @param string $title Attachment title.
	 * @return int|\WP_Error Attachment ID on success, WP_Error on failure.
	 */
	private static function sideload_image_url( string $url, int $post_id, string $title = '' ) {
		$url = esc_url_raw( trim( $url ) );
		if ( empty( $url ) ) {
			return new \WP_Error( 'empty_url', __( 'Empty image URL.', 'emcp-tools' ) );
		}

		// Validate safe remote URL if EMCP_Tools_Url_Guard is available
		if ( class_exists( self::STR_EMCP_TOOLS_URL_GUARD ) && ! EMCP_Tools_Url_Guard::is_safe_remote_url( $url ) ) {
			return new \WP_Error( 'unsafe_url', __( 'Remote image URL was rejected by SSRF guard.', 'emcp-tools' ) );
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			if ( file_exists( ABSPATH . 'wp-admin/includes/file.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			if ( file_exists( ABSPATH . 'wp-admin/includes/media.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/media.php';
			}
			if ( file_exists( ABSPATH . 'wp-admin/includes/image.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			return new \WP_Error( 'sideload_unavailable', __( 'media_handle_sideload function is unavailable.', 'emcp-tools' ) );
		}

		// Download temporary file
		if ( class_exists( self::STR_EMCP_TOOLS_URL_GUARD ) && method_exists( self::STR_EMCP_TOOLS_URL_GUARD, 'safe_download' ) ) {
			$tmp_file = EMCP_Tools_Url_Guard::safe_download( $url, 30 );
		} else {
			$tmp_file = download_url( $url, 30 );
		}

		if ( is_wp_error( $tmp_file ) ) {
			return $tmp_file;
		}

		$url_path = wp_parse_url( $url, PHP_URL_PATH );
		$filename = $url_path ? basename( $url_path ) : 'comic-page.jpg';
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $filename ) ) {
			$filename .= '.jpg';
		}

		$file_array = array(
			'name'     => sanitize_file_name( $filename ),
			'tmp_name' => $tmp_file,
		);

		$post_data = array(
			self::STR_POST_TITLE => $title ? sanitize_text_field( $title ) : sanitize_file_name( $filename ),
		);

		$att_id = media_handle_sideload( $file_array, $post_id, null, $post_data );

		if ( is_wp_error( $att_id ) ) {
			if ( file_exists( $tmp_file ) ) {
				wp_delete_file( $tmp_file );
			}
			return $att_id;
		}

		return (int) $att_id;
	}
}
