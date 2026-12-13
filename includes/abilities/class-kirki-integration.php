<?php
/**
 * Kirki Customizer MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/kirki/class-kirki-document.php';

/**
 * Registers Kirki read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Kirki_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '5.0.0';

	protected static function builder_slug(): string {
		return 'kirki';
	}

	protected static function builder_label(): string {
		return __( 'Kirki Customizer', 'emcp-tools' );
	}

	public static function supported(): bool {
		return class_exists( 'Kirki' ) && ( ! defined( 'KIRKI_VERSION' ) || version_compare( (string) KIRKI_VERSION, self::MIN_VERSION, '>=' ) );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Kirki Customizer fields and theme mods.', 'emcp-tools' ),
			__( 'Update Kirki theme mod settings.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'list-fields', 'get-mods' ),
			array( 'set-mod' ),
			array(
				'key'   => array( 'type' => 'string' ),
				'value' => array( 'type' => 'string' ),
			)
		);
	}

	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return self::context_payload( self::supported(), self::MIN_VERSION, defined( 'KIRKI_VERSION' ) ? (string) KIRKI_VERSION : null );
		}
		if ( 'list-fields' === $op ) {
			return array( 'fields' => array_keys( EMCP_Tools_Kirki_Document::get_fields() ) );
		}
		if ( 'get-mods' === $op ) {
			return array( 'mods' => EMCP_Tools_Kirki_Document::get_mods() );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Kirki read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	public function execute_write( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'forbidden', __( 'Updating Kirki settings requires manage_options.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'set-mod' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported Kirki write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$ok = EMCP_Tools_Kirki_Document::set_mod( (string) ( $input['key'] ?? '' ), $input['value'] ?? '' );
		return array( 'saved' => $ok );
	}
}
