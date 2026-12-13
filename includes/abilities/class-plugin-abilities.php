<?php
/**
 * WordPress Plugin lifecycle MCP abilities.
 *
 * Seven tools to discover, install (wordpress.org or validated media ZIP), activate, deactivate,
 * update, and delete plugins. Built on WP core's plugin + upgrader APIs and
 * guarded by EMCP_Tools_Package_Guard (protected list, active checks, direct
 * filesystem). Reads ship enabled; the five mutation tools ship disabled-by-
 * default (admin opts in on the Tools tab).
 *
 * @package EMCP_Tools
 * @since   3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the plugin lifecycle abilities.
 *
 * @since 3.0.0
 */
class EMCP_Tools_Plugin_Abilities {

	private const STR_ACTIVATE_PLUGINS = 'activate_plugins';
    private const STR_UPDATE_PLUGINS = 'update_plugins';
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
    private const STR_GET_PLUGINS = 'get_plugins';
    private const STR_NEW_VERSION = 'new_version';
    private const STR_MISSING_PARAMS = 'missing_params';
    private const STR_PLUGIN_FILE_OR_FOLDER_SLUG = 'Plugin file or folder slug.';
    private const STR_PROTECTED_PLUGIN = 'protected_plugin';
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
		$this->register_list_plugins();
		$this->register_search_plugins();
		$this->register_install_plugin();
		$this->register_activate_plugin();
		$this->register_deactivate_plugin();
		$this->register_update_plugin();
		$this->register_delete_plugin();
	}

	// -------------------------------------------------------------------
	// Permission callbacks (per-op capability)
	// -------------------------------------------------------------------

	public function can_list(): bool { return current_user_can( self::STR_ACTIVATE_PLUGINS ); }
	public function can_install(): bool { return current_user_can( 'install_plugins' ); }
	public function can_activate(): bool { return current_user_can( self::STR_ACTIVATE_PLUGINS ); }
	public function can_update(): bool { return current_user_can( self::STR_UPDATE_PLUGINS ); }
	public function can_delete(): bool { return current_user_can( 'delete_plugins' ); }

	// -------------------------------------------------------------------
	// list-plugins
	// -------------------------------------------------------------------

	private function register_list_plugins(): void {
		$this->ability_names[] = 'emcp-tools/list-plugins';
		emcp_tools_register_ability(
			'emcp-tools/list-plugins',
			array(
				'label'               => __( 'List Plugins', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists installed WordPress plugins with status (active/inactive/network), version, whether an update is available, and whether the plugin is protected (EMCP Tools / Elementor can never be disabled via MCP). Optional "status" filter.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_plugins' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_list' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'status' => array( 'type' => 'string', 'enum' => array( 'all', 'active', 'inactive' ), self::STR_DESCRIPTION => __( 'Filter by status. Default: all.', 'emcp-tools' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'plugins' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_plugins( $input ): array {
		EMCP_Tools_Package_Guard::load_upgrader_deps();
		$filter  = in_array( $input['status'] ?? 'all', array( 'all', 'active', 'inactive' ), true ) ? ( $input['status'] ?? 'all' ) : 'all';
		$all     = function_exists( self::STR_GET_PLUGINS ) ? get_plugins() : array();
		$updates = get_site_transient( self::STR_UPDATE_PLUGINS );
		$resp    = ( is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ) ? $updates->response : array();

		$rows = array();
		foreach ( $all as $file => $data ) {
			$active = EMCP_Tools_Package_Guard::is_active_plugin( (string) $file );
			if ( 'active' === $filter && ! $active ) { continue; }
			if ( 'inactive' === $filter && $active ) { continue; }
			$rows[] = array(
				'file'             => (string) $file,
				'slug'             => dirname( (string) $file ),
				'name'             => (string) ( $data['Name'] ?? $file ),
				'version'          => (string) ( $data['Version'] ?? '' ),
				'author'           => wp_strip_all_tags( (string) ( $data['Author'] ?? '' ) ),
				'active'           => $active,
				'is_protected'     => EMCP_Tools_Package_Guard::is_protected_plugin( (string) $file ),
				'update_available' => isset( $resp[ $file ] ),
				self::STR_NEW_VERSION      => isset( $resp[ $file ]->new_version ) ? (string) $resp[ $file ]->new_version : '',
			);
		}
		return array( 'plugins' => $rows );
	}

	// -------------------------------------------------------------------
	// search-plugins
	// -------------------------------------------------------------------

	private function register_search_plugins(): void {
		$this->ability_names[] = 'emcp-tools/search-plugins';
		emcp_tools_register_ability(
			'emcp-tools/search-plugins',
			array(
				'label'               => __( 'Search Plugins', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Searches the wordpress.org plugin directory by keyword so you can find a slug to install. Returns slug, name, version, rating, and requirements. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_search_plugins' ),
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
	public function execute_search_plugins( $input ) {
		$search = sanitize_text_field( $input['search'] ?? '' );
		if ( '' === $search ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A "search" keyword is required.', 'emcp-tools' ) );
		}
		EMCP_Tools_Package_Guard::load_upgrader_deps();
		$per_page = max( 1, min( 50, absint( $input['per_page'] ?? 10 ) ) );
		$api      = plugins_api( 'query_plugins', array( 'search' => $search, 'per_page' => $per_page, 'fields' => array( 'short_description' => true, 'icons' => false ) ) );
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$rows = array();
		foreach ( (array) ( $api->plugins ?? array() ) as $p ) {
			$p     = (object) $p;
			$rows[] = array(
				'slug'              => (string) ( $p->slug ?? '' ),
				'name'              => wp_strip_all_tags( (string) ( $p->name ?? '' ) ),
				'version'           => (string) ( $p->version ?? '' ),
				'rating'            => (int) ( $p->rating ?? 0 ),
				'num_ratings'       => (int) ( $p->num_ratings ?? 0 ),
				'requires'          => (string) ( $p->requires ?? '' ),
				'tested'            => (string) ( $p->tested ?? '' ),
				'short_description' => wp_strip_all_tags( (string) ( $p->short_description ?? '' ) ),
			);
		}
		return array( 'results' => $rows );
	}

	// -------------------------------------------------------------------
	// install-plugin
	// -------------------------------------------------------------------

	private function register_install_plugin(): void {
		$this->ability_names[] = 'emcp-tools/install-plugin';
		emcp_tools_register_ability(
			'emcp-tools/install-plugin',
			array(
				'label'               => __( 'Install Plugin', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Installs a plugin from wordpress.org by slug, or from a validated ZIP previously stored by upload-media. Uploaded ZIPs require expected_sha256 and confirm:true. Arbitrary URLs and server paths are never accepted.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_install_plugin' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_install' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'slug'                     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'wordpress.org plugin slug. Pass exactly one of slug or zip_attachment_id.', 'emcp-tools' ) ),
						'zip_attachment_id'        => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Media attachment ID of a plugin ZIP uploaded with upload-media.', 'emcp-tools' ) ),
						'expected_sha256'          => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Required SHA-256 for an uploaded ZIP.', 'emcp-tools' ) ),
						'confirm'                  => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Must be true for an uploaded ZIP because it installs executable PHP.', 'emcp-tools' ) ),
						'activate'                 => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Activate after install. Default: false.', 'emcp-tools' ) ),
						'delete_zip_after_install' => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Delete the media attachment after a successful install. Default: false.', 'emcp-tools' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'installed' => array( 'type' => 'boolean' ), 'activated' => array( 'type' => 'boolean' ),
					'file' => array( 'type' => 'string' ), 'slug' => array( 'type' => 'string' ),
					'messages' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_install_plugin( $input ) {
		$slug = sanitize_key( $input['slug'] ?? '' );
		$zip_attachment_id = absint( $input['zip_attachment_id'] ?? 0 );
		if ( '' === $slug && ! $zip_attachment_id ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A plugin slug or zip_attachment_id is required.', 'emcp-tools' ) );
		}
		if ( '' !== $slug && $zip_attachment_id ) {
			return new \WP_Error( 'invalid_package_source', __( 'Pass exactly one package source: slug or zip_attachment_id.', 'emcp-tools' ) );
		}
		$activate = ! empty( $input['activate'] );
		if ( $zip_attachment_id && true !== ( $input['confirm'] ?? null ) ) {
			return new \WP_Error( 'confirmation_required', __( 'Uploaded plugin ZIPs contain executable code. Pass confirm:true to install.', 'emcp-tools' ) );
		}
		if ( $activate && ! current_user_can( self::STR_ACTIVATE_PLUGINS ) ) {
			return new \WP_Error( 'cannot_activate', __( 'You cannot activate plugins.', 'emcp-tools' ) );
		}
		$ready = EMCP_Tools_Package_Guard::filesystem_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$package = null;
		if ( $zip_attachment_id ) {
			$package = EMCP_Tools_Package_Guard::prepare_uploaded_zip( $zip_attachment_id, (string) ( $input['expected_sha256'] ?? '' ), 'plugin' );
			if ( is_wp_error( $package ) ) { return $package; }
			$source = $package['path'];
			$slug   = $package['root'];
		} else {
			$api = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
			if ( is_wp_error( $api ) ) { return $api; }
			$source = $api->download_link;
		}
		$skin     = EMCP_Tools_Package_Guard::make_skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $source );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( false === $result || null === $result ) {
			return new \WP_Error( 'install_failed', __( 'Plugin installation failed.', 'emcp-tools' ) );
		}
		$file      = (string) $upgrader->plugin_info();
		if ( $package && $file !== $package['main_file'] ) {
			return new \WP_Error( 'installed_package_mismatch', __( 'The installed plugin basename does not match the validated archive.', 'emcp-tools' ) );
		}
		$activated = false;
		$activation_error = null;
		if ( $activate && '' !== $file ) {
			$act = activate_plugin( $file );
			$activated = ! is_wp_error( $act );
			if ( is_wp_error( $act ) ) {
				$activation_error = array( 'code' => $act->get_error_code(), 'message' => $act->get_error_message() );
				if ( function_exists( 'deactivate_plugins' ) ) { deactivate_plugins( $file, true ); }
			}
		}
		if ( $package && ! empty( $input['delete_zip_after_install'] ) && function_exists( 'wp_delete_attachment' ) ) { wp_delete_attachment( $zip_attachment_id, true ); }
		return array(
			'installed' => true,
			'activated' => $activated,
			'file'      => $file,
			'slug'      => $slug,
			'source'    => $package ? 'uploaded_zip' : 'wordpress.org',
			'sha256'    => $package ? $package['sha256'] : null,
			'activation_error' => $activation_error,
			'messages'  => EMCP_Tools_Package_Guard::skin_messages( $skin ),
		);
	}

	// -------------------------------------------------------------------
	// activate-plugin
	// -------------------------------------------------------------------

	private function register_activate_plugin(): void {
		$this->ability_names[] = 'emcp-tools/activate-plugin';
		emcp_tools_register_ability(
			'emcp-tools/activate-plugin',
			array(
				'label'               => __( 'Activate Plugin', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Activates an installed plugin by its file path (e.g. "akismet/akismet.php") or folder slug.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_activate_plugin' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_activate' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'plugin' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Plugin file (folder/file.php) or folder slug.', 'emcp-tools' ) ) ),
					'required'   => array( 'plugin' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'success' => array( 'type' => 'boolean' ), 'plugin' => array( 'type' => 'string' ), 'active' => array( 'type' => 'boolean' ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_activate_plugin( $input ) {
		$file = $this->resolve_plugin_file( $input['plugin'] ?? '' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$res = activate_plugin( $file );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'success' => true, 'plugin' => $file, 'active' => EMCP_Tools_Package_Guard::is_active_plugin( $file ) );
	}

	// -------------------------------------------------------------------
	// deactivate-plugin
	// -------------------------------------------------------------------

	private function register_deactivate_plugin(): void {
		$this->ability_names[] = 'emcp-tools/deactivate-plugin';
		emcp_tools_register_ability(
			'emcp-tools/deactivate-plugin',
			array(
				'label'               => __( 'Deactivate Plugin', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Deactivates an active plugin. Refuses to deactivate EMCP Tools itself or Elementor (its hard dependency).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_deactivate_plugin' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_activate' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'plugin' => array( 'type' => 'string', self::STR_DESCRIPTION => __( self::STR_PLUGIN_FILE_OR_FOLDER_SLUG, 'emcp-tools' ) ) ),
					'required'   => array( 'plugin' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'success' => array( 'type' => 'boolean' ), 'plugin' => array( 'type' => 'string' ), 'active' => array( 'type' => 'boolean' ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_deactivate_plugin( $input ) {
		$file = $this->resolve_plugin_file( $input['plugin'] ?? '' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( EMCP_Tools_Package_Guard::is_protected_plugin( $file ) ) {
			return new \WP_Error( self::STR_PROTECTED_PLUGIN, sprintf( /* translators: %s: plugin file */ __( '"%s" is protected and cannot be deactivated via MCP (it would break EMCP Tools or Elementor).', 'emcp-tools' ), $file ) );
		}
		deactivate_plugins( array( $file ) );
		return array( 'success' => true, 'plugin' => $file, 'active' => EMCP_Tools_Package_Guard::is_active_plugin( $file ) );
	}

	// -------------------------------------------------------------------
	// update-plugin
	// -------------------------------------------------------------------

	private function register_update_plugin(): void {
		$this->ability_names[] = 'emcp-tools/update-plugin';
		emcp_tools_register_ability(
			'emcp-tools/update-plugin',
			array(
				'label'               => __( 'Update Plugin', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Updates an installed plugin to the latest wordpress.org version. Reports up_to_date when no update is pending.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update_plugin' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_update' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'plugin' => array( 'type' => 'string', self::STR_DESCRIPTION => __( self::STR_PLUGIN_FILE_OR_FOLDER_SLUG, 'emcp-tools' ) ) ),
					'required'   => array( 'plugin' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'success' => array( 'type' => 'boolean' ), self::STR_UP_TO_DATE => array( 'type' => 'boolean' ),
					'plugin' => array( 'type' => 'string' ), self::STR_OLD_VERSION => array( 'type' => 'string' ),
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
	public function execute_update_plugin( $input ) {
		$file = $this->resolve_plugin_file( $input['plugin'] ?? '' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		// Protected packages (EMCP Tools, Elementor, Elementor Pro) are never
		// mutated via MCP — including updates — matching deactivate/delete.
		if ( EMCP_Tools_Package_Guard::is_protected_plugin( $file ) ) {
			return new \WP_Error(
				self::STR_PROTECTED_PLUGIN,
				/* translators: %s: plugin file */
				sprintf( __( '"%s" is protected and cannot be updated via MCP.', 'emcp-tools' ), $file )
			);
		}
		$ready = EMCP_Tools_Package_Guard::filesystem_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		if ( function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
		}
		$updates = get_site_transient( self::STR_UPDATE_PLUGINS );
		$resp    = ( is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ) ? $updates->response : array();
		$all     = function_exists( self::STR_GET_PLUGINS ) ? get_plugins() : array();
		$old     = (string) ( $all[ $file ]['Version'] ?? '' );
		if ( ! isset( $resp[ $file ] ) ) {
			return array( 'success' => true, self::STR_UP_TO_DATE => true, 'plugin' => $file, self::STR_OLD_VERSION => $old, self::STR_NEW_VERSION => $old, 'messages' => array() );
		}
		$skin     = EMCP_Tools_Package_Guard::make_skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->upgrade( $file );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( false === $result ) {
			return new \WP_Error( 'update_failed', __( 'Plugin update failed.', 'emcp-tools' ) );
		}
		return array(
			'success'     => true,
			self::STR_UP_TO_DATE  => false,
			'plugin'      => $file,
			self::STR_OLD_VERSION => $old,
			self::STR_NEW_VERSION => (string) ( $resp[ $file ]->new_version ?? '' ),
			'messages'    => EMCP_Tools_Package_Guard::skin_messages( $skin ),
		);
	}

	// -------------------------------------------------------------------
	// delete-plugin
	// -------------------------------------------------------------------

	private function register_delete_plugin(): void {
		$this->ability_names[] = 'emcp-tools/delete-plugin';
		emcp_tools_register_ability(
			'emcp-tools/delete-plugin',
			array(
				'label'               => __( 'Delete Plugin', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Permanently deletes an installed plugin. Destructive. Refuses protected plugins (EMCP Tools / Elementor) and any active plugin (deactivate it first).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_delete_plugin' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_delete' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array( 'plugin' => array( 'type' => 'string', self::STR_DESCRIPTION => __( self::STR_PLUGIN_FILE_OR_FOLDER_SLUG, 'emcp-tools' ) ) ),
					'required'   => array( 'plugin' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array( 'deleted' => array( 'type' => 'boolean' ), 'plugin' => array( 'type' => 'string' ) ) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => true, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_plugin( $input ) {
		$file = $this->resolve_plugin_file( $input['plugin'] ?? '' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( EMCP_Tools_Package_Guard::is_protected_plugin( $file ) ) {
			return new \WP_Error( self::STR_PROTECTED_PLUGIN, sprintf( /* translators: %s: plugin file */ __( '"%s" is protected and cannot be deleted via MCP.', 'emcp-tools' ), $file ) );
		}
		if ( EMCP_Tools_Package_Guard::is_active_plugin( $file ) ) {
			return new \WP_Error( 'plugin_active', __( 'Deactivate the plugin before deleting it.', 'emcp-tools' ) );
		}
		$ready = EMCP_Tools_Package_Guard::filesystem_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$res = delete_plugins( array( $file ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $res ) {
			return new \WP_Error( 'delete_failed', __( 'Plugin deletion failed.', 'emcp-tools' ) );
		}
		return array( 'deleted' => true, 'plugin' => $file );
	}

	// -------------------------------------------------------------------
	// helper
	// -------------------------------------------------------------------

	/**
	 * Resolve a user-supplied plugin reference (file path or folder slug) to an
	 * installed plugin file. Returns WP_Error('plugin_not_found') if unknown.
	 *
	 * @param string $ref
	 * @return string|\WP_Error
	 */
	private function resolve_plugin_file( $ref ) {
		$ref = (string) $ref;
		if ( '' === $ref ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A "plugin" reference is required.', 'emcp-tools' ) );
		}
		EMCP_Tools_Package_Guard::load_upgrader_deps();
		$all = function_exists( self::STR_GET_PLUGINS ) ? get_plugins() : array();
		if ( isset( $all[ $ref ] ) ) {
			return $ref;
		}
		// Treat $ref as a folder slug and match the first file in that folder.
		foreach ( array_keys( $all ) as $file ) {
			if ( dirname( (string) $file ) === $ref ) {
				return (string) $file;
			}
		}
		return new \WP_Error( 'plugin_not_found', sprintf( /* translators: %s: plugin reference */ __( 'No installed plugin matches "%s".', 'emcp-tools' ), $ref ) );
	}
}
