<?php
/**
 * Step two: the confirmation the directive requires.
 *
 * Article 11a is explicit that clicking the withdrawal button must not itself
 * send the declaration - there has to be a separate, deliberate confirmation.
 * This page is that step, so it must restate what is about to be declared and
 * carry no other call to action.
 *
 * Override: yourtheme/fdesign-withdrawal-button/form-confirm.php
 *
 * @package FDesign_Withdrawal_Button
 * @var array $state Current form state.
 */

defined( 'ABSPATH' ) || exit;

$fdwb_order = $state['order'];
?>

<div class="fdwb-wrap">

	<?php FDWB_Template::error_notice( $state['error'] ); ?>

	<form class="fdwb-form" method="post" action="<?php echo esc_url( FDWB_Template::form_action() ); ?>">
		<?php FDWB_Template::hidden_fields( 'confirm', $state['session'] ); ?>

		<h2 class="fdwb-heading"><?php esc_html_e( 'Please confirm your withdrawal', 'fdesign-withdrawal-button' ); ?></h2>

		<p class="fdwb-order-meta">
			<?php
			printf(
				/* translators: %s: order number */
				esc_html__( 'Order %s', 'fdesign-withdrawal-button' ),
				'<strong>' . esc_html( $fdwb_order->get_order_number() ) . '</strong>'
			);
			?>
		</p>

		<ul class="fdwb-summary">
			<?php foreach ( $state['selection'] as $fdwb_line ) : ?>
				<li>
					<span class="fdwb-summary__name"><?php echo esc_html( $fdwb_line['name'] ); ?></span>
					<span class="fdwb-summary__qty"><?php echo esc_html( sprintf( '× %d', (int) $fdwb_line['qty'] ) ); ?></span>
				</li>

				<input type="hidden" name="fdwb_items[<?php echo esc_attr( (string) $fdwb_line['item_id'] ); ?>]"
					value="<?php echo esc_attr( (string) $fdwb_line['qty'] ); ?>" />
				<input type="hidden" name="fdwb_products[<?php echo esc_attr( (string) $fdwb_line['item_id'] ); ?>]"
					value="<?php echo esc_attr( (string) $fdwb_line['product_id'] ); ?>" />
			<?php endforeach; ?>
		</ul>

		<?php
		$fdwb_name   = isset( $_POST['fdwb_name'] ) ? sanitize_text_field( wp_unslash( $_POST['fdwb_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shown only after FDWB_Form_Handler::handle() verified this request's nonce; redisplays the customer's own input.
		$fdwb_reason = isset( $_POST['fdwb_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['fdwb_reason'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shown only after FDWB_Form_Handler::handle() verified this request's nonce; redisplays the customer's own input.
		?>
		<input type="hidden" name="fdwb_name" value="<?php echo esc_attr( $fdwb_name ); ?>" />
		<input type="hidden" name="fdwb_reason" value="<?php echo esc_attr( $fdwb_reason ); ?>" />

		<?php if ( '' !== $fdwb_name ) : ?>
			<p class="fdwb-order-meta">
				<?php
				printf(
					/* translators: %s: customer name */
					esc_html__( 'Declared by %s', 'fdesign-withdrawal-button' ),
					esc_html( $fdwb_name )
				);
				?>
			</p>
		<?php endif; ?>

		<p class="fdwb-legal">
			<?php esc_html_e( 'Submitting this declares your withdrawal from the contract for the items listed above. You will receive an acknowledgement by email with the date and time we received it.', 'fdesign-withdrawal-button' ); ?>
		</p>

		<p class="fdwb-actions">
			<button type="submit" class="fdwb-button fdwb-button--primary">
				<?php esc_html_e( 'Confirm withdrawal', 'fdesign-withdrawal-button' ); ?>
			</button>
		</p>
	</form>

</div>
