<?php
/**
 * Amelia notification template rules (pure, no WordPress calls).
 *
 * Validates and merges notification template edits, checks what
 * wp_kses_post would strip, and measures SMS length. Amelia's own
 * update applies nl2br and placeholder replacement; EMCP stores the
 * text exactly as sent and warns instead.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Amelia_Notification_Rules {

	private const STR_TRANSLATIONS = 'translations';
    /** Columns EMCP may write on a notification row. */
	const WRITABLE = array( 'subject', 'content', 'translations' );

	/** SMS segment size for GSM-7; non-GSM text is measured in UCS-2. */
	const SMS_SEGMENT = 160;

	/**
	 * Validate an update-notification request against a stored row.
	 *
	 * @param array $row  Stored notification row (associative).
	 * @param array $args Request arguments: subject, content, translations[{lang, subject, content}].
	 * @return array|WP_Error Merged writable columns, or WP_Error.
	 */
	public static function validate( array $row, array $args ) {
		$has_subject = array_key_exists( 'subject', $args );
		$has_content = array_key_exists( 'content', $args );
		$has_translations = array_key_exists( self::STR_TRANSLATIONS, $args );

		if ( ! $has_subject && ! $has_content && ! $has_translations ) {
			return new WP_Error(
				'notification_empty',
				__( 'Nothing to update: send at least one of subject, content or translations.', 'emcp-tools' )
			);
		}

		$merged = array();

		if ( $has_subject ) {
			$subject = $args['subject'];
			if ( null === $subject || ! is_string( $subject ) ) {
				return new WP_Error(
					'notification_invalid_subject',
					__( 'subject must be a string. To clear a subject, send an empty string.', 'emcp-tools' )
				);
			}
			$merged['subject'] = $subject;
		}

		if ( $has_content ) {
			$content = $args['content'];
			if ( null === $content || ! is_string( $content ) ) {
				return new WP_Error(
					'notification_invalid_content',
					__( 'content must be a string. To clear the body, send an empty string.', 'emcp-tools' )
				);
			}
			$merged['content'] = $content;
		}

		if ( $has_translations ) {
			$translations = self::merge_translations(
				isset( $row[self::STR_TRANSLATIONS] ) && is_array( $row[self::STR_TRANSLATIONS] ) ? $row[self::STR_TRANSLATIONS] : array(),
				$args[self::STR_TRANSLATIONS]
			);
			if ( is_wp_error( $translations ) ) {
				return $translations;
			}
			$merged[self::STR_TRANSLATIONS] = $translations;
		}

		return $merged;
	}

	/**
	 * Merge translation edits into the stored translations.
	 *
	 * Each item names a language and may set subject and/or content.
	 * A null field removes that translation field; a whole language
	 * entry with both fields null removes the language. An empty
	 * string is refused: Amelia falls back to the main text, so an
	 * empty translation would silently send the default language.
	 *
	 * @param array $stored Stored translations: list of {lang, subject, content}.
	 * @param mixed $sent   Requested translations.
	 * @return array|WP_Error
	 */
	public static function merge_translations( array $stored, $sent ) {
		if ( ! is_array( $sent ) ) {
			return new WP_Error(
				'notification_invalid_translations',
				__( 'translations must be a list of {lang, subject, content} items.', 'emcp-tools' )
			);
		}

		$by_lang = array();
		foreach ( $stored as $entry ) {
			if ( is_array( $entry ) && isset( $entry['lang'] ) && is_string( $entry['lang'] ) && '' !== $entry['lang'] ) {
				$by_lang[ $entry['lang'] ] = array(
					'lang'    => $entry['lang'],
					'subject' => isset( $entry['subject'] ) ? (string) $entry['subject'] : null,
					'content' => isset( $entry['content'] ) ? (string) $entry['content'] : null,
				);
			}
		}

		foreach ( $sent as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['lang'] ) || ! is_string( $item['lang'] ) || '' === trim( $item['lang'] ) ) {
				return new WP_Error(
					'notification_invalid_translation_lang',
					__( 'Every translation item needs a non-empty lang code.', 'emcp-tools' )
				);
			}
			$lang = trim( $item['lang'] );

			$has_subject = array_key_exists( 'subject', $item );
			$has_content = array_key_exists( 'content', $item );
			if ( ! $has_subject && ! $has_content ) {
				return new WP_Error(
					'notification_invalid_translation',
					sprintf(
						/* translators: %s: language code */
						__( 'Translation for "%s" sets neither subject nor content.', 'emcp-tools' ),
						$lang
					)
				);
			}

			$current = $by_lang[ $lang ] ?? array(
				'lang'    => $lang,
				'subject' => null,
				'content' => null,
			);

			if ( $has_subject ) {
				$subject = $item['subject'];
				if ( null === $subject ) {
					$current['subject'] = null;
				} elseif ( is_string( $subject ) && '' !== $subject ) {
					$current['subject'] = $subject;
				} else {
					return new WP_Error(
						'notification_empty_translation',
						sprintf(
							/* translators: %s: language code */
							__( 'Translation subject for "%s" is empty; send null to remove it instead.', 'emcp-tools' ),
							$lang
						)
					);
				}
			}

			if ( $has_content ) {
				$content = $item['content'];
				if ( null === $content ) {
					$current['content'] = null;
				} elseif ( is_string( $content ) && '' !== $content ) {
					$current['content'] = $content;
				} else {
					return new WP_Error(
						'notification_empty_translation',
						sprintf(
							/* translators: %s: language code */
							__( 'Translation content for "%s" is empty; send null to remove it instead.', 'emcp-tools' ),
							$lang
						)
					);
				}
			}

			if ( null === $current['subject'] && null === $current['content'] ) {
				unset( $by_lang[ $lang ] );
			} else {
				$by_lang[ $lang ] = $current;
			}
		}

		return array_values( $by_lang );
	}

	/**
	 * Decode the stored translations value into internal [{lang, subject, content}] list.
	 *
	 * Amelia 2.4.11 stores translations as {"subject":{"fr":"..."},"content":{"fr":"..."}}.
	 * An internal list shape is also accepted.
	 *
	 * @param mixed $raw Stored value.
	 * @return array
	 */
	public static function decode_translations( $raw ): array {
		$decoded = null;
		if ( is_array( $raw ) ) {
			$decoded = $raw;
		} elseif ( is_string( $raw ) && '' !== $raw ) {
			$parsed = json_decode( $raw, true );
			if ( is_array( $parsed ) ) {
				$decoded = $parsed;
			}
		}
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		if ( isset( $decoded['subject'] ) || isset( $decoded['content'] ) ) {
			$subjects = isset( $decoded['subject'] ) && is_array( $decoded['subject'] ) ? $decoded['subject'] : array();
			$contents = isset( $decoded['content'] ) && is_array( $decoded['content'] ) ? $decoded['content'] : array();
			$langs    = array_values( array_unique( array_merge( array_keys( $subjects ), array_keys( $contents ) ) ) );
			$out      = array();
			foreach ( $langs as $lang ) {
				$lang = (string) $lang;
				if ( '' === $lang ) {
					continue;
				}
				$out[] = array(
					'lang'    => $lang,
					'subject' => isset( $subjects[ $lang ] ) && '' !== (string) $subjects[ $lang ] ? (string) $subjects[ $lang ] : null,
					'content' => isset( $contents[ $lang ] ) && '' !== (string) $contents[ $lang ] ? (string) $contents[ $lang ] : null,
				);
			}
			return $out;
		}
		return $decoded;
	}

	/**
	 * Encode internal [{lang, subject, content}] list to Amelia's native {"subject":{},"content":{}} JSON.
	 *
	 * @param array $list Internal translation list.
	 * @return string
	 */
	public static function encode_translations( array $list ): string {
		$subjects = array();
		$contents = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) || empty( $item['lang'] ) ) {
				continue;
			}
			$lang = (string) $item['lang'];
			if ( isset( $item['subject'] ) && null !== $item['subject'] ) {
				$subjects[ $lang ] = (string) $item['subject'];
			}
			if ( isset( $item['content'] ) && null !== $item['content'] ) {
				$contents[ $lang ] = (string) $item['content'];
			}
		}
		$native = array(
			'subject' => $subjects ?: new stdClass(),
			'content' => $contents ?: new stdClass(),
		);
		return (string) wp_json_encode( $native );
	}

	/**
	 * Whether wp_kses_post would keep the markup shape of a text.
	 *
	 * Compares the tag/comment shape before and after kses: tags,
	 * comments (Outlook conditional comments included), raw text
	 * between tags and an unfinished trailing tag all count. A text
	 * whose shape changes is privileged: storing it needs
	 * unfiltered_html, exactly like Elementor's own filter rule.
	 *
	 * @param string   $text Text to check.
	 * @param callable $kses Kses filter (wp_kses_post in production).
	 * @return bool
	 */
	public static function kses_keeps( string $text, callable $kses ): bool {
		if ( '' === $text ) {
			return true;
		}
		$filtered = (string) call_user_func( $kses, $text );
		return self::markup_shape( $text ) === self::markup_shape( $filtered );
	}

	/**
	 * A comparable shape of a text's markup.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function markup_shape( string $text ): string {
		$parts = array();
		$len   = strlen( $text );
		$i     = 0;

		while ( $i < $len ) {
			$open = strpos( $text, '<', $i );
			if ( false === $open ) {
				$parts[] = 't:' . substr( $text, $i );
				break;
			}
			if ( $open > $i ) {
				$parts[] = 't:' . substr( $text, $i, $open - $i );
			}

			// Comment (including Outlook conditional comments).
			if ( '<!--' === substr( $text, $open, 4 ) ) {
				$end = strpos( $text, '-->', $open + 4 );
				if ( false === $end ) {
					$parts[] = 'u:' . substr( $text, $open );
					break;
				}
				$parts[] = 'c:' . substr( $text, $open, $end + 3 - $open );
				$i       = $end + 3;
				continue;
			}

			// CDATA section.
			if ( '<![CDATA[' === substr( $text, $open, 9 ) ) {
				$end = strpos( $text, ']]>', $open + 9 );
				if ( false === $end ) {
					$parts[] = 'u:' . substr( $text, $open );
					break;
				}
				$parts[] = 'd:' . substr( $text, $open, $end + 3 - $open );
				$i       = $end + 3;
				continue;
			}

			$close = strpos( $text, '>', $open );
			if ( false === $close ) {
				$parts[] = 'u:' . substr( $text, $open );
				break;
			}

			$tag = substr( $text, $open, $close + 1 - $open );
			if ( preg_match( '#^</?([a-zA-Z][a-zA-Z0-9-]*)#', $tag, $m ) ) {
				$closing = ( '/' === substr( $tag, 1, 1 ) ) ? '/' : '';
				$parts[] = 'g:' . $closing . strtolower( $m[1] ) . ':' . $tag;
			} else {
				$parts[] = 'r:' . $tag;
			}
			$i = $close + 1;
		}

		return implode( "\x1f", $parts );
	}

	/**
	 * Length of an SMS in segments.
	 *
	 * GSM-7 segments hold 160 characters (153 concatenated); text
	 * outside the GSM-7 set is measured in UCS-2 (70 per segment,
	 * 67 concatenated).
	 *
	 * @param string|null $subject Subject (counted with the body, separated by a line break).
	 * @param string      $content Body.
	 * @return int Segments.
	 */
	public static function sms_length( ?string $subject, string $content ): int {
		$text = ( null !== $subject && '' !== $subject ) ? $subject . "\n" . $content : $content;
		$len  = mb_strlen( $text );

		if ( 0 === $len ) {
			return 0;
		}

		if ( self::is_gsm7( $text ) ) {
			if ( $len <= 160 ) {
				return 1;
			}
			$per = 153;
		} else {
			if ( $len <= 70 ) {
				return 1;
			}
			$per = 67;
		}

		return (int) ceil( $len / $per );
	}

	/**
	 * Whether every character fits the GSM-7 default alphabet.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_gsm7( string $text ): bool {
		// GSM 03.38 basic set plus the common national additions; the
		// extension-table characters each cost twoseptets, which the
		// segment math here treats as one character (close enough for
		// a length warning, never for a write decision).
		$gsm = '@£$¥èéùìòÇ' . "\n\r"
			. 'ØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ '
			. '!"#¤%&\'()*+,-./0123456789:;<=>?¡'
			. 'ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿'
			. 'abcdefghijklmnopqrstuvwxyzäöñüà';

		$len = mb_strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			if ( false === mb_strpos( $gsm, mb_substr( $text, $i, 1 ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Human warnings for a merged notification.
	 *
	 * @param array    $row     Merged columns {subject, content, translations}.
	 * @param callable $kses    Kses filter.
	 * @return string[]
	 */
	public static function warnings( array $row, callable $kses ): array {
		$warnings = array();

		$texts = array();
		if ( isset( $row['subject'] ) && is_string( $row['subject'] ) && '' !== $row['subject'] ) {
			$texts['subject'] = $row['subject'];
		}
		if ( isset( $row['content'] ) && is_string( $row['content'] ) && '' !== $row['content'] ) {
			$texts['content'] = $row['content'];
		}
		foreach ( (array) ( $row[self::STR_TRANSLATIONS] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$lang = (string) ( $entry['lang'] ?? '' );
			if ( isset( $entry['subject'] ) && is_string( $entry['subject'] ) && '' !== $entry['subject'] ) {
				$texts[ 'translation subject (' . $lang . ')' ] = $entry['subject'];
			}
			if ( isset( $entry['content'] ) && is_string( $entry['content'] ) && '' !== $entry['content'] ) {
				$texts[ 'translation content (' . $lang . ')' ] = $entry['content'];
			}
		}

		foreach ( $texts as $label => $text ) {
			if ( ! self::kses_keeps( $text, $kses ) ) {
				$warnings[] = sprintf(
					/* translators: %s: field label */
					__( 'The %s contains markup that wp_kses_post would remove for a user without unfiltered_html. EMCP stores the text exactly as sent; Amelia sends it as written.', 'emcp-tools' ),
					$label
				);
			}
		}

		$content = isset( $row['content'] ) && is_string( $row['content'] ) ? $row['content'] : '';
		$subject = isset( $row['subject'] ) && is_string( $row['subject'] ) ? $row['subject'] : null;
		$segments = self::sms_length( $subject, $content );
		if ( $segments > 1 ) {
			$warnings[] = sprintf(
				/* translators: %d: number of SMS segments */
				__( 'This text is %d SMS segments long; carriers bill per segment.', 'emcp-tools' ),
				$segments
			);
		}

		return $warnings;
	}

	/**
	 * Whether any merged text is privileged (kses would change it).
	 *
	 * @param array    $row  Merged columns.
	 * @param callable $kses Kses filter.
	 * @return bool
	 */
	public static function is_privileged( array $row, callable $kses ): bool {
		$texts = array();
		foreach ( array( 'subject', 'content' ) as $key ) {
			if ( isset( $row[ $key ] ) && is_string( $row[ $key ] ) && '' !== $row[ $key ] ) {
				$texts[] = $row[ $key ];
			}
		}
		foreach ( (array) ( $row[self::STR_TRANSLATIONS] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			foreach ( array( 'subject', 'content' ) as $key ) {
				if ( isset( $entry[ $key ] ) && is_string( $entry[ $key ] ) && '' !== $entry[ $key ] ) {
					$texts[] = $entry[ $key ];
				}
			}
		}
		foreach ( $texts as $text ) {
			if ( ! self::kses_keeps( $text, $kses ) ) {
				return true;
			}
		}
		return false;
	}
}
