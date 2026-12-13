<?php
/**
 * Unit tests for Tier 2 Page Builders, Core Plugins, and Ecosystem Suites.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

require_once EMCP_TOOLS_DIR . 'includes/abilities/class-theme-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-beaver-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-avada-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-flatsome-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-flatsome-theme-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-wpbakery-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-kirki-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-thrive-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-visual-composer-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-flamingo-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-fluentsmtp-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-ultimate-member-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-polylang-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-translatepress-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-tablepress-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/class-funnelkit-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/funnelkit/class-funnelkit-write.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/funnelkit/class-funnelkit-automations.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/tutor/class-tutor-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/lifterlms/class-lifterlms-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/tec/class-tec-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/fluentcrm/class-fluentcrm-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/mailpoet/class-mailpoet-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/crocoblock/jetengine/class-jetengine-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/crocoblock/jetengine/class-jetengine-data-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/crocoblock/smart-filters/class-smart-filters-integration.php';
require_once EMCP_TOOLS_DIR . 'includes/page-text/class-page-text-history.php';
require_once EMCP_TOOLS_DIR . 'includes/page-text/class-page-text-writer.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/polylang/class-polylang-history.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/polylang/class-polylang-sync-guard.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/translatepress/class-translatepress-history.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/translatepress/class-translatepress-render-guard.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/funnelkit/class-funnelkit-history.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/flamingo/class-flamingo-writer.php';
require_once EMCP_TOOLS_DIR . 'includes/abilities/ultimate-member/class-ultimate-member-writer.php';
require_once EMCP_TOOLS_DIR . 'includes/flatsome/class-flatsome-writer.php';
require_once EMCP_TOOLS_DIR . 'includes/wpbakery/class-wpbakery-history.php';

/**
 * Tier 2 Builders, Core Plugins, and Ecosystem Suites tests.
 */
final class Tier2AndEcosystemIntegrationsTest extends TestCase {

	public function test_tier2_page_builders_expose_abilities_and_catalog(): void {
		$builders = array(
			EMCP_Tools_Beaver_Integration::class          => 'beaver',
			EMCP_Tools_Avada_Integration::class           => 'avada',
			EMCP_Tools_Flatsome_Integration::class        => 'flatsome',
			EMCP_Tools_WPBakery_Integration::class        => 'wpbakery',
			EMCP_Tools_Kirki_Integration::class           => 'kirki',
			EMCP_Tools_Thrive_Integration::class          => 'thrive',
			EMCP_Tools_Visual_Composer_Integration::class => 'visual-composer',
		);

		foreach ( $builders as $class => $slug ) {
			$instance = new $class();
			$this->assertSame(
				array( 'emcp-tools/' . $slug . '-read', 'emcp-tools/' . $slug . '-write' ),
				$instance->get_ability_names()
			);
			$ctx = $instance->execute_read( array( 'operation' => 'get-context' ) );
			$this->assertArrayHasKey( 'supported', $ctx );
			$this->assertArrayHasKey( 'min_version', $ctx );
			$this->assertArrayHasKey( $slug, $class::admin_categories() );
		}
	}

	public function test_plugin_and_ecosystem_integrations_setup_payloads(): void {
		$plugins = array(
			EMCP_Tools_Flamingo_Integration::class        => 'flamingo',
			EMCP_Tools_Fluentsmtp_Integration::class      => 'fluentsmtp',
			EMCP_Tools_Ultimate_Member_Integration::class => 'ultimate-member',
			EMCP_Tools_Polylang_Integration::class        => 'polylang',
			EMCP_Tools_TranslatePress_Integration::class  => 'translatepress',
			EMCP_Tools_TablePress_Integration::class      => 'tablepress',
			EMCP_Tools_FunnelKit_Integration::class       => 'funnelkit',
			EMCP_Tools_FunnelKit_Automations::class       => 'funnelkit-automations',
			EMCP_Tools_Tutor_Integration::class           => 'tutor',
			EMCP_Tools_LifterLMS_Integration::class       => 'lifterlms',
			EMCP_Tools_TEC_Integration::class             => 'tec',
			EMCP_Tools_FluentCRM_Integration::class       => 'fluentcrm',
			EMCP_Tools_MailPoet_Integration::class        => 'mailpoet',
			EMCP_Tools_JetEngine_Integration::class       => 'jetengine',
			EMCP_Tools_JetEngine_Data_Integration::class  => 'jetengine-data',
			EMCP_Tools_Smart_Filters_Integration::class   => 'jet-smart-filters',
		);

		foreach ( $plugins as $class => $slug ) {
			$instance = new $class();
			$setup    = $instance->execute_read( array( 'operation' => 'get-setup' ) );
			$this->assertSame( $slug, $setup['plugin'] );
			$this->assertArrayHasKey( 'active', $setup );
		}
	}

	public function test_runtime_boot_contracts_exist_on_all_wired_classes(): void {
		$boot_classes = array(
			EMCP_Tools_Flatsome_Writer::class,
			EMCP_Tools_WPBakery_History::class,
			EMCP_Tools_Ultimate_Member_Writer::class,
			EMCP_Tools_Flamingo_Writer::class,
			EMCP_Tools_FunnelKit_History::class,
			EMCP_Tools_Page_Text_History::class,
			EMCP_Tools_Polylang_History::class,
			EMCP_Tools_Polylang_Sync_Guard::class,
			EMCP_Tools_Translatepress_History::class,
			EMCP_Tools_Translatepress_Render_Guard::class,
		);

		foreach ( $boot_classes as $class ) {
			$this->assertTrue( method_exists( $class, 'boot' ), "Missing boot() on {$class}" );
		}
		$this->assertTrue( class_exists( 'EMCP_Tools_JetSmartFilters_Integration' ) );
	}
}
