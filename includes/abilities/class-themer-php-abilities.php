<?php
/**
 * EMCP Themer PHP-Template MCP abilities — 5 tools.
 *
 * AI authors + validates DRAFT PHP templates; there is intentionally no attach
 * tool — a human selects a template in the Themer metabox (the execution gate).
 * Writes need manage_options + unfiltered_html; reads need manage_options.
 *
 * @package EMCP_Tools
 * @since   3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @since 3.1.0
 */
class EMCP_Tools_Themer_PHP_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_WRITE_PERMISSION = 'check_write_permission';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_TEMPLATE_ID = 'template_id';
    /** @var string[] */
	private $ability_names = array();

	/** @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_create();
		$this->register_list();
		$this->register_get();
		$this->register_update();
		$this->register_delete();
	}

	/** @param array|null $input @return bool */
	public function check_write_permission( $input = null ): bool {
		return EMCP_Tools_Themer_PHP_Store::can_edit() && ! EMCP_Tools_Themer_CPT::excluded( get_current_user_id() );
	}

	/** @param array|null $input @return bool */
	public function check_read_permission( $input = null ): bool {
		return EMCP_Tools_Themer_PHP_Store::can_read() && ! EMCP_Tools_Themer_CPT::excluded( get_current_user_id() );
	}

	/** Normalize a store result (array|WP_Error) to a tool payload. */
	private function payload( $result ): array {
		if ( is_wp_error( $result ) ) {
			return array( 'error' => $result->get_error_message() );
		}
		return is_array( $result ) ? $result : array( 'error' => __( 'Unexpected result.', 'emcp-tools' ) );
	}

	// ---- create ------------------------------------------------------------

	private function register_create(): void {
		$this->ability_names[] = 'emcp-tools/create-theme-php-template';
		emcp_tools_register_ability(
			'emcp-tools/create-theme-php-template',
			array(
				'label'               => __( 'Create Theme PHP Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Create a DRAFT PHP template for a Themer region (header|footer|single|archive|any). Emit markup with echo/heredoc, a closing PHP tag is not allowed. Validated; critical constructs (code execution, shell, file loading, network, file writes) are rejected. Never runs until a human selects it in a template metabox.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_WRITE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'title' => array( 'type' => 'string' ),
						'code'  => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'PHP body. echo markup; no closing tag; the WordPress loop + template tags are available.', 'emcp-tools' ) ),
						'type'  => array( 'type' => 'string', 'enum' => array( 'header', 'footer', 'single', 'archive', 'any' ) ),
					),
					'required'   => array( 'code', 'type' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/** @param array $input @return array */
	public function execute_create( $input ): array {
		return $this->payload( EMCP_Tools_Themer_PHP_Store::create_draft( array(
			'title' => isset( $input['title'] ) ? (string) $input['title'] : '',
			'code'  => isset( $input['code'] ) ? (string) $input['code'] : '',
			'type'  => isset( $input['type'] ) ? (string) $input['type'] : 'any',
		) ) );
	}

	// ---- list --------------------------------------------------------------

	private function register_list(): void {
		$this->ability_names[] = 'emcp-tools/list-theme-php-templates';
		emcp_tools_register_ability(
			'emcp-tools/list-theme-php-templates',
			array(
				'label'               => __( 'List Theme PHP Templates', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'List draft PHP templates (id, title, type, compiled state, last error). Optional type filter.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_read_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'type' => array( 'type' => 'string' ) ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'templates' => array( 'type' => 'array' ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/** @param array $input @return array */
	public function execute_list( $input ): array {
		$type = isset( $input['type'] ) ? (string) $input['type'] : '';
		return array( 'templates' => EMCP_Tools_Themer_PHP_Store::list_templates( $type ) );
	}

	// ---- get ---------------------------------------------------------------

	private function register_get(): void {
		$this->ability_names[] = 'emcp-tools/get-theme-php-template';
		emcp_tools_register_ability(
			'emcp-tools/get-theme-php-template',
			array(
				'label'               => __( 'Get Theme PHP Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Return one PHP template: code, type, compiled state, and validation report.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_get' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_read_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( self::STR_TEMPLATE_ID => array( 'type' => 'integer' ) ),
					'required'   => array( self::STR_TEMPLATE_ID ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/** @param array $input @return array */
	public function execute_get( $input ): array {
		return $this->payload( EMCP_Tools_Themer_PHP_Store::get( absint( $input[self::STR_TEMPLATE_ID] ?? 0 ) ) );
	}

	// ---- update ------------------------------------------------------------

	private function register_update(): void {
		$this->ability_names[] = 'emcp-tools/update-theme-php-template';
		emcp_tools_register_ability(
			'emcp-tools/update-theme-php-template',
			array(
				'label'               => __( 'Update Theme PHP Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Update a PHP template title/code/type; re-validates. If compiled (attached), recompiles from the new code.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_WRITE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_TEMPLATE_ID => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
						'code'        => array( 'type' => 'string' ),
						'type'        => array( 'type' => 'string', 'enum' => array( 'header', 'footer', 'single', 'archive', 'any' ) ),
					),
					'required'   => array( self::STR_TEMPLATE_ID ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/** @param array $input @return array */
	public function execute_update( $input ): array {
		$id   = absint( $input[self::STR_TEMPLATE_ID] ?? 0 );
		$args = array();
		foreach ( array( 'title', 'code', 'type' ) as $k ) {
			if ( array_key_exists( $k, $input ) ) {
				$args[ $k ] = (string) $input[ $k ];
			}
		}
		return $this->payload( EMCP_Tools_Themer_PHP_Store::update( $id, $args ) );
	}

	// ---- delete ------------------------------------------------------------

	private function register_delete(): void {
		$this->ability_names[] = 'emcp-tools/delete-theme-php-template';
		emcp_tools_register_ability(
			'emcp-tools/delete-theme-php-template',
			array(
				'label'               => __( 'Delete Theme PHP Template', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Delete a PHP template and its sandbox file.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_delete' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_WRITE_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( self::STR_TEMPLATE_ID => array( 'type' => 'integer' ) ),
					'required'   => array( self::STR_TEMPLATE_ID ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => true, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/** @param array $input @return array */
	public function execute_delete( $input ): array {
		return $this->payload( EMCP_Tools_Themer_PHP_Store::delete( absint( $input[self::STR_TEMPLATE_ID] ?? 0 ) ) );
	}
}
