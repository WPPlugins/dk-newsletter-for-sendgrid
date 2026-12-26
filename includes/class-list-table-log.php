<?php
/**
 * Send log screen.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class List_Table_Log extends List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No sends yet. A test is recorded here even when sending is off.', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'created_at' => __( 'When', 'dk-newsletter-for-sendgrid' ),
			'status'     => __( 'Status', 'dk-newsletter-for-sendgrid' ),
			'context'    => __( 'Kind', 'dk-newsletter-for-sendgrid' ),
			'subject'    => __( 'Subject', 'dk-newsletter-for-sendgrid' ),
			'recipient'  => __( 'To', 'dk-newsletter-for-sendgrid' ),
			'recipients' => __( 'Count', 'dk-newsletter-for-sendgrid' ),
			'detail'     => __( 'Detail', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts  = Log::counts();
		$base    = admin_url( 'admin.php?page=dknm-nlsg-log' );
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array(
			'all'     => $this->view_link( $base, 'status', '', $current, __( 'All', 'dk-newsletter-for-sendgrid' ), $counts['all'] ),
			'sent'    => $this->view_link( $base, 'status', 'sent', $current, __( 'Sent', 'dk-newsletter-for-sendgrid' ), $counts['sent'] ),
			'failed'  => $this->view_link( $base, 'status', 'failed', $current, __( 'Failed', 'dk-newsletter-for-sendgrid' ), $counts['failed'] ),
			'blocked' => $this->view_link( $base, 'status', 'blocked', $current, __( 'Blocked', 'dk-newsletter-for-sendgrid' ), $counts['blocked'] ),
		);
	}

	public function prepare_items() {
		$per_page = 20;
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $status, array( 'sent', 'failed', 'blocked' ), true ) ) {
			$status = '';
		}
		list( $orderby, $order ) = $this->order_args( array( 'created_at' ), 'created_at', 'DESC' );
		$result = Log::query( $this->search_term(), $status, $per_page, $this->paged(), $orderby, $order );
		$this->items = $result['items'];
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
	public function column_created_at( $item ) {
		return esc_html( Time::format_mysql( (string) $item['created_at'], true, false ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_status( $item ) {
		$labels = array(
			'sent'    => __( 'Sent', 'dk-newsletter-for-sendgrid' ),
			'failed'  => __( 'Failed', 'dk-newsletter-for-sendgrid' ),
			'blocked' => __( 'Blocked', 'dk-newsletter-for-sendgrid' ),
		);
		$status = (string) $item['status'];
		return esc_html( $labels[ $status ] ?? $status );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_context( $item ) {
		$labels = array(
			'test'     => __( 'Test', 'dk-newsletter-for-sendgrid' ),
			'campaign' => __( 'Campaign', 'dk-newsletter-for-sendgrid' ),
			'system'   => __( 'System', 'dk-newsletter-for-sendgrid' ),
		);
		$context = (string) $item['context'];
		return esc_html( $labels[ $context ] ?? $context );
	}

	/**
	 * @param array<string,mixed> $item
	 * @param string              $column
	 */
	public function column_default( $item, $column ) {
		return esc_html( (string) ( $item[ $column ] ?? '' ) );
	}
}
