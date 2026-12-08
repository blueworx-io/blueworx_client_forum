<?php
/**
 * Plugin Name: Forum test support — products found by SKU
 * Description: Test-only. Copied into the harness's mu-plugins by tests/forum-page-front.spec.js
 *              (with epi-test-woo-stand-in.php and epi-test-gallery-meta.php). Where WooCommerce is
 *              not installed, a page with the meta `_epi_test_sku` stands in for the product with that
 *              SKU, so a forum page's range can look it up. Never shipped: tests/ is outside the
 *              release allowlist.
 */

// A page stands in for a product; its SKU is set over REST.
add_action(
	'init',
	static function () {
		register_post_meta(
			'page',
			'_epi_test_sku',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => static function () {
					return current_user_can( 'edit_pages' );
				},
			)
		);
	}
);

// Declared after every plugin has loaded, and only where WooCommerce has not.
add_action(
	'init',
	static function () {
		if ( function_exists( 'wc_get_product_id_by_sku' ) || ! function_exists( 'epi_test_declare_woo_stand_ins' ) ) {
			return;
		}

		epi_test_declare_woo_stand_ins();

		// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed
		function wc_get_product_id_by_sku( $sku ) {
			$found = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'meta_key'       => '_epi_test_sku', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $sku, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);

			return $found ? (int) $found[0] : 0;
		}

		function wc_get_product( $id ) {
			if ( ! get_post( $id ) ) {
				return false;
			}

			$product = new WC_Product_Simple();
			$product->set_id( $id );
			$product->set_name( get_the_title( $id ) );
			$product->set_image_id( (int) get_post_meta( $id, '_thumbnail_id', true ) );

			return $product;
		}
		// phpcs:enable

		EPI_Featured_Image::init_marked();
	},
	20
);
