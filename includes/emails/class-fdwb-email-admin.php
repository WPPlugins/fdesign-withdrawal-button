<?php
/**
 * The merchant notification.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

/**
 * Tells the shop that a withdrawal has arrived and needs a decision.
 */
class FDWB_Email_Admin extends WC_Email {

	/**
	 * The request being notified.
	 *
	 * @var FDWB_Request|null
	 */
	public $request = null;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'fdwb_admin';
		$this->customer_email = false;
		$this->title          = __( 'New withdrawal request (shop)', 'fdesign-withdrawal-button' );
		$this->description    = __( 'Sent to the shop when a customer declares a withdrawal.', 'fdesign-withdrawal-button' );
		$this->template_html  = 'emails/admin-notification.php';
		$this->template_plain = 'emails/plain/admin-notification.php';
		$this->template_base  = FDWB_PATH . 'templates/';

		parent::__construct();

		$this->recipient = FDWB_Emails::get_admin_recipients();
	}

	/**
	 * Default subject line.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] New withdrawal request ({reference})', 'fdesign-withdrawal-button' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'New withdrawal request', 'fdesign-withdrawal-button' );
	}

	/**
	 * Sends the notification.
	 *
	 * @param FDWB_Request  $request Stored request.
	 * @param WC_Order|null $order   Linked order, if any.
	 * @return void
	 */
	public function trigger( $request, $order = null ) {
		$this->setup_locale();

		$this->request = $request;
		$this->object  = $order;

		$this->placeholders['{reference}'] = $request->reference;

		if ( $this->is_enabled() && $this->get_recipient() ) {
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
				'sent_to_admin'      => true,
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
				'request'            => $this->for_display(),
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'sent_to_admin'      => true,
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
			'enabled'            => array(
				'title'   => __( 'Enable', 'fdesign-withdrawal-button' ),
				'type'    => 'checkbox',
				'label'   => __( 'Notify the shop about new withdrawal requests', 'fdesign-withdrawal-button' ),
				'default' => 'yes',
			),
			'recipient'          => array(
				'title'       => __( 'Recipients', 'fdesign-withdrawal-button' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: admin email address */
				'description' => sprintf( __( 'Comma-separated addresses. Defaults to %s.', 'fdesign-withdrawal-button' ), '<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>' ),
				'placeholder' => get_option( 'admin_email' ),
				'default'     => '',
			),
			'subject'            => array(
				'title'       => __( 'Subject', 'fdesign-withdrawal-button' ),
				'type'        => 'text',
				'desc_tip'    => true,
				/* translators: %s: the placeholder tags available in this field */
				'description' => sprintf( __( 'Available placeholders: %s', 'fdesign-withdrawal-button' ), '<code>{site_title}, {reference}</code>' ),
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
