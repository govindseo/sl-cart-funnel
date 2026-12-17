<?php
/**
 * Shipping and tracking: Shiprocket (and through it every courier it works with),
 * or any courier by hand. Order statuses update themselves, the customer gets
 * branded emails and tracks the order on this website.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shipping.
 */
class SLCF_Shipping {

	const OPT = 'slcf_ship';

	/**
	 * Settings cache.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_statuses' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'order_statuses' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( __CLASS__, 'paid_statuses' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( __CLASS__, 'paid_statuses' ) );
		add_filter( 'woocommerce_order_is_download_permitted', array( __CLASS__, 'download_permitted' ), 10, 2 );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'email_classes' ) );
		add_filter( 'woocommerce_email_actions', array( __CLASS__, 'email_actions' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'slcf_track_order', array( __CLASS__, 'shortcode' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'maybe_auto_push' ), 30 );
		add_action( 'slcf_ship_push', array( __CLASS__, 'push_async' ) );
		add_action( 'slcf_ship_poll', array( __CLASS__, 'poll' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'account_actions' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_track_link' ), 25 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_create_page' ) );
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'      => 1,
			'provider'     => 'shiprocket',
			'sr_email'     => '',
			'sr_password'  => '',
			'sr_pickup'    => '',
			'sr_auto'      => 0,
			'sr_auto_awb'  => 0,
			'weight'       => 0.3,
			'length'       => 15,
			'breadth'      => 12,
			'height'       => 5,
			'token'        => '',
			'track_page'   => 0,
			'show_courier' => 1,
			'poll'         => 1,
		);
	}

	/**
	 * Settings.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$saved          = get_option( self::OPT, array() );
			self::$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
			if ( empty( self::$settings['token'] ) ) {
				self::$settings['token'] = wp_generate_password( 32, false );
				update_option( self::OPT, self::$settings, false );
			}
		}
		return self::$settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : '';
	}

	/**
	 * Save settings.
	 *
	 * @param array $values Values.
	 */
	public static function save( $values ) {
		update_option( self::OPT, $values, false );
		self::$settings = null;
		delete_transient( 'slcf_sr_token' );
	}

	/**
	 * Shipping & tracking switched on?
	 *
	 * @return bool
	 */
	public static function active() {
		return (bool) self::setting( 'enabled' );
	}

	/**
	 * Does the order have anything to ship? Digital-only orders (courses, downloads,
	 * services) never get tracking, shipments or shipping emails.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function needs_shipping( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		foreach ( $order->get_items() as $item ) {
			$p = $item->get_product();
			if ( ! $p || $p->needs_shipping() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Webhook URL (avoids the words Shiprocket does not allow in webhook URLs).
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( 'slcf/v1/ship-update' );
	}

	/* -----------------------------------------------------------------
	 * Order statuses
	 * -------------------------------------------------------------- */

	/**
	 * Our statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'wc-slf-shipped' => _x( 'Shipped', 'Order status', 'sl-cart-funnel' ),
			'wc-slf-ofd'     => _x( 'Out for delivery', 'Order status', 'sl-cart-funnel' ),
			'wc-slf-rto'     => _x( 'Returned to us', 'Order status', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Register post statuses (needed for the classic order storage).
	 */
	public static function register_statuses() {
		$counts = array(
			/* translators: %s: number of orders */
			'wc-slf-shipped' => _n_noop( 'Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>', 'sl-cart-funnel' ),
			/* translators: %s: number of orders */
			'wc-slf-ofd'     => _n_noop( 'Out for delivery <span class="count">(%s)</span>', 'Out for delivery <span class="count">(%s)</span>', 'sl-cart-funnel' ),
			/* translators: %s: number of orders */
			'wc-slf-rto'     => _n_noop( 'Returned to us <span class="count">(%s)</span>', 'Returned to us <span class="count">(%s)</span>', 'sl-cart-funnel' ),
		);
		foreach ( self::statuses() as $key => $label ) {
			register_post_status(
				$key,
				array(
					'label'                     => $label,
					'public'                    => false,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					'label_count'               => $counts[ $key ],
				)
			);
		}
	}

	/**
	 * Add our statuses after "Processing".
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function order_statuses( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$out = array_merge( $out, self::statuses() );
			}
		}
		return array_merge( $out, self::statuses() );
	}

	/**
	 * Shipped and out-for-delivery orders count as confirmed sales.
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function paid_statuses( $statuses ) {
		return array_unique( array_merge( (array) $statuses, array( 'slf-shipped', 'slf-ofd' ) ) );
	}

	/**
	 * Downloads stay available while shipping.
	 *
	 * @param bool     $ok    Permitted.
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function download_permitted( $ok, $order ) {
		return $ok || ( $order instanceof WC_Order && $order->has_status( array( 'slf-shipped', 'slf-ofd' ) ) );
	}

	/* -----------------------------------------------------------------
	 * Emails
	 * -------------------------------------------------------------- */

	/**
	 * Register emails.
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public static function email_classes( $emails ) {
		require_once SLCF_DIR . 'includes/class-slf-email-shipment.php';
		$emails['SLCF_Email_Shipped']          = new SLCF_Email_Shipped();
		$emails['SLCF_Email_Out_For_Delivery'] = new SLCF_Email_Out_For_Delivery();
		return $emails;
	}

	/**
	 * Status changes that send emails.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function email_actions( $actions ) {
		$actions[] = 'woocommerce_order_status_slf-shipped';
		$actions[] = 'woocommerce_order_status_slf-ofd';
		return $actions;
	}

	/**
	 * Tracking box for emails.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $plain Plain text.
	 * @return string
	 */
	public static function email_box( $order, $plain = false ) {
		$awb     = (string) $order->get_meta( '_slcf_ship_awb' );
		$courier = self::setting( 'show_courier' ) ? (string) $order->get_meta( '_slcf_ship_courier' ) : '';
		$etd     = (int) $order->get_meta( '_slcf_ship_etd' );
		$url     = self::track_url( $order );
		$color   = class_exists( 'SLCF_Documents' ) ? sanitize_hex_color( SLCF_Documents::setting( 'color' ) ) : '';
		$color   = $color ? $color : '#111827';
		$rows    = array();
		if ( $courier ) {
			$rows[ __( 'Delivery partner', 'sl-cart-funnel' ) ] = $courier;
		}
		if ( $awb ) {
			$rows[ __( 'Tracking ID', 'sl-cart-funnel' ) ] = $awb;
		}
		if ( $etd ) {
			$rows[ __( 'Expected delivery', 'sl-cart-funnel' ) ] = date_i18n( get_option( 'date_format' ), $etd );
		}
		if ( $plain ) {
			$t = '';
			foreach ( $rows as $k => $v ) {
				$t .= $k . ': ' . $v . "\n";
			}
			return $t . ( $url ? __( 'Track your order:', 'sl-cart-funnel' ) . ' ' . $url . "\n" : '' ) . "\n";
		}
		$h = '<div style="margin:0 0 24px;padding:16px 18px;border:1px solid #e5e7eb;border-radius:10px;background:#fafafa">';
		foreach ( $rows as $k => $v ) {
			$h .= '<p style="margin:0 0 6px"><span style="color:#6b7280">' . esc_html( $k ) . ':</span> <strong>' . esc_html( $v ) . '</strong></p>';
		}
		if ( $url ) {
			$h .= '<p style="margin:12px 0 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:11px 20px;border-radius:8px;background:' . esc_attr( $color ) . ';color:#ffffff;text-decoration:none;font-weight:bold">' . esc_html__( 'Track your order', 'sl-cart-funnel' ) . '</a></p>';
		}
		return $h . '</div>';
	}

