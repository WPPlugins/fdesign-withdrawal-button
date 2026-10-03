<?php
/**
 * Rate limiting for the public withdrawal endpoints.
 *
 * The withdrawal form is, by law, reachable without an account. That makes it
 * the most exposed surface in the plugin, so every public action passes through
 * here before it touches the database or sends mail.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts recent actions per caller and refuses the ones over the limit.
 */
class FDWB_Rate_Limit {

	/**
	 * Table holding one row per attempt.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'fdwb_rate_limits';
	}

	/**
	 * Per-action limits: bucket => array( max attempts, window in seconds ).
	 *
	 * The unmatched declaration is deliberately the tightest bucket. It is the
	 * one path that accepts free text without any proof of identity, so it is
	 * the one a spam bot would target first.
	 *
	 * @return array<string, array{0:int,1:int}>
	 */
	public static function limits() {
		return apply_filters(
			'fdwb_rate_limits',
			array(
				'lookup'     => array( 10, 10 * MINUTE_IN_SECONDS ),
				'magic_link' => array( 5, HOUR_IN_SECONDS ),
				'submit'     => array( 5, HOUR_IN_SECONDS ),
				'unmatched'  => array( 3, HOUR_IN_SECONDS ),
			)
		);
	}

	/**
	 * Records an attempt and reports whether it is allowed.
	 *
	 * Kept in the plugin's own table rather than in a transient. A transient
	 * on a site with a persistent object cache can be evicted under memory
	 * pressure, and a rate limit that resets when the cache is busy is not a
	 * rate limit. WooCommerce reached the same conclusion: WC_Rate_Limiter
	 * has its own table for exactly this reason.
	 *
	 * @param string $bucket   One of the keys in limits().
	 * @param string $subject  Optional extra scope, e.g. an email hash, so one
	 *                         caller cannot exhaust another caller's budget.
	 * @return true|WP_Error
	 */
	public static function check( $bucket, $subject = '' ) {
		global $wpdb;

		$limits = self::limits();

		if ( ! isset( $limits[ $bucket ] ) ) {
			return true;
		}

		list( $max, $window ) = $limits[ $bucket ];

		$key    = hash( 'sha256', $bucket . '|' . self::get_caller_hash() . '|' . $subject );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $window );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; caching a rate limit would defeat it.
		$hits = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE bucket = %s AND created_at > %s',
				self::table_name(),
				$key,
				$cutoff
			)
		);

		if ( $hits >= $max ) {
			return new WP_Error(
				'fdwb_rate_limited',
				__( 'Too many attempts. Please wait a few minutes and try again.', 'fdesign-withdrawal-button' )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->insert(
			self::table_name(),
			array(
				'bucket'     => $key,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s' )
		);

		return true;
	}

	/**
	 * Drops attempts that have aged out of every window.
	 *
	 * Hooked to the daily maintenance event. Without it the table grows for
	 * ever, and nothing else would ever remove a row: the counting query
	 * ignores old rows rather than deleting them, because deleting during a
	 * read is how two concurrent requests end up disagreeing about the count.
	 *
	 * @return void
	 */
	public static function purge_expired() {
		global $wpdb;

		$longest = 0;

		foreach ( self::limits() as $limit ) {
			$longest = max( $longest, (int) $limit[1] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no core API exists for it.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < %s',
				self::table_name(),
				gmdate( 'Y-m-d H:i:s', time() - $longest - DAY_IN_SECONDS )
			)
		);
	}

	/**
	 * A salted, non-reversible identifier for the current caller.
	 *
	 * No plain-text IP address is ever stored. The salt is the site's own, so
	 * the hash cannot be checked against a precomputed table of addresses.
	 *
	 * @return string
	 */
	public static function get_caller_hash() {
		return hash( 'sha256', self::get_client_ip() . wp_salt( 'auth' ) );
	}

	/**
	 * Best-effort client IP.
	 *
	 * Proxy headers are forged trivially, so they are ignored unless the site
	 * explicitly opts in. Sites behind Cloudflare or another trusted reverse
	 * proxy should return true from the `fdwb_trust_proxy_headers` filter —
	 * and only then, because trusting these headers on a directly exposed
	 * server lets any visitor rotate their own rate-limit bucket at will.
	 *
	 * @return string
	 */
	private static function get_client_ip() {
		// Off unless the shop says otherwise, because a header anyone can
		// set is not an identity. The setting exists because the honest
		// default is wrong for every site behind Cloudflare, where all
		// visitors otherwise share one bucket.
		$trust = 'yes' === get_option( 'fdwb_trust_proxy', 'no' );

		if ( apply_filters( 'fdwb_trust_proxy_headers', $trust ) ) {
			$headers = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );

			foreach ( $headers as $header ) {
				if ( empty( $_SERVER[ $header ] ) ) {
					continue;
				}

				$value = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );

				// X-Forwarded-For may be a chain; the client is the first entry.
				$candidate = trim( strtok( $value, ',' ) );

				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					return $candidate;
				}
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$remote = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );

			if ( filter_var( $remote, FILTER_VALIDATE_IP ) ) {
				return $remote;
			}
		}

		return '0.0.0.0';
	}

	/**
	 * Checks the anti-bot fields carried by every public form.
	 *
	 * Two cheap signals, neither of which inconveniences a real customer:
	 * a field that is hidden from humans and must stay empty, and a rendered-at
	 * timestamp that rules out a submission arriving faster than a person could
	 * plausibly read the form.
	 *
	 * @param array $posted Raw posted data.
	 * @return true|WP_Error
	 */
	/**
	 * A timestamp the visitor cannot forge.
	 *
	 * The minimum-fill-time check used to trust a plain integer posted back by
	 * the browser, which meant anything automated could set it to whatever
	 * looked plausible - or leave it out and skip the check entirely. Signing
	 * it with the site's own salt makes the value only mintable here.
	 *
	 * @return string Timestamp and signature, joined by a dot.
	 */
	public static function stamp() {
		$now = (string) time();

		return $now . '.' . self::sign( $now );
	}

	/**
	 * Signature for a timestamp.
	 *
	 * @param string $value Timestamp as a string.
	 * @return string
	 */
	private static function sign( $value ) {
		return substr( hash_hmac( 'sha256', 'fdwb_stamp|' . $value, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Reads a signed timestamp back.
	 *
	 * @param string $stamp Posted value.
	 * @return int Unix time, or 0 if the value was not minted here.
	 */
	private static function read_stamp( $stamp ) {
		$parts = explode( '.', (string) $stamp, 2 );

		if ( 2 !== count( $parts ) ) {
			return 0;
		}

		list( $value, $signature ) = $parts;

		if ( ! ctype_digit( $value ) ) {
			return 0;
		}

		if ( ! hash_equals( self::sign( $value ), (string) $signature ) ) {
			return 0;
		}

		return (int) $value;
	}

	/**
	 * Records, for the shop only, why a submission was turned away.
	 *
	 * @param string $reason Short, non-translated reason - this is a log line.
	 * @return void
	 */
	private static function log_rejection( $reason ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		wc_get_logger()->info(
			sprintf( 'Withdrawal form submission rejected: %s.', $reason ),
			array( 'source' => 'fdesign-withdrawal-button' )
		);
	}

	public static function check_bot_signals( array $posted ) {
		// Honeypot: visible only to something reading the markup.
		if ( ! empty( $posted['fdwb_website'] ) ) {
			return new WP_Error(
				'fdwb_bot_detected',
				__( 'The form could not be submitted. Please try again.', 'fdesign-withdrawal-button' )
			);
		}

		$rendered_at = isset( $posted['fdwb_rendered_at'] )
			? self::read_stamp( sanitize_text_field( $posted['fdwb_rendered_at'] ) )
			: 0;
		$min_seconds = (int) apply_filters( 'fdwb_min_fill_seconds', 3 );

		// A missing or forged stamp is now itself the signal. Every form this
		// plugin renders carries a valid one, so anything arriving without it
		// did not come from one of them.
		if ( ! $rendered_at ) {
			// Every form this plugin renders carries a valid stamp, so this is
			// either something automated or a theme override of a form template
			// that does not call FDWB_Template::hidden_fields(). The visitor
			// gets the same unhelpful message either way - saying more would
			// tell a bot which check it tripped - so the shop is told instead.
			self::log_rejection( 'the submission carried no valid form stamp' );

			return new WP_Error(
				'fdwb_too_fast',
				__( 'The form could not be submitted. Please try again.', 'fdesign-withdrawal-button' )
			);
		}

		if ( ( time() - $rendered_at ) < $min_seconds ) {
			return new WP_Error(
				'fdwb_too_fast',
				__( 'The form could not be submitted. Please try again.', 'fdesign-withdrawal-button' )
			);
		}

		// And a maximum. The stamp goes to anyone who loads the page, or its
		// content through the REST API, so without one a single harvested
		// stamp passed the minimum-fill check forever. A day, because that is
		// the longest WordPress keeps a nonce valid: a person who left the form
		// open that long is normally told so by the nonce check in
		// FDWB_Form_Handler::handle(), which runs first, and in the same words.
		$max_seconds = (int) apply_filters( 'fdwb_max_fill_seconds', DAY_IN_SECONDS );

		if ( ( time() - $rendered_at ) > $max_seconds ) {
			self::log_rejection( 'the form stamp was older than the longest a form may stay open' );

			return new WP_Error(
				'fdwb_form_expired',
				__( 'This form was open too long. Please send it again.', 'fdesign-withdrawal-button' )
			);
		}

		return true;
	}
}
