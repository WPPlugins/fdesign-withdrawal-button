<?php
/**
 * Custom order statuses for withdrawal.
 *
 * The statuses are registered unconditionally so the labels resolve wherever an
 * order carries one, but they are only ever *applied* if the shop asks for it.
 * The default is off, on purpose: overwriting a completed order's status throws
 * away the fact that it was completed, and any integration keyed on that status
 * (fulfilment, accounting, shipping) will notice. A shop that wants the
 * visibility can switch it on knowingly.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and applies the withdrawal order statuses.
 */
class FDWB_Order_Status {

	/**
	 * Status applied when a request arrives.
	 */
	const STATUS_PENDING = 'wc-fdwb-pending';

	/**
	 * Status applied when a request is accepted.
	 */
	const STATUS_WITHDRAWN = 'wc-fdwb-withdrawn';

	/**
	 * Order meta holding the status to restore.
	 */
	const META_PREVIOUS = '_fdwb_previous_status';

	/**
	 * WooCommerce customer emails suppressed during an automated status change.
	 *
	 * Restoring a status re-fires WooCommerce's own status emails, so a
	 * customer who withdrew from a completed order would receive "your order is
	 * complete" all over again. They are silenced for the duration of the
	 * change only.
	 *
	 * @var string[]
	 */
	private static $suppressed = array(
		'customer_processing_order',
		'customer_completed_order',
		'customer_on_hold_order',
		'customer_refunded_order',
	);

