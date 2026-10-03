<?php
/**
 * Step zero: identifying the order.
 *
 * A signed-in customer never sees this - they reach the form from their
 * account. This is the guest route, and it deliberately confirms nothing: the
 * same message appears whether or not the details matched.
 *
 * The fallback declaration sits below in a disclosure element rather than on
 * a separate page. The right to withdraw cannot depend on receiving an email,
 * so the alternative has to be visible here, not hidden behind a support
 * request - but it should not be the obvious first choice either.
 *
 * Override: yourtheme/fdesign-withdrawal-button/form-lookup.php
 *
 * @package FDesign_Withdrawal_Button
 * @var array $state Current form state.
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="fdwb-wrap">

	<?php
	FDWB_Template::error_notice( $state['error'] );
	FDWB_Template::info_notice( $state['notice'] );
	?>

	<form class="fdwb-form" method="post" action="<?php echo esc_url( FDWB_Template::form_action() ); ?>">
		<?php FDWB_Template::hidden_fields( 'request_link' ); ?>

		<p class="fdwb-intro">
			<?php esc_html_e( 'Enter your order number and the email address you used for the order. We will send you a link to continue.', 'fdesign-withdrawal-button' ); ?>
		</p>

		<p class="fdwb-field">
			<label for="fdwb-order-number"><?php esc_html_e( 'Order number', 'fdesign-withdrawal-button' ); ?></label>
			<input type="text" id="fdwb-order-number" name="fdwb_order_number" required maxlength="40" autocomplete="off" />
		</p>

		<p class="fdwb-field">
			<label for="fdwb-email"><?php esc_html_e( 'Email address', 'fdesign-withdrawal-button' ); ?></label>
			<input type="email" id="fdwb-email" name="fdwb_email" required autocomplete="email" />
		</p>

		<p class="fdwb-actions">
			<button type="submit" class="fdwb-button">
				<?php esc_html_e( 'Send me a link', 'fdesign-withdrawal-button' ); ?>
			</button>
		</p>
	</form>

	<details class="fdwb-fallback">
		<summary><?php esc_html_e( 'I cannot use the link — let me declare my withdrawal here', 'fdesign-withdrawal-button' ); ?></summary>

		<form class="fdwb-form" method="post" action="<?php echo esc_url( FDWB_Template::form_action() ); ?>">
			<?php FDWB_Template::hidden_fields( 'declare' ); ?>

			<p class="fdwb-intro">
				<?php esc_html_e( 'Your declaration is recorded either way. We will match it to your order by hand and confirm by email.', 'fdesign-withdrawal-button' ); ?>
			</p>

			<p class="fdwb-field">
				<label for="fdwb-declare-name"><?php esc_html_e( 'Your name', 'fdesign-withdrawal-button' ); ?></label>
				<input type="text" id="fdwb-declare-name" name="fdwb_name" required autocomplete="name" />
			</p>

			<p class="fdwb-field">
				<label for="fdwb-declare-email"><?php esc_html_e( 'Email address we can reply to', 'fdesign-withdrawal-button' ); ?></label>
				<input type="email" id="fdwb-declare-email" name="fdwb_email" required autocomplete="email" />
			</p>

			<p class="fdwb-field">
				<label for="fdwb-declaration"><?php esc_html_e( 'Which order are you withdrawing from?', 'fdesign-withdrawal-button' ); ?></label>
				<textarea id="fdwb-declaration" name="fdwb_declaration" rows="4" required
					aria-describedby="fdwb-declaration-help"></textarea>
				<span id="fdwb-declaration-help" class="fdwb-help">
					<?php esc_html_e( 'Anything that helps us find it: order number, order date, what you bought, the address it went to.', 'fdesign-withdrawal-button' ); ?>
				</span>
			</p>

			<p class="fdwb-actions">
				<button type="submit" class="fdwb-button">
					<?php esc_html_e( 'Submit declaration', 'fdesign-withdrawal-button' ); ?>
				</button>
			</p>
		</form>
	</details>

</div>
