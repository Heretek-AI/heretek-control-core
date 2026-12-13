<?php
/**
 * Modular tool catalog registry.
 *
 * Loads domain-specific catalog files and merges runtime-gated module/builder
 * tool categories. Replaces the monolithic trait-admin-catalog.php definitions.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registry for admin tool catalog metadata.
 */
final class EMCP_Tools_Catalog_Registry {

	/**
	 * Load and merge all domain catalogs plus conditional runtime sections.
	 *
	 * @param string|null   $spectra_notice Optional notice for Spectra discovery.
	 * @param callable|null $avail          Optional availability callback for integration checks.
	 * @return array<string, array>
	 */
	public static function get_all( ?string $spectra_notice = null, ?callable $avail = null ): array {
		$dir   = __DIR__ . '/';
		$avail = $avail ?? static fn( string $method ): bool => false;
		$tools = array_merge(
			include $dir . 'catalog-elementor.php', // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			include $dir . 'catalog-wordpress.php', // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			include $dir . 'catalog-site-ops.php', // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			include $dir . 'catalog-integrations.php' // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
		);

	// Atomic elements (Elementor 4.0+). The underlying abilities are only
	// registered when Elementor >= 4.0 is active, so we mirror that gate
	// here to avoid showing toggles for tools that don't exist.
	if ( class_exists( 'EMCP_Tools_Atomic_Props' ) && EMCP_Tools_Atomic_Props::is_atomic_supported() ) {
		$tools['atomic_layout'] = array(
		'platform' => 'elementor',
		'label' => __( 'Atomic Layout (Elementor 4.0+)', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/detect-elementor-version' => array(
			'label'       => __( 'Detect Elementor Version', 'emcp-tools' ),
			'description' => __( 'Returns the Elementor version and whether atomic elements are supported.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/list-global-classes'      => array(
			'label'       => __( 'List Global Classes', 'emcp-tools' ),
			'description' => __( 'Resolves Class Manager "g-" class IDs to their names and CSS properties.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/create-global-class'      => array(
			'label'       => __( 'Create Global Class', 'emcp-tools' ),
			'description' => __( 'Create an Elementor v4 Global Class with a label + styles; returns the new g- id.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/update-global-class'      => array(
			'label'       => __( 'Update Global Class', 'emcp-tools' ),
			'description' => __( 'Update a Global Class label and/or its styles (per breakpoint/state).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/delete-global-class'      => array(
			'label'       => __( 'Delete Global Class', 'emcp-tools' ),
			'description' => __( 'Delete a Global Class by g- id (also removes it from elements using it); requires confirm:true.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
			'emcp-tools/reorder-global-classes'   => array(
			'label'       => __( 'Reorder Global Classes', 'emcp-tools' ),
			'description' => __( 'Set the Class Manager order (= CSS source order / specificity) of the v4 Global Classes.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/list-variables'           => array(
			'label'       => __( 'List Global Variables', 'emcp-tools' ),
			'description' => __( 'List Elementor design tokens with stable ids, values, types, and watermark.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/create-variable'          => array(
			'label'       => __( 'Create Global Variable', 'emcp-tools' ),
			'description' => __( 'Create an Elementor Global Variable design token.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/update-variable'          => array(
			'label'       => __( 'Update Global Variable', 'emcp-tools' ),
			'description' => __( 'Update a Global Variable label, value, type, or order.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/delete-variable'          => array(
			'label'       => __( 'Delete Global Variable', 'emcp-tools' ),
			'description' => __( 'Soft-delete a Global Variable; requires confirm:true.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
			'emcp-tools/restore-variable'         => array(
			'label'       => __( 'Restore Global Variable', 'emcp-tools' ),
			'description' => __( 'Restore a soft-deleted Global Variable.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/batch-variables'           => array(
			'label'       => __( 'Batch Global Variables', 'emcp-tools' ),
			'description' => __( 'Atomically create, update, delete, or restore multiple design tokens.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
			'emcp-tools/add-flexbox'              => array(
			'label'       => __( 'Add Flexbox', 'emcp-tools' ),
			'description' => __( 'Adds an atomic flexbox container (e-flexbox).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-div-block'            => array(
			'label'       => __( 'Add Div Block', 'emcp-tools' ),
			'description' => __( 'Adds an atomic div-block container (e-div-block).', 'emcp-tools' ),
			'badges'      => array(),
			),
		),
		);

		$tools['atomic_widgets'] = array(
		'platform' => 'elementor',
		'label' => __( 'Atomic Widgets (Elementor 4.0+)', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/add-atomic-widget'    => array(
			'label'       => __( 'Add Atomic Widget', 'emcp-tools' ),
			'description' => __( 'Universal: adds any atomic widget by type with raw $$type settings.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/update-atomic-widget' => array(
			'label'       => __( 'Update Atomic Widget', 'emcp-tools' ),
			'description' => __( 'Universal: partial-merge update on an existing atomic widget.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-heading'   => array(
			'label'       => __( 'Add Atomic Heading', 'emcp-tools' ),
			'description' => __( 'Adds an atomic heading element (e-heading).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-paragraph' => array(
			'label'       => __( 'Add Atomic Paragraph', 'emcp-tools' ),
			'description' => __( 'Adds an atomic paragraph element (e-paragraph).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-button'    => array(
			'label'       => __( 'Add Atomic Button', 'emcp-tools' ),
			'description' => __( 'Adds an atomic button element (e-button).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-image'     => array(
			'label'       => __( 'Add Atomic Image', 'emcp-tools' ),
			'description' => __( 'Adds an atomic image element (e-image).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-svg'       => array(
			'label'       => __( 'Add Atomic SVG', 'emcp-tools' ),
			'description' => __( 'Adds an atomic SVG element (e-svg).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-youtube'   => array(
			'label'       => __( 'Add Atomic YouTube', 'emcp-tools' ),
			'description' => __( 'Adds an atomic YouTube embed (e-youtube).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-video'     => array(
			'label'       => __( 'Add Atomic Video', 'emcp-tools' ),
			'description' => __( 'Adds an atomic self-hosted video (e-self-hosted-video).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/add-atomic-divider'   => array(
			'label'       => __( 'Add Atomic Divider', 'emcp-tools' ),
			'description' => __( 'Adds an atomic divider element (e-divider).', 'emcp-tools' ),
			'badges'      => array(),
			),
		),
		);
	}

	// Brand Kits (Pro). Only shown to licensed sites — the underlying
	// abilities register only for Pro, matching this gate. No 'pro' badge so
	// they are NOT auto-disabled by maybe_apply_default_disabled_tools (this
	// is a headline Pro feature, on by default for licensed users).
	if (
		class_exists( 'EMCP_Tools_Pro_Brand_Kits' )
		&& EMCP_Tools_Pro_Brand_Kits::user_has_access()
	) {
		$tools['brand_kits'] = array(
		'platform' => 'elementor',
		'label' => __( 'Brand Kits', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/list-brand-kits'           => array(
			'label'       => __( 'List Brand Kits', 'emcp-tools' ),
			'description' => __( 'Lists available premium brand kits from the cached library.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/apply-brand-kit'           => array(
			'label'       => __( 'Apply Brand Kit', 'emcp-tools' ),
			'description' => __( 'Applies a brand kit: replaces system colors + typography site-wide.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
			'emcp-tools/replace-system-colors'     => array(
			'label'       => __( 'Replace System Colors', 'emcp-tools' ),
			'description' => __( 'Replaces the four Elementor system color slots atomically.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
			'emcp-tools/replace-system-typography' => array(
			'label'       => __( 'Replace System Typography', 'emcp-tools' ),
			'description' => __( 'Replaces the four Elementor system typography slots atomically.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
		),
		);
	}

	// PHP Code Snippets (Sandbox) — free, but capability-gated and powerful,
	// so all six ship disabled-by-default (maybe_apply_default_disabled_tools
	// v4) and the admin re-enables them here. There is no "activate" tool: an
	// AI can only create drafts; a human admin activates them on the Sandbox tab.
	$tools['php_snippets'] = array(
		'platform' => 'modules',
		'label' => __( 'PHP Snippets (Sandbox)', 'emcp-tools' ),
		'tools' => array(
		'emcp-tools/validate-php-snippet' => array(
			'label'       => __( 'Validate PHP Snippet', 'emcp-tools' ),
			'description' => __( 'Statically checks snippet code (parse + security scan) without storing or running it.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
		),
		'emcp-tools/create-php-snippet'   => array(
			'label'       => __( 'Create PHP Snippet', 'emcp-tools' ),
			'description' => __( 'Creates an INACTIVE draft snippet (validated; an admin must activate it before it runs).', 'emcp-tools' ),
			'badges'      => array(),
		),
		'emcp-tools/update-php-snippet'   => array(
			'label'       => __( 'Update PHP Snippet', 'emcp-tools' ),
			'description' => __( 'Updates a snippet\'s code/settings and re-validates.', 'emcp-tools' ),
			'badges'      => array(),
		),
		'emcp-tools/get-php-snippet'      => array(
			'label'       => __( 'Get PHP Snippet', 'emcp-tools' ),
			'description' => __( 'Returns a snippet\'s code, status, shortcode, and validation report.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
		),
		'emcp-tools/list-php-snippets'    => array(
			'label'       => __( 'List PHP Snippets', 'emcp-tools' ),
			'description' => __( 'Lists PHP snippets with their status and run context.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
		),
		'emcp-tools/delete-php-snippet'   => array(
			'label'       => __( 'Delete PHP Snippet', 'emcp-tools' ),
			'description' => __( 'Permanently deletes a snippet and its sandbox file.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
		),
		),
	);

	// Sandbox Cloud (export/import) — free, always-on. Lets a sandbox artifact
	// (custom widget/block/snippet) be exported as a portable bundle and
	// imported on another site, so authored sandbox code isn't stuck to one
	// install. Both read/write in nature but low-risk (data movement, not
	// arbitrary execution) — enabled-by-default, unlike the sandboxes themselves.
	$tools['sandbox_cloud'] = array(
		'platform' => 'modules',
		'label' => __( 'Sandbox Cloud (Export / Import)', 'emcp-tools' ),
		'tools' => array(
		'emcp-tools/export-sandbox-artifact' => array(
			'label'       => __( 'Export Sandbox Artifact', 'emcp-tools' ),
			'description' => __( 'Exports a custom widget/block/snippet as a portable bundle.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
		),
		'emcp-tools/import-sandbox-artifact' => array(
			'label'       => __( 'Import Sandbox Artifact', 'emcp-tools' ),
			'description' => __( 'Imports a sandbox artifact bundle produced by export-sandbox-artifact.', 'emcp-tools' ),
			'badges'      => array(),
		),
		),
	);

	// Project Memory (Pro) — recall/remember/save-session-summary. Disabled by
	// default; the approved-guidance injection works with these off.
	$tools['memory'] = array(
		'platform' => 'modules',
		'pro'      => true,
		'label'    => __( 'Project Memory (Pro)', 'emcp-tools' ),
		'tools'    => array(
		'emcp-tools/recall' => array(
			'label'       => __( 'Recall Project Memory', 'emcp-tools' ),
			'description' => __( 'Read approved guidance + recent session summaries so the agent does not re-guess site context.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
		),
		'emcp-tools/remember' => array(
			'label'       => __( 'Remember Guidance', 'emcp-tools' ),
			'description' => __( 'Propose one guardrail/fact/convention/instruction. Stored pending until a human approves it.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
		),
		'emcp-tools/save-session-summary' => array(
			'label'       => __( 'Save Session Summary', 'emcp-tools' ),
			'description' => __( 'Record a session summary; the plugin attaches a factual digest of the actual changes.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
		),
		),
	);

	// EMCP Cloud — free module, but the tools only register once the site is
	// actually connected to a cloud account, so the whole section is gated on
	// that rather than showing toggles that control nothing.
	if ( class_exists( 'EMCP_Tools_Cloud_Module' ) && EMCP_Tools_Cloud_Module::is_enabled()
		&& class_exists( 'EMCP_Tools_Cloud' ) && EMCP_Tools_Cloud::is_connected() ) {
		$tools['cloud'] = array(
		'platform' => 'modules',
		'label'    => __( 'EMCP Cloud', 'emcp-tools' ),
		'note'     => __( 'Back up and sync your sandbox artifacts and settings to your EMCP Cloud account. These tools appear once this site is connected.', 'emcp-tools' ),
		'tools'    => array(
			'emcp-tools/cloud-status'      => array(
			'label'       => __( 'Cloud Status', 'emcp-tools' ),
			'description' => __( 'Plan, limits, and usage for the connected account.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/cloud-list'        => array(
			'label'       => __( 'Cloud List', 'emcp-tools' ),
			'description' => __( 'List the artifacts backed up to your account, optionally by kind.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/cloud-backup'      => array(
			'label'       => __( 'Cloud Backup', 'emcp-tools' ),
			'description' => __( 'Back up a local sandbox artifact (block, widget, or PHP snippet) to your account.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/cloud-pull'        => array(
			'label'       => __( 'Cloud Pull', 'emcp-tools' ),
			'description' => __( 'Pull a cloud artifact into this site by UUID. It lands as a new inactive draft.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/cloud-config-sync' => array(
			'label'       => __( 'Cloud Config Sync', 'emcp-tools' ),
			'description' => __( 'Push or pull a config blob (settings, brand kit, tool toggles) to or from EMCP Cloud.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/cloud-config-inspect' => array(
			'label' => __( 'Inspect Managed Settings', 'emcp-tools' ),
			'description' => __( 'Read the fixed managed settings allowlist for Cloud profile previews. No settings are changed.', 'emcp-tools' ),
			'badges' => array(),
			),
			'emcp-tools/cloud-safe-updates' => array(
			'label' => __( 'Cloud Safe Updates', 'emcp-tools' ),
			'description' => __( 'Inspect WordPress updates and prepare an approved maintenance window with independent snapshot recovery.', 'emcp-tools' ),
			'badges' => array( 'destructive' ),
			),
			'emcp-tools/cloud-config-deploy' => array(
			'label' => __( 'Deploy Managed Settings', 'emcp-tools' ),
			'description' => __( 'Apply an explicitly approved revision, read its receipt, or restore its before-image when affected settings have not changed.', 'emcp-tools' ),
			'badges' => array(),
			),
		),
		);

		$tools['marketplace'] = array(
		'platform' => 'modules',
		'label'    => __( 'Marketplace', 'emcp-tools' ),
		'note'     => __( 'Browse and install published EMCP Cloud marketplace listings. An install always lands as a new inactive draft for you to review before it runs.', 'emcp-tools' ),
		'tools'    => array(
			'emcp-tools/cloud-marketplace-list'    => array(
			'label'       => __( 'Marketplace List', 'emcp-tools' ),
			'description' => __( 'Browse published marketplace listings (blocks, widgets, snippets).', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/cloud-marketplace-install' => array(
			'label'       => __( 'Marketplace Install', 'emcp-tools' ),
			'description' => __( 'Install a listing by slug. It is imported as a new inactive draft.', 'emcp-tools' ),
			'badges'      => array(),
			),
		),
		);
	}

	// Image Optimization — free, opt-in module (it mutates uploads). One tool;
	// the compression and WebP pipeline itself is settings, not MCP surface.
	if ( class_exists( 'EMCP_Tools_Image_Optimization_Module' ) && EMCP_Tools_Image_Optimization_Module::module_is_active() ) {
		$tools['image_optimization'] = array(
		'platform' => 'modules',
		'label'    => __( 'Image Optimization', 'emcp-tools' ),
		'note'     => __( 'Compression, WebP generation, and the bulk optimizer are configured on the Modules tab. This is the one operation exposed over MCP.', 'emcp-tools' ),
		'tools'    => array(
			'emcp-tools/resize-media' => array(
			'label'       => __( 'Resize Media', 'emcp-tools' ),
			'description' => __( 'Resize a Media Library image in place (scale to fit, or crop to exact size). The attachment id and URLs are unchanged, and the original is backed up.', 'emcp-tools' ),
			'badges'      => array(),
			),
		),
		);
	}

	// EMCP Themer — free, module-gated. The template CPT lives under its own
	// top-level menu, but the tools belong on this grid like every other
	// domain, so an admin can see and toggle them individually. All nine are
	// on by default; the module toggle on the Modules tab remains the single
	// kill switch for the whole feature.
	if ( class_exists( 'EMCP_Tools_Themer_Module' ) && EMCP_Tools_Themer_Module::is_enabled() ) {
		$tools['themer'] = array(
		'platform' => 'modules',
		'label'    => __( 'EMCP Themer (theme builder)', 'emcp-tools' ),
		'note'     => __( 'Build headers, footers, and single/archive/search/404 layouts with any page builder, then decide where each one applies. Template CONTENT is built with the Gutenberg or Elementor tools against the returned template_id; these tools create and route the templates.', 'emcp-tools' ),
		'tools'    => array(
			'emcp-tools/create-theme-template'   => array(
			'label'       => __( 'Create Theme Template', 'emcp-tools' ),
			'description' => __( 'Create a typed theme template (header, footer, single, archive, search, 404).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/list-theme-templates'    => array(
			'label'       => __( 'List Theme Templates', 'emcp-tools' ),
			'description' => __( 'List theme templates, optionally filtered by type.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/get-theme-template'      => array(
			'label'       => __( 'Get Theme Template', 'emcp-tools' ),
			'description' => __( 'Full detail for one template: type, conditions, detected builder, content status.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/update-theme-template'   => array(
			'label'       => __( 'Update Theme Template', 'emcp-tools' ),
			'description' => __( "Update a template's title or type.", 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/set-template-conditions' => array(
			'label'       => __( 'Set Template Conditions', 'emcp-tools' ),
			'description' => __( 'Set where a template applies. Granular selectors, Exclude rules, and priority require Pro.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/delete-theme-template'   => array(
			'label'       => __( 'Delete Theme Template', 'emcp-tools' ),
			'description' => __( 'Delete a theme template.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
			'emcp-tools/resolve-template'        => array(
			'label'       => __( 'Resolve Template', 'emcp-tools' ),
			'description' => __( 'Show which template wins each slot (header/body/footer) for a given post or context. Use it to debug conditions.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/list-condition-targets'  => array(
			'label'       => __( 'List Condition Targets', 'emcp-tools' ),
			'description' => __( 'Discovery: the selectors and objects a template can target, so conditions are built from real values.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/list-dynamic-sources'    => array(
			'label'       => __( 'List Dynamic Sources', 'emcp-tools' ),
			'description' => __( 'Discovery: the dynamic sources this site offers, what each produces, and where each can be used (widget, block, Elementor tag, block binding).', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
		),
		);
	}

	// Themer PHP Templates — free, capability-gated + master-switch-gated;
	// disabled by default. AI authors DRAFTS; a human attaches one in a
	// template metabox (the execution gate). Registered only when the Themer
	// module is active, alongside where the feature actually lives.
	if ( class_exists( 'EMCP_Tools_Themer_Module' ) && EMCP_Tools_Themer_Module::is_enabled() ) {
		$tools['themer_php'] = array(
		'platform' => 'modules',
		'label'    => __( 'Themer PHP Templates', 'emcp-tools' ),
		'tools'    => array(
			'emcp-tools/create-theme-php-template' => array(
			'label'       => __( 'Create Theme PHP Template', 'emcp-tools' ),
			'description' => __( 'Create a validated DRAFT PHP region template (never runs until a human attaches it).', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/list-theme-php-templates'  => array(
			'label'       => __( 'List Theme PHP Templates', 'emcp-tools' ),
			'description' => __( 'List draft PHP templates.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/get-theme-php-template'    => array(
			'label'       => __( 'Get Theme PHP Template', 'emcp-tools' ),
			'description' => __( 'Return one PHP template with its validation report.', 'emcp-tools' ),
			'badges'      => array( 'read-only' ),
			),
			'emcp-tools/update-theme-php-template' => array(
			'label'       => __( 'Update Theme PHP Template', 'emcp-tools' ),
			'description' => __( 'Update a PHP template and re-validate.', 'emcp-tools' ),
			'badges'      => array(),
			),
			'emcp-tools/delete-theme-php-template' => array(
			'label'       => __( 'Delete Theme PHP Template', 'emcp-tools' ),
			'description' => __( 'Delete a PHP template and its sandbox file.', 'emcp-tools' ),
			'badges'      => array( 'destructive' ),
			),
		),
		);
	}

	// SEO & Accessibility toolkit (Pro) + Widget Builder (Pro). ALWAYS added
	// to the catalog so free users see the (locked) Pro surface; get_all_tools()
	// flags each 'pro' category "Requires EMCP Pro" and disables its toggles on
	// free builds, and the abilities themselves stay license-gated. Bare block
	// keeps the two category assignments grouped.
	{
		$tools['seo'] = array(
		'platform' => 'wordpress',
		'pro'      => true,
		'label' => __( 'SEO', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/audit-page-seo'                => array(
			'label'       => __( 'Audit Page SEO', 'emcp-tools' ),
			'description' => __( 'Scored on-page SEO report (H1, title/meta, canonical, alts, links, word count).', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/extract-keywords-from-content' => array(
			'label'       => __( 'Extract Keywords', 'emcp-tools' ),
			'description' => __( 'Frequency keyword + phrase extraction from page content.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/generate-meta-tags'            => array(
			'label'       => __( 'Generate Meta Tags', 'emcp-tools' ),
			'description' => __( 'Proposes (apply:true writes to Yoast/Rank Math) an SEO title and meta description. Dry-run by default.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/generate-schema-markup'        => array(
			'label'       => __( 'Generate Schema Markup', 'emcp-tools' ),
			'description' => __( 'Generates (apply:true writes) JSON-LD structured data (Article, LocalBusiness, FAQPage, VacationRental, etc.) for any post type, in the page head or an Elementor widget, after checking the page for duplicates. Dry-run by default.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/list-page-schema'              => array(
			'label'       => __( 'List Page Schema', 'emcp-tools' ),
			'description' => __( 'Lists the JSON-LD on a published page, with its types, rating markup and where it comes from, so new schema is not added twice. Read-only.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/set-social-image'              => array(
			'label'       => __( 'Set Social Image', 'emcp-tools' ),
			'description' => __( 'Sets the Open Graph + Twitter share image (Yoast / Rank Math) so link previews use the image you choose, not the first content image.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
		),
		);

		$tools['a11y'] = array(
		'platform' => 'elementor',
		'label' => __( 'Accessibility', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/audit-page-a11y'           => array(
			'label'       => __( 'Audit Page Accessibility', 'emcp-tools' ),
			'description' => __( 'WCAG-oriented report: contrast, alts, heading order, link text, form labels.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/fix-color-contrast'        => array(
			'label'       => __( 'Fix Color Contrast', 'emcp-tools' ),
			'description' => __( 'Proposes (apply:true to write) adjusted text colors so failing pairs meet WCAG AA. Dry-run by default.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'destructive' ),
			),
			'emcp-tools/add-alt-text-from-context' => array(
			'label'       => __( 'Add Alt Text from Context', 'emcp-tools' ),
			'description' => __( 'Proposes (apply:true to write) alt text for images lacking it, from filename/heading/title. Dry-run by default.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'destructive' ),
			),
		),
		);

		$tools['widget_builder'] = array(
		'platform' => 'elementor',
		'pro'      => true,
		'label' => __( 'Widget Builder (Pro)', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/list-control-types'   => array(
			'label'       => __( 'List Control Types', 'emcp-tools' ),
			'description' => __( 'Returns the control types and template syntax for building widget specs.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/validate-widget-spec' => array(
			'label'       => __( 'Validate Widget Spec', 'emcp-tools' ),
			'description' => __( 'Validates a widget spec and dry-runs the generator without saving.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/create-custom-widget' => array(
			'label'       => __( 'Create Custom Widget', 'emcp-tools' ),
			'description' => __( 'Generates a custom Elementor widget from a spec into an isolated sandbox as an inactive draft. You activate it in Sandbox, Widgets.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/update-custom-widget' => array(
			'label'       => __( 'Update Custom Widget', 'emcp-tools' ),
			'description' => __( 'Replaces a custom widget\'s spec and regenerates its code.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/get-custom-widget'    => array(
			'label'       => __( 'Get Custom Widget', 'emcp-tools' ),
			'description' => __( 'Returns a custom widget\'s spec, generated PHP, status, and last error.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/list-custom-widgets'  => array(
			'label'       => __( 'List Custom Widgets', 'emcp-tools' ),
			'description' => __( 'Lists all generated custom widgets with their status.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/set-widget-status'    => array(
			'label'       => __( 'Set Widget Status', 'emcp-tools' ),
			'description' => __( 'Returns a custom widget to draft. Activation is yours, in Sandbox, Widgets.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/delete-custom-widget' => array(
			'label'       => __( 'Delete Custom Widget', 'emcp-tools' ),
			'description' => __( 'Permanently deletes a custom widget and its sandbox file.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'destructive' ),
			),
		),
		);

		$tools['block_builder'] = array(
		'platform' => 'gutenberg',
		'pro'      => true,
		'label' => __( 'Block Builder (Pro)', 'emcp-tools' ),
		'tools' => array(
			'emcp-tools/list-block-control-types' => array(
			'label'       => __( 'List Block Control Types', 'emcp-tools' ),
			'description' => __( 'Returns the attribute types and template syntax for building block specs.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/validate-block-spec'      => array(
			'label'       => __( 'Validate Block Spec', 'emcp-tools' ),
			'description' => __( 'Validates a block spec and dry-runs the generator without saving.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/create-custom-block'      => array(
			'label'       => __( 'Create Custom Block', 'emcp-tools' ),
			'description' => __( 'Generates a custom Gutenberg block from a spec into an isolated sandbox as an inactive draft. You activate it in Sandbox, Blocks.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/update-custom-block'      => array(
			'label'       => __( 'Update Custom Block', 'emcp-tools' ),
			'description' => __( 'Replaces a custom block\'s spec and regenerates its code.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/get-custom-block'          => array(
			'label'       => __( 'Get Custom Block', 'emcp-tools' ),
			'description' => __( 'Returns a custom block\'s spec, generated code, status, and last error.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/list-custom-blocks'        => array(
			'label'       => __( 'List Custom Blocks', 'emcp-tools' ),
			'description' => __( 'Lists all generated custom blocks with their status.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'read-only' ),
			),
			'emcp-tools/set-block-status'          => array(
			'label'       => __( 'Set Block Status', 'emcp-tools' ),
			'description' => __( 'Returns a custom block to draft. Activation is yours, in Sandbox, Blocks.', 'emcp-tools' ),
			'badges'      => array( 'pro' ),
			),
			'emcp-tools/delete-custom-block'       => array(
			'label'       => __( 'Delete Custom Block', 'emcp-tools' ),
			'description' => __( 'Permanently deletes a custom block and its sandbox file.', 'emcp-tools' ),
			'badges'      => array( 'pro', 'destructive' ),
			),
		),
		);
	}

	if ( class_exists( 'EMCP_Tools_Bricks_Integration' ) ) {
		$tools = array_merge( $tools, EMCP_Tools_Bricks_Integration::admin_categories() );
	}
	if (class_exists('EMCP_Tools_Beaver_Integration')) { $tools=array_merge($tools,EMCP_Tools_Beaver_Integration::admin_categories()); }
	if (class_exists('EMCP_Tools_Visual_Composer_Integration')) { $tools=array_merge($tools,EMCP_Tools_Visual_Composer_Integration::admin_categories()); }
	if (class_exists('EMCP_Tools_WPBakery_Integration')) { $tools=array_merge($tools,EMCP_Tools_WPBakery_Integration::admin_categories()); }
	if (class_exists('EMCP_Tools_Kirki_Integration')) { $tools=array_merge($tools,EMCP_Tools_Kirki_Integration::admin_categories()); }
	if (class_exists('EMCP_Tools_Oxygen_Integration')) { $tools=array_merge($tools,EMCP_Tools_Oxygen_Integration::admin_categories()); }
	if ( class_exists( 'EMCP_Tools_Breakdance_Integration' ) ) {
		$tools = array_merge( $tools, EMCP_Tools_Breakdance_Integration::admin_categories() );
	}
	if ( class_exists( 'EMCP_Tools_Avada_Integration' ) ) {
		$tools = array_merge( $tools, EMCP_Tools_Avada_Integration::admin_categories() );
	}
	if ( class_exists( 'EMCP_Tools_Flatsome_Integration' ) ) { $tools = array_merge($tools, EMCP_Tools_Flatsome_Integration::admin_categories(), EMCP_Tools_Flatsome_Theme_Integration::admin_categories()); }
	if ( class_exists( 'EMCP_Tools_Thrive_Integration' ) ) { $tools = array_merge( $tools, EMCP_Tools_Thrive_Integration::admin_categories() ); }
	if ( class_exists( 'EMCP_Tools_Divi_Integration' ) ) {
		$tools = array_merge( $tools, EMCP_Tools_Divi_Integration::admin_categories() );
	}
	foreach ( array('theme_astra_spectra'=>array('spectra','Astra'), 'theme_kadence'=>array('kadence-blocks','Kadence'), 'theme_generatepress'=>array('generateblocks','GeneratePress')) as $category => $split ) {
		if (!isset($tools[$category])) { continue; }
		[$id,$label]=$split;
		$tools[$category]['label']=$label;
		$tools[$category]['note']='Theme settings only. The block plugin has its own integration and tools tab.';
		unset($tools[$category]['notice']);
		$compat=array();
		foreach (array('read','write') as $mode) {
		$slug='emcp-tools/'.$id.'-'.$mode;
		if(isset($tools[$category]['tools'][$slug])) { $compat[$slug]=$tools[$category]['tools'][$slug]; unset($tools[$category]['tools'][$slug]); }
		}
		$tools[$id.'_compatibility']=array('platform'=>$id,'label'=>'Compatibility','note'=>'Existing dispatcher names remain supported. Use individual tools for new workflows.','pro'=>$id==='generateblocks','tools'=>$compat);
	}
	// Preserve existing tool names and choices while separating their owners.
	$blocksy_legacy=$tools['theme_blocksy']['tools'];
	$tools['blocksy-blocks_compatibility']=array('platform'=>'blocksy-blocks','label'=>__('Compatibility','emcp-tools'),'pro'=>true,'tools'=>array_intersect_key($blocksy_legacy,array_flip(array('emcp-tools/blocksy-blocks-read','emcp-tools/blocksy-blocks-write'))));
	$tools['blocksy_companion_extensions']=array('platform'=>'plugins','group'=>'other','label'=>__('Blocksy Companion: Extensions','emcp-tools'),'pro'=>true,'tools'=>array_intersect_key($blocksy_legacy,array_flip(array('emcp-tools/blocksy-extensions-read','emcp-tools/blocksy-extensions-write'))));
	unset($tools['theme_blocksy']);
	foreach(array(
		'blocksy-theme'=>array('themes','Blocksy Theme','EMCP_Tools_Blocksy_Theme_Integration',array('get-context','get-settings','get-design-settings'),array('update-settings')),
		'blocksy-content'=>array('plugins','Blocksy Companion: Content Blocks','EMCP_Tools_Blocksy_Content_Integration',array('get-context','list-content-blocks','get-content-block','list-hooks'),array('create-content-block','update-content-block','publish-content-block','unpublish-content-block')),
	) as $id=>$spec) {
		$entries=array();
		foreach(array('read','write') as $mode) { $entries['emcp-tools/'.$id.'-'.$mode]=array('label'=>$spec[1].' '.ucfirst($mode),'description'=>$id==='blocksy-theme'?__('Native theme layout settings and read-only design configuration.','emcp-tools'):__('Native Pro templates, hooks and popups. Create disabled drafts, edit content and explicitly publish.','emcp-tools'),'operations'=>$spec[$mode==='read'?3:4],'badges'=>$mode==='read'?array('read-only','pro'):array('pro'),'available'=>class_exists($spec[2]) && (new $spec[2]())->is_available(),'requires'=>array('name'=>$id==='blocksy-theme'?'Blocksy':'Blocksy Companion Pro','kind'=>$id==='blocksy-theme'?'theme':'plugin')); }
		$tools[$id]=array('platform'=>$spec[0],'group'=>'other','label'=>$spec[1],'pro'=>true,'tools'=>$entries);
	}
	if ( class_exists( 'EMCP_Tools_Block_Pack_Integration' ) ) {
		$tools = array_merge( $tools, EMCP_Tools_Block_Pack_Integration::admin_categories() );
	}
	if ( isset( $tools['spectra_discovery'] ) ) {
		$tools['spectra_discovery']['notice'] = $spectra_notice ?? '';
	}
	return $tools;
	}
}
