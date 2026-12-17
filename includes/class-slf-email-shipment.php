<?php
/**
 * Shipment emails: "Order shipped" and "Out for delivery".
 * Delivered orders use WooCommerce's "Completed order" email.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SLCF_Email_Shipment' ) ) :

	/**
	 * Base shipment email.
	 */
	abstract class SLCF_Email_Shipment extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->customer_email = true;
			$this->placeholders   = array(
				'{order_date}'   => '',
				'{order_number}' => '',
			);
			parent::__construct();
		}

		/**
		 * Intro paragraph.
		 *
		 * @param WC_Order $order Order.
		 * @return string
		 */
		abstract protected function intro( $order );

		/**
		 * Send.
		 *
		 * @param int           $order_id Order id.
		 * @param WC_Order|bool $order    Order.
		 */
		public function trigger( $order_id, $order = false ) {
			$this->setup_locale();
			if ( $order_id && ! is_a( $order, 'WC_Order' ) ) {
				$order = wc_get_order( $order_id );
			}
			if ( is_a( $order, 'WC_Order' ) ) {
				$this->object                         = $order;
				$this->recipient                      = $order->get_billing_email();
				$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
				$this->placeholders['{order_number}'] = $order->get_order_number();
			}
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
				if ( $sent && $this->object ) {
					/* translators: 1: email title, 2: recipient */
					$this->object->add_order_note( sprintf( __( '"%1$s" email sent to %2$s.', 'sl-cart-funnel' ), $this->get_title(), $this->get_recipient() ) );
				}
			}
			$this->restore_locale();
		}

		/**
		 * HTML.
		 *
		 * @return string
		 */
		public function get_content_html() {
			$order = $this->object;
			ob_start();
			do_action( 'woocommerce_email_header', $this->get_heading(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			/* translators: %s: first name */
			echo '<p>' . esc_html( sprintf( __( 'Hi %s,', 'sl-cart-funnel' ), $order->get_billing_first_name() ) ) . '</p>';
			echo wp_kses_post( wpautop( $this->intro( $order ) ) );
			echo SLCF_Shipping::email_box( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			do_action( 'woocommerce_email_order_details', $order, false, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			do_action( 'woocommerce_email_order_meta', $order, false, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			do_action( 'woocommerce_email_customer_details', $order, false, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			$extra = $this->get_additional_content();
			if ( $extra ) {
				echo wp_kses_post( wpautop( wptexturize( $extra ) ) );
			}
			do_action( 'woocommerce_email_footer', $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			return ob_get_clean();
		}

		/**
		 * Plain text.
		 *
		 * @return string
		 */
		public function get_content_plain() {
			$order = $this->object;
			ob_start();
			echo esc_html( wp_strip_all_tags( $this->get_heading() ) ) . "\n\n";
			/* translators: %s: first name */
			echo esc_html( sprintf( __( 'Hi %s,', 'sl-cart-funnel' ), $order->get_billing_first_name() ) ) . "\n\n";
			echo esc_html( wp_strip_all_tags( $this->intro( $order ) ) ) . "\n\n";
			echo esc_html( SLCF_Shipping::email_box( $order, true ) );
			do_action( 'woocommerce_email_order_details', $order, false, true, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			do_action( 'woocommerce_email_customer_details', $order, false, true, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hook.
			$extra = $this->get_additional_content();
			if ( $extra ) {
				echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $extra ) ) ) . "\n";
			}
			echo "\n" . esc_html( wp_strip_all_tags( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce filter.
			return ob_get_clean();
		}

		/**
		 * Default extra text.
		 *
		 * @return string
		 */
		public function get_default_additional_content() {
			return __( 'Thank you for shopping with us. Reply to this email if you need any help.', 'sl-cart-funnel' );
		}
	}

	/**
	 * Order shipped.
	 */
	class SLCF_Email_Shipped extends SLCF_Email_Shipment {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id          = 'slcf_shipped';
			$this->title       = __( 'Order shipped', 'sl-cart-funnel' );
			$this->description = __( 'Sent to the customer when the order ships (status "Shipped"), with the tracking details.', 'sl-cart-funnel' );
			add_action( 'woocommerce_order_status_slf-shipped_notification', array( $this, 'trigger' ), 10, 2 );
			parent::__construct();
		}

		/**
		 * Subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return __( 'Your {site_title} order #{order_number} is on its way!', 'sl-cart-funnel' );
		}

		/**
		 * Heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'Your order is on its way', 'sl-cart-funnel' );
		}

		/**
		 * Intro.
		 *
		 * @param WC_Order $order Order.
		 * @return string
		 */
		protected function intro( $order ) {
			/* translators: %s: order number */
			return sprintf( __( 'Good news! Your order #%s has been shipped and is on its way to you. You can follow it any time with the button below.', 'sl-cart-funnel' ), $order->get_order_number() );
		}
	}

	/**
	 * Out for delivery.
	 */
	class SLCF_Email_Out_For_Delivery extends SLCF_Email_Shipment {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id          = 'slcf_out_for_delivery';
			$this->title       = __( 'Order out for delivery', 'sl-cart-funnel' );
			$this->description = __( 'Sent to the customer when the order is out for delivery (status "Out for delivery").', 'sl-cart-funnel' );
			add_action( 'woocommerce_order_status_slf-ofd_notification', array( $this, 'trigger' ), 10, 2 );
			parent::__construct();
		}

		/**
		 * Subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return __( 'Arriving today: your {site_title} order #{order_number}', 'sl-cart-funnel' );
		}

		/**
		 * Heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'Your order is out for delivery', 'sl-cart-funnel' );
		}

		/**
		 * Intro.
		 *
		 * @param WC_Order $order Order.
		 * @return string
		 */
		protected function intro( $order ) {
			/* translators: %s: order number */
			$t = sprintf( __( 'Your order #%s is out for delivery and should reach you today.', 'sl-cart-funnel' ), $order->get_order_number() );
			if ( 'cod' === $order->get_payment_method() && class_exists( 'SLCF_COD_Advance' ) ) {
				$a = SLCF_COD_Advance::amounts( $order );
				if ( $a && $a['balance'] > 0 && ! $a['collected'] ) {
					/* translators: %s: amount */
					$t .= ' ' . sprintf( __( 'Please keep %s ready (cash or UPI) for the delivery partner.', 'sl-cart-funnel' ), html_entity_decode( wp_strip_all_tags( wc_price( $a['balance'], array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ) );
				}
			}
			return $t;
		}
	}

endif;
