<?php
/**
 * Withdrawal from the customer's own account pages.
 *
 * Deliberately not a My Account tab. A tab means a rewrite endpoint, which
 * means flushing rewrite rules at activation, which means a 404 on every shop
 * where that flush did not take - and the way to notice is a customer failing
 * to withdraw. Neither competitor ships a working tab either: Vendidero adds a
 * link to the order actions and nothing else, and WebToffee wrote a tab whose
 * endpoint is never registered, so it has never appeared for anyone.
 *
 * What a customer actually needs is the link where they are already looking, on
 * the order they want to withdraw from. That is an ordinary filter, no rewrite
 * rules, and it reuses the signed-in path the form handler already has, with
 * its ownership check.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the withdrawal action and status to the account order screens.
 */
class FDWB_My_Account {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'add_order_action' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'show_status' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 20 );
	}

	/**
	 * Loads the stylesheet on the one page that needs it.
	 *
	 * Enqueued here rather than where the markup is printed, because
	 * `woocommerce_order_details_after_order_table` fires long after `wp_head`
	 * and a stylesheet enqueued that late lands in the footer, after the
	 * browser has already painted the table unstyled.
	 *
	 * Priority 20 so `FDWB_Shortcodes::register_assets()` has registered the
	 * handle first.
	 *
	 * @return void
	 */
	public static function maybe_enqueue() {
		if ( ! self::is_enabled() || ! function_exists( 'is_wc_endpoint_url' ) ) {
			return;
		}

		if ( is_wc_endpoint_url( 'view-order' ) ) {
			wp_enqueue_style( 'fdwb-frontend' );
		}
	}

	/**
	 * Whether the shop wants the account integration.
	 *
	 * @return bool
	 */
	private static function is_enabled() {
		return 'yes' === get_option( 'fdwb_my_account_link', 'yes' );
	}

	/**
	 * Adds a withdrawal action to a row in Orders.
	 *
	 * @param array    $actions Existing actions.
	 * @param WC_Order $order   The order the row describes.
	 * @return array
	 */
	public static function add_order_action( $actions, $order ) {
		if ( ! self::is_enabled() || ! $order instanceof WC_Order ) {
			return $actions;
		}

		$page_id = FDWB_Install::get_page_id();

		if ( ! $page_id ) {
			return $actions;
		}

		// No link on an order that cannot be withdrawn from: outside the
		// window, everything withdrawn or refunded already, nothing eligible
		// in it. A link that leads to a refusal is worse than no link.
		if ( ! FDWB_Eligibility::is_order_withdrawable( $order ) ) {
			return $actions;
		}

		// Opening this link issues a session token, so it carries a nonce bound
		// to the order, verified in FDWB_Form_Handler::handle(). Built with
		// add_query_arg() rather than wp_nonce_url(): the latter returns an
		// HTML-escaped URL, and WooCommerce escapes the action URL again.
		$actions['fdwb_withdraw'] = array(
			'url'  => add_query_arg(
				array(
					'fdwb_order'                   => $order->get_id(),
					FDWB_Form_Handler::NONCE_FIELD => wp_create_nonce( 'fdwb_order_' . $order->get_id() ),
				),
				get_permalink( $page_id )
			),
			'name' => FDWB_Shortcodes::get_label(),
		);

		return $actions;
	}

	/**
	 * Shows any withdrawal requests under the order details table.
	 *
	 * Restricted to the signed-in owner. This hook also fires on the
	 * order-received page, which a guest can reach with an order key, and the
	 * plugin's rule everywhere else is that order data is shown only to someone
	 * whose identity has been established. A guest who withdrew has the
	 * acknowledgement in their inbox, which is the durable record anyway.
	 *
	 * @param WC_Order $order Order being displayed.
	 * @return void
	 */
	public static function show_status( $order ) {
		if ( ! self::is_enabled() || ! $order instanceof WC_Order ) {
			return;
		}

		if ( ! is_user_logged_in() || (int) $order->get_customer_id() !== get_current_user_id() ) {
			return;
		}

		$requests = FDWB_Repository::get_for_order( $order->get_id() );

		if ( ! $requests ) {
			return;
		}

		// Normally already enqueued by maybe_enqueue(); harmless if a theme
		// renders order details somewhere that check does not cover.
		wp_enqueue_style( 'fdwb-frontend' );

		echo '<section class="fdwb-account-requests">';
		echo '<h2>' . esc_html__( 'Withdrawal requests', 'fdesign-withdrawal-button' ) . '</h2>';
		echo '<table class="woocommerce-table shop_table fdwb-account-table">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Reference', 'fdesign-withdrawal-button' ) . '</th>';
		echo '<th>' . esc_html__( 'Declared', 'fdesign-withdrawal-button' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'fdesign-withdrawal-button' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $requests as $request ) {
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td><span class="fdwb-status fdwb-status--%3$s">%4$s</span></td></tr>',
				esc_html( $request->reference ),
				esc_html( self::local_date( $request->received_at ) ),
				esc_attr( $request->status ),
				esc_html( FDWB_Request::get_status_label( $request->status ) )
			);
		}

		echo '</tbody></table>';

		// Says received, not accepted. Whether the shop accepts is a separate
		// question from whether the declaration was made in time, and the
		// customer's right does not depend on the shop agreeing.
		echo '<p class="fdwb-account-note">' . esc_html__( 'A withdrawal is effective from the moment you declare it. The status above is how far the shop has got with handling it.', 'fdesign-withdrawal-button' ) . '</p>';
		echo '</section>';
	}

	/**
	 * Formats a stored UTC timestamp in the site's timezone.
	 *
	 * `wp_date()`, not `get_date_from_gmt()`: the latter shifts the timezone but
	 * formats through `date()`, so month names come out in English on an
	 * otherwise Greek page. `FDWB_Request` says as much in its own docblock.
	 *
	 * @param string $utc Stored timestamp.
	 * @return string
	 */
	private static function local_date( $utc ) {
		if ( '' === (string) $utc ) {
			return '';
		}

		return (string) wp_date( (string) get_option( 'date_format' ), strtotime( $utc . ' UTC' ) );
	}
}
