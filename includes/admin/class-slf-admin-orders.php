<?php
/**
 * Admin: Orders & Shipping settings, order box, order list column and bulk actions.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Orders admin.
 */
class SLCF_Admin_Orders {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_slcf_save_orders', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_slcf_order_action', array( __CLASS__, 'order_action' ) );
		add_action( 'admin_post_slcf_sr_test', array( __CLASS__, 'test_connection' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_manual' ), 50 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		// Order list (HPOS and classic).
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk' ), 10, 3 );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'slcf-dashboard', __( 'Orders & Shipping', 'sl-cart-funnel' ), __( 'Orders & Shipping', 'sl-cart-funnel' ), 'manage_woocommerce', 'slcf-orders', array( __CLASS__, 'page' ) );
	}

	/**
	 * Media library on our page.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'slcf-orders' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Notices from our actions.
	 */
	public static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$orders = $screen && in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ), true );
		if ( empty( $_GET['slcf_note'] ) || ! ( $orders || SLCF_Admin::is_our_screen() ) ) {
			return;
		}
		$text = sanitize_text_field( wp_unslash( $_GET['slcf_note'] ) );
		$type = ! empty( $_GET['slcf_err'] ) ? 'error' : 'success';
		// phpcs:enable
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Redirect back with a notice.
	 *
	 * @param string $url   URL.
	 * @param string $text  Text.
	 * @param bool   $error Error.
	 */
	private static function back( $url, $text, $error = false ) {
		$url = remove_query_arg( array( 'slcf_note', 'slcf_err', 'slcf_msg' ), $url );
		$url = add_query_arg( 'slcf_note', rawurlencode( $text ), $url );
		if ( $error ) {
			$url = add_query_arg( 'slcf_err', 1, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/* -----------------------------------------------------------------
	 * Settings page
	 * -------------------------------------------------------------- */

	/**
	 * Row.
	 *
	 * @param string $label Label.
	 * @param string $field Field HTML (escaped).
	 * @param string $help  Help.
	 */
	private static function row( $label, $field, $help = '' ) {
		echo '<div class="slf-row"><div class="slf-row-label">' . esc_html( $label ) . '</div><div class="slf-row-field">' . $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by callers.
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Toggle.
	 *
	 * @param string $name    Name.
	 * @param bool   $checked Checked.
	 * @return string
	 */
	private static function toggle( $name, $checked ) {
		return '<label class="slf-toggle"><input type="hidden" name="' . esc_attr( $name ) . '" value="0" /><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $checked, true, false ) . ' /><span class="slf-toggle-ui" aria-hidden="true"></span></label>';
	}

	/**
	 * Text input.
	 *
	 * @param string $name  Name.
	 * @param string $value Value.
	 * @param string $type  Type.
	 * @param string $extra Extra attributes.
	 * @return string
	 */
	private static function input( $name, $value, $type = 'text', $extra = '' ) {
		return '<input type="' . esc_attr( $type ) . '" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . $extra . ' />';
	}

	/**
	 * Page.
	 */
	public static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'cod';
		$tabs = array(
			'cod'      => __( 'Cash on Delivery', 'sl-cart-funnel' ),
			'invoices' => __( 'Invoices & Labels', 'sl-cart-funnel' ),
			'shipping' => __( 'Shipping & Tracking', 'sl-cart-funnel' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'cod';
		}
		echo '<div class="wrap slf-wrap">';
		if ( class_exists( 'SLCF_Admin' ) ) {
			SLCF_Admin::header( 'slcf-orders' );
		}
		echo '<h1 class="slf-h1">' . esc_html__( 'Orders & Shipping', 'sl-cart-funnel' ) . '</h1><nav class="slf-subtabs">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="' . ( $k === $tab ? 'is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=slcf-orders&tab=' . $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div class="slf-card">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="slf-settings-form">';
		wp_nonce_field( 'slcf_save_orders' );
		echo '<input type="hidden" name="action" value="slcf_save_orders" /><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '<p class="slf-save-bar"><button class="button button-primary button-large">' . esc_html__( 'Save changes', 'sl-cart-funnel' ) . '</button></p></form></div></div>';
	}

	/**
	 * COD tab.
	 */
	private static function tab_cod() {
		$s    = SLCF_COD_Advance::settings();
		$get  = function ( $k, $d = '' ) use ( $s ) {
			return isset( $s[ $k ] ) ? $s[ $k ] : $d;
		};
		$keys = SLCF_COD_Advance::rzp_keys();
		$via  = SLCF_COD_Advance::via();
		$online = SLCF_COD_Advance::online_gateways();
		$seller = get_option( 'slcf_seller_email', get_option( 'admin_email' ) );
		echo '<p>' . esc_html__( 'Cash on Delivery with an optional advance: the customer pays a small part online to confirm the order and the rest in cash or UPI on delivery. Prepaid orders still get the prepaid discount from Settings > Boosters.', 'sl-cart-funnel' ) . '</p>';
		echo '<h3>' . esc_html__( 'Seller notifications', 'sl-cart-funnel' ) . '</h3>';
		self::row( __( 'Backend email (buyer never sees this)', 'sl-cart-funnel' ), self::input( 'cod[seller_email]', $seller, 'email', 'autocomplete="off"' ), __( 'New orders, cancelled/failed orders and recovered-cart alerts are sent here. Customers only ever see your store email as the sender; this address stays private.', 'sl-cart-funnel' ) );
		if ( 'razorpay' === $via && ! $keys ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Razorpay keys were not found. Set up the Razorpay plugin first, or collect the advance with any online payment method, otherwise COD works without an advance.', 'sl-cart-funnel' ) . '</p></div>';
		}
		if ( 'gateway' === $via && ! $online ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No online payment method is enabled in WooCommerce. Enable one (Cashfree, Razorpay, PhonePe, CCAvenue...), otherwise COD works without an advance.', 'sl-cart-funnel' ) . '</p></div>';
		}
		self::row( __( 'Cash on Delivery', 'sl-cart-funnel' ), self::toggle( 'cod[enabled]', 'yes' === $get( 'enabled', 'no' ) ), __( 'Show Cash on Delivery at checkout.', 'sl-cart-funnel' ) );
		self::row( __( 'Title at checkout', 'sl-cart-funnel' ), self::input( 'cod[title]', $get( 'title', __( 'Cash on delivery', 'sl-cart-funnel' ) ) ) );
		self::row( __( 'Description', 'sl-cart-funnel' ), '<textarea class="large-text" rows="2" name="cod[description]">' . esc_textarea( $get( 'description', '' ) ) . '</textarea>', __( 'The pay-now / pay-on-delivery split is added below this text automatically.', 'sl-cart-funnel' ) );
		self::row( __( 'Ask for an advance', 'sl-cart-funnel' ), self::toggle( 'cod[slcf_advance]', 'yes' === $get( 'slcf_advance', 'no' ) ), __( 'Recommended: it cuts fake and refused COD orders.', 'sl-cart-funnel' ) );
		self::row(
			__( 'Collect the advance with', 'sl-cart-funnel' ),
			'<select name="cod[slcf_advance_via]"><option value="gateway" ' . selected( $via, 'gateway', false ) . '>' . esc_html__( 'Any online payment method on the store', 'sl-cart-funnel' ) . '</option><option value="razorpay" ' . selected( $via, 'razorpay', false ) . '>' . esc_html__( 'Razorpay popup (older)', 'sl-cart-funnel' ) . '</option></select>',
			$online ? sprintf( /* translators: %s: gateways */ __( 'Works with any payment gateway plugin, no extra setup. Enabled now: %s', 'sl-cart-funnel' ), implode( ', ', $online ) ) : __( 'Works with any payment gateway plugin (Cashfree, Razorpay, PhonePe, CCAvenue...), no extra setup.', 'sl-cart-funnel' )
		);
		$type = $get( 'slcf_advance_type', 'fixed' );
		self::row(
			__( 'Advance', 'sl-cart-funnel' ),
			'<input type="number" min="0" step="1" style="width:110px" name="cod[slcf_advance_amount]" value="' . esc_attr( $get( 'slcf_advance_amount', '100' ) ) . '" /> <select name="cod[slcf_advance_type]"><option value="fixed" ' . selected( $type, 'fixed', false ) . '>' . esc_html( get_woocommerce_currency_symbol() ) . ' ' . esc_html__( 'fixed amount', 'sl-cart-funnel' ) . '</option><option value="percent" ' . selected( $type, 'percent', false ) . '>' . esc_html__( '% of the order total', 'sl-cart-funnel' ) . '</option></select>',
			__( 'For example 100 fixed: the customer pays ₹100 now and the rest on delivery. If the order total is lower, the full amount is asked online.', 'sl-cart-funnel' )
		);
		self::row( __( 'Instructions', 'sl-cart-funnel' ), '<textarea class="large-text" rows="2" name="cod[instructions]">' . esc_textarea( $get( 'instructions', '' ) ) . '</textarea>', __( 'Shown on the thank you page and in order emails.', 'sl-cart-funnel' ) );
		self::row( __( 'Advance policy (non-refundable notice)', 'sl-cart-funnel' ), '<textarea class="large-text" rows="4" name="cod[slcf_advance_policy]">' . esc_textarea( $get( 'slcf_advance_policy', SLCF_COD_Advance::policy_text() ) ) . '</textarea>', __( 'Shown before payment, on the thank you page and in emails. Keep it clear and fair - disclosing it up front is what makes a non-refundable advance enforceable. Leave as-is for the recommended wording.', 'sl-cart-funnel' ) );
	}

	/**
	 * Invoices tab.
	 */
	private static function tab_invoices() {
		$s     = SLCF_Documents::settings();
		$logo  = SLCF_Documents::logo_url();
		$ready = SLCF_Documents::load_pdf();
		if ( ! $ready ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The PDF engine is missing from the plugin folder (vendor/pdf).', 'sl-cart-funnel' ) . '</p></div>';
		}
		$last = wc_get_orders(
			array(
				'limit'  => 1,
				'status' => array_keys( wc_get_order_statuses() ),
				'return' => 'ids',
			)
		);
		if ( $last ) {
			echo '<p><strong>' . esc_html__( 'Preview with your latest order:', 'sl-cart-funnel' ) . '</strong> <a class="button" target="_blank" href="' . esc_url( SLCF_Documents::url( 'invoice', $last[0] ) ) . '">' . esc_html__( 'Invoice', 'sl-cart-funnel' ) . '</a> <a class="button" target="_blank" href="' . esc_url( SLCF_Documents::url( 'slip', $last[0] ) ) . '">' . esc_html__( 'Packing slip / label', 'sl-cart-funnel' ) . '</a></p>';
		}
		self::row( __( 'PDF invoices', 'sl-cart-funnel' ), self::toggle( 'docs[enabled]', $s['enabled'] ) );
		self::row( __( 'Business name', 'sl-cart-funnel' ), self::input( 'docs[name]', $s['name'] ) );
		self::row(
			__( 'Logo', 'sl-cart-funnel' ),
			'<input type="hidden" name="docs[logo_id]" id="slf-logo-id" value="' . esc_attr( $s['logo_id'] ) . '" /><img id="slf-logo-img" src="' . esc_url( $logo ) . '" style="max-height:60px;' . ( $logo ? '' : 'display:none;' ) . 'margin:0 12px 0 0;vertical-align:middle" /> <button type="button" class="button" id="slf-logo-pick">' . esc_html__( 'Choose logo', 'sl-cart-funnel' ) . '</button> <button type="button" class="button-link" id="slf-logo-remove">' . esc_html__( 'Remove', 'sl-cart-funnel' ) . '</button>',
			__( 'PNG or JPG. A wide logo on a white background looks best.', 'sl-cart-funnel' ) . ( ! SLCF_Documents::logo_is_custom() && $logo ? ' ' . __( 'No logo chosen, so your site logo is used.', 'sl-cart-funnel' ) : ( ! $logo ? ' ' . __( 'No logo found: the business name is printed instead.', 'sl-cart-funnel' ) : '' ) )
		);
		self::row( __( 'Address', 'sl-cart-funnel' ), '<textarea class="large-text" rows="3" name="docs[address]">' . esc_textarea( $s['address'] ) . '</textarea>' );
		self::row( __( 'Phone', 'sl-cart-funnel' ), self::input( 'docs[phone]', $s['phone'] ) );
		self::row( __( 'Email', 'sl-cart-funnel' ), self::input( 'docs[email]', $s['email'], 'email' ) );
		self::row( __( 'GSTIN', 'sl-cart-funnel' ), self::input( 'docs[gstin]', $s['gstin'] ), __( 'When filled, the document is titled "Tax Invoice".', 'sl-cart-funnel' ) );
		self::row( __( 'Brand colour', 'sl-cart-funnel' ), '<input type="text" class="slf-color" name="docs[color]" value="' . esc_attr( $s['color'] ) . '" />' );
		self::row(
			__( 'Invoice number', 'sl-cart-funnel' ),
			'<input type="text" style="width:110px" name="docs[prefix]" value="' . esc_attr( $s['prefix'] ) . '" placeholder="' . esc_attr__( 'Prefix', 'sl-cart-funnel' ) . '" /> <input type="number" min="1" style="width:110px" name="docs[next]" value="' . esc_attr( SLCF_Documents::next_number() ) . '" title="' . esc_attr__( 'Next number', 'sl-cart-funnel' ) . '" /> <input type="text" style="width:90px" name="docs[suffix]" value="' . esc_attr( $s['suffix'] ) . '" placeholder="' . esc_attr__( 'Suffix', 'sl-cart-funnel' ) . '" /> <label>' . esc_html__( 'Digits', 'sl-cart-funnel' ) . ' <input type="number" min="0" max="10" style="width:70px" name="docs[padding]" value="' . esc_attr( $s['padding'] ) . '" /></label>',
			/* translators: %s: example */
			sprintf( __( 'Prefix, next number, suffix. You can use {year}, {yy} and {month}. Next invoice: %s', 'sl-cart-funnel' ), '<code>' . esc_html( SLCF_Documents::format_number( SLCF_Documents::next_number() ) ) . '</code>' )
		);
		$emails = array(
			'customer_processing_order' => __( 'Order confirmed (processing)', 'sl-cart-funnel' ),
			'customer_completed_order'  => __( 'Order delivered (completed)', 'sl-cart-funnel' ),
			'customer_invoice'          => __( 'Order details sent by you', 'sl-cart-funnel' ),
			'customer_on_hold_order'    => __( 'Order on hold', 'sl-cart-funnel' ),
			'new_order'                 => __( 'New order (to you)', 'sl-cart-funnel' ),
		);
		$f = '';
		foreach ( $emails as $id => $label ) {
			$f .= '<label style="display:block;margin:0 0 6px"><input type="checkbox" name="docs[attach][]" value="' . esc_attr( $id ) . '" ' . checked( in_array( $id, (array) $s['attach'], true ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		self::row( __( 'Attach invoice to', 'sl-cart-funnel' ), $f );
		self::row( __( 'Customers can download', 'sl-cart-funnel' ), self::toggle( 'docs[my_account]', $s['my_account'] ), __( 'Invoice button on the thank you page and in My Account.', 'sl-cart-funnel' ) );
		self::row( __( 'Show SKU', 'sl-cart-funnel' ), self::toggle( 'docs[show_sku]', $s['show_sku'] ) );
		self::row( __( 'Terms & notes', 'sl-cart-funnel' ), '<textarea class="large-text" rows="3" name="docs[notes]">' . esc_textarea( $s['notes'] ) . '</textarea>', __( 'Printed on every invoice, for example your return policy.', 'sl-cart-funnel' ) );
		self::row( __( 'Footer line', 'sl-cart-funnel' ), self::input( 'docs[footer]', $s['footer'] ), __( 'Leave empty for "This is a computer-generated invoice…".', 'sl-cart-funnel' ) );
		self::row( __( 'Label size', 'sl-cart-funnel' ), '<select name="docs[label_size]"><option value="4x6" ' . selected( $s['label_size'], '4x6', false ) . '>' . esc_html__( '4 x 6 inch shipping label (thermal printer)', 'sl-cart-funnel' ) . '</option><option value="a4" ' . selected( $s['label_size'], 'a4', false ) . '>' . esc_html__( 'A4 packing slip', 'sl-cart-funnel' ) . '</option></select>', __( 'Shows "COD: collect ₹X" (after the advance) or "Prepaid" in large print.', 'sl-cart-funnel' ) );
		self::row( __( 'Prices on A4 slip', 'sl-cart-funnel' ), self::toggle( 'docs[slip_prices]', $s['slip_prices'] ) );
		?>
		<?php ob_start(); ?>
		jQuery(function($){
			if ($.fn.wpColorPicker) { $('.slf-color').wpColorPicker(); }
			var frame;
			$('#slf-logo-pick').on('click', function(e){
				e.preventDefault();
				if (!frame) {
					frame = wp.media({ title: 'Logo', multiple: false, library: { type: 'image' } });
					frame.on('select', function(){
						var a = frame.state().get('selection').first().toJSON();
						$('#slf-logo-id').val(a.id);
						$('#slf-logo-img').attr('src', (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url)).show();
					});
				}
				frame.open();
			});
			$('#slf-logo-remove').on('click', function(e){ e.preventDefault(); $('#slf-logo-id').val(''); $('#slf-logo-img').hide(); });
		});
		<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
		<?php
	}

	/**
	 * Shipping tab.
	 */
	private static function tab_shipping() {
		$s     = SLCF_Shipping::settings();
		$track = absint( $s['track_page'] ) ? get_permalink( absint( $s['track_page'] ) ) : '';
		echo '<p>' . esc_html__( 'Ship with Shiprocket (and through it Delhivery, Xpressbees, Ekart, Blue Dart, DTDC and 20+ other couriers) or with any courier by hand. Order statuses update themselves, customers get emails from your store and track the order on your website. Shiprocket is never shown to the customer.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'Shipping & tracking', 'sl-cart-funnel' ), self::toggle( 'ship[enabled]', $s['enabled'] ), __( 'Turn off if you only sell digital products. Orders with only digital or virtual products (courses, ebooks, downloads) never get tracking, shipments or shipping emails, even when this is on.', 'sl-cart-funnel' ) );
		$p = $s['provider'];
		self::row( __( 'Shipping with', 'sl-cart-funnel' ), '<label style="margin-right:18px"><input type="radio" name="ship[provider]" value="shiprocket" ' . checked( $p, 'shiprocket', false ) . ' /> Shiprocket</label><label><input type="radio" name="ship[provider]" value="manual" ' . checked( $p, 'manual', false ) . ' /> ' . esc_html__( 'Any courier (I add the tracking ID myself)', 'sl-cart-funnel' ) . '</label>' );
		echo '<h3>Shiprocket</h3>';
		$status = '';
		if ( SLCF_Shipping::sr_ready() ) {
			$status = get_transient( 'slcf_sr_token' ) ? '<span style="color:#15803d">&#9679; ' . esc_html__( 'Connected', 'sl-cart-funnel' ) . '</span>' : '<span style="color:#92400e">&#9679; ' . esc_html__( 'Details saved, not tested yet', 'sl-cart-funnel' ) . '</span>';
			$status .= ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slcf_sr_test' ), 'slcf_sr_test' ) ) . '">' . esc_html__( 'Test connection', 'sl-cart-funnel' ) . '</a>';
		}
		self::row( __( 'API user email', 'sl-cart-funnel' ), self::input( 'ship[sr_email]', $s['sr_email'], 'email', 'autocomplete="off"' ) . ( $status ? '<p>' . $status . '</p>' : '' ), __( 'In Shiprocket: Settings > API > Configure > Create an API user (use a different email from your Shiprocket login).', 'sl-cart-funnel' ) );
		self::row( __( 'API user password', 'sl-cart-funnel' ), '<input type="password" class="regular-text" name="ship[sr_password]" value="" autocomplete="new-password" placeholder="' . esc_attr( $s['sr_password'] ? __( 'Saved. Type to change.', 'sl-cart-funnel' ) : '' ) . '" />' );
		self::row( __( 'Pickup location name', 'sl-cart-funnel' ), self::input( 'ship[sr_pickup]', $s['sr_pickup'] ), __( 'Exactly as in Shiprocket > Settings > Pickup addresses (for example "Primary").', 'sl-cart-funnel' ) );
		self::row( __( 'Send new orders automatically', 'sl-cart-funnel' ), self::toggle( 'ship[sr_auto]', $s['sr_auto'] ), __( 'Confirmed orders (paid, or COD with the advance paid) go to Shiprocket on their own.', 'sl-cart-funnel' ) );
		self::row( __( 'Also book courier & pickup', 'sl-cart-funnel' ), self::toggle( 'ship[sr_auto_awb]', $s['sr_auto_awb'] ), __( 'Assigns the recommended courier, schedules the pickup and creates the label. Uses your Shiprocket wallet.', 'sl-cart-funnel' ) );
		self::row( __( 'Default parcel', 'sl-cart-funnel' ), '<input type="number" step="0.01" min="0.01" style="width:90px" name="ship[weight]" value="' . esc_attr( $s['weight'] ) . '" /> kg &nbsp; <input type="number" min="1" style="width:70px" name="ship[length]" value="' . esc_attr( $s['length'] ) . '" /> × <input type="number" min="1" style="width:70px" name="ship[breadth]" value="' . esc_attr( $s['breadth'] ) . '" /> × <input type="number" min="1" style="width:70px" name="ship[height]" value="' . esc_attr( $s['height'] ) . '" /> cm', __( 'Used when products have no weight.', 'sl-cart-funnel' ) );
		self::row(
			__( 'Live updates (webhook)', 'sl-cart-funnel' ),
			'<input type="text" class="large-text code" readonly onfocus="this.select()" value="' . esc_attr( SLCF_Shipping::webhook_url() ) . '" /><p style="margin:8px 0 4px">' . esc_html__( 'Token', 'sl-cart-funnel' ) . '</p><input type="text" class="regular-text code" readonly onfocus="this.select()" value="' . esc_attr( $s['token'] ) . '" />',
			__( 'In Shiprocket: Settings > API > Webhooks, paste this URL and token. Without it, tracking still updates every hour.', 'sl-cart-funnel' )
		);
		echo '<h3>' . esc_html__( 'Customer tracking', 'sl-cart-funnel' ) . '</h3>';
		self::row( __( 'Tracking page', 'sl-cart-funnel' ), $track ? '<a href="' . esc_url( $track ) . '" target="_blank">' . esc_html( $track ) . '</a>' : esc_html__( 'Created automatically.', 'sl-cart-funnel' ), __( 'Shortcode: [slcf_track_order]. Links in emails and My Account open this page.', 'sl-cart-funnel' ) );
		self::row( __( 'Show courier name', 'sl-cart-funnel' ), self::toggle( 'ship[show_courier]', $s['show_courier'] ), __( 'For example "Delivery partner: Delhivery". Shiprocket itself is never shown.', 'sl-cart-funnel' ) );
		self::row( __( 'Hourly tracking refresh', 'sl-cart-funnel' ), self::toggle( 'ship[poll]', $s['poll'] ) );
	}

	/**
	 * Save settings.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_save_orders' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : 'cod';
		if ( 'cod' === $tab ) {
			$in = isset( $_POST['cod'] ) ? (array) wp_unslash( $_POST['cod'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$s  = SLCF_COD_Advance::settings();
			$s['enabled']            = ! empty( $in['enabled'] ) ? 'yes' : 'no';
			$s['title']              = sanitize_text_field( isset( $in['title'] ) ? $in['title'] : '' );
			$s['description']        = sanitize_textarea_field( isset( $in['description'] ) ? $in['description'] : '' );
			$s['instructions']       = sanitize_textarea_field( isset( $in['instructions'] ) ? $in['instructions'] : '' );
			$s['slcf_advance']        = ! empty( $in['slcf_advance'] ) ? 'yes' : 'no';
			$s['slcf_advance_type']   = isset( $in['slcf_advance_type'] ) && 'percent' === $in['slcf_advance_type'] ? 'percent' : 'fixed';
			$s['slcf_advance_via']    = isset( $in['slcf_advance_via'] ) && 'razorpay' === $in['slcf_advance_via'] ? 'razorpay' : 'gateway';
			$s['slcf_advance_amount'] = (string) max( 0, (float) ( isset( $in['slcf_advance_amount'] ) ? $in['slcf_advance_amount'] : 0 ) );
			$s['slcf_advance_policy'] = sanitize_textarea_field( isset( $in['slcf_advance_policy'] ) ? $in['slcf_advance_policy'] : '' );
			if ( ! isset( $s['enable_for_methods'] ) ) {
				$s['enable_for_methods'] = array();
			}
			// COD makes no sense for carts with only digital products.
			$s['enable_for_virtual'] = 'no';
			update_option( 'woocommerce_cod_settings', $s );
			if ( isset( $in['seller_email'] ) ) {
				$seller = sanitize_email( $in['seller_email'] );
				if ( $seller && is_email( $seller ) ) {
					update_option( 'slcf_seller_email', $seller );
					foreach ( array( 'woocommerce_new_order_settings', 'woocommerce_cancelled_order_settings', 'woocommerce_failed_order_settings' ) as $opt ) {
						$eo = get_option( $opt, array() );
						if ( is_array( $eo ) ) {
							$eo['recipient'] = $seller;
							update_option( $opt, $eo );
						}
					}
				}
			}
		} elseif ( 'invoices' === $tab ) {
			$in    = isset( $_POST['docs'] ) ? (array) wp_unslash( $_POST['docs'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$s     = SLCF_Documents::settings();
			$color = sanitize_hex_color( isset( $in['color'] ) ? $in['color'] : '' );
			$allow = array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_on_hold_order', 'new_order' );
			$s     = array_merge(
				$s,
				array(
					'enabled'     => ! empty( $in['enabled'] ) ? 1 : 0,
					'name'        => sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' ),
					'logo_id'     => absint( isset( $in['logo_id'] ) ? $in['logo_id'] : 0 ),
					'address'     => sanitize_textarea_field( isset( $in['address'] ) ? $in['address'] : '' ),
					'phone'       => sanitize_text_field( isset( $in['phone'] ) ? $in['phone'] : '' ),
					'email'       => sanitize_email( isset( $in['email'] ) ? $in['email'] : '' ),
					'gstin'       => strtoupper( sanitize_text_field( isset( $in['gstin'] ) ? $in['gstin'] : '' ) ),
					'color'       => $color ? $color : '#111827',
					'prefix'      => sanitize_text_field( isset( $in['prefix'] ) ? $in['prefix'] : '' ),
					'suffix'      => sanitize_text_field( isset( $in['suffix'] ) ? $in['suffix'] : '' ),
					'padding'     => min( 10, absint( isset( $in['padding'] ) ? $in['padding'] : 0 ) ),
					'attach'      => array_values( array_intersect( $allow, array_map( 'sanitize_key', isset( $in['attach'] ) ? (array) $in['attach'] : array() ) ) ),
					'my_account'  => ! empty( $in['my_account'] ) ? 1 : 0,
					'show_sku'    => ! empty( $in['show_sku'] ) ? 1 : 0,
					'notes'       => sanitize_textarea_field( isset( $in['notes'] ) ? $in['notes'] : '' ),
					'footer'      => sanitize_text_field( isset( $in['footer'] ) ? $in['footer'] : '' ),
					'label_size'  => isset( $in['label_size'] ) && 'a4' === $in['label_size'] ? 'a4' : '4x6',
					'slip_prices' => ! empty( $in['slip_prices'] ) ? 1 : 0,
				)
			);
			SLCF_Documents::save( $s );
			if ( ! empty( $in['next'] ) && absint( $in['next'] ) !== SLCF_Documents::next_number() ) {
				SLCF_Documents::set_next_number( absint( $in['next'] ) );
			}
		} else {
			$in = isset( $_POST['ship'] ) ? (array) wp_unslash( $_POST['ship'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$s  = SLCF_Shipping::settings();
			$s  = array_merge(
				$s,
				array(
					'enabled'      => ! empty( $in['enabled'] ) ? 1 : 0,
					'provider'     => isset( $in['provider'] ) && 'manual' === $in['provider'] ? 'manual' : 'shiprocket',
					'sr_email'     => sanitize_email( isset( $in['sr_email'] ) ? $in['sr_email'] : '' ),
					'sr_pickup'    => sanitize_text_field( isset( $in['sr_pickup'] ) ? $in['sr_pickup'] : '' ),
					'sr_auto'      => ! empty( $in['sr_auto'] ) ? 1 : 0,
					'sr_auto_awb'  => ! empty( $in['sr_auto_awb'] ) ? 1 : 0,
					'weight'       => max( 0.01, (float) ( isset( $in['weight'] ) ? $in['weight'] : 0.3 ) ),
					'length'       => max( 1, (float) ( isset( $in['length'] ) ? $in['length'] : 15 ) ),
					'breadth'      => max( 1, (float) ( isset( $in['breadth'] ) ? $in['breadth'] : 12 ) ),
					'height'       => max( 1, (float) ( isset( $in['height'] ) ? $in['height'] : 5 ) ),
					'show_courier' => ! empty( $in['show_courier'] ) ? 1 : 0,
					'poll'         => ! empty( $in['poll'] ) ? 1 : 0,
				)
			);
			if ( isset( $in['sr_password'] ) && '' !== $in['sr_password'] ) {
				$s['sr_password'] = (string) $in['sr_password'];
			}
			SLCF_Shipping::save( $s );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=slcf-orders&tab=' . $tab . '&slcf_msg=saved' ) );
		exit;
	}

	/**
	 * Test the Shiprocket login.
	 */
	public static function test_connection() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_sr_test' );
		$url = admin_url( 'admin.php?page=slcf-orders&tab=shipping' );
		$t   = SLCF_Shipping::sr_token( true );
		if ( is_wp_error( $t ) ) {
			/* translators: %s: error */
			self::back( $url, sprintf( __( 'Shiprocket: %s', 'sl-cart-funnel' ), $t->get_error_message() ), true );
		}
		$pick = SLCF_Shipping::sr( 'GET', 'settings/company/pickup' );
		$msg  = __( 'Shiprocket connected.', 'sl-cart-funnel' );
		if ( ! is_wp_error( $pick ) && ! empty( $pick['data']['shipping_address'] ) ) {
			$names = wp_list_pluck( $pick['data']['shipping_address'], 'pickup_location' );
			/* translators: %s: names */
			$msg .= ' ' . sprintf( __( 'Pickup locations: %s', 'sl-cart-funnel' ), implode( ', ', $names ) );
		}
		self::back( $url, $msg );
	}

	/* -----------------------------------------------------------------
	 * Order screen box
	 * -------------------------------------------------------------- */

	/**
	 * Add the box.
	 */
	public static function meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'slf-order-box', __( 'Invoice, COD & Shipping', 'sl-cart-funnel' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * Action link.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $do    Action.
	 * @return string
	 */
	private static function action_url( $order, $do ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=slcf_order_action&do=' . $do . '&order_id=' . $order->get_id() ), 'slcf_order_action_' . $order->get_id() );
	}

	/**
	 * Render the box.
	 *
	 * @param WP_Post|WC_Order $object Post or order.
	 */
	public static function render_box( $object ) {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order ) {
			return;
		}
		$num = SLCF_Documents::invoice_number( $order, false );
		echo '<p style="margin-top:0"><strong>' . esc_html__( 'Invoice', 'sl-cart-funnel' ) . ':</strong> ' . ( $num ? esc_html( $num ) . ' <span style="color:#6b7280">(' . esc_html( date_i18n( get_option( 'date_format' ), SLCF_Documents::invoice_date( $order ) ) ) . ')</span>' : esc_html__( 'created when the order is confirmed', 'sl-cart-funnel' ) ) . '</p>';
		echo '<p><a class="button" target="_blank" href="' . esc_url( SLCF_Documents::url( 'invoice', $order->get_id() ) ) . '">' . esc_html__( 'Invoice PDF', 'sl-cart-funnel' ) . '</a> <a class="button" target="_blank" href="' . esc_url( SLCF_Documents::url( 'slip', $order->get_id() ) ) . '">' . esc_html__( 'Label / slip', 'sl-cart-funnel' ) . '</a></p>';

		$a = SLCF_COD_Advance::amounts( $order );
		if ( $a ) {
			$cur = array( 'currency' => $order->get_currency() );
			echo '<hr><p style="margin:8px 0 4px"><strong>' . esc_html__( 'Cash on Delivery', 'sl-cart-funnel' ) . '</strong></p><p style="margin:0">';
			if ( $a['paid'] > 0 ) {
				echo esc_html__( 'Advance paid online:', 'sl-cart-funnel' ) . ' ' . wp_kses_post( wc_price( $a['paid'], $cur ) ) . '<br>';
			} elseif ( $a['due'] > 0 ) {
				echo '<span style="color:#b45309">' . esc_html__( 'Advance not paid yet:', 'sl-cart-funnel' ) . ' ' . wp_kses_post( wc_price( $a['due'], $cur ) ) . '</span><br>';
			}
			echo ( $a['collected'] ? esc_html__( 'Collected on delivery:', 'sl-cart-funnel' ) : esc_html__( 'To collect on delivery:', 'sl-cart-funnel' ) ) . ' <strong>' . wp_kses_post( wc_price( $a['balance'], $cur ) ) . '</strong></p>';
		}

		echo '<hr><p style="margin:8px 0 4px"><strong>' . esc_html__( 'Shipping', 'sl-cart-funnel' ) . '</strong></p>';
		if ( ! SLCF_Shipping::needs_shipping( $order ) ) {
			echo '<p style="margin:0">' . esc_html__( 'Digital order: nothing to ship or track.', 'sl-cart-funnel' ) . '</p>';
			return;
		}
		if ( ! SLCF_Shipping::active() ) {
			echo '<p style="margin:0">' . esc_html__( 'Shipping & tracking is switched off (SL Cart Funnel > Orders & Shipping).', 'sl-cart-funnel' ) . '</p>';
			return;
		}
		$awb     = (string) $order->get_meta( '_slcf_ship_awb' );
		$courier = (string) $order->get_meta( '_slcf_ship_courier' );
		$norm    = (string) $order->get_meta( '_slcf_ship_status' );
		$raw     = (string) $order->get_meta( '_slcf_ship_raw' );
		if ( $norm || $awb ) {
			echo '<p style="margin:0 0 6px">' . esc_html( $raw ? $raw : SLCF_Shipping::status_text( $norm ) ) . '<br>';
			if ( $courier ) {
				echo esc_html( $courier ) . '<br>';
			}
			if ( $awb ) {
				echo esc_html__( 'AWB:', 'sl-cart-funnel' ) . ' <code>' . esc_html( $awb ) . '</code>';
			}
			echo '</p>';
		}
		$track = SLCF_Shipping::track_url( $order );
		if ( $track ) {
			echo '<p style="margin:0 0 8px"><a href="' . esc_url( $track ) . '" target="_blank">' . esc_html__( 'Customer tracking page', 'sl-cart-funnel' ) . '</a></p>';
		}
		if ( 'shiprocket' === SLCF_Shipping::setting( 'provider' ) && SLCF_Shipping::sr_ready() ) {
			$sid = (string) $order->get_meta( '_slcf_ship_sr_shipment' );
			echo '<p>';
			if ( ! $sid ) {
				echo '<a class="button" href="' . esc_url( self::action_url( $order, 'push' ) ) . '">' . esc_html__( 'Send to Shiprocket', 'sl-cart-funnel' ) . '</a> ';
			}
			if ( ! $awb ) {
				echo '<a class="button button-primary" href="' . esc_url( self::action_url( $order, 'ship' ) ) . '">' . esc_html__( 'Book courier & pickup', 'sl-cart-funnel' ) . '</a> ';
			} else {
				echo '<a class="button" href="' . esc_url( self::action_url( $order, 'track' ) ) . '">' . esc_html__( 'Refresh tracking', 'sl-cart-funnel' ) . '</a> ';
			}
			$label = (string) $order->get_meta( '_slcf_ship_label' );
			if ( $label ) {
				echo '<a class="button" target="_blank" href="' . esc_url( $label ) . '">' . esc_html__( 'Courier label', 'sl-cart-funnel' ) . '</a> ';
			}
			if ( $sid ) {
				echo '<a class="button-link" style="color:#b91c1c" href="' . esc_url( self::action_url( $order, 'cancel' ) ) . '" onclick="return confirm(\'' . esc_js( __( 'Cancel this shipment in Shiprocket?', 'sl-cart-funnel' ) ) . '\')">' . esc_html__( 'Cancel shipment', 'sl-cart-funnel' ) . '</a>';
			}
			echo '</p>';
		}
		echo '<details' . ( 'manual' === SLCF_Shipping::setting( 'provider' ) ? ' open' : '' ) . '><summary style="cursor:pointer">' . esc_html__( 'Update by hand (any courier)', 'sl-cart-funnel' ) . '</summary><p style="margin:8px 0 4px"><input type="text" name="slcf_m_courier" value="" placeholder="' . esc_attr__( 'Courier name', 'sl-cart-funnel' ) . '" style="width:100%"></p>';
		echo '<p style="margin:0 0 4px"><input type="text" name="slcf_m_awb" value="" placeholder="' . esc_attr__( 'Tracking ID (AWB)', 'sl-cart-funnel' ) . '" style="width:100%"></p>';
		echo '<p style="margin:0 0 4px"><select name="slcf_m_status" style="width:100%"><option value="">' . esc_html__( '- status -', 'sl-cart-funnel' ) . '</option><option value="shipped">' . esc_html__( 'Shipped (emails customer)', 'sl-cart-funnel' ) . '</option><option value="ofd">' . esc_html__( 'Out for delivery (emails customer)', 'sl-cart-funnel' ) . '</option><option value="delivered">' . esc_html__( 'Delivered (completes the order)', 'sl-cart-funnel' ) . '</option><option value="rto">' . esc_html__( 'Returned to us (RTO)', 'sl-cart-funnel' ) . '</option></select></p>';
		echo '<p class="description" style="margin:0">' . esc_html__( 'Saved when you click Update.', 'sl-cart-funnel' ) . '</p></details>';
		wp_nonce_field( 'slcf_manual_ship', 'slcf_manual_nonce' );
	}

	/**
	 * Manual shipping update on order save.
	 *
	 * @param int $order_id Order id.
	 */
	public static function save_manual( $order_id ) {
		if ( empty( $_POST['slcf_manual_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slcf_manual_nonce'] ) ), 'slcf_manual_ship' ) ) {
			return;
		}
		$courier = isset( $_POST['slcf_m_courier'] ) ? sanitize_text_field( wp_unslash( $_POST['slcf_m_courier'] ) ) : '';
		$awb     = isset( $_POST['slcf_m_awb'] ) ? sanitize_text_field( wp_unslash( $_POST['slcf_m_awb'] ) ) : '';
		$status  = isset( $_POST['slcf_m_status'] ) ? sanitize_key( $_POST['slcf_m_status'] ) : '';
		if ( ! $courier && ! $awb && ! $status ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$labels = array(
			'shipped'   => 'SHIPPED',
			'ofd'       => 'OUT FOR DELIVERY',
			'delivered' => 'DELIVERED',
			'rto'       => 'RTO',
		);
		$u      = array(
			'courier' => $courier,
			'awb'     => $awb,
			'source'  => __( 'updated by hand', 'sl-cart-funnel' ),
		);
		if ( isset( $labels[ $status ] ) ) {
			$u['status'] = $status;
			$u['raw']    = $labels[ $status ];
			$u['events'] = array(
				array(
					't' => time(),
					'a' => SLCF_Shipping::status_text( $status ),
					'l' => '',
				),
			);
		}
		// Let WooCommerce finish saving the order (status, items, notes) first, then move the status.
		add_action(
			'shutdown',
			function () use ( $order_id, $u ) {
				$fresh = wc_get_order( $order_id );
				if ( $fresh ) {
					if ( ! $fresh->get_meta( '_slcf_ship_provider' ) ) {
						$fresh->update_meta_data( '_slcf_ship_provider', 'manual' );
					}
					SLCF_Shipping::apply_update( $fresh, $u );
				}
			},
			1
		);
	}

	/**
	 * Order box actions.
	 */
	public static function order_action() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		$do       = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		if ( ! current_user_can( 'edit_shop_orders' ) || ! $order_id ) {
			wp_die( esc_html__( 'Not allowed.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_order_action_' . $order_id );
		$order = wc_get_order( $order_id );
		$back  = $order ? $order->get_edit_order_url() : admin_url();
		if ( ! $order ) {
			self::back( $back, __( 'Order not found.', 'sl-cart-funnel' ), true );
		}
		switch ( $do ) {
			case 'push':
				$r = SLCF_Shipping::push( $order );
				$m = __( 'Sent to Shiprocket.', 'sl-cart-funnel' );
				break;
			case 'ship':
				$r = SLCF_Shipping::ship( $order );
				$m = __( 'Courier booked and pickup requested.', 'sl-cart-funnel' );
				break;
			case 'track':
				$r = SLCF_Shipping::track( $order );
				$m = __( 'Tracking refreshed.', 'sl-cart-funnel' );
				break;
			case 'cancel':
				$r = SLCF_Shipping::cancel( $order );
				$m = __( 'Shipment cancelled in Shiprocket.', 'sl-cart-funnel' );
				break;
			default:
				$r = new WP_Error( 'slf', __( 'Unknown action.', 'sl-cart-funnel' ) );
				$m = '';
		}
		if ( is_wp_error( $r ) ) {
			self::back( $back, $r->get_error_message(), true );
		}
		self::back( $back, $m );
	}

	/* -----------------------------------------------------------------
	 * Order list
	 * -------------------------------------------------------------- */

	/**
	 * Column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$out['slcf_ship'] = __( 'Shipping', 'sl-cart-funnel' );
			}
		}
		if ( ! isset( $out['slcf_ship'] ) ) {
			$out['slcf_ship'] = __( 'Shipping', 'sl-cart-funnel' );
		}
		return $out;
	}

	/**
	 * Column value.
	 *
	 * @param string       $col   Column.
	 * @param int|WC_Order $order Order or id.
	 */
	public static function column( $col, $order ) {
		if ( 'slcf_ship' !== $col ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		$parts = array();
		$awb   = (string) $order->get_meta( '_slcf_ship_awb' );
		if ( $awb ) {
			$parts[] = esc_html( (string) $order->get_meta( '_slcf_ship_courier' ) ) . '<br><code>' . esc_html( $awb ) . '</code>';
		} elseif ( $order->get_meta( '_slcf_ship_sr_shipment' ) ) {
			$parts[] = esc_html__( 'In Shiprocket', 'sl-cart-funnel' );
		}
		$a = SLCF_COD_Advance::amounts( $order );
		if ( $a ) {
			$parts[] = $a['collected'] ? esc_html__( 'COD collected', 'sl-cart-funnel' ) : esc_html__( 'COD', 'sl-cart-funnel' ) . ' ' . wp_kses_post( wc_price( $a['balance'], array( 'currency' => $order->get_currency() ) ) );
		}
		echo $parts ? implode( '<br>', $parts ) : '&ndash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['slcf_invoices']    = __( 'Download invoices (PDF)', 'sl-cart-funnel' );
		$actions['slcf_labels']      = __( 'Print labels / packing slips (PDF)', 'sl-cart-funnel' );
		if ( ! SLCF_Shipping::active() ) {
			return $actions;
		}
		$actions['slcf_mark_shipped'] = __( 'Change status to Shipped', 'sl-cart-funnel' );
		if ( SLCF_Shipping::sr_ready() ) {
			$actions['slcf_sr_push'] = __( 'Send to Shiprocket', 'sl-cart-funnel' );
			$actions['slcf_sr_ship'] = __( 'Shiprocket: book courier & pickup', 'sl-cart-funnel' );
		}
		return $actions;
	}

	/**
	 * Handle bulk actions.
	 *
	 * @param string $redirect Redirect.
	 * @param string $action   Action.
	 * @param array  $ids      Ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		$ids = array_map( 'absint', (array) $ids );
		if ( ! $ids ) {
			return $redirect;
		}
		if ( 'slcf_invoices' === $action || 'slcf_labels' === $action ) {
			return SLCF_Documents::url( 'slcf_invoices' === $action ? 'invoice' : 'slip', $ids );
		}
		if ( 'slcf_mark_shipped' === $action ) {
			foreach ( $ids as $id ) {
				$order = wc_get_order( $id );
				if ( $order && SLCF_Shipping::needs_shipping( $order ) && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
					$order->update_status( 'slf-shipped', __( 'Marked as shipped.', 'sl-cart-funnel' ) );
				}
			}
			return add_query_arg( 'slcf_note', rawurlencode( __( 'Orders marked as shipped.', 'sl-cart-funnel' ) ), $redirect );
		}
		if ( 'slcf_sr_push' === $action || 'slcf_sr_ship' === $action ) {
			$ok  = 0;
			$err = array();
			foreach ( array_slice( $ids, 0, 50 ) as $id ) {
				$order = wc_get_order( $id );
				if ( ! $order ) {
					continue;
				}
				$r = 'slcf_sr_ship' === $action ? SLCF_Shipping::ship( $order ) : SLCF_Shipping::push( $order );
				if ( is_wp_error( $r ) ) {
					$err[] = '#' . $order->get_order_number() . ': ' . $r->get_error_message();
				} else {
					++$ok;
				}
			}
			/* translators: %d: count */
			$text = sprintf( __( 'Shiprocket: %d order(s) done.', 'sl-cart-funnel' ), $ok ) . ( $err ? ' ' . implode( ' | ', array_slice( $err, 0, 5 ) ) : '' );
			$url  = add_query_arg( 'slcf_note', rawurlencode( $text ), $redirect );
			return $err ? add_query_arg( 'slcf_err', 1, $url ) : $url;
		}
		return $redirect;
	}
}
