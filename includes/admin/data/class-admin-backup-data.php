<?php
/**
 * Backup & Migrate admin screen data builder.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backup & Migrate boot payload.
 */
final class EMCP_Tools_Admin_Backup_Data {

	/**
	 * Build the Backup & Migrate screen payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$archives = class_exists( 'EMCP_Tools_Packager' ) ? EMCP_Tools_Packager::list_archives() : array();
		$targets  = class_exists( 'EMCP_Tools_Migrate_Targets' ) ? EMCP_Tools_Migrate_Targets::list_for_admin() : array();
		$log      = class_exists( 'EMCP_Tools_Restore_Engine' ) ? EMCP_Tools_Restore_Engine::get_log() : array();
		$dir      = class_exists( 'EMCP_Tools_Packager' ) ? EMCP_Tools_Packager::backup_dir() : '';

		return array(
			'archives'   => array_values( $archives ),
			'targets'    => array_values( $targets ),
			'restoreLog' => array_slice( array_values( $log ), 0, 20 ),
			'backupDir'  => $dir,
		);
	}
}
