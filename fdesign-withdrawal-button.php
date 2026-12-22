<?php
/**
 * Plugin Name:       FDesign Withdrawal Button for WooCommerce
 * Plugin URI:        https://fdesign.com.gr/fdesign-withdrawal-button-for-woocommerce/
 * Description:       Adds the electronic withdrawal function required by EU Directive 2023/2673 (Article 11a) to WooCommerce: a continuously available withdrawal form with two-step confirmation, an automatic acknowledgement of receipt on a durable medium, and an admin workflow for handling incoming requests.
 * Version:           1.0.3
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 * Author:            FDesign
 * Author URI:        https://fdesign.com.gr
 * Text Domain:       fdesign-withdrawal-button
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin version. Also used to trigger database upgrades.
 */
define( 'FDWB_VERSION', '1.0.3' );

/**
 * Absolute path to the plugin directory, with a trailing slash.
 */
define( 'FDWB_PATH', plugin_dir_path( __FILE__ ) );

/**
 * URL of the plugin directory, with a trailing slash.
 */
define( 'FDWB_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin file, for use with plugin_basename() and activation hooks.
 */
define( 'FDWB_FILE', __FILE__ );

require_once FDWB_PATH . 'includes/class-fdwb-install.php';
require_once FDWB_PATH . 'includes/class-fdwb-log.php';
require_once FDWB_PATH . 'includes/class-fdwb-exclusions.php';
require_once FDWB_PATH . 'includes/class-fdwb-request.php';
require_once FDWB_PATH . 'includes/class-fdwb-repository.php';
require_once FDWB_PATH . 'includes/class-fdwb-eligibility.php';
require_once FDWB_PATH . 'includes/class-fdwb-rate-limit.php';
require_once FDWB_PATH . 'includes/class-fdwb-verification.php';
require_once FDWB_PATH . 'includes/class-fdwb-order-lookup.php';
require_once FDWB_PATH . 'includes/class-fdwb-template.php';
require_once FDWB_PATH . 'includes/class-fdwb-emails.php';
require_once FDWB_PATH . 'includes/class-fdwb-cache.php';
require_once FDWB_PATH . 'includes/class-fdwb-privacy.php';
require_once FDWB_PATH . 'includes/admin/class-fdwb-order-status.php';
require_once FDWB_PATH . 'includes/frontend/class-fdwb-form-handler.php';
require_once FDWB_PATH . 'includes/frontend/class-fdwb-shortcodes.php';
require_once FDWB_PATH . 'includes/frontend/class-fdwb-my-account.php';

register_activation_hook( __FILE__, array( 'FDWB_Install', 'activate' ) );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 *
 * @return void
 */
function fdwb_declare_hpos_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FDWB_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'fdwb_declare_hpos_compatibility' );

/*
 * The text domain is not loaded here, deliberately. Translations arrive as
 * language packs from translate.wordpress.org, which WordPress loads just in
 * time from wp-content/languages/plugins the first time a string is asked
 * for. Nothing here translates before `init`, which WordPress 6.7 would flag.
 * The .po files live outside the plugin, in the repository's translations/
 * folder.
 */

/**
 * Boot the plugin once WooCommerce is known to be present.
 *
 * The `Requires Plugins` header keeps WordPress from activating this plugin
 * without WooCommerce, but a site can still end up here if WooCommerce is
 * deactivated by other means, so the class check stays.
 *
 * @return void
 */
function fdwb_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	FDWB_Install::maybe_upgrade();

	FDWB_Form_Handler::init();
	FDWB_Shortcodes::init();
	FDWB_My_Account::init();
	FDWB_Emails::init();
	FDWB_Order_Status::init();
	FDWB_Cache::init();
	FDWB_Privacy::init();

	if ( is_admin() ) {
		require_once FDWB_PATH . 'includes/admin/class-fdwb-admin.php';
		require_once FDWB_PATH . 'includes/admin/class-fdwb-order-metabox.php';

		FDWB_Admin::init();
		FDWB_Order_Metabox::init();

		// Late, because creating a page needs $wp_rewrite, which does not
		// exist until after plugins have loaded.
		add_action( 'admin_init', array( 'FDWB_Install', 'maybe_create_page_late' ) );
		add_action( 'admin_init', array( 'FDWB_Install', 'maybe_translate_page_title' ) );

		add_filter( 'woocommerce_get_settings_pages', 'fdwb_register_settings_page' );

		add_filter(
			'plugin_action_links_' . plugin_basename( FDWB_FILE ),
			'fdwb_plugin_action_links'
		);

		add_filter( 'plugin_row_meta', 'fdwb_plugin_row_meta', 10, 3 );
	}

	// Record the moment an order first reaches a status that starts the
	// withdrawal window. WooCommerce only stores a date for `completed`,
	// so any other configured status needs its own timestamp.
	add_action( 'woocommerce_order_status_changed', array( 'FDWB_Eligibility', 'record_window_start' ), 10, 4 );

	// Housekeeping: drop access tokens that expired more than a day ago.
	add_action( 'fdwb_daily_maintenance', array( 'FDWB_Verification', 'purge_expired' ) );
	add_action( 'fdwb_daily_maintenance', array( 'FDWB_Rate_Limit', 'purge_expired' ) );

	// When an order is deleted for good, the declarations that documented it
	// have nothing left to document, and would otherwise sit orphaned in
	// their own table forever. HPOS fires the first hook; a site still on
	// post storage fires the second.
	add_action( 'woocommerce_delete_order', 'fdwb_cleanup_deleted_order' );
	add_action( 'before_delete_post', 'fdwb_cleanup_deleted_order_post' );

	add_action( 'init', 'fdwb_schedule_maintenance' );
}

