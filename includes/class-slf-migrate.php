<?php
/**
 * One-time move from the old "slf_" names to "slcf_" (1.7.0).
 *
 * Renames tables, options, meta keys, post types, shortcodes in page content,
 * scheduled events and queued actions. Old links in emails that were already
 * sent keep working because request keys and cookies are mapped too.
 *
 * @package SLCartFunnel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prefix migration.
 */
class SLCF_Migrate {

	const OLD_PREFIX = 'slf_';
	const NEW_PREFIX = 'slcf_';

	/**
	 * Map old request keys and cookies (links in emails sent before 1.7.0, visitor cookies).
	 */
	public static function legacy_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- only copies keys, values are sanitised where they are read.
		foreach ( array( '_GET', '_REQUEST', '_COOKIE' ) as $g ) {
			if ( empty( $GLOBALS[ $g ] ) || ! is_array( $GLOBALS[ $g ] ) ) {
				continue;
			}
			foreach ( array_keys( $GLOBALS[ $g ] ) as $k ) {
				if ( is_string( $k ) && 0 === strpos( $k, self::OLD_PREFIX ) ) {
					$n = self::NEW_PREFIX . substr( $k, strlen( self::OLD_PREFIX ) );
					if ( ! isset( $GLOBALS[ $g ][ $n ] ) ) {
						$GLOBALS[ $g ][ $n ] = $GLOBALS[ $g ][ $k ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- maps legacy request keys.
					}
				}
			}
		}
		// phpcs:enable
	}

	/**
	 * Run once if data from an older version is found.
	 */
	public static function maybe_run() {
		if ( get_option( 'slcf_prefix_migrated' ) ) {
			return;
		}
		global $wpdb;
		$has_old = false !== get_option( self::OLD_PREFIX . 'db_version', false )
			|| self::table_exists( $wpdb->prefix . self::OLD_PREFIX . 'carts' );
		if ( $has_old ) {
			self::run();
		}
		update_option( 'slcf_prefix_migrated', time(), false );
	}

