<?php
/**
 * Site operations, performance, filesystem, database & migration tool catalog.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function emcp_tools_catalog_site_ops(): array {
	return array(
		'redirects'        => array(
			'platform' => 'modules',
			'label' => __( 'Redirects', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-redirects'    => array(
					'label'       => __( 'List Redirects', 'emcp-tools' ),
					'description' => __( 'Lists the site\'s managed 301/302 redirects (source → target, code, hits).', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/find-broken-links' => array(
					'label'       => __( 'Find Broken Links', 'emcp-tools' ),
					'description' => __( 'Scans published content for internal links to dead or already-redirected URLs. Read-only.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/create-redirect'   => array(
					'label'       => __( 'Create Redirect', 'emcp-tools' ),
					'description' => __( 'Creates a 301/302 redirect from an old path to a target URL or post. Disabled by default.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-redirect'   => array(
					'label'       => __( 'Update Redirect', 'emcp-tools' ),
					'description' => __( 'Updates an existing redirect by id. Disabled by default.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-redirect'   => array(
					'label'       => __( 'Delete Redirect', 'emcp-tools' ),
					'description' => __( 'Deletes a redirect by id. Reversible from History. Disabled by default.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
			),
		),
		'migrate'          => array(
			'platform' => 'modules',
			'label' => __( 'Backup & Migrate', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/create-backup' => array(
					'label'       => __( 'Create Backup', 'emcp-tools' ),
					'description' => __( 'Creates a portable .emcp backup (full/database/files). Small backups finish in the call; larger ones continue in the background. Non-destructive.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/get-backup-status' => array(
					'label'       => __( 'Get Backup Status', 'emcp-tools' ),
					'description' => __( 'Reports a backup status, progress and size, and moves a running backup forward on each call.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/delete-backup' => array(
					'label'       => __( 'Delete Backup', 'emcp-tools' ),
					'description' => __( 'Permanently deletes a backup and its files, including failed and stuck ones. Requires confirm. Disabled by default.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/list-backups'  => array(
					'label'       => __( 'List Backups', 'emcp-tools' ),
					'description' => __( 'Lists this site\'s .emcp backups. Read-only.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/migrate-site'  => array(
					'label'       => __( 'Migrate Site to Live', 'emcp-tools' ),
					'description' => __( 'Pushes this whole site to a paired live target and restores it there. Destructive on the destination; requires confirm. Disabled by default.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/sync-to-live'  => array(
					'label'       => __( 'Sync to Live', 'emcp-tools' ),
					'description' => __( 'Pushes a full or selective scope (chosen tables/files) to a paired live target. Destructive for the pushed scope; requires confirm. Disabled by default.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/list-syncable-changes' => array(
					'label'       => __( 'List Syncable Changes', 'emcp-tools' ),
					'description' => __( 'Lists pages/posts/CPTs changed locally since they were last synced to a paired live target. Read-only.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/sync-content-item' => array(
					'label'       => __( 'Sync Content Item to Live', 'emcp-tools' ),
					'description' => __( 'Pushes one page/post/CPT (content + fields + attached media) to a paired live target, upserting it and remapping media. Overwrites only that item; requires confirm. Disabled by default.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
				'emcp-tools/discard-sync-change' => array(
					'label'       => __( 'Discard Sync Change', 'emcp-tools' ),
					'description' => __( 'Dismisses an item from the changes-to-sync list until it changes again. Local only.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'performance'      => array(
			'platform' => 'wordpress',
			'label' => __( 'Performance & Security', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/clear-cache' => array(
					'label'       => __( 'Clear Cache', 'emcp-tools' ),
					'description' => __( 'Clears Elementor CSS and the page caches this site uses (WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache, Kinsta and more), with a result per layer.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/analyze-performance' => array(
					'label'       => __( 'Analyze Performance', 'emcp-tools' ),
					'description' => __( 'Audits server config, WordPress internals, and a target page; returns a scored report with recommendations.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/scan-security' => array(
					'label'       => __( 'Scan Security', 'emcp-tools' ),
					'description' => __( 'Scans for malware heuristics, core file integrity, configuration hardening, outdated/abandoned software, and signs of an active compromise (twin-folder backdoors, cloaking, public backups); returns a scored report with recommendations.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/harden-site' => array(
					'label'       => __( 'Harden Site', 'emcp-tools' ),
					'description' => __( 'Turns hardening toggles on or off: block XML-RPC, hide the WordPress version, block user enumeration, hide PHP errors from visitors. Undo from History. Needs confirm. Disabled by default.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/get-hardening-status' => array(
					'label'       => __( 'Get Hardening Status', 'emcp-tools' ),
					'description' => __( 'Shows the hardening toggles and checks what a visitor sees: XML-RPC, the generator tag, the users REST route, author lookups, readme.html.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/search-access-log' => array(
					'label'       => __( 'Search Access Log', 'emcp-tools' ),
					'description' => __( 'Searches the web server access logs the site can read (plain and .gz) to find the request behind a hack. Query strings are removed from results by default.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/list-processes' => array(
					'label'       => __( 'List Processes', 'emcp-tools' ),
					'description' => __( 'Lists processes running as the site user (Linux only) and flags suspicious ones, such as shell loops running from /tmp.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/kill-process' => array(
					'label'       => __( 'Kill Process', 'emcp-tools' ),
					'description' => __( 'Stops one listed process (TERM or KILL, needs confirm). Cannot be undone. Disabled by default.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		),
		'filesystem'       => array(
			'platform' => 'wordpress',
			'danger'   => true,
			'label' => __( 'Filesystem', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/read-file'      => array( 'label' => __( 'Read File', 'emcp-tools' ),      'description' => __( 'Read a file in the WordPress install.', 'emcp-tools' ),          'badges' => array( 'read-only' ) ),
				'emcp-tools/list-directory' => array( 'label' => __( 'List Directory', 'emcp-tools' ), 'description' => __( 'List a directory in the WordPress install.', 'emcp-tools' ),      'badges' => array( 'read-only' ) ),
				'emcp-tools/search-files'   => array( 'label' => __( 'Search Files', 'emcp-tools' ),   'description' => __( 'Search file contents across the install.', 'emcp-tools' ),        'badges' => array( 'read-only' ) ),
				'emcp-tools/write-file'     => array( 'label' => __( 'Write File', 'emcp-tools' ),     'description' => __( 'Create/overwrite a file (backs up first). Disabled by default.', 'emcp-tools' ), 'badges' => array() ),
				'emcp-tools/edit-file'      => array( 'label' => __( 'Edit File', 'emcp-tools' ),      'description' => __( 'Replace a string in a file (backs up first). Disabled by default.', 'emcp-tools' ),  'badges' => array() ),
				'emcp-tools/delete-file'    => array( 'label' => __( 'Delete File', 'emcp-tools' ),    'description' => __( 'Delete a file (backs up; needs confirm). Disabled by default.', 'emcp-tools' ),     'badges' => array() ),
				'emcp-tools/list-quarantine'           => array( 'label' => __( 'List Quarantine', 'emcp-tools' ),           'description' => __( 'List files and folders held in quarantine, with their manifests.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/quarantine-file'           => array( 'label' => __( 'Quarantine File', 'emcp-tools' ),           'description' => __( 'Move a suspicious file or folder out of the web root (manifest kept, undoable; needs confirm). Disabled by default.', 'emcp-tools' ), 'badges' => array() ),
				'emcp-tools/list-fs-backups'           => array( 'label' => __( 'List Filesystem Backups', 'emcp-tools' ),   'description' => __( 'List the copies the file tools keep before each change, with size and retention.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/purge-fs-backups'          => array( 'label' => __( 'Purge Filesystem Backups', 'emcp-tools' ),  'description' => __( 'Delete old or named filesystem backups and report the space freed and the undos lost (needs confirm). Disabled by default.', 'emcp-tools' ), 'badges' => array( 'destructive' ) ),
				'emcp-tools/restore-quarantined-file'  => array( 'label' => __( 'Restore Quarantined File', 'emcp-tools' ),  'description' => __( 'Move a quarantined item back to its original path (needs confirm). Disabled by default.', 'emcp-tools' ), 'badges' => array() ),
			),
		),
		'database'         => array(
			'platform' => 'wordpress',
			'danger'   => true,
			'label' => __( 'Database', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-tables'    => array( 'label' => __( 'List Tables', 'emcp-tools' ),    'description' => __( 'List database tables with sizes.', 'emcp-tools' ),                'badges' => array( 'read-only' ) ),
				'emcp-tools/describe-table' => array( 'label' => __( 'Describe Table', 'emcp-tools' ), 'description' => __( 'Show a table\'s columns and keys.', 'emcp-tools' ),               'badges' => array( 'read-only' ) ),
				'emcp-tools/query'          => array( 'label' => __( 'Query (read-only)', 'emcp-tools' ), 'description' => __( 'Run a read-only SQL query (SELECT/SHOW/etc.).', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/insert-row'     => array( 'label' => __( 'Insert Row', 'emcp-tools' ),     'description' => __( 'Insert a row (parameterized). Disabled by default.', 'emcp-tools' ),   'badges' => array() ),
				'emcp-tools/update-rows'    => array( 'label' => __( 'Update Rows', 'emcp-tools' ),    'description' => __( 'Update rows matching a WHERE. Disabled by default.', 'emcp-tools' ),   'badges' => array() ),
				'emcp-tools/delete-rows'    => array( 'label' => __( 'Delete Rows', 'emcp-tools' ),    'description' => __( 'Delete rows matching a WHERE (confirm). Disabled by default.', 'emcp-tools' ), 'badges' => array() ),
			),
		),
		'wpcli'            => array(
			'platform' => 'wordpress',
			'danger'   => true,
			'label' => __( 'WP-CLI', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/run-wp-cli'       => array( 'label' => __( 'Run WP-CLI Command', 'emcp-tools' ), 'description' => __( 'Run a wp-cli command (blocklist-guarded: no eval/shell/raw-SQL/config-writes). Disabled by default.', 'emcp-tools' ), 'badges' => array() ),
				'emcp-tools/dispatch-wp-cli'  => array( 'label' => __( 'Dispatch WP-CLI Job', 'emcp-tools' ), 'description' => __( 'Run a wp-cli command as a detached background job (long migrations / bulk tasks). Disabled by default.', 'emcp-tools' ), 'badges' => array() ),
				'emcp-tools/get-wp-cli-job'   => array( 'label' => __( 'Get WP-CLI Job', 'emcp-tools' ), 'description' => __( 'Poll a background job\'s status, exit code, and output.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/list-wp-cli-jobs' => array( 'label' => __( 'List WP-CLI Jobs', 'emcp-tools' ), 'description' => __( 'List recent WP-CLI background jobs.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
			),
		),
		'transactions'     => array(
			'platform' => 'modules',
			'label' => __( 'Changes & Rollback', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/list-changes'    => array( 'label' => __( 'List Changes', 'emcp-tools' ),    'description' => __( 'List recent AI-made changes (Elementor/filesystem/database), newest first.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/get-change'      => array( 'label' => __( 'Get Change', 'emcp-tools' ),      'description' => __( 'Full detail of one change-ledger entry, including its rollback reference.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/rollback-change' => array( 'label' => __( 'Roll Back Change', 'emcp-tools' ), 'description' => __( 'Undo one recorded change by id (page/file/database). Only reverts changes EMCP recorded.', 'emcp-tools' ), 'badges' => array() ),
			),
		),
		'search'           => array(
			'platform' => 'modules',
			'label' => __( 'Content Search', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/search-content'  => array( 'label' => __( 'Search Content', 'emcp-tools' ),  'description' => __( 'Search the site\'s pages, templates, widgets, and global styles to reuse existing content.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/reindex-search'  => array( 'label' => __( 'Reindex Search', 'emcp-tools' ),  'description' => __( 'Rebuild the content-search index (also updates on save).', 'emcp-tools' ), 'badges' => array() ),
			),
		),
		'content_mirror'   => array(
			'platform' => 'modules',
			'label' => __( 'Content Mirror (Git)', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/export-content'        => array( 'label' => __( 'Export Content', 'emcp-tools' ),        'description' => __( 'Export page/template content to git-trackable JSON files.', 'emcp-tools' ), 'badges' => array() ),
				'emcp-tools/restore-content'       => array( 'label' => __( 'Restore Content', 'emcp-tools' ),       'description' => __( 'Restore a page/template from its mirror file (file-based undo).', 'emcp-tools' ), 'badges' => array() ),
				'emcp-tools/list-content-exports'  => array( 'label' => __( 'List Content Exports', 'emcp-tools' ), 'description' => __( 'List the mirror files on disk.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
			),
		),
		'gsap'             => array(
			'platform' => 'modules',
			'label' => __( 'GSAP Animations', 'emcp-tools' ),
			'tools' => array(
				'emcp-tools/gsap-read'  => array( 'label' => __( 'GSAP Read', 'emcp-tools' ),  'description' => __( 'Inspect GSAP plugin catalog, runtime settings, and post animations.', 'emcp-tools' ), 'badges' => array( 'read-only' ) ),
				'emcp-tools/gsap-write' => array( 'label' => __( 'GSAP Write', 'emcp-tools' ), 'description' => __( 'Update GSAP runtime settings or attach/remove scroll and entrance animations.', 'emcp-tools' ), 'badges' => array() ),
			),
		),
	);
}
