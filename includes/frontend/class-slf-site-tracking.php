<?php
/**
 * Whole-site tracking: one place for Google Tag Manager, GA4, Meta Pixel and TikTok.
 *
 * Settings > Tracking & Pixels > Tracking method:
 *   funnel  Classic (before 2.0): pixels on funnel pages only. This class stays off.
 *   gtm     Loads Google Tag Manager and fills the dataLayer on every page (GA4 ecommerce format).
 *           Tags are set up in GTM; a ready container can be downloaded from the settings.
 *   direct  Loads GA4, Meta Pixel and TikTok Pixel itself and sends the same events to them.
 *
 * Events: view_item_list, select_item, view_item, add_to_cart, remove_from_cart, view_cart,
 * begin_checkout, add_shipping_info, add_payment_info, purchase (WooCommerce thank-you page,
 * funnel steps, upsell / downsell orders and offers added to an order), add_to_wishlist,
 * generate_lead (Elementor, WPForms, Contact Form 7, SL optin, SL Smart Chat), email / phone /
 * WhatsApp / social clicks, chat events, login, sign_up, checkout_error and more.
 * Purchases and form leads use the same event id as the server (Conversions API), so each counts once.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site tracking.
 */
class SLCF_Site_Tracking {

	/**
	 * Products printed in product grids on this page, keyed by product ID.
	 *
	 * @var array
	 */
	private static $list_items = array();

	/**
	 * Tracking method: funnel | gtm | direct.
	 *
	 * @return string
	 */
	public static function method() {
		$m = (string) SLCF_Helper::setting( 'tracking_method', 'funnel' );
		return in_array( $m, array( 'gtm', 'direct' ), true ) ? $m : 'funnel';
	}

	/**
	 * Is whole-site tracking on?
	 *
	 * @return bool
	 */
	public static function active() {
		return SLCF_Helper::module( 'tracking' ) && 'funnel' !== self::method();
	}

	/**
	 * Clean GTM container id.
	 *
	 * @return string
	 */
	public static function gtm_id() {
		$id = preg_replace( '/[^A-Z0-9\-]/', '', strtoupper( (string) SLCF_Helper::setting( 'gtm_id' ) ) );
		return 0 === strpos( $id, 'GTM-' ) ? $id : '';
	}

	/**
	 * GA4 id the plugin loads itself (direct method), '' when Site Kit keeps GA4.
	 *
	 * @return string
	 */
	public static function ga4_id() {
		if ( SLCF_Helper::setting( 'sitekit_ga4' ) && self::sitekit_active() ) {
			return '';
		}
		$id = preg_replace( '/[^A-Z0-9\-]/', '', strtoupper( (string) SLCF_Helper::setting( 'ga4_id' ) ) );
		return 0 === strpos( $id, 'G-' ) ? $id : '';
	}

