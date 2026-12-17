<?php
/**
 * Post-purchase offers (upsell / downsell) and thank-you steps.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Offers.
 */
class SLCF_Offers {

	/**
	 * Skip our redirect filter.
	 *
	 * @var bool
	 */
	private static $bypass = false;

	/**
	 * Order for the current step request.
	 *
	 * @var WC_Order|false|null
	 */
	public static $order = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'order_received_url' ), 20, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 10 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'child_paid' ), 10, 4 );
		add_filter( 'woocommerce_order_email_verification_required', array( __CLASS__, 'skip_email_verification' ), 10, 2 );
		add_filter( 'woocommerce_is_order_received_page', array( __CLASS__, 'is_order_received_page' ) );

		add_shortcode( 'slcf_offer', array( __CLASS__, 'sc_field' ) );
		add_shortcode( 'slcf_offer_button', array( __CLASS__, 'sc_button' ) );
		add_shortcode( 'slcf_offer_layout', array( __CLASS__, 'sc_layout' ) );
		add_shortcode( 'slcf_order_details', array( __CLASS__, 'sc_order_details' ) );
	}

	/**
	 * Offline gateways that support true one-click offers.
	 *
	 * @return array
	 */
	public static function offline_gateways() {
		return apply_filters( 'slcf_one_click_gateways', array( 'cod', 'bacs', 'cheque' ) );
	}

	/**
	 * Default "order received" URL without our redirect.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function default_received_url( $order ) {
		self::$bypass = true;
		$url          = $order->get_checkout_order_received_url();
		self::$bypass = false;
		return $url;
	}

	/**
	 * URL for a "next" target.
	 *
	 * @param int|string $next  Step id / URL / 0.
	 * @param WC_Order   $order Order.
	 * @return string
	 */
	public static function target_url( $next, $order ) {
		if ( is_string( $next ) && '' !== $next && ! is_numeric( $next ) ) {
			return $next;
		}
		$next = absint( $next );
		if ( $next ) {
			return SLCF_Helper::step_url( $next, SLCF_Helper::order_args( $order ) );
		}
		return self::default_received_url( $order );
	}

	/**
	 * After checkout payment: go to the next funnel step.
	 *
	 * @param string   $url   URL.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function order_received_url( $url, $order ) {
		if ( self::$bypass || ! $order instanceof WC_Order ) {
			return $url;
		}
		$parent_id = absint( $order->get_meta( '_slcf_parent_order' ) );
		if ( $parent_id ) {
			$parent = wc_get_order( $parent_id );
			if ( $parent ) {
				return self::target_url( $order->get_meta( '_slcf_offer_next' ), $parent );
			}
			return $url;
		}
		$step = absint( $order->get_meta( '_slcf_checkout_id' ) );
		if ( ! $step || 'slcf_step' !== get_post_type( $step ) ) {
			return $url;
		}
		$s    = SLCF_Helper::step_settings( $step );
		$next = SLCF_Helper::resolve_next( $s['next_step'], $step, false, absint( $order->get_meta( '_slcf_funnel_id' ) ) );
		if ( ! $next ) {
			return $url;
		}
		return self::target_url( $next, $order );
	}

	/**
	 * Route offer / thank-you requests.
	 */
	public static function route() {
		if ( ! is_singular( 'slcf_step' ) ) {
			return;
		}
		$step_id = get_queried_object_id();
		$type    = SLCF_Helper::step_type( $step_id );
		if ( ! in_array( $type, array( 'upsell', 'downsell', 'thankyou' ), true ) ) {
			return;
		}
		$order       = SLCF_Helper::request_order();
		self::$order = $order;
		if ( ! $order ) {
			if ( 'thankyou' === $type || current_user_can( 'edit_post', $step_id ) ) {
				return; // Thank-you pages also follow optin steps; editors get a preview.
			}
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		$s = SLCF_Helper::step_settings( $step_id );

		if ( 'thankyou' === $type ) {
			if ( ! empty( $s['ty_redirect'] ) ) {
				wp_redirect( esc_url_raw( $s['ty_redirect'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-defined external URL.
				exit;
			}
			return;
		}

		$done_key = '_slcf_offer_done_' . SLCF_Helper::control_step( $step_id );
		$accept   = SLCF_Helper::resolve_next( $s['accept_next'], $step_id, true );
		$reject   = SLCF_Helper::resolve_next( $s['reject_next'], $step_id, false );

		if ( ! SLCF_Helper::module( 'offers' ) ) {
			wp_safe_redirect( self::target_url( SLCF_Helper::next_step_id( $step_id ), $order ) );
			exit;
		}

		// Already answered (back button / refresh).
		if ( $order->get_meta( $done_key ) ) {
			$prev = $order->get_meta( $done_key );
			wp_safe_redirect( self::target_url( 'accepted' === $prev ? $accept : $reject, $order ), 302, 'SL Cart Funnel' );
			exit;
		}

		// Skip when the customer already has the product.
		if ( ! empty( $s['skip_if_bought'] ) && absint( $s['product'] ) ) {
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_product_id() === absint( $s['product'] ) || (int) $item->get_variation_id() === absint( $s['product'] ) ) {
					wp_safe_redirect( self::target_url( $reject, $order ) );
					exit;
				}
			}
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the secret order key authorises the action.
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) || empty( $_POST['slcf_offer_action'] ) ) {
			return;
		}
		$action    = sanitize_key( wp_unslash( $_POST['slcf_offer_action'] ) );
		$variation = isset( $_POST['slcf_variation'] ) ? absint( $_POST['slcf_variation'] ) : 0;
		// phpcs:enable

		if ( 'reject' === $action ) {
			$order->update_meta_data( $done_key, 'rejected' );
			$order->save();
			SLCF_Analytics::log( $step_id, 'offer_reject', 0, $order->get_id() );
			wp_safe_redirect( self::target_url( $reject, $order ) );
			exit;
		}

		if ( 'accept' === $action ) {
			$result = self::accept( $order, $step_id, $s, $variation, $accept );
			if ( is_wp_error( $result ) ) {
				wc_add_notice( $result->get_error_message(), 'error' );
				return;
			}
			wp_redirect( $result ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- payment URL or admin-defined URL.
			exit;
		}
	}

	/**
	 * Offer product for a step (with optional chosen variation).
	 *
	 * @param array $s         Settings.
	 * @param int   $variation Chosen variation id.
	 * @return WC_Product|false
	 */
	public static function offer_product( $s, $variation = 0 ) {
		$product = wc_get_product( absint( $s['product'] ) );
		if ( ! $product ) {
			return false;
		}
		if ( $product->is_type( 'variable' ) ) {
			if ( $variation && in_array( $variation, $product->get_children(), true ) ) {
				$v = wc_get_product( $variation );
				if ( $v && $v->is_purchasable() && $v->is_in_stock() ) {
					return $v;
				}
			}
			$r = SLCF_Checkout::resolve_product( $product->get_id() );
			return $r ? $r[3] : false;
		}
		return $product;
	}

	/**
	 * Offer unit price (before tax display).
	 *
	 * @param WC_Product $product Product.
	 * @param array      $s       Settings.
	 * @return float
	 */
	public static function offer_price( $product, $s ) {
		return SLCF_Helper::discounted_price( $product->get_price( 'edit' ), $s['discount_type'], $s['discount_value'] );
	}

	/**
	 * Accept an offer.
	 *
	 * @param WC_Order   $order     Parent order.
	 * @param int        $step_id   Step.
	 * @param array      $s         Settings.
	 * @param int        $variation Variation.
	 * @param int|string $next      Next target.
	 * @return string|WP_Error Redirect URL.
	 */
	public static function accept( $order, $step_id, $s, $variation, $next ) {
		$product = self::offer_product( $s, $variation );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return new WP_Error( 'slcf_offer', __( 'Sorry, this offer is no longer available.', 'sl-cart-funnel' ) );
		}
		$qty      = max( 1, absint( $s['qty'] ) );
		$price    = self::offer_price( $product, $s );
		$done_key = '_slcf_offer_done_' . SLCF_Helper::control_step( $step_id );
		$offline  = in_array( $order->get_payment_method(), self::offline_gateways(), true ) || 0.0 === (float) $price;

		if ( $offline ) {
			if ( 'merge' === SLCF_Helper::setting( 'offer_order_mode' ) ) {
				$item_id = $order->add_product(
					$product,
					$qty,
					array(
						'subtotal' => $price * $qty,
						'total'    => $price * $qty,
					)
				);
				if ( $item_id ) {
					wc_add_order_item_meta( $item_id, '_slcf_offer_step', $step_id );
				}
				$order->calculate_totals();
				/* translators: %s: product name */
				$order->add_order_note( sprintf( __( 'Funnel offer accepted and added to this order: %s', 'sl-cart-funnel' ), $product->get_name() ) );
				if ( $product->managing_stock() ) {
					wc_update_product_stock( $product, $qty, 'decrease' );
				}
			} else {
				$child  = self::create_child( $order, $product, $qty, $price, $step_id, $next );
				$status = in_array( $order->get_status(), array( 'processing', 'on-hold', 'completed' ), true ) ? $order->get_status() : 'on-hold';
				if ( 'completed' === $status ) {
					$status = 'processing';
				}
				$child->delete_meta_data( '_slcf_offer_pending' );
				$child->save();
				$child->update_status( $status, __( 'Funnel offer accepted (one click).', 'sl-cart-funnel' ) );
			}
			$order->update_meta_data( $done_key, 'accepted' );
			$order->save();
			SLCF_Analytics::log( $step_id, 'offer_accept', $price * $qty, $order->get_id() );
			return self::target_url( $next, $order );
		}

		// Online gateway: separate order, customer confirms payment on the pay page.
		$child = self::create_child( $order, $product, $qty, $price, $step_id, $next );
		$order->update_meta_data( $done_key, 'accepted' );
		$order->save();
		return $child->get_checkout_payment_url();
	}

	/**
	 * Create a child order for an offer.
	 *
	 * @param WC_Order   $order   Parent.
	 * @param WC_Product $product Product.
	 * @param int        $qty     Qty.
	 * @param float      $price   Unit price.
	 * @param int        $step_id Step.
	 * @param int|string $next    Next target after payment.
	 * @return WC_Order
	 */
	public static function create_child( $order, $product, $qty, $price, $step_id, $next ) {
		$child = wc_create_order(
			array(
				'customer_id' => $order->get_customer_id(),
				'created_via' => 'slcf_offer',
			)
		);
		$child->set_address( $order->get_address( 'billing' ), 'billing' );
		$child->set_address( $order->get_address( 'shipping' ), 'shipping' );
		$child->set_currency( $order->get_currency() );
		$child->set_payment_method( $order->get_payment_method() );
		$child->set_payment_method_title( $order->get_payment_method_title() );
		$child->set_customer_ip_address( $order->get_customer_ip_address() );
		$child->set_customer_user_agent( $order->get_customer_user_agent() );
		$item_id = $child->add_product(
			$product,
			$qty,
			array(
				'subtotal' => $price * $qty,
				'total'    => $price * $qty,
			)
		);
		if ( $item_id ) {
			wc_add_order_item_meta( $item_id, '_slcf_offer_step', $step_id );
		}
		$child->update_meta_data( '_slcf_parent_order', $order->get_id() );
		foreach ( array( '_slcf_source', '_slcf_medium', '_slcf_campaign', '_slcf_device', '_slcf_referrer' ) as $mk ) {
			if ( '' !== (string) $order->get_meta( $mk ) ) {
				$child->update_meta_data( $mk, $order->get_meta( $mk ) );
			}
		}
		$child->update_meta_data( '_slcf_funnel_id', $order->get_meta( '_slcf_funnel_id' ) );
		$child->update_meta_data( '_slcf_offer_step', $step_id );
		$child->update_meta_data( '_slcf_offer_next', is_int( $next ) ? $next : (string) $next );
		$child->update_meta_data( '_slcf_offer_pending', 1 );
		$child->calculate_totals();
		/* translators: %s: parent order number */
		$child->add_order_note( sprintf( __( 'Funnel offer order for order #%s.', 'sl-cart-funnel' ), $order->get_order_number() ) );
		$child->save();

		$children   = (array) $order->get_meta( '_slcf_child_orders' );
		$children[] = $child->get_id();
		$order->update_meta_data( '_slcf_child_orders', array_values( array_unique( array_filter( array_map( 'absint', $children ) ) ) ) );
		/* translators: %s: child order number */
		$order->add_order_note( sprintf( __( 'Funnel offer accepted, created order #%s.', 'sl-cart-funnel' ), $child->get_order_number() ) );
		$order->save();
		return $child;
	}

	/**
	 * Record revenue when an online-paid offer order is paid.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     From.
	 * @param string   $to       To.
	 * @param WC_Order $order    Order.
	 */
	public static function child_paid( $order_id, $from, $to, $order ) {
		if ( ! $order instanceof WC_Order || ! $order->get_meta( '_slcf_offer_pending' ) ) {
			return;
		}
		if ( ! in_array( $to, array( 'processing', 'completed', 'on-hold' ), true ) ) {
			return;
		}
		$order->delete_meta_data( '_slcf_offer_pending' );
		$order->save();
		SLCF_Analytics::log( absint( $order->get_meta( '_slcf_offer_step' ) ), 'offer_accept', (float) $order->get_total(), absint( $order->get_meta( '_slcf_parent_order' ) ) );
	}

	/**
	 * Offer orders are created for the same customer: no email check on the pay page.
	 *
	 * @param bool     $required Required.
	 * @param WC_Order $order    Order.
	 * @return bool
	 */
	public static function skip_email_verification( $required, $order ) {
		if ( $order instanceof WC_Order && $order->get_meta( '_slcf_parent_order' ) ) {
			return false;
		}
		return $required;
	}

	/**
	 * Thank-you steps count as the order received page (for gateways and analytics plugins).
	 *
	 * @param bool $is Is.
	 * @return bool
	 */
	public static function is_order_received_page( $is ) {
		if ( ! $is && did_action( 'wp' ) && is_singular( 'slcf_step' ) && 'thankyou' === SLCF_Helper::step_type( get_queried_object_id() ) ) {
			return true;
		}
		return $is;
	}

	/**
	 * Current offer context.
	 *
	 * @return array|false [step_id, settings, product]
	 */
	private static function context() {
		$step_id = is_singular( 'slcf_step' ) ? get_queried_object_id() : get_the_ID();
		if ( ! $step_id || ! in_array( SLCF_Helper::step_type( $step_id ), array( 'upsell', 'downsell' ), true ) ) {
			return false;
		}
		$s       = SLCF_Helper::step_settings( $step_id );
		$product = self::offer_product( $s );
		if ( ! $product ) {
			return false;
		}
		return array( $step_id, $s, $product );
	}

	/**
	 * [slcf_offer field="title|price|regular_price|image|description|short_description"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function sc_field( $atts ) {
		$atts = shortcode_atts( array( 'field' => 'title' ), $atts, 'slcf_offer' );
		$ctx  = self::context();
		if ( ! $ctx ) {
			return '';
		}
		list( , $s, $product ) = $ctx;
		$parent                = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		switch ( $atts['field'] ) {
			case 'title':
				return '<h2 class="slf-offer-title">' . esc_html( $parent->get_name() ) . '</h2>';
			case 'image':
				return '<div class="slf-offer-image">' . wp_kses_post( $parent->get_image( 'woocommerce_single' ) ) . '</div>';
			case 'description':
				return '<div class="slf-offer-desc">' . wp_kses_post( wpautop( $parent->get_description() ) ) . '</div>';
			case 'short_description':
				return '<div class="slf-offer-desc">' . wp_kses_post( wpautop( $parent->get_short_description() ) ) . '</div>';
			case 'regular_price':
				return '<span class="slf-offer-regular">' . wp_kses_post( wc_price( SLCF_Helper::display_price( $product, $product->get_price( 'edit' ) ) ) ) . '</span>';
			case 'price':
			default:
				$regular = SLCF_Helper::display_price( $product, $product->get_price( 'edit' ) );
				$price   = SLCF_Helper::display_price( $product, self::offer_price( $product, $s ) );
				$html    = '<div class="slf-offer-price">';
				if ( $price < $regular ) {
					$html .= '<del>' . wp_kses_post( wc_price( $regular ) ) . '</del> ';
				}
				$html .= '<ins>' . wp_kses_post( wc_price( $price ) ) . '</ins>';
				if ( (int) $s['qty'] > 1 ) {
					/* translators: %d: quantity */
					$html .= ' <span class="slf-offer-qty">' . esc_html( sprintf( __( 'x %d', 'sl-cart-funnel' ), (int) $s['qty'] ) ) . '</span>';
				}
				return $html . '</div>';
		}
	}

	/**
	 * [slcf_offer_button action="accept|reject" text=""].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function sc_button( $atts ) {
		$atts = shortcode_atts(
			array(
				'action' => 'accept',
				'text'   => '',
			),
			$atts,
			'slcf_offer_button'
		);
		$ctx  = self::context();
		if ( ! $ctx ) {
			return '';
		}
		list( , $s, $product ) = $ctx;
		$action                = 'reject' === $atts['action'] ? 'reject' : 'accept';
		$text                  = $atts['text'] ? $atts['text'] : ( 'accept' === $action ? $s['accept_text'] : $s['reject_text'] );
		$order                 = self::$order;

		ob_start();
		?>
		<form method="post" class="slf-offer-form slf-offer-<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="slcf_offer_action" value="<?php echo esc_attr( $action ); ?>" />
			<?php if ( $order ) : ?>
				<input type="hidden" name="slcf_order" value="<?php echo esc_attr( $order->get_id() ); ?>" />
				<input type="hidden" name="slcf_key" value="<?php echo esc_attr( $order->get_order_key() ); ?>" />
			<?php endif; ?>
			<?php
			$parent = wc_get_product( absint( $s['product'] ) );
			if ( 'accept' === $action && $parent && $parent->is_type( 'variable' ) ) :
				?>
				<select name="slcf_variation" class="slf-offer-variation" aria-label="<?php esc_attr_e( 'Choose an option', 'sl-cart-funnel' ); ?>">
					<?php
					foreach ( $parent->get_available_variations( 'objects' ) as $v ) {
						if ( ! $v->is_purchasable() || ! $v->is_in_stock() ) {
							continue;
						}
						$label = wc_get_formatted_variation( $v, true, false, false );
						$price = SLCF_Helper::display_price( $v, self::offer_price( $v, $s ) );
						echo '<option value="' . esc_attr( $v->get_id() ) . '">' . esc_html( $label . ' - ' . html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' ) ) . '</option>';
					}
					?>
				</select>
			<?php endif; ?>
			<button type="submit" class="<?php echo 'accept' === $action ? 'slf-button slf-accept' : 'slf-link slf-reject'; ?>"<?php echo $order ? '' : ' disabled title="' . esc_attr__( 'Preview mode: buttons work after a real checkout.', 'sl-cart-funnel' ) . '"'; ?>><?php echo esc_html( $text ); ?></button>
		</form>
		<?php
		return ob_get_clean();
	}

	/**
	 * [slcf_offer_layout] ready-made offer section.
	 *
	 * @return string
	 */
	public static function sc_layout() {
		$ctx = self::context();
		if ( ! $ctx ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="slf-notice">' . esc_html__( 'Choose an offer product in the step settings to show the offer here.', 'sl-cart-funnel' ) . '</p>';
			}
			return '';
		}
		$notices = function_exists( 'wc_print_notices' ) ? wc_print_notices( true ) : '';
		$preview = self::$order ? '' : '<p class="slf-notice">' . esc_html__( 'Preview mode: this page is shown to customers right after checkout.', 'sl-cart-funnel' ) . '</p>';
		return $preview . $notices . '<div class="slf-offer-layout"><div class="slf-offer-col">' . self::sc_field( array( 'field' => 'image' ) ) . '</div><div class="slf-offer-col">'
			. self::sc_field( array( 'field' => 'title' ) )
			. self::sc_field( array( 'field' => 'price' ) )
			. self::sc_field( array( 'field' => 'short_description' ) )
			. self::sc_button( array( 'action' => 'accept' ) )
			. self::sc_button( array( 'action' => 'reject' ) )
			. '</div></div>';
	}

	/**
	 * [slcf_order_details] thank-you content.
	 *
	 * @return string
	 */
	public static function sc_order_details() {
		$order   = self::$order ? self::$order : SLCF_Helper::request_order();
		$step_id = is_singular( 'slcf_step' ) ? get_queried_object_id() : get_the_ID();
		$s       = SLCF_Helper::step_settings( $step_id );
		if ( ! $order ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="slf-notice">' . esc_html__( 'Preview mode: order details appear here after a real checkout.', 'sl-cart-funnel' ) . '</p>';
			}
			return '';
		}
		ob_start();
		echo '<div class="slf-thankyou woocommerce">';
		if ( $s['ty_heading'] ) {
			echo '<h2 class="slf-ty-heading">' . esc_html( $s['ty_heading'] ) . '</h2>';
		}
		if ( ! empty( $s['ty_show_details'] ) ) {
			add_filter( 'woocommerce_thankyou_order_received_text', '__return_empty_string' );
			wc_get_template( 'checkout/thankyou.php', array( 'order' => $order ) );
			foreach ( (array) $order->get_meta( '_slcf_child_orders' ) as $child_id ) {
				$child = wc_get_order( absint( $child_id ) );
				if ( ! $child || 'pending' === $child->get_status() || 'cancelled' === $child->get_status() ) {
					continue;
				}
				echo '<div class="slf-child-order">';
				/* translators: %s: order number */
				echo '<h3>' . esc_html( sprintf( __( 'Additional order #%s', 'sl-cart-funnel' ), $child->get_order_number() ) ) . '</h3>';
				wc_get_template(
					'order/order-details.php',
					array(
						'order_id'       => $child->get_id(),
						'show_downloads' => false,
					)
				);
				echo '</div>';
			}
		}
		echo '</div>';
		return ob_get_clean();
	}
}