	/* -----------------------------------------------------------------
	 * Updates (from Shiprocket, polling or by hand)
	 * -------------------------------------------------------------- */

	/**
	 * Normalise a courier status text.
	 *
	 * @param string $raw Raw status.
	 * @return string delivered|ofd|ndr|rto|cancelled|exception|pickup|shipped|other
	 */
	public static function map_status( $raw ) {
		$s = strtoupper( trim( (string) $raw ) );
		if ( '' === $s ) {
			return 'other';
		}
		$has = function ( $words ) use ( $s ) {
			foreach ( (array) $words as $w ) {
				if ( false !== strpos( $s, $w ) ) {
					return true;
				}
			}
			return false;
		};
		if ( $has( array( 'RTO', 'RETURN' ) ) ) {
			return 'rto';
		}
		if ( $has( 'UNDELIVERED' ) || $has( array( 'NDR', 'DELIVERY ATTEMPT', 'DELIVERY FAILED' ) ) ) {
			return 'ndr';
		}
		if ( $has( 'OUT FOR DELIVERY' ) ) {
			return 'ofd';
		}
		if ( $has( 'DELIVERED' ) ) {
			return 'delivered';
		}
		if ( $has( 'CANCEL' ) ) {
			return 'cancelled';
		}
		if ( $has( array( 'LOST', 'DAMAGE', 'DESTROYED', 'DISPOSED' ) ) ) {
			return 'exception';
		}
		if ( $has( array( 'OUT FOR PICKUP', 'PICKUP SCHEDULED', 'PICKUP GENERATED', 'PICKUP QUEUED', 'PICKUP RESCHEDULED', 'PICKUP ERROR', 'PICKUP EXCEPTION', 'AWB ASSIGNED', 'LABEL GENERATED', 'MANIFEST', 'INVOICED', 'READY TO SHIP', 'NEW' ) ) ) {
			return 'pickup';
		}
		if ( $has( array( 'PICKED UP', 'SHIPPED', 'TRANSIT', 'DISPATCH', 'REACHED', 'HUB', 'MISROUTED', 'DELAYED', 'CONNECTED', 'RECEIVED' ) ) ) {
			return 'shipped';
		}
		return 'other';
	}

	/**
	 * Turn a hex colour into an rgba() string.
	 *
	 * @param string $hex   Hex colour.
	 * @param float  $alpha Alpha 0-1.
	 * @return string
	 */
	public static function rgba( $hex, $alpha ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			$hex = '111827';
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return 'rgba(' . $r . ',' . $g . ',' . $b . ',' . round( (float) $alpha, 2 ) . ')';
	}

	/**
	 * Customer-facing words for a status.
	 *
	 * @param string $norm Normalised status.
	 * @return string
	 */
	public static function status_text( $norm ) {
		$map = array(
			'new'       => __( 'Order confirmed', 'sl-cart-funnel' ),
			'pickup'    => __( 'Packed, waiting for pickup', 'sl-cart-funnel' ),
			'shipped'   => __( 'Shipped', 'sl-cart-funnel' ),
			'ofd'       => __( 'Out for delivery', 'sl-cart-funnel' ),
			'ndr'       => __( 'Delivery attempt failed', 'sl-cart-funnel' ),
			'delivered' => __( 'Delivered', 'sl-cart-funnel' ),
			'rto'       => __( 'Returning to seller', 'sl-cart-funnel' ),
			'cancelled' => __( 'Shipment cancelled', 'sl-cart-funnel' ),
			'exception' => __( 'Delayed, we are looking into it', 'sl-cart-funnel' ),
		);
		return isset( $map[ $norm ] ) ? $map[ $norm ] : __( 'In progress', 'sl-cart-funnel' );
	}

