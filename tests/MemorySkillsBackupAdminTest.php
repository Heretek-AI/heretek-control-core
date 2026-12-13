<?php
/**
 * Unit tests for unlocked Memory, Skills, and Backup admin screens and data builders.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

require_once EMCP_TOOLS_DIR . 'includes/admin/class-admin-screens.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-controller.php';
require_once EMCP_TOOLS_DIR . 'includes/skills/class-custom-skills.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-memory-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-memory.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-skills-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-custom-skills-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-skills.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-backup-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-backup.php';

/**
 * Memory, Skills, and Backup admin unlock tests.
 */
final class MemorySkillsBackupAdminTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		delete_option( EMCP_Tools_Custom_Skills::OPTION_KEY );
	}

	public function test_custom_skills_crud_and_catalog_filter_merge(): void {
		$saved = EMCP_Tools_Custom_Skills::save(
			array(
				'slug'        => 'brand-voice',
				'name'        => 'Brand Voice',
				'description' => 'Keep copy concise.',
				'content'     => '# Brand Voice',
			)
		);

		$this->assertIsArray( $saved );
		$this->assertSame( 'brand-voice', $saved['slug'] );
		$this->assertSame( 'Brand Voice', $saved['name'] );

		$fetched = EMCP_Tools_Custom_Skills::get( 'brand-voice' );
		$this->assertNotNull( $fetched );
		$this->assertSame( '# Brand Voice', $fetched['content'] );

		$all = EMCP_Tools_Custom_Skills::all();
		$this->assertArrayHasKey( 'brand-voice', $all );

		$merged = EMCP_Tools_Custom_Skills::filter_skill_sources(
			array(
				'bundled-one' => array(
					'slug'        => 'bundled-one',
					'name'        => 'Bundled One',
					'description' => 'Bundled',
				),
			)
		);
		$this->assertArrayHasKey( 'bundled-one', $merged );
		$this->assertArrayHasKey( 'custom/brand-voice', $merged );

		$this->assertTrue( EMCP_Tools_Custom_Skills::delete( 'custom/brand-voice' ) );
		$this->assertNull( EMCP_Tools_Custom_Skills::get( 'custom/brand-voice' ) );
		$this->assertFalse( EMCP_Tools_Custom_Skills::delete( 'custom/brand-voice' ) );
	}

	public function test_admin_data_payloads_have_expected_keys(): void {
		$memory = EMCP_Tools_Admin_Memory_Data::payload();
		$this->assertArrayHasKey( 'items', $memory );
		$this->assertArrayHasKey( 'counts', $memory );
		$this->assertArrayHasKey( 'types', $memory );
		$this->assertArrayHasKey( 'settings', $memory );

		$skills = EMCP_Tools_Admin_Skills_Data::payload();
		$this->assertArrayHasKey( 'bundled', $skills );
		$this->assertArrayHasKey( 'custom', $skills );
		$this->assertArrayHasKey( 'downloadUrl', $skills );

		$custom_skills = EMCP_Tools_Admin_Custom_Skills_Data::payload();
		$this->assertArrayHasKey( 'items', $custom_skills );

		$backup = EMCP_Tools_Admin_Backup_Data::payload();
		$this->assertArrayHasKey( 'archives', $backup );
		$this->assertArrayHasKey( 'targets', $backup );
		$this->assertArrayHasKey( 'restoreLog', $backup );
		$this->assertArrayHasKey( 'backupDir', $backup );
	}

	public function test_screen_registrations_unlock_tabs(): void {
		EMCP_Tools_Admin_REST_Memory::register_screen();
		EMCP_Tools_Admin_REST_Skills::register_screen();
		EMCP_Tools_Admin_REST_Backup::register_screen();

		$this->assertSame( 'memory', EMCP_Tools_Admin_Screens::screen_for_tab( 'memory' ) );
		$this->assertSame( 'skills', EMCP_Tools_Admin_Screens::screen_for_tab( 'skills' ) );
		$this->assertSame( 'skills', EMCP_Tools_Admin_Screens::screen_for_tab( 'skills:custom' ) );
		$this->assertSame( 'backup', EMCP_Tools_Admin_Screens::screen_for_tab( 'migrate' ) );
	}
}
