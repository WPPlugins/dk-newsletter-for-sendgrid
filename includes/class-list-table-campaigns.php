<?php
/**
 * Campaigns screen.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class List_Table_Campaigns extends List_Table {

	/**
	 * @var array<int,array{sent:int,opens:int,clicks:int,unsubs:int,bounces:int,links:int}>
	 */
	private $metrics = array();

	/**
	 * @var array<int,array<int,array{url:string,label:string,kind:string,clicks:int}>>
	 */
	private $click_links = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'campaign',
				'plural'   => 'campaigns',
				'ajax'     => false,
			)
		);
	}

	public function no_items() {
		if ( 'completed' === self::requested_view() ) {
			esc_html_e( 'No completed campaigns.', 'dk-newsletter-for-sendgrid' );
			return;
		}
		esc_html_e( 'No active campaigns.', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		if ( 'completed' === self::requested_view() ) {
			return array(
				'name'       => __( 'Name', 'dk-newsletter-for-sendgrid' ),
				'email_type' => __( 'Email', 'dk-newsletter-for-sendgrid' ),
				'schedule'   => __( 'Schedule', 'dk-newsletter-for-sendgrid' ),
				'sent_at'    => __( 'Sent at', 'dk-newsletter-for-sendgrid' ),
				'sent'       => __( 'Sent', 'dk-newsletter-for-sendgrid' ),
				'opens'      => __( 'Opens', 'dk-newsletter-for-sendgrid' ),
				'clicks'     => __( 'Clicks', 'dk-newsletter-for-sendgrid' ),
				'unsubs'     => __( 'Unsubs', 'dk-newsletter-for-sendgrid' ),
				'bounces'    => __( 'Bounces', 'dk-newsletter-for-sendgrid' ),
			);
		}
		return array(
			'cb'         => '<input type="checkbox" />',
			'name'       => __( 'Name', 'dk-newsletter-for-sendgrid' ),
			'email_type' => __( 'Email', 'dk-newsletter-for-sendgrid' ),
			'schedule'   => __( 'Schedule', 'dk-newsletter-for-sendgrid' ),
			'status'     => __( 'Send', 'dk-newsletter-for-sendgrid' ),
			'next_run'   => __( 'Next run', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'name', false ),
			'email_type' => array( 'email_type', false ),
			'status'     => array( 'status', false ),
			'updated_at' => array( 'updated_at', true ),
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		if ( 'completed' === self::requested_view() ) {
			return array();
		}
		return array(
			'draft'     => __( 'Move to draft', 'dk-newsletter-for-sendgrid' ),
			'scheduled' => __( 'Schedule', 'dk-newsletter-for-sendgrid' ),
			'paused'    => __( 'Pause', 'dk-newsletter-for-sendgrid' ),
			'delete'    => __( 'Delete', 'dk-newsletter-for-sendgrid' ),
		);
	}

	protected function get_primary_column_name() {
		return 'name';
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$current = self::requested_view();
		$counts  = Campaigns::view_counts();
		$base    = admin_url( 'admin.php?page=dknm-nlsg-campaigns' );
		return array(
			'active'    => $this->view_link( $base, 'view', '', 'completed' === $current ? 'completed' : '', __( 'Active Campaigns', 'dk-newsletter-for-sendgrid' ), $counts['active'] ),
			'completed' => $this->view_link( $base, 'view', 'completed', 'completed' === $current ? 'completed' : '', __( 'Completed Campaigns', 'dk-newsletter-for-sendgrid' ), $counts['completed'] ),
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
		$current = isset( $_REQUEST['email_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['email_type'] ) ) : '';
		echo '<label class="screen-reader-text" for="dknm-nlsg-filter-email-type">' . esc_html__( 'Filter by email type', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select name="email_type" id="dknm-nlsg-filter-email-type">';
		echo '<option value="">' . esc_html__( 'All email types', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( Types::choices() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'dk-newsletter-for-sendgrid' ), '', 'filter_action', false );
	}

	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! in_array( $action, array( 'delete', 'draft', 'scheduled', 'paused' ), true ) ) {
			return;
		}
		$this->verify_bulk();
		$ids = $this->selected_ids();
		if ( ! $ids ) {
			Admin::flash( 'warning', __( 'Select at least one campaign.', 'dk-newsletter-for-sendgrid' ) );
			$this->redirect_clean();
		}
		$updated = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			$campaign = Campaigns::get( $id );
			if ( $campaign && Campaigns::locked( $campaign ) ) {
				++$skipped;
				continue;
			}
			if ( 'delete' === $action ) {
				Campaigns::delete( $id );
				++$updated;
				continue;
			}
			if ( 'scheduled' === $action && ! self::campaign_email_published( $id ) ) {
				++$skipped;
				continue;
			}
			Campaigns::set_status( $id, $action );
			++$updated;
		}
		if ( $updated ) {
			Admin::flash(
				'success',
				sprintf(
					/* translators: %s: number of campaigns */
					_n( '%s campaign updated.', '%s campaigns updated.', $updated, 'dk-newsletter-for-sendgrid' ),
					number_format_i18n( $updated )
				)
			);
		}
		if ( $skipped ) {
			Admin::flash(
				'warning',
				sprintf(
					/* translators: %s: number of campaigns */
					_n( '%s campaign was left unchanged.', '%s campaigns were left unchanged.', $skipped, 'dk-newsletter-for-sendgrid' ),
					number_format_i18n( $skipped )
				)
			);
		}
		$this->redirect_clean();
	}

	public function prepare_items() {
		$per_page = 20;
		list( $orderby, $order ) = $this->order_args( array( 'name', 'email_type', 'status', 'updated_at' ), 'updated_at', 'DESC' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email_type = isset( $_REQUEST['email_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['email_type'] ) ) : '';
		$result     = Campaigns::query(
			array(
				'paged'      => $this->paged(),
				'per_page'   => $per_page,
				'search'     => $this->search_term(),
				'orderby'    => $orderby,
				'order'      => $order,
				'status'     => $status,
				'email_type' => $email_type,
				'view'       => self::requested_view(),
			)
		);
		$this->items = $result['rows'];
		if ( 'completed' === self::requested_view() ) {
			$this->metrics     = Stats::metrics_map();
			$this->click_links = Stats::clicks_by_campaign();
		}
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
		$view = admin_url( 'admin.php?page=dknm-nlsg-campaigns&action=edit&id=' . (int) $item['id'] );
		if ( Campaigns::locked( $item ) ) {
			$actions = array(
				'view' => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'dk-newsletter-for-sendgrid' ) . '</a>',
			);
			return '<strong><a class="row-title" href="' . esc_url( $view ) . '">' . esc_html( Tracking::name( $item ) ) . '</a></strong>' . $this->row_actions( $actions );
		}
		$delete  = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-campaigns&action=delete&id=' . (int) $item['id'] ), 'dknm_nlsg_delete_campaign_' . (int) $item['id'] );
		$actions = array(
			'edit'   => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'Edit', 'dk-newsletter-for-sendgrid' ) . '</a>',
			'delete' => '<a href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'dk-newsletter-for-sendgrid' ) . '</a>',
		);
		return '<strong><a class="row-title" href="' . esc_url( $view ) . '">' . esc_html( Tracking::name( $item ) ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_email_type( $item ) {
		$email_id = (int) ( $item['template_id'] ?? 0 );
		$email    = $email_id ? Templates::get( $email_id ) : null;
		if ( ! $email ) {
			return esc_html__( '—', 'dk-newsletter-for-sendgrid' );
		}
		$url = admin_url( 'admin.php?page=dknm-nlsg-emails&action=edit&id=' . (int) $email['id'] );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $email['name'] ) . '</a>';
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_schedule( $item ) {
		return 'recurring' === $item['type']
			? esc_html__( 'Recurring', 'dk-newsletter-for-sendgrid' )
			: esc_html__( 'One-off', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_status( $item ) {
		return esc_html( Campaigns::send_label( $item ) );
	}

	/**
	 * A campaign can be scheduled only when its email is published.
	 *
	 * @param int $id Campaign id.
	 */
	private static function campaign_email_published( $id ) {
		$campaign = Campaigns::get( (int) $id );
		if ( ! $campaign || empty( $campaign['template_id'] ) ) {
			return false;
		}
		$email = Templates::get( (int) $campaign['template_id'] );
		return $email && Templates::is_published( $email );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_next_run( $item ) {
		return esc_html( Campaigns::next_run( $item ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_updated_at( $item ) {
		return esc_html( Time::format_mysql( (string) $item['updated_at'], false, true ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_sent_at( $item ) {
		$sent = Time::format_mysql( (string) ( $item['send_at'] ?? '' ), true, true );
		return '' !== $sent ? esc_html( $sent ) : '—';
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_sent( $item ) {
		return esc_html( $this->metric_number( $item, 'sent' ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_opens( $item ) {
		return esc_html( $this->metric_number( $item, 'opens' ) );
	}

	/**
	 * Unique recipients. The hover lists each link and how many people clicked it.
	 *
	 * @param array<string,mixed> $item
	 */
	public function column_clicks( $item ) {
		$id    = (int) $item['id'];
		$links = $this->click_links[ $id ] ?? array();
		$text  = $this->metric_number( $item, 'clicks' );
		if ( ! $links ) {
			return esc_html( $text );
		}
		$rows = '';
		foreach ( $links as $link ) {
			$label = (string) ( $link['label'] ?? '' );
			if ( '' === $label ) {
				$label = (string) ( $link['url'] ?? '' );
			}
			$address = (string) ( $link['url'] ?? '' );
			if ( 'unsubscribe' === (string) ( $link['kind'] ?? '' ) || '' === $address ) {
				$name = '<span title="' . esc_attr( $address ) . '">' . esc_html( $label ) . '</span>';
			} else {
				$name = '<a href="' . esc_url( $address ) . '" title="' . esc_attr( $address ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
			}
			$rows .= '<span class="dknm-nlsg-click-tip-row">' . $name . '<strong>' . esc_html( number_format_i18n( (int) ( $link['clicks'] ?? 0 ) ) ) . '</strong></span>';
		}
		return '<span class="dknm-nlsg-click-tip" tabindex="0">' . esc_html( $text ) . '<span class="dknm-nlsg-click-tip-list" role="tooltip">' . $rows . '</span></span>';
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_unsubs( $item ) {
		return esc_html( $this->metric_number( $item, 'unsubs' ) );
	}

	/**
	 * @param array<string,mixed> $item
	 */
	public function column_bounces( $item ) {
		return esc_html( $this->metric_number( $item, 'bounces' ) );
	}

	/**
	 * @param array<string,mixed> $item
	 * @param string              $key   sent, opens, clicks, unsubs, or bounces.
	 */
	private function metric_number( array $item, $key ) {
		$id = (int) $item['id'];
		$m  = $this->metrics[ $id ] ?? array();
		return number_format_i18n( (int) ( $m[ $key ] ?? 0 ) );
	}

	/**
	 * Active is the schedule. Completed is each send.
	 */
	private static function requested_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( $_REQUEST['view'] ) ) : '';
		return 'completed' === $view ? 'completed' : 'active';
	}
}
