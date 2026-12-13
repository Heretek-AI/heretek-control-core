<?php
/**
 * Shared base class for third-party plugin & ecosystem MCP integrations.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eliminates registration, permission, and query boilerplate across plugin integrations.
 */
abstract class EMCP_Tools_Plugin_Integration_Base {

	/**
	 * Registered ability slugs for this instance.
	 *
	 * @var string[]
	 */
	protected $registered_abilities = array();

	abstract protected static function plugin_slug(): string;

	abstract protected static function plugin_label(): string;

	public static function licensed(): bool {
		return function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
	}

	public function get_ability_names(): array {
		if ( ! empty( $this->registered_abilities ) ) {
			return $this->registered_abilities;
		}
		return array( 'emcp-tools/' . static::plugin_slug() . '-read' );
	}

	public function check_read_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function check_write_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register read and write MCP tools for a plugin integration.
	 *
	 * @param string[]             $read_ops    Read operation names.
	 * @param string[]             $write_ops   Write operation names.
	 * @param array<string, array> $extra_props Additional schema properties.
	 */
	protected function register_plugin_tools( array $read_ops, array $write_ops, array $extra_props = array() ): void {
		$slug  = static::plugin_slug();
		$label = static::plugin_label();

		emcp_tools_register_ability(
			'emcp-tools/' . $slug . '-read',
			array(
				'label'               => $label . ' ' . __( 'Read', 'emcp-tools' ),
				'description'         => sprintf( 'Inspect %s setup and records.', $label ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'operation' => array( 'type' => 'string', 'enum' => $read_ops ),
							'id'        => array( 'type' => 'integer' ),
							'limit'     => array( 'type' => 'integer' ),
						),
						$extra_props
					),
					'required'   => array( 'operation' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'annotations' => array( 'readonly' => true ) ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'execute_callback'    => array( $this, 'execute_read' ),
			)
		);

		$this->registered_abilities = array( 'emcp-tools/' . $slug . '-read' );
		if ( ! empty( $write_ops ) ) {
			$this->registered_abilities[] = 'emcp-tools/' . $slug . '-write';
			emcp_tools_register_ability(
				'emcp-tools/' . $slug . '-write',
				array(
					'label'               => $label . ' ' . __( 'Write', 'emcp-tools' ),
					'description'         => sprintf( 'Create or update %s records.', $label ),
					'category'            => 'emcp-tools',
					'input_schema'        => array(
						'type'       => 'object',
						'properties' => array_merge(
							array(
								'operation' => array( 'type' => 'string', 'enum' => $write_ops ),
								'id'        => array( 'type' => 'integer' ),
								'confirm'   => array( 'type' => 'boolean' ),
								'data'      => array( 'type' => 'object' ),
							),
							$extra_props
						),
						'required'   => array( 'operation' ),
					),
					'output_schema'       => array( 'type' => 'object' ),
					'permission_callback' => array( $this, 'check_write_permission' ),
					'execute_callback'    => array( $this, 'execute_write' ),
				)
			);
		}
	}

	protected static function setup_payload( bool $active, string $version = '' ): array {
		return array(
			'plugin'  => static::plugin_slug(),
			'active'  => $active,
			'version' => $version,
		);
	}

	protected static function list_cpt_rows( string $post_type, int $limit = 50 ): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => sanitize_key( $post_type ),
				'post_status'    => 'any',
				'posts_per_page' => max( 1, min( 200, $limit ) ),
			)
		);
		$rows  = array();
		foreach ( (array) $posts as $p ) {
			if ( is_object( $p ) ) {
				$rows[] = array(
					'id'     => (int) $p->ID,
					'title'  => (string) $p->post_title,
					'status' => (string) $p->post_status,
				);
			}
		}
		return $rows;
	}

	protected static function query_table_rows( string $table_suffix, int $limit = 50 ): array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || empty( $wpdb->prefix ) ) {
			return array();
		}
		$table = $wpdb->prefix . sanitize_key( $table_suffix );
		$safe  = max( 1, min( 200, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table suffix sanitized via sanitize_key.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` LIMIT %d", $safe ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
