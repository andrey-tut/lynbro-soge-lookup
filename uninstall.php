<?php
/**
 * Fired when the plugin is uninstalled: remove all plugin data.
 *
 * @package SogeLookup
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lynbro_soge_settings' );
delete_option( 'lynbro_soge_stats' );
delete_option( 'lynbro_soge_log' );
delete_option( 'lynbro_soge_version' );
delete_option( 'lynbro_soge_activated_at' );

// Per-user "review notice dismissed" flag.
delete_metadata( 'user', 0, 'lynbro_soge_review_dismissed', '', true );

// Cached lookups + rate-limit counters (transients share the lynbro_soge_ prefix).
global $wpdb;
foreach ( array( '_transient_lynbro_soge_', '_transient_timeout_lynbro_soge_' ) as $soge_lookup_prefix ) {
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( $soge_lookup_prefix ) . '%'
		)
	);
}
