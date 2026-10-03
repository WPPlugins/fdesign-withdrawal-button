<?php
/**
 * The withdrawal request model.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Represents a single withdrawal request.
 *
 * Datetimes are held as UTC "Y-m-d H:i:s" strings, matching how they are
 * stored. Anything user-facing must run them through wp_date() so the
 * acknowledgement shows the site's local time.
 */
class FDWB_Request {

	const STATUS_PENDING  = 'pending';
	const STATUS_ACCEPTED = 'accepted';
	const STATUS_REJECTED = 'rejected';

	const TYPE_FULL      = 'full';
	const TYPE_PARTIAL   = 'partial';
	const TYPE_UNMATCHED = 'unmatched';

	/**
	 * Row id. Zero for a request that has not been saved yet.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Human-readable reference, e.g. FDWB-7F3A2C.
	 *
	 * @var string
	 */
	public $reference = '';

	/**
	 * Integrity hash over the declaration as it was received.
	 *
	 * @var string
	 */
	public $receipt_hash = '';

	/**
	 * Linked WooCommerce order id, or null for an unmatched declaration.
	 *
	 * @var int|null
	 */
	public $order_id = null;

	/**
	 * Name as given by the customer.
	 *
	 * @var string
	 */
	public $customer_name = '';

	/**
	 * Contact email as given by the customer.
	 *
	 * @var string
	 */
	public $customer_email = '';

	/**
	 * Whether the customer proved control of the email address.
	 *
	 * @var bool
	 */
	public $is_verified = false;

	/**
	 * One of the TYPE_* constants.
	 *
	 * @var string
	 */
	public $request_type = self::TYPE_FULL;

	/**
	 * Snapshot of the withdrawn line items.
	 *
	 * Each entry: array{item_id:int, product_id:int, name:string, qty:int}.
	 * No monetary amount is kept here on purpose - see
	 * FDWB_Form_Handler::build_selection().
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $items = array();

	/**
	 * Free-text declaration, used when no order could be matched.
	 *
	 * @var string
	 */
	public $declaration = '';

	/**
	 * Optional reason given by the customer.
	 *
	 * @var string
	 */
	public $reason = '';

	/**
	 * One of the STATUS_* constants.
	 *
	 * @var string
	 */
	public $status = self::STATUS_PENDING;

	/**
	 * Whether the request arrived inside the withdrawal window.
	 *
	 * Recorded at submission time so a later settings change cannot rewrite
	 * history. This is evidence, not a live calculation.
	 *
	 * @var bool
	 */
	public $window_ok = false;

	/**
	 * UTC datetime the request was received.
	 *
	 * @var string
	 */
	public $received_at = '';

	/**
	 * UTC datetime the request was decided, if it has been.
	 *
	 * @var string|null
	 */
	public $decided_at = null;

	/**
	 * User id that made the decision.
	 *
	 * @var int|null
	 */
	public $decided_by = null;

	/**
	 * Internal note recorded with the decision.
	 *
	 * @var string
	 */
	public $decision_note = '';

	/**
	 * How the request was created: "form" or "admin".
	 *
	 * @var string
	 */
	public $created_via = 'form';

	/**
	 * Builds a request from a database row.
	 *
	 * @param object|array $row Row as returned by $wpdb.
	 * @return FDWB_Request
	 */
	public static function from_row( $row ) {
		$row     = (object) $row;
		$request = new self();

		$request->id             = isset( $row->id ) ? (int) $row->id : 0;
		$request->reference      = isset( $row->reference ) ? (string) $row->reference : '';
		$request->receipt_hash   = isset( $row->receipt_hash ) ? (string) $row->receipt_hash : '';
		$request->order_id       = ! empty( $row->order_id ) ? (int) $row->order_id : null;
		$request->customer_name  = isset( $row->customer_name ) ? (string) $row->customer_name : '';
		$request->customer_email = isset( $row->customer_email ) ? (string) $row->customer_email : '';
		$request->is_verified    = ! empty( $row->is_verified );
		$request->request_type   = isset( $row->request_type ) ? (string) $row->request_type : self::TYPE_FULL;
		$request->declaration    = isset( $row->declaration ) ? (string) $row->declaration : '';
		$request->reason         = isset( $row->reason ) ? (string) $row->reason : '';
		$request->status         = isset( $row->status ) ? (string) $row->status : self::STATUS_PENDING;
		$request->window_ok      = ! empty( $row->window_ok );
		$request->received_at    = isset( $row->received_at ) ? (string) $row->received_at : '';
		$request->decided_at     = ! empty( $row->decided_at ) ? (string) $row->decided_at : null;
		$request->decided_by     = ! empty( $row->decided_by ) ? (int) $row->decided_by : null;
		$request->decision_note  = isset( $row->decision_note ) ? (string) $row->decision_note : '';
		$request->created_via    = isset( $row->created_via ) ? (string) $row->created_via : 'form';

		$items = array();
		if ( ! empty( $row->items ) ) {
			$decoded = json_decode( (string) $row->items, true );
			if ( is_array( $decoded ) ) {
				$items = $decoded;
			}
		}
		$request->items = $items;

		return $request;
	}

