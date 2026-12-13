<?php
/**
 * Divi Theme Builder & Library helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/abilities/class-builder-integration-base.php';

/**
 * Lists Divi Theme Builder templates and Divi Library layouts.
 */
final class EMCP_Tools_Divi_Theme_Builder {

	public static function list_templates(): array {
		return EMCP_Tools_Builder_Integration_Base::list_posts_summary( 'et_template' );
	}

	public static function list_library(): array {
		return EMCP_Tools_Builder_Integration_Base::list_posts_summary( 'et_pb_layout' );
	}
}
