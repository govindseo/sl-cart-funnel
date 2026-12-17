<?php
/**
 * Optin (lead capture) steps.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Optin.
 */
class SLCF_Optin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'slcf_optin', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 11 );
	}

	/**
	 * Handle submission.
	 */
	/**
	 * Parse the "extra questions" setting.
	 *
	 * @param string $raw One question per line.
	 * @return array Each: key, label, required, type (text|select|textarea), options.
	 */
	public static function extra_fields( $raw ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$label = $parts[0];
			if ( '' === $label ) {
				continue;
			}
			$req   = '*' === substr( $label, -1 );
			$label = trim( rtrim( $label, '*' ) );
			$type  = 'text';
			$opts  = array();
			if ( isset( $parts[1] ) && '' !== $parts[1] ) {
				if ( 'textarea' === strtolower( $parts[1] ) ) {
					$type = 'textarea';
				} else {
					$type = 'select';
					$opts = array_values( array_filter( array_map( 'trim', explode( ',', $parts[1] ) ), 'strlen' ) );
				}
			}
			$key         = 'q' . substr( md5( $label ), 0, 8 );
			$out[ $key ] = array(
				'key'      => $key,
				'label'    => $label,
				'required' => $req,
				'type'     => $type,
				'options'  => $opts,
			);
		}
		return $out;
	}

	public static function handle() {
		if ( empty( $_POST['slcf_optin_submit'] ) || ! is_singular( 'slcf_step' ) ) {
			return;
		}
		$step_id = get_queried_object_id();
		if ( 'optin' !== SLCF_Helper::step_type( $step_id ) ) {
			return;
		}
		if ( ! isset( $_POST['slcf_optin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slcf_optin_nonce'] ) ), 'slcf_optin_' . $step_id ) ) {
			wc_add_notice( __( 'Your session expired. Please try again.', 'sl-cart-funnel' ), 'error' );
			return;
		}
		// Honeypot.
		if ( ! empty( $_POST['slcf_website'] ) ) {
			return;
		}
		$s     = SLCF_Helper::step_settings( $step_id );
		$name  = isset( $_POST['slcf_name'] ) ? sanitize_text_field( wp_unslash( $_POST['slcf_name'] ) ) : '';
		$email = isset( $_POST['slcf_email'] ) ? sanitize_email( wp_unslash( $_POST['slcf_email'] ) ) : '';
		$phone = isset( $_POST['slcf_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['slcf_phone'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wc_add_notice( __( 'Please enter a valid email address.', 'sl-cart-funnel' ), 'error' );
			return;
		}
		if ( in_array( 'phone', (array) $s['optin_fields'], true ) && ! empty( $s['phone_required'] ) && '' === $phone ) {
			wc_add_notice( __( 'Please enter your phone number.', 'sl-cart-funnel' ), 'error' );
			return;
		}

		$answers = array();
		foreach ( self::extra_fields( $s['optin_extra'] ) as $f ) {
			$name_attr = 'slcf_x_' . $f['key'];
			$val       = isset( $_POST[ $name_attr ] ) ? ( 'textarea' === $f['type'] ? sanitize_textarea_field( wp_unslash( $_POST[ $name_attr ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $name_attr ] ) ) ) : '';
			if ( 'select' === $f['type'] && '' !== $val && ! in_array( $val, $f['options'], true ) ) {
				$val = '';
			}
			if ( $f['required'] && '' === $val ) {
				/* translators: %s: question */
				wc_add_notice( sprintf( __( 'Please answer: %s', 'sl-cart-funnel' ), $f['label'] ), 'error' );
				return;
			}
			if ( '' !== $val ) {
				$answers[ $f['label'] ] = $val;
			}
		}

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'slcf_leads',
			array(
				'funnel_id'  => SLCF_Helper::funnel_id( SLCF_Helper::control_step( $step_id ) ),
				'step_id'    => $step_id,
				'name'       => $name,
				'email'      => $email,
				'phone'      => $phone,
				'data'       => wp_json_encode( array( 'page' => get_permalink( $step_id ), 'answers' => $answers, 'source' => array_intersect_key( SLCF_Analytics::attribution(), array_flip( array( 'source', 'medium', 'campaign', 'device' ) ) ) ) ),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		SLCF_Analytics::log( $step_id, 'optin' );

		// Prefill checkout.
		if ( ! empty( $s['optin_prefill'] ) && WC()->customer ) {
			$parts = explode( ' ', $name, 2 );
			WC()->customer->set_billing_email( $email );
			if ( $parts[0] ) {
				WC()->customer->set_billing_first_name( $parts[0] );
			}
			if ( ! empty( $parts[1] ) ) {
				WC()->customer->set_billing_last_name( $parts[1] );
			}
			if ( $phone ) {
				WC()->customer->set_billing_phone( $phone );
			}
			WC()->customer->save();
		}
		SLCF_Helper::session_set( 'slcf_optin_lead', 1 );

		SLCF_Webhooks::send(
			'webhook_optin',
			'optin_submitted',
			array(
				'funnel_id' => SLCF_Helper::funnel_id( SLCF_Helper::control_step( $step_id ) ),
				'funnel'    => get_the_title( SLCF_Helper::funnel_id( SLCF_Helper::control_step( $step_id ) ) ),
				'step_id'   => $step_id,
				'name'      => $name,
				'email'     => $email,
				'phone'     => $phone,
				'answers'   => $answers,
			)
		);
		do_action( 'slcf_optin_submitted', $step_id, $name, $email, $phone );

		if ( 'redirect' === $s['optin_success'] && $s['optin_redirect'] ) {
			wp_redirect( esc_url_raw( $s['optin_redirect'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-defined URL.
			exit;
		}
		if ( 'next' === $s['optin_success'] ) {
			$next = SLCF_Helper::resolve_next( $s['next_step'], $step_id );
			if ( $next ) {
				wp_redirect( is_string( $next ) ? $next : SLCF_Helper::step_url( $next ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}
		}
		wc_add_notice( $s['optin_message'], 'success' );
		wp_safe_redirect( add_query_arg( 'slcf_done', '1', get_permalink( $step_id ) ) );
		exit;
	}

	/**
	 * [slcf_optin] form.
	 *
	 * @return string
	 */
	public static function shortcode() {
		$step_id = is_singular( 'slcf_step' ) ? get_queried_object_id() : get_the_ID();
		if ( 'optin' !== SLCF_Helper::step_type( $step_id ) ) {
			return '';
		}
		$s      = SLCF_Helper::step_settings( $step_id );
		$fields = (array) $s['optin_fields'];
		ob_start();
		echo '<div class="slf-optin">';
		if ( function_exists( 'wc_print_notices' ) ) {
			wc_print_notices();
		}
		?>
		<form method="post" class="slf-optin-form">
			<?php wp_nonce_field( 'slcf_optin_' . $step_id, 'slcf_optin_nonce' ); ?>
			<?php if ( in_array( 'name', $fields, true ) ) : ?>
				<p><label for="slcf_name"><?php esc_html_e( 'Your name', 'sl-cart-funnel' ); ?></label>
				<input type="text" id="slcf_name" name="slcf_name" autocomplete="name" /></p>
			<?php endif; ?>
			<p><label for="slcf_email"><?php esc_html_e( 'Email address', 'sl-cart-funnel' ); ?> <span class="required">*</span></label>
			<input type="email" id="slcf_email" name="slcf_email" required autocomplete="email" /></p>
			<?php if ( in_array( 'phone', $fields, true ) ) : ?>
				<p><label for="slcf_phone"><?php esc_html_e( 'Phone', 'sl-cart-funnel' ); ?><?php echo ! empty( $s['phone_required'] ) ? ' <span class="required">*</span>' : ''; ?></label>
				<input type="tel" id="slcf_phone" name="slcf_phone" autocomplete="tel" <?php echo ! empty( $s['phone_required'] ) ? 'required' : ''; ?> /></p>
			<?php endif; ?>
			<?php foreach ( self::extra_fields( $s['optin_extra'] ) as $f ) : ?>
				<?php $fid = 'slcf_x_' . $f['key']; ?>
				<p><label for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $f['label'] ); ?><?php echo $f['required'] ? ' <span class="required">*</span>' : ''; ?></label>
				<?php if ( 'select' === $f['type'] ) : ?>
					<select id="<?php echo esc_attr( $fid ); ?>" name="<?php echo esc_attr( $fid ); ?>" <?php echo $f['required'] ? 'required' : ''; ?>>
						<option value=""><?php esc_html_e( 'Choose one', 'sl-cart-funnel' ); ?></option>
						<?php foreach ( $f['options'] as $o ) : ?>
							<option value="<?php echo esc_attr( $o ); ?>"><?php echo esc_html( $o ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( 'textarea' === $f['type'] ) : ?>
					<textarea id="<?php echo esc_attr( $fid ); ?>" name="<?php echo esc_attr( $fid ); ?>" rows="3" <?php echo $f['required'] ? 'required' : ''; ?>></textarea>
				<?php else : ?>
					<input type="text" id="<?php echo esc_attr( $fid ); ?>" name="<?php echo esc_attr( $fid ); ?>" <?php echo $f['required'] ? 'required' : ''; ?> />
				<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<p class="slf-hp" aria-hidden="true"><input type="text" name="slcf_website" tabindex="-1" autocomplete="off" /></p>
			<button type="submit" name="slcf_optin_submit" value="1" class="slf-button"><?php echo esc_html( $s['optin_button'] ); ?></button>
		</form>
		<?php
		echo '</div>';
		return ob_get_clean();
	}
}
