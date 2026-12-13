<?php
/**
 * Find-and-replace matcher (rebuilt 3.23.0 fork).
 *
 * Pure text rules: count occurrences, replace, and refuse any
 * replacement whose result gains markup or shortcode spans the
 * original did not have. Replacements are stored as text, never
 * markup or shortcodes: a removed space can join a plain < into a
 * tag, so the result is re-tokenized and compared.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Find_Replace_Matcher {

	/** Count literal occurrences of $find in $text. */
	public static function count( string $text, string $find ): int {
		if ( '' === $find ) {
			return 0;
		}
		return substr_count( $text, $find );
	}

	/** Replace every occurrence; returns [new_text, count]. */
	public static function replace( string $text, string $find, string $replace ): array {
		if ( '' === $find ) {
			return array( $text, 0 );
		}
		$count = substr_count( $text, $find );
		if ( 0 === $count ) {
			return array( $text, 0 );
		}
		return array( str_replace( $find, $replace, $text ), $count );
	}

	/**
	 * Whether replacing would add markup the original did not have.
	 *
	 * Compares tag shapes: any new tag name, comment, or raw-text
	 * structure introduced by the replacement refuses the page.
	 * Removing a space can join a plain < into a tag, so a plain
	 * before/after tag-list comparison is not enough: the shape
	 * (including where text sits relative to tags) must survive.
	 */
	public static function would_add_markup( string $before, string $after ): bool {
		return self::shape( $before ) !== self::shape( $after );
	}

	/** Whether replacing would add shortcode spans the original did not have. */
	public static function would_add_shortcode( string $before, string $after ): bool {
		$before_codes = self::shortcodes( $before );
		$after_codes  = self::shortcodes( $after );
		// Any new shortcode name appearing is a refusal; existing ones may remain.
		foreach ( $after_codes as $code ) {
			if ( ! in_array( $code, $before_codes, true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Shortcode tag names found in a text. */
	public static function shortcodes( string $text ): array {
		$names = array();
		if ( preg_match_all( '#\[([a-zA-Z0-9_-]+)(?:\s[^\]]*)?\]#', $text, $m ) ) {
			$names = $m[1];
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Comparable shape: tag sequence with text markers between tags.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function shape( string $text ): string {
		$parts = array();
		$len   = strlen( $text );
		$i     = 0;

		while ( $i < $len ) {
			$open = strpos( $text, '<', $i );
			if ( false === $open ) {
				$parts[] = 't';
				break;
			}
			if ( $open > $i ) {
				$parts[] = 't';
			}
			if ( '<!--' === substr( $text, $open, 4 ) ) {
				$end = strpos( $text, '-->', $open + 4 );
				if ( false === $end ) {
					$parts[] = 'u:comment';
					break;
				}
				$parts[] = 'c';
				$i       = $end + 3;
				continue;
			}
			$close = strpos( $text, '>', $open );
			if ( false === $close ) {
				// Unfinished: a following space means this < was plain text
				// ("a < b"); glued to a word it is a started tag ("a <b").
				// A removed space joining the two must change the shape.
				$rest = substr( $text, $open + 1 );
				$parts[] = ( '' !== $rest && ' ' !== $rest[0] ) ? 'u:tag' : 'u:text';
				break;
			}
			$tag = substr( $text, $open, $close + 1 - $open );
			if ( preg_match( '#^</?([a-zA-Z][a-zA-Z0-9-]*)#', $tag, $m ) ) {
				$parts[] = 'g:' . strtolower( $m[1] );
			} else {
				$parts[] = 'r';
			}
			$i = $close + 1;
		}

		return implode( '|', $parts );
	}

	/**
	 * Short excerpt around the first occurrence.
	 *
	 * @param string $text  Text.
	 * @param string $find  Needle.
	 * @param int    $radius Characters either side.
	 * @return string
	 */
	public static function excerpt( string $text, string $find, int $radius = 40 ): string {
		$pos = '' === $find ? false : strpos( $text, $find );
		if ( false === $pos ) {
			return mb_substr( $text, 0, $radius * 2 );
		}
		$start  = max( 0, $pos - $radius );
		$before = $start > 0 ? '…' : '';
		$after  = '…' ;
		$out    = $before . mb_substr( $text, $start, $radius * 2 + mb_strlen( $find ) ) . $after;
		return $out;
	}
}
