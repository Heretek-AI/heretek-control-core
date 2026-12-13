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

	/**
	 * Option keys and secret-like patterns that must never be exported.
	 */
	private const SECRET_PATTERNS = array(
		'emcp_ai_chat_key_enc',
		'emcp_tools_cloud_token',
		'emcp_tools_gateway_secret',
		'api_key',
		'secret_key',
	);

	/**
	 * Collect active sandbox items eligible for export.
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
					'posts_per_page' => 200,
				)
			);
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) ) {
					continue;
				}
				$active = ( 'publish' === $post->post_status );
				$items[] = array(
					'id'      => (int) $post->ID,
					'kind'    => $kind,
					'slug'    => sanitize_key( (string) ( $post->post_name ?: $post->post_title ) ),
					'title'   => (string) $post->post_title,
					'active'  => $active,
					'content' => (string) $post->post_content,
				);
			}
		}

		return $items;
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
			$file       = self::safe_file_part( $item['kind'] . '-' . $item['slug'] . '.php' );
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
	 * Redact secret-like option reads or hardcoded credentials from exported PHP.
	 *
	 * @param string $code Raw item PHP/code.
	 * @return string
	 */
	public static function strip_secrets( string $code ): string {
		foreach ( self::SECRET_PATTERNS as $pattern ) {
			$code = str_ireplace( $pattern, 'REDACTED_SECRET', $code );
		}
		return $code;
	}

	/**
	 * Build an installable plugin ZIP on disk and return metadata.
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
		$selected_ids    = array_map( 'intval', (array) ( $options['itemIds'] ?? array() ) );
		$include_secrets = ! empty( $options['includeSecrets'] );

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
				static function ( array $item ) use ( $selected_ids ): bool {
					if ( ! empty( $selected_ids ) ) {
						return in_array( (int) $item['id'], $selected_ids, true );
					}
					return ! empty( $item['active'] );
				}
			)
		);

		$upload_dir = wp_upload_dir();
		$export_dir = trailingslashit( $upload_dir['basedir'] ) . 'emcp-exports';
		wp_mkdir_p( $export_dir );

		$filename = $plugin_slug . '-' . gmdate( 'Ymd-His' ) . '.zip';
		$zip_path = trailingslashit( $export_dir ) . $filename;
		$zip_url  = trailingslashit( $upload_dir['baseurl'] ) . 'emcp-exports/' . $filename;

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'zip_open_failed', __( 'Could not create export ZIP archive.', 'emcp-tools' ), array( 'status' => 500 ) );
		}

		$zip->addFromString(
			$plugin_slug . '/' . $plugin_slug . '.php',
			self::build_bootstrap_php( $plugin_name, $plugin_slug, $items )
		);

		foreach ( $items as $item ) {
			$file_name = self::safe_file_part( $item['kind'] . '-' . $item['slug'] . '.php' );
			$body      = (string) $item['content'];
			if ( ! $include_secrets ) {
				$body = self::strip_secrets( $body );
			}
			$zip->addFromString(
				$plugin_slug . '/includes/' . $file_name,
				"<?php\n// Exported {$item['kind']}: {$item['title']}\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n" . $body . "\n"
			);
		}

		$zip->close();

		return array(
			'filename' => $filename,
			'path'     => $zip_path,
			'url'      => $zip_url,
			'count'    => count( $items ),
			'size'     => is_readable( $zip_path ) ? (int) filesize( $zip_path ) : 0,
		);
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
