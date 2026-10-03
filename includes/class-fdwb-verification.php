<?php
/**
 * Guest identity verification via emailed access links.
 *
 * The directive forbids putting the withdrawal function behind a login. The
 * WordPress.org security review forbids handing order data to someone who has
 * not proved who they are. Both hold at once if the proof is possession of the
 * billing inbox: the visitor asks for a link, the link goes to the address on
 * the order, and only that link opens the order.
 *
 * Tokens live in their own table rather than in transients. Transients can be
 * evicted at any moment by an object cache flush, which would strand every
 * customer holding an unopened link. Only the SHA-256 hash of a token is
 * stored, so a database dump yields no usable link.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Issues and redeems access tokens.
 */
class FDWB_Verification {

	/**
	 * A token emailed to the customer.
	 */
	const PURPOSE_LINK = 'link';

	/**
	 * A token covering an in-progress form session.
	 */
	const PURPOSE_SESSION = 'session';

	/**
	 * Query argument carrying the access token.
	 */
	const QUERY_ARG = 'fdwb_key';

	/**
	 * Fully prefixed name of the token table.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'fdwb_tokens';
	}

	/**
	 * Issues a token and returns the raw value.
	 *
	 * The raw value is returned once, to be placed in a URL. Only its hash is
	 * kept, so it cannot be recovered from the database afterwards.
	 *
	 * @param int    $order_id Order the token unlocks.
	 * @param string $email    Verified address.
	 * @param string $purpose  PURPOSE_LINK or PURPOSE_SESSION.
	 * @return string
	 */
	public static function issue( $order_id, $email, $purpose = self::PURPOSE_LINK ) {
		global $wpdb;

		$token    = bin2hex( random_bytes( 32 ) );
		$lifetime = self::get_lifetime( $purpose );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->insert(
			self::table_name(),
			array(
				'token_hash'     => hash( 'sha256', $token ),
				'purpose'        => sanitize_key( $purpose ),
				'order_id'       => absint( $order_id ),
				'customer_email' => sanitize_email( $email ),
				'email_hash'     => FDWB_Request::hash_email( $email ),
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				'expires_at'     => gmdate( 'Y-m-d H:i:s', time() + $lifetime ),
			)
		);

		return $token;
	}

	/**
	 * How long a token of the given purpose stays usable, in seconds.
	 *
	 * @param string $purpose PURPOSE_LINK or PURPOSE_SESSION.
	 * @return int
	 */
	public static function get_lifetime( $purpose ) {
		// Both purposes get 30 minutes. An emailed link is not consumed on
		// first use, so its lifetime is the whole of its exposure window: it
		// sits in the URL, and therefore in browser history and server access
		// logs, as a live credential for exactly this long. An hour was twice
		// what the design called for.
		$default = 30 * MINUTE_IN_SECONDS;

		return (int) apply_filters( 'fdwb_token_lifetime', $default, $purpose );
	}

	/**
	 * Resolves a token without consuming it.
	 *
	 * An emailed link stays usable for the whole of its short lifetime rather
	 * than being burned on first sight: possession of the inbox is the proof,
	 * and burning it strands any customer who opens the link, is interrupted,
	 * and comes back. Exposure is bounded by the short lifetime and by the rate
	 * limit on issuing new links. Session tokens, by contrast, are consumed on
	 * submission - see consume().
	 *
	 * @param string $token   Raw token.
	 * @param string $purpose Expected purpose.
	 * @return array{order_id:int,email:string}|WP_Error
	 */
	public static function resolve( $token, $purpose = self::PURPOSE_LINK ) {
		global $wpdb;

		$token = preg_replace( '/[^a-f0-9]/', '', (string) $token );

		if ( 64 !== strlen( $token ) ) {
			return self::generic_error( $purpose );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i
				 WHERE token_hash = %s AND purpose = %s AND consumed_at IS NULL AND expires_at > %s',
				self::table_name(),
				hash( 'sha256', $token ),
				sanitize_key( $purpose ),
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		if ( ! $row ) {
			return self::generic_error( $purpose );
		}

		return array(
			'order_id' => (int) $row->order_id,
			'email'    => (string) $row->customer_email,
		);
	}

	/**
	 * Marks a token as used.
	 *
	 * Called once a request is stored, so a double submit - a second click, a
	 * browser retry - cannot file the same declaration twice. The row is kept
	 * rather than deleted: a consumed token is itself evidence that the
	 * customer completed the flow.
	 *
	 * @param string $token   Raw token.
	 * @param string $purpose Expected purpose.
	 * @return bool Whether this caller was the one that claimed it. False
	 *              means somebody else got there first, and the caller must
	 *              not go on to write. This return value is the whole
	 *              double-submission guard; it is not decorative.
	 */
	public static function consume( $token, $purpose = self::PURPOSE_SESSION ) {
		global $wpdb;

		$token = preg_replace( '/[^a-f0-9]/', '', (string) $token );

		if ( 64 !== strlen( $token ) ) {
			return false;
		}

		// `consumed_at IS NULL` in the WHERE is what makes this a lock rather
		// than a write. Two submissions of the same session race here; the
		// UPDATE matches an unconsumed row exactly once, so one caller gets a
		// row count of 1 and every other caller gets 0. That is a
		// compare-and-swap, performed by the database, with no second table
		// and no lock to leak if the request dies mid-flight.
		//
		// `$wpdb->update()` cannot express IS NULL - it would render
		// `consumed_at = NULL`, which matches nothing - so this is written out.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; no core API exists for it.
		$claimed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET consumed_at = %s
				 WHERE token_hash = %s AND purpose = %s AND consumed_at IS NULL',
				self::table_name(),
				gmdate( 'Y-m-d H:i:s' ),
				hash( 'sha256', $token ),
				sanitize_key( $purpose )
			)
		);

