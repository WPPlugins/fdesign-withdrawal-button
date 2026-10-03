<?php
/**
 * Front-end request handling for the withdrawal form.
 *
 * Everything a visitor can submit arrives here. Three rules hold throughout:
 *
 *   1. The order id is never taken from the browser. It comes from a token the
 *      plugin issued, so a visitor cannot substitute somebody else's order by
 *      editing a hidden field.
 *   2. Every quantity is re-checked against the order at the moment of
 *      submission. What step one displayed is a suggestion; what step two
 *      stores is what the order can actually support.
 *   3. A failed lookup always produces the same message. Telling a caller
 *      whether an order exists, or whether an address belongs to it, is how
 *      customer lists get enumerated.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes and validates front-end submissions.
 */
class FDWB_Form_Handler {

	const ACTION_FIELD  = 'fdwb_action';
	const NONCE_FIELD   = 'fdwb_nonce';
	const SESSION_FIELD = 'fdwb_session';

	/**
	 * Cookie carrying the form session across the redirect that removes the
	 * access token from the address bar.
	 */
	const SESSION_COOKIE = 'fdwb_session';

	const VIEW_LOOKUP  = 'lookup';
	const VIEW_FORM    = 'form';
	const VIEW_CONFIRM = 'confirm';
	const VIEW_DECLARE = 'declare';
	const VIEW_DONE    = 'done';

	/**
	 * What the shortcode should render this request.
	 *
	 * @var array<string, mixed>
	 */
	private static $state = array();

	/**
	 * Registers the handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Dispatches the current request.
	 *
	 * @return void
	 */
	public static function handle() {
		self::$state = array(
			'view'      => self::VIEW_LOOKUP,
			'error'     => null,
			'notice'    => '',
			'order'     => null,
			'session'   => '',
			'selection' => array(),
		);

		// A visitor arriving from an emailed access link.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public entry point; the token is the credential.
		if ( isset( $_GET[ FDWB_Verification::QUERY_ARG ] ) ) {
			self::handle_access_key();

			return;
		}

		// The confirmation page shown after a successful submission.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation only; carries no data.
		if ( isset( $_GET['fdwb_done'] ) ) {
			self::$state['view'] = self::VIEW_DONE;

			return;
		}

		// A signed-in customer opening one of their own orders from My Account.
		// Opening the form issues a session token, so this GET changes state and
		// carries a nonce bound to the order; ownership is checked as well, in
		// handle_own_order(). The link is built in FDWB_My_Account.
		if ( isset( $_GET['fdwb_order'] ) && is_user_logged_in() ) {
			$order_id = absint( wp_unslash( $_GET['fdwb_order'] ) );
			$nonce    = isset( $_GET[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::NONCE_FIELD ] ) ) : '';

			if ( ! $order_id || ! wp_verify_nonce( $nonce, 'fdwb_order_' . $order_id ) ) {
				self::$state['error'] = new WP_Error(
					'fdwb_bad_nonce',
					__( 'This link has expired. Please open the order from your account again.', 'fdesign-withdrawal-button' )
				);

				return;
			}

			self::handle_own_order( $order_id );

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Presence check only; the nonce is verified below, before any branch runs.
		if ( empty( $_POST[ self::ACTION_FIELD ] ) ) {
			// Arriving on the clean URL after the redirect above.
			self::resume_from_cookie();

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read to choose the nonce action; verified on the next statement.
		$action = sanitize_key( wp_unslash( $_POST[ self::ACTION_FIELD ] ) );

		// Every public form posts here, and every one of them changes something:
		// request_link issues a token and sends an email, prepare and confirm
		// work on a session, declare writes a record and sends two emails. So
		// the nonce is checked once, here, before dispatch, rather than in each
		// branch where one could be forgotten. An action this list does not know
		// is ignored outright.
		//
		// The nonce is not the only control. The signed minimum-fill stamp and
		// the honeypot still catch bots, the rate limiter still caps attempts,
		// and the session token still decides which order a request may touch.
		// The nonce adds the one thing those do not: proof the post came from a
		// form this site rendered.
		if ( ! in_array( $action, array( 'request_link', 'prepare', 'confirm', 'declare' ), true ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'fdwb_' . $action ) ) {
			self::$state['error'] = new WP_Error(
				'fdwb_bad_nonce',
				__( 'This form was open too long. Please send it again.', 'fdesign-withdrawal-button' )
			);

			return;
		}

		// Nonce verified above. Values are sanitised individually at point of use.
		$posted = wp_unslash( $_POST );

		$bot_check = FDWB_Rate_Limit::check_bot_signals( $posted );
		if ( is_wp_error( $bot_check ) ) {
			self::$state['error'] = $bot_check;

			return;
		}

		switch ( $action ) {
			case 'request_link':
				self::handle_request_link( $posted );
				break;

			case 'prepare':
				self::handle_prepare( $posted );
				break;

			case 'confirm':
				self::handle_confirm( $posted );
				break;

			case 'declare':
				self::handle_declare( $posted );
				break;
		}
	}

	/**
	 * Exchanges an emailed access link for a form session.
	 *
	 * @return void
	 */
	private static function handle_access_key() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential.
		$key = sanitize_text_field( wp_unslash( $_GET[ FDWB_Verification::QUERY_ARG ] ) );

		$resolved = FDWB_Verification::resolve( $key, FDWB_Verification::PURPOSE_LINK );

		if ( is_wp_error( $resolved ) ) {
			self::$state['error'] = $resolved;

			return;
		}

		$order = wc_get_order( $resolved['order_id'] );

		if ( ! $order instanceof WC_Order || ! FDWB_Eligibility::is_order_withdrawable( $order ) ) {
			self::$state['error'] = new WP_Error(
				'fdwb_not_withdrawable',
				__( 'This order is no longer eligible for withdrawal.', 'fdesign-withdrawal-button' )
			);

			return;
		}

		self::open_form( $order, $resolved['email'] );

		// The token arrived in the query string, which means it is now in the
		// address bar, the browser history, the server log, and - but for the
		// referrer policy - in the Referer header of every asset this page
		// loads. Hand the session to a cookie and bounce to the clean URL so
		// that none of those keep a working credential.
		//
		// The emailed link is not consumed by being opened, so a browser that
		// refuses the cookie loses nothing: going back to the email and
		// clicking again still works for the rest of the half hour.
		self::remember_session( self::$state['session'] );

		wp_safe_redirect( self::clean_url() );
		exit;
	}

