<?php
/**
 * Hard bounces from the SendGrid suppression list.
 *
 * The request is a read. It does not send mail. A matching subscriber is
 * unsubscribed and the bounce is stored on the send it belongs to.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bounces {

	const OPTION = 'dknm_nlsg_bounce_sync';

	/**
	 * Read the full hard-bounce list before a campaign send. Does not send mail.
	 * No request is made when the setting is off.
	 *
	 * @return array{ok:bool,code:int,fetched:int,matched:int,unsubscribed:int,scope:string}
	 */
	public static function before_send() {
		return self::sync( true );
	}

	/**
	 * Pull hard bounces and unsubscribe addresses that are on a list here.
	 * Safe to call while sending is off. Does not call Mail Send.
	 *
	 * @param bool $all True reads every stored hard bounce. False reads since the last check.
	 * @return array{ok:bool,code:int,fetched:int,matched:int,unsubscribed:int,scope:string}
	 */
	public static function sync( $all = false ) {
		$result = array(
			'ok'            => false,
			'code'          => 0,
			'fetched'       => 0,
			'matched'       => 0,
			'unsubscribed'  => 0,
			'scope'         => 'missing',
		);
		if ( ! Settings::suppress_hard_bounces() ) {
			$result['scope'] = 'off';
			return $result;
		}
		$key = trim( (string) ( Settings::get()['api_key'] ?? '' ) );
		if ( '' === $key ) {
			self::remember( $result );
			return $result;
		}
		$state  = get_option( self::OPTION, array() );
		$cursor = is_array( $state ) ? (int) ( $state['cursor'] ?? 0 ) : 0;
		$start  = $all ? 0 : ( $cursor > 0 ? $cursor - ( 2 * DAY_IN_SECONDS ) : time() - ( 30 * DAY_IN_SECONDS ) );
		$offset = 0;
		$pages  = 0;
		$rows   = array();
		$limit  = $all ? 40 : 20;
		while ( $pages < $limit ) {
			$page = self::fetch( $key, $start, $offset );
			$result['code'] = $page['code'];
			if ( ! $page['ok'] ) {
				$result['scope'] = in_array( $page['code'], array( 401, 403 ), true ) ? 'missing' : 'error';
				self::remember( $result );
				return $result;
			}
			$result['scope'] = 'ok';
			$batch = $page['rows'];
			$rows  = array_merge( $rows, $batch );
			++$pages;
			if ( count( $batch ) < 500 ) {
				break;
			}
			$offset += 500;
		}
		$result['ok']      = true;
		$result['fetched'] = count( $rows );
		foreach ( $rows as $row ) {
			$email = sanitize_email( (string) ( $row['email'] ?? '' ) );
			if ( ! is_email( $email ) ) {
				continue;
			}
			$subscriber = Subscribers::get_by_email( $email );
			if ( ! $subscriber ) {
				continue;
			}
			++$result['matched'];
			$created = (int) ( $row['created'] ?? 0 );
			$reason  = trim( (string) ( $row['status'] ?? '' ) . ' ' . (string) ( $row['reason'] ?? '' ) );
			$campaign = self::campaign_for( (int) $subscriber['id'], $created );
			if ( Subscribers::suppress_bounced( (int) $subscriber['id'], $campaign, $reason ) ) {
				++$result['unsubscribed'];
			}
		}
		$result['cursor'] = time();
		self::remember( $result );
		return $result;
	}

	/**
	 * True when the last read was rejected for access.
	 */
	public static function scope_missing() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) && 'missing' === ( $state['scope'] ?? '' ) && ! empty( $state['checked'] );
	}

	/**
	 * @param array<string,mixed> $result Sync result.
	 */
	private static function remember( array $result ) {
		$previous = get_option( self::OPTION, array() );
		$cursor   = isset( $result['cursor'] ) ? (int) $result['cursor'] : 0;
		if ( $cursor < 1 && is_array( $previous ) ) {
			$cursor = (int) ( $previous['cursor'] ?? 0 );
		}
		update_option(
			self::OPTION,
			array(
				'ok'           => ! empty( $result['ok'] ),
				'code'         => (int) ( $result['code'] ?? 0 ),
				'fetched'      => (int) ( $result['fetched'] ?? 0 ),
				'matched'      => (int) ( $result['matched'] ?? 0 ),
				'unsubscribed' => (int) ( $result['unsubscribed'] ?? 0 ),
				'scope'        => (string) ( $result['scope'] ?? 'missing' ),
				'cursor'       => $cursor,
				'checked'      => time(),
			),
			false
		);
	}

	/**
	 * @param string $key    API key. Never log this value.
	 * @param int    $start  Unix start time.
	 * @param int    $offset Page offset.
	 * @return array{ok:bool,code:int,rows:array<int,array<string,mixed>>}
	 */
	private static function fetch( $key, $start, $offset ) {
		$args = array(
			'limit'  => 500,
			'offset' => max( 0, (int) $offset ),
		);
		if ( (int) $start > 0 ) {
			$args['start_time'] = (int) $start;
		}
		$url = add_query_arg( $args, 'https://api.sendgrid.com/v3/suppression/bounces' );
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'   => false,
				'code' => 0,
				'rows' => array(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || isset( $body['errors'] ) ) {
			return array(
				'ok'   => false,
				'code' => $code,
				'rows' => array(),
			);
		}
		$rows = array();
		foreach ( $body as $row ) {
			if ( is_array( $row ) && isset( $row['email'] ) ) {
				$rows[] = $row;
			}
		}
		return array(
			'ok'   => true,
			'code' => $code,
			'rows' => $rows,
		);
	}

	/**
	 * Latest send recorded for this person, or the completed campaign that was
	 * already out when the bounce arrived.
	 *
	 * @param int $subscriber_id Subscriber id.
	 * @param int $created       Bounce unix time.
	 */
	private static function campaign_for( $subscriber_id, $created ) {
		$events = Installer::table( 'events' );
		$sent   = (int) DB::get_var(
			"SELECT campaign_id FROM %i WHERE subscriber_id = %d AND event_type = 'sent' ORDER BY created_at DESC, id DESC LIMIT 1",
			array( $events, (int) $subscriber_id )
		);
		if ( $sent > 0 ) {
			return $sent;
		}
		$when  = $created > 0 ? gmdate( 'Y-m-d H:i:s', $created ) : current_time( 'mysql', true );
		$camps = Installer::table( 'campaigns' );
		return (int) DB::get_var(
			"SELECT id FROM %i WHERE status = 'completed' AND send_at IS NOT NULL AND send_at <= %s ORDER BY send_at DESC LIMIT 1",
			array( $camps, $when )
		);
	}
}
