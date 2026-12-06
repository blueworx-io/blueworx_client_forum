<?php
/**
 * Plugin Name: Forum test support — speed fixes
 * Description: Test-only. Copied into the harness's mu-plugins by tests/speed-fixes.spec.js.
 *              Lets the spec set the feature flags the way an older release left them, read how
 *              they are stored, and count the checks made for a fitting-instructions sheet
 *              (answered in-process, so the single-threaded harness never asks itself).
 *              Never shipped: tests/ is outside the release allowlist.
 */

// Stand in for the DAM: a SKU holding "good" has a sheet, every other SKU 404s. Each ask is counted.
add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		if ( false === strpos( $url, 'Fitting%20Instructions' ) ) {
			return $preempt;
		}

		update_option( 'epi_test_dam_asks', (int) get_option( 'epi_test_dam_asks', 0 ) + 1, false );

		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => false !== strpos( $url, 'good' ) ? 200 : 404,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

add_action(
	'rest_api_init',
	static function () {
		$can = static function () {
			return current_user_can( 'manage_options' );
		};

		// POST flags=<json>: store the flags exactly as given, as an older release did (not autoloaded, no marker).
		register_rest_route(
			'epi-test/v1',
			'/flags',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $request ) {
					global $wpdb;
					$wpdb->delete( $wpdb->options, array( 'option_name' => 'epi_feature_flags' ) );
					wp_cache_delete( 'epi_feature_flags', 'options' );
					wp_cache_delete( 'alloptions', 'options' );
					if ( $request->get_param( 'flags' ) ) {
						add_option( 'epi_feature_flags', json_decode( (string) $request->get_param( 'flags' ), true ), '', false );
					}
					return array( 'ok' => true );
				},
			)
		);

		// GET: how the flags are stored.
		register_rest_route(
			'epi-test/v1',
			'/flags-stored',
			array(
				'methods'             => 'GET',
				'permission_callback' => $can,
				'callback'            => static function () {
					global $wpdb;
					wp_cache_delete( 'epi_feature_flags', 'options' );
					wp_cache_delete( 'alloptions', 'options' );
					return array(
						'autoload' => $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'epi_feature_flags' ) ),
						'flags'    => get_option( 'epi_feature_flags', null ),
					);
				},
			)
		);

		// GET sku=...: ask twice whether the sheet exists; report the answers and how often the DAM was asked.
		register_rest_route(
			'epi-test/v1',
			'/fitting',
			array(
				'methods'             => 'GET',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( ! function_exists( 'epi_fitting_instructions_exist' ) ) {
						require EPI_PLUGIN_DIR . 'includes/snippets/fitting-instructions-button.php';
					}
					$sku = (string) $request->get_param( 'sku' );
					delete_transient( 'epi_fitting_' . md5( $sku ) );
					update_option( 'epi_test_dam_asks', 0, false );
					$first  = epi_fitting_instructions_exist( $sku );
					$second = epi_fitting_instructions_exist( $sku );
					return array(
						'first'  => $first,
						'second' => $second,
						'asks'   => (int) get_option( 'epi_test_dam_asks', 0 ),
					);
				},
			)
		);
	}
);

// Marks any request that got as far as WordPress's own start-up ("init"). The worker
// script is answered before that, so it never carries the mark.
add_action(
	'init',
	static function () {
		if ( ! headers_sent() ) {
			header( 'X-Epi-Woke: 1' );
		}
	}
);
