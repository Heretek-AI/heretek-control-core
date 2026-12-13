<?php
/**
 * Compact tool mode — the meta-tool dispatcher.
 *
 * When dispatcher mode is on (EMCP_Tools_Plugin::is_dispatcher_mode()), the MCP
 * server surfaces only these three tools instead of every individual ability:
 *   - list-tools       : compact catalog of the enabled tools
 *   - get-tool-schema  : full input schema for named tools
 *   - call-tool        : run a tool by name, enforcing the TARGET's own gate
 * They route to the existing abilities via wp_get_ability(); call-tool never
 * bypasses a target's permission_callback.
 *
 * @package EMCP_Tools
 * @since   3.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Dispatcher_Abilities {

	private const STR_ANNOTATIONS = 'annotations';
    private const STR_DESTRUCTIVE = 'destructive';
    private const STR_DESCRIPTION = 'description';
    private const STR_EXECUTE_CALLBACK = 'execute_callback';
    private const STR_PERMISSION_CALLBACK = 'permission_callback';
    private const STR_CHECK_READ_PERMISSION = 'check_read_permission';
    private const STR_INPUT_SCHEMA = 'input_schema';
    private const STR_PROPERTIES = 'properties';
    private const STR_SHOW_IN_REST = 'show_in_rest';
    const NAMES = array(
		'emcp-tools/list-tools',
		'emcp-tools/get-tool-schema',
		'emcp-tools/call-tool',
	);

	/**
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return self::NAMES;
	}

	/**
	 * The enabled ability-name set (after the emcp_tools_ability_names filter).
	 * Seam for testing.
	 *
	 * @return string[]
	 */
	protected function active_names(): array {
		$names = array();
		if ( class_exists( 'EMCP_Tools_Plugin' ) && method_exists( 'EMCP_Tools_Plugin', 'instance' ) ) {
			$names = EMCP_Tools_Plugin::instance()->get_active_ability_names();
		}
		// Fold in the same WordPress core context abilities the server surfaces
		// directly in full mode, so they stay listable + callable via call-tool
		// in compact mode (where the top-level surface is just the 3 meta-tools).
		// wp_has_ability() is the silent existence check — wp_get_ability() would
		// _doing_it_wrong() for any core ability absent on this WP build.
		if ( function_exists( 'wp_has_ability' ) ) {
			foreach ( array( 'core/get-site-info', 'core/get-user-info', 'core/get-environment-info' ) as $core ) {
				if ( wp_has_ability( $core ) && ! in_array( $core, $names, true ) ) {
					$names[] = $core;
				}
			}
		}
		// Other plugins' MCP abilities, when the Tools screen setting is on
		// (issue #224), so call-tool reaches them as the full server does.
		if ( ! class_exists( 'EMCP_Tools_MCP_Passthrough' ) ) {
			require_once dirname( __DIR__ ) . '/class-mcp-passthrough.php';
		}
		return array_merge( $names, EMCP_Tools_MCP_Passthrough::names( $names ) );
	}

	/**
	 * Resolve a tool name to a WP_Ability (or null). Seam for testing.
	 *
	 * @param string $name
	 * @return object|null
	 */
	protected function resolve_ability( string $name ) {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return null;
		}
		// Fail closed with the silent existence check first: resolving an
		// unregistered/renamed name (drift, or a name-filter seam) through
		// wp_get_ability() alone would _doing_it_wrong().
		if ( function_exists( 'wp_has_ability' ) && ! wp_has_ability( $name ) ) {
			return null;
		}
		return wp_get_ability( $name );
	}

	/**
	 * @param object $ability
	 * @return bool
	 */
	private function is_destructive( $ability ): bool {
		$meta = method_exists( $ability, 'get_meta' ) ? (array) $ability->get_meta() : array();
		return ! empty( $meta[self::STR_ANNOTATIONS][self::STR_DESTRUCTIVE] );
	}

	/**
	 * True only when the ability declares readonly => true. The hosted Gateway
	 * reads this to let read-only team members use compact sites, so anything
	 * short of a strict true counts as a write.
	 *
	 * @param object $ability
	 * @return bool
	 */
	private function is_readonly( $ability ): bool {
		$meta = method_exists( $ability, 'get_meta' ) ? (array) $ability->get_meta() : array();
		return true === ( $meta[self::STR_ANNOTATIONS]['readonly'] ?? null );
	}

	/**
	 * list-tools: compact catalog of enabled tools (+ discovery context).
	 *
	 * @param array $input { search?: string, category?: string }
	 * @return array
	 */
	public function execute_list_tools( $input ) {
		$search   = isset( $input['search'] ) ? (string) $input['search'] : '';
		$category = isset( $input['category'] ) ? (string) $input['category'] : '';
		$tools    = array();

		foreach ( $this->active_names() as $name ) {
			$ability = $this->resolve_ability( $name );
			if ( ! $ability ) {
				continue;
			}
			$desc = (string) $ability->get_description();
			$cat  = (string) $ability->get_category();
			if ( '' !== $category && $cat !== $category ) {
				continue;
			}
			if ( '' !== $search && false === stripos( $name . ' ' . $desc, $search ) ) {
				continue;
			}
			$tools[] = array(
				'name'        => $name,
				self::STR_DESCRIPTION => $desc,
				'category'    => $cat,
				self::STR_DESTRUCTIVE => $this->is_destructive( $ability ),
				'readonly'    => $this->is_readonly( $ability ),
			);
		}

		return array(
			'tools'   => $tools,
			'context' => class_exists( 'EMCP_Tools_Site_Context' ) ? EMCP_Tools_Site_Context::environment_summary() : '',
		);
	}

	/**
	 * get-tool-schema: input schema for named tools (batch).
	 *
	 * @param array $input { names: string[] }
	 * @return array
	 */
	public function execute_get_tool_schema( $input ) {
		$names       = array_values( (array) ( $input['names'] ?? array() ) );
		$enabled     = array_flip( $this->active_names() );
		$schemas     = array();
		$unavailable = array();

		foreach ( $names as $name ) {
			$name    = (string) $name;
			$ability = isset( $enabled[ $name ] ) ? $this->resolve_ability( $name ) : null;
			if ( ! $ability ) {
				$unavailable[] = $name;
				continue;
			}
			$schemas[ $name ] = array(
				self::STR_DESCRIPTION => (string) $ability->get_description(),
				'inputSchema' => (array) $ability->get_input_schema(),
				'readonly'    => $this->is_readonly( $ability ),
			);
		}

		return array( 'schemas' => $schemas, 'unavailable' => $unavailable );
	}

	/**
	 * call-tool: run a tool by name. Enforces the TARGET ability's own
	 * check_permissions() — the real security gate.
	 *
	 * @param array $input { name: string, arguments?: object }
	 * @return mixed|\WP_Error
	 */
	public function execute_call_tool( $input ) {
		$name = (string) ( $input['name'] ?? '' );
		$args = (array) ( $input['arguments'] ?? array() );

		if ( '' === $name || ! in_array( $name, $this->active_names(), true ) ) {
			return new \WP_Error( 'tool_unavailable', __( 'Unknown or disabled tool.', 'emcp-tools' ) );
		}
		$ability = $this->resolve_ability( $name );
		if ( ! $ability ) {
			return new \WP_Error( 'tool_unavailable', __( 'Tool is not registered.', 'emcp-tools' ) );
		}

		if ( empty( $args ) && method_exists( $ability, 'get_input_schema' ) && empty( $ability->get_input_schema() ) ) {
			$args = null;
		}

		$perm = $ability->check_permissions( $args );
		if ( is_wp_error( $perm ) || ! $perm ) {
			return new \WP_Error( 'forbidden', __( 'You are not allowed to run this tool.', 'emcp-tools' ) );
		}

		if ( method_exists( $ability, 'validate_input' ) ) {
			$valid = $ability->validate_input( $args );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}

		return $ability->execute( $args );
	}

	/**
	 * Register the three dispatcher abilities. Always registered (so the registry
	 * resolves them); only surfaced on the server when dispatcher mode is on.
	 */
	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/list-tools',
			array(
				'label'               => __( 'List Tools', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Compact catalog of the available EMCP tools (name, description, category). Filter with search or category. Step 1 of compact tool mode: list-tools -> get-tool-schema -> call-tool. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_list_tools' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					self::STR_PROPERTIES => array(
						'search'   => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Filter by substring of the tool name or description.', 'emcp-tools' ) ),
						'category' => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'Filter by tool category.', 'emcp-tools' ) ),
					),
				),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, 'idempotent' => true ), self::STR_SHOW_IN_REST => true ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/get-tool-schema',
			array(
				'label'               => __( 'Get Tool Schema', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Return the full input schema for one or more tools by name. Step 2 of compact tool mode. Read-only.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_get_tool_schema' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					'required'   => array( 'names' ),
					self::STR_PROPERTIES => array(
						'names' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							self::STR_DESCRIPTION => __( 'Tool names to fetch schemas for (e.g. ["emcp-tools/list-widgets"]).', 'emcp-tools' ),
						),
					),
				),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => true, self::STR_DESTRUCTIVE => false, 'idempotent' => true ), self::STR_SHOW_IN_REST => true ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/call-tool',
			array(
				'label'               => __( 'Call Tool', 'emcp-tools' ),
				self::STR_DESCRIPTION         => __( 'Run a tool by name with its arguments. Step 3 of compact tool mode. Enforces the target tool\'s own permissions; check the destructive flag from list-tools before calling.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				self::STR_EXECUTE_CALLBACK    => array( $this, 'execute_call_tool' ),
				self::STR_PERMISSION_CALLBACK => array( $this, self::STR_CHECK_READ_PERMISSION ),
				self::STR_INPUT_SCHEMA        => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					self::STR_PROPERTIES => array(
						'name'      => array( 'type' => 'string', self::STR_DESCRIPTION => __( 'The tool name to run (from list-tools).', 'emcp-tools' ) ),
						'arguments' => array( 'type' => 'object', self::STR_DESCRIPTION => __( 'The arguments object for the tool (shape from get-tool-schema).', 'emcp-tools' ) ),
					),
				),
				'meta'                => array( self::STR_ANNOTATIONS => array( 'readonly' => false, self::STR_DESTRUCTIVE => false ), self::STR_SHOW_IN_REST => true ),
			)
		);
	}

	/**
	 * Permission for the dispatcher tools themselves — metadata/routing only; the
	 * real gate is the target tool's own permission at call time.
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}
}
