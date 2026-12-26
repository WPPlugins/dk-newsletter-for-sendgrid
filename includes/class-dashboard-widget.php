<?php
/**
 * Email widget for the WordPress dashboard and the Send dashboard.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dashboard_Widget {

	/**
	 * Period forced by the dashboard Ajax request.
	 *
	 * @var string|null
	 */
	private static $period_override = null;

	/**
	 * Send-dashboard layout forced by the dashboard Ajax request.
	 *
	 * @var bool|null
	 */
	private static $send_override = null;

	public static function register() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'dknm_nlsg_list_growth',
			__( 'Email Metrics', 'dk-newsletter-for-sendgrid' ),
			array( self::class, 'list_growth' ),
			null,
			null,
			'normal'
		);
		wp_add_dashboard_widget(
			'dknm_nlsg_emails_sent',
			__( 'Emails Sent', 'dk-newsletter-for-sendgrid' ),
			array( self::class, 'emails_sent' ),
			null,
			null,
			'side'
		);
	}

	public static function list_growth() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return;
		}
		if ( ! self::is_send_dashboard() ) {
			echo '<h3 class="dknm-nlsg-dash-heading">' . esc_html__( 'List Growth', 'dk-newsletter-for-sendgrid' ) . '</h3>';
		}
		self::list_growth_body();
		if ( self::is_send_dashboard() ) {
			return;
		}
		echo '<h3 class="dknm-nlsg-dash-heading dknm-nlsg-dash-section">' . esc_html__( 'Latest Campaign', 'dk-newsletter-for-sendgrid' ) . '</h3>';
		$campaign = Stats::latest_campaign();
		if ( ! $campaign ) {
			echo '<p>' . esc_html__( 'No marketing campaign has been sent.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		self::campaign( $campaign, true );
	}

	private static function list_growth_body() {
		$period = self::current_period();
		$series = Stats::series( $period );
		$change = (int) $series['change'];
		$sign   = $change > 0 ? '+' : '';
		self::periods( $period );
		$pending = (int) ( $series['pending'] ?? 0 );
		echo '<p class="dknm-nlsg-dash-total"><strong>' . esc_html( number_format_i18n( (int) $series['total'] ) ) . '</strong> ';
		echo '<span>' . esc_html( $sign . number_format_i18n( $change ) ) . '</span> ';
		echo esc_html__( 'subscribers at the end of this period. The change is since it started.', 'dk-newsletter-for-sendgrid' );
		echo ' <span class="dknm-nlsg-pending-note">' . esc_html( sprintf(
			/* translators: %s: number of pending subscribers */
			_n( '%s pending, not counted as a subscriber.', '%s pending, not counted as subscribers.', $pending, 'dk-newsletter-for-sendgrid' ),
			number_format_i18n( $pending )
		) ) . '</span></p>';
		self::chart( $series['points'] );
	}

	public static function emails_sent() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return;
		}
		$period   = self::current_period();
		$sent     = Stats::sent_by_kind( $period );
		$campaign = Stats::latest_campaign();
		self::periods( $period );
		echo '<table class="widefat striped"><tbody>';
		foreach ( array(
			'system'        => __( 'System', 'dk-newsletter-for-sendgrid' ),
			'transactional' => __( 'Transactional', 'dk-newsletter-for-sendgrid' ),
			'marketing'     => __( 'Marketing', 'dk-newsletter-for-sendgrid' ),
		) as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( number_format_i18n( (int) $sent[ $key ] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( self::is_send_dashboard() && $campaign ) {
			echo '<h3 class="dknm-nlsg-dash-heading dknm-nlsg-dash-section">' . esc_html__( 'Latest Campaign', 'dk-newsletter-for-sendgrid' ) . '</h3>';
			self::campaign( $campaign, false );
		}
	}

	/**
	 * @return string Period key.
	 */
	public static function current_period() {
		if ( is_string( self::$period_override ) ) {
			return Stats::period( self::$period_override );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested = isset( $_GET['dknm_nlsg_period'] ) ? sanitize_key( wp_unslash( $_GET['dknm_nlsg_period'] ) ) : '';
		$known     = array_key_exists( $requested, Stats::periods() );
		if ( self::is_send_dashboard() ) {
			$user_id = get_current_user_id();
			if ( $user_id && $known ) {
				return $requested;
			}
			if ( $user_id ) {
				$stored = (string) get_user_meta( $user_id, 'dknm_nlsg_dashboard_period', true );
				if ( array_key_exists( $stored, Stats::periods() ) ) {
					return $stored;
				}
			}
		}
		return Stats::period( $known ? $requested : 'month' );
	}

	/**
	 * Send → Dashboard is the only screen that remembers the date range.
	 */
	private static function is_send_dashboard() {
		if ( null !== self::$send_override ) {
			return self::$send_override;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 'dknm-nlsg' === $page;
	}

	/**
	 * Replace the date-range widgets without reloading the screen.
	 */
	public static function ajax_period() {
		check_ajax_referer( 'dknm_nlsg_dashboard_period', 'nonce' );
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot view these totals.', 'dk-newsletter-for-sendgrid' ) ), 403 );
		}
		$period = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : '';
		if ( ! array_key_exists( $period, Stats::periods() ) ) {
			wp_send_json_error( array( 'message' => __( 'That date range is not available.', 'dk-newsletter-for-sendgrid' ) ), 400 );
		}
		$send = isset( $_POST['screen'] ) && 'send' === sanitize_key( wp_unslash( $_POST['screen'] ) );
		self::$period_override = $period;
		self::$send_override   = $send;
		if ( $send ) {
			$user_id = get_current_user_id();
			if ( $user_id ) {
				update_user_meta( $user_id, 'dknm_nlsg_dashboard_period', $period );
			}
		}
		ob_start();
		self::list_growth();
		$growth = (string) ob_get_clean();
		ob_start();
		self::emails_sent();
		$sent = (string) ob_get_clean();
		self::$period_override = null;
		self::$send_override   = null;
		wp_send_json_success(
			array(
				'period'  => $period,
				'widgets' => array(
					'dknm_nlsg_list_growth' => $growth,
					'dknm_nlsg_emails_sent' => $sent,
				),
			)
		);
	}

	/**
	 * @param string $period Period key.
	 */
	public static function periods( $period ) {
		echo '<nav class="dknm-nlsg-periods" aria-label="' . esc_attr__( 'Date range', 'dk-newsletter-for-sendgrid' ) . '">';
		foreach ( Stats::periods() as $key => $label ) {
			$url   = add_query_arg( 'dknm_nlsg_period', $key );
			$class = ( $key === $period ) ? ' is-current' : '';
			echo '<a class="dknm-nlsg-period' . esc_attr( $class ) . '" data-period="' . esc_attr( $key ) . '" href="' . esc_url( $url ) . '"' . ( $key === $period ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * @param array<int,array{label:string,value:int,pending?:int}> $points
	 */
	private static function chart( array $points ) {
		if ( ! $points ) {
			echo '<p>' . esc_html__( 'No subscribers in this period.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		$values = array();
		foreach ( $points as $point ) {
			$values[] = (int) $point['value'] + (int) ( $point['pending'] ?? 0 );
		}
		$max    = max( $values );
		$span   = max( 1, $max );
		$width  = 640;
		$height = 188;
		$left   = 52;
		$right  = 8;
		$top    = 12;
		$plot_h = 128;
		$base   = $top + $plot_h;
		$count  = count( $points );
		$gap    = 4;
		$plot_w = $width - $left - $right;
		$bar    = ( $plot_w - ( $gap * max( 0, $count - 1 ) ) ) / max( 1, $count );
		$ticks  = array_values( array_unique( array( 0, (int) round( $max / 2 ), $max ) ) );
		$shown  = self::chart_label_indexes( $count );
		echo '<p class="dknm-nlsg-chart-key"><span><i class="dknm-nlsg-swatch dknm-nlsg-swatch-subscribed"></i>' . esc_html__( 'Subscribers', 'dk-newsletter-for-sendgrid' ) . '</span>';
		echo '<span><i class="dknm-nlsg-swatch dknm-nlsg-swatch-pending"></i>' . esc_html__( 'Pending', 'dk-newsletter-for-sendgrid' ) . '</span></p>';
		echo '<div class="dknm-nlsg-chart-frame">';
		echo '<svg class="dknm-nlsg-chart" viewBox="0 0 ' . esc_attr( (string) $width ) . ' ' . esc_attr( (string) $height ) . '" role="img">';
		echo '<title>' . esc_html__( 'Subscribed list size, with pending shown separately', 'dk-newsletter-for-sendgrid' ) . '</title>';
		echo '<line x1="' . esc_attr( (string) $left ) . '" y1="' . esc_attr( (string) $top ) . '" x2="' . esc_attr( (string) $left ) . '" y2="' . esc_attr( (string) $base ) . '" stroke="#c3c4c7" stroke-width="1"/>';
		echo '<line x1="' . esc_attr( (string) $left ) . '" y1="' . esc_attr( (string) $base ) . '" x2="' . esc_attr( (string) ( $width - $right ) ) . '" y2="' . esc_attr( (string) $base ) . '" stroke="#c3c4c7" stroke-width="1"/>';
		foreach ( $ticks as $tick ) {
			$tick_y = $base - ( ( $tick / $span ) * $plot_h );
			echo '<text x="' . esc_attr( (string) ( $left - 8 ) ) . '" y="' . esc_attr( (string) round( $tick_y + 4, 1 ) ) . '" text-anchor="end" font-size="11" font-family="Arial, sans-serif" fill="#50575e">' . esc_html( number_format_i18n( $tick ) ) . '</text>';
		}
		$x = $left;
		foreach ( $points as $index => $point ) {
			$value   = (int) $point['value'];
			$pending = (int) ( $point['pending'] ?? 0 );
			$sum     = $value + $pending;
			$sum_h   = $sum > 0 ? max( 2, (int) round( ( $sum / $span ) * $plot_h ) ) : 2;
			$pend_h  = ( $pending > 0 && $sum > 0 ) ? (int) round( ( $pending / $sum ) * $sum_h ) : 0;
			if ( $pending > 0 && $pend_h < 8 && $sum_h > 12 ) {
				$pend_h = 8;
			}
			$sub_h = max( 0, $sum_h - $pend_h );
			$width_attr = (string) round( max( 1, $bar - 0.5 ), 2 );
			$x_attr     = (string) round( $x, 2 );
			$tip        = $point['label'] . ': ' . sprintf(
				/* translators: 1: subscribed count, 2: pending count */
				__( '%1$s subscribers, %2$s pending', 'dk-newsletter-for-sendgrid' ),
				number_format_i18n( $value ),
				number_format_i18n( $pending )
			);
			if ( $sub_h > 0 ) {
				echo '<rect x="' . esc_attr( $x_attr ) . '" y="' . esc_attr( (string) ( $base - $sub_h ) ) . '" width="' . esc_attr( $width_attr ) . '" height="' . esc_attr( (string) $sub_h ) . '" fill="#1d4e89"><title>' . esc_html( $tip ) . '</title></rect>';
			}
			if ( $pend_h > 0 ) {
				echo '<rect x="' . esc_attr( $x_attr ) . '" y="' . esc_attr( (string) ( $base - $sub_h - $pend_h ) ) . '" width="' . esc_attr( $width_attr ) . '" height="' . esc_attr( (string) $pend_h ) . '" fill="#dba617"><title>' . esc_html( $tip ) . '</title></rect>';
			}
			if ( in_array( $index, $shown, true ) ) {
				echo '<text x="' . esc_attr( (string) round( $x + ( $bar / 2 ), 2 ) ) . '" y="' . esc_attr( (string) ( $base + 16 ) ) . '" text-anchor="middle" font-size="11" font-family="Arial, sans-serif" fill="#50575e">' . esc_html( $point['label'] ) . '</text>';
			}
			$x += $bar + $gap;
		}
		echo '</svg></div>';
		echo '<table class="dknm-nlsg-chart-data"><caption class="screen-reader-text">' . esc_html__( 'List size', 'dk-newsletter-for-sendgrid' ) . '</caption><thead><tr><th>' . esc_html__( 'Period', 'dk-newsletter-for-sendgrid' ) . '</th><th>' . esc_html__( 'Subscribers', 'dk-newsletter-for-sendgrid' ) . '</th><th>' . esc_html__( 'Pending', 'dk-newsletter-for-sendgrid' ) . '</th></tr></thead><tbody>';
		foreach ( $points as $point ) {
			echo '<tr><th scope="row">' . esc_html( $point['label'] ) . '</th><td>' . esc_html( number_format_i18n( (int) $point['value'] ) ) . '</td><td>' . esc_html( number_format_i18n( (int) ( $point['pending'] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * First, last, and a few labels between them so the axis stays readable.
	 *
	 * @return array<int,int>
	 */
	private static function chart_label_indexes( $count ) {
		$count = (int) $count;
		if ( $count < 1 ) {
			return array();
		}
		if ( $count <= 8 ) {
			return range( 0, $count - 1 );
		}
		$indexes = array( 0, $count - 1 );
		$slots   = 4;
		for ( $i = 1; $i <= $slots; $i++ ) {
			$indexes[] = (int) round( ( $count - 1 ) * ( $i / ( $slots + 1 ) ) );
		}
		$indexes = array_values( array_unique( $indexes ) );
		sort( $indexes );
		return $indexes;
	}

	/**
	 * @param array<string,mixed> $campaign
	 * @param bool                $home     Home widget hides the unsubs count.
	 */
	private static function campaign( array $campaign, $home ) {
		$results = isset( $campaign['results'] ) && is_array( $campaign['results'] ) ? $campaign['results'] : array();
		$sent    = (int) ( $results['sent'] ?? 0 );
		$opens   = (int) ( $results['opens'] ?? 0 );
		$clicks  = (int) ( $results['clicks'] ?? 0 );
		$unsubs  = (int) ( $results['unsubs'] ?? 0 );
		$links   = ( isset( $results['links'] ) && is_array( $results['links'] ) ) ? $results['links'] : array();
		echo '<p class="dknm-nlsg-campaign-name"><a href="' . esc_url( admin_url( 'admin.php?page=dknm-nlsg-campaigns&action=edit&id=' . (int) $campaign['id'] ) ) . '">' . esc_html( Tracking::name( $campaign ) ) . '</a>';
		if ( ! empty( $results['sent_at'] ) ) {
			echo ' <span>' . esc_html( Time::format_mysql( (string) $results['sent_at'], true, false ) ) . '</span>';
		}
		echo '</p>';
		echo '<div class="dknm-nlsg-stats">';
		self::stat( __( 'Sent', 'dk-newsletter-for-sendgrid' ), number_format_i18n( $sent ) );
		if ( $home ) {
			self::stat( __( 'Unique Opens', 'dk-newsletter-for-sendgrid' ), number_format_i18n( $opens ), self::rate( $opens, $sent ) );
			self::stat( __( 'Unique Clicks', 'dk-newsletter-for-sendgrid' ), number_format_i18n( $clicks ), self::rate( $clicks, $sent ) );
		} else {
			self::stat( __( 'Opens', 'dk-newsletter-for-sendgrid' ), number_format_i18n( $opens ), self::rate( $opens, $sent ) );
			self::stat( __( 'Clicks', 'dk-newsletter-for-sendgrid' ), number_format_i18n( $clicks ), self::rate( $clicks, $sent ) );
			self::stat( __( 'Unsubs', 'dk-newsletter-for-sendgrid' ), number_format_i18n( $unsubs ) );
		}
		echo '</div>';
		if ( $home ) {
			echo '<p class="description">' . esc_html__( 'Opens and clicks count each subscriber once. The percentage uses messages sent. Each link counts a subscriber once. Unsubscribe and preference visits count as clicks.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Opens and clicks count each subscriber once. The percentage uses messages sent. Each link counts a subscriber once. Unsubscribe and preference visits count as clicks.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		self::link_table( $links );
	}

	/**
	 * @param array<int,array<string,mixed>> $links
	 */
	private static function link_table( array $links ) {
		$heading = __( 'Clicks', 'dk-newsletter-for-sendgrid' );
		echo '<h3 class="dknm-nlsg-dash-heading">' . esc_html( $heading ) . '</h3>';
		if ( ! $links ) {
			echo '<p>' . esc_html__( 'No clicks yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped dknm-nlsg-clicks"><thead><tr>';
		echo '<th>' . esc_html__( 'Page', 'dk-newsletter-for-sendgrid' ) . '</th>';
		echo '<th>' . esc_html( $heading ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $links as $link ) {
			$url   = (string) ( $link['url'] ?? '' );
			$label = (string) ( $link['label'] ?? '' );
			if ( '' === $label ) {
				$label = $url;
			}
			$count = esc_html( number_format_i18n( (int) ( $link['clicks'] ?? 0 ) ) );
			$tip   = esc_attr( $url );
			if ( 'unsubscribe' === (string) ( $link['kind'] ?? '' ) ) {
				$cell = '<span title="' . $tip . '">' . esc_html( $label ) . '</span>';
			} else {
				$cell = '<a href="' . esc_url( $url ) . '" title="' . $tip . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
			}
			echo '<tr><td>' . $cell . '</td><td>' . $count . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
	}

	private static function stat( $label, $value, $rate = '' ) {
		echo '<div class="dknm-nlsg-stat"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong>';
		if ( '' !== $rate ) {
			echo '<em>' . esc_html( $rate ) . '</em>';
		}
		echo '</div>';
	}

	private static function rate( $part, $whole ) {
		if ( $whole < 1 ) {
			return '—';
		}
		return number_format_i18n( ( 100 * $part ) / $whole, 1 ) . '%';
	}
}
