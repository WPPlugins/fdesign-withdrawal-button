<?php
/**
 * Resolving a customer-supplied order number to a WooCommerce order.
 *
 * Nothing in this class is safe to expose directly. Every method can tell the
 * difference between "no such order" and "wrong email", which is exactly the
 * distinction an attacker wants in order to enumerate customers. The calling
 * code is responsible for collapsing all outcomes into one generic response —
 * see FDWB_Form_Handler.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds orders by the number a customer actually sees.
 */
class FDWB_Order_Lookup {

	/**
	 * Longest order number this class will attempt to resolve.
	 *
	 * Capped before any query runs. Without this, a crafted 4KB "order number"
	 * would be handed to a meta search and turn into a full table scan on every
	 * request — a cheap way to exhaust a shared host.
	 */
	const MAX_LENGTH = 40;

	/**
	 * Resolves an order number to an order.
	 *
	 * Tries, in order: the native order id, the `_order_number` meta key used
	 * by the common renumbering plugins, and finally a filter so a site can
	 * teach the plugin about its own scheme.
	 *
	 * @param string $number Order number as typed by the customer.
	 * @return WC_Order|null
	 */
	public static function find( $number ) {
		$number = trim( sanitize_text_field( (string) $number ) );

		if ( '' === $number || strlen( $number ) > self::MAX_LENGTH ) {
			return null;
		}

		$custom = apply_filters( 'fdwb_pre_order_lookup', null, $number );
		if ( $custom instanceof WC_Order ) {
			return $custom;
		}

		// 1. Plain WooCommerce order id.
		$numeric = absint( preg_replace( '/[^0-9]/', '', $number ) );
		if ( $numeric ) {
			$order = wc_get_order( $numeric );

			if ( $order instanceof WC_Order && self::matches_display_number( $order, $number ) ) {
				return $order;
			}
		}

		// 2. Renumbering plugins that store the visible number in order meta.
		$order = self::find_by_meta( $number );
		if ( $order ) {
			return $order;
		}

		// 3. Anything else the site knows about.
		$custom = apply_filters( 'fdwb_order_lookup_fallback', null, $number );

		return $custom instanceof WC_Order ? $custom : null;
	}

	/**
	 * Resolves an order number and requires the email to match the order.
	 *
	 * Both halves must be right. Matching on the email alone would let anyone
	 * who knows an address reach that customer's most recent order.
	 *
	 * @param string $number Order number as typed.
	 * @param string $email  Email as typed.
	 * @return WC_Order|null
	 */
	public static function find_for_customer( $number, $email ) {
		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			return null;
		}

		$order = self::find( $number );

		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		if ( ! self::email_matches( $order, $email ) ) {
			return null;
		}

		return $order;
	}

	/**
	 * Whether an address belongs to an order.
	 *
	 * Uses a timing-safe comparison. The difference is small, but this runs on
	 * a public endpoint and costs nothing to get right.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $email Address to test.
	 * @return bool
	 */
	public static function email_matches( WC_Order $order, $email ) {
		$billing = strtolower( trim( (string) $order->get_billing_email() ) );
		$given   = strtolower( trim( (string) $email ) );

		if ( '' === $billing || '' === $given ) {
			return false;
		}

		return hash_equals( $billing, $given );
	}

	/**
	 * Whether the typed number is a plausible rendering of the order's number.
	 *
	 * Guards the case where a site uses a renumbering plugin: order 41 might
	 * display as "INV-2026-0187", and typing "187" should not open order 187.
	 *
	 * @param WC_Order $order  Order object.
	 * @param string   $typed  Number as typed.
	 * @return bool
	 */
	private static function matches_display_number( WC_Order $order, $typed ) {
		$display = (string) $order->get_order_number();

		// Unmodified WooCommerce: the number is the id.
		if ( (string) $order->get_id() === $display ) {
			return true;
		}

		$normalise = static function ( $value ) {
			return strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $value ) );
		};

		return $normalise( $display ) === $normalise( $typed );
	}

	/**
	 * Searches the common order-number meta key.
	 *
	 * @param string $number Order number as typed.
	 * @return WC_Order|null
	 */
	private static function find_by_meta( $number ) {
		$keys = apply_filters( 'fdwb_order_number_meta_keys', array( '_order_number', '_order_number_formatted' ) );

		foreach ( (array) $keys as $key ) {
			// meta_key and meta_value, not meta_query. On a shop still using
			// post storage WooCommerce drops meta_query with a notice and runs
			// the query unfiltered, so this returned the newest order in the
			// shop for any number typed - and a renumbered order resolved to
			// someone else's. Both storages honour meta_key and meta_value.
			$orders = wc_get_orders(
				array(
					'limit'      => 1,
					'return'     => 'ids',
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed meta key; bounded to one row.
					'meta_value' => $number, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Exact match on that key; bounded to one row.
				)
			);

			if ( ! empty( $orders[0] ) ) {
				$order = wc_get_order( (int) $orders[0] );

				if ( $order instanceof WC_Order ) {
					return $order;
				}
			}
		}

		return null;
	}
}
