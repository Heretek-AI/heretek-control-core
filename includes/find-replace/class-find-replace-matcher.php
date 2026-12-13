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
		return self::structural_shape( self::shape( $before ) ) !== self::structural_shape( self::shape( $after ) );
	}

	/** Drop plain-text markers so removing a text span does not look like added markup. */
	private static function structural_shape( string $shape ): string {
		if ( '' === $shape ) {
			return '';
		}
		$tokens = array_values(
			array_filter(
				explode( '|', $shape ),
				static fn( string $tok ): bool => 't' !== $tok && '' !== $tok
			)
		);
		return implode( '|', $tokens );
	}

	/** Whether replacing would add shortcode spans the original did not have. */
	public static function would_add_shortcode( string $before, string $after ): bool {
		$before_counts = self::shortcode_counts( $before );
		$after_counts  = self::shortcode_counts( $after );
		foreach ( $after_counts as $span => $cnt ) {
			if ( $cnt > ( $before_counts[ $span ] ?? 0 ) ) {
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

	/** Full shortcode span multiset counts in a text. */
	private static function shortcode_counts( string $text ): array {
		if ( ! preg_match_all( '#\[([a-zA-Z0-9_-]+)(?:\s[^\]]*)?\]#', $text, $m ) ) {
			return array();
		}
		return array_count_values( $m[0] );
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
				$parts[] = 'g:' . strtolower( $m[1] ) . ':' . $tag;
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
		$pos = '' === $find ? false : mb_strpos( $text, $find, 0, 'UTF-8' );
		if ( false === $pos ) {
			return mb_substr( $text, 0, $radius * 2, 'UTF-8' );
		}
		$start  = max( 0, $pos - $radius );
		$before = $start > 0 ? '…' : '';
		$after  = '…' ;
		$out    = $before . mb_substr( $text, $start, $radius * 2 + mb_strlen( $find, 'UTF-8' ), 'UTF-8' ) . $after;
		return $out;
	}
}
