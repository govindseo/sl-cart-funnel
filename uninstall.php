<?php
/**
 * Uninstall: remove data only when the user asked for it in Settings.
 *
 * @package SLCartFunnel
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$slcf_settings = get_option( 'slcf_settings', array() );
foreach ( array( 'slcf_cart_cron', 'slcf_cod_reconcile', 'slcf_ship_poll', 'slcf_docs_cleanup' ) as $slcf_hook ) {
	wp_clear_scheduled_hook( $slcf_hook );
}

if ( empty( $slcf_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$slcf_posts = get_posts(
	array(
		'post_type'      => array( 'slcf_funnel', 'slcf_step', 'slcf_template', 'slcf_campaign' ),
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $slcf_posts as $slcf_id ) {
	wp_delete_post( $slcf_id, true );
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
foreach ( array( 'slcf_events', 'slcf_carts', 'slcf_leads', 'slcf_mail_log', 'slcf_unsubs' ) as $slcf_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$slcf_table}" );
}

// Every option and transient the plugin created starts with "slcf_".
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'slcf_' ) . '%', $wpdb->esc_like( '_transient_slcf_' ) . '%', $wpdb->esc_like( '_transient_timeout_slcf_' ) . '%', $wpdb->esc_like( 'woocommerce_slcf_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'slcf_' ) . '%' ) );
// phpcs:enable
wp_cache_flush();
