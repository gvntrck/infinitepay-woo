<?php
/**
 * Uninstall script — executado ao EXCLUIR o plugin.
 *
 * Preserva pedidos e order meta (histórico financeiro).
 * Remove apenas settings, cron e transients próprios.
 *
 * @package InfinitePay\Woo
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete gateway settings (Woo Settings API: woocommerce_{id}_settings).
delete_option( 'woocommerce_infinitepay_settings' );

// Clear scheduled reconciliation.
wp_clear_scheduled_hook( 'infinitepay_woo_reconcile_pending' );

// Delete transients.
delete_transient( 'infinitepay_woo_activated' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup, sem alternativa via API.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		'_transient_infinitepay_woo_%',
		'_transient_timeout_infinitepay_woo_%'
	)
);