	/**
	 * Returns the request as an array ready for $wpdb insert or update.
	 *
	 * @return array<string, mixed>
	 */
	public function to_row() {
		return array(
			'reference'      => $this->reference,
			'receipt_hash'   => $this->receipt_hash,
			'order_id'       => $this->order_id,
			'customer_name'  => $this->customer_name,
			'customer_email' => $this->customer_email,
			'email_hash'     => self::hash_email( $this->customer_email ),
			'is_verified'    => $this->is_verified ? 1 : 0,
			'request_type'   => $this->request_type,
			'items'          => $this->items ? wp_json_encode( $this->items ) : null,
			'declaration'    => $this->declaration,
			'reason'         => $this->reason,
			'status'         => $this->status,
			'window_ok'      => $this->window_ok ? 1 : 0,
			'received_at'    => $this->received_at,
			'decided_at'     => $this->decided_at,
			'decided_by'     => $this->decided_by,
			'decision_note'  => $this->decision_note,
			'created_via'    => $this->created_via,
		);
	}

	/**
	 * Hashes an email address for indexed lookups.
	 *
	 * Lets the plugin find a customer's own records without indexing the
	 * address itself, and without exposing it through a lookup endpoint.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public static function hash_email( $email ) {
		return hash( 'sha256', strtolower( trim( (string) $email ) ) );
	}

	/**
	 * A stand-in request, for rendering an email with nothing behind it.
	 *
	 * WooCommerce 11 previews emails by constructing the class and calling
	 * `get_content_html()` directly, without ever going through `trigger()`.
	 * The templates then dereference a request that was never set, and the
	 * preview pane fills with a fatal error where the reference should be -
	 * which is what a merchant sees when they open Settings, Emails to check
	 * the wording.
	 *
	 * Sample values rather than empty ones, so the preview shows the shape of
	 * a real message.
	 *
	 * @return FDWB_Request
	 */
	public static function sample() {
		$request                 = new self();
		$request->reference      = 'FDWB-000000';
		$request->customer_name  = __( 'Sample Customer', 'fdesign-withdrawal-button' );
		$request->customer_email = 'customer@example.com';
		$request->is_verified    = true;
		$request->window_ok      = true;
		$request->request_type   = self::TYPE_PARTIAL;
		$request->received_at    = gmdate( 'Y-m-d H:i:s' );
		$request->receipt_hash   = str_repeat( '0', 64 );
		$request->items          = array(
			array(
				'item_id'    => 0,
				'product_id' => 0,
				'name'       => __( 'Sample product', 'fdesign-withdrawal-button' ),
				'qty'        => 1,
			),
		);

		return $request;
	}

	/**
	 * Human-readable label for a request status.
	 *
	 * The same three labels were already written out in the list table and the
	 * order metabox. They live here now so a fourth copy does not appear every
	 * time a new screen needs them.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function get_status_label( $status ) {
		$labels = array(
			self::STATUS_PENDING  => __( 'Pending', 'fdesign-withdrawal-button' ),
			self::STATUS_ACCEPTED => __( 'Accepted', 'fdesign-withdrawal-button' ),
			self::STATUS_REJECTED => __( 'Rejected', 'fdesign-withdrawal-button' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Generates a unique, human-quotable reference.
	 *
	 * @return string
	 */
	public static function generate_reference() {
		$prefix = apply_filters( 'fdwb_reference_prefix', 'FDWB' );

		return sprintf(
			'%s-%s',
			$prefix,
			strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 6 ) )
		);
	}

	/**
	 * Computes the integrity hash for this declaration.
	 *
	 * Covers exactly what the customer declared and when it arrived. Printed on
	 * the acknowledgement, so a customer holding that email can later show the
	 * record was not edited afterwards. Salted with the site's own key, so the
	 * hash cannot be recomputed by anyone without access to the installation.
	 *
	 * @return string
	 */
	public function compute_receipt_hash() {
		$payload = wp_json_encode(
			array(
				'reference'   => $this->reference,
				'order_id'    => $this->order_id,
				'email'       => strtolower( trim( $this->customer_email ) ),
				'items'       => $this->items,
				'declaration' => $this->declaration,
				'received_at' => $this->received_at,
			)
		);

		return hash_hmac( 'sha256', (string) $payload, wp_salt( 'auth' ) );
	}

	/**
	 * The receipt timestamp rendered in the site's timezone.
	 *
	 * Stored in UTC, shown local. The acknowledgement is the customer's
	 * evidence that they declared in time, so the time they read has to be the
	 * one they would recognise.
	 *
	 * @param string $format Optional date format.
	 * @return string
	 */
	public function get_received_local( $format = '' ) {
		if ( '' === $this->received_at ) {
			return '';
		}

		if ( '' === $format ) {
			$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		}

		return wp_date( $format, strtotime( $this->received_at . ' UTC' ) );
	}

	/**
	 * Total number of units covered by this request.
	 *
	 * @return int
	 */
	public function get_total_quantity() {
		$total = 0;

		foreach ( $this->items as $item ) {
			$total += isset( $item['qty'] ) ? (int) $item['qty'] : 0;
		}

		return $total;
	}

	/**
	 * Whether the request is still awaiting a decision.
	 *
	 * @return bool
	 */
	public function is_pending() {
		return self::STATUS_PENDING === $this->status;
	}
}
