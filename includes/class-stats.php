<?php
/**
 * List growth figures for the dashboard.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stats {

	public static function summary() {
		$table     = Installer::table( 'subscribers' );
		$by_status = Subscribers::status_counts();
		$week      = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$by_status['new_week']  = (int) DB::get_var( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', array( $table, $week ) );
		$by_status['left_week'] = (int) DB::get_var( 'SELECT COUNT(*) FROM %i WHERE unsubscribed_at >= %s', array( $table, $week ) );
		return $by_status;
	}

	/**
	 * Signups per day for the last 8 weeks.
	 *
	 * @return array<string,int>
	 */
	public static function growth() {
		$table = Installer::table( 'subscribers' );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( 8 * WEEK_IN_SECONDS ) );
		$rows  = DB::get_results( 'SELECT created_at FROM %i WHERE created_at >= %s', array( $table, $since ) );
		$buckets = array();
		for ( $i = 7; $i >= 0; $i-- ) {
			$start = gmdate( 'Y-m-d', strtotime( '-' . $i . ' weeks' ) );
			$buckets[ $start ] = 0;
		}
		foreach ( $rows as $row ) {
			$week = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $row['created_at'] . ' UTC' ) ) );
			if ( ! isset( $buckets[ $week ] ) ) {
				$nearest = null;
				foreach ( array_keys( $buckets ) as $key ) {
					if ( $key <= substr( $row['created_at'], 0, 10 ) ) {
						$nearest = $key;
					}
				}
				if ( null !== $nearest ) {
					++$buckets[ $nearest ];
				}
				continue;
			}
			++$buckets[ $week ];
		}
		return $buckets;
	}

	/**
	 * @return array<int,int>
	 */
	public static function event_totals( $type ) {
		$table = Installer::table( 'events' );
		if ( 'click' === $type ) {
			$rows = DB::get_results(
				"SELECT campaign_id, COUNT(DISTINCT subscriber_id) AS total FROM %i WHERE event_type IN ('click','unsubscribe') AND subscriber_id > 0 GROUP BY campaign_id",
				array( $table )
			);
		} elseif ( 'open' === $type ) {
			$rows = DB::get_results(
				'SELECT campaign_id, COUNT(DISTINCT subscriber_id) AS total FROM %i WHERE event_type = %s GROUP BY campaign_id',
				array( $table, $type )
			);
		} else {
			$rows = DB::get_results(
				'SELECT campaign_id, COUNT(*) AS total FROM %i WHERE event_type = %s GROUP BY campaign_id',
				array( $table, $type )
			);
		}
		$totals = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$totals[ (int) $row['campaign_id'] ] = (int) $row['total'];
		}
		if ( 'click' === $type ) {
			foreach ( Click_Stats::clicker_map() as $id => $total ) {
				$totals[ (int) $id ] = (int) $total;
			}
		}
		return $totals;
	}

	/**
	 * @return array<string,string>
	 */
	public static function periods() {
		return array(
			'today' => __( 'Today', 'dk-newsletter-for-sendgrid' ),
			'week'  => __( 'Week', 'dk-newsletter-for-sendgrid' ),
			'month' => __( 'Month', 'dk-newsletter-for-sendgrid' ),
			'year'  => __( 'Year', 'dk-newsletter-for-sendgrid' ),
			'all'   => __( 'All Time', 'dk-newsletter-for-sendgrid' ),
		);
	}

	public static function period( $period ) {
		$period = sanitize_key( (string) $period );
		return array_key_exists( $period, self::periods() ) ? $period : 'month';
	}

	/**
	 * Subscribed list size at the end of each bucket in the period.
	 *
	 * @return array{period:string,total:int,change:int,pending:int,points:array<int,array{label:string,value:int,pending:int}>}
	 */
	public static function series( $period ) {
		$period  = self::period( $period );
		$tz      = wp_timezone();
		$now     = new \DateTimeImmutable( 'now', $tz );
		$buckets = self::buckets( $period, $now, $tz );
		$people  = self::membership_spans();
		$waiting = self::pending_spans();
		$points  = array();
		foreach ( $buckets as $bucket ) {
			$points[] = array(
				'label'   => $bucket['label'],
				'value'   => self::active_at( $people, $bucket['end'] ),
				'pending' => self::active_at( $waiting, $bucket['end'] ),
			);
		}
		$opened  = $buckets ? self::active_at( $people, $buckets[0]['start'] - 1 ) : 0;
		$closed  = $points ? (int) $points[ count( $points ) - 1 ]['value'] : 0;
		$pending = $points ? (int) $points[ count( $points ) - 1 ]['pending'] : 0;
		return array(
			'period'  => $period,
			'total'   => $closed,
			'change'  => $closed - $opened,
			'pending' => $pending,
			'points'  => $points,
		);
	}

	/**
	 * Most recently sent marketing campaign. Unsent campaigns are omitted.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function latest_campaign() {
		$logs = Installer::table( 'logs' );
		$rows = DB::get_results(
			"SELECT campaign_id, recipients, created_at FROM %i WHERE status = 'sent' AND context <> 'test' AND campaign_id > 0 ORDER BY created_at DESC",
			array( $logs )
		);
		$grouped = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$grouped[ (int) $row['campaign_id'] ][] = $row;
		}
		foreach ( $grouped as $campaign_id => $logs ) {
			$campaign = Campaigns::get( (int) $campaign_id );
			if ( ! $campaign || ! self::is_marketing( $campaign ) ) {
				continue;
			}
			$send = self::latest_send( $logs );
			$campaign['results'] = array(
				'sent'    => $send['sent'],
				'sent_at' => $send['sent_at'],
				'opens'   => self::distinct_events( (int) $campaign_id, 'open', $send['since_gmt'] ),
				'clicks'  => self::distinct_events( (int) $campaign_id, 'click', $send['since_gmt'] ),
				'unsubs'  => self::event_count( (int) $campaign_id, 'unsubscribe', $send['since_gmt'] ),
				'links'   => self::link_counts( (int) $campaign_id, $send['since_gmt'] ),
			);
			return $campaign;
		}
		return null;
	}

	/**
	 * One delivery. Batches written within six hours belong to that send.
	 * Older sends of the same campaign stay out of the totals.
	 *
	 * Log times are site local. Event times are GMT.
	 *
	 * @param array<int,array<string,mixed>> $logs Newest first.
	 * @return array{sent:int,sent_at:string,since_gmt:string}
	 */
	private static function latest_send( array $logs ) {
		$zone   = wp_timezone();
		$newest = null;
		foreach ( $logs as $log ) {
			$at = date_create_immutable( (string) $log['created_at'], $zone );
			if ( $at && ( ! $newest || $at > $newest ) ) {
				$newest = $at;
			}
		}
		if ( ! $newest ) {
			$newest = new \DateTimeImmutable( 'now', $zone );
		}
		$start = $newest->modify( '-6 hours' );
		$sent  = 0;
		foreach ( $logs as $log ) {
			$at = date_create_immutable( (string) $log['created_at'], $zone );
			if ( $at && $at >= $start && $at <= $newest ) {
				$sent += max( 0, (int) $log['recipients'] );
			}
		}
		return array(
			'sent'      => $sent,
			'sent_at'   => $newest->format( 'Y-m-d H:i:s' ),
			'since_gmt' => $start->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Sent messages in the selected period, excluding tests.
	 *
	 * System is WordPress mail routed through SendGrid. Transactional and
	 * marketing come from the email or campaign type. A newsletter counts as marketing.
	 *
	 * @return array{system:int,transactional:int,marketing:int}
	 */
	public static function sent_by_kind( $period ) {
		$counts = array(
			'system'        => 0,
			'transactional' => 0,
			'marketing'     => 0,
		);
		$window = self::window( $period );
		$table  = Installer::table( 'logs' );
		$rows   = DB::get_results(
			"SELECT context, recipients, template_id, campaign_id, created_at FROM %i WHERE status = 'sent' AND context <> 'test'",
			array( $table )
		);
		$tz = wp_timezone();
		foreach ( $rows ? $rows : array() as $row ) {
			$when = date_create_immutable( (string) $row['created_at'], $tz );
			if ( ! $when ) {
				continue;
			}
			$stamp = $when->getTimestamp();
			if ( $stamp < $window['start'] || $stamp > $window['end'] ) {
				continue;
			}
			$recipients = max( 0, (int) $row['recipients'] );
			if ( 'system' === $row['context'] ) {
				$counts['system'] += $recipients;
				continue;
			}
			$type = self::log_type( $row );
			if ( 'transactional' === $type ) {
				$counts['transactional'] += $recipients;
			} elseif ( self::is_marketing_type( $type ) ) {
				$counts['marketing'] += $recipients;
			}
		}
		return $counts;
	}

	/**
	 * @return array{start:int,end:int}
	 */
	public static function window( $period ) {
		$period = self::period( $period );
		$tz     = wp_timezone();
		$now    = new \DateTimeImmutable( 'now', $tz );
		if ( 'all' === $period ) {
			return array(
				'start' => 0,
				'end'   => $now->getTimestamp(),
			);
		}
		$buckets = self::buckets( $period, $now, $tz );
		if ( ! $buckets ) {
			return array(
				'start' => $now->getTimestamp(),
				'end'   => $now->getTimestamp(),
			);
		}
		$last = $buckets[ count( $buckets ) - 1 ];
		return array(
			'start' => (int) $buckets[0]['start'],
			'end'   => (int) $last['end'],
		);
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	private static function is_marketing( array $campaign ) {
		return self::is_marketing_type( Types::from_campaign( $campaign ) );
	}

	private static function is_marketing_type( $type ) {
		return in_array( $type, array( 'marketing', 'newsletter' ), true );
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private static function log_type( array $row ) {
		$campaign_id = (int) ( $row['campaign_id'] ?? 0 );
		if ( $campaign_id ) {
			$campaign = Campaigns::get( $campaign_id );
			return $campaign ? Types::from_campaign( $campaign ) : '';
		}
		$template_id = (int) ( $row['template_id'] ?? 0 );
		if ( $template_id ) {
			$template = Templates::get( $template_id );
			return $template ? Types::from_template( $template ) : '';
		}
		return '';
	}

	/**
	 * Sent recipients per campaign, excluding tests.
	 *
	 * @return array<int,int>
	 */
	/**
	 * Sent, opens, clicks, unsubscribes, hard bounces, and clicked links per campaign.
	 *
	 * @return array<int,array{sent:int,opens:int,clicks:int,unsubs:int,bounces:int,links:int}>
	 */
	public static function metrics_map() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$sent    = self::sent_totals();
		$opens   = self::event_totals( 'open' );
		$clicks  = self::event_totals( 'click' );
		$unsubs  = self::event_totals( 'unsubscribe' );
		$bounces = self::event_totals( 'bounce' );
		$links   = self::link_totals();
		$ids     = array_unique(
			array_merge(
				array_keys( $sent ),
				array_keys( $opens ),
				array_keys( $clicks ),
				array_keys( $unsubs ),
				array_keys( $bounces ),
				array_keys( $links )
			)
		);
		$map = array();
		foreach ( $ids as $id ) {
			$id         = (int) $id;
			$map[ $id ] = array(
				'sent'    => (int) ( $sent[ $id ] ?? 0 ),
				'opens'   => (int) ( $opens[ $id ] ?? 0 ),
				'clicks'  => (int) ( $clicks[ $id ] ?? 0 ),
				'unsubs'  => (int) ( $unsubs[ $id ] ?? 0 ),
				'bounces' => (int) ( $bounces[ $id ] ?? 0 ),
				'links'   => (int) ( $links[ $id ] ?? 0 ),
			);
		}
		return $map;
	}

	/**
	 * Clicked links for every campaign, highest count first.
	 *
	 * Preference visits are one row. Unsubscribe events stay out of this list.
	 *
	 * @return array<int,array<int,array{url:string,label:string,kind:string,clicks:int}>>
	 */
	public static function clicks_by_campaign() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$table = Installer::table( 'events' );
		$rows  = DB::get_results(
			"SELECT campaign_id, url, COUNT(*) AS clicks FROM %i WHERE event_type = 'click' AND campaign_id > 0 AND url <> '' GROUP BY campaign_id, url",
			array( $table )
		);
		$map = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$placed = self::link_place( 'click', (string) $row['url'] );
			if ( ! $placed || 'unsubscribe' === $placed['kind'] ) {
				continue;
			}
			$id  = (int) $row['campaign_id'];
			$key = $placed['key'];
			if ( ! isset( $map[ $id ][ $key ] ) ) {
				$map[ $id ][ $key ] = array(
					'url'    => $placed['url'],
					'label'  => $placed['label'],
					'kind'   => $placed['kind'],
					'clicks' => 0,
				);
			}
			$map[ $id ][ $key ]['clicks'] += (int) $row['clicks'];
		}
		foreach ( $map as $id => $buckets ) {
			$links = array_values( $buckets );
			usort(
				$links,
				static function ( $a, $b ) {
					if ( (int) $a['clicks'] === (int) $b['clicks'] ) {
						return strcmp( (string) $b['url'], (string) $a['url'] );
					}
					return (int) $b['clicks'] <=> (int) $a['clicks'];
				}
			);
			$map[ $id ] = $links;
		}
		foreach ( Click_Stats::by_campaign() as $id => $links ) {
			$kept = array();
			foreach ( $links as $link ) {
				if ( 'unsubscribe' === (string) ( $link['kind'] ?? '' ) ) {
					continue;
				}
				$kept[] = $link;
			}
			$map[ (int) $id ] = $kept;
		}
		return $map;
	}

	/**
	 * Distinct clicked addresses per campaign.
	 *
	 * @return array<int,int>
	 */
	public static function link_totals() {
		$table = Installer::table( 'events' );
		$rows  = DB::get_results(
			"SELECT campaign_id, COUNT(DISTINCT url) AS total FROM %i WHERE event_type IN ('click','unsubscribe') AND url <> '' GROUP BY campaign_id",
			array( $table )
		);
		$totals = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$totals[ (int) $row['campaign_id'] ] = (int) $row['total'];
		}
		foreach ( Click_Stats::by_campaign() as $id => $links ) {
			$totals[ (int) $id ] = count( $links );
		}
		return $totals;
	}

	public static function sent_totals() {
		$table = Installer::table( 'logs' );
		$rows  = DB::get_results(
			"SELECT campaign_id, SUM(recipients) AS total FROM %i WHERE status = 'sent' AND context <> 'test' AND campaign_id > 0 GROUP BY campaign_id",
			array( $table )
		);
		$totals = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$totals[ (int) $row['campaign_id'] ] = (int) $row['total'];
		}
		return $totals;
	}

	/**
	 * @param array<int,array{start:int,end:?int}> $people
	 */
	private static function active_at( array $people, $timestamp ) {
		$count = 0;
		foreach ( $people as $person ) {
			if ( $person['start'] <= $timestamp && ( null === $person['end'] || $person['end'] > $timestamp ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * @return array<int,array{start:int,end:?int}>
	 */
	private static function membership_spans() {
		$table = Installer::table( 'subscribers' );
		$rows  = DB::get_results( "SELECT created_at, unsubscribed_at, status FROM %i WHERE status <> 'pending'", array( $table ) );
		$people = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$start = strtotime( $row['created_at'] . ' UTC' );
			if ( ! $start ) {
				continue;
			}
			$end = null;
			if ( 'unsubscribed' === $row['status'] && ! empty( $row['unsubscribed_at'] ) ) {
				$end = strtotime( $row['unsubscribed_at'] . ' UTC' );
				if ( ! $end ) {
					$end = $start;
				}
			}
			$people[] = array(
				'start' => $start,
				'end'   => $end,
			);
		}
		return $people;
	}

	/**
	 * People who have not accepted yet. They are not part of the subscriber count.
	 *
	 * @return array<int,array{start:int,end:?int}>
	 */
	private static function pending_spans() {
		$table = Installer::table( 'subscribers' );
		$rows  = DB::get_results( "SELECT created_at FROM %i WHERE status = 'pending'", array( $table ) );
		$people = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$start = strtotime( $row['created_at'] . ' UTC' );
			if ( ! $start ) {
				continue;
			}
			$people[] = array(
				'start' => $start,
				'end'   => null,
			);
		}
		return $people;
	}

	/**
	 * @return array<int,array{label:string,start:int,end:int}>
	 */
	private static function buckets( $period, \DateTimeImmutable $now, \DateTimeZone $tz ) {
		if ( 'today' === $period ) {
			$buckets = array();
			$start   = $now->setTime( 0, 0, 0 );
			$last    = (int) $now->format( 'G' );
			for ( $hour = 0; $hour <= $last; $hour++ ) {
				$from = $start->setTime( $hour, 0, 0 );
				$buckets[] = array(
					'label' => wp_date( 'g A', $from->getTimestamp(), $tz ),
					'start' => $from->getTimestamp(),
					'end'   => $from->setTime( $hour, 59, 59 )->getTimestamp(),
				);
			}
			return $buckets;
		}
		if ( 'week' === $period ) {
			$dow   = (int) $now->format( 'w' );
			$first = (int) get_option( 'start_of_week' );
			$delta = ( $dow - $first + 7 ) % 7;
			return self::days( $now->setTime( 0, 0, 0 )->modify( '-' . $delta . ' days' ), $now, $tz, 'D' );
		}
		if ( 'month' === $period ) {
			return self::days( $now->modify( 'first day of this month' )->setTime( 0, 0, 0 ), $now, $tz, 'j' );
		}
		if ( 'quarter' === $period ) {
			$month = (int) ( floor( ( (int) $now->format( 'n' ) - 1 ) / 3 ) * 3 ) + 1;
			$from  = $now->setDate( (int) $now->format( 'Y' ), $month, 1 )->setTime( 0, 0, 0 );
			return self::weeks( $from, $now, $tz );
		}
		if ( 'year' === $period ) {
			$from = $now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0, 0 );
			return self::months( $from, $now, $tz );
		}
		$earliest = self::earliest_join();
		$from     = $earliest
			? ( new \DateTimeImmutable( '@' . $earliest ) )->setTimezone( $tz )->modify( 'first day of this month' )->setTime( 0, 0, 0 )
			: $now->modify( 'first day of this month' )->setTime( 0, 0, 0 );
		return self::months( $from, $now, $tz );
	}

	/**
	 * @return array<int,array{label:string,start:int,end:int}>
	 */
	private static function days( \DateTimeImmutable $from, \DateTimeImmutable $now, \DateTimeZone $tz, $format ) {
		$buckets = array();
		$cursor  = $from->setTime( 0, 0, 0 );
		$last    = $now->setTime( 0, 0, 0 );
		while ( $cursor <= $last ) {
			$end = $cursor->setTime( 23, 59, 59 );
			if ( $end > $now ) {
				$end = $now;
			}
			$buckets[] = array(
				'label' => wp_date( $format, $cursor->getTimestamp(), $tz ),
				'start' => $cursor->getTimestamp(),
				'end'   => $end->getTimestamp(),
			);
			$cursor = $cursor->modify( '+1 day' );
		}
		return $buckets;
	}

	/**
	 * @return array<int,array{label:string,start:int,end:int}>
	 */
	private static function weeks( \DateTimeImmutable $from, \DateTimeImmutable $now, \DateTimeZone $tz ) {
		$buckets = array();
		$cursor  = $from;
		while ( $cursor <= $now ) {
			$end = $cursor->modify( '+6 days' )->setTime( 23, 59, 59 );
			if ( $end > $now ) {
				$end = $now;
			}
			$buckets[] = array(
				'label' => wp_date( 'M j', $cursor->getTimestamp(), $tz ),
				'start' => $cursor->getTimestamp(),
				'end'   => $end->getTimestamp(),
			);
			$cursor = $cursor->modify( '+7 days' );
		}
		return $buckets ? $buckets : array(
			array(
				'label' => wp_date( 'M j', $now->getTimestamp(), $tz ),
				'start' => $now->setTime( 0, 0, 0 )->getTimestamp(),
				'end'   => $now->getTimestamp(),
			),
		);
	}

	/**
	 * @return array<int,array{label:string,start:int,end:int}>
	 */
	private static function months( \DateTimeImmutable $from, \DateTimeImmutable $now, \DateTimeZone $tz ) {
		$span    = $from->diff( $now )->y;
		$format  = $span >= 1 ? 'M Y' : 'M';
		$buckets = array();
		$cursor  = $from->modify( 'first day of this month' )->setTime( 0, 0, 0 );
		$limit   = $now->modify( 'first day of this month' )->setTime( 0, 0, 0 );
		while ( $cursor <= $limit ) {
			$end = $cursor->modify( 'last day of this month' )->setTime( 23, 59, 59 );
			if ( $end > $now ) {
				$end = $now;
			}
			$buckets[] = array(
				'label' => wp_date( $format, $cursor->getTimestamp(), $tz ),
				'start' => $cursor->getTimestamp(),
				'end'   => $end->getTimestamp(),
			);
			$cursor = $cursor->modify( 'first day of next month' )->setTime( 0, 0, 0 );
		}
		return $buckets;
	}

	private static function earliest_join() {
		$table = Installer::table( 'subscribers' );
		$value = DB::get_var( "SELECT MIN(created_at) FROM %i WHERE status <> 'pending'", array( $table ) );
		if ( ! $value ) {
			return 0;
		}
		$stamp = strtotime( $value . ' UTC' );
		return $stamp ? $stamp : 0;
	}

	private static function distinct_events( $campaign_id, $type, $since_gmt = '' ) {
		if ( 'click' === $type && Click_Stats::replaces( $campaign_id ) ) {
			return Click_Stats::clickers( $campaign_id );
		}
		$table = Installer::table( 'events' );
		$since = self::since_sql( $since_gmt );
		if ( 'click' === $type ) {
			$type_sql = "event_type IN ('click','unsubscribe')";
			$args     = array( $table, (int) $campaign_id );
		} else {
			$type_sql = 'event_type = %s';
			$args     = array( $table, (int) $campaign_id, $type );
		}
		return (int) DB::get_var(
			"SELECT COUNT(DISTINCT subscriber_id) FROM %i WHERE campaign_id = %d AND {$type_sql} AND subscriber_id > 0{$since['sql']}",
			array_merge( $args, $since['args'] )
		);
	}

	private static function event_count( $campaign_id, $type, $since_gmt = '' ) {
		$table = Installer::table( 'events' );
		$since = self::since_sql( $since_gmt );
		return (int) DB::get_var(
			"SELECT COUNT(*) FROM %i WHERE campaign_id = %d AND event_type = %s{$since['sql']}",
			array_merge( array( $table, (int) $campaign_id, $type ), $since['args'] )
		);
	}

	/**
	 * @param string $since_gmt MySQL datetime in GMT, or empty.
	 * @return array{sql:string,args:array<int,string>}
	 */
	private static function since_sql( $since_gmt ) {
		$since_gmt = trim( (string) $since_gmt );
		if ( '' === $since_gmt ) {
			return array(
				'sql'  => '',
				'args' => array(),
			);
		}
		return array(
			'sql'  => ' AND created_at >= %s',
			'args' => array( $since_gmt ),
		);
	}

	/**
	 * Clicked addresses for one campaign, highest first.
	 *
	 * Unsubscribe visits and preference visits are grouped into one row each.
	 * Those rows do not include the subscriber token. Article clicks stay
	 * separate and are not mixed into the unique click rate.
	 *
	 * @return array<int,array{url:string,clicks:int,label:string,kind:string}>
	 */
	private static function link_counts( $campaign_id, $since_gmt = '' ) {
		if ( Click_Stats::replaces( $campaign_id ) ) {
			$imported = Click_Stats::by_campaign();
			return isset( $imported[ (int) $campaign_id ] ) ? $imported[ (int) $campaign_id ] : array();
		}
		$table = Installer::table( 'events' );
		$since = self::since_sql( $since_gmt );
		$rows  = DB::get_results(
			"SELECT event_type, url, COUNT(*) AS clicks FROM %i WHERE campaign_id = %d AND event_type IN ('click','unsubscribe'){$since['sql']} GROUP BY event_type, url",
			array_merge( array( $table, (int) $campaign_id ), $since['args'] )
		);
		$buckets = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$placed = self::link_place( (string) $row['event_type'], (string) $row['url'] );
			if ( ! $placed ) {
				continue;
			}
			$key = $placed['key'];
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'url'    => $placed['url'],
					'label'  => $placed['label'],
					'kind'   => $placed['kind'],
					'clicks' => 0,
				);
			}
			$buckets[ $key ]['clicks'] += (int) $row['clicks'];
		}
		$links = array_values( $buckets );
		usort(
			$links,
			static function ( $a, $b ) {
				if ( (int) $a['clicks'] === (int) $b['clicks'] ) {
					return strcmp( (string) $b['url'], (string) $a['url'] );
				}
				return (int) $b['clicks'] <=> (int) $a['clicks'];
			}
		);
		return $links;
	}

	/**
	 * Label a stored destination. Unsubscribe stays text. Preference links
	 * drop the subscriber token.
	 *
	 * @param string $url  Destination URL.
	 * @param string $kind content, preferences, or unsubscribe.
	 * @return array{key:string,url:string,label:string,kind:string}|null
	 */
	public static function present_link( $url, $kind ) {
		if ( 'unsubscribe' === $kind ) {
			return array(
				'key'   => 'unsubscribe',
				'kind'  => 'unsubscribe',
				'label' => __( 'Unsubscribe', 'dk-newsletter-for-sendgrid' ),
				'url'   => self::bare_action_url( 'unsubscribe' ),
			);
		}
		if ( 'preferences' === $kind ) {
			return array(
				'key'   => 'preferences',
				'kind'  => 'preferences',
				'label' => __( 'Preferences', 'dk-newsletter-for-sendgrid' ),
				'url'   => self::bare_action_url( 'preferences' ),
			);
		}
		return self::link_place( 'click', $url );
	}

	/**
	 * @return array{key:string,url:string,label:string,kind:string}|null
	 */
	private static function link_place( $type, $url ) {
		if ( 'unsubscribe' === $type || false !== stripos( $url, 'dknm_nlsg_action=unsubscribe' ) ) {
			return array(
				'key'   => 'unsubscribe',
				'kind'  => 'unsubscribe',
				'label' => __( 'Unsubscribe', 'dk-newsletter-for-sendgrid' ),
				'url'   => self::bare_action_url( 'unsubscribe' ),
			);
		}
		if ( 'click' !== $type || '' === $url ) {
			return null;
		}
		if ( false !== stripos( $url, 'token=' ) ) {
			return array(
				'key'   => 'preferences',
				'kind'  => 'preferences',
				'label' => __( 'Preferences', 'dk-newsletter-for-sendgrid' ),
				'url'   => self::bare_action_url( 'preferences' ),
			);
		}
		return array(
			'key'   => self::link_key( $url ),
			'kind'  => 'content',
			'label' => self::link_label( $url ),
			'url'   => $url,
		);
	}

	/**
	 * Grouping key for a content link. Entities are decoded, space trimmed,
	 * the host lowercased, and tracking or on-page state parameters (utm_*,
	 * ask, expanded) dropped, so one destination is one row.
	 *
	 * @param string $url Destination stored on the click.
	 * @return string
	 */
	public static function link_key( $url ) {
		$url   = trim( html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $url;
		}
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
			foreach ( array_keys( $query ) as $name ) {
				if ( 0 === stripos( (string) $name, 'utm_' ) || in_array( strtolower( (string) $name ), array( 'ask', 'expanded' ), true ) ) {
					unset( $query[ $name ] );
				}
			}
			ksort( $query );
		}
		$path = isset( $parts['path'] ) ? '/' . trim( (string) $parts['path'], '/' ) : '/';
		$key  = strtolower( (string) $parts['host'] ) . rtrim( $path, '/' ) . '/';
		return $query ? $key . '?' . http_build_query( $query ) : $key;
	}

	/**
	 * Preference or unsubscribe address with no subscriber token.
	 *
	 * @param string $action preferences or unsubscribe.
	 * @return string
	 */
	private static function bare_action_url( $action ) {
		$page_id = (int) Settings::get()['preferences_page_id'];
		$base    = ( $page_id && 'publish' === get_post_status( $page_id ) ) ? get_permalink( $page_id ) : home_url( '/' );
		$base    = $base ? $base : home_url( '/' );
		if ( 'unsubscribe' === $action ) {
			return add_query_arg( 'dknm_nlsg_action', 'unsubscribe', $base );
		}
		return $base;
	}

	/**
	 * @param string $url Destination stored on the click.
	 * @return string
	 */
	private static function link_label( $url ) {
		$clean   = remove_query_arg( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term' ), $url );
		$post_id = url_to_postid( $clean );
		if ( $post_id ) {
			$title = self::plain_title( get_the_title( $post_id ) );
			if ( '' !== $title ) {
				return $title;
			}
		}
		$path      = trim( (string) wp_parse_url( $clean, PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( $path === $home_path ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$front = (int) get_option( 'page_on_front' );
				$title = $front ? self::plain_title( get_the_title( $front ) ) : '';
				if ( '' !== $title ) {
					return $title;
				}
			}
			$name = get_bloginfo( 'name' );
			return is_string( $name ) && '' !== $name ? $name : __( 'Home', 'dk-newsletter-for-sendgrid' );
		}
		if ( preg_match( '#^author/([^/]+)$#', $path, $match ) ) {
			$user = get_user_by( 'slug', rawurldecode( $match[1] ) );
			if ( $user instanceof \WP_User ) {
				$name = self::plain_title( $user->display_name );
				if ( '' !== $name ) {
					return $name;
				}
			}
		}
		if ( '' !== $path ) {
			return $path;
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return '' !== $host ? $host : $url;
	}

	/**
	 * Title text for a link. get_the_title() may already contain HTML entities.
	 *
	 * @param string $title Raw title.
	 * @return string
	 */
	private static function plain_title( $title ) {
		$title = wp_strip_all_tags( (string) $title );
		$plain = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' );
		if ( $plain !== $title ) {
			$plain = html_entity_decode( $plain, ENT_QUOTES, 'UTF-8' );
		}
		return trim( $plain );
	}

}
