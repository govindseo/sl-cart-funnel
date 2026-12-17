<?php
/**
 * One configurable Elementor widget class used for every SL Cart Funnel widget
 * (same pattern Elementor uses for its WordPress-widget wrappers).
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class SLCF_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Definition: array( name, title, icon, shortcode, show_in_panel ).
	 *
	 * @var array
	 */
	private $slcf_def = array( 'slf-widget', 'SL Cart Funnel', 'eicon-cart', '', true );

	/**
	 * Constructor.
	 *
	 * @param array $data Data.
	 * @param array $args Args.
	 */
	public function __construct( $data = array(), $args = null ) {
		if ( is_array( $args ) && ! empty( $args['slcf_def'] ) ) {
			$this->slcf_def = $args['slcf_def'];
		}
		parent::__construct( $data, $args );
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->slcf_def[0];
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return $this->slcf_def[1];
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return $this->slcf_def[2];
	}

	/**
	 * Category.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'sl-cart-funnel' );
	}

	/**
	 * Keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'funnel', 'checkout', 'upsell', 'lead', 'sl cart funnel' );
	}

	/**
	 * Hidden stand-ins for CartFlows widgets.
	 *
	 * @return bool
	 */
	public function show_in_panel() {
		return ! empty( $this->slcf_def[4] );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$code = $this->slcf_def[3];
		$this->start_controls_section( 'slcf_content', array( 'label' => $this->slcf_def[1] ) );
		if ( 'next' === $code ) {
			$this->add_control( 'slcf_text', array( 'label' => __( 'Button text', 'sl-cart-funnel' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Continue', 'sl-cart-funnel' ) ) );
			$this->add_responsive_control(
				'slcf_align',
				array(
					'label'   => __( 'Alignment', 'sl-cart-funnel' ),
					'type'    => \Elementor\Controls_Manager::CHOOSE,
					'options' => array(
						'left'    => array( 'title' => __( 'Left', 'sl-cart-funnel' ), 'icon' => 'eicon-text-align-left' ),
						'center'  => array( 'title' => __( 'Center', 'sl-cart-funnel' ), 'icon' => 'eicon-text-align-center' ),
						'right'   => array( 'title' => __( 'Right', 'sl-cart-funnel' ), 'icon' => 'eicon-text-align-right' ),
					),
					'selectors' => array( '{{WRAPPER}} .slf-el-next' => 'text-align: {{VALUE}};' ),
				)
			);
		} elseif ( 'countdown' === $code ) {
			$this->add_control( 'slcf_minutes', array( 'label' => __( 'Minutes', 'sl-cart-funnel' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 15, 'min' => 1 ) );
			$this->add_control( 'slcf_text', array( 'label' => __( 'Text', 'sl-cart-funnel' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Offer ends in', 'sl-cart-funnel' ) ) );
		} elseif ( '[slcf_sticky_bar]' === $code ) {
			$this->add_control( 'slcf_text', array( 'label' => __( 'Main button text', 'sl-cart-funnel' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Enquire now', 'sl-cart-funnel' ) ) );
			$this->add_control( 'slcf_note', array( 'type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => esc_html__( 'Shows only on phones. Call and WhatsApp numbers come from SL Cart Funnel > Settings > Boosters.', 'sl-cart-funnel' ) ) );
		} else {
			$this->add_control( 'slcf_note', array( 'type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => esc_html__( 'Settings for this element are on the funnel step screen (SL Cart Funnel > Funnels). Style it here with the Advanced tab.', 'sl-cart-funnel' ) ) );
		}
		$this->end_controls_section();
	}

	/**
	 * Render.
	 */
	protected function render() {
		$code = $this->slcf_def[3];
		$s    = $this->get_settings_for_display();
		if ( 'next' === $code ) {
			$text = ! empty( $s['slcf_text'] ) ? $s['slcf_text'] : ( ! empty( $s['title'] ) ? $s['title'] : __( 'Continue', 'sl-cart-funnel' ) );
			echo '<div class="slf-el-next"><a class="slf-button" href="?slcf_next=1">' . esc_html( $text ) . '</a></div>';
			return;
		}
		if ( 'yesno' === $code ) {
			echo do_shortcode( '[slcf_offer_button action="accept"][slcf_offer_button action="reject"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output is escaped.
			return;
		}
		if ( 'countdown' === $code ) {
			echo do_shortcode( '[slcf_countdown minutes="' . absint( isset( $s['slcf_minutes'] ) ? $s['slcf_minutes'] : 15 ) . '" text="' . esc_attr( isset( $s['slcf_text'] ) ? $s['slcf_text'] : '' ) . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( '[slcf_sticky_bar]' === $code ) {
			echo do_shortcode( '[slcf_sticky_bar text="' . esc_attr( isset( $s['slcf_text'] ) ? $s['slcf_text'] : '' ) . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( '' !== $code ) {
			echo do_shortcode( $code ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
