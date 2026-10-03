<?php
/**
 * Keeping the withdrawal form out of the page cache.
 *
 * The form has to work without a login, which means every visitor is served the
 * same URL and a full-page cache will happily hand them somebody else's copy of
 * it. That copy carries a stale rendered-at timestamp and, worse, a session
 * token issued to a different person. The customer sees "your session has
 * expired" and cannot withdraw.
 *
 * The exclusion is scoped to the withdrawal page alone. Defining DONOTCACHEPAGE
 * site-wide is a well-known way to silently disable caching for a whole shop,
 * and support forums are full of plugins that have done exactly that.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signals caching layers to leave the withdrawal page alone.
 */
class FDWB_Cache {

	/**
	 * Registers hooks.
	 *
	 * Runs on `wp`, which is late enough for is_page() to answer and early
	 * enough that caching plugins have not yet decided what to store.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp', array( __CLASS__, 'maybe_bypass' ), 1 );
	}

	/**
	 * Applies the bypass when the current request is the withdrawal form.
	 *
	 * @return void
	 */
	/**
	 * Whether the bypass actually ran for this request.
	 *
	 * @var bool
	 */
	private static $applied = false;

	/**
	 * Whether the bypass ran, for the shortcode to check against itself.
	 *
	 * @return bool
	 */
	public static function was_applied() {
		return self::$applied;
	}

	public static function maybe_bypass() {
		if ( is_admin() || ! self::is_form_request() ) {
			return;
		}

		self::$applied = true;

		// The de facto standard, honoured by WP Rocket, W3 Total Cache,
		// WP Super Cache, LiteSpeed Cache and WP Fastest Cache.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		// Object and database caches, for layers that read these separately.
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true );
		}

		if ( ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true );
		}

		// HTTP level, which is what a reverse proxy or CDN in front of the site
		// reads. A shop running Cloudflare with "cache everything" never sees
		// the constants above.
		$file = '';
		$line = 0;

		if ( headers_sent( $file, $line ) ) {
			// Every protection below this point is an HTTP header, so once
			// something else has started the response body they are all lost at
			// once - the cache exclusion, the referrer policy and the noindex.
			// Silently. The page then looks fine and is quietly cacheable, with
			// a token in its URL that leaks to every third-party asset.
			//
			// PHP knows which file began the output, so say so. Without that
			// the shop owner is left bisecting plugins; with it the answer is
			// usually a stray blank line after a closing tag, a maintenance
			// mode plugin, or a warning being printed rather than logged.
			self::log_headers_sent( $file, $line );
		} else {
			nocache_headers();

			// The access link carries its token in the query string, so the
			// full URL is the credential. Every third-party asset the page
			// loads - a font, an analytics tag, a chat widget - would otherwise
			// receive that URL in the Referer header and hand somebody else a
			// working link to another customer's order. A theme with a dozen
			// external assets leaks it a dozen times.
			header( 'Referrer-Policy: no-referrer' );

			// And it should never end up in an index.
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}

		/**
		 * Fires when the withdrawal page is excluded from caching.
		 *
		 * Somewhere for a host-specific or CDN-specific rule to hook onto.
		 */
		do_action( 'fdwb_cache_bypassed' );
	}

	/**
	 * Records that the headers could not be sent, and who got there first.
	 *
	 * Goes to WooCommerce, Status, Logs, because that is somewhere a shop owner
	 * actually looks. The constants above still take effect, so page caching
	 * plugins running inside WordPress are unaffected; what is lost is
	 * everything a reverse proxy or CDN reads, which is the layer this page most
	 * needs to be excluded from.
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
				'Withdrawal page cache headers could not be sent: output already started at %s:%d. '
					. 'The page is now cacheable by any reverse proxy or CDN in front of the site, '
					. 'and the referrer policy that keeps access tokens out of the Referer header is missing.',
				$file ? $file : 'an unknown location',
				(int) $line
			),
			array( 'source' => 'fdesign-withdrawal-button' )
		);
	}

	/**
	 * Whether this request should skip the cache.
	 *
	 * Covers the configured form page and any request carrying an access token,
	 * since a tokenised URL is unique to one customer and must never be stored.
	 *
	 * @return bool
	 */
	public static function is_form_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check only; the token is validated elsewhere.
		if ( isset( $_GET[ FDWB_Verification::QUERY_ARG ] ) ) {
			return true;
		}

		// Both ids, because they can differ. On a multilingual shop the visitor
		// may be on a translated copy of the page, and a translated copy that
		// is not recognised here is a translated copy that gets cached - which
		// would hand one customer another customer's session. Getting this
		// wrong is a leak, not a cosmetic problem, so check the original and
		// the current language's page alike.
		$page_ids = array_filter(
			array_unique(
				array(
					(int) get_option( 'fdwb_form_page_id' ),
					FDWB_Install::get_page_id(),
				)
			)
		);

		if ( $page_ids && function_exists( 'is_page' ) && is_page( $page_ids ) ) {
			return true;
		}

		return (bool) apply_filters( 'fdwb_is_form_request', false );
	}
}
