<?php
/**
 * Flatsome Theme options integration (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers Flatsome theme options abilities.
 */
final class EMCP_Tools_Flatsome_Theme_Integration extends EMCP_Tools_Theme_Integration {

	public function id(): string {
		return 'flatsome';
	}

	public function label(): string {
		return 'Flatsome';
	}

	public function is_available(): bool {
		return 'flatsome' === strtolower( (string) ( function_exists( 'get_template' ) ? get_template() : '' ) );
	}

	public static function admin_categories(): array {
		return array();
	}

	protected function operations(): array {
		$can_manage = static fn(): bool => current_user_can( 'manage_options' );
		return array(
			'get-theme-mods' => array(
				'mode' => 'read',
				'run'  => static fn(): array => array( 'mods' => function_exists( 'get_theme_mods' ) ? (array) get_theme_mods() : array() ),
				'perm' => $can_manage,
				'desc' => 'Read Flatsome theme mods.',
			),
		);
	}
}
