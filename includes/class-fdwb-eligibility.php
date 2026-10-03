<?php
/**
 * Withdrawal window and per-item eligibility.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Answers two questions: is this order still inside its withdrawal window,
 * and how much of each line item may still be withdrawn.
 */
class FDWB_Eligibility {

	/**
	 * Order meta key holding the UTC datetime the window started.
	 */
	const META_WINDOW_START = '_fdwb_window_start';

	/**
	 * Records the moment an order first reaches a window-starting status.
	 *
	 * WooCommerce keeps a date only for `completed`, so the timestamp for any
	 * other configured status has to be captured as it happens. Only the first
	 * qualifying transition counts: an order that moves back and forth must not
	 * restart the customer's clock.
	 *
	 * @param int      $order_id   Order id.
	 * @param string   $old_status Previous status, without the wc- prefix.
	 * @param string   $new_status New status, without the wc- prefix.
	 * @param WC_Order $order      Order object.
	 * @return void
	 */
	public static function record_window_start( $order_id, $old_status, $new_status, $order ) {
		unset( $old_status );

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			return;
		}

		if ( ! in_array( $new_status, self::get_window_statuses(), true ) ) {
			return;
		}

		if ( $order->get_meta( self::META_WINDOW_START ) ) {
			return;
		}

		$order->update_meta_data( self::META_WINDOW_START, gmdate( 'Y-m-d H:i:s' ) );
		$order->save();
	}

	/**
	 * The order statuses configured to start the countdown.
	 *
	 * @return string[]
	 */
	public static function get_window_statuses() {
		$statuses = get_option( 'fdwb_window_statuses', array( 'completed' ) );

		return array_map( 'sanitize_key', (array) $statuses );
	}

	/**
	 * The configured window length in days.
	 *
	 * @return int
	 */
	public static function get_window_days() {
		return max( 0, (int) get_option( 'fdwb_window_days', 14 ) );
	}

	/**
	 * Returns the UTC datetime the window started, or an empty string.
	 *
	 * Falls back to WooCommerce's own completed date for orders that were
	 * completed before this plugin was installed.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function get_window_start( WC_Order $order ) {
		$stored = $order->get_meta( self::META_WINDOW_START );
		if ( $stored ) {
			return (string) $stored;
		}

		if ( in_array( 'completed', self::get_window_statuses(), true ) ) {
			$completed = $order->get_date_completed();
			if ( $completed ) {
				return gmdate( 'Y-m-d H:i:s', $completed->getTimestamp() );
			}
		}

		return '';
	}

	/**
	 * Returns the UTC deadline timestamp, or null if the clock never started.
	 *
	 * A window length of zero means the order stays withdrawable indefinitely,
	 * which is useful while testing and for shops with a more generous policy.
	 *
	 * @param WC_Order $order Order object.
	 * @return int|null
	 */
	public static function get_deadline_timestamp( WC_Order $order ) {
		$start = self::get_window_start( $order );
		if ( '' === $start ) {
			return null;
		}

		$days = self::get_window_days();
		if ( 0 === $days ) {
			return null;
		}

		return strtotime( $start . ' UTC' ) + ( $days * DAY_IN_SECONDS );
	}

	/**
	 * Whether the order is currently inside its withdrawal window.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public static function is_within_window( WC_Order $order ) {
		$start = self::get_window_start( $order );
		if ( '' === $start ) {
			return false;
		}

		$deadline = self::get_deadline_timestamp( $order );
		if ( null === $deadline ) {
			// The clock started but never expires.
			return true;
		}

		return time() <= $deadline;
	}

	/**
	 * Whole days left in the window. Zero once it has closed.
	 *
	 * @param WC_Order $order Order object.
	 * @return int
	 */
	public static function get_days_remaining( WC_Order $order ) {
		$deadline = self::get_deadline_timestamp( $order );
		if ( null === $deadline ) {
			return 0;
		}

		return max( 0, (int) ceil( ( $deadline - time() ) / DAY_IN_SECONDS ) );
	}

	/**
	 * How many units of each line item may still be withdrawn.
	 *
	 * Subtracts both units already covered by a pending or accepted request
	 * and units already refunded through WooCommerce, so a line cannot be
	 * withdrawn twice through two different routes. Excluded products are
	 * left out entirely.
	 *
	 *
	 * @param WC_Order $order Order object.
	 * @return array<int, int> Item id => remaining quantity.
	 */
	public static function get_remaining_quantities( WC_Order $order ) {
		$remaining = array();
		$purchased = array();
		$refunded  = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! FDWB_Exclusions::is_item_withdrawable( $item ) ) {
				continue;
			}

			$item_id               = (int) $item_id;
			$purchased[ $item_id ] = (int) $item->get_quantity();
			$refunded[ $item_id ]  = (int) abs( $order->get_qty_refunded_for_item( $item_id ) );
		}

		$declared = array();

		foreach ( FDWB_Repository::get_for_order( $order->get_id() ) as $request ) {
			if ( FDWB_Request::STATUS_REJECTED === $request->status ) {
				continue;
			}

			foreach ( $request->items as $line ) {
				$item_id = isset( $line['item_id'] ) ? (int) $line['item_id'] : 0;
				$qty     = isset( $line['qty'] ) ? (int) $line['qty'] : 0;

				if ( isset( $purchased[ $item_id ] ) ) {
					$declared[ $item_id ] = ( isset( $declared[ $item_id ] ) ? $declared[ $item_id ] : 0 ) + $qty;
				}
			}
		}

		foreach ( $purchased as $item_id => $qty ) {
			// The larger of the two, not the sum. A refund and a declaration
			// usually describe the *same* units: the customer withdraws one of
			// two, the shop refunds that one, and subtracting both would count
			// it twice and quietly remove a unit the customer can still
			// withdraw. That is the opposite of what this plugin is for.
			//
			// max() covers each case without having to record which refund
			// answered which request:
			//
			//   declared 1, refunded 0   ->  1 spoken for, 1 left
			//   declared 1, refunded 1   ->  1 spoken for, 1 left   (same unit)
			//   declared 0, refunded 1   ->  1 spoken for, 1 left   (refund alone)
			//   declared 1, refunded 2   ->  2 spoken for, 0 left   (shop refunded more)
			//
			// Found on 9 September 2026 by reading a competitor's changelog,
			// which had fixed the same double reduction. See HANDOFF part 9.
			$spoken_for = max(
				isset( $refunded[ $item_id ] ) ? $refunded[ $item_id ] : 0,
				isset( $declared[ $item_id ] ) ? $declared[ $item_id ] : 0
			);

			$remaining[ $item_id ] = max( 0, $qty - $spoken_for );
		}

		return $remaining;
	}

	/**
	 * Whether any part of the order can still be withdrawn.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public static function has_withdrawable_items( WC_Order $order ) {
		foreach ( self::get_remaining_quantities( $order ) as $qty ) {
			if ( $qty > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the order may be withdrawn from at all right now.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public static function is_order_withdrawable( WC_Order $order ) {
		if ( in_array( $order->get_status(), array( 'checkout-draft', 'cancelled', 'refunded', 'failed' ), true ) ) {
			return false;
		}

		return self::is_within_window( $order ) && self::has_withdrawable_items( $order );
	}
}
