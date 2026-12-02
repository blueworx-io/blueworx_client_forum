<?php
/**
 * Frontend: Restrict Search to Products & Sku Only
 *
 * Ensure other post types are not included in the global search results and display Sku.
 *
 * Moved verbatim from the Code Snippets plugin. The SKU search below was added
 * afterwards.
 *
 * @package ExternalProductImages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) {
			// Restrict to WooCommerce products
			$query->set( 'post_type', array( 'product' ) );

			// Preserve sorting and pagination. These are read-only, bookmarkable query vars
			// (no form submission), so nonce verification does not apply.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['orderby'] ) ) {
				$query->set( 'orderby', sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) );
			}
			if ( isset( $_GET['order'] ) ) {
				$query->set( 'order', sanitize_text_field( wp_unslash( $_GET['order'] ) ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}
	}
);

/**
 * Ids of the products whose SKU matches a search term.
 *
 * A code that starts with the term is the answer; only when nothing starts with
 * it does it look inside the codes. Spaces are ignored on both sides, because
 * some SKUs arrive from ePim with a stray space in them ("VSC-45577- SBRS").
 * A variation's SKU gives its parent product's id.
 *
 * The candidates come from WooCommerce's product lookup table, which holds
 * every product and variation SKU with an index on it, so an ordinary search
 * (a name, or a code nothing has) reads that narrow table only. Each candidate
 * is then checked against the product's own current SKU, because the lookup
 * table can be out of date (an import that changed a SKU without updating it).
 * Only when the lookup table gives no confirmed product, or cannot be read at
 * all, are the products' own SKUs searched: one query, so a code is never
 * missed because the lookup table is wrong.
 *
 * Only products this visitor could see in the results are returned, so hidden
 * ones (trashed, draft, password-protected for guests, private for people who
 * cannot read them) do not use up places or switch off the partial matches.
 *
 * @param string $term The search term, spaces already removed.
 * @return int[] Product ids in id order, at most 5000.
 */
