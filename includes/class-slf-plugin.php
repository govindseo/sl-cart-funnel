<?php
/**
 * Main plugin loader.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class SLCF_Plugin {

	/**
	 * Instance.
	 *
	 * @var SLCF_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return SLCF_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Tell the WP Consent API that this plugin waits for consent when asked to.
		add_filter( 'wp_consent_api_registered_' . SLCF_BASENAME, '__return_true' );
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->tracking_only();
			return;
		}

		$includes = array(
			'class-slf-helper.php',
			'class-slf-post-types.php',
			'class-slf-analytics.php',
			'class-slf-webhooks.php',
			'frontend/class-slf-frontend.php',
			'frontend/class-slf-checkout.php',
			'frontend/class-slf-offers.php',
			'frontend/class-slf-optin.php',
			'frontend/class-slf-tracking.php',
			'frontend/class-slf-site-tracking.php',
			'class-slf-server-tracking.php',
			'frontend/class-slf-cart-recovery.php',
			'class-slf-email-builder.php',
			'class-slf-mail.php',
			'frontend/class-slf-elements.php',
			'class-slf-templates.php',
			'class-slf-importer.php',
			'class-slf-importer-fk.php',
			'frontend/class-slf-compat.php',
			'class-slf-mcp.php',
			'class-slf-google.php',
			'frontend/class-slf-boost.php',
			'frontend/class-slf-elementor.php',
			'class-slf-cod-advance.php',
			'class-slf-documents.php',
			'class-slf-shipping.php',
			'class-slf-custom-code.php',
		);
		foreach ( $includes as $file ) {
			require_once SLCF_DIR . 'includes/' . $file;
		}

		SLCF_Install::maybe_upgrade();
		SLCF_Post_Types::init();
		SLCF_Custom_Code::init();
		SLCF_Analytics::init();
		SLCF_Webhooks::init();
		SLCF_Frontend::init();
		SLCF_Checkout::init();
		SLCF_Offers::init();
		SLCF_Optin::init();
		SLCF_Tracking::init();
		SLCF_Site_Tracking::init();
		SLCF_Server_Tracking::init();
		SLCF_Cart_Recovery::init();
		SLCF_Mail::init();
		SLCF_Elements::init();
		SLCF_Importer::init();
		SLCF_Importer_FK::init();
		SLCF_Compat::init();
		SLCF_MCP::init();
		SLCF_Google::init();
		SLCF_Boost::init();
		SLCF_Elementor::init();
		SLCF_COD_Advance::init();
		SLCF_Documents::init();
		SLCF_Shipping::init();

		if ( is_admin() ) {
			require_once SLCF_DIR . 'includes/admin/class-slf-admin.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-funnels.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-step-meta.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-carts.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-explore.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-mail.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-settings.php';
			require_once SLCF_DIR . 'includes/admin/class-slf-admin-orders.php';
			SLCF_Admin::init();
			SLCF_Admin_Funnels::init();
			SLCF_Admin_Step_Meta::init();
			SLCF_Admin_Carts::init();
			SLCF_Admin_Mail::init();
			SLCF_Admin_Settings::init();
			SLCF_Admin_Orders::init();
		}

		// Make sure the cron event exists even if activation hook was skipped (e.g. must-use installs).
		if ( ! wp_next_scheduled( 'slcf_cart_cron' ) ) {
			wp_schedule_event( time() + 300, 'slcf_fifteen_minutes', 'slcf_cart_cron' );
		}
	}

	/**
	 * Without WooCommerce (service and lead websites): website tracking, form leads and the
	 * Conversions API only. Funnel features need WooCommerce and stay off.
	 */
	private function tracking_only() {
		foreach ( array( 'class-slf-helper.php', 'frontend/class-slf-tracking.php', 'frontend/class-slf-site-tracking.php', 'class-slf-server-tracking.php' ) as $file ) {
			require_once SLCF_DIR . 'includes/' . $file;
		}
		SLCF_Site_Tracking::init();
		SLCF_Server_Tracking::init();
		if ( ! is_admin() ) {
			return;
		}
		require_once SLCF_DIR . 'includes/admin/class-slf-admin.php';
		require_once SLCF_DIR . 'includes/admin/class-slf-admin-settings.php';
		SLCF_Admin_Settings::init();
		add_action( 'admin_menu', array( 'SLCF_Admin', 'redirect_old_pages' ), 1 );
		add_action(
			'admin_menu',
			function () {
				add_menu_page( __( 'SL Cart Funnel', 'sl-cart-funnel' ), __( 'SL Cart Funnel', 'sl-cart-funnel' ), 'manage_options', 'slcf-settings', array( 'SLCF_Admin_Settings', 'page_tracking_only' ), 'dashicons-chart-line', 56 );
			}
		);
		add_action(
			'admin_enqueue_scripts',
			function () {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['page'] ) && 'slcf-settings' === $_GET['page'] ) {
					wp_enqueue_style( 'slf-admin', SLCF_URL . 'assets/css/admin.css', array(), SLCF_VERSION );
				}
			}
		);
	}

	/**
	 * Notice when WooCommerce is missing.
	 */
	public function missing_wc_notice() {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'SL Cart Funnel needs WooCommerce to be installed and active.', 'sl-cart-funnel' ) . '</p></div>';
	}
}
