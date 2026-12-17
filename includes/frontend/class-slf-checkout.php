<?php
/**
 * Funnel checkout: products, product options, order bumps, pre-checkout offer, field editor, layout.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checkout.
 */
class SLCF_Checkout {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_is_checkout', array( __CLASS__, 'is_checkout' ) );
		add_action( 'template_redirect', array( __CLASS__, 'setup_cart' ), 9 );
		add_shortcode( 'slcf_checkout', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );

		add_action( 'woocommerce_checkout_before_order_review', array( __CLASS__, 'hidden_field' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'custom_prices' ), 20 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'order_meta' ), 10, 2 );
		add_filter( 'woocommerce_checkout_no_payment_needed_redirect', array( __CLASS__, 'clear_saved_cart' ), 1, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line_item_meta' ), 10, 4 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_order_info' ) );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_itemmeta' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_label' ), 10, 2 );

		// Field editor and checkout options.
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ), 999 );
		add_filter( 'woocommerce_enable_order_notes_field', array( __CLASS__, 'order_notes' ), 999 );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'button_text' ), 999 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'maybe_hide_coupon' ), 1 );

		// Order bump positions.
		$positions = self::bump_positions();
		foreach ( $positions as $pos => $info ) {
			add_action(
				$info['hook'],
				function () use ( $pos ) {
					SLCF_Checkout::render_bumps( $pos );
				},
				$info['priority']
			);
		}
		add_action( 'wp_footer', array( __CLASS__, 'pre_offer_modal' ) );

		// AJAX.
		foreach ( array( 'slcf_toggle_bump', 'slcf_update_option', 'slcf_pre_offer' ) as $action ) {
			add_action( 'wc_ajax_' . $action, array( __CLASS__, 'ajax_' . str_replace( 'slcf_', '', $action ) ) );
		}
	}

	/**
	 * Bump positions.
	 *
	 * @return array
	 */
	public static function bump_positions() {
		return array(
			'before_payment'         => array(
				'hook'     => 'woocommerce_review_order_before_payment',
				'priority' => 10,
				'label'    => __( 'Before payment methods', 'sl-cart-funnel' ),
			),
			'after_customer_details' => array(
				'hook'     => 'woocommerce_checkout_after_customer_details',
				'priority' => 10,
				'label'    => __( 'After customer details', 'sl-cart-funnel' ),
			),
			'before_order_review'    => array(
				'hook'     => 'woocommerce_checkout_before_order_review_heading',
				'priority' => 10,
				'label'    => __( 'Before order summary', 'sl-cart-funnel' ),
			),
			'after_order_review'     => array(
				'hook'     => 'woocommerce_checkout_after_order_review',
				'priority' => 10,
				'label'    => __( 'After order summary', 'sl-cart-funnel' ),
			),
		);
	}

	/**
	 * Tell WooCommerce our checkout steps are checkout pages.
	 *
	 * @param bool $is Is checkout.
	 * @return bool
	 */
	public static function is_checkout( $is ) {
		if ( $is ) {
			return $is;
		}
		if ( did_action( 'wp' ) && is_singular( 'slcf_step' ) && 'checkout' === SLCF_Helper::step_type( get_queried_object_id() ) ) {
			return true;
		}
		return $is;
	}

	/**
	 * Valid configured products.
	 *
	 * @param array $settings Step settings.
	 * @return array
	 */
	public static function step_products( $settings ) {
		$out = array();
		foreach ( (array) $settings['products'] as $i => $p ) {
			$pid = absint( isset( $p['product'] ) ? $p['product'] : 0 );
			if ( $pid && wc_get_product( $pid ) ) {
				$out[ $i ] = wp_parse_args(
					$p,
					array(
						'product'        => $pid,
						'qty'            => 1,
						'discount_type'  => 'none',
						'discount_value' => '',
						'default'        => 0,
						'subtext'        => '',
					)
				);
			}
		}
		return $out;
	}

	/**
	 * Resolve a purchasable product (variable parent => first available variation).
	 *
	 * @param int $product_id Product.
	 * @return array [product_id, variation_id, attributes, WC_Product]|false
	 */
	public static function resolve_product( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_purchasable() ) {
			return false;
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && $child->is_purchasable() && $child->is_in_stock() ) {
					return array( $product_id, $child_id, $child->get_variation_attributes(), $child );
				}
			}
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			return array( $product->get_parent_id(), $product->get_id(), $product->get_variation_attributes(), $product );
		}
		return array( $product->get_id(), 0, array(), $product );
	}

	/**
	 * Empty the saved cart after an order that needed no payment.
	 *
	 * @param string        $url   Redirect URL.
	 * @param WC_Order|null $order Order.
	 * @return string
	 */
	public static function clear_saved_cart( $url, $order = null ) {
		// Free orders: WooCommerce empties the cart but keeps the logged-in
		// customer's saved cart, so the items came back on the next page.
		if ( is_user_logged_in() ) {
			delete_user_meta( get_current_user_id(), '_woocommerce_persistent_cart_' . get_current_blog_id() );
		}
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart( true );
		}
		return $url;
	}

	/**
	 * Add a product to the cart with funnel data.
	 *
	 * @param int    $product_id     Product.
	 * @param int    $qty            Quantity.
	 * @param string $discount_type  Discount type.
	 * @param mixed  $discount_value Discount value.
	 * @param array  $data           Extra cart item data.
	 * @return string|false Cart item key.
	 */
	public static function add_to_cart( $product_id, $qty, $discount_type, $discount_value, $data ) {
		$r = self::resolve_product( $product_id );
		if ( ! $r ) {
			return false;
		}
		list( $pid, $vid, $attrs, $product ) = $r;
		if ( 'none' !== $discount_type && '' !== (string) $discount_value ) {
			$data['slcf_price'] = SLCF_Helper::discounted_price( $product->get_price( 'edit' ), $discount_type, $discount_value );
		}
		try {
			return WC()->cart->add_to_cart( $pid, max( 1, absint( $qty ) ), $vid, $attrs, $data );
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Fill the cart with the step's products when a visitor lands on a checkout step.
	 */
	public static function setup_cart() {
		if ( ! is_singular( 'slcf_step' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$step_id = get_queried_object_id();
		if ( 'checkout' !== SLCF_Helper::step_type( $step_id ) ) {
			return;
		}
		$settings = SLCF_Helper::step_settings( $step_id );
		$products = self::step_products( $settings );
		SLCF_Helper::session_set( 'slcf_checkout_id', $step_id );
		if ( empty( $products ) ) {
			return; // Store checkout: use the visitor's own cart.
		}

		$has_step_item = false;
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['slcf_step'] ) && (int) $item['slcf_step'] === $step_id && isset( $item['slcf_pidx'] ) ) {
				$has_step_item = true;
				break;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$reset = isset( $_GET['slcf_reset'] ) || (int) SLCF_Helper::session_get( 'slcf_cart_step', 0 ) !== $step_id || ! $has_step_item;
		if ( ! $reset ) {
			return;
		}

		WC()->cart->empty_cart();
		$single = ! empty( $settings['product_options'] ) && SLCF_Helper::module( 'product_options' ) && 'single' === $settings['options_type'];
		$chosen = null;
		if ( $single ) {
			foreach ( $products as $i => $p ) {
				if ( ! empty( $p['default'] ) ) {
					$chosen = $i;
					break;
				}
			}
			if ( null === $chosen ) {
				$keys   = array_keys( $products );
				$chosen = reset( $keys );
			}
		}
		foreach ( $products as $i => $p ) {
			if ( $single && $i !== $chosen ) {
				continue;
			}
			self::add_to_cart(
				$p['product'],
				$p['qty'],
				$p['discount_type'],
				$p['discount_value'],
				array(
					'slcf_step' => $step_id,
					'slcf_pidx' => $i,
				)
			);
		}
		SLCF_Helper::session_set( 'slcf_cart_step', $step_id );
	}

	/**
	 * Apply funnel prices.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function custom_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['slcf_price'] ) && isset( $item['data'] ) && $item['data'] instanceof WC_Product ) {
				$item['data']->set_price( (float) $item['slcf_price'] );
			}
		}
	}

	/**
	 * Hidden field carrying the checkout step id.
	 */
	public static function hidden_field() {
		$id = SLCF_Helper::current_checkout_id();
		if ( $id ) {
			echo '<input type="hidden" name="_slcf_checkout_id" value="' . esc_attr( $id ) . '" />';
		}
	}

	/**
	 * Store funnel info and custom fields on the order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Posted data.
	 */
	public static function order_meta( $order, $data ) {
		$step_id = SLCF_Helper::current_checkout_id();
		if ( ! $step_id ) {
			return;
		}
		$order->update_meta_data( '_slcf_checkout_id', $step_id );
		$order->update_meta_data( '_slcf_funnel_id', SLCF_Helper::context_funnel( $step_id ) );

		$settings = SLCF_Helper::step_settings( $step_id );
		foreach ( (array) $settings['custom_fields'] as $f ) {
			if ( empty( $f['key'] ) ) {
				continue;
			}
			$key = 'slcf_' . sanitize_key( $f['key'] );
			if ( isset( $data[ $key ] ) && '' !== $data[ $key ] ) {
				$order->update_meta_data( '_' . $key, is_array( $data[ $key ] ) ? array_map( 'sanitize_text_field', $data[ $key ] ) : sanitize_textarea_field( $data[ $key ] ) );
			}
		}
	}

	/**
	 * Mark bump / offer line items.
	 *
	 * @param WC_Order_Item_Product $item   Item.
	 * @param string                $key    Cart key.
	 * @param array                 $values Cart values.
	 * @param WC_Order              $order  Order.
	 */
	public static function line_item_meta( $item, $key, $values, $order ) {
		if ( isset( $values['slcf_bump'] ) ) {
			$item->add_meta_data( '_slcf_bump', (int) $values['slcf_bump'] + 1, true );
		}
		if ( ! empty( $values['slcf_pre'] ) ) {
			$item->add_meta_data( '_slcf_pre_offer', 1, true );
		}
	}

	/**
	 * Hide internal item meta.
	 *
	 * @param array $keys Keys.
	 * @return array
	 */
	public static function hidden_itemmeta( $keys ) {
		$keys[] = '_slcf_bump';
		$keys[] = '_slcf_pre_offer';
		$keys[] = '_slcf_offer_step';
		return $keys;
	}

	/**
	 * Small label in the cart/review for bump items.
	 *
	 * @param array $data Data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function cart_item_label( $data, $item ) {
		if ( isset( $item['slcf_bump'] ) || ! empty( $item['slcf_pre'] ) ) {
			$data[] = array(
				'key'   => __( 'Offer', 'sl-cart-funnel' ),
				'value' => __( 'Special price', 'sl-cart-funnel' ),
			);
		}
		return $data;
	}

	/**
	 * Show funnel info + custom fields in the order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_order_info( $order ) {
		$funnel = absint( $order->get_meta( '_slcf_funnel_id' ) );
		$parent = absint( $order->get_meta( '_slcf_parent_order' ) );
		if ( $funnel ) {
			echo '<p><strong>' . esc_html__( 'Funnel:', 'sl-cart-funnel' ) . '</strong> ' . esc_html( get_the_title( $funnel ) ) . '</p>';
		}
		if ( $parent ) {
			$p = wc_get_order( $parent );
			if ( $p ) {
				echo '<p><strong>' . esc_html__( 'Offer for order:', 'sl-cart-funnel' ) . '</strong> <a href="' . esc_url( $p->get_edit_order_url() ) . '">#' . esc_html( $p->get_order_number() ) . '</a></p>';
			}
		}
		$src = (string) $order->get_meta( '_slcf_source' );
		if ( '' !== $src ) {
			$camp = (string) $order->get_meta( '_slcf_campaign' );
			echo '<p><strong>' . esc_html__( 'Traffic source:', 'sl-cart-funnel' ) . '</strong> ' . esc_html( $src . ' / ' . $order->get_meta( '_slcf_medium' ) . ( '' !== $camp ? ' (' . $camp . ')' : '' ) . ( $order->get_meta( '_slcf_device' ) ? ', ' . $order->get_meta( '_slcf_device' ) : '' ) ) . '</p>';
		}
		$by = (string) $order->get_meta( '_slcf_recovered_by_email' );
		if ( '' !== $by ) {
			$name = $by;
			foreach ( SLCF_Cart_Recovery::templates() as $t ) {
				if ( $t['id'] === $by ) {
					$name = $t['name'];
				}
			}
			echo '<p><strong>' . esc_html__( 'Recovered by email:', 'sl-cart-funnel' ) . '</strong> ' . esc_html( $name ) . '</p>';
		}
		$mc = absint( $order->get_meta( '_slcf_mail_campaign' ) );
		if ( $mc ) {
			echo '<p><strong>' . esc_html__( 'From email campaign:', 'sl-cart-funnel' ) . '</strong> <a href="' . esc_url( admin_url( 'admin.php?page=slcf-carts&tab=campaigns&campaign=' . $mc ) ) . '">' . esc_html( get_the_title( $mc ) ) . '</a></p>';
		}
		$step = absint( $order->get_meta( '_slcf_checkout_id' ) );
		if ( ! $step ) {
			return;
		}
		$settings = SLCF_Helper::step_settings( $step );
		foreach ( (array) $settings['custom_fields'] as $f ) {
			if ( empty( $f['key'] ) ) {
				continue;
			}
			$val = $order->get_meta( '_slcf_' . sanitize_key( $f['key'] ) );
			if ( '' !== $val && null !== $val ) {
				echo '<p><strong>' . esc_html( $f['label'] ) . ':</strong> ' . esc_html( is_array( $val ) ? implode( ', ', $val ) : $val ) . '</p>';
			}
		}
	}

	/**
	 * Field editor.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function checkout_fields( $fields ) {
		$step_id = SLCF_Helper::current_checkout_id();
		if ( ! $step_id || ! SLCF_Helper::module( 'field_editor' ) ) {
			return $fields;
		}
		$settings = SLCF_Helper::step_settings( $step_id );
		foreach ( (array) $settings['fields'] as $key => $conf ) {
			$group = 0 === strpos( $key, 'shipping_' ) ? 'shipping' : ( 0 === strpos( $key, 'order_' ) ? 'order' : 'billing' );
			if ( ! isset( $fields[ $group ][ $key ] ) ) {
				continue;
			}
			if ( isset( $conf['enabled'] ) && ! $conf['enabled'] ) {
				unset( $fields[ $group ][ $key ] );
				continue;
			}
			if ( isset( $conf['required'] ) ) {
				$fields[ $group ][ $key ]['required'] = (bool) $conf['required'];
			}
			if ( ! empty( $conf['label'] ) ) {
				$fields[ $group ][ $key ]['label'] = $conf['label'];
			}
			if ( isset( $conf['placeholder'] ) && '' !== $conf['placeholder'] ) {
				$fields[ $group ][ $key ]['placeholder'] = $conf['placeholder'];
			}
			if ( ! empty( $conf['width'] ) ) {
				$fields[ $group ][ $key ]['class'] = self::width_class( isset( $fields[ $group ][ $key ]['class'] ) ? $fields[ $group ][ $key ]['class'] : array(), $conf['width'] );
			}
			if ( isset( $conf['priority'] ) && '' !== $conf['priority'] ) {
				$fields[ $group ][ $key ]['priority'] = (int) $conf['priority'];
			}
		}
		foreach ( (array) $settings['custom_fields'] as $f ) {
			if ( empty( $f['key'] ) || empty( $f['label'] ) ) {
				continue;
			}
			$section = in_array( $f['section'], array( 'billing', 'shipping', 'order' ), true ) ? $f['section'] : 'billing';
			$type    = in_array( $f['type'], array( 'text', 'textarea', 'select', 'checkbox', 'email', 'tel', 'number', 'date', 'radio' ), true ) ? $f['type'] : 'text';
			$field   = array(
				'type'        => $type,
				'label'       => $f['label'],
				'placeholder' => isset( $f['placeholder'] ) ? $f['placeholder'] : '',
				'required'    => ! empty( $f['required'] ),
				'class'       => self::width_class( array(), isset( $f['width'] ) ? $f['width'] : 'wide' ),
				'priority'    => isset( $f['priority'] ) && '' !== $f['priority'] ? (int) $f['priority'] : 200,
			);
			if ( in_array( $type, array( 'select', 'radio' ), true ) ) {
				$opts = array_filter( array_map( 'trim', explode( ',', (string) $f['options'] ) ) );
				$field['options'] = array_combine( $opts, $opts );
				if ( 'select' === $type ) {
					$field['options'] = array( '' => __( 'Select…', 'sl-cart-funnel' ) ) + $field['options'];
				}
			}
			$fields[ $section ][ 'slcf_' . sanitize_key( $f['key'] ) ] = $field;
		}
		return $fields;
	}

	/**
	 * Replace width class.
	 *
	 * @param array  $classes Classes.
	 * @param string $width   wide|first|last.
	 * @return array
	 */
	private static function width_class( $classes, $width ) {
		$classes = array_diff( (array) $classes, array( 'form-row-wide', 'form-row-first', 'form-row-last' ) );
		$map     = array(
			'wide'  => 'form-row-wide',
			'first' => 'form-row-first',
			'last'  => 'form-row-last',
		);
		$classes[] = isset( $map[ $width ] ) ? $map[ $width ] : 'form-row-wide';
		return array_values( $classes );
	}

	/**
	 * Hide order notes.
	 *
	 * @param bool $enabled Enabled.
	 * @return bool
	 */
	public static function order_notes( $enabled ) {
		$id = SLCF_Helper::current_checkout_id();
		if ( $id && ! empty( SLCF_Helper::step_settings( $id )['hide_additional'] ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * Place order button text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function button_text( $text ) {
		$id = SLCF_Helper::current_checkout_id();
		if ( ! $id ) {
			return $text;
		}
		$s = SLCF_Helper::step_settings( $id );
		if ( ! empty( $s['button_text'] ) ) {
			$text = $s['button_text'];
		}
		if ( ! empty( $s['button_total'] ) && WC()->cart ) {
			$total = html_entity_decode( wp_strip_all_tags( wc_price( WC()->cart->get_total( 'edit' ) ) ), ENT_QUOTES, 'UTF-8' );
			$text .= '  ' . $total;
		}
		return $text;
	}

	/**
	 * Coupon field control.
	 */
	public static function maybe_hide_coupon() {
		$id = SLCF_Helper::current_checkout_id();
		if ( $id && 'hide' === SLCF_Helper::step_settings( $id )['coupon_field'] ) {
			remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		}
	}

	/**
	 * Assets for checkout steps.
	 */
	public static function assets() {
		$id = SLCF_Helper::current_checkout_id();
		if ( ! $id ) {
			return;
		}
		$s = SLCF_Helper::step_settings( $id );
		wp_enqueue_style( 'slf-frontend' );
		wp_enqueue_script( 'slf-checkout', SLCF_URL . 'assets/js/checkout.js', array( 'jquery', 'wc-checkout' ), SLCF_VERSION, true );
		$pre = $s['pre_offer'];
		wp_localize_script(
			'slf-checkout',
			'slcfCheckout',
			array(
				'ajax'      => WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'nonce'     => wp_create_nonce( 'slcf_checkout' ),
				'stepId'    => $id,
				'layout'    => $s['layout'],
				'preOffer'  => SLCF_Helper::module( 'pre_offer' ) && ! empty( $pre['enabled'] ) && absint( $pre['product'] ) && ! self::cart_has( array( 'slcf_pre' => 1 ) ),
				'i18n'      => array(
					'next'     => __( 'Continue to payment', 'sl-cart-funnel' ),
					'back'     => __( '« Back to details', 'sl-cart-funnel' ),
					'info'     => __( 'Information', 'sl-cart-funnel' ),
					'payment'  => __( 'Payment', 'sl-cart-funnel' ),
					'required' => __( 'Please fill in the required fields.', 'sl-cart-funnel' ),
				),
			)
		);
	}

	/**
	 * Find cart item matching data.
	 *
	 * @param array $match key => value.
	 * @return string|false Cart key.
	 */
	public static function cart_has( $match ) {
		if ( ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$ok = true;
			foreach ( $match as $k => $v ) {
				if ( ! isset( $item[ $k ] ) || (string) $item[ $k ] !== (string) $v ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				return $key;
			}
		}
		return false;
	}

	/**
	 * [slcf_checkout] shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		$step_id = SLCF_Helper::current_checkout_id();
		if ( ! $step_id ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="slf-notice">' . esc_html__( 'The [slcf_checkout] shortcode only works on a Checkout step of a funnel.', 'sl-cart-funnel' ) . '</p>';
			}
			return '';
		}
		$s = SLCF_Helper::step_settings( $step_id );
		$classes = array(
			'slf-checkout',
			'slf-layout-' . sanitize_html_class( $s['layout'] ),
		);
		if ( ! empty( $s['button_padlock'] ) ) {
			$classes[] = 'slf-padlock';
		}
		ob_start();
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-step="' . esc_attr( $step_id ) . '">';
		if ( ! empty( $s['product_options'] ) && SLCF_Helper::module( 'product_options' ) ) {
			echo '<div class="slf-product-options-wrap">' . self::product_options_html( $step_id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		echo do_shortcode( '[woocommerce_checkout]' );
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Product options HTML.
	 *
	 * @param int $step_id Step.
	 * @return string
	 */
	public static function product_options_html( $step_id ) {
		$s        = SLCF_Helper::step_settings( $step_id );
		$products = self::step_products( $s );
		if ( ! $products ) {
			return '';
		}
		$type = 'single' === $s['options_type'] ? 'radio' : 'checkbox';
		ob_start();
		echo '<div class="slf-product-options" data-type="' . esc_attr( $type ) . '">';
		if ( $s['options_title'] ) {
			echo '<h3 class="slf-section-title">' . esc_html( $s['options_title'] ) . '</h3>';
		}
		foreach ( $products as $i => $p ) {
			$r = self::resolve_product( $p['product'] );
			if ( ! $r ) {
				continue;
			}
			$product = $r[3];
			$key     = self::cart_has(
				array(
					'slcf_step' => $step_id,
					'slcf_pidx' => $i,
				)
			);
			$qty     = $key ? WC()->cart->get_cart_item( $key )['quantity'] : max( 1, absint( $p['qty'] ) );
			$regular = SLCF_Helper::display_price( $product, $product->get_price( 'edit' ) );
			$sale    = ( 'none' !== $p['discount_type'] && '' !== (string) $p['discount_value'] ) ? SLCF_Helper::display_price( $product, SLCF_Helper::discounted_price( $product->get_price( 'edit' ), $p['discount_type'], $p['discount_value'] ) ) : $regular;
			$parent  = wc_get_product( $p['product'] );
			?>
			<label class="slf-option<?php echo $key ? ' is-selected' : ''; ?>">
				<input type="<?php echo esc_attr( $type ); ?>" name="slcf_option<?php echo 'checkbox' === $type ? '[]' : ''; ?>" value="<?php echo esc_attr( $i ); ?>" <?php checked( (bool) $key ); ?> />
				<span class="slf-option-img"><?php echo wp_kses_post( $parent->get_image( 'thumbnail' ) ); ?></span>
				<span class="slf-option-body">
					<span class="slf-option-title"><?php echo esc_html( $parent->get_name() ); ?></span>
					<?php if ( ! empty( $p['subtext'] ) ) : ?>
						<span class="slf-option-sub"><?php echo esc_html( $p['subtext'] ); ?></span>
					<?php endif; ?>
				</span>
				<?php if ( ! empty( $s['options_qty'] ) ) : ?>
					<input class="slf-option-qty" type="number" min="1" step="1" value="<?php echo esc_attr( $qty ); ?>" data-idx="<?php echo esc_attr( $i ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'sl-cart-funnel' ); ?>" />
				<?php endif; ?>
				<span class="slf-option-price">
					<?php if ( $sale < $regular ) : ?>
						<del><?php echo wp_kses_post( wc_price( $regular ) ); ?></del>
					<?php endif; ?>
					<ins><?php echo wp_kses_post( wc_price( $sale ) ); ?></ins>
				</span>
			</label>
			<?php
		}
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Is the bump allowed by its rules?
	 *
	 * @param array $b Bump.
	 * @return bool
	 */
	public static function bump_rules_pass( $b ) {
		if ( ! WC()->cart ) {
			return false;
		}
		$subtotal = 0;
		$ids      = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['slcf_bump'] ) ) {
				continue;
			}
			$subtotal += (float) $item['data']->get_price() * (int) $item['quantity'];
			$ids[]     = (int) $item['product_id'];
			$ids[]     = (int) $item['variation_id'];
		}
		if ( '' !== (string) $b['min_total'] && $subtotal < (float) $b['min_total'] ) {
			return false;
		}
		if ( '' !== (string) $b['max_total'] && $subtotal > (float) $b['max_total'] ) {
			return false;
		}
		$req = array_filter( array_map( 'absint', (array) $b['req_products'] ) );
		if ( $req && ! array_intersect( $req, $ids ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Normalised bumps.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function bumps( $settings ) {
		$out = array();
		foreach ( (array) $settings['bumps'] as $i => $b ) {
			$b = wp_parse_args(
				$b,
				array(
					'enabled'        => 1,
					'product'        => 0,
					'qty'            => 1,
					'discount_type'  => 'none',
					'discount_value' => '',
					'label'          => __( 'Yes, add this to my order!', 'sl-cart-funnel' ),
					'title'          => '',
					'desc'           => '',
					'show_image'     => 1,
					'position'       => 'before_payment',
					'style'          => 'classic',
					'min_total'      => '',
					'max_total'      => '',
					'req_products'   => array(),
					'color'          => '',
				)
			);
			if ( $b['enabled'] && absint( $b['product'] ) ) {
				$out[ $i ] = $b;
			}
		}
		return $out;
	}

	/**
	 * Render bumps for a position.
	 *
	 * @param string $position Position.
	 */
	public static function render_bumps( $position ) {
		$step_id = SLCF_Helper::current_checkout_id();
		if ( ! $step_id || wp_doing_ajax() || ! SLCF_Helper::module( 'order_bumps' ) ) {
			return;
		}
		$s = SLCF_Helper::step_settings( $step_id );
		foreach ( self::bumps( $s ) as $i => $b ) {
			if ( $b['position'] !== $position || ! self::bump_rules_pass( $b ) ) {
				continue;
			}
			$r = self::resolve_product( $b['product'] );
			if ( ! $r ) {
				continue;
			}
			$product = $r[3];
			$display = wc_get_product( $b['product'] );
			$regular = SLCF_Helper::display_price( $product, $product->get_price( 'edit' ) );
			$price   = ( 'none' !== $b['discount_type'] && '' !== (string) $b['discount_value'] ) ? SLCF_Helper::display_price( $product, SLCF_Helper::discounted_price( $product->get_price( 'edit' ), $b['discount_type'], $b['discount_value'] ) ) : $regular;
			$checked = (bool) self::cart_has(
				array(
					'slcf_step' => $step_id,
					'slcf_bump' => $i,
				)
			);
			$title   = $b['title'] ? $b['title'] : $display->get_name();
			$style   = $b['color'] ? ' style="--slf-bump:' . esc_attr( SLCF_Helper::color( $b['color'] ) ) . '"' : '';
			?>
			<div class="slf-bump slf-bump-<?php echo esc_attr( sanitize_html_class( $b['style'] ) ); ?><?php echo $checked ? ' is-checked' : ''; ?>"<?php echo $style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
				<label class="slf-bump-head">
					<input type="checkbox" class="slf-bump-check" data-bump="<?php echo esc_attr( $i ); ?>" <?php checked( $checked ); ?> />
					<span class="slf-bump-arrow" aria-hidden="true">&#10148;</span>
					<span class="slf-bump-label"><?php echo esc_html( $b['label'] ); ?></span>
				</label>
				<div class="slf-bump-body">
					<?php if ( $b['show_image'] ) : ?>
						<div class="slf-bump-img"><?php echo wp_kses_post( $display->get_image( 'thumbnail' ) ); ?></div>
					<?php endif; ?>
					<div class="slf-bump-text">
						<strong class="slf-bump-title"><?php echo esc_html( $title ); ?></strong>
						<span class="slf-bump-price">
							<?php if ( $price < $regular ) : ?>
								<del><?php echo wp_kses_post( wc_price( $regular ) ); ?></del>
							<?php endif; ?>
							<ins><?php echo wp_kses_post( wc_price( $price ) ); ?></ins>
						</span>
						<?php if ( $b['desc'] ) : ?>
							<div class="slf-bump-desc"><?php echo wp_kses_post( wpautop( $b['desc'] ) ); ?></div>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<?php
		}
	}

	/**
	 * Pre-checkout offer modal.
	 */
	public static function pre_offer_modal() {
		$step_id = SLCF_Helper::current_checkout_id();
		if ( ! $step_id ) {
			return;
		}
		$pre = SLCF_Helper::step_settings( $step_id )['pre_offer'];
		if ( ! SLCF_Helper::module( 'pre_offer' ) || empty( $pre['enabled'] ) || ! absint( $pre['product'] ) ) {
			return;
		}
		$r = self::resolve_product( $pre['product'] );
		if ( ! $r ) {
			return;
		}
		$product = $r[3];
		$display = wc_get_product( $pre['product'] );
		$regular = SLCF_Helper::display_price( $product, $product->get_price( 'edit' ) );
		$price   = ( 'none' !== $pre['discount_type'] && '' !== (string) $pre['discount_value'] ) ? SLCF_Helper::display_price( $product, SLCF_Helper::discounted_price( $product->get_price( 'edit' ), $pre['discount_type'], $pre['discount_value'] ) ) : $regular;
		?>
		<div class="slf-modal" id="slf-pre-offer" hidden>
			<div class="slf-modal-box" role="dialog" aria-modal="true" aria-labelledby="slf-pre-title">
				<p class="slf-modal-sub"><?php echo esc_html( $pre['subtitle'] ); ?></p>
				<h2 id="slf-pre-title"><?php echo esc_html( $pre['title'] ); ?></h2>
				<div class="slf-modal-product">
					<div class="slf-modal-img"><?php echo wp_kses_post( $display->get_image( 'woocommerce_thumbnail' ) ); ?></div>
					<div>
						<h3><?php echo esc_html( $display->get_name() ); ?></h3>
						<p class="slf-modal-price">
							<?php if ( $price < $regular ) : ?>
								<del><?php echo wp_kses_post( wc_price( $regular ) ); ?></del>
							<?php endif; ?>
							<ins><?php echo wp_kses_post( wc_price( $price ) ); ?></ins>
						</p>
						<div class="slf-modal-desc"><?php echo wp_kses_post( wpautop( $pre['desc'] ? $pre['desc'] : $display->get_short_description() ) ); ?></div>
					</div>
				</div>
				<button type="button" class="slf-button slf-pre-accept"><?php echo esc_html( $pre['accept'] ); ?></button>
				<button type="button" class="slf-link slf-pre-reject"><?php echo esc_html( $pre['reject'] ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Common AJAX checks.
	 *
	 * @return array [step_id, settings]
	 */
	private static function ajax_start() {
		check_ajax_referer( 'slcf_checkout', 'nonce' );
		$step_id = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		if ( ! $step_id || 'checkout' !== SLCF_Helper::step_type( $step_id ) || ! WC()->cart ) {
			wp_send_json_error();
		}
		return array( $step_id, SLCF_Helper::step_settings( $step_id ) );
	}

	/**
	 * Toggle an order bump.
	 */
	public static function ajax_toggle_bump() {
		list( $step_id, $s ) = self::ajax_start();
		$idx   = isset( $_POST['bump'] ) ? absint( $_POST['bump'] ) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in ajax_start.
		$on    = ! empty( $_POST['checked'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$bumps = self::bumps( $s );
		if ( ! SLCF_Helper::module( 'order_bumps' ) || ! isset( $bumps[ $idx ] ) ) {
			wp_send_json_error();
		}
		$b   = $bumps[ $idx ];
		$key = self::cart_has(
			array(
				'slcf_step' => $step_id,
				'slcf_bump' => $idx,
			)
		);
		if ( $on && ! $key && self::bump_rules_pass( $b ) ) {
			self::add_to_cart(
				$b['product'],
				$b['qty'],
				$b['discount_type'],
				$b['discount_value'],
				array(
					'slcf_step' => $step_id,
					'slcf_bump' => $idx,
				)
			);
		} elseif ( ! $on && $key ) {
			WC()->cart->remove_cart_item( $key );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success();
	}

	/**
	 * Product options change.
	 */
	public static function ajax_update_option() {
		list( $step_id, $s ) = self::ajax_start();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in ajax_start.
		$idx = isset( $_POST['idx'] ) ? absint( $_POST['idx'] ) : -1;
		$op  = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : '';
		$qty = isset( $_POST['qty'] ) ? max( 1, absint( $_POST['qty'] ) ) : 1;
		// phpcs:enable
		$products = self::step_products( $s );
		if ( ! isset( $products[ $idx ] ) ) {
			wp_send_json_error();
		}
		$p   = $products[ $idx ];
		$key = self::cart_has(
			array(
				'slcf_step' => $step_id,
				'slcf_pidx' => $idx,
			)
		);
		$data = array(
			'slcf_step' => $step_id,
			'slcf_pidx' => $idx,
		);
		if ( 'select' === $op ) {
			// Single choice: remove other step products.
			foreach ( WC()->cart->get_cart() as $k => $item ) {
				if ( isset( $item['slcf_pidx'] ) && (int) $item['slcf_step'] === $step_id && (int) $item['slcf_pidx'] !== $idx ) {
					WC()->cart->remove_cart_item( $k );
				}
			}
			if ( ! $key ) {
				self::add_to_cart( $p['product'], ! empty( $s['options_qty'] ) ? $qty : $p['qty'], $p['discount_type'], $p['discount_value'], $data );
			}
		} elseif ( 'add' === $op && ! $key ) {
			self::add_to_cart( $p['product'], ! empty( $s['options_qty'] ) ? $qty : $p['qty'], $p['discount_type'], $p['discount_value'], $data );
		} elseif ( 'remove' === $op && $key ) {
			$count = 0;
			foreach ( WC()->cart->get_cart() as $item ) {
				if ( isset( $item['slcf_pidx'] ) ) {
					++$count;
				}
			}
			if ( $count > 1 ) {
				WC()->cart->remove_cart_item( $key );
			}
		} elseif ( 'qty' === $op && $key && ! empty( $s['options_qty'] ) ) {
			WC()->cart->set_quantity( $key, $qty );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success( array( 'html' => self::product_options_html( $step_id ) ) );
	}

	/**
	 * Accept the pre-checkout offer.
	 */
	public static function ajax_pre_offer() {
		list( $step_id, $s ) = self::ajax_start();
		$pre = $s['pre_offer'];
		if ( ! SLCF_Helper::module( 'pre_offer' ) || empty( $pre['enabled'] ) || ! absint( $pre['product'] ) ) {
			wp_send_json_error();
		}
		if ( ! self::cart_has( array( 'slcf_pre' => 1 ) ) ) {
			self::add_to_cart(
				$pre['product'],
				$pre['qty'],
				$pre['discount_type'],
				$pre['discount_value'],
				array(
					'slcf_step' => $step_id,
					'slcf_pre'  => 1,
				)
			);
		}
		WC()->cart->calculate_totals();
		wp_send_json_success();
	}
}
