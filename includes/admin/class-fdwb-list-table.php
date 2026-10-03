<?php
/**
 * The withdrawal requests queue.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists withdrawal requests for the shop to work through.
 */
class FDWB_List_Table extends WP_List_Table {

	/**
	 * Total rows matching the current filter.
	 *
	 * @var int
	 */
	private $total = 0;

	/**
	 * Sets up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'fdwb_request',
				'plural'   => 'fdwb_requests',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Column definitions.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'reference'   => __( 'Reference', 'fdesign-withdrawal-button' ),
			'customer'    => __( 'Customer', 'fdesign-withdrawal-button' ),
			'order'       => __( 'Order', 'fdesign-withdrawal-button' ),
			'items'       => __( 'Declared', 'fdesign-withdrawal-button' ),
			'window'      => __( 'Window', 'fdesign-withdrawal-button' ),
			'status'      => __( 'Status', 'fdesign-withdrawal-button' ),
			'received_at' => __( 'Received', 'fdesign-withdrawal-button' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string, array>
	 */
	public function get_sortable_columns() {
		return array(
			'reference'   => array( 'reference', false ),
			'order'       => array( 'order_id', false ),
			'status'      => array( 'status', false ),
			'received_at' => array( 'received_at', true ),
		);
	}

	/**
	 * Status filter links above the table.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$current = $this->current_status();
		$base    = admin_url( 'admin.php?page=fdwb-requests' );

		$counts = array(
			''                            => FDWB_Repository::count(),
			FDWB_Request::STATUS_PENDING  => FDWB_Repository::count( FDWB_Request::STATUS_PENDING ),
			FDWB_Request::STATUS_ACCEPTED => FDWB_Repository::count( FDWB_Request::STATUS_ACCEPTED ),
			FDWB_Request::STATUS_REJECTED => FDWB_Repository::count( FDWB_Request::STATUS_REJECTED ),
		);

		$labels = array(
			''                            => __( 'All', 'fdesign-withdrawal-button' ),
			FDWB_Request::STATUS_PENDING  => __( 'Pending', 'fdesign-withdrawal-button' ),
			FDWB_Request::STATUS_ACCEPTED => __( 'Accepted', 'fdesign-withdrawal-button' ),
			FDWB_Request::STATUS_REJECTED => __( 'Rejected', 'fdesign-withdrawal-button' ),
		);

		$views = array();

		foreach ( $labels as $key => $label ) {
			$url = '' === $key ? $base : add_query_arg( 'status', $key, $base );

			$views[ $key ? $key : 'all' ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current"' : '',
				esc_html( $label ),
				(int) $counts[ $key ]
			);
		}

		return $views;
	}

	/**
	 * The status currently being filtered on.
	 *
	 * @return string
	 */
	private function current_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	}

	/**
	 * Loads the rows.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 20;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list controls.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'received_at';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';

		$result = FDWB_Repository::query(
			array(
				'status'   => $this->current_status(),
				'search'   => $search,
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);

		$this->items = $result['items'];
		$this->total = $result['total'];

		$this->set_pagination_args(
			array(
				'total_items' => $this->total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $this->total / $per_page ),
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
	}

	/**
	 * Message shown when nothing matches.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No withdrawal requests yet.', 'fdesign-withdrawal-button' );
	}

	/**
	 * Reference column, with the row actions.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_reference( $item ) {
		$url = add_query_arg(
			array(
				'page'    => 'fdwb-requests',
				'request' => $item->id,
			),
			admin_url( 'admin.php' )
		);

		$actions = array(
			'view' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'View', 'fdesign-withdrawal-button' )
			),
		);

		return sprintf(
			'<strong><a href="%1$s">%2$s</a></strong>%3$s',
			esc_url( $url ),
			esc_html( $item->reference ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Customer column.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_customer( $item ) {
		$out  = esc_html( $item->customer_name );
		$out .= '<br /><small>' . esc_html( $item->customer_email ) . '</small>';

		if ( ! $item->is_verified ) {
			$out .= '<br /><span class="fdwb-flag fdwb-flag--warn">'
				. esc_html__( 'Not verified', 'fdesign-withdrawal-button' )
				. '</span>';
		}

		return $out;
	}

	/**
	 * Order column.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_order( $item ) {
		if ( ! $item->order_id ) {
			return '<span class="fdwb-flag fdwb-flag--warn">'
				. esc_html__( 'Needs matching', 'fdesign-withdrawal-button' )
				. '</span>';
		}

		$order = wc_get_order( $item->order_id );

		if ( ! $order ) {
			return esc_html__( 'Order deleted', 'fdesign-withdrawal-button' );
		}

		// get_formatted_order_total() returns markup - the currency symbol is
		// wrapped for styling and RTL. Escaping it as text printed the tags to
		// the merchant instead of the amount. wp_kses_post() keeps the price
		// and strips anything that has no business in a table cell.
		return sprintf(
			'<a href="%1$s">%2$s</a><br /><small>%3$s</small>',
			esc_url( $order->get_edit_order_url() ),
			esc_html( $order->get_order_number() ),
			wp_kses_post( $order->get_formatted_order_total() )
		);
	}

	/**
	 * Declared items column.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_items( $item ) {
		if ( FDWB_Request::TYPE_UNMATCHED === $item->request_type ) {
			return '<em>' . esc_html__( 'Free-text declaration', 'fdesign-withdrawal-button' ) . '</em>';
		}

		$badge = FDWB_Request::TYPE_PARTIAL === $item->request_type
			? __( 'Partial', 'fdesign-withdrawal-button' )
			: __( 'Full', 'fdesign-withdrawal-button' );

		return sprintf(
			'<span class="fdwb-flag">%1$s</span><br /><small>%2$s</small>',
			esc_html( $badge ),
			esc_html(
				sprintf(
					/* translators: %d: number of units */
					_n( '%d unit', '%d units', $item->get_total_quantity(), 'fdesign-withdrawal-button' ),
					$item->get_total_quantity()
				)
			)
		);
	}

	/**
	 * Window column.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_window( $item ) {
		// An unmatched declaration has no order behind it, so there is no
		// deadline to have missed. Saying "out of time" there states as fact
		// something nobody has established, and invites a rejection the shop
		// cannot defend. Say what is true: it is not known yet.
		if ( FDWB_Request::TYPE_UNMATCHED === $item->request_type || ! $item->order_id ) {
			return '<span class="fdwb-flag fdwb-flag--unknown">'
				. esc_html__( 'Not known yet', 'fdesign-withdrawal-button' )
				. '</span>';
		}

		if ( $item->window_ok ) {
			return '<span class="fdwb-flag fdwb-flag--ok">'
				. esc_html__( 'In time', 'fdesign-withdrawal-button' )
				. '</span>';
		}

		return '<span class="fdwb-flag fdwb-flag--warn">'
			. esc_html__( 'Out of time', 'fdesign-withdrawal-button' )
			. '</span>';
	}

	/**
	 * Status column.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_status( $item ) {
		$map = array(
			FDWB_Request::STATUS_PENDING  => array( __( 'Pending', 'fdesign-withdrawal-button' ), 'pending' ),
			FDWB_Request::STATUS_ACCEPTED => array( __( 'Accepted', 'fdesign-withdrawal-button' ), 'ok' ),
			FDWB_Request::STATUS_REJECTED => array( __( 'Rejected', 'fdesign-withdrawal-button' ), 'warn' ),
		);

		$data = isset( $map[ $item->status ] ) ? $map[ $item->status ] : $map[ FDWB_Request::STATUS_PENDING ];

		return sprintf(
			'<span class="fdwb-flag fdwb-flag--%1$s">%2$s</span>',
			esc_attr( $data[1] ),
			esc_html( $data[0] )
		);
	}

	/**
	 * Received column.
	 *
	 * @param FDWB_Request $item Row.
	 * @return string
	 */
	public function column_received_at( $item ) {
		return esc_html( $item->get_received_local() );
	}

	/**
	 * Fallback for any column without a handler.
	 *
	 * @param FDWB_Request $item        Row.
	 * @param string       $column_name Column key.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return isset( $item->$column_name ) ? esc_html( (string) $item->$column_name ) : '';
	}
}
