<?php
/**
 * CartFlows importer: copies CartFlows (free + Pro) flows, steps, products,
 * order bumps, pre-checkout offers, upsells / downsells, store checkout and
 * abandoned carts (Woo Cart Abandonment Recovery) into SL Cart Funnel.
 *
 * Nothing in CartFlows is changed or deleted. Running it twice is safe:
 * already imported items are skipped.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
class SLCF_Importer {

	/**
	 * Errors collected while importing.
	 *
	 * @var string[]
	 */
	public static $errors = array();

	/**
	 * Init.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_urls' ), 0 );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
			add_action( 'admin_post_slcf_cf_import', array( __CLASS__, 'handle' ) );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_submenu_page( 'slcf-dashboard', __( 'Import funnels', 'sl-cart-funnel' ), __( 'Import', 'sl-cart-funnel' ), 'manage_woocommerce', 'slcf-import', array( __CLASS__, 'page' ) );
	}

	/**
	 * CartFlows flows still waiting to be imported.
	 *
	 * @return WP_Post[]
	 */
	public static function flows( $only_new = false ) {
		$flows = get_posts(
			array(
				'post_type'      => 'cartflows_flow',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		if ( $only_new ) {
			$flows = array_filter(
				$flows,
				function ( $f ) {
					return ! self::imported_id( $f->ID );
				}
			);
		}
		return array_values( $flows );
	}

	/**
	 * SL funnel created from a CartFlows flow / step.
	 *
	 * @param int $cf_id CartFlows post id.
	 * @return int
	 */
	public static function imported_id( $cf_id ) {
		$id = absint( get_post_meta( $cf_id, '_slcf_imported_to', true ) );
		return ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) ? $id : 0;
	}

	/**
	 * Show a one-time hint when CartFlows data exists.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'slcf-' ) || false !== strpos( (string) $screen->id, 'slcf-import' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::flows( true ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'CartFlows funnels found on this site.', 'sl-cart-funnel' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=slcf-import' ) ) . '">' . esc_html__( 'Import them into SL Cart Funnel', 'sl-cart-funnel' ) . '</a></p></div>';
	}

	/**
	 * Read a CartFlows meta value with several possible keys.
	 *
	 * @param int          $id   Post.
	 * @param string|array $keys Keys.
	 * @param mixed        $def  Default.
	 * @return mixed
	 */
	private static function meta( $id, $keys, $def = '' ) {
		foreach ( (array) $keys as $k ) {
			$v = get_post_meta( $id, $k, true );
			if ( '' !== $v && null !== $v && false !== $v && array() !== $v ) {
				return $v;
			}
		}
		return $def;
	}

	/**
	 * CartFlows yes/no to 1/0.
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	private static function yes( $v ) {
		return in_array( $v, array( 'yes', 'on', '1', 1, true, 'true', 'enable', 'enabled' ), true ) ? 1 : 0;
	}

	/**
	 * Product id from CartFlows formats (int, "12", array(12), array('product'=>12)).
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	private static function product_id( $v ) {
		if ( is_array( $v ) ) {
			if ( isset( $v['product'] ) ) {
				return self::product_id( $v['product'] );
			}
			$v = reset( $v );
		}
		return absint( $v );
	}

	/**
	 * Map a CartFlows discount type.
	 *
	 * @param string $t     Type.
	 * @param mixed  $value Value.
	 * @return array [type, value]
	 */
	private static function discount( $t, $value ) {
		$t = (string) $t;
		if ( '' === (string) $value || ! (float) $value ) {
			return array( 'none', '' );
		}
		if ( false !== strpos( $t, 'percent' ) ) {
			return array( 'percent', (float) $value );
		}
		if ( false !== strpos( $t, 'price' ) || false !== strpos( $t, 'flat' ) || false !== strpos( $t, 'amount' ) ) {
			return array( 'flat', (float) $value );
		}
		return array( 'none', '' );
	}

	/**
	 * Map a CartFlows bump position.
	 *
	 * @param string $p Position.
	 * @return string
	 */
	private static function bump_position( $p ) {
		$p = (string) $p;
		if ( false !== strpos( $p, 'customer' ) ) {
			return 'after_customer_details';
		}
		if ( false !== strpos( $p, 'after-order' ) || false !== strpos( $p, 'after_order' ) ) {
			return 'after_order_review';
		}
		if ( false !== strpos( $p, 'before-checkout' ) || false !== strpos( $p, 'before_checkout' ) || false !== strpos( $p, 'before-order' ) ) {
			return 'before_order_review';
		}
		return 'before_payment';
	}

	/**
	 * Build SL step settings from a CartFlows step.
	 *
	 * @param int    $cf   CartFlows step id.
	 * @param string $type SL type.
	 * @return array [settings, notes]
	 */
	public static function step_settings( $cf, $type ) {
		$s     = SLCF_Helper::default_step_settings( $type );
		$notes = array();

		$color = self::meta( $cf, array( 'wcf-primary-color', 'wcf-field-color', 'wcf-submit-button-color' ) );
		if ( $color && preg_match( '/^#[0-9a-f]{3,8}$/i', $color ) ) {
			$s['primary_color'] = $color;
		}
		// CartFlows custom scripts are not run by this plugin: keep a copy for the owner to move.
		$script = self::meta( $cf, array( 'wcf-custom-script' ) );
		if ( $script ) {
			$s['_legacy_script'] = (string) $script;
			$notes[]             = __( 'custom script kept for you to copy (not run)', 'sl-cart-funnel' );
		}

		if ( 'checkout' === $type ) {
			$products = (array) self::meta( $cf, array( 'wcf-checkout-products' ), array() );
			foreach ( $products as $p ) {
				$pid = self::product_id( is_array( $p ) && isset( $p['product'] ) ? $p['product'] : $p );
				if ( ! $pid ) {
					continue;
				}
				$d               = self::discount( isset( $p['discount_type'] ) ? $p['discount_type'] : '', isset( $p['discount_value'] ) ? $p['discount_value'] : '' );
				$s['products'][] = array(
					'product'        => $pid,
					'qty'            => max( 1, absint( isset( $p['quantity'] ) ? $p['quantity'] : 1 ) ),
					'discount_type'  => $d[0],
					'discount_value' => $d[1],
					'default'        => 0,
					'subtext'        => '',
				);
			}
			$notes[] = sprintf( /* translators: %d: count */ _n( '%d product', '%d products', count( $s['products'] ), 'sl-cart-funnel' ), count( $s['products'] ) );

			// Product options.
			if ( self::yes( self::meta( $cf, array( 'wcf-enable-product-options' ) ) ) ) {
				$s['product_options'] = 1;
				$cond                 = (string) self::meta( $cf, array( 'wcf-product-options' ), 'force-all' );
				$s['options_type']    = false !== strpos( $cond, 'single' ) ? 'single' : ( false !== strpos( $cond, 'multiple' ) ? 'multiple' : 'all' );
				$title                = self::meta( $cf, array( 'wcf-product-opt-title' ) );
				if ( $title ) {
					$s['options_title'] = $title;
				}
				$notes[] = __( 'product options', 'sl-cart-funnel' );
			}

			// Order bumps (Pro, multiple).
			$bumps = self::meta( $cf, array( 'wcf-order-bumps' ), array() );
			foreach ( (array) $bumps as $b ) {
				if ( ! is_array( $b ) ) {
					continue;
				}
				$pid = self::product_id( isset( $b['product'] ) ? $b['product'] : 0 );
				if ( ! $pid ) {
					continue;
				}
				$d            = self::discount( isset( $b['discount_type'] ) ? $b['discount_type'] : '', isset( $b['discount_value'] ) ? $b['discount_value'] : '' );
				$s['bumps'][] = array(
					'enabled'        => isset( $b['status'] ) ? self::yes( $b['status'] ) : 1,
					'product'        => $pid,
					'qty'            => max( 1, absint( isset( $b['quantity'] ) ? $b['quantity'] : 1 ) ),
					'discount_type'  => $d[0],
					'discount_value' => $d[1],
					'label'          => ! empty( $b['checkbox_label'] ) ? $b['checkbox_label'] : ( ! empty( $b['label'] ) ? $b['label'] : __( 'Yes, add this to my order!', 'sl-cart-funnel' ) ),
					'title'          => ! empty( $b['hl_text'] ) ? $b['hl_text'] : ( ! empty( $b['title_text'] ) ? $b['title_text'] : '' ),
					'desc'           => ! empty( $b['desc_text'] ) ? $b['desc_text'] : '',
					'show_image'     => isset( $b['enable_show_image'] ) ? self::yes( $b['enable_show_image'] ) : 1,
					'position'       => self::bump_position( isset( $b['position'] ) ? $b['position'] : '' ),
					'style'          => 'classic',
					'min_total'      => '',
					'max_total'      => '',
					'req_products'   => array(),
					'color'          => '',
				);
			}
			// Order bump (legacy single).
			if ( ! $s['bumps'] && self::yes( self::meta( $cf, array( 'wcf-order-bump' ) ) ) ) {
				$pid = self::product_id( self::meta( $cf, array( 'wcf-order-bump-product' ) ) );
				if ( $pid ) {
					$d            = self::discount( self::meta( $cf, array( 'wcf-order-bump-discount' ) ), self::meta( $cf, array( 'wcf-order-bump-discount-value' ) ) );
					$s['bumps'][] = array(
						'enabled'        => 1,
						'product'        => $pid,
						'qty'            => max( 1, absint( self::meta( $cf, array( 'wcf-order-bump-product-quantity' ), 1 ) ) ),
						'discount_type'  => $d[0],
						'discount_value' => $d[1],
						'label'          => self::meta( $cf, array( 'wcf-order-bump-label' ), __( 'Yes, add this to my order!', 'sl-cart-funnel' ) ),
						'title'          => self::meta( $cf, array( 'wcf-order-bump-hl-text' ) ),
						'desc'           => self::meta( $cf, array( 'wcf-order-bump-desc' ) ),
						'show_image'     => 1,
						'position'       => self::bump_position( self::meta( $cf, array( 'wcf-order-bump-position' ) ) ),
						'style'          => 'classic',
						'min_total'      => '',
						'max_total'      => '',
						'req_products'   => array(),
						'color'          => '',
					);
				}
			}
			if ( $s['bumps'] ) {
				$notes[] = sprintf( /* translators: %d: count */ _n( '%d order bump', '%d order bumps', count( $s['bumps'] ), 'sl-cart-funnel' ), count( $s['bumps'] ) );
			}

			// Pre-checkout offer.
			if ( self::yes( self::meta( $cf, array( 'wcf-pre-checkout-offer' ) ) ) ) {
				$pid = self::product_id( self::meta( $cf, array( 'wcf-pre-checkout-offer-product' ) ) );
				if ( $pid ) {
					$d                = self::discount( self::meta( $cf, array( 'wcf-pre-checkout-offer-discount' ) ), self::meta( $cf, array( 'wcf-pre-checkout-offer-discount-value' ) ) );
					$s['pre_offer']   = array(
						'enabled'        => 1,
						'product'        => $pid,
						'qty'            => 1,
						'discount_type'  => $d[0],
						'discount_value' => $d[1],
						'title'          => self::meta( $cf, array( 'wcf-pre-checkout-offer-popup-title' ), $s['pre_offer']['title'] ),
						'subtitle'       => self::meta( $cf, array( 'wcf-pre-checkout-offer-popup-sub-title' ), $s['pre_offer']['subtitle'] ),
						'desc'           => self::meta( $cf, array( 'wcf-pre-checkout-offer-desc' ) ),
						'accept'         => self::meta( $cf, array( 'wcf-pre-checkout-offer-popup-btn-text' ), $s['pre_offer']['accept'] ),
						'reject'         => self::meta( $cf, array( 'wcf-pre-checkout-offer-popup-skip-btn-text' ), $s['pre_offer']['reject'] ),
					);
					$notes[] = __( 'pre-checkout offer', 'sl-cart-funnel' );
				}
			}

			$layout = (string) self::meta( $cf, array( 'wcf-checkout-layout' ) );
			if ( $layout ) {
				$map         = array(
					'one-column'         => 'one-column',
					'two-column'         => 'two-column',
					'modern-checkout'    => 'modern',
					'modern-one-column'  => 'modern',
					'multistep-checkout' => 'multistep',
					'two-step'           => 'multistep',
				);
				$s['layout'] = isset( $map[ $layout ] ) ? $map[ $layout ] : 'two-column';
			}
			$btn = self::meta( $cf, array( 'wcf-checkout-place-order-button-text' ) );
			if ( $btn ) {
				$s['button_text'] = $btn;
			}
			if ( 'yes' === self::meta( $cf, array( 'wcf-show-coupon-field' ) ) ) {
				$s['coupon_field'] = 'collapsed';
			} elseif ( 'no' === self::meta( $cf, array( 'wcf-show-coupon-field' ) ) ) {
				$s['coupon_field'] = 'hidden';
			}
		}

		if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
			$offer = self::meta( $cf, array( 'wcf-offer-product' ) );
			$pid   = self::product_id( $offer );
			if ( $pid ) {
				$s['product'] = $pid;
				$s['qty']     = max( 1, absint( self::meta( $cf, array( 'wcf-offer-quantity' ), 1 ) ) );
				$d            = self::discount( self::meta( $cf, array( 'wcf-offer-discount' ) ), self::meta( $cf, array( 'wcf-offer-discount-value' ) ) );
				$s['discount_type']  = $d[0];
				$s['discount_value'] = $d[1];
				$notes[]             = sprintf( /* translators: %s: product */ __( 'offer: %s', 'sl-cart-funnel' ), get_the_title( $pid ) );
			}
			$s['_cf_yes'] = absint( self::meta( $cf, array( 'wcf-yes-next-step' ) ) );
			$s['_cf_no']  = absint( self::meta( $cf, array( 'wcf-no-next-step' ) ) );
		}

		if ( 'thankyou' === $type ) {
			$heading = self::meta( $cf, array( 'wcf-tq-text' ) );
			if ( $heading ) {
				$s['ty_heading'] = $heading;
			}
			if ( self::yes( self::meta( $cf, array( 'wcf-show-tq-redirect-section' ) ) ) ) {
				$s['ty_redirect'] = esc_url_raw( (string) self::meta( $cf, array( 'wcf-tq-redirect-link' ) ) );
			}
		}

		if ( 'optin' === $type ) {
			$btn = self::meta( $cf, array( 'wcf-submit-button-text' ) );
			if ( $btn ) {
				$s['optin_button'] = $btn;
			}
		}

		return array( $s, $notes );
	}

	/**
	 * Map CartFlows step type.
	 *
	 * @param int $cf Step id.
	 * @return string
	 */
	public static function step_type( $cf ) {
		$t   = (string) self::meta( $cf, array( 'wcf-step-type' ), 'landing' );
		$map = array(
			'landing'  => 'landing',
			'checkout' => 'checkout',
			'upsell'   => 'upsell',
			'downsell' => 'downsell',
			'thankyou' => 'thankyou',
			'optin'    => 'optin',
		);
		return isset( $map[ $t ] ) ? $map[ $t ] : 'landing';
	}

	/**
	 * Ordered CartFlows steps of a flow.
	 *
	 * @param int $flow Flow id.
	 * @return int[]
	 */
	public static function flow_steps( $flow ) {
		$ids   = array();
		$steps = get_post_meta( $flow, 'wcf-steps', true );
		foreach ( (array) $steps as $st ) {
			$id = is_array( $st ) ? absint( isset( $st['id'] ) ? $st['id'] : 0 ) : absint( $st );
			if ( $id && 'cartflows_step' === get_post_type( $id ) ) {
				$ids[] = $id;
			}
		}
		if ( ! $ids ) {
			$ids = get_posts(
				array(
					'post_type'      => 'cartflows_step',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'menu_order ID',
					'order'          => 'ASC',
					'meta_key'       => 'wcf-flow-id', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => $flow, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
		}
		return array_map( 'absint', $ids );
	}

	/**
	 * Copy page content meta (Elementor, page template, etc).
	 *
	 * @param int $from Source.
	 * @param int $to   Target.
	 */
	private static function copy_content_meta( $from, $to ) {
		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_slcf_imported_to', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets' );
		foreach ( get_post_meta( $from ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) || 0 === strpos( $key, 'wcf-' ) || 0 === strpos( $key, 'wcf_' ) || 0 === strpos( $key, '_slcf_' ) || 0 === strpos( $key, 'cartflows' ) ) {
				continue;
			}
			foreach ( $values as $v ) {
				// Keep slashes in Elementor JSON.
				add_post_meta( $to, $key, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
	}

	/**
	 * Builder widgets and shortcodes used in a page (shown in the report).
	 *
	 * @param int $id Post.
	 * @return string[]
	 */
	public static function content_parts( $id ) {
		$out  = array();
		$data = (string) get_post_meta( $id, '_elementor_data', true );
		if ( $data && preg_match_all( '/"widgetType":"([a-z0-9_-]+)"/i', $data, $m ) ) {
			$w = array_values( array_filter( array_unique( $m[1] ), function ( $t ) { return false !== strpos( $t, 'cartflows' ) || false !== strpos( $t, 'checkout' ) || false !== strpos( $t, 'offer' ) || false !== strpos( $t, 'optin' ) || false !== strpos( $t, 'order' ) || false !== strpos( $t, 'next-step' ); } ) );
			if ( $w ) {
				$out[] = 'elementor: ' . implode( ' ', $w );
			}
		}
		$content = (string) get_post_field( 'post_content', $id ) . $data;
		if ( preg_match_all( '/\[(cartflows_[a-z0-9_]+)/i', $content, $m ) ) {
			$out[] = 'shortcodes: ' . implode( ' ', array_unique( $m[1] ) );
		}
		if ( preg_match_all( '/<!-- wp:(wcfb?\/[a-z0-9-]+|cartflows\/[a-z0-9-]+)/i', $content, $m ) ) {
			$out[] = 'blocks: ' . implode( ' ', array_unique( $m[1] ) );
		}
		return $out;
	}

	/**
	 * Import one flow.
	 *
	 * @param WP_Post $flow Flow.
	 * @return array Report row.
	 */
	public static function import_flow( $flow ) {
		$existing = self::imported_id( $flow->ID );
		if ( $existing ) {
			return array( 'flow' => $flow->post_title, 'funnel' => $existing, 'skipped' => true, 'steps' => array() );
		}
		$funnel_id = wp_insert_post(
			array(
				'post_type'   => 'slcf_funnel',
				'post_title'  => $flow->post_title,
				'post_status' => 'publish' === $flow->post_status ? 'publish' : 'draft',
			),
			true
		);
		if ( is_wp_error( $funnel_id ) ) {
			return array( 'flow' => $flow->post_title, 'error' => $funnel_id->get_error_message(), 'steps' => array() );
		}
		update_post_meta( $funnel_id, '_slcf_cf_source', $flow->ID );
		update_post_meta( $flow->ID, '_slcf_imported_to', $funnel_id );

		$map    = array();
		$report = array();
		$new    = array();
		foreach ( self::flow_steps( $flow->ID ) as $cf ) {
			$post = get_post( $cf );
			if ( ! $post ) {
				continue;
			}
			$type          = self::step_type( $cf );
			list( $s, $n ) = self::step_settings( $cf, $type );
			$id            = wp_insert_post(
				array(
					'post_type'    => 'slcf_step',
					'post_title'   => $post->post_title,
					'post_name'    => $post->post_name,
					'post_content' => $post->post_content,
					'post_excerpt' => $post->post_excerpt,
					'post_status'  => $post->post_status,
					'menu_order'   => $post->menu_order,
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$report[] = array( 'title' => $post->post_title, 'type' => $type, 'error' => $id->get_error_message() );
				continue;
			}
			self::copy_content_meta( $cf, $id );
			update_post_meta( $id, '_slcf_funnel_id', $funnel_id );
			update_post_meta( $id, '_slcf_step_type', $type );
			update_post_meta( $id, '_slcf_cf_source', $cf );
			update_post_meta( $id, '_slcf_cf_slug', $post->post_name );
			update_post_meta( $cf, '_slcf_imported_to', $id );
			$n = array_merge( $n, self::content_parts( $id ) );
			// Pages built in Elementor / the block editor keep their own design; use the full-width canvas.
			$s['template'] = 'canvas';
			$new[ $id ]    = $s;
			$map[ $cf ]    = $id;
			$report[]      = array(
				'title' => $post->post_title,
				'type'  => $type,
				'id'    => $id,
				'notes' => $n,
			);
		}

		// Second pass: remap yes / no next steps, save settings.
		foreach ( $new as $id => $s ) {
			foreach ( array( '_cf_yes' => 'accept_next', '_cf_no' => 'reject_next' ) as $k => $target ) {
				if ( ! empty( $s[ $k ] ) && isset( $map[ $s[ $k ] ] ) ) {
					$s[ $target ] = (string) $map[ $s[ $k ] ];
				}
				unset( $s[ $k ] );
			}
			if ( ! empty( $s['_legacy_script'] ) ) {
				update_post_meta( $id, '_slcf_legacy_script', $s['_legacy_script'] );
			}
			unset( $s['_legacy_script'] );
			update_post_meta( $id, '_slcf_settings', $s );
		}
		update_post_meta( $funnel_id, '_slcf_steps', array_values( $map ) );

		// Store checkout.
		$store = absint( get_option( '_cartflows_store_checkout' ) );
		if ( ! $store ) {
			$common = get_option( '_cartflows_common', array() );
			$store  = is_array( $common ) && ! empty( $common['global_checkout'] ) ? absint( $common['global_checkout'] ) : 0;
			if ( $store && 'cartflows_step' === get_post_type( $store ) ) {
				$store = absint( get_post_meta( $store, 'wcf-flow-id', true ) );
			}
		}
		if ( $store === $flow->ID ) {
			$all                   = get_option( 'slcf_settings', array() );
			$all                   = is_array( $all ) ? $all : array();
			$all['store_checkout'] = $funnel_id;
			update_option( 'slcf_settings', $all, false );
			SLCF_Helper::flush_settings();
		}

		return array( 'flow' => $flow->post_title, 'funnel' => $funnel_id, 'steps' => $report, 'store' => $store === $flow->ID );
	}

	/**
	 * Import abandoned carts from Woo Cart Abandonment Recovery.
	 *
	 * @return int Imported.
	 */
	public static function import_carts() {
		global $wpdb;
		$src = $wpdb->prefix . 'cartflows_ca_cart_abandonment';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $src ) ) !== $src ) {
			return 0;
		}
		$rows  = $wpdb->get_results( "SELECT * FROM {$src} ORDER BY id ASC LIMIT 5000" );
		$table = $wpdb->prefix . 'slcf_carts';
		$count = 0;
		foreach ( (array) $rows as $r ) {
			$token = 'cf' . substr( md5( 'cfca' . $r->id . ( isset( $r->session_id ) ? $r->session_id : '' ) ), 0, 30 );
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE token = %s", $token ) ) ) {
				continue;
			}
			$other    = maybe_unserialize( isset( $r->other_fields ) ? $r->other_fields : '' );
			$other    = is_array( $other ) ? $other : array();
			$contents = array();
			foreach ( (array) maybe_unserialize( $r->cart_contents ) as $item ) {
				if ( ! is_array( $item ) || empty( $item['product_id'] ) ) {
					continue;
				}
				$contents[] = array(
					'product_id'   => (int) $item['product_id'],
					'variation_id' => isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0,
					'quantity'     => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
					'variation'    => isset( $item['variation'] ) ? (array) $item['variation'] : array(),
					'line_total'   => ( isset( $item['line_total'] ) ? (float) $item['line_total'] : 0 ) + ( isset( $item['line_tax'] ) ? (float) $item['line_tax'] : 0 ),
				);
			}
			$status_map = array(
				'normal'    => 'tracking',
				'abandoned' => 'abandoned',
				'completed' => 'recovered',
				'lost'      => 'lost',
			);
			$status     = isset( $status_map[ $r->order_status ] ) ? $status_map[ $r->order_status ] : 'abandoned';
			$time       = ! empty( $r->time ) ? get_gmt_from_date( $r->time ) : current_time( 'mysql', true );
			$checkout   = ! empty( $r->checkout_id ) ? get_permalink( absint( $r->checkout_id ) ) : '';
			$step       = ! empty( $r->checkout_id ) ? self::imported_id( absint( $r->checkout_id ) ) : 0;
			if ( $step ) {
				$checkout = get_permalink( $step );
			}
			$ok = $wpdb->insert(
				$table,
				array(
					'token'         => $token,
					'email'         => (string) $r->email,
					'phone'         => isset( $other['wcf_phone_number'] ) ? (string) $other['wcf_phone_number'] : '',
					'first_name'    => isset( $other['wcf_first_name'] ) ? (string) $other['wcf_first_name'] : '',
					'last_name'     => isset( $other['wcf_last_name'] ) ? (string) $other['wcf_last_name'] : '',
					'cart_contents' => wp_json_encode( $contents ),
					'cart_total'    => (float) $r->cart_total,
					'currency'      => get_woocommerce_currency(),
					'checkout_url'  => $checkout ? $checkout : wc_get_checkout_url(),
					'fields'        => wp_json_encode( $other ),
					'status'        => $status,
					'sent_emails'   => '[]',
					'unsubscribed'  => ! empty( $r->unsubscribed ) ? 1 : 0,
					'coupon_code'   => isset( $r->coupon_code ) ? (string) $r->coupon_code : '',
					'created_at'    => $time,
					'updated_at'    => $time,
					'abandoned_at'  => 'tracking' === $status ? null : $time,
				)
			);
			if ( $ok ) {
				++$count;
			} elseif ( $wpdb->last_error ) {
				self::$errors[] = $wpdb->last_error;
			}
		}
		// phpcs:enable
		return $count;
	}

	/**
	 * Link past CartFlows orders to the imported funnels (for analytics).
	 *
	 * @return int Orders linked.
	 */
	public static function link_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$count = 0;
		$ids   = wc_get_orders(
			array(
				'limit'      => 2000,
				'return'     => 'ids',
				'meta_query' => array( array( 'key' => '_wcf_flow_id', 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( (array) $ids as $oid ) {
			$order = wc_get_order( $oid );
			if ( ! $order || $order->get_meta( '_slcf_funnel_id' ) ) {
				continue;
			}
			$funnel = self::imported_id( absint( $order->get_meta( '_wcf_flow_id' ) ) );
			if ( ! $funnel ) {
				continue;
			}
			$order->update_meta_data( '_slcf_funnel_id', $funnel );
			$step = self::imported_id( absint( $order->get_meta( '_wcf_checkout_id' ) ) );
			if ( $step ) {
				$order->update_meta_data( '_slcf_checkout_id', $step );
			}
			$order->save();
			++$count;
		}
		return $count;
	}

	/**
	 * Handle the import form.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'sl-cart-funnel' ) );
		}
		check_admin_referer( 'slcf_cf_import' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$picked = isset( $_POST['flows'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['flows'] ) ) : array();
		$carts  = ! empty( $_POST['carts'] );
		// phpcs:enable
		$result = array( 'flows' => array(), 'carts' => 0, 'orders' => 0, 'time' => time() );
		foreach ( self::flows() as $flow ) {
			if ( in_array( $flow->ID, $picked, true ) ) {
				$result['flows'][] = self::import_flow( $flow );
			}
		}
		if ( $carts ) {
			$result['carts'] = self::import_carts();
		}
		$result['orders'] = self::link_orders();
		$result['errors'] = array_slice( array_unique( self::$errors ), 0, 5 );
		update_option( 'slcf_cf_import_report', $result, false );
		flush_rewrite_rules( false );
		wp_safe_redirect( admin_url( 'admin.php?page=slcf-import&done=1' ) );
		exit;
	}

	/**
	 * Old CartFlows step URLs (/step/slug/) => new SL step URLs (301).
	 */
	public static function redirect_old_urls() {
		if ( ! is_404() || post_type_exists( 'cartflows_step' ) ) {
			return;
		}
		$path  = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$parts = explode( '/', $path );
		if ( count( $parts ) < 2 ) {
			return;
		}
		$slug = sanitize_title( end( $parts ) );
		$base = prev( $parts );
		$perm = get_option( '_cartflows_permalink', array() );
		$want = is_array( $perm ) && ! empty( $perm['permalink'] ) ? trim( $perm['permalink'], '/' ) : 'step';
		if ( $base !== $want || ! $slug ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'slcf_step',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_slcf_cf_slug', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( ! $ids ) {
			return;
		}
		$url = get_permalink( $ids[0] );
		if ( ! empty( $_SERVER['QUERY_STRING'] ) ) {
			$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) );
		}
		wp_safe_redirect( $url, 301, 'SL Cart Funnel' );
		exit;
	}

	/**
	 * Admin page.
	 */
	public static function page() {
		$flows  = self::flows();
		$report = get_option( 'slcf_cf_import_report' );
		global $wpdb;
		$src       = $wpdb->prefix . 'cartflows_ca_cart_abandonment';
		$has_carts = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $src ) ) === $src; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$in_slf    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}slcf_carts WHERE token LIKE 'cf%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n_carts   = $has_carts ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$src}" ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$types     = SLCF_Helper::step_types();
		?>
		<div class="wrap slf-wrap">
			<?php SLCF_Admin::header( 'slcf-import' ); ?>
			<div class="slf-page-head"><h1 class="slf-h1"><?php esc_html_e( 'Import funnels', 'sl-cart-funnel' ); ?></h1></div>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$source  = isset( $_GET['source'] ) ? sanitize_key( $_GET['source'] ) : 'cartflows';
			$sources = array(
				'cartflows' => array( __( 'CartFlows', 'sl-cart-funnel' ), __( 'Flows, steps, bumps, offers and abandoned carts', 'sl-cart-funnel' ), (bool) $flows ),
				'funnelkit' => array( __( 'FunnelKit', 'sl-cart-funnel' ), __( 'Funnels, checkouts, bumps and upsell offers', 'sl-cart-funnel' ), SLCF_Importer_FK::available() ),
				'file'      => array( __( 'SL Cart Funnel file', 'sl-cart-funnel' ), __( 'A .json export from another site', 'sl-cart-funnel' ), true ),
			);
			if ( ! isset( $sources[ $source ] ) ) {
				$source = 'cartflows';
			}
			?>
			<div class="slf-sources" role="tablist">
				<?php foreach ( $sources as $key => $src_info ) : ?>
					<a role="tab" aria-selected="<?php echo $key === $source ? 'true' : 'false'; ?>" class="slf-source<?php echo $key === $source ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-import&source=' . $key ) ); ?>">
						<strong><?php echo esc_html( $src_info[0] ); ?></strong>
						<span><?php echo esc_html( $src_info[1] ); ?></span>
						<em class="<?php echo $src_info[2] ? 'is-found' : ''; ?>"><?php echo 'file' === $key ? esc_html__( 'Upload', 'sl-cart-funnel' ) : ( $src_info[2] ? esc_html__( 'Data found', 'sl-cart-funnel' ) : esc_html__( 'Not found', 'sl-cart-funnel' ) ); ?></em>
					</a>
				<?php endforeach; ?>
			</div>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( ! empty( $_GET['done'] ) && is_array( $report ) ) : ?>
				<div class="slf-card">
					<h2><?php esc_html_e( 'Import report', 'sl-cart-funnel' ); ?></h2>
					<?php foreach ( $report['flows'] as $f ) : ?>
						<p><strong><?php echo esc_html( $f['flow'] ); ?></strong>
						<?php if ( ! empty( $f['error'] ) ) : ?>
							<span class="slf-badge slf-badge-red"><?php echo esc_html( $f['error'] ); ?></span>
						<?php elseif ( ! empty( $f['skipped'] ) ) : ?>
							<span class="slf-muted"><?php esc_html_e( 'already imported', 'sl-cart-funnel' ); ?></span>
						<?php else : ?>
							&rarr; <a href="<?php echo esc_url( admin_url( 'admin.php?page=slcf-funnels&funnel=' . $f['funnel'] ) ); ?>"><?php esc_html_e( 'open funnel', 'sl-cart-funnel' ); ?></a>
							<?php if ( ! empty( $f['store'] ) ) : ?><span class="slf-badge"><?php esc_html_e( 'store checkout', 'sl-cart-funnel' ); ?></span><?php endif; ?>
						<?php endif; ?>
						</p>
						<ul class="slf-list">
							<?php foreach ( $f['steps'] as $st ) : ?>
								<li><?php echo esc_html( ( isset( $types[ $st['type'] ] ) ? $types[ $st['type'] ] : $st['type'] ) . ': ' . $st['title'] ); ?>
								<?php if ( ! empty( $st['id'] ) ) : ?> &middot; <a href="<?php echo esc_url( get_permalink( $st['id'] ) ); ?>" target="_blank"><?php esc_html_e( 'view', 'sl-cart-funnel' ); ?></a><?php endif; ?>
								<?php if ( ! empty( $st['notes'] ) ) : ?> <span class="slf-muted">(<?php echo esc_html( implode( ', ', $st['notes'] ) ); ?>)</span><?php endif; ?>
								<?php if ( ! empty( $st['error'] ) ) : ?> <span class="slf-badge slf-badge-red"><?php echo esc_html( $st['error'] ); ?></span><?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endforeach; ?>
					<p><?php echo esc_html( sprintf( /* translators: 1: carts 2: orders */ __( 'Abandoned carts imported: %1$d. Past orders linked to funnels: %2$d.', 'sl-cart-funnel' ), $report['carts'], $report['orders'] ) ); ?></p>
					<?php if ( ! empty( $report['errors'] ) ) : ?>
						<p class="slf-badge slf-badge-red"><?php echo esc_html( implode( ' | ', $report['errors'] ) ); ?></p>
					<?php endif; ?>
					<p class="slf-muted"><?php echo ( isset( $report['source'] ) && 'funnelkit' === $report['source'] ) ? esc_html__( 'Old FunnelKit links now redirect to the new funnel pages once FunnelKit is deactivated. Nothing in FunnelKit was changed or deleted.', 'sl-cart-funnel' ) : esc_html__( 'Old CartFlows links (/step/...) now redirect to the new funnel pages once CartFlows is deactivated. Nothing in CartFlows was changed or deleted.', 'sl-cart-funnel' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( 'funnelkit' === $source ) : ?>
				<?php SLCF_Importer_FK::page(); ?>
			<?php elseif ( 'file' === $source ) : ?>
				<div class="slf-card">
					<p><?php esc_html_e( 'Upload a funnel exported from SL Cart Funnel (Funnels, ..., Export). Steps, designs, products and settings are copied.', 'sl-cart-funnel' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
						<?php wp_nonce_field( 'slcf_import_funnel' ); ?>
						<input type="hidden" name="action" value="slcf_import_funnel" />
						<p><input type="file" name="slcf_file" accept=".json,application/json" required /></p>
						<p><label><input type="checkbox" name="as_template" value="1" /> <?php esc_html_e( 'Add to my templates instead', 'sl-cart-funnel' ); ?></label></p>
						<p><button class="button button-primary"><?php esc_html_e( 'Import file', 'sl-cart-funnel' ); ?></button></p>
					</form>
				</div>
			<?php else : ?>
			<div class="slf-card">
				<?php if ( ! $flows ) : ?>
					<p class="slf-muted"><?php esc_html_e( 'No CartFlows funnels found on this site.', 'sl-cart-funnel' ); ?></p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="slcf_cf_import" />
						<?php wp_nonce_field( 'slcf_cf_import' ); ?>
						<p><?php esc_html_e( 'Pick the CartFlows funnels to copy. Steps, page designs (Elementor or blocks), products, order bumps, pre-checkout offers, upsells, downsells and the store checkout are copied. CartFlows stays untouched.', 'sl-cart-funnel' ); ?></p>
						<table class="slf-table widefat">
							<thead><tr><th style="width:30px"></th><th><?php esc_html_e( 'CartFlows funnel', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Steps', 'sl-cart-funnel' ); ?></th><th><?php esc_html_e( 'Status', 'sl-cart-funnel' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $flows as $flow ) : ?>
								<?php $done = self::imported_id( $flow->ID ); ?>
								<tr>
									<td><input type="checkbox" name="flows[]" value="<?php echo esc_attr( $flow->ID ); ?>" <?php checked( ! $done ); ?> <?php disabled( (bool) $done ); ?> /></td>
									<td><strong><?php echo esc_html( $flow->post_title ); ?></strong></td>
									<td>
										<?php
										$labels = array();
										foreach ( self::flow_steps( $flow->ID ) as $sid ) {
											$t        = self::step_type( $sid );
											$labels[] = ( isset( $types[ $t ] ) ? $types[ $t ] : $t ) . ': ' . get_the_title( $sid );
										}
										echo esc_html( implode( ' → ', $labels ) );
										?>
									</td>
									<td><?php echo $done ? '<a href="' . esc_url( admin_url( 'admin.php?page=slcf-funnels&funnel=' . $done ) ) . '">' . esc_html__( 'Imported', 'sl-cart-funnel' ) . '</a>' : esc_html__( 'Not imported', 'sl-cart-funnel' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<?php if ( $has_carts ) : ?>
							<p class="slf-muted"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Carts already copied from Cart Abandonment Recovery: %d', 'sl-cart-funnel' ), $in_slf ) ); ?></p>
							<p><label><input type="checkbox" name="carts" value="1" checked /> <?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Also import %d carts from Woo Cart Abandonment Recovery', 'sl-cart-funnel' ), $n_carts ) ); ?></label></p>
						<?php endif; ?>
						<p><button class="button button-primary"><?php esc_html_e( 'Import now', 'sl-cart-funnel' ); ?></button></p>
					</form>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
