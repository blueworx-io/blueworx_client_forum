<?php
/**
 * Feature registry for BlueWorx Lab | Forum Lighting.
 *
 * Declares every feature (moved Code Snippets scripts plus the plugin's own
 * gallery / meta viewer / change log) and boots the ones that are switched on
 * and whose dependencies are active. Each moved script lives verbatim under
 * includes/snippets/ and is only required when its feature is enabled.
 *
 * @package ExternalProductImages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists features and resolves their on/off state.
 *
 * @since 1.1.0
 */
final class EPI_Feature_Registry {

	/**
	 * Option holding the per-feature on/off flags.
	 */
	const OPTION = 'epi_feature_flags';

	/**
	 * Key inside the flags that records the one-time switch-off of the debug
	 * features on sites an older release had left them on. Not a feature id.
	 */
	const MIGRATED_KEY = '_debug_off_1';

	/**
	 * Features that start switched off until somebody switches them on: the two
	 * that print to every visitor's browser console. A list here rather than in
	 * the definitions, which are translated and so cannot be built this early.
	 */
	const DEFAULT_OFF = array( 'debug-log-user-role', 'debug-log-pricing' );

	/**
	 * The saved flags, read once per request.
	 *
	 * @var array|null
	 */
	private static $flags = null;

	/**
	 * Human labels for known dependencies.
	 *
	 * @var array
	 */
	private static $dependency_labels = array(
		'woocommerce' => 'WooCommerce',
		'elementor'   => 'Elementor',
		'acf'         => 'Advanced Custom Fields',
	);

	/**
	 * Ordered feature groups (key => display label).
	 *
	 * @return array
	 */
	public static function groups() {
		return array(
			'content'         => __( 'Content', 'blueworx_client_forum' ),
			'pricing'         => __( 'Pricing', 'blueworx_client_forum' ),
			'product-display' => __( 'Product display', 'blueworx_client_forum' ),
			'shop'            => __( 'Shop behaviour', 'blueworx_client_forum' ),
			'account'         => __( 'Account', 'blueworx_client_forum' ),
			'admin-email'     => __( 'Admin & email', 'blueworx_client_forum' ),
			'admin-product'   => __( 'Admin product tools', 'blueworx_client_forum' ),
			'tools'           => __( 'Tools', 'blueworx_client_forum' ),
			'debug'           => __( 'Debug', 'blueworx_client_forum' ),
		);
	}

	/**
	 * All feature definitions, keyed by id.
	 *
	 * Each definition: title, description, group, dangerous (bool),
	 * danger_message (string), dependencies (array), boot (callable).
	 *
	 * @return array
	 */
	public static function definitions() {
		$price_danger = __( 'This controls live store prices. Turning it off changes what customers see and pay. Are you sure?', 'blueworx_client_forum' );

		return array(
			// --- Content -------------------------------------------------.
			'forum-pages'                 => array(
				'title'          => __( 'Forum Pages', 'blueworx_client_forum' ),
				'description'    => __( 'Long-form support pages, edited under Forum Pages and placed with [forum_page].', 'blueworx_client_forum' ),
				'group'          => 'content',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => array( __CLASS__, 'boot_forum_pages' ),
			),
			'banner'                      => array(
				'title'          => __( 'Banner slider', 'blueworx_client_forum' ),
				'description'    => __( 'The home-page banner: an Elementor widget with the three designed slides built in, also placed with [forum_banner].', 'blueworx_client_forum' ),
				'group'          => 'content',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => array( __CLASS__, 'boot_banner' ),
			),

			// --- Pricing -------------------------------------------------.
			'role-based-pricing'          => array(
				'title'          => __( 'Role-based pricing', 'blueworx_client_forum' ),
				'description'    => __( 'Adjusts product prices by user role (customer 1-4, admins at the 60% trade price, shop managers), including the EUR switch for customer_3 and the [dynamic_product_price] shortcode.', 'blueworx_client_forum' ),
				'group'          => 'pricing',
				'dangerous'      => true,
				'danger_message' => $price_danger,
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'role-based-pricing.php' ),
			),
			'hide-prices-from-guests'     => array(
				'title'          => __( 'Hide prices from guests', 'blueworx_client_forum' ),
				'description'    => __( 'Logged-out visitors see no price; logged-in users see the ex-VAT price only.', 'blueworx_client_forum' ),
				'group'          => 'pricing',
				'dangerous'      => true,
				'danger_message' => $price_danger,
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'hide-prices-from-guests.php' ),
			),

