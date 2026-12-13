<?php
/**
 * GSAP Animation MCP abilities (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes GSAP read and write MCP abilities.
 */
final class EMCP_Tools_GSAP_Abilities {

	/**
	 * Registered ability slugs.
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return array(
			'emcp-tools/gsap-read',
			'emcp-tools/gsap-write',
		);
	}

	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function check_write_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function register(): void {
		emcp_tools_register_ability(
			'emcp-tools/gsap-read',
			array(
				'label'               => __( 'GSAP Read', 'emcp-tools' ),
				'description'         => __( 'Inspect GSAP plugin catalog, runtime settings, and animations attached to a post.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'get-setup', 'list-plugins', 'list-animations' ),
						),
						'post_id'   => array( 'type' => 'integer' ),
					),
					'required'   => array( 'operation' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'annotations' => array(
						'readonly' => true,
					),
				),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'execute_callback'    => array( $this, 'execute_read' ),
			)
		);

		emcp_tools_register_ability(
			'emcp-tools/gsap-write',
			array(
				'label'               => __( 'GSAP Write', 'emcp-tools' ),
				'description'         => __( 'Update GSAP runtime settings or attach/remove scroll and entrance animations on a post.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type' => 'string',
							'enum' => array( 'update-settings', 'attach-animation', 'remove-animation' ),
						),
						'post_id'   => array( 'type' => 'integer' ),
						'id'        => array( 'type' => 'string' ),
						'selector'  => array( 'type' => 'string' ),
						'duration'  => array( 'type' => 'number' ),
						'delay'     => array( 'type' => 'number' ),
						'ease'      => array( 'type' => 'string' ),
						'from'      => array( 'type' => 'object' ),
						'scrollTrigger' => array( 'type' => 'object' ),
						'settings'  => array( 'type' => 'object' ),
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
	 * Execute GSAP read operations.
	 *
	 * @param array<string, mixed> $input Tool input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_read( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( 'get-setup' === $op ) {
			return array(
				'version'  => EMCP_Tools_GSAP_Assets::VERSION,
				'settings' => EMCP_Tools_GSAP_Assets::get_settings(),
				'plugins'  => array_keys( EMCP_Tools_GSAP_Assets::catalog() ),
			);
		}
		if ( 'list-plugins' === $op ) {
			return array( 'plugins' => EMCP_Tools_GSAP_Assets::catalog() );
		}
		if ( 'list-animations' === $op ) {
			$post_id = (int) ( $input['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			if ( function_exists( 'current_user_can' ) && function_exists( 'get_post' ) && get_post( $post_id ) && ! current_user_can( 'read_post', $post_id ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to read this post.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			return array(
				'post_id'    => $post_id,
				'animations' => EMCP_Tools_GSAP_Assets::get_post_animations( $post_id ),
			);
		}
		return new WP_Error( 'invalid_operation', __( 'Unsupported GSAP read operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}

	/**
	 * Execute GSAP write operations.
	 *
	 * @param array<string, mixed> $input Tool input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_write( array $input ) {
		$op = sanitize_key( (string) ( $input['operation'] ?? '' ) );

		if ( 'update-settings' === $op ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'forbidden', __( 'Updating GSAP settings requires manage_options.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			$settings = EMCP_Tools_GSAP_Assets::update_settings( (array) ( $input['settings'] ?? array() ) );
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			return array( 'settings' => $settings );
		}

		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			return new WP_Error( 'invalid_post_id', __( 'A valid post_id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'emcp-tools' ), array( 'status' => 403 ) );
		}

		$animations = EMCP_Tools_GSAP_Assets::get_post_animations( $post_id );

		if ( 'attach-animation' === $op ) {
			$selector = sanitize_text_field( (string) ( $input['selector'] ?? '' ) );
			if ( '' === $selector ) {
				return new WP_Error( 'missing_selector', __( 'A CSS selector is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			$anim_id = sanitize_key( (string) ( $input['id'] ?? '' ) );
			if ( '' === $anim_id ) {
				$anim_id = 'anim-' . substr( md5( $selector . microtime( true ) ), 0, 8 );
			}
			$entry = array(
				'id'            => $anim_id,
				'selector'      => $selector,
				'duration'      => max( 0.05, min( 10.0, (float) ( $input['duration'] ?? 0.7 ) ) ),
				'delay'         => max( 0.0, min( 10.0, (float) ( $input['delay'] ?? 0.0 ) ) ),
				'ease'          => sanitize_text_field( (string) ( $input['ease'] ?? 'power2.out' ) ),
				'from'          => is_array( $input['from'] ?? null ) ? $input['from'] : array( 'opacity' => 0, 'y' => 24 ),
				'scrollTrigger' => is_array( $input['scrollTrigger'] ?? null ) ? $input['scrollTrigger'] : null,
			);
			$replaced = false;
			foreach ( $animations as $idx => $existing ) {
				if ( ( $existing['id'] ?? '' ) === $anim_id ) {
					$animations[ $idx ] = $entry;
					$replaced           = true;
					break;
				}
			}
			if ( ! $replaced ) {
				$animations[] = $entry;
			}
			if ( ! EMCP_Tools_GSAP_Assets::save_post_animations( $post_id, $animations ) ) {
				return new WP_Error( 'save_failed', __( 'Could not save post animations.', 'emcp-tools' ), array( 'status' => 500 ) );
			}
			return array(
				'post_id'    => $post_id,
				'animation'  => $entry,
				'animations' => $animations,
			);
		}

		if ( 'remove-animation' === $op ) {
			$anim_id = sanitize_key( (string) ( $input['id'] ?? '' ) );
			if ( '' === $anim_id ) {
				return new WP_Error( 'missing_id', __( 'Animation id is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			$filtered = array_values(
				array_filter(
					$animations,
					static fn( array $a ): bool => ( $a['id'] ?? '' ) !== $anim_id
				)
			);
			if ( ! EMCP_Tools_GSAP_Assets::save_post_animations( $post_id, $filtered ) ) {
				return new WP_Error( 'save_failed', __( 'Could not update post animations.', 'emcp-tools' ), array( 'status' => 500 ) );
			}
			return array(
				'post_id'    => $post_id,
				'removed'    => count( $filtered ) < count( $animations ),
				'animations' => $filtered,
			);
		}

		return new WP_Error( 'invalid_operation', __( 'Unsupported GSAP write operation.', 'emcp-tools' ), array( 'status' => 400 ) );
	}
}
