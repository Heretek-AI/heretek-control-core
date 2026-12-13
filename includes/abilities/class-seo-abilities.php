<?php
/**
 * SEO toolkit MCP abilities (Pro).
 *
 * Four read-only / proposal tools that operate on a page's real Elementor
 * structure + the site's SEO-plugin meta — no external API, no inference cost:
 *
 *   - audit-page-seo                  (scored on-page SEO report)
 *   - extract-keywords-from-content   (frequency keyword extraction)
 *   - generate-meta-tags              (proposed title + description)
 *   - generate-schema-markup          (JSON-LD for the page)
 *
 * Pro-gated with the same defense-in-depth shape as the brand-kit abilities:
 * register() / get_ability_names() are no-ops without a license, each
 * permission_callback re-checks, and each execute re-checks. The analysis logic
 * lives in pure static helpers (build_seo_report / rank_keywords / propose_meta
 * / build_jsonld) so it unit-tests with fixtures and the execute callbacks stay
 * thin.
 *
 * @package EMCP_Tools
 * @since   1.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the SEO toolkit abilities.
 *
 * @since 1.8.0
 */
class EMCP_Tools_Seo_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_READ_PERMISSION = 'check_read_permission';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_TARGET_KEYWORD = 'target_keyword';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_NO_LICENSE = 'no_license';
    private const STR_A_VALID_EMCP_TOOLS_PRO_LICENSE_I = 'A valid EMCP Tools Pro license is required.';
    private const STR_MISSING_POST_ID = 'missing_post_id';
    private const STR_A_VALID_POST_ID_IS_REQUIRED = 'A valid post_id is required.';
    private const STR_PROPOSED_TITLE = 'proposed_title';
    private const STR_PROPOSED_DESCRIPTION = 'proposed_description';
    private const STR_TITLE_LENGTH = 'title_length';
    private const STR_WRITE_SOURCE = 'write_source';
    private const STR_WRITTEN_FIELDS = 'written_fields';
    private const STR_SCHEMA_TYPE = 'schema_type';
    private const STR_LOCALBUSINESS = 'LocalBusiness';
    private const STR_VACATIONRENTAL = 'VacationRental';
    private const STR_DETECTED_TYPE = 'detected_type';
    private const STR_ELEMENT_ID = 'element_id';
    private const STR_MISSING_FIELDS = 'missing_fields';
    private const STR_TEXT_BLOCKS = 'text_blocks';
    private const STR_HTTPS_SCHEMA_ORG = 'https://schema.org';
    private const STR_IDENTIFIER = 'identifier';
    private const STR_CONTAINSPLACE = 'containsPlace';
    /**
	 * Data access layer.
	 *
	 * @var EMCP_Tools_Data
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param EMCP_Tools_Data $data Data access layer.
	 */
	public function __construct( EMCP_Tools_Data $data ) {
		$this->data = $data;
	}

	// -------------------------------------------------------------------------
	// Gate + registration
	// -------------------------------------------------------------------------

	/**
	 * Whether the SEO tools should register/run on this site (Pro only).
	 *
	 * @return bool
	 */
	private function has_access(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	/**
	 * Ability names — empty for non-Pro sites so they never enter the MCP
	 * surface or count against client tool caps.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		if ( ! $this->has_access() ) {
			return array();
		}
		return array(
			'emcp-tools/audit-page-seo',
			'emcp-tools/extract-keywords-from-content',
			'emcp-tools/generate-meta-tags',
			'emcp-tools/generate-schema-markup',
			'emcp-tools/list-page-schema',
		);
	}

	/**
	 * Registers the SEO abilities (Pro only).
	 */
	public function register(): void {
		if ( ! $this->has_access() ) {
			return;
		}
		$this->register_audit_page_seo();
		$this->register_extract_keywords();
		$this->register_generate_meta_tags();
		$this->register_generate_schema_markup();
		$this->register_list_page_schema();
	}

	/**
	 * Read permission: Pro + edit_posts.
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return $this->has_access() && current_user_can( 'edit_posts' );
	}

	// -------------------------------------------------------------------------
	// Shared input helpers
	// -------------------------------------------------------------------------

	/**
	 * Site host (e.g. "example.com") for internal/external link classification.
	 *
	 * @return string
	 */
	private function site_host(): string {
		if ( ! function_exists( 'home_url' ) ) {
			return '';
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	/**
	 * Loads + extracts a page's normalized content, or a WP_Error.
	 *
	 * @param int $post_id Post ID.
	 * @return array|\WP_Error
	 */
	private function extracted( int $post_id ) {
		$page = $this->data->get_page_data( $post_id );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! is_array( $page ) ) {
			return new \WP_Error( 'no_data', __( 'No Elementor data found for this page.', 'emcp-tools' ) );
		}
		return EMCP_Tools_Content_Extractor::extract( $page, $this->site_host() );
	}

	// =========================================================================
	// audit-page-seo
	// =========================================================================

	private function register_audit_page_seo(): void {
		emcp_tools_register_ability(
			'emcp-tools/audit-page-seo',
			array(
				'label'               => __( 'Audit Page SEO', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Audits on-page SEO for an Elementor page (H1, title/meta length, canonical, heading hierarchy, image alts, internal links, word count, optional target-keyword usage). Read-only; returns a scored report.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_audit_page_seo' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'        => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'The page/post ID to audit.', 'emcp-tools' ) ),
						self::STR_TARGET_KEYWORD => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Optional focus keyword to check usage of.', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'score'   => array( 'type' => 'integer' ),
						'checks'  => array( 'type' => 'array' ),
						'summary' => array( 'type' => 'object' ),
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
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_audit_page_seo( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( self::STR_A_VALID_EMCP_TOOLS_PRO_LICENSE_I, 'emcp-tools' ) );
		}
		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_MISSING_POST_ID, __( self::STR_A_VALID_POST_ID_IS_REQUIRED, 'emcp-tools' ) );
		}
		$extracted = $this->extracted( $post_id );
		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}
		$seo    = EMCP_Tools_Seo_Meta::get( $post_id );
		$target = isset( $input[self::STR_TARGET_KEYWORD] ) ? sanitize_text_field( (string) $input[self::STR_TARGET_KEYWORD] ) : '';
		return self::build_seo_report( $extracted, $seo, $target );
	}

	// =========================================================================
	// extract-keywords-from-content
	// =========================================================================

	private function register_extract_keywords(): void {
		emcp_tools_register_ability(
			'emcp-tools/extract-keywords-from-content',
			array(
				'label'               => __( 'Extract Keywords from Content', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Extracts the most frequent meaningful keywords and two-word phrases from a page\'s text (stop-word filtered). No external service. Useful for choosing a target keyword.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_extract_keywords' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id' => array( 'type' => 'integer' ),
						'limit'   => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Max keywords to return (default 20).', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'keywords'    => array( 'type' => 'array' ),
						'bigrams'     => array( 'type' => 'array' ),
						'total_words' => array( 'type' => 'integer' ),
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
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_extract_keywords( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( self::STR_A_VALID_EMCP_TOOLS_PRO_LICENSE_I, 'emcp-tools' ) );
		}
		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_MISSING_POST_ID, __( self::STR_A_VALID_POST_ID_IS_REQUIRED, 'emcp-tools' ) );
		}
		$extracted = $this->extracted( $post_id );
		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}
		$limit = isset( $input['limit'] ) ? max( 1, min( 100, absint( $input['limit'] ) ) ) : 20;
		return self::rank_keywords( $extracted, $limit );
	}

	// =========================================================================
	// generate-meta-tags
	// =========================================================================

	private function register_generate_meta_tags(): void {
		emcp_tools_register_ability(
			'emcp-tools/generate-meta-tags',
			array(
				'label'               => __( 'Generate Meta Tags', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Proposes an SEO title (<=60 chars) and meta description (<=155 chars) from the page content, keyword-front-loaded when a target keyword is given. Dry-run by default; with apply:true writes them to the active SEO plugin (Yoast / Rank Math).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_generate_meta_tags' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'        => array( 'type' => 'integer' ),
						self::STR_TARGET_KEYWORD => array( 'type' => 'string' ),
						'apply'          => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Write the proposed meta to the active SEO plugin. Defaults to false (dry-run).', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_PROPOSED_TITLE       => array( 'type' => 'string' ),
						self::STR_PROPOSED_DESCRIPTION => array( 'type' => 'string' ),
						self::STR_TITLE_LENGTH         => array( 'type' => 'integer' ),
						'description_length'   => array( 'type' => 'integer' ),
						'applied'              => array( 'type' => 'boolean' ),
						self::STR_WRITE_SOURCE         => array( 'type' => 'string' ),
						self::STR_WRITTEN_FIELDS       => array( 'type' => 'array' ),
						'notes'                => array( 'type' => 'array' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_generate_meta_tags( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( self::STR_A_VALID_EMCP_TOOLS_PRO_LICENSE_I, 'emcp-tools' ) );
		}
		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_MISSING_POST_ID, __( self::STR_A_VALID_POST_ID_IS_REQUIRED, 'emcp-tools' ) );
		}
		$extracted = $this->extracted( $post_id );
		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}
		$seo       = EMCP_Tools_Seo_Meta::get( $post_id );
		$target    = isset( $input[self::STR_TARGET_KEYWORD] ) ? sanitize_text_field( (string) $input[self::STR_TARGET_KEYWORD] ) : '';
		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
		$proposal  = self::propose_meta( $extracted, $seo, $target, $site_name );

		$proposal['applied']        = false;
		$proposal[self::STR_WRITE_SOURCE]   = '';
		$proposal[self::STR_WRITTEN_FIELDS] = array();

		if ( ! empty( $input['apply'] ) ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this page.', 'emcp-tools' ) );
			}
			$w                          = EMCP_Tools_Seo_Meta::write( $post_id, $proposal[self::STR_PROPOSED_TITLE], $proposal[self::STR_PROPOSED_DESCRIPTION] );
			$proposal['applied']        = $w['written'];
			$proposal[self::STR_WRITE_SOURCE]   = $w['source'];
			$proposal[self::STR_WRITTEN_FIELDS] = $w['fields'];
			if ( ! $w['written'] && 'none' === $w['source'] ) {
				$proposal['notes'][] = __( 'No SEO plugin (Yoast / Rank Math) detected — meta was not persisted. Install one, or add the tags via generate-schema-markup / a head snippet.', 'emcp-tools' );
			}
		}

		return $proposal;
	}

	// =========================================================================
	// generate-schema-markup
	// =========================================================================

	private function register_generate_schema_markup(): void {
		emcp_tools_register_ability(
			'emcp-tools/generate-schema-markup',
			array(
				'label'               => __( 'Generate Schema Markup', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Generates JSON-LD structured data for the page (Article, LocalBusiness, FAQPage, Service, or Product). LocalBusiness requires a business object (name/address/phone). FAQPage uses a provided faqs array. Dry-run by default; with apply:true injects it into the page via a managed HTML widget (replaced in place on re-apply).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_generate_schema_markup' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id'     => array( 'type' => 'integer' ),
						self::STR_SCHEMA_TYPE => array(
							'type'        => 'string',
							'enum'        => array( 'auto', 'Article', self::STR_LOCALBUSINESS, 'FAQPage', 'Service', 'Product', self::STR_VACATIONRENTAL ),
							self::STR_DESCRIPTION => __( 'Schema type, or "auto" to infer. VacationRental follows Google vacation rental guide and lists missing required fields instead of writing incomplete markup.', 'emcp-tools' ),
						),
						'business'    => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'NAP for LocalBusiness: { name, street, locality, region, postal_code, country, phone, url, price_range }. For VacationRental pass { name, identifier, images[], latitude, longitude, occupancy, contains_place, address }.', 'emcp-tools' ),
						),
						'placement'   => array(
							'type'        => 'string',
							'enum'        => array( 'widget', 'head' ),
							self::STR_DESCRIPTION => __( 'Where apply:true stores the JSON-LD: widget (managed HTML widget, Elementor pages) or head (post meta printed in wp_head, any post type). Default widget.', 'emcp-tools' ),
						),
						'force'       => array(
							'type'        => 'boolean',
							self::STR_DESCRIPTION => __( 'Write even when the same schema type or rating markup already exists on the page. Default false: the tool refuses with what it found.', 'emcp-tools' ),
						),
						'faqs'        => array(
							'type'        => 'array',
							self::STR_DESCRIPTION => __( 'For FAQPage: array of { question, answer }.', 'emcp-tools' ),
						),
						'apply'       => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Inject the JSON-LD into the page. Defaults to false (dry-run).', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						self::STR_DETECTED_TYPE => array( 'type' => 'string' ),
						'jsonld'        => array( 'type' => 'string' ),
						'insert_hint'   => array( 'type' => 'string' ),
						'applied'        => array( 'type' => 'boolean' ),
						self::STR_ELEMENT_ID     => array( 'type' => 'string' ),
						'notes'         => array( 'type' => 'array' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_generate_schema_markup( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( self::STR_A_VALID_EMCP_TOOLS_PRO_LICENSE_I, 'emcp-tools' ) );
		}
		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_MISSING_POST_ID, __( self::STR_A_VALID_POST_ID_IS_REQUIRED, 'emcp-tools' ) );
		}
		$extracted = $this->extracted( $post_id );
		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}
		$seo      = EMCP_Tools_Seo_Meta::get( $post_id );
		$type     = isset( $input[self::STR_SCHEMA_TYPE] ) ? sanitize_text_field( (string) $input[self::STR_SCHEMA_TYPE] ) : 'auto';
		$business = isset( $input['business'] ) && is_array( $input['business'] ) ? $input['business'] : array();
		$faqs     = isset( $input['faqs'] ) && is_array( $input['faqs'] ) ? $input['faqs'] : array();
		$url      = $seo['canonical'];
		$result   = self::build_jsonld( $type, $extracted, $seo, $business, $faqs, $url );

		$result['applied']    = false;
		$result[self::STR_ELEMENT_ID] = '';

		if ( ! empty( $input['apply'] ) ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this page.', 'emcp-tools' ) );
			}
			if ( ! empty( $result[self::STR_MISSING_FIELDS] ) ) {
				return new \WP_Error(
					'schema_missing_required_fields',
					sprintf(
						/* translators: %s: comma-separated missing fields */
						__( 'Cannot apply %1$s schema because required fields are missing: %2$s', 'emcp-tools' ),
						(string) ( $result[self::STR_DETECTED_TYPE] ?? 'Schema' ),
						implode( ', ', (array) $result[self::STR_MISSING_FIELDS] )
					),
					array( self::STR_MISSING_FIELDS => $result[self::STR_MISSING_FIELDS] )
				);
			}
			if ( '' === $result['jsonld'] ) {
				$result['notes'][] = __( 'No JSON-LD was generated, so nothing was injected.', 'emcp-tools' );
				return $result;
			}

			// Duplicate check: refuse when the same type (or rating markup) is already there.
			if ( empty( $input['force'] ) && class_exists( 'EMCP_Tools_Schema_Inspector' ) ) {
				$existing = EMCP_Tools_Schema_Inspector::for_post( $post_id );
				$type     = (string) ( $result[self::STR_DETECTED_TYPE] ?? '' );
				if ( EMCP_Tools_Schema_Inspector::has_duplicate( $existing['blocks'], $type )
					|| EMCP_Tools_Schema_Inspector::has_duplicate( $existing['blocks'], 'AggregateRating' ) ) {
					return new \WP_Error(
						'schema_duplicate',
						sprintf(
							/* translators: %s: schema type */
							__( 'This page already has %s (or rating) schema from %s. Call list-page-schema to inspect it, or pass force:true to write anyway.', 'emcp-tools' ),
							$type,
							implode( ', ', $existing['sources'] ) ?: 'another source'
						)
					);
				}
			}

			$placement = isset( $input['placement'] ) ? (string) $input['placement'] : 'widget';
			if ( 'head' === $placement ) {
				if ( ! class_exists( 'EMCP_Tools_Schema_Head' ) ) {
					return new \WP_Error( 'schema_head_unavailable', __( 'Head placement is unavailable in this build.', 'emcp-tools' ) );
				}
				$stored = EMCP_Tools_Schema_Head::put( $post_id, $result['jsonld'], sprintf(
					/* translators: %s: schema type */
					__( 'Stored %s schema in page head', 'emcp-tools' ),
					$result[self::STR_DETECTED_TYPE]
				) );
				if ( is_wp_error( $stored ) ) {
					return $stored;
				}
				$result['applied']    = true;
				$result[self::STR_ELEMENT_ID] = '';
				$result['placement']  = 'head';
			} else {
				$injected = $this->inject_schema( $post_id, $result['jsonld'] );
				if ( is_wp_error( $injected ) ) {
					return $injected;
				}
				$result['applied']    = true;
				$result[self::STR_ELEMENT_ID] = $injected;
				$result['placement']  = 'widget';
			}
		}

		return $result;
	}

	private function register_list_page_schema(): void {
		emcp_tools_register_ability(
			'emcp-tools/list-page-schema',
			array(
				'label'               => __( 'List Page Schema', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists the JSON-LD on a published page with its types, rating markup and source, so new schema is not added twice. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_page_schema' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Post to inspect.', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'post_id' => array( 'type' => 'integer' ),
						'blocks'  => array( 'type' => 'array' ),
						'sources' => array( 'type' => 'array' ),
					),
				),
				'meta'                => array(
					self::STR_ANNOTATIONS  => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ),
					self::STR_SHOW_IN_REST => true,
				),
			)
		);
	}

	public function execute_list_page_schema( $input ) {
		if ( ! $this->has_access() ) {
			return new \WP_Error( self::STR_NO_LICENSE, __( self::STR_A_VALID_EMCP_TOOLS_PRO_LICENSE_I, 'emcp-tools' ) );
		}
		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			return new \WP_Error( self::STR_MISSING_POST_ID, __( self::STR_A_VALID_POST_ID_IS_REQUIRED, 'emcp-tools' ) );
		}
		if ( ! class_exists( 'EMCP_Tools_Schema_Inspector' ) ) {
			return new \WP_Error( 'schema_inspector_unavailable', __( 'The schema inspector is unavailable in this build.', 'emcp-tools' ) );
		}
		$found = EMCP_Tools_Schema_Inspector::for_post( $post_id );
		$blocks = array();
		foreach ( $found['blocks'] as $block ) {
			$blocks[] = array(
				'source'     => $block['source'] ?? 'unknown',
				'types'      => $block['types'],
				'has_rating' => $block['has_rating'],
				'valid'      => $block['valid'],
				'json'       => $block['valid'] ? null : $block['json'],
			);
		}
		return array(
			'post_id' => $post_id,
			'blocks'  => $blocks,
			'sources' => $found['sources'],
		);
	}

	/**
	 * Injects (or replaces in place) the page's managed JSON-LD HTML widget.
	 *
	 * Idempotent: the widget's element id is stored in `_emcp_schema_element_id`
	 * post meta, so re-applying updates the same widget instead of stacking
	 * duplicate schema. A fresh injection appends a full-width container holding
	 * the script at the end of the page.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $jsonld  The JSON-LD string.
	 * @return string|\WP_Error The HTML-widget element id, or WP_Error.
	 */
	private function inject_schema( int $post_id, string $jsonld ) {
		$page = $this->data->get_page_data( $post_id );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! is_array( $page ) ) {
			$page = array();
		}

		$script = '<script type="application/ld+json">' . "\n" . $jsonld . "\n" . '</script>';

		$stored = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post_id, '_emcp_schema_element_id', true ) : '';
		if ( '' !== $stored && null !== $this->data->find_element_by_id( $page, $stored ) ) {
			// Replace in place.
			if ( ! $this->data->update_element_settings( $page, $stored, array( 'html' => $script ) ) ) {
				return new \WP_Error( 'inject_failed', __( 'Could not update the existing schema widget.', 'emcp-tools' ) );
			}
			$element_id = $stored;
		} else {
			// Fresh injection: append a full-width container with an HTML widget.
			$element_id = EMCP_Tools_Id_Generator::generate();
			$container  = array(
				'id'         => EMCP_Tools_Id_Generator::generate(),
				'elType'     => 'container',
				'widgetType' => null,
				'settings'   => array( 'content_width' => 'full' ),
				'elements'   => array(
					array(
						'id'         => $element_id,
						'elType'     => 'widget',
						'widgetType' => 'html',
						'settings'   => array( 'html' => $script ),
						'elements'   => array(),
					),
				),
			);
			$page[] = $container;
			if ( function_exists( 'update_post_meta' ) ) {
				update_post_meta( $post_id, '_emcp_schema_element_id', $element_id );
			}
		}

		$save = $this->data->save_page_data( $post_id, $page );
		if ( is_wp_error( $save ) ) {
			return $save;
		}
		return $element_id;
	}

	// =========================================================================
	// Pure analysis helpers (no WordPress — unit-testable with fixtures)
	// =========================================================================

	/**
	 * Builds a scored SEO report from extracted content + resolved SEO meta.
	 *
	 * @param array  $ex     Content_Extractor output.
	 * @param array  $seo    Seo_Meta output.
	 * @param string $target Optional target keyword.
	 * @return array
	 */
	public static function build_seo_report( array $ex, array $seo, string $target = '' ): array {
		$checks = array();

		// H1 presence.
		$h1 = 0;
		foreach ( $ex['headings'] as $h ) {
			if ( 1 === (int) $h['level'] ) {
				$h1++;
			}
		}
		$checks[] = self::check(
			'h1_present',
			__( 'Single H1', 'emcp-tools' ),
			( 1 === $h1 ) ? 'pass' : ( 0 === $h1 ? 'fail' : 'warn' ),
			sprintf( /* translators: %d: count */ __( '%d H1 heading(s) found.', 'emcp-tools' ), $h1 ),
			( 1 === $h1 ) ? '' : __( 'A page should have exactly one H1.', 'emcp-tools' )
		);

		// Heading hierarchy (no skipped levels).
		$levels = array_map( static function ( $h ) {
			return (int) $h['level'];
		}, $ex['headings'] );
		$skip = false;
		$prev = 0;
		foreach ( $levels as $lvl ) {
			if ( $prev > 0 && $lvl > $prev + 1 ) {
				$skip = true;
				break;
			}
			$prev = $lvl;
		}
		$checks[] = self::check(
			'heading_hierarchy',
			__( 'Heading hierarchy', 'emcp-tools' ),
			$skip ? 'warn' : 'pass',
			$skip ? __( 'A heading level is skipped (e.g. H1 → H3).', 'emcp-tools' ) : __( 'No skipped heading levels.', 'emcp-tools' ),
			$skip ? __( 'Avoid jumping heading levels; keep them sequential.', 'emcp-tools' ) : ''
		);

		// Title length.
		$title_len = self::mb_len( $seo['title'] ?? '' );
		$tpl_note  = ! empty( $seo['title_is_template'] ) ? __( ' (contains SEO-plugin template tokens — length is approximate)', 'emcp-tools' ) : '';
		$checks[]  = self::check(
			self::STR_TITLE_LENGTH,
			__( 'Title length', 'emcp-tools' ),
			( 0 === $title_len ) ? 'fail' : ( ( $title_len >= 30 && $title_len <= 60 ) ? 'pass' : 'warn' ),
			sprintf( /* translators: 1: length, 2: note */ __( 'SEO title is %1$d characters%2$s.', 'emcp-tools' ), $title_len, $tpl_note ),
			( $title_len >= 30 && $title_len <= 60 ) ? '' : __( 'Aim for a 30–60 character title.', 'emcp-tools' )
		);

		// Meta description.
		$desc_len = self::mb_len( $seo[self::STR_DESCRIPTION] ?? '' );
		$checks[] = self::check(
			'meta_description',
			__( 'Meta description', 'emcp-tools' ),
			( 0 === $desc_len ) ? 'fail' : ( ( $desc_len >= 120 && $desc_len <= 160 ) ? 'pass' : 'warn' ),
			( 0 === $desc_len ) ? __( 'No meta description set.', 'emcp-tools' ) : sprintf( /* translators: %d: length */ __( 'Meta description is %d characters.', 'emcp-tools' ), $desc_len ),
			( $desc_len >= 120 && $desc_len <= 160 ) ? '' : __( 'Aim for a 120–160 character meta description.', 'emcp-tools' )
		);

		// Canonical.
		$has_canonical = '' !== trim( (string) ( $seo['canonical'] ?? '' ) );
		$checks[]      = self::check(
			'canonical',
			__( 'Canonical URL', 'emcp-tools' ),
			$has_canonical ? 'pass' : 'warn',
			$has_canonical ? __( 'Canonical URL is present.', 'emcp-tools' ) : __( 'No canonical URL resolved.', 'emcp-tools' ),
			$has_canonical ? '' : __( 'Set a canonical URL (your SEO plugin usually does this automatically).', 'emcp-tools' )
		);

		// Image alts.
		$missing_alt = 0;
		foreach ( $ex['images'] as $img ) {
			if ( '' === trim( (string) $img['alt'] ) ) {
				$missing_alt++;
			}
		}
		$total_img = count( $ex['images'] );
		$checks[]  = self::check(
			'image_alts',
			__( 'Image alt text', 'emcp-tools' ),
			( 0 === $missing_alt ) ? 'pass' : 'fail',
			sprintf( /* translators: 1: missing, 2: total */ __( '%1$d of %2$d images are missing alt text.', 'emcp-tools' ), $missing_alt, $total_img ),
			( 0 === $missing_alt ) ? '' : __( 'Add descriptive alt text to every meaningful image.', 'emcp-tools' )
		);

		// Internal links.
		$internal = 0;
		foreach ( $ex['links'] as $l ) {
			if ( ! empty( $l['internal'] ) ) {
				$internal++;
			}
		}
		$checks[] = self::check(
			'internal_links',
			__( 'Internal links', 'emcp-tools' ),
			( $internal >= 1 ) ? 'pass' : 'warn',
			sprintf( /* translators: %d: count */ __( '%d internal link(s).', 'emcp-tools' ), $internal ),
			( $internal >= 1 ) ? '' : __( 'Add at least one internal link to related content.', 'emcp-tools' )
		);

		// Word count.
		$wc       = (int) $ex['word_count'];
		$checks[] = self::check(
			'word_count',
			__( 'Content length', 'emcp-tools' ),
			( $wc >= 300 ) ? 'pass' : ( $wc >= 150 ? 'warn' : 'fail' ),
			sprintf( /* translators: %d: words */ __( '%d words of content.', 'emcp-tools' ), $wc ),
			( $wc >= 300 ) ? '' : __( 'Thin content — aim for 300+ words where appropriate.', 'emcp-tools' )
		);

		// Target keyword usage.
		if ( '' !== $target ) {
			$tk          = self::mb_lower( $target );
			$title_has   = false !== mb_strpos( self::mb_lower( (string) ( $seo['title'] ?? '' ) ), $tk );
			$desc_has    = false !== mb_strpos( self::mb_lower( (string) ( $seo[self::STR_DESCRIPTION] ?? '' ) ), $tk );
			$h1_text     = '';
			foreach ( $ex['headings'] as $h ) {
				if ( 1 === (int) $h['level'] ) {
					$h1_text = $h['text'];
					break;
				}
			}
			$h1_has   = false !== mb_strpos( self::mb_lower( $h1_text ), $tk );
			$hits     = ( $title_has ? 1 : 0 ) + ( $desc_has ? 1 : 0 ) + ( $h1_has ? 1 : 0 );
			$checks[] = self::check(
				'keyword_usage',
				__( 'Target keyword usage', 'emcp-tools' ),
				( $hits >= 2 ) ? 'pass' : ( $hits >= 1 ? 'warn' : 'fail' ),
				sprintf(
					/* translators: 1: keyword, 2: in title, 3: in h1, 4: in description */
					__( '"%1$s" — title: %2$s, H1: %3$s, meta: %4$s.', 'emcp-tools' ),
					$target,
					$title_has ? '✓' : '✗',
					$h1_has ? '✓' : '✗',
					$desc_has ? '✓' : '✗'
				),
				( $hits >= 2 ) ? '' : __( 'Use the target keyword in the title, H1, and meta description.', 'emcp-tools' )
			);
		}

		return array(
			'score'   => self::score( $checks ),
			'checks'  => $checks,
			'summary' => self::summary( $checks ),
		);
	}

	/**
	 * Frequency keyword + bigram extraction.
	 *
	 * @param array $ex    Content_Extractor output.
	 * @param int   $limit Max keywords.
	 * @return array
	 */
	public static function rank_keywords( array $ex, int $limit = 20 ): array {
		$text = '';
		foreach ( $ex['headings'] as $h ) {
			$text .= ' ' . $h['text'];
		}
		foreach ( $ex[self::STR_TEXT_BLOCKS] as $t ) {
			$text .= ' ' . $t['text'];
		}

		$tokens = self::tokenize( $text );
		$total  = count( $tokens );

		// Unigrams (stop-word filtered, length >= 3).
		$freq = array();
		foreach ( $tokens as $w ) {
			if ( mb_strlen( $w ) < 3 || self::is_stopword( $w ) ) {
				continue;
			}
			$freq[ $w ] = ( $freq[ $w ] ?? 0 ) + 1;
		}
		arsort( $freq );

		$keywords = array();
		foreach ( array_slice( $freq, 0, $limit, true ) as $term => $count ) {
			$keywords[] = array(
				'term'  => $term,
				'count' => $count,
				'score' => $total > 0 ? round( $count / $total, 4 ) : 0,
			);
		}

		// Bigrams (neither word a stop-word).
		$bg = array();
		for ( $i = 0, $n = count( $tokens ) - 1; $i < $n; $i++ ) {
			$a = $tokens[ $i ];
			$b = $tokens[ $i + 1 ];
			if ( mb_strlen( $a ) < 3 || mb_strlen( $b ) < 3 || self::is_stopword( $a ) || self::is_stopword( $b ) ) {
				continue;
			}
			$key        = $a . ' ' . $b;
			$bg[ $key ] = ( $bg[ $key ] ?? 0 ) + 1;
		}
		arsort( $bg );
		$bigrams = array();
		foreach ( array_slice( $bg, 0, $limit, true ) as $term => $count ) {
			if ( $count < 2 ) {
				continue; // Only surface phrases that recur.
			}
			$bigrams[] = array( 'term' => $term, 'count' => $count );
		}

		return array(
			'keywords'    => $keywords,
			'bigrams'     => $bigrams,
			'total_words' => $total,
		);
	}

	/**
	 * Proposes an SEO title + meta description from page content.
	 *
	 * @param array  $ex        Content_Extractor output.
	 * @param array  $seo       Seo_Meta output.
	 * @param string $target    Optional target keyword.
	 * @param string $site_name Optional site name to append to the title.
	 * @return array
	 */
	public static function propose_meta( array $ex, array $seo, string $target = '', string $site_name = '' ): array {
		$notes = array();

		// Base title: first H1, else existing SEO title, else first heading.
		$base = '';
		foreach ( $ex['headings'] as $h ) {
			if ( 1 === (int) $h['level'] ) {
				$base = $h['text'];
				break;
			}
		}
		if ( '' === $base ) {
			$base = trim( (string) ( $seo['title'] ?? '' ) );
		}
		if ( '' === $base && ! empty( $ex['headings'] ) ) {
			$base = $ex['headings'][0]['text'];
		}
		if ( '' === $base ) {
			$base = __( 'Untitled', 'emcp-tools' );
			$notes[] = __( 'No heading found — title falls back to a placeholder.', 'emcp-tools' );
		}

		$title = $base;
		if ( '' !== $site_name && ( self::mb_len( $base ) + 3 + self::mb_len( $site_name ) ) <= 60 ) {
			$title = $base . ' | ' . $site_name;
		}
		$title = self::truncate( $title, 60 );

		// Description: first substantial text block, keyword-front-loaded.
		$body = '';
		foreach ( $ex[self::STR_TEXT_BLOCKS] as $t ) {
			if ( self::mb_len( $t['text'] ) >= 40 ) {
				$body = $t['text'];
				break;
			}
		}
		if ( '' === $body && ! empty( $ex[self::STR_TEXT_BLOCKS] ) ) {
			$body = $ex[self::STR_TEXT_BLOCKS][0]['text'];
		}

		$desc = $body;
		if ( '' !== $target && false === mb_strpos( self::mb_lower( $desc ), self::mb_lower( $target ) ) ) {
			$desc = rtrim( ucfirst( $target ), '.' ) . ': ' . $desc;
			$notes[] = __( 'Target keyword front-loaded into the description.', 'emcp-tools' );
		}
		$desc = self::truncate( $desc, 155 );
		if ( '' === $desc ) {
			$notes[] = __( 'No body text found to build a description from.', 'emcp-tools' );
		}

		return array(
			self::STR_PROPOSED_TITLE       => $title,
			self::STR_PROPOSED_DESCRIPTION => $desc,
			self::STR_TITLE_LENGTH         => self::mb_len( $title ),
			'description_length'   => self::mb_len( $desc ),
			'notes'                => $notes,
		);
	}

	/**
	 * Builds JSON-LD structured data.
	 *
	 * @param string $type     Requested type or 'auto'.
	 * @param array  $ex       Content_Extractor output.
	 * @param array  $seo      Seo_Meta output.
	 * @param array  $business Business NAP object.
	 * @param array  $faqs     FAQ pairs.
	 * @param string $url      Page URL.
	 * @return array
	 */
	public static function build_jsonld( string $type, array $ex, array $seo, array $business, array $faqs, string $url ): array {
		$notes = array();
		$name  = '';
		foreach ( $ex['headings'] as $h ) {
			if ( 1 === (int) $h['level'] ) {
				$name = $h['text'];
				break;
			}
		}
		if ( '' === $name ) {
			$name = trim( (string) ( $seo['title'] ?? '' ) );
		}

		// Resolve 'auto'.
		if ( '' === $type || 'auto' === $type ) {
			if ( ! empty( $business ) ) {
				$type = self::STR_LOCALBUSINESS;
			} elseif ( ! empty( $faqs ) ) {
				$type = 'FAQPage';
			} else {
				$type = 'Article';
			}
			$notes[] = sprintf( /* translators: %s: type */ __( 'Auto-detected schema type: %s.', 'emcp-tools' ), $type );
		}

		switch ( $type ) {
			case self::STR_LOCALBUSINESS:
				if ( empty( $business ) ) {
					$notes[] = __( 'LocalBusiness needs a business object (name/address/phone) — emitting a minimal stub.', 'emcp-tools' );
				}
				$schema = array(
					'@context' => self::STR_HTTPS_SCHEMA_ORG,
					'@type'    => self::STR_LOCALBUSINESS,
					'name'     => $business['name'] ?? $name,
				);
				if ( ! empty( $business['phone'] ) ) {
					$schema['telephone'] = (string) $business['phone'];
				}
				if ( ! empty( $business['url'] ) || '' !== $url ) {
					$schema['url'] = (string) ( $business['url'] ?? $url );
				}
				if ( ! empty( $business['price_range'] ) ) {
					$schema['priceRange'] = (string) $business['price_range'];
				}
				$address = array_filter( array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $business['street'] ?? '',
					'addressLocality' => $business['locality'] ?? '',
					'addressRegion'   => $business['region'] ?? '',
					'postalCode'      => $business['postal_code'] ?? '',
					'addressCountry'  => $business['country'] ?? '',
				) );
				if ( count( $address ) > 1 ) {
					$schema['address'] = $address;
				}
				break;

			case 'FAQPage':
				$entities = array();
				foreach ( $faqs as $f ) {
					if ( ! is_array( $f ) || empty( $f['question'] ) || empty( $f['answer'] ) ) {
						continue;
					}
					$entities[] = array(
						'@type'          => 'Question',
						'name'           => (string) $f['question'],
						'acceptedAnswer' => array( '@type' => 'Answer', 'text' => (string) $f['answer'] ),
					);
				}
				if ( empty( $entities ) ) {
					$notes[] = __( 'FAQPage needs a faqs array of {question, answer} — none provided.', 'emcp-tools' );
				}
				$schema = array(
					'@context'   => self::STR_HTTPS_SCHEMA_ORG,
					'@type'      => 'FAQPage',
					'mainEntity' => $entities,
				);
				break;

			case 'Product':
				$schema = array(
					'@context'    => self::STR_HTTPS_SCHEMA_ORG,
					'@type'       => 'Product',
					'name'        => $name,
					self::STR_DESCRIPTION => (string) ( $seo[self::STR_DESCRIPTION] ?? '' ),
				);
				break;

			case 'Service':
				$schema = array(
					'@context'    => self::STR_HTTPS_SCHEMA_ORG,
					'@type'       => 'Service',
					'name'        => $name,
					self::STR_DESCRIPTION => (string) ( $seo[self::STR_DESCRIPTION] ?? '' ),
				);
				break;

			case self::STR_VACATIONRENTAL:
				// Google vacation rental guide: identifier, 8+ images,
				// coordinates to 5 decimal places, occupancy. Missing
				// fields are listed, never silently invented.
				$rental   = $business;
				$missing  = array();
				$images   = isset( $rental['images'] ) && is_array( $rental['images'] ) ? $rental['images'] : array();
				$lat      = isset( $rental['latitude'] ) && is_numeric( $rental['latitude'] ) ? (float) $rental['latitude'] : null;
				$lng      = isset( $rental['longitude'] ) && is_numeric( $rental['longitude'] ) ? (float) $rental['longitude'] : null;
				$occupancy = isset( $rental['occupancy'] ) && is_numeric( $rental['occupancy'] ) ? (int) $rental['occupancy'] : 0;

				if ( '' === trim( (string) ( $rental[self::STR_IDENTIFIER] ?? '' ) ) ) {
					$missing[] = self::STR_IDENTIFIER;
				}
				if ( count( $images ) < 8 ) {
					$missing[] = sprintf(
						/* translators: %d: number of images provided */
						__( 'images (%d provided, 8 or more required)', 'emcp-tools' ),
						count( $images )
					);
				}
				if ( null === $lat || null === $lng ) {
					$missing[] = 'latitude and longitude';
				}
				if ( $occupancy <= 0 ) {
					$missing[] = 'occupancy';
				}
				if ( $missing ) {
					$notes[] = sprintf(
						/* translators: %s: comma-separated missing fields */
						__( 'VacationRental is missing required fields: %s. Google will not show rich results until they are supplied.', 'emcp-tools' ),
						implode( ', ', $missing )
					);
				}

				$schema = array(
					'@context'    => self::STR_HTTPS_SCHEMA_ORG,
					'@type'       => self::STR_VACATIONRENTAL,
					'name'        => (string) ( $rental['name'] ?? $name ),
					self::STR_DESCRIPTION => (string) ( $rental[self::STR_DESCRIPTION] ?? ( $seo[self::STR_DESCRIPTION] ?? '' ) ),
					self::STR_IDENTIFIER  => (string) ( $rental[self::STR_IDENTIFIER] ?? '' ),
					'image'       => array_values( $images ),
				);
				if ( null !== $lat && null !== $lng ) {
					$schema['geo'] = array(
						'@type'     => 'GeoCoordinates',
						'latitude'  => round( $lat, 5 ),
						'longitude' => round( $lng, 5 ),
					);
				}
				if ( $occupancy > 0 ) {
					$schema[self::STR_CONTAINSPLACE] = array(
						'@type'          => 'Accommodation',
						'numberOfBedrooms' => isset( $rental['bedrooms'] ) ? (int) $rental['bedrooms'] : null,
						'occupancy'      => array(
							'@type'    => 'QuantitativeValue',
							'value'    => $occupancy,
							'unitCode' => 'C62',
						),
					);
					$schema[self::STR_CONTAINSPLACE] = array_filter( $schema[self::STR_CONTAINSPLACE] );
				}
				if ( ! empty( $rental['address'] ) && is_array( $rental['address'] ) ) {
					$schema['address'] = array_merge( array( '@type' => 'PostalAddress' ), $rental['address'] );
				}
				break;

			case 'Article':
			default:
				$type   = 'Article';
				$schema = array(
					'@context'         => self::STR_HTTPS_SCHEMA_ORG,
					'@type'            => 'Article',
					'headline'         => $name,
					self::STR_DESCRIPTION      => (string) ( $seo[self::STR_DESCRIPTION] ?? '' ),
				);
				if ( '' !== $url ) {
					$schema['mainEntityOfPage'] = $url;
				}
				break;
		}

		$jsonld = function_exists( 'wp_json_encode' )
			? wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT )
			: json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );

		$out = array(
			self::STR_DETECTED_TYPE => $type,
			'jsonld'        => is_string( $jsonld ) ? $jsonld : '',
			'insert_hint'   => __( 'Insert inside a <script type="application/ld+json"> tag in the page head or via your SEO plugin.', 'emcp-tools' ),
			'notes'         => $notes,
		);
		if ( ! empty( $missing ) ) {
			$out[self::STR_MISSING_FIELDS] = $missing;
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Internal scoring/text utilities
	// -------------------------------------------------------------------------

	/**
	 * Builds one check entry.
	 *
	 * @param string $id      Check id.
	 * @param string $label   Human label.
	 * @param string $status  pass|warn|fail|inconclusive.
	 * @param string $detail  Detail line.
	 * @param string $rec     Recommendation (empty when passing).
	 * @return array
	 */
	private static function check( string $id, string $label, string $status, string $detail, string $rec ): array {
		return array(
			'id'             => $id,
			'label'          => $label,
			'status'         => $status,
			'detail'         => $detail,
			'recommendation' => $rec,
		);
	}

	/**
	 * Computes a 0-100 score (pass=1, warn=0.5, fail/inconclusive=0).
	 *
	 * @param array $checks Checks.
	 * @return int
	 */
	private static function score( array $checks ): int {
		if ( empty( $checks ) ) {
			return 0;
		}
		$sum = 0.0;
		foreach ( $checks as $c ) {
			$sum += ( 'pass' === $c['status'] ) ? 1.0 : ( 'warn' === $c['status'] ? 0.5 : 0.0 );
		}
		return (int) round( 100 * $sum / count( $checks ) );
	}

	/**
	 * Tallies pass/warn/fail counts.
	 *
	 * @param array $checks Checks.
	 * @return array
	 */
	private static function summary( array $checks ): array {
		$s = array( 'passes' => 0, 'warnings' => 0, 'failures' => 0 );
		foreach ( $checks as $c ) {
			if ( 'pass' === $c['status'] ) {
				$s['passes']++;
			} elseif ( 'warn' === $c['status'] ) {
				$s['warnings']++;
			} else {
				$s['failures']++;
			}
		}
		return $s;
	}

	/**
	 * Lowercases a string (mbstring-aware).
	 *
	 * @param string $s Input.
	 * @return string
	 */
	private static function mb_lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	/**
	 * String length (mbstring-aware).
	 *
	 * @param string $s Input.
	 * @return int
	 */
	private static function mb_len( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	/**
	 * Truncates to a max length on a word boundary, no trailing partial word.
	 *
	 * @param string $s   Input.
	 * @param int    $max Max length.
	 * @return string
	 */
	private static function truncate( string $s, int $max ): string {
		$s = trim( preg_replace( '/\s+/u', ' ', $s ) );
		if ( self::mb_len( $s ) <= $max ) {
			return $s;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max, 'UTF-8' ) : substr( $s, 0, $max );
		$sp  = mb_strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > 0 ) {
			$cut = mb_substr( $cut, 0, $sp, 'UTF-8' );
		}
		return rtrim( $cut, " ,.;:" );
	}

	/**
	 * Tokenizes text into lowercase word tokens.
	 *
	 * @param string $text Input.
	 * @return string[]
	 */
	private static function tokenize( string $text ): array {
		$text   = self::mb_lower( $text );
		$text   = preg_replace( '/[^\p{L}\p{N}\s\-]+/u', ' ', $text );
		$tokens = preg_split( '/\s+/u', trim( (string) $text ) );
		return array_values( array_filter( (array) $tokens, static function ( $t ) {
			return '' !== $t;
		} ) );
	}

	/**
	 * Whether a word is a common English stop-word.
	 *
	 * @param string $w Word (lowercase).
	 * @return bool
	 */
	private static function is_stopword( string $w ): bool {
		static $stop = null;
		if ( null === $stop ) {
			$stop = array_flip( array(
				'the', 'and', 'for', 'are', 'but', 'not', 'you', 'all', 'any', 'can', 'her', 'was', 'one', 'our',
				'out', 'his', 'has', 'had', 'how', 'its', 'who', 'get', 'use', 'your', 'with', 'this', 'that', 'from',
				'they', 'will', 'have', 'what', 'when', 'were', 'them', 'then', 'than', 'into', 'more', 'some', 'such',
				'only', 'just', 'also', 'over', 'most', 'been', 'here', 'their', 'there', 'about', 'would', 'these',
				'which', 'while', 'where', 'every', 'other', 'could', 'should', 'after', 'before', 'because',
			) );
		}
		return isset( $stop[ $w ] );
	}
}