			// --- Product display ----------------------------------------.
			'gallery'                     => array(
				'title'          => __( 'Product image gallery', 'blueworx_client_forum' ),
				'description'    => __( 'The Elementor product gallery widget (main image, thumbnails and looping arrows), fed from ePim or the WooCommerce gallery; also placed with [forum_product_gallery].', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => array( __CLASS__, 'boot_gallery' ),
			),
			'epim-featured-image'         => array(
				'title'          => __( 'ePim featured image', 'blueworx_client_forum' ),
				'description'    => __( 'Builds the WooCommerce featured image (shop, category, related, cart, checkout, search) from the product image ID using the external ePim asset URL.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => array( 'EPI_Featured_Image', 'init' ),
			),
			'epim-image-cache'            => array(
				'title'          => __( 'Keep ePim images in the browser', 'blueworx_client_forum' ),
				'description'    => __( 'Each visitor\'s browser keeps the ePim product images it has shown and reuses them for 7 days, instead of downloading them again on every page. Nothing is stored on this site. Turning it off also removes it from visitors\' browsers.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => array( 'EPI_Image_Cache', 'init' ),
			),
			'product-title-wrap'          => array(
				'title'          => __( 'Wrap long product names', 'blueworx_client_forum' ),
				'description'    => __( 'Long product names with no spaces break onto the next line instead of running out of their shop, category or search card.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => self::snippet( 'product-title-wrap.php' ),
			),
			'hide-internal-attributes'    => array(
				'title'          => __( 'Hide internal attributes', 'blueworx_client_forum' ),
				'description'    => __( 'Hides the internal pa_epim-*, pa_bullet-*, pa_ecd-* and "bullet" attributes from the product page.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'hide-internal-attributes.php' ),
			),
			'hide-na-attributes'          => array(
				'title'          => __( 'Hide empty / N/A attributes', 'blueworx_client_forum' ),
				'description'    => __( 'Removes attributes that have no value or are set to "N/A".', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'hide-na-attributes.php' ),
			),
			'breadcrumb-main-category'    => array(
				'title'          => __( 'Main category breadcrumbs', 'blueworx_client_forum' ),
				'description'    => __( 'Keeps the product breadcrumb on the main category path instead of the "Featured Products" path.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'breadcrumb-main-category.php' ),
			),
			'product-bullets'             => array(
				'title'          => __( 'Product bullets shortcode', 'blueworx_client_forum' ),
				'description'    => __( '[product_bullets] -renders the bullet attributes as a list.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'product-bullets.php' ),
			),
			'fitting-instructions-button' => array(
				'title'          => __( 'Fitting instructions button', 'blueworx_client_forum' ),
				'description'    => __( '[fitting_instructions_button] -builds the fitting-sheet PDF link from the SKU (only if the file exists).', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'fitting-instructions-button.php' ),
			),
			'datasheet-button'            => array(
				'title'          => __( 'Datasheet (spec sheet) button', 'blueworx_client_forum' ),
				'description'    => __( '[datasheet_button_alt] -builds the spec-sheet link from the SKU.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'datasheet-button.php' ),
			),
			'product-video-button'        => array(
				'title'          => __( 'Product video button', 'blueworx_client_forum' ),
				'description'    => __( '[product_video_button] -shows a Video button from the product video attribute, and hides that attribute from the list.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'product-video-button.php' ),
			),
			'product-category-filter'     => array(
				'title'          => __( 'Product filter widget', 'blueworx_client_forum' ),
				'description'    => __( '[product_category_filter] -the categories + lamp type / fitting class / IP rating / colour filter.', 'blueworx_client_forum' ),
				'group'          => 'product-display',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'product-category-filter.php' ),
			),

			// --- Shop behaviour -----------------------------------------.
			'hide-cart-for-guests'        => array(
				'title'          => __( 'Hide cart & purchasing for guests', 'blueworx_client_forum' ),
				'description'    => __( 'Makes products non-purchasable and removes Add-to-cart buttons for logged-out visitors.', 'blueworx_client_forum' ),
				'group'          => 'shop',
				'dangerous'      => true,
				'danger_message' => __( 'This currently blocks logged-out visitors from purchasing. Turning it off lets guests add products to the cart. Are you sure?', 'blueworx_client_forum' ),
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'hide-cart-for-guests.php' ),
			),
			'trim-shop-requests'          => array(
				'title'          => __( 'Trim wasted shop requests', 'blueworx_client_forum' ),
				'description'    => __( 'Guests who follow an add-to-cart link go straight back to the page, with no cart checks or mini-cart for them; logged-in users get quick add-to-cart on shop pages; search engines are asked to stay off add-to-cart links; and product lists with page numbers show at most 48 products a page.', 'blueworx_client_forum' ),
				'group'          => 'shop',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => self::snippet( 'trim-shop-requests.php' ),
			),
			'restrict-search'             => array(
				'title'          => __( 'Restrict search to products', 'blueworx_client_forum' ),
				'description'    => __( 'Site search returns only WooCommerce products, and finds them by SKU as well as by name.', 'blueworx_client_forum' ),
				'group'          => 'shop',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => self::snippet( 'restrict-search.php' ),
			),
			'search-result-sku'           => array(
				'title'          => __( 'Show SKU in search results', 'blueworx_client_forum' ),
				'description'    => __( 'Search result cards show the product SKU in place of the short description.', 'blueworx_client_forum' ),
				'group'          => 'shop',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'search-result-sku.php' ),
			),
			'shop-card-sku'               => array(
				'title'          => __( 'Show SKU on shop cards', 'blueworx_client_forum' ),
				'description'    => __( 'Shop and category cards show "SKU: …" under the product name.', 'blueworx_client_forum' ),
				'group'          => 'shop',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'shop-card-sku.php' ),
			),

			// --- Account ------------------------------------------------.
			'acf-account-details'         => array(
				'title'          => __( 'Account details (ACF)', 'blueworx_client_forum' ),
				'description'    => __( '[show_user_acf_fields] -shows the logged-in user account number, rep, manager and contact details.', 'blueworx_client_forum' ),
				'group'          => 'account',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'acf' ),
				'boot'           => self::snippet( 'acf-account-details.php' ),
			),

			// --- Admin & email ------------------------------------------.
			'email-footer'                => array(
				'title'          => __( 'Clean WooCommerce email footer', 'blueworx_client_forum' ),
				'description'    => __( 'Removes the "Process your orders on the go. Get the app." text from WooCommerce order emails.', 'blueworx_client_forum' ),
				'group'          => 'admin-email',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'email-footer.php' ),
			),
			'catalogue-ordering'          => array(
				'title'          => __( 'Catalogue drag-ordering', 'blueworx_client_forum' ),
				'description'    => __( 'Drag-and-drop manual ordering for the "catalogue" post type in the admin list.', 'blueworx_client_forum' ),
				'group'          => 'admin-email',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => self::snippet( 'catalogue-ordering.php' ),
			),

			// --- Admin product tools (existing plugin features) ---------.
			'meta-viewer'                 => array(
				'title'          => __( 'Product metadata viewer', 'blueworx_client_forum' ),
				'description'    => __( 'The searchable product metadata viewer plus the "Last updated" product list column.', 'blueworx_client_forum' ),
				'group'          => 'admin-product',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => array( 'EPI_Product_Meta', 'init' ),
			),
			'change-log'                  => array(
				'title'          => __( 'Product change log', 'blueworx_client_forum' ),
				'description'    => __( 'Keeps the last two updates to each product from ePim or from staff, showing each changed field before and after.', 'blueworx_client_forum' ),
				'group'          => 'admin-product',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => array( 'EPI_Product_Change_Log', 'init' ),
			),
			'epim-pull'                   => array(
				'title'          => __( 'ePim product pull', 'blueworx_client_forum' ),
				'description'    => __( 'Pulls products from ePim once a day and on demand, matched by SKU, and records every pull under Products > Product import.', 'blueworx_client_forum' ),
				'group'          => 'admin-product',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => array( __CLASS__, 'boot_epim_pull' ),
			),

			// --- Tools --------------------------------------------------.
			'image-purge'                 => array(
				'title'          => __( 'Product image purge tool', 'blueworx_client_forum' ),
				'description'    => __( 'Adds Tools > Purge Product Images: scan, then batch-delete product-only media (with confirmations). Turning this off only hides the tool - it deletes nothing.', 'blueworx_client_forum' ),
				'group'          => 'tools',
				'dangerous'      => true,
				'danger_message' => __( 'This hides the permanent image-deletion tool from the Tools menu. Turning it off will not delete anything. Are you sure?', 'blueworx_client_forum' ),
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'class-epi-one-time-wc-product-image-purge.php' ),
			),

			// --- Debug --------------------------------------------------.
			'debug-log-user-role'         => array(
				'title'          => __( 'Log user role (debug)', 'blueworx_client_forum' ),
				'description'    => __( 'Prints the current user role to the browser console. Note: visible to every visitor when on.', 'blueworx_client_forum' ),
				'group'          => 'debug',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array(),
				'boot'           => self::snippet( 'debug-log-user-role.php' ),
			),
			'debug-log-pricing'           => array(
				'title'          => __( 'Log product pricing (debug)', 'blueworx_client_forum' ),
				'description'    => __( 'On single product pages, prints the user role, the original vs live calculated price, and every role-based pricing tier to the browser console. Note: visible to every visitor when on.', 'blueworx_client_forum' ),
				'group'          => 'debug',
				'dangerous'      => false,
				'danger_message' => '',
				'dependencies'   => array( 'woocommerce' ),
				'boot'           => self::snippet( 'debug-log-pricing.php' ),
			),
		);
	}

