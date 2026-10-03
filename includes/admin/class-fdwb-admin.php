<?php
/**
 * The withdrawal admin screen.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu registration, screen rendering and decision handling.
 */
class FDWB_Admin {

	/**
	 * Menu slug.
	 */
	const PAGE = 'fdwb-requests';

	/**
	 * Capability required to see and act on requests.
	 */
	const CAP = 'manage_woocommerce';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_fdwb_decide', array( __CLASS__, 'handle_decision' ) );
		add_action( 'admin_post_fdwb_delete', array( __CLASS__, 'handle_delete' ) );
	}

	/**
	 * Adds the queue under WooCommerce.
	 *
	 * @return void
	 */
	public static function register_menu() {
		$pending = FDWB_Repository::count( FDWB_Request::STATUS_PENDING );

		$label = __( 'Withdrawals', 'fdesign-withdrawal-button' );

		if ( $pending > 0 ) {
			$label .= sprintf(
				' <span class="awaiting-mod"><span class="pending-count">%d</span></span>',
				(int) $pending
			);
		}

		add_submenu_page(
			'woocommerce',
			__( 'Withdrawal requests', 'fdesign-withdrawal-button' ),
			$label,
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Loads the admin stylesheet on this screen only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}

		wp_enqueue_style(
			'fdwb-admin',
			FDWB_URL . 'assets/css/fdwb-admin.css',
			array(),
			FDWB_VERSION
		);
	}

	/**
	 * Renders either the queue or a single request.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view withdrawal requests.', 'fdesign-withdrawal-button' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$request_id = isset( $_GET['request'] ) ? absint( wp_unslash( $_GET['request'] ) ) : 0;

		if ( $request_id ) {
			self::render_detail( $request_id );

			return;
		}

		self::render_list();
	}

	/**
	 * Renders the queue.
	 *
	 * @return void
	 */
	private static function render_list() {
		require_once FDWB_PATH . 'includes/admin/class-fdwb-list-table.php';

		$table = new FDWB_List_Table();
		$table->prepare_items();

		echo '<div class="wrap fdwb-admin">';
		echo '<h1>' . esc_html__( 'Withdrawal requests', 'fdesign-withdrawal-button' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation only.
		$note = isset( $_GET['fdwb_note'] ) ? sanitize_key( wp_unslash( $_GET['fdwb_note'] ) ) : '';

		if ( 'deleted' === $note ) {
			echo '<div class="notice notice-success is-dismissible"><p>'
				. esc_html__( 'The request was deleted. Its record is in the WooCommerce log, under Status, Logs, and the order carries a note.', 'fdesign-withdrawal-button' )
				. '</p></div>';
		} elseif ( 'gone' === $note ) {
			echo '<div class="notice notice-info is-dismissible"><p>'
				. esc_html__( 'That request no longer exists, so nothing was deleted.', 'fdesign-withdrawal-button' )
				. '</p></div>';
		}

		$table->views();

		echo '<form method="get">';
		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( self::PAGE ) );
		$table->search_box( __( 'Search', 'fdesign-withdrawal-button' ), 'fdwb-search' );
		$table->display();
		echo '</form>';

		echo '</div>';
	}

	/**
	 * Renders one request with its audit trail and actions.
	 *
	 * @param int $request_id Request id.
	 * @return void
	 */
	private static function render_detail( $request_id ) {
		$request = FDWB_Repository::get( $request_id );

		if ( ! $request ) {
			echo '<div class="wrap"><p>' . esc_html__( 'That request no longer exists.', 'fdesign-withdrawal-button' ) . '</p></div>';

			return;
		}

		$order = $request->order_id ? wc_get_order( $request->order_id ) : null;

		FDWB_Template::render(
			'admin/request-detail',
			array(
				'request' => $request,
				'order'   => $order,
				'entries' => FDWB_Log::get_for_request( $request->id ),
			)
		);
	}

	/**
	 * Deletes a withdrawal request.
	 *
	 * A declaration is the record that a legal act happened and when. Deleting
	 * one silently would let an inconvenient declaration disappear, which is
	 * precisely what keeping the record is for - so this never deletes without
	 * leaving something behind. The whole record goes to the WooCommerce log
	 * first, and the order it belonged to gets a note naming the reference, the
	 * time it was received and who removed it. Both outlive the row.
	 *
	 * Vendidero, the only competitor that offers deletion at all, does the same
	 * two things. The other five have no delete button of any kind.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to delete withdrawal requests.', 'fdesign-withdrawal-button' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() runs below.
		$request_id = isset( $_POST['request'] ) ? absint( wp_unslash( $_POST['request'] ) ) : 0;

		check_admin_referer( 'fdwb_delete_' . $request_id );

		$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$request = FDWB_Repository::get( $request_id );

		if ( ! $request ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'      => 'fdwb-requests',
						'fdwb_note' => 'gone',
					),
					admin_url( 'admin.php' )
				)
			);

			exit;
		}

		self::record_deletion( $request, $reason );

		FDWB_Repository::delete( $request_id );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'fdwb-requests',
					'fdwb_note' => 'deleted',
				),
				admin_url( 'admin.php' )
			)
		);

		exit;
	}

	/**
	 * Writes the permanent trace a deletion leaves behind.
	 *
	 * @param FDWB_Request $request Request about to go.
	 * @param string       $reason  Why, as the merchant typed it.
	 * @return void
	 */
	private static function record_deletion( FDWB_Request $request, $reason ) {
		$user = wp_get_current_user();
		$who  = $user && $user->exists() ? $user->user_login : 'unknown';

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->notice(
				sprintf(
					"Withdrawal request deleted by %s.\nReason: %s\nRecord: %s",
					$who,
					'' === $reason ? 'none given' : $reason,
					wp_json_encode( $request->to_row() )
				),
				array( 'source' => 'fdesign-withdrawal-button' )
			);
		}

		$order = $request->order_id ? wc_get_order( $request->order_id ) : null;

		if ( $order instanceof WC_Order ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: request reference, 2: date and time received, 3: user who deleted it */
					__( 'Withdrawal request %1$s, received %2$s, was deleted by %3$s. The full record is in the WooCommerce log.', 'fdesign-withdrawal-button' ),
					$request->reference,
					$request->get_received_local(),
					$who
				)
			);
			$order->save();
		}
	}

	/**
	 * Records a decision.
	 *
	 * Permission is checked before the nonce. A nonce proves the request came
	 * from this site; it says nothing about whether the person behind it is
	 * allowed to act, and checking it first would answer a question nobody
	 * asked yet.
	 *
	 * @return void
	 */
	public static function handle_decision() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to decide withdrawal requests.', 'fdesign-withdrawal-button' ) );
		}

		// The decision arrives by POST: it carries a note, and a decision is a
		// state change that has no business travelling in a query string.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() runs below.
		$request_id = isset( $_POST['request'] ) ? absint( wp_unslash( $_POST['request'] ) ) : 0;

		check_admin_referer( 'fdwb_decide_' . $request_id );

		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$note     = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$request = FDWB_Repository::get( $request_id );

		if ( ! $request ) {
			wp_die( esc_html__( 'That request no longer exists.', 'fdesign-withdrawal-button' ) );
		}

		$result = FDWB_Repository::decide( $request_id, $decision, get_current_user_id(), $note );

		if ( is_wp_error( $result ) ) {
			// A second arrival at the same URL - a double click, a browser
			// retry, a refresh after the redirect - is not an emergency. The
			// first one did the work and this one correctly changed nothing.
			// Killing the page for it leaves the merchant staring at a white
			// error screen wondering whether the decision took, when the queue
			// behind it already says accepted. Send them back to the request
			// and let the screen answer the question.
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'      => 'fdwb-requests',
						'request'   => $request_id,
						'fdwb_note' => 'already',
					),
					admin_url( 'admin.php' )
				)
			);

			exit;
		}

		FDWB_Log::add_admin(
			$request_id,
			FDWB_Request::STATUS_ACCEPTED === $decision ? FDWB_Log::ACTION_ACCEPTED : FDWB_Log::ACTION_REJECTED,
			array(
				'from_status' => FDWB_Request::STATUS_PENDING,
				'to_status'   => $decision,
				'note'        => $note,
			)
		);

		// Read the request back. The copy fetched above was taken before the
		// decision was written, so it still carries the pending status and an
		// empty note - and it is this object the decision emails render from.
		$request = FDWB_Repository::get( $request_id );

		if ( ! $request ) {
			wp_die( esc_html__( 'That request no longer exists.', 'fdesign-withdrawal-button' ) );
		}

		$order = $request->order_id ? wc_get_order( $request->order_id ) : null;

		/**
		 * Fires once a withdrawal request has been decided.
		 *
		 * @param FDWB_Request  $request  The request.
		 * @param string        $decision New status.
		 * @param WC_Order|null $order    Linked order, if any.
		 */
		do_action( 'fdwb_request_decided', $request, $decision, $order );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'request' => $request_id,
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