	/**
	 * Apply a tracking update to an order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $u     Update: raw, status (optional), awb, courier, etd, events[], source.
	 */
	public static function apply_update( $order, $u ) {
		$raw  = isset( $u['raw'] ) ? (string) $u['raw'] : '';
		$norm = ! empty( $u['status'] ) ? $u['status'] : self::map_status( $raw );
		if ( ! empty( $u['awb'] ) ) {
			$order->update_meta_data( '_slcf_ship_awb', sanitize_text_field( $u['awb'] ) );
		}
		if ( ! empty( $u['courier'] ) ) {
			$order->update_meta_data( '_slcf_ship_courier', sanitize_text_field( $u['courier'] ) );
		}
		if ( ! empty( $u['etd'] ) ) {
			$order->update_meta_data( '_slcf_ship_etd', (int) $u['etd'] );
		}
		if ( ! empty( $u['tracking_url'] ) ) {
			$order->update_meta_data( '_slcf_ship_courier_url', esc_url_raw( $u['tracking_url'] ) );
		}
		$events = $order->get_meta( '_slcf_ship_events' );
		$events = is_array( $events ) ? array_values( array_filter( $events, 'is_array' ) ) : array();
		$seen   = array();
		foreach ( $events as $ev ) {
			$seen[ ( isset( $ev['t'] ) ? $ev['t'] : 0 ) . '|' . ( isset( $ev['a'] ) ? $ev['a'] : '' ) ] = true;
		}
		foreach ( isset( $u['events'] ) ? (array) $u['events'] : array() as $ev ) {
			$ev = array(
				't' => isset( $ev['t'] ) ? (int) $ev['t'] : time(),
				'a' => isset( $ev['a'] ) ? sanitize_text_field( $ev['a'] ) : '',
				'l' => isset( $ev['l'] ) ? sanitize_text_field( $ev['l'] ) : '',
			);
			$k = $ev['t'] . '|' . $ev['a'];
			if ( '' === $ev['a'] || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$events[]   = $ev;
		}
		usort(
			$events,
			function ( $a, $b ) {
				return (int) $b['t'] - (int) $a['t'];
			}
		);
		$order->update_meta_data( '_slcf_ship_events', array_slice( $events, 0, 60 ) );
		$prev = (string) $order->get_meta( '_slcf_ship_status' );
		if ( 'other' !== $norm ) {
			$order->update_meta_data( '_slcf_ship_status', $norm );
		}
		if ( $raw ) {
			$order->update_meta_data( '_slcf_ship_raw', sanitize_text_field( $raw ) );
		}
		$order->update_meta_data( '_slcf_ship_updated', time() );
		$order->save();

		$cur    = $order->get_status();
		$source = isset( $u['source'] ) ? $u['source'] : __( 'courier update', 'sl-cart-funnel' );
		/* translators: 1: status, 2: source */
		$note = sprintf( __( 'Shipping: %1$s (%2$s).', 'sl-cart-funnel' ), $raw ? $raw : self::status_text( $norm ), $source );
		switch ( $norm ) {
			case 'shipped':
				if ( in_array( $cur, array( 'processing', 'on-hold' ), true ) ) {
					$order->update_status( 'slf-shipped', $note );
					return;
				}
				break;
			case 'ofd':
				if ( in_array( $cur, array( 'processing', 'on-hold', 'slf-shipped' ), true ) ) {
					$order->update_status( 'slf-ofd', $note );
					return;
				}
				break;
			case 'delivered':
				if ( ! in_array( $cur, array( 'completed', 'refunded', 'cancelled' ), true ) ) {
					if ( class_exists( 'SLCF_COD_Advance' ) ) {
						SLCF_COD_Advance::mark_collected( $order, __( 'COD amount collected by the courier on delivery.', 'sl-cart-funnel' ) );
					}
					$order->update_status( 'completed', $note );
					return;
				}
				break;
			case 'rto':
				if ( ! in_array( $cur, array( 'completed', 'refunded', 'cancelled', 'slf-rto' ), true ) ) {
					$order->update_status( 'slf-rto', $note );
					return;
				}
				break;
		}
		if ( $prev !== $norm && 'other' !== $norm ) {
			$order->add_order_note( $note );
		}
	}

	/* -----------------------------------------------------------------
	 * Shiprocket API
	 * -------------------------------------------------------------- */

	/**
	 * Is Shiprocket connected?
	 *
	 * @return bool
	 */
	public static function sr_ready() {
		return 'shiprocket' === self::setting( 'provider' ) && self::setting( 'sr_email' ) && self::setting( 'sr_password' );
	}

	/**
	 * API token (cached 9 days).
	 *
	 * @param bool $fresh Ignore the cache.
	 * @return string|WP_Error
	 */
	public static function sr_token( $fresh = false ) {
		$t = $fresh ? false : get_transient( 'slcf_sr_token' );
		if ( $t ) {
			return $t;
		}
		if ( ! self::sr_ready() ) {
			return new WP_Error( 'slcf_sr', __( 'Shiprocket is not connected. Add the API user email and password.', 'sl-cart-funnel' ) );
		}
		$res = wp_remote_post(
			'https://apiv2.shiprocket.in/v1/external/auth/login',
			array(
				'timeout' => 25,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'email'    => self::setting( 'sr_email' ),
						'password' => self::setting( 'sr_password' ),
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $data['token'] ) ) {
			$msg = ! empty( $data['message'] ) ? $data['message'] : __( 'Login failed.', 'sl-cart-funnel' );
			return new WP_Error( 'slcf_sr', $msg );
		}
		set_transient( 'slcf_sr_token', $data['token'], 9 * DAY_IN_SECONDS );
		return $data['token'];
	}

	/**
	 * Call Shiprocket.
	 *
	 * @param string     $method Method.
	 * @param string     $path   Path after /v1/external/.
	 * @param array|null $body   Body.
	 * @param bool       $retry  Retry once with a new token.
	 * @return array|WP_Error
	 */
	public static function sr( $method, $path, $body = null, $retry = true ) {
		$token = self::sr_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $token,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( 'https://apiv2.shiprocket.in/v1/external/' . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 401 === $code && $retry ) {
			delete_transient( 'slcf_sr_token' );
			return self::sr( $method, $path, $body, false );
		}
		if ( $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) ) {
				$msg = ! empty( $data['message'] ) ? $data['message'] : '';
				if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
					$parts = array();
					foreach ( $data['errors'] as $field => $errs ) {
						$parts[] = $field . ': ' . implode( ', ', (array) $errs );
					}
					$msg = trim( $msg . ' ' . implode( '; ', $parts ) );
				}
			}
			return new WP_Error( 'slcf_sr', $msg ? $msg : 'HTTP ' . $code );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * 10 digit Indian phone.
	 *
	 * @param string $phone Phone.
	 * @return string
	 */
	private static function phone10( $phone ) {
		$d = preg_replace( '/\D+/', '', (string) $phone );
		return strlen( $d ) > 10 ? substr( $d, -10 ) : $d;
	}

	/**
	 * State name.
	 *
	 * @param string $country Country.
	 * @param string $state   State code.
	 * @return string
	 */
	private static function state_name( $country, $state ) {
		$states = WC()->countries->get_states( $country );
		return is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( $states[ $state ], ENT_QUOTES, 'UTF-8' ) : $state;
	}

	/**
	 * Country name.
	 *
	 * @param string $code Country code.
	 * @return string
	 */
	private static function country_name( $code ) {
		$all = WC()->countries->get_countries();
		return isset( $all[ $code ] ) ? html_entity_decode( $all[ $code ], ENT_QUOTES, 'UTF-8' ) : 'India';
	}

