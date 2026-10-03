<?php
/**
 * Acknowledgement of receipt, plain text.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/plain/receipt.php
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
$closing            = isset( $closing ) ? $closing : '';
$additional_content = isset( $additional_content ) ? $additional_content : '';
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

echo '= ' . esc_html( $email_heading ) . " =\n\n";

/* translators: %s: customer name */
printf( esc_html__( 'Hello %s,', 'fdesign-withdrawal-button' ), esc_html( $request->customer_name ) );
echo "\n\n";

esc_html_e( 'We confirm that we have received your declaration of withdrawal from the contract.', 'fdesign-withdrawal-button' );
echo "\n\n";

/* translators: %s: date and time */
printf( esc_html__( 'Received on: %s', 'fdesign-withdrawal-button' ), esc_html( $request->get_received_local() ) );
echo "\n";

/* translators: %s: reference code */
printf( esc_html__( 'Reference: %s', 'fdesign-withdrawal-button' ), esc_html( $request->reference ) );
echo "\n";

if ( $order instanceof WC_Order ) {
	/* translators: %s: order number */
	printf( esc_html__( 'Order: %s', 'fdesign-withdrawal-button' ), esc_html( $order->get_order_number() ) );
	echo "\n";
}

/* translators: %s: customer name */
printf( esc_html__( 'Name: %s', 'fdesign-withdrawal-button' ), esc_html( $request->customer_name ) );
echo "\n";

/* translators: %s: email address */
printf( esc_html__( 'Email: %s', 'fdesign-withdrawal-button' ), esc_html( $request->customer_email ) );
echo "\n";

if ( $request->items ) {
	echo "\n" . esc_html__( 'What you declared:', 'fdesign-withdrawal-button' ) . "\n";

	foreach ( $request->items as $fdwb_line ) {
		echo '- ' . esc_html( isset( $fdwb_line['name'] ) ? $fdwb_line['name'] : '' );
		echo esc_html( sprintf( ' x %d', isset( $fdwb_line['qty'] ) ? (int) $fdwb_line['qty'] : 0 ) ) . "\n";
	}
}

if ( '' !== $request->declaration ) {
	echo "\n" . esc_html__( 'Your declaration:', 'fdesign-withdrawal-button' ) . "\n";
	echo esc_html( $request->declaration ) . "\n";
}

if ( '' !== $request->reason ) {
	echo "\n" . esc_html__( 'Reason you gave:', 'fdesign-withdrawal-button' ) . "\n";
	echo esc_html( $request->reason ) . "\n";
}

echo "\n----------------------------------------\n\n";

echo esc_html( wp_strip_all_tags( wptexturize( $closing ) ) );
echo "\n\n";

/* translators: %s: integrity hash */
printf( esc_html__( 'Integrity code: %s', 'fdesign-withdrawal-button' ), esc_html( substr( $request->receipt_hash, 0, 32 ) ) );
echo "\n";

esc_html_e( 'Keep this email. It records the exact time we received your declaration.', 'fdesign-withdrawal-button' );
echo "\n";

if ( $additional_content ) {
	echo '
' . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . '
';
}
