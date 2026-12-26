<?php
/**
 * Lists screen.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class List_Table_Lists extends List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'list',
				'plural'   => 'lists',
				'ajax'     => false,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No lists found.', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'           => '<input type="checkbox" />',
			'name'         => __( 'Name', 'dk-newsletter-for-sendgrid' ),
			'slug'         => __( 'Slug', 'dk-newsletter-for-sendgrid' ),
			'subscribers'  => __( 'Subscribed', 'dk-newsletter-for-sendgrid' ),
			'unsubscribed' => __( 'Unsubscribed', 'dk-newsletter-for-sendgrid' ),
			'hard_bounce'  => __( 'Hard bounced', 'dk-newsletter-for-sendgrid' ),
			'created_at'   => __( 'Created', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'name', false ),
			'slug'       => array( 'slug', false ),
			'created_at' => array( 'created_at', false ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'delete' => __( 'Delete', 'dk-newsletter-for-sendgrid' ),
		);
	}

	protected function get_primary_column_name() {
		return 'name';
	}

	/**
	 * @param string $which
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filled = isset( $_REQUEST['filled'] ) ? sanitize_key( wp_unslash( $_REQUEST['filled'] ) ) : '';
		echo '<label class="screen-reader-text" for="dknm-nlsg-filter-filled">' . esc_html__( 'Filter by subscribers', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select name="filled" id="dknm-nlsg-filter-filled">';
		echo '<option value="">' . esc_html__( 'All lists', 'dk-newsletter-for-sendgrid' ) . '</option>';
		echo '<option value="has" ' . selected( $filled, 'has', false ) . '>' . esc_html__( 'Has subscribers', 'dk-newsletter-for-sendgrid' ) . '</option>';
		echo '<option value="empty" ' . selected( $filled, 'empty', false ) . '>' . esc_html__( 'Empty', 'dk-newsletter-for-sendgrid' ) . '</option>';
		echo '</select> ';
		submit_button( __( 'Filter', 'dk-newsletter-for-sendgrid' ), '', 'filter_action', false );
	}

	public function process_bulk_action() {
		if ( 'delete' !== $this->current_action() ) {
			return;
		}
		$this->verify_bulk();
		$ids = $this->selected_ids();
		if ( ! $ids ) {
			Admin::flash( 'warning', __( 'Select at least one list.', 'dk-newsletter-for-sendgrid' ) );
			$this->redirect_clean();
		}
		foreach ( $ids as $id ) {
			Lists::delete( $id );
		}
		Admin::flash(
			'success',
			sprintf(
				/* translators: %s: number of lists */
				_n( '%s list deleted.', '%s lists deleted.', count( $ids ), 'dk-newsletter-for-sendgrid' ),
				number_format_i18n( count( $ids ) )
			)
		);
		$this->redirect_clean();
	}

	public function prepare_items() {
		$per_page = 20;
		list( $orderby, $order ) = $this->order_args( array( 'name', 'slug', 'created_at' ), 'name', 'ASC' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filled = isset( $_REQUEST['filled'] ) ? sanitize_key( wp_unslash( $_REQUEST['filled'] ) ) : '';
		if ( ! in_array( $filled, array( 'has', 'empty' ), true ) ) {
			$filled = '';
		}
		$result      = Lists::query(
			array(
				'paged'    => $this->paged(),
				'per_page' => $per_page,
				'search'   => $this->search_term(),
				'orderby'  => $orderby,
				'order'    => $order,
				'filled'   => $filled,
			)
		);
		$this->items = $result['rows'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_name( $item ) {
		$edit   = admin_url( 'admin.php?page=dknm-nlsg-lists&action=edit&id=' . (int) $item['id'] );
		$delete = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-lists&action=delete&id=' . (int) $item['id'] ), 'dknm_nlsg_delete_list_' . (int) $item['id'] );
		$actions = array(
			'edit'   => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'dk-newsletter-for-sendgrid' ) . '</a>',
			'delete' => '<a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'dk-newsletter-for-sendgrid' ) . '</a>',
		);
		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $item['name'] ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_slug( $item ) {
		return '<code>' . esc_html( $item['slug'] ) . '</code>';
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_subscribers( $item ) {
		return esc_html( number_format_i18n( (int) $item['subscriber_count'] ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_unsubscribed( $item ) {
		return esc_html( number_format_i18n( (int) ( $item['unsubscribed_count'] ?? 0 ) ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_hard_bounce( $item ) {
		return esc_html( number_format_i18n( (int) ( $item['hard_bounce_count'] ?? 0 ) ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_created_at( $item ) {
		return esc_html( Time::format_mysql( (string) $item['created_at'], false, true ) );
	}
}