	/**
	 * Shiprocket order payload.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function sr_payload( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$p       = $item->get_product();
			$qty     = max( 1, (int) $item->get_quantity() );
			$sku     = $p && $p->get_sku() ? $p->get_sku() : 'P' . $item->get_product_id() . ( $item->get_variation_id() ? '-' . $item->get_variation_id() : '' );
			$items[] = array(
				'name'          => wp_html_excerpt( $item->get_name(), 190 ),
				'sku'           => $sku,
				'units'         => $qty,
				'selling_price' => round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) / $qty, 2 ),
				'discount'      => 0,
				'tax'           => '',
				'hsn'           => '',
			);
		}
		$shipping = round( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), 2 );
		$is_cod   = 'cod' === $order->get_payment_method();
		$advance  = 0.0;
		if ( $is_cod && class_exists( 'SLCF_COD_Advance' ) ) {
			$a       = SLCF_COD_Advance::amounts( $order );
			$advance = $a ? (float) $a['paid'] : 0.0;
		}
		$collect = round( (float) $order->get_total() - $advance, 2 );
		if ( $is_cod && $collect <= 0 ) {
			$is_cod = false;
		}
		$b         = $order->get_address( 'billing' );
		$sh        = $order->get_address( 'shipping' );
		$same      = empty( $sh['address_1'] );
		$s         = self::settings();
		$kg        = class_exists( 'SLCF_Documents' ) ? SLCF_Documents::weight_kg( $order ) : (float) $s['weight'];
		$payload   = array(
			'order_id'              => (string) $order->get_order_number() . ( $order->get_meta( '_slcf_ship_try' ) ? '-' . (int) $order->get_meta( '_slcf_ship_try' ) : '' ),
			'order_date'            => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i' ) : current_time( 'Y-m-d H:i' ),
			'pickup_location'       => (string) $s['sr_pickup'],
			'comment'               => wp_html_excerpt( (string) $order->get_customer_note(), 200 ),
			'billing_customer_name' => $b['first_name'],
			'billing_last_name'     => $b['last_name'] ? $b['last_name'] : '.',
			'billing_address'       => $b['address_1'],
			'billing_address_2'     => $b['address_2'],
			'billing_city'          => $b['city'],
			'billing_pincode'       => $b['postcode'],
			'billing_state'         => self::state_name( $b['country'], $b['state'] ),
			'billing_country'       => self::country_name( $b['country'] ),
			'billing_email'         => $order->get_billing_email(),
			'billing_phone'         => self::phone10( $order->get_billing_phone() ),
			'shipping_is_billing'   => $same,
			'order_items'           => $items,
			'payment_method'        => $is_cod ? 'COD' : 'Prepaid',
			'shipping_charges'      => $shipping,
			'giftwrap_charges'      => 0,
			'transaction_charges'   => 0,
			'total_discount'        => $is_cod ? round( $advance, 2 ) : 0,
			'sub_total'             => round( (float) $order->get_total() - $shipping, 2 ),
			'length'                => (float) $s['length'],
			'breadth'               => (float) $s['breadth'],
			'height'                => (float) $s['height'],
			'weight'                => max( 0.05, (float) $kg ),
		);
		if ( ! $same ) {
			$payload += array(
				'shipping_customer_name' => $sh['first_name'],
				'shipping_last_name'     => $sh['last_name'] ? $sh['last_name'] : '.',
				'shipping_address'       => $sh['address_1'],
				'shipping_address_2'     => $sh['address_2'],
				'shipping_city'          => $sh['city'],
				'shipping_pincode'       => $sh['postcode'],
				'shipping_country'       => self::country_name( $sh['country'] ),
				'shipping_state'         => self::state_name( $sh['country'], $sh['state'] ),
				'shipping_email'         => $order->get_billing_email(),
				'shipping_phone'         => self::phone10( $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone() ),
			);
		}
		return apply_filters( 'slcf_shiprocket_payload', $payload, $order );
	}

	/**
	 * Send an order to Shiprocket.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function push( $order ) {
		if ( ! self::needs_shipping( $order ) ) {
			return new WP_Error( 'slcf_sr', __( 'Digital order: there is nothing to ship.', 'sl-cart-funnel' ) );
		}
		if ( $order->get_meta( '_slcf_ship_sr_shipment' ) ) {
			return new WP_Error( 'slcf_sr', __( 'This order is already in Shiprocket.', 'sl-cart-funnel' ) );
		}
		if ( ! self::setting( 'sr_pickup' ) ) {
			return new WP_Error( 'slcf_sr', __( 'Add your Shiprocket pickup location name first.', 'sl-cart-funnel' ) );
		}
		$res = self::sr( 'POST', 'orders/create/adhoc', self::sr_payload( $order ) );
		if ( is_wp_error( $res ) ) {
			/* translators: %s: error */
			$order->add_order_note( sprintf( __( 'Shiprocket: could not create the shipment: %s', 'sl-cart-funnel' ), $res->get_error_message() ) );
			return $res;
		}
		if ( empty( $res['shipment_id'] ) ) {
			$msg = ! empty( $res['message'] ) ? $res['message'] : __( 'No shipment was created.', 'sl-cart-funnel' );
			$order->add_order_note( 'Shiprocket: ' . $msg );
			return new WP_Error( 'slcf_sr', $msg );
		}
		$order->update_meta_data( '_slcf_ship_provider', 'shiprocket' );
		$order->update_meta_data( '_slcf_ship_sr_order', (string) $res['order_id'] );
		$order->update_meta_data( '_slcf_ship_sr_shipment', (string) $res['shipment_id'] );
		$order->update_meta_data( '_slcf_ship_status', 'new' );
		if ( ! empty( $res['awb_code'] ) ) {
			$order->update_meta_data( '_slcf_ship_awb', (string) $res['awb_code'] );
		}
		if ( ! empty( $res['courier_name'] ) ) {
			$order->update_meta_data( '_slcf_ship_courier', (string) $res['courier_name'] );
		}
		$order->save();
		/* translators: %s: shipment id */
		$order->add_order_note( sprintf( __( 'Shiprocket: shipment %s created.', 'sl-cart-funnel' ), $res['shipment_id'] ) );
		return true;
	}

	/**
	 * Assign a courier (AWB), request pickup and fetch the label.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function ship( $order ) {
		$sid = (string) $order->get_meta( '_slcf_ship_sr_shipment' );
		if ( ! $sid ) {
			$pushed = self::push( $order );
			if ( is_wp_error( $pushed ) ) {
				return $pushed;
			}
			$sid = (string) $order->get_meta( '_slcf_ship_sr_shipment' );
		}
		if ( ! $order->get_meta( '_slcf_ship_awb' ) ) {
			$res = self::sr( 'POST', 'courier/assign/awb', array( 'shipment_id' => (int) $sid ) );
			if ( is_wp_error( $res ) ) {
				/* translators: %s: error */
				$order->add_order_note( sprintf( __( 'Shiprocket: courier could not be assigned: %s', 'sl-cart-funnel' ), $res->get_error_message() ) );
				return $res;
			}
			$d = isset( $res['response']['data'] ) ? $res['response']['data'] : array();
			if ( empty( $d['awb_code'] ) ) {
				$msg = ! empty( $res['message'] ) ? $res['message'] : ( ! empty( $d['awb_assign_error'] ) ? $d['awb_assign_error'] : __( 'No courier available for this pincode or weight.', 'sl-cart-funnel' ) );
				$order->add_order_note( 'Shiprocket: ' . $msg );
				return new WP_Error( 'slcf_sr', $msg );
			}
			self::apply_update(
				$order,
				array(
					'status'  => 'pickup',
					'raw'     => 'AWB ASSIGNED',
					'awb'     => $d['awb_code'],
					'courier' => isset( $d['courier_name'] ) ? $d['courier_name'] : '',
					'source'  => 'Shiprocket',
				)
			);
		}
		$pick = self::sr( 'POST', 'courier/generate/pickup', array( 'shipment_id' => array( (int) $sid ) ) );
		if ( is_wp_error( $pick ) ) {
			/* translators: %s: error */
			$order->add_order_note( sprintf( __( 'Shiprocket: pickup request: %s', 'sl-cart-funnel' ), $pick->get_error_message() ) );
		} else {
			$order->add_order_note( __( 'Shiprocket: pickup requested.', 'sl-cart-funnel' ) );
		}
		$label = self::sr( 'POST', 'courier/generate/label', array( 'shipment_id' => array( (int) $sid ) ) );
		if ( ! is_wp_error( $label ) && ! empty( $label['label_url'] ) ) {
			$order->update_meta_data( '_slcf_ship_label', esc_url_raw( $label['label_url'] ) );
			$order->save();
		}
		return true;
	}

	/**
	 * Latest tracking from Shiprocket.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function track( $order ) {
		$awb = (string) $order->get_meta( '_slcf_ship_awb' );
		if ( ! $awb || 'shiprocket' !== $order->get_meta( '_slcf_ship_provider' ) ) {
			return new WP_Error( 'slcf_sr', __( 'No Shiprocket tracking ID on this order yet.', 'sl-cart-funnel' ) );
		}
		$res = self::sr( 'GET', 'courier/track/awb/' . rawurlencode( $awb ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$td = isset( $res['tracking_data'] ) ? $res['tracking_data'] : ( isset( $res[0]['tracking_data'] ) ? $res[0]['tracking_data'] : array() );
		if ( ! empty( $td['error'] ) ) {
			return new WP_Error( 'slcf_sr', $td['error'] );
		}
		$track  = isset( $td['shipment_track'][0] ) ? $td['shipment_track'][0] : array();
		$events = array();
		foreach ( isset( $td['shipment_track_activities'] ) ? (array) $td['shipment_track_activities'] : array() as $a ) {
			$events[] = array(
				't' => isset( $a['date'] ) ? (int) strtotime( $a['date'] ) : time(),
				'a' => ! empty( $a['activity'] ) ? $a['activity'] : ( isset( $a['sr-status-label'] ) ? $a['sr-status-label'] : '' ),
				'l' => isset( $a['location'] ) ? $a['location'] : '',
			);
		}
		$etd = ! empty( $td['etd'] ) ? strtotime( $td['etd'] ) : ( ! empty( $track['edd'] ) ? strtotime( $track['edd'] ) : 0 );
		self::apply_update(
			$order,
			array(
				'raw'     => isset( $track['current_status'] ) ? $track['current_status'] : '',
				'courier' => isset( $track['courier_name'] ) ? $track['courier_name'] : '',
				'etd'     => $etd,
				'events'  => $events,
				'source'  => 'Shiprocket',
			)
		);
		$order->update_meta_data( '_slcf_ship_checked', time() );
		$order->save();
		return true;
	}

	/**
	 * Cancel in Shiprocket.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	public static function cancel( $order ) {
		$id = (string) $order->get_meta( '_slcf_ship_sr_order' );
		if ( ! $id ) {
			return new WP_Error( 'slcf_sr', __( 'This order is not in Shiprocket.', 'sl-cart-funnel' ) );
		}
		$res = self::sr( 'POST', 'orders/cancel', array( 'ids' => array( (int) $id ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		foreach ( array( '_slcf_ship_sr_order', '_slcf_ship_sr_shipment', '_slcf_ship_awb', '_slcf_ship_courier', '_slcf_ship_label', '_slcf_ship_status', '_slcf_ship_etd' ) as $k ) {
			$order->delete_meta_data( $k );
		}
		$order->update_meta_data( '_slcf_ship_try', (int) $order->get_meta( '_slcf_ship_try' ) + 1 );
		$order->save();
		$order->add_order_note( __( 'Shiprocket: shipment cancelled. You can send the order again.', 'sl-cart-funnel' ) );
		return true;
	}

	/**
	 * Auto-send new orders.
	 *
	 * @param int $order_id Order id.
	 */
	public static function maybe_auto_push( $order_id ) {
		if ( ! self::active() || ! self::sr_ready() || ! self::setting( 'sr_auto' ) ) {
			return;
		}
		if ( ! self::needs_shipping( wc_get_order( $order_id ) ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'slcf_ship_push', array( 'order_id' => (int) $order_id ), 'slf' );
		} else {
			self::push_async( $order_id );
		}
	}

	/**
	 * Background push.
	 *
	 * @param int $order_id Order id.
	 */
	public static function push_async( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_slcf_ship_sr_shipment' ) || $order->get_parent_id() ) {
			return;
		}
		if ( self::setting( 'sr_auto_awb' ) ) {
			self::ship( $order );
		} else {
			self::push( $order );
		}
	}

	/**
	 * Schedule polling.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'slcf_ship_poll' ) ) {
			wp_schedule_event( time() + 900, 'hourly', 'slcf_ship_poll' );
		}
	}

	/**
	 * Hourly tracking refresh (works even when the webhook is not set up).
	 */
	public static function poll() {
		if ( ! self::active() || ! self::sr_ready() || ! self::setting( 'poll' ) ) {
			return;
		}
		$orders = wc_get_orders(
			array(
				'status'       => array( 'processing', 'slf-shipped', 'slf-ofd' ),
				'date_created' => '>' . ( time() - 45 * DAY_IN_SECONDS ),
				'limit'        => 40,
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_slcf_ship_awb',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		foreach ( $orders as $order ) {
			if ( (int) $order->get_meta( '_slcf_ship_updated' ) > time() - 50 * MINUTE_IN_SECONDS ) {
				continue;
			}
			self::track( $order );
		}
	}

	/* -----------------------------------------------------------------
	 * Webhook
	 * -------------------------------------------------------------- */

	/**
	 * REST routes.
	 */
	public static function routes() {
		// Public on purpose: the courier calls it. Every update must carry the secret token (checked in webhook()).
		// "slf/v1" stays registered so tracking URLs saved in Shiprocket before 1.7.0 keep working.
		foreach ( array( 'slcf/v1', 'slf/v1' ) as $ns ) {
			register_rest_route(
				$ns,
				'/ship-update',
				array(
					'methods'             => array( 'POST', 'GET' ),
					'callback'            => array( __CLASS__, 'webhook' ),
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * Find an order from a courier update.
	 *
	 * @param string $awb      AWB.
	 * @param string $order_no Our order number.
	 * @return WC_Order|false
	 */
	public static function find_order( $awb, $order_no ) {
		if ( $awb ) {
			$found = wc_get_orders(
				array(
					'limit'      => 1,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_slcf_ship_awb',
							'value' => $awb,
						),
					),
				)
			);
			if ( $found ) {
				return $found[0];
			}
		}
		if ( $order_no ) {
			$id    = absint( preg_replace( '/-\d+$/', '', (string) $order_no ) );
			$order = $id ? wc_get_order( $id ) : false;
			if ( $order ) {
				return $order;
			}
		}
		return false;
	}

	/**
	 * Courier status webhook (Shiprocket format; other couriers can post the same fields).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function webhook( $req ) {
		$token = (string) $req->get_header( 'x-api-key' );
		if ( '' === $token ) {
			$token = (string) $req->get_param( 'k' );
		}
		if ( 'GET' === $req->get_method() ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$secret = (string) self::setting( 'token' );
		if ( '' === $secret || '' === $token || ! hash_equals( $secret, $token ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 401 );
		}
		$d = $req->get_json_params();
		if ( ! is_array( $d ) || ( empty( $d['awb'] ) && empty( $d['order_id'] ) ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$order = self::find_order( isset( $d['awb'] ) ? (string) $d['awb'] : '', isset( $d['order_id'] ) ? (string) $d['order_id'] : '' );
		if ( ! $order ) {
			return new WP_REST_Response( array( 'ok' => true, 'found' => false ), 200 );
		}
		$events = array();
		foreach ( isset( $d['scans'] ) ? (array) $d['scans'] : array() as $sc ) {
			$events[] = array(
				't' => isset( $sc['date'] ) ? (int) strtotime( $sc['date'] ) : time(),
				'a' => ! empty( $sc['activity'] ) ? $sc['activity'] : ( isset( $sc['sr-status-label'] ) ? $sc['sr-status-label'] : '' ),
				'l' => isset( $sc['location'] ) ? $sc['location'] : '',
			);
		}
		self::apply_update(
			$order,
			array(
				'raw'     => isset( $d['current_status'] ) ? $d['current_status'] : ( isset( $d['shipment_status'] ) ? $d['shipment_status'] : '' ),
				'awb'     => isset( $d['awb'] ) ? $d['awb'] : '',
				'courier' => isset( $d['courier_name'] ) ? $d['courier_name'] : '',
				'etd'     => ! empty( $d['etd'] ) ? strtotime( $d['etd'] ) : 0,
				'events'  => $events,
				'source'  => __( 'live update', 'sl-cart-funnel' ),
			)
		);
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/* -----------------------------------------------------------------
	 * Tracking page
	 * -------------------------------------------------------------- */

	/**
	 * Create the tracking page once.
	 */
	public static function maybe_create_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) || wp_doing_ajax() ) {
			return;
		}
		$id = absint( self::setting( 'track_page' ) );
		if ( $id && 'publish' === get_post_status( $id ) ) {
			return;
		}
		if ( get_transient( 'slcf_track_page_check' ) ) {
			return;
		}
		set_transient( 'slcf_track_page_check', 1, HOUR_IN_SECONDS );
		$existing = get_page_by_path( 'track-order' );
		if ( $existing && false !== strpos( (string) $existing->post_content, 'slcf_track_order' ) ) {
			$id = $existing->ID;
		} else {
			$id = wp_insert_post(
				array(
					'post_title'   => __( 'Track Your Order', 'sl-cart-funnel' ),
					'post_name'    => 'track-order',
					'post_content' => '<!-- wp:shortcode -->[slcf_track_order]<!-- /wp:shortcode -->',
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);
		}
		if ( $id && ! is_wp_error( $id ) ) {
			$s               = self::settings();
			$s['track_page'] = (int) $id;
			self::save( $s );
		}
	}

	/**
	 * Tracking link for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function track_url( $order ) {
		$page = absint( self::setting( 'track_page' ) );
		$base = $page ? get_permalink( $page ) : '';
		if ( ! $base ) {
			return '';
		}
		return add_query_arg(
			array(
				'order' => $order->get_order_number(),
				'key'   => $order->get_order_key(),
			),
			$base
		);
	}

	/**
	 * Track action in My Account > Orders.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function account_actions( $actions, $order ) {
		if ( self::active() && self::needs_shipping( $order ) && $order->has_status( array( 'processing', 'slf-shipped', 'slf-ofd', 'completed', 'slf-rto' ) ) && self::track_url( $order ) ) {
			$actions['slf-track'] = array(
				'url'  => self::track_url( $order ),
				'name' => __( 'Track', 'sl-cart-funnel' ),
			);
		}
		return $actions;
	}

	/**
	 * Track link under order details.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_track_link( $order ) {
		$url = self::track_url( $order );
		if ( $url && self::active() && self::needs_shipping( $order ) && $order->has_status( array( 'processing', 'slf-shipped', 'slf-ofd', 'completed' ) ) ) {
			echo '<p class="slf-track-link"><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Track your order', 'sl-cart-funnel' ) . '</a></p>';
		}
	}

	/**
	 * [slcf_track_order]
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return '';
		}
		$color = class_exists( 'SLCF_Documents' ) ? sanitize_hex_color( SLCF_Documents::setting( 'color' ) ) : '';
		$color = $color ? $color : '#111827';
		$order = false;
		$error = '';
		// phpcs:disable WordPress.Security.NonceVerification -- read-only lookup checked against the order key or the billing email/phone.
		$num = isset( $_REQUEST['order'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['order'] ) ) : '';
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$who = isset( $_POST['slcf_who'] ) ? sanitize_text_field( wp_unslash( $_POST['slcf_who'] ) ) : '';
		// phpcs:enable
		if ( $num ) {
			$num   = ltrim( $num, '#' );
			$found = wc_get_order( absint( $num ) );
			if ( $found && (string) $found->get_order_number() === $num ) {
				if ( $key && hash_equals( $found->get_order_key(), $key ) ) {
					$order = $found;
				} elseif ( $who ) {
					$email = strtolower( trim( $found->get_billing_email() ) );
					$ok    = ( is_email( $who ) && strtolower( $who ) === $email ) || ( strlen( self::phone10( $who ) ) >= 10 && self::phone10( $who ) === self::phone10( $found->get_billing_phone() ) );
					$order = $ok ? $found : false;
				} elseif ( is_user_logged_in() && (int) $found->get_customer_id() === get_current_user_id() ) {
					$order = $found;
				}
			}
			if ( ! $order && ( $who || $key ) ) {
				$error = __( 'We could not find an order with those details. Please check the order number and the email or phone used at checkout.', 'sl-cart-funnel' );
			}
		}
		if ( $order && self::sr_ready() && 'shiprocket' === $order->get_meta( '_slcf_ship_provider' ) && $order->get_meta( '_slcf_ship_awb' )
			&& ! $order->has_status( array( 'completed', 'cancelled', 'refunded' ) ) && (int) $order->get_meta( '_slcf_ship_checked' ) < time() - 30 * MINUTE_IN_SECONDS ) {
			self::track( $order );
			$order = wc_get_order( $order->get_id() );
		}
		ob_start();
		SLCF_Helper::inline_css( '.slf-track{max-width:760px;margin:0 auto;font-size:15px}.slf-track .st-card{border:1px solid #e5e7eb;border-radius:14px;padding:22px;margin:0 0 18px;background:#fff}.slf-track form p{margin:0 0 12px}.slf-track label{display:block;font-weight:600;margin:0 0 6px}.slf-track input[type=text]{width:100%;padding:12px 14px;border:1px solid #d1d5db;border-radius:10px}.slf-track button{background:' . esc_attr( $color ) . ';color:#fff;border:0;border-radius:10px;padding:13px 22px;font-weight:600;cursor:pointer}'
			. '.slf-track .st-steps{display:flex;justify-content:space-between;position:relative;margin:30px 0 12px}'
			. '.slf-track .st-steps:before{content:"";position:absolute;top:15px;left:10%;right:10%;height:4px;border-radius:4px;background:#e5e7eb}'
			. '.slf-track .st-fill{position:absolute;top:15px;left:10%;height:4px;border-radius:4px;background:' . esc_attr( $color ) . ';width:0;max-width:80%;transition:width 1.1s cubic-bezier(.4,0,.2,1);z-index:1}'
			. '.slf-track .st-truck{position:absolute;top:-26px;left:10%;transform:translateX(-50%) scaleX(-1);font-size:20px;transition:left 1.1s cubic-bezier(.4,0,.2,1);z-index:3;filter:drop-shadow(0 1px 1px rgba(0,0,0,.2))}'
			. '.slf-track .st-step{position:relative;z-index:2;text-align:center;width:25%;font-size:13px;color:#9ca3af;transition:color .4s}'
			. '.slf-track .st-dot{width:32px;height:32px;border-radius:50%;background:#e5e7eb;margin:0 auto 8px;line-height:32px;color:#fff;font-weight:700;transition:background .5s,transform .3s;position:relative}'
			. '.slf-track .st-step.on{color:#111827;font-weight:600}.slf-track .st-step.on .st-dot{background:' . esc_attr( $color ) . '}'
			. '.slf-track .st-step.cur .st-dot{animation:slfpulse 1.6s infinite}.slf-track .st-step.cur{color:' . esc_attr( $color ) . '}'
			. '@keyframes slfpulse{0%{box-shadow:0 0 0 0 ' . esc_attr( self::rgba( $color, 0.45 ) ) . '}70%{box-shadow:0 0 0 12px ' . esc_attr( self::rgba( $color, 0 ) ) . '}100%{box-shadow:0 0 0 0 ' . esc_attr( self::rgba( $color, 0 ) ) . '}}'
			. '@keyframes slfdrop{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}.slf-track ol.st-events li{animation:slfdrop .5s both}'
			. '.slf-track .st-head{display:flex;flex-wrap:wrap;gap:8px 24px;justify-content:space-between}.slf-track .st-badge{display:inline-block;padding:6px 12px;border-radius:999px;background:#f3f4f6;font-weight:600}.slf-track .st-meta{display:flex;flex-wrap:wrap;gap:10px 28px;margin-top:14px;color:#374151}.slf-track .st-meta span{color:#6b7280}'
			. '.slf-track ol.st-events{list-style:none;margin:0;padding:0 0 0 18px;border-left:2px solid #e5e7eb}.slf-track ol.st-events li{position:relative;margin:0 0 16px;padding-left:10px}.slf-track ol.st-events li:before{content:"";position:absolute;left:-25px;top:5px;width:10px;height:10px;border-radius:50%;background:' . esc_attr( $color ) . '}.slf-track .st-time{font-size:12.5px;color:#6b7280}.slf-track .st-err{color:#b91c1c;margin:0 0 12px}'
			. 'body.slf-has-tracker .wd-sidebar,body.slf-has-tracker .sidebar-container,body.slf-has-tracker #secondary,body.slf-has-tracker aside.widget-area,body.slf-has-tracker .wd-col-sidebar{display:none!important}'
			. 'body.slf-has-tracker .wd-content-area,body.slf-has-tracker .content-area,body.slf-has-tracker #primary,body.slf-has-tracker .wd-col-content{width:100%!important;max-width:100%!important;flex:0 0 100%!important}'
			. 'body.slf-has-tracker .wd-page-title,body.slf-has-tracker .page-title,body.slf-has-tracker .wd-breadcrumbs,body.slf-has-tracker .woodmart-breadcrumbs,body.slf-has-tracker .title-wrapper{display:none!important}'
			. '.slf-track{padding-top:10px}'
			. '@media(max-width:560px){.slf-track .st-step{font-size:11.5px}.slf-track .st-card{padding:16px}}' );
		wp_print_inline_script_tag( 'document.body.classList.add("slf-has-tracker");' );
		echo '<div class="slf-track">';
		if ( ! $order ) {
			echo '<div class="st-card"><h3 style="margin-top:0">' . esc_html__( 'Track your order', 'sl-cart-funnel' ) . '</h3>';
			if ( $error ) {
				echo '<p class="st-err">' . esc_html( $error ) . '</p>';
			}
			echo '<form method="post" action="' . esc_url( remove_query_arg( array( 'order', 'key' ) ) ) . '"><p><label for="slf-t-order">' . esc_html__( 'Order number', 'sl-cart-funnel' ) . '</label><input type="text" id="slf-t-order" name="order" value="' . esc_attr( $num ) . '" placeholder="e.g. 1052" required></p>';
			echo '<p><label for="slf-t-who">' . esc_html__( 'Email or phone used at checkout', 'sl-cart-funnel' ) . '</label><input type="text" id="slf-t-who" name="slcf_who" value="" required></p><p><button type="submit">' . esc_html__( 'Track order', 'sl-cart-funnel' ) . '</button></p></form></div></div>';
			return ob_get_clean();
		}
		if ( ! self::needs_shipping( $order ) ) {
			$dl = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'downloads' ) : '';
			echo '<div class="st-card"><div style="color:#6b7280;font-size:13px">' . esc_html__( 'Order', 'sl-cart-funnel' ) . '</div><div style="font-size:20px;font-weight:700;margin-bottom:10px">#' . esc_html( $order->get_order_number() ) . '</div>';
			echo '<p style="margin:0 0 10px">' . esc_html__( 'This is a digital order, so there is nothing to ship or track. Your access details and files are sent to your email right after payment.', 'sl-cart-funnel' ) . '</p>';
			if ( $dl ) {
				echo '<p style="margin:0"><a href="' . esc_url( $dl ) . '">' . esc_html__( 'Open My Account > Downloads', 'sl-cart-funnel' ) . '</a></p>';
			}
			echo '</div></div>';
			return ob_get_clean();
		}
		$norm = (string) $order->get_meta( '_slcf_ship_status' );
		$st   = $order->get_status();
		if ( 'completed' === $st ) {
			$norm = 'delivered';
		} elseif ( 'slf-ofd' === $st && ! in_array( $norm, array( 'ofd', 'ndr' ), true ) ) {
			$norm = 'ofd';
		} elseif ( 'slf-shipped' === $st && ! in_array( $norm, array( 'shipped', 'ndr', 'exception' ), true ) ) {
			$norm = 'shipped';
		} elseif ( ! $norm ) {
			$norm = 'new';
		}
		$level = array(
			'new'       => 1,
			'pickup'    => 1,
			'shipped'   => 2,
			'exception' => 2,
			'ndr'       => 3,
			'ofd'       => 3,
			'delivered' => 4,
		);
		$lv    = isset( $level[ $norm ] ) ? $level[ $norm ] : 1;
		$text  = in_array( $st, array( 'cancelled', 'refunded', 'failed', 'pending' ), true ) ? wc_get_order_status_name( $st ) : self::status_text( $norm );
		echo '<div class="st-card"><div class="st-head"><div><div style="color:#6b7280;font-size:13px">' . esc_html__( 'Order', 'sl-cart-funnel' ) . '</div><div style="font-size:20px;font-weight:700">#' . esc_html( $order->get_order_number() ) . '</div></div>';
		echo '<div><span class="st-badge">' . esc_html( $text ) . '</span></div></div>';
		$steps    = array( __( 'Confirmed', 'sl-cart-funnel' ), __( 'Shipped', 'sl-cart-funnel' ), __( 'Out for delivery', 'sl-cart-funnel' ), __( 'Delivered', 'sl-cart-funnel' ) );
		$stopped  = in_array( $st, array( 'cancelled', 'refunded', 'failed', 'pending' ), true );
		$done     = ( 4 === $lv );
		// Progress fill runs from the first dot to the current dot (0 of 3 .. 3 of 3 gaps).
		$pct      = $stopped ? 0 : ( ( max( 1, $lv ) - 1 ) / 3 ) * 80;
		$truck    = $done ? '&#127969;' : '&#128666;'; // house when delivered, truck otherwise.
		echo '<div class="st-steps">';
		echo '<span class="st-fill" data-w="' . esc_attr( $pct ) . '" style="width:0"></span>';
		if ( ! $stopped ) {
			echo '<span class="st-truck" data-l="' . esc_attr( 10 + $pct ) . '" style="left:10%">' . $truck . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		foreach ( $steps as $i => $label ) {
			$on  = ( $i + 1 ) <= $lv && ! $stopped;
			$cur = ! $stopped && ! $done && ( $i + 1 ) === $lv;
			echo '<div class="st-step' . ( $on ? ' on' : '' ) . ( $cur ? ' cur' : '' ) . '"><div class="st-dot">' . ( $on ? '&#10003;' : (int) ( $i + 1 ) ) . '</div>' . esc_html( $label ) . '</div>';
		}
		echo '</div>';
		wp_print_inline_script_tag( '(function(){function go(){document.querySelectorAll(".slf-track .st-fill").forEach(function(e){var w=e.getAttribute("data-w");if(w!==null){e.style.width=w+"%";}});document.querySelectorAll(".slf-track .st-truck").forEach(function(e){var l=e.getAttribute("data-l");if(l!==null){e.style.left=l+"%";}});}if(window.requestAnimationFrame){requestAnimationFrame(function(){requestAnimationFrame(go);});}else{setTimeout(go,120);}})();' );
		echo '<div class="st-meta">';
		echo '<div><span>' . esc_html__( 'Placed on', 'sl-cart-funnel' ) . ':</span> ' . esc_html( $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '' ) . '</div>';
		$etd = (int) $order->get_meta( '_slcf_ship_etd' );
		if ( $etd && 'delivered' !== $norm ) {
			echo '<div><span>' . esc_html__( 'Expected delivery', 'sl-cart-funnel' ) . ':</span> <strong>' . esc_html( date_i18n( get_option( 'date_format' ), $etd ) ) . '</strong></div>';
		}
		$courier = (string) $order->get_meta( '_slcf_ship_courier' );
		if ( $courier && self::setting( 'show_courier' ) ) {
			echo '<div><span>' . esc_html__( 'Delivery partner', 'sl-cart-funnel' ) . ':</span> ' . esc_html( $courier ) . '</div>';
		}
		$awb = (string) $order->get_meta( '_slcf_ship_awb' );
		if ( $awb ) {
			echo '<div><span>' . esc_html__( 'Tracking ID', 'sl-cart-funnel' ) . ':</span> ' . esc_html( $awb ) . '</div>';
		}
		if ( 'cod' === $order->get_payment_method() && class_exists( 'SLCF_COD_Advance' ) && ! in_array( $norm, array( 'delivered' ), true ) ) {
			$a = SLCF_COD_Advance::amounts( $order );
			if ( $a && $a['balance'] > 0 && ! $a['collected'] ) {
				echo '<div><span>' . esc_html__( 'Pay on delivery', 'sl-cart-funnel' ) . ':</span> <strong>' . wp_kses_post( wc_price( $a['balance'], array( 'currency' => $order->get_currency() ) ) ) . '</strong></div>';
			}
		}
		echo '</div></div>';
		$events = $order->get_meta( '_slcf_ship_events' );
		$events = is_array( $events ) ? array_values( array_filter( $events, 'is_array' ) ) : array();
		echo '<div class="st-card"><h4 style="margin-top:0">' . esc_html__( 'Shipment updates', 'sl-cart-funnel' ) . '</h4>';
		if ( $events ) {
			echo '<ol class="st-events">';
			foreach ( $events as $ev ) {
				echo '<li><div style="font-weight:600">' . esc_html( ucfirst( strtolower( (string) $ev['a'] ) ) ) . '</div><div class="st-time">' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ev['t'] ) ) . ( ! empty( $ev['l'] ) ? ' · ' . esc_html( $ev['l'] ) : '' ) . '</div></li>';
			}
			echo '</ol>';
		} else {
			echo '<p style="margin:0;color:#4b5563">' . esc_html__( 'Your order is confirmed and being packed. You will get an email with the tracking details as soon as it ships.', 'sl-cart-funnel' ) . '</p>';
		}
		echo '</div><div class="st-card"><h4 style="margin-top:0">' . esc_html__( 'Items', 'sl-cart-funnel' ) . '</h4>';
		foreach ( $order->get_items() as $item ) {
			echo '<div style="display:flex;justify-content:space-between;gap:12px;padding:6px 0;border-bottom:1px solid #f3f4f6"><span>' . esc_html( $item->get_name() ) . ' &times; ' . (int) $item->get_quantity() . '</span><span>' . wp_kses_post( wc_price( (float) $item->get_total() + (float) $item->get_total_tax(), array( 'currency' => $order->get_currency() ) ) ) . '</span></div>';
		}
		echo '<div style="display:flex;justify-content:space-between;padding:10px 0 0;font-weight:700"><span>' . esc_html__( 'Total', 'sl-cart-funnel' ) . '</span><span>' . wp_kses_post( $order->get_formatted_order_total() ) . '</span></div></div></div>';
		return ob_get_clean();
	}
}
