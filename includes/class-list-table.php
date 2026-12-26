<?php
/**
 * Shared behavior for the Send admin lists.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

abstract class List_Table extends \WP_List_Table {

	/**
	 * @param array<string,mixed> $args
	 */
	public function __construct( $args ) {
		parent::__construct( $args );
	}

	/**
	 * Custom admin screens do not register columns on the screen object.
	 * Store them here so the grid, sort links, and row cells render.
	 *
	 * @return array<int,mixed>
	 */
	protected function get_column_info() {
		if ( ! isset( $this->_column_headers ) || ! is_array( $this->_column_headers ) ) {
			$this->_column_headers = array(
				$this->get_columns(),
				array(),
				$this->get_sortable_columns(),
				$this->get_primary_column_name(),
			);
		}
		return parent::get_column_info();
	}

	/**
	 * Core hides search when the list is empty. These screens keep it visible.
	 *
	 * @param string $text
	 * @param string $input_id
	 */
	public function search_box( $text, $input_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_REQUEST['orderby'] ) ) {
			echo '<input type="hidden" name="orderby" value="' . esc_attr( sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) ) . '" />';
		}
		if ( ! empty( $_REQUEST['order'] ) ) {
			echo '<input type="hidden" name="order" value="' . esc_attr( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) . '" />';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$input_id .= '-search-input';
		echo '<p class="search-box">';
		echo '<label class="screen-reader-text" for="' . esc_attr( $input_id ) . '">' . esc_html( $text ) . ':</label>';
		echo '<input type="search" id="' . esc_attr( $input_id ) . '" name="s" value="' . esc_attr( $this->search_term() ) . '" />';
		submit_button( $text, '', '', false, array( 'id' => 'search-submit' ) );
		echo '</p>';
	}

	/**
	 * @param array<int,string> $allowed
	 * @return array{0:string,1:string}
	 */
	protected function order_args( array $allowed, $default, $default_order = 'ASC' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : $default;
		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = $default;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = isset( $_REQUEST['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) : $default_order;
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = $default_order;
		}
		return array( $orderby, $order );
	}

	protected function search_term() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
	}

	protected function paged() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_REQUEST['paged'] ) ? max( 1, (int) $_REQUEST['paged'] ) : 1;
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="id[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * @return array<int,int>
	 */
	protected function selected_ids() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_REQUEST['id'] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['id'] ) ) ) );
	}

	protected function verify_bulk() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			wp_die( esc_html__( 'You cannot manage DK Newsletter for SendGrid.', 'dk-newsletter-for-sendgrid' ) );
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );
	}

	protected function redirect_clean() {
		wp_safe_redirect( remove_query_arg( array( 'action', 'action2', 'id', '_wpnonce', '_wp_http_referer' ) ) );
		exit;
	}

	protected function view_link( $base, $key, $value, $current, $label, $count ) {
		$url   = '' === $value ? $base : add_query_arg( $key, $value, $base );
		$class = $current === $value ? ' class="current"' : '';
		return '<a href="' . esc_url( $url ) . '"' . $class . '>' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span></a>';
	}
}
