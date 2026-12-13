<?php
/**
 * Breakdance page tree helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/abilities/class-builder-integration-base.php';

/**
 * Reads and updates Breakdance `_breakdance_data` trees.
 */
final class EMCP_Tools_Breakdance_Tree {

	const META_DATA = '_breakdance_data';

	public static function get_tree( int $post_id ): array {
		return EMCP_Tools_Builder_Integration_Base::read_json_meta( $post_id, self::META_DATA );
	}

	public static function save_tree( int $post_id, array $tree ) {
		return EMCP_Tools_Builder_Integration_Base::save_json_meta( $post_id, self::META_DATA, $tree );
	}
}
