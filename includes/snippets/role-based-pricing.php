<?php
/**
 * Frontend: Display Dynamic User Pricing
 *
 * Display pricing depending on which role a user has been assigned.
 *
 * Moved verbatim from the Code Snippets plugin.
 *
 * @package ExternalProductImages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic pricing based on user role (percentage discounts)
 *
 * price_customer_1 â 60% off (pays 40%)
 * price_customer_2 â 55% off (pays 45%)
 * price_customer_3 â 60% off then * 1.17, shown as EUR
 * price_customer_4 â fixed price from product attribute "ECD-special-prices" (fallback: price_customer_1 * 0.40)
 * Admins â 60% off (pays 40%), the same as price_customer_1
 * Shop managers â price_customer_4 attribute price (fallback: price_customer_1 * 0.40)
 * All others â no discount
 */
add_filter( 'woocommerce_product_get_price', 'epi_role_based_price', 10, 2 );
add_filter( 'woocommerce_product_variation_get_price', 'epi_role_based_price', 10, 2 );
/**
 * What each pricing role pays, in the order they are checked: the share of
 * the regular price and the uplift on top of it, or 'attribute' for the
 * product's "ECD-special-prices" price.
 *
 * @return array<string, array<int, float>|string>
 */
function epi_role_price_rules() {
	return array(
		'administrator'    => array( 0.40, 1.0 ),
		'shop_manager'     => 'attribute',
		'price_customer_1' => array( 0.40, 1.0 ),
		'price_customer_2' => array( 0.45, 1.0 ),
		'price_customer_3' => array( 0.40, 1.17 ),
		'price_customer_4' => 'attribute',
	);
}

function epi_role_based_price( $price, $product ) {
	if ( ! $product instanceof WC_Product ) {
		return $price;
	}
	if ( is_admin() && ! wp_doing_ajax() ) {
		return $price;
	}
	$user = wp_get_current_user();
	if ( ! $user || ! $user->ID ) {
		return $price;
	}
	$base_price = (float) $product->get_regular_price( 'edit' );
	if ( $base_price <= 0 ) {
		return $base_price;
	}
	// The first role the user holds that has a rule; everyone else pays the regular price.
	$rules = epi_role_price_rules();
	$match = array_intersect( array_keys( $rules ), (array) $user->roles );
	if ( ! $match ) {
		return $base_price;
	}
	$rule = $rules[ reset( $match ) ];
	if ( 'attribute' === $rule ) {
		$attribute_price = epi_get_attribute_price( $product, 'ECD-special-prices' );
		return null !== $attribute_price ? $attribute_price : $base_price * 0.40;
	}
	return $base_price * $rule[0] * $rule[1];
}
/**
 * Helper: retrieve the fixed price from a global taxonomy product attribute.
 * WooCommerce prefixes global attribute slugs with 'pa_' and runs the name
 * through sanitize_title(), so "ECD-special-prices" becomes "pa_ecd-special-prices".
 * get_options() returns term IDs for taxonomy attributes, so we resolve the
 * term to get its name, which holds the actual price value.
 *
 * @param WC_Product $product
 * @param string     $attribute_slug  Base slug without 'pa_' prefix.
 * @return float|null
 */
function epi_get_attribute_price( $product, $attribute_slug ) {
	$attributes = $product->get_attributes();
	$key        = 'pa_' . sanitize_title( $attribute_slug );
	if ( ! isset( $attributes[ $key ] ) ) {
		// ePim now sends the price as a plain attribute ("ECD special prices"),
		// whose options hold the value itself rather than a term ID.
		$custom = $attributes[ sanitize_title( $attribute_slug ) ] ?? null;
		if ( ! $custom instanceof WC_Product_Attribute || $custom->is_taxonomy() ) {
			return null;
		}
		$value = trim( (string) current( $custom->get_options() ) );
		return is_numeric( $value ) ? (float) $value : null;
	}
	$attribute = $attributes[ $key ];
	$options   = $attribute->get_options();
	if ( empty( $options ) ) {
		return null;
	}
	$term = get_term( reset( $options ), $key );
	if ( is_wp_error( $term ) || ! $term instanceof WP_Term ) {
		return null;
	}
	$value = trim( $term->name );
	if ( ! is_numeric( $value ) ) {
		return null;
	}
	return (float) $value;
}
/**
 * Force EUR currency for price_customer_3 only
 */
add_filter(
	'woocommerce_currency',
	function ( $currency ) {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return $currency;
		}
		$roles = (array) $user->roles;
		if ( in_array( 'price_customer_3', $roles, true ) ) {
			return 'EUR';
		}
		return $currency;
	}
);
/**
 * Shortcode for Elementor / manual placement
 */
add_shortcode(
	'dynamic_product_price',
	function () {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$price_html = wc_price( $product->get_price() );
		return '<p class="price">' . $price_html . ' <span class="ex-vat-label">ex. VAT | Net Trade Including Discount</span></p>';
	}
);