	/**
	 * Registers hooks.
	 *
	 * Priority 9 on init, ahead of WooCommerce's own registration, so the
	 * statuses exist before anything tries to resolve a label for them.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_statuses' ), 9 );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_to_status_list' ) );

		add_action( 'fdwb_request_created', array( __CLASS__, 'apply_pending' ), 20, 2 );
		add_action( 'fdwb_request_decided', array( __CLASS__, 'apply_decision' ), 20, 3 );
	}

	/**
	 * Registers the post statuses.
	 *
	 * @return void
	 */
	public static function register_statuses() {
		register_post_status(
			self::STATUS_PENDING,
			array(
				'label'                     => _x( 'Withdrawal requested', 'Order status', 'fdesign-withdrawal-button' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop(
					'Withdrawal requested <span class="count">(%s)</span>',
					'Withdrawal requested <span class="count">(%s)</span>',
					'fdesign-withdrawal-button'
				),
			)
		);

		register_post_status(
			self::STATUS_WITHDRAWN,
			array(
				'label'                     => _x( 'Withdrawn', 'Order status', 'fdesign-withdrawal-button' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop(
					'Withdrawn <span class="count">(%s)</span>',
					'Withdrawn <span class="count">(%s)</span>',
					'fdesign-withdrawal-button'
				),
			)
		);
	}

	/**
	 * Adds the statuses to WooCommerce's dropdown.
	 *
	 * @param array $statuses Existing statuses.
	 * @return array
	 */
	public static function add_to_status_list( $statuses ) {
		$statuses[ self::STATUS_PENDING ]   = _x( 'Withdrawal requested', 'Order status', 'fdesign-withdrawal-button' );
		$statuses[ self::STATUS_WITHDRAWN ] = _x( 'Withdrawn', 'Order status', 'fdesign-withdrawal-button' );

		return $statuses;
	}

	/**
	 * Whether the shop has asked for automatic status changes.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'yes' === get_option( 'fdwb_change_order_status', 'no' );
	}

	/**
	 * Moves an order to the pending status when a request arrives.
	 *
	 * @param FDWB_Request  $request Stored request.
	 * @param WC_Order|null $order   Linked order, if any.
	 * @return void
	 */
	public static function apply_pending( $request, $order ) {
		if ( ! self::is_enabled() || ! $order instanceof WC_Order ) {
			return;
		}

		$current = $order->get_status();

		if ( in_array( 'wc-' . $current, array( self::STATUS_PENDING, self::STATUS_WITHDRAWN ), true ) ) {
			return;
		}

		// Remember where to go back to if the request is later rejected.
		$order->update_meta_data( self::META_PREVIOUS, $current );
		$order->save();

		self::change_status(
			$order,
			str_replace( 'wc-', '', self::STATUS_PENDING ),
			sprintf(
				/* translators: %s: request reference */
				__( 'Withdrawal requested (%s).', 'fdesign-withdrawal-button' ),
				$request->reference
			)
		);
	}

	/**
	 * Moves an order after a decision.
	 *
	 * Accepting marks the order withdrawn. Rejecting puts it back where it was,
	 * because a rejected declaration leaves the order exactly as it stood.
	 *
	 * @param FDWB_Request  $request  Request that was decided.
	 * @param string        $decision New status.
	 * @param WC_Order|null $order    Linked order, if any.
	 * @return void
	 */
	public static function apply_decision( $request, $decision, $order ) {
		if ( ! self::is_enabled() || ! $order instanceof WC_Order ) {
			return;
		}

		$previous = (string) $order->get_meta( self::META_PREVIOUS );

		if ( FDWB_Request::STATUS_ACCEPTED === $decision ) {
			// Only a full withdrawal makes the whole order withdrawn. Accepting
			// one unit of three and stamping the order "Withdrawn" misreports
			// it to every integration reading the status, and leaves the
			// merchant with no status describing what is actually true. Put it
			// back where it was instead, and let the request queue carry the
			// detail. WebToffee restores in the same situation.
			if ( FDWB_Request::TYPE_PARTIAL === $request->request_type && '' !== $previous ) {
				self::restore(
					$order,
					$previous,
					sprintf(
					/* translators: %s: request reference */
						__( 'Partial withdrawal accepted (%s); order status restored for the remaining items.', 'fdesign-withdrawal-button' ),
						$request->reference
					)
				);

				return;
			}

			self::change_status(
				$order,
				str_replace( 'wc-', '', self::STATUS_WITHDRAWN ),
				sprintf(
					/* translators: %s: request reference */
					__( 'Withdrawal accepted (%s).', 'fdesign-withdrawal-button' ),
					$request->reference
				)
			);

			// The order is withdrawn; there is nothing left to go back to. Drop
			// the marker so a later request on the same order cannot use it.
			self::forget_previous( $order );

			return;
		}

		if ( '' !== $previous ) {
			self::restore(
				$order,
				$previous,
				sprintf(
				/* translators: %s: request reference */
					__( 'Withdrawal rejected (%s); order status restored.', 'fdesign-withdrawal-button' ),
					$request->reference
				)
			);
		}
	}

	/**
	 * Puts an order back to a remembered status and forgets the marker.
	 *
	 * The marker is single-use. Leaving it behind means a second request on the
	 * same order can be rejected months later and silently restore a status
	 * captured during the first cycle - including undoing an accepted
	 * withdrawal.
	 *
	 * @param WC_Order $order    Order to restore.
	 * @param string   $previous Status to restore, without the wc- prefix.
	 * @param string   $note     Order note to record.
	 * @return void
	 */
	private static function restore( WC_Order $order, $previous, $note ) {
		self::change_status( $order, $previous, $note );
		self::forget_previous( $order );
	}

	/**
	 * Clears the remembered status.
	 *
	 * @param WC_Order $order Order to clear.
	 * @return void
	 */
	private static function forget_previous( WC_Order $order ) {
		$order->delete_meta_data( self::META_PREVIOUS );
		$order->save();
	}

	/**
	 * Changes an order's status without mailing the customer about it.
	 *
	 * @param WC_Order $order  Order to change.
	 * @param string   $status Target status, without the wc- prefix.
	 * @param string   $note   Order note to record.
	 * @return void
	 */
	private static function change_status( WC_Order $order, $status, $note ) {
		if ( $order->get_status() === $status ) {
			return;
		}

		foreach ( self::$suppressed as $email_id ) {
			add_filter( 'woocommerce_email_enabled_' . $email_id, '__return_false', 999 );
		}

		$order->update_status( $status, $note, true );

		foreach ( self::$suppressed as $email_id ) {
			remove_filter( 'woocommerce_email_enabled_' . $email_id, '__return_false', 999 );
		}
	}
}
