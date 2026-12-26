<?php
/**
 * Clicked links read from SendGrid for one campaign.
 *
 * The request is a read. It does not send mail. Each recipient is stored
 * once per destination. A repeated click on that same link is not added
 * again. A branded click host is not stored.
 *
 * For the first 24 hours after a send, a campaign is read again when the
 * last successful read is an hour old. For the next 7 days it is read again
 * when that read is a day old. After that the campaign is left alone.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Click_Stats {

	const OPTION = 'dknm_nlsg_click_sync';

	const DETAIL_LIMIT = 20;

	const PAGE_LIMIT = 4;

	/**
	 * Category stamped on a campaign send. Eight digits so one id is not
	 * contained in another.
	 *
	 * @param int $campaign_id Completed campaign id.
	 * @return string
	 */
	public static function category( $campaign_id ) {
		return 'dknm-nlsg-' . sprintf( '%08d', max( 0, (int) $campaign_id ) );
	}

	/**
	 * Pull click events for the campaign that is due. Safe while sending is off.
	 */
	public static function sync() {
		$key = trim( (string) ( Settings::get()['api_key'] ?? '' ) );
		if ( '' === $key ) {
			return;
		}
		$state = self::state();
		$job   = isset( $state['job'] ) && is_array( $state['job'] ) ? $state['job'] : array();
		$open  = (int) ( $job['campaign_id'] ?? 0 );
		if ( $open && ! empty( $job['pending'] ) && is_array( $job['pending'] ) && self::in_window( $open ) ) {
			self::fetch_pending( $key, $state );
			return;
		}
		$campaign_id = self::next_due();
		if ( $campaign_id < 1 ) {
			return;
		}
		self::start( $key, $campaign_id, $state );
	}

	/**
	 * True when this campaign should use stored SendGrid links instead of local clicks.
	 *
	 * @param int $campaign_id Campaign id.
	 */
	public static function replaces( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 ) {
			return false;
		}
		$ids = self::replaced_ids();
		return in_array( $campaign_id, $ids, true );
	}

	/**
	 * Campaigns whose link list comes from SendGrid.
	 *
	 * @return array<int,int>
	 */
	public static function replaced_ids() {
		static $ids = null;
		if ( null !== $ids ) {
			return $ids;
		}
		$campaigns = Installer::table( 'campaigns' );
		$clicks    = Installer::table( 'message_clicks' );
		$synced    = DB::get_col( 'SELECT id FROM %i WHERE clicks_synced_at IS NOT NULL', array( $campaigns ) );
		$stored    = DB::get_col( 'SELECT DISTINCT campaign_id FROM %i', array( $clicks ) );
		$ids       = array();
		foreach ( array_merge( $synced ? $synced : array(), $stored ? $stored : array() ) as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		$ids = array_values( $ids );
		return $ids;
	}

	/**
	 * Distinct recipients who clicked, including unsubscribe and preference clicks.
	 *
	 * @return array<int,int>
	 */
	public static function clicker_map() {
		$map = array();
		foreach ( self::replaced_ids() as $id ) {
			$map[ $id ] = 0;
		}
		if ( ! $map ) {
			return $map;
		}
		$table = Installer::table( 'message_clicks' );
		$rows  = DB::get_results(
			'SELECT campaign_id, COUNT(DISTINCT message_id) AS total FROM %i GROUP BY campaign_id',
			array( $table )
		);
		foreach ( $rows ? $rows : array() as $row ) {
			$id = (int) $row['campaign_id'];
			if ( isset( $map[ $id ] ) ) {
				$map[ $id ] = (int) $row['total'];
			}
		}
		return $map;
	}

	/**
	 * @param int $campaign_id Campaign id.
	 */
	public static function clickers( $campaign_id ) {
		$map = self::clicker_map();
		return (int) ( $map[ (int) $campaign_id ] ?? 0 );
	}

	/**
	 * Recipients who clicked a destination, grouped for the link table.
	 *
	 * The count is people. A repeat by the same recipient is one click.
	 *
	 * @return array<int,array<int,array{url:string,label:string,kind:string,clicks:int}>>
	 */
	public static function by_campaign() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$table = Installer::table( 'message_clicks' );
		$rows  = DB::get_results(
			'SELECT DISTINCT campaign_id, url, kind, message_id FROM %i',
			array( $table )
		);
		$map = array();
		foreach ( self::replaced_ids() as $id ) {
			$map[ $id ] = array();
		}
		$buckets = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$id     = (int) $row['campaign_id'];
			$placed = Stats::present_link( (string) $row['url'], (string) $row['kind'] );
			if ( ! $placed ) {
				continue;
			}
			$key = $id . '|' . $placed['key'];
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'id'     => $id,
					'url'    => $placed['url'],
					'label'  => $placed['label'],
					'kind'   => $placed['kind'],
					'people' => array(),
					'urls'   => array(),
				);
			}
			// Count each recipient once per destination, even across URL variants.
			$buckets[ $key ]['people'][ (string) $row['message_id'] ] = true;
			$buckets[ $key ]['urls'][ $placed['url'] ] = ( $buckets[ $key ]['urls'][ $placed['url'] ] ?? 0 ) + 1;
		}
		foreach ( $buckets as $bucket ) {
			$id = (int) $bucket['id'];
			arsort( $bucket['urls'] );
			$bucket['url']    = (string) array_key_first( $bucket['urls'] );
			$bucket['clicks'] = count( $bucket['people'] );
			unset( $bucket['id'], $bucket['people'], $bucket['urls'] );
			$map[ $id ][] = $bucket;
		}
		foreach ( $map as $id => $links ) {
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
		return $map;
	}

	/**
	 * True when the last read was rejected for access.
	 */
	public static function scope_missing() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) && 'missing' === ( $state['scope'] ?? '' ) && ! empty( $state['checked'] );
	}

	/**
	 * Destination URL, or null when it is a tracking host.
	 *
	 * @param string $url URL from a click event.
	 * @return array{kind:string,url:string}|null
	 */
	public static function classify( $url ) {
		$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES );
		$url = esc_url_raw( $url );
		if ( '' === $url || self::is_tracking_url( $url ) ) {
			return null;
		}
		$url = remove_query_arg( array( 'token', 'c', 'm', 'u', 'dknm_nlsg_notice' ), $url );
		$url = esc_url_raw( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		if ( false !== stripos( $url, 'dknm_nlsg_action=unsubscribe' ) ) {
			return array(
				'kind' => 'unsubscribe',
				'url'  => $url,
			);
		}
		if ( self::is_preferences_url( $url ) ) {
			return array(
				'kind' => 'preferences',
				'url'  => $url,
			);
		}
		return array(
			'kind' => 'content',
			'url'  => $url,
		);
	}

	/**
	 * @param array<string,mixed> $state Stored job.
	 */
	private static function start( $key, $campaign_id, array $state ) {
		$listed = self::list_clickers( $key, $campaign_id );
		if ( $listed['auth'] ) {
			self::remember( $state, 'missing', $listed['code'] );
			return;
		}
		if ( $listed['retry'] || ! $listed['ok'] ) {
			self::remember( $state, 'error', $listed['code'] );
			return;
		}
		$seen    = isset( $state['seen'] ) && is_array( $state['seen'] ) ? $state['seen'] : array();
		$known   = isset( $seen[ $campaign_id ] ) && is_array( $seen[ $campaign_id ] ) ? $seen[ $campaign_id ] : array();
		$pending = array();
		foreach ( $listed['messages'] as $message_id => $count ) {
			$message_id = (string) $message_id;
			if ( isset( $known[ $message_id ] ) && (int) $known[ $message_id ] === (int) $count && (int) $count > 0 ) {
				continue;
			}
			$pending[ $message_id ] = (int) $count;
		}
		$state['job'] = array(
			'campaign_id' => $campaign_id,
			'pending'     => $pending,
		);
		$state['seen'] = $seen;
		if ( ! $pending ) {
			self::finish( $state, $campaign_id, $listed['code'] );
			return;
		}
		self::remember( $state, 'ok', $listed['code'] );
		self::fetch_pending( $key, self::state() );
	}

	/**
	 * @param array<string,mixed> $state Stored job.
	 */
	private static function fetch_pending( $key, array $state ) {
		$job         = isset( $state['job'] ) && is_array( $state['job'] ) ? $state['job'] : array();
		$campaign_id = (int) ( $job['campaign_id'] ?? 0 );
		$pending     = isset( $job['pending'] ) && is_array( $job['pending'] ) ? $job['pending'] : array();
		$seen        = isset( $state['seen'] ) && is_array( $state['seen'] ) ? $state['seen'] : array();
		$done        = 0;
		foreach ( $pending as $message_id => $count ) {
			if ( $done >= self::DETAIL_LIMIT ) {
				break;
			}
			$message_id = (string) $message_id;
			$page       = self::fetch_message( $key, $message_id );
			++$done;
			if ( $page['auth'] ) {
				$state['job'] = array(
					'campaign_id' => $campaign_id,
					'pending'     => $pending,
				);
				self::remember( $state, 'missing', $page['code'] );
				return;
			}
			if ( $page['retry'] ) {
				$state['job'] = array(
					'campaign_id' => $campaign_id,
					'pending'     => $pending,
				);
				self::remember( $state, 'error', $page['code'] );
				return;
			}
			unset( $pending[ $message_id ] );
			if ( ! $page['ok'] ) {
				continue;
			}
			self::replace_message( $campaign_id, $message_id, $page['events'] );
			if ( ! isset( $seen[ $campaign_id ] ) || ! is_array( $seen[ $campaign_id ] ) ) {
				$seen[ $campaign_id ] = array();
			}
			$seen[ $campaign_id ][ $message_id ] = (int) $count;
		}
		$state['seen'] = self::prune_seen( $seen );
		$state['job']  = array(
			'campaign_id' => $campaign_id,
			'pending'     => $pending,
		);
		if ( $pending ) {
			self::remember( $state, 'ok', 200 );
			return;
		}
		self::finish( $state, $campaign_id, 200 );
	}

	/**
	 * @param array<string,mixed> $state Stored job.
	 * @param int                 $code  HTTP status from the list.
	 */
	private static function finish( array $state, $campaign_id, $code ) {
		$state['job'] = array();
		self::remember( $state, 'ok', $code );
		DB::update(
			Installer::table( 'campaigns' ),
			array( 'clicks_synced_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $campaign_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * @param string               $message_id SendGrid message id.
	 * @param array<int,string>    $events     Click destination URLs.
	 */
	private static function replace_message( $campaign_id, $message_id, array $events ) {
		$table  = Installer::table( 'message_clicks' );
		$stored = array();
		foreach ( $events as $url ) {
			$placed = self::classify( (string) $url );
			if ( ! $placed ) {
				continue;
			}
			$hash = sha1( $placed['kind'] . '|' . $placed['url'] );
			if ( isset( $stored[ $hash ] ) ) {
				continue;
			}
			$stored[ $hash ] = array(
				'url'    => $placed['url'],
				'kind'   => $placed['kind'],
				'clicks' => 1,
			);
		}
		DB::delete(
			$table,
			array(
				'campaign_id' => (int) $campaign_id,
				'message_id'  => $message_id,
			),
			array( '%d', '%s' )
		);
		foreach ( $stored as $hash => $row ) {
			DB::insert(
				$table,
				array(
					'campaign_id' => (int) $campaign_id,
					'message_id'  => $message_id,
					'url_hash'    => $hash,
					'url'         => mb_substr( $row['url'], 0, 500 ),
					'kind'        => $row['kind'],
					'clicks'      => (int) $row['clicks'],
				),
				array( '%d', '%s', '%s', '%s', '%s', '%d' )
			);
		}
	}

	/**
	 * @param int $campaign_id Campaign id.
	 * @return array{ok:bool,auth:bool,retry:bool,code:int,messages:array<string,int>}
	 */
	private static function list_clickers( $key, $campaign_id ) {
		$found    = array();
		$code     = 0;
		$batch_ok = false;
		$queries  = array(
			'(Contains(categories,"' . self::category( $campaign_id ) . '")) AND clicks>0',
			'(Contains(categories,"wpsg-' . sprintf( '%08d', max( 0, (int) $campaign_id ) ) . '")) AND clicks>0',
		);
		foreach ( self::prefixes( $campaign_id ) as $prefix ) {
			$queries[] = 'msg_id LIKE "' . $prefix . '%" AND clicks>0';
		}
		foreach ( $queries as $index => $query ) {
			$page = self::list_pages( $key, $query );
			$code = $page['code'];
			if ( $page['auth'] ) {
				return array(
					'ok'       => false,
					'auth'     => true,
					'retry'    => false,
					'code'     => $code,
					'messages' => array(),
				);
			}
			if ( $page['retry'] ) {
				return array(
					'ok'       => false,
					'auth'     => false,
					'retry'    => true,
					'code'     => $code,
					'messages' => $found,
				);
			}
			if ( ! $page['ok'] ) {
				continue;
			}
			if ( 0 !== $index ) {
				$batch_ok = true;
			}
			foreach ( $page['messages'] as $message_id => $count ) {
				$found[ (string) $message_id ] = (int) $count;
			}
		}
		// An empty category search is not proof for a send that was not tagged.
		// A batch query that returns no clicks is proof, and keeps local clicks until then.
		$ok = $batch_ok || count( $found ) > 0;
		return array(
			'ok'       => $ok,
			'auth'     => false,
			'retry'    => false,
			'code'     => $code,
			'messages' => $found,
		);
	}

	/**
	 * @param string $query Email Activity query.
	 * @return array{ok:bool,auth:bool,retry:bool,code:int,messages:array<string,int>}
	 */
	private static function list_pages( $key, $query ) {
		$found  = array();
		$cursor = '';
		$pages  = 0;
		while ( $pages < self::PAGE_LIMIT ) {
			$full = $query;
			if ( '' !== $cursor ) {
				$full .= ' AND last_event_time<TIMESTAMP "' . $cursor . '"';
			}
			$page = self::request( $key, 'https://api.sendgrid.com/v3/messages?limit=1000&query=' . rawurlencode( $full ) );
			++$pages;
			if ( $page['auth'] || $page['retry'] || ! $page['ok'] ) {
				return array(
					'ok'       => false,
					'auth'     => $page['auth'],
					'retry'    => $page['retry'],
					'code'     => $page['code'],
					'messages' => $found,
				);
			}
			$body     = $page['body'];
			$messages = isset( $body['messages'] ) && is_array( $body['messages'] ) ? $body['messages'] : array();
			$oldest   = '';
			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}
				$message_id = (string) ( $message['msg_id'] ?? $message['sg_message_id'] ?? '' );
				if ( ! preg_match( '/^[A-Za-z0-9._-]{8,191}$/', $message_id ) ) {
					continue;
				}
				$count = isset( $message['clicks_count'] ) ? (int) $message['clicks_count'] : -1;
				if ( 0 === $count ) {
					continue;
				}
				$found[ $message_id ] = $count;
				$stamp = (string) ( $message['last_event_time'] ?? '' );
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $stamp ) && ( '' === $oldest || $stamp < $oldest ) ) {
					$oldest = substr( $stamp, 0, 20 );
					if ( 'Z' !== substr( $oldest, -1 ) ) {
						$oldest = substr( $stamp, 0, 19 ) . 'Z';
					}
				}
			}
			if ( count( $messages ) < 1000 || '' === $oldest || $oldest === $cursor ) {
				break;
			}
			$cursor = $oldest;
		}
		return array(
			'ok'       => true,
			'auth'     => false,
			'retry'    => false,
			'code'     => 200,
			'messages' => $found,
		);
	}

	/**
	 * @param string $message_id SendGrid message id.
	 * @return array{ok:bool,auth:bool,retry:bool,code:int,events:array<int,string>}
	 */
	private static function fetch_message( $key, $message_id ) {
		$page = self::request( $key, 'https://api.sendgrid.com/v3/messages/' . rawurlencode( $message_id ) );
		if ( ! $page['ok'] ) {
			return array(
				'ok'     => false,
				'auth'   => $page['auth'],
				'retry'  => $page['retry'],
				'code'   => $page['code'],
				'events' => array(),
			);
		}
		$events = array();
		$list   = isset( $page['body']['events'] ) && is_array( $page['body']['events'] ) ? $page['body']['events'] : array();
		foreach ( $list as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$name = strtolower( (string) ( $event['event_name'] ?? $event['event'] ?? '' ) );
			if ( 'click' !== $name ) {
				continue;
			}
			$url = trim( (string) ( $event['url'] ?? '' ) );
			if ( '' !== $url ) {
				$events[] = $url;
			}
		}
		return array(
			'ok'     => true,
			'auth'   => false,
			'retry'  => false,
			'code'   => 200,
			'events' => $events,
		);
	}

	/**
	 * @param string $url Absolute SendGrid URL.
	 * @return array{ok:bool,auth:bool,retry:bool,code:int,body:array<string,mixed>}
	 */
	private static function request( $key, $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'auth'  => false,
				'retry' => true,
				'code'  => 0,
				'body'  => array(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			return array(
				'ok'    => false,
				'auth'  => true,
				'retry' => false,
				'code'  => $code,
				'body'  => array(),
			);
		}
		if ( 429 === $code || $code >= 500 || 0 === $code ) {
			return array(
				'ok'    => false,
				'auth'  => false,
				'retry' => true,
				'code'  => $code,
				'body'  => array(),
			);
		}
		if ( 200 !== $code || isset( $body['errors'] ) ) {
			return array(
				'ok'    => false,
				'auth'  => false,
				'retry' => false,
				'code'  => $code,
				'body'  => array(),
			);
		}
		return array(
			'ok'    => true,
			'auth'  => false,
			'retry' => false,
			'code'  => $code,
			'body'  => $body,
		);
	}

	/**
	 * Batch ids stored on sent logs. The activity search matches that prefix.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<int,string>
	 */
	private static function prefixes( $campaign_id ) {
		$table = Installer::table( 'logs' );
		$rows  = DB::get_col(
			"SELECT DISTINCT detail FROM %i WHERE campaign_id = %d AND status = 'sent' AND context <> 'test' AND detail <> ''",
			array( $table, (int) $campaign_id )
		);
		$ids = array();
		foreach ( $rows ? $rows : array() as $detail ) {
			$detail = (string) $detail;
			if ( preg_match( '/^[A-Za-z0-9_-]{6,64}$/', $detail ) ) {
				$ids[] = $detail;
			}
		}
		return $ids;
	}

	/**
	 * @param int $campaign_id Campaign id.
	 */
	private static function in_window( $campaign_id ) {
		foreach ( self::candidates() as $row ) {
			if ( (int) $row['id'] === (int) $campaign_id ) {
				return $row['age'] < ( 8 * DAY_IN_SECONDS );
			}
		}
		return false;
	}

	/**
	 * Oldest successful read that is late, or the first campaign with none.
	 */
	private static function next_due() {
		$best    = 0;
		$late    = -1;
		foreach ( self::candidates() as $row ) {
			if ( $row['age'] >= ( 8 * DAY_IN_SECONDS ) ) {
				continue;
			}
			$interval = $row['age'] < DAY_IN_SECONDS ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
			if ( $row['elapsed'] < $interval ) {
				continue;
			}
			if ( $row['elapsed'] > $late ) {
				$late = $row['elapsed'];
				$best = (int) $row['id'];
			}
		}
		return $best;
	}

	/**
	 * @return array<int,array{id:int,age:int,elapsed:int}>
	 */
	private static function candidates() {
		static $rows = null;
		if ( null !== $rows ) {
			return $rows;
		}
		$campaigns = Installer::table( 'campaigns' );
		$logs      = Installer::table( 'logs' );
		$found     = DB::get_results(
			"SELECT c.id, c.clicks_synced_at, MIN(l.created_at) AS sent_at FROM %i c INNER JOIN %i l ON l.campaign_id = c.id AND l.status = 'sent' AND l.context <> 'test' GROUP BY c.id, c.clicks_synced_at",
			array( $campaigns, $logs )
		);
		$zone = wp_timezone();
		$now  = time();
		$rows = array();
		foreach ( $found ? $found : array() as $row ) {
			$sent = date_create_immutable( (string) $row['sent_at'], $zone );
			if ( ! $sent ) {
				continue;
			}
			$age = $now - $sent->getTimestamp();
			if ( $age < 0 ) {
				continue;
			}
			$elapsed = PHP_INT_MAX;
			if ( ! empty( $row['clicks_synced_at'] ) ) {
				$synced = date_create_immutable( (string) $row['clicks_synced_at'], $zone );
				if ( $synced ) {
					$elapsed = $now - $synced->getTimestamp();
				}
			}
			$rows[] = array(
				'id'      => (int) $row['id'],
				'age'     => $age,
				'elapsed' => $elapsed,
			);
		}
		return $rows;
	}

	/**
	 * @param array<int|string,mixed> $seen Message ids already read.
	 * @return array<int,array<string,int>>
	 */
	private static function prune_seen( array $seen ) {
		$keep = array();
		foreach ( self::candidates() as $row ) {
			if ( $row['age'] < ( 8 * DAY_IN_SECONDS ) ) {
				$keep[ (int) $row['id'] ] = true;
			}
		}
		$out = array();
		foreach ( $seen as $campaign_id => $messages ) {
			$campaign_id = (int) $campaign_id;
			if ( empty( $keep[ $campaign_id ] ) || ! is_array( $messages ) ) {
				continue;
			}
			$out[ $campaign_id ] = array();
			foreach ( $messages as $message_id => $count ) {
				$message_id = (string) $message_id;
				if ( preg_match( '/^[A-Za-z0-9._-]{8,191}$/', $message_id ) ) {
					$out[ $campaign_id ][ $message_id ] = (int) $count;
				}
			}
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * @param array<string,mixed> $state Stored job.
	 * @param string              $scope missing, error, or ok.
	 * @param int                 $code  HTTP status.
	 */
	private static function remember( array $state, $scope, $code ) {
		update_option(
			self::OPTION,
			array(
				'scope'   => $scope,
				'code'    => (int) $code,
				'checked' => time(),
				'seen'    => isset( $state['seen'] ) && is_array( $state['seen'] ) ? $state['seen'] : array(),
				'job'     => isset( $state['job'] ) && is_array( $state['job'] ) ? $state['job'] : array(),
			),
			false
		);
	}

	/**
	 * @param string $url Absolute URL.
	 */
	private static function is_tracking_url( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' === $host ) {
			return true;
		}
		if ( preg_match( '/(^|\.)sendgrid\.net$/', $host ) ) {
			return true;
		}
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		if ( false !== stripos( $query, 'upn=' ) && preg_match( '#/(ls|ss|wf)(/|$)#', $path ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $url URL with the subscriber token already removed.
	 */
	private static function is_preferences_url( $url ) {
		if ( false !== stripos( $url, 'token=' ) ) {
			return true;
		}
		$page_id = (int) Settings::get()['preferences_page_id'];
		$base    = ( $page_id && 'publish' === get_post_status( $page_id ) ) ? (string) get_permalink( $page_id ) : '';
		if ( '' === $base ) {
			return false;
		}
		$base_host = strtolower( (string) wp_parse_url( $base, PHP_URL_HOST ) );
		$base_path = untrailingslashit( (string) wp_parse_url( $base, PHP_URL_PATH ) );
		$host      = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path      = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		return '' !== $base_host && $host === $base_host && $path === $base_path;
	}
}
