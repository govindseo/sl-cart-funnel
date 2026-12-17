<?php
/**
 * Plugin Name:       SL Cart Funnel
 * Plugin URI:        https://tools.seolands.com/sl-cart-funnel/
 * Description:       Sales funnel builder for WooCommerce: custom checkout, order bumps, one-click upsells and downsells, abandoned cart recovery emails, A/B testing, analytics and more. Every feature is free.
 * Version:           2.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Govind Jangra
 * Author URI:        https://profiles.wordpress.org/govindseo/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sl-cart-funnel
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.2
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

// Another copy is already loaded, or the older "SEO Lands Funnels" plugin is active: stop here instead of crashing.
if ( defined( 'SLCF_VERSION' ) || class_exists( 'SLCF_Plugin', false ) || defined( 'SLF_VERSION' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p><strong>SL Cart Funnel:</strong> ' . esc_html__( 'please deactivate "SEO Lands Funnels" first. SL Cart Funnel is its new version and keeps all your funnels, carts and leads.', 'sl-cart-funnel' ) . '</p></div>';
		}
	);
	return;
}

define( 'SLCF_VERSION', '2.0.1' );
define( 'SLCF_FILE', __FILE__ );
define( 'SLCF_DIR', plugin_dir_path( __FILE__ ) );
define( 'SLCF_URL', plugin_dir_url( __FILE__ ) );
define( 'SLCF_BASENAME', plugin_basename( __FILE__ ) );

require_once SLCF_DIR . 'includes/class-slf-migrate.php';
require_once SLCF_DIR . 'includes/class-slf-install.php';

SLCF_Migrate::legacy_request();
add_action( 'plugins_loaded', array( 'SLCF_Migrate', 'maybe_run' ), 1 );
require_once SLCF_DIR . 'includes/class-slf-plugin.php';

add_filter( 'cron_schedules', array( 'SLCF_Install', 'cron_schedules' ) );

register_activation_hook( __FILE__, array( 'SLCF_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SLCF_Install', 'deactivate' ) );

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'SLCF_Plugin', 'instance' ), 20 );
