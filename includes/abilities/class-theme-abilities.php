<?php
/**
 * WordPress Theme lifecycle MCP abilities.
 *
 * Six tools to discover, install (wordpress.org or validated media ZIP), switch (activate),
 * update, and delete themes. Built on WP core's theme + upgrader APIs and
 * guarded by EMCP_Tools_Package_Guard. Reads ship enabled; the four mutation
 * tools ship disabled-by-default.
 *
 * @package EMCP_Tools
 * @since   3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the theme lifecycle abilities.
 *
 * @since 3.0.0
 */
class EMCP_Tools_Theme_Abilities {

	private const STR_SWITCH_THEMES = 'switch_themes';
    private const STR_UPDATE_THEMES = 'update_themes';
    private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_STYLESHEET = 'stylesheet';
    private const STR_NEW_VERSION = 'new_version';
    private const STR_MISSING_PARAMS = 'missing_params';
    private const STR_THEME_STYLESHEET_FOLDER_NAME = 'Theme stylesheet/folder name.';
    private const STR_UP_TO_DATE = 'up_to_date';
    private const STR_OLD_VERSION = 'old_version';
    /** @since 3.0.0 @var string[] */
	private $ability_names = array();

	/** @since 3.0.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.0.0 */
	public function register(): void {
		$this->register_list_themes();
		$this->register_search_themes();
		$this->register_install_theme();
		$this->register_switch_theme();
		$this->register_update_theme();
		$this->register_delete_theme();
	}

	public function can_list(): bool { return current_user_can( self::STR_SWITCH_THEMES ); }
	public function can_install(): bool { return current_user_can( 'install_themes' ); }
	public function can_switch(): bool { return current_user_can( self::STR_SWITCH_THEMES ); }
	public function can_update(): bool { return current_user_can( self::STR_UPDATE_THEMES ); }
	public function can_delete(): bool { return current_user_can( 'delete_themes' ); }

	// -------------------------------------------------------------------
	// list-themes
	// -------------------------------------------------------------------

