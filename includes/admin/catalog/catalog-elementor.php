<?php
/**
 * Elementor core tool catalog.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function emcp_tools_catalog_elementor(): array {
	return array(
		'query'            => array(
			'platform' => 'elementor',
			'label' => __( 'Query & Discovery', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-widgets'         => array(
					'label'       => __( 'List Widgets', 'emcp-tools' ),
					'description' => __( 'Lists all available Elementor widget types and their names.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-widget-schema'    => array(
					'label'       => __( 'Get Widget Schema', 'emcp-tools' ),
					'description' => __( 'Returns the JSON schema for a specific widget type.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-page-structure'   => array(
					'label'       => __( 'Get Page Structure', 'emcp-tools' ),
					'description' => __( 'Returns the full Elementor element tree for a page.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-page-snapshot'    => array(
					'label'       => __( 'Get Page Snapshot', 'emcp-tools' ),
					'description' => __( 'One normalized page digest: structure, tokens-in-use, responsive overrides, content outline, SEO-lite (+ opt-in performance/a11y/seo).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-element-settings' => array(
					'label'       => __( 'Get Element Settings', 'emcp-tools' ),
					'description' => __( 'Returns the settings of a specific element by ID.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/list-pages'           => array(
					'label'       => __( 'List Pages', 'emcp-tools' ),
					'description' => __( 'Lists all pages/posts that use Elementor.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/list-templates'       => array(
					'label'       => __( 'List Templates', 'emcp-tools' ),
					'description' => __( 'Lists all saved Elementor templates.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-global-settings'  => array(
					'label'       => __( 'Get Global Settings', 'emcp-tools' ),
					'description' => __( 'Returns global colors, typography, and theme settings.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
			),
		),
		'page'             => array(
			'platform' => 'elementor',
			'label' => __( 'Page Management', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/create-page'          => array(
					'label'       => __( 'Create Page', 'emcp-tools' ),
					'description' => __( 'Creates a new WordPress page with Elementor enabled.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-page-settings' => array(
					'label'       => __( 'Update Page Settings', 'emcp-tools' ),
					'description' => __( 'Updates Elementor page-level settings (layout, canvas, etc).', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-page-content'  => array(
					'label'       => __( 'Delete Page Content', 'emcp-tools' ),
					'description' => __( 'Removes all Elementor content from a page.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/import-template'      => array(
					'label'       => __( 'Import Template', 'emcp-tools' ),
					'description' => __( 'Imports an Elementor template JSON into a page.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/export-page'          => array(
					'label'       => __( 'Export Page', 'emcp-tools' ),
					'description' => __( 'Exports a page\'s Elementor data as JSON.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/regenerate-css' => array(
					'label' => __( 'Regenerate CSS & Data', 'emcp-tools' ),
					'description' => __( 'Clears Elementor CSS and render/asset caches for one page, or site-wide with administrator permission and confirmation.', 'emcp-tools' ),
					'badges' => array(),
				),
			),
		),
		'layout'           => array(
			'platform' => 'elementor',
			'label' => __( 'Layout & Structure', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/add-container'     => array(
					'label'       => __( 'Add Container', 'emcp-tools' ),
					'description' => __( 'Adds a new flexbox container to a page or inside another container.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/move-element'      => array(
					'label'       => __( 'Move Element', 'emcp-tools' ),
					'description' => __( 'Moves an element to a new parent or position.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/remove-element'    => array(
					'label'       => __( 'Remove Element', 'emcp-tools' ),
					'description' => __( 'Removes an element and all its children from the page.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/duplicate-element'    => array(
					'label'       => __( 'Duplicate Element', 'emcp-tools' ),
					'description' => __( 'Creates a deep copy of an element and inserts it after the original.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-container'     => array(
					'label'       => __( 'Update Container', 'emcp-tools' ),
					'description' => __( 'Updates settings on an existing container element.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/get-container-schema' => array(
					'label'       => __( 'Get Container Schema', 'emcp-tools' ),
					'description' => __( 'Returns the JSON schema for container settings.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/find-element'         => array(
					'label'       => __( 'Find Element', 'emcp-tools' ),
					'description' => __( 'Finds elements by type, settings, or CSS class within a page.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/update-element'       => array(
					'label'       => __( 'Update Element', 'emcp-tools' ),
					'description' => __( 'Updates settings on any element (widget or container) by ID. Also writes v4 atomic styles / editor_settings when included.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/batch-update'         => array(
					'label'       => __( 'Batch Update', 'emcp-tools' ),
					'description' => __( 'Applies multiple element updates in a single call.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/set-element-label'    => array(
					'label'       => __( 'Set Element Label', 'emcp-tools' ),
					'description' => __( 'Sets an element\'s Navigator label (editor_settings.title).', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/reorder-elements'     => array(
					'label'       => __( 'Reorder Elements', 'emcp-tools' ),
					'description' => __( 'Reorders child elements within a container.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'widgets'          => array(
			'platform' => 'elementor',
			'label' => __( 'Widgets', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/add-free-widget' => array(
					'label'       => __( 'Add Widget', 'emcp-tools' ),
					'description' => __( 'Adds any free/core Elementor widget by type (discover with list-widgets / get-widget-schema).', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/add-pro-widget'  => array(
					'label'       => __( 'Add Pro Widget', 'emcp-tools' ),
					'description' => __( 'Adds an Elementor Pro / WooCommerce widget by type. Registers only when Elementor Pro is active.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/update-widget'   => array(
					'label'       => __( 'Update Widget', 'emcp-tools' ),
					'description' => __( 'Updates settings on an existing widget (partial merge).', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'template'         => array(
			'platform' => 'elementor',
			'label' => __( 'Templates', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/save-as-template' => array(
					'label'       => __( 'Save as Template', 'emcp-tools' ),
					'description' => __( 'Saves the current page content as a reusable template.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/apply-template'       => array(
					'label'       => __( 'Apply Template', 'emcp-tools' ),
					'description' => __( 'Applies a saved template to a target page.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/create-elementor-theme-template' => array(
					'label'       => __( 'Create Elementor Theme Template', 'emcp-tools' ),
					'description' => __( 'Creates a native Elementor Pro theme builder template (header, footer, single, archive, etc). For the builder-agnostic EMCP Themer, use create-theme-template.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/set-elementor-template-conditions' => array(
					'label'       => __( 'Set Elementor Template Conditions', 'emcp-tools' ),
					'description' => __( 'Sets display conditions on a native Elementor Pro theme builder template.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/list-dynamic-tags'    => array(
					'label'       => __( 'List Dynamic Tags', 'emcp-tools' ),
					'description' => __( 'Lists all available dynamic tags and their categories.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro', 'read-only' ),
				),
				'emcp-tools/set-dynamic-tag'      => array(
					'label'       => __( 'Set Dynamic Tag', 'emcp-tools' ),
					'description' => __( 'Sets a dynamic tag on a specific element setting.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/create-popup'         => array(
					'label'       => __( 'Create Popup', 'emcp-tools' ),
					'description' => __( 'Creates an Elementor popup template.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/set-popup-settings'   => array(
					'label'       => __( 'Set Popup Settings', 'emcp-tools' ),
					'description' => __( 'Sets triggers, conditions, and timing on a popup template.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
			),
		),
		'global'           => array(
			'platform' => 'elementor',
			'label' => __( 'Global Settings', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/update-global-colors'     => array(
					'label'       => __( 'Update Global Colors', 'emcp-tools' ),
					'description' => __( 'Updates the site-wide Elementor color palette.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-global-typography' => array(
					'label'       => __( 'Update Global Typography', 'emcp-tools' ),
					'description' => __( 'Updates the site-wide Elementor typography presets.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'composite'        => array(
			'platform' => 'elementor',
			'label' => __( 'Composite', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/build-page' => array(
					'label'       => __( 'Build Page', 'emcp-tools' ),
					'description' => __( 'Creates a complete page from a declarative structure in one call.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'stock_images'     => array(
			'platform' => 'wordpress',
			'label' => __( 'Stock & Media Images', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-media'       => array(
					'label'       => __( 'List Media', 'emcp-tools' ),
					'description' => __( 'Lists and searches images already in the WordPress Media Library (the site\'s own uploads).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-media'        => array(
					'label'       => __( 'Get Media', 'emcp-tools' ),
					'description' => __( 'Full detail of one attachment (sizes, metadata, alt/caption).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/upload-media'     => array(
					'label'       => __( 'Upload Media', 'emcp-tools' ),
					'description' => __( 'Upload a LOCAL file from the client machine into the Media Library by passing its base64 bytes (companion to sideload-image, which fetches a server-reachable URL). Only WordPress-allowed file types.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-media'     => array(
					'label'       => __( 'Update Media', 'emcp-tools' ),
					'description' => __( 'Edit an attachment\'s alt text, title, caption, description.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-media'     => array(
					'label'       => __( 'Delete Media', 'emcp-tools' ),
					'description' => __( 'Delete an attachment (permanent; requires confirm).', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/search-images'    => array(
					'label'       => __( 'Search Images', 'emcp-tools' ),
					'description' => __( 'Searches a stock-photo provider (Unsplash, Pexels, or Pixabay) for images. Core WordPress tool, available without Elementor. Needs a free provider API key (Connection tab).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/sideload-image'   => array(
					'label'       => __( 'Sideload Image', 'emcp-tools' ),
					'description' => __( 'Downloads an external image URL into the WordPress Media Library. Core WordPress tool, available without Elementor.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/add-stock-image'  => array(
					'label'       => __( 'Add Stock Image', 'emcp-tools' ),
					'description' => __( 'Searches, downloads, and adds a stock image to the page in one call.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'svg_icons'        => array(
			'platform' => 'elementor',
			'label' => __( 'SVG Icons', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/upload-svg-icon'  => array(
					'label'       => __( 'Upload SVG Icon', 'emcp-tools' ),
					'description' => __( 'Uploads an SVG icon (from URL or raw markup) for use with icon/icon-box widgets.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'custom_code'      => array(
			'platform' => 'elementor',
			'label' => __( 'Custom Code', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/add-custom-css'     => array(
					'label'       => __( 'Add Custom CSS', 'emcp-tools' ),
					'description' => __( 'Adds custom CSS to a specific element or the entire page.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/add-custom-js'      => array(
					'label'       => __( 'Add Custom JavaScript', 'emcp-tools' ),
					'description' => __( 'Adds a JavaScript snippet to a page via an HTML widget.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/add-code-snippet'   => array(
					'label'       => __( 'Add Code Snippet', 'emcp-tools' ),
					'description' => __( 'Creates a site-wide Custom Code snippet for head/body injection.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/list-code-snippets' => array(
					'label'       => __( 'List Code Snippets', 'emcp-tools' ),
					'description' => __( 'Lists all existing Custom Code snippets.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro', 'read-only' ),
				),
				'emcp-tools/update-code-snippet' => array(
					'label'       => __( 'Update Code Snippet', 'emcp-tools' ),
					'description' => __( 'Changes the code, title, location, priority, status or jQuery option of a Custom Code snippet. Undo from History.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro' ),
				),
				'emcp-tools/delete-code-snippet' => array(
					'label'       => __( 'Delete Code Snippet', 'emcp-tools' ),
					'description' => __( 'Moves a Custom Code snippet to the trash, or deletes it permanently with confirm. Undo from History. Disabled by default.', 'emcp-tools' ),
					'badges'      => array( 'elementor-pro', 'destructive' ),
				),
			),
		),
		'find_replace'     => array(
			'platform' => 'elementor',
			'pro'      => true,
			'label'    => __( 'Find and Replace', 'emcp-tools' ),
			'note'     => __( 'Find literal text across Elementor pages, preview a replacement, then replace it page by page. Each page gets its own History entry that undo restores exactly. Links, templates and global widgets are opt-in.', 'emcp-tools' ),
			'tools'    => array(
				'emcp-tools/find-text'    => array(
					'label'       => __( 'Find Text', 'emcp-tools' ),
					'description' => __( 'Every Elementor widget setting that holds a text, with excerpts, what can be replaced and what was skipped.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/replace-text' => array(
					'label'       => __( 'Replace Text', 'emcp-tools' ),
					'description' => __( 'Dry run first, then replaces the text page by page with one undoable History entry per page.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
			),
		),
	);
}
