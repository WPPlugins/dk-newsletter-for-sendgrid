<?php
/**
 * Emails screen.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class List_Table_Emails extends List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'email',
				'plural'   => 'emails',
				'ajax'     => false,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No emails found.', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'name'       => __( 'Name', 'dk-newsletter-for-sendgrid' ),
			'email_type' => __( 'Email type', 'dk-newsletter-for-sendgrid' ),
			'status'     => __( 'Status', 'dk-newsletter-for-sendgrid' ),
			'subject'    => __( 'Subject', 'dk-newsletter-for-sendgrid' ),
			'system_key' => __( 'System key', 'dk-newsletter-for-sendgrid' ),
			'updated_at' => __( 'Updated', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'name', false ),
			'email_type' => array( 'email_type', false ),
			'updated_at' => array( 'updated_at', true ),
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
	 * @return array<string,string>
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = isset( $_REQUEST['email_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['email_type'] ) ) : '';
		if ( ! isset( Types::choices()[ $current ] ) ) {
			$current = '';
		}
		$counts = Templates::type_counts();
		$base   = admin_url( 'admin.php?page=dknm-nlsg-emails' );
		$views  = array(
			'all' => $this->view_link( $base, 'email_type', '', $current, __( 'All', 'dk-newsletter-for-sendgrid' ), array_sum( $counts ) ),
		);
		foreach ( array( 'transactional', 'marketing' ) as $key ) {
			$views[ $key ] = $this->view_link( $base, 'email_type', $key, $current, Types::label( $key ), $counts[ $key ] ?? 0 );
		}
		return $views;
	}

	public function process_bulk_action() {
		if ( 'delete' !== $this->current_action() ) {
			return;
		}
		$this->verify_bulk();
		$ids = $this->selected_ids();
		if ( ! $ids ) {
			Admin::flash( 'warning', __( 'Select at least one email.', 'dk-newsletter-for-sendgrid' ) );
			$this->redirect_clean();
		}
		foreach ( $ids as $id ) {
			Templates::delete( $id );
		}
		Admin::flash(
			'success',
			sprintf(
				/* translators: %s: number of emails */
				_n( '%s email deleted.', '%s emails deleted.', count( $ids ), 'dk-newsletter-for-sendgrid' ),
				number_format_i18n( count( $ids ) )
			)
		);
		$this->redirect_clean();
	}

	public function prepare_items() {
		$per_page = 20;
		list( $orderby, $order ) = $this->order_args( array( 'name', 'email_type', 'updated_at' ), 'name', 'ASC' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email_type = isset( $_REQUEST['email_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['email_type'] ) ) : '';
		$result     = Templates::query(
			array(
				'paged'      => $this->paged(),
				'per_page'   => $per_page,
				'search'     => $this->search_term(),
				'orderby'    => $orderby,
				'order'      => $order,
				'email_type' => $email_type,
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
		$edit    = admin_url( 'admin.php?page=dknm-nlsg-emails&action=edit&id=' . (int) $item['id'] );
		$delete  = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-emails&action=delete&id=' . (int) $item['id'] ), 'dknm_nlsg_delete_template_' . (int) $item['id'] );
		$copy    = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-emails&action=duplicate&id=' . (int) $item['id'] ), 'dknm_nlsg_duplicate_template_' . (int) $item['id'] );
		$actions = array(
			'edit'      => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'dk-newsletter-for-sendgrid' ) . '</a>',
			'duplicate' => '<a href="' . esc_url( $copy ) . '">' . esc_html__( 'Duplicate', 'dk-newsletter-for-sendgrid' ) . '</a>',
			'delete'    => '<a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'dk-newsletter-for-sendgrid' ) . '</a>',
		);
		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $item['name'] ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_email_type( $item ) {
		return esc_html( Types::label( Types::from_template( $item ) ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_status( $item ) {
		return Templates::is_published( $item )
			? esc_html__( 'Published', 'dk-newsletter-for-sendgrid' )
			: esc_html__( 'Draft', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_subject( $item ) {
		return esc_html( $item['subject'] );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_system_key( $item ) {
		if ( 'transactional' !== Types::from_template( $item ) ) {
			return '—';
		}
		return esc_html( $item['system_key'] );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_updated_at( $item ) {
		return esc_html( Time::format_mysql( (string) $item['updated_at'], false, true ) );
	}
}
