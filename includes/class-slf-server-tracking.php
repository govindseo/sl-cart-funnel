<?php
/**
 * Server-side conversions: Meta Conversions API and GA4 Measurement Protocol.
 *
 * Purchases and leads are also sent from the server, so they count when the buyer
 * blocks scripts, closes the tab after paying, or never reaches the thank you page.
 * Meta: same event_id as the browser pixel ("order_<number>"), so each sale counts once.
 * GA4:  only orders the browser did not send (checked 15 minutes after payment).
 * Nothing is sent until an access token (Meta) or API secret (GA4) is saved.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server tracking.
 */
class SLCF_Server_Tracking {

	const LOG     = 'slcf_server_log';
	const GROUP   = 'slcf';
	const GRAPH   = 'https://graph.facebook.com/v21.0/';
	const GA4_URL = 'https://www.google-analytics.com/mp/collect';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! SLCF_Helper::module( 'tracking' ) ) {
			return;
		}
		add_action( 'woocommerce_new_order', array( __CLASS__, 'capture' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'paid' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'paid' ), 20, 1 );
		add_action( 'added_order_item_meta', array( __CLASS__, 'merged_offer' ), 20, 4 );
		add_action( 'slcf_optin_submitted', array( __CLASS__, 'optin_lead' ), 20, 4 );
		// Website forms (whole-site tracking only; the browser sends the same event id).
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor_lead' ), 20, 2 );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms_lead' ), 20, 4 );
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'cf7_lead' ), 20, 1 );

		add_action( 'slcf_capi_purchase', array( __CLASS__, 'send_purchase' ), 10, 1 );
		add_action( 'slcf_ga4_fallback', array( __CLASS__, 'ga4_fallback' ), 10, 1 );
		add_action( 'slcf_capi_offer', array( __CLASS__, 'send_offer' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ settings */

	/**
	 * Meta dataset (pixel) ID for server events.
	 *
	 * @return string
	 */
	public static function pixel_id() {
		$id = preg_replace( '/\D/', '', (string) SLCF_Helper::setting( 'capi_pixel' ) );
		return $id ? $id : preg_replace( '/\D/', '', (string) SLCF_Helper::setting( 'fb_pixel' ) );
	}

	/**
	 * GA4 measurement ID for server events.
	 *
	 * @return string
	 */
	public static function ga4_id() {
		$id = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) SLCF_Helper::setting( 'ga4_mp_id' ) );
		return strtoupper( $id ? $id : preg_replace( '/[^A-Za-z0-9\-]/', '', (string) SLCF_Helper::setting( 'ga4_id' ) ) );
	}

	/**
	 * Is Meta server sending set up?
	 *
	 * @return bool
	 */
	public static function meta_ready() {
		return self::pixel_id() && '' !== trim( (string) SLCF_Helper::setting( 'capi_token' ) );
	}

	/**
	 * Is GA4 server sending set up?
	 *
	 * @return bool
	 */
	public static function ga4_ready() {
		return self::ga4_id() && '' !== trim( (string) SLCF_Helper::setting( 'ga4_secret' ) );
	}

	/**
	 * Recent results.
	 *
	 * @return array
	 */
	public static function recent() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	/**
	 * Remember one result.
	 *
	 * @param string $where  Meta|GA4.
	 * @param string $event  Event.
	 * @param string $ref    Order or lead id.
	 * @param string $result Result.
	 */
	private static function log( $where, $event, $ref, $result ) {
		$log   = get_option( self::LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array( time(), $where, $event, (string) $ref, substr( (string) $result, 0, 160 ) );
		update_option( self::LOG, array_slice( $log, -30 ), false );
	}

	/* ------------------------------------------------------------------ helpers */

	/**
	 * Cookie value.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function cookie( $name ) {
		return isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
	}

	/**
	 * Browser identifiers of the current visitor.
	 *
	 * @return array
	 */
	public static function browser_ids() {
		$ids = array(
			'fbp' => self::cookie( '_fbp' ),
			'fbc' => self::cookie( '_fbc' ),
			'url' => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
			'ip'  => class_exists( 'WC_Geolocation' ) ? WC_Geolocation::get_ip_address() : '',
			'ua'  => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 400 ) : '',
			'cid' => '',
			'sid' => '',
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only click id.
		if ( ! $ids['fbc'] && ! empty( $_GET['fbclid'] ) ) {
			$ids['fbc'] = 'fb.1.' . round( microtime( true ) * 1000 ) . '.' . sanitize_text_field( wp_unslash( $_GET['fbclid'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( preg_match( '/^GA\d\.\d\.(\d+\.\d+)$/', self::cookie( '_ga' ), $m ) ) {
			$ids['cid'] = $m[1];
		}
		$ga4 = self::ga4_id();
		if ( $ga4 ) {
			$s = self::cookie( '_ga_' . preg_replace( '/^G-/', '', $ga4 ) );
			if ( preg_match( '/^GS1\.\d\.(\d+)\./', $s, $m ) || preg_match( '/^GS2\.\d\.s(\d+)/', $s, $m ) ) {
				$ids['sid'] = $m[1];
			}
		}
		return $ids;
	}

	/**
	 * Saved identifiers of an order (offer orders fall back to their main order).
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	private static function order_ids( $order ) {
		$ids    = $order->get_meta( '_slcf_ids' );
		$ids    = is_array( $ids ) ? $ids : array();
		$parent = absint( $order->get_meta( '_slcf_parent_order' ) );
		if ( $parent ) {
			$p  = wc_get_order( $parent );
			$pi = $p ? $p->get_meta( '_slcf_ids' ) : array();
			if ( is_array( $pi ) ) {
				foreach ( $pi as $k => $v ) {
					if ( empty( $ids[ $k ] ) ) {
						$ids[ $k ] = $v;
					}
				}
			}
		}
		if ( empty( $ids['ip'] ) ) {
			$ids['ip'] = $order->get_customer_ip_address();
		}
		if ( empty( $ids['ua'] ) ) {
			$ids['ua'] = $order->get_customer_user_agent();
		}
		return $ids;
	}

	/**
	 * SHA-256 of a normalised value.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	private static function hash( $v ) {
		$v = strtolower( trim( (string) $v ) );
		return '' === $v ? '' : hash( 'sha256', $v );
	}

	/**
	 * Phone in international digits (10-digit Indian numbers get 91).
	 *
	 * @param string $raw     Raw.
	 * @param string $country Country code.
	 * @return string
	 */
	private static function phone( $raw, $country ) {
		$d = ltrim( preg_replace( '/\D+/', '', (string) $raw ), '0' );
		if ( 10 === strlen( $d ) && in_array( $country, array( 'IN', '' ), true ) ) {
			$d = '91' . $d;
		}
		return $d;
	}

	/**
	 * Run a job in the background (Action Scheduler ships with WooCommerce).
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Args.
	 * @param int    $delay Seconds.
	 */
	private static function later( $hook, $args, $delay = 0 ) {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, self::GROUP ) ) {
				return;
			}
			as_schedule_single_action( time() + $delay, $hook, $args, self::GROUP );
			return;
		}
		wp_schedule_single_event( time() + $delay, $hook, $args );
	}

	/* ------------------------------------------------------------------ orders */

	/**
	 * Save the buyer's browser identifiers on a new order.
	 *
	 * @param int $order_id Order.
	 */
	public static function capture( $order_id ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_slcf_ids' ) ) {
			return;
		}
		$order->update_meta_data( '_slcf_ids', self::browser_ids() );
		if ( SLCF_Helper::setting( 'tracking_consent', 0 ) ) {
			$order->update_meta_data( '_slcf_consent', SLCF_Helper::tracking_consent() ? 'yes' : 'no' );
		}
		$order->save_meta_data();
	}

	/**
	 * Is this order a new online conversion we should send?
	 *
	 * @param WC_Order|false $order Order.
	 * @return bool
	 */
	private static function countable( $order ) {
		if ( ! $order instanceof WC_Order || $order->get_total() <= 0 || 'admin' === $order->get_created_via() ) {
			return false;
		}
		if ( 'funnel' === SLCF_Helper::setting( 'server_scope' ) && ! self::is_funnel_order( $order ) ) {
			return false;
		}
		// "Wait for visitor consent": only orders placed after the buyer allowed marketing cookies.
		if ( SLCF_Helper::setting( 'tracking_consent', 0 ) && 'yes' !== $order->get_meta( '_slcf_consent' ) ) {
			return false;
		}
		/**
		 * Filter: send this order as a server-side conversion?
		 *
		 * @param bool     $send  Send.
		 * @param WC_Order $order Order.
		 */
		return (bool) apply_filters( 'slcf_server_track_order', true, $order );
	}

	/**
	 * Was the order placed through a funnel?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function is_funnel_order( $order ) {
		if ( $order->get_meta( '_slcf_parent_order' ) || 'slcf_offer' === $order->get_created_via() ) {
			return true;
		}
		foreach ( array( '_slcf_funnel_id', '_slcf_checkout_id' ) as $k ) {
			if ( $order->get_meta( $k ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Order accepted (COD) or paid: queue the Purchase.
	 *
	 * @param int $order_id Order.
	 */
	public static function paid( $order_id ) {
		if ( ! self::meta_ready() && ! self::ga4_ready() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! self::countable( $order ) || $order->get_meta( '_slcf_server_queued' ) ) {
			return;
		}
		// Old orders whose status is changed by hand later are not new conversions.
		$created = $order->get_date_created();
		if ( $created && $created->getTimestamp() < time() - 3 * DAY_IN_SECONDS ) {
			return;
		}
		$order->update_meta_data( '_slcf_server_queued', time() );
		$order->save_meta_data();
		if ( self::meta_ready() ) {
			self::later( 'slcf_capi_purchase', array( $order->get_id() ), 5 );
		}
		if ( self::ga4_ready() ) {
			self::later( 'slcf_ga4_fallback', array( $order->get_id() ), 15 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Hashed customer details for Meta.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $ids   Browser ids.
	 * @return array
	 */
	private static function user_data( $order, $ids ) {
		$country = $order->get_billing_country();
		$u       = array(
			'em'          => self::hash( $order->get_billing_email() ),
			'ph'          => self::hash( self::phone( $order->get_billing_phone(), $country ) ),
			'fn'          => self::hash( $order->get_billing_first_name() ),
			'ln'          => self::hash( $order->get_billing_last_name() ),
			'ct'          => self::hash( preg_replace( '/[^a-z]/', '', strtolower( $order->get_billing_city() ) ) ),
			'st'          => self::hash( $order->get_billing_state() ),
			'zp'          => self::hash( preg_replace( '/\s+/', '', $order->get_billing_postcode() ) ),
			'country'     => self::hash( $country ),
			'external_id' => self::hash( $order->get_customer_id() ? 'u' . $order->get_customer_id() : $order->get_billing_email() ),
		);
		$out = array();
		foreach ( $u as $k => $v ) {
			if ( '' !== $v ) {
				$out[ $k ] = array( $v );
			}
		}
		foreach ( array( 'ip' => 'client_ip_address', 'ua' => 'client_user_agent', 'fbp' => 'fbp', 'fbc' => 'fbc' ) as $k => $meta_key ) {
			if ( ! empty( $ids[ $k ] ) ) {
				$out[ $meta_key ] = $ids[ $k ];
			}
		}
		return $out;
	}

	/**
	 * POST events to the Meta Conversions API.
	 *
	 * @param array  $events Events.
	 * @param string $ref    Reference for the log.
	 * @return bool
	 */
	private static function meta_post( $events, $ref ) {
		if ( ! self::meta_ready() ) {
			return false;
		}
		$body = array( 'data' => $events );
		$test = trim( (string) SLCF_Helper::setting( 'capi_test_code' ) );
		if ( $test ) {
			$body['test_event_code'] = $test;
		}
		$res  = wp_remote_post(
			self::GRAPH . rawurlencode( self::pixel_id() ) . '/events?access_token=' . rawurlencode( trim( (string) SLCF_Helper::setting( 'capi_token' ) ) ),
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$msg  = is_wp_error( $res ) ? $res->get_error_message() : wp_remote_retrieve_body( $res );
		self::log( 'Meta', $events[0]['event_name'], $ref, 200 === $code ? 'ok' : 'error ' . $code . ': ' . $msg );
		return 200 === $code;
	}

	/**
	 * Send the Purchase of an order to Meta.
	 *
	 * @param int $order_id Order.
	 */
	public static function send_purchase( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! self::countable( $order ) || $order->get_meta( '_slcf_capi_sent' ) ) {
			return;
		}
		$ids      = self::order_ids( $order );
		$lines    = SLCF_Tracking::main_lines( $order );
		$contents = array();
		$cids     = array();
		$n        = 0;
		foreach ( $lines as $line ) {
			$pid        = (string) $line->get_product_id();
			$qty        = max( 1, (int) $line->get_quantity() );
			$cids[]     = $pid;
			$contents[] = array(
				'id'         => $pid,
				'quantity'   => $qty,
				'item_price' => round( (float) $order->get_item_total( $line, true, false ), 2 ),
			);
			$n         += $qty;
		}
		$paid = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		$time = $paid ? $paid->getTimestamp() : time();
		$ok   = self::meta_post(
			array(
				array(
					'event_name'       => 'Purchase',
					'event_time'       => ( time() - $time ) < 6 * DAY_IN_SECONDS ? $time : time(),
					'event_id'         => self::order_event_id( $order ),
					'action_source'    => 'website',
					'event_source_url' => ! empty( $ids['url'] ) ? $ids['url'] : wc_get_checkout_url(),
					'user_data'        => self::user_data( $order, $ids ),
					'custom_data'      => array(
						'currency'     => $order->get_currency(),
						'value'        => SLCF_Tracking::lines_value( $order, $lines ),
						'content_type' => 'product',
						'content_ids'  => array_values( array_unique( $cids ) ),
						'contents'     => $contents,
						'num_items'    => $n,
						'order_id'     => (string) $order->get_order_number(),
					) + self::order_context( $order ),
				),
			),
			'#' . $order->get_order_number()
		);
		if ( $ok ) {
			$order->update_meta_data( '_slcf_capi_sent', time() );
			$order->save_meta_data();
		}
	}

	/**
	 * Where an order came from, sent with every purchase so Meta custom conversions
	 * and GA4 reports can split funnel sales from normal store sales.
	 *   order_source: funnel | store_checkout (the funnel that replaced the WooCommerce checkout) | store
	 *   funnel_id, funnel_name: the funnel, when there is one
	 *   offer_type: upsell | downsell, for one-click offers
	 *
	 * @param WC_Order                   $order Order.
	 * @param WC_Order_Item_Product|null $line  Offer line added to the order, if any.
	 * @return array
	 */
	public static function order_context( $order, $line = null ) {
		$funnel = absint( $order->get_meta( '_slcf_funnel_id' ) );
		$parent = absint( $order->get_meta( '_slcf_parent_order' ) );
		if ( ! $funnel && $parent ) {
			$p      = wc_get_order( $parent );
			$funnel = $p ? absint( $p->get_meta( '_slcf_funnel_id' ) ) : 0;
		}
		$ctx = array( 'order_source' => 'store' );
		if ( $funnel ) {
			$ctx['order_source'] = SLCF_Helper::default_checkout_funnel() === $funnel ? 'store_checkout' : 'funnel';
			$ctx['funnel_id']    = (string) $funnel;
			$ctx['funnel_name']  = html_entity_decode( wp_strip_all_tags( get_the_title( $funnel ) ), ENT_QUOTES, 'UTF-8' );
		}
		$step = 0;
		if ( $line ) {
			$step = absint( $line->get_meta( '_slcf_offer_step' ) );
		} elseif ( $parent || 'slcf_offer' === $order->get_created_via() ) {
			$step = absint( $order->get_meta( '_slcf_offer_step' ) );
		}
		if ( $step || $line || $parent ) {
			$type              = $step ? SLCF_Helper::step_type( $step ) : '';
			$ctx['offer_type'] = in_array( $type, array( 'upsell', 'downsell' ), true ) ? $type : 'offer';
		}
		/**
		 * Filter: order context sent with purchase events.
		 *
		 * @param array                      $ctx   Context.
		 * @param WC_Order                   $order Order.
		 * @param WC_Order_Item_Product|null $line  Offer line.
		 */
		return (array) apply_filters( 'slcf_order_context', $ctx, $order, $line );
	}

	/**
	 * Event id shared by the browser pixel and the server for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function order_event_id( $order ) {
		return 'order_' . $order->get_order_number();
	}

	/**
	 * Event id for one offer added to an existing order ("merge" mode).
	 *
	 * @param WC_Order $order   Order.
	 * @param int      $item_id Order item.
	 * @return string
	 */
	public static function offer_event_id( $order, $item_id ) {
		return 'order_' . $order->get_order_number() . '-offer-' . absint( $item_id );
	}

	/**
	 * POST one event to GA4.
	 *
	 * @param array  $ids     Browser ids.
	 * @param int    $user_id WP user.
	 * @param string $name    Event.
	 * @param array  $params  Params.
	 * @param string $ref     Reference for the log.
	 * @return bool
	 */
	private static function ga4_post( $ids, $user_id, $name, $params, $ref ) {
		if ( ! self::ga4_ready() ) {
			return false;
		}
		if ( ! empty( $ids['sid'] ) ) {
			$params['session_id'] = $ids['sid'];
		}
		$params['engagement_time_msec'] = 1;
		$body                           = array(
			'client_id' => ! empty( $ids['cid'] ) ? $ids['cid'] : wp_rand( 100000000, 999999999 ) . '.' . time(),
			'events'    => array(
				array(
					'name'   => $name,
					'params' => $params,
				),
			),
		);
		if ( $user_id ) {
			$body['user_id'] = (string) $user_id;
		}
		$res  = wp_remote_post(
			add_query_arg(
				array(
					'measurement_id' => self::ga4_id(),
					'api_secret'     => trim( (string) SLCF_Helper::setting( 'ga4_secret' ) ),
				),
				self::GA4_URL
			),
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$ok   = $code >= 200 && $code < 300;
		self::log( 'GA4', $name, $ref, $ok ? 'ok' : 'error ' . $code );
		return $ok;
	}

	/**
	 * Did a browser tag already send this purchase to GA4?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function ga4_sent_in_browser( $order ) {
		if ( class_exists( 'SLCF_Site_Tracking' ) && SLCF_Site_Tracking::active() ) {
			// Whole-site tracking marks orders it sent; with "Site Kit keeps GA4" the browser sends no purchase to GA4.
			$sends = 'gtm' === SLCF_Site_Tracking::method() || '' !== SLCF_Site_Tracking::ga4_id();
			return $sends && (bool) $order->get_meta( '_sldl_purchase_sent' );
		}
		$browser_ga = SLCF_Helper::setting( 'ga4_id' ) || SLCF_Helper::setting( 'gtm_id' );
		$keys       = $browser_ga ? array( '_slcf_pixel_purchase' ) : array();
		// SEO Lands' own dataLayer code marks orders with this key.
		$keys[] = '_sldl_purchase_sent';
		/**
		 * Filter: order meta keys that mean "the browser already sent this purchase to GA4".
		 *
		 * @param array    $keys  Meta keys.
		 * @param WC_Order $order Order.
		 */
		foreach ( (array) apply_filters( 'slcf_ga4_browser_sent_keys', $keys, $order ) as $k ) {
			if ( $order->get_meta( $k ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * GA4 purchase for orders the browser missed.
	 *
	 * @param int $order_id Order.
	 */
	public static function ga4_fallback( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! self::countable( $order ) || $order->get_meta( '_slcf_ga4_sent' ) || self::ga4_sent_in_browser( $order ) ) {
			return;
		}
		$lines = SLCF_Tracking::main_lines( $order );
		$items = array();
		$i     = 0;
		foreach ( $lines as $line ) {
			$items[] = array(
				'item_id'   => (string) $line->get_product_id(),
				'item_name' => $line->get_name(),
				'price'     => round( (float) $order->get_item_total( $line, true, false ), 2 ),
				'quantity'  => max( 1, (int) $line->get_quantity() ),
				'index'     => $i++,
			);
		}
		$params = array(
			'transaction_id' => (string) $order->get_order_number(),
			'value'          => SLCF_Tracking::lines_value( $order, $lines ),
			'tax'            => round( (float) $order->get_total_tax(), 2 ),
			'shipping'       => round( (float) $order->get_shipping_total(), 2 ),
			'currency'       => $order->get_currency(),
			'payment_type'   => $order->get_payment_method_title(),
			'items'          => $items,
		);
		$ctx    = self::order_context( $order );
		$params['order_source'] = $ctx['order_source'];
		if ( ! empty( $ctx['funnel_name'] ) ) {
			$params['funnel_name'] = $ctx['funnel_name'];
		}
		if ( $order->get_coupon_codes() ) {
			$params['coupon'] = implode( ',', $order->get_coupon_codes() );
		}
		if ( self::ga4_post( self::order_ids( $order ), $order->get_customer_id(), 'purchase', $params, '#' . $order->get_order_number() ) ) {
			// Also stop the browser scripts from sending it later.
			$order->update_meta_data( '_slcf_ga4_sent', time() );
			$order->update_meta_data( '_slcf_pixel_purchase', 1 );
			$order->update_meta_data( '_sldl_purchase_sent', 'server' );
			$order->save_meta_data();
		}
	}

	/* ------------------------------------------------------------------ merged offers */

	/**
	 * An offer was added to an existing order ("merge" mode).
	 *
	 * @param int    $mid     Meta id.
	 * @param int    $item_id Order item.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Step id.
	 */
	public static function merged_offer( $mid, $item_id, $key, $value ) {
		if ( '_slcf_offer_step' !== $key || ( ! self::meta_ready() && ! self::ga4_ready() ) || ! function_exists( 'wc_get_order_id_by_order_item_id' ) ) {
			return;
		}
		$order_id = (int) wc_get_order_id_by_order_item_id( $item_id );
		if ( $order_id ) {
			self::later( 'slcf_capi_offer', array( $order_id, (int) $item_id ), 10 );
		}
	}

	/**
	 * Send a merged offer as its own Purchase (the main order was already sent).
	 *
	 * @param int $order_id Order.
	 * @param int $item_id  Order item.
	 */
	public static function send_offer( $order_id, $item_id ) {
		$order = wc_get_order( $order_id );
		$line  = $order ? $order->get_item( $item_id ) : null;
		// Separate offer orders are sent as a normal Purchase of their own.
		if ( ! self::countable( $order ) || ! $line || $line->get_meta( '_slcf_server_sent' ) || ! SLCF_Tracking::is_merged_offer( $order, $line ) ) {
			return;
		}
		$qty   = max( 1, (int) $line->get_quantity() );
		$total = round( (float) $line->get_total() + (float) $line->get_total_tax(), 2 );
		if ( $total <= 0 ) {
			return;
		}
		$ids = self::order_ids( $order );
		$eid = self::offer_event_id( $order, $item_id );
		$pid = (string) $line->get_product_id();
		self::meta_post(
			array(
				array(
					'event_name'       => 'Purchase',
					'event_time'       => time(),
					'event_id'         => $eid,
					'action_source'    => 'website',
					'event_source_url' => ! empty( $ids['url'] ) ? $ids['url'] : home_url( '/' ),
					'user_data'        => self::user_data( $order, $ids ),
					'custom_data'      => array(
						'currency'     => $order->get_currency(),
						'value'        => $total,
						'content_type' => 'product',
						'content_ids'  => array( $pid ),
						'contents'     => array(
							array(
								'id'         => $pid,
								'quantity'   => $qty,
								'item_price' => round( $total / $qty, 2 ),
							),
						),
						'num_items'    => $qty,
						'order_id'     => substr( $eid, 6 ),
					) + self::order_context( $order, $line ),
				),
			),
			'#' . substr( $eid, 6 )
		);
		if ( ! $line->get_meta( '_slcf_pixel_purchase' ) ) {
			self::ga4_post(
				$ids,
				$order->get_customer_id(),
				'purchase',
				array(
					'transaction_id' => substr( $eid, 6 ),
					'value'          => $total,
					'currency'       => $order->get_currency(),
					'order_source'   => self::order_context( $order, $line )['order_source'],
					'funnel_name'    => isset( self::order_context( $order, $line )['funnel_name'] ) ? self::order_context( $order, $line )['funnel_name'] : '',
					'items'          => array(
						array(
							'item_id'   => $pid,
							'item_name' => $line->get_name(),
							'price'     => round( $total / $qty, 2 ),
							'quantity'  => $qty,
						),
					),
				),
				'#' . substr( $eid, 6 )
			);
		}
		$line->update_meta_data( '_slcf_server_sent', time() );
		$line->save_meta_data();
	}

	/* ------------------------------------------------------------------ leads */

	/**
	 * Optin form submitted: send Lead (the browser pixel uses the same event id).
	 *
	 * @param int    $step_id Step.
	 * @param string $name    Name.
	 * @param string $email   Email.
	 * @param string $phone   Phone.
	 */
	public static function optin_lead( $step_id, $name, $email, $phone ) {
		if ( ! SLCF_Helper::tracking_consent() ) {
			return;
		}
		$eid = 'lead_' . wp_generate_password( 12, false );
		SLCF_Helper::session_set( 'slcf_optin_eid', $eid );
		if ( ! self::meta_ready() ) {
			return;
		}
		$ids   = self::browser_ids();
		$parts = preg_split( '/\s+/', trim( (string) $name ), 2 );
		$u     = array();
		foreach ( array(
			'em'          => $email,
			'ph'          => self::phone( $phone, 'IN' ),
			'fn'          => isset( $parts[0] ) ? $parts[0] : '',
			'ln'          => isset( $parts[1] ) ? $parts[1] : '',
			'external_id' => $email,
		) as $k => $v ) {
			$h = self::hash( $v );
			if ( $h ) {
				$u[ $k ] = array( $h );
			}
		}
		foreach ( array( 'ip' => 'client_ip_address', 'ua' => 'client_user_agent', 'fbp' => 'fbp', 'fbc' => 'fbc' ) as $k => $meta_key ) {
			if ( ! empty( $ids[ $k ] ) ) {
				$u[ $meta_key ] = $ids[ $k ];
			}
		}
		self::meta_post(
			array(
				array(
					'event_name'       => 'Lead',
					'event_time'       => time(),
					'event_id'         => $eid,
					'action_source'    => 'website',
					'event_source_url' => get_permalink( $step_id ) ? get_permalink( $step_id ) : home_url( '/' ),
					'user_data'        => $u,
					'custom_data'      => array( 'content_name' => get_the_title( $step_id ) ),
				),
			),
			$eid
		);
	}

	/* ------------------------------------------------------------------ website forms */

	/**
	 * Send a website form as a Lead (Conversions API). The browser Lead carries the same
	 * event id (cookie slcf_leid set on submit), so Meta counts it once.
	 *
	 * @param array  $fields Field name => value.
	 * @param string $form   Form label.
	 */
	private static function form_lead( $fields, $form ) {
		if ( ! SLCF_Helper::tracking_consent() || ! self::meta_ready() || ! class_exists( 'SLCF_Site_Tracking' ) || ! SLCF_Site_Tracking::active() ) {
			return;
		}
		$email = '';
		$phone = '';
		$name  = '';
		foreach ( (array) $fields as $k => $v ) {
			$v = is_array( $v ) ? implode( ' ', $v ) : (string) $v;
			$v = trim( wp_strip_all_tags( $v ) );
			if ( ! $email && is_email( $v ) ) {
				$email = $v;
			} elseif ( ! $phone && preg_match( '/^[\d\s\+\-\(\)]{8,20}$/', $v ) ) {
				$phone = $v;
			} elseif ( ! $name && preg_match( '/name/i', (string) $k ) && strlen( $v ) < 80 ) {
				$name = $v;
			}
		}
		$eid = preg_replace( '/[^a-z0-9_]/i', '', self::cookie( 'slcf_leid' ) );
		$eid = $eid ? $eid : 'lead_' . wp_generate_password( 12, false );
		$ids = self::browser_ids();
		$u   = array();
		$parts = preg_split( '/\s+/', $name, 2 );
		foreach ( array(
			'em'          => $email,
			'ph'          => $phone ? self::phone( $phone, 'IN' ) : '',
			'fn'          => isset( $parts[0] ) ? $parts[0] : '',
			'ln'          => isset( $parts[1] ) ? $parts[1] : '',
			'external_id' => $email,
		) as $k => $v ) {
			$h = self::hash( $v );
			if ( $h ) {
				$u[ $k ] = array( $h );
			}
		}
		foreach ( array( 'ip' => 'client_ip_address', 'ua' => 'client_user_agent', 'fbp' => 'fbp', 'fbc' => 'fbc' ) as $k => $meta_key ) {
			if ( ! empty( $ids[ $k ] ) ) {
				$u[ $meta_key ] = $ids[ $k ];
			}
		}
		self::meta_post(
			array(
				array(
					'event_name'       => 'Lead',
					'event_time'       => time(),
					'event_id'         => $eid,
					'action_source'    => 'website',
					'event_source_url' => ! empty( $ids['url'] ) ? $ids['url'] : home_url( '/' ),
					'user_data'        => $u,
					'custom_data'      => array(
						'lead_source' => 'website_form',
						'form_name'   => $form,
					),
				),
			),
			$eid
		);
	}

	/**
	 * Elementor Pro form.
	 *
	 * @param object $record  Record.
	 * @param object $handler Handler.
	 */
	public static function elementor_lead( $record, $handler ) {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		$fields = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$fields[ $id ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		self::form_lead( $fields, 'elementor' );
	}

	/**
	 * WPForms form.
	 *
	 * @param array $fields    Fields.
	 * @param array $entry     Entry.
	 * @param array $form_data Form.
	 * @param int   $entry_id  Entry id.
	 */
	public static function wpforms_lead( $fields, $entry, $form_data, $entry_id ) {
		$flat = array();
		foreach ( (array) $fields as $f ) {
			$flat[ isset( $f['name'] ) ? $f['name'] : '' ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		self::form_lead( $flat, 'wpforms' );
	}

	/**
	 * Contact Form 7 form.
	 *
	 * @param object $form Form.
	 */
	public static function cf7_lead( $form ) {
		$sub = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
		self::form_lead( $sub ? (array) $sub->get_posted_data() : array(), 'contact_form_7' );
	}
}
