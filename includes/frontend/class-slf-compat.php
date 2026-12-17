<?php
/**
 * CartFlows compatibility: pages imported from CartFlows keep working after
 * CartFlows is deactivated (its shortcodes, offer links and next-step links).
 * Nothing here runs while CartFlows itself is active.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compat layer.
 */
class SLCF_Compat {

	/**
	 * Init.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'shortcodes' ), 99 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
	}

	/**
	 * Is CartFlows active?
	 *
	 * @return bool
	 */
	public static function cartflows_active() {
		return defined( 'CARTFLOWS_VER' ) || class_exists( 'Cartflows_Loader', false );
	}

	/**
	 * Register CartFlows shortcode names.
	 */
	public static function shortcodes() {
		if ( self::cartflows_active() ) {
			return;
		}
		$map = array(
			'cartflows_checkout'      => function () {
				return do_shortcode( '[slcf_checkout]' );
			},
			'cartflows_optin'         => function () {
				return do_shortcode( '[slcf_optin]' );
			},
			'cartflows_order_details' => function () {
				return do_shortcode( '[slcf_order_details]' );
			},
			'cartflows_thankyou'      => function () {
				return do_shortcode( '[slcf_order_details]' );
			},
			'cartflows_next_step_link' => function () {
				return '#slf-next';
			},
		);
		foreach ( array( 'cartflows_offer_link_yes', 'cartflows_offer_yes_link', 'cartflows_up_offer_yes_link', 'cartflows_down_offer_yes_link' ) as $tag ) {
			$map[ $tag ] = function () {
				return '#slf-accept';
			};
		}
		foreach ( array( 'cartflows_offer_link_no', 'cartflows_offer_no_link', 'cartflows_up_offer_no_link', 'cartflows_down_offer_no_link' ) as $tag ) {
			$map[ $tag ] = function () {
				return '#slf-reject';
			};
		}
		foreach ( array( 'title', 'price', 'image', 'description', 'short_description' ) as $field ) {
			$map[ 'cartflows_offer_product_' . $field ] = function () use ( $field ) {
				return do_shortcode( '[slcf_offer field="' . $field . '"]' );
			};
		}
		foreach ( $map as $tag => $cb ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, $cb );
			}
		}
	}

	/**
	 * Hidden accept / reject forms + link handler on imported steps.
	 */
	public static function footer() {
		if ( self::cartflows_active() || ! is_singular( 'slcf_step' ) ) {
			return;
		}
		$step_id = get_queried_object_id();
		$type    = SLCF_Helper::step_type( $step_id );
		$next    = SLCF_Helper::next_step_id( $step_id );
		$next    = $next ? SLCF_Helper::step_url( $next ) : '';
		if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
			echo '<div id="slf-compat-forms" hidden>' . do_shortcode( '[slcf_offer_button action="accept"][slcf_offer_button action="reject"]' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in shortcodes.
		}
		?>
		<?php ob_start(); ?>
		( function () {
			var next = <?php echo wp_json_encode( $next ); ?>;
			function match( el, words ) {
				var s = ( ( el.getAttribute( 'href' ) || '' ) + ' ' + ( el.className || '' ) ).toLowerCase();
				for ( var i = 0; i < words.length; i++ ) {
					if ( s.indexOf( words[ i ] ) > -1 ) {
						return true;
					}
				}
				return false;
			}
			function submit( action ) {
				var f = document.querySelector( '#slf-compat-forms .slf-offer-' + action );
				if ( f ) {
					f.submit();
					return true;
				}
				return false;
			}
			document.addEventListener( 'click', function ( e ) {
				var el = e.target.closest ? e.target.closest( 'a, button' ) : null;
				if ( ! el || el.closest( '#slf-compat-forms, .slf-offer-form' ) ) {
					return;
				}
				if ( match( el, [ 'slf-accept', 'wcf-up-offer-yes', 'wcf-down-offer-yes', 'cartflows-offer-yes', 'offer-yes' ] ) && submit( 'accept' ) ) {
					e.preventDefault();
				} else if ( match( el, [ 'slf-reject', 'wcf-up-offer-no', 'wcf-down-offer-no', 'cartflows-offer-no', 'offer-no' ] ) && submit( 'reject' ) ) {
					e.preventDefault();
				} else if ( next && match( el, [ 'slf-next', 'wcf-next-step', 'cartflows-next-step' ] ) ) {
					e.preventDefault();
					window.location.href = next;
				}
			} );
		}() );
		<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
		<?php
	}
}