	/**
	 * Build a boot callback that requires a verbatim snippet file.
	 *
	 * @param string $file Filename within includes/snippets/.
	 * @return callable
	 */
	private static function snippet( $file ) {
		return function () use ( $file ) {
			require EPI_PLUGIN_DIR . 'includes/snippets/' . $file;
		};
	}

	/**
	 * Boot the Forum Pages record type, its editor and its front end.
	 *
	 * @return void
	 */
	public static function boot_forum_pages() {
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-forum-page-type.php';
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-forum-page-editor.php';
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-forum-page-renderer.php';
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-forum-page-seed.php';

		EPI_Forum_Page_Type::init();
		EPI_Forum_Page_Editor::init();
		EPI_Forum_Page_Renderer::init();
		EPI_Forum_Page_Seed::init();
	}

	/**
	 * Boot the banner slider: the shortcode everywhere, the widget when
	 * Elementor is there to ask for it.
	 *
	 * @return void
	 */
	public static function boot_banner() {
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-banner.php';

		EPI_Banner::init();

		add_action(
			'elementor/widgets/register',
			static function ( $widgets_manager ) {
				require_once EPI_PLUGIN_DIR . 'includes/class-epi-banner-widget.php';
				$widgets_manager->register( new \EPI_Banner_Widget() );
			}
		);
	}

