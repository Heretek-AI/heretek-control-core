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
			if (isset( $setting['id'] )) {
                $id = (string) $setting['id'];
            } elseif (is_string( $key )) {
                $id = $key;
            } else {
                $id = '';
            }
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
			if ( $after !== $before ) {
				update_option( self::option_name(), $after );
				if ( function_exists( 'wp_cache_delete' ) ) {
					wp_cache_delete( self::option_name(), 'options' );
				}
				$persisted = self::stored();
				foreach ( $validated as $key => $value ) {
					if ( ! array_key_exists( $key, $persisted ) || $persisted[ $key ] !== $value ) {
						return new WP_Error( 'uncode_persist_failed', __( 'Could not persist Uncode options.', 'emcp-tools' ) );
					}
				}
			}

			// Rebuild Uncode CSS through its own helper when present.
			if ( function_exists( 'uncode_create_dynamic_css' ) ) {
				uncode_create_dynamic_css();
			}

			$after_subset = array();
			foreach ( array_keys( $validated ) as $key ) {
				$after_subset[ $key ] = array( 'exists' => array_key_exists( $key, $after ), 'value' => $after[ $key ] ?? null );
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
						'after'  => $after_subset,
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
		$after  = isset( $rb['after'] ) && is_array( $rb['after'] ) ? $rb['after'] : null;
		$keys   = isset( $rb['keys'] ) && is_array( $rb['keys'] ) ? $rb['keys'] : array();

		$lease = class_exists( 'EMCP_Tools_Lease' ) && isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ? new EMCP_Tools_Lease() : null;
		$owner = 'emcp-undo-' . getmypid() . '-' . ( function_exists( 'wp_generate_password' ) ? wp_generate_password( 8, false ) : 'lock' );
		$name  = 'uncode-options';
		if ( $lease && ! $lease->acquire( $name, $owner, 120 ) ) {
			return new WP_Error( 'uncode_busy', __( 'Another process is changing Uncode options. Try again in a moment.', 'emcp-tools' ), array( 'status' => 409 ) );
		}

		try {
			$option = self::stored();
			if ( ! $force && null !== $after ) {
				foreach ( $keys as $key ) {
					$key      = (string) $key;
					$expected = $after[ $key ] ?? null;
					if ( is_array( $expected ) ) {
						$now_exists = array_key_exists( $key, $option );
						$now_val    = $now_exists ? $option[ $key ] : null;
						if ( $now_exists !== ! empty( $expected['exists'] ) || ( $now_exists && $now_val !== ( $expected['value'] ?? null ) ) ) {
							return new WP_Error( 'conflict', __( 'Uncode options changed since the edit. Pass force to overwrite anyway.', 'emcp-tools' ) );
						}
					}
				}
			}

			$target = $option;
			foreach ( $keys as $key ) {
				$key = (string) $key;
				if ( array_key_exists( $key, $before ) ) {
					$target[ $key ] = $before[ $key ];
				} else {
					unset( $target[ $key ] );
				}
			}
			if ( $target !== $option ) {
				update_option( self::option_name(), $target );
				if ( function_exists( 'wp_cache_delete' ) ) {
					wp_cache_delete( self::option_name(), 'options' );
				}
				$persisted = self::stored();
				foreach ( $keys as $key ) {
					$key = (string) $key;
					if ( array_key_exists( $key, $before ) ) {
						if ( ! array_key_exists( $key, $persisted ) || $persisted[ $key ] !== $before[ $key ] ) {
							return new WP_Error( 'rollback_failed', __( 'Could not restore Uncode options.', 'emcp-tools' ) );
						}
					} elseif ( array_key_exists( $key, $persisted ) ) {
						return new WP_Error( 'rollback_failed', __( 'Could not restore Uncode options.', 'emcp-tools' ) );
					}
				}
			}
			if ( function_exists( 'uncode_create_dynamic_css' ) ) {
				uncode_create_dynamic_css();
			}
			return true;
		} finally {
			if ( $lease ) {
				$lease->release( $name, $owner );
			}
		}
	}
}
