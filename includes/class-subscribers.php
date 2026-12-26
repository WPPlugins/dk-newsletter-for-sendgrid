<?php
/**
 * Subscribers, list membership, and WordPress accounts.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Subscribers {

	public static function get( $id ) {
		$table = Installer::table( 'subscribers' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE id = %d', array( $table, $id ) );
		return $row ? $row : null;
	}

	public static function get_by_email( $email ) {
		$table = Installer::table( 'subscribers' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE email = %s', array( $table, strtolower( $email ) ) );
		return $row ? $row : null;
	}

	public static function get_by_token( $token ) {
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( strlen( $token ) < 20 ) {
			return null;
		}
		$table = Installer::table( 'subscribers' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE token = %s', array( $table, $token ) );
		return $row ? $row : null;
	}

	public static function get_for_user( $user_id ) {
		$table = Installer::table( 'subscribers' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE user_id = %d', array( $table, $user_id ) );
		if ( $row ) {
			return $row;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}
		return self::get_by_email( $user->user_email );
	}

	/**
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( $args = array() ) {
		$paged    = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$offset   = ( $paged - 1 ) * $per_page;
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$list_id  = (int) ( $args['list_id'] ?? 0 );
		$status   = sanitize_key( (string) ( $args['status'] ?? '' ) );

		$table   = Installer::table( 'subscribers' );
		$members = Installer::table( 'list_subscribers' );
		$where   = array( '1=1' );
		$params  = array( $table );
		$join    = '';

		if ( $list_id ) {
			$join     = ' INNER JOIN %i m ON m.subscriber_id = s.id AND m.list_id = %d';
			$params[] = $members;
			$params[] = $list_id;
		}
		if ( '' !== $search ) {
			$like     = '%' . DB::esc_like( $search ) . '%';
			$where[]  = '(s.email LIKE %s OR s.first_name LIKE %s OR s.last_name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( 'hard_bounce' === $status ) {
			$where[] = "s.status = 'unsubscribed' AND s.unsubscribe_reason = 'hard_bounce'";
		} elseif ( 'unsubscribed' === $status ) {
			$where[] = "s.status = 'unsubscribed' AND s.unsubscribe_reason <> 'hard_bounce'";
		} elseif ( in_array( $status, array( 'pending', 'subscribed' ), true ) ) {
			$where[]  = 's.status = %s';
			$params[] = $status;
		}

		$allowed = array( 'email', 'first_name', 'status', 'created_at' );
		$orderby = in_array( $args['orderby'] ?? '', $allowed, true ) ? $args['orderby'] : 'created_at';
		if ( isset( $args['order'] ) && in_array( strtoupper( (string) $args['order'] ), array( 'ASC', 'DESC' ), true ) ) {
			$order = strtoupper( (string) $args['order'] );
		} else {
			$order = 'DESC';
		}

		$where_sql = implode( ' AND ', $where );
		$order_sql = 'ASC' === $order ? 'ASC' : 'DESC';
		$count_sql = "SELECT COUNT(*) FROM %i s {$join} WHERE {$where_sql}";
		$list_sql  = "SELECT s.* FROM %i s {$join} WHERE {$where_sql} ORDER BY s.%i {$order_sql} LIMIT %d OFFSET %d";

		$total = (int) DB::get_var( $count_sql, $params );
		$rows  = DB::get_results( $list_sql, array_merge( $params, array( $orderby, $per_page, $offset ) ) );

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	public static function reasons() {
		return array(
			'unsubscribe' => __( 'Unsubscribed', 'dk-newsletter-for-sendgrid' ),
			'preference'  => __( 'Preferences', 'dk-newsletter-for-sendgrid' ),
			'admin'       => __( 'Admin', 'dk-newsletter-for-sendgrid' ),
			'topics'      => __( 'No topics', 'dk-newsletter-for-sendgrid' ),
			'hard_bounce' => __( 'Hard bounced', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @param string $reason Stored reason.
	 */
	public static function reason( $reason ) {
		$reason = sanitize_key( (string) $reason );
		return array_key_exists( $reason, self::reasons() ) ? $reason : '';
	}

	/**
	 * @param string $reason Stored reason.
	 */
	public static function reason_label( $reason ) {
		$reasons = self::reasons();
		$reason  = self::reason( $reason );
		return '' !== $reason ? $reasons[ $reason ] : '';
	}

	/**
	 * Status label. A hard bounce stays unsubscribed and is named on its own.
	 *
	 * @param array<string,mixed> $subscriber Subscriber row.
	 */
	public static function status_label( array $subscriber ) {
		if ( 'unsubscribed' === ( $subscriber['status'] ?? '' ) && 'hard_bounce' === ( $subscriber['unsubscribe_reason'] ?? '' ) ) {
			return __( 'Hard bounced', 'dk-newsletter-for-sendgrid' );
		}
		$labels = array(
			'pending'      => __( 'Pending', 'dk-newsletter-for-sendgrid' ),
			'subscribed'   => __( 'Subscribed', 'dk-newsletter-for-sendgrid' ),
			'unsubscribed' => __( 'Unsubscribed', 'dk-newsletter-for-sendgrid' ),
		);
		$status = (string) ( $subscriber['status'] ?? '' );
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Hard bounces are counted apart from other unsubscribes.
	 *
	 * @return array{pending:int,subscribed:int,unsubscribed:int,hard_bounce:int}
	 */
	public static function status_counts() {
		$table = Installer::table( 'subscribers' );
		$row   = DB::get_row(
			"SELECT
				SUM(status = 'pending') AS pending,
				SUM(status = 'subscribed') AS subscribed,
				SUM(status = 'unsubscribed' AND unsubscribe_reason <> 'hard_bounce') AS unsubscribed,
				SUM(status = 'unsubscribed' AND unsubscribe_reason = 'hard_bounce') AS hard_bounce
			FROM %i",
			array( $table )
		);
		return array(
			'pending'      => (int) ( $row['pending'] ?? 0 ),
			'subscribed'   => (int) ( $row['subscribed'] ?? 0 ),
			'unsubscribed' => (int) ( $row['unsubscribed'] ?? 0 ),
			'hard_bounce'  => (int) ( $row['hard_bounce'] ?? 0 ),
		);
	}

	/**
	 * Mark unsubscribed people who already have a hard-bounce event.
	 */
	public static function mark_hard_bounces() {
		$subs   = Installer::table( 'subscribers' );
		$events = Installer::table( 'events' );
		DB::query(
			"UPDATE %i s
			INNER JOIN %i e ON e.subscriber_id = s.id AND e.event_type = 'bounce'
			SET s.unsubscribe_reason = 'hard_bounce'
			WHERE s.status = 'unsubscribed' AND s.unsubscribe_reason = ''",
			array( $subs, $events )
		);
	}

	/**
	 * Create or update a subscriber and optionally join a list.
	 *
	 * @param array<string,mixed> $data email, first_name, last_name, list_id, consent, status.
	 * @return int|\WP_Error
	 */
	public static function subscribe( array $data ) {
		$email = sanitize_email( $data['email'] ?? '' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'dknm_nlsg_email', __( 'Enter a valid email address.', 'dk-newsletter-for-sendgrid' ) );
		}
		$email = strtolower( $email );

		$status = Settings::double_opt_in() ? 'pending' : 'subscribed';
		if ( ! empty( $data['honor_status'] ) && ! empty( $data['status'] ) && in_array( $data['status'], array( 'pending', 'subscribed', 'unsubscribed' ), true ) ) {
			$status = $data['status'];
		}

		$existing = self::get_by_email( $email );
		$now      = current_time( 'mysql', true );
		$fields   = array(
			'first_name' => sanitize_text_field( $data['first_name'] ?? '' ),
			'last_name'  => sanitize_text_field( $data['last_name'] ?? '' ),
			'updated_at' => $now,
		);

		$table = Installer::table( 'subscribers' );

		if ( $existing ) {
			if ( 'unsubscribed' === $existing['status'] && empty( $data['allow_resubscribe'] ) && 'unsubscribed' !== $status ) {
				return new \WP_Error( 'dknm_nlsg_unsubscribed', __( 'This address is unsubscribed. Confirm the resubscribe from the subscriber screen.', 'dk-newsletter-for-sendgrid' ) );
			}
			if ( 'subscribed' === $existing['status'] && 'pending' === $status && empty( $data['status'] ) ) {
				$status = 'subscribed';
			}
			if ( 'unsubscribed' !== $status ) {
				$fields['status'] = $status;
			}
			if ( ! empty( $data['consent'] ) ) {
				$fields['consent_at'] = $now;
				$fields['consent_ip'] = self::client_ip();
			}
			DB::update( $table, $fields, array( 'id' => (int) $existing['id'] ) );
			$id = (int) $existing['id'];
			if ( 'unsubscribed' !== $status ) {
				DB::query( 'UPDATE %i SET unsubscribed_at = NULL, unsubscribe_reason = %s WHERE id = %d', array( $table, '', $id ) );
			}
			if ( ! $existing['user_id'] ) {
				$user_id = self::ensure_user( $email, $fields['first_name'], $fields['last_name'] );
				if ( ! is_wp_error( $user_id ) ) {
					DB::update( $table, array( 'user_id' => $user_id ), array( 'id' => $id ) );
				}
			}
		} else {
			$user_id = self::ensure_user( $email, $fields['first_name'], $fields['last_name'] );
			if ( is_wp_error( $user_id ) ) {
				return $user_id;
			}
			$inserted = DB::insert(
				$table,
				array(
					'user_id'        => $user_id,
					'email'          => $email,
					'first_name'     => $fields['first_name'],
					'last_name'      => $fields['last_name'],
					'status'         => $status,
					'all_categories' => 1,
					'token'          => self::new_token(),
					'consent_at'     => ! empty( $data['consent'] ) ? $now : null,
					'consent_ip'     => ! empty( $data['consent'] ) ? self::client_ip() : '',
					'created_at'     => $now,
					'updated_at'     => $now,
				)
			);
			if ( ! $inserted ) {
				return new \WP_Error( 'dknm_nlsg_insert', __( 'The subscriber could not be saved.', 'dk-newsletter-for-sendgrid' ) );
			}
			$id = DB::insert_id();
			self::log_event( 0, $id, 'subscribe' );
		}

		$list_id = (int) ( $data['list_id'] ?? 0 );
		if ( $list_id && Lists::get( $list_id ) ) {
			self::join_list( $id, $list_id, 'unsubscribed' === $status ? 'unsubscribed' : 'subscribed' );
		}
		if ( 'pending' === $status ) {
			self::send_confirmation( $id );
		}

		return $id;
	}

	/**
	 * Mail the confirm link to a pending subscriber. Does nothing while sending is off.
	 *
	 * @return true|\WP_Error
	 */
	public static function send_confirmation( $id ) {
		$subscriber = self::get( (int) $id );
		if ( ! $subscriber || 'pending' !== $subscriber['status'] ) {
			return new \WP_Error( 'dknm_nlsg_confirm', __( 'That subscriber is not waiting for confirmation.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( ! Settings::double_opt_in() ) {
			return true;
		}
		if ( ! Settings::sending_enabled() ) {
			return new \WP_Error( 'dknm_nlsg_sending_disabled', __( 'Sending is turned off. The confirmation was not delivered.', 'dk-newsletter-for-sendgrid' ) );
		}
		$template = Templates::get_by_system_key( 'confirm' );
		if ( ! $template || ! Templates::is_published( $template ) ) {
			Installer::ensure_confirm_email();
			$template = Templates::get_by_system_key( 'confirm' );
		}
		if ( ! $template || ! Templates::is_published( $template ) ) {
			return new \WP_Error( 'dknm_nlsg_confirm_email', __( 'Publish the confirmation email before sending it.', 'dk-newsletter-for-sendgrid' ) );
		}
		$vars = array(
			'site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'first_name'  => $subscriber['first_name'] ? (string) $subscriber['first_name'] : __( 'there', 'dk-newsletter-for-sendgrid' ),
			'last_name'   => (string) ( $subscriber['last_name'] ?? '' ),
			'email'       => (string) $subscriber['email'],
			'confirm_url' => Renderer::action_url( 'confirm', (string) $subscriber['token'] ),
		);
		$sent = self::send_message( $subscriber, 'confirm', $vars, $template );
		if ( true === $sent ) {
			$table = Installer::table( 'subscribers' );
			DB::query(
				'UPDATE %i SET confirm_sent_at = %s, reminders_sent = 0, reminder_sent_at = NULL WHERE id = %d',
				array( $table, current_time( 'mysql', true ), (int) $subscriber['id'] )
			);
		}
		return $sent;
	}

	/**
	 * Send one standard message to a subscriber inside the confirm email layout.
	 *
	 * @param array<string,mixed>      $subscriber
	 * @param array<string,string>     $vars
	 * @param array<string,mixed>|null $template The published confirm email, when already loaded.
	 * @return true|\WP_Error
	 */
	public static function send_message( array $subscriber, $key, array $vars, $template = null ) {
		if ( ! $template ) {
			$template = Templates::get_by_system_key( 'confirm' );
		}
		if ( ! $template || ! Templates::is_published( $template ) ) {
			return new \WP_Error( 'dknm_nlsg_confirm_email', __( 'Publish the confirmation email before sending it.', 'dk-newsletter-for-sendgrid' ) );
		}
		$content               = Messages::html( $key, $vars );
		$template['subject']   = Messages::subject( $key, $vars );
		$template['preheader'] = '';
		if ( preg_match( '/<p\b[^>]*>(.*?)<\/p>/s', $content, $snippet ) ) {
			$template['preheader'] = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $snippet[1] ) ) );
		}
		$rendered = Renderer::template_message( $template, $subscriber, $content, true );
		$name     = trim( (string) $subscriber['first_name'] . ' ' . (string) $subscriber['last_name'] );
		return Mailer::send(
			$rendered['subject'],
			$rendered['html'],
			array(
				array(
					'email' => (string) $subscriber['email'],
					'name'  => $name,
				),
			),
			array(
				'context'     => 'system',
				'template_id' => (int) $template['id'],
				'commercial'  => 0,
			)
		);
	}

	public static function join_list( $subscriber_id, $list_id, $status = 'subscribed' ) {
		$table = Installer::table( 'list_subscribers' );
		DB::replace(
			$table,
			array(
				'list_id'       => (int) $list_id,
				'subscriber_id' => (int) $subscriber_id,
				'status'        => $status,
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	public static function list_ids( $subscriber_id ) {
		$table = Installer::table( 'list_subscribers' );
		$ids   = DB::get_col( "SELECT list_id FROM %i WHERE subscriber_id = %d AND status = 'subscribed'", array( $table, $subscriber_id ) );
		return array_map( 'intval', $ids ? $ids : array() );
	}

	public static function set_lists( $subscriber_id, array $list_ids ) {
		$subscriber_id = (int) $subscriber_id;
		$table         = Installer::table( 'list_subscribers' );
		DB::delete( $table, array( 'subscriber_id' => $subscriber_id ) );
		foreach ( $list_ids as $list_id ) {
			$list_id = (int) $list_id;
			if ( $list_id && Lists::get( $list_id ) ) {
				self::join_list( $subscriber_id, $list_id, 'subscribed' );
			}
		}
	}

	/**
	 * @param array<int,int|string> $subscriber_ids
	 * @return array<int,array<int,int>>
	 */
	public static function categories_grouped( array $subscriber_ids ) {
		$subscriber_ids = array_values( array_filter( array_map( 'intval', $subscriber_ids ) ) );
		if ( ! $subscriber_ids ) {
			return array();
		}
		$table        = Installer::table( 'subscriber_categories' );
		$placeholders = implode( ',', array_fill( 0, count( $subscriber_ids ), '%d' ) );
		$rows         = DB::get_results(
			"SELECT subscriber_id, term_id FROM %i WHERE subscriber_id IN ({$placeholders})",
			array_merge( array( $table ), $subscriber_ids )
		);
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$grouped = array();
		foreach ( $rows as $row ) {
			$grouped[ (int) $row['subscriber_id'] ][] = (int) $row['term_id'];
		}
		return $grouped;
	}

	public static function category_ids( $subscriber_id ) {
		$table = Installer::table( 'subscriber_categories' );
		$ids   = DB::get_col( 'SELECT term_id FROM %i WHERE subscriber_id = %d', array( $table, $subscriber_id ) );
		return array_map( 'intval', $ids ? $ids : array() );
	}

	/**
	 * Store all-posts, or the selected categories. No selection unsubscribes the address.
	 *
	 * @return bool True when at least one topic, or all posts, is saved.
	 */
	public static function set_preferences( $subscriber_id, $all_categories, array $term_ids ) {
		$subscriber_id = (int) $subscriber_id;
		$all           = $all_categories ? 1 : 0;
		DB::update(
			Installer::table( 'subscribers' ),
			array(
				'all_categories' => $all,
				'updated_at'     => current_time( 'mysql', true ),
			),
			array( 'id' => $subscriber_id )
		);
		$table = Installer::table( 'subscriber_categories' );
		DB::delete( $table, array( 'subscriber_id' => $subscriber_id ) );
		$kept = 0;
		if ( ! $all ) {
			foreach ( $term_ids as $term_id ) {
				$term_id = (int) $term_id;
				$term    = get_term( $term_id, 'category' );
				if ( $term && ! is_wp_error( $term ) ) {
					DB::insert(
						$table,
						array(
							'subscriber_id' => $subscriber_id,
							'term_id'       => $term_id,
						)
					);
					++$kept;
				}
			}
		}
		if ( $all || $kept > 0 ) {
			return true;
		}
		$row = self::get( $subscriber_id );
		if ( $row && 'unsubscribed' !== $row['status'] ) {
			self::set_status( $subscriber_id, 'unsubscribed', 0, '', 'preference' );
		}
		return false;
	}

	/**
	 * People already stored with no topics are unsubscribed. Runs once.
	 */
	public static function unsubscribe_empty_topics() {
		if ( get_option( 'dknm_nlsg_empty_topics_rule' ) ) {
			return;
		}
		$subs = Installer::table( 'subscribers' );
		$cats = Installer::table( 'subscriber_categories' );
		$ids  = DB::get_col(
			"SELECT s.id FROM %i s WHERE s.all_categories = 0 AND s.status <> 'unsubscribed' AND NOT EXISTS (SELECT 1 FROM %i c WHERE c.subscriber_id = s.id)",
			array( $subs, $cats )
		);
		foreach ( $ids ? $ids : array() as $id ) {
			self::set_status( (int) $id, 'unsubscribed', 0, '', 'topics' );
		}
		update_option( 'dknm_nlsg_empty_topics_rule', '1', false );
	}

	public static function set_status( $id, $status, $campaign_id = 0, $url = '', $reason = '' ) {
		if ( ! in_array( $status, array( 'pending', 'subscribed', 'unsubscribed' ), true ) ) {
			return;
		}
		$fields = array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql', true ),
		);
		$table = Installer::table( 'subscribers' );
		if ( 'unsubscribed' === $status ) {
			$reason = self::reason( $reason );
			if ( '' === $reason ) {
				$reason = 'unsubscribe';
			}
			$fields['unsubscribed_at']     = current_time( 'mysql', true );
			$fields['unsubscribe_reason']  = $reason;
			self::log_event( (int) $campaign_id, (int) $id, 'unsubscribe', $url );
			DB::update( $table, $fields, array( 'id' => (int) $id ) );
		} else {
			DB::query(
				'UPDATE %i SET status = %s, unsubscribed_at = NULL, unsubscribe_reason = %s, updated_at = %s WHERE id = %d',
				array( $table, $status, '', $fields['updated_at'], (int) $id )
			);
		}
		if ( 'unsubscribed' === $status ) {
			DB::update(
				Installer::table( 'list_subscribers' ),
				array( 'status' => 'unsubscribed' ),
				array( 'subscriber_id' => (int) $id )
			);
		}
	}

	/**
	 * Mark a subscriber as subscribed. The public confirm link records the acceptance.
	 *
	 * @param bool $accepted True when the subscriber opened the confirmation link.
	 */
	public static function confirm( $id, $accepted = false ) {
		$id  = (int) $id;
		$row = $accepted ? self::get( $id ) : null;
		self::set_status( $id, 'subscribed' );
		if ( ! $accepted || ! $row || 'pending' !== $row['status'] ) {
			return;
		}
		$now = current_time( 'mysql', true );
		$ip  = self::valid_ip( self::client_ip() );
		DB::update(
			Installer::table( 'subscribers' ),
			array(
				'consent_at' => $now,
				'consent_ip' => $ip,
				'updated_at' => $now,
			),
			array( 'id' => $id )
		);
		self::log_event( 0, $id, 'confirm', '', $ip );
	}

	public static function delete( $id ) {
		$id = (int) $id;
		DB::delete( Installer::table( 'subscriber_categories' ), array( 'subscriber_id' => $id ) );
		DB::delete( Installer::table( 'list_subscribers' ), array( 'subscriber_id' => $id ) );
		DB::delete( Installer::table( 'subscribers' ), array( 'id' => $id ) );
	}

	/**
	 * Subscribed members of a list, or every subscribed person when list_id is 0.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function audience( $list_id, $status = 'subscribed' ) {
		$table   = Installer::table( 'subscribers' );
		$members = Installer::table( 'list_subscribers' );
		$cats    = Installer::table( 'subscriber_categories' );
		$topics  = '(s.all_categories = 1 OR EXISTS (SELECT 1 FROM %i c WHERE c.subscriber_id = s.id))';
		if ( $list_id ) {
			return DB::get_results(
				"SELECT s.* FROM %i s INNER JOIN %i m ON m.subscriber_id = s.id AND m.list_id = %d AND m.status = 'subscribed' WHERE s.status = %s AND {$topics}",
				array( $table, $members, $list_id, $status, $cats )
			);
		}
		return DB::get_results(
			"SELECT s.* FROM %i s WHERE s.status = %s AND {$topics}",
			array( $table, $status, $cats )
		);
	}

	/**
	 * Opens and clicks for one person, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function activity( $subscriber_id, $limit = 100 ) {
		$subscriber_id = (int) $subscriber_id;
		$limit         = max( 1, min( 200, (int) $limit ) );
		if ( $subscriber_id < 1 ) {
			return array();
		}
		$table = Installer::table( 'events' );
		$rows  = DB::get_results(
			"SELECT id, campaign_id, event_type, url, ip, created_at FROM %i WHERE subscriber_id = %d AND event_type IN ('open','click','unsubscribe','confirm','bounce') ORDER BY created_at DESC, id DESC LIMIT %d",
			array( $table, $subscriber_id, $limit )
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Record one open for this person and campaign. A later click does not add another.
	 */
	public static function log_open_once( $campaign_id, $subscriber_id ) {
		$campaign_id   = (int) $campaign_id;
		$subscriber_id = (int) $subscriber_id;
		if ( $campaign_id < 1 || $subscriber_id < 1 ) {
			return;
		}
		$table  = Installer::table( 'events' );
		$exists = (int) DB::get_var(
			"SELECT id FROM %i WHERE campaign_id = %d AND subscriber_id = %d AND event_type = 'open' LIMIT 1",
			array( $table, $campaign_id, $subscriber_id )
		);
		if ( $exists ) {
			return;
		}
		self::log_event( $campaign_id, $subscriber_id, 'open' );
	}

	/**
	 * One sent row per accepted recipient, so a later hard bounce can be tied to this send.
	 *
	 * @param int        $campaign_id    Completed or in-progress campaign.
	 * @param array<int> $subscriber_ids Subscriber ids.
	 */
	public static function log_sends( $campaign_id, array $subscriber_ids ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 || ! $subscriber_ids ) {
			return;
		}
		$table  = Installer::table( 'events' );
		$now    = current_time( 'mysql', true );
		$values = array();
		$params = array();
		foreach ( $subscriber_ids as $subscriber_id ) {
			$subscriber_id = (int) $subscriber_id;
			if ( $subscriber_id < 1 ) {
				continue;
			}
			$values[] = '(%d,%d,%s,%s)';
			$params[] = $campaign_id;
			$params[] = $subscriber_id;
			$params[] = 'sent';
			$params[] = $now;
		}
		if ( ! $values ) {
			return;
		}
		$sql = 'INSERT INTO %i (campaign_id, subscriber_id, event_type, created_at) VALUES ' . implode( ',', $values );
		DB::query( $sql, array_merge( array( $table ), $params ) );
	}

	/**
	 * Record a hard bounce and unsubscribe the address. Does not add an unsubscribe event.
	 *
	 * @param int    $id          Subscriber id.
	 * @param int    $campaign_id Campaign the bounce belongs to. 0 when it cannot be matched.
	 * @param string $reason      Provider reason.
	 * @return bool True when this call newly unsubscribed the address.
	 */
	public static function suppress_bounced( $id, $campaign_id, $reason ) {
		$id  = (int) $id;
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		$campaign_id = (int) $campaign_id;
		$table       = Installer::table( 'events' );
		$already     = (int) DB::get_var(
			"SELECT id FROM %i WHERE subscriber_id = %d AND event_type = 'bounce' AND campaign_id = %d LIMIT 1",
			array( $table, $id, $campaign_id )
		);
		if ( ! $already ) {
			self::log_event( $campaign_id, $id, 'bounce', $reason );
		}
		$now = current_time( 'mysql', true );
		if ( 'unsubscribed' === (string) $row['status'] ) {
			if ( 'hard_bounce' !== (string) ( $row['unsubscribe_reason'] ?? '' ) ) {
				DB::update(
					Installer::table( 'subscribers' ),
					array(
						'unsubscribe_reason' => 'hard_bounce',
						'updated_at'         => $now,
					),
					array( 'id' => $id )
				);
			}
			return false;
		}
		DB::update(
			Installer::table( 'subscribers' ),
			array(
				'status'             => 'unsubscribed',
				'unsubscribed_at'    => $now,
				'unsubscribe_reason' => 'hard_bounce',
				'updated_at'         => $now,
			),
			array( 'id' => $id )
		);
		DB::update(
			Installer::table( 'list_subscribers' ),
			array( 'status' => 'unsubscribed' ),
			array( 'subscriber_id' => $id )
		);
		return true;
	}

	public static function log_event( $campaign_id, $subscriber_id, $type, $url = '', $ip = '' ) {
		$campaign_id = (int) $campaign_id;
		$type        = sanitize_key( $type );
		if ( in_array( $type, array( 'open', 'click' ), true ) && ! Campaigns::has_send( $campaign_id ) ) {
			return;
		}
		if ( in_array( $type, array( 'unsubscribe', 'bounce' ), true ) && ! Campaigns::has_send( $campaign_id ) ) {
			$campaign_id = 0;
		}
		$row = array(
			'campaign_id'   => $campaign_id,
			'subscriber_id' => (int) $subscriber_id,
			'event_type'    => $type,
			'created_at'    => current_time( 'mysql', true ),
		);
		if ( 'bounce' === $row['event_type'] ) {
			$reason = sanitize_text_field( (string) $url );
			if ( '' !== $reason ) {
				$row['url'] = mb_substr( $reason, 0, 500 );
			}
		} else {
			$url = esc_url_raw( (string) $url );
			if ( '' !== $url ) {
				$row['url'] = mb_substr( $url, 0, 500 );
			}
		}
		$ip = self::valid_ip( $ip );
		if ( '' !== $ip ) {
			$row['ip'] = $ip;
		}
		DB::insert( Installer::table( 'events' ), $row );
	}

	/**
	 * @return int|\WP_Error
	 */
	private static function ensure_user( $email, $first_name, $last_name ) {
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			return (int) $user->ID;
		}
		$login = sanitize_user( current( explode( '@', $email ) ), true );
		if ( '' === $login ) {
			$login = 'subscriber';
		}
		$base = $login;
		$i    = 2;
		while ( username_exists( $login ) ) {
			$login = $base . $i;
			++$i;
		}
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true ),
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => trim( $first_name . ' ' . $last_name ) ? trim( $first_name . ' ' . $last_name ) : $login,
				'role'         => 'subscriber',
			)
		);
		return $user_id;
	}

	private static function new_token() {
		return bin2hex( random_bytes( 16 ) );
	}

	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) apply_filters( 'dknm_nlsg_consent_ip', $ip );
	}

	private static function valid_ip( $ip ) {
		$ip = trim( (string) $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