	/**
	 * Boot the product gallery: the shortcode always, the widget when Elementor is there.
	 *
	 * @return void
	 */
	public static function boot_gallery() {
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-images-provider.php';
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-gallery.php';

		EPI_Gallery::init();

		add_action(
			'elementor/widgets/register',
			static function ( $widgets_manager ) {
				require_once EPI_PLUGIN_DIR . 'includes/class-epi-widget.php';
				$widgets_manager->register( new \EPI_Widget() );
			}
		);
	}

	/**
	 * Boot the ePim pull. It requires its own files so the feature can be
	 * switched off without loading any of them.
	 *
	 * @return void
	 */
	public static function boot_epim_pull() {
		require_once EPI_PLUGIN_DIR . 'includes/pull/class-epi-pull.php';
		EPI_Pull::boot();
	}

	/**
	 * The saved flags, read once per request.
	 *
	 * Every feature switch lives in this one setting, so the many on/off checks
	 * made while a page loads cost one read between them. The setting is
	 * autoloaded, so on most requests that read is already in WordPress's
	 * single load of settings.
	 *
	 * The first read after the update also switches the debug features off on a
	 * site that had them on: they print to every visitor's console and were
	 * only ever meant for a short look. Anybody who switches one back on keeps it.
	 * That one write also moves a setting an older release saved without
	 * autoload over to autoload.
	 *
	 * @return array
	 */
	private static function flags() {
		if ( null !== self::$flags ) {
			return self::$flags;
		}

		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		if ( $saved && empty( $saved[ self::MIGRATED_KEY ] ) ) {
			foreach ( self::DEFAULT_OFF as $id ) {
				$saved[ $id ] = false;
			}

			$saved[ self::MIGRATED_KEY ] = true;
			update_option( self::OPTION, $saved, true );
		}

		self::$flags = $saved;

		return self::$flags;
	}

