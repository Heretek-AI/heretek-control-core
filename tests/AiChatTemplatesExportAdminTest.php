<?php
/**
 * Unit tests for AI Chat, Templates, and Sandbox Export admin screens and exporter.
 *
 * @package EMCP_Tools
 */

use PHPUnit\Framework\TestCase;

require_once EMCP_TOOLS_DIR . 'includes/admin/class-admin-screens.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-controller.php';
require_once EMCP_TOOLS_DIR . 'includes/ai-chat/class-ai-chat-suggestions.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-ai-chat-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/class-pro-templates.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-templates-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-templates.php';
require_once EMCP_TOOLS_DIR . 'includes/export/class-plugin-exporter.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/data/class-admin-sandbox-export-data.php';
require_once EMCP_TOOLS_DIR . 'includes/admin/rest/class-admin-rest-sandbox-export.php';

/**
 * AI Chat, Templates, and Sandbox Export tests.
 */
final class AiChatTemplatesExportAdminTest extends TestCase {

	public function test_ai_chat_suggestions_and_payload(): void {
		$admin     = EMCP_Tools_AI_Chat_Suggestions::for_context( 'admin' );
		$elementor = EMCP_Tools_AI_Chat_Suggestions::for_context( 'elementor' );
		$gutenberg = EMCP_Tools_AI_Chat_Suggestions::for_context( 'gutenberg' );

		$this->assertNotEmpty( $admin );
		$this->assertGreaterThan( count( $admin ), count( $elementor ) );
		$this->assertGreaterThan( count( $admin ), count( $gutenberg ) );

		$payload = EMCP_Tools_Admin_AI_Chat_Data::payload();
		$this->assertArrayHasKey( 'provider', $payload );
		$this->assertArrayHasKey( 'model', $payload );
		$this->assertArrayHasKey( 'hasKey', $payload );
		$this->assertArrayHasKey( 'suggestions', $payload );
		$this->assertArrayHasKey( 'chatEndpoint', $payload );
		$this->assertArrayNotHasKey( 'apiKey', $payload );
	}

	public function test_templates_data_payload(): void {
		$data    = new EMCP_Tools_Admin_Templates_Data();
		$payload = $data->payload();

		$this->assertArrayHasKey( 'items', $payload );
		$this->assertArrayHasKey( 'categories', $payload );
		$this->assertArrayHasKey( 'total', $payload );
		$this->assertArrayHasKey( 'page', $payload );
		$this->assertArrayHasKey( 'pages', $payload );
	}

	public function test_plugin_exporter_bootstrap_dormancy_and_secret_redaction(): void {
		$php = EMCP_Tools_Plugin_Exporter::build_bootstrap_php(
			'My Exported Suite',
			'my-exported-suite',
			array(
				array(
					'id'    => 10,
					'kind'  => 'widget',
					'slug'  => 'hero-card',
					'title' => 'Hero Card',
				),
				array(
					'id'    => 11,
					'kind'  => 'widget',
					'slug'  => 'hero-card',
					'title' => 'Hero Card!',
				),
			)
		);

		$this->assertStringContainsString( 'Plugin Name: My Exported Suite', $php );
		$this->assertStringContainsString( "defined( 'EMCP_TOOLS_VERSION' )", $php );
		$this->assertStringContainsString( 'widget-10-hero-card.php', $php );
		$this->assertStringContainsString( 'widget-11-hero-card.php', $php );

		$redacted = EMCP_Tools_Plugin_Exporter::strip_secrets(
			"\$k = get_option('emcp_ai_chat_key_enc'); \$api_key = 'sk-1234567890abcdef';"
		);
		$this->assertStringContainsString( '$api_key = \'\';', $redacted );
		$this->assertStringNotContainsString( 'sk-1234567890abcdef', $redacted );
		$this->assertStringNotContainsString( 'emcp_ai_chat_key_enc', $redacted );

		$export_payload = EMCP_Tools_Admin_Sandbox_Export_Data::payload();
		$this->assertArrayHasKey( 'items', $export_payload );
		$this->assertArrayHasKey( 'counts', $export_payload );
		$this->assertArrayHasKey( 'zipAvailable', $export_payload );
	}

	public function test_screen_registrations_unlock_remaining_tabs(): void {
		EMCP_Tools_Admin_AI_Chat_Data::register_screen();
		EMCP_Tools_Admin_REST_Templates::register_screen();
		EMCP_Tools_Admin_REST_Sandbox_Export::register_screen();

		$this->assertSame( 'ai-chat', EMCP_Tools_Admin_Screens::screen_for_tab( 'ai-chat' ) );
		$this->assertSame( 'templates', EMCP_Tools_Admin_Screens::screen_for_tab( 'templates' ) );
		$this->assertSame( 'sandbox-export', EMCP_Tools_Admin_Screens::screen_for_tab( 'widgets:export' ) );
	}
}
