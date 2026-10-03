<?php
/**
 * Withdrawal not accepted, HTML.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/rejected.php
 *
 * @package FDesign_Withdrawal_Button
 * @var FDWB_Request  $request
 * @var WC_Order|null $order
 * @var string        $email_heading
 * @var WC_Email      $email
 * @var string        $closing
 * @var string        $additional_content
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

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p>
	<?php
	/* translators: %s: customer name */
	printf( esc_html__( 'Hello %s,', 'fdesign-withdrawal-button' ), esc_html( $request->customer_name ) );
	?>
</p>

<p><?php esc_html_e( 'We have looked at the withdrawal you declared, and we are not able to accept it.', 'fdesign-withdrawal-button' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5;">
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Reference', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td"><?php echo esc_html( $request->reference ); ?></td>
	</tr>
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Declared', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td"><?php echo esc_html( $request->get_received_local() ); ?></td>
	</tr>
	<?php if ( $order instanceof WC_Order ) : ?>
		<tr>
			<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Order', 'fdesign-withdrawal-button' ); ?></th>
			<td class="td"><?php echo esc_html( $order->get_order_number() ); ?></td>
		</tr>
	<?php endif; ?>
</table>

<?php if ( $request->items ) : ?>
	<h2><?php esc_html_e( 'What you withdrew from', 'fdesign-withdrawal-button' ); ?></h2>

	<table class="td" cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5;">
		<?php foreach ( $request->items as $fdwb_line ) : ?>
			<tr>
				<td class="td"><?php echo esc_html( isset( $fdwb_line['name'] ) ? $fdwb_line['name'] : '' ); ?></td>
				<td class="td" style="text-align:right;white-space:nowrap;width:1%;">
					<?php echo esc_html( sprintf( '× %d', isset( $fdwb_line['qty'] ) ? (int) $fdwb_line['qty'] : 0 ) ); ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
<?php endif; ?>
<?php if ( '' !== $request->decision_note ) : ?>
	<h2><?php esc_html_e( 'Why', 'fdesign-withdrawal-button' ); ?></h2>
	<p><?php echo nl2br( esc_html( $request->decision_note ) ); ?></p>
<?php endif; ?>

<div style="padding:12px;border-left:4px solid #8f3315;background:#faf0ec;">
	<?php echo wp_kses_post( wpautop( wptexturize( $closing ) ) ); ?>
</div>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
