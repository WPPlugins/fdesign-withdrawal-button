<?php
/**
 * Withdrawal not accepted, plain text.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/plain/rejected.php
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

esc_html_e( 'We have looked at the withdrawal you declared, and we are not able to accept it.', 'fdesign-withdrawal-button' );
echo "\n\n";

/* translators: %s: reference code */
printf( esc_html__( 'Reference: %s', 'fdesign-withdrawal-button' ), esc_html( $request->reference ) );
echo "\n";

/* translators: %s: date and time */
printf( esc_html__( 'Declared: %s', 'fdesign-withdrawal-button' ), esc_html( $request->get_received_local() ) );
echo "\n";

if ( $order instanceof WC_Order ) {
	/* translators: %s: order number */
	printf( esc_html__( 'Order: %s', 'fdesign-withdrawal-button' ), esc_html( $order->get_order_number() ) );
	echo "\n";
}

if ( $request->items ) {
	echo '
' . esc_html__( 'What you withdrew from', 'fdesign-withdrawal-button' ) . '
';

	foreach ( $request->items as $fdwb_line ) {
		echo '- ' . esc_html( isset( $fdwb_line['name'] ) ? $fdwb_line['name'] : '' )
			. esc_html( sprintf( ' x %d', isset( $fdwb_line['qty'] ) ? (int) $fdwb_line['qty'] : 0 ) ) . '
';
	}
}

if ( '' !== $request->decision_note ) {
	echo "\n" . esc_html__( 'Why', 'fdesign-withdrawal-button' ) . "\n";
	echo esc_html( $request->decision_note ) . "\n";
}

echo "\n";
echo esc_html( wp_strip_all_tags( wptexturize( $closing ) ) );
echo "\n";

if ( $additional_content ) {
	echo '
' . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . '
';
}
