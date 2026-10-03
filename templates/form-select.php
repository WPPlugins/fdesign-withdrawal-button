<?php
/**
 * Step one: choosing what to withdraw.
 *
 * Reached only with a session token, so the order shown here belongs to
 * whoever opened the emailed link or is signed in as its customer.
 *
 * Quantities are re-checked on submission. What this template renders is a
 * convenience; the server decides what is actually withdrawable.
 *
 * Override: yourtheme/fdesign-withdrawal-button/form-select.php
 *
 * @package FDesign_Withdrawal_Button
 * @var array $state Current form state.
 */

defined( 'ABSPATH' ) || exit;

$fdwb_order     = $state['order'];
$fdwb_remaining = FDWB_Eligibility::get_remaining_quantities( $fdwb_order );
$fdwb_partial   = 'yes' === get_option( 'fdwb_allow_partial', 'yes' );
$fdwb_days      = FDWB_Eligibility::get_days_remaining( $fdwb_order );
?>

<div class="fdwb-wrap">

	<?php FDWB_Template::error_notice( $state['error'] ); ?>

	<form class="fdwb-form" method="post" action="<?php echo esc_url( FDWB_Template::form_action() ); ?>">
		<?php FDWB_Template::hidden_fields( 'prepare', $state['session'] ); ?>

		<p class="fdwb-order-meta">
			<?php
			printf(
				/* translators: %s: order number */
				esc_html__( 'Order %s', 'fdesign-withdrawal-button' ),
				'<strong>' . esc_html( $fdwb_order->get_order_number() ) . '</strong>'
			);
			?>
			<?php if ( $fdwb_days > 0 ) : ?>
				<span class="fdwb-days">
					<?php
					printf(
						/* translators: %d: number of days */
						esc_html( _n( '%d day left to withdraw', '%d days left to withdraw', $fdwb_days, 'fdesign-withdrawal-button' ) ),
						(int) $fdwb_days
					);
					?>
				</span>
			<?php endif; ?>
		</p>

		<fieldset class="fdwb-items">
			<legend>
				<?php
				$fdwb_legend = $fdwb_partial
					? __( 'Choose what you are withdrawing', 'fdesign-withdrawal-button' )
					: __( 'You are withdrawing from the following', 'fdesign-withdrawal-button' );

				echo esc_html( $fdwb_legend );
				?>
			</legend>

			<?php foreach ( $fdwb_remaining as $fdwb_item_id => $fdwb_max ) : ?>
				<?php
				if ( $fdwb_max < 1 ) {
					continue;
				}

				$fdwb_item = $fdwb_order->get_item( $fdwb_item_id );

				if ( ! $fdwb_item ) {
					continue;
				}
				?>
				<div class="fdwb-item">
					<span class="fdwb-item__name"><?php echo esc_html( $fdwb_item->get_name() ); ?></span>

					<input type="hidden" name="fdwb_products[<?php echo esc_attr( (string) $fdwb_item_id ); ?>]"
						value="<?php echo esc_attr( (string) $fdwb_item->get_product_id() ); ?>" />

					<?php if ( $fdwb_partial ) : ?>
						<span class="fdwb-item__qty">
							<label for="fdwb-qty-<?php echo esc_attr( (string) $fdwb_item_id ); ?>">
								<?php esc_html_e( 'Quantity', 'fdesign-withdrawal-button' ); ?>
							</label>
							<input type="number"
								id="fdwb-qty-<?php echo esc_attr( (string) $fdwb_item_id ); ?>"
								name="fdwb_items[<?php echo esc_attr( (string) $fdwb_item_id ); ?>]"
								value="0" min="0" max="<?php echo esc_attr( (string) $fdwb_max ); ?>"
								inputmode="numeric" />
							<span class="fdwb-help">
								<?php
								printf(
									/* translators: %d: maximum quantity */
									esc_html__( 'of %d', 'fdesign-withdrawal-button' ),
									(int) $fdwb_max
								);
								?>
							</span>
						</span>
					<?php else : ?>
						<span class="fdwb-item__qty">
							<?php echo esc_html( sprintf( '× %d', (int) $fdwb_max ) ); ?>
						</span>
						<input type="hidden" name="fdwb_items[<?php echo esc_attr( (string) $fdwb_item_id ); ?>]"
							value="<?php echo esc_attr( (string) $fdwb_max ); ?>" />
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</fieldset>

		<p class="fdwb-field">
			<label for="fdwb-name"><?php esc_html_e( 'Your name', 'fdesign-withdrawal-button' ); ?></label>
			<input type="text" id="fdwb-name" name="fdwb_name" autocomplete="name"
				value="<?php echo esc_attr( $fdwb_order->get_formatted_billing_full_name() ); ?>" />
		</p>

		<p class="fdwb-field">
			<label for="fdwb-reason">
				<?php esc_html_e( 'Reason (optional)', 'fdesign-withdrawal-button' ); ?>
			</label>
			<textarea id="fdwb-reason" name="fdwb_reason" rows="3" aria-describedby="fdwb-reason-help"></textarea>
			<span id="fdwb-reason-help" class="fdwb-help">
				<?php esc_html_e( 'You do not have to give a reason. It only helps us improve.', 'fdesign-withdrawal-button' ); ?>
			</span>
		</p>

		<p class="fdwb-actions">
			<button type="submit" class="fdwb-button">
				<?php esc_html_e( 'Continue', 'fdesign-withdrawal-button' ); ?>
			</button>
		</p>
	</form>

</div>
