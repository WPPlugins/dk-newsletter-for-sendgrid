<?php
/**
 * Subscribers screen.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class List_Table_Subscribers extends List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'subscriber',
				'plural'   => 'subscribers',
				'ajax'     => false,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No subscribers found.', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'email'      => __( 'Email', 'dk-newsletter-for-sendgrid' ),
			'first_name' => __( 'Name', 'dk-newsletter-for-sendgrid' ),
			'status'     => __( 'Status', 'dk-newsletter-for-sendgrid' ),
			'topics'     => __( 'Topics', 'dk-newsletter-for-sendgrid' ),
			'user'       => __( 'WordPress user', 'dk-newsletter-for-sendgrid' ),
			'created_at' => __( 'Created', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'email'      => array( 'email', false ),
			'first_name' => array( 'first_name', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'subscribe'   => __( 'Mark subscribed', 'dk-newsletter-for-sendgrid' ),
			'confirm'     => __( 'Confirm', 'dk-newsletter-for-sendgrid' ),
			'unsubscribe' => __( 'Unsubscribe', 'dk-newsletter-for-sendgrid' ),
			'delete'      => __( 'Delete', 'dk-newsletter-for-sendgrid' ),
		);
	}

	protected function get_primary_column_name() {
		return 'email';
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		if ( ! in_array( $current, array( 'subscribed', 'pending', 'unsubscribed', 'hard_bounce' ), true ) ) {
			$current = '';
		}
		$counts = Subscribers::status_counts();
		$base   = admin_url( 'admin.php?page=dknm-nlsg-subscribers' );
		return array(
			'all'          => $this->view_link( $base, 'status', '', $current, __( 'All', 'dk-newsletter-for-sendgrid' ), array_sum( $counts ) ),
			'subscribed'   => $this->view_link( $base, 'status', 'subscribed', $current, __( 'Subscribed', 'dk-newsletter-for-sendgrid' ), $counts['subscribed'] ),
			'pending'      => $this->view_link( $base, 'status', 'pending', $current, __( 'Pending', 'dk-newsletter-for-sendgrid' ), $counts['pending'] ),
			'unsubscribed' => $this->view_link( $base, 'status', 'unsubscribed', $current, __( 'Unsubscribed', 'dk-newsletter-for-sendgrid' ), $counts['unsubscribed'] ),
			'hard_bounce'  => $this->view_link( $base, 'status', 'hard_bounce', $current, __( 'Hard bounced', 'dk-newsletter-for-sendgrid' ), $counts['hard_bounce'] ),
		);
	}

	/**
	 * @param string $which
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$list_id = isset( $_REQUEST['list_id'] ) ? (int) $_REQUEST['list_id'] : 0;
		echo '<label class="screen-reader-text" for="dknm-nlsg-filter-list">' . esc_html__( 'Filter by list', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select name="list_id" id="dknm-nlsg-filter-list">';
		echo '<option value="0">' . esc_html__( 'All lists', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( Lists::all() as $list ) {
			echo '<option value="' . esc_attr( (string) $list['id'] ) . '" ' . selected( $list_id, (int) $list['id'], false ) . '>' . esc_html( $list['name'] ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'dk-newsletter-for-sendgrid' ), '', 'filter_action', false );
	}

	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! in_array( $action, array( 'delete', 'subscribe', 'unsubscribe', 'confirm' ), true ) ) {
			return;
		}
		$this->verify_bulk();
		$ids = $this->selected_ids();
		if ( ! $ids ) {
			Admin::flash( 'warning', __( 'Select at least one subscriber.', 'dk-newsletter-for-sendgrid' ) );
			$this->redirect_clean();
		}
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				Subscribers::delete( $id );
			} elseif ( 'unsubscribe' === $action ) {
				Subscribers::set_status( $id, 'unsubscribed', 0, '', 'admin' );
			} elseif ( 'subscribe' === $action ) {
				Subscribers::set_status( $id, 'subscribed' );
			} else {
				Subscribers::confirm( $id );
			}
		}
		Admin::flash(
			'success',
			sprintf(
				/* translators: %s: number of subscribers */
				_n( '%s subscriber updated.', '%s subscribers updated.', count( $ids ), 'dk-newsletter-for-sendgrid' ),
				number_format_i18n( count( $ids ) )
			)
		);
		$this->redirect_clean();
	}

	public function prepare_items() {
		$per_page = 20;
		list( $orderby, $order ) = $this->order_args( array( 'email', 'first_name', 'status', 'created_at' ), 'created_at', 'DESC' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$list_id = isset( $_REQUEST['list_id'] ) ? (int) $_REQUEST['list_id'] : 0;
		$result  = Subscribers::query(
			array(
				'paged'    => $this->paged(),
				'per_page' => $per_page,
				'search'   => $this->search_term(),
				'orderby'  => $orderby,
				'order'    => $order,
				'status'   => $status,
				'list_id'  => $list_id,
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
	public function column_email( $item ) {
		$edit    = admin_url( 'admin.php?page=dknm-nlsg-subscribers&action=edit&id=' . (int) $item['id'] );
		$delete  = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-subscribers&action=delete&id=' . (int) $item['id'] ), 'dknm_nlsg_delete_subscriber_' . (int) $item['id'] );
		$actions = array(
			'edit'   => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'dk-newsletter-for-sendgrid' ) . '</a>',
		);
		$token = isset( $item['token'] ) ? (string) $item['token'] : '';
		if ( strlen( $token ) >= 20 ) {
			$preferences = Renderer::action_url( 'preferences', $token );
			$actions['preferences'] = '<a href="' . esc_url( $preferences ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Preference Page', 'dk-newsletter-for-sendgrid' ) . '</a>';
		}
		$actions['delete'] = '<a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'dk-newsletter-for-sendgrid' ) . '</a>';
		if ( 'pending' === $item['status'] ) {
			$confirm = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-subscribers&action=confirm&id=' . (int) $item['id'] ), 'dknm_nlsg_confirm_subscriber_' . (int) $item['id'] );
			$ordered = array(
				'edit' => $actions['edit'],
			);
			if ( isset( $actions['preferences'] ) ) {
				$ordered['preferences'] = $actions['preferences'];
			}
			$ordered['confirm'] = '<a href="' . esc_url( $confirm ) . '">' . esc_html__( 'Confirm', 'dk-newsletter-for-sendgrid' ) . '</a>';
			$ordered['delete']  = $actions['delete'];
			$actions            = $ordered;
		}
		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $item['email'] ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_first_name( $item ) {
		return esc_html( trim( $item['first_name'] . ' ' . $item['last_name'] ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_status( $item ) {
		return esc_html( Subscribers::status_label( $item ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_topics( $item ) {
		if ( ! empty( $item['all_categories'] ) ) {
			return esc_html__( 'All categories', 'dk-newsletter-for-sendgrid' );
		}
		return esc_html( (string) count( Subscribers::category_ids( (int) $item['id'] ) ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_user( $item ) {
		if ( empty( $item['user_id'] ) ) {
			return '';
		}
		return '<a href="' . esc_url( get_edit_user_link( (int) $item['user_id'] ) ) . '">#' . esc_html( (string) $item['user_id'] ) . '</a>';
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_created_at( $item ) {
		return esc_html( Time::format_mysql( (string) $item['created_at'], false, true ) );
	}
}
