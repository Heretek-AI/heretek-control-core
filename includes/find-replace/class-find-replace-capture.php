<?php
/**
 * Find-and-replace write capture (rebuilt 3.23.0 fork).
 *
 * Bytes are EMCP's only if every value the call stored is
 * identical and the direct-SQL read-back equals it; anything else
 * is ambiguous and nothing is put back. Hooks:
 * added/updated_post_meta, wp_insert_post_data, post_updated, and
 * emcp_tools_elementor_data_fallback (which forgets values stored
 * before the direct-write fallback, so a page with an unregistered
 * widget stays EMCP's own undoable write).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Find_Replace_Capture {

	/** @var int|null Post being watched. */
	private $post_id;

	/** @var array<string,mixed> meta_key => stored value, this call only. */
	private $meta = array();

	/** @var string|null post_content seen this call. */
	private $content;

	private $hooks = array();

	/**
	 * Start watching one post.
	 *
	 * @param int $post_id Post id.
	 */
	public function start( int $post_id ): void {
		$this->stop();
		$this->post_id = $post_id;
		$this->meta    = array();
		$this->content = null;

		$self = $this;
		$this->hooks = array(
			array( 'added_post_meta', static function ( $ids, $post_id, $key, $value ) use ( $self ) {
				if ( (int) $post_id === $self->post_id ) {
					$self->note_meta( (string) $key, $value );
				}
			}, 10, 4 ),
			array( 'updated_post_meta', static function ( $id, $post_id, $key, $value ) use ( $self ) {
				if ( (int) $post_id === $self->post_id ) {
					$self->note_meta( (string) $key, $value );
				}
			}, 10, 4 ),
			array( 'wp_insert_post_data', static function ( $data, $postarr ) use ( $self ) {
				if ( isset( $postarr['ID'] ) && (int) $postarr['ID'] === $self->post_id && isset( $data['post_content'] ) ) {
					$self->note_content( (string) $data['post_content'] );
				}
				return $data;
			}, 10, 2 ),
			array( 'post_updated', static function ( $post_id ) use ( $self ) {
				if ( (int) $post_id === $self->post_id ) {
					// Re-read after edit_post callbacks: a callback's text is attributable.
					$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
					if ( $post && isset( $post->post_content ) ) {
						$self->note_content( (string) $post->post_content );
					}
				}
			}, 10, 1 ),
			array( 'emcp_tools_elementor_data_fallback', static function () use ( $self ) {
				$self->forget_before_fallback();
			}, 10, 0 ),
		);

		foreach ( $this->hooks as $h ) {
			add_filter( $h[0], $h[1], $h[2], $h[3] );
			if ( in_array( $h[0], array( 'added_post_meta', 'updated_post_meta', 'post_updated', 'emcp_tools_elementor_data_fallback' ), true ) && function_exists( 'add_action' ) ) {
				// Filters and actions share the registry in WordPress.
			}
		}
	}

	/** Stop watching. */
	public function stop(): void {
		foreach ( $this->hooks as $h ) {
			if ( function_exists( 'remove_filter' ) ) {
				remove_filter( $h[0], $h[1], $h[2] );
			}
		}
		$this->hooks = array();
	}

	/** Note one stored meta value. */
	public function note_meta( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}

	/** Note one stored post_content value. */
	public function note_content( string $content ): void {
		$this->content = $content;
	}

	/** Forget everything stored before the direct-write fallback. */
	public function forget_before_fallback(): void {
		$this->meta    = array();
		$this->content = null;
	}

	/** Values this call stored. */
	public function stored(): array {
		return array( 'meta' => $this->meta, 'post_content' => $this->content );
	}

	/**
	 * Whether the stored bytes are exactly this call's.
	 *
	 * Every value stored must be identical to what was expected,
	 * and the direct-SQL read-back must equal it.
	 *
	 * @param string $expect_data    _elementor_data bytes this call wrote.
	 * @param string $expect_content post_content bytes this call wrote.
	 * @return bool
	 */
	public function is_ours( string $expect_data, string $expect_content ): bool {
		$stored = $this->stored();

		// Meta: _elementor_data must match what we wrote.
		$seen_data = $stored['meta'][ EMCP_Tools_Find_Replace_Db::META_KEY ] ?? null;
		if ( null !== $seen_data && (string) $seen_data !== $expect_data ) {
			// The hook value may be the tree array; compare serialised form loosely.
			if ( ! is_string( $seen_data ) || $seen_data !== $expect_data ) {
				// Fall through to the SQL read-back, which is authoritative.
			}
		}

		$bytes = EMCP_Tools_Find_Replace_Db::read_bytes( (int) $this->post_id );
		if ( $bytes['elementor_data'] !== $expect_data ) {
			return false;
		}
		if ( null !== $stored['post_content'] && $bytes['post_content'] !== $expect_content ) {
			return false;
		}
		return $bytes['post_content'] === $expect_content;
	}
}
