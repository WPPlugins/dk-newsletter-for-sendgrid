<?php
/**
 * Opt-in reminders. A pending subscriber gets one reminder a day for a set
 * number of days after the confirmation email, then reminders stop.
 * Off by default. Only confirmation emails sent after the switch was turned
 * on are followed, so older pending addresses are not mailed.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Reminders {

	/** Allowed drift for an hourly job, so a reminder lands on the same hour each day. */
	const SLACK = 1800;

	public static function enabled() {
		$s = Settings::get();
		return ! empty( $s['confirm_reminders'] ) && (int) $s['confirm_reminders_since'] > 0 && Settings::double_opt_in();
	}

	public static function days() {
		return min( 30, max( 1, (int) Settings::get()['confirm_reminder_days'] ) );
	}

	/**
	 * Reminder vars. Day n of X leaves X - n + 1 days, counting today. The last one is the final reminder.
	 *
	 * @return array<string,string>
	 */
	public static function vars( array $subscriber, $number, $days ) {
		$left = max( 1, (int) $days - (int) $number + 1 );
		$text = sprintf(
			/* translators: %d: number of days */
			_n( '%d day', '%d days', $left, 'dk-newsletter-for-sendgrid' ),
			$left
		);
		$final = 1 === $left;
		return array(
			'site_name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'first_name'     => ! empty( $subscriber['first_name'] ) ? (string) $subscriber['first_name'] : __( 'there', 'dk-newsletter-for-sendgrid' ),
			'last_name'      => (string) ( $subscriber['last_name'] ?? '' ),
			'email'          => (string) ( $subscriber['email'] ?? '' ),
			'confirm_url'    => ! empty( $subscriber['token'] ) ? Renderer::action_url( 'confirm', (string) $subscriber['token'] ) : 'https://example.com/confirm',
			'days_left'      => (string) $left,
			'days_left_text' => $text,
			'reminder_number' => (string) (int) $number,
			'reminder_total' => (string) (int) $days,
			'deadline_note'  => $final
				? __( 'This is your final reminder. After today we will stop asking.', 'dk-newsletter-for-sendgrid' )
				: sprintf(
					/* translators: %s: "3 days" */
					__( 'You have %s left to confirm before we stop asking.', 'dk-newsletter-for-sendgrid' ),
					$text
				),
			'final_label'    => $final ? __( 'Final reminder: ', 'dk-newsletter-for-sendgrid' ) : '',
		);
	}

	/**
	 * Pending subscribers due a reminder now.
	 *
	 * @return array<int,array{subscriber:array<string,mixed>,number:int,days_left:int}>
	 */
	public static function due( $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$days  = self::days();
		$since = (int) Settings::get()['confirm_reminders_since'];
		if ( $since < 1 ) {
			return array();
		}
		$table = Installer::table( 'subscribers' );
		$rows  = DB::get_results(
			"SELECT * FROM %i WHERE status = 'pending' AND confirm_sent_at IS NOT NULL AND confirm_sent_at >= %s AND reminders_sent < %d ORDER BY id ASC LIMIT 500",
			array( $table, gmdate( 'Y-m-d H:i:s', $since ), $days )
		);
		$out = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$sent   = strtotime( $row['confirm_sent_at'] . ' UTC' );
			$number = (int) $row['reminders_sent'] + 1;
			if ( ! $sent || $now + self::SLACK < $sent + $number * DAY_IN_SECONDS ) {
				continue;
			}
			// Past the last reminder day: stop trying, no catch-up.
			if ( $now > $sent + ( $days + 1 ) * DAY_IN_SECONDS ) {
				continue;
			}
			$last = $row['reminder_sent_at'] ? strtotime( $row['reminder_sent_at'] . ' UTC' ) : 0;
			if ( $last && $now - $last < DAY_IN_SECONDS - self::SLACK ) {
				continue;
			}
			$out[] = array(
				'subscriber' => $row,
				'number'     => $number,
				'days_left'  => max( 1, $days - $number + 1 ),
			);
		}
		return $out;
	}

	/**
	 * Called from the hourly job. With $dry, nothing is sent or stored.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function run( $dry = false ) {
		if ( ! $dry && ( ! self::enabled() || ! Settings::sending_enabled() ) ) {
			return array();
		}
		$days   = self::days();
		$report = array();
		$table  = Installer::table( 'subscribers' );
		foreach ( self::due() as $item ) {
			$row    = $item['subscriber'];
			$vars   = self::vars( $row, $item['number'], $days );
			$entry  = array(
				'id'        => (int) $row['id'],
				'email'     => (string) $row['email'],
				'number'    => $item['number'],
				'days_left' => $item['days_left'],
				'subject'   => Messages::subject( 'confirm_reminder', $vars ),
			);
			if ( $dry ) {
				$entry['result'] = 'dry run';
				$report[]        = $entry;
				continue;
			}
			$now = current_time( 'mysql', true );
			// Claim the slot first so a second run cannot send the same reminder.
			$claimed = DB::query(
				"UPDATE %i SET reminders_sent = %d, reminder_sent_at = %s WHERE id = %d AND status = 'pending' AND reminders_sent = %d",
				array( $table, $item['number'], $now, (int) $row['id'], $item['number'] - 1 )
			);
			if ( 1 !== (int) $claimed ) {
				continue;
			}
			$sent = Subscribers::send_message( $row, 'confirm_reminder', $vars );
			if ( is_wp_error( $sent ) ) {
				if ( $row['reminder_sent_at'] ) {
					DB::query(
						'UPDATE %i SET reminders_sent = %d, reminder_sent_at = %s WHERE id = %d AND reminders_sent = %d',
						array( $table, $item['number'] - 1, $row['reminder_sent_at'], (int) $row['id'], $item['number'] )
					);
				} else {
					DB::query(
						'UPDATE %i SET reminders_sent = %d, reminder_sent_at = NULL WHERE id = %d AND reminders_sent = %d',
						array( $table, $item['number'] - 1, (int) $row['id'], $item['number'] )
					);
				}
				$entry['result'] = $sent->get_error_message();
			} else {
				$entry['result'] = 'sent';
			}
			$report[] = $entry;
		}
		return $report;
	}

	/**
	 * Pending subscribers by age, for the settings screen.
	 *
	 * @return array{total:int,followed:int,oldest:string,newest:string}
	 */
	public static function pending_summary() {
		$table = Installer::table( 'subscribers' );
		$since = (int) Settings::get()['confirm_reminders_since'];
		$row   = DB::get_row( "SELECT COUNT(*) AS total, MIN(created_at) AS oldest, MAX(created_at) AS newest FROM %i WHERE status = 'pending'", array( $table ) );
		$followed = 0;
		if ( $since > 0 ) {
			$followed = (int) DB::get_var(
				"SELECT COUNT(*) FROM %i WHERE status = 'pending' AND confirm_sent_at >= %s AND reminders_sent < %d",
				array( $table, gmdate( 'Y-m-d H:i:s', $since ), self::days() )
			);
		}
		return array(
			'total'    => (int) ( $row['total'] ?? 0 ),
			'followed' => $followed,
			'oldest'   => (string) ( $row['oldest'] ?? '' ),
			'newest'   => (string) ( $row['newest'] ?? '' ),
		);
	}
}
