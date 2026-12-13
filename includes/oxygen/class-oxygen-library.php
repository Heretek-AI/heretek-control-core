<?php
/**
 * Oxygen 6 components and template library helper.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-oxygen-library.php';

/**
 * Lists Oxygen 6 templates and reusable components.
 */
final class EMCP_Tools_Oxygen_Library {

	use EMCP_Tools_Oxygen_Library_Trait;

	/**
	 * List Oxygen templates (`oxygen_template`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_templates(): array {
		return self::list_post_type( 'oxygen_template' );
	}

	/**
	 * List Oxygen reusable components (`oxygen_component`).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_components(): array {
		return self::list_post_type( 'oxygen_component' );
	}
}
