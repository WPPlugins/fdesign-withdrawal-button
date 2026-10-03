<?php
/**
 * Installation, database schema and upgrade routines.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and maintains the plugin's database table and default options.
 */
class FDWB_Install {

	/**
	 * Schema version. Bump this whenever the table definition changes.
	 */
	const DB_VERSION = '4';

	/**
	 * Option name holding the installed schema version.
	 */
	const DB_VERSION_OPTION = 'fdwb_db_version';

	/**
	 * Returns the fully prefixed name of the requests table.
	 *
	 * @return string
	 */
	const TITLE_SYNC_OPTION = 'fdwb_page_title_synced';

	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'fdwb_requests';
	}

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		self::seed_options();
		self::maybe_create_page();

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Creates the withdrawal page if the shop has not got one.
	 *
	 * The link has to be reachable from every page, so the page it points at
	 * cannot be something the merchant is expected to remember to build. Uses
	 * WooCommerce's own helper, which handles slug collisions and restores a
	 * trashed page rather than creating a duplicate.
	 *
	 * @return void
	 */
	private static function maybe_create_page() {
		if ( ! self::load_page_helper() ) {
			return;
		}

		$existing = (int) get_option( 'fdwb_form_page_id' );

		if ( $existing && 'publish' === get_post_status( $existing ) ) {
			return;
		}

		$page_id = wc_create_page(
			'withdraw-from-contract',
			'fdwb_form_page_id',
			__( 'Withdraw from contract', 'fdesign-withdrawal-button' ),
			'<!-- wp:shortcode -->[fdwb_form]<!-- /wp:shortcode -->'
		);

		if ( $page_id ) {
			update_option( 'fdwb_form_page_id', (int) $page_id );
			update_option( self::TITLE_SYNC_OPTION, 1 );
		}
	}

	/**
	 * The withdrawal page as the visitor should see it.
	 *
	 * On a multilingual shop the stored id points at one language's page. A
	 * German visitor sent to the Greek copy is being asked to exercise a legal
	 * right in a language they may not read, so the id goes through the
	 * translation filter first.
	 *
	 * `wpml_object_id` is WPML's, and Polylang implements the same filter in
	 * its compatibility layer - checked in Polylang 3.8.7,
	 * src/modules/wpml/wpml-api.php. Neither plugin present means no filter is
	 * registered and the id comes back untouched, which is the right answer for
	 * a single-language shop.
	 *
	 * @return int Page id in the current language, or 0 if there is no page.
	 */
	public static function get_page_id() {
		$page_id = (int) get_option( 'fdwb_form_page_id' );

		if ( ! $page_id ) {
			return 0;
		}

		/** This filter is documented by WPML and implemented by Polylang. */
		$translated = apply_filters( 'wpml_object_id', $page_id, 'page', true );

		return $translated ? (int) $translated : $page_id;
	}
	/**
	 * Puts the page title into the shop's language, once.
	 *
	 * The page is created on activation and never looked at again, so a site
	 * that installed an early build - or activated before its translations
	 * were in place - keeps an English title forever, on a page whose whole
	 * job is to be recognised by a consumer exercising a legal right. This
	 * corrects that, and only that.
	 *
	 * It runs once, and only when the stored title is still the untouched
	 * English default. A shop that has renamed the page, in any language,
	 * including back to English afterwards, is left alone.
	 *
	 * @return void
	 */
	public static function maybe_translate_page_title() {
		if ( get_option( self::TITLE_SYNC_OPTION ) ) {
			return;
		}

		update_option( self::TITLE_SYNC_OPTION, 1 );

		$page_id = (int) get_option( 'fdwb_form_page_id' );

		if ( ! $page_id ) {
			return;
		}

		$page = get_post( $page_id );

		if ( ! $page instanceof WP_Post ) {
			return;
		}

		$source     = 'Withdraw from contract';
		$translated = __( 'Withdraw from contract', 'fdesign-withdrawal-button' );

		if ( $translated === $source || $page->post_title !== $source ) {
			return;
		}

		wp_update_post(
			array(
				'ID'         => $page_id,
				'post_title' => $translated,
			)
		);
	}
	/**
	 * Makes sure `wc_create_page()` is actually callable.
	 *
	 * It lives in `includes/admin/wc-admin-functions.php`, which WooCommerce
	 * pulls in only from inside its own installer. It is therefore missing at
	 * `plugins_loaded`, missing at `init`, and missing even when `is_admin()`
	 * is true - confirmed by probing all three on a live install. Guarding on
	 * `function_exists()` alone meant the withdrawal page was never created,
	 * in any context, and the shop was left without the one page the whole
	 * plugin exists to serve.
	 *
	 * WC_Install loads the same file the same way, so this is the supported
	 * route rather than a trick.
	 *
	 * @return bool Whether the function can now be called.
	 */
	private static function load_page_helper() {
		if ( function_exists( 'wc_create_page' ) ) {
			return true;
		}

		if ( ! defined( 'WC_ABSPATH' ) ) {
			return false;
		}

		$file = WC_ABSPATH . 'includes/admin/wc-admin-functions.php';

		if ( is_readable( $file ) ) {
			include_once $file;
		}

		return function_exists( 'wc_create_page' );
	}

	/**
	 * Runs the schema upgrade when the stored version is behind.
	 *
	 * Activation hooks do not fire when a plugin is updated in place, so this
	 * runs on every load and exits immediately in the common case.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
			self::seed_options();

			update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
		}
	}

	/**
	 * Retries page creation on an admin request.
	 *
	 * Activation records the schema version whether or not the page was
	 * created, so without a retry a single failure would leave the shop
	 * permanently without a withdrawal form and no clue why.
	 *
	 * Hooked to `admin_init`, not to the bootstrap. `wc_create_page()` calls
	 * `get_permalink()`, which dereferences `$wp_rewrite` - and that global
	 * does not exist yet at `plugins_loaded`. Calling it there does not fail
	 * quietly; it takes the whole admin down with "Call to a member function
	 * get_page_permastruct() on null".
	 *
	 * @return void
	 */
	public static function maybe_create_page_late() {
		self::maybe_create_page();
	}

	/**
	 * Creates or updates the requests table.
	 *
	 * dbDelta is intentionally fussy about formatting: two spaces after PRIMARY
	 * KEY, one space between the field name and its type, and lowercase types.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$requests = self::table_name();
		$logs     = FDWB_Log::table_name();
		$tokens   = FDWB_Verification::table_name();
		$rate     = FDWB_Rate_Limit::table_name();

		$sql = "CREATE TABLE {$requests} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reference varchar(32) NOT NULL,
			receipt_hash char(64) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned DEFAULT NULL,
			customer_name varchar(200) NOT NULL,
			customer_email varchar(200) NOT NULL,
			email_hash char(64) NOT NULL,
			is_verified tinyint(1) NOT NULL DEFAULT 0,
			request_type varchar(20) NOT NULL DEFAULT 'full',
			items longtext DEFAULT NULL,
			declaration longtext DEFAULT NULL,
			reason text DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			window_ok tinyint(1) NOT NULL DEFAULT 0,
			received_at datetime NOT NULL,
			decided_at datetime DEFAULT NULL,
			decided_by bigint(20) unsigned DEFAULT NULL,
			decision_note text DEFAULT NULL,
			created_via varchar(20) NOT NULL DEFAULT 'form',
			PRIMARY KEY  (id),
			UNIQUE KEY reference (reference),
			KEY order_id (order_id),
			KEY email_hash (email_hash),
			KEY status (status),
			KEY received_at (received_at)
		) {$charset_collate};

		CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_id bigint(20) unsigned NOT NULL,
			actor_type varchar(20) NOT NULL DEFAULT '',
			actor_id bigint(20) unsigned DEFAULT NULL,
			action varchar(64) NOT NULL DEFAULT '',
			from_status varchar(20) DEFAULT NULL,
			to_status varchar(20) DEFAULT NULL,
			note text DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY request_id (request_id),
			KEY created_at (created_at)
		) {$charset_collate};

		CREATE TABLE {$tokens} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL,
			purpose varchar(20) NOT NULL DEFAULT 'link',
			order_id bigint(20) unsigned NOT NULL,
			customer_email varchar(200) NOT NULL,
			email_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			consumed_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY order_id (order_id),
			KEY expires_at (expires_at)
		) {$charset_collate};

		CREATE TABLE {$rate} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			bucket char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY bucket_time (bucket,created_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Writes default option values without overwriting existing choices.
	 *
	 * @return void
	 */
	private static function seed_options() {
		$defaults = self::default_options();

		foreach ( $defaults as $option => $value ) {
			add_option( $option, $value );
		}
	}

	/**
	 * The plugin's default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_options() {
		return array(
			// Length of the withdrawal window, in calendar days.
			'fdwb_window_days'          => 14,
			// Order statuses that start the countdown, without the wc- prefix.
			'fdwb_window_statuses'      => array( 'completed' ),
			// Page holding the withdrawal form shortcode.
			'fdwb_form_page_id'         => 0,
			// Whether to inject the discreet withdrawal link into the footer.
			'fdwb_footer_link'          => 'yes',
			// Label for the footer link and the shortcode button.
			'fdwb_button_label'         => '',
			// Additional admin notification recipients, comma separated.
			'fdwb_admin_recipients'     => '',
			// Whether to move the order into the withdrawal statuses. Off by
			// default: see FDWB_Order_Status for why.
			'fdwb_change_order_status'  => 'no',
			// Whether customers may withdraw individual items.
			'fdwb_allow_partial'        => 'yes',
			// Product exclusions. See FDWB_Exclusions for the legal caveat on
			// sealed goods - do not configure those here.
			'fdwb_exclude_virtual'      => 'no',
			'fdwb_exclude_downloadable' => 'no',
			'fdwb_excluded_products'    => array(),
			'fdwb_excluded_categories'  => array(),
			// Whether to drop all plugin data when the plugin is uninstalled.
			'fdwb_trust_proxy'          => 'no',
			'fdwb_delete_on_uninstall'  => 'no',
		);
	}
}