/**
 * Schedules the daily housekeeping, unless it already is.
 *
 * On `init` rather than in fdwb_bootstrap(), which runs on `plugins_loaded`:
 * wp_schedule_event() applies the `cron_schedules` filter, WooCommerce
 * translates its schedule names inside that filter, and WordPress 6.7 then
 * logs WooCommerce's translations as loaded too early. It happened once, on
 * the first request after activation - the one a reviewer is watching.
 *
 * @return void
 */
function fdwb_schedule_maintenance() {
	if ( ! wp_next_scheduled( 'fdwb_daily_maintenance' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'fdwb_daily_maintenance' );
	}
}

/**
 * Adds the plugin's settings tab to WooCommerce.
 *
 * @param array $pages Registered settings pages.
 * @return array
 */
function fdwb_register_settings_page( $pages ) {
	require_once FDWB_PATH . 'includes/admin/class-fdwb-settings.php';

	if ( class_exists( 'FDWB_Settings' ) ) {
		$pages[] = new FDWB_Settings();
	}

	return $pages;
}

/**
 * Clears the maintenance schedule when the plugin is deactivated.
 *
 * @return void
 */
function fdwb_deactivate() {
	$timestamp = wp_next_scheduled( 'fdwb_daily_maintenance' );

	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'fdwb_daily_maintenance' );
	}
}
register_deactivation_hook( __FILE__, 'fdwb_deactivate' );
/**
 * Removes withdrawal records for an order that has been deleted for good.
 *
 * @param int $order_id Order id.
 * @return void
 */
function fdwb_cleanup_deleted_order( $order_id ) {
	FDWB_Repository::delete_for_order( $order_id );
}

/**
 * The same, for a site still storing orders as posts.
 *
 * @param int $post_id Post id.
 * @return void
 */
function fdwb_cleanup_deleted_order_post( $post_id ) {
	if ( 'shop_order' !== get_post_type( $post_id ) ) {
		return;
	}

	FDWB_Repository::delete_for_order( $post_id );
}

/**
 * Puts the two screens a merchant actually opens on the plugins row.
 *
 * Both are behind the same capability the screens themselves check, so the
 * row never offers a link that answers with a permission error.
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function fdwb_plugin_action_links( $links ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return $links;
	}

	$mine = array(
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=fdwb' ) ),
			esc_html__( 'Settings', 'fdesign-withdrawal-button' )
		),
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=fdwb-requests' ) ),
			esc_html__( 'Withdrawals', 'fdesign-withdrawal-button' )
		),
	);

	return array_merge( $mine, $links );
}

/**
 * Adds a link to the plugin's own page on its row in the Plugins screen.
 *
 * WordPress shows "Visit plugin site", the Plugin URI, only while it does not
 * know the plugin comes from WordPress.org. Once the update check returns the
 * plugin, that link becomes "View details", so the Plugin URI no longer appears
 * anywhere in the dashboard. This puts it back as a link of its own, after the
 * author's, and only in that case: before it, WordPress already links the page,
 * and a second link to it would only repeat the first. The condition is the
 * one WordPress itself uses to choose between the two.
 *
 * @param string[] $links       Row meta links already built.
 * @param string   $file        Basename of the plugin whose row is being rendered.
 * @param array    $plugin_data Plugin header data, merged with update check data.
 * @return string[]
 */
function fdwb_plugin_row_meta( $links, $file, $plugin_data = array() ) {
	if ( plugin_basename( FDWB_FILE ) !== $file ) {
		return $links;
	}

	if ( empty( $plugin_data['slug'] ) || ! current_user_can( 'install_plugins' ) ) {
		return $links;
	}

	$links[] = sprintf(
		'<a href="%s">%s</a>',
		esc_url( 'https://fdesign.com.gr/fdesign-withdrawal-button-for-woocommerce/' ),
		esc_html__( 'Setup and support', 'fdesign-withdrawal-button' )
	);

	return $links;
}

add_action( 'plugins_loaded', 'fdwb_bootstrap' );
