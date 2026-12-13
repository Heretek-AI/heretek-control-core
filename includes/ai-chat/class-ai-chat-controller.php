<?php
/**
 * AI Chat REST API Controller.
 *
 * @package EMCP_Tools
 * @since   3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EMCP_Tools_AI_Chat_Controller {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		// True kill switch: the module owns the chat surface, so an inactive AI
		// Chat module exposes no /emcp/v1/chat route (checked here at
		// rest_api_init time, after the module registry has booted).
		if ( ! class_exists( 'EMCP_Tools_AI_Chat_Module' ) || ! EMCP_Tools_AI_Chat_Module::is_enabled() ) {
			return;
		}
		if ( class_exists( 'EMCP_Tools_Admin_AI_Chat_Data' ) ) {
			EMCP_Tools_Admin_AI_Chat_Data::register_routes();
		}
		register_rest_route(
			'emcp/v1',
			'/chat',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_chat' ),
				'permission_callback' => static function (): bool { return current_user_can( 'edit_posts' ); },
			)
		);
	}

	public static function handle_chat( WP_REST_Request $request ) {
		$messages = (array) $request->get_param( 'messages' );
		if ( empty( $messages ) ) {
			return new WP_Error( 'missing_messages', __( 'Messages array required.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		$provider_key = EMCP_Tools_AI_Chat_Settings::get_active_provider();
		$api_key      = EMCP_Tools_AI_Chat_Settings::get_api_key();
		$model        = EMCP_Tools_AI_Chat_Settings::get_active_model();

		$providers = EMCP_Tools_AI_Providers::get_providers();
		if ( ! isset( $providers[ $provider_key ] ) ) {
			return new WP_Error( 'invalid_provider', __( 'Provider not configured.', 'emcp-tools' ), array( 'status' => 400 ) );
		}

		if ( 'custom' === $provider_key ) {
			$endpoint = EMCP_Tools_AI_Chat_Settings::get_custom_endpoint();
			if ( empty( $endpoint ) ) {
				return new WP_Error( 'missing_endpoint', __( 'Custom endpoint URL is required.', 'emcp-tools' ), array( 'status' => 400 ) );
			}
		} else {
			$endpoint = $providers[ $provider_key ]['endpoint'];
		}

		$system_prompt = EMCP_Tools_AI_Chat_Prompt::build();
		if ( 'anthropic' === $provider_key ) {
			$anthropic_messages = array_values(
				array_filter(
					$messages,
					static function ( $msg ): bool {
						return is_array( $msg ) && in_array( (string) ( $msg['role'] ?? '' ), array( 'user', 'assistant' ), true );
					}
				)
			);
			$payload = array(
				'model'      => $model,
				'max_tokens' => 4096,
				'system'     => $system_prompt,
				'messages'   => $anthropic_messages,
			);
		} else {
			$payload = array(
				'model'    => $model,
				'messages' => array_merge(
					array( array( 'role' => 'system', 'content' => $system_prompt ) ),
					$messages
				),
			);
		}

		$headers = array(
			'Content-Type' => 'application/json',
		);
		if ( 'anthropic' === $provider_key ) {
			$headers['x-api-key'] = $api_key;
			$headers['anthropic-version'] = '2023-06-01';
		} elseif ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$body     = json_decode( $raw_body, true );

		if ( $code >= 400 ) {
			$err_msg = '';
			if ( is_array( $body ) ) {
				if ( ! empty( $body['error']['message'] ) ) {
					$err_msg = (string) $body['error']['message'];
				} elseif ( ! empty( $body['message'] ) ) {
					$err_msg = (string) $body['message'];
				}
			}
			if ( '' === $err_msg ) {
				$err_msg = sprintf( __( 'AI endpoint returned HTTP %d: %s', 'emcp-tools' ), $code, substr( strip_tags( $raw_body ), 0, 200 ) );
			}
			return new WP_Error( 'api_error', $err_msg, array( 'status' => $code ) );
		}

		return rest_ensure_response( $body );
	}
}

EMCP_Tools_AI_Chat_Controller::init();