	/**
	 * Is Site Kit active?
	 *
	 * @return bool
	 */
	public static function sitekit_active() {
		return defined( 'GOOGLESITEKIT_VERSION' );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'noscript' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 99 );
		add_action( 'woocommerce_after_shop_loop_item', array( __CLASS__, 'collect_loop_product' ), 99 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'collect_loop_link' ), 99, 2 );
		add_action( 'wp_login', array( __CLASS__, 'flag_login' ), 10, 2 );
		add_action( 'user_register', array( __CLASS__, 'flag_signup' ), 10, 1 );
		add_action( 'wp', array( __CLASS__, 'take_over' ), 1 );

		// Site Kit stays connected for its reports; its tags would count everything twice.
		if ( 'gtm' === self::method() || self::ga4_id() ) {
			add_filter( 'googlesitekit_analytics-4_tag_blocked', '__return_true' );
		}
		if ( 'gtm' === self::method() && self::gtm_id() ) {
			add_filter( 'googlesitekit_tagmanager_tag_blocked', '__return_true' );
		}
	}

	/**
	 * The older "SL DataLayer" code in a theme's functions.php does the same job:
	 * switch it off on the front end so nothing loads twice.
	 */
	public static function take_over() {
		if ( class_exists( 'SL_DataLayer' ) ) {
			remove_action( 'wp_head', array( 'SL_DataLayer', 'head' ), 1 );
			remove_action( 'wp_body_open', array( 'SL_DataLayer', 'gtm_noscript' ), 1 );
			remove_action( 'wp_footer', array( 'SL_DataLayer', 'footer' ), 99 );
		}
	}

	/**
	 * WooCommerce available?
	 *
	 * @return bool
	 */
	private static function wc() {
		return function_exists( 'WC' ) && function_exists( 'wc_get_product' );
	}

	/* ------------------------------------------------------------------ head */

	/**
	 * Page data, then GTM or the direct tags.
	 */
	public static function head() {
		if ( is_admin() || is_feed() || ! SLCF_Helper::tracking_consent() ) {
			return;
		}
		$page = self::page_data();
		$js   = 'window.dataLayer=window.dataLayer||[];dataLayer.push(' . wp_json_encode( $page, JSON_HEX_TAG | JSON_HEX_AMP ) . ');';
		if ( is_user_logged_in() ) {
			// Site Kit's "exclude logged-in users" opt-out would also block customers. Staff are marked
			// traffic_type=internal instead and removed by the GA4 internal-traffic filter.
			$js     .= 'for(var k in window){if(k.indexOf("ga-disable-")===0)window[k]=false}';
			$uid     = get_current_user_id();
			$pending = get_user_meta( $uid, '_sldl_event', true );
			if ( in_array( $pending, array( 'login', 'sign_up' ), true ) ) {
				delete_user_meta( $uid, '_sldl_event' );
				$js .= 'dataLayer.push({ep:null});dataLayer.push({event:"' . $pending . '",ep:{method:"website"}});';
			}
		}
		wp_print_inline_script_tag( $js, array( 'id' => 'slcf-dl-init', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'data-cfasync' => 'false' ) );

		if ( 'gtm' === self::method() ) {
			$gtm = self::gtm_id();
			if ( $gtm ) {
				echo '<link rel="preconnect" href="https://www.googletagmanager.com">' . "\n";
				wp_print_inline_script_tag(
					"(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode( $gtm ) . ');',
					array( 'id' => 'slcf-gtm', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'data-cfasync' => 'false' )
				);
			}
			return;
		}
		self::direct_tags( $page );
	}

	/**
	 * Direct method: GA4 (own dataLayer so nothing else is touched), Meta Pixel, TikTok Pixel,
	 * and a small bridge that sends every tracking event to them.
	 *
	 * @param array $page Page data.
	 */
	private static function direct_tags( $page ) {
		$ga4 = self::ga4_id();
		$fb  = preg_replace( '/\D/', '', (string) SLCF_Helper::setting( 'fb_pixel' ) );
		$tt  = preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) SLCF_Helper::setting( 'tiktok_pixel' ) ) );
		$out = '';
		if ( $ga4 ) {
			$set  = array( 'page_type' => $page['page_type'] );
			$user = array( 'user_type' => $page['user_type'] );
			if ( ! empty( $page['traffic_type'] ) ) {
				$set['traffic_type'] = $page['traffic_type'];
			}
			if ( ! empty( $page['customer_type'] ) ) {
				$user['customer_type'] = $page['customer_type'];
			}
			$cfg = array();
			if ( ! empty( $page['user_id'] ) ) {
				$cfg['user_id'] = $page['user_id'];
			}
			echo '<link rel="preconnect" href="https://www.googletagmanager.com">' . "\n";
			wp_enqueue_script( 'slcf-gtag', 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $ga4 ) . '&l=slcfGtag', array(), null, array( 'in_footer' => false, 'strategy' => 'async' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google serves the current tag.
			$out .= 'window.slcfGtag=window.slcfGtag||[];function gtag(){slcfGtag.push(arguments)}window.gtag=window.gtag||gtag;gtag("js",new Date());'
				. 'gtag("set",' . wp_json_encode( $set ) . ');gtag("set","user_properties",' . wp_json_encode( $user ) . ');'
				. 'gtag("config",' . wp_json_encode( $ga4 ) . ',' . wp_json_encode( (object) $cfg ) . ');';
		}
		if ( $fb ) {
			$out .= "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
				. 'fbq("init",' . wp_json_encode( $fb ) . ');fbq("track","PageView");';
		}
		if ( $tt ) {
			$out .= '!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};'
				. 'ttq.load(' . wp_json_encode( $tt ) . ');ttq.page();}(window,document,"ttq");';
		}
		if ( ! $out ) {
			return;
		}
		$tags = array(
			'ga4' => (bool) $ga4,
			'fb'  => (bool) $fb,
			'tt'  => (bool) $tt,
			'cur' => self::wc() ? get_woocommerce_currency() : 'INR',
		);
		$out .= 'window.SLCF_TAGS=' . wp_json_encode( $tags ) . ';' . self::bridge_js();
		wp_print_inline_script_tag( $out, array( 'id' => 'slcf-tags', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'data-cfasync' => 'false' ) );
		if ( $fb ) {
			echo '<noscript><img height="1" width="1" style="display:none" alt="" src="' . esc_url( 'https://www.facebook.com/tr?id=' . $fb . '&ev=PageView&noscript=1' ) . '"/></noscript>' . "\n";
		}
	}

	/**
	 * Bridge: every dataLayer event also goes to GA4 / Meta / TikTok (direct method only).
	 *
	 * @return string
	 */
	private static function bridge_js() {
		return <<<'JS'
(function(w){var A=w.SLCF_TAGS||{},L=w.dataLayer=w.dataLayer||[],ctx={};
var FB={view_item:'ViewContent',add_to_cart:'AddToCart',add_to_wishlist:'AddToWishlist',begin_checkout:'InitiateCheckout',add_payment_info:'AddPaymentInfo',purchase:'Purchase',generate_lead:'Lead',seolsc_lead:'Lead'};
var TT={view_item:'ViewContent',add_to_cart:'AddToCart',add_to_wishlist:'AddToWishlist',begin_checkout:'InitiateCheckout',add_payment_info:'AddPaymentInfo',purchase:'CompletePayment',generate_lead:'SubmitForm',seolsc_lead:'SubmitForm'};
function ids(a){var o=[];for(var i=0;i<a.length;i++)o.push(String(a[i].item_id));return o}
function send(o){if(!o||typeof o!=='object'||o.length!==undefined)return;if(o.slcf)ctx=o.slcf;var ev=o.event;if(!ev||/^gtm\./.test(ev))return;
var e=o.ecommerce||null,p=o.ep||null;if(ev==='seolsc_lead')p={lead_source:'chat'};var eid=(e&&e.event_id)||(p&&p.event_id)||'';
if(A.ga4&&w.gtag){var src=e||p||{},g={};for(var k in src)if(k!=='event_id')g[k]=src[k];w.gtag('event',ev==='seolsc_lead'?'generate_lead':ev,g)}
var n=FB[ev];if(n&&A.fb&&w.fbq){var d={};if(n!=='Lead'&&e){var it=e.items||[],q=0;for(var i=0;i<it.length;i++)q+=(it[i].quantity||1);d={currency:e.currency||A.cur,value:e.value||0,content_type:'product',content_ids:ids(it),contents:it.map(function(x){return{id:String(x.item_id),quantity:x.quantity||1}}),num_items:q}}
if(n==='Purchase')d.order_source=(e&&e.order_source)||ctx.order_source||'store';var fn=(e&&e.funnel_name)||ctx.funnel_name;if(fn){d.funnel_name=fn;d.funnel_id=String((e&&e.funnel_id)||ctx.funnel_id||'')}
w.fbq('track',n,d,eid?{eventID:eid}:{})}
var t=TT[ev];if(t&&A.tt&&w.ttq){var td={};if(e){var ti=e.items||[];td={currency:e.currency||A.cur,value:e.value||0,content_type:'product',contents:ti.map(function(x){return{content_id:String(x.item_id),content_name:x.item_name||'',quantity:x.quantity||1,price:x.price||0}})}}w.ttq.track(t,td,eid?{event_id:eid}:{})}}
for(var i=0;i<L.length;i++)send(L[i]);var orig=L.push;L.push=function(){for(var j=0;j<arguments.length;j++){try{send(arguments[j])}catch(x){}}return orig.apply(L,arguments)}})(window);
JS;
	}

	/**
	 * GTM noscript iframe.
	 */
	public static function noscript() {
		if ( ! SLCF_Helper::tracking_consent() ) {
			return;
		}
		$gtm = 'gtm' === self::method() ? self::gtm_id() : '';
		if ( $gtm ) {
			echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . $gtm ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
		}
	}

	/**
	 * Page data pushed first.
	 *
	 * @return array
	 */
	private static function page_data() {
		$data = array( 'page_type' => self::page_type() );
		if ( is_user_logged_in() ) {
			$user     = wp_get_current_user();
			$internal = array_intersect( array( 'administrator', 'shop_manager', 'editor' ), (array) $user->roles );
			$orders   = function_exists( 'wc_get_customer_order_count' ) ? (int) wc_get_customer_order_count( $user->ID ) : 0;

			$data['user_id']       = (string) $user->ID;
			$data['user_type']     = $internal ? 'internal' : ( $orders > 0 ? 'customer' : 'registered' );
			$data['customer_type'] = $orders > 0 ? 'returning' : 'new';
			if ( $internal ) {
				$data['traffic_type'] = 'internal';
			}
		} else {
			$data['user_type'] = 'guest';
		}
		return $data;
	}

	/**
	 * Funnel step type of this page.
	 *
	 * @return string
	 */
	private static function step_type() {
		if ( is_singular( 'slcf_step' ) ) {
			return (string) SLCF_Helper::step_type( get_queried_object_id() );
		}
		return '';
	}

	/**
	 * Page type.
	 *
	 * @return string
	 */
	private static function page_type() {
		if ( is_404() ) {
			return '404';
		}
		if ( is_singular( 'slcf_step' ) ) {
			$type = self::step_type();
			return 'funnel_' . ( $type ? $type : 'step' );
		}
		if ( self::wc() ) {
			if ( is_wc_endpoint_url( 'order-received' ) ) {
				return 'order_received';
			}
			if ( is_checkout() ) {
				return 'checkout';
			}
			if ( is_cart() ) {
				return 'cart';
			}
			if ( is_account_page() ) {
				return is_user_logged_in() ? 'account' : 'login';
			}
			if ( is_product() ) {
				return 'product';
			}
			if ( is_product_category() ) {
				return 'product_category';
			}
			if ( is_product_tag() ) {
				return 'product_tag';
			}
			if ( is_search() ) {
				return 'search';
			}
			if ( is_shop() ) {
				return 'shop';
			}
			if ( is_tax( get_object_taxonomies( 'product' ) ) ) {
				return 'product_taxonomy';
			}
		}
		if ( is_front_page() ) {
			return 'home';
		}
		if ( is_search() ) {
			return 'search';
		}
		if ( is_singular( 'post' ) ) {
			return 'blog_post';
		}
		if ( is_home() || is_category() || is_tag() || is_author() || is_date() ) {
			return 'blog_list';
		}
		if ( is_page() ) {
			return 'page';
		}
		return 'other';
	}

	/* ------------------------------------------------------------------ products */

	/**
	 * GA4 item.
	 *
	 * @param WC_Product $product  Product.
	 * @param int        $quantity Qty.
	 * @param float|null $price    Unit price.
	 * @return array
	 */
	public static function item( $product, $quantity = 1, $price = null ) {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}
		$parent_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$parent    = $product->get_parent_id() ? wc_get_product( $parent_id ) : $product;
		$name      = $parent ? $parent->get_name() : $product->get_name();

		$item = array(
			'item_id'   => (string) $parent_id,
			'item_name' => html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ),
			'price'     => round( (float) ( null === $price ? wc_get_price_to_display( $product ) : $price ), 2 ),
			'quantity'  => max( 1, (int) $quantity ),
		);
		if ( $product->is_type( 'variation' ) ) {
			$item['item_variant'] = html_entity_decode( wp_strip_all_tags( wc_get_formatted_variation( $product, true, false, false ) ), ENT_QUOTES, 'UTF-8' );
		}
		$terms = get_the_terms( $parent_id, 'product_cat' );
		if ( is_array( $terms ) ) {
			$keys = array( 'item_category', 'item_category2', 'item_category3', 'item_category4', 'item_category5' );
			foreach ( array_slice( $terms, 0, 5 ) as $i => $term ) {
				$item[ $keys[ $i ] ] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = get_the_terms( $parent_id, 'product_brand' );
			if ( is_array( $brands ) && $brands ) {
				$item['item_brand'] = html_entity_decode( $brands[0]->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		return $item;
	}

	/**
	 * Remember a product in a product grid.
	 */
	public static function collect_loop_product() {
		global $product;
		if ( $product instanceof WC_Product && count( self::$list_items ) < 60 ) {
			self::$list_items[ (string) $product->get_id() ] = self::item( $product );
		}
	}

	/**
	 * Remember a product from its add to cart link.
	 *
	 * @param string          $html    Link.
	 * @param WC_Product|null $product Product.
	 * @return string
	 */
	public static function collect_loop_link( $html, $product = null ) {
		if ( $product instanceof WC_Product && ! isset( self::$list_items[ (string) $product->get_id() ] ) && count( self::$list_items ) < 60 ) {
			self::$list_items[ (string) $product->get_id() ] = self::item( $product );
		}
		return $html;
	}

	/**
	 * Cart items.
	 *
	 * @return array
	 */
	private static function cart_items() {
		$items = array();
		if ( ! self::wc() || ! WC()->cart ) {
			return $items;
		}
		$incl = WC()->cart->display_prices_including_tax();
		$i    = 0;
		foreach ( WC()->cart->get_cart() as $key => $line ) {
			if ( empty( $line['data'] ) || ! $line['data'] instanceof WC_Product ) {
				continue;
			}
			$p             = $line['data'];
			$price         = $incl ? wc_get_price_including_tax( $p ) : wc_get_price_excluding_tax( $p );
			$item          = self::item( $p, $line['quantity'], $price );
			$item['index'] = $i++;
			$items[ $key ] = $item;
		}
		return $items;
	}

	/**
	 * List name for product grids.
	 *
	 * @return string
	 */
	private static function list_name() {
		if ( is_front_page() ) {
			return 'Home';
		}
		if ( self::wc() ) {
			if ( is_product() ) {
				return 'Related products';
			}
			if ( is_search() ) {
				return 'Search results';
			}
			if ( is_product_category() || is_product_tag() || is_tax() ) {
				$term = get_queried_object();
				return ( is_product_tag() ? 'Tag: ' : 'Category: ' ) . ( $term && isset( $term->name ) ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '' );
			}
			if ( is_shop() ) {
				return 'Shop';
			}
		}
		return html_entity_decode( wp_strip_all_tags( wp_get_document_title() ), ENT_QUOTES, 'UTF-8' );
	}

	/* ------------------------------------------------------------------ purchase */

	/**
	 * The order shown on this page (WooCommerce thank-you or a funnel offer / thank-you step).
	 *
	 * @return WC_Order|null
	 */
	private static function page_order() {
		if ( ! self::wc() ) {
			return null;
		}
		if ( is_wc_endpoint_url( 'order-received' ) ) {
			$order_id = absint( get_query_var( 'order-received' ) );
			$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- order key is the check.
			$o        = $order_id ? wc_get_order( $order_id ) : null;
			return ( $o && $key && hash_equals( $o->get_order_key(), $key ) ) ? $o : null;
		}
		if ( in_array( self::step_type(), array( 'upsell', 'downsell', 'thankyou' ), true ) ) {
			$o = SLCF_Helper::request_order();
			return $o instanceof WC_Order ? $o : null;
		}
		return null;
	}

	/**
	 * GA4 items for some order lines.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $lines Lines.
	 * @return array
	 */
	private static function order_items( $order, $lines ) {
		$incl  = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		$items = array();
		$i     = 0;
		foreach ( $lines as $line ) {
			$qty     = max( 1, (int) $line->get_quantity() );
			$unit    = (float) $order->get_item_total( $line, $incl, false );
			$product = $line->get_product();
			$item    = $product ? self::item( $product, $qty, $unit ) : array(
				'item_id'   => (string) $line->get_product_id(),
				'item_name' => $line->get_name(),
				'price'     => round( $unit, 2 ),
				'quantity'  => $qty,
			);
			$discount = (float) $order->get_item_subtotal( $line, $incl, false ) - $unit;
			if ( $discount > 0.009 ) {
				$item['discount'] = round( $discount, 2 );
			}
			$item['index'] = $i++;
			$items[]       = $item;
		}
		return $items;
	}

	/**
	 * One GA4 purchase.
	 *
	 * @param WC_Order                   $order Order.
	 * @param array                      $lines Lines.
	 * @param string                     $tx    Transaction id.
	 * @param WC_Order_Item_Product|null $offer Offer line added to the order, if this is one.
	 * @return array
	 */
	private static function purchase_data( $order, $lines, $tx, $offer = null ) {
		$returning = false;
		$email     = $order->get_billing_email();
		if ( $order->get_customer_id() && function_exists( 'wc_get_customer_order_count' ) ) {
			$returning = wc_get_customer_order_count( $order->get_customer_id() ) > 1;
		} elseif ( $email ) {
			$previous  = wc_get_orders(
				array(
					'billing_email' => $email,
					'limit'         => 2,
					'return'        => 'ids',
					'exclude'       => array( $order->get_id() ),
					'status'        => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
				)
			);
			$returning = ! empty( $previous );
		}
		$whole = ! $offer && count( $lines ) === count( $order->get_items() );
		$data  = array(
			'transaction_id' => $tx,
			'event_id'       => 'order_' . $tx,
			'affiliation'    => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'value'          => SLCF_Tracking::lines_value( $order, $lines ),
			'tax'            => $whole ? round( (float) $order->get_total_tax(), 2 ) : 0,
			'shipping'       => $offer ? 0 : round( (float) $order->get_shipping_total(), 2 ),
			'currency'       => $order->get_currency(),
			'payment_type'   => html_entity_decode( wp_strip_all_tags( $order->get_payment_method_title() ), ENT_QUOTES, 'UTF-8' ),
			'customer_type'  => $returning ? 'returning' : 'new',
			'items'          => self::order_items( $order, $lines ),
		) + SLCF_Server_Tracking::order_context( $order, $offer );
		$coupons = $order->get_coupon_codes();
		if ( $coupons && ! $offer ) {
			$data['coupon'] = implode( ',', $coupons );
		}
		return $data;
	}

	/**
	 * Purchases to send on this page: the order (once), its upsell / downsell orders and
	 * offers added to it. Same transaction ids and event ids as the server.
	 *
	 * @return array[]
	 */
	private static function purchases() {
		$order = self::page_order();
		if ( ! $order || $order->has_status( array( 'failed', 'cancelled', 'pending' ) ) ) {
			return array();
		}
		$out = array();
		if ( ! $order->get_meta( '_sldl_purchase_sent' ) && (float) $order->get_total() > 0 ) {
			$order->update_meta_data( '_sldl_purchase_sent', time() );
			$order->update_meta_data( '_slcf_pixel_purchase', 1 );
			$order->save_meta_data();
			$out[] = self::purchase_data( $order, SLCF_Tracking::main_lines( $order ), (string) $order->get_order_number() );
		}
		foreach ( array_map( 'absint', (array) $order->get_meta( '_slcf_child_orders' ) ) as $child_id ) {
			$child = $child_id ? wc_get_order( $child_id ) : false;
			if ( $child && $child->has_status( array( 'processing', 'completed', 'on-hold' ) ) && ! $child->get_meta( '_slcf_offer_pending' ) && ! $child->get_meta( '_sldl_purchase_sent' ) && (float) $child->get_total() > 0 ) {
				$child->update_meta_data( '_sldl_purchase_sent', time() );
				$child->update_meta_data( '_slcf_pixel_purchase', 1 );
				$child->save_meta_data();
				$out[] = self::purchase_data( $child, $child->get_items(), (string) $child->get_order_number() );
			}
		}
		foreach ( $order->get_items() as $item_id => $line ) {
			if ( SLCF_Tracking::is_merged_offer( $order, $line ) && ! $line->get_meta( '_sldl_purchase_sent' ) && ! $line->get_meta( '_slcf_pixel_purchase' ) ) {
				$line->update_meta_data( '_sldl_purchase_sent', time() );
				$line->update_meta_data( '_slcf_pixel_purchase', 1 );
				$line->save_meta_data();
				$tx    = substr( SLCF_Server_Tracking::offer_event_id( $order, $item_id ), 6 );
				$out[] = self::purchase_data( $order, array( $item_id => $line ), $tx, $line );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ footer */

	/**
	 * Events for this page.
	 *
	 * @param array $cfg Config (product and cart are added).
	 * @return array
	 */
	private static function page_events( &$cfg ) {
		$events = array();
		if ( ! self::wc() ) {
			return $events;
		}
		$currency = get_woocommerce_currency();
		if ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$item           = self::item( $product );
				$cfg['product'] = $item;
				$events[]       = array(
					'view_item',
					array(
						'currency' => $currency,
						'value'    => $item['price'],
						'items'    => array( $item ),
					),
				);
			}
		}
		$type        = self::page_type();
		$is_checkout = ( is_checkout() && ! is_wc_endpoint_url() && ( '' === self::step_type() || 'checkout' === self::step_type() ) );
		if ( ( is_cart() || $is_checkout ) && WC()->cart && ! WC()->cart->is_empty() ) {
			$items       = self::cart_items();
			$cfg['cart'] = $items;
			$list        = array_values( $items );
			$value       = 0;
			foreach ( $list as $it ) {
				$value += $it['price'] * $it['quantity'];
			}
			$ecom    = array(
				'currency' => $currency,
				'value'    => round( $value, 2 ),
				'items'    => $list,
			);
			$coupons = WC()->cart->get_applied_coupons();
			if ( $coupons ) {
				$ecom['coupon'] = implode( ',', $coupons );
			}
			$events[] = array( $is_checkout ? 'begin_checkout' : 'view_cart', $ecom );
		}
		if ( 'order_received' === $type || 0 === strpos( $type, 'funnel_' ) ) {
			foreach ( self::purchases() as $p ) {
				$events[] = array( 'purchase', $p );
			}
		}
		return $events;
	}

	/**
	 * Footer config + listeners.
	 */
	public static function footer() {
		if ( is_admin() || is_feed() || ! SLCF_Helper::tracking_consent() ) {
			return;
		}
		$cfg           = array(
			'currency' => self::wc() ? get_woocommerce_currency() : 'INR',
			'list'     => self::list_name(),
			'products' => self::$list_items,
		);
		$cfg['events'] = self::page_events( $cfg );
		$json          = wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP );
		wp_print_inline_script_tag( 'window.SLCF_DL=' . $json . ';' . self::js(), array( 'id' => 'slcf-dl', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'data-cfasync' => 'false' ) );
	}

	/**
	 * Login flag (event sent on the next page).
	 *
	 * @param string       $login User login.
	 * @param WP_User|null $user  User.
	 */
	public static function flag_login( $login, $user = null ) {
		if ( $user instanceof WP_User ) {
			update_user_meta( $user->ID, '_sldl_event', 'login' );
		}
	}

	/**
	 * Sign up flag.
	 *
	 * @param int $user_id User.
	 */
	public static function flag_signup( $user_id ) {
		update_user_meta( $user_id, '_sldl_event', 'sign_up' );
	}

	/**
	 * Listeners.
	 *
	 * @return string
	 */
	private static function js() {
		return <<<'JS'
(function(w,d){var C=w.SLCF_DL||{},L=w.dataLayer=w.dataLayer||[],cur=C.currency||'INR',once={},msgN=0,$=w.jQuery,leid='';
var CARD='.wd-product,.product-grid-item,li.product,.product.type-product';
function push(ev,e,one){if(one){if(once[ev])return;once[ev]=1}L.push({ecommerce:null});L.push({event:ev,ecommerce:e})}
function track(ev,p){L.push({ep:null});L.push({event:ev,ep:p||{}})}
function cl(o){return JSON.parse(JSON.stringify(o))}
function txt(el){return el?(el.textContent||'').replace(/\s+/g,' ').trim().slice(0,100):''}
function money(el){if(!el)return 0;var v=parseFloat((el.textContent||'').replace(/[^0-9.]/g,''));return isFinite(v)?v:0}
function sum(a){var v=0;a.forEach(function(i){v+=(i.price||0)*(i.quantity||1)});return Math.round(v*100)/100}
function ecom(a,x){var e={currency:cur,value:sum(a),items:a};for(var k in x)e[k]=x[k];return e}
function loc(el){if(el.closest('#seolsc-root'))return'chat';if(el.closest('header,.whb-header,.wd-header,.site-header,.elementor-location-header'))return'header';if(el.closest('footer,.footer-container,.wd-footer,.site-footer,.elementor-location-footer'))return'footer';if(el.closest('.wd-side-hidden,.cart-widget-side,.mobile-nav,.wd-sidebar'))return'side_panel';if(el.closest('.single-product-page,.product-image-summary,.summary'))return'product_page';return'content'}
function cardId(c){var id=c.getAttribute('data-id')||'';if(!id){var b=c.querySelector('[data-product_id]');if(b)id=b.getAttribute('data-product_id')}if(!id){var m=String(c.className).match(/post-(\d+)/);if(m)id=m[1]}return String(id||'')}
function cardItem(c){var id=cardId(c),p=(C.products||{})[id];if(p)return cl(p);var t=c.querySelector('.wd-entities-title,.woocommerce-loop-product__title,.product-title,h3,h2'),pr=c.querySelector('.price ins .amount')||c.querySelector('.price .amount');return(id||t)?{item_id:id,item_name:txt(t),price:money(pr),quantity:1}:null}
function listItems(){var o=[],s={};d.querySelectorAll(CARD).forEach(function(c){if(c.closest('#seolsc-root'))return;var it=cardItem(c);if(it&&it.item_id&&!s[it.item_id]){s[it.item_id]=1;it.index=o.length;it.item_list_name=C.list;o.push(it)}});return o.slice(0,30)}
function viewList(){var a=listItems();if(a.length){L.push({ecommerce:null});L.push({event:'view_item_list',ecommerce:{item_list_name:C.list,items:a}})}}
function formItem(b){var f=b&&b.closest&&b.closest('form.cart');if(!f)return null;var pid=f.querySelector('[name="add-to-cart"],[name="product_id"]'),id=String((pid&&pid.value)||b.value||''),it=null;
if(C.product&&String(C.product.item_id)===id)it=cl(C.product);else if((C.products||{})[id])it=cl(C.products[id]);
if(!it){var box=f.closest('.product,.summary,.wd-quick-view,.product-quick-view')||d;it={item_id:id,item_name:txt(box.querySelector('.product_title')),price:money(box.querySelector('.price ins .amount')||box.querySelector('.price .amount'))}}
var v=f.querySelector('input[name="variation_id"]');if(v&&v.value&&v.value!=='0'){var vr=f._slcfVar;if(!vr||String(vr.variation_id)!==v.value){var all;try{all=JSON.parse(f.getAttribute('data-product_variations')||'[]')}catch(x){all=[]}vr=null;(Array.isArray(all)?all:[]).forEach(function(x){if(String(x.variation_id)===v.value)vr=x})}
if(vr){if(vr.display_price)it.price=+vr.display_price;var at=vr.attributes||{};it.item_variant=Object.keys(at).map(function(k){return at[k]}).filter(Boolean).join(' / ')}}
var q=f.querySelector('input.qty,input[name="quantity"]');it.quantity=q?(parseInt(q.value,10)||1):1;return it}
function btnItem(b){if(!b)return null;var it=formItem(b);if(it)return it;var id=b.getAttribute('data-product_id')||'',c=b.closest(CARD);it=c?cardItem(c):((C.products||{})[id]?cl(C.products[id]):{item_id:id,item_name:'',price:0});if(!it)return null;it.quantity=parseInt(b.getAttribute('data-quantity')||'1',10)||1;return it}
function cartArr(){var c=C.cart||{},o=[];for(var k in c)o.push(c[k]);return o}
function shipTier(){var s=d.querySelector('input[name^="shipping_method"]:checked')||d.querySelector('input[name^="shipping_method"][type="hidden"]');if(!s)return'';var l=d.querySelector('label[for="'+s.id+'"]');return(txt(l).split(':')[0])||s.value}
function payType(){var p=d.querySelector('input[name="payment_method"]:checked');if(!p)return'';var l=d.querySelector('label[for="'+p.id+'"]');return txt(l).slice(0,60)||p.value}
function stepShip(){var a=cartArr();if(a.length)push('add_shipping_info',ecom(a,{shipping_tier:shipTier()}),1)}
function stepPay(){var a=cartArr();if(a.length)push('add_payment_info',ecom(a,{payment_type:payType()}),1)}
function contact(ev,a,h){var u=h.split('?')[0],t=txt(a);if(ev==='email_click'){u=u.replace('@',' [at] ');t=t.replace(/@/g,' [at] ')}track(ev,{link_url:u,link_text:t,click_location:loc(a)})}
function chatOpen(){var r=d.getElementById('seolsc-root');return!!(r&&/seolsc-open/.test(r.className))}
function chatInput(){var i=d.querySelector('#seolsc-root .seolsc-foot textarea,#seolsc-root .seolsc-foot input[type="text"]');return i?String(i.value||'').trim():''}
function lead(name,id){track('generate_lead',{lead_source:'website_form',form_name:name,form_id:String(id||''),event_id:leid});leid=''}
(C.events||[]).forEach(function(e){if(e[0]==='purchase'){var k='sldl_tx_'+e[1].transaction_id;try{if(localStorage.getItem(k))return;localStorage.setItem(k,'1')}catch(x){}}push(e[0],e[1])});
d.addEventListener('click',function(e){var t=e.target;if(!t||!t.closest)return;
if(t.closest('#seolsc-root')){
if(t.closest('.seolsc-launcher')){track(chatOpen()?'chat_close':'chat_open',{chat_trigger:'launcher'});return}
if(t.closest('.seolsc-teaser-x')){track('chat_teaser_close');return}
if(t.closest('.seolsc-teaser')){track('chat_open',{chat_trigger:'teaser'});return}
if(t.closest('.seolsc-x')){track('chat_close',{chat_trigger:'close_button'});return}
if(t.closest('.seolsc-send')){if(chatInput()){msgN++;track('chat_message_sent',{message_number:msgN})}return}
var chip=t.closest('.seolsc-chips button,.seolsc-chips a,.seolsc-chips span');if(chip){msgN++;track('chat_quick_reply',{chip_text:txt(chip).slice(0,60),message_number:msgN});return}
var cd=t.closest('.seolsc-card');if(cd){track('chat_product_click',{item_name:txt(cd.querySelector('.seolsc-card-name')),button_text:txt(t.closest('a,button'))});return}}
var a=t.closest('a'),h=a?(a.getAttribute('href')||''):'';
if(a){if(/^mailto:/i.test(h))return contact('email_click',a,h);if(/^tel:/i.test(h))return contact('phone_click',a,h);if(/wa\.me|whatsapp\.com|^whatsapp:/i.test(h))return contact('whatsapp_click',a,h);
if(a.hostname&&a.hostname!==location.hostname&&/(^|\.)(facebook|instagram|youtube|youtu|linkedin|twitter|x|pinterest|t)\.(com|be|me)$/i.test(a.hostname)){track('social_click',{link_url:h.split('?')[0],link_text:txt(a)||a.hostname,click_location:loc(a)});return}}
if(t.closest('.slf-pre-accept')){track('pre_checkout_offer',{offer_action:'accept'});return}
if(t.closest('.slf-pre-reject')){track('pre_checkout_offer',{offer_action:'reject'});return}
if(t.closest('.slf-go-payment')){stepShip();return}
var c=t.closest(CARD);
var wl=t.closest('.wd-wishlist-btn a,.wishlist-btn a,a.add_to_wishlist');if(wl){if(!/added|wd-added/.test(wl.className)){var wi=c?cardItem(c):(C.product?cl(C.product):null);if(wi)push('add_to_wishlist',ecom([wi]))}return}
var cp=t.closest('.wd-compare-btn a,.compare-btn a,a.compare');if(cp){var ci=c?cardItem(c):C.product;track('add_to_compare',{item_name:ci?ci.item_name:'',item_id:ci?ci.item_id:''});return}
var qv=t.closest('.quick-view a,.wd-quick-view-btn a,.open-quick-view,.quick-view-button');if(qv){var qi=c?cardItem(c):null;track('quick_view',{item_name:qi?qi.item_name:'',item_id:qi?qi.item_id:''});return}
var rm=t.closest('a.remove,.remove_from_cart_button');if(rm&&(rm.getAttribute('data-product_id')||rm.getAttribute('data-cart_item_key'))){var key=rm.getAttribute('data-cart_item_key'),it=(C.cart||{})[key];if(it)it=cl(it);else{var row=rm.closest('.mini_cart_item,.woocommerce-mini-cart-item,.cart_item'),nm=row&&row.querySelector('.wd-entities-title,.product-name a,a:not(.remove)'),qt=row&&row.querySelector('.quantity'),qn=1,pr=0;if(qt){var m=txt(qt).match(/(\d+)\s*[×x]/);if(m)qn=+m[1];pr=money(qt.querySelector('.amount'))}it={item_id:rm.getAttribute('data-product_id')||'',item_name:txt(nm),price:pr,quantity:qn}}push('remove_from_cart',ecom([it]));return}
var sr=t.closest('.wd-search-results a,.autocomplete-suggestion,.wd-dropdown-results a');if(sr){var si=d.querySelector('input[name="s"]:focus,input[name="s"]');track('search_result_click',{search_term:si?String(si.value||'').slice(0,60):'',item_name:txt(sr)});return}
if(a&&c&&!c.closest('#seolsc-root')&&!/ajax_add_to_cart|add_to_cart_button/.test(a.className)){var it2=cardItem(c);if(it2){it2.item_list_name=C.list;L.push({ecommerce:null});L.push({event:'select_item',ecommerce:{item_list_name:C.list,items:[it2]}})}}},true);
d.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey&&e.target&&e.target.closest&&e.target.closest('#seolsc-root .seolsc-foot')&&String(e.target.value||'').trim()){msgN++;track('chat_message_sent',{message_number:msgN})}},true);
d.addEventListener('change',function(e){var t=e.target;if(t&&t.type==='checkbox'&&t.closest&&t.closest('.slf-bump')){var b=t.closest('.slf-bump');track(t.checked?'order_bump_add':'order_bump_remove',{offer_name:txt(b.querySelector('strong,h3,h4,label')).slice(0,80)})}},true);
d.addEventListener('submit',function(e){var f=e.target;if(!f||!f.matches)return;
if(f.matches('.elementor-form,.wpforms-form,.wpcf7-form')){leid='lead_'+Date.now().toString(36)+Math.random().toString(36).slice(2,8);d.cookie='slcf_leid='+leid+';path=/;max-age=600;SameSite=Lax';return}
if(!f.matches('form.cart'))return;var b=f.querySelector('.single_add_to_cart_button')||f;setTimeout(function(){if(e.defaultPrevented)return;var it=formItem(b);if(it)push('add_to_cart',ecom([it]))},0)},true);
d.addEventListener('wpcf7mailsent',function(e){lead('contact_form_7',e.detail&&e.detail.contactFormId)},false);
function ready(){viewList();$=w.jQuery;if(!$)return;
$(d.body).on('added_to_cart',function(e,fr,h,b){var it=btnItem(b&&b[0]);if(it)push('add_to_cart',ecom([it]))});
$(d.body).on('checkout_error',function(e,m){track('checkout_error',{error_message:String(m||'').replace(/<[^>]+>/g,' ').replace(/\S+@\S+/g,'[email]').replace(/\d{6,}/g,'[n]').replace(/\s+/g,' ').trim().slice(0,100)})});
$('form.checkout').on('checkout_place_order',function(){stepShip();stepPay()});
$(d).on('found_variation','form.variations_form',function(e,v){this._slcfVar=v});
$(d).on('wpformsAjaxSubmitSuccess',function(e){var f=e.target;lead('wpforms',f&&f.getAttribute&&f.getAttribute('data-formid'))});
$(d).on('submit_success','.elementor-form',function(){lead('elementor',this.getAttribute('name')||this.id)});
$(d.body).on('wdShopPageInit wdProductsTabsLoaded',function(){setTimeout(viewList,300)})}
if(d.readyState==='loading')d.addEventListener('DOMContentLoaded',ready);else ready()})(window,document);
JS;
	}
}
