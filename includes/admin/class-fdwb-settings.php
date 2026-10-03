<?php
/**
 * The plugin's settings, as a WooCommerce settings tab.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Settings_Page' ) ) {
	return;
}

/**
 * Adds a Withdrawal tab under WooCommerce, Settings.
 */
class FDWB_Settings extends WC_Settings_Page {

	/**
	 * Sets up the tab.
	 */
	public function __construct() {
		$this->id    = 'fdwb';
		$this->label = __( 'Withdrawal', 'fdesign-withdrawal-button' );

		parent::__construct();
	}

	/**
	 * Sections within the tab.
	 *
	 * This overrides `get_own_sections()` rather than `get_sections()`, because
	 * the latter also merges in registry sections and applies the
	 * `woocommerce_get_sections_fdwb` filter. Overriding it would silently drop
	 * both.
	 *
	 * @return array<string, string>
	 */
	protected function get_own_sections() {
		return array(
			''           => __( 'General', 'fdesign-withdrawal-button' ),
			'exclusions' => __( 'Exclusions', 'fdesign-withdrawal-button' ),
			'advanced'   => __( 'Advanced', 'fdesign-withdrawal-button' ),
		);
	}

	/**
	 * Settings for the default (General) section.
	 *
	 * `WC_Settings_Page::get_settings_for_section()` dispatches on method name:
	 * `get_settings_for_default_section()` for the empty section id, and
	 * `get_settings_for_{id}_section()` for a named one. Implementing those
	 * names keeps us on the documented extension point and leaves the
	 * `get_settings_for_section_core()` fallback free to serve the settings
	 * registry, as WooCommerce intends.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		return $this->general_settings();
	}

	/**
	 * Settings for the Exclusions section.
	 *
	 * @return array
	 */
	protected function get_settings_for_exclusions_section() {
		return $this->exclusion_settings();
	}

	/**
	 * Settings for the Advanced section.
	 *
	 * @return array
	 */
	protected function get_settings_for_advanced_section() {
		return $this->advanced_settings();
	}

