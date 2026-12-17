<?php
/**
 * Installation: database tables, default options, cron.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install class.
 */
class SLCF_Install {

	const DB_VERSION = '1.3.0';

	/**
	 * Run on activation.
	 */
	public static function activate() {
		SLCF_Migrate::maybe_run();
		self::create_tables();
		self::default_options();

		require_once SLCF_DIR . 'includes/class-slf-post-types.php';
		SLCF_Post_Types::register();
		flush_rewrite_rules();
		update_option( 'slcf_flush_rewrite', 1 );

		if ( ! wp_next_scheduled( 'slcf_cart_cron' ) ) {
			wp_schedule_event( time() + 300, 'slcf_fifteen_minutes', 'slcf_cart_cron' );
		}
		update_option( 'slcf_db_version', self::DB_VERSION );
	}

	/**
	 * Custom cron interval.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		$schedules['slcf_fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (SL Cart Funnel)', 'sl-cart-funnel' ),
		);
		return $schedules;
	}

	/**
	 * Run on deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'slcf_cart_cron' );
		flush_rewrite_rules();
	}

	/**
	 * Upgrade tables if needed (runs on every load, cheap).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'slcf_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
			self::default_options();
			update_option( 'slcf_db_version', self::DB_VERSION );
			update_option( 'slcf_flush_rewrite', 1 );
		}
	}

	/**
	 * Create custom tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$wpdb->prefix}slcf_events (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			funnel_id bigint(20) unsigned NOT NULL DEFAULT 0,
			step_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(20) NOT NULL DEFAULT '',
			visitor varchar(64) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			revenue decimal(18,4) NOT NULL DEFAULT 0,
			session varchar(40) NOT NULL DEFAULT '',
			source varchar(100) NOT NULL DEFAULT '',
			medium varchar(60) NOT NULL DEFAULT '',
			campaign varchar(150) NOT NULL DEFAULT '',
			referrer varchar(190) NOT NULL DEFAULT '',
			device varchar(10) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY funnel_date (funnel_id,created_at),
			KEY step_event (step_id,event),
			KEY created_at (created_at)
		) $charset;
		CREATE TABLE {$wpdb->prefix}slcf_carts (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(64) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			cart_contents longtext NULL,
			cart_total decimal(18,4) NOT NULL DEFAULT 0,
			currency varchar(10) NOT NULL DEFAULT '',
			checkout_url text NULL,
			fields longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'tracking',
			sent_emails text NULL,
			email_log longtext NULL,
			unsubscribed tinyint(1) NOT NULL DEFAULT 0,
			coupon_code varchar(60) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			clicks int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			abandoned_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY status (status),
			KEY email (email)
		) $charset;
		CREATE TABLE {$wpdb->prefix}slcf_mail_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			first_name varchar(100) NOT NULL DEFAULT '',
			token varchar(40) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'queued',
			opens int(10) unsigned NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			orders int(10) unsigned NOT NULL DEFAULT 0,
			revenue decimal(18,4) NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			unsubscribed tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			sent_at datetime NULL DEFAULT NULL,
			opened_at datetime NULL DEFAULT NULL,
			clicked_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY campaign_status (campaign_id,status),
			KEY token (token)
		) $charset;
		CREATE TABLE {$wpdb->prefix}slcf_unsubs (
			email varchar(190) NOT NULL DEFAULT '',
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (email)
		) $charset;
		CREATE TABLE {$wpdb->prefix}slcf_leads (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			funnel_id bigint(20) unsigned NOT NULL DEFAULT 0,
			step_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			data longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY email (email)
		) $charset;";

		dbDelta( $sql );
	}

	/**
	 * Default options.
	 */
	public static function default_options() {
		if ( false === get_option( 'slcf_cart_emails' ) ) {
			update_option( 'slcf_cart_emails', self::default_emails(), false );
		}
		if ( false === get_option( 'slcf_settings' ) ) {
			update_option( 'slcf_settings', array(), false );
		}
	}

