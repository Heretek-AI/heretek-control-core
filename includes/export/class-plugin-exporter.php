<?php
/**
 * Sandbox Plugin Exporter.
 *
 * Packages active generated widgets, blocks, and PHP snippets into a
 * self-contained, installable WordPress plugin ZIP that remains dormant
 * while Heretek Control Core is active.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports active sandbox items as a standalone WordPress plugin ZIP.
 */
final class EMCP_Tools_Plugin_Exporter {

	/** Transient prefix for authenticated one-time export downloads. */
	const DOWNLOAD_TRANSIENT_PREFIX = 'emcp_export_dl_';

	/** Download token TTL in seconds (10 minutes). */
	const DOWNLOAD_TTL = 600;

	/**
	 * Collect sandbox items and their canonical stored artifacts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function collect_items(): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$items      = array();
		$post_types = array(
			'widget'  => 'emcp_widget',
			'block'   => 'emcp_block',
			'snippet' => 'emcp_php_snippet',
		);

		foreach ( $post_types as $kind => $post_type ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => -1,
				)
			);
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) ) {
					continue;
				}
				$id      = (int) $post->ID;
				$active  = ( 'publish' === $post->post_status );
				$slug    = sanitize_key( (string) ( $post->post_name ?: $post->post_title ) );
				$content = self::read_canonical_code( $kind, $id, (string) $post->post_content );
				$assets  = self::read_canonical_assets( $kind, $id );

				$items[] = array(
					'id'      => $id,
					'kind'    => $kind,
					'slug'    => '' !== $slug ? $slug : 'item-' . $id,
					'title'   => (string) $post->post_title,
					'active'  => $active,
					'content' => $content,
					'assets'  => $assets,
				);
			}
		}

		return $items;
	}

	/**
	 * Read canonical PHP code for a sandbox artifact from its store or post meta.
	 *
	 * @param string $kind     widget|block|snippet.
	 * @param int    $post_id  Post ID.
	 * @param string $fallback Fallback post_content.
	 * @return string
	 */
	private static function read_canonical_code( string $kind, int $post_id, string $fallback ): string {
		if ( 'snippet' === $kind ) {
			if ( class_exists( 'EMCP_Tools_PHP_Snippet_Store' ) && method_exists( 'EMCP_Tools_PHP_Snippet_Store', 'php_path' ) ) {
				$path = EMCP_Tools_PHP_Snippet_Store::php_path( $post_id );
				if ( '' !== $path && is_readable( $path ) ) {
					$raw = file_get_contents( $path );
					if ( false !== $raw && '' !== trim( $raw ) ) {
						return $raw;
					}
				}
			}
			$meta = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_emcp_snippet_code', true ) : '';
			return '' !== trim( $meta ) ? $meta : $fallback;
		}

		if ( 'widget' === $kind ) {
			if ( class_exists( 'EMCP_Tools_Widget_Store' ) && method_exists( 'EMCP_Tools_Widget_Store', 'php_path' ) ) {
				$path = EMCP_Tools_Widget_Store::php_path( $post_id );
				if ( '' !== $path && is_readable( $path ) ) {
					$raw = file_get_contents( $path );
					if ( false !== $raw && '' !== trim( $raw ) ) {
						$class_name = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_emcp_class_name', true ) : '';
						if ( '' !== $class_name ) {
							$raw .= "\nadd_action( 'elementor/widgets/register', static function ( \$widgets_manager ): void {\n\tif ( class_exists( '" . addslashes( $class_name ) . "' ) ) {\n\t\t\$widgets_manager->register( new \\" . ltrim( $class_name, '\\' ) . "() );\n\t}\n} );\n";
						}
						return $raw;
					}
				}
			}
			return $fallback;
		}

		if ( 'block' === $kind ) {
			$spec = function_exists( 'get_post_meta' ) ? get_post_meta( $post_id, '_emcp_block_spec', true ) : null;
			if ( is_array( $spec ) && ! empty( $spec['name'] ) ) {
				$block_name = sanitize_text_field( (string) $spec['name'] );
				$render     = (string) ( $spec['render'] ?? '' );
				return "add_action( 'init', static function (): void {\n"
					. "\tif ( function_exists( 'register_block_type' ) ) {\n"
					. "\t\tregister_block_type( " . var_export( $block_name, true ) . ", array(\n"
					. "\t\t\t'render_callback' => static function (): string {\n"
					. "\t\t\t\treturn " . var_export( $render, true ) . ";\n"
					. "\t\t\t},\n"
					. "\t\t) );\n"
					. "\t}\n"
					. "} );\n";
			}
			return $fallback;
		}

		return $fallback;
	}

