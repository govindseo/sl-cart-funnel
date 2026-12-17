<?php
/**
 * Older versions let a funnel step store its own CSS and scripts. Since 2.0.1 the plugin no
 * longer stores or prints custom code. This class moves what was saved, once:
 * - custom CSS goes to the theme's Additional CSS (Appearance > Customize), limited to that
 *   step with a body.postid-{ID} wrapper, so pages look the same;
 * - custom scripts are kept as plain text (never printed) so the owner can copy them into a
 *   code snippets plugin or theme. A notice on the plugin screens lists those steps.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Custom code migration.
 */
class SLCF_Custom_Code {

	const FLAG = 'slcf_custom_code_moved';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! get_option( self::FLAG ) ) {
			add_action( 'init', array( __CLASS__, 'move' ), 20 );
		}
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Move saved custom CSS and scripts out of step settings (runs once).
	 */
	public static function move() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND ( meta_value LIKE %s OR meta_value LIKE %s )",
				'_slcf_settings',
				'%' . $wpdb->esc_like( 'custom_css' ) . '%',
				'%' . $wpdb->esc_like( 'custom_script' ) . '%'
			)
		);

		$blocks = array();
		foreach ( array_unique( array_map( 'absint', (array) $ids ) ) as $id ) {
			$s = get_post_meta( $id, '_slcf_settings', true );
			if ( ! is_array( $s ) ) {
				continue;
			}
			$css = isset( $s['custom_css'] ) ? trim( wp_strip_all_tags( (string) $s['custom_css'] ) ) : '';
			$js  = isset( $s['custom_script'] ) ? trim( (string) $s['custom_script'] ) : '';
			if ( '' !== $css ) {
				// Rules written for "body" or "html body" target the wrapper itself (&).
				$css           = (string) preg_replace( '/(^|[{},;]\s*)(?:html\s+)?body(?=[\s.#:\[{,>~+]|$)/i', '$1&', $css );
				$blocks[ $id ] = '/* SL Cart Funnel: ' . str_replace( '*/', '', wp_strip_all_tags( get_the_title( $id ) ) ) . ' (#' . $id . ") */\nbody.postid-" . $id . " {\n" . $css . "\n}";
			}
			if ( '' !== $js ) {
				update_post_meta( $id, '_slcf_legacy_script', $js );
			}
			if ( array_key_exists( 'custom_css', $s ) || array_key_exists( 'custom_script', $s ) ) {
				unset( $s['custom_css'], $s['custom_script'] );
				update_post_meta( $id, '_slcf_settings', $s );
			}
		}

		if ( $blocks ) {
			$existing = (string) wp_get_custom_css();
			// This can run on a visitor's request: stop the post HTML filter from turning "&" or ">" into entities.
			$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
			if ( $kses ) {
				kses_remove_filters();
			}
			$result = wp_update_custom_css_post( trim( $existing . "\n\n" . implode( "\n\n", $blocks ) ) );
			if ( $kses ) {
				kses_init_filters();
			}
			if ( is_wp_error( $result ) ) {
				// Keep the CSS as text on each step so nothing is lost.
				foreach ( $blocks as $id => $block ) {
					update_post_meta( $id, '_slcf_legacy_css', $block );
				}
			}
		}
		update_option( self::FLAG, 1, false );
	}

	/**
	 * Steps that still hold an old script the owner has not moved yet.
	 *
	 * @return int[]
	 */
	public static function legacy_steps() {
		$q = get_posts(
			array(
				'post_type'      => 'slcf_step',
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_slcf_legacy_script', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		return array_map( 'absint', (array) $q );
	}

	/**
	 * Notice on the plugin's own screens only, while old scripts are waiting to be moved.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! class_exists( 'SLCF_Admin' ) || ! SLCF_Admin::is_our_screen() ) {
			return;
		}
		$steps = self::legacy_steps();
		if ( ! $steps ) {
			return;
		}
		$links = array();
		foreach ( array_slice( $steps, 0, 5 ) as $id ) {
			$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'SL Cart Funnel no longer runs custom scripts saved inside funnel steps. Open these steps (Advanced tab) to copy the old code into a code snippets plugin or your theme:', 'sl-cart-funnel' ) . ' ';
		echo wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => array() ) ) );
		echo '</p></div>';
	}
}
