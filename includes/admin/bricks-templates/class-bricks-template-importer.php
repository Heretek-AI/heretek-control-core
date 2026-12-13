<?php
/**
 * Bricks template importer (rebuilt 3.23.0 fork).
 *
 * Applies a Bricks bundle entry ({data, classes, variables,
 * theme_style, page_settings, assets}) to a new draft page or the
 * Bricks library. Global classes/variables merge without ever
 * overwriting site items; images import from the demo host with
 * deferred sizes; the theme style is added with a main: ids
 * condition; customScriptsHeader only with unfiltered_html. Any
 * failure restores the options and deletes created posts/images.
 * Every apply records History type bricks-template.
 *
 * Never calls Assets_Files::regenerate_css_file() (index 0 deletes
 * every Bricks CSS file and it can wp_send_json()).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-bricks-template-merge.php';
require_once __DIR__ . '/class-bricks-template-assets.php';
require_once __DIR__ . '/class-bricks-template-history.php';

class EMCP_Tools_Bricks_Template_Importer {

	private const STR_BRICKS_PAGE_CONTENT_2 = '_bricks_page_content_2';
    private const STR_PAGE_SETTINGS = 'page_settings';
    private const STR_THEME_STYLE = 'theme_style';
    /** Bricks floor for template applies. */
	const MIN_BRICKS = '2.4.0';

	/** Whether Bricks is active at a supported version. */
	public static function bricks_supported(): bool {
		if ( ! defined( 'BRICKS_VERSION' ) ) {
			return false;
		}
		return version_compare( (string) BRICKS_VERSION, self::MIN_BRICKS, '>=' );
	}

	/** Leases taken (in fixed order) for an apply. */
	public static function leases(): array {
		return array( 'bricks-global-classes', 'bricks-variables', 'bricks-theme-styles' );
	}

	/**
	 * Apply one Bricks template entry.
	 *
	 * @param array  $entry Bundle entry with builder bricks.
	 * @param string $mode  page|library.
	 * @return array|WP_Error {post_id, mode, added:{classes,variables}, theme_style_id, images, history_id}
	 */
	public static function apply( array $entry, string $mode = 'page' ) {
		if ( ! self::bricks_supported() ) {
			return new WP_Error(
				'bricks_unavailable',
				sprintf(
					/* translators: %s: minimum Bricks version */
					__( 'Bricks %s or later is required to apply Bricks templates.', 'emcp-tools' ),
					self::MIN_BRICKS
				)
			);
		}
		if ( 'page' !== $mode && 'library' !== $mode ) {
			return new WP_Error( 'template_mode_invalid', __( 'Mode must be page or library.', 'emcp-tools' ) );
		}
		if ( empty( $entry['data'] ) || ! is_array( $entry['data'] ) ) {
			return new WP_Error( 'template_not_found', __( 'This Bricks template has no content to apply.', 'emcp-tools' ) );
		}

		$lease = new EMCP_Tools_Lease();
		$owner = 'emcp-' . getmypid() . '-' . wp_generate_password( 8, false );
		$taken = array();
		foreach ( self::leases() as $name ) {
			if ( ! $lease->acquire( $name, $owner, 120 ) ) {
				foreach ( $taken as $held ) {
					$lease->release( $held, $owner );
				}
				return new WP_Error(
					'bricks_busy',
					__( 'Another process is changing Bricks globals. Try again in a moment.', 'emcp-tools' ),
					array( 'status' => 409 )
				);
			}
			$taken[] = $name;
		}

		// Snapshot option before-images for rollback on any failure.
		$before_classes   = EMCP_Tools_Bricks_Template_History::bricks_classes();
		$before_variables = EMCP_Tools_Bricks_Template_History::bricks_variables();
		$before_styles    = EMCP_Tools_Bricks_Template_History::bricks_theme_styles();

		$created_post   = 0;
		$created_images = array();

		try {
			// 1. Merge classes and variables (site items never overwritten).
			$template_classes   = isset( $entry['classes'] ) && is_array( $entry['classes'] ) ? $entry['classes'] : array();
			$template_variables = isset( $entry['variables'] ) && is_array( $entry['variables'] ) ? $entry['variables'] : array();

			$class_merge = EMCP_Tools_Bricks_Template_Merge::merge_classes(
				$before_classes,
				$template_classes,
				static function () {
					return substr( md5( wp_generate_password( 16, false ) . microtime( true ) ), 0, 12 );
				}
			);
			$var_merge = EMCP_Tools_Bricks_Template_Merge::merge_variables( $before_variables, $template_variables );

			// Custom scripts header only with unfiltered_html.
			$scripts_header = '';
			if ( ! empty( $entry['customScriptsHeader'] ) && current_user_can( 'unfiltered_html' ) ) {
				$scripts_header = (string) $entry['customScriptsHeader'];
			}

			// 2. Create the target post/page.
			$title = isset( $entry['title'] ) ? (string) $entry['title'] : __( 'Untitled Template', 'emcp-tools' );
			$post_type = ( 'library' === $mode ) ? 'bricks_template' : 'page';
			$inserted = function_exists( 'wp_insert_post' ) ? wp_insert_post(
				array(
					'post_title'  => $title,
					'post_type'   => $post_type,
					'post_status' => 'draft',
				),
				true
			) : 0;
			if ( is_wp_error( $inserted ) || (int) $inserted <= 0 ) {
				throw new \EMCP_Tools_Runtime_Exception( is_wp_error( $inserted ) ? $inserted->get_error_message() : 'wp_insert_post failed' );
			}
			$created_post = (int) $inserted;

			// 3. Remap classes, import images, write native Bricks content & settings.
			$content        = EMCP_Tools_Bricks_Template_Merge::remap_content( $entry['data'], $class_merge['remap'] );
			$used_by        = array();
			$created_images = array();
			$content        = EMCP_Tools_Bricks_Template_Assets::import_content_images( $content, $created_post, $used_by, $created_images );
			$created_images = array_keys( $created_images );
			$used_images    = array_keys( $used_by );

			if ( function_exists( 'update_post_meta' ) ) {
				$slashed_content = function_exists( 'wp_slash' ) ? wp_slash( $content ) : $content;
				update_post_meta( $created_post, self::STR_BRICKS_PAGE_CONTENT_2, $slashed_content );
				update_post_meta( $created_post, '_bricks_editor_mode', 'bricks' );
				if ( ! empty( $entry[self::STR_PAGE_SETTINGS] ) && is_array( $entry[self::STR_PAGE_SETTINGS] ) ) {
					$slashed_settings = function_exists( 'wp_slash' ) ? wp_slash( $entry[self::STR_PAGE_SETTINGS] ) : $entry[self::STR_PAGE_SETTINGS];
					update_post_meta( $created_post, '_bricks_page_settings', $slashed_settings );
				}
				if ( '' !== $scripts_header ) {
					update_post_meta( $created_post, '_bricks_custom_scripts_header', function_exists( 'wp_slash' ) ? wp_slash( $scripts_header ) : $scripts_header );
				}
			}

			// Capture the final persisted post state for undo conflict checks.
			$post_before = null;
			$post = function_exists( 'get_post' ) ? get_post( $created_post ) : null;
			if ( $post ) {
				$post_before = array(
					'post_content'           => (string) ( $post->post_content ?? '' ),
					'post_status'            => (string) ( $post->post_status ?? '' ),
					'post_title'             => (string) ( $post->post_title ?? '' ),
					'post_name'              => (string) ( $post->post_name ?? '' ),
					'post_parent'            => (int) ( $post->post_parent ?? 0 ),
					self::STR_BRICKS_PAGE_CONTENT_2 => function_exists( 'get_post_meta' ) ? wp_json_encode( get_post_meta( $created_post, self::STR_BRICKS_PAGE_CONTENT_2, true ) ) : '',
				);
			}

			// 4. Persist globals (bumping the timestamp so an open builder syncs).
			EMCP_Tools_Bricks_Template_History::save_bricks_classes( $class_merge['classes'] );
			EMCP_Tools_Bricks_Template_History::save_bricks_variables( $var_merge['variables'] );

			// 5. Theme style with a main: ids condition for this page.
			$theme_style_id = '';
			if ( ! empty( $entry[self::STR_THEME_STYLE] ) && is_array( $entry[self::STR_THEME_STYLE] ) ) {
				$style = $entry[self::STR_THEME_STYLE];
				$candidate_style_id = isset( $style['id'] ) ? (string) $style['id'] : substr( md5( wp_generate_password( 16, false ) ), 0, 12 );
				$style['id'] = $candidate_style_id;
				$style['conditions'] = array(
					array(
						'source' => 'main',
						'target' => 'ids',
						'value'  => array( $created_post ),
					),
				);
				$styles = $before_styles;
				$known  = false;
				foreach ( $styles as $existing ) {
					if ( is_array( $existing ) && (string) ( $existing['id'] ?? '' ) === $candidate_style_id ) {
						$known = true;
						break;
					}
				}
				if ( ! $known ) {
					$styles[] = $style;
					EMCP_Tools_Bricks_Template_History::save_bricks_theme_styles( $styles );
					$theme_style_id = $candidate_style_id;
				}
			}

			$before_registry = EMCP_Tools_Bricks_Template_History::registry();
			EMCP_Tools_Bricks_Template_History::record_added(
				$class_merge['added'],
				$var_merge['added'],
				array_map(
					static function ( $att ) use ( $created_post ) {
						return $created_post;
					},
					array_combine( $used_images, $used_images ) ?: array()
				)
			);

			// 6. History entry for exact undo.
			$declared_classes = array_values( array_unique( array_map( 'strval', array_values( $class_merge['remap'] ) ) ) );
			$declared_vars    = array();
			foreach ( $template_variables as $tv ) {
				if ( is_array( $tv ) && ! empty( $tv['name'] ) ) {
					$declared_vars[] = (string) $tv['name'];
				}
			}
			$history_id = '';
			if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
				$history_id = EMCP_Tools_Change_Log::record( array(
					'domain'   => 'bricks',
					'action'   => 'apply-template',
					'target'   => '#' . $created_post,
					'summary'  => sprintf(
						/* translators: %s: template title */
						__( 'Applied Bricks template "%s"', 'emcp-tools' ),
						$title
					),
					'rollback' => array(
						'type'           => EMCP_Tools_Bricks_Template_History::TYPE,
						'mode'           => $mode,
						'post_id'        => $created_post,
						'before'         => array( 'post' => $post_before ),
						'added'          => array(
							'classes'   => $class_merge['added'],
							'variables' => $var_merge['added'],
						),
						'declared'       => array(
							'classes'   => $declared_classes,
							'variables' => array_values( array_unique( $declared_vars ) ),
						),
						'theme_style_id' => $theme_style_id,
						'images'         => $used_images,
					),
				) );
				if ( '' === $history_id && ! EMCP_Tools_Change_Log::$suppress ) {
					EMCP_Tools_Bricks_Template_History::save_registry( $before_registry );
					throw new \EMCP_Tools_Runtime_Exception( __( 'Could not record Bricks template apply in History.', 'emcp-tools' ) );
				}
			}

			return array(
				'post_id'        => $created_post,
				'mode'           => $mode,
				'added'          => array(
					'classes'   => $class_merge['added'],
					'variables' => $var_merge['added'],
				),
				'theme_style_id' => $theme_style_id,
				'images'         => $used_images,
				'history_id'     => $history_id,
				'edit_url'       => function_exists( 'admin_url' ) ? admin_url( 'post.php?post=' . $created_post . '&action=bricks' ) : '',
				'view_url'       => function_exists( 'get_permalink' ) ? (string) get_permalink( $created_post ) : '',
			);
		} catch ( Throwable $e ) {
			// Restore options and delete only what this attempt created.
			EMCP_Tools_Bricks_Template_History::save_bricks_classes( $before_classes );
			EMCP_Tools_Bricks_Template_History::save_bricks_variables( $before_variables );
			EMCP_Tools_Bricks_Template_History::save_bricks_theme_styles( $before_styles );
			if ( $created_post > 0 && function_exists( 'wp_delete_post' ) ) {
				wp_delete_post( $created_post, true );
			}
			foreach ( $created_images as $att ) {
				if ( $att > 0 && function_exists( 'wp_delete_attachment' ) ) {
					wp_delete_attachment( (int) $att, true );
				}
			}
			if ( isset( $used_images ) && $created_post > 0 && function_exists( 'delete_post_meta' ) ) {
				foreach ( array_diff( $used_images, $created_images ) as $reused_att ) {
					delete_post_meta( (int) $reused_att, '_emcp_template_used_by', $created_post );
				}
			}
			return new WP_Error( 'template_apply_failed', $e->getMessage() );
		} finally {
			foreach ( $taken as $held ) {
				$lease->release( $held, $owner );
			}
		}
	}
}
