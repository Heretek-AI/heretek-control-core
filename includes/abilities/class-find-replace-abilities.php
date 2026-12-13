<?php
/**
 * Find and replace abilities (rebuilt 3.23.0 fork).
 *
 * find-text (read): every widget setting holding a text, with
 * excerpts, replaceable flags and skip reasons.
 * replace-text (write, ships off): dry run stores a plan; confirm
 * writes page by page from the record, 20 per call, repeated until
 * remaining is 0. Links, templates and global widgets are opt-in
 * through scope.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/find-replace/class-find-replace.php';

class EMCP_Tools_Find_Replace_Abilities {

	private const STR_DESCRIPTION = 'description';
    /** Whether the tools may register (Elementor builder active). */
	public static function available(): bool {
		return class_exists( 'Elementor\Plugin' ) || defined( 'ELEMENTOR_VERSION' );
	}

	public function get_ability_names(): array {
		return array( 'emcp-tools/find-text', 'emcp-tools/replace-text' );
	}

	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/find-text',
			array(
				'label'               => __( 'Find Text', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Find literal text across Elementor pages: every widget setting that holds it, with an excerpt, what can be replaced and what was skipped and why. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'find'     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Literal text to find.', 'emcp-tools' ) ),
						'scope'    => array(
							'type'        => 'string',
							'enum'        => array( 'elementor', 'elementor+templates', 'elementor+globals', 'all' ),
							self::STR_DESCRIPTION => __( 'elementor (default), +templates, +globals, or all.', 'emcp-tools' ),
						),
						'post_ids' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							self::STR_DESCRIPTION => __( 'Restrict to these posts instead of the whole scope.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'find' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_read' ),
				'execute_callback'    => array( $this, 'execute_find' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/replace-text',
			array(
				'label'               => __( 'Replace Text', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Dry run first (no confirm): returns a plan with pages and occurrence counts. Then confirm with the plan_id to replace page by page (20 per call) until remaining is 0; each page gets one undoable History entry. Ships switched off.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'find'     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Literal text to replace (dry run).', 'emcp-tools' ) ),
						'replace'  => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Replacement text. Stored as text, never markup or shortcodes.', 'emcp-tools' ) ),
						'scope'    => array(
							'type'        => 'string',
							'enum'        => array( 'elementor', 'elementor+templates', 'elementor+globals', 'all' ),
							self::STR_DESCRIPTION => __( 'elementor (default), +templates, +globals, or all.', 'emcp-tools' ),
						),
						'post_ids' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							self::STR_DESCRIPTION => __( 'Restrict to these posts instead of the whole scope.', 'emcp-tools' ),
						),
						'plan_id'  => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Plan from the dry run (confirm mode).', 'emcp-tools' ) ),
						'confirm'  => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Must be true with plan_id to write.', 'emcp-tools' ) ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_write' ),
				'execute_callback'    => array( $this, 'execute_replace' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function can_read(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function can_write(): bool {
		return current_user_can( 'edit_posts' );
	}

	/** @param array $args Input. @return array|WP_Error */
	public function execute_find( array $args ) {
		$find = isset( $args['find'] ) ? (string) $args['find'] : '';
		if ( '' === $find ) {
			return new WP_Error( 'find_empty', __( 'Pass the text to find.', 'emcp-tools' ) );
		}
		$scope = isset( $args['scope'] ) ? (string) $args['scope'] : 'elementor';
		$ids   = isset( $args['post_ids'] ) && is_array( $args['post_ids'] ) ? array_map( 'intval', $args['post_ids'] ) : null;

		return EMCP_Tools_Find_Replace::find_text( $find, $scope, $ids );
	}

	/** @param array $args Input. @return array|WP_Error */
	public function execute_replace( array $args ) {
		if ( ! empty( $args['confirm'] ) && isset( $args['plan_id'] ) ) {
			return EMCP_Tools_Find_Replace::confirm( (string) $args['plan_id'] );
		}
		if ( isset( $args['plan_id'] ) ) {
			return new WP_Error(
				'confirm_required',
				__( 'Writing needs confirm:true with the plan_id. Without confirm this is only a dry run.', 'emcp-tools' )
			);
		}

		$find    = isset( $args['find'] ) ? (string) $args['find'] : '';
		$replace = isset( $args['replace'] ) ? (string) $args['replace'] : '';
		$scope   = isset( $args['scope'] ) ? (string) $args['scope'] : 'elementor';
		$ids     = isset( $args['post_ids'] ) && is_array( $args['post_ids'] ) ? array_map( 'intval', $args['post_ids'] ) : null;

		return EMCP_Tools_Find_Replace::dry_run( $find, $replace, $scope, $ids );
	}
}
