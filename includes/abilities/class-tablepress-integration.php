<?php
/**
 * TablePress MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-plugin-integration-base.php';

final class EMCP_Tools_TablePress_Integration extends EMCP_Tools_Plugin_Integration_Base {

	protected static function plugin_slug(): string {
		return 'tablepress';
	}

	protected static function plugin_label(): string {
		return 'TablePress';
	}

	public static function tablepress_active(): bool {
		return class_exists( 'TablePress' ) || defined( 'TABLEPRESS_ABSPATH' );
	}

	public function register(): void {
		$this->register_plugin_tools(
			array( 'get-setup', 'list-tables', 'get-table' ),
			array( 'create-table', 'update-table' )
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return self::setup_payload( self::tablepress_active(), defined( 'TablePress::version' ) ? (string) TablePress::version : '' );
		}
		if ( 'list-tables' === $op ) {
			return array( 'tables' => self::list_cpt_rows( 'tablepress_table', (int) ( $input['limit'] ?? 50 ) ) );
		}
		if ( 'get-table' === $op ) {
			$post_id = (int) ( $input['id'] ?? 0 );
			$post    = $post_id > 0 && function_exists( 'get_post' ) ? get_post( $post_id ) : null;
			if ( ! is_object( $post ) ) {
				return new WP_Error( 'not_found', __( 'Table not found.', 'emcp-tools' ), array( 'status' => 404 ) );
			}
			return array(
				'id'    => $post_id,
				'title' => (string) $post->post_title,
				'rows'  => json_decode( (string) $post->post_content, true ),
			);
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported TablePress read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		$op   = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		$data = (array) ( $input['data'] ?? array() );
		if ( 'create-table' === $op && function_exists( 'wp_insert_post' ) ) {
			$id = wp_insert_post(
				array(
					'post_type'    => 'tablepress_table',
					'post_status'  => 'publish',
					'post_title'   => sanitize_text_field( (string) ( $data['title'] ?? 'Table' ) ),
					'post_content' => wp_json_encode( (array) ( $data['rows'] ?? array( array( '' ) ) ) ),
				),
				true
			);
			return is_wp_error( $id ) ? $id : array( 'id' => (int) $id );
		}
		if ( 'update-table' === $op && function_exists( 'wp_update_post' ) ) {
			$id = (int) ( $input['id'] ?? 0 );
			if ( $id <= 0 ) {
				return new WP_Error( 'invalid_id', __( 'Table ID required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			$res = wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => wp_json_encode( (array) ( $data['rows'] ?? array() ) ),
				),
				true
			);
			return is_wp_error( $res ) ? $res : array( 'id' => $id, 'saved' => true );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported TablePress write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
