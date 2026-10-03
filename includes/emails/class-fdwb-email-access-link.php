<?php
/**
 * The guest access link.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

/**
 * Sends a guest the one-time link that opens their order in the form.
 *
 * This email is what makes login-free access safe. The customer proves who they
 * are by reaching the inbox the order was placed under, so the order details
 * are never shown to whoever merely typed an order number into the form.
 */
class FDWB_Email_Access_Link extends WC_Email {

	/**
	 * The URL the customer follows.
	 *
	 * @var string
	 */
	public $access_url = '';

	/**
	 * Minutes the link remains usable.
	 *
	 * @var int
	 */
	public $valid_minutes = 60;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'fdwb_access_link';
		$this->customer_email = true;
		$this->title          = __( 'Withdrawal access link', 'fdesign-withdrawal-button' );
		$this->description    = __( 'Sent to a guest who asks to withdraw, so they can open their order without an account.', 'fdesign-withdrawal-button' );
		$this->template_html  = 'emails/access-link.php';
		$this->template_plain = 'emails/plain/access-link.php';
		$this->template_base  = FDWB_PATH . 'templates/';

		parent::__construct();

		// No enable switch, so `is_enabled()` would report false while the mail
		// goes out anyway. Without this link a guest cannot withdraw at all, so
		// showing it as disabled in WooCommerce's email list is worse than
		// merely untidy.
		$this->enabled = 'yes';
	}

	/**
	 * Default subject line.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your link to withdraw from order {order_number}', 'fdesign-withdrawal-button' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Continue your withdrawal', 'fdesign-withdrawal-button' );
	}

	/**
	 * Sends the link.
	 *
	 * Not gated behind the enabled setting: without this email a guest cannot
	 * reach the form at all, and the function has to work for guests.
	 *
	 * @param WC_Order $order Order the link unlocks.
	 * @param string   $email Recipient address.
	 * @param string   $token Raw token.
	 * @return void
	 */
	public function trigger( $order, $email, $token ) {
		$this->setup_locale();

		$this->object        = $order;
		$this->recipient     = $email;
		$this->access_url    = FDWB_Verification::build_link( $token );
		$this->valid_minutes = (int) round( FDWB_Verification::get_lifetime( FDWB_Verification::PURPOSE_LINK ) / MINUTE_IN_SECONDS );

		$this->placeholders['{order_number}'] = $order->get_order_number();

		if ( $this->get_recipient() ) {
			$this->send(
				$this->get_recipient(),
				$this->get_subject(),
				$this->get_content(),
				$this->get_headers(),
				$this->get_attachments()
			);
		}

		$this->restore_locale();
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'order_number'       => $this->object instanceof WC_Order ? $this->object->get_order_number() : '000000',
				'access_url'         => $this->access_url ? $this->access_url : home_url( '/' ),
				'valid_minutes'      => $this->valid_minutes ? $this->valid_minutes : 30,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
				'additional_content' => $this->get_additional_content(),
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Plain-text body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'order_number'       => $this->object instanceof WC_Order ? $this->object->get_order_number() : '000000',
				'access_url'         => $this->access_url ? $this->access_url : home_url( '/' ),
				'valid_minutes'      => $this->valid_minutes ? $this->valid_minutes : 30,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
				'additional_content' => $this->get_additional_content(),
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Settings shown in WooCommerce.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'subject'            => array(
				'title'       => __( 'Subject', 'fdesign-withdrawal-button' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: the placeholder tags available in this field */
				'description' => sprintf( __( 'Available placeholder: %s', 'fdesign-withdrawal-button' ), '<code>{order_number}</code>' ),
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
			),
			'heading'            => array(
				'title'       => __( 'Heading', 'fdesign-withdrawal-button' ),
				'type'        => 'text',
				'desc_tip'    => true,
				'description' => __( 'Heading shown at the top of the email.', 'fdesign-withdrawal-button' ),
				'placeholder' => $this->get_default_heading(),
				'default'     => '',
			),
			'additional_content' => array(
				'title'       => __( 'Additional content', 'fdesign-withdrawal-button' ),
				'type'        => 'textarea',
				'description' => __( 'Text to appear below the main email content.', 'fdesign-withdrawal-button' ),
				'placeholder' => __( 'N/A', 'fdesign-withdrawal-button' ),
				'css'         => 'width:400px; height:75px;',
				'default'     => $this->get_default_additional_content(),
				'desc_tip'    => true,
			),
			'email_type'         => array(
				'title'    => __( 'Email type', 'fdesign-withdrawal-button' ),
				'type'     => 'select',
				'default'  => 'html',
				'class'    => 'email_type wc-enhanced-select',
				'options'  => $this->get_email_type_options(),
				'desc_tip' => true,
			),
		);
	}
}
