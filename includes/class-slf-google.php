<?php
/**
 * Google data in the funnel report: Search Console impressions / clicks and
 * GA4 page views of funnel pages. Uses the Google sign-in of Site Kit by Google
 * (or SL SEO Pro when it is installed). Nothing to set up when Site Kit is connected.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Google bridge.
 */
class SLCF_Google {

	/**
	 * Init.
	 */
	public static function init() {
		add_filter( 'slcf_daily_series', array( __CLASS__, 'series' ), 10, 4 );
	}

	/**
	 * Site Kit active?
	 *
	 * @return bool
	 */
	public static function sitekit_active() {
		return defined( 'GOOGLESITEKIT_PLUGIN_MAIN_FILE' ) && class_exists( '\Google\Site_Kit\Context' ) && class_exists( '\Google\Site_Kit\Core\Authentication\Clients\OAuth_Client' ) && class_exists( '\Google\Site_Kit\Core\Storage\User_Options' );
	}

	/**
	 * Site Kit module settings.
	 *
	 * @param string $module Module.
	 * @return array
	 */
	private static function sk( $module ) {
		$s = get_option( 'googlesitekit_' . $module . '_settings' );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Search Console property.
	 *
	 * @return string
	 */
	public static function gsc_site() {
		if ( class_exists( 'SLSEO_Options' ) && SLSEO_Options::get( 'gsc_site' ) ) {
			return (string) SLSEO_Options::get( 'gsc_site' );
		}
		$s = self::sk( 'search-console' );
		return ! empty( $s['propertyID'] ) ? (string) $s['propertyID'] : '';
	}

	/**
	 * GA4 property id.
	 *
	 * @return string
	 */
	public static function ga4_property() {
		if ( class_exists( 'SLSEO_Options' ) && SLSEO_Options::get( 'ga4_property' ) ) {
			return preg_replace( '/\D/', '', (string) SLSEO_Options::get( 'ga4_property' ) );
		}
		$s = self::sk( 'analytics-4' );
		return ! empty( $s['propertyID'] ) ? preg_replace( '/\D/', '', (string) $s['propertyID'] ) : '';
	}

	/**
	 * Access token from Site Kit.
	 *
	 * @return string|WP_Error
	 */
	private static function token() {
		$cached = get_transient( 'slcf_google_access' );
		if ( $cached ) {
			return $cached;
		}
		if ( ! self::sitekit_active() ) {
			return new WP_Error( 'slcf_google', 'Site Kit is not active.' );
		}
		$users = array();
		foreach ( array( 'search-console', 'analytics-4' ) as $m ) {
			$s = self::sk( $m );
			if ( ! empty( $s['ownerID'] ) ) {
				$users[] = (int) $s['ownerID'];
			}
		}
		$users = array_merge(
			$users,
			array_map(
				'intval',
				get_users(
					array(
						'role'     => 'administrator',
						'meta_key' => $GLOBALS['wpdb']->get_blog_prefix() . 'googlesitekit_access_token', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'fields'   => 'ID',
						'number'   => 10,
					)
				)
			)
		);
		foreach ( array_unique( array_filter( $users ) ) as $uid ) {
			try {
				$context = new \Google\Site_Kit\Context( GOOGLESITEKIT_PLUGIN_MAIN_FILE );
				$client  = new \Google\Site_Kit\Core\Authentication\Clients\OAuth_Client( $context, null, new \Google\Site_Kit\Core\Storage\User_Options( $context, $uid ) );
				$t       = $client->get_token();
				if ( ! is_array( $t ) || ( empty( $t['refresh_token'] ) && empty( $t['access_token'] ) ) ) {
					continue;
				}
				$created = isset( $t['created'] ) ? (int) $t['created'] : 0;
				$expires = isset( $t['expires_in'] ) ? (int) $t['expires_in'] : 0;
				if ( empty( $t['access_token'] ) || ( $created + $expires - 120 ) < time() ) {
					$client->refresh_token();
					$t = $client->get_token();
				}
				if ( ! empty( $t['access_token'] ) ) {
					$left = ( isset( $t['created'] ) ? (int) $t['created'] : time() ) + ( isset( $t['expires_in'] ) ? (int) $t['expires_in'] : 3600 ) - time() - 120;
					set_transient( 'slcf_google_access', $t['access_token'], max( 60, min( 3300, $left ) ) );
					return $t['access_token'];
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return new WP_Error( 'slcf_google', 'No Google sign-in found in Site Kit.' );
	}

	/**
	 * Is Google data available?
	 *
	 * @return bool
	 */
	public static function available() {
		if ( class_exists( 'SLSEO_Google' ) && method_exists( 'SLSEO_Google', 'api' ) && ( self::gsc_site() || self::ga4_property() ) ) {
			return true;
		}
		return self::sitekit_active() && ( self::gsc_site() || self::ga4_property() );
	}

	/**
	 * Google API call.
	 *
	 * @param string $url  URL.
	 * @param array  $body Body.
	 * @return array|WP_Error
	 */
	private static function post( $url, $body ) {
		if ( class_exists( 'SLSEO_Google' ) && method_exists( 'SLSEO_Google', 'api' ) ) {
			$r = SLSEO_Google::api( 'POST', $url, $body );
			if ( ! is_wp_error( $r ) ) {
				return $r;
			}
		}
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 25,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'slcf_google_' . $code, isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Funnel page paths (all funnels or one).
	 *
	 * @param int $funnel_id Funnel.
	 * @return string[]
	 */
	private static function paths( $funnel_id ) {
		$ids = array();
		if ( $funnel_id ) {
			$ids = SLCF_Helper::funnel_steps( $funnel_id );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
		}
		return array_filter( $out );
	}

	/**
	 * Add Google series to the report.
	 *
	 * @param array  $series    Series.
	 * @param string $from      UTC from.
	 * @param string $to        UTC to.
	 * @param int    $funnel_id Funnel.
	 * @return array
	 */
	public static function series( $series, $from, $to, $funnel_id ) {
		if ( ! self::available() ) {
			return $series;
		}
		$f   = get_date_from_gmt( $from, 'Y-m-d' );
		$t   = get_date_from_gmt( $to, 'Y-m-d' );
		$key = 'slcf_g_' . md5( $f . $t . $funnel_id . self::gsc_site() . self::ga4_property() );
		$add = get_transient( $key );
		if ( false === $add ) {
			$add   = array();
			$paths = self::paths( $funnel_id );
			$site  = self::gsc_site();
			if ( $site ) {
				$body = array(
					'startDate'  => $f,
					'endDate'    => $t,
					'dimensions' => array( 'date' ),
					'rowLimit'   => 500,
				);
				if ( $paths ) {
					$body['dimensionFilterGroups'] = array(
						array(
							'groupType' => 'or',
							'filters'   => array_map(
								function ( $p ) {
									return array( 'dimension' => 'page', 'operator' => 'contains', 'expression' => $p );
								},
								$paths
							),
						),
					);
				}
				$r = self::post( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query', $body );
				if ( ! is_wp_error( $r ) ) {
					$imp = array();
					$clk = array();
					foreach ( isset( $r['rows'] ) ? $r['rows'] : array() as $row ) {
						$imp[ $row['keys'][0] ] = (int) $row['impressions'];
						$clk[ $row['keys'][0] ] = (int) $row['clicks'];
					}
					$scope                  = $paths ? __( 'funnel pages', 'sl-cart-funnel' ) : __( 'whole site', 'sl-cart-funnel' );
					$add['gsc_impressions'] = array( 'label' => sprintf( /* translators: %s: scope */ __( 'Google impressions (%s)', 'sl-cart-funnel' ), $scope ), 'type' => 'count', 'data' => $imp );
					$add['gsc_clicks']      = array( 'label' => sprintf( /* translators: %s: scope */ __( 'Google clicks (%s)', 'sl-cart-funnel' ), $scope ), 'type' => 'count', 'data' => $clk );
				}
			}
			$prop = self::ga4_property();
			if ( $prop ) {
				$filter = array(
					'filter' => array(
						'fieldName'    => 'pagePath',
						'stringFilter' => array( 'matchType' => 'BEGINS_WITH', 'value' => '/' . trim( (string) SLCF_Helper::setting( 'step_slug', 'funnel' ), '/' ) . '/' ),
					),
				);
				if ( $paths ) {
					$filter = array(
						'orGroup' => array(
							'expressions' => array_map(
								function ( $p ) {
									return array( 'filter' => array( 'fieldName' => 'pagePath', 'stringFilter' => array( 'matchType' => 'BEGINS_WITH', 'value' => $p ) ) );
								},
								$paths
							),
						),
					);
				}
				$r = self::post(
					'https://analyticsdata.googleapis.com/v1beta/properties/' . $prop . ':runReport',
					array(
						'dateRanges'      => array( array( 'startDate' => $f, 'endDate' => $t ) ),
						'dimensions'      => array( array( 'name' => 'date' ) ),
						'metrics'         => array( array( 'name' => 'screenPageViews' ), array( 'name' => 'activeUsers' ) ),
						'dimensionFilter' => $filter,
						'limit'           => 500,
					)
				);
				if ( ! is_wp_error( $r ) ) {
					$pv = array();
					$us = array();
					foreach ( isset( $r['rows'] ) ? $r['rows'] : array() as $row ) {
						$d        = $row['dimensionValues'][0]['value'];
						$d        = substr( $d, 0, 4 ) . '-' . substr( $d, 4, 2 ) . '-' . substr( $d, 6, 2 );
						$pv[ $d ] = (int) $row['metricValues'][0]['value'];
						$us[ $d ] = (int) $row['metricValues'][1]['value'];
					}
					$add['ga4_views'] = array( 'label' => __( 'GA4 page views (funnel pages)', 'sl-cart-funnel' ), 'type' => 'count', 'data' => $pv );
					$add['ga4_users'] = array( 'label' => __( 'GA4 users (funnel pages)', 'sl-cart-funnel' ), 'type' => 'count', 'data' => $us );
				}
			}
			set_transient( $key, $add, $add ? 3 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
		}
		return array_merge( $series, (array) $add );
	}
}