	/**
	 * Read optional CSS/JS sidecar files for widgets.
	 *
	 * @param string $kind    Item kind.
	 * @param int    $post_id Post ID.
	 * @return array<string, string>
	 */
	private static function read_canonical_assets( string $kind, int $post_id ): array {
		$assets = array();
		if ( 'widget' === $kind && class_exists( 'EMCP_Tools_Widget_Store' ) ) {
			foreach ( array( 'css' => 'css_path', 'js' => 'js_path' ) as $ext => $method ) {
				if ( method_exists( 'EMCP_Tools_Widget_Store', $method ) ) {
					$path = EMCP_Tools_Widget_Store::$method( $post_id );
					if ( '' !== $path && is_readable( $path ) ) {
						$raw = file_get_contents( $path );
						if ( false !== $raw && '' !== trim( $raw ) ) {
							$assets[ $ext ] = $raw;
						}
					}
				}
			}
		}
		return $assets;
	}

	/**
	 * Deterministic, collision-free archive filename for an item.
	 *
	 * @param array $item Export item.
	 * @return string
	 */
	public static function item_filename( array $item ): string {
		$kind = sanitize_key( (string) ( $item['kind'] ?? 'item' ) );
		$id   = max( 0, (int) ( $item['id'] ?? 0 ) );
		$slug = sanitize_key( (string) ( $item['slug'] ?? 'artifact' ) );
		return self::safe_file_part( "{$kind}-{$id}-{$slug}.php" );
	}

	/**
	 * Generate the main plugin bootstrap PHP source with dormancy guard.
	 *
	 * @param string $plugin_name Plugin display name.
	 * @param string $plugin_slug Plugin slug.
	 * @param array  $items       Collected export items.
	 * @return string
	 */
	public static function build_bootstrap_php( string $plugin_name, string $plugin_slug, array $items ): string {
		$safe_name = str_replace( array( "\r", "\n", '*/' ), ' ', $plugin_name );
		$safe_slug = sanitize_key( $plugin_slug );
		if ( '' === $safe_slug ) {
			$safe_slug = 'emcp-exported-sandbox';
		}

		$requires = array();
		foreach ( $items as $item ) {
			$file       = self::item_filename( $item );
			$requires[] = "\t\t\$file = __DIR__ . '/includes/{$file}';\n\t\tif ( is_readable( \$file ) ) {\n\t\t\trequire_once \$file;\n\t\t}";
		}
		$require_block = implode( "\n", $requires );

		return "<?php\n"
			. "/**\n"
			. " * Plugin Name: {$safe_name}\n"
			. " * Description: Standalone exported sandbox widgets, blocks, and snippets.\n"
			. " * Version: 1.0.0\n"
			. " * Requires PHP: 7.4\n"
			. " * Text Domain: {$safe_slug}\n"
			. " */\n\n"
			. "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n"
			. "// Dormancy guard: stay inactive while Heretek Control Core is loaded.\n"
			. "add_action( 'plugins_loaded', static function (): void {\n"
			. "\tif ( defined( 'EMCP_TOOLS_VERSION' ) ) {\n"
			. "\t\treturn;\n"
			. "\t}\n"
			. $require_block . "\n"
			. "}, 20 );\n";
	}