	/**
	 * General settings.
	 *
	 * @return array
	 */
	private function general_settings() {
		return array(
			array(
				'title' => __( 'Withdrawal window', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'desc'  => __( 'How long customers have to withdraw, and when the clock starts.', 'fdesign-withdrawal-button' ),
				'id'    => 'fdwb_window_options',
			),
			array(
				'title'             => __( 'Length in days', 'fdesign-withdrawal-button' ),
				'desc'              => __( 'The statutory minimum is 14 days. A longer window is allowed; a shorter one is not.', 'fdesign-withdrawal-button' ),
				'id'                => 'fdwb_window_days',
				'type'              => 'number',
				'default'           => 14,
				'custom_attributes' => array(
					'min'  => '14',
					'step' => '1',
				),
				'desc_tip'          => true,
			),
			array(
				'title'    => __( 'Clock starts at', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'The window runs from delivery. Pick the status your shop sets when goods reach the customer.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_window_statuses',
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'options'  => $this->status_options(),
				'default'  => array( 'completed' ),
				'desc_tip' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_window_options',
			),

			array(
				'title' => __( 'The form', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'desc'  => __( 'Where the withdrawal form lives and how customers reach it.', 'fdesign-withdrawal-button' ),
				'id'    => 'fdwb_form_options',
			),
			array(
				'title'    => __( 'Form page', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'The page holding the [fdwb_form] shortcode. Created automatically on activation.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_form_page_id',
				'type'     => 'single_select_page',
				'class'    => 'wc-enhanced-select-nostd',
				'css'      => 'min-width:300px;',
				'desc_tip' => true,
			),
			array(
				'title'   => __( 'Site-wide link', 'fdesign-withdrawal-button' ),
				'desc'    => __( 'Show the withdrawal link in the footer of every page', 'fdesign-withdrawal-button' ),
				'id'      => 'fdwb_footer_link',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'    => __( 'Account orders', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Add a withdrawal link to each order in My Account', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Puts the link where the customer is already looking, on the order itself. It appears only on orders that can still be withdrawn from.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_my_account_link',
				'type'     => 'checkbox',
				'default'  => 'yes',
			),
			array(
				'title'       => __( 'Link label', 'fdesign-withdrawal-button' ),
				'desc'        => __( 'Leave empty for "Withdraw from contract". Avoid vague wording such as "Cancel": a label customers do not recognise as the withdrawal function does not satisfy the requirement.', 'fdesign-withdrawal-button' ),
				'id'          => 'fdwb_button_label',
				'type'        => 'text',
				'placeholder' => __( 'Withdraw from contract', 'fdesign-withdrawal-button' ),
				'default'     => '',
			),
			array(
				'title'    => __( 'Partial withdrawal', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Let customers withdraw individual items and quantities', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Required by the directive. Switching this off means a customer must withdraw from the whole order or not at all.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_allow_partial',
				'type'     => 'checkbox',
				'default'  => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_form_options',
			),

			array(
				'title' => __( 'Notifications', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to WooCommerce email settings */
					__( 'Wording and templates for every email live under %s.', 'fdesign-withdrawal-button' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ) . '">' . esc_html__( 'WooCommerce, Settings, Emails', 'fdesign-withdrawal-button' ) . '</a>'
				),
				'id'    => 'fdwb_email_options',
			),
			array(
				'title'       => __( 'Notify these addresses', 'fdesign-withdrawal-button' ),
				'desc'        => __( 'Comma separated. Leave empty to use the site administrator address.', 'fdesign-withdrawal-button' ),
				'id'          => 'fdwb_admin_recipients',
				'type'        => 'text',
				'placeholder' => get_option( 'admin_email' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_email_options',
			),
		);
	}

	/**
	 * Exclusion settings.
	 *
	 * @return array
	 */
	private function exclusion_settings() {
		return array(
			array(
				'title' => __( 'Products without a right of withdrawal', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'desc'  => $this->exclusion_warning(),
				'id'    => 'fdwb_exclusion_options',
			),
			array(
				'title'    => __( 'Virtual products', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Exclude products ticked Virtual in WooCommerce', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'A service loses the right of withdrawal only once you have fully performed it, and only if the customer agreed in advance that you could start and acknowledged that they would lose the right by doing so. A virtual product you have not delivered yet can still be withdrawn from. Leave this off unless your checkout actually collects that agreement.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_exclude_virtual',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Downloadable products', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Exclude products ticked Downloadable in WooCommerce', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Digital content loses the right of withdrawal only once downloading has begun, and only if the customer agreed in advance to start immediately, acknowledged that they would lose the right, and you confirmed that back to them. Being downloadable is not enough on its own. Leave this off unless your checkout collects all three.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_exclude_downloadable',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Excluded categories', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_excluded_categories',
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'options'  => $this->category_options(),
				'default'  => array(),
				'desc'     => __( 'Products in these categories cannot be withdrawn.', 'fdesign-withdrawal-button' ),
				'desc_tip' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_exclusion_options',
			),
		);
	}

	/**
	 * The warning shown above the exclusion controls.
	 *
	 * This sits in the interface, not in documentation, because the mistake it
	 * prevents is one a careful merchant makes in good faith.
	 *
	 * @return string
	 */
	private function exclusion_warning() {
		return '<div class="notice notice-warning inline"><p><strong>'
			. esc_html__( 'Do not exclude sealed goods here.', 'fdesign-withdrawal-button' )
			. '</strong> '
			. esc_html__( 'Sealed health, hygiene and cosmetic products lose the right of withdrawal only once the customer opens them. A sealed item returned unopened is still fully withdrawable, so excluding the whole category would deny a right your customer still holds. Whether a package was opened is a physical check your team makes when the return arrives, not something this plugin can determine. Use these settings only for goods excluded from the outset, such as made-to-order or perishable items.', 'fdesign-withdrawal-button' )
			. '</p></div>';
	}

	/**
	 * Advanced settings.
	 *
	 * @return array
	 */
	private function advanced_settings() {
		return array(
			array(
				'title' => __( 'Order handling', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'desc'  => __( 'The plugin records declarations. Refunds stay with your normal WooCommerce flow.', 'fdesign-withdrawal-button' ),
				'id'    => 'fdwb_advanced_options',
			),
			array(
				'title'    => __( 'Change order status', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Move orders to "Withdrawal requested" and "Withdrawn"', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Off by default. Overwriting the status discards what the order was before, which anything keyed on that status will notice. The previous status is remembered and restored if you reject the request.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_change_order_status',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_advanced_options',
			),

			array(
				'title' => __( 'Caching', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'desc'  => $this->cache_notice(),
				'id'    => 'fdwb_cache_options',
			),
			array(
				'title'    => __( 'Behind a CDN or reverse proxy', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Read the visitor address from proxy headers', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Turn this on only if Cloudflare, a load balancer or another proxy sits in front of the site. Behind one, every visitor arrives from the same address, so they all share one rate-limiting budget and a handful of lookups locks the withdrawal form for everybody. Turning it on when nothing sits in front of the site is worse: the address then comes from a header anyone can set, and rate limiting stops working at all.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_trust_proxy',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_cache_options',
			),

			array(
				'title' => __( 'Data', 'fdesign-withdrawal-button' ),
				'type'  => 'title',
				'id'    => 'fdwb_data_options',
			),
			array(
				'title'    => __( 'On uninstall', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Delete all withdrawal records when the plugin is removed', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Withdrawal records are evidence that you met your obligations. Keep them unless you are certain you no longer need them.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_delete_on_uninstall',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Erasure requests', 'fdesign-withdrawal-button' ),
				'desc'     => __( 'Remove personal data from withdrawal requests when a customer asks to be erased', 'fdesign-withdrawal-button' ),
				'desc_tip' => __( 'Off by default, and WooCommerce treats orders the same way. A withdrawal declaration is the record of a legal act and your evidence that you honoured it, which is a recognised ground for keeping it. With this on, the name, address and free text are replaced but the declaration itself survives, so you keep the proof without keeping the person.', 'fdesign-withdrawal-button' ),
				'id'       => 'fdwb_erasure_removes_data',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fdwb_data_options',
			),
		);
	}

	/**
	 * The caching explanation shown in the Advanced section.
	 *
	 * @return string
	 */
	private function cache_notice() {
		return '<div class="notice notice-info inline"><p>'
			. esc_html__( 'The withdrawal page is excluded from caching automatically, using the standard signal that WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache and WP Fastest Cache all respect. No action is needed for those.', 'fdesign-withdrawal-button' )
			. '</p><p>'
			. esc_html__( 'A CDN or reverse proxy in front of your site is a separate layer. If you run Cloudflare with a "cache everything" rule, or similar, add a bypass rule for the withdrawal page: it is served without a login, so a cached copy would hand one customer another customer\'s session.', 'fdesign-withdrawal-button' )
			. '</p></div>';
	}

	/**
	 * Order statuses available as a window start.
	 *
	 * @return array<string, string>
	 */
	private function status_options() {
		$options = array();

		foreach ( wc_get_order_statuses() as $key => $label ) {
			$options[ str_replace( 'wc-', '', $key ) ] = $label;
		}

		return $options;
	}

	/**
	 * Product categories, for the exclusion picker.
	 *
	 * @return array<int, string>
	 */
	private function category_options() {
		$options = array();

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 200,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $options;
		}

		foreach ( $terms as $term ) {
			$options[ $term->term_id ] = $term->name;
		}

		return $options;
	}
}
