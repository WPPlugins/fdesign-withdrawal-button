<?php
/**
 * Database access for withdrawal requests.
 *
 * Every query in this class goes through $wpdb->prepare(). Table names use the
 * %i identifier placeholder (WordPress 6.2+), so no identifier is interpolated
 * into SQL by hand.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes FDWB_Request objects.
 */
class FDWB_Repository {

	/**
	 * Inserts a request and returns it with its new id and reference.
	 *
	 * The reference is generated here rather than by the caller so that a
	 * collision on the UNIQUE index can be retried transparently.
	 *
	 * @param FDWB_Request $request Request to store.
	 * @return FDWB_Request|WP_Error
	 */
	public static function insert( FDWB_Request $request ) {
		global $wpdb;

		if ( '' === $request->received_at ) {
			$request->received_at = gmdate( 'Y-m-d H:i:s' );
		}

		$attempts = 0;

		do {
			++$attempts;
			$request->reference    = FDWB_Request::generate_reference();
			$request->receipt_hash = $request->compute_receipt_hash();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
			$inserted = $wpdb->insert( FDWB_Install::table_name(), $request->to_row() );

			if ( false !== $inserted ) {
				$request->id = (int) $wpdb->insert_id;

				return $request;
			}
		} while ( $attempts < 3 );

		return new WP_Error(
			'fdwb_insert_failed',
			__( 'The withdrawal request could not be saved. Please try again.', 'fdesign-withdrawal-button' )
		);
	}

	/**
	 * Loads a request by its primary key.
	 *
	 * @param int $id Row id.
	 * @return FDWB_Request|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				FDWB_Install::table_name(),
				$id
			)
		);

		return $row ? FDWB_Request::from_row( $row ) : null;
	}

	/**
	 * Loads a request by its public reference.
	 *
	 * @param string $reference Reference string.
	 * @return FDWB_Request|null
	 */
	public static function get_by_reference( $reference ) {
		global $wpdb;

		$reference = sanitize_text_field( $reference );
		if ( '' === $reference ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE reference = %s',
				FDWB_Install::table_name(),
				$reference
			)
		);

