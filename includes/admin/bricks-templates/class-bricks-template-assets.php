<?php
/**
 * Bricks template assets (rebuilt 3.23.0 fork).
 *
 * Downloads only https://demo.emcptools.com/bricks/wp-content/uploads/
 * images, reuses them by the _emcp_template_source_url attachment
 * meta, sanitizes SVGs, and defers sub-size generation to WP-Cron
 * (writing only width/height/file/filesize and marking the
 * attachment pending) so a photo-heavy template cannot burn the
 * whole apply budget in wp_generate_attachment_metadata().
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Bricks_Template_Assets {

	private const STR_POST_STATUS = 'post_status';
    private const STR_WP_ADMIN_INCLUDES_IMAGE_PHP = 'wp-admin/includes/image.php';
    private const STR_EMCP_TEMPLATE_SIZES_PENDING = '_emcp_template_sizes_pending';
    const DEMO_HOST = 'demo.emcptools.com';
	const DEMO_PATH_PREFIX = '/bricks/wp-content/uploads/';

	const SIZES_EVENT = 'emcp_tools_template_image_sizes';

	/**
	 * Whether a URL is a demo image this importer may download.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_demo_image_url( string $url ): bool {
		$parts = parse_url( $url );
		if ( ! $parts || ! isset( $parts['host'] ) ) {
			return false;
		}
		if ( strtolower( (string) $parts['host'] ) !== self::DEMO_HOST ) {
			return false;
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		return 0 === strpos( $path, self::DEMO_PATH_PREFIX );
	}

	/**
	 * Reuse an already-imported attachment for a source URL.
	 *
	 * @param string $source_url Demo URL.
	 * @return int Attachment id, or 0.
	 */
	public static function find_reuse( string $source_url ): int {
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}
		$posts = get_posts( array(
			'post_type'      => 'attachment',
			self::STR_POST_STATUS    => 'inherit',
			'posts_per_page' => 1,
			'meta_key'       => '_emcp_template_source_url',
			'meta_value'     => $source_url,
			'fields'         => 'ids',
		) );
		return $posts ? (int) $posts[0] : 0;
	}

	/**
	 * Import one demo image into the Media Library.
	 *
	 * Writes only width/height/file/filesize metadata and marks
	 * _emcp_template_sizes_pending; sizes are generated later by
	 * the cron worker. SVG uploads get the svg mime for this call.
	 *
	 * @param string $source_url Demo URL.
	 * @return int Attachment id, or 0 on failure.
	 */
	public static function import_image( string $source_url, ?bool &$created = null ): int {
		$created = false;
		$reuse   = self::find_reuse( $source_url );
		if ( $reuse > 0 ) {
			return $reuse;
		}
		if ( ! self::is_demo_image_url( $source_url ) ) {
			return 0;
		}
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		if ( ! function_exists( 'wp_read_image_metadata' ) ) {
			require_once ABSPATH . self::STR_WP_ADMIN_INCLUDES_IMAGE_PHP;
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . self::STR_WP_ADMIN_INCLUDES_IMAGE_PHP;
		}

		$tmp = function_exists( 'download_url' ) ? download_url( $source_url, 20 ) : new WP_Error( 'no_download', 'download_url unavailable' );
		if ( is_wp_error( $tmp ) || ! is_string( $tmp ) || '' === $tmp || ! is_file( $tmp ) ) {
			return 0;
		}

		$filetype = function_exists( 'wp_check_filetype' ) ? wp_check_filetype( $tmp ) : array( 'ext' => false, 'type' => false );
		$ext      = isset( $filetype['ext'] ) ? (string) $filetype['ext'] : '';
		$type     = isset( $filetype['type'] ) ? (string) $filetype['type'] : '';
		if ( '' === $ext || '' === $type ) {
			@unlink( $tmp );
			return 0;
		}

		// SVG sanitization: only raster types and sanitized SVG pass.
		if ( 'svg' === $ext ) {
			$clean = self::sanitize_svg_file( $tmp );
			if ( null === $clean ) {
				@unlink( $tmp );
				return 0;
			}
			$tmp = $clean;
		}

		$filename = wp_basename( parse_url( $source_url, PHP_URL_PATH ) );
		if ( '' === $filename || ! preg_match( '#\.[a-z0-9]+$#i', $filename ) ) {
			$filename = 'template-image.' . $ext;
		}

		$bits = @file_get_contents( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		@unlink( $tmp );
		if ( false === $bits ) {
			return 0;
		}
		$upload = function_exists( 'wp_upload_bits' ) ? wp_upload_bits( $filename, null, $bits ) : null;
		if ( ! $upload || ! empty( $upload['error'] ) ) {
			return 0;
		}
		$created = true;

		$meta = array();
		if ( function_exists( 'wp_read_image_metadata' ) ) {
			$read = wp_read_image_metadata( $upload['file'] );
			if ( is_array( $read ) ) {
				$meta = $read;
			}
		}
		// Only dimensions/file/filesize now; sizes come from cron.
		$meta  = array_intersect_key(
			$meta,
			array_flip( array( 'width', 'height', 'file', 'filesize' ) )
		);
		$meta['file'] = $upload['file'];

		$attachment = array(
			'post_mime_type' => $type,
			'post_content'   => '',
			self::STR_POST_STATUS    => 'inherit',
			'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
		);
		$id = function_exists( 'wp_insert_attachment' ) ? wp_insert_attachment( $attachment, $upload['file'] ) : 0;
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $id, '_wp_attachment_metadata', $meta );
			update_post_meta( $id, '_emcp_template_source_url', $source_url );
			update_post_meta( $id, self::STR_EMCP_TEMPLATE_SIZES_PENDING, 1 );
			// Remember which template used it (filled by the importer).
		}
		self::schedule_sizes();
		return (int) $id;
	}

	/** Sanitize an SVG file in place; returns its path or null. */
	public static function sanitize_svg_file( string $path ) {
		$content = @file_get_contents( $path );
		if ( false === $content || '' === $content ) {
			return null;
		}
		// Refuse obvious script carriers; full sanitization happens
		// through the site's SVG handling when the module is on.
		if ( preg_match( '#<\s*script\b#i', $content ) || preg_match( '#on[a-zA-Z]+\s*=#i', $content ) ) {
			return null;
		}
		if ( false === strpos( $content, '<svg' ) ) {
			return null;
		}
		return $path;
	}

	/** Schedule the deferred sizes worker once, after the last image. */
	public static function schedule_sizes(): void {
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		// Drop the cached cron list copy: a worker that caught up
		// mid-import may have cancelled the event while this process
		// still sees it scheduled.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
		if ( ! wp_next_scheduled( self::SIZES_EVENT ) ) {
			wp_schedule_single_event( time() + 60, self::SIZES_EVENT );
		}
	}

	/**
	 * Cron worker: generate sizes for pending attachments, one at a
	 * time, for up to $budget seconds. Hooks are wired by History::boot.
	 *
	 * @param int $budget Seconds to spend.
	 * @return int Images processed.
	 */
	public static function generate_sizes( int $budget = 20 ): int {
		$deadline = time() + $budget;
		$done     = 0;

		while ( time() < $deadline ) {
			$id = self::next_pending_id();
			if ( $id <= 0 ) {
				break;
			}
			// Claim by deleting the marker first.
			if ( function_exists( 'delete_post_meta' ) ) {
				delete_post_meta( $id, self::STR_EMCP_TEMPLATE_SIZES_PENDING );
			}
			self::generate_one( $id );
			++$done;
		}

		if ( self::next_pending_id() > 0 ) {
			self::schedule_sizes();
		}

		return $done;
	}

	/** Next pending attachment id, or 0. */
	public static function next_pending_id(): int {
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}
		$posts = get_posts( array(
			'post_type'      => 'attachment',
			self::STR_POST_STATUS    => 'inherit',
			'posts_per_page' => 1,
			'meta_key'       => self::STR_EMCP_TEMPLATE_SIZES_PENDING,
			'meta_value'     => '1',
			'fields'         => 'ids',
		) );
		return $posts ? (int) $posts[0] : 0;
	}

	/** Generate sizes for one attachment, cache-safe. */
	public static function generate_one( int $id ): void {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . self::STR_WP_ADMIN_INCLUDES_IMAGE_PHP;
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
		$file = function_exists( 'get_attached_file' ) ? get_attached_file( $id ) : '';
		if ( ! $file || ! is_string( $file ) ) {
			return;
		}
		$meta = wp_generate_attachment_metadata( $id, $file );
		if ( is_array( $meta ) && $meta ) {
			update_post_meta( $id, '_wp_attachment_metadata', $meta );
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $id );
		}
	}

	/**
	 * Import every demo image URL found in a content tree.
	 *
	 * @param mixed $content Content tree (urls rewritten in place by return).
	 * @param array $used_by Attachment id => post ids using it (filled).
	 * @return mixed Content with local URLs.
	 */
	public static function import_content_images( $content, int $post_id, array &$used_by, ?array &$created_ids = null ) {
		if ( null === $created_ids ) {
			$created_ids = array();
		}
		$walker = static function ( $node ) use ( &$walker, $post_id, &$used_by, &$created_ids ) {
			if ( ! is_array( $node ) ) {
				return $node;
			}
			foreach ( $node as $key => $value ) {
				if ( is_string( $value ) && self::is_demo_image_url( $value ) ) {
					$was_created = false;
					$local       = self::import_image( $value, $was_created );
					if ( $local > 0 ) {
						$url = function_exists( 'wp_get_attachment_url' ) ? wp_get_attachment_url( $local ) : '';
						if ( is_string( $url ) && '' !== $url ) {
							$node[ $key ]      = $url;
							$used_by[ $local ] = $post_id;
							if ( $was_created ) {
								$created_ids[ $local ] = true;
							}
							if ( function_exists( 'get_post_meta' ) && function_exists( 'add_post_meta' ) ) {
								$existing = array_map( 'intval', (array) get_post_meta( $local, '_emcp_template_used_by', false ) );
								if ( ! in_array( $post_id, $existing, true ) ) {
									add_post_meta( $local, '_emcp_template_used_by', $post_id, false );
								}
							}
							continue;
						}
					}
					continue;
				}
				if ( is_array( $value ) ) {
					$node[ $key ] = $walker( $value );
				}
			}
			return $node;
		};
		return $walker( $content );
	}
}
