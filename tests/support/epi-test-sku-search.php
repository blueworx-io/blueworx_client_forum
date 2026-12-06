<?php
/**
 * Plugin Name: Forum test support — products with a SKU, without WooCommerce
 * Description: Test-only. Copied into the harness's mu-plugins by tests/product-search.spec.js
 *              so a spec can make a searchable product with a SKU. Never shipped: tests/ is
 *              outside the release allowlist.
 */

// The harness has no WooCommerce, so there is no product post type. Register a
// bare one, searchable like WooCommerce's, so the site search has products to find.
add_action(
	'init',
	static function () {
		if ( post_type_exists( 'product' ) ) {
			return;
		}

		register_post_type(
			'product',
			array(
				'public'              => true,
				'exclude_from_search' => false,
				'label'               => 'Products',
			)
		);
	}
);

// WooCommerce hides a product from search with a term in this taxonomy. Register
// a bare one so a spec can use it.
add_action(
	'init',
	static function () {
		if ( ! taxonomy_exists( 'product_visibility' ) ) {
			register_taxonomy( 'product_visibility', 'product', array( 'public' => false ) );
		}
		// A category-like taxonomy of this fixture's own (the import specs register their
		// own private product_cat, which would ignore a filter), filterable on a search
		// as ?epi_test_cat=slug.
		if ( ! taxonomy_exists( 'epi_test_cat' ) ) {
			register_taxonomy(
				'epi_test_cat',
				'product',
				array(
					'public'    => true,
					'query_var' => 'epi_test_cat',
				)
			);
		}
	}
);

// WooCommerce keeps every product and variation SKU in an indexed lookup table.
// The harness has no WooCommerce, so make the same table (same name, same
// columns that matter, same index on sku) for the search to read.
function epi_test_ensure_lookup_table() {
	global $wpdb;

	$table = $wpdb->prefix . 'wc_product_meta_lookup';
	// Remember that this fixture made the table, so cleanup drops only its own.
	if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
		update_option( 'epi_test_lookup_table_made', 1, false );
	}
	$wpdb->query(
		"CREATE TABLE IF NOT EXISTS {$table} (
			product_id bigint(20) NOT NULL,
			sku varchar(100) DEFAULT '',
			PRIMARY KEY  (product_id),
			KEY sku (sku(50))
		)"
	);

	return $table;
}

// WooCommerce's own lookup of its visibility term ids, keyed by term name. The
// harness has no WooCommerce, so stand in for it the way WooCommerce writes it, and
// count the calls so a spec can check the search asks WooCommerce rather than
// finding the terms itself.
if ( ! function_exists( 'wc_get_product_visibility_term_ids' ) ) {
	function wc_get_product_visibility_term_ids() {
		$GLOBALS['epi_test_visibility_calls'] = ( $GLOBALS['epi_test_visibility_calls'] ?? 0 ) + 1;
		if ( ! taxonomy_exists( 'product_visibility' ) ) {
			return array();
		}
		$ids = array();
		foreach ( (array) get_terms(
			array(
				'taxonomy'   => 'product_visibility',
				'hide_empty' => false,
			)
		) as $term ) {
			$ids[ $term->name ] = absint( $term->term_taxonomy_id );
		}
		return wp_parse_args(
			$ids,
			array(
				'exclude-from-search' => 0,
				'outofstock'          => 0,
			)
		);
	}
}

// Count the queries that read through the SKUs with a "contains" match (a leading
// wildcard, which no index can serve): each one is a scan of the products. A search
// must not scan twice.
add_filter(
	'query',
	static function ( $sql ) {
		global $wpdb, $epi_test_sku_scans;
		$plain = $wpdb->remove_placeholder_escape( $sql );
		if ( preg_match( "/LIKE '%[^']/", $plain ) && ( false !== strpos( $plain, '_sku' ) || false !== strpos( $plain, 'wc_product_meta_lookup' ) ) ) {
			$epi_test_sku_scans = ( $epi_test_sku_scans ?? 0 ) + 1;
		}
		// A read of the lookup table must filter on the start of the code ("l.sku LIKE 'c%'"),
		// which its sku index can serve. One that only matches through REPLACE() or a
		// leading wildcard reads every row. Count both kinds so a spec can check.
		if ( false !== strpos( $plain, 'wc_product_meta_lookup' ) && 0 === stripos( ltrim( $plain ), 'SELECT' ) ) {
			// The first filter must be nothing but start-of-code matches ("l.sku LIKE 'c%'",
			// joined by OR, in any case): any other alternative could match without a
			// prefix and let the whole table be read. Quoted text is matched whole, so a
			// bracket or OR inside a typed code is not mistaken for SQL.
			$alt     = 'l\.sku\s+LIKE\s+\'(?:\\\\.|[^%_\'\\\\])(?:[^\'\\\\]|\\\\.)*\'';
			$indexed = (bool) preg_match( '~WHERE\s*\(\s*' . $alt . '(?:\s+OR\s+' . $alt . ')*\s*\)\s*AND~i', $plain );
			$key             = $indexed ? 'epi_test_lookup_indexed' : 'epi_test_lookup_unindexed';
			$GLOBALS[ $key ] = ( $GLOBALS[ $key ] ?? 0 ) + 1;
		}
		return $sql;
	}
);

