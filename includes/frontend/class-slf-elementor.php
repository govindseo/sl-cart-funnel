<?php
/**
 * Elementor widgets: SL Cart Funnel elements in the Elementor panel, plus
 * stand-ins for CartFlows widgets so imported CartFlows pages keep working
 * after CartFlows is switched off.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor integration.
 */
class SLCF_Elementor {

	/**
	 * Init.
	 */
	public static function init() {
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
	}

	/**
	 * Panel category.
	 *
	 * @param object $manager Elements manager.
	 */
	public static function category( $manager ) {
		$manager->add_category(
			'sl-cart-funnel',
			array(
				'title' => 'SL Cart Funnel',
				'icon'  => 'eicon-cart',
			)
		);
	}

	/**
	 * Widget definitions: name => array( title, icon, shortcode, panel ).
	 *
	 * @return array
	 */
	public static function widgets() {
		$own = array(
			'slf-checkout'      => array( __( 'Funnel Checkout', 'sl-cart-funnel' ), 'eicon-checkout', '[slcf_checkout]', true ),
			'slf-optin'         => array( __( 'Lead Form', 'sl-cart-funnel' ), 'eicon-form-horizontal', '[slcf_optin]', true ),
			'slf-next-step'     => array( __( 'Next Step Button', 'sl-cart-funnel' ), 'eicon-button', 'next', true ),
			'slf-offer'         => array( __( 'Upsell Offer', 'sl-cart-funnel' ), 'eicon-product-upsell', '[slcf_offer_layout]', true ),
			'slf-offer-buttons' => array( __( 'Offer Yes / No Buttons', 'sl-cart-funnel' ), 'eicon-dual-button', '[slcf_offer_button action="accept"][slcf_offer_button action="reject"]', true ),
			'slf-order-details' => array( __( 'Order Details', 'sl-cart-funnel' ), 'eicon-product-info', '[slcf_order_details]', true ),
			'slf-countdown'     => array( __( 'Evergreen Countdown', 'sl-cart-funnel' ), 'eicon-countdown', 'countdown', true ),
			'slf-trust'         => array( __( 'Trust Badges', 'sl-cart-funnel' ), 'eicon-lock-user', '[slcf_trust_badges]', true ),
			'slf-survey'        => array( __( 'Post-purchase Survey', 'sl-cart-funnel' ), 'eicon-rating', '[slcf_survey]', true ),
			'slf-course-access' => array( __( 'Course Access', 'sl-cart-funnel' ), 'eicon-video-playlist', '[slcf_course_access]', true ),
			'slf-sticky-bar'    => array( __( 'Sticky Mobile Bar', 'sl-cart-funnel' ), 'eicon-call-to-action', '[slcf_sticky_bar]', true ),
		);
		if ( class_exists( 'SLCF_Compat' ) && SLCF_Compat::cartflows_active() ) {
			return $own;
		}
		// CartFlows widget names (hidden from the panel): imported pages render with SL Cart Funnel.
		$cf = array(
			'checkout-form'               => '[slcf_checkout]',
			'order-details-form'          => '[slcf_order_details]',
			'optin-form'                  => '[slcf_optin]',
			'next-step-button'            => 'next',
			'offer-yes-no-button'         => 'yesno',
			'offer-yes-no-link'           => 'yesno',
			'offer-product-title'         => '[slcf_offer field="title"]',
			'offer-product-price'         => '[slcf_offer field="price"]',
			'offer-product-image'         => '[slcf_offer field="image"]',
			'offer-product-description'   => '[slcf_offer field="description"]',
			'offer-product-quantity'      => '',
			'offer-product-variation'     => '',
		);
		foreach ( $cf as $name => $code ) {
			$own[ $name ] = array( 'CartFlows ' . $name, 'eicon-cart', $code, false );
		}
		return $own;
	}

	/**
	 * Register widgets.
	 *
	 * @param object $manager Widgets manager.
	 */
	public static function register( $manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once SLCF_DIR . 'includes/frontend/class-slf-elementor-widget.php';
		foreach ( self::widgets() as $name => $w ) {
			$manager->register( new SLCF_Elementor_Widget( array(), array( 'slcf_def' => array_merge( array( $name ), $w ) ) ) );
		}
	}
}
