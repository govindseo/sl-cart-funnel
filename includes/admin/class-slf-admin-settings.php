<?php
/**
 * Settings screen: features, general, tracking, webhooks (+ cart recovery settings saving).
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class SLCF_Admin_Settings {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_slcf_save_settings', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_slcf_gtm_container', array( __CLASS__, 'gtm_container' ) );
	}

	/**
	 * Feature switches.
	 *
	 * @return array key => [label, description]
	 */
	public static function modules() {
		return array(
			'mod_order_bumps'    => array( __( 'Order bumps', 'sl-cart-funnel' ), __( 'One-tick add-on offers on the checkout.', 'sl-cart-funnel' ) ),
			'mod_pre_offer'      => array( __( 'Pre-checkout offer popup', 'sl-cart-funnel' ), __( 'A popup offer when the customer clicks Place Order.', 'sl-cart-funnel' ) ),
			'mod_product_options' => array( __( 'Product options on checkout', 'sl-cart-funnel' ), __( 'Let customers pick products and quantities on the checkout.', 'sl-cart-funnel' ) ),
			'mod_field_editor'   => array( __( 'Checkout field editor', 'sl-cart-funnel' ), __( 'Show, hide, rename and add checkout fields per checkout.', 'sl-cart-funnel' ) ),
			'mod_offers'         => array( __( 'Upsells and downsells', 'sl-cart-funnel' ), __( 'Post-purchase offers after checkout. When off, offer steps are skipped.', 'sl-cart-funnel' ) ),
			'mod_cart_recovery'  => array( __( 'Abandoned cart recovery', 'sl-cart-funnel' ), __( 'Save carts at checkout and send automatic reminder emails.', 'sl-cart-funnel' ) ),
			'mod_analytics'      => array( __( 'Funnel analytics', 'sl-cart-funnel' ), __( 'Count visits, conversions and revenue for each step.', 'sl-cart-funnel' ) ),
			'mod_ab_testing'     => array( __( 'A/B split testing', 'sl-cart-funnel' ), __( 'Split traffic between step variants.', 'sl-cart-funnel' ) ),
			'mod_tracking'       => array( __( 'Tracking pixels', 'sl-cart-funnel' ), __( 'Facebook Pixel, Google Analytics 4, Tag Manager and TikTok (only after you add an ID).', 'sl-cart-funnel' ) ),
			'mod_webhooks'       => array( __( 'Webhooks', 'sl-cart-funnel' ), __( 'Send leads, orders and carts to Zapier, Pabbly, Make or your CRM.', 'sl-cart-funnel' ) ),
			'mod_buy_now'        => array( __( 'Instant "Buy Now" button', 'sl-cart-funnel' ), __( 'Adds a Buy Now button on product pages that goes straight to checkout. Off by default so your product pages stay unchanged.', 'sl-cart-funnel' ) ),
			'mod_shipping_bar'   => array( __( 'Free shipping progress bar', 'sl-cart-funnel' ), __( 'Shows "Add ₹X more for FREE shipping" on cart and checkout. Uses your WooCommerce free shipping minimum automatically.', 'sl-cart-funnel' ) ),
			'mod_prepaid'        => array( __( 'Prepaid discount', 'sl-cart-funnel' ), __( 'Give a small discount when customers pay online instead of Cash on Delivery. Fewer COD returns. Set the % in Boosters.', 'sl-cart-funnel' ) ),
			'mod_sales_popup'    => array( __( 'Recent sales popup', 'sl-cart-funnel' ), __( 'Small "Priya from Pune bought ..." popups from your real orders (first name and city only).', 'sl-cart-funnel' ) ),
			'mod_survey'         => array( __( 'Post-purchase survey', 'sl-cart-funnel' ), __( 'One-tap "How did you hear about us?" question on thank you pages. Answers show on the order.', 'sl-cart-funnel' ) ),
			'mod_mcp'            => array( __( 'AI tools (MCP)', 'sl-cart-funnel' ), __( 'Let Claude or any MCP app build funnels and read reports, leads and carts for you. Admins only, signs in with a WordPress Application Password. Off by default.', 'sl-cart-funnel' ) ),
		);
	}

	/**
	 * Field schema: key => type.
	 *
	 * @return array
	 */
	private static function schema() {
		$schema = array(
			// General.
			'store_checkout'         => 'funnel',
			'default_checkout'       => 'checkout',
			'ty_max_width'           => 'int',
			'step_slug'              => 'slug',
			'offer_order_mode'       => array( 'child', 'merge' ),
			'exclude_admin_tracking' => 'bool',
			'buy_now_text'           => 'text',
			'buy_now_skip_cart'      => 'bool',
			'delete_on_uninstall'    => 'bool',
			// Tracking.
			'fb_pixel'               => 'text',
			'ga4_id'                 => 'text',
			'tiktok_pixel'           => 'text',
			'gtm_id'                 => 'text',
			'tracking_sitewide'      => 'bool',
			'tracking_consent'       => 'bool',
			'tracking_method'        => array( 'funnel', 'gtm', 'direct' ),
			'sitekit_ga4'            => 'bool',
			'capi_pixel'             => 'text',
			'capi_token'             => 'secret',
			'capi_test_code'         => 'text',
			'server_scope'           => array( 'all', 'funnel' ),
			'ga4_mp_id'              => 'text',
			'ga4_secret'             => 'secret',
			// Webhooks.
			'webhook_optin'          => 'url',
			'webhook_order'          => 'url',
			'webhook_cart_abandoned' => 'url',
			'webhook_cart_recovered' => 'url',
			// Cart.
			'cart_cutoff'            => 'int',
			'cart_exclude_roles'     => 'roles',
			'cart_gdpr'              => 'bool',
			'cart_gdpr_text'         => 'text',
			'cart_from_name'         => 'text',
			'cart_from_email'        => 'email',
			'cart_reply_to'          => 'email',
			'cart_notify_admin'      => 'bool',
			'cart_delete_days'       => 'int',
			'cart_lost_days'         => 'int',
			'cart_whatsapp_text'     => 'textarea',
			'mail_optin'             => 'bool',
			'mail_optin_text'        => 'text',
			'mail_batch'             => 'int',
			// Boosters.
			'free_ship_amount'       => 'int',
			'contact_phone'          => 'text',
			'contact_whatsapp'       => 'text',
			'prepaid_discount'       => 'int',
			'prepaid_max'            => 'int',
			'prepaid_label'          => 'text',
			'sales_popup_where'      => array( 'funnel', 'site' ),
			'survey_question'        => 'text',
			'survey_options'         => 'text',
		);
		foreach ( array_keys( self::modules() ) as $m ) {
			$schema[ $m ] = 'bool';
		}
		return $schema;
	}

	/**
	 * Fields per section (so unchecked checkboxes save as 0 only in their own section).
	 *
	 * @return array
	 */
	private static function sections() {
		return array(
			'features' => array_keys( self::modules() ),
			'general'  => array( 'default_checkout', 'ty_max_width', 'step_slug', 'offer_order_mode', 'exclude_admin_tracking', 'buy_now_text', 'buy_now_skip_cart', 'delete_on_uninstall' ),
			'tracking' => array( 'tracking_method', 'tracking_consent', 'sitekit_ga4', 'fb_pixel', 'ga4_id', 'tiktok_pixel', 'gtm_id', 'tracking_sitewide', 'capi_pixel', 'capi_token', 'capi_test_code', 'server_scope', 'ga4_mp_id', 'ga4_secret' ),
			'webhooks' => array( 'webhook_optin', 'webhook_order', 'webhook_cart_abandoned', 'webhook_cart_recovered' ),
			'boost'    => array( 'contact_phone', 'contact_whatsapp', 'free_ship_amount', 'prepaid_discount', 'prepaid_max', 'prepaid_label', 'sales_popup_where', 'survey_question', 'survey_options' ),
			'cart'     => array( 'cart_cutoff', 'cart_exclude_roles', 'cart_gdpr', 'cart_gdpr_text', 'cart_from_name', 'cart_from_email', 'cart_reply_to', 'cart_notify_admin', 'cart_delete_days', 'cart_lost_days', 'cart_whatsapp_text', 'mail_optin', 'mail_optin_text', 'mail_batch' ),
		);
	}

	/**
	 * Save handler.
	 */
	public static function save() {
		if ( ! current_user_can( SLCF_Admin::CAP ) && ! ( ! class_exists( 'WooCommerce' ) && current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_save_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$section  = isset( $_POST['section'] ) ? sanitize_key( $_POST['section'] ) : '';
		$back     = isset( $_POST['_wp_http_referer'] ) ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) ) : admin_url( 'admin.php?page=slcf-settings' );
		$raw      = isset( $_POST['slf'] ) && is_array( $_POST['slf'] ) ? wp_unslash( $_POST['slf'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per type below.
		// phpcs:enable
		$sections = self::sections();
		if ( ! isset( $sections[ $section ] ) ) {
			SLCF_Admin::redirect( $back, 'error' );
		}
		$schema   = self::schema();
		$all      = get_option( 'slcf_settings', array() );
		$all      = is_array( $all ) ? $all : array();
		$old_slug = SLCF_Helper::setting( 'step_slug' );

		foreach ( $sections[ $section ] as $key ) {
			$type = $schema[ $key ];
			$v    = isset( $raw[ $key ] ) ? $raw[ $key ] : null;
			if ( is_array( $type ) ) {
				$all[ $key ] = in_array( $v, $type, true ) ? $v : $type[0];
				continue;
			}
			switch ( $type ) {
				case 'bool':
					$all[ $key ] = empty( $v ) ? 0 : 1;
					break;
				case 'int':
					$all[ $key ] = max( 0, absint( $v ) );
					break;
				case 'funnel':
					$id          = absint( $v );
					$all[ $key ] = ( $id && 'slcf_funnel' === get_post_type( $id ) ) ? $id : 0;
					break;
				case 'slug':
					$slug        = sanitize_title( (string) $v );
					$all[ $key ] = $slug ? $slug : 'funnel';
					break;
				case 'url':
					$all[ $key ] = $v ? esc_url_raw( $v ) : '';
					break;
				case 'email':
					$all[ $key ] = is_email( $v ) ? sanitize_email( $v ) : '';
					break;
				case 'roles':
					$roles       = array_keys( wp_roles()->get_names() );
					$all[ $key ] = array_values( array_intersect( (array) $v, $roles ) );
					break;
				case 'textarea':
					$all[ $key ] = sanitize_textarea_field( (string) $v );
					break;
				case 'checkout':
					// "woo", "slcf" (built-in Store Checkout) or a checkout step id.
					$v = sanitize_text_field( (string) $v );
					if ( 'slcf' === $v ) {
						$fid = absint( get_option( 'slcf_default_funnel' ) );
						if ( ! $fid || 'slcf_funnel' !== get_post_type( $fid ) || ! SLCF_Helper::first_step_of_type( $fid, 'checkout' ) ) {
							$fid = class_exists( 'SLCF_Admin_Funnels' ) ? SLCF_Admin_Funnels::build_funnel( 'store', __( 'Store Checkout', 'sl-cart-funnel' ) ) : 0;
							update_option( 'slcf_default_funnel', $fid, false );
						}
						$all[ $key ]           = $fid ? 'slcf' : 'woo';
						$all['store_checkout'] = $fid;
					} elseif ( absint( $v ) && 'checkout' === SLCF_Helper::step_type( absint( $v ) ) ) {
						$all[ $key ]           = (string) absint( $v );
						$all['store_checkout'] = SLCF_Helper::funnel_id( absint( $v ) );
					} else {
						$all[ $key ]           = 'woo';
						$all['store_checkout'] = 0;
					}
					break;
				case 'secret':
					// Empty keeps the saved value (the field is never printed back); "-" clears it.
					$v = trim( sanitize_text_field( (string) $v ) );
					if ( '-' === $v ) {
						$all[ $key ] = '';
					} elseif ( '' !== $v ) {
						$all[ $key ] = $v;
					}
					break;
				default:
					$all[ $key ] = sanitize_text_field( (string) $v );
			}
		}
		update_option( 'slcf_settings', $all, false );
		SLCF_Helper::flush_settings();

		if ( 'general' === $section && $old_slug !== $all['step_slug'] ) {
			SLCF_Post_Types::register();
			flush_rewrite_rules();
		}
		SLCF_Admin::redirect( $back );
	}

	/**
	 * Open a settings form.
	 *
	 * @param string $section Section.
	 */
	public static function form_open( $section ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="slf-settings-form">';
		wp_nonce_field( 'slcf_save_settings' );
		echo '<input type="hidden" name="action" value="slcf_save_settings" /><input type="hidden" name="section" value="' . esc_attr( $section ) . '" />';
	}

	/**
	 * Close a settings form.
	 */
	public static function form_close() {
		echo '<p class="slf-save-bar"><button class="button button-primary button-large">' . esc_html__( 'Save changes', 'sl-cart-funnel' ) . '</button></p></form>';
	}

	/**
	 * Toggle switch HTML.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function toggle( $key ) {
		return '<label class="slf-toggle"><input type="hidden" name="slf[' . esc_attr( $key ) . ']" value="0" /><input type="checkbox" name="slf[' . esc_attr( $key ) . ']" value="1" ' . checked( (bool) SLCF_Helper::setting( $key ), true, false ) . ' /><span class="slf-toggle-ui" aria-hidden="true"></span></label>';
	}

	/**
	 * Settings row.
	 *
	 * @param string $label Label.
	 * @param string $field Field HTML (escaped).
	 * @param string $help  Help.
	 */
	public static function row( $label, $field, $help = '' ) {
		echo '<div class="slf-row"><div class="slf-row-label">' . esc_html( $label ) . '</div><div class="slf-row-field">' . $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by callers.
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Text input.
	 *
	 * @param string $key   Key.
	 * @param string $type  Type.
	 * @param string $ph    Placeholder.
	 * @param string $class Class.
	 * @return string
	 */
	public static function text( $key, $type = 'text', $ph = '', $class = 'regular-text' ) {
		return '<input type="' . esc_attr( $type ) . '" class="' . esc_attr( $class ) . '" name="slf[' . esc_attr( $key ) . ']" value="' . esc_attr( SLCF_Helper::setting( $key ) ) . '" placeholder="' . esc_attr( $ph ) . '" />';
	}

	/**
	 * Settings page when WooCommerce is not active: tracking only (service and lead websites).
	 */
	public static function page_tracking_only() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap slf-wrap"><div class="slf-topbar"><span class="slf-brand"><span class="slf-logo" aria-hidden="true">SL</span><span class="slf-brand-name">' . esc_html__( 'SL Cart Funnel', 'sl-cart-funnel' ) . '</span></span><span class="slf-version">v' . esc_html( SLCF_VERSION ) . '</span></div>';
		SLCF_Admin::notices();
		echo '<h1 class="slf-h1">' . esc_html__( 'Tracking', 'sl-cart-funnel' ) . '</h1>';
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'WooCommerce is not active, so SL Cart Funnel runs in tracking-only mode: website tracking, form leads and the Conversions API work. Funnels, checkout and upsells appear when WooCommerce is active.', 'sl-cart-funnel' ) . '</p></div>';
		echo '<div class="slf-card">';
		self::tab_tracking();
		echo '</div></div>';
	}

	/**
	 * Warnings about other tracking code on the site.
	 */
	private static function tracking_notices() {
		$out    = array();
		$method = class_exists( 'SLCF_Site_Tracking' ) ? SLCF_Site_Tracking::method() : 'funnel';
		if ( 'funnel' !== $method ) {
			if ( class_exists( 'SLCF_Site_Tracking' ) && SLCF_Site_Tracking::sitekit_active() && ! SLCF_Helper::setting( 'sitekit_ga4' ) ) {
				$out[] = array( 'info', __( 'Site Kit detected: its GA4 code is paused because SL Cart Funnel handles tracking. Site Kit reports and Search Console keep working.', 'sl-cart-funnel' ) );
			}
			if ( class_exists( 'SL_DataLayer' ) ) {
				$out[] = array( 'warning', __( 'Old "SL DataLayer" tracking code found in your theme (functions.php). SL Cart Funnel has switched it off on the website; you can delete that block from functions.php.', 'sl-cart-funnel' ) );
			}
			if ( 'gtm' === $method && ! SLCF_Site_Tracking::gtm_id() ) {
				$out[] = array( 'warning', __( 'Add your Google Tag Manager ID, or nothing is loaded.', 'sl-cart-funnel' ) );
			}
			if ( 'gtm' === $method && SLCF_Helper::setting( 'fb_pixel' ) ) {
				$out[] = array( 'warning', __( 'A Meta Pixel ID is filled while the Google Tag Manager method is on. This plugin does not load it in this method; keep the pixel in GTM only.', 'sl-cart-funnel' ) );
			}
		}
		$others = array(
			'facebook-for-woocommerce/facebook-for-woocommerce.php' => 'Facebook for WooCommerce',
			'pixelyoursite/facebook-pixel-master.php'               => 'PixelYourSite',
			'pixelyoursite-pro/pixelyoursite-pro.php'               => 'PixelYourSite Pro',
			'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php' => 'GTM4WP',
			'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php' => 'Google Analytics for WooCommerce',
		);
		if ( 'funnel' !== $method && function_exists( 'is_plugin_active' ) ) {
			foreach ( $others as $file => $name ) {
				if ( is_plugin_active( $file ) ) {
					/* translators: %s: plugin name. */
					$out[] = array( 'warning', sprintf( __( '%s is active and also adds tracking. Turn off its pixel / GA4 output, or events are counted twice.', 'sl-cart-funnel' ), $name ) );
				}
			}
		}
		foreach ( $out as $n ) {
			echo '<div class="notice notice-' . esc_attr( $n[0] ) . ' inline"><p>' . esc_html( $n[1] ) . '</p></div>';
		}
	}

	/**
	 * Download a ready GTM container with this site's GA4 and Meta IDs.
	 */
	public static function gtm_container() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_gtm_container' );
		$json = (string) file_get_contents( SLCF_DIR . 'assets/gtm/sl-container.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			wp_die( esc_html__( 'Container template missing.', 'sl-cart-funnel' ) );
		}
		$ga4   = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) ( SLCF_Helper::setting( 'ga4_mp_id' ) ? SLCF_Helper::setting( 'ga4_mp_id' ) : SLCF_Helper::setting( 'ga4_id' ) ) ) );
		$pixel = preg_replace( '/\D/', '', (string) ( SLCF_Helper::setting( 'capi_pixel' ) ? SLCF_Helper::setting( 'capi_pixel' ) : SLCF_Helper::setting( 'fb_pixel' ) ) );
		$cv    = &$data['containerVersion'];
		if ( ! $pixel ) {
			$cv['tag'] = array_values( array_filter( $cv['tag'], function ( $t ) { return 0 !== strpos( $t['name'], 'Meta Pixel' ); } ) );
		}
		if ( ! $ga4 ) {
			$cv['tag'] = array_values( array_filter( $cv['tag'], function ( $t ) { return 0 !== strpos( $t['name'], 'GA4' ); } ) );
		}
		$out = str_replace( array( '__GA4_ID__', '__PIXEL_ID__' ), array( $ga4, $pixel ), wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=sl-cart-funnel-gtm-container.json' );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		exit;
	}

	/**
	 * Password field that never prints the saved value.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function secret( $key ) {
		$saved = '' !== trim( (string) SLCF_Helper::setting( $key ) );
		return '<input type="password" autocomplete="new-password" class="regular-text" name="slf[' . esc_attr( $key ) . ']" value="" placeholder="' . esc_attr( $saved ? __( 'Saved. Leave empty to keep, type - to remove', 'sl-cart-funnel' ) : __( 'Paste here', 'sl-cart-funnel' ) ) . '" />';
	}

	/**
	 * Page.
	 */
	public static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'features';
		$tabs = array(
			'features' => __( 'Features', 'sl-cart-funnel' ),
			'general'  => __( 'General', 'sl-cart-funnel' ),
			'tracking' => __( 'Tracking & Pixels', 'sl-cart-funnel' ),
			'webhooks' => __( 'Webhooks', 'sl-cart-funnel' ),
			'boost'    => __( 'Boosters', 'sl-cart-funnel' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'features';
		}
		echo '<div class="wrap slf-wrap">';
		SLCF_Admin::header( 'slcf-settings' );
		echo '<h1 class="slf-h1">' . esc_html__( 'Settings', 'sl-cart-funnel' ) . '</h1><nav class="slf-subtabs">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="' . ( $k === $tab ? 'is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=slcf-settings&tab=' . $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div class="slf-card">';
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '</div></div>';
	}

	/**
	 * Features tab.
	 */
	private static function tab_features() {
		echo '<p class="slf-intro">' . esc_html__( 'Every feature is free. The recommended setup is already on. Switch anything off that you do not need.', 'sl-cart-funnel' ) . '</p>';
		self::form_open( 'features' );
		echo '<div class="slf-modules">';
		foreach ( self::modules() as $key => $m ) {
			echo '<div class="slf-module">' . self::toggle( $key ) . '<div><strong>' . esc_html( $m[0] ) . '</strong><p>' . esc_html( $m[1] ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- toggle() escapes.
		}
		echo '</div>';
		self::form_close();
		if ( SLCF_Helper::module( 'mcp' ) && class_exists( 'SLCF_MCP' ) ) {
			$user = wp_get_current_user();
			$conf = wp_json_encode(
				array(
					'mcpServers' => array(
						'sl-cart-funnel' => array(
							'command' => 'npx',
							'args'    => array( '-y', 'mcp-remote', SLCF_MCP::url(), '--header', 'Authorization:${AUTH}' ),
							'env'     => array( 'AUTH' => 'Basic BASE64_OF_' . $user->user_login . ':APPLICATION_PASSWORD' ),
						),
					),
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			);
			?>
			<div class="slf-card" id="slf-mcp-help">
				<h2><?php esc_html_e( 'Connect Claude or another AI app (MCP)', 'sl-cart-funnel' ); ?></h2>
				<ol>
					<li><?php echo wp_kses_post( sprintf( /* translators: %s: profile link */ __( 'Create an Application Password in <a href="%s">Users &rarr; Profile</a> (bottom of the page). Copy it.', 'sl-cart-funnel' ), esc_url( admin_url( 'profile.php#application-passwords-section' ) ) ) ); ?></li>
					<li><?php esc_html_e( 'Server URL:', 'sl-cart-funnel' ); ?> <code><?php echo esc_html( SLCF_MCP::url() ); ?></code></li>
					<li><?php esc_html_e( 'Claude Code: run this in a terminal (replace the password):', 'sl-cart-funnel' ); ?><br><code>claude mcp add --transport http sl-cart-funnel <?php echo esc_html( SLCF_MCP::url() ); ?> --header "Authorization: Basic $(printf '<?php echo esc_html( $user->user_login ); ?>:APPLICATION_PASSWORD' | base64)"</code></li>
					<li><?php esc_html_e( 'Claude Desktop and other apps: add this to the MCP config (put the base64 of username:password in AUTH):', 'sl-cart-funnel' ); ?><pre style="white-space:pre-wrap;background:#f8fafc;padding:10px;border-radius:8px"><?php echo esc_html( $conf ); ?></pre></li>
				</ol>
				<p class="slf-muted"><?php esc_html_e( 'Tools: list templates, list / create funnels, turn funnels on or off, read and edit steps, reports, leads, abandoned carts and products. On WordPress 6.9+ the same tools are also registered as Abilities for the official MCP Adapter plugin.', 'sl-cart-funnel' ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * General tab.
	 */
	private static function tab_general() {
		self::form_open( 'general' );
		$current = (string) SLCF_Helper::setting( 'default_checkout', '' );
		$step    = SLCF_Helper::default_checkout_step();
		if ( '' === $current ) {
			$current = $step ? (string) $step : 'woo';
		}
		$builtin = SLCF_Helper::first_step_of_type( absint( get_option( 'slcf_default_funnel' ) ), 'checkout' );
		$opts    = '<select name="slf[default_checkout]">';
		$opts   .= '<option value="woo" ' . selected( $current, 'woo', false ) . '>' . esc_html__( 'WooCommerce checkout', 'sl-cart-funnel' ) . '</option>';
		$opts   .= '<option value="slcf" ' . selected( $current, 'slcf', false ) . '>' . esc_html__( 'SL Cart Funnel default checkout', 'sl-cart-funnel' ) . ( $builtin ? '' : ' ' . esc_html__( '(created when you save)', 'sl-cart-funnel' ) ) . '</option>';
		$choices = SLCF_Helper::checkout_choices();
		if ( $builtin ) {
			unset( $choices[ $builtin ] );
		}
		if ( $choices ) {
			$opts .= '<optgroup label="' . esc_attr__( 'Your checkouts', 'sl-cart-funnel' ) . '">';
			foreach ( $choices as $id => $label ) {
				$opts .= '<option value="' . esc_attr( $id ) . '" ' . selected( $current, (string) $id, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$opts .= '</optgroup>';
		}
		$opts .= '</select>';
		self::row( __( 'Default checkout', 'sl-cart-funnel' ), $opts, __( 'The checkout customers see when they check out from the cart. "SL Cart Funnel default checkout" is a ready Checkout + Thank You that uses the customer\'s cart. You can also pick any checkout from your funnels; keep its products empty so it uses the cart.', 'sl-cart-funnel' ) );
		self::row(
			__( 'Offer orders', 'sl-cart-funnel' ),
			'<select name="slf[offer_order_mode]"><option value="child" ' . selected( SLCF_Helper::setting( 'offer_order_mode' ), 'child', false ) . '>' . esc_html__( 'Create a separate order for each accepted offer (recommended)', 'sl-cart-funnel' ) . '</option><option value="merge" ' . selected( SLCF_Helper::setting( 'offer_order_mode' ), 'merge', false ) . '>' . esc_html__( 'Add accepted offers to the main order (COD, bank transfer, cheque only)', 'sl-cart-funnel' ) . '</option></select>'
		);
		self::row( __( 'Step URL base', 'sl-cart-funnel' ), '<code>' . esc_html( home_url( '/' ) ) . '</code>' . self::text( 'step_slug', 'text', 'funnel', 'small-text' ) . '<code>/step-name/</code>', __( 'Default is "funnel". Do not use a base that another plugin already uses (CartFlows uses "step").', 'sl-cart-funnel' ) );
		self::row( __( 'Thank-you page width', 'sl-cart-funnel' ), self::text( 'ty_max_width', 'number', '800', 'small-text' ) . ' px', __( 'Order details on thank-you steps are centred at this width. 0 = full width.', 'sl-cart-funnel' ) );
		self::row( __( 'Ignore admin visits', 'sl-cart-funnel' ), self::toggle( 'exclude_admin_tracking' ), __( 'Do not count your own visits in analytics.', 'sl-cart-funnel' ) );
		self::row( __( 'Buy Now button text', 'sl-cart-funnel' ), self::text( 'buy_now_text' ), __( 'Turn the button on in the Features tab.', 'sl-cart-funnel' ) );
		self::row( __( 'Buy Now empties the cart', 'sl-cart-funnel' ), self::toggle( 'buy_now_skip_cart' ), __( 'Checkout with only the product that was clicked.', 'sl-cart-funnel' ) );
		self::row( __( 'Remove data on uninstall', 'sl-cart-funnel' ), self::toggle( 'delete_on_uninstall' ), __( 'Delete funnels, steps, carts, leads and analytics when the plugin is deleted.', 'sl-cart-funnel' ) );
		self::form_close();
	}

	/**
	 * Tracking tab.
	 */
	private static function tab_tracking() {
		self::tracking_notices();
		self::form_open( 'tracking' );
		$method = class_exists( 'SLCF_Site_Tracking' ) ? SLCF_Site_Tracking::method() : 'funnel';
		$opts   = array(
			'gtm'    => __( 'Whole website through Google Tag Manager (recommended)', 'sl-cart-funnel' ),
			'direct' => __( 'Whole website, tags added by this plugin (no Google Tag Manager)', 'sl-cart-funnel' ),
			'funnel' => __( 'Funnel pages only (classic)', 'sl-cart-funnel' ),
		);
		$sel    = '<select name="slf[tracking_method]">';
		foreach ( $opts as $k => $label ) {
			$sel .= '<option value="' . esc_attr( $k ) . '" ' . selected( $method, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$sel .= '</select>';
		echo '<p class="slf-intro">' . esc_html__( 'One place for all tracking on this website: shop, checkout, funnels, upsells, forms, calls, WhatsApp and chat.', 'sl-cart-funnel' ) . '</p>';
		self::row(
			__( 'Tracking method', 'sl-cart-funnel' ),
			$sel,
			__( 'Google Tag Manager: fill the GTM ID. This plugin loads GTM and sends every event (GA4 ecommerce format) to the dataLayer; add your tags in GTM or import the ready container below. Tags by this plugin: fill the GA4, Meta and TikTok IDs you use. Funnel pages only: the behaviour before version 2.0.', 'sl-cart-funnel' )
		);
		self::row( __( 'Google Tag Manager ID', 'sl-cart-funnel' ), self::text( 'gtm_id', 'text', 'GTM-XXXXXXX' ), __( 'For the Google Tag Manager method.', 'sl-cart-funnel' ) );
		self::row( __( 'Google Analytics 4 ID', 'sl-cart-funnel' ), self::text( 'ga4_id', 'text', 'G-XXXXXXXXXX' ), __( 'For the "tags added by this plugin" method. With Google Tag Manager, set GA4 inside GTM instead.', 'sl-cart-funnel' ) );
		self::row( __( 'Facebook (Meta) Pixel ID', 'sl-cart-funnel' ), self::text( 'fb_pixel', 'text', '123456789012345' ), __( 'For the "tags added by this plugin" method. With Google Tag Manager, keep it empty (the pixel is in GTM) or it loads twice.', 'sl-cart-funnel' ) );
		self::row( __( 'TikTok Pixel ID', 'sl-cart-funnel' ), self::text( 'tiktok_pixel', 'text', 'CXXXXXXXXXXXXXXXX' ) );
		self::row(
			__( 'Wait for visitor consent', 'sl-cart-funnel' ),
			self::toggle( 'tracking_consent' ),
			__( 'On: tracking tags, the Conversions API and GA4 server events run only after the visitor allows marketing cookies in your cookie banner (banners that support the WP Consent API, such as Complianz or CookieYes). Off: you are responsible for asking visitors for consent where the law requires it.', 'sl-cart-funnel' )
		);
		if ( class_exists( 'SLCF_Site_Tracking' ) && SLCF_Site_Tracking::sitekit_active() ) {
			self::row( __( 'Let Site Kit add GA4', 'sl-cart-funnel' ), self::toggle( 'sitekit_ga4' ), __( 'Off (recommended): Site Kit keeps its reports, but its GA4 code is paused while this plugin sends tracking, so nothing is counted twice. On: Site Kit adds GA4 and this plugin does not (ecommerce events then do not reach GA4).', 'sl-cart-funnel' ) );
		}
		if ( 'funnel' === $method ) {
			self::row( __( 'Load on the whole site', 'sl-cart-funnel' ), self::toggle( 'tracking_sitewide' ), __( 'Classic method only. Off: pixels load only on funnel pages.', 'sl-cart-funnel' ) );
		}
		if ( 'gtm' === $method ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=slcf_gtm_container' ), 'slcf_gtm_container' );
			self::row(
				__( 'Ready GTM container', 'sl-cart-funnel' ),
				'<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download container file', 'sl-cart-funnel' ) . '</a>',
				__( 'GA4 (all ecommerce, lead and engagement events, scroll depth) and Meta Pixel (with the same event ids as the Conversions API), filled with the GA4 and Meta dataset IDs on this page. In GTM: Admin > Import container > Merge.', 'sl-cart-funnel' )
			);
		}

		echo '<h2 class="slf-sub">' . esc_html__( 'Server-side tracking', 'sl-cart-funnel' ) . '</h2>';
		echo '<p class="slf-intro">' . esc_html__( 'Sends Purchase and Lead from your server too, so sales still count when the buyer blocks scripts, uses an iPhone with tracking protection or closes the tab after paying. Upsell and downsell offers are sent as their own purchases. The browser pixel and the server use the same event id, so each sale counts once.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'Meta dataset (pixel) ID', 'sl-cart-funnel' ), self::text( 'capi_pixel', 'text', SLCF_Helper::setting( 'fb_pixel' ) ? (string) SLCF_Helper::setting( 'fb_pixel' ) : '123456789012345' ), __( 'Leave empty to use the Facebook Pixel ID above. Fill it if your pixel is added by Google Tag Manager or another plugin.', 'sl-cart-funnel' ) );
		self::row( __( 'Meta Conversions API access token', 'sl-cart-funnel' ), self::secret( 'capi_token' ), __( 'Events Manager > your dataset > Settings > Conversions API > Generate access token.', 'sl-cart-funnel' ) );
		self::row( __( 'Meta test event code', 'sl-cart-funnel' ), self::text( 'capi_test_code', 'text', 'TEST12345' ), __( 'Only while checking events in Events Manager > Test events. Empty it afterwards.', 'sl-cart-funnel' ) );
		self::row(
			__( 'Send server events for', 'sl-cart-funnel' ),
			'<select name="slf[server_scope]"><option value="all" ' . selected( SLCF_Helper::setting( 'server_scope' ), 'all', false ) . '>' . esc_html__( 'All store orders', 'sl-cart-funnel' ) . '</option><option value="funnel" ' . selected( SLCF_Helper::setting( 'server_scope' ), 'funnel', false ) . '>' . esc_html__( 'Funnel orders only', 'sl-cart-funnel' ) . '</option></select>',
			__( 'Choose "Funnel orders only" if another plugin already sends your store purchases to the Conversions API.', 'sl-cart-funnel' )
		);
		self::row( __( 'GA4 measurement ID for server events', 'sl-cart-funnel' ), self::text( 'ga4_mp_id', 'text', SLCF_Helper::setting( 'ga4_id' ) ? (string) SLCF_Helper::setting( 'ga4_id' ) : 'G-XXXXXXXXXX' ), __( 'Leave empty to use the GA4 ID above.', 'sl-cart-funnel' ) );
		self::row( __( 'GA4 Measurement Protocol API secret', 'sl-cart-funnel' ), self::secret( 'ga4_secret' ), __( 'Optional. GA4 Admin > Data streams > your web stream > Measurement Protocol API secrets. Only purchases the browser did not send are sent, 15 minutes after payment.', 'sl-cart-funnel' ) );

		$log = class_exists( 'SLCF_Server_Tracking' ) ? SLCF_Server_Tracking::recent() : array();
		echo '<h2 class="slf-sub">' . esc_html__( 'Last server events', 'sl-cart-funnel' ) . '</h2>';
		if ( $log ) {
			echo '<table class="widefat striped slf-table"><thead><tr><th>' . esc_html__( 'Time', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Sent to', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Event', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Order / lead', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Result', 'sl-cart-funnel' ) . '</th></tr></thead><tbody>';
			foreach ( $log as $r ) {
				echo '<tr><td>' . esc_html( wp_date( 'd M H:i:s', (int) $r[0] ) ) . '</td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td><td>' . esc_html( $r[4] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="description">' . esc_html__( 'Nothing sent yet. Events appear here after the next order or lead.', 'sl-cart-funnel' ) . '</p>';
		}
		self::form_close();
	}

	/**
	 * Boosters tab.
	 */
	private static function tab_boost() {
		self::form_open( 'boost' );
		echo '<p class="slf-intro">' . esc_html__( 'Switch each booster on or off in the Features tab. Here you set how they work.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'Phone for "Call" buttons', 'sl-cart-funnel' ), self::text( 'contact_phone', 'text', '+91 98765 43210' ), __( 'Shown in the sticky mobile bar on funnel pages ([slcf_sticky_bar]). Leave empty to hide the Call button.', 'sl-cart-funnel' ) );
		self::row( __( 'WhatsApp number', 'sl-cart-funnel' ), self::text( 'contact_whatsapp', 'text', '919876543210' ), __( 'With country code. Leave empty to hide the WhatsApp button.', 'sl-cart-funnel' ) );
		self::row( __( 'Free shipping from', 'sl-cart-funnel' ), self::text( 'free_ship_amount', 'number', '0', 'small-text' ), __( '0 = use the minimum order amount of your WooCommerce "Free shipping" method.', 'sl-cart-funnel' ) );
		self::row( __( 'Prepaid discount (%)', 'sl-cart-funnel' ), self::text( 'prepaid_discount', 'number', '5', 'small-text' ), __( 'Discount for paying online (any method except Cash on Delivery). Max 50.', 'sl-cart-funnel' ) );
		self::row( __( 'Prepaid discount cap', 'sl-cart-funnel' ), self::text( 'prepaid_max', 'number', '0', 'small-text' ), __( 'Highest discount amount. 0 = no cap.', 'sl-cart-funnel' ) );
		self::row( __( 'Prepaid discount label', 'sl-cart-funnel' ), self::text( 'prepaid_label' ) );
		self::row(
			__( 'Sales popup shows on', 'sl-cart-funnel' ),
			'<select name="slf[sales_popup_where]"><option value="funnel" ' . selected( SLCF_Helper::setting( 'sales_popup_where' ), 'funnel', false ) . '>' . esc_html__( 'Funnel pages only', 'sl-cart-funnel' ) . '</option><option value="site" ' . selected( SLCF_Helper::setting( 'sales_popup_where' ), 'site', false ) . '>' . esc_html__( 'Funnel pages, shop, product pages and home page', 'sl-cart-funnel' ) . '</option></select>'
		);
		self::row( __( 'Survey question', 'sl-cart-funnel' ), self::text( 'survey_question' ) );
		self::row( __( 'Survey answers', 'sl-cart-funnel' ), self::text( 'survey_options', 'text', '', 'large-text' ), __( 'Comma separated. Add [slcf_survey] to any thank you page (new templates already have it).', 'sl-cart-funnel' ) );
		self::form_close();
	}

	/**
	 * Webhooks tab.
	 */
	private static function tab_webhooks() {
		self::form_open( 'webhooks' );
		echo '<p class="slf-intro">' . esc_html__( 'Data is sent as JSON with a POST request. Works with Zapier, Pabbly Connect, Make, n8n and most CRMs.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'New lead (optin)', 'sl-cart-funnel' ), self::text( 'webhook_optin', 'url', 'https://' ) );
		self::row( __( 'Funnel order placed', 'sl-cart-funnel' ), self::text( 'webhook_order', 'url', 'https://' ) );
		self::row( __( 'Cart abandoned', 'sl-cart-funnel' ), self::text( 'webhook_cart_abandoned', 'url', 'https://' ) );
		self::row( __( 'Cart recovered', 'sl-cart-funnel' ), self::text( 'webhook_cart_recovered', 'url', 'https://' ) );
		self::form_close();
	}
}
