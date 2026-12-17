<?php
/**
 * COD advance: the customer pays a small part of a Cash on Delivery order online
 * to confirm it, and pays the rest in cash when it is delivered.
 *
 * Two ways to collect the advance:
 * - "gateway" (default): a small linked "advance" order is paid with ANY online
 *   payment method enabled in WooCommerce (Cashfree, Razorpay, PhonePe, CCAvenue...).
 *   No gateway-specific code, so switching gateways needs no changes here.
 * - "razorpay": the older built-in Razorpay popup (uses the Razorpay plugin keys).
 *
 * Settings live in the WooCommerce "Cash on delivery" gateway and on
 * SL Cart Funnel > Orders & Shipping > Cash on Delivery.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * COD advance.
 */
class SLCF_COD_Advance {

	const META_DUE       = '_slcf_cod_advance';
	const META_PAID      = '_slcf_cod_advance_paid';
	const META_BALANCE   = '_slcf_cod_balance';
	const META_RZP_ORDER = '_slcf_cod_rzp_order';
	const META_RZP_PAY   = '_slcf_cod_rzp_payment';
	const META_COLLECTED = '_slcf_cod_collected';
	const META_FOR       = '_slcf_cod_advance_for';
	const META_ADV_ORDER = '_slcf_cod_advance_order';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'gateways' ), 20 );
		add_action( 'wp_ajax_slcf_cod_verify', array( __CLASS__, 'ajax_verify' ) );
		add_action( 'wp_ajax_nopriv_slcf_cod_verify', array( __CLASS__, 'ajax_verify' ) );
		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'order_totals' ), 20, 2 );
		add_action( 'woocommerce_review_order_after_order_total', array( __CLASS__, 'review_rows' ) );
		add_action( 'woocommerce_admin_order_totals_after_total', array( __CLASS__, 'admin_totals' ) );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_slcf_cod_collected', array( __CLASS__, 'action_collected' ) );
		add_action( 'slcf_cod_reconcile', array( __CLASS__, 'reconcile' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'wp_footer', array( __CLASS__, 'checkout_js' ), 30 );
		// Universal advance (any WooCommerce online payment method).
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'advance_order_paid' ), 20 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'advance_order_paid' ), 20 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'advance_order_paid' ), 20 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'parent_cancelled' ), 20 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'advance_gateways' ), 50 );
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'advance_received_url' ), 20, 2 );
		add_filter( 'woocommerce_my_account_my_orders_query', array( __CLASS__, 'hide_in_account' ) );
		add_action( 'before_woocommerce_pay', array( __CLASS__, 'advance_pay_intro' ) );
		foreach ( array( 'new_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order', 'cancelled_order', 'failed_order', 'customer_refunded_order', 'customer_note' ) as $email_id ) {
			add_filter( 'woocommerce_email_enabled_' . $email_id, array( __CLASS__, 'mute_advance_email' ), 50, 2 );
		}
	}

	/**
	 * How the advance is collected: "gateway" (any online payment method) or "razorpay" (legacy popup).
	 *
	 * @return string
	 */
	public static function via() {
		$s = self::settings();
		$v = isset( $s['slcf_advance_via'] ) ? (string) $s['slcf_advance_via'] : '';
		if ( 'gateway' === $v || 'razorpay' === $v ) {
			return $v;
		}
		// Older installs that only had the Razorpay popup keep it until they choose.
		return false !== self::rzp_keys() && class_exists( 'WC_Razorpay' ) ? 'razorpay' : 'gateway';
	}

	/**
	 * Online payment methods that can take the advance (everything enabled except offline ones).
	 *
	 * @return array id => title
	 */
	public static function online_gateways() {
		$out = array();
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return $out;
		}
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $g ) {
			if ( in_array( $id, self::offline_ids(), true ) || 'yes' !== $g->enabled ) {
				continue;
			}
			$out[ $id ] = $g->get_method_title() ? $g->get_method_title() : $g->get_title();
		}
		return $out;
	}

	/**
	 * Payment methods that cannot take an online advance.
	 *
	 * @return array
	 */
	public static function offline_ids() {
		return (array) apply_filters( 'slcf_cod_advance_offline_gateways', array( 'cod', 'bacs', 'cheque' ) );
	}

	/**
	 * Is this a small "advance" order linked to a COD order?
	 *
	 * @param WC_Order|int|null $order Order.
	 * @return bool
	 */
	public static function is_advance_order( $order ) {
		$order = is_numeric( $order ) ? wc_get_order( $order ) : $order;
		return $order instanceof WC_Order && (int) $order->get_meta( self::META_FOR ) > 0;
	}

	/**
	 * The advance order for a COD order (created once, reused, re-made if the amount changed).
	 *
	 * @param WC_Order $parent COD order.
	 * @return WC_Order|WP_Error
	 */
	public static function advance_order( $parent ) {
		$due = round( (float) $parent->get_meta( self::META_DUE ), wc_get_price_decimals() );
		if ( $due <= 0 ) {
			return new WP_Error( 'slcf_adv', __( 'No advance is due for this order.', 'sl-cart-funnel' ) );
		}
		$old = absint( $parent->get_meta( self::META_ADV_ORDER ) );
		$old = $old ? wc_get_order( $old ) : false;
		if ( $old && ! $old->is_paid() && abs( (float) $old->get_total() - $due ) < 0.01 && $old->has_status( array( 'pending', 'failed' ) ) ) {
			return $old;
		}
		if ( $old && $old->is_paid() ) {
			return $old;
		}
		if ( $old && $old->has_status( array( 'pending', 'failed' ) ) ) {
			$old->update_status( 'cancelled', __( 'Replaced by a new advance order.', 'sl-cart-funnel' ) );
		}
		$adv = wc_create_order(
			array(
				'customer_id' => $parent->get_customer_id(),
				'created_via' => 'slcf_cod_advance',
				'parent'      => $parent->get_id(),
			)
		);
		if ( is_wp_error( $adv ) ) {
			return $adv;
		}
		$adv->set_currency( $parent->get_currency() );
		$adv->set_address( $parent->get_address( 'billing' ), 'billing' );
		$adv->set_address( $parent->get_address( 'shipping' ), 'shipping' );
		$fee = new WC_Order_Item_Fee();
		/* translators: %s: order number */
		$fee->set_name( sprintf( __( 'COD advance for order #%s', 'sl-cart-funnel' ), $parent->get_order_number() ) );
		$fee->set_tax_status( 'none' );
		$fee->set_amount( $due );
		$fee->set_total( $due );
		$adv->add_item( $fee );
		$adv->update_meta_data( self::META_FOR, $parent->get_id() );
		$adv->calculate_totals( false );
		$adv->set_status( 'pending' );
		$adv->save();
		$parent->update_meta_data( self::META_ADV_ORDER, $adv->get_id() );
		$parent->save();
		/* translators: %s: order number */
		$adv->add_order_note( sprintf( __( 'Online advance for Cash on Delivery order #%s. When this is paid, that order is confirmed automatically.', 'sl-cart-funnel' ), $parent->get_order_number() ) );
		return $adv;
	}

	/**
	 * Advance order paid with any gateway: confirm the COD order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function advance_order_paid( $order_id ) {
		$adv = wc_get_order( $order_id );
		if ( ! self::is_advance_order( $adv ) || ! $adv->is_paid() ) {
			return;
		}
		$parent = wc_get_order( absint( $adv->get_meta( self::META_FOR ) ) );
		if ( $parent && ! self::is_paid( $parent ) ) {
			$ref = $adv->get_transaction_id() ? $adv->get_transaction_id() : '#' . $adv->get_order_number();
			self::mark_paid( $parent, $ref, (float) $adv->get_total(), $adv->get_payment_method_title() );
		}
		if ( $adv->has_status( 'processing' ) ) {
			$adv->update_status( 'completed', __( 'Advance received.', 'sl-cart-funnel' ) );
		}
	}

	/**
	 * COD order cancelled: cancel its unpaid advance order too.
	 *
	 * @param int $order_id Order id.
	 */
	public static function parent_cancelled( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || self::is_advance_order( $order ) ) {
			return;
		}
		$adv = absint( $order->get_meta( self::META_ADV_ORDER ) );
		$adv = $adv ? wc_get_order( $adv ) : false;
		if ( $adv && ! $adv->is_paid() && $adv->has_status( array( 'pending', 'failed', 'on-hold' ) ) ) {
			$adv->update_status( 'cancelled', __( 'The Cash on Delivery order was cancelled.', 'sl-cart-funnel' ) );
		}
	}

	/**
	 * On the advance order's pay page show only online payment methods.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function advance_gateways( $gateways ) {
		if ( ! is_array( $gateways ) || ! function_exists( 'is_checkout_pay_page' ) || ! is_checkout_pay_page() ) {
			return $gateways;
		}
		$id = absint( get_query_var( 'order-pay' ) );
		if ( ! $id || ! self::is_advance_order( $id ) ) {
			return $gateways;
		}
		foreach ( self::offline_ids() as $off ) {
			unset( $gateways[ $off ] );
		}
		return $gateways;
	}

	/**
	 * After paying the advance, show the thank you page of the real COD order.
	 *
	 * @param string   $url   URL.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function advance_received_url( $url, $order ) {
		if ( ! self::is_advance_order( $order ) ) {
			return $url;
		}
		$parent = wc_get_order( absint( $order->get_meta( self::META_FOR ) ) );
		if ( ! $parent ) {
			return $url;
		}
		remove_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'advance_received_url' ), 20 );
		$out = $parent->get_checkout_order_received_url();
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'advance_received_url' ), 20, 2 );
		return $out;
	}

	/**
	 * Keep advance orders out of the customer's order list.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function hide_in_account( $args ) {
		$meta   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta[] = array(
			'key'     => self::META_FOR,
			'compare' => 'NOT EXISTS',
		);
		$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery
		return $args;
	}

	/**
	 * No separate emails for advance orders (the COD order's own emails cover it).
	 *
	 * @param bool  $enabled Enabled.
	 * @param mixed $object  Order.
	 * @return bool
	 */
	public static function mute_advance_email( $enabled, $object = null ) {
		return ( $object instanceof WC_Order && self::is_advance_order( $object ) ) ? false : $enabled;
	}

	/**
	 * Short explanation above the payment methods on the advance pay page.
	 */
	public static function advance_pay_intro() {
		$id = absint( get_query_var( 'order-pay' ) );
		$adv = $id ? wc_get_order( $id ) : false;
		if ( ! self::is_advance_order( $adv ) ) {
			return;
		}
		$parent = wc_get_order( absint( $adv->get_meta( self::META_FOR ) ) );
		if ( ! $parent ) {
			return;
		}
		$cur = array( 'currency' => $parent->get_currency() );
		$due = (float) $adv->get_total();
		$bal = max( 0, (float) $parent->get_total() - $due );
		echo '<div class="slf-cod-pay" style="max-width:560px;margin:0 auto 20px;padding:18px 20px;border:1px solid #e5e7eb;border-radius:14px;background:#fff">';
		/* translators: %s: order number */
		echo '<h3 style="margin:0 0 6px">' . esc_html( sprintf( __( 'Confirm your Cash on Delivery order #%s', 'sl-cart-funnel' ), $parent->get_order_number() ) ) . '</h3>';
		echo '<p style="margin:0 0 12px;color:#4b5563">' . esc_html__( 'Pay a small advance online now. The rest is paid in cash or UPI when your order arrives.', 'sl-cart-funnel' ) . '</p>';
		echo '<table style="width:100%;border-collapse:collapse"><tr><td style="padding:4px 0">' . esc_html__( 'Order total', 'sl-cart-funnel' ) . '</td><td style="padding:4px 0;text-align:right">' . wp_kses_post( wc_price( $parent->get_total(), $cur ) ) . '</td></tr>';
		echo '<tr><td style="padding:4px 0"><strong>' . esc_html__( 'Pay now (online)', 'sl-cart-funnel' ) . '</strong></td><td style="padding:4px 0;text-align:right"><strong>' . wp_kses_post( wc_price( $due, $cur ) ) . '</strong></td></tr>';
		echo '<tr><td style="padding:4px 0;border-top:1px solid #eee">' . esc_html__( 'Pay on delivery', 'sl-cart-funnel' ) . '</td><td style="padding:4px 0;border-top:1px solid #eee;text-align:right">' . wp_kses_post( wc_price( $bal, $cur ) ) . '</td></tr></table>';
		$policy = self::policy_url();
		echo '<p style="margin:10px 0 0;font-size:12px;color:#6b7280;line-height:1.5">' . esc_html( self::short_note() );
		if ( $policy ) {
			echo ' <a href="' . esc_url( $policy ) . '" target="_blank" rel="noopener" style="color:#6b7280;text-decoration:underline">' . esc_html__( 'COD Policy', 'sl-cart-funnel' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Advance (non-refundable) policy text, with a sensible default.
	 *
	 * @return string
	 */
	public static function policy_text() {
		$s = self::settings();
		$t = isset( $s['slcf_advance_policy'] ) ? trim( (string) $s['slcf_advance_policy'] ) : '';
		if ( '' !== $t ) {
			return $t;
		}
		return __( 'The online advance confirms your Cash on Delivery order and is adjusted against your total - you pay only the balance on delivery. The advance is non-refundable if the order cannot be delivered because the delivery is refused, the phone number is not reachable, or the address is wrong. In every other case (we cancel, the item is out of stock, or it arrives damaged or wrong) the advance is refunded in full.', 'sl-cart-funnel' );
	}

	/**
	 * URL of the COD policy page, if one exists.
	 *
	 * @return string
	 */
	public static function policy_url() {
		$page = get_page_by_path( 'cod-advance-payment-policy' );
		return $page ? get_permalink( $page ) : '';
	}

	/**
	 * One short line for the point of payment (full details live on the policy page).
	 *
	 * @return string
	 */
	public static function short_note() {
		return __( 'The advance is part of your order total and is non-refundable if the delivery is refused or you are not reachable.', 'sl-cart-funnel' );
	}

	/**
	 * Does this order have a COD advance to explain?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function order_has_advance( $order ) {
		$a = self::amounts( $order );
		return $a && ( $a['due'] > 0 || $a['paid'] > 0 );
	}

	

	

	/**
	 * Use our Cash on Delivery gateway (same id "cod", same settings) instead of the core one.
	 *
	 * @param array $methods Gateway classes.
	 * @return array
	 */
	public static function gateways( $methods ) {
		if ( ! class_exists( 'WC_Gateway_COD' ) ) {
			return $methods;
		}
		require_once SLCF_DIR . 'includes/class-slf-gateway-cod.php';
		foreach ( $methods as $i => $method ) {
			if ( 'WC_Gateway_COD' === $method ) {
				$methods[ $i ] = 'SLCF_Gateway_COD';
			}
		}
		return $methods;
	}

	/**
	 * COD gateway settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( 'woocommerce_cod_settings', array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Razorpay API keys from the Razorpay plugin settings.
	 *
	 * @return array|false [key_id, key_secret]
	 */
	public static function rzp_keys() {
		$o   = get_option( 'woocommerce_razorpay_settings', array() );
		$id  = is_array( $o ) && ! empty( $o['key_id'] ) ? trim( $o['key_id'] ) : '';
		$sec = is_array( $o ) && ! empty( $o['key_secret'] ) ? trim( $o['key_secret'] ) : '';
		return ( $id && $sec ) ? array( $id, $sec ) : false;
	}

	/**
	 * Is the advance switched on (and can it be collected)?
	 *
	 * @return bool
	 */
	public static function active() {
		$s = self::settings();
		if ( empty( $s['slcf_advance'] ) || 'yes' !== $s['slcf_advance'] ) {
			return false;
		}
		return 'razorpay' === self::via() ? false !== self::rzp_keys() : ! empty( self::online_gateways() );
	}

	/**
	 * Advance for an order total.
	 *
	 * @param float $total Order total.
	 * @return float 0 when no advance applies.
	 */
	public static function advance_for( $total ) {
		$total = (float) $total;
		if ( $total <= 0 || ! self::active() ) {
			return 0.0;
		}
		$s      = self::settings();
		$amount = isset( $s['slcf_advance_amount'] ) ? (float) $s['slcf_advance_amount'] : 0.0;
		if ( isset( $s['slcf_advance_type'] ) && 'percent' === $s['slcf_advance_type'] ) {
			$amount = ceil( $total * min( 100, max( 0, $amount ) ) / 100 );
		}
		$amount = round( $amount, wc_get_price_decimals() );
		if ( $amount <= 0 ) {
			return 0.0;
		}
		return min( $amount, $total );
	}

	/**
	 * Has the advance been received?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_paid( $order ) {
		return (float) $order->get_meta( self::META_PAID ) > 0;
	}

	/**
	 * Amounts for an order: due, paid, balance, collected.
	 *
	 * @param WC_Order $order Order.
	 * @return array|false
	 */
	public static function amounts( $order ) {
		if ( ! $order instanceof WC_Order || 'cod' !== $order->get_payment_method() ) {
			return false;
		}
		$due  = (float) $order->get_meta( self::META_DUE );
		$paid = (float) $order->get_meta( self::META_PAID );
		$bal  = round( max( 0, (float) $order->get_total() - $paid ), wc_get_price_decimals() );
		return array(
			'due'       => $due,
			'paid'      => $paid,
			'balance'   => $bal,
			'collected' => 'yes' === $order->get_meta( self::META_COLLECTED ),
		);
	}

	/**
	 * Call the Razorpay API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /v1/.
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error
	 */
	public static function rzp( $method, $path, $body = null ) {
		$keys = self::rzp_keys();
		if ( ! $keys ) {
			return new WP_Error( 'slcf_rzp', __( 'Razorpay is not set up.', 'sl-cart-funnel' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 25,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $keys[0] . ':' . $keys[1] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( 'https://api.razorpay.com/v1/' . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 300 ) {
			$msg = isset( $data['error']['description'] ) ? $data['error']['description'] : 'HTTP ' . $code;
			return new WP_Error( 'slcf_rzp', $msg );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Razorpay order for the advance (created once, reused on reload).
	 *
	 * @param WC_Order $order Order.
	 * @return string|WP_Error Razorpay order id.
	 */
	public static function rzp_order( $order ) {
		$paise    = (int) round( (float) $order->get_meta( self::META_DUE ) * 100 );
		$existing = (string) $order->get_meta( self::META_RZP_ORDER );
		if ( $existing ) {
			$ro = self::rzp( 'GET', 'orders/' . rawurlencode( $existing ) );
			if ( ! is_wp_error( $ro ) && isset( $ro['amount'] ) && (int) $ro['amount'] === $paise ) {
				return $existing;
			}
		}
		$ro = self::rzp(
			'POST',
			'orders',
			array(
				'amount'          => $paise,
				'currency'        => $order->get_currency(),
				'receipt'         => substr( 'cod-' . $order->get_id() . '-' . time(), 0, 40 ),
				'payment_capture' => 1,
				'notes'           => array(
					'slcf_order_id' => (string) $order->get_id(),
					'purpose'      => 'COD advance',
				),
			)
		);
		if ( is_wp_error( $ro ) ) {
			return $ro;
		}
		if ( empty( $ro['id'] ) ) {
			return new WP_Error( 'slcf_rzp', __( 'Razorpay did not return an order.', 'sl-cart-funnel' ) );
		}
		$order->update_meta_data( self::META_RZP_ORDER, $ro['id'] );
		$order->save();
		return $ro['id'];
	}

	/**
	 * If the customer paid but closed the window before we heard back, find the payment.
	 *
	 * @param WC_Order $order Order.
	 * @return bool True when the advance is now marked as paid.
	 */
	public static function sync_from_razorpay( $order ) {
		$rid = (string) $order->get_meta( self::META_RZP_ORDER );
		if ( ! $rid || self::is_paid( $order ) ) {
			return false;
		}
		$pays = self::rzp( 'GET', 'orders/' . rawurlencode( $rid ) . '/payments' );
		if ( is_wp_error( $pays ) || empty( $pays['items'] ) ) {
			return false;
		}
		foreach ( $pays['items'] as $p ) {
			if ( empty( $p['id'] ) || empty( $p['status'] ) ) {
				continue;
			}
			if ( 'authorized' === $p['status'] ) {
				$cap = self::rzp(
					'POST',
					'payments/' . rawurlencode( $p['id'] ) . '/capture',
					array(
						'amount'   => (int) $p['amount'],
						'currency' => $p['currency'],
					)
				);
				if ( is_wp_error( $cap ) ) {
					continue;
				}
				$p['status'] = 'captured';
			}
			if ( 'captured' === $p['status'] ) {
				self::mark_paid( $order, $p['id'], ( (int) $p['amount'] ) / 100 );
				return true;
			}
		}
		return false;
	}

	/**
	 * Record the advance and confirm the order.
	 *
	 * @param WC_Order $order      Order.
	 * @param string   $payment_id Payment / transaction id.
	 * @param float    $amount     Amount received.
	 * @param string   $via        Payment method name for the order note.
	 */
	public static function mark_paid( $order, $payment_id, $amount, $via = 'Razorpay' ) {
		if ( self::is_paid( $order ) ) {
			return;
		}
		$amount = round( (float) $amount, wc_get_price_decimals() );
		$bal    = round( max( 0, (float) $order->get_total() - $amount ), wc_get_price_decimals() );
		$order->update_meta_data( self::META_PAID, $amount );
		$order->update_meta_data( self::META_BALANCE, $bal );
		$order->update_meta_data( self::META_RZP_PAY, $payment_id );
		$order->set_transaction_id( $payment_id );
		$order->save();

		/* translators: 1: advance, 2: payment method, 3: payment id, 4: balance */
		$note = sprintf( __( 'COD advance of %1$s received online (%2$s payment %3$s). Balance %4$s to collect on delivery.', 'sl-cart-funnel' ), wc_price( $amount, array( 'currency' => $order->get_currency() ) ), $via ? $via : __( 'online', 'sl-cart-funnel' ), $payment_id, wc_price( $bal, array( 'currency' => $order->get_currency() ) ) );
		if ( $order->has_status( array( 'pending', 'failed', 'on-hold', 'cancelled' ) ) ) {
			$order->update_status( 'processing', $note );
		} else {
			$order->add_order_note( $note );
		}
		do_action( 'slcf_cod_advance_paid', $order, $amount );
	}

	/**
	 * Verify a Razorpay payment from the pay page.
	 */
	public static function ajax_verify() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below with the order key and the Razorpay signature.
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$key      = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';
		$pid      = isset( $_POST['razorpay_payment_id'] ) ? sanitize_text_field( wp_unslash( $_POST['razorpay_payment_id'] ) ) : '';
		$rid      = isset( $_POST['razorpay_order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['razorpay_order_id'] ) ) : '';
		$sig      = isset( $_POST['razorpay_signature'] ) ? sanitize_text_field( wp_unslash( $_POST['razorpay_signature'] ) ) : '';
		// phpcs:enable
		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || ! $key || ! hash_equals( $order->get_order_key(), $key ) ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'sl-cart-funnel' ) ) );
		}
		if ( self::is_paid( $order ) ) {
			wp_send_json_success( array( 'redirect' => $order->get_checkout_order_received_url() ) );
		}
		$keys = self::rzp_keys();
		$ok   = $keys && $pid && $rid && $sig && $rid === (string) $order->get_meta( self::META_RZP_ORDER )
			&& hash_equals( hash_hmac( 'sha256', $rid . '|' . $pid, $keys[1] ), $sig );
		if ( ! $ok ) {
			$order->add_order_note( __( 'COD advance: the payment could not be verified (signature mismatch).', 'sl-cart-funnel' ) );
			wp_send_json_error( array( 'message' => __( 'We could not verify the payment. If money was deducted, it will be matched with your order automatically.', 'sl-cart-funnel' ) ) );
		}
		$amount = (float) $order->get_meta( self::META_DUE );
		$p      = self::rzp( 'GET', 'payments/' . rawurlencode( $pid ) );
		if ( ! is_wp_error( $p ) && isset( $p['amount'] ) ) {
			if ( isset( $p['status'] ) && 'authorized' === $p['status'] ) {
				self::rzp(
					'POST',
					'payments/' . rawurlencode( $pid ) . '/capture',
					array(
						'amount'   => (int) $p['amount'],
						'currency' => $p['currency'],
					)
				);
			}
			$amount = ( (int) $p['amount'] ) / 100;
		}
		self::mark_paid( $order, $pid, $amount );
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}
		wp_send_json_success( array( 'redirect' => $order->get_checkout_order_received_url() ) );
	}

	/**
	 * Advance and balance rows in order totals (thank you page, My Account, emails, invoices).
	 *
	 * @param array    $rows  Rows.
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_totals( $rows, $order ) {
		if ( self::is_advance_order( $order ) ) {
			unset( $rows['cart_subtotal'] );
			return $rows;
		}
		$a = self::amounts( $order );
		if ( ! $a || ( $a['due'] <= 0 && $a['paid'] <= 0 ) ) {
			return $rows;
		}
		$cur = array( 'currency' => $order->get_currency() );
		$new = array();
		foreach ( $rows as $k => $row ) {
			$new[ $k ] = $row;
			if ( 'order_total' !== $k ) {
				continue;
			}
			if ( $a['paid'] > 0 ) {
				$new['slcf_cod_paid']    = array(
					'label' => __( 'Advance paid online:', 'sl-cart-funnel' ),
					'value' => wc_price( $a['paid'], $cur ),
				);
				$new['slcf_cod_balance'] = array(
					'label' => $a['collected'] ? __( 'Paid on delivery:', 'sl-cart-funnel' ) : __( 'Balance to pay on delivery:', 'sl-cart-funnel' ),
					'value' => wc_price( $a['balance'], $cur ),
				);
			} else {
				$new['slcf_cod_due'] = array(
					'label' => __( 'Advance to pay online:', 'sl-cart-funnel' ),
					'value' => wc_price( $a['due'], $cur ),
				);
			}
		}
		if ( $a['paid'] > 0 && isset( $new['payment_method'] ) ) {
			/* translators: %s: advance amount */
			$new['payment_method']['value'] = sprintf( __( 'Cash on delivery (%s paid online in advance)', 'sl-cart-funnel' ), wc_price( $a['paid'], $cur ) );
		}
		return $new;
	}

	/**
	 * "Pay now / Pay on delivery" rows on the checkout when COD is picked.
	 */
	public static function review_rows() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}
		if ( 'cod' !== WC()->session->get( 'chosen_payment_method' ) ) {
			return;
		}
		$total = (float) WC()->cart->get_total( 'edit' );
		$adv   = self::advance_for( $total );
		if ( $adv <= 0 ) {
			return;
		}
		echo '<tr class="slf-cod-split"><th>' . esc_html__( 'Pay now (online)', 'sl-cart-funnel' ) . '</th><td><strong>' . wp_kses_post( wc_price( $adv ) ) . '</strong></td></tr>';
		echo '<tr class="slf-cod-split"><th>' . esc_html__( 'Pay on delivery', 'sl-cart-funnel' ) . '</th><td>' . wp_kses_post( wc_price( max( 0, $total - $adv ) ) ) . '</td></tr>';
	}

	/**
	 * Refresh checkout totals when the payment method changes, so the split rows update.
	 */
	public static function checkout_js() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() || ! self::active() ) {
			return;
		}
		$paynow = esc_js( __( 'Pay %s now', 'sl-cart-funnel' ) );
		$place  = esc_js( __( 'Place order', 'sl-cart-funnel' ) );
		$js  = "jQuery(function($){";
		// Refresh totals when the payment method changes so the split rows update.
		$js .= "var l='';$(document.body).on('change','input[name=\"payment_method\"]',function(){var v=$(this).val();if(v!==l){l=v;$(document.body).trigger('update_checkout');}});";
		// Show the amount due NOW on the Place order button (advance for COD, total otherwise).
		$js .= "function slcfBtn(){var b=document.getElementById('place_order');if(!b)return;var m=($('input[name=\"payment_method\"]:checked').val()||'');var amt='';";
		$js .= "if(m==='cod'){var rows=document.querySelectorAll('.slf-cod-split');for(var i=0;i<rows.length;i++){if(/\\(online\\)|now/i.test(rows[i].textContent)){var a=rows[i].querySelector('.amount,.woocommerce-Price-amount');amt=a?a.textContent.trim():'';}}}";
		$js .= "else{var t=document.querySelector('.order-total .amount, .order-total .woocommerce-Price-amount');amt=t?t.textContent.trim():'';}";
		$js .= "var base=b.getAttribute('data-value')||'" . $place . "';if(amt){var txt='" . $paynow . "'.replace('%s',amt);if(b.tagName==='BUTTON'){b.textContent=base+' - '+txt;}else{b.value=base+' - '+txt;}}}";
		$js .= "$(document.body).on('updated_checkout',function(){setTimeout(slcfBtn,30);});$(document.body).on('change','input[name=\"payment_method\"]',function(){setTimeout(slcfBtn,400);});setTimeout(slcfBtn,600);";
		$js .= "});";
		wp_print_inline_script_tag(
			$js,
			array(
				'id'               => 'slf-cod-js',
				'data-no-optimize' => '1',
			)
		);
	}

	/**
	 * Advance and balance in the admin order totals.
	 *
	 * @param int $order_id Order id.
	 */
	public static function admin_totals( $order_id ) {
		$order = wc_get_order( $order_id );
		$a     = self::amounts( $order );
		if ( ! $a || ( $a['due'] <= 0 && $a['paid'] <= 0 ) ) {
			return;
		}
		$cur  = array( 'currency' => $order->get_currency() );
		$rows = $a['paid'] > 0
			? array(
				__( 'Advance paid online:', 'sl-cart-funnel' ) => wc_price( $a['paid'], $cur ),
				( $a['collected'] ? __( 'Collected on delivery:', 'sl-cart-funnel' ) : __( 'Balance to collect (COD):', 'sl-cart-funnel' ) ) => wc_price( $a['balance'], $cur ),
			)
			: array( __( 'Advance pending:', 'sl-cart-funnel' ) => wc_price( $a['due'], $cur ) );
		foreach ( $rows as $label => $value ) {
			echo '<tr><td class="label">' . esc_html( $label ) . '</td><td width="1%"></td><td class="total">' . wp_kses_post( $value ) . '</td></tr>';
		}
	}

	/**
	 * Order action: mark the COD balance as collected.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function order_actions( $actions, $order = null ) {
		$a = self::amounts( $order );
		if ( $a && ! $a['collected'] ) {
			$actions['slcf_cod_collected'] = __( 'Mark COD amount as collected', 'sl-cart-funnel' );
		}
		return $actions;
	}

	/**
	 * Mark collected.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function action_collected( $order ) {
		self::mark_collected( $order, __( 'COD amount marked as collected.', 'sl-cart-funnel' ) );
	}

	/**
	 * Mark the COD balance as collected.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $note  Note.
	 */
	public static function mark_collected( $order, $note = '' ) {
		if ( ! $order instanceof WC_Order || 'cod' !== $order->get_payment_method() || 'yes' === $order->get_meta( self::META_COLLECTED ) ) {
			return;
		}
		$order->update_meta_data( self::META_COLLECTED, 'yes' );
		$order->save();
		if ( $note ) {
			$order->add_order_note( $note );
		}
	}

	/**
	 * Hourly check for paid advances whose confirmation never reached us.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'slcf_cod_reconcile' ) ) {
			wp_schedule_event( time() + 600, 'hourly', 'slcf_cod_reconcile' );
		}
	}

	/**
	 * Reconcile pending COD orders with Razorpay.
	 */
	public static function reconcile() {
		// Universal mode: an advance order may have been paid while the hook was missed.
		$linked = wc_get_orders(
			array(
				'status'         => array( 'pending', 'cancelled' ),
				'payment_method' => 'cod',
				'date_created'   => '>' . ( time() - 3 * DAY_IN_SECONDS ),
				'limit'          => 30,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_ADV_ORDER,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		foreach ( $linked as $order ) {
			$adv = wc_get_order( absint( $order->get_meta( self::META_ADV_ORDER ) ) );
			if ( $adv && $adv->is_paid() ) {
				self::advance_order_paid( $adv->get_id() );
			}
		}
		if ( ! self::rzp_keys() ) {
			return;
		}
		$orders = wc_get_orders(
			array(
				'status'         => array( 'pending' ),
				'payment_method' => 'cod',
				'date_created'   => '>' . ( time() - 3 * DAY_IN_SECONDS ),
				'limit'          => 30,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_RZP_ORDER,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		foreach ( $orders as $order ) {
			self::sync_from_razorpay( $order );
		}
	}
}