function epi_product_ids_by_sku( $term ) {
	global $wpdb;

	$like = $wpdb->esc_like( $term );

	// The statuses and password rule WordPress applies to this visitor's search.
	$statuses = array( "'publish'" );
	$object   = get_post_type_object( 'product' );
	if ( $object && current_user_can( $object->cap->read_private_posts ) ) {
		$statuses[] = "'private'";
	}
	$visible = 'prod.post_type = \'product\' AND prod.post_status IN ( ' . implode( ', ', $statuses ) . ' )';
	if ( ! is_user_logged_in() ) {
		$visible .= " AND prod.post_password = ''";
	}

	$first = function_exists( 'mb_substr' ) ? mb_substr( $term, 0, 1 ) : substr( $term, 0, 1 );
	$first = $wpdb->esc_like( $first );

	// A missing table must be an empty result or the fallback, not an error on the page.
	$suppress = $wpdb->suppress_errors( true );
	$lookup   = "{$wpdb->prefix}wc_product_meta_lookup";
	$ids      = array();

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table and column names only, the term is prepared; a search reads the live data.

	// 1. The indexed lookup table, then the product's own current SKU to confirm.
	// Starts-with first (the first-letter check uses the index; one or two
	// leading spaces are allowed for), then contains.
	$stages = array(
		array(
			"SELECT product_id FROM {$lookup} WHERE ( sku LIKE %s OR sku LIKE %s OR sku LIKE %s ) AND REPLACE( sku, ' ', '' ) LIKE %s LIMIT 5000",
			array( $first . '%', ' ' . $first . '%', '  ' . $first . '%', $like . '%' ),
			$like . '%',
		),
		array(
			"SELECT product_id FROM {$lookup} WHERE REPLACE( sku, ' ', '' ) LIKE %s LIMIT 5000",
			array( '%' . $like . '%' ),
			'%' . $like . '%',
		),
	);

	foreach ( $stages as $stage ) {
		list( $candidate_sql, $args, $confirm_like ) = $stage;

		$wpdb->last_error = '';
		$candidates       = array_values( array_filter( array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $candidate_sql, $args ) ) ) ) );

		if ( '' !== $wpdb->last_error ) {
			break;
		}
		if ( ! $candidates ) {
			continue;
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT prod.ID FROM {$wpdb->postmeta} AS s
				INNER JOIN {$wpdb->posts} AS v ON v.ID = s.post_id
				INNER JOIN {$wpdb->posts} AS prod ON prod.ID = IF( v.post_parent > 0, v.post_parent, v.ID ) AND {$visible}
				WHERE s.post_id IN ( " . implode( ', ', $candidates ) . " ) AND s.meta_key = '_sku'
				AND REPLACE( s.meta_value, ' ', '' ) LIKE %s ORDER BY prod.ID LIMIT 5000",
				$confirm_like
			)
		);
		if ( $ids ) {
			break;
		}
	}

	// 2. Nothing confirmed, or no lookup table: the products' own SKUs, in one query.
	// Codes starting with the term still win over codes that only contain it.
	if ( ! $ids ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT prod.ID AS id, s.meta_value AS sku FROM {$wpdb->postmeta} AS s
				INNER JOIN {$wpdb->posts} AS v ON v.ID = s.post_id
				INNER JOIN {$wpdb->posts} AS prod ON prod.ID = IF( v.post_parent > 0, v.post_parent, v.ID ) AND {$visible}
				WHERE s.meta_key = '_sku' AND REPLACE( s.meta_value, ' ', '' ) LIKE %s ORDER BY prod.ID LIMIT 5000",
				'%' . $like . '%'
			)
		);

		$starts = array();
		$all    = array();
		foreach ( (array) $rows as $row ) {
			$all[] = $row->id;
			if ( 0 === stripos( str_replace( ' ', '', (string) $row->sku ), $term ) ) {
				$starts[] = $row->id;
			}
		}
		$ids = $starts ? $starts : $all;
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	$wpdb->suppress_errors( $suppress );

	return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
}

/**
 * Let the site search find a product by its SKU.
 *
 * WordPress only searches names and descriptions, and most of Forum's product
 * names don't hold the code, so a code search came back empty. The SKUs are
 * looked up first (see epi_product_ids_by_sku()) and the search then matches
 * those products as well as the name matches.
 *
 * @param string   $search The search part of the WHERE clause.
 * @param WP_Query $query  The query being run.
 * @return string
 */
function epi_search_by_sku( $search, $query ) {
	if ( '' === trim( $search ) || is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
		return $search;
	}

	$term = preg_replace( '/\s+/', '', (string) $query->get( 's' ) );

	// Too short to be a code; matching it would pull in half the shop.
	if ( strlen( $term ) < 3 ) {
		return $search;
	}

	global $wpdb;

	// Find the products first, on their own, so the text search below only has
	// to carry a short list of ids. Checking every SKU inside it made each search
	// read every product.
	$ids = epi_product_ids_by_sku( $term );
	if ( ! $ids ) {
		return $search;
	}

	$sku_match = "{$wpdb->posts}.ID IN ( " . implode( ', ', $ids ) . ' )';

	// WordPress hands over " AND (name matches) [AND (no password)]". A SKU
	// match stands in for the name match only: the password rule, which hides
	// protected products from visitors, stays outside so it still applies.
	$password = '';
	$no_pass  = " AND ({$wpdb->posts}.post_password = '') ";
	if ( false !== strpos( $search, $no_pass ) ) {
		$password = $no_pass;
		$search   = str_replace( $no_pass, ' ', $search );
	}

	$rest = preg_replace( '/^\s*AND\s+/i', '', $search );

	return " AND ( {$sku_match} OR ( {$rest} ) ){$password}";
}

add_filter( 'posts_search', 'epi_search_by_sku', 10, 2 );
