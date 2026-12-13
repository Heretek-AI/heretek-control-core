<?php
/**
 * Bricks template pure merge (rebuilt 3.23.0 fork).
 *
 * Id/name merge for global classes and variables: existing site
 * items are never changed or overwritten; template items are
 * added only when their name is free, with fresh ids, and class
 * references in the content are remapped to the merged ids. URL
 * rewriting is the caller's job (assets are resolved first).
 *
 * Pure and WordPress-free so it unit tests with fixtures.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Bricks_Template_Merge {

	/**
	 * Merge template classes into the site classes.
	 *
	 * @param array $site_classes     Bricks global classes: list of {id, name, ...}.
	 * @param array $template_classes Template classes, same shape.
	 * @param callable $new_id        fn(): string fresh id.
	 * @return array{classes:array, added:array, remap:array<string,string>}
	 *         classes: merged list; added: ids added; remap: template id => site id.
	 */
	public static function merge_classes( array $site_classes, array $template_classes, callable $new_id ): array {
		$by_name = array();
		$by_id   = array();
		foreach ( $site_classes as $class ) {
			if ( ! is_array( $class ) ) {
				continue;
			}
			if ( isset( $class['name'] ) && is_string( $class['name'] ) ) {
				$by_name[ $class['name'] ] = (string) ( $class['id'] ?? '' );
			}
			if ( isset( $class['id'] ) ) {
				$by_id[ (string) $class['id'] ] = true;
			}
		}

		$merged = array_values( array_filter( $site_classes, 'is_array' ) );
		$added  = array();
		$remap  = array();

		foreach ( $template_classes as $class ) {
			if ( ! is_array( $class ) || ! isset( $class['name'] ) || ! is_string( $class['name'] ) || '' === $class['name'] ) {
				continue;
			}
			$tid  = isset( $class['id'] ) ? (string) $class['id'] : '';
			$name = $class['name'];

			if ( isset( $by_name[ $name ] ) && '' !== $by_name[ $name ] ) {
				// Site already has this class by name: never overwrite.
				if ( '' !== $tid ) {
					$remap[ $tid ] = $by_name[ $name ];
				}
				continue;
			}
			if ( '' !== $tid && isset( $by_id[ $tid ] ) ) {
				// Id taken by a different site class: fresh id, remapped.
				$nid = (string) call_user_func( $new_id );
				$new = $class;
				$new['id'] = $nid;
				$merged[] = $new;
				$added[]  = $nid;
				$by_name[ $name ] = $nid;
				$by_id[ $nid ] = true;
				$remap[ $tid ] = $nid;
				continue;
			}
			// Free name and free id (or no id): adopt as-is.
			$merged[] = $class;
			$added[]  = $tid;
			$by_name[ $name ] = $tid;
			if ( '' !== $tid ) {
				$by_id[ $tid ] = true;
				$remap[ $tid ] = $tid;
			}
		}

		return array(
			'classes' => $merged,
			'added'   => array_values( array_filter( $added, static function ( $v ) { return '' !== $v; } ) ),
			'remap'   => $remap,
		);
	}

	/**
	 * Merge template variables into the site variables.
	 *
	 * Variables are {name, value} pairs addressed by name in CSS
	 * (var(--name)); an existing site variable by name wins and is
	 * never overwritten.
	 *
	 * @param array $site_vars     List of {name, value}.
	 * @param array $template_vars List of {name, value}.
	 * @return array{variables:array, added:array}
	 */
	public static function merge_variables( array $site_vars, array $template_vars ): array {
		$by_name = array();
		foreach ( $site_vars as $var ) {
			if ( is_array( $var ) && isset( $var['name'] ) ) {
				$by_name[ (string) $var['name'] ] = true;
			}
		}
		$merged = array_values( array_filter( $site_vars, 'is_array' ) );
		$added  = array();
		foreach ( $template_vars as $var ) {
			if ( ! is_array( $var ) || ! isset( $var['name'] ) || ! is_string( $var['name'] ) || '' === $var['name'] ) {
				continue;
			}
			if ( isset( $by_name[ $var['name'] ] ) ) {
				continue;
			}
			$merged[] = $var;
			$added[]  = $var['name'];
			$by_name[ $var['name'] ] = true;
		}
		return array(
			'variables' => $merged,
			'added'     => $added,
		);
	}

	/**
	 * Remap class references inside a Bricks content tree.
	 *
	 * Walks elements recursively; the classes list of each element
	 * (_cssClasses / classes) has template ids replaced by site ids.
	 * Unknown ids are left untouched.
	 *
	 * @param mixed $node    Content tree (modified in place via return).
	 * @param array $remap   Template id => site id.
	 * @return mixed
	 */
	public static function remap_content( $node, array $remap ) {
		if ( ! is_array( $node ) ) {
			return $node;
		}
		if ( ! $remap ) {
			return $node;
		}

		foreach ( $node as $key => $value ) {
			if ( ( 'classes' === $key || '_cssClasses' === $key || '_cssGlobalClasses' === $key ) && is_array( $value ) ) {
				$out = array();
				foreach ( $value as $cid ) {
					$cid = is_string( $cid ) ? $cid : (string) $cid;
					$out[] = $remap[ $cid ] ?? $cid;
				}
				$node[ $key ] = $out;
				continue;
			}
			if ( is_array( $value ) ) {
				$node[ $key ] = self::remap_content( $value, $remap );
			}
		}
		return $node;
	}

	/** Whether a content tree references a class id. */
	public static function content_references_class( $node, string $class_id ): bool {
		if ( ! is_array( $node ) || '' === $class_id ) {
			return false;
		}
		foreach ( $node as $key => $value ) {
			if ( ( 'classes' === $key || '_cssClasses' === $key || '_cssGlobalClasses' === $key ) && is_array( $value ) ) {
				foreach ( $value as $cid ) {
					if ( (string) $cid === $class_id ) {
						return true;
					}
				}
			}
			if ( is_array( $value ) && self::content_references_class( $value, $class_id ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether any CSS/text references var(--name). */
	public static function references_variable( string $haystack, string $name ): bool {
		if ( '' === $name ) {
			return false;
		}
		return false !== strpos( $haystack, 'var(--' . $name ) || false !== strpos( $haystack, '--' . $name . ':' );
	}
}
