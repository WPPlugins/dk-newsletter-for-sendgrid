<?php
/**
 * Mailing lists.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Lists {

	public static function all() {
		$table = Installer::table( 'lists' );
		return DB::get_results( 'SELECT * FROM %i ORDER BY name ASC', array( $table ) );
	}

	public static function get( $id ) {
		$table = Installer::table( 'lists' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE id = %d', array( $table, $id ) );
		return $row ? $row : null;
	}

	public static function get_by_slug( $slug ) {
		$table = Installer::table( 'lists' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE slug = %s', array( $table, $slug ) );
		return $row ? $row : null;
	}

	public static function save( array $data, $id = 0 ) {
		$now  = current_time( 'mysql', true );
		$name = sanitize_text_field( $data['name'] ?? '' );
		if ( '' === $name ) {
			return new \WP_Error( 'dknm_nlsg_list_name', __( 'A list needs a name.', 'dk-newsletter-for-sendgrid' ) );
		}
		$slug = sanitize_title( $data['slug'] ?? $name );
		if ( '' === $slug ) {
			$slug = 'list';
		}
		$row = array(
			'name'        => $name,
			'slug'        => self::unique_slug( $slug, (int) $id ),
			'description' => sanitize_textarea_field( $data['description'] ?? '' ),
			'updated_at'  => $now,
		);
		$table = Installer::table( 'lists' );
		if ( $id ) {
			DB::update( $table, $row, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$row['created_at'] = $now;
		DB::insert( $table, $row );
		return DB::insert_id();
	}

	public static function delete( $id ) {
		$id = (int) $id;
		DB::delete( Installer::table( 'list_subscribers' ), array( 'list_id' => $id ) );
		DB::delete( Installer::table( 'lists' ), array( 'id' => $id ) );
	}

	/**
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( $args = array() ) {
		$table    = Installer::table( 'lists' );
		$members  = Installer::table( 'list_subscribers' );
		$subs     = Installer::table( 'subscribers' );
		$paged    = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$offset   = ( $paged - 1 ) * $per_page;
		$allowed  = array( 'name', 'slug', 'created_at' );
		$orderby  = in_array( $args['orderby'] ?? '', $allowed, true ) ? $args['orderby'] : 'name';
		$order    = ( isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ) ? 'DESC' : 'ASC';
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$filled   = sanitize_key( (string) ( $args['filled'] ?? '' ) );

		$join   = "LEFT JOIN (SELECT list_id, COUNT(*) AS total FROM %i WHERE status = 'subscribed' GROUP BY list_id) counts ON counts.list_id = l.id";
		$join  .= " LEFT JOIN (SELECT m.list_id, COUNT(*) AS total FROM %i m INNER JOIN %i s ON s.id = m.subscriber_id WHERE s.status = 'unsubscribed' AND s.unsubscribe_reason <> 'hard_bounce' GROUP BY m.list_id) lefts ON lefts.list_id = l.id";
		$join  .= " LEFT JOIN (SELECT m.list_id, COUNT(*) AS total FROM %i m INNER JOIN %i s ON s.id = m.subscriber_id WHERE s.status = 'unsubscribed' AND s.unsubscribe_reason = 'hard_bounce' GROUP BY m.list_id) bounces ON bounces.list_id = l.id";
		$where  = array( '1=1' );
		$params = array( $table, $members, $members, $subs, $members, $subs );
		if ( '' !== $search ) {
			$like     = '%' . DB::esc_like( $search ) . '%';
			$where[]  = '(l.name LIKE %s OR l.slug LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( 'has' === $filled ) {
			$where[] = 'COALESCE(counts.total, 0) > 0';
		} elseif ( 'empty' === $filled ) {
			$where[] = 'COALESCE(counts.total, 0) = 0';
		}
		$where_sql = implode( ' AND ', $where );
		$order_sql = 'DESC' === $order ? 'DESC' : 'ASC';
		$count_sql = "SELECT COUNT(*) FROM %i l {$join} WHERE {$where_sql}";
		$list_sql  = "SELECT l.*, COALESCE(counts.total, 0) AS subscriber_count, COALESCE(lefts.total, 0) AS unsubscribed_count, COALESCE(bounces.total, 0) AS hard_bounce_count FROM %i l {$join} WHERE {$where_sql} ORDER BY l.%i {$order_sql} LIMIT %d OFFSET %d";

		$total = (int) DB::get_var( $count_sql, $params );
		$rows  = DB::get_results( $list_sql, array_merge( $params, array( $orderby, $per_page, $offset ) ) );

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Subscribed members, other unsubscribes, and hard bounces on each list.
	 *
	 * @return array<int,array{subscribed:int,unsubscribed:int,hard_bounce:int}>
	 */
	public static function counts() {
		$members = Installer::table( 'list_subscribers' );
		$subs    = Installer::table( 'subscribers' );
		$rows    = DB::get_results(
			"SELECT m.list_id,
				SUM(m.status = 'subscribed') AS subscribed,
				SUM(s.status = 'unsubscribed' AND s.unsubscribe_reason <> 'hard_bounce') AS unsubscribed,
				SUM(s.status = 'unsubscribed' AND s.unsubscribe_reason = 'hard_bounce') AS hard_bounce
			FROM %i m
			INNER JOIN %i s ON s.id = m.subscriber_id
			GROUP BY m.list_id",
			array( $members, $subs )
		);
		$counts = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$counts[ (int) $row['list_id'] ] = array(
				'subscribed'   => (int) $row['subscribed'],
				'unsubscribed' => (int) $row['unsubscribed'],
				'hard_bounce'  => (int) $row['hard_bounce'],
			);
		}
		return $counts;
	}

	private static function unique_slug( $slug, $ignore_id ) {
		$table = Installer::table( 'lists' );
		$base  = $slug;
		$i     = 2;
		while ( true ) {
			$found = (int) DB::get_var( 'SELECT id FROM %i WHERE slug = %s AND id != %d', array( $table, $slug, $ignore_id ) );
			if ( ! $found ) {
				return $slug;
			}
			$slug = $base . '-' . $i;
			++$i;
		}
	}
}
