<?php
/**
 * Uncode theme options boundary (rebuilt 3.23.0 fork, minimal slice).
 *
 * Reads Uncode's expanded settings (uncode_settings filter) and the
 * stored option values, and writes option changes type-checked,
 * under lease, through History (type uncode-options), rebuilding
 * Uncode CSS afterwards through its own helper when available.
 *
 * Wireframes preparation and receipts are not rebuilt in this fork
 * slice: prepare-wireframes answers unavailable rather than
 * guessing at placeholder side effects.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-uncode-option-validator.php';

class EMCP_Tools_Uncode_Options {

	const TYPE = 'uncode-options';

	/** Option name holding Uncode theme options (filterable upstream). */
	const OPTION_NAME = 'uncode';

	/** Minimum Uncode / Uncode Core version. */
	const MIN_VERSION = '2.12.8';

	/** Whether Uncode is the active theme at a supported version. */
	public static function supported(): bool {
		if ( function_exists( 'get_template' ) && 'uncode' !== get_template() ) {
			return false;
		}
		$v = self::uncode_version();
		if ( '' === $v ) {
			return function_exists( 'get_template' ) && 'uncode' === get_template();
		}
		return version_compare( $v, self::MIN_VERSION, '>=' );
	}

	/** Uncode version string, or ''. */
	public static function uncode_version(): string {
		if ( defined( 'UNCODE_THEME_VERSION' ) ) {
			return (string) UNCODE_THEME_VERSION;
		}
		if ( defined( 'UNCODE_VERSION' ) ) {
			return (string) UNCODE_VERSION;
		}
		return '';
	}

	/** Expanded settings definitions (id => definition). */
	public static function settings(): array {
		$settings = array();
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'uncode_settings', array() );
			if ( is_array( $filtered ) ) {
				$settings = $filtered;
			}
		}
		// Normalise list-of-settings into an id map when needed.
		$out = array();
		foreach ( $settings as $key => $setting ) {
			if ( ! is_array( $setting ) ) {
				continue;
			}
			$id = isset( $setting['id'] ) ? (string) $setting['id'] : ( is_string( $key ) ? $key : '' );
			if ( '' !== $id ) {
				$out[ $id ] = $setting;
			}
		}
		return $out;
	}

	/** Stored option values (the whole Uncode option array). */
	public static function stored(): array {
		$option_name = self::option_name();
		$v = get_option( $option_name, array() );
		return is_array( $v ) ? $v : array();
	}

	/** Option name (filterable upstream as ot_options_id). */
	public static function option_name(): string {
		if ( function_exists( 'apply_filters' ) ) {
			$name = apply_filters( 'ot_options_id', self::OPTION_NAME );
			if ( is_string( $name ) && '' !== $name ) {
				return $name;
			}
		}
		if ( function_exists( 'ot_options_id' ) ) {
			$name = ot_options_id();
			if ( is_string( $name ) && '' !== $name ) {
				return $name;
			}
		}
		return self::OPTION_NAME;
	}

	/** Option sections present in the settings list. */
	public static function sections(): array {
		$sections = array();
		foreach ( self::settings() as $id => $setting ) {
			$section = isset( $setting['section'] ) ? (string) $setting['section'] : '(general)';
			$sections[ $section ][] = $id;
		}
		return $sections;
	}

	/**
	 * Update theme option values: type-checked, leased, undoable.
	 *
	 * @param array $values Map id => value.
	 * @return array|WP_Error {updated:[ids], values:{...}}
	 */
	public static function update( array $values ) {
		if ( ! self::supported() ) {
			return new WP_Error( 'uncode_unsupported', __( 'Uncode 2.12.8 or later must be the active theme.', 'emcp-tools' ) );
		}
		$settings = self::settings();
		if ( ! $settings ) {
			return new WP_Error( 'uncode_settings_unavailable', __( 'Uncode settings are unavailable in this build.', 'emcp-tools' ) );
		}
		$validated = EMCP_Tools_Uncode_Option_Validator::validate_batch( $settings, $values );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$lease = new EMCP_Tools_Lease();
		$owner = 'emcp-' . getmypid() . '-' . wp_generate_password( 8, false );
		$name  = 'uncode-options';
		if ( ! $lease->acquire( $name, $owner, 120 ) ) {
			return new WP_Error(
				'uncode_busy',
				__( 'Another process is changing Uncode options. Try again in a moment.', 'emcp-tools' ),
				array( 'status' => 409 )
			);
		}

		try {
			$before = self::stored();
			$after  = $before;
			foreach ( $validated as $key => $value ) {
				$after[ $key ] = $value;
			}
			update_option( self::option_name(), $after );

			// Rebuild Uncode CSS through its own helper when present.
			if ( function_exists( 'uncode_create_dynamic_css' ) ) {
				uncode_create_dynamic_css();
			}

			$history_id = '';
			if ( class_exists( 'EMCP_Tools_Change_Log' ) ) {
				$history_id = EMCP_Tools_Change_Log::record( array(
					'domain'   => 'uncode',
					'action'   => 'update-options',
					'target'   => 'uncode:options',
					'summary'  => sprintf(
						/* translators: %s: comma-separated option ids */
						__( 'Updated Uncode options: %s', 'emcp-tools' ),
						implode( ', ', array_keys( $validated ) )
					),
					'rollback' => array(
						'type'   => self::TYPE,
						'before' => $before,
						'keys'   => array_keys( $validated ),
					),
				) );
			}

			return array(
				'updated'    => array_keys( $validated ),
				'values'     => $validated,
				'history_id' => $history_id,
			);
		} finally {
			$lease->release( $name, $owner );
		}
	}

	/** Undo one uncode-options entry (restore the named keys). */
	public static function undo( array $rb, bool $force = false ) {
		if ( ! self::supported() ) {
			return new WP_Error( 'uncode_unsupported', __( 'Uncode must be the active theme to undo.', 'emcp-tools' ) );
		}
		$before = isset( $rb['before'] ) && is_array( $rb['before'] ) ? $rb['before'] : array();
		$keys   = isset( $rb['keys'] ) && is_array( $rb['keys'] ) ? $rb['keys'] : array();
		$option = self::stored();
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( array_key_exists( $key, $before ) ) {
				$option[ $key ] = $before[ $key ];
			} else {
				unset( $option[ $key ] );
			}
		}
		update_option( self::option_name(), $option );
		if ( function_exists( 'uncode_create_dynamic_css' ) ) {
			uncode_create_dynamic_css();
		}
		return true;
	}
}
