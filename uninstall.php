<?php
/**
 * Remove all StackPulse data.
 *
 * @package StackPulse
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'stackpulse_settings' );
delete_option( 'stackpulse_results' );
delete_option( 'stackpulse_history' );
delete_option( 'stackpulse_snoozed' );
wp_clear_scheduled_hook( 'stackpulse_scan' );
wp_clear_scheduled_hook( 'stackpulse_weekly_digest' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of our cached API transients on uninstall.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_stackpulse\\_%' OR option_name LIKE '\\_transient\\_timeout\\_stackpulse\\_%'" );
