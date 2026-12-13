<?php
/**
 * Uncode theme option validator (rebuilt 3.23.0 fork, pure).
 *
 * Type-checks option values against their declared setting type
 * before anything is written: colors, numbers with bounds, selects
 * from the setting's own choices, booleans, and text widths. A
 * value outside its type is refused with the expected shape named.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Uncode_Option_Validator {

	private const STR_OPTION_TYPE_MISMATCH = 'option_type_mismatch';
    /**
	 * Validate one value against a setting definition.
	 *
	 * @param array $setting {type, choices?, min?, max?, default?}.
	 * @param mixed $value   Candidate value.
	 * @return true|WP_Error
	 */
	public static function validate( array $setting, $value ) {
		$type = isset( $setting['type'] ) ? (string) $setting['type'] : 'text';

		switch ( $type ) {
			case 'color':
				return self::validate_color( $value );

			case 'number':
			case 'slider':
				if ( ! is_numeric( $value ) ) {
					return new WP_Error( self::STR_OPTION_TYPE_MISMATCH, __( 'This option expects a number.', 'emcp-tools' ) );
				}
				$num = $value + 0;
				if ( isset( $setting['min'] ) && is_numeric( $setting['min'] ) && $num < $setting['min'] ) {
					return new WP_Error(
						'option_out_of_range',
						sprintf(
							/* translators: %s: minimum */
							__( 'This option is at least %s.', 'emcp-tools' ),
							(string) $setting['min']
						)
					);
				}
				if ( isset( $setting['max'] ) && is_numeric( $setting['max'] ) && $num > $setting['max'] ) {
					return new WP_Error(
						'option_out_of_range',
						sprintf(
							/* translators: %s: maximum */
							__( 'This option is at most %s.', 'emcp-tools' ),
							(string) $setting['max']
						)
					);
				}
				return true;

			case 'select':
			case 'radio':
			case 'radio-image':
				$choices = isset( $setting['choices'] ) && is_array( $setting['choices'] ) ? $setting['choices'] : array();
				if ( $choices && ! array_key_exists( (string) $value, $choices ) ) {
					return new WP_Error(
						'option_choice_unknown',
						sprintf(
							/* translators: %s: allowed choices */
							__( 'This option accepts only: %s.', 'emcp-tools' ),
							implode( ', ', array_map( 'strval', array_keys( $choices ) ) )
						)
					);
				}
				return true;

			case 'checkbox':
			case 'switch':
				if ( ! is_bool( $value ) && ! in_array( $value, array( 0, 1, '0', '1' ), true ) ) {
					return new WP_Error( self::STR_OPTION_TYPE_MISMATCH, __( 'This option expects a boolean.', 'emcp-tools' ) );
				}
				return true;

			case 'textarea':
			case 'text':
			case 'typography':
			default:
				if ( null !== $value && ! is_string( $value ) && ! is_numeric( $value ) ) {
					return new WP_Error( self::STR_OPTION_TYPE_MISMATCH, __( 'This option expects text.', 'emcp-tools' ) );
				}
				return true;
		}
	}

	/** Validate a colour value (#rgb, #rrggbb, rgb(), rgba(), var(--slug), or empty). */
	public static function validate_color( $value ) {
		if ( null === $value || '' === $value ) {
			return true;
		}
		if ( ! is_string( $value ) ) {
			return new WP_Error( 'option_color_invalid', __( 'This colour option expects a string.', 'emcp-tools' ) );
		}
		$v = trim( $value );
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v ) ) {
			return true;
		}
		if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/', $v ) ) {
			return true;
		}
		if ( preg_match( '/^var\(--[a-zA-Z0-9-]+\)$/', $v ) ) {
			return true;
		}
		if ( preg_match( '/^[a-zA-Z]+$/', $v ) ) {
			return true; // Named colour.
		}
		return new WP_Error( 'option_color_invalid', __( 'Colours must be #rgb, #rrggbb, rgb(), rgba() or var(--slug).', 'emcp-tools' ) );
	}

	/**
	 * Validate a batch of option values against a settings list.
	 *
	 * @param array $settings Map id => setting definition.
	 * @param array $values   Map id => candidate value.
	 * @return array|WP_Error Map id => validated value (unchanged keys only fail whole).
	 */
	public static function validate_batch( array $settings, array $values ) {
		$out = array();
		foreach ( $values as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $settings[ $key ] ) ) {
				return new WP_Error(
					'option_unknown',
					sprintf(
						/* translators: %s: option id */
						__( 'Unknown Uncode option "%s".', 'emcp-tools' ),
						$key
					)
				);
			}
			$check = self::validate( $settings[ $key ], $value );
			if ( is_wp_error( $check ) ) {
				$check->add_data( array( 'option' => $key ) );
				return $check;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}
}
