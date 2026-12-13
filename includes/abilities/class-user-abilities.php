<?php
/**
 * WordPress Users management MCP abilities.
 *
 * Four tools — list-users, get-user (read), create-user, update-user (write) —
 * for SAFE user management. The security boundary is the design: no delete tool,
 * no role changes, passwords are auto-generated and emailed (never returned), and
 * a strict privilege guard means agents can only create non-admin accounts and
 * can never edit any user that holds admin-level capabilities.
 *
 * @package EMCP_Tools
 * @since   3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress user abilities.
 *
 * @since 3.0.0
 */
class EMCP_Tools_User_Abilities {

	private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_REGISTERED = 'registered';
    private const STR_DISPLAY_NAME = 'display_name';
    private const STR_OUTPUT_SCHEMA = 'output_schema';
    private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_IDEMPOTENT = 'idempotent';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    private const STR_USER_EMAIL = 'user_email';
    private const STR_POST_COUNT = 'post_count';
    private const STR_FIRST_NAME = 'first_name';
    private const STR_MISSING_PARAMS = 'missing_params';
    /** @since 3.0.0 @var string[] */
	private $ability_names = array();

	/** @since 3.0.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.0.0 */
	public function register(): void {
		$this->register_list_users();
		$this->register_get_user();
		$this->register_create_user();
		$this->register_update_user();
	}

	// -------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------

	public function can_list(): bool { return current_user_can( 'list_users' ); }
	public function can_create(): bool { return current_user_can( 'create_users' ); }
	public function can_edit(): bool { return current_user_can( 'edit_users' ); }

	// -------------------------------------------------------------------
	// Privilege guard
	// -------------------------------------------------------------------

	/**
	 * Capabilities that mark a role or user as admin-grade (protected).
	 *
	 * @since 3.0.0
	 * @return string[]
	 */
	private static function protected_caps(): array {
		return array( 'manage_options', 'promote_users', 'edit_users', 'delete_users', 'manage_network' );
	}