		return 1 === (int) $claimed;
	}

	/**
	 * Hands a claimed token back.
	 *
	 * Called when the work the claim was taken for did not happen - the insert
	 * failed, say. Without this the customer would hold a burnt session and be
	 * shut out of a flow they are entitled to, because of a database hiccup.
	 *
	 * @param string $token   Raw token.
	 * @param string $purpose Expected purpose.
	 * @return void
	 */
	public static function release( $token, $purpose = self::PURPOSE_SESSION ) {
		global $wpdb;

		$token = preg_replace( '/[^a-f0-9]/', '', (string) $token );

		if ( 64 !== strlen( $token ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->update(
			self::table_name(),
			array( 'consumed_at' => null ),
			array(
				'token_hash' => hash( 'sha256', $token ),
				'purpose'    => sanitize_key( $purpose ),
			),
			null,
			array( '%s', '%s' )
		);
	}

	/**
	 * Drops every token issued to an address.
	 *
	 * Called on an erasure request. Unlike a declaration, a token is never
	 * evidence of anything - it is a short-lived key - so there is no reason to
	 * keep one once the person it was issued to has asked to be forgotten.
	 *
	 * @param string $email Address to forget.
	 * @return void
	 */
	public static function forget_email( $email ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->delete(
			self::table_name(),
			array( 'email_hash' => FDWB_Request::hash_email( $email ) ),
			array( '%s' )
		);
	}

	/**
	 * Builds the URL a customer follows to reach the verified form.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function build_link( $token ) {
		$page_id = FDWB_Install::get_page_id();
		$base    = $page_id ? get_permalink( $page_id ) : home_url( '/' );

		return add_query_arg( self::QUERY_ARG, rawurlencode( $token ), $base );
	}

	/**
	 * Removes tokens that expired more than a day ago.
	 *
	 * Scheduled daily. The grace period keeps a just-expired token around long
	 * enough to be recognised, so a customer who is a minute late gets "this
	 * link has expired" rather than silence.
	 *
	 * @return void
	 */
	public static function purge_expired() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; scheduled maintenance.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE expires_at < %s',
				self::table_name(),
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			)
		);
	}

	/**
	 * Resolves a token that was valid and has already been spent.
	 *
	 * `resolve()` deliberately collapses "no such token", "expired" and
	 * "already used" into one answer, so that a caller cannot probe the store.
	 * That is right for the first two and wrong for the third, because the
	 * third is not a failure: it is what a second submission of a successful
	 * withdrawal looks like. Telling that customer their session expired and
	 * they should start again is the worst message available. Their declaration
	 * is recorded, the emails have gone out, and the plugin has just told them
	 * it did not happen. Some of them will file a second one; some will believe
	 * they never withdrew and let the fourteen days run out.
	 *
	 * This does not reopen the oracle. A caller reaching the consumed branch
	 * had to present the exact 64 character token, whose hash matches a row
	 * that was issued to a real order. Holding a spent token is proof of having
	 * held a live one, so nothing is disclosed that the holder did not already
	 * have. A random or guessed token still gets the generic error, because
	 * there is no row to match.
	 *
	 * Bounded to a day. A token spent months ago should not resurrect a
	 * confirmation page; by then the customer is asking a different question.
	 *
	 * @param string $token   Raw token from the request.
	 * @param string $purpose Token purpose.
	 * @return array{order_id:int,email:string}|null Null when no spent row matches.
	 */
	public static function resolve_spent( $token, $purpose = self::PURPOSE_SESSION ) {
		global $wpdb;

		$token = preg_replace( '/[^a-f0-9]/', '', (string) $token );

		if ( 64 !== strlen( $token ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i
				 WHERE token_hash = %s AND purpose = %s
				   AND consumed_at IS NOT NULL AND consumed_at > %s',
				self::table_name(),
				hash( 'sha256', $token ),
				sanitize_key( $purpose ),
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			)
		);

		if ( ! $row ) {
			return null;
		}

		return array(
			'order_id' => (int) $row->order_id,
			'email'    => (string) $row->customer_email,
		);
	}

	/**
	 * The single error used for every failed token.
	 *
	 * Deliberately says nothing about why. Distinguishing "no such token" from
	 * "expired" from "already used" would let a caller probe the store.
	 *
	 * @param string $purpose Token purpose, to pick the wording.
	 * @return WP_Error
	 */
	private static function generic_error( $purpose ) {
		if ( self::PURPOSE_SESSION === $purpose ) {
			return new WP_Error(
				'fdwb_session_expired',
				__( 'Your session has expired. Please start again.', 'fdesign-withdrawal-button' )
			);
		}

		return new WP_Error(
			'fdwb_invalid_link',
			__( 'This access link is no longer valid. Please request a new one.', 'fdesign-withdrawal-button' )
		);
	}
}
