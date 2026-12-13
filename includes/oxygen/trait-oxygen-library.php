<?php
/**
 * Oxygen 6 reusable components/library trait.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/abilities/class-builder-integration-base.php';

/**
 * Shared component listing helpers for Oxygen 6 library.
 */
trait EMCP_Tools_Oxygen_Library_Trait {

	protected static function list_post_type( string $post_type ): array {
		return EMCP_Tools_Builder_Integration_Base::list_posts_summary( $post_type );
	}
}