	private function register_list_themes(): void {
		$this->ability_names[] = 'emcp-tools/list-themes';
		emcp_tools_register_ability(
			'emcp-tools/list-themes',
			array(
				'label'               => __( 'List Themes', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists installed themes with version, active status, parent (for child themes), and whether an update is available.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_themes' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_list' ),
				self::STR_INPUT_SCHEMA        => array( 'type' => 'object', self::STR_PROPERTIES => new \stdClass() ),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'themes' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_themes( $input ): array {
		EMCP_Tools_Package_Guard::load_upgrader_deps();
		$active  = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
		$updates = get_site_transient( self::STR_UPDATE_THEMES );
		$resp    = ( is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ) ? $updates->response : array();
		$themes  = function_exists( 'wp_get_themes' ) ? wp_get_themes() : array();

		$rows = array();
		foreach ( $themes as $stylesheet => $theme ) {
			$stylesheet = (string) $stylesheet;
			$parent     = ( is_object( $theme ) && method_exists( $theme, 'get_template' ) ) ? (string) $theme->get_template() : $stylesheet;
			$rows[]     = array(
				self::STR_STYLESHEET       => $stylesheet,
				'name'             => is_object( $theme ) ? (string) $theme->get( 'Name' ) : $stylesheet,
				'version'          => is_object( $theme ) ? (string) $theme->get( 'Version' ) : '',
				'parent'           => ( $parent !== $stylesheet ) ? $parent : '',
				'is_active'        => ( $stylesheet === $active ),
				'update_available' => isset( $resp[ $stylesheet ] ),
				self::STR_NEW_VERSION      => isset( $resp[ $stylesheet ][self::STR_NEW_VERSION] ) ? (string) $resp[ $stylesheet ][self::STR_NEW_VERSION] : '',
			);
		}
		return array( 'themes' => $rows );
	}

	// -------------------------------------------------------------------
	// search-themes
	// -------------------------------------------------------------------

	private function register_search_themes(): void {
		$this->ability_names[] = 'emcp-tools/search-themes';
		emcp_tools_register_ability(
			'emcp-tools/search-themes',
			array(
				'label'               => __( 'Search Themes', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Searches the wordpress.org theme directory by keyword. Returns slug, name, version, rating, and requirements. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_search_themes' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_install' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'search'   => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Keyword(s) to search the .org directory.', 'emcp-tools' ) ),
						'per_page' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( '1-50. Default: 10.', 'emcp-tools' ) ),
					),
					'required'   => array( 'search' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'results' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_search_themes( $input ) {
		$search = sanitize_text_field( $input['search'] ?? '' );
		if ( '' === $search ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A "search" keyword is required.', 'emcp-tools' ) );
		}
		EMCP_Tools_Package_Guard::load_upgrader_deps();
		$per_page = max( 1, min( 50, absint( $input['per_page'] ?? 10 ) ) );
		$api      = themes_api( 'query_themes', array( 'search' => $search, 'per_page' => $per_page, 'fields' => array( self::STR_DESCRIPTION => false ) ) );
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$rows = array();
		foreach ( (array) ( $api->themes ?? array() ) as $t ) {
			$t      = (object) $t;
			$rows[] = array(
				'slug'     => (string) ( $t->slug ?? '' ),
				'name'     => wp_strip_all_tags( (string) ( $t->name ?? '' ) ),
				'version'  => (string) ( $t->version ?? '' ),
				'rating'   => (int) ( $t->rating ?? 0 ),
				'requires' => (string) ( $t->requires ?? '' ),
			);
		}
		return array( 'results' => $rows );
	}

	// -------------------------------------------------------------------
	// install-theme
	// -------------------------------------------------------------------

	private function register_install_theme(): void {
		$this->ability_names[] = 'emcp-tools/install-theme';
		emcp_tools_register_ability(
			'emcp-tools/install-theme',
			array(
				'label'               => __( 'Install Theme', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Installs a theme from wordpress.org by slug, or from a validated ZIP previously stored by upload-media. Uploaded ZIPs require expected_sha256 and confirm:true. Arbitrary URLs and server paths are never accepted.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_install_theme' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_install' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'slug'                     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'wordpress.org theme slug. Pass exactly one of slug or zip_attachment_id.', 'emcp-tools' ) ),
						'zip_attachment_id'        => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Media attachment ID of a theme ZIP uploaded with upload-media.', 'emcp-tools' ) ),
						'expected_sha256'          => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Required SHA-256 for an uploaded ZIP.', 'emcp-tools' ) ),
						'confirm'                  => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Must be true for an uploaded ZIP because it installs executable code.', 'emcp-tools' ) ),
						'activate'                 => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Activate after install. Default: false.', 'emcp-tools' ) ),
						'delete_zip_after_install' => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Delete the media attachment after a successful install. Default: false.', 'emcp-tools' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'installed' => array( 'type' => 'boolean' ), 'activated' => array( 'type' => 'boolean' ),
					self::STR_STYLESHEET => array( 'type' => 'string' ), 'messages' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_install_theme( $input ) {
		$slug = sanitize_key( $input['slug'] ?? '' );
		$zip_attachment_id = absint( $input['zip_attachment_id'] ?? 0 );
		if ( '' === $slug && ! $zip_attachment_id ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A theme slug or zip_attachment_id is required.', 'emcp-tools' ) );
		}
		if ( '' !== $slug && $zip_attachment_id ) {
			return new \WP_Error( 'invalid_package_source', __( 'Pass exactly one package source: slug or zip_attachment_id.', 'emcp-tools' ) );
		}
		$activate = ! empty( $input['activate'] );
		if ( $zip_attachment_id && true !== ( $input['confirm'] ?? null ) ) {
			return new \WP_Error( 'confirmation_required', __( 'Uploaded theme ZIPs may contain executable code. Pass confirm:true to install.', 'emcp-tools' ) );
		}
		if ( $activate && ! current_user_can( self::STR_SWITCH_THEMES ) ) {
			return new \WP_Error( 'cannot_switch', __( 'You cannot switch themes.', 'emcp-tools' ) );
		}
		$ready = EMCP_Tools_Package_Guard::filesystem_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$package = null;
		if ( $zip_attachment_id ) {
			$package = EMCP_Tools_Package_Guard::prepare_uploaded_zip( $zip_attachment_id, (string) ( $input['expected_sha256'] ?? '' ), 'theme' );
			if ( is_wp_error( $package ) ) { return $package; }
			$source = $package['path'];
			$slug   = $package['root'];
		} else {
			$api = themes_api( 'theme_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
			if ( is_wp_error( $api ) ) { return $api; }
			$source = $api->download_link;
		}
		$skin     = EMCP_Tools_Package_Guard::make_skin();
		$upgrader = new \Theme_Upgrader( $skin );
		$result   = $upgrader->install( $source );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( false === $result || null === $result ) {
			return new \WP_Error( 'install_failed', __( 'Theme installation failed.', 'emcp-tools' ) );
		}
		$installed_stylesheet = method_exists( $upgrader, 'theme_info' ) && $upgrader->theme_info() ? (string) $upgrader->theme_info()->get_stylesheet() : $slug;
		if ( $package && $installed_stylesheet !== $package['root'] ) {
			return new \WP_Error( 'installed_package_mismatch', __( 'The installed theme stylesheet does not match the validated archive.', 'emcp-tools' ) );
		}
		$activated = false;
		if ( $activate ) {
			switch_theme( $slug );
			$activated = true;
		}
		if ( $package && ! empty( $input['delete_zip_after_install'] ) && function_exists( 'wp_delete_attachment' ) ) { wp_delete_attachment( $zip_attachment_id, true ); }
		return array(
			'installed'  => true,
			'activated'  => $activated,
			self::STR_STYLESHEET => $slug,
			'source'     => $package ? 'uploaded_zip' : 'wordpress.org',
			'sha256'     => $package ? $package['sha256'] : null,
			'messages'   => EMCP_Tools_Package_Guard::skin_messages( $skin ),
		);
	}

	// -------------------------------------------------------------------
	// switch-theme
	// -------------------------------------------------------------------

	private function register_switch_theme(): void {
		$this->ability_names[] = 'emcp-tools/switch-theme';
		emcp_tools_register_ability(
			'emcp-tools/switch-theme',
			array(
				'label'               => __( 'Switch Theme', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Activates an installed theme by its stylesheet (folder) name. Refuses a theme that is missing or has load errors.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_switch_theme' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_switch' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( self::STR_STYLESHEET => array( 'type' => 'string', self::STR_DESCRIPTION => __( self::STR_THEME_STYLESHEET_FOLDER_NAME, 'emcp-tools' ) ) ),
					'required'   => array( self::STR_STYLESHEET ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'success' => array( 'type' => 'boolean' ), self::STR_STYLESHEET => array( 'type' => 'string' ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_switch_theme( $input ) {
		$theme = $this->resolve_theme( $input[self::STR_STYLESHEET] ?? '' );
		if ( is_wp_error( $theme ) ) {
			return $theme;
		}
		$stylesheet = $theme->get_stylesheet();
		if ( $theme->errors() ) {
			return new \WP_Error( 'theme_broken', __( 'That theme has load errors and cannot be activated.', 'emcp-tools' ) );
		}
		switch_theme( $stylesheet );
		return array( 'success' => true, self::STR_STYLESHEET => $stylesheet );
	}

	// -------------------------------------------------------------------
	// update-theme
	// -------------------------------------------------------------------

	private function register_update_theme(): void {
		$this->ability_names[] = 'emcp-tools/update-theme';
		emcp_tools_register_ability(
			'emcp-tools/update-theme',
			array(
				'label'               => __( 'Update Theme', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Updates an installed theme to the latest wordpress.org version. Reports up_to_date when no update is pending.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update_theme' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_update' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( self::STR_STYLESHEET => array( 'type' => 'string', self::STR_DESCRIPTION => __( self::STR_THEME_STYLESHEET_FOLDER_NAME, 'emcp-tools' ) ) ),
					'required'   => array( self::STR_STYLESHEET ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'success' => array( 'type' => 'boolean' ), self::STR_UP_TO_DATE => array( 'type' => 'boolean' ),
					self::STR_STYLESHEET => array( 'type' => 'string' ), self::STR_OLD_VERSION => array( 'type' => 'string' ),
					self::STR_NEW_VERSION => array( 'type' => 'string' ), 'messages' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_update_theme( $input ) {
		$theme = $this->resolve_theme( $input[self::STR_STYLESHEET] ?? '' );
		if ( is_wp_error( $theme ) ) {
			return $theme;
		}
		$stylesheet = $theme->get_stylesheet();
		$ready      = EMCP_Tools_Package_Guard::filesystem_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		if ( function_exists( 'wp_update_themes' ) ) {
			wp_update_themes();
		}
		$updates = get_site_transient( self::STR_UPDATE_THEMES );
		$resp    = ( is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ) ? $updates->response : array();
		$old     = (string) $theme->get( 'Version' );
		if ( ! isset( $resp[ $stylesheet ] ) ) {
			return array( 'success' => true, self::STR_UP_TO_DATE => true, self::STR_STYLESHEET => $stylesheet, self::STR_OLD_VERSION => $old, self::STR_NEW_VERSION => $old, 'messages' => array() );
		}
		$skin     = EMCP_Tools_Package_Guard::make_skin();
		$upgrader = new \Theme_Upgrader( $skin );
		$result   = $upgrader->upgrade( $stylesheet );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( false === $result ) {
			return new \WP_Error( 'update_failed', __( 'Theme update failed.', 'emcp-tools' ) );
		}
		return array(
			'success'     => true,
			self::STR_UP_TO_DATE  => false,
			self::STR_STYLESHEET  => $stylesheet,
			self::STR_OLD_VERSION => $old,
			self::STR_NEW_VERSION => (string) ( $resp[ $stylesheet ][self::STR_NEW_VERSION] ?? '' ),
			'messages'    => EMCP_Tools_Package_Guard::skin_messages( $skin ),
		);
	}

	// -------------------------------------------------------------------
	// delete-theme
	// -------------------------------------------------------------------

	private function register_delete_theme(): void {
		$this->ability_names[] = 'emcp-tools/delete-theme';
		emcp_tools_register_ability(
			'emcp-tools/delete-theme',
			array(
				'label'               => __( 'Delete Theme', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Permanently deletes an installed theme. Destructive. Refuses the active theme and the parent of the active theme.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_delete_theme' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_delete' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( self::STR_STYLESHEET => array( 'type' => 'string', self::STR_DESCRIPTION => __( self::STR_THEME_STYLESHEET_FOLDER_NAME, 'emcp-tools' ) ) ),
					'required'   => array( self::STR_STYLESHEET ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'deleted' => array( 'type' => 'boolean' ), self::STR_STYLESHEET => array( 'type' => 'string' ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => true, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_theme( $input ) {
		$theme = $this->resolve_theme( $input[self::STR_STYLESHEET] ?? '' );
		if ( is_wp_error( $theme ) ) {
			return $theme;
		}
		$stylesheet = $theme->get_stylesheet();
		if ( in_array( $stylesheet, EMCP_Tools_Package_Guard::active_theme_stylesheets(), true ) ) {
			return new \WP_Error( 'theme_active', __( 'Cannot delete the active theme or the parent of the active theme. Switch themes first.', 'emcp-tools' ) );
		}
		$ready = EMCP_Tools_Package_Guard::filesystem_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$res = delete_theme( $stylesheet );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $res ) {
			return new \WP_Error( 'delete_failed', __( 'Theme deletion failed.', 'emcp-tools' ) );
		}
		return array( 'deleted' => (bool) $res, self::STR_STYLESHEET => $stylesheet );
	}

	// -------------------------------------------------------------------
	// helper
	// -------------------------------------------------------------------

	/**
	 * Resolve a stylesheet to an installed WP_Theme, or WP_Error if missing.
	 *
	 * @param string $stylesheet
	 * @return \WP_Theme|\WP_Error
	 */
	private function resolve_theme( $stylesheet ) {
		$stylesheet = sanitize_key( (string) $stylesheet );
		if ( '' === $stylesheet ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A "stylesheet" is required.', 'emcp-tools' ) );
		}
		EMCP_Tools_Package_Guard::load_upgrader_deps();
		$theme = function_exists( 'wp_get_theme' ) ? wp_get_theme( $stylesheet ) : null;
		if ( ! $theme || ! ( is_object( $theme ) && method_exists( $theme, 'exists' ) ? $theme->exists() : false ) ) {
			return new \WP_Error( 'theme_not_found', sprintf( /* translators: %s: stylesheet */ __( 'No installed theme named "%s".', 'emcp-tools' ), $stylesheet ) );
		}
		return $theme;
	}
}
