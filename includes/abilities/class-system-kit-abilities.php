<?php
/**
 * Brand Kit / system-kit MCP abilities for Elementor.
 *
 * Registers 4 Pro-gated tools that replace the active Elementor kit's four
 * SYSTEM color/typography slots (unlike the additive update-global-* tools,
 * which write to the custom_* arrays):
 *
 *   - list-brand-kits          (read-only enumeration of the cached bundle)
 *   - apply-brand-kit          (composite: look up + apply colors + typography)
 *   - replace-system-colors    (atomic 4-slot color replace)
 *   - replace-system-typography(atomic 4-slot typography replace)
 *
 * All four register ONLY when the site has Pro access — the first layer of the
 * § 6.1 defense-in-depth gate. Each execute callback re-checks the gate, and
 * the underlying EMCP_Tools_System_Kit_Writer re-checks it a third time.
 *
 * See docs/BRAND_KITS_PLAN.md §§ 4.3, 6.
 *
 * @package EMCP_Tools
 * @since   1.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the brand-kit / system-kit abilities.
 *
 * @since 1.8.0
 */
class EMCP_Tools_System_Kit_Abilities {

	private const STR_PROPERTIES = 'properties';
    private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_CATEGORY_SLUG = 'category_slug';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_NO_LICENSE = 'no_license';
    private const STR_CHECK_MANAGE_PERMISSION = 'check_manage_permission';
    private const STR_TYPOGRAPHY = 'typography';
    /**
	 * Whether brand-kit tools should register/run on this site.
	 *
	 * @since 1.8.0
	 *
	 * @return bool
	 */
	private function has_access(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	/**
	 * Returns the ability names registered by this class. Empty for non-Pro
	 * sites so they never appear in the MCP tool surface (or count against
	 * client tool caps).
	 *
	 * @since 1.8.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		if ( ! $this->has_access() ) {
			return array();
		}
		return array(
			'emcp-tools/list-brand-kits',
			'emcp-tools/apply-brand-kit',
			'emcp-tools/replace-system-colors',
			'emcp-tools/replace-system-typography',
		);
	}

	/**
	 * Registers all brand-kit abilities (Pro only).
	 *
	 * @since 1.8.0
	 */
	public function register(): void {
		if ( ! $this->has_access() ) {
			return;
		}
		$this->register_list_brand_kits();
		$this->register_apply_brand_kit();
		$this->register_replace_system_colors();
		$this->register_replace_system_typography();
	}

	/**
	 * Read permission (enumeration).
	 *
	 * @since 1.8.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return $this->has_access() && current_user_can( 'edit_posts' );
	}

	/**
	 * Write permission (global styling changes).
	 *
	 * @since 1.8.0
	 *
	 * @return bool
	 */
	public function check_manage_permission(): bool {
		return $this->has_access() && current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------------
	// Schema fragments
	// -------------------------------------------------------------------------

	/**
	 * The shape of a single system color slot.
	 *
	 * @return array
	 */
	private function color_slot_schema(): array {
		return array(
			'type'       => 'object',
			self::STR_PROPERTIES => array(
				'title' => array(
					'type'        => 'string',
					self::STR_DESCRIPTION => __( 'Human-readable slot title.', 'emcp-tools' ),
				),
				'color' => array(
					'type'        => 'string',
					self::STR_DESCRIPTION => __( 'Hex color (e.g. "#6366F1").', 'emcp-tools' ),
				),
			),
			'required'   => array( 'color' ),
		);
	}

	/**
	 * The shape of a single system typography slot (master-file shape).
	 *
	 * @return array
	 */
	private function typography_slot_schema(): array {
		$size_obj = array(
			'type'        => 'object',
			self::STR_DESCRIPTION => __( 'Slider value: { size: number, unit: string }. Omit or leave blank to clear.', 'emcp-tools' ),
		);
		return array(
			'type'       => 'object',
			self::STR_PROPERTIES => array(
				'title'           => array( 'type' => 'string' ),
				'font_family'     => array( 'type' => 'string' ),
				'font_weight'     => array( 'type' => 'string' ),
				'font_size'       => $size_obj,
				'line_height'     => $size_obj,
				'letter_spacing'  => $size_obj,
				'word_spacing'    => $size_obj,
				'text_transform'  => array( 'type' => 'string' ),
				'font_style'      => array( 'type' => 'string' ),
				'text_decoration' => array( 'type' => 'string' ),
				'direction'       => array( 'type' => 'string' ),
			),
		);
	}

	// -------------------------------------------------------------------------
	// list-brand-kits
	// -------------------------------------------------------------------------

	private function register_list_brand_kits(): void {
		emcp_tools_register_ability(
			'emcp-tools/list-brand-kits',
			array(
				'label'               => __( 'List Brand Kits', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists available premium brand kits (title, slug, description, category) from the cached library. Use apply-brand-kit to apply one.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_brand_kits' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_read_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_CATEGORY_SLUG => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Optional: only list kits in this category.', 'emcp-tools' ),
						),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'kits' => array( 'type' => 'array' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => true,
						self::STR_DESTRUCTIVE => false,
						self::STR_IDEMPOTENT  => true,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_list_brand_kits( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( 'A valid EMCP Tools Pro license is required to list brand kits.', 'emcp-tools' ) );
		}

		$category_filter = isset( $input[self::STR_CATEGORY_SLUG] ) ? sanitize_key( (string) $input[self::STR_CATEGORY_SLUG] ) : '';

		$bundle = EMCP_Tools_Pro_Brand_Kits::get_bundle();
		if ( is_wp_error( $bundle ) ) {
			return $bundle;
		}

		$kits = array();
		foreach ( $bundle['categories'] ?? array() as $category ) {
			$cat_slug = isset( $category['slug'] ) ? (string) $category['slug'] : '';
			if ( '' !== $category_filter && $cat_slug !== $category_filter ) {
				continue;
			}
			foreach ( $category['kits'] ?? array() as $kit ) {
				$kits[] = array(
					'slug'        => isset( $kit['slug'] ) ? (string) $kit['slug'] : '',
					'title'       => isset( $kit['title'] ) ? (string) $kit['title'] : '',
					self::STR_DESCRIPTION => isset( $kit[self::STR_DESCRIPTION] ) ? (string) $kit[self::STR_DESCRIPTION] : '',
					'category'    => $cat_slug,
					'tags'        => isset( $kit['tags'] ) && is_array( $kit['tags'] ) ? array_map( 'strval', $kit['tags'] ) : array(),
				);
			}
		}

		return array( 'kits' => $kits );
	}

	// -------------------------------------------------------------------------
	// apply-brand-kit
	// -------------------------------------------------------------------------

	private function register_apply_brand_kit(): void {
		emcp_tools_register_ability(
			'emcp-tools/apply-brand-kit',
			array(
				'label'               => __( 'Apply Brand Kit', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Applies a premium brand kit by slug: replaces the active Elementor kit\'s system colors and typography site-wide. Destructive — back up first (backup defaults to true).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_apply_brand_kit' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'kit_slug'      => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'The brand kit slug (e.g. "modern-saas").', 'emcp-tools' ),
						),
						self::STR_CATEGORY_SLUG => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Optional category slug to disambiguate the kit.', 'emcp-tools' ),
						),
						'backup'        => array(
							'type'        => 'boolean',
							self::STR_DESCRIPTION => __( 'Back up current global settings before applying. Defaults to true.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'kit_slug' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success'             => array( 'type' => 'boolean' ),
						'kit_slug'            => array( 'type' => 'string' ),
						'kit_title'           => array( 'type' => 'string' ),
						'colors_applied'      => array( 'type' => 'integer' ),
						'typography_applied'  => array( 'type' => 'integer' ),
						'custom_colors_added' => array( 'type' => 'integer' ),
						'backup_id'           => array( 'type' => array( 'integer', 'null' ) ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => true,
						self::STR_IDEMPOTENT  => true,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_apply_brand_kit( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( 'A valid EMCP Tools Pro license is required to apply brand kits.', 'emcp-tools' ) );
		}

		$kit_slug = isset( $input['kit_slug'] ) ? sanitize_key( (string) $input['kit_slug'] ) : '';
		if ( '' === $kit_slug ) {
			return new \WP_Error( 'missing_slug', __( 'A kit_slug is required.', 'emcp-tools' ) );
		}
		$category_slug = isset( $input[self::STR_CATEGORY_SLUG] ) ? sanitize_key( (string) $input[self::STR_CATEGORY_SLUG] ) : '';
		$do_backup     = ! isset( $input['backup'] ) || (bool) $input['backup'];

		$kit = EMCP_Tools_Pro_Brand_Kits::find_kit( $kit_slug, $category_slug );
		if ( null === $kit ) {
			return new \WP_Error( 'kit_not_found', __( 'Brand kit not found in the cached library. Try syncing the library first.', 'emcp-tools' ) );
		}

		// Backup-before-apply, so AI-driven applies are as recoverable as UI ones.
		$backup_id = null;
		if ( $do_backup && class_exists( 'EMCP_Tools_Kit_Backup_Store' ) ) {
			$backup = EMCP_Tools_Kit_Backup_Store::create( isset( $kit['title'] ) ? (string) $kit['title'] : $kit_slug );
			if ( ! is_wp_error( $backup ) ) {
				$backup_id = (int) $backup;
			}
		}

		$result = EMCP_Tools_Pro_Brand_Kits::apply_kit( $kit );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['backup_id'] = $backup_id;
		return $result;
	}

	// -------------------------------------------------------------------------
	// replace-system-colors
	// -------------------------------------------------------------------------

	private function register_replace_system_colors(): void {
		emcp_tools_register_ability(
			'emcp-tools/replace-system-colors',
			array(
				'label'               => __( 'Replace System Colors', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Replaces all four Elementor system color slots (primary, secondary, text, accent) atomically. All four must be provided. Propagates site-wide via global color tokens.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_replace_system_colors' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'colors' => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'The four system color slots.', 'emcp-tools' ),
							self::STR_PROPERTIES  => array(
								'primary'   => $this->color_slot_schema(),
								'secondary' => $this->color_slot_schema(),
								'text'      => $this->color_slot_schema(),
								'accent'    => $this->color_slot_schema(),
							),
							'required'    => array( 'primary', 'secondary', 'text', 'accent' ),
						),
					),
					'required'   => array( 'colors' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'colors_applied' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => true,
						self::STR_IDEMPOTENT  => true,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_replace_system_colors( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( 'A valid EMCP Tools Pro license is required.', 'emcp-tools' ) );
		}
		$colors = isset( $input['colors'] ) && is_array( $input['colors'] ) ? $input['colors'] : array();
		return EMCP_Tools_System_Kit_Writer::replace_system_colors( $colors );
	}

	// -------------------------------------------------------------------------
	// replace-system-typography
	// -------------------------------------------------------------------------

	private function register_replace_system_typography(): void {
		emcp_tools_register_ability(
			'emcp-tools/replace-system-typography',
			array(
				'label'               => __( 'Replace System Typography', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Replaces all four Elementor system typography slots atomically with a full per-field reset. All four must be provided. Use master-file typography shape (font_family, font_weight, font_size {size,unit}, etc.).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_replace_system_typography' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_TYPOGRAPHY => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'The four system typography slots.', 'emcp-tools' ),
							self::STR_PROPERTIES  => array(
								'primary'   => $this->typography_slot_schema(),
								'secondary' => $this->typography_slot_schema(),
								'text'      => $this->typography_slot_schema(),
								'accent'    => $this->typography_slot_schema(),
							),
							'required'    => array( 'primary', 'secondary', 'text', 'accent' ),
						),
					),
					'required'   => array( self::STR_TYPOGRAPHY ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'typography_applied' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => true,
						self::STR_IDEMPOTENT  => true,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_replace_system_typography( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( 'A valid EMCP Tools Pro license is required.', 'emcp-tools' ) );
		}
		$typography = isset( $input[self::STR_TYPOGRAPHY] ) && is_array( $input[self::STR_TYPOGRAPHY] ) ? $input[self::STR_TYPOGRAPHY] : array();
		return EMCP_Tools_System_Kit_Writer::replace_system_typography( $typography );
	}
}
