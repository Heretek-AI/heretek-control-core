<?php
/**
 * Safe, allowlisted WP_Query builder for generated widgets.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds constrained WP_Query arguments that cannot leak non-public posts or private meta.
 */
final class EMCP_Tools_Widget_Query {

	const MAX_PER_PAGE = 50;

	private const ALLOWED_ORDERBY = array( 'date', 'title', 'menu_order', 'modified', 'ID', 'rand' );
	private const ALLOWED_COMPARE = array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN' );

	/**
	 * Build safe WP_Query arguments from a widget query spec.
	 *
	 * @param array<string, mixed> $spec Raw query specification.
	 * @return array<string, mixed>
	 */
	public static function build_args( array $spec ): array {
		$post_type = sanitize_key( (string) ( $spec['post_type'] ?? 'post' ) );
		if ( '' === $post_type || ! self::is_public_post_type( $post_type ) ) {
			$post_type = 'post';
		}

		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) ( $spec['posts_per_page'] ?? 10 ) ) );
		$paged    = max( 1, (int) ( $spec['paged'] ?? 1 ) );

		$orderby = (string) ( $spec['orderby'] ?? 'date' );
		if ( ! in_array( $orderby, self::ALLOWED_ORDERBY, true ) ) {
			$orderby = 'date';
		}

		$order = strtoupper( (string) ( $spec['order'] ?? 'DESC' ) );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		// Always enforce publish-only status so front-end widgets never leak drafts or private posts.
		$args = array(
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'paged'               => $paged,
			'orderby'             => $orderby,
			'order'               => $order,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);

		$search = sanitize_text_field( (string) ( $spec['search'] ?? $spec['s'] ?? '' ) );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		if ( ! empty( $spec['tax_query'] ) && is_array( $spec['tax_query'] ) ) {
			$tax_clauses = array();
			foreach ( $spec['tax_query'] as $clause ) {
				if ( ! is_array( $clause ) ) {
					continue;
				}
				$taxonomy = sanitize_key( (string) ( $clause['taxonomy'] ?? '' ) );
				if ( '' === $taxonomy ) {
					continue;
				}
				$field = in_array( (string) ( $clause['field'] ?? 'slug' ), array( 'slug', 'term_id', 'name' ), true )
					? (string) $clause['field']
					: 'slug';
				$terms = array_values(
					array_filter(
						array_map(
							static fn( $t ): string => sanitize_text_field( (string) $t ),
							(array) ( $clause['terms'] ?? array() )
						),
						static fn( string $t ): bool => '' !== $t
					)
				);
				if ( ! empty( $terms ) ) {
					$tax_clauses[] = array(
						'taxonomy' => $taxonomy,
						'field'    => $field,
						'terms'    => $terms,
					);
				}
			}
			if ( ! empty( $tax_clauses ) ) {
				$args['tax_query'] = $tax_clauses;
			}
		}

		if ( ! empty( $spec['meta_query'] ) && is_array( $spec['meta_query'] ) ) {
			$meta_clauses = array();
			foreach ( $spec['meta_query'] as $clause ) {
				if ( ! is_array( $clause ) ) {
					continue;
				}
				$key = sanitize_key( (string) ( $clause['key'] ?? '' ) );
				// Never allow querying protected/private meta keys starting with underscore.
				if ( '' === $key || 0 === strpos( (string) ( $clause['key'] ?? '' ), '_' ) ) {
					continue;
				}
				$compare = strtoupper( (string) ( $clause['compare'] ?? '=' ) );
				if ( ! in_array( $compare, self::ALLOWED_COMPARE, true ) ) {
					$compare = '=';
				}
				$meta_clauses[] = array(
					'key'     => $key,
					'value'   => is_array( $clause['value'] ?? null )
						? array_map( 'sanitize_text_field', $clause['value'] )
						: sanitize_text_field( (string) ( $clause['value'] ?? '' ) ),
					'compare' => $compare,
				);
			}
			if ( ! empty( $meta_clauses ) ) {
				$args['meta_query'] = $meta_clauses;
			}
		}

		return $args;
	}

	/**
	 * Execute a safe widget query and return normalized post rows + pagination info.
	 *
	 * @param array<string, mixed> $spec Query spec.
	 * @return array<string, mixed>
	 */
	public static function run( array $spec ): array {
		$args = self::build_args( $spec );
		if ( ! class_exists( 'WP_Query' ) ) {
			return array(
				'posts'         => array(),
				'found_posts'   => 0,
				'max_num_pages' => 0,
				'paged'         => $args['paged'],
				'args'          => $args,
			);
		}

		$query = new WP_Query( $args );
		$rows  = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! is_object( $post ) ) {
				continue;
			}
			$rows[] = array(
				'id'        => (int) $post->ID,
				'title'     => function_exists( 'get_the_title' ) ? get_the_title( $post ) : (string) $post->post_title,
				'excerpt'   => function_exists( 'get_the_excerpt' ) ? get_the_excerpt( $post ) : (string) $post->post_excerpt,
				'permalink' => function_exists( 'get_permalink' ) ? (string) get_permalink( $post ) : '',
				'date'      => (string) $post->post_date,
			);
		}

		return array(
			'posts'         => $rows,
			'found_posts'   => (int) $query->found_posts,
			'max_num_pages' => (int) $query->max_num_pages,
			'paged'         => $args['paged'],
		);
	}

	/**
	 * Whether a post type is public and safe to query from front-end widgets.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	private static function is_public_post_type( string $post_type ): bool {
		if ( function_exists( 'get_post_type_object' ) ) {
			$obj = get_post_type_object( $post_type );
			return is_object( $obj ) && ! empty( $obj->public );
		}
		return in_array( $post_type, array( 'post', 'page', 'product' ), true );
	}
}
