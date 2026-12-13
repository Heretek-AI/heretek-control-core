<?php
/**
 * TranslatePress MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';
require_once __DIR__ . '/translatepress/class-translatepress-render-guard.php';
require_once __DIR__ . '/translatepress/class-translatepress-history.php';

final class EMCP_Tools_TranslatePress_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'translatepress';
	}

	protected static function plugin_label(): string {
		return 'TranslatePress';
	}

	public static function translatepress_active(): bool {
		return EMCP_Tools_Translatepress_Render_Guard::is_active();
	}

	public function register(): void {
		$this->register_plugin_tools(
			array( 'get-setup', 'get-settings', 'list-dictionary' ),
			array( 'update-settings' )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::translatepress_active(), defined( 'TRP_PLUGIN_VERSION' ) ? (string) TRP_PLUGIN_VERSION : '' );
		}
		if ( 'get-settings' === $op ) {
			return array( 'settings' => (array) get_option( 'trp_settings', array() ) );
		}
		if ( 'list-dictionary' === $op ) {
			$settings = (array) get_option( 'trp_settings', array() );
			$default  = sanitize_key( (string) ( $settings['default-language'] ?? 'en_us' ) );
			$langs    = (array) ( $settings['translation-languages'] ?? array() );
			$target   = '';
			foreach ( $langs as $lang ) {
				if ( strtolower( (string) $lang ) !== $default ) {
					$target = strtolower( (string) $lang );
					break;
				}
			}
			$rows = '' !== $target
				? self::query_table_rows( 'trp_dictionary_' . $default . '_' . $target, (int) ( $input['limit'] ?? 50 ) )
				: array();
			return array( 'rows' => $rows );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported TranslatePress read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-settings' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported TranslatePress write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$cur = (array) get_option( 'trp_settings', array() );
		EMCP_Tools_Translatepress_History::record( 'update-settings', $cur );
		$merged = array_merge( $cur, (array) ( $input['data'] ?? array() ) );
		update_option( 'trp_settings', $merged );
		return array( 'saved' => true );
	}
}
