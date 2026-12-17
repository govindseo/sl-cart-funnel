<?php
/**
 * Shared helpers.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Helper functions.
 */
class SLCF_Helper {

	/**
	 * Add CSS through the WordPress style queue (prints in the footer when the head is already out).
	 *
	 * @param string $css CSS.
	 */
	public static function inline_css( $css ) {
		static $n = 0;
		$handle = 'slcf-inline-' . ( ++$n );
		wp_register_style( $handle, false, array(), SLCF_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
		if ( did_action( 'wp_print_styles' ) || did_action( 'admin_print_styles' ) ) {
			// The head is already out: print it here instead of waiting for the footer.
			wp_print_styles( array( $handle ) );
		}
	}

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Step types.
	 *
	 * @return array
	 */
	public static function step_types() {
		return array(
			'landing'  => __( 'Landing', 'sl-cart-funnel' ),
			'optin'    => __( 'Landing + lead form', 'sl-cart-funnel' ),
			'checkout' => __( 'Checkout', 'sl-cart-funnel' ),
			'upsell'   => __( 'Upsell', 'sl-cart-funnel' ),
			'downsell' => __( 'Downsell', 'sl-cart-funnel' ),
			'thankyou' => __( 'Thank You', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Default global settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'store_checkout'         => 0,
			'default_checkout'       => '',
			'ty_max_width'           => 800,
			'step_slug'              => 'funnel',
			'offer_order_mode'       => 'child',
			'exclude_admin_tracking' => 1,
			'buy_now_text'           => __( 'Buy Now', 'sl-cart-funnel' ),
			'buy_now_skip_cart'      => 1,
			'delete_on_uninstall'    => 0,
			'fb_pixel'               => '',
			'ga4_id'                 => '',
			'tiktok_pixel'           => '',
			'gtm_id'                 => '',
			'tracking_sitewide'      => 0,
			'tracking_consent'       => 0,
			'tracking_method'        => 'funnel',
			'sitekit_ga4'            => 0,
			'capi_pixel'             => '',
			'capi_token'             => '',
			'capi_test_code'         => '',
			'server_scope'           => 'all',
			'ga4_mp_id'              => '',
			'ga4_secret'             => '',
			'webhook_optin'          => '',
			'webhook_order'          => '',
			'webhook_cart_abandoned' => '',
			'webhook_cart_recovered' => '',
			// Feature switches (recommended defaults).
			'mod_order_bumps'        => 1,
			'mod_pre_offer'          => 1,
			'mod_product_options'    => 1,
			'mod_field_editor'       => 1,
			'mod_offers'             => 1,
			'mod_cart_recovery'      => 1,
			'mod_analytics'          => 1,
			'mod_ab_testing'         => 1,
			'mod_tracking'           => 1,
			'mod_webhooks'           => 1,
			'mod_buy_now'            => 0,
			'mod_mcp'                => 0,
			'mod_shipping_bar'       => 1,
			'mod_prepaid'            => 0,
			'mod_sales_popup'        => 0,
			'mod_survey'             => 1,
			'free_ship_amount'       => 0,
			'contact_phone'          => '',
			'contact_whatsapp'       => '',
			'prepaid_discount'       => 5,
			'prepaid_max'            => 0,
			'prepaid_label'          => __( 'Online payment discount', 'sl-cart-funnel' ),
			'sales_popup_where'      => 'funnel',
			'survey_question'        => __( 'How did you hear about us?', 'sl-cart-funnel' ),
			'survey_options'         => 'Instagram, Facebook, YouTube, Google search, WhatsApp, Friend or family, Other',
			// Abandoned cart.
			'cart_cutoff'            => 15,
			'cart_exclude_roles'     => array(),
			'cart_gdpr'              => 0,
			'cart_gdpr_text'         => __( 'Your email and cart are saved so we can send you reminders about this order.', 'sl-cart-funnel' ),
			'cart_from_name'         => '',
			'cart_from_email'        => '',
			'cart_reply_to'          => '',
			'cart_notify_admin'      => 1,
			'cart_delete_days'       => 60,
			'cart_lost_days'         => 7,
			'mail_optin'             => 0,
			'mail_optin_text'        => __( 'Email me news and offers', 'sl-cart-funnel' ),
			'mail_batch'             => 40,
			'cart_whatsapp_text'     => __( 'Hi {{customer.firstname}}, you left items in your cart at {{site.title}}. Complete your order here: {{cart.checkout_url}}', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$saved          = get_option( 'slcf_settings', array() );
			self::$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::default_settings() );
		}
		return self::$settings;
	}

	/**
	 * May tracking tags and server events run for this visitor?
	 *
	 * Off by default. When "Wait for visitor consent" is on, tags and server events run only
	 * after the visitor allows marketing cookies in a consent banner that supports the
	 * WP Consent API (wp_has_consent), or when the slcf_tracking_consent filter returns true.
	 *
	 * @return bool
	 */
	public static function tracking_consent() {
		if ( ! self::setting( 'tracking_consent', 0 ) ) {
			return true;
		}
		$ok = function_exists( 'wp_has_consent' ) ? (bool) wp_has_consent( 'marketing' ) : false;
		/**
		 * Filter: has the visitor agreed to marketing tracking?
		 *
		 * @param bool $ok Consent.
		 */
		return (bool) apply_filters( 'slcf_tracking_consent', $ok );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function setting( $key, $default = null ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : $default;
	}

	/**
	 * Is a feature switched on?
	 *
	 * @param string $name Module name without the mod_ prefix.
	 * @return bool
	 */
	public static function module( $name ) {
		return (bool) self::setting( 'mod_' . $name, 1 );
	}

	/**
	 * Reset settings cache.
	 */
	public static function flush_settings() {
		self::$settings = null;
	}

	/**
	 * Default step settings by type.
	 *
	 * @param string $type Step type.
	 * @return array
	 */
	public static function default_step_settings( $type ) {
		$common = array(
			'template'     => 'canvas',
			'next_step'    => '',
			'ab_enabled'   => 0,
			'ab_variants'  => array(),
			'ab_control_weight' => 50,
		);
		switch ( $type ) {
			case 'checkout':
				return array_merge(
					$common,
					array(
						'products'        => array(),
						'product_options' => 0,
						'options_type'    => 'single',
						'options_qty'     => 1,
						'options_title'   => __( 'Your Products', 'sl-cart-funnel' ),
						'bumps'           => array(),
						'pre_offer'       => array(
							'enabled'  => 0,
							'product'  => 0,
							'qty'      => 1,
							'discount_type'  => 'none',
							'discount_value' => '',
							'title'    => __( 'Wait! Add this to your order', 'sl-cart-funnel' ),
							'subtitle' => __( 'A one-time offer, only on this page.', 'sl-cart-funnel' ),
							'desc'     => '',
							'accept'   => __( 'Yes, add it to my order', 'sl-cart-funnel' ),
							'reject'   => __( 'No thanks', 'sl-cart-funnel' ),
						),
						'layout'          => 'two-column',
						'primary_color'   => '#2563eb',
						'button_text'     => '',
						'button_padlock'  => 1,
						'button_total'    => 1,
						'coupon_field'    => 'collapsed',
						'hide_additional' => 0,
						'fields'          => array(),
						'custom_fields'   => array(),
					)
				);
			case 'upsell':
			case 'downsell':
				return array_merge(
					$common,
					array(
						'product'        => 0,
						'qty'            => 1,
						'discount_type'  => 'none',
						'discount_value' => '',
						'accept_text'    => __( 'Yes, add this to my order', 'sl-cart-funnel' ),
						'reject_text'    => __( 'No thanks, I don\'t want this offer', 'sl-cart-funnel' ),
						'accept_next'    => '',
						'reject_next'    => '',
						'skip_if_bought' => 1,
						'primary_color'  => '#16a34a',
					)
				);
			case 'optin':
				return array_merge(
					$common,
					array(
						'optin_fields'  => array( 'name', 'email' ),
						'phone_required' => 0,
						'optin_button'  => __( 'Submit', 'sl-cart-funnel' ),
						'optin_success' => 'next',
						'optin_redirect' => '',
						'optin_message' => __( 'Thank you! You are subscribed.', 'sl-cart-funnel' ),
						'optin_prefill' => 1,
						'optin_extra'   => '',
						'primary_color' => '#2563eb',
					)
				);
			case 'thankyou':
				return array_merge(
					$common,
					array(
						'ty_heading'      => __( 'Thank you. Your order has been received.', 'sl-cart-funnel' ),
						'ty_redirect'     => '',
						'ty_show_details' => 1,
						'primary_color'   => '#2563eb',
					)
				);
			default:
				return array_merge( $common, array( 'primary_color' => '#2563eb' ) );
		}
	}

	/**
	 * Step type.
	 *
	 * @param int $step_id Step ID.
	 * @return string
	 */
	public static function step_type( $step_id ) {
		$type = get_post_meta( $step_id, '_slcf_step_type', true );
		return $type ? $type : 'landing';
	}

	/**
	 * Step settings merged with defaults.
	 *
	 * @param int $step_id Step ID.
	 * @return array
	 */
	public static function step_settings( $step_id ) {
		$saved = get_post_meta( $step_id, '_slcf_settings', true );
		$def   = self::default_step_settings( self::step_type( $step_id ) );
		$out   = wp_parse_args( is_array( $saved ) ? $saved : array(), $def );
		if ( isset( $def['pre_offer'] ) ) {
			$out['pre_offer'] = wp_parse_args( is_array( $out['pre_offer'] ) ? $out['pre_offer'] : array(), $def['pre_offer'] );
		}
		return $out;
	}

	/**
	 * Funnel id of a step.
	 *
	 * @param int $step_id Step ID.
	 * @return int
	 */
	public static function funnel_id( $step_id ) {
		return absint( get_post_meta( $step_id, '_slcf_funnel_id', true ) );
	}

	/**
	 * Control step (the step itself, or its A/B parent).
	 *
	 * @param int $step_id Step ID.
	 * @return int
	 */
	public static function control_step( $step_id ) {
		$parent = absint( get_post_meta( $step_id, '_slcf_ab_parent', true ) );
		return $parent ? $parent : absint( $step_id );
	}

	/**
	 * Ordered step ids of a funnel.
	 *
	 * @param int $funnel_id Funnel ID.
	 * @return int[]
	 */
	public static function funnel_steps( $funnel_id ) {
		$steps = get_post_meta( $funnel_id, '_slcf_steps', true );
		if ( ! is_array( $steps ) ) {
			return array();
		}
		$steps = array_map( 'absint', $steps );
		return array_values(
			array_filter(
				$steps,
				function ( $id ) {
					return $id && 'slcf_step' === get_post_type( $id ) && 'trash' !== get_post_status( $id );
				}
			)
		);
	}

	/**
	 * Next step in the funnel.
	 *
	 * @param int  $step_id        Current step (variant or control).
	 * @param bool $skip_downsells Skip directly following downsell steps.
	 * @return int 0 when none.
	 */
	public static function next_step_id( $step_id, $skip_downsells = false, $funnel_id = 0 ) {
		$control = self::control_step( $step_id );
		$steps   = self::funnel_steps( self::context_funnel( $control, $funnel_id ) );
		$pos     = array_search( $control, $steps, true );
		if ( false === $pos ) {
			return 0;
		}
		for ( $i = $pos + 1; $i < count( $steps ); $i++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall.NotAllowed
			$t = self::step_type( $steps[ $i ] );
			if ( $skip_downsells && 'downsell' === $t ) {
				continue;
			}
			if ( ! self::module( 'offers' ) && in_array( $t, array( 'upsell', 'downsell' ), true ) ) {
				continue;
			}
			return $steps[ $i ];
		}
		return 0;
	}

	/**
	 * Resolve a "next" choice ('' = auto, 'url:...' or a step ID).
	 *
	 * @param string $choice   Stored choice.
	 * @param int    $step_id  Current step.
	 * @param bool   $skip_ds  Skip downsells in auto mode.
	 * @param int    $funnel_id Funnel the visitor is in (a shared checkout can be in several funnels).
	 * @return int|string Step id or URL string, 0 when none.
	 */
	public static function resolve_next( $choice, $step_id, $skip_ds = false, $funnel_id = 0 ) {
		if ( is_string( $choice ) && 0 === strpos( $choice, 'http' ) ) {
			return esc_url_raw( $choice );
		}
		$id = absint( $choice );
		if ( $id && 'slcf_step' === get_post_type( $id ) ) {
			return $id;
		}
		return self::next_step_id( $step_id, $skip_ds, $funnel_id );
	}

	/**
	 * Step URL with optional args.
	 *
	 * @param int   $step_id Step ID.
	 * @param array $args    Query args.
	 * @return string
	 */
	public static function step_url( $step_id, $args = array() ) {
		$url = get_permalink( $step_id );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Order params to keep in offer URLs.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_args( $order ) {
		return array(
			'slcf_order' => $order->get_id(),
			'slcf_key'   => $order->get_order_key(),
		);
	}

	/**
	 * Get order from request params (slcf_order + slcf_key).
	 *
	 * @return WC_Order|false
	 */
	public static function request_order() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- order key acts as the secret.
		$id  = isset( $_REQUEST['slcf_order'] ) ? absint( $_REQUEST['slcf_order'] ) : 0;
		$key = isset( $_REQUEST['slcf_key'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['slcf_key'] ) ) : '';
		// phpcs:enable
		if ( ! $id || ! $key ) {
			return false;
		}
		$order = wc_get_order( $id );
		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) ) {
			return false;
		}
		return $order;
	}

	/**
	 * Apply discount to a price.
	 *
	 * @param float  $price Price.
	 * @param string $type  none|percent|flat|fixed_price.
	 * @param mixed  $value Value.
	 * @return float
	 */
	public static function discounted_price( $price, $type, $value ) {
		$price = (float) $price;
		$value = (float) $value;
		switch ( $type ) {
			case 'percent':
				$price = $price - ( $price * min( 100, max( 0, $value ) ) / 100 );
				break;
			case 'flat':
				$price = $price - $value;
				break;
			case 'fixed_price':
				$price = $value;
				break;
		}
		return max( 0, round( $price, wc_get_price_decimals() ) );
	}

	/**
	 * Product display price (respects tax display setting).
	 *
	 * @param WC_Product $product Product.
	 * @param float      $price   Raw price.
	 * @return float
	 */
	public static function display_price( $product, $price ) {
		return (float) wc_get_price_to_display( $product, array( 'price' => $price ) );
	}

	/**
	 * Anonymous visitor id (cookie).
	 *
	 * @return string
	 */
	public static function visitor_id() {
		static $vid = null;
		if ( null !== $vid ) {
			return $vid;
		}
		if ( ! empty( $_COOKIE['slcf_vid'] ) ) {
			$vid = substr( sanitize_key( wp_unslash( $_COOKIE['slcf_vid'] ) ), 0, 40 );
		}
		if ( empty( $vid ) ) {
			$vid = strtolower( wp_generate_password( 24, false ) );
			if ( ! headers_sent() ) {
				setcookie( 'slcf_vid', $vid, time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
			$_COOKIE['slcf_vid'] = $vid;
		}
		return $vid;
	}

	/**
	 * Make sure a WooCommerce session exists for guests.
	 */
	public static function ensure_session() {
		if ( function_exists( 'WC' ) && WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
	}

	/**
	 * Session get.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function session_get( $key, $default = null ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$v = WC()->session->get( $key );
			return null === $v ? $default : $v;
		}
		return $default;
	}

	/**
	 * Session set.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public static function session_set( $key, $value ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( $key, $value );
		}
	}

	/**
	 * Current checkout step id (page view, AJAX refresh or order submit).
	 *
	 * @return int
	 */
	public static function current_checkout_id() {
		// phpcs:disable WordPress.Security.NonceVerification -- read-only context detection; WooCommerce verifies its own nonces.
		$id = 0;
		if ( isset( $_POST['_slcf_checkout_id'] ) ) {
			$id = absint( $_POST['_slcf_checkout_id'] );
		} elseif ( isset( $_POST['post_data'] ) ) {
			parse_str( wp_unslash( $_POST['post_data'] ), $data ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$id = isset( $data['_slcf_checkout_id'] ) ? absint( $data['_slcf_checkout_id'] ) : 0;
		} elseif ( ! wp_doing_ajax() && did_action( 'wp' ) && is_singular( 'slcf_step' ) ) {
			$id = get_queried_object_id();
		}
		// phpcs:enable
		if ( $id && 'slcf_step' === get_post_type( $id ) && 'checkout' === self::step_type( $id ) ) {
			return $id;
		}
		return 0;
	}

	/**
	 * Funnels for select boxes.
	 *
	 * @return array id => title
	 */
	public static function funnel_choices() {
		$posts = get_posts(
			array(
				'post_type'      => 'slcf_funnel',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$out = array();
		foreach ( $posts as $p ) {
			$out[ $p->ID ] = $p->post_title;
		}
		return $out;
	}

	/**
	 * First step of a type in a funnel.
	 *
	 * @param int    $funnel_id Funnel.
	 * @param string $type      Type.
	 * @return int
	 */
	public static function first_step_of_type( $funnel_id, $type ) {
		foreach ( self::funnel_steps( $funnel_id ) as $sid ) {
			if ( self::step_type( $sid ) === $type ) {
				return $sid;
			}
		}
		return 0;
	}

	/**
	 * Funnels that use a step (a checkout can be shared by several funnels).
	 *
	 * @param int $step_id Step.
	 * @return int[]
	 */
	public static function funnels_using_step( $step_id ) {
		$step_id = self::control_step( $step_id );
		$out     = array();
		foreach ( array_keys( self::funnel_choices() ) as $fid ) {
			if ( in_array( $step_id, self::funnel_steps( $fid ), true ) ) {
				$out[] = (int) $fid;
			}
		}
		return $out;
	}

	/**
	 * The funnel a visitor is in for a step. A shared checkout belongs to one funnel
	 * but can sit in other funnels too: the funnel passed in, or the one the visitor
	 * came from (session), wins when it contains the step. Otherwise the step's own funnel.
	 *
	 * @param int $step_id Step (variant or control).
	 * @param int $prefer  Funnel to prefer (for example the funnel saved on an order).
	 * @return int
	 */
	public static function context_funnel( $step_id, $prefer = 0 ) {
		$control = self::control_step( $step_id );
		$owner   = self::funnel_id( $control );
		foreach ( array( absint( $prefer ), absint( self::session_get( 'slcf_funnel', 0 ) ) ) as $fid ) {
			if ( $fid && $fid !== $owner && in_array( $control, self::funnel_steps( $fid ), true ) ) {
				return $fid;
			}
			if ( $fid && $fid === $owner ) {
				return $owner;
			}
		}
		return $owner;
	}

	/**
	 * All checkout steps for select boxes: step id => "Funnel - Step".
	 *
	 * @param int $exclude_funnel Leave out checkouts already in this funnel.
	 * @return array
	 */
	public static function checkout_choices( $exclude_funnel = 0 ) {
		$skip = $exclude_funnel ? self::funnel_steps( $exclude_funnel ) : array();
		$out  = array();
		foreach ( self::funnel_choices() as $fid => $title ) {
			foreach ( self::funnel_steps( $fid ) as $sid ) {
				if ( 'checkout' !== self::step_type( $sid ) || isset( $out[ $sid ] ) || in_array( $sid, $skip, true ) || self::funnel_id( $sid ) !== (int) $fid ) {
					continue;
				}
				$out[ $sid ] = $title . ' - ' . get_the_title( $sid );
			}
		}
		return $out;
	}

	/**
	 * Checkout step that replaces the WooCommerce checkout, 0 for the normal WooCommerce checkout.
	 * Setting "default_checkout": "woo", "slcf" (the built-in Store Checkout) or a checkout step id.
	 * Sites from before 1.9 keep their "store_checkout" funnel.
	 *
	 * @return int
	 */
	public static function default_checkout_step() {
		$choice = (string) self::setting( 'default_checkout', '' );
		if ( 'woo' === $choice ) {
			return 0;
		}
		if ( 'slcf' === $choice ) {
			$step = self::first_step_of_type( absint( get_option( 'slcf_default_funnel' ) ), 'checkout' );
			return $step ? $step : 0;
		}
		$id = absint( $choice );
		if ( $id && 'slcf_step' === get_post_type( $id ) && 'checkout' === self::step_type( $id ) && 'trash' !== get_post_status( $id ) ) {
			return $id;
		}
		$legacy = absint( self::setting( 'store_checkout' ) );
		return $legacy ? self::first_step_of_type( $legacy, 'checkout' ) : 0;
	}

	/**
	 * Funnel of the default checkout (for reports and tracking), 0 for the WooCommerce checkout.
	 *
	 * @return int
	 */
	public static function default_checkout_funnel() {
		$step = self::default_checkout_step();
		if ( $step ) {
			return self::funnel_id( $step );
		}
		return '' === (string) self::setting( 'default_checkout', '' ) ? absint( self::setting( 'store_checkout' ) ) : 0;
	}

	/**
	 * Replace {{tokens}} in a string.
	 *
	 * @param string $text   Text.
	 * @param array  $tokens token => value.
	 * @return string
	 */
	public static function replace_tokens( $text, $tokens ) {
		$search  = array();
		$replace = array();
		foreach ( $tokens as $k => $v ) {
			$search[]  = '{{' . $k . '}}';
			$replace[] = $v;
		}
		return str_replace( $search, $replace, $text );
	}

	/**
	 * Sanitize a hex colour with fallback.
	 *
	 * @param string $c        Colour.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function color( $c, $fallback = '#2563eb' ) {
		$c = sanitize_hex_color( $c );
		return $c ? $c : $fallback;
	}
}
