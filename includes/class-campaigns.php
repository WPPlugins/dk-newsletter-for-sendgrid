<?php
/**
 * One-off and recurring campaigns.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Campaigns {

	public static function all() {
		$table = Installer::table( 'campaigns' );
		return DB::get_results( 'SELECT * FROM %i ORDER BY updated_at DESC', array( $table ) );
	}

	/**
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( $args = array() ) {
		$table    = Installer::table( 'campaigns' );
		$paged    = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$offset   = ( $paged - 1 ) * $per_page;
		$allowed  = array( 'name', 'email_type', 'status', 'updated_at' );
		$orderby  = in_array( $args['orderby'] ?? '', $allowed, true ) ? $args['orderby'] : 'updated_at';
		$order    = ( isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ) ? 'ASC' : 'DESC';
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$status   = sanitize_key( (string) ( $args['status'] ?? '' ) );
		$type     = sanitize_key( (string) ( $args['email_type'] ?? '' ) );
		$view     = 'completed' === sanitize_key( (string) ( $args['view'] ?? '' ) ) ? 'completed' : 'active';
		$where    = array( '1=1' );
		$params   = array( $table );
		if ( 'completed' === $view ) {
			$where[] = "status IN ('completed','sending')";
		} else {
			$where[] = "parent_id = 0 AND status NOT IN ('completed','sending')";
		}
		if ( '' !== $search ) {
			$like     = '%' . DB::esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR subject LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( 'active' === $view && in_array( $status, array( 'draft', 'scheduled', 'paused', 'queued' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( isset( Types::choices()[ $type ] ) ) {
			$where[]  = 'email_type = %s';
			$params[] = $type;
		}
		$where_sql = implode( ' AND ', $where );
		$order_sql = 'ASC' === $order ? 'ASC' : 'DESC';
		$count_sql = "SELECT COUNT(*) FROM %i WHERE {$where_sql}";
		$list_sql  = "SELECT * FROM %i WHERE {$where_sql} ORDER BY %i {$order_sql} LIMIT %d OFFSET %d";
		$total     = (int) DB::get_var( $count_sql, $params );
		$rows      = DB::get_results( $list_sql, array_merge( $params, array( $orderby, $per_page, $offset ) ) );
		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * @return array{active:int,completed:int}
	 */
	public static function view_counts() {
		$table  = Installer::table( 'campaigns' );
		$active = (int) DB::get_var( "SELECT COUNT(*) FROM %i WHERE parent_id = 0 AND status NOT IN ('completed','sending')", array( $table ) );
		$done   = (int) DB::get_var( "SELECT COUNT(*) FROM %i WHERE status IN ('completed','sending')", array( $table ) );
		return array(
			'active'    => $active,
			'completed' => $done,
		);
	}

	/**
	 * A completed send, or a send that is still going out, cannot be edited.
	 *
	 * @param array<string,mixed> $campaign Campaign row.
	 */
	public static function locked( array $campaign ) {
		if ( (int) ( $campaign['parent_id'] ?? 0 ) > 0 ) {
			return true;
		}
		return in_array( (string) ( $campaign['status'] ?? '' ), array( 'completed', 'sending' ), true );
	}

	public static function get( $id ) {
		$table = Installer::table( 'campaigns' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE id = %d', array( $table, $id ) );
		return $row ? $row : null;
	}

	/**
	 * @param array<string,mixed> $data
	 * @return int|\WP_Error
	 */
	public static function save( array $data, $id = 0 ) {
		$name = sanitize_text_field( $data['name'] ?? '' );
		if ( '' === $name ) {
			return new \WP_Error( 'dknm_nlsg_campaign_name', __( 'A campaign needs a name.', 'dk-newsletter-for-sendgrid' ) );
		}
		$type = ( $data['type'] ?? '' ) === 'recurring' ? 'recurring' : 'one_off';
		if ( isset( $data['email_type'] ) && '' !== (string) $data['email_type'] ) {
			$email_type = Types::sanitize( $data['email_type'] );
		} elseif ( 'static' === ( $data['content_mode'] ?? '' ) ) {
			$email_type = empty( $data['commercial'] ) ? 'transactional' : 'marketing';
		} else {
			$email_type = 'newsletter';
		}
		$mode   = Types::is_digest( $email_type ) ? 'digest' : 'static';
		$status = sanitize_key( $data['status'] ?? 'draft' );
		if ( ! in_array( $status, array( 'draft', 'scheduled', 'paused', 'queued' ), true ) ) {
			$status = 'draft';
		}
		if ( $id ) {
			$existing = self::get( $id );
			if ( $existing && self::locked( $existing ) ) {
				return new \WP_Error( 'dknm_nlsg_campaign_locked', __( 'This campaign has been sent and cannot be edited.', 'dk-newsletter-for-sendgrid' ) );
			}
		}
		$recurrence = sanitize_key( $data['recurrence'] ?? 'weekly' );
		if ( ! in_array( $recurrence, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			$recurrence = 'weekly';
		}
		$time = (string) ( $data['send_time'] ?? '09:00' );
		if ( ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
			$time = '09:00';
		}
		$send_at = null;
		if ( ! empty( $data['send_at'] ) ) {
			$local = \DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', (string) $data['send_at'], wp_timezone() );
			if ( $local ) {
				$send_at = $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			}
		}

		$row = array(
			'name'         => $name,
			'subject'      => sanitize_text_field( $data['subject'] ?? '' ),
			'preheader'    => sanitize_text_field( $data['preheader'] ?? '' ),
			'type'         => $type,
			'email_type'   => $email_type,
			'content_mode' => $mode,
			'template_id'  => (int) ( $data['template_id'] ?? 0 ),
			'list_id'      => (int) ( $data['list_id'] ?? 0 ),
			'status'       => $status,
			'commercial'   => Types::is_commercial( $email_type ) ? 1 : 0,
			'recurrence'   => $recurrence,
			'day_of'       => max( 0, min( 28, (int) ( $data['day_of'] ?? 1 ) ) ),
			'send_time'    => $time,
			'send_at'      => $send_at,
			'utm_source'   => sanitize_text_field( $data['utm_source'] ?? '' ),
			'utm_medium'   => sanitize_text_field( $data['utm_medium'] ?? '' ),
			'utm_campaign' => sanitize_text_field( $data['utm_campaign'] ?? '' ),
			'utm_content'  => sanitize_text_field( $data['utm_content'] ?? '' ),
			'updated_at'   => current_time( 'mysql', true ),
		);

		$table = Installer::table( 'campaigns' );
		if ( array_key_exists( 'body', $data ) ) {
			$row['body'] = wp_kses_post( $data['body'] );
		}
		if ( $id ) {
			DB::update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		if ( ! array_key_exists( 'body', $data ) ) {
			$row['body'] = '';
		}
		$row['created_at'] = current_time( 'mysql', true );
		DB::insert( $table, $row );
		return DB::insert_id();
	}

	public static function delete( $id ) {
		$row = self::get( $id );
		if ( $row && self::locked( $row ) ) {
			return;
		}
		DB::delete( Installer::table( 'campaigns' ), array( 'id' => (int) $id ) );
	}

	public static function set_status( $id, $status ) {
		$status = sanitize_key( (string) $status );
		if ( ! in_array( $status, array( 'draft', 'scheduled', 'paused', 'queued' ), true ) ) {
			return;
		}
		$row = self::get( $id );
		if ( ! $row || self::locked( $row ) ) {
			return;
		}
		DB::update(
			Installer::table( 'campaigns' ),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Mark one send finished. The active schedule is left as it is.
	 *
	 * @param int $id Campaign id.
	 */
	public static function complete( $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			return;
		}
		DB::update(
			Installer::table( 'campaigns' ),
			array(
				'status'     => 'completed',
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Completed row for one occurrence of an active campaign. Created once.
	 *
	 * @param array<string,mixed> $parent     Active campaign.
	 * @param string              $occurrence Site-local Y-m-d H:i slot.
	 * @param int|null            $stamp      Unix time for the frozen name.
	 * @return array<string,mixed>|null
	 */
	public static function record_issue( array $parent, $occurrence, $stamp = null ) {
		$parent_id  = (int) ( $parent['id'] ?? 0 );
		$occurrence = substr( sanitize_text_field( (string) $occurrence ), 0, 32 );
		if ( $parent_id < 1 || '' === $occurrence ) {
			return null;
		}
		$existing = self::issue_for( $parent_id, $occurrence );
		if ( $existing ) {
			return $existing;
		}
		if ( null === $stamp ) {
			$stamp = self::occurrence_stamp( $occurrence );
		}
		$stamp = (int) $stamp;
		if ( $stamp < 1 ) {
			$stamp = time();
		}
		$name = Tracking::name( $parent, $stamp );
		if ( strlen( $name ) > 191 ) {
			$name = substr( $name, 0, 191 );
		}
		$now = current_time( 'mysql', true );
		$row = array(
			'parent_id'    => $parent_id,
			'occurrence'   => $occurrence,
			'name'         => $name,
			'subject'      => (string) ( $parent['subject'] ?? '' ),
			'preheader'    => (string) ( $parent['preheader'] ?? '' ),
			'type'         => (string) ( $parent['type'] ?? 'recurring' ),
			'email_type'   => (string) ( $parent['email_type'] ?? 'newsletter' ),
			'content_mode' => (string) ( $parent['content_mode'] ?? 'digest' ),
			'body'         => (string) ( $parent['body'] ?? '' ),
			'template_id'  => (int) ( $parent['template_id'] ?? 0 ),
			'list_id'      => (int) ( $parent['list_id'] ?? 0 ),
			'status'       => 'sending',
			'commercial'   => (int) ( $parent['commercial'] ?? 1 ),
			'recurrence'   => (string) ( $parent['recurrence'] ?? 'weekly' ),
			'day_of'       => (int) ( $parent['day_of'] ?? 1 ),
			'send_time'    => (string) ( $parent['send_time'] ?? '09:00' ),
			'send_at'      => gmdate( 'Y-m-d H:i:s', $stamp ),
			'utm_source'   => (string) ( $parent['utm_source'] ?? '' ),
			'utm_medium'   => (string) ( $parent['utm_medium'] ?? '' ),
			'utm_campaign' => (string) ( $parent['utm_campaign'] ?? '' ),
			'utm_content'  => (string) ( $parent['utm_content'] ?? '' ),
			'created_at'   => $now,
			'updated_at'   => $now,
		);
		DB::insert( Installer::table( 'campaigns' ), $row );
		$id = DB::insert_id();
		return $id ? self::get( $id ) : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function issue_for( $parent_id, $occurrence ) {
		$table = Installer::table( 'campaigns' );
		$row   = DB::get_row(
			'SELECT * FROM %i WHERE parent_id = %d AND occurrence = %s LIMIT 1',
			array( $table, (int) $parent_id, (string) $occurrence )
		);
		return $row ? $row : null;
	}

	/**
	 * Move each past delivery of an active campaign onto its own completed row.
	 * Events and logs from that delivery move with it. The active row stays editable.
	 */
	public static function archive_past_sends() {
		$camps   = Installer::table( 'campaigns' );
		$logs    = Installer::table( 'logs' );
		$events  = Installer::table( 'events' );
		$parents = DB::get_results( "SELECT * FROM %i WHERE parent_id = 0 AND status <> 'completed'", array( $camps ) );
		foreach ( $parents ? $parents : array() as $parent ) {
			$rows = DB::get_results(
				"SELECT id, created_at FROM %i WHERE campaign_id = %d AND status = 'sent' AND context = 'campaign' ORDER BY created_at ASC, id ASC",
				array( $logs, (int) $parent['id'] )
			);
			if ( ! $rows ) {
				continue;
			}
			$groups = self::send_groups( $rows );
			$total  = count( $groups );
			for ( $i = 0; $i < $total; $i++ ) {
				$group = $groups[ $i ];
				$newest = $group[ count( $group ) - 1 ];
				$stamp  = self::local_stamp( (string) $newest['created_at'] );
				$slot   = wp_date( 'Y-m-d H:i', $stamp );
				$child  = self::record_issue( $parent, $slot, $stamp );
				if ( ! $child ) {
					continue;
				}
				$child_id = (int) $child['id'];
				if ( 'completed' !== (string) ( $child['status'] ?? '' ) ) {
					self::complete( $child_id );
				}
				$ids = array();
				foreach ( $group as $log ) {
					$ids[] = (int) $log['id'];
				}
				$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				DB::query(
					"UPDATE %i SET campaign_id = %d WHERE campaign_id = %d AND id IN ({$marks})",
					array_merge( array( $logs, $child_id, (int) $parent['id'] ), $ids )
				);
				$sql  = 'UPDATE %i SET campaign_id = %d WHERE campaign_id = %d';
				$args = array( $events, $child_id, (int) $parent['id'] );
				if ( $i > 0 ) {
					$sql   .= ' AND created_at >= %s';
					$args[] = self::gmt_from_local( (string) $group[0]['created_at'] );
				}
				if ( $i + 1 < $total ) {
					$sql   .= ' AND created_at < %s';
					$args[] = self::gmt_from_local( (string) $groups[ $i + 1 ][0]['created_at'] );
				}
				DB::query( $sql, $args );
			}
		}
	}

	/**
	 * @param array<int,array<string,mixed>> $logs Oldest first. Log times are site local.
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	private static function send_groups( array $logs ) {
		$zone     = wp_timezone();
		$groups   = array();
		$current  = array();
		$previous = null;
		foreach ( $logs as $log ) {
			try {
				$at = new \DateTimeImmutable( (string) $log['created_at'], $zone );
			} catch ( \Exception $e ) {
				continue;
			}
			if ( $previous instanceof \DateTimeImmutable && $at > $previous->modify( '+6 hours' ) ) {
				$groups[] = $current;
				$current  = array();
			}
			$current[] = $log;
			$previous  = $at;
		}
		if ( $current ) {
			$groups[] = $current;
		}
		return $groups;
	}

	/**
	 * @param string $mysql Site-local MySQL datetime.
	 */
	private static function local_stamp( $mysql ) {
		try {
			$at = new \DateTimeImmutable( (string) $mysql, wp_timezone() );
		} catch ( \Exception $e ) {
			return time();
		}
		return $at->getTimestamp();
	}

	/**
	 * @param string $mysql Site-local MySQL datetime.
	 */
	private static function gmt_from_local( $mysql ) {
		try {
			$at = new \DateTimeImmutable( (string) $mysql, wp_timezone() );
		} catch ( \Exception $e ) {
			return gmdate( 'Y-m-d H:i:s' );
		}
		return $at->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * @param string $occurrence Site-local Y-m-d H:i.
	 */
	private static function occurrence_stamp( $occurrence ) {
		$at = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', (string) $occurrence, wp_timezone() );
		return $at ? $at->getTimestamp() : time();
	}

	/**
	 * True when this campaign has a delivery that is not a test.
	 *
	 * @param int $campaign_id Campaign id.
	 */
	public static function has_send( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 ) {
			return false;
		}
		$ids = self::sent_ids();
		return ! empty( $ids[ $campaign_id ] );
	}

	/**
	 * Drop opens and clicks stored on a campaign that was never sent.
	 * An unsubscribe or bounce stays on the subscriber with no campaign.
	 */
	public static function discard_unsent_stats() {
		$events = Installer::table( 'events' );
		$logs   = Installer::table( 'logs' );
		$clicks = Installer::table( 'message_clicks' );
		DB::query(
			"DELETE e FROM %i e LEFT JOIN %i l ON l.campaign_id = e.campaign_id AND l.status = 'sent' AND l.context <> 'test' WHERE e.campaign_id > 0 AND e.event_type IN ('open','click') AND l.id IS NULL",
			array( $events, $logs )
		);
		DB::query(
			"UPDATE %i e LEFT JOIN %i l ON l.campaign_id = e.campaign_id AND l.status = 'sent' AND l.context <> 'test' SET e.campaign_id = 0 WHERE e.campaign_id > 0 AND e.event_type IN ('unsubscribe','bounce') AND l.id IS NULL",
			array( $events, $logs )
		);
		DB::query(
			"DELETE c FROM %i c LEFT JOIN %i l ON l.campaign_id = c.campaign_id AND l.status = 'sent' AND l.context <> 'test' WHERE c.campaign_id > 0 AND l.id IS NULL",
			array( $clicks, $logs )
		);
	}

	/**
	 * @return array<int,bool>
	 */
	private static function sent_ids() {
		static $ids = null;
		if ( null !== $ids ) {
			return $ids;
		}
		$table = Installer::table( 'logs' );
		$rows  = DB::get_col( "SELECT DISTINCT campaign_id FROM %i WHERE status = 'sent' AND context <> 'test' AND campaign_id > 0", array( $table ) );
		$ids   = array();
		foreach ( $rows ? $rows : array() as $id ) {
			$ids[ (int) $id ] = true;
		}
		return $ids;
	}

	public static function scheduled() {
		$table = Installer::table( 'campaigns' );
		return DB::get_results( "SELECT * FROM %i WHERE status = 'scheduled' AND parent_id = 0 ORDER BY name ASC", array( $table ) );
	}

	/**
	 * Next run in the site timezone. Empty when the campaign is not scheduled.
	 */
	/**
	 * Label for the campaign send choice.
	 *
	 * @param array<string,mixed> $campaign Campaign row.
	 */
	public static function send_label( array $campaign ) {
		$status = (string) ( $campaign['status'] ?? '' );
		if ( 'completed' === $status ) {
			return __( 'Completed', 'dk-newsletter-for-sendgrid' );
		}
		if ( 'sending' === $status ) {
			return __( 'Sending', 'dk-newsletter-for-sendgrid' );
		}
		if ( 'queued' === $status ) {
			return __( 'Send immediately', 'dk-newsletter-for-sendgrid' );
		}
		if ( 'scheduled' === $status && 'recurring' === ( $campaign['type'] ?? '' ) ) {
			return __( 'Scheduled recurring', 'dk-newsletter-for-sendgrid' );
		}
		if ( 'scheduled' === $status ) {
			return __( 'Scheduled', 'dk-newsletter-for-sendgrid' );
		}
		if ( 'paused' === $status ) {
			return __( 'Paused', 'dk-newsletter-for-sendgrid' );
		}
		return __( 'Draft', 'dk-newsletter-for-sendgrid' );
	}

	public static function next_run( array $campaign ) {
		if ( ! in_array( (string) ( $campaign['status'] ?? '' ), array( 'scheduled', 'queued' ), true ) ) {
			return '';
		}
		$tz  = wp_timezone();
		$now = new \DateTimeImmutable( 'now', $tz );

		if ( 'one_off' === $campaign['type'] ) {
			if ( empty( $campaign['send_at'] ) ) {
				return '';
			}
			$at = new \DateTimeImmutable( $campaign['send_at'], new \DateTimeZone( 'UTC' ) );
			return Time::format_stamp( $at->getTimestamp() );
		}

		$time = $campaign['send_time'] ?: '09:00';
		list( $hour, $minute ) = array_map( 'intval', explode( ':', $time ) );

		if ( 'daily' === $campaign['recurrence'] ) {
			$next = $now->setTime( $hour, $minute, 0 );
			if ( $next <= $now ) {
				$next = $next->modify( '+1 day' );
			}
			return Time::format_stamp( $next->getTimestamp() );
		}

		if ( 'monthly' === $campaign['recurrence'] ) {
			$day  = max( 1, min( 28, (int) $campaign['day_of'] ) );
			$next = $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), $day )->setTime( $hour, $minute, 0 );
			if ( $next <= $now ) {
				$next = $next->modify( '+1 month' );
			}
			return Time::format_stamp( $next->getTimestamp() );
		}

		$want = (int) $campaign['day_of'];
		$next = $now->setTime( $hour, $minute, 0 );
		$delta = ( $want - (int) $next->format( 'w' ) + 7 ) % 7;
		if ( 0 === $delta && $next <= $now ) {
			$delta = 7;
		}
		if ( $delta ) {
			$next = $next->modify( '+' . $delta . ' days' );
		}
		return Time::format_stamp( $next->getTimestamp() );
	}
}
