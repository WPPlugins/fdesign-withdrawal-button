<?php
/**
 * Guest access link, HTML.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/access-link.php
 *
 * @package FDesign_Withdrawal_Button
 * @var WC_Order $order
 * @var string   $access_url
 * @var int      $valid_minutes
 * @var string   $email_heading
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

// Defaults, so the template still renders if it is loaded without them.
// The names are fixed by wc_get_template()'s contract and cannot carry a
// prefix. They are not globals either: wc_get_template() extracts them
// inside a function, which the sniff cannot see from here.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$additional_content = isset( $additional_content ) ? $additional_content : '';
$order_number       = isset( $order_number ) ? $order_number : '';
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p>
	<?php
	printf(
		/* translators: %s: order number */
		esc_html__( 'You asked to withdraw from order %s. Follow the link below to choose what you are withdrawing and confirm.', 'fdesign-withdrawal-button' ),
		'<strong>' . esc_html( $order_number ) . '</strong>'
	);
	?>
</p>

<p>
	<a href="<?php echo esc_url( $access_url ); ?>" style="display:inline-block;padding:12px 20px;background:#1f2937;color:#ffffff;text-decoration:none;border-radius:4px;">
		<?php esc_html_e( 'Continue your withdrawal', 'fdesign-withdrawal-button' ); ?>
	</a>
</p>

<p style="font-size:13px;color:#6b7280;">
	<?php
	printf(
		/* translators: %d: number of minutes */
		esc_html( _n( 'This link works for %d minute.', 'This link works for %d minutes.', $valid_minutes, 'fdesign-withdrawal-button' ) ),
		(int) $valid_minutes
	);
	?>
	<?php esc_html_e( 'If it has expired, request a new one from the withdrawal page.', 'fdesign-withdrawal-button' ); ?>
</p>

<p style="font-size:13px;color:#6b7280;">
	<?php esc_html_e( 'If you did not ask for this, you can ignore this email. Nothing has been withdrawn and nothing will change.', 'fdesign-withdrawal-button' ); ?>
</p>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
