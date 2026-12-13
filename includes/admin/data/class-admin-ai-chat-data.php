<?php
/**
 * AI Chat admin screen data builder and settings REST handler.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI Chat admin screen payload and settings endpoints.
 */
final class EMCP_Tools_Admin_AI_Chat_Data {

	/**
	 * Register the AI Chat React screen.
	 */
	public static function register_screen(): void {
		EMCP_Tools_Admin_Screens::register(
			'ai-chat',
			array(
				'script' => 'screen-ai-chat',
				'tabs'   => array( 'ai-chat' ),
				'boot'   => array( __CLASS__, 'payload' ),
			)
		);
	}

	/**
	 * Register admin REST route for saving AI Chat provider settings.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'emcp-tools/v1',
			'/admin/ai-chat/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save_settings' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Build the AI Chat screen boot payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload(): array {
		$provider = class_exists( 'EMCP_Tools_AI_Chat_Settings' )
			? EMCP_Tools_AI_Chat_Settings::get_active_provider()
			: 'openai';
		$model = class_exists( 'EMCP_Tools_AI_Chat_Settings' )
			? EMCP_Tools_AI_Chat_Settings::get_active_model()
			: 'gpt-4o';
		$custom_endpoint = class_exists( 'EMCP_Tools_AI_Chat_Settings' )
			? EMCP_Tools_AI_Chat_Settings::get_custom_endpoint()
			: '';
		$has_key = class_exists( 'EMCP_Tools_AI_Chat_Settings' )
			&& '' !== EMCP_Tools_AI_Chat_Settings::get_api_key();

		$providers = class_exists( 'EMCP_Tools_AI_Providers' )
			? EMCP_Tools_AI_Providers::get_providers()
			: array();

		$suggestions = class_exists( 'EMCP_Tools_AI_Chat_Suggestions' )
			? EMCP_Tools_AI_Chat_Suggestions::for_context( 'admin' )
			: array();

		return array(
			'enabled'        => class_exists( 'EMCP_Tools_AI_Chat_Module' ) ? EMCP_Tools_AI_Chat_Module::is_enabled() : true,
			'provider'       => $provider,
			'model'          => $model,
			'customEndpoint' => $custom_endpoint,
			'hasKey'         => $has_key,
			'providers'      => $providers,
			'suggestions'    => $suggestions,
			'chatEndpoint'   => '/emcp/v1/chat',
		);
	}

	/**
	 * Save AI Chat provider, model, custom endpoint, and optional API key.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$provider = sanitize_key( (string) $request->get_param( 'provider' ) );
		$model    = sanitize_text_field( (string) $request->get_param( 'model' ) );
		$endpoint = esc_url_raw( (string) $request->get_param( 'customEndpoint' ) );
		$api_key  = (string) $request->get_param( 'apiKey' );

		$providers = class_exists( 'EMCP_Tools_AI_Providers' )
			? EMCP_Tools_AI_Providers::get_providers()
			: array();

		if ( '' !== $provider ) {
			if ( ! isset( $providers[ $provider ] ) ) {
				return new WP_Error( 'invalid_provider', __( 'Unknown AI provider.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
			update_option( EMCP_Tools_AI_Chat_Settings::OPTION_PROVIDER, $provider );
		}

		if ( '' !== $model ) {
			update_option( EMCP_Tools_AI_Chat_Settings::OPTION_MODEL, $model );
		}

		if ( $request->has_param( 'customEndpoint' ) ) {
			EMCP_Tools_AI_Chat_Settings::set_custom_endpoint( $endpoint );
		}

		if ( '' !== trim( $api_key ) ) {
			EMCP_Tools_AI_Chat_Settings::set_api_key( trim( $api_key ) );
		} elseif ( (bool) $request->get_param( 'clearKey' ) ) {
			delete_option( EMCP_Tools_AI_Chat_Settings::OPTION_KEY );
		}

		return new WP_REST_Response( self::payload() );
	}
}