	/**
	 * Redact credential values and protected option reads without corrupting identifiers.
	 *
	 * @param string $code Raw item PHP/code.
	 * @return string
	 */
	public static function strip_secrets( string $code ): string {
		// 1. Replace reads of protected EMCP secret options with an empty string.
		$code = (string) preg_replace(
			"/get_option\s*\(\s*(['\"])(?:emcp_ai_chat_key_enc|emcp_tools_cloud_token|emcp_tools_gateway_secret)\\1(?:\s*,[^)]*)?\)/i",
			"''",
			$code
		);

		// 2. Redact string literal values assigned to secret/key/token/password variables.
		$code = (string) preg_replace(
			'/(\$(?:[a-zA-Z0-9_]*(?:api_key|secret|token|password|passwd|private_key)[a-zA-Z0-9_]*)\s*=\s*)([\'"])(?:\\\\.|(?!\2).)*\2/i',
			"$1''",
			$code
		);

		// 3. Redact string literal values in define( '...SECRET/KEY/TOKEN...', '...' ).
		$code = (string) preg_replace(
			'/(define\s*\(\s*[\'"][A-Z0-9_]*(?:API_KEY|SECRET|TOKEN|PASSWORD)[A-Z0-9_]*[\'"]\s*,\s*)([\'"])(?:\\\\.|(?!\2).)*\2/i',
			"$1''",
			$code
		);

		// 4. Redact well-known provider key literals (OpenAI, Anthropic, GitHub, Google, Bearer).
		$code = (string) preg_replace(
			'/\b(?:sk-ant-[A-Za-z0-9_-]{10,}|sk-[A-Za-z0-9_-]{10,}|ghp_[A-Za-z0-9]{10,}|AIza[0-9A-Za-z_-]{10,})\b/',
			'REDACTED_CREDENTIAL',
			$code
		);

		return $code;
	}

