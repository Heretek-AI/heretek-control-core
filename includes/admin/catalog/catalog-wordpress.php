<?php
/**
 * WordPress core & Gutenberg tool catalog.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function emcp_tools_catalog_wordpress(): array {
	return array(
		'gutenberg_blocks' => array(
			'platform' => 'gutenberg',
			'label' => __( 'Gutenberg Blocks', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-blocks'      => array(
					'label'       => __( 'List Blocks', 'emcp-tools' ),
					'description' => __( 'Lists registered block types (name, title, category).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-block-schema' => array(
					'label'       => __( 'Get Block Schema', 'emcp-tools' ),
					'description' => __( 'Returns a block\'s attributes, supports, and a markup example.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-post-blocks'  => array(
					'label'       => __( 'Get Post Blocks', 'emcp-tools' ),
					'description' => __( 'Returns a post\'s block tree with an index path per block.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/list-patterns'    => array(
					'label'       => __( 'List Patterns', 'emcp-tools' ),
					'description' => __( 'Lists registered block patterns.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/add-block'        => array(
					'label'       => __( 'Add Block', 'emcp-tools' ),
					'description' => __( 'Inserts block markup into a post at a position.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-block'     => array(
					'label'       => __( 'Update Block', 'emcp-tools' ),
					'description' => __( 'Replaces the block at an index path with new markup.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/remove-block'     => array(
					'label'       => __( 'Remove Block', 'emcp-tools' ),
					'description' => __( 'Deletes the block at an index path.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/move-block'       => array(
					'label'       => __( 'Move Block', 'emcp-tools' ),
					'description' => __( 'Moves a block to a new position.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/duplicate-block'  => array(
					'label'       => __( 'Duplicate Block', 'emcp-tools' ),
					'description' => __( 'Clones the block at a path and inserts the copy after it.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/insert-pattern'   => array(
					'label'       => __( 'Insert Pattern', 'emcp-tools' ),
					'description' => __( 'Inserts a registered block pattern into a post.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'wp_nav_menus'     => array(
			'platform' => 'wordpress',
			'label' => __( 'Navigation Menus', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/menu-read'  => array(
					'label'       => __( 'Menu Read', 'emcp-tools' ),
					'description' => __( 'Read nav menus: list menus, get a menu\'s nested item tree, list theme locations, render a menu to HTML. Call with no operation to list read operations.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/menu-write' => array(
					'label'       => __( 'Menu Write', 'emcp-tools' ),
					'description' => __( 'Manage nav menus: create/rename/delete menus, assign theme locations, and add/update/delete/reorder items. Call with no operation to list write operations.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'wp_content'       => array(
			'platform' => 'wordpress',
			'label' => __( 'WordPress Content', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-post-types' => array(
					'label'       => __( 'List Post Types', 'emcp-tools' ),
					'description' => __( 'Lists registered post types (posts, pages, CPTs).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/list-taxonomies' => array(
					'label'       => __( 'List Taxonomies', 'emcp-tools' ),
					'description' => __( 'Lists taxonomies and optionally their terms.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/create-post'     => array(
					'label'       => __( 'Create Post', 'emcp-tools' ),
					'description' => __( 'Creates a post/page/CPT with content, terms, meta, featured image.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/get-post'        => array(
					'label'       => __( 'Get Post', 'emcp-tools' ),
					'description' => __( 'Returns a post\'s content, terms, meta, and featured image.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-page-html'   => array(
					'label'       => __( 'Get Page HTML', 'emcp-tools' ),
					'description' => __( 'Fetches chunked public front-end response HTML from this site. JavaScript is not executed.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/update-post'     => array(
					'label'       => __( 'Update Post', 'emcp-tools' ),
					'description' => __( 'Partial update of a post/page/CPT.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/list-posts'      => array(
					'label'       => __( 'List Posts', 'emcp-tools' ),
					'description' => __( 'Lists/searches posts, pages, or any CPT (compact).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/delete-post'     => array(
					'label'       => __( 'Delete Post', 'emcp-tools' ),
					'description' => __( 'Trashes (or force-deletes) a post.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/set-post-terms'  => array(
					'label'       => __( 'Set Post Terms', 'emcp-tools' ),
					'description' => __( 'Assigns category/tag/custom terms to a post.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/list-terms'      => array(
					'label'       => __( 'List Terms', 'emcp-tools' ),
					'description' => __( 'Lists the terms of categories, tags or any custom taxonomy, with search and paging.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-term'        => array(
					'label'       => __( 'Get Term', 'emcp-tools' ),
					'description' => __( 'Returns one term with its meta, children and archive link.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/create-term'     => array(
					'label'       => __( 'Create Term', 'emcp-tools' ),
					'description' => __( 'Creates a category, tag or custom taxonomy term. Undo from History.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-term'     => array(
					'label'       => __( 'Update Term', 'emcp-tools' ),
					'description' => __( 'Renames, re-slugs or moves a term, or edits its description and meta. Undo from History.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-term'     => array(
					'label'       => __( 'Delete Term', 'emcp-tools' ),
					'description' => __( 'Permanently deletes a term (confirm required). Undo from History restores it.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
			),
		),
		'wp_settings'      => array(
			'platform' => 'wordpress',
			'label' => __( 'WordPress Settings', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/get-settings'    => array(
					'label'       => __( 'Get Settings', 'emcp-tools' ),
					'description' => __( 'Reads curated site settings (general, reading, writing, discussion, media, permalinks).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/update-settings' => array(
					'label'       => __( 'Update Settings', 'emcp-tools' ),
					'description' => __( 'Updates curated site settings; auto-flushes rewrite rules on permalink changes.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'wp_packages'      => array(
			'platform' => 'wordpress',
			'label' => __( 'Plugins & Themes', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-plugins'      => array(
					'label'       => __( 'List Plugins', 'emcp-tools' ),
					'description' => __( 'Lists installed plugins, status, versions, and updates.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/search-plugins'    => array(
					'label'       => __( 'Search Plugins', 'emcp-tools' ),
					'description' => __( 'Searches the wordpress.org plugin directory.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/install-plugin'    => array(
					'label'       => __( 'Install Plugin', 'emcp-tools' ),
					'description' => __( 'Installs a plugin from wordpress.org by slug or from a confirmed, hash-verified Media Library ZIP.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/activate-plugin'   => array(
					'label'       => __( 'Activate Plugin', 'emcp-tools' ),
					'description' => __( 'Activates an installed plugin.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/deactivate-plugin' => array(
					'label'       => __( 'Deactivate Plugin', 'emcp-tools' ),
					'description' => __( 'Deactivates a plugin (never EMCP Tools or Elementor).', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-plugin'     => array(
					'label'       => __( 'Update Plugin', 'emcp-tools' ),
					'description' => __( 'Updates a plugin to the latest wordpress.org version.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-plugin'     => array(
					'label'       => __( 'Delete Plugin', 'emcp-tools' ),
					'description' => __( 'Permanently deletes an inactive plugin.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/list-themes'       => array(
					'label'       => __( 'List Themes', 'emcp-tools' ),
					'description' => __( 'Lists installed themes, active status, and updates.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/search-themes'     => array(
					'label'       => __( 'Search Themes', 'emcp-tools' ),
					'description' => __( 'Searches the wordpress.org theme directory.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/install-theme'     => array(
					'label'       => __( 'Install Theme', 'emcp-tools' ),
					'description' => __( 'Installs a theme from wordpress.org by slug or from a confirmed, hash-verified Media Library ZIP.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/switch-theme'      => array(
					'label'       => __( 'Switch Theme', 'emcp-tools' ),
					'description' => __( 'Activates an installed theme.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-theme'      => array(
					'label'       => __( 'Update Theme', 'emcp-tools' ),
					'description' => __( 'Updates a theme to the latest wordpress.org version.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-theme'      => array(
					'label'       => __( 'Delete Theme', 'emcp-tools' ),
					'description' => __( 'Permanently deletes an inactive theme.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
			),
		),
		'wp_users'         => array(
			'platform' => 'wordpress',
			'label' => __( 'Users', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-users'   => array(
					'label'       => __( 'List Users', 'emcp-tools' ),
					'description' => __( 'Lists users (admin-only); filter by role/search.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/get-user'     => array(
					'label'       => __( 'Get User', 'emcp-tools' ),
					'description' => __( 'Returns one user\'s profile detail.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/create-user'  => array(
					'label'       => __( 'Create User', 'emcp-tools' ),
					'description' => __( 'Creates a non-admin user; auto-password + email.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-user'  => array(
					'label'       => __( 'Update User', 'emcp-tools' ),
					'description' => __( 'Edits a non-admin user\'s profile (no role/password; admins refused).', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
	);
}
