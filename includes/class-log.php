<?php
/**
 * One row per send attempt or batch.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Log {

	/**
	 * @param array<string,mixed> $row
	 */
	public static function add( array $row ) {
		$emails = array();
		if ( ! empty( $row['emails'] ) && is_array( $row['emails'] ) ) {
			foreach ( $row['emails'] as $email ) {
				$email = sanitize_email( (string) $email );
				if ( is_email( $email ) ) {
					$emails[] = $email;
				}
			}
		}
		$recipient = isset( $row['recipient'] ) ? sanitize_email( (string) $row['recipient'] ) : '';
		if ( ! $recipient && $emails ) {
			$recipient = $emails[0];
			if ( count( $emails ) > 1 ) {
				$recipient .= ' +' . ( count( $emails ) - 1 );
			}
		}

		DB::insert(
			Installer::table( 'logs' ),
			array(
				'created_at'  => current_time( 'mysql' ),
				'context'     => sanitize_key( (string) ( $row['context'] ?? 'send' ) ),
				'status'      => sanitize_key( (string) ( $row['status'] ?? 'failed' ) ),
				'subject'     => mb_substr( sanitize_text_field( (string) ( $row['subject'] ?? '' ) ), 0, 191 ),
				'recipient'   => mb_substr( $recipient, 0, 191 ),
				'recipients'  => isset( $row['recipients'] ) ? max( 0, (int) $row['recipients'] ) : count( $emails ),
				'campaign_id' => (int) ( $row['campaign_id'] ?? 0 ),
				'template_id' => (int) ( $row['template_id'] ?? 0 ),
				'detail'      => mb_substr( sanitize_text_field( (string) ( $row['detail'] ?? '' ) ), 0, 255 ),
			)
		);
	}

	/**
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( $search, $status, $per_page, $page, $orderby = 'created_at', $order = 'DESC' ) {
		$table    = Installer::table( 'logs' );
		$orderby  = in_array( $orderby, array( 'created_at', 'id' ), true ) ? $orderby : 'created_at';
		$order    = 'ASC' === strtoupper( (string) $order ) ? 'ASC' : 'DESC';
		$order_sql = 'ASC' === $order ? 'ASC' : 'DESC';
		$where    = array( '1=1' );
		$values   = array( $table );
		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$values[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . DB::esc_like( $search ) . '%';
			$where[]  = '(subject LIKE %s OR recipient LIKE %s OR detail LIKE %s)';
			$values[] = $like;
			$values[] = $like;
			$values[] = $like;
		}
		$where_sql = implode( ' AND ', $where );
		$count     = (int) DB::get_var( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $values );
		$items     = DB::get_results(
			"SELECT * FROM %i WHERE {$where_sql} ORDER BY %i {$order_sql} LIMIT %d OFFSET %d",
			array_merge( $values, array( $orderby, max( 1, (int) $per_page ), max( 0, ( (int) $page - 1 ) * (int) $per_page ) ) )
		);
		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $count,
		);
	}

	/**
	 * @return array<string,int>
	 */
	/**
	 * Remove failed rows. Sent and blocked rows stay.
	 */
	public static function delete_failed() {
		$deleted = DB::delete(
			Installer::table( 'logs' ),
			array( 'status' => 'failed' ),
			array( '%s' )
		);
		return false === $deleted ? 0 : (int) $deleted;
	}

	public static function counts() {
		$table = Installer::table( 'logs' );
		$rows  = DB::get_results( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', array( $table ) );
		$out   = array(
			'all'     => 0,
			'sent'    => 0,
			'failed'  => 0,
			'blocked' => 0,
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key = (string) $row['status'];
				$out[ $key ] = (int) $row['n'];
				$out['all'] += (int) $row['n'];
			}
		}
		return $out;
	}
}
