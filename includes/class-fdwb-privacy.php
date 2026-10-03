<?php
/**
 * GDPR export and erasure.
 *
 * The plugin stores a name, an email address, whatever the customer wrote in
 * their own words, and what they declared. That is personal data, and a data
 * subject can ask for a copy of it or ask for it to go.
 *
 * Erasure defaults to *not* erasing. A withdrawal declaration is the record of
 * a legal act and the shop's evidence that it honoured one; Article 17(3)(b)
 * and (e) leave it standing where there is a legal obligation or a legal claim
 * behind it. WooCommerce core takes exactly this position with orders, gating
 * removal behind `woocommerce_erasure_request_removes_order_data`, which
 * defaults to `no`. The shop can switch ours on under Withdrawal, Advanced.
 *
 * When it is switched on, records are anonymised rather than deleted, so the
 * shop keeps the proof that a declaration was received on a given date without
 * keeping the person attached to it.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the personal data exporter and eraser.
 */
class FDWB_Privacy {

	/**
	 * How many records one page of an export or erasure covers.
	 *
	 * WordPress calls the callback repeatedly until it reports `done`, so this
	 * only decides how much work happens per request.
	 */
	const PER_PAGE = 10;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
	}

	/**
	 * Adds the exporter to the list WordPress runs.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['fdesign-withdrawal-button'] = array(
			'exporter_friendly_name' => __( 'Withdrawal requests', 'fdesign-withdrawal-button' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser to the list WordPress runs.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['fdesign-withdrawal-button'] = array(
			'eraser_friendly_name' => __( 'Withdrawal requests', 'fdesign-withdrawal-button' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Hands the data subject a copy of what was declared.
	 *
	 * @param string $email_address Address being exported.
	 * @param int    $page          One-based page number.
	 * @return array
	 */
	public static function export( $email_address, $page = 1 ) {
		$page     = max( 1, (int) $page );
		$requests = FDWB_Repository::get_for_email( $email_address, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$data     = array();

		foreach ( $requests as $request ) {
			$data[] = array(
				'group_id'          => 'fdwb_withdrawals',
				'group_label'       => __( 'Withdrawal requests', 'fdesign-withdrawal-button' ),
				'group_description' => __( 'Withdrawal declarations filed with this shop.', 'fdesign-withdrawal-button' ),
				'item_id'           => 'fdwb-request-' . $request->id,
				'data'              => self::fields( $request ),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $requests ) < self::PER_PAGE,
		);
	}

	/**
	 * Flattens one request into the name/value pairs WordPress exports.
	 *
	 * @param FDWB_Request $request Request to describe.
	 * @return array
	 */
	private static function fields( FDWB_Request $request ) {
		$fields = array(
			__( 'Reference', 'fdesign-withdrawal-button' ) => $request->reference,
			__( 'Name', 'fdesign-withdrawal-button' )      => $request->customer_name,
			__( 'Email', 'fdesign-withdrawal-button' )     => $request->customer_email,
			__( 'Received', 'fdesign-withdrawal-button' )  => $request->get_received_local(),
			__( 'Status', 'fdesign-withdrawal-button' )    => FDWB_Request::get_status_label( $request->status ),
			__( 'Order', 'fdesign-withdrawal-button' )     => $request->order_id ? (string) $request->order_id : '',
			__( 'Items declared', 'fdesign-withdrawal-button' ) => self::describe_items( $request ),
			__( 'Reason given', 'fdesign-withdrawal-button' ) => $request->reason,
			__( 'Declaration', 'fdesign-withdrawal-button' ) => $request->declaration,
			__( 'Integrity code', 'fdesign-withdrawal-button' ) => $request->receipt_hash,
		);

		$out = array();

		foreach ( $fields as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}

			$out[] = array(
				'name'  => $label,
				'value' => $value,
			);
		}

		return $out;
	}

	/**
	 * Renders the declared items as readable text.
	 *
	 * @param FDWB_Request $request Request to describe.
	 * @return string
	 */
	private static function describe_items( FDWB_Request $request ) {
		$lines = array();

		foreach ( (array) $request->items as $item ) {
			$name = isset( $item['name'] ) ? (string) $item['name'] : '';
			$qty  = isset( $item['qty'] ) ? (int) $item['qty'] : 0;

			if ( '' === $name ) {
				continue;
			}

			$lines[] = $qty > 0 ? $name . ' × ' . $qty : $name;
		}

		return implode( ', ', $lines );
	}

	/**
	 * Handles an erasure request.
	 *
	 * @param string $email_address Address being erased.
	 * @param int    $page          One-based page number.
	 * @return array
	 */
	public static function erase( $email_address, $page = 1 ) {
		$page     = max( 1, (int) $page );
		$requests = FDWB_Repository::get_for_email( $email_address, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );

		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $requests ) < self::PER_PAGE,
		);

		// Access tokens go on the first pass regardless of the setting below.
		// A token is a short-lived key, never evidence, so there is nothing to
		// weigh against forgetting it.
		if ( 1 === $page ) {
			FDWB_Verification::forget_email( $email_address );
		}

		if ( ! $requests ) {
			return $response;
		}

		$enabled = 'yes' === get_option( 'fdwb_erasure_removes_data', 'no' );

		foreach ( $requests as $request ) {
			/**
			 * Whether this particular declaration may be anonymised.
			 *
			 * Mirrors `woocommerce_privacy_erase_order_personal_data`: the
			 * shop's setting decides by default, and a developer can override
			 * it per record - to keep anything still tied to an open dispute,
			 * for instance.
			 *
			 * @param bool         $enabled Whether to anonymise.
			 * @param FDWB_Request $request The request in question.
			 */
			if ( ! apply_filters( 'fdwb_privacy_erase_request', $enabled, $request ) ) {
				$response['items_retained'] = true;
				$response['messages'][]     = sprintf(
					/* translators: %s: request reference */
					__( 'Withdrawal request %s was kept. A withdrawal declaration is the record of a legal act and the shop\'s evidence that it was honoured.', 'fdesign-withdrawal-button' ),
					$request->reference
				);

				continue;
			}

			self::anonymise( $request );

			$response['items_removed'] = true;
			$response['messages'][]    = sprintf(
				/* translators: %s: request reference */
				__( 'Personal data was removed from withdrawal request %s. The record of the declaration itself was kept.', 'fdesign-withdrawal-button' ),
				$request->reference
			);
		}

		return $response;
	}

	/**
	 * Strips the person out of one request, keeping the act.
	 *
	 * The email hash is rewritten from the anonymised address rather than
	 * cleared: leaving the old hash would let anyone holding the original
	 * address find the record again, which is the thing erasure was asked for.
	 *
	 * @param FDWB_Request $request Request to anonymise.
	 * @return void
	 */
	private static function anonymise( FDWB_Request $request ) {
		$anon_email = self::anonymise_value( 'email', $request->customer_email );

		FDWB_Repository::anonymise(
			$request->id,
			array(
				'customer_name'  => self::anonymise_value( 'text', $request->customer_name ),
				'customer_email' => $anon_email,
				'email_hash'     => FDWB_Request::hash_email( $anon_email ),
				'reason'         => '' === $request->reason ? '' : self::anonymise_value( 'longtext', $request->reason ),
				'declaration'    => '' === $request->declaration ? '' : self::anonymise_value( 'longtext', $request->declaration ),
			)
		);

		FDWB_Log::anonymise_for_request( $request->id );

		FDWB_Log::add(
			$request->id,
			FDWB_Log::ACTION_ANONYMISED,
			array( 'actor_type' => FDWB_Log::ACTOR_SYSTEM )
		);
	}

	/**
	 * Anonymises one value, falling back if core's helper is unavailable.
	 *
	 * @param string $type  Data type understood by wp_privacy_anonymize_data().
	 * @param string $value Value to anonymise.
	 * @return string
	 */
	private static function anonymise_value( $type, $value ) {
		if ( function_exists( 'wp_privacy_anonymize_data' ) ) {
			return (string) wp_privacy_anonymize_data( $type, $value );
		}

		return 'email' === $type ? 'deleted@site.invalid' : '';
	}

	/**
	 * Describes the plugin's data handling in the site's privacy policy draft.
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__( 'When you withdraw from a contract with this shop, we record the name and email address you give, the order you are withdrawing from, which items and quantities you declared, the time we received the declaration, and anything you chose to write in your own words. We do not store your IP address against the declaration.', 'fdesign-withdrawal-button' ) . '</p>'
			. '<p>' . esc_html__( 'We keep these records because a withdrawal declaration is a legal act, and the record is our evidence that we received it and acted on it. That means we may keep a declaration even after other data about you has been deleted, though we can strip your name and address from it on request.', 'fdesign-withdrawal-button' ) . '</p>'
			. '<p>' . esc_html__( 'Links we email you so you can open your order without an account are stored only as one-way hashes, never in readable form, and expire within half an hour.', 'fdesign-withdrawal-button' ) . '</p>'
			. '<p>' . esc_html__( 'If we delete a declaration - because it was a duplicate, or was not genuine - a copy of what it contained is written to our shop software\'s log first, so that no record can disappear without trace. Those logs are kept for a limited period and then removed automatically.', 'fdesign-withdrawal-button' ) . '</p>';

		wp_add_privacy_policy_content(
			__( 'FDesign Withdrawal Button for WooCommerce', 'fdesign-withdrawal-button' ),
			wp_kses_post( $content )
		);
	}
}
