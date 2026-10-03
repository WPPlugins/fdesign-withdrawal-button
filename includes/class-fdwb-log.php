<?php
/**
 * Audit trail for withdrawal requests.
 *
 * A withdrawal request is a legal declaration. If a customer later disputes
 * what was declared, when it arrived, or who decided what, the shop needs an
 * account of it that nobody edited after the fact. Rows here are written once
 * and never updated.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Appends and reads audit entries.
 */
class FDWB_Log {

	const ACTOR_CUSTOMER = 'customer';
	const ACTOR_ADMIN    = 'admin';
	const ACTOR_SYSTEM   = 'system';

	const ACTION_SUBMITTED    = 'submitted';
	const ACTION_VERIFIED     = 'verified';
	const ACTION_LINK_SENT    = 'link_sent';
	const ACTION_RECEIPT_SENT = 'receipt_sent';
	const ACTION_ACCEPTED     = 'accepted';
	const ACTION_REJECTED     = 'rejected';
	const ACTION_NOTE         = 'note';
	const ACTION_ANONYMISED   = 'anonymised';

	/**
	 * Fully prefixed name of the log table.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'fdwb_logs';
	}

	/**
	 * Appends an entry.
	 *
	 * Never throws and never blocks the caller: an audit write failing must not
	 * stop a customer from filing a withdrawal.
	 *
	 * @param int    $request_id  Request the entry belongs to.
	 * @param string $action      One of the ACTION_* constants.
	 * @param array  $args        Optional actor_type, actor_id, from_status, to_status, note.
	 * @return void
	 */
	public static function add( $request_id, $action, array $args = array() ) {
		global $wpdb;

		$request_id = absint( $request_id );
		if ( ! $request_id ) {
			return;
		}

		$defaults = array(
			'actor_type'  => self::ACTOR_SYSTEM,
			'actor_id'    => null,
			'from_status' => null,
			'to_status'   => null,
			'note'        => '',
		);

		$args = wp_parse_args( $args, $defaults );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; append-only audit trail.
		$wpdb->insert(
			self::table_name(),
			array(
				'request_id'  => $request_id,
				'actor_type'  => sanitize_key( $args['actor_type'] ),
				'actor_id'    => $args['actor_id'] ? absint( $args['actor_id'] ) : null,
				'action'      => sanitize_key( $action ),
				'from_status' => $args['from_status'] ? sanitize_key( $args['from_status'] ) : null,
				'to_status'   => $args['to_status'] ? sanitize_key( $args['to_status'] ) : null,
				'note'        => sanitize_textarea_field( $args['note'] ),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Convenience wrapper that records the acting administrator.
	 *
	 * @param int    $request_id Request id.
	 * @param string $action     One of the ACTION_* constants.
	 * @param array  $args       Extra fields, as for add().
	 * @return void
	 */
	public static function add_admin( $request_id, $action, array $args = array() ) {
		$args['actor_type'] = self::ACTOR_ADMIN;
		$args['actor_id']   = get_current_user_id();

		self::add( $request_id, $action, $args );
	}

	/**
	 * Returns every entry for a request, oldest first.
	 *
	 * @param int $request_id Request id.
	 * @return object[]
	 */
	public static function get_for_request( $request_id ) {
		global $wpdb;

		$request_id = absint( $request_id );
		if ( ! $request_id ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE request_id = %d ORDER BY created_at ASC, id ASC',
				self::table_name(),
				$request_id
			)
		);
	}

	/**
	 * Human-readable label for an action.
	 *
	 * @param string $action Action key.
	 * @return string
	 */
	public static function get_action_label( $action ) {
		$labels = array(
			self::ACTION_SUBMITTED    => __( 'Request submitted', 'fdesign-withdrawal-button' ),
			self::ACTION_VERIFIED     => __( 'Email verified', 'fdesign-withdrawal-button' ),
			self::ACTION_LINK_SENT    => __( 'Access link sent', 'fdesign-withdrawal-button' ),
			self::ACTION_RECEIPT_SENT => __( 'Acknowledgement sent', 'fdesign-withdrawal-button' ),
			self::ACTION_ACCEPTED     => __( 'Request accepted', 'fdesign-withdrawal-button' ),
			self::ACTION_REJECTED     => __( 'Request rejected', 'fdesign-withdrawal-button' ),
			self::ACTION_NOTE         => __( 'Note added', 'fdesign-withdrawal-button' ),
			self::ACTION_ANONYMISED   => __( 'Personal data removed', 'fdesign-withdrawal-button' ),
		);

		return isset( $labels[ $action ] ) ? $labels[ $action ] : $action;
	}

	/**
	 * Clears the free-text notes on one request's audit entries.
	 *
	 * The trail itself stays: which actions happened, when, and by which kind
	 * of actor is the shop's evidence that it handled the declaration properly,
	 * and none of that identifies anybody. The notes are what a human typed,
	 * so they are the part that can name a person.
	 *
	 * @param int $request_id Request whose notes should be cleared.
	 * @return void
	 */
	public static function anonymise_for_request( $request_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->update(
			self::table_name(),
			array( 'note' => '' ),
			array( 'request_id' => absint( $request_id ) ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Deletes log entries belonging to the given requests.
	 *
	 * @param int[] $request_ids Request ids.
	 * @return void
	 */
	public static function delete_for_requests( array $request_ids ) {
		global $wpdb;

		$request_ids = array_filter( array_map( 'absint', $request_ids ) );
		if ( ! $request_ids ) {
			return;
		}

		$placeholders = implode( ',', array_fill( 0, count( $request_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders are generated, values are bound below.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE request_id IN ( {$placeholders} )",
				array_merge( array( self::table_name() ), $request_ids )
			)
		);
	}
}
