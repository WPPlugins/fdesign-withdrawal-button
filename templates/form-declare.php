<?php
/**
 * The fallback declaration, shown on its own after a validation failure.
 *
 * Override: yourtheme/fdesign-withdrawal-button/form-declare.php
 *
 * @package FDesign_Withdrawal_Button
 * @var array $state Current form state.
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="fdwb-wrap">

	<?php FDWB_Template::error_notice( $state['error'] ); ?>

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

</div>
