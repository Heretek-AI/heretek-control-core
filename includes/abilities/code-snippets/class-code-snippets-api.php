<?php
/**
 * Code Snippets plugin API boundary (rebuilt 3.23.0 fork).
 *
 * The only boundary: rows are read with direct SQL after
 * clean_snippets_cache(), never get_snippet() (its in-memory list
 * goes stale in a long-lived MCP process). Drafts only: no path
 * here sets active = 1 or calls save_snippet() (it evals active PHP
 * code). Nothing EMCP does ever activates a snippet.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Code_Snippets_Api {

	/** Code Snippets version this rebuild was qualified against (floor, 4.x series). */
	const TESTED_VERSION = '4.1.1';

	/** Whether the Code Snippets plugin is active. */
	public static function active(): bool {
		return defined( 'CODE_SNIPPETS_VERSION' ) || class_exists( 'Code_Snippets' );
	}

	/** Plugin version string, or ''. */
	public static function version(): string {
		if ( defined( 'CODE_SNIPPETS_VERSION' ) ) {
			return (string) CODE_SNIPPETS_VERSION;
		}
		return '';
	}

	/**
	 * Whether the installed version is inside the qualified range:
	 * the tested version or any later 4.x release. A new major
	 * series needs requalification.
	 */
	public static function supported(): bool {
		$v = self::version();
		if ( '' === $v ) {
			return true;
		}
		if ( version_compare( $v, self::TESTED_VERSION, '<' ) ) {
			return false;
		}
		$major = (int) explode( '.', $v )[0];
		return 4 === $major;
	}

	/**
	 * Whether Code Snippets runs snippets from files (flag file or
	 * file listeners registered in this process). Every write and
	 * undo is refused in file mode.
	 */
	public static function file_mode(): bool {
		if ( class_exists( '\Code_Snippets\Snippet_Files' ) && method_exists( '\Code_Snippets\Snippet_Files', 'is_active' ) ) {
			if ( \Code_Snippets\Snippet_Files::is_active() ) {
				return true;
			}
		}
		if ( defined( 'WP_CONTENT_DIR' ) && is_file( rtrim( WP_CONTENT_DIR, '/' ) . '/code-snippets/flat-files-enabled.flag' ) ) {
			return true;
		}
		$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : null;
		if ( $uploads && ! empty( $uploads['basedir'] ) ) {
			$dir = rtrim( (string) $uploads['basedir'], '/' ) . '/snippets';
			if ( is_file( $dir . '/using-files' ) || is_file( $dir . '/.using-files' ) ) {
				return true;
			}
		}
		if ( function_exists( 'has_action' ) && ( has_action( 'code_snippets_file_loaded' ) || has_action( 'code_snippets_mode_files' ) ) ) {
			return true;
		}
		$settings = function_exists( 'get_option' ) ? get_option( 'code_snippets_settings', array() ) : array();
		return (bool) ( is_array( $settings ) && ! empty( $settings['use_files'] ) );
	}

	/** Whether a snippet is natively locked by Code Snippets. */
	public static function is_locked( int $id ): bool {
		if ( function_exists( '\Code_Snippets\is_snippet_locked' ) ) {
			return (bool) \Code_Snippets\is_snippet_locked( $id );
		}
		if ( function_exists( 'get_option' ) ) {
			$locked = get_option( 'code_snippets_locked', array() );
			if ( is_array( $locked ) && ( in_array( $id, $locked, true ) || isset( $locked[ $id ] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Drop Code Snippets' in-memory snippet cache. */
	public static function clean_cache(): void {
		if ( function_exists( '\Code_Snippets\clean_snippets_cache' ) ) {
			\Code_Snippets\clean_snippets_cache( self::table() );
		} elseif ( function_exists( 'clean_snippets_cache' ) ) {
			clean_snippets_cache();
		}
	}

	/** Snippets table name. */
	public static function table(): string {
		global $wpdb;
		$prefix = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'snippets';
	}

	/** Read one snippet row by id (fresh from SQL). */
	public static function get_row( int $id ) {
		self::clean_cache();
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE id = %d", $id ),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'code_snippets_db_error', (string) $wpdb->last_error );
		}
		return is_array( $row ) ? $row : null;
	}

	/** Lock one snippet row (inside a transaction). Throws on failed read. */
	public static function lock_row( int $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE id = %d FOR UPDATE", $id ),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new \EMCP_Tools_Runtime_Exception( 'Locking read failed: ' . $wpdb->last_error );
		}
		return is_array( $row ) ? $row : null;
	}

	/** List snippet rows (id, name, code summary fields; code only on request). */
	public static function list_rows( bool $with_code = false ) {
		self::clean_cache();
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return array();
		}
		$cols = $with_code ? '*' : 'id, name, scope, tags, active, priority, modified';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT {$cols} FROM " . self::table() . " ORDER BY id ASC", ARRAY_A );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return new WP_Error( 'code_snippets_db_error', ! empty( $wpdb->last_error ) ? (string) $wpdb->last_error : __( 'Could not read Code Snippets table.', 'emcp-tools' ) );
		}
		return $rows;
	}

	/**
	 * Normalise code the way Code Snippets stores it, for the
	 * would-change check: it strips the <?php opener, ?> closer,
	 * markdown fences, style/script wrappers and a leading line
	 * break. EMCP stores byte for byte or refuses.
	 *
	 * @param string $code Code as sent.
	 * @return string Code as Code Snippets would store it.
	 */
	public static function code_would_change_to( string $code, string $scope = 'global' ): string {
		if ( function_exists( '\Code_Snippets\normalize_snippet_code' ) ) {
			if (in_array( $scope, array( 'site-css', 'admin-css' ), true )) {
                $type = 'css';
            } elseif (in_array( $scope, array( 'site-js', 'site-head-js', 'site-footer-js' ), true )) {
                $type = 'js';
            } else {
                $type = 'php';
            }
			return (string) \Code_Snippets\normalize_snippet_code( $code, $type );
		}
		$out  = $code;
		$lead = '/^(?:\r\n|\r|\n)/';

		// Leading line break after the opener region.
		$out = preg_replace( $lead, '', $out );

		// Markdown fence.
		if ( preg_match( '/^\s*```[a-zA-Z]*\s*\R?(.*?)\R?\s*```\s*$/s', $out, $m ) ) {
			$out = $m[1];
			$out = preg_replace( $lead, '', $out );
		}

		// PHP opener (including short open tag) and closer.
		$out = preg_replace( '/^\s*<\?(?:php)?\s*/i', '', $out, 1 );
		$out = preg_replace( '/\s*\?>' . '\s*$/', '', $out, 1 );

		// <style> / <script> wrappers (scope html/css/js).
		$out = preg_replace( '#^\s*<style[^>]*>#i', '', $out, 1 );
		$out = preg_replace( '#</style>\s*$#i', '', $out, 1 );
		$out = preg_replace( '#^\s*<script[^>]*>#i', '', $out, 1 );
		$out = preg_replace( '#</script>\s*$#i', '', $out, 1 );

		return $out;
	}

	/** Whether storing $code would change it. */
	public static function code_would_change( string $code, string $scope = 'global' ): bool {
		return self::code_would_change_to( $code, $scope ) !== $code;
	}

	/** Present one row in the read shape (exact code included). */
	public static function present( array $row ): array {
		$active_val = isset( $row['active'] ) ? (int) $row['active'] : 0;
		return array(
			'id'       => (int) ( $row['id'] ?? 0 ),
			'name'     => isset( $row['name'] ) ? (string) $row['name'] : '',
			'code'     => isset( $row['code'] ) ? (string) $row['code'] : '',
			'scope'    => isset( $row['scope'] ) ? (string) $row['scope'] : 'global',
			'tags'     => isset( $row['tags'] ) ? (string) $row['tags'] : '',
			'active'   => 1 === $active_val,
			'trashed'  => -1 === $active_val,
			'priority' => isset( $row['priority'] ) ? (int) $row['priority'] : 10,
			'modified' => isset( $row['modified'] ) ? (string) $row['modified'] : '',
		);
	}

	/** Version fingerprint of a row (for optimistic checks). */
	public static function version_of( array $row ): string {
		return hash( 'sha256', (string) wp_json_encode( array(
			'id'       => (int) ( $row['id'] ?? 0 ),
			'name'     => $row['name'] ?? null,
			'code'     => $row['code'] ?? null,
			'active'   => $row['active'] ?? null,
			'priority' => $row['priority'] ?? null,
			'modified' => $row['modified'] ?? null,
		) ) );
	}
}