	/**
	 * Return a private directory outside public uploads for temporary export ZIPs.
	 *
	 * @return string
	 */
	private static function private_export_dir(): string {
		$base = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$dir  = rtrim( $base, '/\\' ) . DIRECTORY_SEPARATOR . 'emcp-private-exports';
		if ( ! is_dir( $dir ) ) {
			if ( function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $dir );
			} else {
				mkdir( $dir, 0700, true );
			}
		}
		return $dir;
	}

	/**
	 * Build an installable plugin ZIP in a private directory and issue a one-time download token.
	 *
	 * @param array<string, mixed> $options { name, slug, itemIds, includeSecrets }.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function build_zip( array $options = array() ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'zip_missing', __( 'PHP ZipArchive extension is required to export plugins.', 'emcp-tools' ), array( 'status' => 500 ) );
		}

		$plugin_name     = sanitize_text_field( (string) ( $options['name'] ?? 'Exported Sandbox Suite' ) );
		$plugin_slug     = sanitize_key( (string) ( $options['slug'] ?? 'emcp-exported-sandbox' ) );
		$has_selection   = array_key_exists( 'itemIds', $options );
		$selected_ids    = array_map( 'intval', (array) ( $options['itemIds'] ?? array() ) );
		$include_secrets = ! empty( $options['includeSecrets'] );

		if ( $has_selection && empty( $selected_ids ) ) {
			return new WP_Error( 'no_items_selected', __( 'Select at least one sandbox item to export.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		if ( '' === $plugin_name ) {
			$plugin_name = 'Exported Sandbox Suite';
		}
		if ( '' === $plugin_slug ) {
			$plugin_slug = 'emcp-exported-sandbox';
		}

		$all_items = self::collect_items();
		$items     = array_values(
			array_filter(
				$all_items,
				static function ( array $item ) use ( $has_selection, $selected_ids ): bool {
					if ( $has_selection ) {
						return in_array( (int) $item['id'], $selected_ids, true );
					}
					return ! empty( $item['active'] );
				}
			)
		);

		$export_dir = self::private_export_dir();
		$token      = bin2hex( random_bytes( 16 ) );
		$filename   = $plugin_slug . '.zip';
		$zip_path   = $export_dir . DIRECTORY_SEPARATOR . $plugin_slug . '-' . $token . '.zip';

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'zip_open_failed', __( 'Could not create export ZIP archive.', 'emcp-tools' ), array( 'status' => 500 ) );
		}

		$zip->addFromString(
			$plugin_slug . '/' . $plugin_slug . '.php',
			self::build_bootstrap_php( $plugin_name, $plugin_slug, $items )
		);

		foreach ( $items as $item ) {
			$file_name = self::item_filename( $item );
			$body      = (string) $item['content'];
			if ( ! $include_secrets ) {
				$body = self::strip_secrets( $body );
			}
			$body = ltrim( $body );
			if ( 0 === strpos( $body, '<?php' ) ) {
				$body = substr( $body, 5 );
			}
			$zip->addFromString(
				$plugin_slug . '/includes/' . $file_name,
				"<?php\n// Exported {$item['kind']} #{$item['id']}: {$item['title']}\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n" . ltrim( $body ) . "\n"
			);

			foreach ( (array) ( $item['assets'] ?? array() ) as $ext => $asset_body ) {
				$asset_name = self::safe_file_part( "{$item['kind']}-{$item['id']}-{$item['slug']}.{$ext}" );
				$zip->addFromString(
					$plugin_slug . '/assets/' . $asset_name,
					$include_secrets ? (string) $asset_body : self::strip_secrets( (string) $asset_body )
				);
			}
		}

		if ( ! $zip->close() ) {
			@unlink( $zip_path );
			return new WP_Error( 'zip_close_failed', __( 'Could not finalize export ZIP archive.', 'emcp-tools' ), array( 'status' => 500 ) );
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( function_exists( 'set_transient' ) ) {
			set_transient(
				self::DOWNLOAD_TRANSIENT_PREFIX . $token,
				array(
					'path'     => $zip_path,
					'filename' => $filename,
					'user_id'  => $user_id,
				),
				self::DOWNLOAD_TTL
			);
		}

		$download_url = '';
		if ( function_exists( 'admin_url' ) && function_exists( 'wp_create_nonce' ) ) {
			$download_url = add_query_arg(
				array(
					'action'   => 'emcp_tools_download_sandbox_export',
					'token'    => $token,
					'_wpnonce' => wp_create_nonce( 'emcp_tools_download_sandbox_export_' . $token ),
				),
				admin_url( 'admin-post.php' )
			);
		}

		return array(
			'filename'    => $filename,
			'token'       => $token,
			'downloadUrl' => $download_url,
			'count'       => count( $items ),
			'size'        => is_readable( $zip_path ) ? (int) filesize( $zip_path ) : 0,
		);
	}

	/**
	 * Stream and delete a private export archive via authenticated admin-post.
	 */
	public static function handle_download(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this export.', 'emcp-tools' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified immediately below with token-scoped nonce.
		$token = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : '';
		if ( '' === $token || ! check_admin_referer( 'emcp_tools_download_sandbox_export_' . $token ) ) {
			wp_die( esc_html__( 'Invalid or expired download link.', 'emcp-tools' ), 403 );
		}

		$record = get_transient( self::DOWNLOAD_TRANSIENT_PREFIX . $token );
		delete_transient( self::DOWNLOAD_TRANSIENT_PREFIX . $token );

		if ( ! is_array( $record ) || empty( $record['path'] ) ) {
			wp_die( esc_html__( 'Export archive has expired.', 'emcp-tools' ), 404 );
		}
		if ( ! empty( $record['user_id'] ) && (int) $record['user_id'] !== (int) get_current_user_id() ) {
			wp_die( esc_html__( 'You do not have permission to download this export.', 'emcp-tools' ), 403 );
		}

		$path     = (string) $record['path'];
		$filename = self::safe_file_part( (string) ( $record['filename'] ?? 'emcp-exported-sandbox.zip' ) );
		if ( ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Export archive is no longer available.', 'emcp-tools' ), 404 );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming private temp zip.
		readfile( $path );
		@unlink( $path );
		exit;
	}

	/**
	 * Sanitize a filename component with a fallback for unit-test harnesses.
	 *
	 * @param string $value Raw filename.
	 * @return string
	 */
	private static function safe_file_part( string $value ): string {
		if ( function_exists( 'sanitize_file_name' ) ) {
			return sanitize_file_name( $value );
		}
		return (string) preg_replace( '/[^A-Za-z0-9._-]/', '-', $value );
	}
}
