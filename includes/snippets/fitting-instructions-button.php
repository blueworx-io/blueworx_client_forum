<?php
/**
 * Frontend: Create Fitting Instruction Url
 *
 * Build a dynamic url to show product fitting sheet.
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
 * Whether the fitting-instructions sheet for a SKU exists at the DAM.
 *
 * The answer is kept for a day (a few minutes when the DAM could not be
 * reached), so a product page does not ask the DAM on every view.
 *
 * @param string $sku Product SKU.
 * @return bool
 */
function epi_fitting_instructions_exist( $sku ) {
	$key    = 'epi_fitting_' . md5( $sku );
	$answer = get_transient( $key );

	if ( 'yes' === $answer ) {
		return true;
	}

	if ( 'no' === $answer ) {
		return false;
	}

	$response = wp_remote_head( epi_fitting_instructions_url( $sku ) );

	if ( is_wp_error( $response ) ) {
		set_transient( $key, 'no', 5 * MINUTE_IN_SECONDS );
		return false;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );

	set_transient( $key, 200 === $code ? 'yes' : 'no', $code >= 500 || 0 === $code ? 5 * MINUTE_IN_SECONDS : DAY_IN_SECONDS );

	return 200 === $code;
}

/**
 * Where a SKU's fitting-instructions sheet lives (SKU + "ins.pdf").
 *
 * @param string $sku Product SKU.
 * @return string
 */
function epi_fitting_instructions_url( $sku ) {
	return sprintf(
		'https://dam.epim.online/forumlightingsolutions-fa30efa8-a381-454b-bacc-98b71331f5a2/Fitting%%20Instructions/%sins.pdf',
		$sku
	);
}

// === Dynamic Fitting Instructions Button Shortcode ===
add_shortcode(
	'fitting_instructions_button',
	function () {
		if ( ! is_product() ) {
			return ''; // only on single product pages
		}

		global $product;
		if ( ! $product ) {
			return '';
		}

		// get SKU
		$sku = $product->get_sku();
		if ( empty( $sku ) ) {
			return '';
		}

		// check if the file exists remotely (remembered for a day)
		if ( ! epi_fitting_instructions_exist( $sku ) ) {
			return ''; // donât render if file missing or unreachable
		}

		$url = epi_fitting_instructions_url( $sku );

		// return Elementor-compatible button HTML (unchanged)
		return '
    <div id="primary-custom-button" class="elementor-button-wrapper">
        <a href="' . esc_url( $url ) . '" class="elementor-button elementor-size-sm elementor-animation-flip" target="_blank" rel="noopener">
            <span class="elementor-button-content-wrapper">
                <span class="ui-btn-anim-wrapp">
                    <span class="elementor-button-text">FITTING INSTRUCTIONS</span>
                    <span class="elementor-button-text">FITTING INSTRUCTIONS</span>
                </span>
            </span>
        </a>
    </div>';
	}
);
