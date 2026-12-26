<?php
/**
 * Sends a due campaign in preference batches.
 *
 * A digest batches readers who would receive the same posts. Those posts are
 * the ones published during the campaign frequency. The full set goes first.
 * People with no categories, or whose categories match nothing in that
 * window, are skipped. Each smaller set finishes before the next one starts.
 * Personal names and links are filled by SendGrid.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sender {

	const CHUNK = 1000;

	/**
	 * Send every campaign that is due. Does nothing while sending is off.
	 */
	public static function run() {
		if ( ! Settings::sending_enabled() ) {
			return;
		}
		foreach ( self::candidates() as $campaign ) {
			if ( self::due( $campaign ) ) {
				self::deliver( $campaign );
			}
		}
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	public static function due( array $campaign ) {
		$status = (string) ( $campaign['status'] ?? '' );
		if ( ! in_array( $status, array( 'queued', 'scheduled' ), true ) ) {
			return false;
		}
		$occurrence = self::occurrence( $campaign );
		if ( '' === $occurrence ) {
			return false;
		}
		$progress = self::stored( (int) $campaign['id'] );
		return ! ( $progress && $progress['occurrence'] === $occurrence && ! empty( $progress['done'] ) );
	}

	/**
	 * Group the list by the posts each person would receive. Does not send.
	 *
	 * @param array<string,mixed> $campaign
	 * @return array<int,array{key:string,count:int,posts:int,skipped:bool}>
	 */
	public static function plan( array $campaign ) {
		$digest = Types::is_digest( Types::from_campaign( $campaign ) );
		$out    = array();
		foreach ( self::groups( Subscribers::audience( (int) $campaign['list_id'] ), $campaign ) as $group ) {
			$posts = $digest ? self::group_post_count( $group['key'], $campaign ) : 0;
			$out[] = array(
				'key'     => $group['key'],
				'count'   => count( $group['people'] ),
				'posts'   => $posts,
				'skipped' => false,
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	public static function deliver( array $campaign ) {
		$campaign_id = (int) $campaign['id'];
		$occurrence  = self::occurrence( $campaign );
		if ( $campaign_id < 1 || '' === $occurrence || ! self::due( $campaign ) ) {
			return;
		}
		if ( ! self::template_ready( $campaign ) ) {
			Log::add(
				array(
					'context'     => 'campaign',
					'status'      => 'blocked',
					'campaign_id' => $campaign_id,
					'template_id' => (int) ( $campaign['template_id'] ?? 0 ),
					'detail'      => __( 'Publish the campaign email before it can be sent.', 'dk-newsletter-for-sendgrid' ),
				)
			);
			return;
		}

		$issue = $campaign;
		if ( 'recurring' === ( $campaign['type'] ?? '' ) && 'scheduled' === ( $campaign['status'] ?? '' ) ) {
			$issue = Campaigns::record_issue( $campaign, $occurrence );
			if ( ! $issue ) {
				Log::add(
					array(
						'context'     => 'campaign',
						'status'      => 'blocked',
						'campaign_id' => $campaign_id,
						'template_id' => (int) ( $campaign['template_id'] ?? 0 ),
						'detail'      => __( 'The completed campaign row could not be saved, so this send did not start.', 'dk-newsletter-for-sendgrid' ),
					)
				);
				return;
			}
		}
		$issue_id = (int) $issue['id'];

		// Drop addresses that already hard-bounced before this audience is built. Does not send mail.
		Bounces::before_send();

		$progress = self::stored( $campaign_id );
		$sent     = array();
		if ( $progress && $progress['occurrence'] === $occurrence && ! empty( $progress['sent'] ) && is_array( $progress['sent'] ) ) {
			$sent = $progress['sent'];
		}
		$digest = Types::is_digest( Types::from_campaign( $campaign ) );
		$failed = false;

		// One post set is finished, including every 1,000-person request, before the next set starts.
		foreach ( self::groups( Subscribers::audience( (int) $campaign['list_id'] ), $campaign ) as $group ) {
			$pending = array();
			foreach ( $group['people'] as $person ) {
				if ( empty( $sent[ (int) $person['id'] ] ) ) {
					$pending[] = $person;
				}
			}
			if ( ! $pending ) {
				continue;
			}
			$rendered = Renderer::campaign( $issue, $pending[0], true, true );
			if ( $digest && ! empty( $rendered['skipped'] ) ) {
				foreach ( $pending as $person ) {
					$sent[ (int) $person['id'] ] = 1;
				}
				self::remember( $campaign_id, $occurrence, $sent, false );
				continue;
			}
			foreach ( array_chunk( $pending, self::CHUNK ) as $chunk ) {
				$people = array();
				foreach ( $chunk as $person ) {
					$people[] = array(
						'email'         => (string) $person['email'],
						'name'          => trim( (string) $person['first_name'] . ' ' . (string) $person['last_name'] ),
						'substitutions' => self::substitutions( $person, $issue ),
					);
				}
				$result = Mailer::send(
					$rendered['subject'],
					$rendered['html'],
					$people,
					array(
						'context'     => 'campaign',
						'campaign_id' => $issue_id,
						'template_id' => (int) ( $issue['template_id'] ?? 0 ),
						'commercial'  => Types::is_commercial( Types::from_campaign( $issue ) ) ? 1 : 0,
						'categories'  => array( Click_Stats::category( $issue_id ) ),
					)
				);
				if ( is_wp_error( $result ) ) {
					$failed = true;
					break 2;
				}
				$accepted = array();
				foreach ( $chunk as $person ) {
					$sent[ (int) $person['id'] ] = 1;
					$accepted[]                  = (int) $person['id'];
				}
				Subscribers::log_sends( $issue_id, $accepted );
				self::remember( $campaign_id, $occurrence, $sent, false );
			}
		}

		if ( $failed ) {
			return;
		}
		Campaigns::complete( $issue_id );
		if ( 'recurring' === ( $campaign['type'] ?? '' ) && 'scheduled' === ( $campaign['status'] ?? '' ) ) {
			self::remember( $campaign_id, $occurrence, array(), true );
			return;
		}
		self::forget( $campaign_id );
	}

	/**
	 * @param array<int,array<string,mixed>> $people
	 * @param array<string,mixed>|null      $campaign
	 * @return array<int,array{key:string,people:array<int,array<string,mixed>>}>
	 */
	public static function groups( array $people, $campaign = null ) {
		if ( is_array( $campaign ) && Types::is_digest( Types::from_campaign( $campaign ) ) ) {
			return self::content_groups( $people, $campaign );
		}
		return self::preference_groups( $people );
	}

	/**
	 * Readers who would receive the same posts share a group. The full window
	 * is first. An empty match is omitted.
	 *
	 * @param array<int,array<string,mixed>> $people
	 * @param array<string,mixed>           $campaign
	 * @return array<int,array{key:string,people:array<int,array<string,mixed>>}>
	 */
	private static function content_groups( array $people, array $campaign ) {
		$full = Renderer::digest_post_ids(
			array(
				'id'             => 0,
				'all_categories' => 1,
			),
			$campaign
		);
		if ( ! $full ) {
			return array();
		}
		$full_key = implode( ',', $full );
		$specific = array();
		foreach ( $people as $person ) {
			if ( empty( $person['all_categories'] ) && ! ( isset( $person['term_ids'] ) && is_array( $person['term_ids'] ) ) ) {
				$specific[] = (int) $person['id'];
			}
		}
		$chosen  = Subscribers::categories_grouped( $specific );
		$buckets = array();
		foreach ( $people as $person ) {
			if ( empty( $person['all_categories'] ) && ! ( isset( $person['term_ids'] ) && is_array( $person['term_ids'] ) ) ) {
				$person['term_ids'] = $chosen[ (int) $person['id'] ] ?? array();
			}
			$ids = Renderer::digest_post_ids( $person, $campaign );
			if ( ! $ids ) {
				continue;
			}
			$key = implode( ',', $ids ) === $full_key ? '*' : implode( ',', $ids );
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'key'    => $key,
					'people' => array(),
				);
			}
			$buckets[ $key ]['people'][] = $person;
		}
		return self::sort_groups( array_values( $buckets ) );
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	private static function group_post_count( $key, array $campaign ) {
		if ( '*' === $key ) {
			return count(
				Renderer::digest_post_ids(
					array(
						'id'             => 0,
						'all_categories' => 1,
					),
					$campaign
				)
			);
		}
		$key = (string) $key;
		if ( '' === $key ) {
			return 0;
		}
		return substr_count( $key, ',' ) + 1;
	}

	/**
	 * @param array<int,array<string,mixed>> $people
	 * @return array<int,array{key:string,people:array<int,array<string,mixed>>}>
	 */
	private static function preference_groups( array $people ) {
		$specific = array();
		foreach ( $people as $person ) {
			if ( empty( $person['all_categories'] ) && ! ( isset( $person['term_ids'] ) && is_array( $person['term_ids'] ) ) ) {
				$specific[] = (int) $person['id'];
			}
		}
		$chosen  = Subscribers::categories_grouped( $specific );
		$buckets = array();
		foreach ( $people as $person ) {
			if ( ! empty( $person['all_categories'] ) ) {
				$key = '*';
			} else {
				$terms = isset( $person['term_ids'] ) && is_array( $person['term_ids'] )
					? $person['term_ids']
					: ( $chosen[ (int) $person['id'] ] ?? array() );
				$terms = array_values( array_unique( array_filter( array_map( 'intval', $terms ) ) ) );
				sort( $terms, SORT_NUMERIC );
				// No selected categories: this person is not part of a batch.
				if ( ! $terms ) {
					continue;
				}
				$key = implode( ',', $terms );
			}
			if ( ! isset( $buckets[ $key ] ) ) {
				$buckets[ $key ] = array(
					'key'    => $key,
					'people' => array(),
				);
			}
			$buckets[ $key ]['people'][] = $person;
		}
		return self::sort_groups( array_values( $buckets ) );
	}

	/**
	 * @param array<int,array{key:string,people:array<int,array<string,mixed>>}> $groups
	 * @return array<int,array{key:string,people:array<int,array<string,mixed>>}>
	 */
	private static function sort_groups( array $groups ) {
		usort(
			$groups,
			static function ( $left, $right ) {
				$left_all  = '*' === $left['key'];
				$right_all = '*' === $right['key'];
				if ( $left_all !== $right_all ) {
					return $left_all ? -1 : 1;
				}
				$count = count( $right['people'] ) <=> count( $left['people'] );
				if ( 0 !== $count ) {
					return $count;
				}
				return strcmp( (string) $left['key'], (string) $right['key'] );
			}
		);
		return $groups;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function candidates() {
		$table = Installer::table( 'campaigns' );
		$rows  = DB::get_results( "SELECT * FROM %i WHERE parent_id = 0 AND status IN ('queued','scheduled') ORDER BY id ASC", array( $table ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	private static function template_ready( array $campaign ) {
		$template_id = (int) ( $campaign['template_id'] ?? 0 );
		if ( $template_id < 1 ) {
			return '' !== trim( (string) ( $campaign['body'] ?? '' ) ) || '' !== trim( (string) ( $campaign['subject'] ?? '' ) );
		}
		$template = Templates::get( $template_id );
		return $template && Templates::is_published( $template );
	}

	/**
	 * @param array<string,mixed> $person
	 * @param array<string,mixed> $campaign
	 * @return array<string,string>
	 */
	private static function substitutions( array $person, array $campaign ) {
		$first = (string) ( $person['first_name'] ?? '' );
		if ( '' === $first ) {
			$first = __( 'there', 'dk-newsletter-for-sendgrid' );
		}
		$token = (string) ( $person['token'] ?? '' );
		$id    = (int) $campaign['id'];
		return array(
			'{first_name}'       => esc_html( $first ),
			'{last_name}'        => esc_html( (string) ( $person['last_name'] ?? '' ) ),
			'{email}'            => esc_html( (string) ( $person['email'] ?? '' ) ),
			'{unsubscribe_url}'  => esc_url( Renderer::action_url( 'unsubscribe', $token, $id ) ),
			'{preferences_url}'  => esc_url( Renderer::action_url( 'preferences', $token ) ),
			'{open_url}'         => esc_url( Tracking::open_url( $id, $token ) ),
		);
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	private static function occurrence( array $campaign ) {
		$status = (string) ( $campaign['status'] ?? '' );
		if ( 'queued' === $status ) {
			return 'once';
		}
		if ( 'scheduled' !== $status ) {
			return '';
		}
		if ( 'one_off' === ( $campaign['type'] ?? '' ) ) {
			if ( empty( $campaign['send_at'] ) ) {
				return '';
			}
			try {
				$at = new \DateTimeImmutable( (string) $campaign['send_at'], new \DateTimeZone( 'UTC' ) );
			} catch ( \Exception $e ) {
				return '';
			}
			if ( $at > new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) ) {
				return '';
			}
			return 'once';
		}
		$slot = self::previous_slot( $campaign );
		if ( '' === $slot || self::slot_before_save( $campaign, $slot ) ) {
			return '';
		}
		return $slot;
	}

	/**
	 * A slot that passed before the campaign was last saved is not due.
	 * Scheduling on Thursday does not send last week's issue.
	 *
	 * @param array<string,mixed> $campaign
	 */
	private static function slot_before_save( array $campaign, $slot ) {
		$updated = trim( (string) ( $campaign['updated_at'] ?? '' ) );
		if ( '' === $updated ) {
			return false;
		}
		try {
			$slot_at = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', (string) $slot, wp_timezone() );
			$saved   = new \DateTimeImmutable( $updated, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return true;
		}
		return ! $slot_at || $slot_at < $saved;
	}

	/**
	 * Most recent recurrence at or before now, in the site timezone.
	 *
	 * @param array<string,mixed> $campaign
	 */
	private static function previous_slot( array $campaign ) {
		$tz   = wp_timezone();
		$now  = new \DateTimeImmutable( 'now', $tz );
		$time = $campaign['send_time'] ?: '09:00';
		$bits = array_map( 'intval', explode( ':', (string) $time ) );
		$hour = $bits[0] ?? 9;
		$minute = $bits[1] ?? 0;
		$slot = $now->setTime( $hour, $minute, 0 );

		if ( 'daily' === ( $campaign['recurrence'] ?? '' ) ) {
			if ( $slot > $now ) {
				$slot = $slot->modify( '-1 day' );
			}
			return $slot->format( 'Y-m-d H:i' );
		}

		if ( 'monthly' === ( $campaign['recurrence'] ?? '' ) ) {
			$day  = max( 1, min( 28, (int) $campaign['day_of'] ) );
			$slot = $slot->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), $day );
			if ( $slot > $now ) {
				$slot = $slot->modify( '-1 month' );
			}
			return $slot->format( 'Y-m-d H:i' );
		}

		$want  = (int) $campaign['day_of'];
		$delta = ( (int) $slot->format( 'w' ) - $want + 7 ) % 7;
		if ( $delta ) {
			$slot = $slot->modify( '-' . $delta . ' days' );
		}
		if ( $slot > $now ) {
			$slot = $slot->modify( '-7 days' );
		}
		return $slot->format( 'Y-m-d H:i' );
	}

	/**
	 * @return array{occurrence:string,done:bool,sent:array<int,int>}|null
	 */
	private static function stored( $campaign_id ) {
		$all = get_option( 'dknm_nlsg_send_progress', array() );
		if ( ! is_array( $all ) || empty( $all[ $campaign_id ] ) || ! is_array( $all[ $campaign_id ] ) ) {
			return null;
		}
		$row = $all[ $campaign_id ];
		return array(
			'occurrence' => (string) ( $row['occurrence'] ?? '' ),
			'done'       => ! empty( $row['done'] ),
			'sent'       => isset( $row['sent'] ) && is_array( $row['sent'] ) ? $row['sent'] : array(),
		);
	}

	/**
	 * @param array<int,int> $sent
	 */
	private static function remember( $campaign_id, $occurrence, array $sent, $done ) {
		$all = get_option( 'dknm_nlsg_send_progress', array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $campaign_id ] = array(
			'occurrence' => (string) $occurrence,
			'done'       => (bool) $done,
			'sent'       => $done ? array() : $sent,
		);
		update_option( 'dknm_nlsg_send_progress', $all, false );
	}

	private static function forget( $campaign_id ) {
		$all = get_option( 'dknm_nlsg_send_progress', array() );
		if ( ! is_array( $all ) || ! isset( $all[ $campaign_id ] ) ) {
			return;
		}
		unset( $all[ $campaign_id ] );
		update_option( 'dknm_nlsg_send_progress', $all, false );
	}
}
