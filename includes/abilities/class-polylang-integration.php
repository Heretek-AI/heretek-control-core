<?php
/**
 * Polylang MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';
require_once __DIR__ . '/polylang/class-polylang-sync-guard.php';
require_once __DIR__ . '/polylang/class-polylang-history.php';

final class EMCP_Tools_Polylang_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'polylang';
	}

	protected static function plugin_label(): string {
		return 'Polylang';
	}

	public static function polylang_active(): bool {
		return EMCP_Tools_Polylang_Sync_Guard::is_active();
	}

	public function register(): void {
		$this->register_plugin_tools(
			array( 'get-setup', 'list-languages', 'get-post-translations' ),
			array( 'link-translations' ),
			array( 'translations' => array( 'type' => 'object' ) )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::polylang_active(), defined( 'POLYLANG_VERSION' ) ? (string) POLYLANG_VERSION : '' );
		}
		if ( 'list-languages' === $op ) {
			$langs = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => '' ) ) : array();
			return array( 'languages' => $langs );
		}
		if ( 'get-post-translations' === $op ) {
			$post_id = (int) ( $input['id'] ?? 0 );
			$map     = function_exists( 'pll_get_post_translations' ) ? (array) pll_get_post_translations( $post_id ) : array();
			return array( 'post_id' => $post_id, 'translations' => $map );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Polylang read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'link-translations' !== $op || ! function_exists( 'pll_save_post_translations' ) ) {
			return new WP_Error( 'invalid_operation', __( 'Polylang translation linking is unavailable.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$map = array_map( 'intval', (array) ( $input['translations'] ?? array() ) );
		EMCP_Tools_Polylang_History::record( 'link-translations', $map );
		pll_save_post_translations( $map );
		return array( 'saved' => true, 'translations' => $map );
	}
}
