<?php
/**
 * Oxygen 6 MCP integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-builder-integration-base.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-conditions.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-design.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-library.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-tree.php';
require_once dirname( __DIR__ ) . '/oxygen/class-oxygen-styles.php';

/**
 * Registers Oxygen 6 read/write MCP abilities and catalog metadata.
 */
final class EMCP_Tools_Oxygen_Integration extends EMCP_Tools_Builder_Integration_Base {

	const MIN_VERSION = '6.1.3';

	protected static function builder_slug(): string {
		return 'oxygen';
	}

	protected static function builder_label(): string {
		return __( 'Oxygen 6', 'emcp-tools' );
	}

	public static function active_version(): ?string {
		if ( defined( 'OXYGEN_VERSION' ) ) {
			return (string) OXYGEN_VERSION;
		}
		return defined( 'CT_VERSION' ) ? (string) CT_VERSION : null;
	}

	public static function supported(): bool {
		$ver = self::active_version();
		return null !== $ver && version_compare( $ver, self::MIN_VERSION, '>=' );
	}

	public static function admin_categories(): array {
		return self::build_categories(
			__( 'Inspect Oxygen 6 version, page trees, responsive classes, components, and design-system tokens.', 'emcp-tools' ),
			__( 'Update Oxygen 6 page trees, global classes, and template conditions.', 'emcp-tools' )
		);
	}

	public function register(): void {
		$this->register_tools(
			array( 'get-context', 'get-page', 'get-classes', 'get-design-tokens', 'list-templates', 'list-components', 'get-conditions' ),
			array( 'update-page', 'update-classes', 'update-conditions' ),
			array(
				'tree'       => array( 'type' => 'object' ),
				'classes'    => array( 'type' => 'object' ),
				'conditions' => array( 'type' => 'array' ),
			)
		);
	}

	/**
	 * Execute Oxygen read operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return array(
				'supported'      => self::supported(),
				'min_version'    => self::MIN_VERSION,
				'active_version' => self::active_version(),
			);
		}
		if ( 'get-classes' === $op ) {
			return array( 'classes' => EMCP_Tools_Oxygen_Styles::get_classes() );
		}
		if ( 'get-design-tokens' === $op ) {
			return array( 'tokens' => EMCP_Tools_Oxygen_Design::get_tokens() );
		}
		if ( 'list-templates' === $op ) {
			return array( 'templates' => EMCP_Tools_Oxygen_Library::list_templates() );
		}
		if ( 'list-components' === $op ) {
			return array( 'components' => EMCP_Tools_Oxygen_Library::list_components() );
		}
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( 'get-conditions' === $op ) {
			return array( 'post_id' => $post_id, 'conditions' => EMCP_Tools_Oxygen_Conditions::get_conditions( $post_id ) );
		}
		if ( 'get-page' === $op ) {
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return array( 'post_id' => $post_id, 'tree' => EMCP_Tools_Oxygen_Tree::get_tree( $post_id ) );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Oxygen read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Execute Oxygen write operations.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-classes' === $op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'forbidden', __( 'Updating Oxygen classes requires manage_options.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			return array( 'classes' => EMCP_Tools_Oxygen_Styles::save_classes( (array) ( $input['classes'] ?? array() ) ) );
		}

		$post_id = (int) ( $input['post_id'] ?? 0 );
		$perm    = self::require_edit_post( $post_id );
		if ( is_wp_error( $perm ) ) {
			return $perm;
		}
		if ( 'update-conditions' === $op ) {
			return array(
				'post_id' => $post_id,
				'saved'   => EMCP_Tools_Oxygen_Conditions::save_conditions( $post_id, (array) ( $input['conditions'] ?? array() ) ),
			);
		}
		if ( 'update-page' === $op ) {
			$saved = EMCP_Tools_Oxygen_Tree::save_tree( $post_id, (array) ( $input['tree'] ?? array() ) );
			return is_wp_error( $saved ) ? $saved : array( 'post_id' => $post_id, 'tree' => $saved );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported Oxygen write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
