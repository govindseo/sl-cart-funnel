<?php
/**
 * Frontend routing for funnel steps.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
class SLCF_Frontend {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'no_cache' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'store_checkout_redirect' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'step_router' ), 8 );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'isolate_template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_shortcode( 'slcf_next_step', array( __CLASS__, 'shortcode_next_step' ) );
		add_action( 'wp_head', array( __CLASS__, 'noindex' ), 1 );

		// Instant "Buy Now" button.
		add_action( 'woocommerce_after_add_to_cart_button', array( __CLASS__, 'buy_now_button' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'buy_now_prepare' ), 15 );
		add_filter( 'woocommerce_add_to_cart_redirect', array( __CLASS__, 'buy_now_redirect' ), 99 );
	}

	/**
	 * Is the current request a funnel step?
	 *
	 * @return int Step id or 0.
	 */
	public static function current_step() {
		if ( is_singular( 'slcf_step' ) ) {
			return get_queried_object_id();
		}
		return 0;
	}

	/**
	 * Keep our canvas and full width step templates in charge.
	 *
	 * Some themes (WoodMart checkout layouts, for example) print a whole page from
	 * inside template_include on checkout pages. On a funnel step that uses our own
	 * template this showed the theme header and footer above the step content.
	 */
	public static function isolate_template() {
		$step_id = self::current_step();
		if ( ! $step_id ) {
			return;
		}
		$settings = SLCF_Helper::step_settings( $step_id );
		$template = isset( $settings['template'] ) ? (string) $settings['template'] : '';
		if ( ! in_array( $template, array( 'canvas', 'full-width' ), true ) ) {
			return;
		}
		remove_all_filters( 'template_include' );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
	}

	/**
	 * Send the default WooCommerce checkout to the Store Checkout funnel.
	 */
	public static function store_checkout_redirect() {
		$step = SLCF_Helper::default_checkout_step();
		if ( ! $step || is_singular( 'slcf_step' ) || ! function_exists( 'is_checkout' ) ) {
			return;
		}
		if ( ! is_page( wc_get_page_id( 'checkout' ) ) || is_wc_endpoint_url() ) {
			return;
		}
		$funnel = SLCF_Helper::funnel_id( $step );
		if ( 'publish' !== get_post_status( $funnel ) ) {
			return;
		}
		// Customers from the cart continue in the checkout's own funnel (its thank-you and offers).
		SLCF_Helper::ensure_session();
		SLCF_Helper::session_set( 'slcf_funnel', $funnel );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		wp_safe_redirect( SLCF_Helper::step_url( $step, $args ) );
		exit;
	}

	/**
	 * Route a step request: access, A/B split, next-step clicks, analytics.
	 */
	public static function step_router() {
		$step_id = self::current_step();
		if ( ! $step_id ) {
			return;
		}
		$funnel_id = SLCF_Helper::context_funnel( $step_id );
		$can_edit  = current_user_can( 'edit_post', $step_id );

		// Disabled (draft) funnel: only editors can preview.
		if ( $funnel_id && 'publish' !== get_post_status( $funnel_id ) && ! $can_edit ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		SLCF_Helper::ensure_session();
		SLCF_Helper::session_set( 'slcf_funnel', $funnel_id );

		// A/B split test.
		$settings = SLCF_Helper::step_settings( $step_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( SLCF_Helper::module( 'ab_testing' ) && ! empty( $settings['ab_enabled'] ) && ! empty( $settings['ab_variants'] ) && ! isset( $_GET['slcf_variant'] ) ) {
			$chosen = self::ab_pick( $step_id, $settings );
			if ( $chosen && $chosen !== $step_id ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
				wp_safe_redirect( SLCF_Helper::step_url( $chosen, $args ) );
				exit;
			}
		}

		// "Next step" click from a landing page / custom button.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['slcf_next'] ) ) {
			SLCF_Analytics::log( $step_id, 'conversion' );
			$next = SLCF_Helper::resolve_next( $settings['next_step'], $step_id, false, $funnel_id );
			$url  = is_string( $next ) ? $next : ( $next ? SLCF_Helper::step_url( $next ) : home_url( '/' ) );
			wp_safe_redirect( $url );
			exit;
		}

		do_action( 'slcf_step_before_render', $step_id, $settings );

		// Count the view once per page load.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( ! is_preview() && 'GET' === $method ) {
			SLCF_Analytics::log( $step_id, 'view' );
		}
	}

	/**
	 * Pick an A/B variant (sticky per visitor).
	 *
	 * @param int   $control  Control step.
	 * @param array $settings Settings.
	 * @return int
	 */
	public static function ab_pick( $control, $settings ) {
		$cookie = 'slcf_ab_' . $control;
		$pool   = array( $control => 0 );
		foreach ( (array) $settings['ab_variants'] as $v ) {
			$vid = absint( isset( $v['id'] ) ? $v['id'] : 0 );
			if ( $vid && 'publish' === get_post_status( $vid ) ) {
				$pool[ $vid ] = max( 0, (int) ( isset( $v['weight'] ) ? $v['weight'] : 50 ) );
			}
		}
		$pool[ $control ] = max( 0, (int) ( isset( $settings['ab_control_weight'] ) ? $settings['ab_control_weight'] : 50 ) );

		if ( ! empty( $_COOKIE[ $cookie ] ) ) {
			$saved = absint( $_COOKIE[ $cookie ] );
			if ( isset( $pool[ $saved ] ) ) {
				return $saved;
			}
		}
		$total = array_sum( $pool );
		if ( $total <= 0 ) {
			return $control;
		}
		$rand   = wp_rand( 1, $total );
		$chosen = $control;
		foreach ( $pool as $id => $w ) {
			$rand -= $w;
			if ( $rand <= 0 ) {
				$chosen = $id;
				break;
			}
		}
		if ( ! headers_sent() ) {
			setcookie( $cookie, (string) $chosen, time() + 30 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		return $chosen;
	}

	/**
	 * Funnel pages hold carts, nonces and order data: never let page caches or CDNs store them.
	 * (A cached checkout breaks cart recovery, coupons and the order button for visitors.)
	 */
	public static function no_cache() {
		if ( ! is_singular( 'slcf_step' ) ) {
			return;
		}
		// Keep plain hyphens: stop WordPress turning " - " into long dashes on funnel pages.
		add_filter( 'run_wptexturize', '__return_false' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by caching plugins.
		}
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by caching plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'SL Cart Funnel step' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
			header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private', true );
		}
	}

	/**
	 * Page templates for steps.
	 *
	 * @param string $template Template.
	 * @return string
	 */
	public static function template_include( $template ) {
		$step_id = self::current_step();
		if ( ! $step_id ) {
			return $template;
		}
		$settings = SLCF_Helper::step_settings( $step_id );
		if ( 'canvas' === $settings['template'] ) {
			return SLCF_DIR . 'templates/canvas.php';
		}
		if ( 'full-width' === $settings['template'] ) {
			return SLCF_DIR . 'templates/full-width.php';
		}
		$page = locate_template( array( 'page.php', 'singular.php', 'index.php' ) );
		return $page ? $page : $template;
	}

	/**
	 * Assets.
	 */
	public static function assets() {
		$step_id = self::current_step();
		wp_register_style( 'slf-frontend', SLCF_URL . 'assets/css/frontend.css', array(), SLCF_VERSION );
		if ( ! $step_id ) {
			if ( apply_filters( 'slcf_style_store_checkout', true ) && function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
				wp_enqueue_style( 'slf-frontend' );
			}
			return;
		}
		wp_enqueue_style( 'slf-frontend' );
		$settings = SLCF_Helper::step_settings( $step_id );
		$color    = SLCF_Helper::color( $settings['primary_color'] );
		$css      = ':root{--slf-primary:' . $color . ';}';
		$ty_width = absint( SLCF_Helper::setting( 'ty_max_width', 800 ) );
		if ( $ty_width ) {
			// Order details on thank-you pages: a centred card instead of the full page width.
			$css .= 'body.slf-step .slf-canvas-inner > .slf-thankyou,body.slf-step .slf-thankyou{max-width:' . $ty_width . 'px;margin-left:auto;margin-right:auto;box-sizing:border-box}';
		}
		wp_add_inline_style( 'slf-frontend', $css );

		/**
		 * Runs in the footer of a funnel step. Developers can hook here to add their own
		 * markup to one step (the plugin itself never stores or prints custom code).
		 *
		 * @param int   $step_id  Funnel step ID.
		 * @param array $settings Step settings.
		 */
		add_action(
			'wp_footer',
			function () use ( $step_id, $settings ) {
				do_action( 'slcf_step_footer', $step_id, $settings );
			},
			99
		);
	}

	/**
	 * Body classes.
	 *
	 * @param array $classes Classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		$step_id = self::current_step();
		if ( $step_id ) {
			$classes[] = 'slf-step';
			$classes[] = 'slf-step-' . SLCF_Helper::step_type( $step_id );
			$classes[] = 'slf-template-' . SLCF_Helper::step_settings( $step_id )['template'];
			if ( 'builder' === get_post_meta( $step_id, '_elementor_edit_mode', true ) || false !== strpos( (string) get_post_field( 'post_content', $step_id ), 'alignfull slfx' ) ) {
				$classes[] = 'slf-page-builder';
			}
		}
		elseif ( apply_filters( 'slcf_style_store_checkout', true ) && function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			$classes[] = 'slf-shop-pages';
			if ( is_checkout() && ! is_wc_endpoint_url() ) {
				$classes[] = 'slf-nice-checkout';
			}
		}
		return $classes;
	}

	/**
	 * Funnel steps should not be indexed.
	 */
	public static function noindex() {
		if ( self::current_step() ) {
			$type = SLCF_Helper::step_type( self::current_step() );
			if ( in_array( $type, array( 'checkout', 'upsell', 'downsell', 'thankyou' ), true ) ) {
				echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
			}
		}
	}

	/**
	 * [slcf_next_step text="" class=""] button.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_next_step( $atts ) {
		$atts    = shortcode_atts(
			array(
				'text'  => __( 'Continue', 'sl-cart-funnel' ),
				'class' => '',
				'align' => 'center',
			),
			$atts,
			'slcf_next_step'
		);
		$step_id = self::current_step() ? self::current_step() : get_the_ID();
		$url     = add_query_arg( 'slcf_next', '1', get_permalink( $step_id ) );
		return sprintf(
			'<div class="slf-next-wrap" style="text-align:%1$s"><a class="slf-button %2$s" href="%3$s">%4$s</a></div>',
			esc_attr( in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : 'center' ),
			esc_attr( $atts['class'] ),
			esc_url( $url ),
			esc_html( $atts['text'] )
		);
	}

	/**
	 * Buy Now button on single product pages.
	 */
	public static function buy_now_button() {
		if ( ! SLCF_Helper::module( 'buy_now' ) ) {
			return;
		}
		global $product;
		$item = $product instanceof WC_Product ? $product : wc_get_product( get_the_ID() );
		if ( ! $item instanceof WC_Product || $item->is_type( 'external' ) || $item->is_type( 'grouped' ) ) {
			return;
		}
		printf(
			'<button class="button alt slf-buy-now" type="submit" name="slcf_buy_now" value="%1$d">%2$s</button>',
			absint( $item->get_id() ),
			esc_html( SLCF_Helper::setting( 'buy_now_text' ) )
		);
	}

	/**
	 * Prepare a Buy Now request before WooCommerce adds to cart.
	 */
	public static function buy_now_prepare() {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce add-to-cart forms have no nonce; we only adjust the same request.
		if ( empty( $_REQUEST['slcf_buy_now'] ) || ! SLCF_Helper::module( 'buy_now' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		if ( empty( $_REQUEST['add-to-cart'] ) ) {
			$_REQUEST['add-to-cart'] = absint( $_REQUEST['slcf_buy_now'] );
		}
		// phpcs:enable
		if ( SLCF_Helper::setting( 'buy_now_skip_cart' ) ) {
			WC()->cart->empty_cart();
		}
	}

	/**
	 * Redirect Buy Now to checkout.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function buy_now_redirect( $url ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['slcf_buy_now'] ) && SLCF_Helper::module( 'buy_now' ) ) {
			return wc_get_checkout_url();
		}
		return $url;
	}
}