		return $row ? FDWB_Request::from_row( $row ) : null;
	}

	/**
	 * Returns every request attached to an order, newest first.
	 *
	 * @param int $order_id Order id.
	 * @return FDWB_Request[]
	 */
	public static function get_for_order( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE order_id = %d ORDER BY received_at DESC',
				FDWB_Install::table_name(),
				$order_id
			)
		);

		return array_map( array( 'FDWB_Request', 'from_row' ), (array) $rows );
	}

	/**
	 * Returns every request filed under an email address, newest first.
	 *
	 * Looks up by hash, so the address itself never appears in the query.
	 *
	 * @param string $email Email address.
	 * @return FDWB_Request[]
	 */
	public static function get_for_email( $email, $limit = 0, $offset = 0 ) {
		global $wpdb;

		$hash   = FDWB_Request::hash_email( $email );
		$limit  = max( 0, (int) $limit );
		$offset = max( 0, (int) $offset );

		if ( $limit > 0 ) {
			// The privacy exporter and eraser walk this in pages, because a
			// request that returns every record at once is the one that times
			// out on the shop with the most data to hand over.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE email_hash = %s ORDER BY received_at DESC LIMIT %d OFFSET %d',
					FDWB_Install::table_name(),
					$hash,
					$limit,
					$offset
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE email_hash = %s ORDER BY received_at DESC',
					FDWB_Install::table_name(),
					$hash
				)
			);
		}

		return array_map( array( 'FDWB_Request', 'from_row' ), (array) $rows );
	}

	/**
	 * Replaces the personal fields on one request with anonymised values.
	 *
	 * The row is kept. A withdrawal declaration is the shop's evidence that it
	 * met an obligation, and a deleted row cannot prove anything. What goes is
	 * everything that identifies the person: the name, the address, the free
	 * text they wrote, and the hash the record could be found by.
	 *
	 * @param int   $id     Request id.
	 * @param array $fields Column => anonymised value.
	 * @return bool
	 */
	public static function anonymise( $id, array $fields ) {
		global $wpdb;

		if ( ! $fields ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$updated = $wpdb->update(
			FDWB_Install::table_name(),
			$fields,
			array( 'id' => (int) $id ),
			array_fill( 0, count( $fields ), '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Records a decision on a request.
	 *
	 * Refuses to act on a request that has already been decided, so two admins
	 * working at once cannot silently overwrite each other.
	 *
	 * @param int    $id       Row id.
	 * @param string $status   FDWB_Request::STATUS_ACCEPTED or STATUS_REJECTED.
	 * @param int    $user_id  User making the decision.
	 * @param string $note     Optional internal note.
	 * @return true|WP_Error
	 */
	public static function decide( $id, $status, $user_id, $note = '' ) {
		global $wpdb;

		$allowed = array( FDWB_Request::STATUS_ACCEPTED, FDWB_Request::STATUS_REJECTED );
		if ( ! in_array( $status, $allowed, true ) ) {
			return new WP_Error(
				'fdwb_invalid_status',
				__( 'That is not a valid decision.', 'fdesign-withdrawal-button' )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, decided_at = %s, decided_by = %d, decision_note = %s
				 WHERE id = %d AND status = %s',
				FDWB_Install::table_name(),
				$status,
				gmdate( 'Y-m-d H:i:s' ),
				absint( $user_id ),
				sanitize_textarea_field( $note ),
				absint( $id ),
				FDWB_Request::STATUS_PENDING
			)
		);

		if ( ! $updated ) {
			return new WP_Error(
				'fdwb_already_decided',
				__( 'This request has already been decided, or no longer exists.', 'fdesign-withdrawal-button' )
			);
		}

		return true;
	}

	/**
	 * Returns a page of requests for the admin list.
	 *
	 * @param array $args Query arguments: status, search, orderby, order, per_page, page.
	 * @return array{items:FDWB_Request[],total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'orderby'  => 'received_at',
				'order'    => 'DESC',
				'per_page' => 20,
				'page'     => 1,
			)
		);

		// Whitelisted, because these two land in SQL as identifiers rather than
		// bound values and cannot be parameterised.
		$sortable = array( 'received_at', 'reference', 'status', 'order_id' );
		$orderby  = in_array( $args['orderby'], $sortable, true ) ? $args['orderby'] : 'received_at';
		$order    = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '( reference LIKE %s OR customer_name LIKE %s OR customer_email LIKE %s OR order_id = %d )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = absint( preg_replace( '/[^0-9]/', '', $args['search'] ) );
		}

		$clause   = implode( ' AND ', $where );
		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) * $per_page );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $clause is built from literals above; all values are bound.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE {$clause}",
				array_merge( array( FDWB_Install::table_name() ), $params )
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $clause, $orderby and $order are whitelisted literals; all values are bound.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$clause} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				array_merge( array( FDWB_Install::table_name() ), $params, array( $per_page, $offset ) )
			)
		);

		return array(
			'items' => array_map( array( 'FDWB_Request', 'from_row' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Counts requests, optionally filtered by status.
	 *
	 * @param string $status Optional status filter.
	 * @return int
	 */
	public static function count( $status = '' ) {
		global $wpdb;

		if ( '' !== $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE status = %s',
					FDWB_Install::table_name(),
					$status
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i', FDWB_Install::table_name() )
		);
	}

	/**
	 * Deletes one request and the audit trail that belongs to it.
	 *
	 * Nothing here writes the record anywhere first. That is the caller's job,
	 * and it is not optional: a withdrawal declaration is the evidence that a
	 * legal act happened and when, so it must not be possible for one to leave
	 * no trace at all.
	 *
	 * @param int $id Request id.
	 * @return bool Whether a row was removed.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		FDWB_Log::delete_for_requests( array( $id ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$removed = $wpdb->delete( FDWB_Install::table_name(), array( 'id' => $id ), array( '%d' ) );

		return (bool) $removed;
	}

	/**
	 * Deletes every request attached to an order.
	 *
	 * Called when an order is permanently deleted, so records do not outlive
	 * the order they document.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function delete_for_order( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return;
		}

		$ids = self::ids_for_order( $order_id );

		if ( $ids ) {
			FDWB_Log::delete_for_requests( $ids );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->delete( FDWB_Install::table_name(), array( 'order_id' => $order_id ), array( '%d' ) );
	}

	/**
	 * Request ids attached to an order.
	 *
	 * @param int $order_id Order id.
	 * @return int[]
	 */
	private static function ids_for_order( $order_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE order_id = %d',
				FDWB_Install::table_name(),
				absint( $order_id )
			)
		);

		return array_map( 'absint', (array) $ids );
	}
}
