<?php
/**
 * The page shown after a declaration has been stored.
 *
 * Carries no order details and no reference. Anyone can reach this URL, and
 * the customer already has the particulars in the acknowledgement email, where
 * they are behind the inbox that identified them in the first place.
 *
 * Override: yourtheme/fdesign-withdrawal-button/form-done.php
 *
 * @package FDesign_Withdrawal_Button
 * @var array $state Current form state.
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="fdwb-wrap">
	<div class="fdwb-notice fdwb-notice--success" role="status">
		<h2 class="fdwb-heading"><?php esc_html_e( 'We have received your withdrawal', 'fdesign-withdrawal-button' ); ?></h2>

		<p>
			<?php esc_html_e( 'An acknowledgement is on its way to your email address, showing the date and time we received your declaration.', 'fdesign-withdrawal-button' ); ?>
		</p>

		<p>
			<?php esc_html_e( 'The acknowledgement confirms that we received your request. We will review it and contact you about the next steps.', 'fdesign-withdrawal-button' ); ?>
		</p>
	</div>
</div>
