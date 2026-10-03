<?php
/**
 * Merchant notification, HTML.
 *
 * Override: yourtheme/fdesign-withdrawal-button/emails/admin-notification.php
 *
 * @package FDesign_Withdrawal_Button
 * @var FDWB_Request  $request
 * @var WC_Order|null $order
 * @var string        $email_heading
 * @var WC_Email      $email
 * @var string        $additional_content
 */

defined( 'ABSPATH' ) || exit;

// Defaults, so the template still renders if it is loaded without them.
// The names are fixed by wc_get_template()'s contract and cannot carry a
// prefix. They are not globals either: wc_get_template() extracts them
// inside a function, which the sniff cannot see from here.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$additional_content = isset( $additional_content ) ? $additional_content : '';
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p><?php esc_html_e( 'A customer has declared a withdrawal.', 'fdesign-withdrawal-button' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5;">
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Reference', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td"><?php echo esc_html( $request->reference ); ?></td>
	</tr>
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Received', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td"><?php echo esc_html( $request->get_received_local() ); ?></td>
	</tr>
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Customer', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td">
			<?php echo esc_html( $request->customer_name ); ?><br />
			<?php echo esc_html( $request->customer_email ); ?>
		</td>
	</tr>
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Within window', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td">
			<?php
			echo $request->window_ok
				? esc_html__( 'Yes', 'fdesign-withdrawal-button' )
				: esc_html__( 'No', 'fdesign-withdrawal-button' );
			?>
		</td>
	</tr>
	<tr>
		<th class="td" scope="row" style="text-align:left;"><?php esc_html_e( 'Verified', 'fdesign-withdrawal-button' ); ?></th>
		<td class="td">
			<?php
			echo $request->is_verified
				? esc_html__( 'Email verified', 'fdesign-withdrawal-button' )
				: esc_html__( 'Not verified — needs manual matching', 'fdesign-withdrawal-button' );
			?>
		</td>
	</tr>
</table>

<?php if ( $request->items ) : ?>
	<h2><?php esc_html_e( 'Items declared', 'fdesign-withdrawal-button' ); ?></h2>

	<table class="td" cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5;">
		<?php foreach ( $request->items as $fdwb_line ) : ?>
			<tr>
				<td class="td"><?php echo esc_html( isset( $fdwb_line['name'] ) ? $fdwb_line['name'] : '' ); ?></td>
				<td class="td" style="text-align:right;">
					<?php echo esc_html( sprintf( '× %d', isset( $fdwb_line['qty'] ) ? (int) $fdwb_line['qty'] : 0 ) ); ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
<?php endif; ?>

<?php if ( '' !== $request->declaration ) : ?>
	<h2><?php esc_html_e( 'Customer declaration', 'fdesign-withdrawal-button' ); ?></h2>
	<p><?php echo nl2br( esc_html( $request->declaration ) ); ?></p>
<?php endif; ?>

<?php if ( $order instanceof WC_Order ) : ?>
	<p>
		<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">
			<?php
			printf(
				/* translators: %s: order number */
				esc_html__( 'Open order %s', 'fdesign-withdrawal-button' ),
				esc_html( $order->get_order_number() )
			);
			?>
		</a>
		<br />
		<span style="font-size:12px;color:#6b7280;">
			<?php esc_html_e( 'Amounts and the refund itself are handled on the order screen. This request records the declaration only.', 'fdesign-withdrawal-button' ); ?>
		</span>
	</p>
<?php endif; ?>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
