<?php
/**
 * The acknowledgement of receipt.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

/**
 * Confirms to the customer that a declaration arrived, and when.
 *
 * This is the durable-medium confirmation Article 11a requires. Two things
 * about its wording are not stylistic choices:
 *
 *   - It states the date and time of receipt. That timestamp is the customer's
 *     evidence that they declared inside the window.
 *   - It says the shop has received the declaration, never that the shop has
 *     accepted it. Acknowledging receipt is an obligation; accepting is a
 *     decision the shop makes afterwards, and wording that conflates the two
 *     commits the shop to a refund it has not yet assessed.
 */
class FDWB_Email_Receipt extends WC_Email {

	/**
	 * The request being acknowledged.
	 *
	 * @var FDWB_Request|null
	 */
	public $request = null;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'fdwb_receipt';
		$this->customer_email = true;
		$this->title          = __( 'Withdrawal acknowledgement', 'fdesign-withdrawal-button' );
		$this->description    = __( 'Sent to the customer as soon as a withdrawal declaration is received. Required by law: it is the confirmation on a durable medium.', 'fdesign-withdrawal-button' );
		$this->template_html  = 'emails/receipt.php';
		$this->template_plain = 'emails/plain/receipt.php';
		$this->template_base  = FDWB_PATH . 'templates/';

		parent::__construct();

		// There is no enable switch for this email, so `init_settings()` finds
		// nothing and `is_enabled()` answers false - which is a lie, because
		// `trigger()` sends regardless. The lie is visible: WooCommerce's email
		// list would show the acknowledgement the directive requires as
		// disabled, and a merchant checking their settings would reasonably
		// conclude it is broken. Say what is true.
		$this->enabled = 'yes';
	}

	/**
	 * Default subject line.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'We have received your withdrawal ({reference})', 'fdesign-withdrawal-button' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your withdrawal has been received', 'fdesign-withdrawal-button' );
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
		return __( 'This message confirms that we received your declaration. It is not, by itself, our acceptance of the withdrawal. We will review your request and write to you about the next steps, including how to return the goods and how the refund will be made.', 'fdesign-withdrawal-button' );
	}

	/**
	 * Closing paragraph as the shop has it.
	 *
	 * @return string
	 */
	public function get_closing() {
		/**
		 * Filters the closing paragraph of the acknowledgement email.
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
	 * Sends the acknowledgement.
	 *
	 * Ignores the enabled setting. A shop can reasonably switch off a marketing
	 * email; switching off the acknowledgement would leave it without a
	 * compliant withdrawal function, so the setting is not offered here.
	 *
	 * Returns what the mailer answered, so the caller records the receipt only
	 * when it left. False also covers a request with no address to send to.
	 *
	 * @param FDWB_Request  $request Stored request.
	 * @param WC_Order|null $order   Linked order, if any.
	 * @return bool
	 */
	public function trigger( $request, $order = null ) {
		$this->setup_locale();

		$this->request   = $request;
		$this->object    = $order;
		$this->recipient = $request->customer_email;

		$this->placeholders['{reference}'] = $request->reference;

		$sent = false;

		if ( $this->get_recipient() ) {
			$sent = $this->send(
				$this->get_recipient(),
				$this->get_subject(),
				$this->get_content(),
				$this->get_headers(),
				$this->get_attachments()
			);
		}

		$this->restore_locale();

		return $sent;
	}

	/**
	 * The request the templates should render.
	 *
	 * WooCommerce 11 previews an email by constructing the class and calling
	 * the content methods directly, without going through `trigger()`. The
	 * request is null at that point, and the template dereferencing it put a
	 * fatal error in the preview pane - on the settings screen a merchant opens
	 * precisely to check the wording.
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
	 * Settings shown in WooCommerce.
	 *
	 * The usual "Enable this email" checkbox is deliberately absent.
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'subject'            => array(
				'title'       => __( 'Subject', 'fdesign-withdrawal-button' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: default subject */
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
				'description' => __( 'Shown in the highlighted box at the end. Keep the point that receiving a declaration is not the same as accepting it - that is what stops the email being read as a decision you have not made. Leave empty to use the wording above.', 'fdesign-withdrawal-button' ),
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
				'title'       => __( 'Email type', 'fdesign-withdrawal-button' ),
				'type'        => 'select',
				'description' => __( 'Plain text is the safest choice for a document the customer may need to keep or print.', 'fdesign-withdrawal-button' ),
				'default'     => 'html',
				'class'       => 'email_type wc-enhanced-select',
				'options'     => $this->get_email_type_options(),
				'desc_tip'    => true,
			),
		);
	}
}