	/**
	 * Whether a feature is switched on. A feature nobody has chosen for is on,
	 * unless it is one of the debug features, which start off.
	 *
	 * @param string $id Feature id.
	 * @return bool
	 */
	public static function is_enabled( $id ) {
		$flags = self::flags();

		if ( ! array_key_exists( $id, $flags ) ) {
			return ! in_array( $id, self::DEFAULT_OFF, true );
		}

		return ! empty( $flags[ $id ] );
	}

	/**
	 * Whether a single dependency is active.
	 *
	 * @param string $dependency Dependency key.
	 * @return bool
	 */
	public static function dependency_active( $dependency ) {
		switch ( $dependency ) {
			case 'woocommerce':
				return class_exists( 'WooCommerce' );
			case 'elementor':
				return (bool) did_action( 'elementor/loaded' );
			case 'acf':
				return function_exists( 'get_field' );
		}

		return true;
	}

	/**
	 * Labels of any inactive dependencies for a feature.
	 *
	 * @param array $dependencies Dependency keys.
	 * @return string[]
	 */
	public static function missing_dependencies( $dependencies ) {
		$missing = array();

		foreach ( (array) $dependencies as $dependency ) {
			if ( ! self::dependency_active( $dependency ) ) {
				$missing[] = isset( self::$dependency_labels[ $dependency ] )
					? self::$dependency_labels[ $dependency ]
					: $dependency;
			}
		}

		return $missing;
	}

	/**
	 * Boot every enabled, dependency-satisfied feature.
	 *
	 * @return void
	 */
	public static function boot() {
		foreach ( self::definitions() as $id => $definition ) {
			if ( ! self::is_enabled( $id ) ) {
				continue;
			}

			if ( self::missing_dependencies( $definition['dependencies'] ) ) {
				continue;
			}

			if ( is_callable( $definition['boot'] ) ) {
				call_user_func( $definition['boot'] );
			}
		}
	}

	/**
	 * Persist the on/off flags from submitted feature ids.
	 *
	 * Every known feature is written explicitly: present in the list = on,
	 * absent = off.
	 *
	 * @param array $enabled_ids Feature ids that were left switched on.
	 * @return void
	 */
	public static function save( $enabled_ids ) {
		$enabled_ids = is_array( $enabled_ids ) ? array_map( 'sanitize_key', $enabled_ids ) : array();
		$flags       = array();

		foreach ( array_keys( self::definitions() ) as $id ) {
			$flags[ $id ] = in_array( $id, $enabled_ids, true );
		}

		// Saving a choice settles the debug defaults: nothing is switched off behind anybody's back later.
		$flags[ self::MIGRATED_KEY ] = true;

		update_option( self::OPTION, $flags, true );
		self::$flags = $flags;
	}
}
