<?php
/**
 * Plugin Name:       BlueWorx Lab | Forum Lighting
 * Plugin URI:        https://blueworx.io/
 * Description:        Site functionality plugin for Forum Lighting. A control centre under Settings > BlueWorx Lab switches features on or off, including the WooCommerce product gallery, metadata tools, pricing rules and more.
 * Version:           1.26.1
 * Author:            BlueWorx
 * Author URI:        https://blueworx.io/
 * Text Domain:       blueworx_client_forum
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 *
 * @package ExternalProductImages
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core plugin constants.
 */
define( 'EPI_VERSION', '1.26.1' );
define( 'EPI_PLUGIN_FILE', __FILE__ );
define( 'EPI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EPI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
// The one file on a GitHub release that is the installable plugin: <folder>-<version>.zip.
// Anything else attached to a release (a PDF, another zip) is never installed.
define( 'EPI_RELEASE_ZIP_PATTERN', '#^blueworx_client_forum-[0-9]+\.[0-9]+\.[0-9]+[^/]*\.zip$#i' );
// Overridable so the tests can stand in for ePim without reaching the real one.
if ( ! defined( 'EPI_EPIM_IMAGE_BASE' ) ) {
	define( 'EPI_EPIM_IMAGE_BASE', 'https://epim.online/webproduct/assetimage/' );
}
// The size, in pixels, of the larger ePim picture shown on the product page and zoom.
// ePim scales the original down to fit, never up.
if ( ! defined( 'EPI_EPIM_LARGE_PX' ) ) {
	define( 'EPI_EPIM_LARGE_PX', 1200 );
}

/*
 * Answer a request for the ePim image worker script now, before the other
 * plugins' hooks, the theme and WordPress's own start-up have run. Browsers
 * ask for it on every visit once their copy is a day old.
 */
require_once EPI_PLUGIN_DIR . 'includes/class-epi-image-cache.php';
EPI_Image_Cache::serve_if_asked();

/*
 * The shared admin design system, then the page editor library that enqueues
 * against it. This order matters: the design system's registrar decides which
 * copy on the site wins, and that has to be settled before anything enqueues.
 */
require_once EPI_PLUGIN_DIR . 'assets/blueworx-admin-design.php';
require_once EPI_PLUGIN_DIR . 'blueworx-page-editor/blueworx-page-editor.php';

/*
 * Self-updating from GitHub Releases. The site checks this repo's releases and
 * installs the zip attached to one, exactly like a wordpress.org update, so
 * nobody uploads a zip to update the plugin.
 *
 * This block must stay at file scope — the "use" import below cannot live
 * inside a function, closure or conditional.
 */
require_once plugin_dir_path( __FILE__ ) . 'plugin-update-checker/plugin-update-checker.php';

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$blueworx_update_checker = PucFactory::buildUpdateChecker(
	'https://github.com/blueworx-io/blueworx_client_forum/',
	__FILE__,
	// Must equal the plugin's folder name on the site, and the release
	// workflow's `plugin_slug` input. If the three disagree, WordPress installs
	// the update as a second copy and deactivates the original.
	'blueworx_client_forum'
);

/*
 * The repo is public, so no token is needed. If it is ever made private again,
 * the site needs a read-only token to see releases at all. It lives in
 * wp-config.php, never in the plugin and never in the repo:
 *
 *     define( 'BLUEWORX_PLUGIN_UPDATE_TOKEN', 'github_pat_...' );
 */
if ( defined( 'BLUEWORX_PLUGIN_UPDATE_TOKEN' ) && BLUEWORX_PLUGIN_UPDATE_TOKEN ) {
	$blueworx_update_checker->setAuthentication( BLUEWORX_PLUGIN_UPDATE_TOKEN );
}

/*
 * Install the zip attached to the Release, not GitHub's auto-generated source
 * tarball — the tarball extracts to a differently named folder, which
 * WordPress treats as a different plugin.
 */
$blueworx_update_checker->getVcsApi()->enableReleaseAssets( EPI_RELEASE_ZIP_PATTERN );

/*
 * Install those releases without anybody pressing Update. This switches
 * automatic updates on for this plugin only; every other plugin keeps whatever
 * setting the site gave it.
 */
require_once EPI_PLUGIN_DIR . 'includes/auto-updates.php';

/**
 * Main plugin bootstrap class.
 *
 * Keeps everything in a single instance so we never leak globals and so
 * activation stays safe even when the dependencies (Elementor / WooCommerce)
 * are missing.
 *
 * @since 1.0.0
 */
final class EPI_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var EPI_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return EPI_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor. Hooks are registered late so we can check dependencies first.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Create plugin database tables on activation.
	 *
	 * @return void
	 */
	public static function activate() {
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-product-change-log.php';
		require_once EPI_PLUGIN_DIR . 'includes/pull/class-epi-pull.php';
		EPI_Product_Change_Log::install();
		EPI_Pull::install();
	}

	/**
	 * Stop the daily ePim pull, and any batch still queued, when the plugin is
	 * switched off.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'epi_pull_daily' );
		wp_unschedule_hook( 'epi_pull_batch' );
		delete_option( 'epi_pull_lock' );
	}

	/**
	 * Initialise the plugin once all other plugins are loaded.
	 *
	 * Activation-safe: if Elementor or WooCommerce are unavailable we simply
	 * show an admin notice and bail out without fatal errors.
	 *
	 * @return void
	 */
	public function init() {
		// The feature registry and control page always load so the settings
		// page works even when a dependency (WooCommerce / Elementor) is missing.
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-feature-registry.php';
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-lab-page.php';

		EPI_Lab_Page::init();

		// The ePim image worker is served even with its feature off, so that
		// switching it off can remove it from visitors' browsers. (Normally it
		// has already been answered, see EPI_Image_Cache::serve_if_asked().)
		EPI_Image_Cache::register_worker_endpoint();

		// Always on, whatever features are switched off: a product the ePim
		// pull has given ePim pictures keeps them, or opening it in the admin
		// would let WooCommerce wipe its gallery.
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-images-provider.php';
		EPI_Images_Provider::protect_epim_pictures();

		// A switched product's featured image is an ePim picture number. Page
		// builders and themes that ask the media library for it get the ePim
		// picture instead of nothing.
		require_once EPI_PLUGIN_DIR . 'includes/class-epi-featured-image.php';
		EPI_Featured_Image::init_media_lookup();

		// Most features need WooCommerce. Load the existing product classes (so
		// their static helpers stay available regardless of which features are
		// switched on) and keep the change-log table up to date when
		// WooCommerce is active; otherwise show a gentle notice.
		if ( class_exists( 'WooCommerce' ) ) {
			require_once EPI_PLUGIN_DIR . 'includes/class-epi-images-provider.php';
			require_once EPI_PLUGIN_DIR . 'includes/class-epi-featured-image.php';
			require_once EPI_PLUGIN_DIR . 'includes/class-epi-product-change-log.php';
			require_once EPI_PLUGIN_DIR . 'includes/class-epi-product-meta.php';
			// Products the ePim pull has switched show their ePim picture on
			// shop cards and in the cart even with the featured image feature off.
			EPI_Featured_Image::init_marked();
			EPI_Product_Change_Log::maybe_upgrade();
			EPI_Product_Change_Log::register_always();
		} else {
			// The notice and the design system it needs are both registered by
			// the Lab page. Keeping every admin hook in that one file is what
			// lets the tooling tell this plugin's admin assets apart from its
			// shop-front ones.
			EPI_Lab_Page::warn_woocommerce_missing();
		}

		// Boot every feature that is switched on and whose dependencies are met.
		EPI_Feature_Registry::boot();
	}

	/**
	 * Register the gallery frontend CSS/JS handles.
	 *
	 * These are only enqueued on demand by the Elementor widget, so the CSS/JS
	 * load only on pages where the gallery is actually rendered. Static so the
	 * feature registry can hook it without the plugin instance.
	 *
	 * @return void
	 */
	public static function register_gallery_assets() {
		wp_register_style(
			'epi-gallery',
			EPI_PLUGIN_URL . 'assets/css/epi-gallery.css',
			array(),
			EPI_VERSION
		);

		wp_register_script(
			'epi-gallery',
			EPI_PLUGIN_URL . 'assets/js/epi-gallery.js',
			array(),
			EPI_VERSION,
			true
		);
	}
}

register_activation_hook( __FILE__, array( 'EPI_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'EPI_Plugin', 'deactivate' ) );

/**
 * Kick things off.
 */
EPI_Plugin::instance();
