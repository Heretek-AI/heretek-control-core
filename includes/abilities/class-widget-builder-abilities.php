<?php
/**
 * Widget Builder MCP abilities — let AI agents generate custom Elementor widgets.
 *
 * Eight Pro-gated tools. The agent submits a structured spec; the plugin-owned
 * generator (never the agent) compiles it into a Widget_Base subclass stored in
 * an isolated uploads sandbox and loaded into Elementor. See:
 *   - EMCP_Tools_Widget_Generator (spec → PHP)
 *   - EMCP_Tools_Widget_Store     (CPT + sandbox + manifest)
 *   - EMCP_Tools_Widget_Loader    (manifest-driven safe load)
 *
 * All tools self-guard on Pro access (get_ability_names()/register() are no-ops
 * without a license) so they never enter the MCP surface on free sites.
 *
 * @package EMCP_Tools
 * @since   1.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the widget-builder abilities.
 *
 * @since 1.9.0
 */
class EMCP_Tools_Widget_Builder_Abilities {

	private const STR_EMCP_TOOLS_LIST_CONTROL_TYPES = 'emcp-tools/list-control-types';
    private const STR_EMCP_TOOLS_VALIDATE_WIDGET_SPEC = 'emcp-tools/validate-widget-spec';
    private const STR_EMCP_TOOLS_CREATE_CUSTOM_WIDGET = 'emcp-tools/create-custom-widget';
    private const STR_EMCP_TOOLS_UPDATE_CUSTOM_WIDGET = 'emcp-tools/update-custom-widget';
    private const STR_EMCP_TOOLS_GET_CUSTOM_WIDGET = 'emcp-tools/get-custom-widget';
    private const STR_EMCP_TOOLS_LIST_CUSTOM_WIDGETS = 'emcp-tools/list-custom-widgets';
    private const STR_EMCP_TOOLS_SET_WIDGET_STATUS = 'emcp-tools/set-widget-status';
    private const STR_EMCP_TOOLS_DELETE_CUSTOM_WIDGET = 'emcp-tools/delete-custom-widget';
    private const STR_DESCRIPTION = 'description';
    private const STR_PROPERTIES = 'properties';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_CHECK_WRITE_PERMISSION = 'check_write_permission';
    private const STR_MISSING_PARAMS = 'missing_params';
    private const STR_CHECK_MANAGE_PERMISSION = 'check_manage_permission';
    /**
	 * Registered ability names.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Whether these tools should register/run (Pro gate).
	 *
	 * @since 1.9.0
	 *
	 * @return bool
	 */
	private function has_access(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	/**
	 * Ability names (empty on free sites).
	 *
	 * @since 1.9.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		if ( ! $this->has_access() ) {
			return array();
		}
		return array(
			self::STR_EMCP_TOOLS_LIST_CONTROL_TYPES,
			self::STR_EMCP_TOOLS_VALIDATE_WIDGET_SPEC,
			self::STR_EMCP_TOOLS_CREATE_CUSTOM_WIDGET,
			self::STR_EMCP_TOOLS_UPDATE_CUSTOM_WIDGET,
			self::STR_EMCP_TOOLS_GET_CUSTOM_WIDGET,
			self::STR_EMCP_TOOLS_LIST_CUSTOM_WIDGETS,
			self::STR_EMCP_TOOLS_SET_WIDGET_STATUS,
			self::STR_EMCP_TOOLS_DELETE_CUSTOM_WIDGET,
		);
	}

	/**
	 * Registers all abilities (Pro only).
	 *
	 * @since 1.9.0
	 */
	public function register(): void {
		if ( ! $this->has_access() ) {
			return;
		}
		$this->register_list_control_types();
		$this->register_validate_widget_spec();
		$this->register_create_custom_widget();
		$this->register_update_custom_widget();
		$this->register_get_custom_widget();
		$this->register_list_custom_widgets();
		$this->register_set_widget_status();
		$this->register_delete_custom_widget();
	}

	// -------------------------------------------------------------------------
	// Permissions
	// -------------------------------------------------------------------------

	/**
	 * Read permission (discovery/validation).
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return $this->has_access() && current_user_can( 'edit_posts' );
	}

	/**
	 * Manage permission (list/get).
	 *
	 * @return bool
	 */
	public function check_manage_permission(): bool {
		return $this->has_access() && current_user_can( 'manage_options' );
	}

	/**
	 * Write permission (create/update/activate). Mirrors the code-snippet bar:
	 * manage_options + unfiltered_html.
	 *
	 * @return bool
	 */
	public function check_write_permission(): bool {
		return $this->has_access() && current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	// -------------------------------------------------------------------------
	// Shared schema fragments
	// -------------------------------------------------------------------------

	/**
	 * JSON-schema fragment describing a widget spec.
	 *
	 * @return array
	 */
	private function spec_schema(): array {
		return array(
			'type'        => 'object',
			self::STR_DESCRIPTION => __( 'Widget definition. Call list-control-types first for the supported control types and template syntax.', 'emcp-tools' ),
			self::STR_PROPERTIES  => array(
				'meta'          => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'title'    => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Widget display title (required).', 'emcp-tools' ),
						),
						'name'     => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Optional machine-name hint (a unique name is assigned automatically).', 'emcp-tools' ),
						),
						'icon'     => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Elementor icon class, e.g. eicon-price-table.', 'emcp-tools' ),
						),
						'keywords' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							self::STR_DESCRIPTION => __( 'Search keywords for the widget panel.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'title' ),
				),
				'sections'      => array(
					'type'        => 'array',
					self::STR_DESCRIPTION => __( 'Control sections, grouped into Content/Style/Advanced tabs.', 'emcp-tools' ),
					'items'       => array(
						'type'       => 'object',
						self::STR_PROPERTIES => array(
							'id'       => array( 'type' => 'string' ),
							'label'    => array( 'type' => 'string' ),
							'tab'      => array(
								'type'        => 'string',
								'enum'        => array( 'content', 'style', 'advanced' ),
								self::STR_DESCRIPTION => __( 'Which panel tab the section appears under.', 'emcp-tools' ),
							),
							'controls' => array(
								'type'        => 'array',
								self::STR_DESCRIPTION => __( 'Controls in this section. Each: { name, type, label, default?, options?, fields? }. See list-control-types.', 'emcp-tools' ),
								'items'       => array( 'type' => 'object' ),
							),
						),
						'required'   => array( 'id', 'controls' ),
					),
				),
				'html_template' => array(
					'type'        => 'string',
					self::STR_DESCRIPTION => __( 'HTML using {{control_name}} placeholders, {{#if name}}…{{/if}}, and {{#each repeater}}…{{/each}}. Values are escaped automatically by control type.', 'emcp-tools' ),
				),
				'styles'        => array(
					'type'        => 'string',
					self::STR_DESCRIPTION => __( 'Optional base CSS for the widget, served as its own style.css and enqueued only when the widget is on the page. Scope rules with your own class names (e.g. .my-card). Prefer control "selectors" for buyer-editable styles.', 'emcp-tools' ),
				),
				'scripts'       => array(
					'type'        => 'string',
					self::STR_DESCRIPTION => __( 'Optional front-end JavaScript, served as its own script.js (jQuery available) and enqueued only when the widget is on the page. Runs once per page load — scope DOM queries to your class names and guard against multiple instances.', 'emcp-tools' ),
				),
			),
			'required'    => array( 'meta', 'sections', 'html_template' ),
		);
	}

	/**
	 * Output-schema fragment for a widget summary.
	 *
	 * @return array
	 */
	private function summary_schema(): array {
		return array(
			'type'       => 'object',
			self::STR_PROPERTIES => array(
				'widget_id'   => array( 'type' => 'integer' ),
				'title'       => array( 'type' => 'string' ),
				'widget_name' => array( 'type' => 'string' ),
				'class_name'  => array( 'type' => 'string' ),
				'status'      => array( 'type' => 'string' ),
				'last_error'  => array( 'type' => 'string' ),
				'updated'     => array( 'type' => 'string' ),
			),
		);
	}

	// -------------------------------------------------------------------------
	// list-control-types
	// -------------------------------------------------------------------------

	/**
	 * Registers list-control-types.
	 *
	 * @since 1.9.0
	 */
	private function register_list_control_types(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_LIST_CONTROL_TYPES;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_LIST_CONTROL_TYPES,
			array(
				'label'               => __( 'List Widget Control Types', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Returns the control types and template syntax supported by the widget builder, so you can construct a valid widget spec.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_control_types' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_read_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'control_types'   => array( 'type' => 'array' ),
						'template_syntax' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes list-control-types.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_list_control_types( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$out = array();
		foreach ( EMCP_Tools_Widget_Generator::control_types() as $type => $meta ) {
			$out[] = array(
				'type'        => $type,
				'has_value'   => (bool) $meta['value'],
				'group'       => $meta['group'],
				self::STR_DESCRIPTION => $meta['desc'],
			);
		}
		return array(
			'control_types'   => $out,
			'template_syntax' => __( 'Use {{control_name}} to output a control value (auto-escaped by type), {{#if name}}…{{/if}} for conditionals (switcher value is "yes"), and {{#each repeater_name}}…{{/each}} to loop a repeater (reference its fields by name inside). Style controls with "selectors": { "{{WRAPPER}} .my-el": "color: {{VALUE}};" }.', 'emcp-tools' ),
		);
	}

	// -------------------------------------------------------------------------
	// validate-widget-spec
	// -------------------------------------------------------------------------

	/**
	 * Registers validate-widget-spec.
	 *
	 * @since 1.9.0
	 */
	private function register_validate_widget_spec(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_VALIDATE_WIDGET_SPEC;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_VALIDATE_WIDGET_SPEC,
			array(
				'label'               => __( 'Validate Widget Spec', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Validates a widget spec and dry-runs the code generator without saving anything. Returns whether it is valid and any error.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_validate_widget_spec' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_read_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'spec' => $this->spec_schema() ),
					'required'   => array( 'spec' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'valid' => array( 'type' => 'boolean' ),
						'error' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes validate-widget-spec.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_validate_widget_spec( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$spec = isset( $input['spec'] ) && is_array( $input['spec'] ) ? $input['spec'] : array();

		$valid = EMCP_Tools_Widget_Generator::validate_spec( $spec );
		if ( is_wp_error( $valid ) ) {
			return array( 'valid' => false, 'error' => $valid->get_error_message() );
		}
		// Dry-run the generator (token lint) without persisting.
		$php = EMCP_Tools_Widget_Generator::generate( $spec, 'EMCP_Widget_Preview', 'emcp_custom_preview' );
		if ( is_wp_error( $php ) ) {
			return array( 'valid' => false, 'error' => $php->get_error_message() );
		}
		return array( 'valid' => true, 'error' => '' );
	}

	// -------------------------------------------------------------------------
	// create-custom-widget
	// -------------------------------------------------------------------------

	/**
	 * Registers create-custom-widget.
	 *
	 * @since 1.9.0
	 */
	private function register_create_custom_widget(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_CREATE_CUSTOM_WIDGET;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_CREATE_CUSTOM_WIDGET,
			array(
				'label'               => __( 'Create Custom Widget', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Generates a custom Elementor widget from a spec, stores it in an isolated sandbox, and activates it so it appears in the Elementor panel under "Custom (EMCP)". Use the returned widget_name with add-free-widget to place it on a page.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create_custom_widget' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_WRITE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'spec'     => $this->spec_schema(),
						'activate' => array(
							'type'        => 'boolean',
							self::STR_DESCRIPTION => __( 'Activate immediately (default true). If false, the widget is created inactive.', 'emcp-tools' ),
						),
					),
					'required'   => array( 'spec' ),
				),
				self::STR_OUTPUT_SCHEMA       => $this->summary_schema(),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes create-custom-widget.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_create_custom_widget( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$spec = isset( $input['spec'] ) && is_array( $input['spec'] ) ? $input['spec'] : array();
		$activate = ! isset( $input['activate'] ) || ! empty( $input['activate'] );
		return EMCP_Tools_Widget_Store::create( $spec, $activate );
	}

	// -------------------------------------------------------------------------
	// update-custom-widget
	// -------------------------------------------------------------------------

	/**
	 * Registers update-custom-widget.
	 *
	 * @since 1.9.0
	 */
	private function register_update_custom_widget(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_UPDATE_CUSTOM_WIDGET;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_UPDATE_CUSTOM_WIDGET,
			array(
				'label'               => __( 'Update Custom Widget', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Replaces a custom widget\'s spec and regenerates its code in place.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update_custom_widget' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_WRITE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'widget_id' => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The widget post ID returned by create/list.', 'emcp-tools' ),
						),
						'spec'      => $this->spec_schema(),
					),
					'required'   => array( 'widget_id', 'spec' ),
				),
				self::STR_OUTPUT_SCHEMA       => $this->summary_schema(),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes update-custom-widget.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_update_custom_widget( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$widget_id = absint( $input['widget_id'] ?? 0 );
		$spec      = isset( $input['spec'] ) && is_array( $input['spec'] ) ? $input['spec'] : array();
		if ( ! $widget_id ) {
			return new WP_Error( self::STR_MISSING_PARAMS, __( 'widget_id is required.', 'emcp-tools' ) );
		}
		return EMCP_Tools_Widget_Store::update( $widget_id, $spec );
	}

	// -------------------------------------------------------------------------
	// get-custom-widget
	// -------------------------------------------------------------------------

	/**
	 * Registers get-custom-widget.
	 *
	 * @since 1.9.0
	 */
	private function register_get_custom_widget(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_GET_CUSTOM_WIDGET;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_GET_CUSTOM_WIDGET,
			array(
				'label'               => __( 'Get Custom Widget', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Returns a custom widget\'s spec, generated PHP, status, and any last error.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_get_custom_widget' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'widget_id' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'widget_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'widget'        => $this->summary_schema(),
						'spec'          => array( 'type' => 'object' ),
						'generated_php' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes get-custom-widget.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_get_custom_widget( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$widget_id = absint( $input['widget_id'] ?? 0 );
		$summary   = EMCP_Tools_Widget_Store::summary( $widget_id );
		if ( is_wp_error( $summary ) ) {
			return $summary;
		}
		return array(
			'widget'        => $summary,
			'spec'          => EMCP_Tools_Widget_Store::get_spec( $widget_id ) ?? array(),
			'generated_php' => EMCP_Tools_Widget_Store::get_php( $widget_id ),
		);
	}

	// -------------------------------------------------------------------------
	// list-custom-widgets
	// -------------------------------------------------------------------------

	/**
	 * Registers list-custom-widgets.
	 *
	 * @since 1.9.0
	 */
	private function register_list_custom_widgets(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_LIST_CUSTOM_WIDGETS;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_LIST_CUSTOM_WIDGETS,
			array(
				'label'               => __( 'List Custom Widgets', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists all custom widgets generated by the widget builder, with their status.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_custom_widgets' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'status' => array(
							'type'        => 'string',
							'enum'        => array( 'active', 'draft', 'any' ),
							self::STR_DESCRIPTION => __( 'Filter by status. Default: any.', 'emcp-tools' ),
						),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'widgets' => array( 'type' => 'array', 'items' => $this->summary_schema() ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes list-custom-widgets.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_list_custom_widgets( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'any';
		if ( ! in_array( $status, array( 'active', 'draft', 'any' ), true ) ) {
			$status = 'any';
		}
		return array( 'widgets' => EMCP_Tools_Widget_Store::list_widgets( $status ) );
	}

	// -------------------------------------------------------------------------
	// set-widget-status
	// -------------------------------------------------------------------------

	/**
	 * Registers set-widget-status.
	 *
	 * @since 1.9.0
	 */
	private function register_set_widget_status(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_SET_WIDGET_STATUS;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_SET_WIDGET_STATUS,
			array(
				'label'               => __( 'Set Widget Status', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Activates (loads into Elementor) or deactivates a custom widget.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_set_widget_status' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_WRITE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'widget_id' => array( 'type' => 'integer' ),
						'status'    => array(
							'type' => 'string',
							'enum' => array( 'active', 'draft' ),
						),
					),
					'required'   => array( 'widget_id', 'status' ),
				),
				self::STR_OUTPUT_SCHEMA       => $this->summary_schema(),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes set-widget-status.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_set_widget_status( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$widget_id = absint( $input['widget_id'] ?? 0 );
		$status    = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : '';
		if ( ! $widget_id || ! in_array( $status, array( 'active', 'draft' ), true ) ) {
			return new WP_Error( self::STR_MISSING_PARAMS, __( 'widget_id and a valid status are required.', 'emcp-tools' ) );
		}
		return EMCP_Tools_Widget_Store::set_status( $widget_id, $status );
	}

	// -------------------------------------------------------------------------
	// delete-custom-widget
	// -------------------------------------------------------------------------

	/**
	 * Registers delete-custom-widget.
	 *
	 * @since 1.9.0
	 */
	private function register_delete_custom_widget(): void {
		$this->ability_names[] = self::STR_EMCP_TOOLS_DELETE_CUSTOM_WIDGET;
		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_DELETE_CUSTOM_WIDGET,
			array(
				'label'               => __( 'Delete Custom Widget', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Permanently deletes a custom widget: its record and its sandbox file. Destructive.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_delete_custom_widget' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_MANAGE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'widget_id' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'widget_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success'   => array( 'type' => 'boolean' ),
						'widget_id' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => true, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes delete-custom-widget.
	 *
	 * @param array $input Tool input.
	 * @return array|WP_Error
	 */
	public function execute_delete_custom_widget( $input ) {
		if ( ! $this->has_access() ) {
			return $this->no_license();
		}
		$widget_id = absint( $input['widget_id'] ?? 0 );
		if ( ! $widget_id ) {
			return new WP_Error( self::STR_MISSING_PARAMS, __( 'widget_id is required.', 'emcp-tools' ) );
		}
		return EMCP_Tools_Widget_Store::delete( $widget_id );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Standard no-license error.
	 *
	 * @return WP_Error
	 */
	private function no_license(): WP_Error {
		return new WP_Error( 'no_license', __( 'A valid EMCP Tools Pro license is required to use the widget builder.', 'emcp-tools' ) );
	}
}
