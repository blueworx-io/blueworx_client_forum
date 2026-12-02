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
 * Reads WooCommerce's product lookup table, which holds every product and
 * variation SKU with an index on it. A code that starts with the term is the
 * answer; only when nothing starts with it does it look inside the codes. Spaces
 * are ignored on both sides, because some SKUs arrive from ePim with a stray
 * space in them ("VSC-45577- SBRS"). The first lookup still uses the index: it
 * narrows to codes beginning with the same first letter, then ignores spaces.
 * A variation's SKU gives its parent product's id. Only products the shop can
 * show (published or private) are returned, so trashed and draft ones do not
 * use up places.
 *
 * If the lookup table cannot be read (WooCommerce's table is missing), or finds
 * no product for the term (it can be out of date), the SKUs are read from the
 * product meta instead: slower, but a code is never missed because of the table.
 *
 * @param string $term The search term, spaces already removed.
 * @return int[] Product ids in id order, at most 5000.
 */
function epi_product_ids_by_sku( $term ) {
	global $wpdb;

	$like  = $wpdb->esc_like( $term );
	$first = $wpdb->esc_like( function_exists( 'mb_substr' ) ? mb_substr( $term, 0, 1 ) : substr( $term, 0, 1 ) );

	$sources = array(
		// WooCommerce's lookup table: indexed, one row per product or variation.
		array(
			"{$wpdb->prefix}wc_product_meta_lookup AS s INNER JOIN {$wpdb->posts} AS v ON v.ID = s.product_id",
			's.sku',
			'',
		),
		// Fallback: the SKU post meta itself.
		array(
			"{$wpdb->postmeta} AS s INNER JOIN {$wpdb->posts} AS v ON v.ID = s.post_id",
			's.meta_value',
			"AND s.meta_key = '_sku'",
		),
	);

	// A missing table must be an empty result or the fallback, not an error on the page.
	$suppress = $wpdb->suppress_errors( true );
	$ids      = array();

	foreach ( $sources as $source ) {
		list( $from, $sku, $extra ) = $source;

		$select = "SELECT DISTINCT prod.ID FROM {$from}
			INNER JOIN {$wpdb->posts} AS prod ON prod.ID = IF( v.post_parent > 0, v.post_parent, v.ID )
				AND prod.post_type = 'product' AND prod.post_status IN ( 'publish', 'private' )";
		$tail   = 'ORDER BY prod.ID LIMIT 5000';

		$wpdb->last_error = '';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table and column names only, the term is prepared; a search reads the live data.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"{$select} WHERE {$sku} LIKE %s AND REPLACE( {$sku}, ' ', '' ) LIKE %s {$extra} {$tail}",
				$first . '%',
				$like . '%'
			)
		);

		if ( ! $ids && '' === $wpdb->last_error ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"{$select} WHERE REPLACE( {$sku}, ' ', '' ) LIKE %s {$extra} {$tail}",
					'%' . $like . '%'
				)
			);
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Found something: this source's answer stands. An empty answer is not trusted,
		// because the lookup table can be out of date (a product imported without it
		// being updated), so the product's own SKU is checked before giving up.
		if ( $ids && '' === $wpdb->last_error ) {
			break;
		}
		$ids = array();
	}

	$wpdb->suppress_errors( $suppress );

	return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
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