	/**
	 * Stores the form session in a cookie.
	 *
	 * @param string $session Session token.
	 * @return void
	 */
	private static function remember_session( $session ) {
		$file = '';
		$line = 0;

		if ( headers_sent( $file, $line ) ) {
			// No cookie, and the redirect that follows this call will fail too,
			// so the customer gets a blank page and finds the start form when
			// they come back - reading "your session has expired" for a session
			// that was never handed to them. The emailed link still works, which
			// is why this is worth recovering from rather than fatal, but it has
			// to be visible: on its own it looks like the plugin losing sessions
			// at random.
			self::log_headers_sent( $file, $line );

			return;
		}

		setcookie(
			self::SESSION_COOKIE,
			$session,
			array(
				'expires'  => 0,
				// Scoped to the withdrawal page, not the whole site. A cookie
				// on every request is a cookie every caching layer has to
				// decide about, and the one thing this plugin must not do is
				// make a shop's cache behave differently everywhere else.
				'path'     => self::cookie_path(),
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Path the session cookie is limited to.
	 *
	 * @return string
	 */
	private static function cookie_path() {
		$path = (string) wp_parse_url( self::clean_url(), PHP_URL_PATH );

		return '' === $path ? '/' : trailingslashit( $path );
	}

	/**
	 * The withdrawal page without any query string.
	 *
	 * @return string
	 */
	private static function clean_url() {
		$page_id = FDWB_Install::get_page_id();

		return $page_id ? (string) get_permalink( $page_id ) : home_url( '/' );
	}

	/**
	 * Reopens the form from the session cookie left by the redirect.
	 *
	 * @return bool Whether a form was opened.
	 */
	private static function resume_from_cookie() {
		if ( empty( $_COOKIE[ self::SESSION_COOKIE ] ) ) {
			return false;
		}

		$session  = sanitize_text_field( wp_unslash( $_COOKIE[ self::SESSION_COOKIE ] ) );
		$resolved = FDWB_Verification::resolve( $session, FDWB_Verification::PURPOSE_SESSION );

		if ( is_wp_error( $resolved ) ) {
			return false;
		}

		$order = wc_get_order( $resolved['order_id'] );

		if ( ! $order instanceof WC_Order || ! FDWB_Eligibility::is_order_withdrawable( $order ) ) {
			return false;
		}

		// Reuse the session already issued rather than minting another, so a
		// reload does not leave a trail of unspent tokens.
		self::$state['view']    = self::VIEW_FORM;
		self::$state['order']   = $order;
		self::$state['session'] = $session;

		return true;
	}

	/**
	 * Opens the form for a signed-in customer's own order.
	 *
	 * @param int $order_id Order id from the query string.
	 * @return void
	 */
	private static function handle_own_order( $order_id ) {
		$order = wc_get_order( $order_id );

		// Ownership, not merely being logged in.
		if ( ! $order instanceof WC_Order || (int) $order->get_customer_id() !== get_current_user_id() ) {
			self::$state['error'] = new WP_Error(
				'fdwb_not_found',
				__( 'That order could not be found.', 'fdesign-withdrawal-button' )
			);

			return;
		}

		if ( ! FDWB_Eligibility::is_order_withdrawable( $order ) ) {
			self::$state['error'] = new WP_Error(
				'fdwb_not_withdrawable',
				__( 'This order is no longer eligible for withdrawal.', 'fdesign-withdrawal-button' )
			);

			return;
		}

		self::open_form( $order, $order->get_billing_email() );
	}

	/**
	 * Issues a session and moves to step one.
	 *
	 * @param WC_Order $order Verified order.
	 * @param string   $email Verified address.
	 * @return void
	 */
	private static function open_form( WC_Order $order, $email ) {
		self::$state['view']    = self::VIEW_FORM;
		self::$state['order']   = $order;
		self::$state['session'] = FDWB_Verification::issue( $order->get_id(), $email, FDWB_Verification::PURPOSE_SESSION );
	}

	/**
	 * Handles a guest asking for an access link.
	 *
	 * Whatever happens internally, the visitor sees one message. That is the
	 * point: a different response for "no such order" would turn this form into
	 * a lookup service for other people's purchases.
	 *
	 * @param array $posted Unslashed POST data.
	 * @return void
	 */
	private static function handle_request_link( array $posted ) {
		$email  = isset( $posted['fdwb_email'] ) ? sanitize_email( $posted['fdwb_email'] ) : '';
		$number = isset( $posted['fdwb_order_number'] ) ? sanitize_text_field( $posted['fdwb_order_number'] ) : '';

		$limited = FDWB_Rate_Limit::check( 'lookup' );
		if ( is_wp_error( $limited ) ) {
			self::$state['error'] = $limited;

			return;
		}

		if ( ! is_email( $email ) || '' === $number ) {
			self::$state['error'] = new WP_Error(
				'fdwb_incomplete',
				__( 'Please enter both your order number and the email address used for the order.', 'fdesign-withdrawal-button' )
			);

			return;
		}

		// Second bucket, scoped to the address, so one visitor cannot spend
		// another visitor's allowance by guessing at their email.
		$limited = FDWB_Rate_Limit::check( 'magic_link', FDWB_Request::hash_email( $email ) );
		if ( is_wp_error( $limited ) ) {
			self::$state['error'] = $limited;

			return;
		}

		$order = FDWB_Order_Lookup::find_for_customer( $number, $email );

		// The customer is told the same thing whichever way this goes, so that
		// the form cannot be used to find out whether an order exists. The shop
		// is a different audience: a merchant asked why no link arrived has no
		// way to answer it, so the reason goes to the WooCommerce log, under
		// Status, Logs, source fdesign-withdrawal-button. Only the typed order
		// number is recorded - never the address.
		if ( ! $order instanceof WC_Order ) {
			self::log_no_link( $number, 'no order matched that number and address' );
		} elseif ( ! FDWB_Eligibility::is_within_window( $order ) ) {
			self::log_no_link( $number, 'the withdrawal window has closed' );
		} elseif ( ! FDWB_Eligibility::has_withdrawable_items( $order ) ) {
			self::log_no_link( $number, 'nothing is left on the order to withdraw' );
		}

		if ( $order instanceof WC_Order && FDWB_Eligibility::is_order_withdrawable( $order ) ) {
			// Rate limiting is flood control, not a duplicate guard: magic_link
			// allows five an hour, so two submissions a second apart both pass
			// it and the customer gets two emails carrying two different live
			// tokens. Seen on staging, 3 September 2026, one second apart.
			//
			// handle_declare() has guarded its duplicate since it was written
			// and handle_confirm() gained one on 31 August. This is the third
			// path and the last one without it.
			//
			// Deliberately short. A customer whose email genuinely did not
			// arrive should be able to ask again without waiting, and the hourly
			// limit is what stops that becoming a flood. A minute only catches
			// the double click.
			$guard  = 'fdwb_link_' . hash( 'sha256', $order->get_id() . '|' . strtolower( $email ) );
			$window = (int) apply_filters( 'fdwb_link_duplicate_seconds', MINUTE_IN_SECONDS );

			if ( get_transient( $guard ) ) {
				// Fall through to the same notice below. Saying "we already
				// sent one" would confirm the address matched an order, which
				// is the one thing this form must never reveal.
				self::log_no_link( $number, 'a link for this order and address was sent moments ago' );

				self::$state['notice'] = self::link_notice();

				return;
			}

			set_transient( $guard, 1, $window );

			$token = FDWB_Verification::issue( $order->get_id(), $email, FDWB_Verification::PURPOSE_LINK );

			/**
			 * Fires when an access link should be emailed.
			 *
			 * @param WC_Order $order Order the link unlocks.
			 * @param string   $email Recipient address.
			 * @param string   $token Raw token for the URL.
			 */
			do_action( 'fdwb_send_access_link', $order, $email, $token );
		}

		self::$state['notice'] = self::link_notice();
	}

	/**
	 * The one answer the lookup form gives, whatever happened behind it.
	 *
	 * Held in a method so the duplicate branch cannot drift from the ordinary
	 * one. Two wordings that differ by a comma are two wordings a determined
	 * caller can tell apart, and the whole point of this string is that a
	 * matched order and an unmatched one are indistinguishable.
	 *
	 * @return string
	 */
	private static function link_notice() {
		return __( 'If those details match an order that can still be withdrawn, we have emailed a link to that address. The link is valid for a limited time.', 'fdesign-withdrawal-button' );
	}

	/**
	 * Records why an access link was not sent, for the shop only.
	 *
	 * @param string $number Order number as the visitor typed it.
	 * @param string $reason Short, non-translated reason - this is a log line.
	 * @return void
	 */
	/**
	 * Records that the session cookie could not be set, and who got there first.
	 *
	 * @param string $file File that began the output.
	 * @param int    $line Line within it.
	 * @return void
	 */
	private static function log_headers_sent( $file, $line ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		wc_get_logger()->warning(
			sprintf(
				'Withdrawal session cookie could not be set: output already started at %s:%d. '
					. 'Customers opening an access link will see a blank page and then be told '
					. 'their session has expired.',
				$file ? $file : 'an unknown location',
				(int) $line
			),
			array( 'source' => 'fdesign-withdrawal-button' )
		);
	}

	private static function log_no_link( $number, $reason ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		wc_get_logger()->info(
			sprintf( 'Access link not sent for order number "%s": %s.', $number, $reason ),
			array( 'source' => 'fdesign-withdrawal-button' )
		);
	}

	/**
	 * Validates step one and moves to the confirmation step.
	 *
	 * @param array $posted Unslashed POST data.
	 * @return void
	 */
	private static function handle_prepare( array $posted ) {
		$context = self::require_session( $posted );

		if ( is_wp_error( $context ) ) {
			self::$state['error'] = $context;

			return;
		}

		$selection = self::build_selection( $context['order'], $posted );

		if ( is_wp_error( $selection ) ) {
			self::$state['error']   = $selection;
			self::$state['view']    = self::VIEW_FORM;
			self::$state['order']   = $context['order'];
			self::$state['session'] = $context['session'];

			return;
		}

		self::$state['view']      = self::VIEW_CONFIRM;
		self::$state['order']     = $context['order'];
		self::$state['session']   = $context['session'];
		self::$state['selection'] = $selection;
	}

	/**
	 * Stores the request after the customer confirms it.
	 *
	 * @param array $posted Unslashed POST data.
	 * @return void
	 */
	private static function handle_confirm( array $posted ) {
		$context = self::require_session( $posted );

		if ( is_wp_error( $context ) ) {
			// A spent session is not a failure. It is what the second
			// submission of a successful withdrawal looks like: the customer
			// double-clicked, reloaded the POST, or came back and sent it
			// again. The declaration is already on record and the emails have
			// already gone out, so "your session has expired, please start
			// again" tells them the opposite of what happened. handle_declare()
			// has treated a duplicate as done since it was written; this is the
			// same rule applied on the path that was missing it.
			if ( self::already_recorded( $posted ) ) {
				self::$state['view'] = self::VIEW_DONE;

				return;
			}

			self::$state['error'] = $context;

			return;
		}

		// The nonce for this form was verified in handle(), with every other one.

		$limited = FDWB_Rate_Limit::check( 'submit' );
		if ( is_wp_error( $limited ) ) {
			self::$state['error'] = $limited;

			return;
		}

		$order = $context['order'];

		// Re-validated against the live order, not against what step two showed.
		$selection = self::build_selection( $order, $posted );

		if ( is_wp_error( $selection ) ) {
			self::$state['error'] = $selection;

			return;
		}

		$request                 = new FDWB_Request();
		$request->order_id       = $order->get_id();
		$request->customer_name  = isset( $posted['fdwb_name'] ) ? sanitize_text_field( $posted['fdwb_name'] ) : '';
		$request->customer_email = $context['email'];
		$request->is_verified    = true;
		$request->items          = $selection;
		$request->reason         = isset( $posted['fdwb_reason'] ) ? sanitize_textarea_field( $posted['fdwb_reason'] ) : '';
		$request->window_ok      = FDWB_Eligibility::is_within_window( $order );
		$request->request_type   = self::determine_type( $order, $selection );

		if ( '' === $request->customer_name ) {
			$request->customer_name = trim( $order->get_formatted_billing_full_name() );
		}

		// Claim the session before writing, not after. Two submissions of the
		// same session - a double click, a browser retry, an impatient refresh
		// - used to both pass the check, both insert, and leave the shop with
		// two identical declarations for one order. The claim is atomic, so
		// exactly one of them gets here.
		if ( ! FDWB_Verification::consume( $context['session'], FDWB_Verification::PURPOSE_SESSION ) ) {
			// The other submission filed it. Show the same confirmation the
			// winner sees rather than an error: from the customer's side the
			// declaration was made, and an error here would invite them to
			// make it again.
			self::redirect_to_done();
		}

		$stored = FDWB_Repository::insert( $request );

		if ( is_wp_error( $stored ) ) {
			// Nothing was filed, so give the session back instead of leaving
			// the customer locked out of the flow.
			FDWB_Verification::release( $context['session'], FDWB_Verification::PURPOSE_SESSION );

			self::$state['error'] = $stored;

			return;
		}

		FDWB_Log::add(
			$stored->id,
			FDWB_Log::ACTION_SUBMITTED,
			array(
				'actor_type' => FDWB_Log::ACTOR_CUSTOMER,
				'to_status'  => $stored->status,
			)
		);

		/**
		 * Fires once a withdrawal request has been stored.
		 *
		 * The acknowledgement of receipt and the merchant notification hang off
		 * this hook.
		 *
		 * @param FDWB_Request  $stored Stored request.
		 * @param WC_Order|null $order  Linked order, if any.
		 */
		do_action( 'fdwb_request_created', $stored, $order );

		self::redirect_to_done();
	}

	/**
	 * Stores a free-text declaration when no order could be opened.
	 *
	 * This path exists because the withdrawal function has to work. A customer
	 * whose access link expired, or who no longer has the address the order was
	 * placed under, still holds the right — so the declaration is recorded
	 * unverified and flagged for the shop to match by hand. Refusing it because
	 * the plumbing failed would turn a technical problem into a legal one.
	 *
	 * @param array $posted Unslashed POST data.
	 * @return void
	 */
	private static function handle_declare( array $posted ) {
		$name        = isset( $posted['fdwb_name'] ) ? sanitize_text_field( $posted['fdwb_name'] ) : '';
		$email       = isset( $posted['fdwb_email'] ) ? sanitize_email( $posted['fdwb_email'] ) : '';
		$declaration = isset( $posted['fdwb_declaration'] ) ? sanitize_textarea_field( $posted['fdwb_declaration'] ) : '';

		if ( '' === $name || ! is_email( $email ) || mb_strlen( $declaration ) < 20 ) {
			self::$state['view']  = self::VIEW_DECLARE;
			self::$state['error'] = new WP_Error(
				'fdwb_incomplete_declaration',
				__( 'Please give your name, a contact email address, and enough detail to identify your order.', 'fdesign-withdrawal-button' )
			);

			return;
		}

		// A double click files two declarations. The verified path is safe
		// because it claims its session before writing; this path has no
		// session to claim, so it guards on the content instead. Identical text
		// from the same address inside a few minutes is a second click, not a
		// second withdrawal, and the customer still lands on the same
		// confirmation - their first declaration is recorded either way.
		$guard = 'fdwb_dup_' . hash( 'sha256', strtolower( $email ) . '|' . $declaration );

		if ( get_transient( $guard ) ) {
			self::redirect_to_done();

			return;
		}

		// Only now, once we know this is not a repeat of something already
		// filed, does the attempt count against the limit.
		$limited = FDWB_Rate_Limit::check( 'unmatched' );
		if ( is_wp_error( $limited ) ) {
			self::$state['view']  = self::VIEW_DECLARE;
			self::$state['error'] = $limited;

			return;
		}

		set_transient( $guard, 1, 10 * MINUTE_IN_SECONDS );

		$request                 = new FDWB_Request();
		$request->customer_name  = $name;
		$request->customer_email = $email;
		$request->declaration    = $declaration;
		$request->is_verified    = false;
		$request->request_type   = FDWB_Request::TYPE_UNMATCHED;
		$request->window_ok      = false;

		$stored = FDWB_Repository::insert( $request );

		if ( is_wp_error( $stored ) ) {
			// Let a genuine retry through rather than swallowing the failure.
			delete_transient( $guard );
		}

		if ( is_wp_error( $stored ) ) {
			self::$state['error'] = $stored;

			return;
		}

		FDWB_Log::add(
			$stored->id,
			FDWB_Log::ACTION_SUBMITTED,
			array(
				'actor_type' => FDWB_Log::ACTOR_CUSTOMER,
				'note'       => __( 'Filed without a matched order; needs manual review.', 'fdesign-withdrawal-button' ),
				'to_status'  => $stored->status,
			)
		);

		do_action( 'fdwb_request_created', $stored, null );

		self::redirect_to_done();
	}

	/**
	 * Whether this posted session belongs to a withdrawal already on record.
	 *
	 * Asked only after the session failed to resolve, to tell a duplicate
	 * submission apart from a genuinely dead one.
	 *
	 * A spent token is not on its own proof that anything was stored: it is
	 * equally spent when the customer reached step three and closed the tab.
	 * So the token gets us the order, and the record has to be found before the
	 * customer is told their withdrawal went through. Saying "done" when
	 * nothing was written would be the same mistake in the other direction.
	 *
	 * @param array $posted Unslashed POST data.
	 * @return bool
	 */
	private static function already_recorded( array $posted ) {
		$session = isset( $posted[ self::SESSION_FIELD ] ) ? sanitize_text_field( $posted[ self::SESSION_FIELD ] ) : '';
		$spent   = FDWB_Verification::resolve_spent( $session, FDWB_Verification::PURPOSE_SESSION );

		if ( ! $spent ) {
			return false;
		}

		foreach ( FDWB_Repository::get_for_order( $spent['order_id'] ) as $request ) {
			if ( 0 === strcasecmp( (string) $request->customer_email, $spent['email'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolves the session token carried by a posted form.
	 *
	 * @param array $posted Unslashed POST data.
	 * @return array{order:WC_Order,email:string,session:string}|WP_Error
	 */
	private static function require_session( array $posted ) {
		$session = isset( $posted[ self::SESSION_FIELD ] ) ? sanitize_text_field( $posted[ self::SESSION_FIELD ] ) : '';

		$resolved = FDWB_Verification::resolve( $session, FDWB_Verification::PURPOSE_SESSION );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$order = wc_get_order( $resolved['order_id'] );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error(
				'fdwb_not_found',
				__( 'That order could not be found.', 'fdesign-withdrawal-button' )
			);
		}

		return array(
			'order'   => $order,
			'email'   => $resolved['email'],
			'session' => $session,
		);
	}

	/**
	 * Turns posted quantities into a validated snapshot.
	 *
	 * Deliberately stores no monetary amount. A withdrawal record documents
	 * what the customer declared and how many units it covers; what the shop
	 * owes is a separate question involving delivery costs, apportioned
	 * discounts and Article 13, and it is answered on WooCommerce's refund
	 * screen. A figure stored here would look authoritative and be wrong.
	 *
	 * An impossible quantity is refused rather than quietly reduced. A
	 * withdrawal is a declaration of intent: silently recording two units when
	 * the customer declared three would leave the shop's own record contradicting
	 * what the customer believes they sent.
	 *
	 * @param WC_Order $order  Order being withdrawn from.
	 * @param array    $posted Unslashed POST data.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function build_selection( WC_Order $order, array $posted ) {
		$remaining = FDWB_Eligibility::get_remaining_quantities( $order );
		$partial   = 'yes' === get_option( 'fdwb_allow_partial', 'yes' );

		if ( $partial && isset( $posted['fdwb_items'] ) && is_array( $posted['fdwb_items'] ) ) {
			$requested = $posted['fdwb_items'];
		} else {
			// Whole order: everything still withdrawable.
			$requested = $remaining;
		}

		$products  = isset( $posted['fdwb_products'] ) && is_array( $posted['fdwb_products'] ) ? $posted['fdwb_products'] : array();
		$selection = array();

		foreach ( $requested as $item_id => $qty ) {
			$item_id = absint( $item_id );
			$qty     = absint( $qty );

			if ( ! $item_id || ! $qty ) {
				continue;
			}

			$item = $order->get_item( $item_id );

			if ( ! $item instanceof WC_Order_Item_Product || ! isset( $remaining[ $item_id ] ) ) {
				return new WP_Error(
					'fdwb_invalid_item',
					__( 'One or more of the selected items is not part of this order.', 'fdesign-withdrawal-button' )
				);
			}

			// Cross-check: a tampered form may carry a valid line id with the
			// wrong product attached to it.
			if ( isset( $products[ $item_id ] ) && absint( $products[ $item_id ] ) !== (int) $item->get_product_id() ) {
				return new WP_Error(
					'fdwb_invalid_item',
					__( 'One or more of the selected items is not part of this order.', 'fdesign-withdrawal-button' )
				);
			}

			$available = (int) $remaining[ $item_id ];

			if ( $available < 1 ) {
				return new WP_Error(
					'fdwb_item_unavailable',
					sprintf(
						/* translators: %s: product name */
						__( '"%s" is no longer available for withdrawal on this order.', 'fdesign-withdrawal-button' ),
						$item->get_name()
					)
				);
			}

			if ( $qty > $available ) {
				return new WP_Error(
					'fdwb_quantity_too_high',
					sprintf(
						/* translators: 1: product name, 2: maximum quantity */
						__( 'You can withdraw at most %2$d of "%1$s".', 'fdesign-withdrawal-button' ),
						$item->get_name(),
						$available
					)
				);
			}

			$selection[] = array(
				'item_id'    => $item_id,
				'product_id' => (int) $item->get_product_id(),
				'name'       => $item->get_name(),
				'qty'        => $qty,
			);
		}

		if ( ! $selection ) {
			return new WP_Error(
				'fdwb_nothing_selected',
				__( 'Please choose at least one item to withdraw.', 'fdesign-withdrawal-button' )
			);
		}

		return $selection;
	}

	/**
	 * Whether the selection covers everything still withdrawable.
	 *
	 * @param WC_Order $order     Order object.
	 * @param array    $selection Validated selection.
	 * @return string
	 */
	private static function determine_type( WC_Order $order, array $selection ) {
		$remaining = array_sum( FDWB_Eligibility::get_remaining_quantities( $order ) );
		$chosen    = array_sum( wp_list_pluck( $selection, 'qty' ) );

		return $chosen >= $remaining ? FDWB_Request::TYPE_FULL : FDWB_Request::TYPE_PARTIAL;
	}

	/**
	 * Redirects to a plain confirmation page.
	 *
	 * Post-redirect-get, so refreshing the confirmation cannot resubmit. The
	 * page carries no reference or order data — the details go to the
	 * customer's inbox, where they are already authenticated.
	 *
	 * @return void
	 */
	private static function redirect_to_done() {
		$page_id = FDWB_Install::get_page_id();
		$base    = $page_id ? get_permalink( $page_id ) : home_url( '/' );

		wp_safe_redirect( add_query_arg( 'fdwb_done', '1', $base ) );
		exit;
	}

	/**
	 * What the shortcode should render.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_state() {
		if ( ! self::$state ) {
			self::$state = array(
				'view'      => self::VIEW_LOOKUP,
				'error'     => null,
				'notice'    => '',
				'order'     => null,
				'session'   => '',
				'selection' => array(),
			);
		}

		return self::$state;
	}
}
