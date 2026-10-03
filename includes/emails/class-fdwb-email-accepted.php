<?php
/**
 * Notification that a withdrawal was accepted.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

/**
 * Tells the customer the shop has accepted their withdrawal.
 *
 * The acknowledgement already told them the declaration arrived and promised
 * they would hear what happens next. This is that promise being kept; without
 * it the customer declares, gets a receipt, and then hears nothing.
 *
 * It deliberately names no amount and no refund date. What the shop owes
 * depends on delivery costs, apportioned discounts and the condition of the
 * goods when they arrive, and a figure quoted here would be read as a promise.
 * The statutory clock and the right to withhold until the goods come back are
 * the merchant's to explain in their own words - the wording is editable for
 * exactly that reason.
 */
class FDWB_Email_Accepted extends WC_Email {

	/**
	 * The request being confirmed.
	 *
	 * @var FDWB_Request|null
	 */
	public $request = null;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'fdwb_accepted';
		$this->customer_email = true;
		$this->title          = __( 'Withdrawal accepted', 'fdesign-withdrawal-button' );
		$this->description    = __( 'Sent to the customer when the shop accepts a withdrawal. The acknowledgement promises the customer they will hear back; this is what keeps that promise.', 'fdesign-withdrawal-button' );
		$this->template_html  = 'emails/accepted.php';
		$this->template_plain = 'emails/plain/accepted.php';
		$this->template_base  = FDWB_PATH . 'templates/';

		add_action( 'fdwb_email_accepted', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();
	}

	/**
	 * Default subject line.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your withdrawal has been accepted ({reference})', 'fdesign-withdrawal-button' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your withdrawal has been accepted', 'fdesign-withdrawal-button' );
	}

	/**
	 * Default closing paragraph.
	 *
	 * Kept as the fallback rather than as a stored default, so a shop that
	 * never touches the field keeps getting it in the customer's language.
	 *
	 * @return string
	 */
	public function get_default_closing() {
		return __( 'We will write to you separately about returning the goods and about your refund. If anything about this is unclear, reply to this email and we will explain.', 'fdesign-withdrawal-button' );
	}

	/**
	 * Closing paragraph as the shop has it.
	 *
	 * @return string
	 */
	public function get_closing() {
		/**
		 * Filters the closing paragraph of the decision email.
		 *
		 * @param string        $closing Paragraph text.
		 * @param WC_Order|bool $object  Order the email relates to, if any.
		 * @param WC_Email      $email   Email instance.
		 */
		return apply_filters(
			'fdwb_email_closing_' . $this->id,
			$this->format_string( $this->get_option( 'closing', $this->get_default_closing() ) ),
			$this->object,
			$this
		);
	}

	/**
	 * Sends the notification.
	 *
	 * @param FDWB_Request  $request Decided request.
	 * @param WC_Order|null $order   Linked order, if any.
	 * @return void
	 */
	public function trigger( $request, $order = null ) {
		if ( ! $request instanceof FDWB_Request || ! $this->is_enabled() ) {
			return;
		}

		$this->setup_locale();

		$this->request   = $request;
		$this->object    = $order;
		$this->recipient = $request->customer_email;

		$this->placeholders['{reference}'] = $request->reference;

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
	 * The request the templates should render.
	 *
	 * @return FDWB_Request
	 */
	protected function for_display() {
		return $this->request instanceof FDWB_Request ? $this->request : FDWB_Request::sample();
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
				'request'            => $this->for_display(),
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
				'additional_content' => $this->get_additional_content(),
				'closing'            => $this->get_closing(),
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
				'request'            => $this->for_display(),
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
				'additional_content' => $this->get_additional_content(),
				'closing'            => $this->get_closing(),
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Settings shown under WooCommerce, Emails.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'            => array(
				'title'   => __( 'Enable', 'fdesign-withdrawal-button' ),
				'type'    => 'checkbox',
				'label'   => __( 'Tell the customer when a withdrawal is accepted', 'fdesign-withdrawal-button' ),
				'default' => 'yes',
			),
			'subject'            => array(
				'title'       => __( 'Subject', 'fdesign-withdrawal-button' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: the placeholder tags available in this field */
				'description' => sprintf( __( 'Available placeholder: %s', 'fdesign-withdrawal-button' ), '<code>{reference}</code>' ),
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
			'closing'            => array(
				'title'       => __( 'Closing paragraph', 'fdesign-withdrawal-button' ),
				'type'        => 'textarea',
				'description' => __( 'Shown in the highlighted box at the end. Say what happens next in your shop - where goods go back to, and how the refund reaches the customer. Leave empty to use the wording above.', 'fdesign-withdrawal-button' ),
				'placeholder' => $this->get_default_closing(),
				'css'         => 'width:400px; height:90px;',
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
				'title'   => __( 'Email type', 'fdesign-withdrawal-button' ),
				'type'    => 'select',
				'default' => 'html',
				'class'   => 'email_type wc-enhanced-select',
				'options' => $this->get_email_type_options(),
			),
		);
	}
}
