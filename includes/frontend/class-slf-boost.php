<?php
/**
 * Conversion boosters: free-shipping progress bar, prepaid (online payment)
 * discount, recent-sales popup and a post-purchase survey.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Boosters.
 */
class SLCF_Boost {

	/**
	 * Init.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		if ( SLCF_Helper::module( 'shipping_bar' ) ) {
			add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'shipping_bar_row' ) );
			add_action( 'woocommerce_before_cart_totals', array( __CLASS__, 'shipping_bar' ) );
			add_shortcode( 'slcf_free_shipping_bar', array( __CLASS__, 'shipping_bar_sc' ) );
		}
		if ( SLCF_Helper::module( 'prepaid' ) && (float) SLCF_Helper::setting( 'prepaid_discount' ) > 0 ) {
			add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'prepaid_fee' ) );
			add_action( 'wp_footer', array( __CLASS__, 'prepaid_js' ) );
		}
		if ( SLCF_Helper::module( 'sales_popup' ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'sales_popup' ) );
		}
		if ( SLCF_Helper::module( 'survey' ) ) {
			add_shortcode( 'slcf_survey', array( __CLASS__, 'survey' ) );
			add_action( 'wp_ajax_slcf_survey', array( __CLASS__, 'survey_save' ) );
			add_action( 'wp_ajax_nopriv_slcf_survey', array( __CLASS__, 'survey_save' ) );
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'survey_admin' ) );
		}
	}

	/**
	 * Small stylesheet, only where a booster can show.
	 */
	public static function assets() {
		$need = is_singular( 'slcf_step' ) || ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) );
		if ( SLCF_Helper::module( 'sales_popup' ) && 'site' === SLCF_Helper::setting( 'sales_popup_where' ) && function_exists( 'is_product' ) && ( is_product() || is_shop() || is_front_page() ) ) {
			$need = true;
		}
		if ( $need ) {
			wp_enqueue_style( 'slf-boost', SLCF_URL . 'assets/css/boost.css', array(), SLCF_VERSION );
		}
	}

	/* --------------------------------------------------- Free shipping bar */

	/**
	 * Free-shipping threshold (setting, or the lowest WooCommerce "Free shipping" minimum).
	 *
	 * @return float
	 */
	public static function threshold() {
		$set = (float) SLCF_Helper::setting( 'free_ship_amount' );
		if ( $set > 0 ) {
			return $set;
		}
		$cached = get_transient( 'slcf_free_ship_min' );
		if ( false !== $cached ) {
			return (float) $cached;
		}
		$min = 0;
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$zones   = WC_Shipping_Zones::get_zones();
			$zones[] = array( 'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) );
			foreach ( $zones as $z ) {
				foreach ( (array) $z['shipping_methods'] as $m ) {
					if ( 'free_shipping' === $m->id && 'yes' === $m->enabled && in_array( $m->requires, array( 'min_amount', 'either' ), true ) && (float) $m->min_amount > 0 ) {
						$min = $min ? min( $min, (float) $m->min_amount ) : (float) $m->min_amount;
					}
				}
			}
		}
		set_transient( 'slcf_free_ship_min', $min, HOUR_IN_SECONDS );
		return $min;
	}

	/**
	 * Bar HTML.
	 *
	 * @return string
	 */
	public static function bar_html() {
		if ( ! WC()->cart || WC()->cart->is_empty() || ! WC()->cart->needs_shipping() ) {
			return '';
		}
		$min = self::threshold();
		if ( $min <= 0 ) {
			return '';
		}
		$total = (float) WC()->cart->get_displayed_subtotal();
		if ( WC()->cart->display_prices_including_tax() ) {
			$total = $total - (float) WC()->cart->get_discount_tax();
		}
		$total -= (float) WC()->cart->get_discount_total();
		$pct    = min( 100, max( 0, round( 100 * $total / $min ) ) );
		if ( $total >= $min ) {
			$msg = esc_html__( 'You get FREE shipping on this order!', 'sl-cart-funnel' );
		} else {
			/* translators: %s: amount */
			$msg = sprintf( esc_html__( 'Add %s more to get FREE shipping', 'sl-cart-funnel' ), '<strong>' . wp_kses_post( wc_price( $min - $total ) ) . '</strong>' );
		}
		return '<div class="slf-shipbar' . ( $pct >= 100 ? ' is-done' : '' ) . '"><div class="slf-shipbar-msg">' . $msg . '</div><div class="slf-shipbar-track"><span style="width:' . esc_attr( $pct ) . '%"></span></div></div>';
	}

	/**
	 * Cart page.
	 */
	public static function shipping_bar() {
		echo self::bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bar_html().
	}

	/**
	 * Checkout order review (refreshes with the order total).
	 */
	public static function shipping_bar_row() {
		$html = self::bar_html();
		if ( $html ) {
			echo '<tr class="slf-shipbar-row"><td colspan="2">' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Shortcode.
	 *
	 * @return string
	 */
	public static function shipping_bar_sc() {
		return self::bar_html();
	}

	/* ------------------------------------------------------ Prepaid discount */

	/**
	 * Discount when the customer pays online (not Cash on Delivery).
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function prepaid_fee( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$chosen = WC()->session ? (string) WC()->session->get( 'chosen_payment_method' ) : '';
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout request.
		if ( isset( $_POST['payment_method'] ) ) {
			$chosen = sanitize_key( wp_unslash( $_POST['payment_method'] ) );
		}
		// phpcs:enable
		if ( ! $chosen || 'cod' === $chosen ) {
			return;
		}
		$pct  = min( 50, (float) SLCF_Helper::setting( 'prepaid_discount' ) );
		$base = (float) $cart->get_subtotal() - (float) $cart->get_discount_total();
		$off  = round( $base * $pct / 100, wc_get_price_decimals() );
		$max  = (float) SLCF_Helper::setting( 'prepaid_max' );
		if ( $max > 0 ) {
			$off = min( $off, $max );
		}
		if ( $off > 0 ) {
			$label = (string) SLCF_Helper::setting( 'prepaid_label' );
			$cart->add_fee( $label ? $label : __( 'Online payment discount', 'sl-cart-funnel' ), -$off, false );
		}
	}

	/**
	 * Refresh totals when the payment method changes + hint text.
	 */
	public static function prepaid_js() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$hint = sprintf( /* translators: %s: percent */ __( 'Pay online and save %s%%', 'sl-cart-funnel' ), wc_format_localized_decimal( (float) SLCF_Helper::setting( 'prepaid_discount' ) ) );
		?>
		<?php ob_start(); ?>
		jQuery( function ( $ ) {
			$( 'form.checkout' ).on( 'change', 'input[name="payment_method"]', function () {
				$( document.body ).trigger( 'update_checkout' );
			} );
			$( document.body ).on( 'updated_checkout', function () {
				$( '.wc_payment_method:not(.payment_method_cod) > label' ).each( function () {
					if ( ! $( this ).find( '.slf-prepaid-hint' ).length ) {
						$( this ).append( ' <span class="slf-prepaid-hint">' + <?php echo wp_json_encode( $hint ); ?> + '</span>' );
					}
				} );
			} );
		} );
		<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
		<?php
	}

	/* -------------------------------------------------------- Sales popup */

	/**
	 * Recent real orders (first name, city, product, time). No surnames, emails or phones.
	 *
	 * @return array
	 */
	public static function recent_sales() {
		$cached = get_transient( 'slcf_recent_sales' );
		if ( false !== $cached ) {
			return $cached;
		}
		$out    = array();
		$orders = wc_get_orders(
			array(
				'limit'        => 15,
				'status'       => array( 'wc-processing', 'wc-completed' ),
				'orderby'      => 'date',
				'order'        => 'DESC',
				'date_created' => '>' . ( time() - 14 * DAY_IN_SECONDS ),
			)
		);
		foreach ( $orders as $o ) {
			$items = $o->get_items();
			$item  = reset( $items );
			if ( ! $item ) {
				continue;
			}
			$product = $item->get_product();
			$out[]   = array(
				'name'  => wp_trim_words( (string) $o->get_billing_first_name(), 1, '' ),
				'city'  => (string) $o->get_billing_city(),
				'item'  => $item->get_name(),
				'img'   => $product ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : '',
				'ago'   => human_time_diff( $o->get_date_created()->getTimestamp(), time() ),
			);
		}
		set_transient( 'slcf_recent_sales', $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Popup markup + script.
	 */
	public static function sales_popup() {
		$where = (string) SLCF_Helper::setting( 'sales_popup_where', 'funnel' );
		$on    = is_singular( 'slcf_step' ) && in_array( SLCF_Helper::step_type( get_queried_object_id() ), array( 'landing', 'checkout', 'optin' ), true );
		if ( 'site' === $where ) {
			$on = $on || ( function_exists( 'is_product' ) && ( is_product() || is_shop() || is_front_page() ) );
		}
		if ( ! $on ) {
			return;
		}
		$sales = self::recent_sales();
		if ( count( $sales ) < 2 ) {
			return;
		}
		$cfg = array(
			'sales'  => $sales,
			/* translators: 1: name 2: city */
			'who'    => __( '%1$s from %2$s', 'sl-cart-funnel' ),
			'bought' => __( 'bought', 'sl-cart-funnel' ),
			'ago'    => __( '%s ago', 'sl-cart-funnel' ),
		);
		?>
		<div class="slf-salepop" hidden aria-live="polite"><img alt="" /><div><div class="slf-salepop-who"></div><div class="slf-salepop-item"></div><div class="slf-salepop-ago"></div></div><button type="button" aria-label="<?php esc_attr_e( 'Close', 'sl-cart-funnel' ); ?>">&times;</button></div>
		<?php ob_start(); ?>
		( function () {
			var c = <?php echo wp_json_encode( $cfg ); ?>, i = 0, box = document.querySelector( '.slf-salepop' ), stop = false;
			if ( ! box ) { return; }
			box.querySelector( 'button' ).addEventListener( 'click', function () { stop = true; box.hidden = true; } );
			function show() {
				if ( stop ) { return; }
				var s = c.sales[ i++ % c.sales.length ];
				var who = s.city ? c.who.replace( '%1$s', s.name || '' ).replace( '%2$s', s.city ) : ( s.name || '' );
				box.querySelector( '.slf-salepop-who' ).textContent = who.trim() || '✓';
				box.querySelector( '.slf-salepop-item' ).textContent = c.bought + ' ' + s.item;
				box.querySelector( '.slf-salepop-ago' ).textContent = c.ago.replace( '%s', s.ago );
				var img = box.querySelector( 'img' );
				if ( s.img ) { img.src = s.img; img.style.display = ''; } else { img.style.display = 'none'; }
				box.hidden = false;
				box.classList.add( 'is-in' );
				setTimeout( function () { box.classList.remove( 'is-in' ); setTimeout( function () { box.hidden = true; }, 300 ); }, 5000 );
				setTimeout( show, 14000 );
			}
			setTimeout( show, 6000 );
		}() );
		<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
		<?php
	}

	/* ------------------------------------------------------------- Survey */

	/**
	 * Survey options.
	 *
	 * @return string[]
	 */
	private static function options() {
		$raw = (string) SLCF_Helper::setting( 'survey_options' );
		return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' ) );
	}

	/**
	 * [slcf_survey] on thank you pages.
	 *
	 * @return string
	 */
	public static function survey() {
		$order = SLCF_Helper::request_order();
		$opts  = self::options();
		if ( ! $order || ! $opts || $order->get_meta( '_slcf_survey' ) ) {
			return '';
		}
		$q   = (string) SLCF_Helper::setting( 'survey_question' );
		$out = '<div class="slf-survey" data-order="' . esc_attr( $order->get_id() ) . '" data-key="' . esc_attr( $order->get_order_key() ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"><p class="slf-survey-q">' . esc_html( $q ) . '</p><div class="slf-survey-opts">';
		foreach ( $opts as $o ) {
			$out .= '<button type="button" class="slf-survey-opt">' . esc_html( $o ) . '</button>';
		}
		$out .= '</div><p class="slf-survey-thanks" hidden>' . esc_html__( 'Thank you for telling us!', 'sl-cart-funnel' ) . '</p></div>';
		$out .= wp_get_inline_script_tag( 'document.addEventListener("click",function(e){var b=e.target.closest(".slf-survey-opt");if(!b)return;var w=b.closest(".slf-survey"),f=new FormData();f.append("action","slcf_survey");f.append("order",w.dataset.order);f.append("key",w.dataset.key);f.append("answer",b.textContent);fetch(w.dataset.ajax,{method:"POST",body:f,credentials:"same-origin"});w.querySelector(".slf-survey-opts").hidden=true;w.querySelector(".slf-survey-thanks").hidden=false;});' );
		return $out;
	}

	/**
	 * Save answer (the secret order key authorises it).
	 */
	public static function survey_save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- order key authorises.
		$order = wc_get_order( isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0 );
		$key   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$ans   = isset( $_POST['answer'] ) ? sanitize_text_field( wp_unslash( $_POST['answer'] ) ) : '';
		// phpcs:enable
		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) || ! in_array( $ans, self::options(), true ) || $order->get_meta( '_slcf_survey' ) ) {
			wp_send_json_error();
		}
		$order->update_meta_data( '_slcf_survey', $ans );
		$order->save();
		wp_send_json_success();
	}

	/**
	 * Show the answer on the order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function survey_admin( $order ) {
		$a = $order->get_meta( '_slcf_survey' );
		if ( $a ) {
			echo '<p><strong>' . esc_html( (string) SLCF_Helper::setting( 'survey_question' ) ) . '</strong><br>' . esc_html( $a ) . '</p>';
		}
	}
}
