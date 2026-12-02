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
 * The codes that start with the term come from WooCommerce's product lookup
 * table, which holds every product and variation SKU with an index on it, so the
 * usual search (a whole code, or the start of one) reads a few rows only. Each
 * hit is confirmed against the product's own current SKU, because the lookup
 * table can be out of date (an import that changed a SKU without updating it).
 * When that finds nothing, or the lookup table cannot be read at all, the
 * products' own SKUs are searched, in one query that ranks codes starting with
 * the term first and keeps the codes that contain it only when none start with
 * it. That is the one and only scan, however the search ends, so a search that
 * finds nothing never reads the products twice, and a partial match is never
 * taken from a lookup table that might be out of date.
 *
 * Only products this visitor could see in the results are returned, and that is
 * decided inside each query before the 5000 cap, so hidden products (trashed,
 * draft, password-protected for guests, private for people who may not read
 * them, hidden from search in the catalog, out of stock when the shop hides
 * those) neither use up places nor switch off
 * the partial matches.
 *
 * A category (or other taxonomy) filter on the search is applied here too, since
 * WordPress applies it only afterwards: a product outside the chosen category
 * must not take a place or switch off the partial matches inside it.
 *
 * @param string $term The search term, spaces already removed.
 * @param array  $tax  Optional. The query's taxonomy filter as SQL: 'join' and 'where', for a product aliased "prod".
 * @return int[] Product ids in id order, at most 5000.
 */
function epi_product_ids_by_sku( $term, $tax = array() ) {
	global $wpdb;

	$like  = $wpdb->esc_like( $term );
	$first = $wpdb->esc_like( function_exists( 'mb_substr' ) ? mb_substr( $term, 0, 1 ) : substr( $term, 0, 1 ) );

	// The statuses and password rule WordPress applies to this visitor's search.
	$status  = "prod.post_status = 'publish'";
	$object  = get_post_type_object( 'product' );
	$user_id = get_current_user_id();
	if ( $object && current_user_can( $object->cap->read_private_posts ) ) {
		$status .= " OR prod.post_status = 'private'";
	} elseif ( $user_id ) {
		// Authors can find their own private products.
		$status .= " OR ( prod.post_status = 'private' AND prod.post_author = {$user_id} )";
	}
	$visible = "prod.post_type = 'product' AND ( {$status} )";
	if ( ! is_user_logged_in() ) {
		$visible .= " AND prod.post_password = ''";
	}

	// WooCommerce takes a product out of the final results by its visibility terms:
	// "exclude-from-search", and "outofstock" when the shop hides out-of-stock
	// products. It reads the same terms here, using WooCommerce's own lookup of
	// their ids, so a product it will drop cannot win a place or switch off the
	// partial matches.
	$names = array( 'exclude-from-search' );
	if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
		$names[] = 'outofstock';
	}
	$hidden = array();
	if ( function_exists( 'wc_get_product_visibility_term_ids' ) ) {
		$term_ids = wc_get_product_visibility_term_ids();
		foreach ( $names as $name ) {
			if ( ! empty( $term_ids[ $name ] ) ) {
				$hidden[] = absint( $term_ids[ $name ] );
			}
		}
	}
	if ( $hidden ) {
		$visible .= " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} AS tr WHERE tr.object_id = prod.ID AND tr.term_taxonomy_id IN ( " . implode( ', ', $hidden ) . ' ) )';
	}

	// The taxonomy filter's SQL holds ids and table names only; any % is doubled so
	// prepare() leaves it alone.
	$tax_join  = isset( $tax['join'] ) ? str_replace( '%', '%%', $tax['join'] ) : '';
	$tax_where = isset( $tax['where'] ) ? str_replace( '%', '%%', $tax['where'] ) : '';

	$parent = "INNER JOIN {$wpdb->posts} AS v ON v.ID = s.post_id
		INNER JOIN {$wpdb->posts} AS prod ON prod.ID = IF( v.post_parent > 0, v.post_parent, v.ID ) AND {$visible}
		{$tax_join}";

	$lookup = "{$wpdb->prefix}wc_product_meta_lookup";

	// A missing table must be an empty result or the fallback, not an error on the page.
	$suppress = $wpdb->suppress_errors( true );
	$ids      = array();

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table and column names only, the term is prepared; a search reads the live data.

	// 1. The indexed lookup table, confirmed by the product's own current SKU:
	// codes that start with the term. The first-letter check (or a leading space,
	// however many) uses the index and spaces are then ignored, the same way on
	// both sides. No "contains" match is tried here: it would scan this table, and
	// step 2 would then scan the products a second time.
	$wpdb->last_error = '';
	$ids              = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT prod.ID FROM {$lookup} AS l
			INNER JOIN {$wpdb->postmeta} AS s ON s.post_id = l.product_id AND s.meta_key = '_sku'
			{$parent}
			WHERE ( l.sku LIKE %s OR l.sku LIKE %s ) AND REPLACE( l.sku, ' ', '' ) LIKE %s
			AND REPLACE( s.meta_value, ' ', '' ) LIKE %s {$tax_where}
			ORDER BY prod.ID LIMIT 5000",
			$first . '%',
			' %',
			$like . '%',
			$like . '%'
		)
	);
	if ( '' !== $wpdb->last_error ) {
		$ids = array();
	}

	// 2. Nothing confirmed, or no lookup table: the products' own SKUs, in one
	// query, the only scan. Products with a code starting with the term come
	// first, and when there are any only those are kept, matched by the
	// database's own rules.
	if ( ! $ids ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT prod.ID AS id, MAX( REPLACE( s.meta_value, ' ', '' ) LIKE %s ) AS starts
				FROM {$wpdb->postmeta} AS s
				{$parent}
				WHERE s.meta_key = '_sku' AND REPLACE( s.meta_value, ' ', '' ) LIKE %s {$tax_where}
				GROUP BY prod.ID ORDER BY starts DESC, prod.ID LIMIT 5000",
				$like . '%',
				'%' . $like . '%'
			)
		);

		$ids = array();
		foreach ( (array) $rows as $row ) {
			if ( $ids && ! (int) $row->starts && (int) $rows[0]->starts ) {
				break;
			}
			$ids[] = $row->id;
		}
		sort( $ids, SORT_NUMERIC );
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
	// WordPress applies a category filter after this, so hand it over now. It is
	// worked out again from the query's current variables, on a copy: this filter
	// runs before WordPress does that itself, so a category a theme or plugin added
	// in pre_get_posts is not in the query's own filter yet.
	$tax      = array();
	$vars     = $query->query_vars;
	$with_tax = clone $query;
	$with_tax->parse_tax_query( $vars );
	if ( $with_tax->tax_query instanceof WP_Tax_Query && ! empty( $with_tax->tax_query->queries ) ) {
		$tax = $with_tax->tax_query->get_sql( 'prod', 'ID' );
	}

	$ids = epi_product_ids_by_sku( $term, $tax );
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
