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

// Report the search query WordPress ran, so a spec can check it does not scan
// every product. Header values cannot hold newlines, so they are squashed.
add_filter(
	'posts_request',
	static function ( $request, $query ) {
		if ( $query->is_main_query() && $query->is_search() && ! headers_sent() ) {
			header( 'X-Epi-Test-Search-Sql: ' . preg_replace( '/\s+/', ' ', $request ) );
		}
		return $request;
	},
	99,
	2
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
						)
					);

					$sku = (string) $request->get_param( 'sku' );
					update_post_meta( $id, '_sku', $sku );
					// Marks the post as this fixture's, so cleanup leaves other specs' products alone.
					update_post_meta( $id, '_epi_test_fixture', 1 );

					global $wpdb;
					if ( $request->get_param( 'without_lookup_table' ) ) {
						// A shop whose lookup table is missing: only the SKU meta exists.
						$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wc_product_meta_lookup" );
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
					if ( get_option( 'epi_test_lookup_table_made' ) ) {
						$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wc_product_meta_lookup" );
						delete_option( 'epi_test_lookup_table_made' );
					}

					return array( 'removed' => count( $ids ) );
				},
			)
		);
	}
);