// Report the search query WordPress ran, so a spec can check it does not scan
// every product. Header values cannot hold newlines, so they are squashed.
add_filter(
	'posts_request',
	static function ( $request, $query ) {
		if ( $query->is_main_query() && $query->is_search() && ! headers_sent() ) {
			header( 'X-Epi-Test-Search-Sql: ' . preg_replace( '/\s+/', ' ', $request ) );
			header( 'X-Epi-Test-Sku-Scans: ' . (int) ( $GLOBALS['epi_test_sku_scans'] ?? 0 ) );
			header( 'X-Epi-Test-Lookup-Indexed: ' . (int) ( $GLOBALS['epi_test_lookup_indexed'] ?? 0 ) );
			header( 'X-Epi-Test-Lookup-Unindexed: ' . (int) ( $GLOBALS['epi_test_lookup_unindexed'] ?? 0 ) );
			header( 'X-Epi-Test-Visibility-Calls: ' . (int) ( $GLOBALS['epi_test_visibility_calls'] ?? 0 ) );
		}
		return $request;
	},
	99,
	2
);

// A theme or plugin that adds a category filter while the query is being set up
// (the pre_get_posts hook), as ?epi_test_late_cat=slug does here.
add_action(
	'pre_get_posts',
	static function ( $query ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() && $query->is_main_query() && $query->is_search() && ! empty( $_GET['epi_test_late_cat'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$query->set( 'epi_test_cat', sanitize_title( wp_unslash( $_GET['epi_test_late_cat'] ) ) );
		}
	},
	20
);

// POST epi-test/v1/sku-product { title, sku } makes a published product whose
// SKU is stored where WooCommerce keeps it.
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'epi-test/v1',
			'/sku-product',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					// With a parent, make a variation of that product, as WooCommerce does.
					$parent = (int) $request->get_param( 'parent' );
					$id     = wp_insert_post(
						array(
							'post_type'     => $parent ? 'product_variation' : 'product',
							'post_status'   => (string) ( $request->get_param( 'status' ) ?: 'publish' ),
							'post_parent'   => $parent,
							'post_title'    => (string) $request->get_param( 'title' ),
							'post_password' => (string) $request->get_param( 'password' ),
							'post_author'   => (int) ( $request->get_param( 'author' ) ?: get_current_user_id() ),
						)
					);

					$sku = (string) $request->get_param( 'sku' );
					update_post_meta( $id, '_sku', $sku );
					if ( $request->get_param( 'out_of_stock' ) ) {
						// WooCommerce's out-of-stock visibility term.
						wp_set_object_terms( $id, 'outofstock', 'product_visibility' );
						if ( $request->get_param( 'change_visibility_slug' ) ) {
							// An import can change the term's slug; WooCommerce finds it by name.
							$term = get_term_by( 'name', 'outofstock', 'product_visibility' );
							// Remember the slug it had, so cleanup puts back exactly that.
							if ( false === get_option( 'epi_test_oos_slug_before' ) ) {
								update_option( 'epi_test_oos_slug_before', array( $term->slug ), false );
							}
							wp_update_term( $term->term_id, 'product_visibility', array( 'slug' => 'oos-renamed-' . $term->term_id ) );
						}
					}
					if ( $request->get_param( 'hide_out_of_stock' ) ) {
						// The shop setting that hides out-of-stock products from search. Remember
						// what it was, so cleanup puts it back rather than deleting it.
						if ( false === get_option( 'epi_test_hide_oos_before' ) ) {
							update_option( 'epi_test_hide_oos_before', array( get_option( 'woocommerce_hide_out_of_stock_items', null ) ), false );
						}
						update_option( 'woocommerce_hide_out_of_stock_items', 'yes' );
					}
					if ( $request->get_param( 'category' ) ) {
						wp_set_object_terms( $id, (string) $request->get_param( 'category' ), 'epi_test_cat' );
					}
					if ( $request->get_param( 'hidden_from_search' ) ) {
						// WooCommerce's "hidden from search" visibility term.
						wp_set_object_terms( $id, 'exclude-from-search', 'product_visibility' );
					}
					// Marks the post as this fixture's, so cleanup leaves other specs' products alone.
					update_post_meta( $id, '_epi_test_fixture', 1 );

					global $wpdb;
					if ( $request->get_param( 'without_lookup_table' ) ) {
						// A shop whose lookup table is missing: only the SKU meta exists. A table
						// this fixture made is dropped; a real one is set aside under another name
						// and put back by the cleanup, never lost.
						$table = $wpdb->prefix . 'wc_product_meta_lookup';
						if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
							if ( get_option( 'epi_test_lookup_table_made' ) ) {
								$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
							} else {
								// If the rename fails (a backup is already there), stop: nothing is lost.
								if ( false === $wpdb->query( "RENAME TABLE {$table} TO {$table}_epi_held" ) ) {
									return new WP_Error( 'epi_test_rename_failed', 'Could not set the lookup table aside.', array( 'status' => 500 ) );
								}
								update_option( 'epi_test_lookup_table_held', 1, false );
							}
						}
					} elseif ( $request->get_param( 'skip_lookup_row' ) ) {
						// A lookup table that is out of date: it exists, but this product is not in it.
						epi_test_ensure_lookup_table();
					} else {
						// Where WooCommerce also writes it.
						$wpdb->insert(
							epi_test_ensure_lookup_table(),
							array(
								'product_id' => $id,
								// A lookup row that disagrees with the product's SKU: an import that changed it.
								'sku'        => (string) ( $request->get_param( 'lookup_sku' ) ?? $sku ),
							)
						);
					}

					return array( 'id' => $id );
				},
			)
		);
	}
);

