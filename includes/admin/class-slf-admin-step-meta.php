<?php
/**
 * Step settings meta box (shown on the step editor).
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Step meta box.
 */
class SLCF_Admin_Step_Meta {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_slcf_step', array( __CLASS__, 'add' ) );
		add_action( 'save_post_slcf_step', array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'load-edit.php', array( __CLASS__, 'redirect_list' ) );
	}

	/**
	 * The raw steps list is not useful: send people to the funnels screen.
	 */
	public static function redirect_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post_type'] ) && 'slcf_step' === $_GET['post_type'] ) {
			wp_safe_redirect( admin_url( 'admin.php?page=slcf-funnels' ) );
			exit;
		}
	}

	/**
	 * Row actions (unused list, kept tidy).
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( 'slcf_step' === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	/**
	 * Register boxes.
	 */
	public static function add() {
		add_meta_box( 'slf-step-settings', __( 'SL Cart Funnel - Step Settings', 'sl-cart-funnel' ), array( __CLASS__, 'render' ), 'slcf_step', 'normal', 'high' );
		add_meta_box( 'slf-step-info', __( 'Funnel', 'sl-cart-funnel' ), array( __CLASS__, 'render_info' ), 'slcf_step', 'side', 'high' );
	}

	/**
	 * Side box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_info( $post ) {
		$control = SLCF_Helper::control_step( $post->ID );
		$funnel  = SLCF_Helper::funnel_id( $control );
		$type    = SLCF_Helper::step_type( $post->ID );
		$codes   = array(
			'landing'  => array( '[slcf_next_step text="Buy now"]' ),
			'checkout' => array( '[slcf_checkout]' ),
			'upsell'   => array( '[slcf_offer_layout]', '[slcf_offer field="title"]', '[slcf_offer field="price"]', '[slcf_offer field="image"]', '[slcf_offer_button action="accept"]', '[slcf_offer_button action="reject"]' ),
			'downsell' => array( '[slcf_offer_layout]', '[slcf_offer field="title"]', '[slcf_offer field="price"]', '[slcf_offer_button action="accept"]', '[slcf_offer_button action="reject"]' ),
			'thankyou' => array( '[slcf_order_details]' ),
			'optin'    => array( '[slcf_optin]' ),
		);
		if ( $funnel ) {
			echo '<p><a class="button button-secondary" href="' . esc_url( SLCF_Admin_Funnels::edit_url( $funnel ) ) . '">&larr; ' . esc_html__( 'Back to funnel', 'sl-cart-funnel' ) . '</a></p>';
			echo '<p><strong>' . esc_html( get_the_title( $funnel ) ) . '</strong></p>';
		}
		echo '<p>' . esc_html__( 'Step type:', 'sl-cart-funnel' ) . ' <span class="slf-type slf-type-' . esc_attr( $type ) . '">' . esc_html( SLCF_Helper::step_types()[ $type ] ) . '</span></p>';
		if ( $control !== $post->ID ) {
			echo '<p class="slf-badge slf-badge-purple">' . esc_html__( 'A/B test variant', 'sl-cart-funnel' ) . '</p>';
		}
		if ( isset( $codes[ $type ] ) ) {
			echo '<p><strong>' . esc_html__( 'Shortcodes for this step', 'sl-cart-funnel' ) . '</strong></p>';
			foreach ( $codes[ $type ] as $c ) {
				echo '<code class="slf-code" title="' . esc_attr__( 'Click to copy', 'sl-cart-funnel' ) . '">' . esc_html( $c ) . '</code>';
			}
			echo '<p class="description">' . esc_html__( 'Works in the block editor, Elementor (Shortcode widget) and any page builder.', 'sl-cart-funnel' ) . '</p>';
		}
	}

	/**
	 * Tabs for a type.
	 *
	 * @param string $type Type.
	 * @return array
	 */
	private static function tabs( $type ) {
		$tabs = array();
		switch ( $type ) {
			case 'checkout':
				$tabs = array(
					'products' => __( 'Products', 'sl-cart-funnel' ),
					'bumps'    => __( 'Order Bumps', 'sl-cart-funnel' ),
					'pre'      => __( 'Pre-checkout Offer', 'sl-cart-funnel' ),
					'fields'   => __( 'Checkout Fields', 'sl-cart-funnel' ),
					'design'   => __( 'Layout & Design', 'sl-cart-funnel' ),
				);
				break;
			case 'upsell':
			case 'downsell':
				$tabs = array(
					'offer'  => __( 'Offer', 'sl-cart-funnel' ),
					'design' => __( 'Design', 'sl-cart-funnel' ),
				);
				break;
			case 'optin':
				$tabs = array(
					'optin'  => __( 'Form', 'sl-cart-funnel' ),
					'design' => __( 'Design', 'sl-cart-funnel' ),
				);
				break;
			case 'thankyou':
				$tabs = array(
					'thankyou' => __( 'Thank You', 'sl-cart-funnel' ),
					'design'   => __( 'Design', 'sl-cart-funnel' ),
				);
				break;
			default:
				$tabs = array( 'design' => __( 'Design', 'sl-cart-funnel' ) );
		}
		$tabs['advanced'] = __( 'Next Step & Advanced', 'sl-cart-funnel' );
		if ( 'thankyou' !== $type ) {
			$tabs['ab'] = __( 'A/B Test', 'sl-cart-funnel' );
		}
		return $tabs;
	}

	/**
	 * Product select.
	 *
	 * @param string $name     Field name.
	 * @param int    $selected Product id.
	 * @param string $class    Extra class.
	 * @param bool   $multiple Multiple.
	 */
	private static function product_select( $name, $selected, $class = '', $multiple = false ) {
		$ids = array_filter( array_map( 'absint', (array) $selected ) );
		echo '<select class="wc-product-search ' . esc_attr( $class ) . '" name="' . esc_attr( $name ) . ( $multiple ? '[]' : '' ) . '"' . ( $multiple ? ' multiple' : '' ) . ' data-placeholder="' . esc_attr__( 'Search for a product…', 'sl-cart-funnel' ) . '" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true" style="width:100%">';
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				echo '<option value="' . esc_attr( $id ) . '" selected>' . esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ) . '</option>';
			}
		}
		echo '</select>';
	}

	/**
	 * Discount fields.
	 *
	 * @param string $prefix Name prefix.
	 * @param string $type   Type.
	 * @param string $value  Value.
	 */
	private static function discount_fields( $prefix, $type, $value ) {
		$types = array(
			'none'        => __( 'Regular price', 'sl-cart-funnel' ),
			'percent'     => __( '% off', 'sl-cart-funnel' ),
			'flat'        => __( 'Amount off', 'sl-cart-funnel' ),
			'fixed_price' => __( 'Fixed price', 'sl-cart-funnel' ),
		);
		echo '<span class="slf-discount"><select name="' . esc_attr( $prefix ) . '[discount_type]">';
		foreach ( $types as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $type, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="number" step="0.01" min="0" name="' . esc_attr( $prefix ) . '[discount_value]" value="' . esc_attr( $value ) . '" placeholder="0" class="small-text" /></span>';
	}

	/**
	 * Next-step selector.
	 *
	 * @param string $name    Name.
	 * @param mixed  $value   Value.
	 * @param int    $step_id Current step.
	 * @param string $auto    Label for auto.
	 */
	private static function next_select( $name, $value, $step_id, $auto ) {
		$funnel = SLCF_Helper::funnel_id( SLCF_Helper::control_step( $step_id ) );
		$is_url = is_string( $value ) && 0 === strpos( $value, 'http' );
		echo '<span class="slf-next-select"><select name="' . esc_attr( $name ) . '[sel]">';
		echo '<option value="">' . esc_html( $auto ) . '</option>';
		foreach ( SLCF_Helper::funnel_steps( $funnel ) as $sid ) {
			if ( $sid === SLCF_Helper::control_step( $step_id ) ) {
				continue;
			}
			echo '<option value="' . esc_attr( $sid ) . '" ' . selected( absint( $value ), $sid, false ) . '>' . esc_html( get_the_title( $sid ) . ' (' . SLCF_Helper::step_types()[ SLCF_Helper::step_type( $sid ) ] . ')' ) . '</option>';
		}
		echo '<option value="url" ' . selected( $is_url, true, false ) . '>' . esc_html__( 'Custom URL…', 'sl-cart-funnel' ) . '</option>';
		echo '</select> <input type="url" class="regular-text slf-next-url" name="' . esc_attr( $name ) . '[url]" value="' . esc_attr( $is_url ? $value : '' ) . '" placeholder="https://" /></span>';
	}

	/**
	 * Row helper.
	 *
	 * @param string $label Label.
	 * @param string $html  Field HTML (already escaped).
	 * @param string $help  Help.
	 */
	private static function row( $label, $html, $help = '' ) {
		echo '<div class="slf-row"><div class="slf-row-label">' . esc_html( $label ) . '</div><div class="slf-row-field">' . $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Capture output of a callable.
	 *
	 * @param callable $fn Fn.
	 * @return string
	 */
	private static function ob( $fn ) {
		ob_start();
		$fn();
		return ob_get_clean();
	}

	/**
	 * Checkbox HTML.
	 *
	 * @param string $name  Name.
	 * @param mixed  $on    On.
	 * @param string $label Label.
	 * @return string
	 */
	private static function check( $name, $on, $label ) {
		return '<label class="slf-check"><input type="hidden" name="' . esc_attr( $name ) . '" value="0" /><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $on, true, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * Text input HTML.
	 *
	 * @param string $name  Name.
	 * @param string $value Value.
	 * @param string $class Class.
	 * @param string $type  Type.
	 * @return string
	 */
	private static function input( $name, $value, $class = 'regular-text', $type = 'text' ) {
		return '<input type="' . esc_attr( $type ) . '" class="' . esc_attr( $class ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
	}

	/**
	 * Select HTML.
	 *
	 * @param string $name    Name.
	 * @param string $value   Value.
	 * @param array  $options Options.
	 * @return string
	 */
	private static function select( $name, $value, $options ) {
		$h = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $k => $label ) {
			$h .= '<option value="' . esc_attr( $k ) . '" ' . selected( (string) $value, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $h . '</select>';
	}

	/**
	 * Render meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render( $post ) {
		$type = SLCF_Helper::step_type( $post->ID );
		$s    = SLCF_Helper::step_settings( $post->ID );
		$tabs = self::tabs( $type );
		wp_nonce_field( 'slcf_save_step', 'slcf_step_nonce' );
		?>
		<div class="slf-meta">
			<nav class="slf-meta-tabs">
				<?php
				$first = true;
				foreach ( $tabs as $k => $label ) {
					echo '<a href="#slf-tab-' . esc_attr( $k ) . '" class="' . ( $first ? 'is-active' : '' ) . '">' . esc_html( $label ) . '</a>';
					$first = false;
				}
				?>
			</nav>
			<div class="slf-meta-panels">
				<?php
				$first = true;
				foreach ( array_keys( $tabs ) as $k ) {
					echo '<div class="slf-meta-panel" id="slf-tab-' . esc_attr( $k ) . '"' . ( $first ? '' : ' hidden' ) . '>';
					call_user_func( array( __CLASS__, 'tab_' . $k ), $post, $s, $type );
					echo '</div>';
					$first = false;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Products tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_products( $post, $s ) {
		echo '<p class="slf-intro">' . esc_html__( 'These products are added to the cart when a visitor opens this checkout. Leave empty to use the customer\'s own cart (store checkout).', 'sl-cart-funnel' ) . '</p>';
		echo '<table class="slf-repeat widefat" data-repeat="products"><thead><tr><th>' . esc_html__( 'Product', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Qty', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Price', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Highlight text', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Default', 'sl-cart-funnel' ) . '</th><th></th></tr></thead><tbody>';
		$rows = (array) $s['products'];
		foreach ( $rows as $i => $p ) {
			self::product_row( $i, $p );
		}
		echo '</tbody></table>';
		echo '<template class="slf-tpl-products">';
		self::product_row( '__i__', array() );
		echo '</template>';
		echo '<p><button type="button" class="button slf-add-row" data-target="products">' . esc_html__( '+ Add product', 'sl-cart-funnel' ) . '</button></p>';

		echo '<h3>' . esc_html__( 'Product options', 'sl-cart-funnel' ) . '</h3>';
		self::row( __( 'Let customers choose', 'sl-cart-funnel' ), self::check( 'slf[product_options]', $s['product_options'], __( 'Show a product picker above the checkout form', 'sl-cart-funnel' ) ) );
		self::row(
			__( 'Selection type', 'sl-cart-funnel' ),
			self::select(
				'slf[options_type]',
				$s['options_type'],
				array(
					'single'   => __( 'Pick one (radio buttons)', 'sl-cart-funnel' ),
					'multiple' => __( 'Pick any (checkboxes)', 'sl-cart-funnel' ),
				)
			)
		);
		self::row( __( 'Quantity box', 'sl-cart-funnel' ), self::check( 'slf[options_qty]', $s['options_qty'], __( 'Allow customers to change the quantity', 'sl-cart-funnel' ) ) );
		self::row( __( 'Section title', 'sl-cart-funnel' ), self::input( 'slf[options_title]', $s['options_title'] ) );
	}

	/**
	 * One product row.
	 *
	 * @param mixed $i Index.
	 * @param array $p Data.
	 */
	private static function product_row( $i, $p ) {
		$p    = wp_parse_args(
			$p,
			array(
				'product'        => 0,
				'qty'            => 1,
				'discount_type'  => 'none',
				'discount_value' => '',
				'subtext'        => '',
				'default'        => 0,
			)
		);
		$name = 'slf[products][' . $i . ']';
		echo '<tr><td style="min-width:260px">';
		self::product_select( $name . '[product]', $p['product'], '__i__' === $i ? 'slf-lazy' : '' );
		echo '</td><td><input type="number" min="1" class="small-text" name="' . esc_attr( $name ) . '[qty]" value="' . esc_attr( $p['qty'] ) . '" /></td><td>';
		self::discount_fields( $name, $p['discount_type'], $p['discount_value'] );
		echo '</td><td><input type="text" name="' . esc_attr( $name ) . '[subtext]" value="' . esc_attr( $p['subtext'] ) . '" placeholder="' . esc_attr__( 'e.g. Best value', 'sl-cart-funnel' ) . '" /></td>';
		echo '<td><input type="radio" name="slf[products_default]" value="' . esc_attr( $i ) . '" ' . checked( ! empty( $p['default'] ), true, false ) . ' /></td>';
		echo '<td><button type="button" class="button-link slf-remove-row slf-danger">' . esc_html__( 'Remove', 'sl-cart-funnel' ) . '</button></td></tr>';
	}

	/**
	 * Bumps tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_bumps( $post, $s ) {
		echo '<p class="slf-intro">' . esc_html__( 'Order bumps are one-tick offers shown on the checkout. Add as many as you like and show them only when the rules match.', 'sl-cart-funnel' ) . '</p>';
		echo '<div class="slf-repeat-cards" data-repeat="bumps">';
		foreach ( (array) $s['bumps'] as $i => $b ) {
			self::bump_card( $i, $b );
		}
		echo '</div><template class="slf-tpl-bumps">';
		self::bump_card( '__i__', array() );
		echo '</template>';
		echo '<p><button type="button" class="button button-primary slf-add-row" data-target="bumps">' . esc_html__( '+ Add order bump', 'sl-cart-funnel' ) . '</button></p>';
	}

	/**
	 * One bump card.
	 *
	 * @param mixed $i Index.
	 * @param array $b Data.
	 */
	private static function bump_card( $i, $b ) {
		$b    = wp_parse_args(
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
		$n    = 'slf[bumps][' . $i . ']';
		$pos  = array();
		foreach ( SLCF_Checkout::bump_positions() as $k => $info ) {
			$pos[ $k ] = $info['label'];
		}
		echo '<div class="slf-card slf-bump-card"><div class="slf-bump-card-head"><strong>' . esc_html__( 'Order bump', 'sl-cart-funnel' ) . '</strong> ' . self::check( $n . '[enabled]', $b['enabled'], __( 'Enabled', 'sl-cart-funnel' ) ) . ' <button type="button" class="button-link slf-remove-row slf-danger">' . esc_html__( 'Remove', 'sl-cart-funnel' ) . '</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- check() escapes.
		self::row( __( 'Product', 'sl-cart-funnel' ), self::ob( function () use ( $n, $b, $i ) { self::product_select( $n . '[product]', $b['product'], '__i__' === $i ? 'slf-lazy' : '' ); } ) ); // phpcs:ignore Generic.Functions.FunctionCallArgumentSpacing,Squiz.PHP.InnerFunctions
		self::row( __( 'Quantity and price', 'sl-cart-funnel' ), '<input type="number" min="1" class="small-text" name="' . esc_attr( $n ) . '[qty]" value="' . esc_attr( $b['qty'] ) . '" /> ' . self::ob( function () use ( $n, $b ) { self::discount_fields( $n, $b['discount_type'], $b['discount_value'] ); } ) );
		self::row( __( 'Checkbox label', 'sl-cart-funnel' ), self::input( $n . '[label]', $b['label'] ) );
		self::row( __( 'Title', 'sl-cart-funnel' ), self::input( $n . '[title]', $b['title'] ), __( 'Leave empty to use the product name.', 'sl-cart-funnel' ) );
		self::row( __( 'Description', 'sl-cart-funnel' ), '<textarea name="' . esc_attr( $n ) . '[desc]" rows="3" class="large-text">' . esc_textarea( $b['desc'] ) . '</textarea>' );
		self::row( __( 'Show product image', 'sl-cart-funnel' ), self::check( $n . '[show_image]', $b['show_image'], __( 'Yes', 'sl-cart-funnel' ) ) );
		self::row( __( 'Position', 'sl-cart-funnel' ), self::select( $n . '[position]', $b['position'], $pos ) );
		self::row(
			__( 'Style', 'sl-cart-funnel' ),
			self::select(
				$n . '[style]',
				$b['style'],
				array(
					'classic' => __( 'Classic (dashed box)', 'sl-cart-funnel' ),
					'card'    => __( 'Card', 'sl-cart-funnel' ),
					'minimal' => __( 'Minimal', 'sl-cart-funnel' ),
				)
			) . ' <input type="text" class="slf-color" name="' . esc_attr( $n ) . '[color]" value="' . esc_attr( $b['color'] ) . '" />'
		);
		self::row(
			__( 'Show only when', 'sl-cart-funnel' ),
			esc_html__( 'Cart total from', 'sl-cart-funnel' ) . ' <input type="number" step="0.01" class="small-text" name="' . esc_attr( $n ) . '[min_total]" value="' . esc_attr( $b['min_total'] ) . '" /> ' . esc_html__( 'to', 'sl-cart-funnel' ) . ' <input type="number" step="0.01" class="small-text" name="' . esc_attr( $n ) . '[max_total]" value="' . esc_attr( $b['max_total'] ) . '" />'
		);
		self::row( __( 'Cart contains any of', 'sl-cart-funnel' ), self::ob( function () use ( $n, $b, $i ) { self::product_select( $n . '[req_products]', $b['req_products'], '__i__' === $i ? 'slf-lazy' : '', true ); } ), __( 'Leave empty to always show.', 'sl-cart-funnel' ) );
		echo '</div>';
	}

	/**
	 * Pre-checkout offer tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_pre( $post, $s ) {
		$p = $s['pre_offer'];
		echo '<p class="slf-intro">' . esc_html__( 'A popup offer shown once, when the customer clicks Place Order. If they accept, the product is added and the order continues.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'Enable', 'sl-cart-funnel' ), self::check( 'slf[pre_offer][enabled]', $p['enabled'], __( 'Show the pre-checkout offer', 'sl-cart-funnel' ) ) );
		self::row( __( 'Product', 'sl-cart-funnel' ), self::ob( function () use ( $p ) { self::product_select( 'slf[pre_offer][product]', $p['product'] ); } ) );
		self::row( __( 'Quantity and price', 'sl-cart-funnel' ), '<input type="number" min="1" class="small-text" name="slf[pre_offer][qty]" value="' . esc_attr( $p['qty'] ) . '" /> ' . self::ob( function () use ( $p ) { self::discount_fields( 'slf[pre_offer]', $p['discount_type'], $p['discount_value'] ); } ) );
		self::row( __( 'Small heading', 'sl-cart-funnel' ), self::input( 'slf[pre_offer][subtitle]', $p['subtitle'] ) );
		self::row( __( 'Title', 'sl-cart-funnel' ), self::input( 'slf[pre_offer][title]', $p['title'] ) );
		self::row( __( 'Description', 'sl-cart-funnel' ), '<textarea name="slf[pre_offer][desc]" rows="3" class="large-text">' . esc_textarea( $p['desc'] ) . '</textarea>', __( 'Leave empty to use the product short description.', 'sl-cart-funnel' ) );
		self::row( __( 'Accept button', 'sl-cart-funnel' ), self::input( 'slf[pre_offer][accept]', $p['accept'] ) );
		self::row( __( 'Decline link', 'sl-cart-funnel' ), self::input( 'slf[pre_offer][reject]', $p['reject'] ) );
	}

	/**
	 * Field editor tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_fields( $post, $s ) {
		$country = WC()->countries ? WC()->countries->get_base_country() : 'US';
		$groups  = array(
			'billing'  => WC()->countries ? WC()->countries->get_address_fields( $country, 'billing_' ) : array(),
			'shipping' => WC()->countries ? WC()->countries->get_address_fields( $country, 'shipping_' ) : array(),
		);
		$widths  = array(
			''      => __( 'Default', 'sl-cart-funnel' ),
			'wide'  => __( 'Full', 'sl-cart-funnel' ),
			'first' => __( 'Half (left)', 'sl-cart-funnel' ),
			'last'  => __( 'Half (right)', 'sl-cart-funnel' ),
		);
		echo '<p class="slf-intro">' . esc_html__( 'Show, hide, rename and reorder checkout fields for this checkout only.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'Order notes', 'sl-cart-funnel' ), self::check( 'slf[hide_additional]', $s['hide_additional'], __( 'Hide the "Additional information / order notes" box', 'sl-cart-funnel' ) ) );
		foreach ( $groups as $g => $fields ) {
			echo '<h3>' . esc_html( 'billing' === $g ? __( 'Billing fields', 'sl-cart-funnel' ) : __( 'Shipping fields', 'sl-cart-funnel' ) ) . '</h3>';
			echo '<table class="widefat slf-fields-table"><thead><tr><th>' . esc_html__( 'Show', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Field', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Label', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Placeholder', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Required', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Width', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Order', 'sl-cart-funnel' ) . '</th></tr></thead><tbody>';
			foreach ( $fields as $key => $f ) {
				$c   = isset( $s['fields'][ $key ] ) ? $s['fields'][ $key ] : array();
				$n   = 'slf[fields][' . $key . ']';
				$on  = isset( $c['enabled'] ) ? $c['enabled'] : 1;
				$req = isset( $c['required'] ) ? $c['required'] : ( ! empty( $f['required'] ) ? 1 : 0 );
				echo '<tr><td>' . self::check( $n . '[enabled]', $on, '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td><code>' . esc_html( $key ) . '</code><br><span class="slf-muted">' . esc_html( isset( $f['label'] ) ? $f['label'] : '' ) . '</span></td>';
				echo '<td><input type="text" name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( isset( $c['label'] ) ? $c['label'] : '' ) . '" placeholder="' . esc_attr( isset( $f['label'] ) ? $f['label'] : '' ) . '" /></td>';
				echo '<td><input type="text" name="' . esc_attr( $n ) . '[placeholder]" value="' . esc_attr( isset( $c['placeholder'] ) ? $c['placeholder'] : '' ) . '" /></td>';
				echo '<td>' . self::check( $n . '[required]', $req, '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td>' . self::select( $n . '[width]', isset( $c['width'] ) ? $c['width'] : '', $widths ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<td><input type="number" class="small-text" name="' . esc_attr( $n ) . '[priority]" value="' . esc_attr( isset( $c['priority'] ) ? $c['priority'] : '' ) . '" placeholder="' . esc_attr( isset( $f['priority'] ) ? $f['priority'] : '' ) . '" /></td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h3>' . esc_html__( 'Custom fields', 'sl-cart-funnel' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Values are saved on the order and shown in the order screen.', 'sl-cart-funnel' ) . '</p>';
		echo '<table class="widefat slf-repeat" data-repeat="custom_fields"><thead><tr><th>' . esc_html__( 'Key', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Label', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Type', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Options (comma separated)', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Section', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Required', 'sl-cart-funnel' ) . '</th><th>' . esc_html__( 'Width', 'sl-cart-funnel' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( (array) $s['custom_fields'] as $i => $f ) {
			self::custom_field_row( $i, $f, $widths );
		}
		echo '</tbody></table><template class="slf-tpl-custom_fields">';
		self::custom_field_row( '__i__', array(), $widths );
		echo '</template><p><button type="button" class="button slf-add-row" data-target="custom_fields">' . esc_html__( '+ Add custom field', 'sl-cart-funnel' ) . '</button></p>';
	}

	/**
	 * Custom field row.
	 *
	 * @param mixed $i      Index.
	 * @param array $f      Field.
	 * @param array $widths Widths.
	 */
	private static function custom_field_row( $i, $f, $widths ) {
		$f = wp_parse_args(
			$f,
			array(
				'key'      => '',
				'label'    => '',
				'type'     => 'text',
				'options'  => '',
				'section'  => 'billing',
				'required' => 0,
				'width'    => 'wide',
			)
		);
		$n = 'slf[custom_fields][' . $i . ']';
		echo '<tr><td><input type="text" class="small-text" style="width:110px" name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $f['key'] ) . '" placeholder="gst_number" /></td>';
		echo '<td><input type="text" name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( $f['label'] ) . '" /></td>';
		echo '<td>' . self::select( $n . '[type]', $f['type'], array( 'text' => 'Text', 'textarea' => 'Textarea', 'select' => 'Select', 'radio' => 'Radio', 'checkbox' => 'Checkbox', 'email' => 'Email', 'tel' => 'Phone', 'number' => 'Number', 'date' => 'Date' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td><input type="text" name="' . esc_attr( $n ) . '[options]" value="' . esc_attr( $f['options'] ) . '" /></td>';
		echo '<td>' . self::select( $n . '[section]', $f['section'], array( 'billing' => __( 'Billing', 'sl-cart-funnel' ), 'shipping' => __( 'Shipping', 'sl-cart-funnel' ), 'order' => __( 'Additional', 'sl-cart-funnel' ) ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . self::check( $n . '[required]', $f['required'], '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . self::select( $n . '[width]', $f['width'], array_slice( $widths, 1, null, true ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td><button type="button" class="button-link slf-remove-row slf-danger">' . esc_html__( 'Remove', 'sl-cart-funnel' ) . '</button></td></tr>';
	}

	/**
	 * Design tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 * @param string  $type Type.
	 */
	private static function tab_design( $post, $s, $type ) {
		self::row(
			__( 'Page template', 'sl-cart-funnel' ),
			self::select(
				'slf[template]',
				$s['template'],
				array(
					'canvas'     => __( 'Blank canvas (no header or footer, best for conversions)', 'sl-cart-funnel' ),
					'full-width' => __( 'Full width (theme header and footer)', 'sl-cart-funnel' ),
					'default'    => __( 'Theme default', 'sl-cart-funnel' ),
				)
			)
		);
		self::row( __( 'Primary colour', 'sl-cart-funnel' ), '<input type="text" class="slf-color" name="slf[primary_color]" value="' . esc_attr( $s['primary_color'] ) . '" />', __( 'Used for buttons, highlights and selected options.', 'sl-cart-funnel' ) );
		if ( 'checkout' === $type ) {
			self::row(
				__( 'Checkout layout', 'sl-cart-funnel' ),
				self::select(
					'slf[layout]',
					$s['layout'],
					array(
						'modern'     => __( 'Modern (clean cards with a sticky order summary)', 'sl-cart-funnel' ),
						'two-column' => __( 'Two columns (form + sticky order summary)', 'sl-cart-funnel' ),
						'one-column' => __( 'One column', 'sl-cart-funnel' ),
						'multistep'  => __( 'Multi-step (details, then payment)', 'sl-cart-funnel' ),
					)
				)
			);
			self::row( __( 'Place order button text', 'sl-cart-funnel' ), self::input( 'slf[button_text]', $s['button_text'] ), __( 'Leave empty for the WooCommerce default.', 'sl-cart-funnel' ) );
			self::row( __( 'Button extras', 'sl-cart-funnel' ), self::check( 'slf[button_padlock]', $s['button_padlock'], __( 'Show a padlock icon', 'sl-cart-funnel' ) ) . '<br>' . self::check( 'slf[button_total]', $s['button_total'], __( 'Show the order total in the button', 'sl-cart-funnel' ) ) );
			self::row(
				__( 'Coupon field', 'sl-cart-funnel' ),
				self::select(
					'slf[coupon_field]',
					$s['coupon_field'],
					array(
						'collapsed' => __( 'Show (collapsed link)', 'sl-cart-funnel' ),
						'hide'      => __( 'Hide', 'sl-cart-funnel' ),
					)
				)
			);
		}
	}

	/**
	 * Offer tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 * @param string  $type Type.
	 */
	private static function tab_offer( $post, $s, $type ) {
		echo '<p class="slf-intro">' . esc_html__( 'Shown right after checkout. With Cash on Delivery, Bank Transfer or Cheque the offer is added in one click. With online gateways the customer confirms payment for the offer on a quick payment page.', 'sl-cart-funnel' ) . '</p>';
		self::row( __( 'Offer product', 'sl-cart-funnel' ), self::ob( function () use ( $s ) { self::product_select( 'slf[product]', $s['product'] ); } ), __( 'Variable products show an option picker on the page.', 'sl-cart-funnel' ) );
		self::row( __( 'Quantity', 'sl-cart-funnel' ), '<input type="number" min="1" class="small-text" name="slf[qty]" value="' . esc_attr( $s['qty'] ) . '" />' );
		self::row( __( 'Offer price', 'sl-cart-funnel' ), self::ob( function () use ( $s ) { self::discount_fields( 'slf', $s['discount_type'], $s['discount_value'] ); } ) );
		self::row( __( 'Accept button text', 'sl-cart-funnel' ), self::input( 'slf[accept_text]', $s['accept_text'] ) );
		self::row( __( 'Decline link text', 'sl-cart-funnel' ), self::input( 'slf[reject_text]', $s['reject_text'] ) );
		self::row( __( 'If accepted, go to', 'sl-cart-funnel' ), self::ob( function () use ( $s, $post ) { self::next_select( 'slf[accept_next]', $s['accept_next'], $post->ID, __( 'Next step (skips downsells)', 'sl-cart-funnel' ) ); } ) );
		self::row( __( 'If declined, go to', 'sl-cart-funnel' ), self::ob( function () use ( $s, $post ) { self::next_select( 'slf[reject_next]', $s['reject_next'], $post->ID, __( 'Next step', 'sl-cart-funnel' ) ); } ) );
		self::row( __( 'Skip if already bought', 'sl-cart-funnel' ), self::check( 'slf[skip_if_bought]', $s['skip_if_bought'], __( 'Skip this offer when the order already contains the product', 'sl-cart-funnel' ) ) );
	}

	/**
	 * Optin tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_optin( $post, $s ) {
		$fields = (array) $s['optin_fields'];
		self::row(
			__( 'Form fields', 'sl-cart-funnel' ),
			'<label class="slf-check"><input type="checkbox" name="slf[optin_fields][]" value="name" ' . checked( in_array( 'name', $fields, true ), true, false ) . ' /> ' . esc_html__( 'Name', 'sl-cart-funnel' ) . '</label> <label class="slf-check"><input type="checkbox" checked disabled /> ' . esc_html__( 'Email (always)', 'sl-cart-funnel' ) . '</label> <label class="slf-check"><input type="checkbox" name="slf[optin_fields][]" value="phone" ' . checked( in_array( 'phone', $fields, true ), true, false ) . ' /> ' . esc_html__( 'Phone', 'sl-cart-funnel' ) . '</label>'
		);
		self::row( __( 'Phone required', 'sl-cart-funnel' ), self::check( 'slf[phone_required]', $s['phone_required'], __( 'Yes', 'sl-cart-funnel' ) ) );
		self::row(
			__( 'Extra questions', 'sl-cart-funnel' ),
			'<textarea name="slf[optin_extra]" rows="5" class="large-text code">' . esc_textarea( $s['optin_extra'] ) . '</textarea>',
			__( 'One question per line. Add * for required. Dropdown: Budget | Under 50 lakh, 50 lakh - 1 crore, Above 1 crore. Long answer: Message | textarea', 'sl-cart-funnel' )
		);
		self::row( __( 'Button text', 'sl-cart-funnel' ), self::input( 'slf[optin_button]', $s['optin_button'] ) );
		self::row(
			__( 'After submit', 'sl-cart-funnel' ),
			self::select(
				'slf[optin_success]',
				$s['optin_success'],
				array(
					'next'     => __( 'Go to the next step', 'sl-cart-funnel' ),
					'message'  => __( 'Show a message', 'sl-cart-funnel' ),
					'redirect' => __( 'Redirect to a URL', 'sl-cart-funnel' ),
				)
			)
		);
		self::row( __( 'Success message', 'sl-cart-funnel' ), self::input( 'slf[optin_message]', $s['optin_message'], 'large-text' ) );
		self::row( __( 'Redirect URL', 'sl-cart-funnel' ), self::input( 'slf[optin_redirect]', $s['optin_redirect'], 'regular-text', 'url' ) );
		self::row( __( 'Prefill checkout', 'sl-cart-funnel' ), self::check( 'slf[optin_prefill]', $s['optin_prefill'], __( 'Fill name, email and phone on the checkout automatically', 'sl-cart-funnel' ) ) );
		echo '<p class="description">' . esc_html__( 'Leads are saved under SL Cart Funnel > Leads and can be sent to any webhook (Settings > Webhooks).', 'sl-cart-funnel' ) . '</p>';
	}

	/**
	 * Thank you tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_thankyou( $post, $s ) {
		self::row( __( 'Heading', 'sl-cart-funnel' ), self::input( 'slf[ty_heading]', $s['ty_heading'], 'large-text' ) );
		self::row( __( 'Order details', 'sl-cart-funnel' ), self::check( 'slf[ty_show_details]', $s['ty_show_details'], __( 'Show order details, including accepted offers', 'sl-cart-funnel' ) ) );
		self::row( __( 'Redirect instead', 'sl-cart-funnel' ), self::input( 'slf[ty_redirect]', $s['ty_redirect'], 'regular-text', 'url' ), __( 'Optional: send customers to another page (e.g. a members area) instead of this page.', 'sl-cart-funnel' ) );
	}

	/**
	 * Advanced tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 * @param string  $type Type.
	 */
	private static function tab_advanced( $post, $s, $type ) {
		if ( ! in_array( $type, array( 'upsell', 'downsell', 'thankyou' ), true ) ) {
			self::row( __( 'Next step', 'sl-cart-funnel' ), self::ob( function () use ( $s, $post ) { self::next_select( 'slf[next_step]', $s['next_step'], $post->ID, __( 'Next step in the funnel', 'sl-cart-funnel' ) ); } ), __( 'Where visitors go after this step.', 'sl-cart-funnel' ) );
		}
		self::row(
			__( 'Custom CSS', 'sl-cart-funnel' ),
			'<p>' . sprintf(
				/* translators: 1: CSS selector, 2: link to the Customizer */
				esc_html__( 'Style only this step from Appearance > Customize > Additional CSS by starting your rules with %1$s. %2$s', 'sl-cart-funnel' ),
				'<code>body.postid-' . absint( $post->ID ) . '</code>',
				'<a href="' . esc_url( admin_url( 'customize.php?autofocus[section]=custom_css' ) ) . '">' . esc_html__( 'Open Additional CSS', 'sl-cart-funnel' ) . '</a>'
			) . '</p>'
		);
		self::row(
			__( 'Tracking codes', 'sl-cart-funnel' ),
			'<p>' . sprintf(
				/* translators: %s: link to the tracking settings */
				esc_html__( 'Meta Pixel, TikTok, Google tag and Google Tag Manager events are sent on every step automatically: %s.', 'sl-cart-funnel' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=slcf-settings&tab=tracking' ) ) . '">' . esc_html__( 'Tracking & Pixels', 'sl-cart-funnel' ) . '</a>'
			) . '</p>'
		);
		$legacy_css = (string) get_post_meta( $post->ID, '_slcf_legacy_css', true );
		if ( '' !== $legacy_css ) {
			self::row( __( 'Old custom CSS', 'sl-cart-funnel' ), '<textarea readonly rows="4" class="large-text code">' . esc_textarea( $legacy_css ) . '</textarea>', __( 'Could not be moved to Additional CSS automatically. Paste it there to keep this style.', 'sl-cart-funnel' ) );
		}
		$legacy = (string) get_post_meta( $post->ID, '_slcf_legacy_script', true );
		if ( '' !== $legacy && current_user_can( 'unfiltered_html' ) ) {
			self::row(
				__( 'Old custom script', 'sl-cart-funnel' ),
				'<textarea readonly rows="4" class="large-text code">' . esc_textarea( $legacy ) . '</textarea><p><label><input type="checkbox" name="slf[remove_legacy_script]" value="1"> ' . esc_html__( 'I have copied it, remove it from this step', 'sl-cart-funnel' ) . '</label></p>',
				__( 'This code was saved by an older version and no longer runs. To keep using it, copy it into a code snippets plugin or your theme (developers can use the slcf_step_footer action).', 'sl-cart-funnel' )
			);
		}
	}

	/**
	 * A/B tab.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $s    Settings.
	 */
	private static function tab_ab( $post, $s ) {
		if ( SLCF_Helper::control_step( $post->ID ) !== $post->ID ) {
			echo '<p>' . esc_html__( 'This page is a variant. Traffic split is managed on the original step.', 'sl-cart-funnel' ) . '</p>';
			return;
		}
		$funnel = SLCF_Helper::funnel_id( $post->ID );
		echo '<p class="slf-intro">' . esc_html__( 'Split traffic between this page and its variants. Each visitor always sees the same version. Compare results in Analytics, then declare a winner from the funnel screen.', 'sl-cart-funnel' ) . '</p>';
		if ( empty( $s['ab_variants'] ) ) {
			echo '<p>' . esc_html__( 'No variants yet. On the funnel screen, open the "..." menu of this step and choose "Add A/B variant".', 'sl-cart-funnel' ) . '</p>';
			if ( $funnel ) {
				echo '<p><a class="button" href="' . esc_url( SLCF_Admin_Funnels::edit_url( $funnel ) ) . '">' . esc_html__( 'Open funnel', 'sl-cart-funnel' ) . '</a></p>';
			}
			return;
		}
		self::row( __( 'Test running', 'sl-cart-funnel' ), self::check( 'slf[ab_enabled]', $s['ab_enabled'], __( 'Split traffic now', 'sl-cart-funnel' ) ) );
		self::row( __( 'Original', 'sl-cart-funnel' ) . ': ' . get_the_title( $post->ID ), '<input type="number" min="0" max="100" class="small-text" name="slf[ab_control_weight]" value="' . esc_attr( $s['ab_control_weight'] ) . '" /> %' );
		foreach ( (array) $s['ab_variants'] as $i => $v ) {
			self::row( __( 'Variant', 'sl-cart-funnel' ) . ': ' . get_the_title( absint( $v['id'] ) ), '<input type="hidden" name="slf[ab_variants][' . esc_attr( $i ) . '][id]" value="' . esc_attr( $v['id'] ) . '" /><input type="number" min="0" max="100" class="small-text" name="slf[ab_variants][' . esc_attr( $i ) . '][weight]" value="' . esc_attr( $v['weight'] ) . '" /> % <a href="' . esc_url( get_edit_post_link( absint( $v['id'] ) ) ) . '">' . esc_html__( 'Edit variant', 'sl-cart-funnel' ) . '</a>' );
		}
	}

	/**
	 * Save.
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['slcf_step_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slcf_step_nonce'] ) ), 'slcf_save_step' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['slf'] ) && is_array( $_POST['slf'] ) ? wp_unslash( $_POST['slf'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in sanitize_settings().
		if ( isset( $raw['products'] ) && isset( $raw['products_default'] ) ) {
			foreach ( $raw['products'] as $k => &$p ) {
				$p['default'] = ( (string) $k === (string) $raw['products_default'] ) ? 1 : 0;
			}
			unset( $p );
		}
		$type     = SLCF_Helper::step_type( $post_id );
		$current  = SLCF_Helper::step_settings( $post_id );
		$settings = self::sanitize_settings( $type, $raw, true, $current );
		update_post_meta( $post_id, '_slcf_settings', $settings );
		if ( ! empty( $raw['remove_legacy_script'] ) ) {
			delete_post_meta( $post_id, '_slcf_legacy_script' );
		}
	}

	/**
	 * Resolve a next-step input.
	 *
	 * @param mixed $v Raw.
	 * @return string|int
	 */
	private static function clean_next( $v ) {
		if ( is_array( $v ) ) {
			if ( isset( $v['sel'] ) && 'url' === $v['sel'] ) {
				return isset( $v['url'] ) ? esc_url_raw( $v['url'] ) : '';
			}
			return isset( $v['sel'] ) ? absint( $v['sel'] ) : '';
		}
		if ( is_string( $v ) && 0 === strpos( $v, 'http' ) ) {
			return esc_url_raw( $v );
		}
		return $v ? absint( $v ) : '';
	}

	/**
	 * Sanitize settings for a step type.
	 *
	 * @param string $type    Type.
	 * @param array  $raw     Raw input.
	 * @param bool   $is_form From the meta box (keeps A/B data from current settings).
	 * @param array  $current Current settings.
	 * @return array
	 */
	public static function sanitize_settings( $type, $raw, $is_form = true, $current = array() ) {
		$d   = SLCF_Helper::default_step_settings( $type );
		$out = $is_form && $current ? $current : $d;
		$txt = function ( $k ) use ( $raw, &$out ) {
			if ( isset( $raw[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( $raw[ $k ] );
			}
		};
		$bool = function ( $k ) use ( $raw, &$out ) {
			if ( isset( $raw[ $k ] ) ) {
				$out[ $k ] = empty( $raw[ $k ] ) ? 0 : 1;
			}
		};
		$num = function ( $v ) {
			return '' === $v || null === $v ? '' : (float) $v;
		};
		$disc = function ( $t ) {
			return in_array( $t, array( 'none', 'percent', 'flat', 'fixed_price' ), true ) ? $t : 'none';
		};

		// Common.
		if ( isset( $raw['template'] ) && in_array( $raw['template'], array( 'canvas', 'full-width', 'default' ), true ) ) {
			$out['template'] = $raw['template'];
		}
		if ( isset( $raw['primary_color'] ) ) {
			$out['primary_color'] = SLCF_Helper::color( $raw['primary_color'], $d['primary_color'] );
		}
		unset( $out['custom_css'], $out['custom_script'] );
		if ( isset( $raw['next_step'] ) ) {
			$out['next_step'] = self::clean_next( $raw['next_step'] );
		}
		$bool( 'ab_enabled' );
		if ( isset( $raw['ab_control_weight'] ) ) {
			$out['ab_control_weight'] = min( 100, max( 0, absint( $raw['ab_control_weight'] ) ) );
		}
		if ( isset( $raw['ab_variants'] ) && is_array( $raw['ab_variants'] ) ) {
			$vars = array();
			foreach ( $raw['ab_variants'] as $v ) {
				$vid = absint( isset( $v['id'] ) ? $v['id'] : 0 );
				if ( $vid ) {
					$vars[] = array(
						'id'     => $vid,
						'weight' => min( 100, max( 0, absint( isset( $v['weight'] ) ? $v['weight'] : 50 ) ) ),
					);
				}
			}
			$out['ab_variants'] = $vars;
		}

		if ( 'checkout' === $type ) {
			if ( $is_form || isset( $raw['products'] ) ) {
				$products = array();
				foreach ( (array) ( isset( $raw['products'] ) ? $raw['products'] : array() ) as $p ) {
					$pid = absint( isset( $p['product'] ) ? $p['product'] : 0 );
					if ( ! $pid ) {
						continue;
					}
					$products[] = array(
						'product'        => $pid,
						'qty'            => max( 1, absint( isset( $p['qty'] ) ? $p['qty'] : 1 ) ),
						'discount_type'  => $disc( isset( $p['discount_type'] ) ? $p['discount_type'] : 'none' ),
						'discount_value' => $num( isset( $p['discount_value'] ) ? $p['discount_value'] : '' ),
						'subtext'        => sanitize_text_field( isset( $p['subtext'] ) ? $p['subtext'] : '' ),
						'default'        => empty( $p['default'] ) ? 0 : 1,
					);
				}
				$out['products'] = $products;
			}
			$bool( 'product_options' );
			$bool( 'options_qty' );
			if ( isset( $raw['options_type'] ) ) {
				$out['options_type'] = 'multiple' === $raw['options_type'] ? 'multiple' : 'single';
			}
			$txt( 'options_title' );

			if ( $is_form || isset( $raw['bumps'] ) ) {
				$bumps = array();
				foreach ( (array) ( isset( $raw['bumps'] ) ? $raw['bumps'] : array() ) as $b ) {
					$pid = absint( isset( $b['product'] ) ? $b['product'] : 0 );
					if ( ! $pid ) {
						continue;
					}
					$bumps[] = array(
						'enabled'        => empty( $b['enabled'] ) ? 0 : 1,
						'product'        => $pid,
						'qty'            => max( 1, absint( isset( $b['qty'] ) ? $b['qty'] : 1 ) ),
						'discount_type'  => $disc( isset( $b['discount_type'] ) ? $b['discount_type'] : 'none' ),
						'discount_value' => $num( isset( $b['discount_value'] ) ? $b['discount_value'] : '' ),
						'label'          => sanitize_text_field( isset( $b['label'] ) ? $b['label'] : '' ),
						'title'          => sanitize_text_field( isset( $b['title'] ) ? $b['title'] : '' ),
						'desc'           => wp_kses_post( isset( $b['desc'] ) ? $b['desc'] : '' ),
						'show_image'     => empty( $b['show_image'] ) ? 0 : 1,
						'position'       => isset( $b['position'], SLCF_Checkout::bump_positions()[ $b['position'] ] ) ? $b['position'] : 'before_payment',
						'style'          => isset( $b['style'] ) && in_array( $b['style'], array( 'classic', 'card', 'minimal' ), true ) ? $b['style'] : 'classic',
						'min_total'      => $num( isset( $b['min_total'] ) ? $b['min_total'] : '' ),
						'max_total'      => $num( isset( $b['max_total'] ) ? $b['max_total'] : '' ),
						'req_products'   => array_values( array_filter( array_map( 'absint', (array) ( isset( $b['req_products'] ) ? $b['req_products'] : array() ) ) ) ),
						'color'          => SLCF_Helper::color( isset( $b['color'] ) ? $b['color'] : '', '' ),
					);
				}
				$out['bumps'] = $bumps;
			}

			if ( isset( $raw['pre_offer'] ) && is_array( $raw['pre_offer'] ) ) {
				$p                = $raw['pre_offer'];
				$out['pre_offer'] = array(
					'enabled'        => empty( $p['enabled'] ) ? 0 : 1,
					'product'        => absint( isset( $p['product'] ) ? $p['product'] : 0 ),
					'qty'            => max( 1, absint( isset( $p['qty'] ) ? $p['qty'] : 1 ) ),
					'discount_type'  => $disc( isset( $p['discount_type'] ) ? $p['discount_type'] : 'none' ),
					'discount_value' => $num( isset( $p['discount_value'] ) ? $p['discount_value'] : '' ),
					'title'          => sanitize_text_field( isset( $p['title'] ) ? $p['title'] : '' ),
					'subtitle'       => sanitize_text_field( isset( $p['subtitle'] ) ? $p['subtitle'] : '' ),
					'desc'           => wp_kses_post( isset( $p['desc'] ) ? $p['desc'] : '' ),
					'accept'         => sanitize_text_field( isset( $p['accept'] ) ? $p['accept'] : '' ),
					'reject'         => sanitize_text_field( isset( $p['reject'] ) ? $p['reject'] : '' ),
				);
			}

			if ( isset( $raw['layout'] ) && in_array( $raw['layout'], array( 'two-column', 'one-column', 'multistep', 'modern' ), true ) ) {
				$out['layout'] = $raw['layout'];
			}
			$txt( 'button_text' );
			$bool( 'button_padlock' );
			$bool( 'button_total' );
			$bool( 'hide_additional' );
			if ( isset( $raw['coupon_field'] ) ) {
				$out['coupon_field'] = 'hide' === $raw['coupon_field'] ? 'hide' : 'collapsed';
			}

			if ( isset( $raw['fields'] ) && is_array( $raw['fields'] ) ) {
				$fields = array();
				foreach ( $raw['fields'] as $key => $c ) {
					$key = sanitize_key( $key );
					if ( ! preg_match( '/^(billing|shipping|order)_[a-z0-9_]+$/', $key ) ) {
						continue;
					}
					$fields[ $key ] = array(
						'enabled'     => empty( $c['enabled'] ) ? 0 : 1,
						'required'    => empty( $c['required'] ) ? 0 : 1,
						'label'       => sanitize_text_field( isset( $c['label'] ) ? $c['label'] : '' ),
						'placeholder' => sanitize_text_field( isset( $c['placeholder'] ) ? $c['placeholder'] : '' ),
						'width'       => isset( $c['width'] ) && in_array( $c['width'], array( 'wide', 'first', 'last' ), true ) ? $c['width'] : '',
						'priority'    => isset( $c['priority'] ) && '' !== $c['priority'] ? (int) $c['priority'] : '',
					);
				}
				$out['fields'] = $fields;
			}
			if ( $is_form || isset( $raw['custom_fields'] ) ) {
				$cf = array();
				foreach ( (array) ( isset( $raw['custom_fields'] ) ? $raw['custom_fields'] : array() ) as $f ) {
					$key = sanitize_key( isset( $f['key'] ) ? $f['key'] : '' );
					if ( ! $key || empty( $f['label'] ) ) {
						continue;
					}
					$cf[] = array(
						'key'      => $key,
						'label'    => sanitize_text_field( $f['label'] ),
						'type'     => isset( $f['type'] ) && in_array( $f['type'], array( 'text', 'textarea', 'select', 'radio', 'checkbox', 'email', 'tel', 'number', 'date' ), true ) ? $f['type'] : 'text',
						'options'  => sanitize_text_field( isset( $f['options'] ) ? $f['options'] : '' ),
						'section'  => isset( $f['section'] ) && in_array( $f['section'], array( 'billing', 'shipping', 'order' ), true ) ? $f['section'] : 'billing',
						'required' => empty( $f['required'] ) ? 0 : 1,
						'width'    => isset( $f['width'] ) && in_array( $f['width'], array( 'wide', 'first', 'last' ), true ) ? $f['width'] : 'wide',
						'placeholder' => '',
						'priority' => '',
					);
				}
				$out['custom_fields'] = $cf;
			}
		}

		if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
			if ( isset( $raw['product'] ) ) {
				$out['product'] = absint( $raw['product'] );
			} elseif ( $is_form ) {
				$out['product'] = 0;
			}
			if ( isset( $raw['qty'] ) ) {
				$out['qty'] = max( 1, absint( $raw['qty'] ) );
			}
			if ( isset( $raw['discount_type'] ) ) {
				$out['discount_type'] = $disc( $raw['discount_type'] );
			}
			if ( isset( $raw['discount_value'] ) ) {
				$out['discount_value'] = $num( $raw['discount_value'] );
			}
			$txt( 'accept_text' );
			$txt( 'reject_text' );
			if ( isset( $raw['accept_next'] ) ) {
				$out['accept_next'] = self::clean_next( $raw['accept_next'] );
			}
			if ( isset( $raw['reject_next'] ) ) {
				$out['reject_next'] = self::clean_next( $raw['reject_next'] );
			}
			$bool( 'skip_if_bought' );
		}

		if ( 'optin' === $type ) {
			if ( $is_form || isset( $raw['optin_fields'] ) ) {
				$out['optin_fields'] = array_values( array_intersect( (array) ( isset( $raw['optin_fields'] ) ? $raw['optin_fields'] : array() ), array( 'name', 'phone' ) ) );
			}
			$bool( 'phone_required' );
			$bool( 'optin_prefill' );
			$txt( 'optin_button' );
			if ( isset( $raw['optin_extra'] ) ) {
				$out['optin_extra'] = sanitize_textarea_field( wp_unslash( $raw['optin_extra'] ) );
			}
			$txt( 'optin_message' );
			if ( isset( $raw['optin_success'] ) ) {
				$out['optin_success'] = in_array( $raw['optin_success'], array( 'next', 'message', 'redirect' ), true ) ? $raw['optin_success'] : 'next';
			}
			if ( isset( $raw['optin_redirect'] ) ) {
				$out['optin_redirect'] = esc_url_raw( $raw['optin_redirect'] );
			}
		}

		if ( 'thankyou' === $type ) {
			$txt( 'ty_heading' );
			$bool( 'ty_show_details' );
			if ( isset( $raw['ty_redirect'] ) ) {
				$out['ty_redirect'] = esc_url_raw( $raw['ty_redirect'] );
			}
		}

		return $out;
	}
}
