<?php
/**
 * Guest access link, plain text.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/plain/access-link.php
 *
 * @package FDesign_Withdrawal_Button
 * @var WC_Order $order
 * @var string   $access_url
 * @var int      $valid_minutes
 * @var string   $email_heading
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

echo '= ' . esc_html( $email_heading ) . " =\n\n";

/* translators: %s: order number */
printf( esc_html__( 'You asked to withdraw from order %s.', 'fdesign-withdrawal-button' ), esc_html( $order_number ) );
echo "\n\n";

esc_html_e( 'Open this link to choose what you are withdrawing and confirm:', 'fdesign-withdrawal-button' );
echo "\n";
echo esc_url_raw( $access_url ) . "\n\n";

printf(
	/* translators: %d: number of minutes */
	esc_html( _n( 'This link works for %d minute.', 'This link works for %d minutes.', $valid_minutes, 'fdesign-withdrawal-button' ) ),
	(int) $valid_minutes
);
echo ' ';
esc_html_e( 'If it has expired, request a new one from the withdrawal page.', 'fdesign-withdrawal-button' );
echo "\n\n";

esc_html_e( 'If you did not ask for this, you can ignore this email. Nothing has been withdrawn and nothing will change.', 'fdesign-withdrawal-button' );
echo "\n";

if ( $additional_content ) {
	echo '
' . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . '
';
}