// POST epi-test/v1/sku-author { login, password } makes an author, who may not read
// other people's private products, and reports the id.
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'epi-test/v1',
			'/sku-author',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					$login = (string) $request->get_param( 'login' );
					$id    = username_exists( $login );
					if ( ! $id ) {
						$id = wp_insert_user(
							array(
								'user_login' => $login,
								'user_pass'  => (string) $request->get_param( 'password' ),
								'user_email' => $login . '@example.test',
								'role'       => 'author',
							)
						);
						// Marks the account as this fixture's, so cleanup leaves other accounts alone.
						update_user_meta( $id, '_epi_test_fixture', 1 );
					}
					return array( 'id' => (int) $id );
				},
			)
		);
	}
);

// POST epi-test/v1/sku-products-clear removes every product this support made,
// and the lookup table, so the spec leaves the shared site as it found it. Other
// specs count the products on the site.
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'epi-test/v1',
			'/sku-products-clear',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function () {
					global $wpdb;

					$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_epi_test_fixture'" );
					foreach ( $ids as $id ) {
						wp_delete_post( (int) $id, true );
					}
					$before = get_option( 'epi_test_hide_oos_before' );
					if ( is_array( $before ) ) {
						if ( null === $before[0] ) {
							delete_option( 'woocommerce_hide_out_of_stock_items' );
						} else {
							update_option( 'woocommerce_hide_out_of_stock_items', $before[0] );
						}
						delete_option( 'epi_test_hide_oos_before' );
					}

					// The out-of-stock term's slug, if a spec renamed it: back to what it was.
					$slug_before = get_option( 'epi_test_oos_slug_before' );
					if ( is_array( $slug_before ) ) {
						$term = get_term_by( 'name', 'outofstock', 'product_visibility' );
						if ( $term ) {
							wp_update_term( $term->term_id, 'product_visibility', array( 'slug' => $slug_before[0] ) );
						}
						delete_option( 'epi_test_oos_slug_before' );
					}
					$term = get_term_by( 'name', 'outofstock', 'product_visibility' );

					// The authors this fixture made.
					require_once ABSPATH . 'wp-admin/includes/user.php';
					foreach ( $wpdb->get_col( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_epi_test_fixture'" ) as $user_id ) {
						wp_delete_user( (int) $user_id );
					}

					if ( get_option( 'epi_test_lookup_table_made' ) ) {
						$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wc_product_meta_lookup" );
						delete_option( 'epi_test_lookup_table_made' );
					}
					// A real lookup table set aside by the missing-table spec goes back.
					if ( get_option( 'epi_test_lookup_table_held' ) ) {
						$table = $wpdb->prefix . 'wc_product_meta_lookup';
						// Only swap back when the set-aside copy is really there.
						if ( "{$table}_epi_held" === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', "{$table}_epi_held" ) ) ) {
							$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
							$wpdb->query( "RENAME TABLE {$table}_epi_held TO {$table}" );
						}
						delete_option( 'epi_test_lookup_table_held' );
					}

					// The categories the search specs made (this taxonomy is the fixture's own).
					foreach ( (array) get_terms( array( 'taxonomy' => 'epi_test_cat', 'hide_empty' => false, 'fields' => 'ids' ) ) as $cat_id ) {
						wp_delete_term( (int) $cat_id, 'epi_test_cat' );
					}

					return array(
						'removed'         => count( $ids ),
						'outofstock_slug' => $term ? $term->slug : null,
					);
				},
			)
		);
	}
);
