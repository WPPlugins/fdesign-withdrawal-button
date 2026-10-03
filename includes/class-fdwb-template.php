<?php
/**
 * Template loading with theme overrides.
 *
 * Follows the WooCommerce convention: a theme may override any template by
 * copying it to `yourtheme/fdesign-withdrawal-button/<name>.php`. Shops running
 * a compliance form usually need to reword it for their own market, and a
 * template override survives plugin updates in a way that editing the plugin
 * does not.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds and renders front-end templates.
 */
class FDWB_Template {

	/**
	 * Directory a theme uses to override templates.
	 */
	const THEME_DIR = 'fdesign-withdrawal-button';

	/**
	 * Renders a template.
	 *
	 * @param string $name Template file name, without the .php extension.
	 * @param array  $args Variables made available to the template.
	 * @return void
	 */
	public static function render( $name, array $args = array() ) {
		$path = self::locate( $name );

		if ( ! $path ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables, matching the WooCommerce template API.
		extract( $args, EXTR_SKIP );

		include $path;
	}

	/**
	 * Returns a rendered template as a string.
	 *
	 * @param string $name Template file name, without the .php extension.
	 * @param array  $args Variables made available to the template.
	 * @return string
	 */
	public static function get( $name, array $args = array() ) {
		ob_start();
		self::render( $name, $args );

		return (string) ob_get_clean();
	}

	/**
	 * Cleans a template name one path segment at a time.
	 *
	 * `sanitize_file_name()` is for a file name, not a path: it strips the
	 * separator, so `admin/request-detail` came out as `adminrequest-detail`
	 * and matched nothing. Every nested template silently resolved to an empty
	 * string, `render()` returned without output, and the request detail screen
	 * - audit trail, accept and reject - was a blank page. The emails escaped
	 * it only because `WC_Email` uses WooCommerce's own loader.
	 *
	 * Sanitising each segment keeps the traversal protection that made
	 * `sanitize_file_name()` the right instinct: a segment of `..` or `.` is
	 * refused outright, and anything else loses the characters that could climb
	 * out of the directory.
	 *
	 * @param string $name Template name, possibly with directories.
	 * @return string Empty string when the name is unusable.
	 */
	private static function sanitize_path( $name ) {
		$segments = array_filter(
			explode( '/', str_replace( '\\', '/', (string) $name ) ),
			static function ( $segment ) {
				return '' !== $segment;
			}
		);
		$clean    = array();

		foreach ( $segments as $segment ) {
			if ( '.' === $segment || '..' === $segment ) {
				return '';
			}

			$segment = sanitize_file_name( $segment );

			if ( '' === $segment ) {
				return '';
			}

			$clean[] = $segment;
		}

		return $clean ? implode( '/', $clean ) : '';
	}

	/**
	 * Resolves a template name to a readable path.
	 *
	 * @param string $name Template file name, without the .php extension.
	 * @return string Empty string when nothing matches.
	 */
	public static function locate( $name ) {
		$name = self::sanitize_path( $name );

		if ( '' === $name ) {
			return '';
		}

		$file = $name . '.php';

		$override = locate_template(
			array(
				trailingslashit( self::THEME_DIR ) . $file,
			)
		);

		if ( $override ) {
			return $override;
		}

		$fallback = FDWB_PATH . 'templates/' . $file;

		/**
		 * Filters the resolved template path.
		 *
		 * @param string $fallback Path to the plugin's own template.
		 * @param string $name     Template name.
		 */
		$path = (string) apply_filters( 'fdwb_template_path', $fallback, $name );

		return is_readable( $path ) ? $path : '';
	}

	/**
	 * The URL every form posts back to.
	 *
	 * Always the configured form page, never the current URL. A visitor who
	 * arrived from an emailed link is sitting on a URL containing their raw
	 * access token; posting back to it would write that token into browser
	 * history, into the Referer header sent to any third-party asset on the
	 * page, and into the server access log.
	 *
	 * @return string
	 */
	public static function form_action() {
		$page_id = FDWB_Install::get_page_id();

		return $page_id ? (string) get_permalink( $page_id ) : home_url( '/' );
	}

	/**
	 * Outputs the hidden fields every public form carries.
	 *
	 * Kept in one place so a new form cannot be added without them. The
	 * honeypot is hidden by stylesheet class rather than an inline style: the
	 * plugin directory disallows inline styles, and a bot filtering on
	 * `style="display:none"` walks straight past a field hidden this way.
	 *
	 * @param string $action  Value for the action field.
	 * @param string $session Session token, where one applies.
	 * @return void
	 */
	public static function hidden_fields( $action, $session = '' ) {
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( FDWB_Form_Handler::ACTION_FIELD ),
			esc_attr( $action )
		);

		// One nonce per action, emitted here so that no form can be written without
		// one: every form the plugin renders goes through this method, and
		// FDWB_Form_Handler::handle() verifies it before dispatching to any branch.
		// Printed by hand rather than with wp_nonce_field(), because the lookup
		// page carries two forms and wp_nonce_field() would give both the same id.
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( FDWB_Form_Handler::NONCE_FIELD ),
			esc_attr( wp_create_nonce( 'fdwb_' . $action ) )
		);

		printf(
			'<input type="hidden" name="fdwb_rendered_at" value="%s" />',
			esc_attr( FDWB_Rate_Limit::stamp() )
		);

		if ( '' !== $session ) {
			printf(
				'<input type="hidden" name="%1$s" value="%2$s" />',
				esc_attr( FDWB_Form_Handler::SESSION_FIELD ),
				esc_attr( $session )
			);
		}

		?>
		<div class="fdwb-hp" aria-hidden="true">
			<label for="fdwb-website"><?php esc_html_e( 'Leave this field empty', 'fdesign-withdrawal-button' ); ?></label>
			<input type="text" id="fdwb-website" name="fdwb_website" value="" tabindex="-1" autocomplete="off" />
		</div>
		<?php
	}

	/**
	 * Outputs an error notice.
	 *
	 * @param WP_Error|null $error Error to display.
	 * @return void
	 */
	public static function error_notice( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}

		?>
		<div class="fdwb-notice fdwb-notice--error" role="alert">
			<?php echo esc_html( $error->get_error_message() ); ?>
		</div>
		<?php
	}

	/**
	 * Outputs an informational notice.
	 *
	 * @param string $message Message to display.
	 * @return void
	 */
	public static function info_notice( $message ) {
		if ( '' === $message ) {
			return;
		}

		?>
		<div class="fdwb-notice fdwb-notice--info" role="status">
			<?php echo esc_html( $message ); ?>
		</div>
		<?php
	}
}