	/**
	 * Whether a role slug carries any admin-level capability.
	 *
	 * @since 3.0.0
	 * @param string $role_slug
	 * @return bool
	 */
	private function role_has_admin_caps( string $role_slug ): bool {
		$role = function_exists( 'get_role' ) ? get_role( $role_slug ) : null;
		if ( ! $role || empty( $role->capabilities ) || ! is_array( $role->capabilities ) ) {
			return false;
		}
		foreach ( self::protected_caps() as $cap ) {
			if ( ! empty( $role->capabilities[ $cap ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a user holds any admin-level capability (untouchable via MCP).
	 *
	 * @since 3.0.0
	 * @param int $user_id
	 * @return bool
	 */
	private function user_has_admin_caps( int $user_id ): bool {
		foreach ( self::protected_caps() as $cap ) {
			if ( user_can( $user_id, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks whether a user meta key is forbidden (privilege escalation, auth secrets, roles).
	 *
	 * @since 3.4.3
	 * @param string $key
	 * @return bool
	 */
	public static function is_forbidden_user_meta_key( string $key ): bool {
		$lower = strtolower( trim( $key ) );
		if ( '' === $lower ) {
			return true;
		}
		$forbidden_exact = array(
			'capabilities',
			'user_level',
			'session_tokens',
			'wp_user_level',
			'default_password_nag',
			'account_status',
		);
		if ( in_array( $lower, $forbidden_exact, true ) ) {
			return true;
		}
		return (bool) ( preg_match( '/(^|_)capabilities$/i', $lower ) ||
		     preg_match( '/(^|_)user_level$/i', $lower ) ||
		     preg_match( '/(pass|token|secret|auth|nonce|activation|digest)/i', $lower ) );
	}

	// -------------------------------------------------------------------
	// list-users
	// -------------------------------------------------------------------

	private function register_list_users(): void {
		$this->ability_names[] = 'emcp-tools/list-users';
		emcp_tools_register_ability(
			'emcp-tools/list-users',
			array(
				'label'               => __( 'List Users', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Lists WordPress users (admin-only). Filter by role or search text; paginated. Returns id, username, display name, email, roles, registration date, and post count. Never returns passwords or auth data.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_users' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_list' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'role'     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Filter by role slug (e.g. author).', 'emcp-tools' ) ),
						'search'   => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Search login/email/display name.', 'emcp-tools' ) ),
						'per_page' => array( 'type' => 'integer', self::STR_DESCRIPTION => __( '1-100. Default: 20.', 'emcp-tools' ) ),
						'page'     => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'Default: 1.', 'emcp-tools' ) ),
						'orderby'  => array( 'type' => 'string', 'enum' => array( self::STR_REGISTERED, self::STR_DISPLAY_NAME, 'ID' ) ),
						'order'    => array( 'type' => 'string', 'enum' => array( 'ASC', 'DESC' ) ),
					),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'users' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'total' => array( 'type' => 'integer' ), 'pages' => array( 'type' => 'integer' ), 'page' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_users( $input ): array {
		$per_page = max( 1, min( 100, absint( $input['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $input['page'] ?? 1 ) );
		$orderby  = in_array( $input['orderby'] ?? '', array( self::STR_REGISTERED, self::STR_DISPLAY_NAME, 'ID' ), true ) ? $input['orderby'] : self::STR_REGISTERED;
		$order    = ( isset( $input['order'] ) && 'ASC' === strtoupper( (string) $input['order'] ) ) ? 'ASC' : 'DESC';

		$args = array(
			'number'  => $per_page,
			'paged'   => $page,
			'orderby' => $orderby,
			'order'   => $order,
		);
		if ( ! empty( $input['role'] ) ) {
			$args['role'] = sanitize_key( $input['role'] );
		}
		if ( ! empty( $input['search'] ) ) {
			$args['search']         = '*' . sanitize_text_field( $input['search'] ) . '*';
			$args['search_columns'] = array( 'user_login', self::STR_USER_EMAIL, self::STR_DISPLAY_NAME );
		}

		$query = new \WP_User_Query( $args );
		$rows  = array();
		foreach ( (array) $query->get_results() as $u ) {
			$rows[] = $this->format_user_row( $u );
		}
		$total = (int) $query->get_total();
		return array(
			'users' => $rows,
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
			'page'  => $page,
		);
	}

	/**
	 * Compact public row for list-users.
	 *
	 * @param object $u WP_User-like.
	 * @return array
	 */
	private function format_user_row( $u ): array {
		return array(
			'id'           => (int) ( $u->ID ?? 0 ),
			'username'     => (string) ( $u->user_login ?? '' ),
			self::STR_DISPLAY_NAME => (string) ( $u->display_name ?? '' ),
			'email'        => (string) ( $u->user_email ?? '' ),
			'roles'        => array_values( (array) ( $u->roles ?? array() ) ),
			self::STR_REGISTERED   => (string) ( $u->user_registered ?? '' ),
			self::STR_POST_COUNT   => function_exists( 'count_user_posts' ) ? (int) count_user_posts( (int) ( $u->ID ?? 0 ) ) : 0,
		);
	}

	// -------------------------------------------------------------------
	// get-user
	// -------------------------------------------------------------------

	private function register_get_user(): void {
		$this->ability_names[] = 'emcp-tools/get-user';
		emcp_tools_register_ability(
			'emcp-tools/get-user',
			array(
				'label'               => __( 'Get User', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Returns one user\'s detail: username, email, display name, first/last name, URL, description, roles, registration date, post count, and an is_admin flag (true users are off-limits to update-user). Never returns passwords or auth data.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_get_user' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_list' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'           => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'User ID.', 'emcp-tools' ) ),
						'include_meta' => array( 'type' => 'boolean', self::STR_DESCRIPTION => __( 'Whether to include safe user metadata. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'id' => array( 'type' => 'integer' ), 'username' => array( 'type' => 'string' ),
					'email' => array( 'type' => 'string' ), self::STR_DISPLAY_NAME => array( 'type' => 'string' ),
					self::STR_FIRST_NAME => array( 'type' => 'string' ), 'last_name' => array( 'type' => 'string' ),
					'nickname' => array( 'type' => 'string' ), 'url' => array( 'type' => 'string' ),
					self::STR_DESCRIPTION => array( 'type' => 'string' ), 'roles' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					self::STR_REGISTERED => array( 'type' => 'string' ), self::STR_POST_COUNT => array( 'type' => 'integer' ),
					'is_admin' => array( 'type' => 'boolean' ),
					'meta' => array( 'type' => 'object' ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => true ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_get_user( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A user "id" is required.', 'emcp-tools' ) );
		}
		$u = get_userdata( $id );
		if ( ! $u ) {
			return new \WP_Error( 'user_not_found', __( 'User not found.', 'emcp-tools' ) );
		}

		$meta = array();
		if ( ! empty( $input['include_meta'] ) && function_exists( 'get_user_meta' ) ) {
			$raw_meta = get_user_meta( $id );
			if ( is_array( $raw_meta ) ) {
				foreach ( $raw_meta as $mk => $mvals ) {
					$mk = (string) $mk;
					if ( self::is_forbidden_user_meta_key( $mk ) ) {
						continue;
					}
					$meta[ $mk ] = is_array( $mvals ) && 1 === count( $mvals ) ? maybe_unserialize( $mvals[0] ) : array_map( 'maybe_unserialize', (array) $mvals );
				}
			}
		}

		return array(
			'id'           => (int) $u->ID,
			'username'     => (string) ( $u->user_login ?? '' ),
			'email'        => (string) ( $u->user_email ?? '' ),
			self::STR_DISPLAY_NAME => (string) ( $u->display_name ?? '' ),
			self::STR_FIRST_NAME   => (string) ( $u->first_name ?? '' ),
			'last_name'    => (string) ( $u->last_name ?? '' ),
			'nickname'     => (string) ( $u->nickname ?? '' ),
			'url'          => (string) ( $u->user_url ?? '' ),
			self::STR_DESCRIPTION  => (string) ( $u->description ?? '' ),
			'roles'        => array_values( (array) ( $u->roles ?? array() ) ),
			self::STR_REGISTERED   => (string) ( $u->user_registered ?? '' ),
			self::STR_POST_COUNT   => function_exists( 'count_user_posts' ) ? (int) count_user_posts( $id ) : 0,
			'is_admin'     => $this->user_has_admin_caps( $id ),
			'meta'         => ! empty( $meta ) ? $meta : (object) array(),
		);
	}

	// -------------------------------------------------------------------
	// create-user
	// -------------------------------------------------------------------

	private function register_create_user(): void {
		$this->ability_names[] = 'emcp-tools/create-user';
		emcp_tools_register_ability(
			'emcp-tools/create-user',
			array(
				'label'               => __( 'Create User', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Creates a new non-admin WordPress user. A strong password is generated automatically and the user is emailed a set-password link, the password is never returned. The role defaults to subscriber and cannot be an administrator or any admin-grade role.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_create_user' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_create' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'username'     => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'The login username.', 'emcp-tools' ) ),
						'email'        => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Email address (must be unique).', 'emcp-tools' ) ),
						'role'         => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Role slug (non-admin). Default: subscriber.', 'emcp-tools' ) ),
						self::STR_FIRST_NAME   => array( 'type' => 'string' ),
						'last_name'    => array( 'type' => 'string' ),
						self::STR_DISPLAY_NAME => array( 'type' => 'string' ),
						'url'          => array( 'type' => 'string' ),
						self::STR_DESCRIPTION  => array( 'type' => 'string' ),
						'meta'         => array( 'type' => 'object', self::STR_DESCRIPTION => __( 'Optional key-value pairs of user meta to save.', 'emcp-tools' ) ),
					),
					'required'   => array( 'username', 'email' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'id' => array( 'type' => 'integer' ), 'username' => array( 'type' => 'string' ),
					'email' => array( 'type' => 'string' ), 'role' => array( 'type' => 'string' ),
					'edit_link' => array( 'type' => 'string' ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_create_user( $input ) {
		$username = sanitize_user( (string) ( $input['username'] ?? '' ), true );
		$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
		if ( '' === $username || '' === $email ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'Both "username" and "email" are required.', 'emcp-tools' ) );
		}
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'invalid_email', __( 'That email address is not valid.', 'emcp-tools' ) );
		}

		$role = sanitize_key( $input['role'] ?? '' );
		if ( '' === $role ) {
			$role = 'subscriber';
		}
		if ( ! get_role( $role ) ) {
			return new \WP_Error( 'forbidden_role', sprintf( /* translators: %s: role */ __( 'Unknown role "%s".', 'emcp-tools' ), $role ) );
		}
		if ( $this->role_has_admin_caps( $role ) ) {
			return new \WP_Error( 'forbidden_role', __( 'Refusing to create a user with an admin-level role via MCP.', 'emcp-tools' ) );
		}

		$userdata = array(
			'user_login' => $username,
			self::STR_USER_EMAIL => $email,
			'user_pass'  => wp_generate_password( 24, true, true ),
			'role'       => $role,
		);
		foreach ( array( self::STR_FIRST_NAME => self::STR_FIRST_NAME, 'last_name' => 'last_name', self::STR_DISPLAY_NAME => self::STR_DISPLAY_NAME, self::STR_DESCRIPTION => self::STR_DESCRIPTION ) as $in => $key ) {
			if ( array_key_exists( $in, $input ) ) {
				$userdata[ $key ] = sanitize_text_field( (string) $input[ $in ] );
			}
		}
		if ( array_key_exists( 'url', $input ) ) {
			$userdata['user_url'] = esc_url_raw( (string) $input['url'] );
		}

		$user_id = wp_insert_user( $userdata );
		if ( is_wp_error( $user_id ) ) {
			// Normalize account-exists errors to a generic message so the tool
			// cannot be used to enumerate existing usernames/emails.
			$code = $user_id->get_error_code();
			if ( in_array( $code, array( 'existing_user_login', 'existing_user_email' ), true ) ) {
				return new \WP_Error( 'user_unavailable', __( 'That username or email is not available.', 'emcp-tools' ) );
			}
			return $user_id;
		}
		$user_id = (int) $user_id;

		if ( isset( $input['meta'] ) && is_array( $input['meta'] ) && function_exists( 'update_user_meta' ) ) {
			foreach ( $input['meta'] as $m_key => $m_val ) {
				$m_key = sanitize_key( $m_key );
				if ( self::is_forbidden_user_meta_key( $m_key ) ) {
					continue;
				}
				update_user_meta( $user_id, $m_key, $m_val );
			}
		}

		// Email the new user a set-password link. The password is NEVER returned.
		if ( function_exists( 'wp_send_new_user_notifications' ) ) {
			wp_send_new_user_notifications( $user_id, 'user' );
		}

		if ( class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			EMCP_Tools_Change_Recorder::record_user_create(
				$user_id,
				sprintf( 'Created user #%d (%s)', $user_id, $username ),
				trim( $username . ' (#' . $user_id . ')' )
			);
		}

		return array(
			'id'        => $user_id,
			'username'  => $username,
			'email'     => $email,
			'role'      => $role,
			'edit_link' => admin_url( 'user-edit.php?user_id=' . $user_id ),
		);
	}

	// -------------------------------------------------------------------
	// update-user
	// -------------------------------------------------------------------

	private function register_update_user(): void {
		$this->ability_names[] = 'emcp-tools/update-user';
		emcp_tools_register_ability(
			'emcp-tools/update-user',
			array(
				'label'               => __( 'Update User', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Updates a non-admin user\'s profile: email, first/last name, display name, nickname, URL, description. Cannot change roles or passwords, and refuses to edit any user with admin-level capabilities (administrators are off-limits via MCP).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_update_user' ),
				self::STR_PERMISSION_CALLBACK => array( $this, 'can_edit' ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'id'           => array( 'type' => 'integer', self::STR_DESCRIPTION => __( 'User ID.', 'emcp-tools' ) ),
						'email'        => array( 'type' => 'string' ),
						self::STR_FIRST_NAME   => array( 'type' => 'string' ),
						'last_name'    => array( 'type' => 'string' ),
						self::STR_DISPLAY_NAME => array( 'type' => 'string' ),
						'nickname'     => array( 'type' => 'string' ),
						'url'          => array( 'type' => 'string' ),
						self::STR_DESCRIPTION  => array( 'type' => 'string' ),
						'meta'         => array( 'type' => 'object', self::STR_DESCRIPTION => __( 'Key-value pairs of user meta to save or update.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
				self::STR_OUTPUT_SCHEMA       => array( 'type' => 'object', self::STR_PROPERTIES => array(
					'id' => array( 'type' => 'integer' ), 'updated' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					'email' => array( 'type' => 'string' ), self::STR_DISPLAY_NAME => array( 'type' => 'string' ),
				) ),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false, self::STR_IDEMPOTENT => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_update_user( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( self::STR_MISSING_PARAMS, __( 'A user "id" is required.', 'emcp-tools' ) );
		}
		$u = get_userdata( $id );
		if ( ! $u ) {
			return new \WP_Error( 'user_not_found', __( 'User not found.', 'emcp-tools' ) );
		}
		if ( $this->user_has_admin_caps( $id ) ) {
			return new \WP_Error( 'protected_user', __( 'This user has administrator-level capabilities and cannot be edited via MCP.', 'emcp-tools' ) );
		}

		// Build the update from ONLY the allowed profile fields. role/password are
		// deliberately never read, so they can never be changed here.
		$userdata = array( 'ID' => $id );
		$updated  = array();
		foreach ( array( self::STR_FIRST_NAME => self::STR_FIRST_NAME, 'last_name' => 'last_name', self::STR_DISPLAY_NAME => self::STR_DISPLAY_NAME, 'nickname' => 'nickname' ) as $in => $key ) {
			if ( array_key_exists( $in, $input ) ) {
				$userdata[ $key ] = sanitize_text_field( (string) $input[ $in ] );
				$updated[]        = $in;
			}
		}
		if ( array_key_exists( self::STR_DESCRIPTION, $input ) ) {
			$userdata[self::STR_DESCRIPTION] = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $input[self::STR_DESCRIPTION] ) : sanitize_text_field( (string) $input[self::STR_DESCRIPTION] );
			$updated[]               = self::STR_DESCRIPTION;
		}
		if ( array_key_exists( 'url', $input ) ) {
			$userdata['user_url'] = esc_url_raw( (string) $input['url'] );
			$updated[]            = 'url';
		}
		if ( array_key_exists( 'email', $input ) ) {
			$email = sanitize_email( (string) $input['email'] );
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'invalid_email', __( 'That email address is not valid.', 'emcp-tools' ) );
			}
			$userdata[self::STR_USER_EMAIL] = $email;
			$updated[]              = 'email';
		}

		// Apply safe user metadata updates.
		if ( isset( $input['meta'] ) && is_array( $input['meta'] ) && function_exists( 'update_user_meta' ) ) {
			$meta_updated = false;
			foreach ( $input['meta'] as $m_key => $m_val ) {
				$m_key = sanitize_key( $m_key );
				if ( self::is_forbidden_user_meta_key( $m_key ) ) {
					continue;
				}
				update_user_meta( $id, $m_key, $m_val );
				$meta_updated = true;
			}
			if ( $meta_updated ) {
				$updated[] = 'meta';
			}
		}

		// Capture prior values of exactly the fields being changed, for rollback.
		$emcp_before = array();
		if ( class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			foreach ( $userdata as $emcp_uk => $emcp_uv ) {
				if ( 'ID' === $emcp_uk ) {
					continue;
				}
				$emcp_before[ $emcp_uk ] = (string) ( $u->$emcp_uk ?? '' );
			}
		}

		$res = wp_update_user( $userdata );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		if ( ! empty( $emcp_before ) ) {
			EMCP_Tools_Change_Recorder::record_user_fields(
				$id,
				$emcp_before,
				sprintf( 'Updated user #%d', $id ),
				trim( (string) ( $u->user_login ?? '' ) . ' (#' . $id . ')' )
			);
		}

		$fresh = get_userdata( $id );
		return array(
			'id'           => $id,
			'updated'      => $updated,
			'email'        => (string) ( $fresh->user_email ?? '' ),
			self::STR_DISPLAY_NAME => (string) ( $fresh->display_name ?? '' ),
		);
	}
}
