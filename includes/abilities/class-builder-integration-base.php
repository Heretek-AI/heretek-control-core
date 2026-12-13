<?php
/**
 * Shared base class and helpers for page-builder integrations.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eliminates boilerplate across page-builder read/write MCP integrations.
 */
abstract class EMCP_Tools_Builder_Integration_Base {

	/**
	 * Builder slug (e.g. 'bricks', 'breakdance', 'divi', 'oxygen').
	 *
	 * @return string
	 */
	abstract protected static function builder_slug(): string;

	/**
	 * Builder human label.
	 *
	 * @return string
	 */
	abstract protected static function builder_label(): string;

	/**
	 * Registered ability names for this builder.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		$slug = static::builder_slug();
		return array(
			'emcp-tools/' . $slug . '-read',
			'emcp-tools/' . $slug . '-write',
		);
	}

	/**
	 * Build standard Pro admin catalog category metadata.
	 *
	 * @param string $read_desc  Read tool description.
	 * @param string $write_desc Write tool description.
	 * @return array<string, array<string, mixed>>
	 */
	protected static function build_categories( string $read_desc, string $write_desc ): array {
		$slug  = static::builder_slug();
		$label = static::builder_label();
		return array(
			$slug => array(
				'platform' => $slug,
				'label'    => $label,
				'pro'      => true,
				'tools'    => array(
					'emcp-tools/' . $slug . '-read'  => array(
						'label'       => $label . ' ' . __( 'Read', 'emcp-tools' ),
						'description' => $read_desc,
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/' . $slug . '-write' => array(
						'label'       => $label . ' ' . __( 'Write', 'emcp-tools' ),
						'description' => $write_desc,
						'badges'      => array( 'pro', 'writes' ),
					),
				),
			),
		);
	}

	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function check_write_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Register read and write abilities for a builder integration.
	 *
	 * @param string[]             $read_ops    Allowed read operation names.
	 * @param string[]             $write_ops   Allowed write operation names.
	 * @param array<string, array> $extra_props Additional schema properties.
	 */
	protected function register_tools( array $read_ops, array $write_ops, array $extra_props = array() ): void {
		$slug  = static::builder_slug();
		$label = static::builder_label();

		emcp_tools_register_ability(
			'emcp-tools/' . $slug . '-read',
			array(
				'label'               => $label . ' ' . __( 'Read', 'emcp-tools' ),
				'description'         => sprintf( 'Read %s context, pages, and templates.', $label ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'operation' => array( 'type' => 'string', 'enum' => $read_ops ),
							'post_id'   => array( 'type' => 'integer' ),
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

		emcp_tools_register_ability(
			'emcp-tools/' . $slug . '-write',
			array(
				'label'               => $label . ' ' . __( 'Write', 'emcp-tools' ),
				'description'         => sprintf( 'Update %s pages and settings.', $label ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array_merge(
						array(
							'operation' => array( 'type' => 'string', 'enum' => $write_ops ),
							'post_id'   => array( 'type' => 'integer' ),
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

	/**
	 * Build standard get-context response payload.
	 *
	 * @param bool        $supported      Whether builder is supported.
	 * @param string      $min_version    Minimum supported version.
	 * @param string|null $active_version Active version or null.
	 * @return array<string, mixed>
	 */
	public static function context_payload( bool $supported, string $min_version, ?string $active_version ): array {
		return array(
			'supported'      => $supported,
			'min_version'    => $min_version,
			'active_version' => $active_version,
		);
	}

	/**
	 * Read a JSON builder tree page with post_id validation.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function read_tree_page( int $post_id, string $meta_key ) {
		if ( $post_id <= 0 ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		return array(
			'post_id' => $post_id,
			'tree'    => self::read_json_meta( $post_id, $meta_key ),
		);
	}

	/**
	 * Handle a standard builder read operation (`get-context`, `get-page`, or custom ops).
	 *
	 * @param array<string, mixed> $input          Input.
	 * @param array<string, mixed> $context        Precomputed `get-context` payload.
	 * @param callable             $page_reader    `fn(int $post_id, array $input): array|WP_Error`.
	 * @param array<string, callable> $extra_ops   Optional extra op => `fn(array $input): array|WP_Error`.
	 * @return array<string, mixed>|WP_Error
	 */
	protected static function handle_read( array $input, array $context, callable $page_reader, array $extra_ops = array() ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-context' === $op ) {
			return $context;
		}
		if ( isset( $extra_ops[ $op ] ) ) {
			return call_user_func( $extra_ops[ $op ], $input );
		}
		if ( 'get-page' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			return $page_reader( $post_id, $input );
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported builder read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Handle a standard `update-page` write operation with a custom saver callback.
	 *
	 * @param array<string, mixed> $input Input.
	 * @param callable             $saver `fn(int $post_id, array $input): array|WP_Error`.
	 * @return array<string, mixed>|WP_Error
	 */
	protected static function handle_update_page( array $input, callable $saver ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'update-page' !== $op ) {
			return new WP_Error( 'invalid_operation', __( 'Unsupported builder write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$post_id = (int) ( $input['post_id'] ?? 0 );
		$perm    = self::require_edit_post( $post_id );
		if ( is_wp_error( $perm ) ) {
			return $perm;
		}
		return $saver( $post_id, $input );
	}

	/**
	 * Validate post_id and edit_post capability for writes.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function require_edit_post( int $post_id ) {
		if ( $post_id <= 0 ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * List summary rows for a custom post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_posts_summary( string $post_type ): array {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => sanitize_key( $post_type ),
				'post_status'    => 'any',
				'posts_per_page' => 100,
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

	/**
	 * Read JSON-encoded or array post meta.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @return array<string, mixed>
	 */
	public static function read_json_meta( int $post_id, string $meta_key ): array {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$raw = get_post_meta( $post_id, $meta_key, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Validate root key and save JSON-encoded tree to post meta.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @param array  $tree     Tree payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function save_json_meta( int $post_id, string $meta_key, array $tree ) {
		if ( $post_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( ! isset( $tree['root'] ) || ! is_array( $tree['root'] ) ) {
			return new WP_Error( 'invalid_tree', __( 'Builder tree must contain a root object.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		$encoded = wp_json_encode( $tree );
		if ( false === $encoded ) {
			return new WP_Error( 'encode_failed', __( 'Could not encode builder tree.', 'emcp-tools' ), array( 'status' => 500 ) );
		}
		update_post_meta( $post_id, $meta_key, $encoded );
		return $tree;
	}
}
