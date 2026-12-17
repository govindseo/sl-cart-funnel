<?php
/**
 * Abandoned cart recovery: capture, email automation, coupons, recovery links.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart recovery.
 */
class SLCF_Cart_Recovery {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_action( 'wc_ajax_slcf_capture_cart', array( __CLASS__, 'ajax_capture' ) );
		add_action( 'wc_ajax_slcf_cart_optout', array( __CLASS__, 'ajax_optout' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_placed' ), 5, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed_blocks' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'handle_links' ), 25 );
		add_action( 'slcf_cart_cron', array( __CLASS__, 'cron' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'slcf_carts';
	}

	/**
	 * Is tracking allowed for this visitor?
	 *
	 * @return bool
	 */
	public static function can_track() {
		if ( ! SLCF_Helper::module( 'cart_recovery' ) ) {
			return false;
		}
		if ( SLCF_Helper::session_get( 'slcf_cart_optout' ) ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			$roles   = (array) wp_get_current_user()->roles;
			$exclude = (array) SLCF_Helper::setting( 'cart_exclude_roles', array() );
			if ( array_intersect( $roles, $exclude ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Enqueue the capture script on checkout pages.
	 */
	public static function assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() || ! self::can_track() ) {
			return;
		}
		wp_enqueue_script( 'slf-cart-capture', SLCF_URL . 'assets/js/cart-capture.js', array( 'jquery' ), SLCF_VERSION, true );
		wp_localize_script(
			'slf-cart-capture',
			'slcfCart',
			array(
				'ajax'     => WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'nonce'    => wp_create_nonce( 'slcf_cart' ),
				'gdpr'     => (bool) SLCF_Helper::setting( 'cart_gdpr' ),
				'gdprText' => SLCF_Helper::setting( 'cart_gdpr_text' ),
				'noThanks' => __( 'No thanks', 'sl-cart-funnel' ),
			)
		);
	}

	/**
	 * Get a row by token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s", $token ) );
	}

	/**
	 * Get a row by id.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Id.
	 * @param array $data Data.
	 */
	public static function update( $id, $data ) {
		global $wpdb;
		$wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete a row.
	 *
	 * @param int $id Id.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => absint( $id ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Save the visitor's cart (AJAX).
	 */
	public static function ajax_capture() {
		check_ajax_referer( 'slcf_cart', 'nonce' );
		if ( ! self::can_track() || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_success();
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
		$email  = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone  = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$first  = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last   = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$url    = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$fields = array();
		if ( isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ) {
			foreach ( wp_unslash( $_POST['fields'] ) as $k => $v ) {
				$k = sanitize_key( $k );
				if ( preg_match( '/^(billing|shipping)_[a-z0-9_]+$/', $k ) && is_scalar( $v ) ) {
					$fields[ $k ] = sanitize_text_field( $v );
				}
			}
		}
		// phpcs:enable
		if ( ! is_email( $email ) && strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) {
			wp_send_json_success();
		}
		$url = wp_validate_redirect( $url, wc_get_checkout_url() );
		$url = strtok( $url, '?' );

		$contents = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$row = array(
				'product_id'   => (int) $item['product_id'],
				'variation_id' => (int) $item['variation_id'],
				'quantity'     => (int) $item['quantity'],
				'variation'    => isset( $item['variation'] ) ? (array) $item['variation'] : array(),
				'line_total'   => (float) $item['line_total'] + (float) $item['line_tax'],
			);
			foreach ( array( 'slcf_step', 'slcf_pidx', 'slcf_bump', 'slcf_price', 'slcf_pre' ) as $k ) {
				if ( isset( $item[ $k ] ) ) {
					$row[ $k ] = $item[ $k ];
				}
			}
			$contents[] = $row;
		}

		$now   = current_time( 'mysql', true );
		$token = (string) SLCF_Helper::session_get( 'slcf_cart_token', '' );
		$row   = $token ? self::get_by_token( $token ) : null;
		$data  = array(
			'email'         => is_email( $email ) ? $email : '',
			'phone'         => $phone,
			'first_name'    => $first,
			'last_name'     => $last,
			'cart_contents' => wp_json_encode( $contents ),
			'cart_total'    => (float) WC()->cart->get_total( 'edit' ),
			'currency'      => get_woocommerce_currency(),
			'checkout_url'  => $url,
			'fields'        => wp_json_encode( $fields ),
			'updated_at'    => $now,
		);

		global $wpdb;
		if ( $row && ! in_array( $row->status, array( 'recovered', 'completed' ), true ) ) {
			self::update( $row->id, $data );
		} else {
			$token              = strtolower( wp_generate_password( 32, false ) );
			$data['token']      = $token;
			$data['status']     = 'tracking';
			$data['created_at'] = $now;
			$data['sent_emails'] = '[]';
			$wpdb->insert( self::table(), $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			SLCF_Helper::session_set( 'slcf_cart_token', $token );
		}
		wp_send_json_success();
	}

	/**
	 * GDPR opt-out (AJAX).
	 */
	public static function ajax_optout() {
		check_ajax_referer( 'slcf_cart', 'nonce' );
		SLCF_Helper::session_set( 'slcf_cart_optout', 1 );
		$token = (string) SLCF_Helper::session_get( 'slcf_cart_token', '' );
		if ( $token ) {
			$row = self::get_by_token( $token );
			if ( $row ) {
				self::delete( $row->id );
			}
			SLCF_Helper::session_set( 'slcf_cart_token', null );
		}
		wp_send_json_success();
	}

	/**
	 * Block checkout support.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_placed_blocks( $order ) {
		self::order_placed( $order->get_id(), array(), $order );
	}

	/**
	 * Mark recovered / remove when an order is placed.
	 *
	 * @param int      $order_id Order.
	 * @param array    $posted   Posted.
	 * @param WC_Order $order    Order.
	 */
	public static function order_placed( $order_id, $posted, $order ) {
		global $wpdb;
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		$table = self::table();
		$token = (string) SLCF_Helper::session_get( 'slcf_cart_token', '' );
		$row   = $token ? self::get_by_token( $token ) : null;
		$email = $order->get_billing_email();
		if ( ! $row && $email ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s AND status IN ('tracking','abandoned','lost') ORDER BY updated_at DESC LIMIT 1", $email ) );
		}
		if ( $row ) {
			if ( in_array( $row->status, array( 'abandoned', 'lost' ), true ) ) {
				self::update(
					$row->id,
					array(
						'status'     => 'recovered',
						'order_id'   => $order->get_id(),
						'updated_at' => current_time( 'mysql', true ),
					)
				);
				$order->update_meta_data( '_slcf_recovered_cart', $row->id );
				$order->add_order_note( __( 'Abandoned cart recovered by SL Cart Funnel.', 'sl-cart-funnel' ) );
				$order->save();
				$eid = (string) SLCF_Helper::session_get( 'slcf_cart_email', '' );
				if ( $eid ) {
					self::stat( $eid, 'orders' );
					self::stat( $eid, 'revenue', (float) $order->get_total() );
					$order->update_meta_data( '_slcf_recovered_by_email', $eid );
					$order->save();
					SLCF_Helper::session_set( 'slcf_cart_email', null );
				}
				self::notify_admin( $row, $order );
				SLCF_Webhooks::send( 'webhook_cart_recovered', 'cart_recovered', array_merge( self::row_payload( $row ), array( 'order_id' => $order->get_id() ) ) );
				do_action( 'slcf_cart_recovered', $row, $order );
			} elseif ( 'tracking' === $row->status ) {
				self::delete( $row->id );
			}
		}
		// Remove other in-progress rows for the same email.
		if ( $email ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE email = %s AND status = 'tracking'", $email ) );
		}
		SLCF_Helper::session_set( 'slcf_cart_token', null );
	}

	/**
	 * Admin email on recovery.
	 *
	 * @param object   $row   Row.
	 * @param WC_Order $order Order.
	 */
	private static function notify_admin( $row, $order ) {
		if ( ! SLCF_Helper::setting( 'cart_notify_admin' ) ) {
			return;
		}
		/* translators: %s: order number */
		$subject = sprintf( __( 'Abandoned cart recovered - order #%s', 'sl-cart-funnel' ), $order->get_order_number() );
		$body    = sprintf(
			/* translators: 1: customer email, 2: order total, 3: order url */
			__( "Good news! %1\$s came back and completed their order.\n\nOrder total: %2\$s\nView order: %3\$s", 'sl-cart-funnel' ),
			$row->email ? $row->email : $row->phone,
			html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
			$order->get_edit_order_url()
		);
		$slcf_to = get_option( 'slcf_seller_email' );
		wp_mail( $slcf_to ? $slcf_to : get_option( 'admin_email' ), $subject, $body );
	}

	/**
	 * Recovery and unsubscribe links.
	 */
	public static function handle_links() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the 32-char random token is the secret.
		if ( isset( $_GET['slcf_unsubscribe'] ) ) {
			$row = self::get_by_token( sanitize_key( wp_unslash( $_GET['slcf_unsubscribe'] ) ) );
			// Link scanners open links with GET; only a POST (button or one-click header) unsubscribes.
			if ( $row && ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) ) {
				wp_die(
					'<p>' . esc_html__( 'Stop cart reminder emails?', 'sl-cart-funnel' ) . '</p><form method="post"><button type="submit" class="button" style="padding:10px 18px;font-size:15px;cursor:pointer;">' . esc_html__( 'Unsubscribe', 'sl-cart-funnel' ) . '</button></form>',
					esc_html__( 'Unsubscribe', 'sl-cart-funnel' ),
					array( 'response' => 200 )
				);
			}
			if ( $row ) {
				self::update( $row->id, array( 'unsubscribed' => 1 ) );
			}
			wp_die(
				esc_html__( 'You have been unsubscribed. You will not receive any more cart reminders.', 'sl-cart-funnel' ),
				esc_html__( 'Unsubscribed', 'sl-cart-funnel' ),
				array(
					'response'  => 200,
					'link_url'  => esc_url( home_url( '/' ) ),
					'link_text' => esc_html__( 'Back to the store', 'sl-cart-funnel' ),
				)
			);
		}
		if ( isset( $_GET['slcf_open'] ) ) {
			$row = self::get_by_token( sanitize_key( wp_unslash( $_GET['slcf_open'] ) ) );
			$eid = isset( $_GET['e'] ) ? sanitize_key( wp_unslash( $_GET['e'] ) ) : '';
			if ( $row && $eid ) {
				self::stat_once( $row, $eid, 'opens' );
			}
			nocache_headers();
			header( 'Content-Type: image/gif' );
			echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- 1x1 gif.
			exit;
		}
		if ( ! isset( $_GET['slcf_recover'] ) || ! function_exists( 'WC' ) ) {
			return;
		}
		$row = self::get_by_token( sanitize_key( wp_unslash( $_GET['slcf_recover'] ) ) );
		$eid = isset( $_GET['e'] ) ? sanitize_key( wp_unslash( $_GET['e'] ) ) : '';
		// phpcs:enable
		if ( $row && $eid ) {
			self::stat_once( $row, $eid, 'clicks' );
			self::stat_once( $row, $eid, 'opens' ); // A click means it was opened (images may be blocked).
			SLCF_Helper::ensure_session();
			SLCF_Helper::session_set( 'slcf_cart_email', $eid );
		}
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! $row || ! WC()->cart ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		if ( in_array( $row->status, array( 'recovered', 'completed' ), true ) ) {
			wc_add_notice( __( 'This order has already been completed. Thank you!', 'sl-cart-funnel' ), 'notice' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}
		SLCF_Helper::ensure_session();
		WC()->cart->empty_cart();
		$step = 0;
		foreach ( (array) json_decode( (string) $row->cart_contents, true ) as $item ) {
			$extra = array();
			foreach ( array( 'slcf_step', 'slcf_pidx', 'slcf_bump', 'slcf_price', 'slcf_pre' ) as $k ) {
				if ( isset( $item[ $k ] ) ) {
					$extra[ $k ] = $item[ $k ];
				}
			}
			if ( isset( $item['slcf_step'] ) ) {
				$step = absint( $item['slcf_step'] );
			}
			try {
				WC()->cart->add_to_cart( absint( $item['product_id'] ), max( 1, absint( $item['quantity'] ) ), absint( $item['variation_id'] ), (array) $item['variation'], $extra );
			} catch ( Exception $e ) {
				continue;
			}
		}
		if ( WC()->customer ) {
			$fields = (array) json_decode( (string) $row->fields, true );
			if ( $row->email ) {
				$fields['billing_email'] = $row->email;
			}
			if ( $row->phone ) {
				$fields['billing_phone'] = $row->phone;
			}
			if ( $row->first_name ) {
				$fields['billing_first_name'] = $row->first_name;
			}
			if ( $row->last_name ) {
				$fields['billing_last_name'] = $row->last_name;
			}
			foreach ( $fields as $k => $v ) {
				$method = 'set_' . $k;
				if ( is_callable( array( WC()->customer, $method ) ) ) {
					WC()->customer->$method( $v );
				}
			}
			WC()->customer->save();
		}
		if ( $row->coupon_code && ! WC()->cart->has_discount( $row->coupon_code ) ) {
			WC()->cart->apply_coupon( $row->coupon_code );
		}
		SLCF_Helper::session_set( 'slcf_cart_token', $row->token );
		if ( $step ) {
			SLCF_Helper::session_set( 'slcf_cart_step', $step );
		}
		self::update( $row->id, array( 'clicks' => (int) $row->clicks + 1 ) );

		$url = $row->checkout_url ? $row->checkout_url : wc_get_checkout_url();
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Cron: mark abandoned carts, send emails, clean up.
	 */
	public static function cron() {
		global $wpdb;
		if ( ! SLCF_Helper::module( 'cart_recovery' ) ) {
			return;
		}
		$table  = self::table();
		$now    = time();
		$cutoff = gmdate( 'Y-m-d H:i:s', $now - max( 5, (int) SLCF_Helper::setting( 'cart_cutoff', 15 ) ) * MINUTE_IN_SECONDS );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'tracking' AND updated_at < %s LIMIT 200", $cutoff ) );
		foreach ( (array) $rows as $row ) {
			self::update(
				$row->id,
				array(
					'status'       => 'abandoned',
					'abandoned_at' => current_time( 'mysql', true ),
				)
			);
			SLCF_Webhooks::send( 'webhook_cart_abandoned', 'cart_abandoned', self::row_payload( $row ) );
			do_action( 'slcf_cart_abandoned', $row );
		}

		// Stop emails after N days (lost).
		$lost = gmdate( 'Y-m-d H:i:s', $now - max( 1, (int) SLCF_Helper::setting( 'cart_lost_days', 7 ) ) * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'lost' WHERE status = 'abandoned' AND abandoned_at < %s", $lost ) );

		// Email automation.
		$templates = self::templates( true );
		if ( $templates ) {
			$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'abandoned' AND unsubscribed = 0 AND email <> '' ORDER BY abandoned_at ASC LIMIT 100" );
			foreach ( (array) $rows as $row ) {
				$sent      = (array) json_decode( (string) $row->sent_emails, true );
				$abandoned = strtotime( $row->abandoned_at . ' UTC' );
				foreach ( $templates as $tpl ) {
					if ( in_array( $tpl['id'], $sent, true ) ) {
						continue;
					}
					if ( $now < $abandoned + self::delay_seconds( $tpl ) ) {
						break; // Later templates wait too.
					}
					if ( '' !== (string) $tpl['min_total'] && (float) $row->cart_total < (float) $tpl['min_total'] ) {
						$sent[] = $tpl['id']; // Skip permanently.
						continue;
					}
					self::send_email( $row, $tpl );
					$row    = self::get( $row->id );
					$sent   = (array) json_decode( (string) $row->sent_emails, true );
					break; // One email per cart per run.
				}
				self::update( $row->id, array( 'sent_emails' => wp_json_encode( array_values( array_unique( $sent ) ) ) ) );
			}
		}

		// Clean up.
		$days = (int) SLCF_Helper::setting( 'cart_delete_days', 60 );
		if ( $days > 0 ) {
			$old = gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status IN ('tracking','abandoned','lost') AND updated_at < %s", $old ) );
		}
		// phpcs:enable
	}

	/**
	 * Email templates sorted by delay.
	 *
	 * @param bool $enabled_only Only enabled.
	 * @return array
	 */
	public static function templates( $enabled_only = false ) {
		$t = get_option( 'slcf_cart_emails', array() );
		$t = is_array( $t ) ? $t : array();
		if ( $enabled_only ) {
			$t = array_filter(
				$t,
				function ( $x ) {
					return ! empty( $x['enabled'] );
				}
			);
		}
		usort(
			$t,
			function ( $a, $b ) {
				return self::delay_seconds( $a ) - self::delay_seconds( $b );
			}
		);
		return $t;
	}

	/**
	 * Template delay in seconds.
	 *
	 * @param array $tpl Template.
	 * @return int
	 */
	public static function delay_seconds( $tpl ) {
		$units = array(
			'minute' => MINUTE_IN_SECONDS,
			'hour'   => HOUR_IN_SECONDS,
			'day'    => DAY_IN_SECONDS,
		);
		$unit  = isset( $tpl['delay_unit'], $units[ $tpl['delay_unit'] ] ) ? $units[ $tpl['delay_unit'] ] : HOUR_IN_SECONDS;
		return max( 0, (int) ( isset( $tpl['delay'] ) ? $tpl['delay'] : 1 ) ) * $unit;
	}

	/**
	 * Recovery link.
	 *
	 * @param object $row Row.
	 * @return string
	 */
	public static function recovery_url( $row ) {
		return add_query_arg( 'slcf_recover', $row->token, home_url( '/' ) );
	}

	/**
	 * Unsubscribe link.
	 *
	 * @param object $row Row.
	 * @return string
	 */
	public static function unsubscribe_url( $row ) {
		return add_query_arg( 'slcf_unsubscribe', $row->token, home_url( '/' ) );
	}

	/**
	 * Create a single-use coupon.
	 *
	 * @param object $row Row.
	 * @param array  $tpl Template.
	 * @return WC_Coupon|null
	 */
	public static function create_coupon( $row, $tpl ) {
		if ( $row->coupon_code ) {
			$existing = new WC_Coupon( $row->coupon_code );
			if ( $existing->get_id() ) {
				return $existing;
			}
		}
		$code   = 'SLF-' . strtoupper( wp_generate_password( 8, false ) );
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'fixed_cart' === $tpl['coupon_type'] ? 'fixed_cart' : 'percent' );
		$coupon->set_amount( (float) $tpl['coupon_value'] );
		$coupon->set_individual_use( true );
		$coupon->set_usage_limit( 1 );
		if ( $row->email ) {
			$coupon->set_email_restrictions( array( $row->email ) );
		}
		$days = max( 1, (int) $tpl['coupon_days'] );
		$coupon->set_date_expires( time() + $days * DAY_IN_SECONDS );
		$coupon->set_description( __( 'Created automatically by SL Cart Funnel cart recovery.', 'sl-cart-funnel' ) );
		$coupon->save();
		if ( ! empty( $row->id ) ) {
			self::update( $row->id, array( 'coupon_code' => $code ) );
		}
		return $coupon;
	}

	/**
	 * Product table for emails.
	 *
	 * @param object $row Row.
	 * @return string
	 */
	public static function product_table( $row ) {
		$items = (array) json_decode( (string) $row->cart_contents, true );
		$html  = '<table cellspacing="0" cellpadding="8" border="0" style="width:100%;border-collapse:collapse;">';
		foreach ( $items as $item ) {
			$product = wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			$img   = wp_get_attachment_image_url( $product->get_image_id() ? $product->get_image_id() : get_post_thumbnail_id( $item['product_id'] ), 'thumbnail' );
			$total = isset( $item['line_total'] ) ? (float) $item['line_total'] : (float) $product->get_price() * (int) $item['quantity'];
			$html .= '<tr style="border-bottom:1px solid #eee;">';
			$html .= '<td style="width:64px;">' . ( $img ? '<img src="' . esc_url( $img ) . '" width="56" height="56" alt="" style="border-radius:6px;" />' : '' ) . '</td>';
			$html .= '<td>' . esc_html( $product->get_name() ) . ' &times; ' . absint( $item['quantity'] ) . '</td>';
			$html .= '<td style="text-align:right;">' . wp_kses_post( wc_price( $total, array( 'currency' => $row->currency ) ) ) . '</td>';
			$html .= '</tr>';
		}
		$html .= '<tr><td></td><td><strong>' . esc_html__( 'Total', 'sl-cart-funnel' ) . '</strong></td><td style="text-align:right;"><strong>' . wp_kses_post( wc_price( $row->cart_total, array( 'currency' => $row->currency ) ) ) . '</strong></td></tr>';
		return $html . '</table>';
	}

	/**
	 * Tokens for a row.
	 *
	 * @param object         $row    Row.
	 * @param WC_Coupon|null $coupon Coupon.
	 * @return array
	 */
	public static function tokens( $row, $coupon = null, $tpl_id = '' ) {
		$names = array();
		foreach ( (array) json_decode( (string) $row->cart_contents, true ) as $item ) {
			$p = wc_get_product( $item['product_id'] );
			if ( $p ) {
				$names[] = $p->get_name();
			}
		}
		$amount = '';
		$expiry = '';
		if ( $coupon ) {
			$amount = 'percent' === $coupon->get_discount_type() ? wc_format_localized_decimal( $coupon->get_amount() ) . '%' : html_entity_decode( wp_strip_all_tags( wc_price( $coupon->get_amount(), array( 'currency' => $row->currency ) ) ), ENT_QUOTES, 'UTF-8' );
			$expiry = $coupon->get_date_expires() ? wc_format_datetime( $coupon->get_date_expires() ) : '';
		}
		return array(
			'customer.firstname'  => $row->first_name ? $row->first_name : __( 'there', 'sl-cart-funnel' ),
			'customer.lastname'   => $row->last_name,
			'customer.fullname'   => trim( $row->first_name . ' ' . $row->last_name ),
			'customer.email'      => $row->email,
			'customer.phone'      => $row->phone,
			'cart.product.names'  => implode( ', ', $names ),
			'cart.product.table'  => self::product_table( $row ),
			'cart.total'          => html_entity_decode( wp_strip_all_tags( wc_price( $row->cart_total, array( 'currency' => $row->currency ) ) ), ENT_QUOTES, 'UTF-8' ),
			'cart.checkout_url'   => esc_url( $tpl_id ? add_query_arg( 'e', rawurlencode( $tpl_id ), self::recovery_url( $row ) ) : self::recovery_url( $row ) ),
			'cart.unsubscribe'    => '<a href="' . esc_url( self::unsubscribe_url( $row ) ) . '">' . esc_html__( 'Unsubscribe', 'sl-cart-funnel' ) . '</a>',
			'coupon.code'         => $coupon ? strtoupper( $coupon->get_code() ) : '',
			'coupon.amount'       => $amount,
			'coupon.expiry'       => $expiry,
			'site.title'          => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site.url'            => home_url( '/' ),
			'admin.email'         => get_option( 'admin_email' ),
		);
	}

	/**
	 * Send one template to a cart.
	 *
	 * @param object $row  Row.
	 * @param array  $tpl  Template.
	 * @param string $to   Override recipient (tests).
	 * @return bool
	 */
	public static function send_email( $row, $tpl, $to = '', $personal = false ) {
		$coupon  = ! empty( $tpl['coupon'] ) ? self::create_coupon( $row, $tpl ) : ( $row->coupon_code ? new WC_Coupon( $row->coupon_code ) : null );
		$track   = ! $to && ! empty( $row->id ) && ! empty( $tpl['id'] );
		$tokens  = self::tokens( $row, $coupon, $track ? $tpl['id'] : '' );
		$subject = wp_strip_all_tags( SLCF_Helper::replace_tokens( $tpl['subject'], $tokens ) );
		$mailer  = WC()->mailer();
		$message = self::build_message( $tpl, $tokens, $row, $track ? add_query_arg( array( 'slcf_open' => $row->token, 'e' => rawurlencode( $tpl['id'] ) ), home_url( '/' ) ) : '' );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$reply   = SLCF_Helper::setting( 'cart_reply_to' );
		if ( is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		if ( ! $to && ! $personal && ! empty( $row->token ) ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( self::unsubscribe_url( $row ) ) . '>';
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		$from_name  = SLCF_Helper::setting( 'cart_from_name' );
		$from_email = SLCF_Helper::setting( 'cart_from_email' );
		$fn         = function ( $v ) use ( $from_name ) {
			return $from_name ? $from_name : $v;
		};
		$fe         = function ( $v ) use ( $from_email ) {
			return is_email( $from_email ) ? $from_email : $v;
		};
		add_filter( 'woocommerce_email_from_name', $fn, 99 );
		add_filter( 'woocommerce_email_from_address', $fe, 99 );
		$alt = SLCF_Email_Builder::add_text_part( $message );
		$ok  = $mailer->send( $to ? $to : $row->email, $subject, $message, $headers );
		remove_action( 'phpmailer_init', $alt, 20 );
		remove_filter( 'woocommerce_email_from_name', $fn, 99 );
		remove_filter( 'woocommerce_email_from_address', $fe, 99 );

		if ( $ok && $track ) {
			self::stat( $tpl['id'], 'sent' );
		}
		if ( $ok && ! $to && ! empty( $row->id ) ) {
			$data = array();
			if ( ! $personal ) {
				$sent   = (array) json_decode( (string) $row->sent_emails, true );
				$sent[] = $tpl['id'];
				$data['sent_emails'] = wp_json_encode( array_values( array_unique( $sent ) ) );
			}
			$log   = isset( $row->email_log ) ? (array) json_decode( (string) $row->email_log, true ) : array();
			$log[] = array(
				'id'      => $personal ? 'personal' : $tpl['id'],
				'name'    => isset( $tpl['name'] ) ? $tpl['name'] : '',
				'subject' => $subject,
				'at'      => time(),
			);
			$data['email_log'] = wp_json_encode( array_slice( $log, -30 ) );
			self::update( $row->id, $data );
		}
		return (bool) $ok;
	}

	/**
	 * Email HTML for a template: store style (WooCommerce wrapper), plain, or builder.
	 *
	 * @param array  $tpl    Template.
	 * @param array  $tokens Tokens.
	 * @param object $row    Cart row.
	 * @param string $pixel  Open tracking pixel URL.
	 * @return string
	 */
	public static function build_message( $tpl, $tokens, $row, $pixel = '' ) {
		$design = isset( $tpl['design'] ) ? $tpl['design'] : 'woo';
		if ( 'builder' === $design && ! empty( $tpl['blocks'] ) ) {
			return SLCF_Email_Builder::render( $tpl, $tokens, $row, $pixel );
		}
		$body = SLCF_Helper::replace_tokens( (string) $tpl['body'], $tokens );
		if ( 'plain' === $design ) {
			return SLCF_Email_Builder::render_plain( $body, $pixel );
		}
		$heading = wp_strip_all_tags( SLCF_Helper::replace_tokens( (string) $tpl['heading'], $tokens ) );
		$message = WC()->mailer()->wrap_message( $heading, wpautop( $body ) . ( $pixel ? '<img src="' . esc_url( $pixel ) . '" width="1" height="1" alt="" />' : '' ) );
		$email   = new WC_Email();
		return $email->style_inline( $message );
	}

	/**
	 * Add to a per-email counter (sent, opens, clicks, orders, revenue).
	 *
	 * @param string $id  Template id.
	 * @param string $key Counter.
	 * @param float  $n   Amount.
	 */
	public static function stat( $id, $key, $n = 1 ) {
		$id = sanitize_key( $id );
		if ( ! $id ) {
			return;
		}
		$all = get_option( 'slcf_email_stats', array() );
		$all = is_array( $all ) ? $all : array();
		if ( ! isset( $all[ $id ] ) ) {
			$all[ $id ] = array( 'sent' => 0, 'opens' => 0, 'clicks' => 0, 'orders' => 0, 'revenue' => 0 );
		}
		$all[ $id ][ $key ] = ( isset( $all[ $id ][ $key ] ) ? $all[ $id ][ $key ] : 0 ) + $n;
		update_option( 'slcf_email_stats', $all, false );
	}

	/**
	 * Per-email counters.
	 *
	 * @param string $id Template id.
	 * @return array
	 */
	public static function stats_for( $id ) {
		$all = get_option( 'slcf_email_stats', array() );
		$row = is_array( $all ) && isset( $all[ $id ] ) ? (array) $all[ $id ] : array();
		return wp_parse_args( $row, array( 'sent' => 0, 'opens' => 0, 'clicks' => 0, 'orders' => 0, 'revenue' => 0 ) );
	}

	/**
	 * Count an event once per cart and email.
	 *
	 * @param object $row Cart row.
	 * @param string $id  Template id.
	 * @param string $key Counter.
	 */
	private static function stat_once( $row, $id, $key ) {
		$flag = 'slcf_' . $key[0] . '_' . md5( $row->token . '|' . $id );
		if ( get_transient( $flag ) ) {
			return;
		}
		set_transient( $flag, 1, 60 * DAY_IN_SECONDS );
		self::stat( $id, $key );
	}

	/**
	 * WhatsApp chat link for a cart.
	 *
	 * @param object $row Row.
	 * @return string
	 */
	public static function whatsapp_url( $row ) {
		$digits = preg_replace( '/\D/', '', (string) $row->phone );
		if ( strlen( $digits ) < 7 ) {
			return '';
		}
		$text = SLCF_Helper::replace_tokens( SLCF_Helper::setting( 'cart_whatsapp_text' ), self::tokens( $row, $row->coupon_code ? new WC_Coupon( $row->coupon_code ) : null ) );
		return 'https://wa.me/' . $digits . '?text=' . rawurlencode( wp_strip_all_tags( $text ) );
	}

	/**
	 * Webhook payload.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	public static function row_payload( $row ) {
		return array(
			'cart_id'      => (int) $row->id,
			'email'        => $row->email,
			'phone'        => $row->phone,
			'first_name'   => $row->first_name,
			'last_name'    => $row->last_name,
			'cart_total'   => (float) $row->cart_total,
			'currency'     => $row->currency,
			'recovery_url' => self::recovery_url( $row ),
			'items'        => json_decode( (string) $row->cart_contents, true ),
		);
	}
}
