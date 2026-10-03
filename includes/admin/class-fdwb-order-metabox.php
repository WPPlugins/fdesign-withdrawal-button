<?php
/**
 * Withdrawal panel on the order screen.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows any withdrawal requests attached to an order, where the merchant is
 * already looking when they decide what to refund.
 */
class FDWB_Order_Metabox {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ), 30, 2 );
	}

	/**
	 * Adds the panel to both the legacy and HPOS order screens.
	 *
	 * @param string $screen_id Current screen id.
	 * @param mixed  $post      Post or order object.
	 * @return void
	 */
	public static function register( $screen_id, $post = null ) {
		$order = self::resolve_order( $post );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		if ( ! FDWB_Repository::get_for_order( $order->get_id() ) ) {
			return;
		}

		add_meta_box(
			'fdwb_order_withdrawals',
			__( 'Withdrawal requests', 'fdesign-withdrawal-button' ),
			array( __CLASS__, 'render' ),
			$screen_id,
			'side',
			'default'
		);
	}

	/**
	 * Resolves the order behind the current screen.
	 *
	 * HPOS passes a WC_Order, the legacy screen passes a WP_Post.
	 *
	 * @param mixed $post Post or order object.
	 * @return WC_Order|null
	 */
	private static function resolve_order( $post ) {
		if ( $post instanceof WC_Order ) {
			return $post;
		}

		if ( $post instanceof WP_Post && 'shop_order' === $post->post_type ) {
			return wc_get_order( $post->ID );
		}

		return null;
	}

	/**
	 * Renders the panel.
	 *
	 * @param mixed $post Post or order object.
	 * @return void
	 */
	public static function render( $post ) {
		$order = self::resolve_order( $post );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$requests = FDWB_Repository::get_for_order( $order->get_id() );

		echo '<ul class="fdwb-order-requests">';

		foreach ( $requests as $request ) {
			$url = add_query_arg(
				array(
					'page'    => 'fdwb-requests',
					'request' => $request->id,
				),
				admin_url( 'admin.php' )
			);

			echo '<li style="margin-bottom:10px;">';

			printf(
				'<a href="%1$s"><strong>%2$s</strong></a><br />',
				esc_url( $url ),
				esc_html( $request->reference )
			);

			printf(
				'<span class="fdwb-flag fdwb-flag--%1$s">%2$s</span> ',
				esc_attr( self::status_class( $request->status ) ),
				esc_html( self::status_label( $request->status ) )
			);

			echo '<small>' . esc_html( $request->get_received_local() ) . '</small>';

			if ( $request->items ) {
				echo '<ul style="margin:6px 0 0 14px;list-style:disc;">';

				foreach ( $request->items as $line ) {
					printf(
						'<li>%1$s &times; %2$d</li>',
						esc_html( isset( $line['name'] ) ? $line['name'] : '' ),
						isset( $line['qty'] ) ? (int) $line['qty'] : 0
					);
				}

				echo '</ul>';
			}

			echo '</li>';
		}

		echo '</ul>';

		echo '<p class="description">'
			. esc_html__( 'Issue any refund through the refund controls on this order. The request records the declaration only.', 'fdesign-withdrawal-button' )
			. '</p>';
	}

	/**
	 * CSS modifier for a status.
	 *
	 * @param string $status Request status.
	 * @return string
	 */
	private static function status_class( $status ) {
		$map = array(
			FDWB_Request::STATUS_PENDING  => 'pending',
			FDWB_Request::STATUS_ACCEPTED => 'ok',
			FDWB_Request::STATUS_REJECTED => 'warn',
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : 'pending';
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Request status.
	 * @return string
	 */
	private static function status_label( $status ) {
		$map = array(
			FDWB_Request::STATUS_PENDING  => __( 'Pending', 'fdesign-withdrawal-button' ),
			FDWB_Request::STATUS_ACCEPTED => __( 'Accepted', 'fdesign-withdrawal-button' ),
			FDWB_Request::STATUS_REJECTED => __( 'Rejected', 'fdesign-withdrawal-button' ),
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}
}
