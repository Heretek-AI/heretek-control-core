<?php
/**
 * Template MCP abilities for Elementor.
 *
 * Registers 2 tools for saving and applying Elementor templates.
 *
 * @package EMCP_Tools
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the template abilities.
 *
 * @since 1.0.0
 */
class EMCP_Tools_Template_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_EDIT_PERMISSION = 'check_edit_permission';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_ELEMENT_ID = 'element_id';
    private const STR_TEMPLATE_TYPE = 'template_type';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_TEMPLATE_ID = 'template_id';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_MISSING_PARAMS = 'missing_params';
    private const STR_POST_TITLE = 'post_title';
    private const STR_POST_STATUS = 'post_status';
    private const STR_ELEMENTOR_LIBRARY = 'elementor_library';
    private const STR_META_INPUT = 'meta_input';
    private const STR_ELEMENTOR_EDIT_MODE = '_elementor_edit_mode';
    private const STR_ELEMENTOR_TEMPLATE_TYPE = '_elementor_template_type';
    private const STR_ELEMENTOR_LIBRARY_TYPE = 'elementor_library_type';
    private const STR_CHECK_SITEWIDE_TEMPLATE_PERMISSI = 'check_sitewide_template_permission';
    private const STR_CONDITIONS = 'conditions';
    private const STR_SETTING_KEY = 'setting_key';
    /**
	 * @var EMCP_Tools_Data
	 */
	private $data;

	/**
	 * @var EMCP_Tools_Element_Factory
	 */
	private $factory;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param EMCP_Tools_Data            $data    The data access layer.
	 * @param EMCP_Tools_Element_Factory $factory The element factory.
	 */
	public function __construct( EMCP_Tools_Data $data, EMCP_Tools_Element_Factory $factory ) {
		$this->data    = $data;
		$this->factory = $factory;
	}

	/**
	 * Returns the ability names registered by this class.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		$names = array(
			'emcp-tools/save-as-template',
			'emcp-tools/apply-template',
		);

		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$names[] = 'emcp-tools/create-elementor-theme-template';
			$names[] = 'emcp-tools/set-elementor-template-conditions';
			$names[] = 'emcp-tools/list-dynamic-tags';
			$names[] = 'emcp-tools/set-dynamic-tag';
			$names[] = 'emcp-tools/create-popup';
			$names[] = 'emcp-tools/set-popup-settings';
		}

		return $names;
	}

	/**
	 * Registers all template abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_save_as_template();
		$this->register_apply_template();

		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$this->register_create_theme_template();
			$this->register_set_template_conditions();
			$this->register_list_dynamic_tags();
			$this->register_set_dynamic_tag();
			$this->register_create_popup();
			$this->register_set_popup_settings();
		}
	}

	/**
	 * Permission check for template operations.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		$post_id = absint( $input['post_id'] ?? 0 );
		return ! ( $post_id && ! current_user_can( 'edit_post', $post_id ) );
	}

	/**
	 * Sitewide Elementor output is reserved for users who can edit theme options.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_sitewide_template_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return false;
		}

		$post_id = absint( $input['post_id'] ?? 0 );
		return ! $post_id || current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Repeat the sitewide capability check inside an execute callback.
	 *
	 * @param int $post_id Optional target post.
	 * @return true|WP_Error
	 */
	private function authorize_sitewide_template( int $post_id = 0 ) {
		if ( ! $this->check_sitewide_template_permission( $post_id ? array( 'post_id' => $post_id ) : array() ) ) {
			return new \WP_Error( 'cannot_manage_theme_templates', __( 'You do not have permission to manage sitewide templates.', 'emcp-tools' ) );
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// save-as-template
	// -------------------------------------------------------------------------

	private function register_save_as_template(): void {
		emcp_tools_register_ability(
			'emcp-tools/save-as-template',
			array(
				'label'               => __( 'Save As Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Saves a page or a specific element as a reusable Elementor template.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_save_as_template' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_EDIT_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'       => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The source post/page ID.', 'emcp-tools' ),
						),
						self::STR_ELEMENT_ID    => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Specific element ID to save. Omit to save the entire page.', 'emcp-tools' ),
						),
						'title'         => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Template title.', 'emcp-tools' ),
						),
						self::STR_TEMPLATE_TYPE => array(
							'type'        => 'string',
							'enum'        => array( 'page', 'section', 'container' ),
							self::STR_DESCRIPTION => __( 'Template type. Default: page.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id', 'title' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_TEMPLATE_ID => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => false,
						self::STR_IDEMPOTENT  => false,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes the save-as-template ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_save_as_template( $input ) {
		$post_id       = absint( $input['post_id'] ?? 0 );
		$element_id    = sanitize_text_field( $input[self::STR_ELEMENT_ID] ?? '' );
		$title         = sanitize_text_field( $input['title'] ?? '' );
		$template_type = sanitize_key( $input[self::STR_TEMPLATE_TYPE] ?? 'page' );

		if ( ! $post_id || empty( $title ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id and title are required.', 'emcp-tools' ) );
		}

		$page_data = $this->data->get_page_data( $post_id );

		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// Get the elements to save.
		if ( ! empty( $element_id ) ) {
			$element = $this->data->find_element_by_id( $page_data, $element_id );
			if ( null === $element ) {
				return new \WP_Error( 'element_not_found', __( 'Element not found.', 'emcp-tools' ) );
			}
			$elements_data = array( $element );
		} else {
			$elements_data = $page_data;
		}

		// Create the template post in Elementor's library CPT.
		$template_id = wp_insert_post(
			array(
				self::STR_POST_TITLE  => $title,
				self::STR_POST_STATUS => 'publish',
				'post_type'   => self::STR_ELEMENTOR_LIBRARY,
				self::STR_META_INPUT  => array(
					self::STR_ELEMENTOR_EDIT_MODE     => 'builder',
					self::STR_ELEMENTOR_TEMPLATE_TYPE => $template_type,
				),
			),
			true
		);

		if ( is_wp_error( $template_id ) ) {
			return $template_id;
		}

		// Set the template type taxonomy.
		wp_set_object_terms( $template_id, $template_type, self::STR_ELEMENTOR_LIBRARY_TYPE );

		// Save the element data to the template.
		$save_result = $this->data->save_page_data( $template_id, $elements_data );

		if ( is_wp_error( $save_result ) ) {
			return $save_result;
		}

		return array(
			self::STR_TEMPLATE_ID => $template_id,
			'title'       => $title,
		);
	}

	// -------------------------------------------------------------------------
	// apply-template
	// -------------------------------------------------------------------------

	private function register_apply_template(): void {
		emcp_tools_register_ability(
			'emcp-tools/apply-template',
			array(
				'label'               => __( 'Apply Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Applies a saved Elementor template to a page at a given position, inserting its elements with fresh IDs.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_apply_template' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_EDIT_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'     => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The target post/page ID.', 'emcp-tools' ),
						),
						self::STR_TEMPLATE_ID => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The template post ID to apply.', 'emcp-tools' ),
						),
						'parent_id'   => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Parent container ID. Empty for top-level.', 'emcp-tools' ),
						),
						'position'    => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'Insert position. -1 = append.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id', self::STR_TEMPLATE_ID ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success'        => array( 'type' => 'boolean' ),
						'elements_added' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => false,
						self::STR_IDEMPOTENT  => false,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes the apply-template ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_apply_template( $input ) {
		$post_id     = absint( $input['post_id'] ?? 0 );
		$template_id = absint( $input[self::STR_TEMPLATE_ID] ?? 0 );
		$parent_id   = sanitize_text_field( $input['parent_id'] ?? '' );
		$position    = intval( $input['position'] ?? -1 );

		if ( ! $post_id || ! $template_id ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id and template_id are required.', 'emcp-tools' ) );
		}

		// Get the template elements.
		$template_data = $this->data->get_page_data( $template_id );

		if ( is_wp_error( $template_data ) ) {
			return $template_data;
		}

		if ( empty( $template_data ) ) {
			return new \WP_Error( 'empty_template', __( 'Template has no elements.', 'emcp-tools' ) );
		}

		// Get the target page data.
		$page_data = $this->data->get_page_data( $post_id );

		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// Reassign IDs to prevent collisions.
		$template_data = $this->data->reassign_ids( $template_data );
		$count         = $this->data->count_elements( $template_data );

		// Insert template elements.
		if ( ! empty( $parent_id ) ) {
			// Insert each template element into the parent.
			foreach ( $template_data as $i => $element ) {
				$pos      = ( $position >= 0 ) ? $position + $i : -1;
				$inserted = $this->data->insert_element( $page_data, $parent_id, $element, $pos );

				if ( ! $inserted ) {
					return new \WP_Error(
						'parent_not_found',
						sprintf(
							/* translators: %s: parent element ID */
							__( 'Parent element "%s" not found.', 'emcp-tools' ),
							$parent_id
						)
					);
				}
			}
		} else {
			// Top-level insertion.
			if ( $position < 0 || $position >= count( $page_data ) ) {
				$page_data = array_merge( $page_data, $template_data );
			} else {
				array_splice( $page_data, $position, 0, $template_data );
			}
		}

		$result = $this->data->save_page_data( $post_id, $page_data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'        => true,
			'elements_added' => $count,
		);
	}

	// ── Phase 6: Theme Builder Template Tools ─────────────────────────

	private function register_create_theme_template(): void {
		emcp_tools_register_ability(
			'emcp-tools/create-elementor-theme-template',
			array(
				'label'               => __( 'Create Theme Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Creates a new Elementor Pro theme builder template (header, footer, single, archive, 404, etc.).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create_theme_template' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SITEWIDE_TEMPLATE_PERMISSI ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'title'         => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Template title.', 'emcp-tools' ),
						),
						self::STR_TEMPLATE_TYPE => array(
							'type'        => 'string',
							'enum'        => array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'loop-item' ),
							self::STR_DESCRIPTION => __( 'Theme template type.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'title', self::STR_TEMPLATE_TYPE ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'  => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'edit_url' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_create_theme_template( $input ) {
		$title         = sanitize_text_field( $input['title'] ?? '' );
		$template_type = sanitize_key( $input[self::STR_TEMPLATE_TYPE] ?? '' );
		$authorization = $this->authorize_sitewide_template();
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}

		if ( empty( $title ) || empty( $template_type ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'title and template_type are required.', 'emcp-tools' ) );
		}
		if ( ! in_array( $template_type, array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'loop-item' ), true ) ) {
			return new \WP_Error( 'invalid_template_type', __( 'Invalid theme template type.', 'emcp-tools' ) );
		}

		// Create the template post.
		$post_id = wp_insert_post(
			array(
				self::STR_POST_TITLE  => $title,
				self::STR_POST_STATUS => 'publish',
				'post_type'   => self::STR_ELEMENTOR_LIBRARY,
				self::STR_META_INPUT  => array(
					self::STR_ELEMENTOR_EDIT_MODE     => 'builder',
					self::STR_ELEMENTOR_TEMPLATE_TYPE => $template_type,
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		wp_set_object_terms( $post_id, $template_type, self::STR_ELEMENTOR_LIBRARY_TYPE );

		// Initialize with empty Elementor data.
		$this->data->save_page_data( $post_id, array() );

		return array(
			'post_id'  => $post_id,
			'title'    => $title,
			'edit_url' => admin_url( "post.php?post={$post_id}&action=elementor" ),
		);
	}

	private function register_set_template_conditions(): void {
		emcp_tools_register_ability(
			'emcp-tools/set-elementor-template-conditions',
			array(
				'label'               => __( 'Set Template Conditions', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Sets display conditions for a theme builder template (e.g., Entire Site, specific pages, post types).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_set_template_conditions' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SITEWIDE_TEMPLATE_PERMISSI ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'    => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The template post ID.', 'emcp-tools' ),
						),
						self::STR_CONDITIONS => array(
							'type'        => 'array',
							self::STR_DESCRIPTION => __( 'Array of condition rules. Each is an array like ["include", "general"] for Entire Site, or ["include", "singular", "post"] for all posts.', 'emcp-tools' ),
							'items'       => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
					'required'   => array( 'post_id', self::STR_CONDITIONS ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_set_template_conditions( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$conditions = $input[self::STR_CONDITIONS] ?? array();

		if ( ! $post_id || empty( $conditions ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id and conditions are required.', 'emcp-tools' ) );
		}
		$authorization = $this->authorize_sitewide_template( $post_id );
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}
		$post = get_post( $post_id );
		if ( ! $post || self::STR_ELEMENTOR_LIBRARY !== $post->post_type ) {
			return new \WP_Error( 'invalid_template', __( 'post_id must reference an Elementor template.', 'emcp-tools' ) );
		}

		$result = $this->save_elementor_conditions( $post_id, $conditions );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'    => true,
			self::STR_CONDITIONS => $result,
		);
	}

	/**
	 * Saves theme-builder / display conditions the same way Elementor's own UI
	 * does: through the conditions manager, which writes the
	 * '_elementor_conditions' meta AND *regenerates* the location cache. Falls
	 * back to a plain meta-write (without nuking the global cache) when the Pro
	 * conditions manager isn't available.
	 *
	 * The previous approach — update_post_meta() + delete_option() on the global
	 * 'elementor_pro_theme_builder_conditions' cache — invalidated EVERY
	 * template's location without rebuilding it, so setting conditions on one
	 * template silently broke unrelated headers/footers until a full rebuild.
	 * (GitHub #38)
	 *
	 * @since 2.1.0
	 *
	 * @param int   $post_id    Template/popup post ID.
	 * @param array $conditions Conditions as arrays of parts (e.g.
	 *                          ['include','singular','post']) or slash strings.
	 * @return array|\WP_Error Normalized conditions on success, WP_Error on failure.
	 */
	private function save_elementor_conditions( int $post_id, array $conditions ) {
		$normalized = array();
		foreach ( $conditions as $condition ) {
			if ( is_string( $condition ) ) {
				$normalized[] = explode( '/', $condition );
			} elseif ( is_array( $condition ) ) {
				$normalized[] = array_values( $condition );
			}
		}

		if ( class_exists( '\ElementorPro\Plugin' ) ) {
			$theme_builder = \ElementorPro\Plugin::instance()->modules_manager->get_modules( 'theme-builder' );
			if ( $theme_builder && method_exists( $theme_builder, 'get_conditions_manager' ) ) {
				$manager = $theme_builder->get_conditions_manager();
				if ( $manager && method_exists( $manager, 'save_conditions' ) ) {
					$saved = $manager->save_conditions( $post_id, $normalized );
					if ( ! $saved ) {
						return new \WP_Error( 'conditions_save', __( 'Elementor could not save those conditions. Make sure post_id is an Elementor template.', 'emcp-tools' ) );
					}
					return $normalized;
				}
			}
		}

		// Fallback: Elementor's slash format, without deleting the global cache.
		$formatted = array();
		foreach ( $normalized as $parts ) {
			$formatted[] = rtrim( implode( '/', $parts ), '/' );
		}
		update_post_meta( $post_id, '_elementor_conditions', $formatted );

		return $normalized;
	}

	// ── Phase 6: Dynamic Tags ─────────────────────────────────────────

	private function register_list_dynamic_tags(): void {
		emcp_tools_register_ability(
			'emcp-tools/list-dynamic-tags',
			array(
				'label'               => __( 'List Dynamic Tags', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists all available Elementor Pro dynamic tags with their names, groups, and categories.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_dynamic_tags' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_EDIT_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'group' => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Filter by tag group (e.g., "post", "site", "author", "media", "action", "woocommerce"). Omit for all.', 'emcp-tools' ),
						),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'tags'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'count' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_list_dynamic_tags( $input ) {
		$filter_group = sanitize_text_field( $input['group'] ?? '' );

		$dynamic_tags_manager = \Elementor\Plugin::instance()->dynamic_tags;
		if ( ! $dynamic_tags_manager ) {
			return new \WP_Error( 'no_dynamic_tags', __( 'Dynamic tags manager not available.', 'emcp-tools' ) );
		}

		$tags_info = $dynamic_tags_manager->get_tags();
		$tags      = array();

		foreach ( $tags_info as $tag_name => $tag_info ) {
			if ( ! is_array( $tag_info ) || empty( $tag_info['instance'] ) ) {
				continue;
			}

			$tag_instance = $tag_info['instance'];
			$group        = method_exists( $tag_instance, 'get_group' ) ? $tag_instance->get_group() : '';

			if ( ! empty( $filter_group ) && $group !== $filter_group ) {
				continue;
			}

			$tags[] = array(
				'name'       => $tag_name,
				'title'      => method_exists( $tag_instance, 'get_title' ) ? $tag_instance->get_title() : $tag_name,
				'group'      => $group,
				'categories' => method_exists( $tag_instance, 'get_categories' ) ? $tag_instance->get_categories() : array(),
			);
		}

		return array(
			'tags'  => $tags,
			'count' => count( $tags ),
		);
	}

	private function register_set_dynamic_tag(): void {
		emcp_tools_register_ability(
			'emcp-tools/set-dynamic-tag',
			array(
				'label'               => __( 'Set Dynamic Tag', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Sets a dynamic tag on a specific setting of an element. This makes the setting value dynamic (e.g., title becomes post title).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_set_dynamic_tag' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_EDIT_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'     => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The page/post ID.', 'emcp-tools' ),
						),
						self::STR_ELEMENT_ID  => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'The element ID to modify.', 'emcp-tools' ),
						),
						self::STR_SETTING_KEY => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'The setting key to make dynamic (e.g., "title", "url", "image").', 'emcp-tools' ),
						),
						'tag_name'    => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'The dynamic tag name (e.g., "post-title", "site-title", "post-featured-image").', 'emcp-tools' ),
						),
						'tag_settings' => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'Optional settings for the dynamic tag.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id', self::STR_ELEMENT_ID, self::STR_SETTING_KEY, 'tag_name' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_set_dynamic_tag( $input ) {
		$post_id      = absint( $input['post_id'] ?? 0 );
		$element_id   = sanitize_text_field( $input[self::STR_ELEMENT_ID] ?? '' );
		$setting_key  = sanitize_text_field( $input[self::STR_SETTING_KEY] ?? '' );
		$tag_name     = sanitize_text_field( $input['tag_name'] ?? '' );
		$tag_settings = $input['tag_settings'] ?? array();

		if ( ! $post_id || empty( $element_id ) || empty( $setting_key ) || empty( $tag_name ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id, element_id, setting_key, and tag_name are required.', 'emcp-tools' ) );
		}

		$page_data = $this->data->get_page_data( $post_id );
		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// Find the element to read its current __dynamic__ settings.
		$element = $this->data->find_element_by_id( $page_data, $element_id );
		if ( null === $element ) {
			return new \WP_Error( 'element_not_found', __( 'Element not found.', 'emcp-tools' ) );
		}

		// Build the dynamic tag value in Elementor's format.
		$tag_id  = wp_rand( 1000000, 9999999 );
		$encoded = '[elementor-tag id="' . $tag_id . '" name="' . $tag_name . '" settings="' . urlencode( wp_json_encode( $tag_settings, JSON_FORCE_OBJECT ) ) . '"]';

		// Merge with existing __dynamic__ settings.
		$dynamic = $element['settings']['__dynamic__'] ?? array();
		$dynamic[ $setting_key ] = $encoded;

		// Use update_element_settings to write back (operates by reference on $page_data).
		$updated = $this->data->update_element_settings( $page_data, $element_id, array( '__dynamic__' => $dynamic ) );
		if ( ! $updated ) {
			return new \WP_Error( 'update_failed', __( 'Failed to update element settings.', 'emcp-tools' ) );
		}

		$result = $this->data->save_page_data( $post_id, $page_data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'success' => true );
	}

	// ── Phase 6: Popup Builder ────────────────────────────────────────

	private function register_create_popup(): void {
		emcp_tools_register_ability(
			'emcp-tools/create-popup',
			array(
				'label'               => __( 'Create Popup', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Creates a new Elementor Pro popup template.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create_popup' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SITEWIDE_TEMPLATE_PERMISSI ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'title' => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Popup title.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'title' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'  => array( 'type' => 'integer' ),
						'title'    => array( 'type' => 'string' ),
						'edit_url' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_create_popup( $input ) {
		$title = sanitize_text_field( $input['title'] ?? '' );
		$authorization = $this->authorize_sitewide_template();
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}

		if ( empty( $title ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'title is required.', 'emcp-tools' ) );
		}

		$post_id = wp_insert_post(
			array(
				self::STR_POST_TITLE  => $title,
				self::STR_POST_STATUS => 'publish',
				'post_type'   => self::STR_ELEMENTOR_LIBRARY,
				self::STR_META_INPUT  => array(
					self::STR_ELEMENTOR_EDIT_MODE     => 'builder',
					self::STR_ELEMENTOR_TEMPLATE_TYPE => 'popup',
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->data->save_page_data( $post_id, array() );
		// Elementor's document save can normalize an empty library document to
		// its current default type. Assert the requested popup type afterwards so
		// subsequent settings writes cannot be redirected to another template.
		update_post_meta( $post_id, self::STR_ELEMENTOR_TEMPLATE_TYPE, 'popup' );
		wp_set_object_terms( $post_id, 'popup', self::STR_ELEMENTOR_LIBRARY_TYPE );

		return array(
			'post_id'  => $post_id,
			'title'    => $title,
			'edit_url' => admin_url( "post.php?post={$post_id}&action=elementor" ),
		);
	}

	private function register_set_popup_settings(): void {
		emcp_tools_register_ability(
			'emcp-tools/set-popup-settings',
			array(
				'label'               => __( 'Set Popup Settings', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Configures popup triggers, timing, and display conditions for an Elementor Pro popup.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_set_popup_settings' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SITEWIDE_TEMPLATE_PERMISSI ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'    => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The popup post ID.', 'emcp-tools' ),
						),
						'triggers'   => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'Trigger settings: { "on_page_load": {"enabled": true, "delay": 3}, "on_scroll": {"enabled": true, "direction": "down", "offset": 50}, "on_click": {"enabled": true, "times": 1}, "on_exit_intent": {"enabled": true}, "on_inactivity": {"enabled": true, "time": 30} }.', 'emcp-tools' ),
						),
						self::STR_CONDITIONS => array(
							'type'        => 'array',
							self::STR_DESCRIPTION => __( 'Display conditions, same format as set-elementor-template-conditions.', 'emcp-tools' ),
							'items'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						),
						'timing'     => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'Timing rules: { "devices": ["desktop","tablet","mobile"], "show_after_x_page_views": 0, "show_after_x_sessions": 0, "show_up_to_x_times": 0, "url_contains": "", "url_not_contains": "" }.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success' => array( 'type' => 'boolean' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_set_popup_settings( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$triggers   = $input['triggers'] ?? null;
		$conditions = $input[self::STR_CONDITIONS] ?? null;
		$timing     = $input['timing'] ?? null;

		if ( ! $post_id ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id is required.', 'emcp-tools' ) );
		}
		$authorization = $this->authorize_sitewide_template( $post_id );
		if ( is_wp_error( $authorization ) ) {
			return $authorization;
		}
		$post = get_post( $post_id );
		if ( ! $post || self::STR_ELEMENTOR_LIBRARY !== $post->post_type || 'popup' !== get_post_meta( $post_id, self::STR_ELEMENTOR_TEMPLATE_TYPE, true ) ) {
			return new \WP_Error( 'invalid_popup', __( 'post_id must reference an Elementor popup.', 'emcp-tools' ) );
		}

		// Elementor Pro stores popup settings in post meta.
		if ( null !== $triggers ) {
			update_post_meta( $post_id, '_elementor_popup_triggers', $triggers );
		}

		if ( null !== $conditions && is_array( $conditions ) ) {
			// Same conditions-cache-safe path as set-elementor-template-conditions (#38).
			$result = $this->save_elementor_conditions( $post_id, $conditions );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( null !== $timing ) {
			update_post_meta( $post_id, '_elementor_popup_timing', $timing );
		}

		return array( 'success' => true );
	}
}
