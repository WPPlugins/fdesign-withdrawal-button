<?php
/**
 * Shortcodes and front-end output.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the shortcodes and the persistent footer link.
 */
class FDWB_Shortcodes {

	/**
	 * Whether the form shortcode ran on this request.
	 *
	 * @var bool
	 */
	private static $needs_assets = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'fdwb_form', array( __CLASS__, 'render_form' ) );
		add_shortcode( 'fdwb_button', array( __CLASS__, 'render_button' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_footer_link' ) );
	}

	/**
	 * Registers the stylesheet without enqueueing it.
	 *
	 * Enqueued only where something on the page needs it, so a shop does not
	 * carry the plugin's CSS on every request for the sake of one page.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style(
			'fdwb-frontend',
			FDWB_URL . 'assets/css/fdwb-frontend.css',
			array(),
			FDWB_VERSION
		);
	}

	/**
	 * Marks the stylesheet as needed and enqueues it.
	 *
	 * @return void
	 */
	private static function need_assets() {
		self::$needs_assets = true;

		wp_enqueue_style( 'fdwb-frontend' );
	}

	/**
	 * The label shown on the withdrawal button and link.
	 *
	 * Defaults to the wording the directive itself uses rather than something
	 * softer. "Cancel" is ambiguous - a customer reads it as cancelling an
	 * order that has not shipped - and a label nobody recognises as the
	 * withdrawal function does not discharge the obligation to provide one.
	 *
	 * @return string
	 */
	public static function get_label() {
		$label = trim( (string) get_option( 'fdwb_button_label', '' ) );

		if ( '' === $label ) {
			$label = __( 'Withdraw from contract', 'fdesign-withdrawal-button' );
		}

		return (string) apply_filters( 'fdwb_button_label', $label );
	}

	/**
	 * Complains if the form is rendering on a page the cache bypass did not
	 * recognise.
	 *
	 * `FDWB_Cache::maybe_bypass()` decides from `fdwb_form_page_id`. If that
	 * option points at a page that no longer exists, or the shortcode was moved
	 * to a different page, or a multilingual copy is not resolving, the bypass
	 * returns early and sends nothing. Every symptom of that is invisible: the
	 * page renders correctly, and is quietly cacheable by any proxy in front of
	 * it, with an access token in its URL.
	 *
	 * The shortcode is the one place that knows for certain this is the form,
	 * because it is the form. If it is running and the bypass is not, the two
	 * disagree, and that is worth saying out loud.
	 *
	 * Runs once per request, and only while a page is being served.
	 *
	 * @return void
	 */
	private static function warn_if_not_excluded() {
		static $warned = false;

		if ( $warned || is_admin() || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		// Not part of a page being served. WordPress chooses the template at
		// `template_redirect`, after the bypass has run on `wp`, so a render
		// before that is no page view: a WP-Cron or Action Scheduler job, a
		// sitemap or an index another plugin builds from the page's content,
		// XML-RPC. Nothing from it reaches a visitor as a page, so there are no
		// headers to protect, and logging it sent a merchant looking for a
		// widget that was not there. Checked before the flag below is set, so
		// an early render cannot hide a real placement later in the request.
		if ( ! did_action( 'template_redirect' ) ) {
			return;
		}

		$warned = true;

		if ( FDWB_Cache::was_applied() ) {
			return;
		}

		// Not a page view at all: the page's content served through the REST
		// API, which anyone can fetch, or a feed, WP-CLI, an AJAX call. None of
		// them reach `wp`, where the bypass runs, and none of them run the form
		// handler, so what renders is the empty start form - no order, no
		// session - and there is nothing to protect. Logging these reported
		// "page 0" once per crawler and sent the merchant to change a setting
		// that was already right.
		if ( wp_is_serving_rest_request() || wp_doing_ajax() || is_feed() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$form = (int) get_option( 'fdwb_form_page_id' );

		// A page view, but not of a single page: search results, an archive,
		// the blog index, a 404, with the shortcode in a widget, a template or
		// a post shown in full. No setting can fix that, so do not suggest one.
		// Decided by is_singular() rather than by the queried object's id: a
		// category, tag or author archive and the posts page each have an id of
		// their own, which the message below would report as the form's page.
		if ( ! is_singular() ) {
			wc_get_logger()->warning(
				sprintf(
					'The withdrawal form is rendering on %1$s, which is not a single page, most likely from a widget, '
						. 'a template or a post shown in full there, so no cache, referrer or noindex headers were sent. '
						. 'The Form page setting is not the cause. Keep the [fdwb_form] shortcode on the page that '
						. 'setting points at, page %2$d, and nowhere else.',
					self::view_name(),
					$form
				),
				array( 'source' => 'fdesign-withdrawal-button' )
			);

			return;
		}

		$page = (int) get_queried_object_id();

		wc_get_logger()->warning(
			sprintf(
				'The withdrawal form is rendering on page %d, but the cache bypass did not recognise this request, '
					. 'so no cache, referrer or noindex headers were sent and the page can be stored by a proxy or CDN. '
					. 'The Form page setting points at page %d. If those two numbers differ, that is the cause: set '
					. 'WooCommerce, Settings, Withdrawal, Form page to the page holding the [fdwb_form] shortcode.',
				$page,
				$form
			),
			array( 'source' => 'fdesign-withdrawal-button' )
		);
	}

	/**
	 * Names the kind of view the form is rendering on, for the placement warning.
	 *
	 * In English, like every log message here: the log is read by whoever
	 * looks after the shop, and support needs the same words on every site.
	 *
	 * @return string
	 */
	private static function view_name() {
		if ( is_search() ) {
			return 'search results';
		}

		if ( is_404() ) {
			return 'a 404 page';
		}

		if ( is_home() ) {
			return 'the blog index';
		}

		if ( is_archive() ) {
			return 'an archive';
		}

		return 'a view';
	}

	/**
	 * Renders the withdrawal form.
	 *
	 * Which step appears is decided by FDWB_Form_Handler, which has already run
	 * on `template_redirect` by the time any shortcode is parsed.
	 *
	 * @return string
	 */
	public static function render_form() {
		self::need_assets();
		self::warn_if_not_excluded();

		$state = FDWB_Form_Handler::get_state();

		switch ( $state['view'] ) {
			case FDWB_Form_Handler::VIEW_DONE:
				$template = 'form-done';
				break;

			case FDWB_Form_Handler::VIEW_FORM:
				$template = 'form-select';
				break;

			case FDWB_Form_Handler::VIEW_CONFIRM:
				$template = 'form-confirm';
				break;

			case FDWB_Form_Handler::VIEW_DECLARE:
				$template = 'form-declare';
				break;

			default:
				$template = 'form-lookup';
				break;
		}

		return FDWB_Template::get( $template, array( 'state' => $state ) );
	}

	/**
	 * Renders a link to the withdrawal form.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_button( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => '',
				'class' => '',
			),
			$atts,
			'fdwb_button'
		);

		$page_id = FDWB_Install::get_page_id();

		if ( ! $page_id ) {
			return '';
		}

		self::need_assets();

		$label = '' !== $atts['label'] ? $atts['label'] : self::get_label();

		return sprintf(
			'<a class="fdwb-button %1$s" href="%2$s">%3$s</a>',
			esc_attr( $atts['class'] ),
			esc_url( get_permalink( $page_id ) ),
			esc_html( $label )
		);
	}

	/**
	 * Prints the persistent withdrawal link in the footer.
	 *
	 * Article 11a requires the function to be permanently available, which in
	 * practice means reachable from every page. The link carries its own class
	 * so it can be told apart from ordinary footer links: sitting unmarked in a
	 * row of legal links has been held not to satisfy the requirement.
	 *
	 * @return void
	 */
	public static function render_footer_link() {
		if ( 'yes' !== get_option( 'fdwb_footer_link', 'yes' ) ) {
			return;
		}

		$page_id = FDWB_Install::get_page_id();

		if ( ! $page_id || is_page( $page_id ) ) {
			return;
		}

		// The stylesheet may not have been enqueued by a shortcode on this page.
		if ( ! self::$needs_assets ) {
			wp_enqueue_style( 'fdwb-frontend' );
		}

		printf(
			'<div class="fdwb-footer-link"><a href="%1$s">%2$s</a></div>',
			esc_url( get_permalink( $page_id ) ),
			esc_html( self::get_label() )
		);
	}
}
