<?php
/**
 * Outgoing webhooks (Zapier, Pabbly, Make, CRMs...).
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhooks.
 */
class SLCF_Webhooks {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_placed' ), 30, 3 );
	}

	/**
	 * Send JSON payload to a configured URL (non-blocking).
	 *
	 * @param string $setting_key Settings key holding the URL.
	 * @param string $event       Event name.
	 * @param array  $payload     Data.
	 */
	public static function send( $setting_key, $event, $payload ) {
		if ( ! SLCF_Helper::module( 'webhooks' ) ) {
			return;
		}
		$url = SLCF_Helper::setting( $setting_key );
		$url = apply_filters( 'slcf_webhook_url', $url, $event, $payload );
		if ( empty( $url ) || ! wp_http_validate_url( $url ) ) {
			return;
		}
		$payload = apply_filters(
			'slcf_webhook_payload',
			array_merge(
				array(
					'event'     => $event,
					'site'      => home_url(),
					'timestamp' => gmdate( 'c' ),
				),
				$payload
			),
			$event
		);
		wp_remote_post(
			$url,
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( $payload ),
			)
		);
	}

	/**
	 * Funnel order webhook.
	 *
	 * @param int      $order_id Order ID.
	 * @param array    $posted   Posted data.
	 * @param WC_Order $order    Order.
	 */
	public static function order_placed( $order_id, $posted, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order || ! $order->get_meta( '_slcf_checkout_id' ) ) {
			return;
		}
		self::send( 'webhook_order', 'funnel_order_placed', self::order_payload( $order ) );
	}

	/**
	 * Order payload.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_payload( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'product_id' => $item->get_product_id(),
				'name'       => $item->get_name(),
				'quantity'   => $item->get_quantity(),
				'total'      => (float) $item->get_total(),
			);
		}
		return array(
			'order_id'   => $order->get_id(),
			'funnel_id'  => (int) $order->get_meta( '_slcf_funnel_id' ),
			'funnel'     => get_the_title( (int) $order->get_meta( '_slcf_funnel_id' ) ),
			'status'     => $order->get_status(),
			'total'      => (float) $order->get_total(),
			'currency'   => $order->get_currency(),
			'first_name' => $order->get_billing_first_name(),
			'last_name'  => $order->get_billing_last_name(),
			'email'      => $order->get_billing_email(),
			'phone'      => $order->get_billing_phone(),
			'items'      => $items,
		);
	}
}
