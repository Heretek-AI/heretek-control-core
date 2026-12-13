<?php
/**
 * Rank Math SEO integration (Pro) — rankmath-read / rankmath-write.
 *
 * @package EMCP_Tools
 * @since   3.5.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once dirname( __FILE__ ) . '/class-rankmath-redirects.php';

class EMCP_Tools_RankMath_Integration extends EMCP_Tools_SEO_Integration {

	private const STR_MISSING_ID = 'missing_id';
    private const STR_POST_ID_REQUIRED = 'post_id required';
    private const STR_RANK_MATH_TITLE = 'rank_math_title';
    private const STR_DESCRIPTION = 'description';
    private const STR_RANK_MATH_DESCRIPTION = 'rank_math_description';
    private const STR_FOCUS_KEYWORD = 'focus_keyword';
    use EMCP_Tools_RankMath_Redirects_Trait;

	public function id(): string { return 'rankmath'; }
	public function label(): string { return 'Rank Math'; }
	public function is_active(): bool { return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ); }

	protected function operations(): array {
		$edit_posts = static function (): bool { return current_user_can( 'edit_posts' ); };
		$manage     = static function (): bool { return current_user_can( 'manage_options' ); };
		return array(
			'get-post-seo'    => array( 'mode' => 'read', 'run' => array( $this, 'op_get_post_seo' ), 'perm' => $edit_posts, 'desc' => 'Get Rank Math SEO metadata.' ),
			'update-post-seo' => array( 'mode' => 'write', 'run' => array( $this, 'op_update_post_seo' ), 'perm' => $edit_posts, 'desc' => 'Update Rank Math SEO metadata.' ),
			'get-term-seo'    => array( 'mode' => 'read', 'run' => array( $this, 'op_get_term_seo' ), 'perm' => $edit_posts, 'desc' => 'Get Rank Math term SEO metadata.' ),
			'update-term-seo' => array( 'mode' => 'write', 'run' => array( $this, 'op_update_term_seo' ), 'perm' => $edit_posts, 'desc' => 'Update Rank Math term SEO metadata.' ),
			'get-schema'            => array( 'mode' => 'read', 'run' => array( $this, 'op_get_schema' ), 'perm' => $edit_posts, 'desc' => 'Get the Rank Math schema attached to a post.' ),
			'get-settings'          => array( 'mode' => 'read', 'run' => array( $this, 'op_get_settings' ), 'perm' => $manage, 'desc' => 'Stored Rank Math titles and robots defaults (local only).' ),
			'list-redirects'        => array( 'mode' => 'read', 'run' => array( $this, 'rm_op_list_redirects' ), 'perm' => $manage, 'desc' => 'List Rank Math redirects.' ),
			'get-redirect'          => array( 'mode' => 'read', 'run' => array( $this, 'rm_op_get_redirect' ), 'perm' => $manage, 'desc' => 'Read one Rank Math redirect by id.' ),
			'get-post-type-robots'  => array( 'mode' => 'read', 'run' => array( $this, 'rm_op_get_post_type_robots' ), 'perm' => $manage, 'desc' => 'Robots defaults for one post type.' ),
			'create-redirect'       => array( 'mode' => 'write', 'run' => array( $this, 'rm_op_create_redirect' ), 'perm' => $manage, 'desc' => 'Create a redirect (301, 302, 307, 410 or 451). Undoable.' ),
			'update-redirect'       => array( 'mode' => 'write', 'run' => array( $this, 'rm_op_update_redirect' ), 'perm' => $manage, 'desc' => 'Update a redirect. Undoable.' ),
			'delete-redirect'       => array( 'mode' => 'write', 'run' => array( $this, 'rm_op_delete_redirect' ), 'perm' => $manage, 'desc' => 'Trash a redirect; permanent:true plus confirm:true deletes it. Undoable.' ),
			'set-post-type-robots'  => array( 'mode' => 'write', 'run' => array( $this, 'rm_op_set_post_type_robots' ), 'perm' => $manage, 'desc' => 'Set robots defaults for a post type. Undoable.' ),
		);
	}

	public function op_get_post_seo( array $args ) {
		$id = (int) ( $args['post_id'] ?? 0 );
		if ( ! $id ) { return new WP_Error( self::STR_MISSING_ID, self::STR_POST_ID_REQUIRED ); }
		return array(
			'post_id'       => $id,
			'title'         => (string) get_post_meta( $id, self::STR_RANK_MATH_TITLE, true ),
			self::STR_DESCRIPTION   => (string) get_post_meta( $id, self::STR_RANK_MATH_DESCRIPTION, true ),
			self::STR_FOCUS_KEYWORD => (string) get_post_meta( $id, 'rank_math_focus_keyword', true ),
			'canonical'     => (string) get_post_meta( $id, 'rank_math_canonical_url', true ),
			'robots'        => (array) get_post_meta( $id, 'rank_math_robots', true ),
		);
	}

	public function op_update_post_seo( array $args ) {
		$id = (int) ( $args['post_id'] ?? 0 );
		if ( ! $id ) { return new WP_Error( self::STR_MISSING_ID, self::STR_POST_ID_REQUIRED ); }
		if ( isset( $args['title'] ) ) { update_post_meta( $id, self::STR_RANK_MATH_TITLE, sanitize_text_field( $args['title'] ) ); }
		if ( isset( $args[self::STR_DESCRIPTION] ) ) { update_post_meta( $id, self::STR_RANK_MATH_DESCRIPTION, sanitize_textarea_field( $args[self::STR_DESCRIPTION] ) ); }
		if ( isset( $args[self::STR_FOCUS_KEYWORD] ) ) { update_post_meta( $id, 'rank_math_focus_keyword', sanitize_text_field( $args[self::STR_FOCUS_KEYWORD] ) ); }
		if ( isset( $args['canonical'] ) ) { update_post_meta( $id, 'rank_math_canonical_url', esc_url_raw( $args['canonical'] ) ); }
		return array( 'success' => true, 'post_id' => $id );
	}

	public function op_get_term_seo( array $args ) {
		$id = (int) ( $args['term_id'] ?? 0 );
		if ( ! $id ) { return new WP_Error( self::STR_MISSING_ID, 'term_id required' ); }
		return array(
			'term_id'     => $id,
			'title'       => (string) get_term_meta( $id, self::STR_RANK_MATH_TITLE, true ),
			self::STR_DESCRIPTION => (string) get_term_meta( $id, self::STR_RANK_MATH_DESCRIPTION, true ),
		);
	}

	public function op_update_term_seo( array $args ) {
		$id = (int) ( $args['term_id'] ?? 0 );
		if ( ! $id ) { return new WP_Error( self::STR_MISSING_ID, 'term_id required' ); }
		if ( isset( $args['title'] ) ) { update_term_meta( $id, self::STR_RANK_MATH_TITLE, sanitize_text_field( $args['title'] ) ); }
		if ( isset( $args[self::STR_DESCRIPTION] ) ) { update_term_meta( $id, self::STR_RANK_MATH_DESCRIPTION, sanitize_textarea_field( $args[self::STR_DESCRIPTION] ) ); }
		return array( 'success' => true, 'term_id' => $id );
	}

	public function op_get_schema( array $args ) {
		$id = (int) ( $args['post_id'] ?? 0 );
		if ( ! $id ) { return new WP_Error( self::STR_MISSING_ID, self::STR_POST_ID_REQUIRED ); }
		$all     = get_post_meta( $id );
		$schemas = array();
		if ( is_array( $all ) ) {
			foreach ( $all as $key => $vals ) {
				if ( 0 === strpos( (string) $key, 'rank_math_schema_' ) && ! empty( $vals ) ) {
					$raw = is_array( $vals ) ? $vals[0] : $vals;
					$schemas[ (string) $key ] = function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $raw ) : $raw;
				}
			}
		}
		if ( empty( $schemas ) ) {
			$legacy = get_post_meta( $id, 'rank_math_schema', true );
			if ( '' !== $legacy && array() !== $legacy ) {
				$schemas['rank_math_schema'] = $legacy;
			}
		}
		return array(
			'post_id' => $id,
			'schema'  => empty( $schemas ) ? null : $schemas,
		);
	}

	public function op_get_settings( array $args ) {
		$titles = get_option( 'rank-math-options-titles', array() );
		return array(
			'titles' => is_array( $titles ) ? $titles : array(),
		);
	}
}
