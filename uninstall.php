<?php
/**
 * Uninstall routine.
 *
 * Data is kept unless the shop explicitly asked for it to go. Withdrawal
 * records are evidence that the shop met a legal obligation, and a plugin that
 * discards them on removal could take that evidence with it.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'fdwb_delete_on_uninstall', 'no' ) ) {
	return;
}

global $wpdb;

$fdwb_tables = array(
	$wpdb->prefix . 'fdwb_requests',
	$wpdb->prefix . 'fdwb_logs',
	$wpdb->prefix . 'fdwb_tokens',
	$wpdb->prefix . 'fdwb_rate_limits',
);

foreach ( $fdwb_tables as $fdwb_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables at the shop's request.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $fdwb_table ) );
}

$fdwb_options = array(
	'fdwb_db_version',
	'fdwb_window_days',
	'fdwb_window_statuses',
	'fdwb_form_page_id',
	'fdwb_footer_link',
	'fdwb_my_account_link',
	'fdwb_button_label',
	'fdwb_admin_recipients',
	'fdwb_change_order_status',
	'fdwb_allow_partial',
	'fdwb_exclude_virtual',
	'fdwb_exclude_downloadable',
	'fdwb_excluded_products',
	'fdwb_excluded_categories',
	'fdwb_trust_proxy',
	'fdwb_delete_on_uninstall',
	'fdwb_erasure_removes_data',
);

foreach ( $fdwb_options as $fdwb_option ) {
	delete_option( $fdwb_option );
}

wp_clear_scheduled_hook( 'fdwb_daily_maintenance' );
