<?php
/**
 * Email registration and order synchronisation.
 *
 * The acknowledgement of receipt is the one part of the withdrawal flow with no
 * acceptable failure mode. Article 11a requires confirmation on a durable
 * medium without undue delay, and a shop that cannot show it sent one has, in
 * effect, no compliant withdrawal function at all.
 *
 * The three emails extend WC_Email so they appear under WooCommerce, Settings,
 * Emails, inherit the shop's header and footer, and can be overridden from a
 * theme like any other WooCommerce email.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's mail and order notes into WooCommerce.
 */
class FDWB_Emails {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_emails' ) );

		// The order note is written before the mail goes out: if the mail
		// server is down, the shop must still have the request on the order.
		add_action( 'fdwb_request_created', array( __CLASS__, 'add_order_note' ), 5, 2 );
		add_action( 'fdwb_request_created', array( __CLASS__, 'send_request_emails' ), 10, 2 );
		add_action( 'fdwb_send_access_link', array( __CLASS__, 'send_access_link' ), 10, 3 );
		add_action( 'fdwb_request_decided', array( __CLASS__, 'send_decision_email' ), 10, 3 );
	}

	/**
	 * Adds the plugin's classes to WooCommerce's mailer.
	 *
	 * @param array $emails Registered email classes.
	 * @return array
	 */
	public static function register_emails( $emails ) {
		require_once FDWB_PATH . 'includes/emails/class-fdwb-email-receipt.php';
		require_once FDWB_PATH . 'includes/emails/class-fdwb-email-admin.php';
		require_once FDWB_PATH . 'includes/emails/class-fdwb-email-access-link.php';
		require_once FDWB_PATH . 'includes/emails/class-fdwb-email-accepted.php';
		require_once FDWB_PATH . 'includes/emails/class-fdwb-email-rejected.php';

		$emails['FDWB_Email_Receipt']     = new FDWB_Email_Receipt();
		$emails['FDWB_Email_Admin']       = new FDWB_Email_Admin();
		$emails['FDWB_Email_Access_Link'] = new FDWB_Email_Access_Link();
		$emails['FDWB_Email_Accepted']    = new FDWB_Email_Accepted();
		$emails['FDWB_Email_Rejected']    = new FDWB_Email_Rejected();

		return $emails;
	}

	/**
	 * Tells the customer what the shop decided.
	 *
	 * The acknowledgement ends by promising the customer they will hear about
	 * the next steps. Nothing kept that promise: a declaration was filed, a
	 * receipt went out, and then silence, however the shop decided. Both
	 * competitors send these; we did not.
	 *
	 * Routed through the mailer rather than called directly, so the merchant's
	 * wording and the enable switch on each email are respected.
	 *
	 * @param FDWB_Request  $request  Decided request.
	 * @param string        $decision New status.
	 * @param WC_Order|null $order    Linked order, if any.
	 * @return void
	 */
	public static function send_decision_email( $request, $decision, $order = null ) {
		if ( ! $request instanceof FDWB_Request ) {
			return;
		}

		// Loading the mailer registers the classes, which is what puts their
		// trigger methods on the hooks fired below.
		WC()->mailer();

		if ( FDWB_Request::STATUS_ACCEPTED === $decision ) {
			do_action( 'fdwb_email_accepted', $request, $order );

			return;
		}

		if ( FDWB_Request::STATUS_REJECTED === $decision ) {
			do_action( 'fdwb_email_rejected', $request, $order );
		}
	}

	/**
	 * Records the declaration on the order itself.
	 *
	 * A merchant deciding a request needs to see it where the money is. The
	 * request table holds no amounts on purpose, so the order note carries the
	 * exact items and quantities declared and the order screen supplies the
	 * figures. Without this the merchant has to reconcile two screens by hand,
	 * which is the operational gap reviewers have singled out in plugins that
	 * only email the selection.
	 *
	 * @param FDWB_Request  $request Stored request.
	 * @param WC_Order|null $order   Linked order, if any.
	 * @return void
	 */
	public static function add_order_note( $request, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$lines = array();

		foreach ( $request->items as $item ) {
			$lines[] = sprintf(
				'%1$s × %2$d',
				isset( $item['name'] ) ? $item['name'] : '',
				isset( $item['qty'] ) ? (int) $item['qty'] : 0
			);
		}

		$note = sprintf(
			/* translators: 1: request reference, 2: received date and time */
			__( 'Withdrawal declared by the customer (%1$s), received %2$s.', 'fdesign-withdrawal-button' ),
			$request->reference,
			$request->get_received_local()
		);

		if ( $lines ) {
			$note .= "\n" . implode( "\n", $lines );
		}

		if ( ! $request->window_ok ) {
			$note .= "\n" . __( 'Note: received outside the withdrawal window.', 'fdesign-withdrawal-button' );
		}

		$order->add_order_note( $note );
	}

	/**
	 * Sends the acknowledgement and the merchant notification.
	 *
	 * @param FDWB_Request  $request Stored request.
	 * @param WC_Order|null $order   Linked order, if any.
	 * @return void
	 */
	public static function send_request_emails( $request, $order ) {
		$mailer = self::mailer();

		if ( ! $mailer ) {
			return;
		}

		$emails = $mailer->get_emails();

		if ( isset( $emails['FDWB_Email_Receipt'] ) && $emails['FDWB_Email_Receipt'] instanceof FDWB_Email_Receipt ) {
			$sent = $emails['FDWB_Email_Receipt']->trigger( $request, $order );

			// Recorded only when the mailer did not refuse it. Up to 1.0.1 this was
			// logged whatever wp_mail() answered, so the request screen said
			// "Acknowledgement sent" on a site whose mail was broken, the one case
			// the merchant most needs to know about. Only an explicit false counts
			// as a refusal: before 11.1, WooCommerce passed on whatever a
			// replacement mailer returned, and a mailer that answers nothing keeps
			// the entry it always had.
			if ( false !== $sent ) {
				FDWB_Log::add(
					$request->id,
					FDWB_Log::ACTION_RECEIPT_SENT,
					array( 'note' => $request->customer_email )
				);
			}
		}

		if ( isset( $emails['FDWB_Email_Admin'] ) && $emails['FDWB_Email_Admin'] instanceof FDWB_Email_Admin ) {
			$emails['FDWB_Email_Admin']->trigger( $request, $order );
		}
	}

	/**
	 * Sends the guest access link.
	 *
	 * @param WC_Order $order Order the link unlocks.
	 * @param string   $email Recipient address.
	 * @param string   $token Raw token.
	 * @return void
	 */
	public static function send_access_link( $order, $email, $token ) {
		$mailer = self::mailer();

		if ( ! $mailer ) {
			return;
		}

		$emails = $mailer->get_emails();

		if ( isset( $emails['FDWB_Email_Access_Link'] ) && $emails['FDWB_Email_Access_Link'] instanceof FDWB_Email_Access_Link ) {
			$emails['FDWB_Email_Access_Link']->trigger( $order, $email, $token );
		}
	}

	/**
	 * Returns WooCommerce's mailer, loading it if needed.
	 *
	 * @return WC_Emails|null
	 */
	private static function mailer() {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		WC()->mailer();

		return WC()->mailer();
	}

	/**
	 * Recipients for the merchant notification.
	 *
	 * @return string
	 */
	public static function get_admin_recipients() {
		$configured = trim( (string) get_option( 'fdwb_admin_recipients', '' ) );

		if ( '' === $configured ) {
			$configured = get_option( 'admin_email' );
		}

		return (string) apply_filters( 'fdwb_admin_recipients', $configured );
	}
}
