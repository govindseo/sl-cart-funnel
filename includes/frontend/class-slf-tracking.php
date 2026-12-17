<?php
/**
 * Marketing pixels: Facebook (Meta), Google Analytics 4, Google Tag Manager, TikTok.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tracking.
 */
class SLCF_Tracking {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'context' ), 2 );
		add_action( 'wp_body_open', array( __CLASS__, 'gtm_noscript' ) );
	}

	/**
	 * Should pixels print on this page?
	 *
	 * @return bool
	 */
	private static function active() {
		if ( is_admin() || ! SLCF_Helper::module( 'tracking' ) || ! SLCF_Helper::tracking_consent() ) {
			return false;
		}
		if ( class_exists( 'SLCF_Site_Tracking' ) && SLCF_Site_Tracking::active() ) {
			return false; // Whole-site tracking prints the tags and sends funnel events too.
		}
		return is_singular( 'slcf_step' ) || ( SLCF_Helper::setting( 'tracking_sitewide' ) && ! is_singular( 'slcf_step' ) );
	}

	/**
	 * Print pixels and events.
	 */
	public static function head() {
		if ( class_exists( 'SLCF_Site_Tracking' ) && SLCF_Site_Tracking::active() ) {
			return; // Whole-site tracking sends funnel events too.
		}
		if ( ! self::active() ) {
			return;
		}
		$fb  = preg_replace( '/[^0-9]/', '', (string) SLCF_Helper::setting( 'fb_pixel' ) );
		$ga  = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) SLCF_Helper::setting( 'ga4_id' ) );
		$tt  = preg_replace( '/[^A-Za-z0-9]/', '', (string) SLCF_Helper::setting( 'tiktok_pixel' ) );
		$gtm = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) SLCF_Helper::setting( 'gtm_id' ) );
		if ( ! $fb && ! $ga && ! $tt && ! $gtm ) {
			return;
		}
		$events = self::events();
		$script = '';

		if ( $gtm ) {
			$script .= "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode( $gtm ) . ");\n";
		}
		if ( $fb ) {
			$script .= "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');\nfbq('init'," . wp_json_encode( $fb ) . ");fbq('track','PageView');\n";
		}
		if ( $tt ) {
			$script .= "!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};ttq.load=function(e,n){var i='https://analytics.tiktok.com/i18n/pixel/events.js';ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;ttq._o=ttq._o||{};ttq._o[e]=n||{};var o=d.createElement('script');o.type='text/javascript';o.async=!0;o.src=i+'?sdkid='+e+'&lib='+t;var a=d.getElementsByTagName('script')[0];a.parentNode.insertBefore(o,a)};ttq.load(" . wp_json_encode( $tt ) . ");ttq.page();}(window,document,'ttq');\n";
		}
		if ( $ga ) {
			$script .= "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config'," . wp_json_encode( $ga ) . ");\n";
		}

		foreach ( $events as $ev ) {
			$data = wp_json_encode( $ev['data'] );
			// Same event id as the server (Conversions API), so each sale or lead counts once.
			$eid = isset( $ev['eid'] ) ? (string) $ev['eid'] : '';
			if ( $fb ) {
				$script .= 'fbq("track",' . wp_json_encode( $ev['fb'] ) . ',' . $data . ( $eid ? ',' . wp_json_encode( array( 'eventID' => $eid ) ) : '' ) . ");\n";
			}
			if ( $tt && $ev['tt'] ) {
				$script .= 'ttq.track(' . wp_json_encode( $ev['tt'] ) . ',' . $data . ( $eid ? ',' . wp_json_encode( array( 'event_id' => $eid ) ) : '' ) . ");\n";
			}
			if ( $ga ) {
				$script .= 'gtag("event",' . wp_json_encode( $ev['ga'] ) . ',' . wp_json_encode( $ev['ga_data'] ) . ");\n";
			}
			if ( $gtm ) {
				// GTM event names keep the original "slf_" names so existing GTM triggers keep firing.
				$script .= 'dataLayer.push({event:' . wp_json_encode( 'slf_' . $ev['ga'] ) . ',ecommerce:' . wp_json_encode( $ev['ga_data'] ) . ( $eid ? ',event_id:' . wp_json_encode( $eid ) : '' ) . "});\n";
			}
		}

		if ( $ga ) {
			wp_print_script_tag(
				array(
					'src'   => esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . $ga ),
					'async' => true,
				)
			);
		}
		wp_print_inline_script_tag( $script, array( 'id' => 'slf-tracking' ) );
	}

	/**
	 * Funnel details for Google Tag Manager on funnel steps (works with any GTM setup,
	 * also when the container is added by another plugin or the theme):
	 * dataLayer {slcf: {funnel_id, funnel_name, step_type, order_source}}.
	 */
	public static function context() {
		if ( is_admin() || ! SLCF_Helper::module( 'tracking' ) || ! is_singular( 'slcf_step' ) ) {
			return;
		}
		$step   = get_queried_object_id();
		$funnel = SLCF_Helper::context_funnel( $step );
		$ctx    = array(
			'funnel_id'    => (string) $funnel,
			'funnel_name'  => html_entity_decode( wp_strip_all_tags( get_the_title( $funnel ) ), ENT_QUOTES, 'UTF-8' ),
			'step_type'    => (string) SLCF_Helper::step_type( $step ),
			'order_source' => $funnel && SLCF_Helper::default_checkout_funnel() === $funnel ? 'store_checkout' : 'funnel',
		);
		wp_print_inline_script_tag( 'window.dataLayer=window.dataLayer||[];window.dataLayer.push(' . wp_json_encode( array( 'slcf' => $ctx ) ) . ');', array( 'id' => 'slf-context', 'data-no-optimize' => '1' ) );
	}

	/**
	 * GTM noscript.
	 */
	public static function gtm_noscript() {
		if ( ! self::active() ) {
			return;
		}
		$gtm = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) SLCF_Helper::setting( 'gtm_id' ) );
		if ( $gtm ) {
			echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . $gtm ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
		}
	}

	/**
	 * Events for the current page.
	 *
	 * @return array
	 */
	private static function events() {
		$events = array();
		if ( ! is_singular( 'slcf_step' ) ) {
			if ( function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url() && WC()->cart ) {
				$events[] = self::cart_event();
			}
			return $events;
		}
		$step_id = get_queried_object_id();
		$type    = SLCF_Helper::step_type( $step_id );
		if ( 'checkout' === $type && WC()->cart ) {
			$events[] = self::cart_event();
		}
		if ( in_array( $type, array( 'upsell', 'downsell', 'thankyou' ), true ) ) {
			$order = SLCF_Helper::request_order();
			if ( $order ) {
				// Main order: once. Offers merged into it later are sent as their own Purchase below.
				if ( ! $order->get_meta( '_slcf_pixel_purchase' ) ) {
					$order->update_meta_data( '_slcf_pixel_purchase', 1 );
					$order->save();
					$events[] = self::purchase_event( $order, self::main_lines( $order ), SLCF_Server_Tracking::order_event_id( $order ), (string) $order->get_order_number() );
				}
				// Offer orders created by one-click upsells and downsells ("separate order" mode).
				foreach ( array_map( 'absint', (array) $order->get_meta( '_slcf_child_orders' ) ) as $child_id ) {
					$child = $child_id ? wc_get_order( $child_id ) : false;
					if ( $child && $child->has_status( array( 'processing', 'completed', 'on-hold' ) ) && ! $child->get_meta( '_slcf_offer_pending' ) && ! $child->get_meta( '_slcf_pixel_purchase' ) ) {
						$child->update_meta_data( '_slcf_pixel_purchase', 1 );
						$child->save();
						$events[] = self::purchase_event( $child, $child->get_items(), SLCF_Server_Tracking::order_event_id( $child ), (string) $child->get_order_number() );
					}
				}
				// Offers added to the main order ("add to main order" mode).
				foreach ( $order->get_items() as $item_id => $line ) {
					if ( self::is_merged_offer( $order, $line ) && ! $line->get_meta( '_slcf_pixel_purchase' ) ) {
						$line->update_meta_data( '_slcf_pixel_purchase', 1 );
						$line->save_meta_data();
						$eid      = SLCF_Server_Tracking::offer_event_id( $order, $item_id );
						$events[] = self::purchase_event( $order, array( $item_id => $line ), $eid, substr( $eid, 6 ) );
					}
				}
			}
		}
		if ( 'optin' === $type && SLCF_Helper::session_get( 'slcf_optin_lead' ) ) {
			SLCF_Helper::session_set( 'slcf_optin_lead', null );
			$eid = (string) SLCF_Helper::session_get( 'slcf_optin_eid', '' );
			SLCF_Helper::session_set( 'slcf_optin_eid', null );
			$events[] = array(
				'eid'     => $eid,
				'fb'      => 'Lead',
				'tt'      => 'SubmitForm',
				'ga'      => 'generate_lead',
				'data'    => array(),
				'ga_data' => array(),
			);
		}
		return $events;
	}

	/**
	 * Is this line an offer added to an existing order ("add to main order" mode)?
	 * Lines of separate offer orders carry the same marker but are the whole order.
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $line  Line.
	 * @return bool
	 */
	public static function is_merged_offer( $order, $line ) {
		return $line->get_meta( '_slcf_offer_step' ) && ! $order->get_meta( '_slcf_parent_order' ) && 'slcf_offer' !== $order->get_created_via();
	}

	/**
	 * Order lines without offers that were added to the order later.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function main_lines( $order ) {
		$lines = array();
		foreach ( $order->get_items() as $item_id => $line ) {
			if ( ! self::is_merged_offer( $order, $line ) ) {
				$lines[ $item_id ] = $line;
			}
		}
		return $lines;
	}

	/**
	 * Value of some order lines. The main order keeps shipping, fees and discounts;
	 * an offer added later is valued at its own line total incl. tax.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $lines Lines.
	 * @return float
	 */
	public static function lines_value( $order, $lines ) {
		$offers = 0.0;
		$picked = 0.0;
		$main   = false;
		foreach ( $order->get_items() as $item_id => $line ) {
			$is_offer = self::is_merged_offer( $order, $line );
			$amount   = (float) $line->get_total() + (float) $line->get_total_tax();
			if ( $is_offer ) {
				$offers += $amount;
			}
			if ( isset( $lines[ $item_id ] ) ) {
				$picked += $amount;
				$main    = $main || ! $is_offer;
			}
		}
		if ( $main ) {
			return round( max( 0, (float) $order->get_total() - $offers ), 2 );
		}
		return round( $picked, 2 );
	}

	/**
	 * Purchase event for some lines of an order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $lines Lines.
	 * @param string   $eid   Event id.
	 * @param string   $tx    Transaction id.
	 * @return array
	 */
	private static function purchase_event( $order, $lines, $eid, $tx ) {
		$ids     = array();
		$ga_item = array();
		foreach ( $lines as $item ) {
			$ids[]     = (string) $item->get_product_id();
			$ga_item[] = array(
				'item_id'   => (string) $item->get_product_id(),
				'item_name' => $item->get_name(),
				'quantity'  => $item->get_quantity(),
				'price'     => (float) $order->get_item_total( $item ),
			);
		}
		$value = self::lines_value( $order, $lines );
		$offer = null;
		foreach ( $lines as $l ) {
			if ( self::is_merged_offer( $order, $l ) ) {
				$offer = $l;
			}
		}
		$ctx = SLCF_Server_Tracking::order_context( $order, $offer );
		return array(
			'eid'     => $eid,
			'fb'      => 'Purchase',
			'tt'      => 'CompletePayment',
			'ga'      => 'purchase',
			'data'    => array(
				'value'        => $value,
				'currency'     => $order->get_currency(),
				'content_ids'  => $ids,
				'content_type' => 'product',
			) + $ctx,
			'ga_data' => array(
				'transaction_id' => $tx,
				'value'          => $value,
				'currency'       => $order->get_currency(),
				'items'          => $ga_item,
			) + $ctx,
		);
	}

	/**
	 * InitiateCheckout event.
	 *
	 * @return array
	 */
	private static function cart_event() {
		$ids   = array();
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$ids[]   = (string) $item['product_id'];
			$items[] = array(
				'item_id'   => (string) $item['product_id'],
				'item_name' => $item['data']->get_name(),
				'quantity'  => (int) $item['quantity'],
				'price'     => (float) $item['data']->get_price(),
			);
		}
		$total = (float) WC()->cart->get_total( 'edit' );
		return array(
			'fb'      => 'InitiateCheckout',
			'tt'      => 'InitiateCheckout',
			'ga'      => 'begin_checkout',
			'data'    => array(
				'value'        => $total,
				'currency'     => get_woocommerce_currency(),
				'content_ids'  => $ids,
				'content_type' => 'product',
				'num_items'    => count( $ids ),
			),
			'ga_data' => array(
				'value'    => $total,
				'currency' => get_woocommerce_currency(),
				'items'    => $items,
			),
		);
	}
}