	/**
	 * Default abandoned-cart email sequence.
	 *
	 * @return array
	 */
	public static function default_emails() {
		if ( ! class_exists( 'SLCF_Email_Builder' ) && file_exists( SLCF_DIR . 'includes/class-slf-email-builder.php' ) ) {
			require_once SLCF_DIR . 'includes/class-slf-email-builder.php';
		}
		if ( class_exists( 'SLCF_Email_Builder' ) ) {
			return SLCF_Email_Builder::default_sequence();
		}
		return array(
			array(
				'id'           => 'e1',
				'enabled'      => 1,
				'name'         => __( 'Reminder 1 - Forgot something?', 'sl-cart-funnel' ),
				'subject'      => __( '{{customer.firstname}}, you left something in your cart', 'sl-cart-funnel' ),
				'heading'      => __( 'Your cart is waiting', 'sl-cart-funnel' ),
				'body'         => __( "Hi {{customer.firstname}},\n\nWe noticed you didn't finish your order. Your items are still saved:\n\n{{cart.product.table}}\n\n<a href=\"{{cart.checkout_url}}\" style=\"display:inline-block;background:#2563eb;color:#ffffff;padding:12px 26px;border-radius:6px;text-decoration:none;font-weight:bold;\">Complete your order</a>\n\nThanks,\n{{site.title}}\n\n<small>Don't want these reminders? {{cart.unsubscribe}}</small>", 'sl-cart-funnel' ),
				'delay'        => 1,
				'delay_unit'   => 'hour',
				'min_total'    => '',
				'coupon'       => 0,
				'coupon_type'  => 'percent',
				'coupon_value' => 10,
				'coupon_days'  => 2,
			),
			array(
				'id'           => 'e2',
				'enabled'      => 1,
				'name'         => __( 'Reminder 2 - Still interested?', 'sl-cart-funnel' ),
				'subject'      => __( 'Still thinking it over, {{customer.firstname}}?', 'sl-cart-funnel' ),
				'heading'      => __( 'Need any help?', 'sl-cart-funnel' ),
				'body'         => __( "Hi {{customer.firstname}},\n\nIf you had any trouble at checkout, just reply to this email and we'll help.\n\n{{cart.product.table}}\n\n<a href=\"{{cart.checkout_url}}\" style=\"display:inline-block;background:#2563eb;color:#ffffff;padding:12px 26px;border-radius:6px;text-decoration:none;font-weight:bold;\">Return to checkout</a>\n\n{{site.title}}\n\n<small>{{cart.unsubscribe}}</small>", 'sl-cart-funnel' ),
				'delay'        => 1,
				'delay_unit'   => 'day',
				'min_total'    => '',
				'coupon'       => 0,
				'coupon_type'  => 'percent',
				'coupon_value' => 10,
				'coupon_days'  => 2,
			),
			array(
				'id'           => 'e3',
				'enabled'      => 1,
				'name'         => __( 'Reminder 3 - Discount offer', 'sl-cart-funnel' ),
				'subject'      => __( 'A special discount just for you', 'sl-cart-funnel' ),
				'heading'      => __( 'Here is {{coupon.amount}} off', 'sl-cart-funnel' ),
				'body'         => __( "Hi {{customer.firstname}},\n\nUse coupon <strong>{{coupon.code}}</strong> to get {{coupon.amount}} off your order. It expires on {{coupon.expiry}}.\n\n{{cart.product.table}}\n\n<a href=\"{{cart.checkout_url}}\" style=\"display:inline-block;background:#2563eb;color:#ffffff;padding:12px 26px;border-radius:6px;text-decoration:none;font-weight:bold;\">Claim my discount</a>\n\n{{site.title}}\n\n<small>{{cart.unsubscribe}}</small>", 'sl-cart-funnel' ),
				'delay'        => 3,
				'delay_unit'   => 'day',
				'min_total'    => '',
				'coupon'       => 1,
				'coupon_type'  => 'percent',
				'coupon_value' => 10,
				'coupon_days'  => 2,
			),
		);
	}
}
