<?php
/**
 * Custom code MCP abilities for Elementor.
 *
 * Registers tools for adding custom CSS, JavaScript, and site-wide
 * code snippets via the MCP Tools for WordPress & Page Builders server.
 *
 * @package EMCP_Tools
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the custom code abilities.
 *
 * @since 1.3.0
 */
class EMCP_Tools_Custom_Code_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_ELEMENT_ID = 'element_id';
    private const STR_CLEAR_CACHE = 'clear_cache';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_MISSING_PARAMS = 'missing_params';
    private const STR_CUSTOM_CSS = 'custom_css';
    private const STR_CHECK_SNIPPET_PERMISSION = 'check_snippet_permission';
    private const STR_BODY_START = 'body_start';
    private const STR_ENSURE_JQUERY = 'ensure_jquery';
    private const STR_SNIPPET_ID = 'snippet_id';
    private const STR_ELEMENTOR_HEAD = 'elementor_head';
    private const STR_ELEMENTOR_BODY_START = 'elementor_body_start';
    private const STR_ELEMENTOR_BODY_END = 'elementor_body_end';
    private const STR_ELEMENTOR_SNIPPET = 'elementor_snippet';
    private const STR_POST_STATUS = 'post_status';
    private const STR_ELEMENTOR_LOCATION = '_elementor_location';
    private const STR_ELEMENTOR_PRIORITY = '_elementor_priority';
    private const STR_ELEMENTOR_EXTRA_OPTIONS = '_elementor_extra_options';
    private const STR_WP_CACHE_DELETE = 'wp_cache_delete';
    private const STR_ELEMENTOR_CODE = '_elementor_code';
    private const STR_PARTIAL_WRITE = 'partial_write';
    /**
	 * @var EMCP_Tools_Data
	 */
	private $data;

	/**
	 * @var EMCP_Tools_Element_Factory
	 */
	private $factory;

	/**
	 * Dynamically built list of ability names.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Constructor.
	 *
	 * @since 1.3.0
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
	 * @since 1.3.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all custom code abilities.
	 *
	 * @since 1.3.0
	 */
	public function register(): void {
		// Custom JS works with free Elementor (uses HTML widget).
		$this->register_add_custom_js();

		// Pro-only tools require Elementor Pro.
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$this->register_add_custom_css();
			$this->register_add_code_snippet();
			$this->register_list_code_snippets();
			$this->register_update_code_snippet();
			$this->register_delete_code_snippet();
		}
	}

	// -------------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------------

	/**
	 * Permission check for page/element editing.
	 *
	 * @since 1.3.0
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
	 * Permission check for injecting raw JavaScript into a page.
	 *
	 * Requires the same per-post edit rights as other page edits PLUS the
	 * unfiltered_html capability, since this tool injects an executable
	 * <script> tag that WordPress would otherwise strip from a user who lacks
	 * unfiltered_html (e.g. non-super-admins on multisite).
	 *
	 * @since 1.9.1
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_js_permission( $input = null ): bool {
		return $this->check_edit_permission( $input ) && current_user_can( 'unfiltered_html' );
	}

	/**
	 * Permission check for creating site-wide code snippets.
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	public function check_snippet_permission(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	/**
	 * Permission check for listing snippets (read-only).
	 *
	 * @since 1.3.0
	 *
	 * @return bool
	 */
	public function check_manage_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------------
	// add-custom-css (Pro only)
	// -------------------------------------------------------------------------

	/**
	 * Registers the add-custom-css ability.
	 *
	 * @since 1.3.0
	 */
	private function register_add_custom_css(): void {
		$this->ability_names[] = 'emcp-tools/add-custom-css';

		emcp_tools_register_ability(
			'emcp-tools/add-custom-css',
			array(
				'label'               => __( 'Add Custom CSS', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Adds custom CSS to a specific element or to the entire page. Requires Elementor Pro. For element-level CSS, use the keyword "selector" as a placeholder for the element\'s CSS wrapper (e.g. "selector .heading { color: red; }" or "selector:hover { transform: scale(1.05); }"). For page-level CSS, omit element_id. Appends to existing CSS by default; set replace=true to overwrite.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_add_custom_css' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_edit_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'    => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The post/page ID.', 'emcp-tools' ),
						),
						self::STR_ELEMENT_ID => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Optional element ID to apply CSS to. If omitted, CSS is applied at the page level.', 'emcp-tools' ),
						),
						'css'        => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'CSS rules to add. Use "selector" as the element wrapper placeholder for element-level CSS.', 'emcp-tools' ),
						),
						'replace'    => array(
							'type'        => 'boolean',
							self::STR_DESCRIPTION => __( 'If true, replaces existing custom CSS instead of appending. Default: false.', 'emcp-tools' ),
						),
						self::STR_CLEAR_CACHE => self::cache_flag(),
					),
					'required'   => array( 'post_id', 'css' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'success' => array( 'type' => 'boolean' ),
						'target'  => array( 'type' => 'string' ),
						'css'     => array( 'type' => 'string' ),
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
	 * Executes the add-custom-css ability.
	 *
	 * @since 1.3.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_add_custom_css( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$element_id = sanitize_text_field( $input[self::STR_ELEMENT_ID] ?? '' );
		$css        = $input['css'] ?? '';
		$replace    = ! empty( $input['replace'] );

		if ( ! $post_id || empty( $css ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id and css are required.', 'emcp-tools' ) );
		}

		// Basic sanitization: strip PHP tags and script tags.
		$css = preg_replace( '/<\?(=|php)(.+?)\?>/is', '', $css );
		$css = preg_replace( '/<script[^>]*>.*?<\/script>/is', '', $css );

		// Neutralize </style>. This CSS is emitted inside a <style> block, which
		// the HTML parser treats as raw text — the ONLY way to break out into
		// live HTML (an XSS vector, e.g. </style><img onerror=...>) is the literal
		// </style> end tag; a bare "<", ">" or even "<img>" is inert without it.
		// We loop so that removing one match can't reconstruct another (e.g.
		// "</sty</stylele>" -> "</style>"). This is bypass-proof and, crucially,
		// preserves ALL valid CSS — child/sibling combinators (> ~ +), media
		// range queries (< >), and content strings. (F-004)
		$previous = null;
		while ( $previous !== $css ) {
			$previous = $css;
			$css      = preg_replace( '#</\s*style#i', '', $css );
		}

		if ( ! empty( $element_id ) ) {
			// Element-level custom CSS.
			$page_data = $this->data->get_page_data( $post_id );

			if ( is_wp_error( $page_data ) ) {
				return $page_data;
			}

			$element = $this->data->find_element_by_id( $page_data, $element_id );

			if ( null === $element ) {
				return new \WP_Error( 'element_not_found', __( 'Element not found.', 'emcp-tools' ) );
			}

			$existing_css = $element['settings'][self::STR_CUSTOM_CSS] ?? '';
			$new_css      = $replace ? $css : trim( $existing_css . "\n" . $css );

			$updated = $this->data->update_element_settings(
				$page_data,
				$element_id,
				array( self::STR_CUSTOM_CSS => $new_css )
			);

			if ( ! $updated ) {
				return new \WP_Error( 'update_failed', __( 'Failed to update element settings.', 'emcp-tools' ) );
			}

			$result = $this->data->save_page_data( $post_id, $page_data );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return self::with_cache( $input, array(
				'success' => true,
				'target'  => 'element:' . $element_id,
				'css'     => $new_css,
			) );
		}

		// Page-level custom CSS.
		$page_settings = $this->data->get_page_settings( $post_id );

		if ( is_wp_error( $page_settings ) ) {
			return $page_settings;
		}

		$existing_css = $page_settings[self::STR_CUSTOM_CSS] ?? '';
		$new_css      = $replace ? $css : trim( $existing_css . "\n" . $css );

		$result = $this->data->save_page_settings(
			$post_id,
			array( self::STR_CUSTOM_CSS => $new_css )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::with_cache( $input, array(
			'success' => true,
			'target'  => 'page:' . $post_id,
			'css'     => $new_css,
		) );
	}

	// -------------------------------------------------------------------------
	// add-custom-js (Free — uses HTML widget)
	// -------------------------------------------------------------------------

	/**
	 * Registers the add-custom-js ability.
	 *
	 * @since 1.3.0
	 */
	private function register_add_custom_js(): void {
		$this->ability_names[] = 'emcp-tools/add-custom-js';

		emcp_tools_register_ability(
			'emcp-tools/add-custom-js',
			array(
				'label'               => __( 'Add Custom JavaScript', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Adds a custom JavaScript snippet to a page by inserting an HTML widget containing a <script> tag. Works with free Elementor (no Pro required). The JS code is automatically wrapped in <script> tags, do NOT include them yourself. Use wrap_dom_ready=true to wrap in a DOMContentLoaded listener. For site-wide JS, use add-code-snippet instead (requires Pro).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_add_custom_js' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_js_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'        => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'The post/page ID.', 'emcp-tools' ),
						),
						'parent_id'      => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Parent container element ID.', 'emcp-tools' ),
						),
						'js'             => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'JavaScript code to inject. Do NOT include <script> tags, they are added automatically.', 'emcp-tools' ),
						),
						'position'       => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'Insert position within parent. -1 = append (default).', 'emcp-tools' ),
						),
						'wrap_dom_ready' => array(
							'type'        => 'boolean',
							self::STR_DESCRIPTION => __( 'Wrap the code in a DOMContentLoaded listener. Default: false.', 'emcp-tools' ),
						),
						self::STR_CLEAR_CACHE => self::cache_flag(),
					),
					'required'   => array( 'post_id', 'parent_id', 'js' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_ELEMENT_ID => array( 'type' => 'string' ),
						'post_id'    => array( 'type' => 'integer' ),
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
	 * Executes the add-custom-js ability.
	 *
	 * @since 1.3.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_add_custom_js( $input ) {
		$post_id        = absint( $input['post_id'] ?? 0 );
		$parent_id      = sanitize_text_field( $input['parent_id'] ?? '' );
		$js             = $input['js'] ?? '';
		$position       = intval( $input['position'] ?? -1 );
		$wrap_dom_ready = ! empty( $input['wrap_dom_ready'] );

		if ( ! $post_id || empty( $parent_id ) || empty( $js ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'post_id, parent_id, and js are required.', 'emcp-tools' ) );
		}

		// Strip any existing script tags the caller may have included.
		$js = preg_replace( '/<\/?script[^>]*>/i', '', $js );

		// Optionally wrap in DOMContentLoaded.
		if ( $wrap_dom_ready ) {
			$js = "document.addEventListener('DOMContentLoaded', function() {\n" . $js . "\n});";
		}

		$html_content = "<script>\n" . $js . "\n</script>";

		$page_data = $this->data->get_page_data( $post_id );

		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		$widget = $this->factory->create_widget( 'html', array( 'html' => $html_content ) );

		$inserted = $this->data->insert_element( $page_data, $parent_id, $widget, $position );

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

		$result = $this->data->save_page_data( $post_id, $page_data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::with_cache( $input, array(
			self::STR_ELEMENT_ID => $widget['id'],
			'post_id'    => $post_id,
		) );
	}

	// -------------------------------------------------------------------------
	// add-code-snippet (Pro only)
	// -------------------------------------------------------------------------

	/**
	 * Registers the add-code-snippet ability.
	 *
	 * @since 1.3.0
	 */
	private function register_add_code_snippet(): void {
		$this->ability_names[] = 'emcp-tools/add-code-snippet';

		emcp_tools_register_ability(
			'emcp-tools/add-code-snippet',
			array(
				'label'               => __( 'Add Code Snippet', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Creates a site-wide Custom Code snippet using Elementor Pro. Injects CSS or JavaScript into the <head>, after <body> open, or before </body> close on ALL pages. Use this for analytics scripts, site-wide CSS overrides, meta tags, or tracking pixels. Requires Elementor Pro and manage_options capability.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_add_code_snippet' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SNIPPET_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'title'         => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'Descriptive title for the snippet (e.g. "Google Analytics", "Global CSS overrides").', 'emcp-tools' ),
						),
						'code'          => array(
							'type'        => 'string',
							self::STR_DESCRIPTION => __( 'The full code to inject. Include <script>, <style>, or <meta> tags as needed.', 'emcp-tools' ),
						),
						'location'      => array(
							'type'        => 'string',
							'enum'        => array( 'head', self::STR_BODY_START, 'body_end' ),
							self::STR_DESCRIPTION => __( 'Where to inject: "head" = <head> tag, "body_start" = after <body>, "body_end" = before </body>. Default: head.', 'emcp-tools' ),
						),
						'priority'      => array(
							'type'        => 'integer',
							self::STR_DESCRIPTION => __( 'Load order priority (1-10, lower = earlier). Default: 1.', 'emcp-tools' ),
						),
						'status'        => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft' ),
							self::STR_DESCRIPTION => __( 'Post status. "publish" = active immediately. "draft" = saved but not active. Default: publish.', 'emcp-tools' ),
						),
						self::STR_ENSURE_JQUERY => array(
							'type'        => 'boolean',
							self::STR_DESCRIPTION => __( 'If true, ensures jQuery is loaded before this snippet runs. Default: false.', 'emcp-tools' ),
						),
						self::STR_CLEAR_CACHE => self::cache_flag(),
					),
					'required'   => array( 'title', 'code' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_SNIPPET_ID => array( 'type' => 'integer' ),
						'title'      => array( 'type' => 'string' ),
						'location'   => array( 'type' => 'string' ),
						'priority'   => array( 'type' => 'integer' ),
						'status'     => array( 'type' => 'string' ),
						'edit_url'   => array( 'type' => 'string' ),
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
	 * Executes the add-code-snippet ability.
	 *
	 * @since 1.3.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_add_code_snippet( $input ) {
		$title         = sanitize_text_field( $input['title'] ?? '' );
		$code          = $input['code'] ?? '';
		$location_key  = sanitize_key( $input['location'] ?? 'head' );
		$priority      = absint( $input['priority'] ?? 1 );
		$status        = sanitize_key( $input['status'] ?? 'publish' );
		$ensure_jquery = ! empty( $input[self::STR_ENSURE_JQUERY] );

		if ( empty( $title ) || empty( $code ) ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'title and code are required.', 'emcp-tools' ) );
		}

		// Map user-friendly location names to Elementor's internal values.
		$location_map = array(
			'head'       => self::STR_ELEMENTOR_HEAD,
			self::STR_BODY_START => self::STR_ELEMENTOR_BODY_START,
			'body_end'   => self::STR_ELEMENTOR_BODY_END,
		);

		$elementor_location = $location_map[ $location_key ] ?? self::STR_ELEMENTOR_HEAD;

		// Clamp priority to 1-10.
		$priority = max( 1, min( 10, $priority ) );

		// Validate status.
		if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
			$status = 'publish';
		}

		// Create the elementor_snippet CPT post as draft first; publish only after code is verified.
		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_type'   => self::STR_ELEMENTOR_SNIPPET,
				self::STR_POST_STATUS => 'draft',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Set the custom code meta fields (matching Elementor Pro's Custom Code module).
		update_post_meta( $post_id, self::STR_ELEMENTOR_LOCATION, $elementor_location );
		update_post_meta( $post_id, self::STR_ELEMENTOR_PRIORITY, $priority );
		$stored = self::store_code( $post_id, $code );
		update_post_meta( $post_id, '_elementor_template_type', 'code_snippet' );
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );

		// Set ensure_jquery extra option if requested.
		if ( $ensure_jquery ) {
			update_post_meta( $post_id, self::STR_ELEMENTOR_EXTRA_OPTIONS, array( self::STR_ENSURE_JQUERY ) );
		}

		if ( is_wp_error( $stored ) ) {
			$stored->add_data( array( self::STR_SNIPPET_ID => $post_id ) );
			return $stored;
		}

		if ( 'publish' === $status ) {
			$pub = wp_update_post( array( 'ID' => $post_id, self::STR_POST_STATUS => 'publish' ), true );
			if ( is_wp_error( $pub ) ) {
				$pub->add_data( array( self::STR_SNIPPET_ID => $post_id ) );
				return $pub;
			}
		}

		$edit_url = admin_url( 'post.php?post=' . $post_id . '&action=edit' );

		return self::with_cache( $input, array(
			self::STR_SNIPPET_ID => $post_id,
			'title'      => $title,
			'location'   => $location_key,
			'priority'   => $priority,
			'status'     => $status,
			'edit_url'   => $edit_url,
		) );
	}

	/**
	 * The clear_cache input property (#201).
	 *
	 * @return array
	 */
	private static function cache_flag(): array {
		return class_exists( 'EMCP_Tools_Cache_Abilities' ) ? EMCP_Tools_Cache_Abilities::flag_schema() : array( 'type' => 'boolean' );
	}

	/**
	 * Clear caches after a successful write when the input asked for it (#201).
	 *
	 * @param array $input  Tool input.
	 * @param array $result Tool result.
	 * @return array
	 */
	private static function with_cache( array $input, array $result ): array {
		return class_exists( 'EMCP_Tools_Cache_Abilities' ) ? EMCP_Tools_Cache_Abilities::after_write( $input, $result ) : $result;
	}

	/**
	 * Store a snippet's code exactly as sent and read it back (#198).
	 *
	 * update_post_meta() unslashes its value, so code is slashed first; without
	 * that, regex escapes, "\n" in strings and escaped quotes were silently lost.
	 *
	 * @since 3.22.1
	 *
	 * @param int    $post_id Snippet post id.
	 * @param string $code    Code as sent.
	 * @return true|\WP_Error
	 */
	public static function store_code( int $post_id, string $code ) {
		if ( function_exists( self::STR_WP_CACHE_DELETE ) ) {
			wp_cache_delete( $post_id, 'post_meta' );
		}
		update_post_meta( $post_id, self::STR_ELEMENTOR_CODE, wp_slash( $code ) );
		if ( function_exists( self::STR_WP_CACHE_DELETE ) ) {
			wp_cache_delete( $post_id, 'post_meta' );
		}
		$saved = get_post_meta( $post_id, self::STR_ELEMENTOR_CODE, true );
		if ( $saved !== $code ) {
			return new \WP_Error(
				'code_not_saved',
				__( 'The snippet code was not stored exactly as sent, so the snippet was saved as a draft. Nothing runs on the site until the code matches.', 'emcp-tools' )
			);
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// list-code-snippets (Pro only)
	// -------------------------------------------------------------------------

	/**
	 * Registers the list-code-snippets ability.
	 *
	 * @since 1.3.0
	 */
	private function register_list_code_snippets(): void {
		$this->ability_names[] = 'emcp-tools/list-code-snippets';

		emcp_tools_register_ability(
			'emcp-tools/list-code-snippets',
			array(
				'label'               => __( 'List Code Snippets', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists all existing Elementor Pro Custom Code snippets with their titles, locations, priorities, and statuses. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_code_snippets' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_manage_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'location' => array(
							'type'        => 'string',
							'enum'        => array( 'head', self::STR_BODY_START, 'body_end' ),
							self::STR_DESCRIPTION => __( 'Optional filter by location.', 'emcp-tools' ),
						),
						'status'   => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'any' ),
							self::STR_DESCRIPTION => __( 'Filter by post status. Default: any.', 'emcp-tools' ),
						),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'snippets' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								self::STR_PROPERTIES => array(
									'id'       => array( 'type' => 'integer' ),
									'title'    => array( 'type' => 'string' ),
									'location' => array( 'type' => 'string' ),
									'priority' => array( 'type' => 'integer' ),
									'status'   => array( 'type' => 'string' ),
									'code'     => array( 'type' => 'string' ),
									'edit_url' => array( 'type' => 'string' ),
								),
							),
						),
						'count'    => array( 'type' => 'integer' ),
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
	 * Executes the list-code-snippets ability.
	 *
	 * @since 1.3.0
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_list_code_snippets( $input ) {
		$location_filter = sanitize_key( $input['location'] ?? '' );
		$status_filter   = sanitize_key( $input['status'] ?? 'any' );

		$location_map = array(
			'head'       => self::STR_ELEMENTOR_HEAD,
			self::STR_BODY_START => self::STR_ELEMENTOR_BODY_START,
			'body_end'   => self::STR_ELEMENTOR_BODY_END,
		);

		$location_labels = array(
			self::STR_ELEMENTOR_HEAD       => 'head',
			self::STR_ELEMENTOR_BODY_START => self::STR_BODY_START,
			self::STR_ELEMENTOR_BODY_END   => 'body_end',
		);

		$query_args = array(
			'post_type'      => self::STR_ELEMENTOR_SNIPPET,
			'posts_per_page' => 100,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( 'any' !== $status_filter && ! empty( $status_filter ) ) {
			$query_args[self::STR_POST_STATUS] = $status_filter;
		} else {
			$query_args[self::STR_POST_STATUS] = array( 'publish', 'draft' );
		}

		if ( ! empty( $location_filter ) && isset( $location_map[ $location_filter ] ) ) {
			$query_args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => self::STR_ELEMENTOR_LOCATION,
					'value' => $location_map[ $location_filter ],
				),
			);
		}

		$posts    = get_posts( $query_args );
		$snippets = array();

		foreach ( $posts as $post ) {
			$raw_location = get_post_meta( $post->ID, self::STR_ELEMENTOR_LOCATION, true );
			$priority     = absint( get_post_meta( $post->ID, self::STR_ELEMENTOR_PRIORITY, true ) );
			$code         = get_post_meta( $post->ID, self::STR_ELEMENTOR_CODE, true );

			$snippets[] = array(
				'id'       => $post->ID,
				'title'    => $post->post_title,
				'location' => $location_labels[ $raw_location ] ?? $raw_location,
				'priority' => $priority ? $priority : 1,
				'status'   => $post->post_status,
				'code'     => $code ? $code : '',
				'edit_url' => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
			);
		}

		return array(
			'snippets' => $snippets,
			'count'    => count( $snippets ),
		);
	}

	// -------------------------------------------------------------------------
	// update-code-snippet / delete-code-snippet (Pro only, #197)
	// -------------------------------------------------------------------------

	/** Tool locations to Elementor's stored values. */
	const SNIPPET_LOCATIONS = array(
		'head'       => 'elementor_head',
		'body_start' => 'elementor_body_start',
		'body_end'   => 'elementor_body_end',
	);

	/**
	 * A snippet post by id, or an error naming why it cannot be used.
	 *
	 * @param mixed $id Snippet id.
	 * @return \WP_Post|\WP_Error
	 */
	private static function snippet_post( $id ) {
		if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
			return new \WP_Error( 'not_found', __( 'Code snippet not found. Use list-code-snippets for ids.', 'emcp-tools' ) );
		}
		$post = get_post( (int) $id );
		if ( ! $post || self::STR_ELEMENTOR_SNIPPET !== $post->post_type ) {
			return new \WP_Error( 'not_found', __( 'Code snippet not found. Use list-code-snippets for ids.', 'emcp-tools' ) );
		}
		return $post;
	}

	/** Rebuild Elementor Pro's conditions cache, which decides where snippets print. */
	private static function refresh_snippet_conditions(): void {
		if ( class_exists( 'EMCP_Tools_Snippet_Save_Guard' ) ) {
			EMCP_Tools_Snippet_Save_Guard::refresh_conditions();
		}
	}

	/**
	 * Registers the update-code-snippet ability.
	 *
	 * @since 3.22.1
	 */
	private function register_update_code_snippet(): void {
		$this->ability_names[] = 'emcp-tools/update-code-snippet';

		emcp_tools_register_ability(
			'emcp-tools/update-code-snippet',
			array(
				'label'               => __( 'Update Code Snippet', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Changes an existing Elementor Pro Custom Code snippet by snippet_id: code, title, location (head, body_start, body_end), priority (1-10), status (publish = active, draft = inactive) and ensure_jquery. Only the fields you send change. Code is stored exactly as sent and read back. Undo from History. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update_code_snippet' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SNIPPET_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_SNIPPET_ID    => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Snippet id from list-code-snippets.', 'emcp-tools' ) ),
						'title'         => array( 'type' => 'string' ),
						'code'          => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'The full code. Include <script>, <style> or <meta> tags as needed.', 'emcp-tools' ) ),
						'location'      => array( 'type' => 'string', 'enum' => array( 'head', self::STR_BODY_START, 'body_end' ) ),
						'priority'      => array( 'type' => 'integer', self::STR_DESCRIPTION => __( '1-10, lower runs earlier.', 'emcp-tools' ) ),
						'status'        => array( 'type' => 'string', 'enum' => array( 'publish', 'draft' ), self::STR_DESCRIPTION => __( 'publish = active on the site, draft = inactive.', 'emcp-tools' ) ),
						self::STR_ENSURE_JQUERY => array( 'type' => 'boolean' ),
						self::STR_CLEAR_CACHE => self::cache_flag(),
					),
					'required'   => array( self::STR_SNIPPET_ID ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => false,
						self::STR_IDEMPOTENT  => true,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes the update-code-snippet ability.
	 *
	 * @since 3.22.1
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_update_code_snippet( $input ) {
		$post = self::snippet_post( $input[self::STR_SNIPPET_ID] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'trash' === $post->post_status ) {
			return new \WP_Error( 'snippet_trashed', __( 'This snippet is in the trash. Undo the delete from History first.', 'emcp-tools' ) );
		}
		$id = (int) $post->ID;

		$fields = array();
		if ( array_key_exists( 'title', $input ) ) {
			$title = sanitize_text_field( (string) $input['title'] );
			if ( '' === $title ) {
				return new \WP_Error( 'invalid_title', __( 'title cannot be empty.', 'emcp-tools' ) );
			}
			$fields['post_title'] = $title;
		}
		if ( array_key_exists( 'status', $input ) ) {
			if ( ! in_array( $input['status'], array( 'publish', 'draft' ), true ) ) {
				return new \WP_Error( 'invalid_status', __( 'status must be publish or draft.', 'emcp-tools' ) );
			}
			$fields[self::STR_POST_STATUS] = $input['status'];
		}

		$meta = array();
		if ( array_key_exists( 'code', $input ) ) {
			if ( '' === (string) $input['code'] ) {
				return new \WP_Error( 'invalid_code', __( 'code cannot be empty. Use delete-code-snippet to remove a snippet.', 'emcp-tools' ) );
			}
			$meta[self::STR_ELEMENTOR_CODE] = (string) $input['code'];
		}
		if ( array_key_exists( 'location', $input ) ) {
			if ( ! isset( self::SNIPPET_LOCATIONS[ $input['location'] ] ) ) {
				return new \WP_Error( 'invalid_location', __( 'location must be head, body_start or body_end.', 'emcp-tools' ) );
			}
			$meta[self::STR_ELEMENTOR_LOCATION] = self::SNIPPET_LOCATIONS[ $input['location'] ];
		}
		if ( array_key_exists( 'priority', $input ) ) {
			$meta[self::STR_ELEMENTOR_PRIORITY] = max( 1, min( 10, absint( $input['priority'] ) ) );
		}
		if ( array_key_exists( self::STR_ENSURE_JQUERY, $input ) ) {
			$meta[self::STR_ELEMENTOR_EXTRA_OPTIONS] = ! empty( $input[self::STR_ENSURE_JQUERY] ) ? array( self::STR_ENSURE_JQUERY ) : array();
		}
		if ( empty( $fields ) && empty( $meta ) ) {
			return new \WP_Error( 'nothing_to_update', __( 'Send at least one of title, code, location, priority, status or ensure_jquery.', 'emcp-tools' ) );
		}

		$before       = array( 'fields' => array(), 'meta' => array() );
		$restore_meta = array();
		foreach ( $fields as $key => $unused ) {
			$before['fields'][ $key ] = (string) $post->$key;
		}
		foreach ( $meta as $key => $unused ) {
			$exists                 = metadata_exists( 'post', $id, $key );
			$val                    = $exists ? get_post_meta( $id, $key, true ) : null;
			$before['meta'][ $key ] = $exists ? $val : '__DELETE__';
			$restore_meta[ $key ]   = array( 'exists' => $exists, 'value' => $val );
		}
		$restore = array( 'fields' => $before['fields'], 'meta' => $restore_meta );

		// Write and verify metadata before publishing so a draft never goes live with stale code.
		foreach ( $meta as $key => $value ) {
			if ( self::STR_ELEMENTOR_CODE === $key ) {
				$stored = self::store_code( $id, $value );
				if ( is_wp_error( $stored ) ) {
					$restored = $this->put_back_snippet( $id, $restore );
					if ( ! $restored ) {
						return new \WP_Error( self::STR_PARTIAL_WRITE, __( 'Code write failed and previous snippet metadata could not be restored.', 'emcp-tools' ) );
					}
					return new \WP_Error( 'code_not_saved', __( 'The code was not stored exactly as sent, so the snippet was put back as it was.', 'emcp-tools' ) );
				}
				continue;
			}
			if ( function_exists( self::STR_WP_CACHE_DELETE ) ) {
				wp_cache_delete( $id, 'post_meta' );
			}
			update_post_meta( $id, $key, wp_slash( $value ) );
			if ( function_exists( self::STR_WP_CACHE_DELETE ) ) {
				wp_cache_delete( $id, 'post_meta' );
			}
			if ( get_post_meta( $id, $key, true ) !== $value ) {
				$restored = $this->put_back_snippet( $id, $restore );
				if ( ! $restored ) {
					return new \WP_Error( self::STR_PARTIAL_WRITE, __( 'Metadata update failed and previous snippet metadata could not be restored.', 'emcp-tools' ) );
				}
				return new \WP_Error( 'meta_not_saved', __( 'Snippet metadata did not persist as sent, so the snippet was put back as it was.', 'emcp-tools' ) );
			}
		}
		if ( ! empty( $fields ) ) {
			$res = wp_update_post( wp_slash( array( 'ID' => $id ) + $fields ), true );
			if ( is_wp_error( $res ) ) {
				$restored = $this->put_back_snippet( $id, $restore );
				if ( ! $restored ) {
					return new \WP_Error( self::STR_PARTIAL_WRITE, __( 'Post update failed and previous snippet metadata could not be restored.', 'emcp-tools' ) );
				}
				return $res;
			}
		}
		self::refresh_snippet_conditions();

		$change_id = '';
		if ( class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			/* translators: %s: snippet title. */
			$summary   = sprintf( __( 'Updated code snippet "%s"', 'emcp-tools' ), get_the_title( $id ) );
			$change_id = EMCP_Tools_Change_Recorder::record_post_fields( $id, $before, $summary, get_the_title( $id ), 'code', 'update-code-snippet' );
		}

		$fresh     = get_post( $id );
		$locations = array_flip( self::SNIPPET_LOCATIONS );
		return self::with_cache( $input, array(
			self::STR_SNIPPET_ID    => $id,
			'title'         => (string) $fresh->post_title,
			'status'        => (string) $fresh->post_status,
			'location'      => $locations[ (string) get_post_meta( $id, self::STR_ELEMENTOR_LOCATION, true ) ] ?? 'head',
			'priority'      => max( 1, absint( get_post_meta( $id, self::STR_ELEMENTOR_PRIORITY, true ) ) ),
			self::STR_ENSURE_JQUERY => in_array( self::STR_ENSURE_JQUERY, (array) get_post_meta( $id, self::STR_ELEMENTOR_EXTRA_OPTIONS, true ), true ),
			'updated'       => array_values( array_merge( array_keys( $fields ), array_keys( $meta ) ) ),
			'change_id'     => (string) $change_id,
		) );
	}

	/**
	 * Put a snippet back to its before-image after a failed update.
	 *
	 * @param int   $id     Snippet id.
	 * @param array $before Before-image with {fields, meta:{key:{exists,value}}}.
	 * @return bool True when all fields and metadata match the before-image.
	 */
	private function put_back_snippet( int $id, array $before ): bool {
		$ok = true;
		if ( ! empty( $before['fields'] ) ) {
			$res = wp_update_post( wp_slash( array( 'ID' => $id ) + $before['fields'] ), true );
			if ( is_wp_error( $res ) ) {
				$ok = false;
			}
		}
		foreach ( $before['meta'] as $key => $entry ) {
			if ( is_array( $entry ) && array_key_exists( 'exists', $entry ) ) {
				if ( empty( $entry['exists'] ) ) {
					delete_post_meta( $id, $key );
					if ( metadata_exists( 'post', $id, $key ) ) {
						$ok = false;
					}
				} else {
					update_post_meta( $id, $key, wp_slash( $entry['value'] ) );
					if ( function_exists( self::STR_WP_CACHE_DELETE ) ) {
						wp_cache_delete( $id, 'post_meta' );
					}
					if ( get_post_meta( $id, $key, true ) !== $entry['value'] ) {
						$ok = false;
					}
				}
			} elseif ( '__DELETE__' === $entry ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $entry ) );
			}
		}
		return $ok;
	}

	/**
	 * Registers the delete-code-snippet ability.
	 *
	 * @since 3.22.1
	 */
	private function register_delete_code_snippet(): void {
		$this->ability_names[] = 'emcp-tools/delete-code-snippet';

		emcp_tools_register_ability(
			'emcp-tools/delete-code-snippet',
			array(
				'label'               => __( 'Delete Code Snippet', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Moves an Elementor Pro Custom Code snippet to the trash by snippet_id, so it stops running; undo from History brings it back with its status. Deletes it permanently only with permanent: true and confirm: true (also undoable from History). Disabled by default. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_delete_code_snippet' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_SNIPPET_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_SNIPPET_ID => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Snippet id from list-code-snippets.', 'emcp-tools' ) ),
						'permanent'  => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Delete permanently instead of trashing. Needs confirm: true.', 'emcp-tools' ) ),
						'confirm'    => array( 'type' => 'boolean' ),
					),
					'required'   => array( self::STR_SNIPPET_ID ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object' ),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array(
						'readonly'    => false,
						self::STR_DESTRUCTIVE => true,
						self::STR_IDEMPOTENT  => false,
					),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * Executes the delete-code-snippet ability.
	 *
	 * @since 3.22.1
	 *
	 * @param array $input The input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_delete_code_snippet( $input ) {
		$post = self::snippet_post( $input[self::STR_SNIPPET_ID] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id        = (int) $post->ID;
		$permanent = ! empty( $input['permanent'] );
		$title     = (string) $post->post_title;
		$recorder  = class_exists( 'EMCP_Tools_Change_Recorder' );

		if ( $permanent ) {
			if ( true !== ( $input['confirm'] ?? null ) ) {
				return new \WP_Error( 'confirm_required', __( 'Permanent delete needs confirm: true.', 'emcp-tools' ) );
			}
			$snapshot = $recorder ? EMCP_Tools_Change_Recorder::snapshot_post( $id ) : array();
			if ( $recorder && empty( $snapshot ) ) {
				return new \WP_Error( 'snapshot_failed', __( 'Could not capture a restorable snapshot before deleting the snippet.', 'emcp-tools' ) );
			}
			if ( ! wp_delete_post( $id, true ) ) {
				return new \WP_Error( 'delete_failed', __( 'The snippet could not be deleted.', 'emcp-tools' ) );
			}
			self::refresh_snippet_conditions();
			/* translators: %s: snippet title. */
			$change_id = $recorder ? EMCP_Tools_Change_Recorder::record_post_delete( $id, $snapshot, true, sprintf( __( 'Deleted code snippet "%s"', 'emcp-tools' ), $title ), $title ) : '';
			if ( $recorder && '' === (string) $change_id && class_exists( 'EMCP_Tools_Change_Log' ) && ! EMCP_Tools_Change_Log::$suppress ) {
				EMCP_Tools_Change_Log::mark_unrecorded( array( 'target' => '#' . $id, 'action' => 'delete-code-snippet' ) );
				return new \WP_Error( 'history_record_failed', __( 'The snippet was deleted, but History could not retain its undo snapshot.', 'emcp-tools' ), array( self::STR_SNIPPET_ID => $id ) );
			}
			return array( self::STR_SNIPPET_ID => $id, 'deleted' => true, 'trashed' => false, 'change_id' => (string) $change_id );
		}

		if ( defined( 'EMPTY_TRASH_DAYS' ) && 0 === (int) EMPTY_TRASH_DAYS ) {
			return new \WP_Error( 'trash_disabled', __( 'WordPress trash is disabled (EMPTY_TRASH_DAYS=0). Pass permanent: true and confirm: true to permanently delete.', 'emcp-tools' ) );
		}
		if ( 'trash' === $post->post_status ) {
			return new \WP_Error( 'already_trashed', __( 'This snippet is already in the trash.', 'emcp-tools' ) );
		}
		if ( ! wp_trash_post( $id ) ) {
			return new \WP_Error( 'delete_failed', __( 'The snippet could not be moved to the trash.', 'emcp-tools' ) );
		}
		self::refresh_snippet_conditions();
		/* translators: %s: snippet title. */
		$change_id = $recorder ? EMCP_Tools_Change_Recorder::record_post_delete( $id, array(), false, sprintf( __( 'Trashed code snippet "%s"', 'emcp-tools' ), $title ), $title ) : '';
		return array( self::STR_SNIPPET_ID => $id, 'deleted' => false, 'trashed' => true, 'change_id' => (string) $change_id );
	}
}
