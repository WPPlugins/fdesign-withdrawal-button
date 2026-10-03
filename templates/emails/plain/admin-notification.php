<?php
/**
 * Merchant notification, plain text.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/plain/admin-notification.php
 *
 * @package FDesign_Withdrawal_Button
 * @var FDWB_Request  $request
 * @var WC_Order|null $order
 * @var string        $email_heading
 */

defined( 'ABSPATH' ) || exit;

// Defaults, so the template still renders if it is loaded without them.
// The names are fixed by wc_get_template()'s contract and cannot carry a
// prefix. They are not globals either: wc_get_template() extracts them
// inside a function, which the sniff cannot see from here.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$additional_content = isset( $additional_content ) ? $additional_content : '';
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

echo '= ' . esc_html( $email_heading ) . " =\n\n";

esc_html_e( 'A customer has declared a withdrawal.', 'fdesign-withdrawal-button' );
echo "\n\n";

/* translators: %s: reference code */
printf( esc_html__( 'Reference: %s', 'fdesign-withdrawal-button' ), esc_html( $request->reference ) );
echo "\n";

/* translators: %s: date and time */
printf( esc_html__( 'Received: %s', 'fdesign-withdrawal-button' ), esc_html( $request->get_received_local() ) );
echo "\n";

/* translators: 1: customer name, 2: email address */
printf( esc_html__( 'Customer: %1$s (%2$s)', 'fdesign-withdrawal-button' ), esc_html( $request->customer_name ), esc_html( $request->customer_email ) );
echo "\n";

printf(
	/* translators: %s: yes or no */
	esc_html__( 'Within window: %s', 'fdesign-withdrawal-button' ),
	$request->window_ok ? esc_html__( 'Yes', 'fdesign-withdrawal-button' ) : esc_html__( 'No', 'fdesign-withdrawal-button' )
);
echo "\n";

printf(
	/* translators: %s: verification state */
	esc_html__( 'Verification: %s', 'fdesign-withdrawal-button' ),
	$request->is_verified
		? esc_html__( 'Email verified', 'fdesign-withdrawal-button' )
		: esc_html__( 'Not verified, needs manual matching', 'fdesign-withdrawal-button' )
);
echo "\n";

if ( $request->items ) {
	echo "\n" . esc_html__( 'Items declared:', 'fdesign-withdrawal-button' ) . "\n";

	foreach ( $request->items as $fdwb_line ) {
		echo '- ' . esc_html( isset( $fdwb_line['name'] ) ? $fdwb_line['name'] : '' );
		echo esc_html( sprintf( ' x %d', isset( $fdwb_line['qty'] ) ? (int) $fdwb_line['qty'] : 0 ) ) . "\n";
	}
}

if ( '' !== $request->declaration ) {
	echo "\n" . esc_html__( 'Customer declaration:', 'fdesign-withdrawal-button' ) . "\n";
	echo esc_html( $request->declaration ) . "\n";
}

if ( $order instanceof WC_Order ) {
	echo "\n";
	/* translators: %s: order edit URL */
	printf( esc_html__( 'Open the order: %s', 'fdesign-withdrawal-button' ), esc_url_raw( $order->get_edit_order_url() ) );
	echo "\n";
	esc_html_e( 'Amounts and the refund itself are handled on the order screen. This request records the declaration only.', 'fdesign-withdrawal-button' );
	echo "\n";
}

if ( $additional_content ) {
	echo '
' . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . '
';
}
