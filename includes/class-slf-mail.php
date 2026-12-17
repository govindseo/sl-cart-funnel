<?php
/**
 * Mail marketing: campaigns to customers and leads, sent in small batches,
 * with open, click, order and unsubscribe tracking.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mail marketing.
 */
class SLCF_Mail {

	/**
	 * Campaign post type.
	 */
	const CPT = 'slcf_campaign';

	/**
	 * Emails per batch.
	 */
	const BATCH = 40;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'handle_links' ), 5 );
		add_action( 'slcf_mail_start', array( __CLASS__, 'start' ) );
		add_action( 'slcf_mail_batch', array( __CLASS__, 'batch' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'attribute_order' ), 25, 3 );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'optin_field' ), 5 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_optin' ), 10, 2 );
	}

	/**
	 * Register the campaign post type (admin only, never public).
	 */
	public static function register() {
		register_post_type(
			self::CPT,
			array(
				'label'           => __( 'Email campaigns', 'sl-cart-funnel' ),
				'public'          => false,
				'show_ui'         => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
			)
		);
	}

	/**
	 * Tables.
	 *
	 * @return array
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'log'    => $wpdb->prefix . 'slcf_mail_log',
			'unsubs' => $wpdb->prefix . 'slcf_unsubs',
		);
	}

	/**
	 * Campaign data with defaults.
	 *
	 * @param int $id Campaign.
	 * @return array
	 */
	public static function get( $id ) {
		$d = get_post_meta( $id, '_slcf_campaign', true );
		return wp_parse_args(
			is_array( $d ) ? $d : array(),
			array(
				'subject'   => '',
				'preheader' => '',
				'blocks'    => array(),
				'style'     => array(),
				'audience'  => 'customers',
				'product'   => 0,
				'days'      => 90,
				'optin'     => 0,
				'status'    => 'draft',
				'send_at'   => 0,
				'sent_at'   => 0,
			)
		);
	}

	/**
	 * Save campaign data.
	 *
	 * @param int   $id   Campaign.
	 * @param array $data Data.
	 */
	public static function put( $id, $data ) {
		update_post_meta( $id, '_slcf_campaign', array_merge( self::get( $id ), $data ) );
	}

	/**
	 * Audiences.
	 *
	 * @return array
	 */
	public static function audiences() {
		return array(
			'customers' => __( 'All customers (everyone who placed an order)', 'sl-cart-funnel' ),
			'everyone'  => __( 'Customers and leads', 'sl-cart-funnel' ),
			'leads'     => __( 'Leads from your forms', 'sl-cart-funnel' ),
			'product'   => __( 'Customers who bought a product', 'sl-cart-funnel' ),
			'inactive'  => __( 'Customers with no order in the last N days', 'sl-cart-funnel' ),
			'recent'    => __( 'Customers who ordered in the last N days', 'sl-cart-funnel' ),
		);
	}

	/**
	 * Unsubscribed emails (lowercase) as a lookup.
	 *
	 * @return array
	 */
	public static function unsubscribed() {
		global $wpdb;
		$t = self::tables()['unsubs'];
		return array_fill_keys( (array) $wpdb->get_col( "SELECT email FROM {$t}" ), true ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Is the WooCommerce customer lookup table usable?
	 *
	 * @return bool
	 */
	private static function has_lookup() {
		global $wpdb;
		$t = $wpdb->prefix . 'wc_customer_lookup';
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * People in an audience: email => first name.
	 *
	 * @param array $c Campaign data.
	 * @return array
	 */
	public static function recipients( $c ) {
		global $wpdb;
		$people = array();
		$add    = function ( $email, $name ) use ( &$people ) {
			$email = strtolower( trim( (string) $email ) );
			if ( is_email( $email ) && ! isset( $people[ $email ] ) ) {
				$people[ $email ] = (string) $name;
			}
		};
		$aud  = $c['audience'];
		$days = max( 1, absint( $c['days'] ) );
		if ( in_array( $aud, array( 'customers', 'everyone', 'inactive', 'recent', 'product' ), true ) ) {
			if ( self::has_lookup() ) {
				$cust  = $wpdb->prefix . 'wc_customer_lookup';
				$stats = $wpdb->prefix . 'wc_order_stats';
				$prod  = $wpdb->prefix . 'wc_order_product_lookup';
				$paid  = "'wc-completed','wc-processing','wc-on-hold'";
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
				if ( 'product' === $aud ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT c.email, c.first_name FROM {$cust} c JOIN {$prod} p ON p.customer_id = c.customer_id JOIN {$stats} s ON s.order_id = p.order_id WHERE s.status IN ({$paid}) AND (p.product_id = %d OR p.variation_id = %d)", absint( $c['product'] ), absint( $c['product'] ) ), ARRAY_A );
				} elseif ( 'inactive' === $aud ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.email, c.first_name FROM {$cust} c JOIN {$stats} s ON s.customer_id = c.customer_id WHERE s.status IN ({$paid}) GROUP BY c.customer_id, c.email, c.first_name HAVING MAX(s.date_created) < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A );
				} elseif ( 'recent' === $aud ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT c.email, c.first_name FROM {$cust} c JOIN {$stats} s ON s.customer_id = c.customer_id WHERE s.status IN ({$paid}) AND s.date_created >= %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A );
				} else {
					$rows = $wpdb->get_results( "SELECT DISTINCT c.email, c.first_name FROM {$cust} c JOIN {$stats} s ON s.customer_id = c.customer_id WHERE s.status IN ({$paid})", ARRAY_A );
				}
				// phpcs:enable
				foreach ( (array) $rows as $r ) {
					$add( $r['email'], $r['first_name'] );
				}
			} else {
				$page = 1;
				do {
					$args = array(
						'limit'    => 200,
						'page'     => $page,
						'status'   => array( 'completed', 'processing', 'on-hold' ),
						'type'     => 'shop_order',
						'orderby'  => 'date',
						'order'    => 'DESC',
					);
					if ( 'recent' === $aud ) {
						$args['date_created'] = '>' . ( time() - $days * DAY_IN_SECONDS );
					}
					$orders = wc_get_orders( $args );
					foreach ( $orders as $o ) {
						if ( 'product' === $aud ) {
							$has = false;
							foreach ( $o->get_items() as $it ) {
								if ( (int) $it->get_product_id() === (int) $c['product'] || (int) $it->get_variation_id() === (int) $c['product'] ) {
									$has = true;
								}
							}
							if ( ! $has ) {
								continue;
							}
						}
						$add( $o->get_billing_email(), $o->get_billing_first_name() );
					}
					++$page;
				} while ( count( $orders ) === 200 && $page < 200 );
			}
		}
		if ( in_array( $aud, array( 'leads', 'everyone' ), true ) ) {
			$t = $wpdb->prefix . 'slcf_leads';
			foreach ( (array) $wpdb->get_results( "SELECT email, name FROM {$t} WHERE email <> ''", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
				$first = trim( strtok( (string) $r['name'], ' ' ) );
				$add( $r['email'], $first );
			}
		}
		if ( ! empty( $c['optin'] ) ) {
			$ok     = array();
			$orders = wc_get_orders(
				array(
					'limit'      => -1,
					'return'     => 'ids',
					'meta_query' => array( array( 'key' => '_slcf_marketing_optin', 'value' => '1' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			foreach ( $orders as $oid ) {
				$o = wc_get_order( $oid );
				if ( $o ) {
					$ok[ strtolower( $o->get_billing_email() ) ] = true;
				}
			}
			$people = array_intersect_key( $people, $ok + ( 'leads' === $aud || 'everyone' === $aud ? self::lead_emails() : array() ) );
		}
		return array_diff_key( $people, self::unsubscribed() );
	}

	/**
	 * Lead emails as a lookup (leads signed up themselves).
	 *
	 * @return array
	 */
	private static function lead_emails() {
		global $wpdb;
		$t = $wpdb->prefix . 'slcf_leads';
		return array_fill_keys( array_map( 'strtolower', (array) $wpdb->get_col( "SELECT email FROM {$t}" ) ), true ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Schedule a hook (Action Scheduler when present, else WP-Cron).
	 *
	 * @param int    $when Timestamp.
	 * @param string $hook Hook.
	 * @param int    $id   Campaign.
	 */
	private static function later( $when, $hook, $id ) {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $when, $hook, array( (int) $id ), 'sl-cart-funnel' );
		} else {
			wp_schedule_single_event( $when, $hook, array( (int) $id ) );
		}
	}

	/**
	 * Cancel scheduled hooks for a campaign.
	 *
	 * @param int $id Campaign.
	 */
	public static function unschedule( $id ) {
		foreach ( array( 'slcf_mail_start', 'slcf_mail_batch' ) as $hook ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook, array( (int) $id ), 'sl-cart-funnel' );
			}
			wp_clear_scheduled_hook( $hook, array( (int) $id ) );
		}
	}

	/**
	 * Queue a campaign now or later.
	 *
	 * @param int $id   Campaign.
	 * @param int $when Timestamp (0 = now).
	 */
	public static function queue( $id, $when = 0 ) {
		self::unschedule( $id );
		self::put(
			$id,
			array(
				'status'  => $when > time() ? 'scheduled' : 'sending',
				'send_at' => $when > time() ? $when : time(),
			)
		);
		if ( $when > time() ) {
			self::later( $when, 'slcf_mail_start', $id );
		} else {
			self::start( $id );
		}
	}

	/**
	 * Build the recipient list and send the first batch.
	 *
	 * @param int $id Campaign.
	 */
	public static function start( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( ! in_array( $c['status'], array( 'scheduled', 'sending' ), true ) ) {
			return;
		}
		$log = self::tables()['log'];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$done = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE campaign_id = %d", $id ) );
		if ( ! $done ) {
			$now = current_time( 'mysql', true );
			foreach ( self::recipients( $c ) as $email => $name ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$log,
					array(
						'campaign_id' => $id,
						'email'       => $email,
						'first_name'  => substr( $name, 0, 100 ),
						'token'       => strtolower( wp_generate_password( 24, false ) ),
						'status'      => 'queued',
						'created_at'  => $now,
					)
				);
			}
		}
		self::put( $id, array( 'status' => 'sending' ) );
		self::batch( $id );
	}

	/**
	 * Send one batch, then schedule the next.
	 *
	 * @param int $id Campaign.
	 */
	public static function batch( $id ) {
		global $wpdb;
		$c = self::get( $id );
		if ( 'sending' !== $c['status'] ) {
			return;
		}
		$log  = self::tables()['log'];
		$size = max( 5, min( 200, absint( SLCF_Helper::setting( 'mail_batch', self::BATCH ) ) ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$log} WHERE campaign_id = %d AND status = 'queued' ORDER BY id ASC LIMIT %d", $id, $size ) );
		$skip = self::unsubscribed();
		foreach ( (array) $rows as $r ) {
			if ( isset( $skip[ strtolower( $r->email ) ] ) ) {
				$wpdb->update( $log, array( 'status' => 'skipped' ), array( 'id' => $r->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			$ok = self::send( $id, $c, $r );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$log,
				array(
					'status'  => $ok ? 'sent' : 'failed',
					'sent_at' => current_time( 'mysql', true ),
				),
				array( 'id' => $r->id )
			);
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE campaign_id = %d AND status = 'queued'", $id ) );
		if ( $left ) {
			self::later( time() + 60, 'slcf_mail_batch', $id );
		} else {
			self::put(
				$id,
				array(
					'status'  => 'sent',
					'sent_at' => time(),
				)
			);
		}
	}

	/**
	 * Tokens for one person.
	 *
	 * @param object|null $r Log row (null for tests and previews).
	 * @return array
	 */
	public static function tokens( $r ) {
		$name = $r ? (string) $r->first_name : '';
		$unsub = $r ? self::link( 'slcf_unsub', $r->token ) : home_url( '/' );
		return array(
			'customer.firstname'  => '' !== $name ? $name : __( 'there', 'sl-cart-funnel' ),
			'customer.lastname'   => '',
			'customer.fullname'   => $name,
			'customer.email'      => $r ? $r->email : '',
			'cart.product.table'  => '',
			'cart.product.names'  => '',
			'cart.total'          => '',
			'cart.checkout_url'   => esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ),
			'cart.unsubscribe'    => '<a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe', 'sl-cart-funnel' ) . '</a>',
			'coupon.code'         => '',
			'coupon.amount'       => '',
			'coupon.expiry'       => '',
			'site.title'          => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site.url'            => home_url( '/' ),
		);
	}

	/**
	 * Signed tracking link.
	 *
	 * @param string $key   Query key.
	 * @param string $token Row token.
	 * @param string $url   Target URL for clicks.
	 * @return string
	 */
	public static function link( $key, $token, $url = '' ) {
		$args = array(
			$key => $token,
			's'  => substr( wp_hash( $key . '|' . $token . '|' . $url ), 0, 16 ),
		);
		if ( '' !== $url ) {
			$args['u'] = rtrim( strtr( base64_encode( $url ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Email HTML for one person (or a preview when $r is null).
	 *
	 * @param array       $c Campaign data.
	 * @param object|null $r Log row.
	 * @return string
	 */
	public static function render( $c, $r = null ) {
		$tokens = self::tokens( $r );
		$tpl    = array(
			'blocks'    => $c['blocks'],
			'style'     => $c['style'],
			'preheader' => $c['preheader'],
		);
		$fake   = (object) array(
			'cart_contents' => '[]',
			'cart_total'    => 0,
			'currency'      => get_woocommerce_currency(),
		);
		$html   = SLCF_Email_Builder::render( $tpl, $tokens, $fake, $r ? self::link( 'slcf_mo', $r->token ) : '' );
		if ( ! $r ) {
			return $html;
		}
		// Track clicks: wrap every web link except the unsubscribe link.
		$unsub = self::link( 'slcf_unsub', $r->token );
		return preg_replace_callback(
			'/href="(https?:\/\/[^"]+)"/i',
			function ( $m ) use ( $r, $unsub ) {
				$url = html_entity_decode( $m[1], ENT_QUOTES );
				if ( $url === $unsub || false !== strpos( $url, 'slcf_unsub=' ) ) {
					return $m[0];
				}
				return 'href="' . esc_url( self::link( 'slcf_mc', $r->token, $url ) ) . '"';
			},
			$html
		);
	}

	/**
	 * Send to one person.
	 *
	 * @param int    $id Campaign.
	 * @param array  $c  Campaign data.
	 * @param object $r  Log row.
	 * @param string $to Test address (no tracking).
	 * @return bool
	 */
	public static function send( $id, $c, $r = null, $to = '' ) {
		$subject = wp_strip_all_tags( SLCF_Helper::replace_tokens( (string) $c['subject'], self::tokens( $r ) ) );
		$html    = self::render( $c, $to ? null : $r );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$reply   = SLCF_Helper::setting( 'cart_reply_to' );
		if ( is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		if ( $r && ! $to ) {
			$headers[] = 'List-Unsubscribe: <' . esc_url_raw( self::link( 'slcf_unsub', $r->token ) ) . '>';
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
		add_filter( 'wp_mail_from_name', $fn, 99 );
		add_filter( 'wp_mail_from', $fe, 99 );
		$alt = SLCF_Email_Builder::add_text_part( $html );
		$ok  = wp_mail( $to ? $to : $r->email, $subject, $html, $headers );
		remove_action( 'phpmailer_init', $alt, 20 );
		remove_filter( 'wp_mail_from_name', $fn, 99 );
		remove_filter( 'wp_mail_from', $fe, 99 );
		return (bool) $ok;
	}

	/**
	 * Log row by token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function row( $token ) {
		global $wpdb;
		$log = self::tables()['log'];
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$log} WHERE token = %s", sanitize_key( $token ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Key prefix the incoming tracking link was signed with. Emails sent before 1.7.0 use "slf_".
	 *
	 * @return string
	 */
	private static function link_prefix() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks which signed link format arrived.
		return ( isset( $_GET['slf_mo'] ) || isset( $_GET['slf_mc'] ) || isset( $_GET['slf_unsub'] ) ) ? 'slf_' : 'slcf_';
	}

	/**
	 * Opens, clicks and unsubscribes.
	 */
	public static function handle_links() {
		global $wpdb;
		$log = self::tables()['log'];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed links.
		$sig = isset( $_GET['s'] ) ? sanitize_key( wp_unslash( $_GET['s'] ) ) : '';
		if ( isset( $_GET['slcf_mo'] ) ) {
			$token = sanitize_key( wp_unslash( $_GET['slcf_mo'] ) );
			$r     = self::row( $token );
			if ( $r && hash_equals( substr( wp_hash( self::link_prefix() . 'mo|' . $token . '|' ), 0, 16 ), $sig ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$log} SET opens = opens + 1, opened_at = COALESCE(opened_at, %s) WHERE id = %d", current_time( 'mysql', true ), $r->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			}
			nocache_headers();
			header( 'Content-Type: image/gif' );
			echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			exit;
		}
		if ( isset( $_GET['slcf_mc'], $_GET['u'] ) ) {
			$token = sanitize_key( wp_unslash( $_GET['slcf_mc'] ) );
			$url   = base64_decode( strtr( sanitize_text_field( wp_unslash( $_GET['u'] ) ), '-_', '+/' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$r     = self::row( $token );
			if ( ! $r || ! $url || ! hash_equals( substr( wp_hash( self::link_prefix() . 'mc|' . $token . '|' . $url ), 0, 16 ), $sig ) || ! preg_match( '#^https?://#i', $url ) ) {
				wp_safe_redirect( home_url( '/' ) );
				exit;
			}
			$now = current_time( 'mysql', true );
			$wpdb->query( $wpdb->prepare( "UPDATE {$log} SET clicks = clicks + 1, clicked_at = COALESCE(clicked_at, %s), opened_at = COALESCE(opened_at, %s) WHERE id = %d", $now, $now, $r->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			if ( ! headers_sent() ) {
				setcookie( 'slcf_mcid', $r->token, time() + 7 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
			$url = add_query_arg(
				array(
					'utm_source'   => 'email',
					'utm_medium'   => 'email',
					'utm_campaign' => sanitize_title( get_the_title( (int) $r->campaign_id ) ),
				),
				$url
			);
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- signed link from our own email.
			exit;
		}
		if ( isset( $_GET['slcf_unsub'] ) ) {
			$token = sanitize_key( wp_unslash( $_GET['slcf_unsub'] ) );
			$r     = self::row( $token );
			if ( $r && hash_equals( substr( wp_hash( self::link_prefix() . 'unsub|' . $token . '|' ), 0, 16 ), $sig ) ) {
				// Link scanners open links with GET; only a POST (button or one-click header) unsubscribes.
				if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
					wp_die(
						'<p>' . esc_html( sprintf( /* translators: %s: email */ __( 'Stop marketing emails to %s?', 'sl-cart-funnel' ), $r->email ) ) . '</p><form method="post"><button type="submit" class="button" style="padding:10px 18px;font-size:15px;cursor:pointer;">' . esc_html__( 'Unsubscribe', 'sl-cart-funnel' ) . '</button></form>',
						esc_html__( 'Unsubscribe', 'sl-cart-funnel' ),
						array( 'response' => 200 )
					);
				}
				$t = self::tables()['unsubs'];
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
				if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$t} WHERE email = %s", strtolower( $r->email ) ) ) ) {
					$wpdb->insert( $t, array( 'email' => strtolower( $r->email ), 'campaign_id' => (int) $r->campaign_id, 'created_at' => current_time( 'mysql', true ) ) );
				}
				$wpdb->update( $log, array( 'unsubscribed' => 1 ), array( 'id' => $r->id ) );
				// phpcs:enable
				wp_die(
					esc_html__( 'You are unsubscribed. You will not get marketing emails from us again. Order emails (receipts, delivery) still arrive.', 'sl-cart-funnel' ),
					esc_html__( 'Unsubscribed', 'sl-cart-funnel' ),
					array( 'response' => 200 )
				);
			}
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		// phpcs:enable
	}

	/**
	 * Credit an order to the campaign the buyer clicked (7 days).
	 *
	 * @param int      $order_id Order.
	 * @param array    $posted   Posted data.
	 * @param WC_Order $order    Order.
	 */
	public static function attribute_order( $order_id, $posted, $order ) {
		if ( empty( $_COOKIE['slcf_mcid'] ) ) {
			return;
		}
		$r = self::row( sanitize_key( wp_unslash( $_COOKIE['slcf_mcid'] ) ) );
		if ( ! $r ) {
			return;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		global $wpdb;
		$log = self::tables()['log'];
		$wpdb->query( $wpdb->prepare( "UPDATE {$log} SET orders = orders + 1, revenue = revenue + %f, order_id = IF(order_id = 0, %d, order_id) WHERE id = %d", (float) $order->get_total(), $order->get_id(), $r->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$order->update_meta_data( '_slcf_mail_campaign', (int) $r->campaign_id );
		$order->save_meta_data();
	}

	/**
	 * Numbers for one campaign (or all when $id is 0) in a period.
	 *
	 * @param int    $id   Campaign (0 = all).
	 * @param string $from From (UTC) or ''.
	 * @param string $to   To (UTC) or ''.
	 * @return array
	 */
	public static function stats( $id = 0, $from = '', $to = '' ) {
		global $wpdb;
		$log   = self::tables()['log'];
		$where = "status = 'sent'";
		if ( $id ) {
			$where .= $wpdb->prepare( ' AND campaign_id = %d', $id );
		}
		if ( $from && $to ) {
			$where .= $wpdb->prepare( ' AND sent_at BETWEEN %s AND %s', $from, $to );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$r   = $wpdb->get_row( "SELECT COUNT(*) AS sent, SUM(opened_at IS NOT NULL) AS opened, SUM(clicked_at IS NOT NULL) AS clicked, SUM(orders > 0) AS buyers, SUM(orders) AS orders, SUM(revenue) AS revenue, SUM(unsubscribed) AS unsubs FROM {$log} WHERE {$where}", ARRAY_A );
		$out = array_map( 'floatval', wp_parse_args( array_filter( (array) $r, 'is_numeric' ), array( 'sent' => 0, 'opened' => 0, 'clicked' => 0, 'buyers' => 0, 'orders' => 0, 'revenue' => 0, 'unsubs' => 0 ) ) );
		if ( $id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$q             = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(status = 'queued') AS queued, SUM(status = 'failed') AS failed FROM {$log} WHERE campaign_id = %d", $id ), ARRAY_A );
			$out['total']  = (float) ( isset( $q['total'] ) ? $q['total'] : 0 );
			$out['queued'] = (float) ( isset( $q['queued'] ) ? $q['queued'] : 0 );
			$out['failed'] = (float) ( isset( $q['failed'] ) ? $q['failed'] : 0 );
		}
		$out['open_rate']  = $out['sent'] ? 100 * $out['opened'] / $out['sent'] : 0;
		$out['click_rate'] = $out['sent'] ? 100 * $out['clicked'] / $out['sent'] : 0;
		$out['conv_rate']  = $out['sent'] ? 100 * $out['buyers'] / $out['sent'] : 0;
		return $out;
	}

	/**
	 * Checkout checkbox: "Email me offers".
	 */
	public static function optin_field() {
		if ( ! SLCF_Helper::setting( 'mail_optin' ) ) {
			return;
		}
		$label = SLCF_Helper::setting( 'mail_optin_text' );
		echo '<p class="form-row slf-mail-optin"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox"><input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="slcf_mail_optin" value="1" /> <span>' . esc_html( $label ? $label : __( 'Email me news and offers', 'sl-cart-funnel' ) ) . '</span></label></p>';
	}

	/**
	 * Save the checkbox on the order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Data.
	 */
	public static function save_optin( $order, $data ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checks the checkout nonce.
		if ( ! empty( $_POST['slcf_mail_optin'] ) ) {
			$order->update_meta_data( '_slcf_marketing_optin', '1' );
		}
	}

	/**
	 * Ready-made campaign designs.
	 *
	 * @return array
	 */
	public static function starters() {
		$types = SLCF_Email_Builder::block_types();
		$b     = function ( $type, $props = array() ) use ( $types ) {
			if ( 'footer' === $type && ! $props ) {
				$props = array( 'text' => self::footer_text() );
			}
			return array(
				'type'  => $type,
				'props' => array_merge( $types[ $type ]['props'], $props ),
			);
		};
		return array(
			'bestsellers' => array(
				'name'    => __( 'Best sellers', 'sl-cart-funnel' ),
				'desc'    => __( 'Your top selling products in a clean grid. Works for any store, any time.', 'sl-cart-funnel' ),
				'subject' => __( 'Our customers love these, {{customer.firstname}}', 'sl-cart-funnel' ),
				'blocks'  => array(
					$b( 'logo' ),
					$b( 'heading', array( 'text' => __( 'This month\'s best sellers', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'text', array( 'text' => __( 'Hi {{customer.firstname}}, these are the products other customers picked most. Have a look.', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'shop', array( 'mode' => 'best', 'count' => 4 ) ),
					$b( 'button', array( 'text' => __( 'Shop all products', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'band' ),
				),
			),
			'sale'        => array(
				'name'    => __( 'Sale announcement', 'sl-cart-funnel' ),
				'desc'    => __( 'A big headline, a coupon box and the products on sale. For Black Friday, Diwali and other sales.', 'sl-cart-funnel' ),
				'subject' => __( 'The sale is on: save on your favourites', 'sl-cart-funnel' ),
				'blocks'  => array(
					$b( 'logo' ),
					$b( 'heading', array( 'text' => __( 'Our biggest sale of the year', 'sl-cart-funnel' ), 'align' => 'center', 'size' => 30 ) ),
					$b( 'text', array( 'text' => __( 'For a few days only. Prices are already reduced, no code needed.', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'button', array( 'text' => __( 'Shop the sale', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'shop', array( 'mode' => 'sale', 'count' => 4 ) ),
					$b( 'band' ),
				),
			),
			'new'         => array(
				'name'    => __( 'New arrivals', 'sl-cart-funnel' ),
				'desc'    => __( 'Show what just arrived in your store.', 'sl-cart-funnel' ),
				'subject' => __( 'Just in: new at {{site.title}}', 'sl-cart-funnel' ),
				'blocks'  => array(
					$b( 'logo', array( 'align' => 'left' ) ),
					$b( 'heading', array( 'text' => __( 'New this week', 'sl-cart-funnel' ) ) ),
					$b( 'text', array( 'text' => __( 'Hi {{customer.firstname}}, here is what just landed. Be the first to try it.', 'sl-cart-funnel' ) ) ),
					$b( 'shop', array( 'mode' => 'new', 'count' => 4 ) ),
					$b( 'band' ),
				),
			),
			'spotlight'   => array(
				'name'    => __( 'Product spotlight', 'sl-cart-funnel' ),
				'desc'    => __( 'One product, a clear reason to buy and one button.', 'sl-cart-funnel' ),
				'subject' => __( 'Meet our most loved product', 'sl-cart-funnel' ),
				'blocks'  => array(
					$b( 'logo' ),
					$b( 'heading', array( 'text' => __( 'The one everyone asks about', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'shop', array( 'mode' => 'best', 'count' => 1, 'columns' => 1 ) ),
					$b( 'text', array( 'text' => __( 'Here is why customers keep coming back for it. Add your 2 or 3 best reasons here.', 'sl-cart-funnel' ), 'align' => 'center' ) ),
					$b( 'band' ),
				),
			),
			'newsletter'  => array(
				'name'    => __( 'Simple newsletter', 'sl-cart-funnel' ),
				'desc'    => __( 'Text first, like a note from the owner. Add an image or products if you like.', 'sl-cart-funnel' ),
				'subject' => __( 'A quick update from {{site.title}}', 'sl-cart-funnel' ),
				'blocks'  => array(
					$b( 'logo', array( 'align' => 'left' ) ),
					$b( 'text', array( 'text' => __( "Hi {{customer.firstname}},\n\nWrite your update here. Keep it short and personal: what is new, what you learned, what is coming next.\n\nThanks for being a customer,\n{{site.title}}", 'sl-cart-funnel' ) ) ),
					$b( 'band' ),
				),
			),
		);
	}

	/**
	 * Footer line for marketing emails.
	 *
	 * @return string
	 */
	public static function footer_text() {
		return __( 'You get this email because you shopped with or signed up at {{site.title}}. {{cart.unsubscribe}}', 'sl-cart-funnel' );
	}

	/**
	 * Saved templates (from "Save as template").
	 *
	 * @return array
	 */
	public static function saved_templates() {
		$t = get_option( 'slcf_mail_templates', array() );
		return is_array( $t ) ? $t : array();
	}
}
