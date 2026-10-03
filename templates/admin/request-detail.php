<?php
/**
 * One withdrawal request, with its audit trail and the decision controls.
 *
 * Override: yourtheme/fdesign-withdrawal-button/admin/request-detail.php
 *
 * @package FDesign_Withdrawal_Button
 * @var FDWB_Request  $request
 * @var WC_Order|null $order
 * @var object[]      $entries
 */

defined( 'ABSPATH' ) || exit;
?>

<div class="wrap fdwb-admin">

	<h1>
		<?php
		printf(
			/* translators: %s: request reference */
			esc_html__( 'Withdrawal %s', 'fdesign-withdrawal-button' ),
			esc_html( $request->reference )
		);
		?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=fdwb-requests' ) ); ?>">
			<?php esc_html_e( 'Back to the queue', 'fdesign-withdrawal-button' ); ?>
		</a>
	</h1>

	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation only.
	if ( isset( $_GET['updated'] ) ) :
		?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'The request has been updated.', 'fdesign-withdrawal-button' ); ?></p>
		</div>
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation only.
	elseif ( isset( $_GET['fdwb_note'] ) && 'already' === $_GET['fdwb_note'] ) :
		?>
		<div class="notice notice-info is-dismissible">
			<p><?php esc_html_e( 'This request had already been decided, so nothing changed. The decision below is the one that stands.', 'fdesign-withdrawal-button' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="fdwb-admin__cols">

		<div class="fdwb-admin__main">

			<h2><?php esc_html_e( 'The declaration', 'fdesign-withdrawal-button' ); ?></h2>

			<table class="widefat striped">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Received', 'fdesign-withdrawal-button' ); ?></th>
						<td><strong><?php echo esc_html( $request->get_received_local() ); ?></strong></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Name', 'fdesign-withdrawal-button' ); ?></th>
						<td><?php echo esc_html( $request->customer_name ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Email', 'fdesign-withdrawal-button' ); ?></th>
						<td>
							<?php echo esc_html( $request->customer_email ); ?>
							<?php if ( ! $request->is_verified ) : ?>
								<span class="fdwb-flag fdwb-flag--warn">
									<?php esc_html_e( 'Not verified', 'fdesign-withdrawal-button' ); ?>
								</span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Withdrawal window', 'fdesign-withdrawal-button' ); ?></th>
						<td>
							<?php if ( FDWB_Request::TYPE_UNMATCHED === $request->request_type || ! $request->order_id ) : ?>
								<span class="fdwb-flag fdwb-flag--unknown"><?php esc_html_e( 'Not known yet', 'fdesign-withdrawal-button' ); ?></span>
								<p class="description"><?php esc_html_e( 'No order is matched to this declaration, so the deadline cannot be worked out. Match it to an order first, then judge whether it arrived in time.', 'fdesign-withdrawal-button' ); ?></p>
							<?php elseif ( $request->window_ok ) : ?>
								<span class="fdwb-flag fdwb-flag--ok"><?php esc_html_e( 'Received in time', 'fdesign-withdrawal-button' ); ?></span>
							<?php else : ?>
								<span class="fdwb-flag fdwb-flag--warn"><?php esc_html_e( 'Received outside the window', 'fdesign-withdrawal-button' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Integrity code', 'fdesign-withdrawal-button' ); ?></th>
						<td><code><?php echo esc_html( substr( $request->receipt_hash, 0, 32 ) ); ?></code></td>
					</tr>
				</tbody>
			</table>

			<?php if ( $request->items ) : ?>
				<h2><?php esc_html_e( 'Items declared', 'fdesign-withdrawal-button' ); ?></h2>

				<table class="widefat striped">
					<tbody>
						<?php foreach ( $request->items as $fdwb_line ) : ?>
							<tr>
								<td><?php echo esc_html( isset( $fdwb_line['name'] ) ? $fdwb_line['name'] : '' ); ?></td>
								<td style="width:6rem;text-align:right;">
									<?php echo esc_html( sprintf( '× %d', isset( $fdwb_line['qty'] ) ? (int) $fdwb_line['qty'] : 0 ) ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php if ( '' !== $request->declaration ) : ?>
				<h2><?php esc_html_e( 'Free-text declaration', 'fdesign-withdrawal-button' ); ?></h2>
				<div class="fdwb-admin__quote">
					<?php echo nl2br( esc_html( $request->declaration ) ); ?>
				</div>
				<p class="description">
					<?php esc_html_e( 'This declaration arrived without a verified order. Match it by hand before deciding.', 'fdesign-withdrawal-button' ); ?>
				</p>
			<?php endif; ?>

			<?php if ( '' !== $request->reason ) : ?>
				<h2><?php esc_html_e( 'Reason given', 'fdesign-withdrawal-button' ); ?></h2>
				<div class="fdwb-admin__quote"><?php echo nl2br( esc_html( $request->reason ) ); ?></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Audit trail', 'fdesign-withdrawal-button' ); ?></h2>

			<table class="widefat striped">
				<tbody>
					<?php foreach ( $entries as $fdwb_entry ) : ?>
						<tr>
							<td style="width:12rem;">
								<?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( $fdwb_entry->created_at . ' UTC' ) ) ); ?>
							</td>
							<td><?php echo esc_html( FDWB_Log::get_action_label( $fdwb_entry->action ) ); ?></td>
							<td>
								<?php
								if ( $fdwb_entry->actor_id ) {
									$fdwb_user = get_userdata( (int) $fdwb_entry->actor_id );
									echo esc_html( $fdwb_user ? $fdwb_user->display_name : '' );
								} else {
									echo esc_html( ucfirst( (string) $fdwb_entry->actor_type ) );
								}
								?>
							</td>
							<td><?php echo esc_html( (string) $fdwb_entry->note ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

		</div>

		<div class="fdwb-admin__side">

			<div class="fdwb-card">
				<h2><?php esc_html_e( 'Decision', 'fdesign-withdrawal-button' ); ?></h2>

				<?php if ( $request->is_pending() ) : ?>

					<div class="fdwb-admin__hint">
						<?php esc_html_e( 'Check the goods before accepting. For sealed health or hygiene products the right of withdrawal falls away only once the seal is broken, which no software can tell you.', 'fdesign-withdrawal-button' ); ?>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'fdwb_decide_' . $request->id ); ?>
						<input type="hidden" name="action" value="fdwb_decide" />
						<input type="hidden" name="request" value="<?php echo esc_attr( (string) $request->id ); ?>" />

						<p>
							<label for="fdwb-note"><strong><?php esc_html_e( 'Note to the customer', 'fdesign-withdrawal-button' ); ?></strong></label>
							<textarea id="fdwb-note" name="note" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Optional when accepting. When rejecting, say why - a refusal with no reason is one the customer cannot answer, and one you cannot defend later.', 'fdesign-withdrawal-button' ); ?>"></textarea>
						</p>

						<p>
							<button type="submit" class="button button-primary" name="decision" value="<?php echo esc_attr( FDWB_Request::STATUS_ACCEPTED ); ?>">
								<?php esc_html_e( 'Accept', 'fdesign-withdrawal-button' ); ?>
							</button>
							<button type="submit" class="button" name="decision" value="<?php echo esc_attr( FDWB_Request::STATUS_REJECTED ); ?>"
								onclick="return confirm('<?php echo esc_js( __( 'Reject this withdrawal request?', 'fdesign-withdrawal-button' ) ); ?>');">
								<?php esc_html_e( 'Reject', 'fdesign-withdrawal-button' ); ?>
							</button>
						</p>

						<p class="description">
							<?php esc_html_e( 'Whatever you write here is sent to the customer in the decision email and kept on the request.', 'fdesign-withdrawal-button' ); ?>
						</p>
					</form>

				<?php else : ?>

					<p>
						<?php
						printf(
							/* translators: 1: decision, 2: date */
							esc_html__( '%1$s on %2$s', 'fdesign-withdrawal-button' ),
							esc_html(
								FDWB_Request::STATUS_ACCEPTED === $request->status
									? __( 'Accepted', 'fdesign-withdrawal-button' )
									: __( 'Rejected', 'fdesign-withdrawal-button' )
							),
							esc_html( $request->decided_at ? wp_date( 'd/m/Y H:i', strtotime( $request->decided_at . ' UTC' ) ) : '' )
						);
						?>
					</p>

					<?php if ( '' !== $request->decision_note ) : ?>
						<div class="fdwb-admin__quote"><?php echo nl2br( esc_html( $request->decision_note ) ); ?></div>
					<?php endif; ?>

				<?php endif; ?>
			</div>

			<div class="fdwb-card fdwb-card--danger">
				<h2><?php esc_html_e( 'Delete', 'fdesign-withdrawal-button' ); ?></h2>

				<div class="fdwb-admin__hint">
					<?php esc_html_e( 'Delete spam, duplicates and test entries freely. Think twice about a genuine declaration: it is the record that a customer exercised a legal right, and the date on it is your evidence as much as theirs.', 'fdesign-withdrawal-button' ); ?>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'fdwb_delete_' . $request->id ); ?>
					<input type="hidden" name="action" value="fdwb_delete" />
					<input type="hidden" name="request" value="<?php echo esc_attr( (string) $request->id ); ?>" />

					<p>
						<label for="fdwb-delete-reason"><?php esc_html_e( 'Why are you deleting it?', 'fdesign-withdrawal-button' ); ?></label>
						<textarea id="fdwb-delete-reason" name="reason" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'Duplicate, spam, test entry…', 'fdesign-withdrawal-button' ); ?>"></textarea>
					</p>

					<p>
						<button type="submit" class="button button-link-delete"
							onclick="return confirm('<?php echo esc_js( __( 'Delete this withdrawal request? The record cannot be brought back from here.', 'fdesign-withdrawal-button' ) ); ?>');">
							<?php esc_html_e( 'Delete this request', 'fdesign-withdrawal-button' ); ?>
						</button>
					</p>

					<p class="description">
						<?php esc_html_e( 'The whole record is written to the WooCommerce log first, and the order gets a note saying what was deleted and by whom. Neither can be removed from here.', 'fdesign-withdrawal-button' ); ?>
					</p>
				</form>
			</div>
			<div class="fdwb-card">
				<h2><?php esc_html_e( 'Order', 'fdesign-withdrawal-button' ); ?></h2>

				<?php if ( $order instanceof WC_Order ) : ?>
					<p>
						<strong><?php echo esc_html( $order->get_order_number() ); ?></strong><br />
						<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?><br />
						<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
					</p>
					<p>
						<a class="button" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">
							<?php esc_html_e( 'Open the order', 'fdesign-withdrawal-button' ); ?>
						</a>
					</p>
					<p class="description">
						<?php esc_html_e( 'Refunds are issued on the order screen. This record holds the declaration, not the money.', 'fdesign-withdrawal-button' ); ?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'No order is linked to this request yet.', 'fdesign-withdrawal-button' ); ?></p>
				<?php endif; ?>
			</div>

		</div>

	</div>

</div>
