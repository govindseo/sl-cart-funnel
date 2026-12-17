<?php
/**
 * Page elements used by the templates: countdown, trust badges, course access, WhatsApp share.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elements.
 */
class SLCF_Elements {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'slcf_countdown', array( __CLASS__, 'countdown' ) );
		add_shortcode( 'slcf_trust_badges', array( __CLASS__, 'trust_badges' ) );
		add_shortcode( 'slcf_course_access', array( __CLASS__, 'course_access' ) );
		add_shortcode( 'slcf_whatsapp_share', array( __CLASS__, 'whatsapp_share' ) );
		add_shortcode( 'slcf_sticky_bar', array( __CLASS__, 'sticky_bar' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	/**
	 * Template styles + element script on funnel pages.
	 */
	public static function assets() {
		if ( ! is_singular( 'slcf_step' ) ) {
			return;
		}
		wp_enqueue_style( 'slf-templates', SLCF_URL . 'assets/css/templates.css', array(), SLCF_VERSION );
		wp_enqueue_script( 'slf-elements', SLCF_URL . 'assets/js/elements.js', array(), SLCF_VERSION, true );
	}

	/**
	 * Evergreen countdown: starts when the visitor first sees it, remembered in their browser.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function countdown( $atts ) {
		$a = shortcode_atts(
			array(
				'minutes' => 15,
				'text'    => __( 'Offer ends in', 'sl-cart-funnel' ),
				'expired' => __( 'This offer has ended', 'sl-cart-funnel' ),
				'id'      => '',
			),
			$atts,
			'slcf_countdown'
		);
		$key = $a['id'] ? sanitize_key( $a['id'] ) : 'slfcd-' . get_the_ID() . '-' . absint( $a['minutes'] );
		return '<div class="slf-countdown" data-key="' . esc_attr( $key ) . '" data-minutes="' . esc_attr( max( 1, absint( $a['minutes'] ) ) ) . '" data-expired="' . esc_attr( $a['expired'] ) . '"><span class="slf-countdown-label">' . esc_html( $a['text'] ) . '</span><span class="slf-countdown-time"><b data-u="h">00</b><i>:</i><b data-u="m">00</b><i>:</i><b data-u="s">00</b></span></div>';
	}

	/**
	 * Trust badges row.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function trust_badges( $atts ) {
		$a     = shortcode_atts(
			array(
				'items' => __( 'Secure payment|Instant access|7-day refund|Friendly support', 'sl-cart-funnel' ),
			),
			$atts,
			'slcf_trust_badges'
		);
		$items = array_filter( array_map( 'trim', explode( '|', $a['items'] ) ) );
		$out   = '<div class="slf-trust">';
		foreach ( $items as $i ) {
			$out .= '<span><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>' . esc_html( $i ) . '</span>';
		}
		return $out . '</div>';
	}

	/**
	 * Course access buttons on the thank you page: links to courses from Tutor LMS, LearnDash,
	 * LifterLMS or Sensei that are linked to the purchased products, plus WooCommerce downloads.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function course_access( $atts ) {
		$a     = shortcode_atts(
			array(
				'text'     => __( 'Start the course →', 'sl-cart-funnel' ),
				'fallback' => '',
			),
			$atts,
			'slcf_course_access'
		);
		$order = SLCF_Helper::request_order();
		$links = array();
		if ( $order instanceof WC_Order ) {
			foreach ( $order->get_items() as $item ) {
				$pid = $item->get_product_id();
				foreach ( self::courses_for_product( $pid ) as $course_id ) {
					$links[ $course_id ] = get_permalink( $course_id );
				}
			}
		}
		$url = $a['fallback'] ? $a['fallback'] : ( function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'dashboard' ) : home_url( '/' ) );
		$out = '<div class="slf-course-access">';
		if ( $links ) {
			foreach ( $links as $cid => $l ) {
				$out .= '<a class="slf-button" href="' . esc_url( $l ) . '">' . esc_html( get_the_title( $cid ) ) . ' →</a>';
			}
		} else {
			$out .= '<a class="slf-button" href="' . esc_url( $url ) . '">' . esc_html( $a['text'] ) . '</a>';
		}
		return $out . '<p class="slf-small-note">' . esc_html__( 'Your login details are in your email. Bookmark this page.', 'sl-cart-funnel' ) . '</p></div>';
	}

	/**
	 * Courses linked to a WooCommerce product by popular LMS plugins.
	 *
	 * @param int $product_id Product.
	 * @return int[]
	 */
	public static function courses_for_product( $product_id ) {
		$ids = array();
		// Tutor LMS: course meta _tutor_course_product_id.
		if ( function_exists( 'tutor' ) || defined( 'TUTOR_VERSION' ) ) {
			$ids = array_merge(
				$ids,
				get_posts(
					array(
						'post_type'   => 'courses',
						'fields'      => 'ids',
						'numberposts' => 10,
						'meta_key'    => '_tutor_course_product_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value'  => $product_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				)
			);
		}
		// LearnDash for WooCommerce: product meta _related_course.
		$ld = get_post_meta( $product_id, '_related_course', true );
		if ( $ld ) {
			$ids = array_merge( $ids, array_map( 'absint', (array) $ld ) );
		}
		// LifterLMS WooCommerce: product meta _llms_*. Sensei: _course_woocommerce_product on course.
		$sensei = get_posts(
			array(
				'post_type'   => 'course',
				'fields'      => 'ids',
				'numberposts' => 10,
				'meta_key'    => '_course_woocommerce_product', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $product_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$ids    = array_merge( $ids, $sensei );
		return array_values( array_unique( array_filter( array_map( 'absint', apply_filters( 'slcf_courses_for_product', $ids, $product_id ) ) ) ) );
	}

	/**
	 * WhatsApp share button.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function sticky_bar( $atts ) { // Sticky mobile action bar: Call, WhatsApp and the main action.
		$a     = shortcode_atts(
			array(
				'text'     => __( 'Enquire now', 'sl-cart-funnel' ),
				'phone'    => (string) SLCF_Helper::setting( 'contact_phone' ),
				'whatsapp' => (string) SLCF_Helper::setting( 'contact_whatsapp' ),
			),
			$atts,
			'slcf_sticky_bar'
		);
		$phone = preg_replace( '/[^0-9+]/', '', $a['phone'] );
		$wa    = preg_replace( '/\D/', '', $a['whatsapp'] );
		$out   = '<div class="slf-sticky" hidden>';
		if ( $phone ) {
			$out .= '<a class="slf-sticky-btn slf-sticky-call" href="tel:' . esc_attr( $phone ) . '">' . esc_html__( 'Call', 'sl-cart-funnel' ) . '</a>';
		}
		if ( $wa ) {
			$out .= '<a class="slf-sticky-btn slf-sticky-wa" href="' . esc_url( 'https://wa.me/' . $wa . '?text=' . rawurlencode( get_the_title() ) ) . '" target="_blank" rel="noopener">WhatsApp</a>';
		}
		$out .= '<a class="slf-sticky-btn slf-sticky-main" href="?slcf_next=1" data-form="1">' . esc_html( $a['text'] ) . '</a></div>';
		$out .= wp_get_inline_script_tag( '(function(){var b=document.currentScript.previousElementSibling,f=document.querySelector(".slf-optin-form"),m=b.querySelector(".slf-sticky-main");if(f){m.addEventListener("click",function(e){e.preventDefault();f.scrollIntoView({behavior:"smooth",block:"center"});var i=f.querySelector("input:not([type=hidden])");if(i)setTimeout(function(){i.focus({preventScroll:true})},500);});}function s(){var past=window.scrollY>420,seen=false;if(f){var r=f.getBoundingClientRect();seen=r.top<window.innerHeight&&r.bottom>0;}b.hidden=!(past&&!seen);}window.addEventListener("scroll",s,{passive:true});s();})();' );
		return $out;
	}

	/**
	 * [slcf_whatsapp_share].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function whatsapp_share( $atts ) {
		$a   = shortcode_atts(
			array(
				'text'    => __( 'Share on WhatsApp', 'sl-cart-funnel' ),
				'message' => '',
				'url'     => '',
			),
			$atts,
			'slcf_whatsapp_share'
		);
		$url = $a['url'] ? $a['url'] : home_url( '/' );
		$msg = $a['message'] ? $a['message'] : get_bloginfo( 'name' ) . ' ' . $url;
		return '<a class="slf-button slf-button--wa" target="_blank" rel="noopener" href="' . esc_url( 'https://wa.me/?text=' . rawurlencode( $msg ) ) . '">' . esc_html( $a['text'] ) . '</a>';
	}
}
