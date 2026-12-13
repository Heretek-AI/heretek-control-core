<?php
/**
 * Atomic layout container MCP abilities for Elementor 4.0+.
 *
 * Registers tools for creating flexbox and div-block containers.
 * Only registers when Elementor >= 4.0 is active.
 *
 * @package EMCP_Tools
 * @since   1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements atomic layout abilities.
 *
 * @since 1.5.0
 */
class EMCP_Tools_Atomic_Layout_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_BACKGROUND_COLOR = 'background_color';
    private const STR_MIN_HEIGHT = 'min_height';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ELEMENT_ID = 'element_id';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    /** @var EMCP_Tools_Data */
	private $data;

	/** @var EMCP_Tools_Element_Factory */
	private $factory;

	/** @var string[] */
	private $ability_names = array();

	/**
	 * @param EMCP_Tools_Data            $data    The data access layer.
	 * @param EMCP_Tools_Element_Factory $factory The element factory.
	 */
	public function __construct( EMCP_Tools_Data $data, EMCP_Tools_Element_Factory $factory ) {
		$this->data    = $data;
		$this->factory = $factory;
	}

	/** @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all atomic layout abilities.
	 *
	 * Skips registration if Elementor < 4.0.
	 */
	public function register(): void {
		if ( ! EMCP_Tools_Atomic_Props::is_atomic_supported() ) {
			return;
		}

		$this->register_add_flexbox();
		$this->register_add_div_block();
		$this->register_detect_elementor_version();
	}

	/**
	 * @param array $input Input parameters.
	 * @return true|\WP_Error
	 */
	public function check_edit_permission( $input ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit posts.', 'emcp-tools' ) );
		}

		$post_id = $input['post_id'] ?? 0;
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ) );
		}

		return true;
	}

	// =========================================================================
	// Flexbox
	// =========================================================================

	private function register_add_flexbox(): void {
		$name                  = 'emcp-tools/add-flexbox';
		$this->ability_names[] = $name;

		emcp_tools_register_ability(
			$name,
			array(
				'label'               => __( 'Add Flexbox', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Adds an Elementor 4.0 flexbox container. Layout properties (direction, justify, align, gap) are applied as local styles automatically. Use this instead of add-container for Elementor 4.0+ sites.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_add_flexbox' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_edit_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'         => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'The post/page ID.', 'emcp-tools' ) ),
						'parent_id'       => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Parent element ID. Empty for top-level.', 'emcp-tools' ) ),
						'position'        => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Insert position. -1 = append.', 'emcp-tools' ) ),
						'tag'             => array( 'type' => 'string', 'enum' => array( 'div', 'header', 'section', 'article', 'aside', 'footer' ), self::STR_DESCRIPTION => __( 'HTML tag. Default: div.', 'emcp-tools' ) ),
						'direction'       => array( 'type' => 'string', 'enum' => array( 'row', 'column', 'row-reverse', 'column-reverse' ), self::STR_DESCRIPTION => __( 'Flex direction. Default: column.', 'emcp-tools' ) ),
						'justify'         => array( 'type' => 'string', 'enum' => array( 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' ), self::STR_DESCRIPTION => __( 'Justify content.', 'emcp-tools' ) ),
						'align'           => array( 'type' => 'string', 'enum' => array( 'flex-start', 'center', 'flex-end', 'stretch', 'baseline' ), self::STR_DESCRIPTION => __( 'Align items.', 'emcp-tools' ) ),
						'gap'             => array( 'type' => 'number', self::STR_DESCRIPTION => __( 'Gap between children (px by default).', 'emcp-tools' ) ),
						'gap_unit'        => array( 'type' => 'string', 'enum' => array( 'px', 'em', 'rem', '%', 'vw' ), self::STR_DESCRIPTION => __( 'Gap unit. Default: px.', 'emcp-tools' ) ),
						'wrap'            => array( 'type' => 'string', 'enum' => array( 'nowrap', 'wrap', 'wrap-reverse' ), self::STR_DESCRIPTION => __( 'Flex wrap.', 'emcp-tools' ) ),
						'css_id'          => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Optional CSS ID.', 'emcp-tools' ) ),
						'padding'         => array( 'type' => 'number', self::STR_DESCRIPTION => __( 'Padding on all sides (px by default).', 'emcp-tools' ) ),
						self::STR_BACKGROUND_COLOR => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Background color (hex/rgba).', 'emcp-tools' ) ),
						self::STR_MIN_HEIGHT      => array( 'type' => 'number', self::STR_DESCRIPTION => __( 'Minimum height (px by default).', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_ELEMENT_ID => array( 'type' => 'string' ),
						'post_id'    => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_add_flexbox( $input ) {
		$post_id   = absint( $input['post_id'] ?? 0 );
		$parent_id = sanitize_text_field( $input['parent_id'] ?? '' );
		$position  = (int) ( $input['position'] ?? -1 );

		$settings = array();

		if ( ! empty( $input['tag'] ) ) {
			$settings['tag'] = EMCP_Tools_Atomic_Props::string( sanitize_text_field( $input['tag'] ) );
		}
		if ( ! empty( $input['css_id'] ) ) {
			$settings['_cssid'] = EMCP_Tools_Atomic_Props::string( sanitize_text_field( $input['css_id'] ) );
		}

		// Style props extracted from input.
		$style_params = array();
		$style_keys   = array( 'direction', 'flex_direction', 'justify', 'justify_content', 'align', 'align_items', 'wrap', 'flex_wrap', 'gap', 'gap_unit', 'row_gap', 'column_gap', 'padding', 'padding_unit', 'padding_top', 'padding_right', 'padding_bottom', 'padding_left', 'margin_top', 'margin_bottom', self::STR_BACKGROUND_COLOR, 'color', self::STR_MIN_HEIGHT, 'width', 'border_radius' );

		foreach ( $style_keys as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$style_params[ $key ] = $input[ $key ];
			}
		}

		$element = $this->factory->create_flexbox( $settings, array(), $style_params );

		$page_data = $this->data->get_page_data( $post_id );
		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		if ( ! empty( $parent_id ) ) {
			$ok = $this->data->insert_element( $page_data, $parent_id, $element, $position );
			if ( ! $ok ) {
				return new \WP_Error( 'not_found', "Parent element '{$parent_id}' not found in page {$post_id}." );
			}
		} else {
			// Top-level element.
			if ( -1 === $position || $position >= count( $page_data ) ) {
				$page_data[] = $element;
			} else {
				array_splice( $page_data, max( 0, $position ), 0, array( $element ) );
			}
		}

		$save = $this->data->save_page_data( $post_id, $page_data );
		if ( is_wp_error( $save ) ) {
			return $save;
		}

		return array(
			self::STR_ELEMENT_ID => $element['id'],
			'post_id'    => $post_id,
		);
	}

	// =========================================================================
	// Div Block
	// =========================================================================

	private function register_add_div_block(): void {
		$name                  = 'emcp-tools/add-div-block';
		$this->ability_names[] = $name;

		emcp_tools_register_ability(
			$name,
			array(
				'label'               => __( 'Add Div Block', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Adds an Elementor 4.0 div-block container (block flow layout). Use for non-flex containers.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_add_div_block' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'check_edit_permission' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'          => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'The post/page ID.', 'emcp-tools' ) ),
						'parent_id'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Parent element ID. Empty for top-level.', 'emcp-tools' ) ),
						'position'         => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Insert position. -1 = append.', 'emcp-tools' ) ),
						'tag'              => array( 'type' => 'string', 'enum' => array( 'div', 'header', 'section', 'article', 'aside', 'footer' ), self::STR_DESCRIPTION => __( 'HTML tag. Default: div.', 'emcp-tools' ) ),
						'css_id'           => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Optional CSS ID.', 'emcp-tools' ) ),
						'padding'          => array( 'type' => 'number', self::STR_DESCRIPTION => __( 'Padding on all sides (px by default).', 'emcp-tools' ) ),
						self::STR_BACKGROUND_COLOR => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Background color (hex/rgba).', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_ELEMENT_ID => array( 'type' => 'string' ),
						'post_id'    => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input Input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_add_div_block( $input ) {
		$post_id   = absint( $input['post_id'] ?? 0 );
		$parent_id = sanitize_text_field( $input['parent_id'] ?? '' );
		$position  = (int) ( $input['position'] ?? -1 );

		$settings = array();

		if ( ! empty( $input['tag'] ) ) {
			$settings['tag'] = EMCP_Tools_Atomic_Props::string( sanitize_text_field( $input['tag'] ) );
		}
		if ( ! empty( $input['css_id'] ) ) {
			$settings['_cssid'] = EMCP_Tools_Atomic_Props::string( sanitize_text_field( $input['css_id'] ) );
		}

		$style_params = array();
		$style_keys   = array( 'padding', 'padding_unit', 'padding_top', 'padding_right', 'padding_bottom', 'padding_left', 'margin_top', 'margin_bottom', self::STR_BACKGROUND_COLOR, 'color', self::STR_MIN_HEIGHT, 'width', 'border_radius' );

		foreach ( $style_keys as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$style_params[ $key ] = $input[ $key ];
			}
		}

		$element = $this->factory->create_div_block( $settings, array(), $style_params );

		$page_data = $this->data->get_page_data( $post_id );
		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		// insert_element() mutates $page_data by reference and returns a bool;
		// save the modified $page_data, never the bool (issue #36).
		if ( ! empty( $parent_id ) ) {
			$ok = $this->data->insert_element( $page_data, $parent_id, $element, $position );
			if ( ! $ok ) {
				return new \WP_Error( 'not_found', "Parent element '{$parent_id}' not found in page {$post_id}." );
			}
		} elseif ( -1 === $position || $position >= count( $page_data ) ) {
			$page_data[] = $element;
		} else {
			array_splice( $page_data, max( 0, $position ), 0, array( $element ) );
		}

		$save = $this->data->save_page_data( $post_id, $page_data );
		if ( is_wp_error( $save ) ) {
			return $save;
		}

		return array(
			self::STR_ELEMENT_ID => $element['id'],
			'post_id'    => $post_id,
		);
	}

	// =========================================================================
	// Detect version (always registers, even on < 4.0)
	// =========================================================================

	private function register_detect_elementor_version(): void {
		$name                  = 'emcp-tools/detect-elementor-version';
		$this->ability_names[] = $name;

		emcp_tools_register_ability(
			$name,
			array(
				'label'               => __( 'Detect Elementor Version', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Returns the Elementor version and whether atomic elements (v4.0+) are supported. Call this first to decide whether to use legacy tools (add-free-widget, add-container) or atomic tools (add-atomic-heading, add-flexbox).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => function () {
					$core_version = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : 'unknown';
					$pro_version  = defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : '';

					$supports_atomic    = EMCP_Tools_Atomic_Props::is_atomic_supported();
					$supports_container = EMCP_Tools_Atomic_Props::is_container_supported();

					if ( $supports_atomic ) {
						$mode = 'atomic';
					} elseif ( $supports_container ) {
						$mode = 'legacy';
					} else {
						$mode = 'unsupported';
					}

					$out = array(
						'elementor_version'     => $core_version,
						'elementor_pro_version' => $pro_version,
						'supports_atomic'       => $supports_atomic,
						'supports_container'    => $supports_container,
						'recommended_mode'      => $mode,
					);

					if ( 'unsupported' === $mode ) {
						$out['warning'] = __( 'Both the Flexbox Container and Atomic Elements experiments are disabled on this site, so pages built with add-container / build-page / the atomic tools will store data but render empty. Enable Elementor -> Settings -> Features -> "Flexbox Container" (or Atomic Elements) before creating pages via MCP.', 'emcp-tools' );
					}

					return $out;
				},
				self::STR_PERMISSION_CALLBACK => function () {
					return current_user_can( 'edit_posts' ) ? true : new \WP_Error( 'forbidden', __( 'Insufficient permissions.', 'emcp-tools' ) );
				},
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => new \stdClass(),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'elementor_version'     => array( 'type' => 'string' ),
						'elementor_pro_version' => array( 'type' => 'string' ),
						'supports_atomic'       => array( 'type' => 'boolean' ),
						'supports_container'    => array( 'type' => 'boolean' ),
						'recommended_mode'      => array( 'type' => 'string' ),
						'warning'               => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}
}