	/**
	 * Does a table exist.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Replace old shortcode and key names inside a value (arrays and objects too).
	 *
	 * @param mixed $v Value.
	 * @return mixed
	 */
	private static function swap( $v ) {
		if ( is_string( $v ) ) {
			return str_replace( array( '[' . self::OLD_PREFIX, '[/' . self::OLD_PREFIX, '?' . self::OLD_PREFIX, '&' . self::OLD_PREFIX ), array( '[' . self::NEW_PREFIX, '[/' . self::NEW_PREFIX, '?' . self::NEW_PREFIX, '&' . self::NEW_PREFIX ), $v );
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $x ) {
				$v[ $k ] = self::swap( $x );
			}
		}
		return $v;
	}

	/**
	 * Do the move.
	 */
	public static function run() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$old = self::OLD_PREFIX;
		$new = self::NEW_PREFIX;

		// 1. Tables.
		foreach ( array( 'carts', 'events', 'leads', 'mail_log', 'unsubs' ) as $t ) {
			$from = $wpdb->prefix . $old . $t;
			$to   = $wpdb->prefix . $new . $t;
			if ( ! self::table_exists( $from ) ) {
				continue;
			}
			if ( self::table_exists( $to ) ) {
				// Created empty by activation before this ran: replace it with the real data.
				if ( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$to}`" ) ) {
					$wpdb->query( "DROP TABLE `{$to}`" );
				} else {
					continue;
				}
			}
			$wpdb->query( "ALTER TABLE `{$from}` RENAME TO `{$to}`" );
			if ( self::table_exists( $from ) ) {
				// Some database layers cannot rename: create the new table and copy the rows instead.
				if ( ! self::table_exists( $to ) ) {
					SLCF_Install::create_tables();
				}
				$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$from}`" );
				$wpdb->query( "DELETE FROM `{$to}`" );
				$wpdb->query( "INSERT INTO `{$to}` SELECT * FROM `{$from}`" );
				if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$to}`" ) === $n ) {
					$wpdb->query( "DROP TABLE `{$from}`" );
				}
			}
		}

		// 2. Options (transients are only caches: drop them).
		$like = $wpdb->esc_like( $old ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . $old ) . '%', $wpdb->esc_like( '_transient_timeout_' . $old ) . '%' ) );
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $wpdb->esc_like( 'woocommerce_' . $old ) . '%' ) );
		foreach ( (array) $names as $name ) {
			$to = 0 === strpos( $name, 'woocommerce_' ) ? 'woocommerce_' . $new . substr( $name, strlen( 'woocommerce_' . $old ) ) : $new . substr( $name, strlen( $old ) );
			$wpdb->delete( $wpdb->options, array( 'option_name' => $to ) );
			$wpdb->update( $wpdb->options, array( 'option_name' => $to ), array( 'option_name' => $name ) );
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $to ) );
			if ( is_string( $raw ) && false !== strpos( $raw, $old ) ) {
				$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( self::swap( maybe_unserialize( $raw ) ) ) ), array( 'option_name' => $to ) );
			}
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		// 3. Meta keys.
		$meta = array( $wpdb->postmeta, $wpdb->usermeta, $wpdb->termmeta, $wpdb->prefix . 'woocommerce_order_itemmeta', $wpdb->prefix . 'wc_orders_meta' );
		foreach ( $meta as $mt ) {
			if ( ! self::table_exists( $mt ) ) {
				continue;
			}
			$wpdb->query( $wpdb->prepare( "UPDATE `{$mt}` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", '_' . $new, strlen( '_' . $old ) + 1, $wpdb->esc_like( '_' . $old ) . '%' ) );
			$wpdb->query( $wpdb->prepare( "UPDATE `{$mt}` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", $new, strlen( $old ) + 1, $like ) );
		}

		// 4. Post types.
		foreach ( array( 'funnel', 'template', 'step', 'campaign' ) as $pt ) {
			$wpdb->update( $wpdb->posts, array( 'post_type' => $new . $pt ), array( 'post_type' => $old . $pt ) );
		}

		// 5. Shortcodes in pages, and widget settings saved by Elementor.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(REPLACE(post_content, %s, %s), %s, %s) WHERE post_content LIKE %s", '[' . $old, '[' . $new, '[/' . $old, '[/' . $new, '%' . $wpdb->esc_like( $old ) . '%' ) );
		// Links such as ?slf_next=1 inside designed pages.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(REPLACE(post_content, %s, %s), %s, %s) WHERE post_content LIKE %s", '?' . $old, '?' . $new, '&amp;' . $old, '&amp;' . $new, '%' . $wpdb->esc_like( $old ) . '%' ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s", '&' . $old, '&' . $new, '%' . $wpdb->esc_like( $old ) . '%' ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(meta_value, %s, %s) WHERE meta_key = '_elementor_data' AND meta_value LIKE %s", $old, $new, '%' . $wpdb->esc_like( $old ) . '%' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key <> '_elementor_data' AND meta_value LIKE %s", '%' . $wpdb->esc_like( $old ) . '%' ) );
		foreach ( (array) $rows as $r ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_value' => maybe_serialize( self::swap( maybe_unserialize( $r->meta_value ) ) ) ), array( 'meta_id' => $r->meta_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		// 6. Scheduled events.
		$cron = _get_cron_array();
		if ( is_array( $cron ) ) {
			foreach ( $cron as $ts => $hooks ) {
				foreach ( (array) $hooks as $hook => $events ) {
					if ( 0 !== strpos( (string) $hook, $old ) ) {
						continue;
					}
					foreach ( (array) $events as $key => $ev ) {
						if ( isset( $ev['schedule'] ) && is_string( $ev['schedule'] ) && 0 === strpos( $ev['schedule'], $old ) ) {
							$events[ $key ]['schedule'] = $new . substr( $ev['schedule'], strlen( $old ) );
						}
					}
					$to = $new . substr( $hook, strlen( $old ) );
					$cron[ $ts ][ $to ] = isset( $cron[ $ts ][ $to ] ) ? array_merge( $cron[ $ts ][ $to ], $events ) : $events;
					unset( $cron[ $ts ][ $hook ] );
				}
			}
			_set_cron_array( $cron );
		}
		$as = $wpdb->prefix . 'actionscheduler_actions';
		if ( self::table_exists( $as ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE `{$as}` SET hook = CONCAT(%s, SUBSTRING(hook, %d)) WHERE hook LIKE %s", $new, strlen( $old ) + 1, $like ) );
		}
		// phpcs:enable

		update_option( 'slcf_flush_rewrite', 1 );
		wp_cache_flush();
	}
}
