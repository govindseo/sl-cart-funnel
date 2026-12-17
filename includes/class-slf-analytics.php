<?php
/**
 * Analytics: event logging and reports.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Analytics.
 */
class SLCF_Analytics {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'checkout_conversion' ), 20, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'capture_source' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'source_script' ), 1 );
	}

	/**
	 * Browser fallback: some caches (LiteSpeed "Drop Query String", CDNs)
	 * remove utm_*, gclid and fbclid before WordPress sees them. This tiny
	 * script keeps them, and the referring site, in a short-lived cookie.
	 */
	public static function source_script() {
		if ( ! SLCF_Helper::module( 'analytics' ) || is_admin() ) {
			return;
		}
		?>
		<?php ob_start(); ?>(function(){try{var p=new URLSearchParams(location.search),k=['utm_source','utm_medium','utm_campaign','gclid','fbclid','msclkid','ttclid'],o={},n=0;k.forEach(function(x){var v=p.get(x);if(v){o[x]=v.slice(0,150);n++;}});var r=document.referrer,h=location.hostname.replace(/^www\./,'');if(r){var rh=new URL(r).hostname.replace(/^www\./,'');if(rh&&rh!==h){o.ref=rh;n++;}}if(!n){return;}o.ts=Math.floor(Date.now()/1000);document.cookie='slcf_lp='+encodeURIComponent(JSON.stringify(o))+';path=/;max-age=1800;SameSite=Lax'+(location.protocol==='https:'?';Secure':'');}catch(e){}})();<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
		<?php
	}

	/**
	 * Remember where the visitor came from as soon as they land, on funnel
	 * pages and on any page opened from an ad, a tagged link or another site.
	 */
	public static function capture_source() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tagged = isset( $_GET['utm_source'] ) || isset( $_GET['gclid'] ) || isset( $_GET['fbclid'] ) || isset( $_GET['msclkid'] ) || isset( $_GET['ttclid'] );
		// phpcs:enable
		$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST ) : '';
		$own  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$away = $ref && preg_replace( '/^www\./', '', strtolower( $ref ) ) !== preg_replace( '/^www\./', '', strtolower( $own ) );
		if ( $tagged || $away || is_singular( 'slcf_step' ) ) {
			self::attribution();
		}
	}

	/**
	 * Should the current visitor be tracked?
	 *
	 * @return bool
	 */
	public static function should_track() {
		if ( SLCF_Helper::setting( 'exclude_admin_tracking' ) && current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		return ! ( isset( $_SERVER['HTTP_USER_AGENT'] ) && preg_match( '/bot|crawl|spider|slurp|preview/i', sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) );
	}

	/**
	 * Log an event.
	 *
	 * @param int    $step_id  Step.
	 * @param string $event    view|conversion|offer_accept|offer_reject|bump|optin.
	 * @param float  $revenue  Revenue.
	 * @param int    $order_id Order.
	 */
	public static function log( $step_id, $event, $revenue = 0, $order_id = 0 ) {
		global $wpdb;
		if ( ! SLCF_Helper::module( 'analytics' ) ) {
			return;
		}
		if ( ! self::should_track() && 'view' === $event ) {
			return;
		}
		$src = self::attribution();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'slcf_events',
			array(
				'funnel_id'  => SLCF_Helper::funnel_id( SLCF_Helper::control_step( $step_id ) ),
				'step_id'    => absint( $step_id ),
				'event'      => sanitize_key( $event ),
				'visitor'    => SLCF_Helper::visitor_id(),
				'order_id'   => absint( $order_id ),
				'revenue'    => (float) $revenue,
				'session'    => $src['session'],
				'source'     => $src['source'],
				'medium'     => $src['medium'],
				'campaign'   => $src['campaign'],
				'referrer'   => $src['referrer'],
				'device'     => $src['device'],
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Where this visit came from (GA4 style session attribution).
	 *
	 * A session lasts 30 minutes from the last hit. The source of a session
	 * comes from UTM tags, ad click ids or the referrer of its first page.
	 *
	 * @return array session, source, medium, campaign, referrer, device.
	 */
	public static function attribution() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$get    = function ( $k ) {
			return isset( $_GET[ $k ] ) ? substr( sanitize_text_field( wp_unslash( $_GET[ $k ] ) ), 0, 150 ) : '';
		};
		$ref    = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$cookie = isset( $_COOKIE['slcf_src'] ) ? json_decode( base64_decode( sanitize_text_field( wp_unslash( $_COOKIE['slcf_src'] ) ) ), true ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		// phpcs:enable
		// Landing info saved by the browser script (survives caches that drop UTM tags).
		$lp = isset( $_COOKIE['slcf_lp'] ) ? json_decode( sanitize_text_field( wp_unslash( $_COOKIE['slcf_lp'] ) ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_array( $lp ) && ! empty( $lp['ts'] ) && ( ! is_array( $cookie ) || (int) $lp['ts'] > (int) ( isset( $cookie['lt'] ) ? $cookie['lt'] : 0 ) ) ) {
			$plain = $get;
			$get   = function ( $k ) use ( $plain, $lp ) {
				$v = $plain( $k );
				return '' !== $v ? $v : ( isset( $lp[ $k ] ) ? substr( sanitize_text_field( (string) $lp[ $k ] ), 0, 150 ) : '' );
			};
			if ( ! $ref && ! empty( $lp['ref'] ) ) {
				$ref = 'https://' . sanitize_text_field( (string) $lp['ref'] ) . '/';
			}
			$lp_used = (int) $lp['ts'];
		}
		$host     = $ref ? strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) ) : '';
		$own      = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$internal = $host && ( $host === $own || preg_replace( '/^www\./', '', $host ) === preg_replace( '/^www\./', '', $own ) );
		$tagged   = '' !== $get( 'utm_source' ) || '' !== $get( 'gclid' ) || '' !== $get( 'fbclid' ) || '' !== $get( 'ttclid' ) || '' !== $get( 'msclkid' );
		$fresh    = ! is_array( $cookie ) || empty( $cookie['s'] ) || ( isset( $cookie['t'] ) && time() - (int) $cookie['t'] > 30 * MINUTE_IN_SECONDS );

		if ( $fresh || $tagged || ( $host && ! $internal ) ) {
			list( $source, $medium ) = self::classify( $get, $host, $internal );
			$cookie = array(
				's'  => ( $fresh || empty( $cookie['s'] ) ) ? strtolower( wp_generate_password( 20, false ) ) : $cookie['s'],
				'so' => $source,
				'me' => $medium,
				'ca' => $get( 'utm_campaign' ),
				'rf' => ( $host && ! $internal ) ? substr( $host, 0, 190 ) : '',
			);
		}
		$cookie['t'] = time();
		if ( ! empty( $lp_used ) ) {
			$cookie['lt'] = $lp_used;
		}
		if ( ! headers_sent() ) {
			setcookie( 'slcf_src', base64_encode( wp_json_encode( $cookie ) ), time() + 30 * MINUTE_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		$_COOKIE['slcf_src'] = base64_encode( wp_json_encode( $cookie ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		$device = 'desktop';
		if ( preg_match( '/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua ) ) {
			$device = 'tablet';
		} elseif ( preg_match( '/Mobile|iPhone|iPod|Android|BlackBerry|Opera Mini|IEMobile/i', $ua ) ) {
			$device = 'mobile';
		}
		$cache = array(
			'session'  => substr( sanitize_key( $cookie['s'] ), 0, 40 ),
			'source'   => substr( sanitize_text_field( $cookie['so'] ), 0, 100 ),
			'medium'   => substr( sanitize_text_field( $cookie['me'] ), 0, 60 ),
			'campaign' => substr( sanitize_text_field( isset( $cookie['ca'] ) ? $cookie['ca'] : '' ), 0, 150 ),
			'referrer' => substr( sanitize_text_field( isset( $cookie['rf'] ) ? $cookie['rf'] : '' ), 0, 190 ),
			'device'   => $device,
		);
		return $cache;
	}

	/**
	 * Source and medium for a landing hit.
	 *
	 * @param callable $get      Query reader.
	 * @param string   $host     Referrer host.
	 * @param bool     $internal Same site.
	 * @return array [source, medium]
	 */
	public static function classify( $get, $host, $internal ) {
		if ( '' !== $get( 'utm_source' ) ) {
			return array( strtolower( $get( 'utm_source' ) ), '' !== $get( 'utm_medium' ) ? strtolower( $get( 'utm_medium' ) ) : '(not set)' );
		}
		if ( '' !== $get( 'gclid' ) ) {
			return array( 'google', 'cpc' );
		}
		if ( '' !== $get( 'msclkid' ) ) {
			return array( 'bing', 'cpc' );
		}
		if ( '' !== $get( 'ttclid' ) ) {
			return array( 'tiktok', 'paid' );
		}
		if ( '' !== $get( 'fbclid' ) && ( ! $host || $internal ) ) {
			return array( 'facebook', 'social' );
		}
		if ( ! $host || $internal ) {
			return array( '(direct)', '(none)' );
		}
		$h       = preg_replace( '/^(www|m|l|lm|mobile)\./', '', $host );
		$search  = array( 'google' => 'google', 'bing' => 'bing', 'yahoo' => 'yahoo', 'duckduckgo' => 'duckduckgo', 'yandex' => 'yandex', 'baidu' => 'baidu', 'ecosia' => 'ecosia' );
		$social  = array( 'facebook' => 'facebook', 'fb.' => 'facebook', 'instagram' => 'instagram', 't.co' => 'twitter', 'twitter' => 'twitter', 'x.com' => 'twitter', 'linkedin' => 'linkedin', 'lnkd' => 'linkedin', 'youtube' => 'youtube', 'pinterest' => 'pinterest', 'reddit' => 'reddit', 'whatsapp' => 'whatsapp', 'wa.me' => 'whatsapp', 'telegram' => 'telegram', 't.me' => 'telegram', 'quora' => 'quora', 'threads' => 'threads' );
		foreach ( $search as $needle => $name ) {
			if ( false !== strpos( $h, $needle . '.' ) ) {
				return array( $name, 'organic' );
			}
		}
		foreach ( $social as $needle => $name ) {
			if ( 0 === strpos( $h, $needle ) || false !== strpos( $h, '.' . $needle ) || false !== strpos( $h, $needle . '.' ) ) {
				return array( $name, 'social' );
			}
		}
		if ( false !== strpos( $h, 'chatgpt' ) || false !== strpos( $h, 'openai' ) || false !== strpos( $h, 'perplexity' ) || false !== strpos( $h, 'claude.ai' ) || false !== strpos( $h, 'gemini' ) || false !== strpos( $h, 'copilot' ) ) {
			return array( $h, 'ai' );
		}
		return array( $h, 'referral' );
	}

	/**
	 * Record checkout conversion.
	 *
	 * @param int      $order_id    Order.
	 * @param array    $posted_data Posted.
	 * @param WC_Order $order       Order.
	 */
	public static function checkout_conversion( $order_id, $posted_data, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		$step = absint( $order->get_meta( '_slcf_checkout_id' ) );
		if ( ! $step ) {
			return;
		}
		$bump_total = 0;
		foreach ( $order->get_items() as $item ) {
			if ( $item->get_meta( '_slcf_bump' ) ) {
				$bump_total += (float) $item->get_total();
			}
		}
		$src = self::attribution();
		foreach ( array( 'source', 'medium', 'campaign', 'device', 'referrer' ) as $k ) {
			if ( '' !== $src[ $k ] ) {
				$order->update_meta_data( '_slcf_' . $k, $src[ $k ] );
			}
		}
		$order->save_meta_data();
		self::log( $step, 'conversion', (float) $order->get_total(), $order_id );
		if ( $bump_total > 0 ) {
			self::log( $step, 'bump', $bump_total, $order_id );
		}
	}

	/**
	 * Date range from request (defaults to last 30 days), UTC strings.
	 *
	 * @return array [from, to, from_label, to_label]
	 */
	public static function request_range() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$from = gmdate( 'Y-m-d', strtotime( '-29 days', current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			$to = gmdate( 'Y-m-d', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		}
		return array(
			get_gmt_from_date( $from . ' 00:00:00' ),
			get_gmt_from_date( $to . ' 23:59:59' ),
			$from,
			$to,
		);
	}

	/**
	 * Totals per funnel.
	 *
	 * @param string $from UTC from.
	 * @param string $to   UTC to.
	 * @param int    $funnel_id Optional funnel filter.
	 * @return array funnel_id => stats
	 */
	public static function funnel_stats( $from, $to, $funnel_id = 0 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'slcf_events';
		$where = $funnel_id ? $wpdb->prepare( ' AND funnel_id = %d', $funnel_id ) : '';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT funnel_id,
					SUM(event='view') AS visits,
					COUNT(DISTINCT CASE WHEN event='view' THEN visitor END) AS uniques,
					SUM(event IN ('conversion','optin')) AS conversions,
					SUM(CASE WHEN event='conversion' THEN revenue ELSE 0 END) AS revenue,
					SUM(CASE WHEN event='offer_accept' THEN revenue ELSE 0 END) AS offer_revenue,
					SUM(CASE WHEN event='bump' THEN revenue ELSE 0 END) AS bump_revenue,
					SUM(event='offer_accept') AS offers_accepted
				FROM {$table} WHERE created_at BETWEEN %s AND %s {$where} GROUP BY funnel_id",
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['funnel_id'] ] = $r;
		}
		return $out;
	}

	/**
	 * Per-step stats.
	 *
	 * @param int    $funnel_id Funnel.
	 * @param string $from From.
	 * @param string $to   To.
	 * @return array step_id => stats
	 */
	public static function step_stats( $funnel_id, $from, $to ) {
		global $wpdb;
		$table = $wpdb->prefix . 'slcf_events';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT step_id,
					SUM(event='view') AS visits,
					COUNT(DISTINCT CASE WHEN event='view' THEN visitor END) AS uniques,
					SUM(event IN ('conversion','optin','offer_accept')) AS conversions,
					SUM(event='offer_reject') AS rejections,
					SUM(CASE WHEN event IN ('conversion','offer_accept') THEN revenue ELSE 0 END) AS revenue
				FROM {$table} WHERE funnel_id = %d AND created_at BETWEEN %s AND %s GROUP BY step_id",
				$funnel_id,
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['step_id'] ] = $r;
		}
		return $out;
	}

	/**
	 * Daily revenue series.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @param int    $funnel_id Funnel or 0.
	 * @return array date => revenue
	 */
	public static function daily_revenue( $from, $to, $funnel_id = 0 ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'slcf_events';
		$where  = $funnel_id ? $wpdb->prepare( ' AND funnel_id = %d', $funnel_id ) : '';
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, SUM(revenue) AS r
				FROM {$table} WHERE event IN ('conversion','offer_accept') AND created_at BETWEEN %s AND %s {$where}
				GROUP BY d ORDER BY d ASC",
				$offset,
				$from,
				$to
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['d'] ] = (float) $r['r'];
		}
		return $out;
	}

	/**
	 * Daily values for every report series (for the interactive chart).
	 *
	 * @param string $from      UTC from.
	 * @param string $to        UTC to.
	 * @param int    $funnel_id Funnel or 0 for all.
	 * @return array key => array( 'label', 'type' (count|money), 'data' => date => value )
	 */
	public static function daily_series( $from, $to, $funnel_id = 0 ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'slcf_events';
		$where  = $funnel_id ? $wpdb->prepare( ' AND funnel_id = %d', $funnel_id ) : '';
		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$series = array(
			'visits'       => array( 'label' => __( 'Visits', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'uniques'      => array( 'label' => __( 'Unique visitors', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'orders'       => array( 'label' => __( 'Orders', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'leads'        => array( 'label' => __( 'Leads', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'revenue'      => array( 'label' => __( 'Revenue', 'sl-cart-funnel' ), 'type' => 'money', 'data' => array() ),
			'offer_yes'    => array( 'label' => __( 'Upsells accepted', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'offer_no'     => array( 'label' => __( 'Upsells declined', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'abandoned'    => array( 'label' => __( 'Abandoned carts', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
			'recovered'    => array( 'label' => __( 'Recovered carts', 'sl-cart-funnel' ), 'type' => 'count', 'data' => array() ),
		);
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, event AS e, COUNT(*) AS c, COUNT(DISTINCT visitor) AS u, SUM(revenue) AS r
				FROM {$table} WHERE created_at BETWEEN %s AND %s {$where}
				GROUP BY d, e",
				$offset,
				$from,
				$to
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $r ) {
			$d = $r['d'];
			switch ( $r['e'] ) {
				case 'view':
					$series['visits']['data'][ $d ]  = (int) $r['c'];
					$series['uniques']['data'][ $d ] = (int) $r['u'];
					break;
				case 'conversion':
					$series['orders']['data'][ $d ]  = (int) $r['c'];
					$series['revenue']['data'][ $d ] = ( isset( $series['revenue']['data'][ $d ] ) ? $series['revenue']['data'][ $d ] : 0 ) + (float) $r['r'];
					break;
				case 'offer_accept':
					$series['offer_yes']['data'][ $d ] = (int) $r['c'];
					$series['revenue']['data'][ $d ]   = ( isset( $series['revenue']['data'][ $d ] ) ? $series['revenue']['data'][ $d ] : 0 ) + (float) $r['r'];
					break;
				case 'offer_reject':
					$series['offer_no']['data'][ $d ] = (int) $r['c'];
					break;
				case 'optin':
					$series['leads']['data'][ $d ] = (int) $r['c'];
					break;
			}
		}
		if ( ! $funnel_id ) {
			$carts = $wpdb->prefix . 'slcf_carts';
			foreach ( array( 'abandoned' => "abandoned_at IS NOT NULL AND abandoned_at BETWEEN %s AND %s", 'recovered' => "status = 'recovered' AND updated_at BETWEEN %s AND %s" ) as $key => $cond ) {
				$col  = 'abandoned' === $key ? 'abandoned_at' : 'updated_at';
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD({$col}, INTERVAL %d SECOND)) AS d, COUNT(*) AS c FROM {$carts} WHERE {$cond} GROUP BY d", $offset, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $cond holds the two %s placeholders.
				foreach ( (array) $rows as $r ) {
					$series[ $key ]['data'][ $r['d'] ] = (int) $r['c'];
				}
			}
		} else {
			unset( $series['abandoned'], $series['recovered'] );
		}
		// phpcs:enable
		return apply_filters( 'slcf_daily_series', $series, $from, $to, $funnel_id );
	}

	/**
	 * Delete analytics of a funnel.
	 *
	 * @param int $funnel_id Funnel.
	 */
	public static function reset_funnel( $funnel_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'slcf_events', array( 'funnel_id' => absint( $funnel_id ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Where an order came from, for any order (funnel or normal store).
	 * Uses our own attribution first, then WooCommerce order attribution.
	 *
	 * @param WC_Order $o Order.
	 * @return string e.g. "google / cpc", "(direct)", "Unknown".
	 */
	public static function order_source( $o ) {
		$src = (string) $o->get_meta( '_slcf_source' );
		$med = (string) $o->get_meta( '_slcf_medium' );
		if ( '' === $src ) {
			$src = (string) $o->get_meta( '_wc_order_attribution_utm_source' );
			$med = (string) $o->get_meta( '_wc_order_attribution_utm_medium' );
		}
		if ( '' === $src ) {
			$type = (string) $o->get_meta( '_wc_order_attribution_source_type' );
			if ( 'typein' === $type ) {
				$src = '(direct)';
			} elseif ( 'admin' === $type ) {
				$src = __( 'Admin', 'sl-cart-funnel' );
			} elseif ( '' !== $type ) {
				$src = $type;
			}
		}
		if ( '' === $src ) {
			return __( 'Unknown', 'sl-cart-funnel' );
		}
		return $src . ( '' !== $med && '(none)' !== $med ? ' / ' . $med : '' );
	}

	/**
	 * Funnel of an order (upsell orders use their parent), or 0 for a normal store order.
	 *
	 * @param WC_Order $o Order.
	 * @return int
	 */
	public static function order_funnel( $o ) {
		$fid = absint( $o->get_meta( '_slcf_funnel_id' ) );
		if ( ! $fid && $o->get_meta( '_slcf_parent_order' ) ) {
			$p   = wc_get_order( absint( $o->get_meta( '_slcf_parent_order' ) ) );
			$fid = $p ? absint( $p->get_meta( '_slcf_funnel_id' ) ) : 0;
		}
		return $fid;
	}

	/**
	 * Sales summary from WooCommerce orders (all orders, like a store report).
	 * Cancelled, failed, refunded, pending and draft orders are left out of sales.
	 *
	 * @param string $from   UTC from (Y-m-d H:i:s).
	 * @param string $to     UTC to.
	 * @param string $scope  all|funnel|store.
	 * @param int    $funnel Optional funnel id.
	 * @return array
	 */
	public static function store_summary( $from, $to, $scope = 'all', $funnel = 0 ) {
		$skip = array( 'cancelled', 'failed', 'refunded', 'pending', 'checkout-draft', 'trash' );
		$stat = array_diff( array_map( function ( $s ) { return 'wc-' === substr( $s, 0, 3 ) ? substr( $s, 3 ) : $s; }, array_keys( wc_get_order_statuses() ) ), $skip );
		$ids  = wc_get_orders(
			array(
				'limit'        => 3000,
				'type'         => 'shop_order',
				'status'       => array_values( $stat ),
				'return'       => 'ids',
				'date_created' => strtotime( $from . ' UTC' ) . '...' . strtotime( $to . ' UTC' ),
			)
		);
		$out    = array(
			'orders'         => 0,
			'revenue'        => 0.0,
			'aov'            => 0.0,
			'funnel_orders'  => 0,
			'funnel_revenue' => 0.0,
			'store_orders'   => 0,
			'store_revenue'  => 0.0,
			'daily'          => array(),
			'sources'        => array(),
		);
		$refund = 0.0;
		foreach ( (array) $ids as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o || $o->get_meta( '_slcf_cod_advance_for' ) ) {
				continue; // Advance payments are part of their COD order, not separate sales.
			}
			$fid = self::order_funnel( $o );
			if ( ( 'funnel' === $scope && ! $fid ) || ( 'store' === $scope && $fid ) || ( $funnel && $fid !== (int) $funnel ) ) {
				continue;
			}
			$total = (float) $o->get_total() - (float) $o->get_total_refunded();
			$refund += (float) $o->get_total_refunded();
			++$out['orders'];
			$out['revenue'] += $total;
			if ( $fid ) {
				++$out['funnel_orders'];
				$out['funnel_revenue'] += $total;
			} else {
				++$out['store_orders'];
				$out['store_revenue'] += $total;
			}
			$day = $o->get_date_created() ? $o->get_date_created()->date_i18n( 'Y-m-d' ) : '';
			if ( $day ) {
				$out['daily'][ $day ] = ( isset( $out['daily'][ $day ] ) ? $out['daily'][ $day ] : 0 ) + $total;
			}
			$src = self::order_source( $o );
			if ( ! isset( $out['sources'][ $src ] ) ) {
				$out['sources'][ $src ] = array(
					'orders'  => 0,
					'revenue' => 0.0,
				);
			}
			++$out['sources'][ $src ]['orders'];
			$out['sources'][ $src ]['revenue'] += $total;
		}
		$out['refunds'] = $refund;
		$out['aov']     = $out['orders'] ? $out['revenue'] / $out['orders'] : 0;
		uasort(
			$out['sources'],
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		return $out;
	}
}
