<?php
/**
 * Cash on Delivery with an optional online advance (any online payment method).
 * Same gateway id ("cod") and settings as WooCommerce's own COD gateway.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * COD gateway with advance.
 */
class SLCF_Gateway_COD extends WC_Gateway_COD {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields['slcf_advance']        = array(
			'title'       => __( 'Advance payment', 'sl-cart-funnel' ),
			'type'        => 'checkbox',
			'label'       => __( 'Ask for a part payment online to confirm COD orders', 'sl-cart-funnel' ),
			'default'     => 'no',
			'description' => __( 'The customer pays the advance online right after placing the order. The rest is collected in cash on delivery.', 'sl-cart-funnel' ),
		);
		$this->form_fields['slcf_advance_via']    = array(
			'title'   => __( 'Collect the advance with', 'sl-cart-funnel' ),
			'type'    => 'select',
			'default' => 'gateway',
			'options' => array(
				'gateway'  => __( 'Any online payment method on the store (Cashfree, Razorpay, PhonePe, CCAvenue...)', 'sl-cart-funnel' ),
				'razorpay' => __( 'Razorpay popup (older, needs the Razorpay plugin keys)', 'sl-cart-funnel' ),
			),
		);
		$this->form_fields['slcf_advance_type']   = array(
			'title'   => __( 'Advance type', 'sl-cart-funnel' ),
			'type'    => 'select',
			'default' => 'fixed',
			'options' => array(
				'fixed'   => __( 'Fixed amount', 'sl-cart-funnel' ),
				'percent' => __( 'Percentage of the order total', 'sl-cart-funnel' ),
			),
		);
		$this->form_fields['slcf_advance_amount'] = array(
			'title'             => __( 'Advance amount', 'sl-cart-funnel' ),
			'type'              => 'number',
			'default'           => '100',
			'custom_attributes' => array(
				'min'  => '0',
				'step' => '1',
			),
		);
	}

	/**
	 * Advance for the current cart.
	 *
	 * @return float
	 */
	protected function cart_advance() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ( is_admin() && ! wp_doing_ajax() ) ) {
			return 0.0;
		}
		return SLCF_COD_Advance::advance_for( WC()->cart->get_total( 'edit' ) );
	}

	/**
	 * Description with the split.
	 *
	 * @return string
	 */
	public function get_description() {
		$desc = parent::get_description();
		$adv  = $this->cart_advance();
		if ( $adv > 0 ) {
			$total = (float) WC()->cart->get_total( 'edit' );
			/* translators: 1: advance, 2: balance */
			$split = sprintf( __( 'Pay %1$s now online to confirm your order and %2$s in cash (or UPI) when it is delivered.', 'sl-cart-funnel' ), wc_price( $adv ), wc_price( max( 0, $total - $adv ) ) );
			$desc  = trim( $desc . "\n\n" . $split );
		}
		return $desc;
	}

	/**
	 * Place the order.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$adv   = $order ? SLCF_COD_Advance::advance_for( $order->get_total() ) : 0;
		if ( $adv <= 0 ) {
			return parent::process_payment( $order_id );
		}
		$order->update_meta_data( SLCF_COD_Advance::META_DUE, $adv );
		$order->update_meta_data( SLCF_COD_Advance::META_BALANCE, round( max( 0, (float) $order->get_total() - $adv ), wc_get_price_decimals() ) );
		$order->save();
		if ( ! $order->has_status( 'pending' ) ) {
			$order->update_status( 'pending' );
		}
		/* translators: %s: advance */
		$order->add_order_note( sprintf( __( 'Waiting for the COD advance of %s to be paid online.', 'sl-cart-funnel' ), wc_price( $adv, array( 'currency' => $order->get_currency() ) ) ) );
		if ( 'gateway' === SLCF_COD_Advance::via() ) {
			$adv_order = SLCF_COD_Advance::advance_order( $order );
			if ( ! is_wp_error( $adv_order ) ) {
				return array(
					'result'   => 'success',
					'redirect' => $adv_order->get_checkout_payment_url(),
				);
			}
		}
		return array(
			'result'   => 'success',
			'redirect' => $order->get_checkout_payment_url( true ),
		);
	}

	/**
	 * Pay page: open Razorpay for the advance.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( SLCF_COD_Advance::is_paid( $order ) || SLCF_COD_Advance::sync_from_razorpay( $order ) ) {
			$url = $order->get_checkout_order_received_url();
			echo '<p>' . esc_html__( 'Advance received. Taking you to your order…', 'sl-cart-funnel' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Continue', 'sl-cart-funnel' ) . '</a></p>';
			wp_print_inline_script_tag( 'window.location.href=' . wp_json_encode( $url ) . ';', array( 'data-no-optimize' => '1' ) );
			return;
		}
		$due = (float) $order->get_meta( SLCF_COD_Advance::META_DUE );
		if ( $due <= 0 ) {
			$due = SLCF_COD_Advance::advance_for( $order->get_total() );
			$order->update_meta_data( SLCF_COD_Advance::META_DUE, $due );
			$order->save();
		}
		if ( 'gateway' === SLCF_COD_Advance::via() ) {
			$adv_order = SLCF_COD_Advance::advance_order( $order );
			if ( is_wp_error( $adv_order ) ) {
				/* translators: %s: error */
				wc_print_notice( sprintf( __( 'We could not start the advance payment (%s). Please reload this page in a minute or contact us.', 'sl-cart-funnel' ), $adv_order->get_error_message() ), 'error' );
				return;
			}
			if ( $adv_order->is_paid() ) {
				SLCF_COD_Advance::advance_order_paid( $adv_order->get_id() );
				$url = $order->get_checkout_order_received_url();
			} else {
				$url = $adv_order->get_checkout_payment_url();
			}
			echo '<p style="text-align:center">' . esc_html__( 'Taking you to the payment page…', 'sl-cart-funnel' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Continue', 'sl-cart-funnel' ) . '</a></p>';
			wp_print_inline_script_tag( 'window.location.href=' . wp_json_encode( $url ) . ';', array( 'data-no-optimize' => '1' ) );
			return;
		}
		$rid  = SLCF_COD_Advance::rzp_order( $order );
		$keys = SLCF_COD_Advance::rzp_keys();
		if ( is_wp_error( $rid ) || ! $keys ) {
			$msg = is_wp_error( $rid ) ? $rid->get_error_message() : __( 'Razorpay is not set up.', 'sl-cart-funnel' );
			/* translators: %s: error */
			wc_print_notice( sprintf( __( 'We could not start the advance payment (%s). Please reload this page in a minute or contact us.', 'sl-cart-funnel' ), $msg ), 'error' );
			return;
		}
		$cur   = array( 'currency' => $order->get_currency() );
		$bal   = max( 0, (float) $order->get_total() - $due );
		$color = class_exists( 'SLCF_Documents' ) ? SLCF_Documents::setting( 'color' ) : '#111827';
		$logo  = class_exists( 'SLCF_Documents' ) ? SLCF_Documents::logo_url() : '';
		$cfg   = array(
			'key'      => $keys[0],
			'amount'   => (int) round( $due * 100 ),
			'currency' => $order->get_currency(),
			'name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			/* translators: %s: order number */
			'desc'     => sprintf( __( 'COD advance for order #%s', 'sl-cart-funnel' ), $order->get_order_number() ),
			'rid'      => $rid,
			'logo'     => $logo,
			'color'    => $color ? $color : '#111827',
			'prefill'  => array(
				'name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'email'   => $order->get_billing_email(),
				'contact' => $order->get_billing_phone(),
			),
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'order'    => $order->get_id(),
			'okey'     => $order->get_order_key(),
			'i18n'     => array(
				'verifying' => __( 'Payment received. Confirming your order…', 'sl-cart-funnel' ),
				'failed'    => __( 'The payment did not go through. Please try again.', 'sl-cart-funnel' ),
				'dismissed' => __( 'Payment window closed. Tap the button to pay the advance and confirm your order.', 'sl-cart-funnel' ),
			),
		);
		?>
		<div class="slf-cod-pay" style="max-width:520px;margin:24px auto;padding:24px;border:1px solid #e5e7eb;border-radius:14px;background:#fff;text-align:center">
			<h3 style="margin:0 0 6px"><?php esc_html_e( 'Confirm your Cash on Delivery order', 'sl-cart-funnel' ); ?></h3>
			<p style="margin:0 0 16px;color:#4b5563"><?php esc_html_e( 'Pay a small advance online now. The rest is paid in cash or UPI when your order arrives.', 'sl-cart-funnel' ); ?></p>
			<table style="width:100%;margin:0 0 18px;border-collapse:collapse;text-align:left">
				<tr><td style="padding:6px 0"><?php esc_html_e( 'Order total', 'sl-cart-funnel' ); ?></td><td style="padding:6px 0;text-align:right"><?php echo wp_kses_post( wc_price( $order->get_total(), $cur ) ); ?></td></tr>
				<tr><td style="padding:6px 0"><strong><?php esc_html_e( 'Pay now (online)', 'sl-cart-funnel' ); ?></strong></td><td style="padding:6px 0;text-align:right"><strong><?php echo wp_kses_post( wc_price( $due, $cur ) ); ?></strong></td></tr>
				<tr><td style="padding:6px 0;border-top:1px solid #eee"><?php esc_html_e( 'Pay on delivery', 'sl-cart-funnel' ); ?></td><td style="padding:6px 0;border-top:1px solid #eee;text-align:right"><?php echo wp_kses_post( wc_price( $bal, $cur ) ); ?></td></tr>
			</table>
			<button type="button" class="button alt slf-cod-pay-btn" style="width:100%;padding:14px 18px;font-size:16px;background:<?php echo esc_attr( $cfg['color'] ); ?>;border-color:<?php echo esc_attr( $cfg['color'] ); ?>;color:#fff">
				<?php
				/* translators: %s: advance */
				$slcf_due_txt = html_entity_decode( wp_strip_all_tags( wc_price( $due, $cur ) ), ENT_QUOTES, 'UTF-8' );
				/* translators: %s: advance amount */
				echo esc_html( sprintf( __( 'Pay %s now & confirm order', 'sl-cart-funnel' ), $slcf_due_txt ) );
				?>
			</button>
			<p class="slf-cod-msg" role="status" aria-live="polite" style="margin:12px 0 0;color:#b91c1c;min-height:1em"></p>
			<p style="margin:10px 0 0;font-size:12px;color:#6b7280"><?php esc_html_e( 'Secure payment: UPI, cards, net banking and wallets.', 'sl-cart-funnel' ); ?></p>
			<?php
			$slcf_policy = SLCF_COD_Advance::policy_url();
			echo '<p style="margin:12px 0 0;font-size:11.5px;color:#6b7280;line-height:1.5;text-align:left">' . esc_html( SLCF_COD_Advance::short_note() );
			if ( $slcf_policy ) {
				echo ' <a href="' . esc_url( $slcf_policy ) . '" target="_blank" rel="noopener" style="color:#6b7280;text-decoration:underline">' . esc_html__( 'COD Policy', 'sl-cart-funnel' ) . '</a>';
			}
			echo '</p>';
			?>
		</div>
		<?php
		wp_print_script_tag(
			array(
				'src'              => 'https://checkout.razorpay.com/v1/checkout.js',
				'data-no-optimize' => '1',
				'data-no-defer'    => '1',
			)
		);
		$js = 'window.slcfCodPay=' . wp_json_encode( $cfg ) . ';(function(){var c=window.slcfCodPay,b=document.querySelector(".slf-cod-pay-btn"),m=document.querySelector(".slf-cod-msg"),tries=0;if(!b){return;}'
			. 'function verify(r){m.style.color="#065f46";m.textContent=c.i18n.verifying;var f=new FormData();f.append("action","slcf_cod_verify");f.append("order_id",c.order);f.append("order_key",c.okey);f.append("razorpay_payment_id",r.razorpay_payment_id);f.append("razorpay_order_id",r.razorpay_order_id);f.append("razorpay_signature",r.razorpay_signature);'
			. 'fetch(c.ajax,{method:"POST",body:f,credentials:"same-origin"}).then(function(x){return x.json();}).then(function(j){if(j&&j.success){window.location.href=j.data.redirect;}else{m.style.color="#b91c1c";m.textContent=(j&&j.data&&j.data.message)||c.i18n.failed;b.disabled=false;}}).catch(function(){m.style.color="#b91c1c";m.textContent=c.i18n.failed;b.disabled=false;});}'
			. 'function open(){if(typeof window.Razorpay==="undefined"){if(tries++<50){setTimeout(open,200);}return;}b.disabled=true;m.textContent="";'
			. 'var o={key:c.key,amount:c.amount,currency:c.currency,name:c.name,description:c.desc,order_id:c.rid,prefill:c.prefill,notes:{slcf_order_id:String(c.order)},theme:{color:c.color},handler:verify,modal:{ondismiss:function(){b.disabled=false;m.style.color="#374151";m.textContent=c.i18n.dismissed;}}};if(c.logo){o.image=c.logo;}'
			. 'var rz=new window.Razorpay(o);rz.on("payment.failed",function(e){m.style.color="#b91c1c";m.textContent=(e&&e.error&&e.error.description)||c.i18n.failed;b.disabled=false;});rz.open();}'
			. 'b.addEventListener("click",open);setTimeout(open,700);})();';
		wp_print_inline_script_tag(
			$js,
			array(
				'id'               => 'slf-cod-pay-js',
				'data-no-optimize' => '1',
				'data-no-defer'    => '1',
			)
		);
	}
}
