<?php
/**
 * Campaign layouts and system email templates.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Templates {

	public static function all( $email_type = '' ) {
		$table      = Installer::table( 'templates' );
		$email_type = sanitize_key( (string) $email_type );
		if ( 'newsletter' === $email_type ) {
			return DB::get_results( "SELECT * FROM %i WHERE email_type = 'newsletter' OR (email_type = 'marketing' AND schedule = 'recurring') ORDER BY name ASC", array( $table ) );
		}
		if ( 'marketing' === $email_type ) {
			return DB::get_results( "SELECT * FROM %i WHERE email_type = 'marketing' AND schedule <> 'recurring' ORDER BY name ASC", array( $table ) );
		}
		if ( isset( Types::choices()[ $email_type ] ) ) {
			return DB::get_results( 'SELECT * FROM %i WHERE email_type = %s ORDER BY name ASC', array( $table, $email_type ) );
		}
		return DB::get_results( 'SELECT * FROM %i ORDER BY email_type ASC, name ASC', array( $table ) );
	}

	/**
	 * Emails a campaign can send.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function published() {
		$table = Installer::table( 'templates' );
		$rows  = DB::get_results( "SELECT * FROM %i WHERE status = 'published' ORDER BY name ASC", array( $table ) );
		return $rows ? $rows : array();
	}

	/**
	 * A missing status is treated as published so older rows still send.
	 *
	 * @param array<string,mixed> $template Email row.
	 */
	public static function is_published( array $template ) {
		if ( ! array_key_exists( 'status', $template ) || '' === (string) $template['status'] ) {
			return true;
		}
		return 'published' === $template['status'];
	}

	/**
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( $args = array() ) {
		$table    = Installer::table( 'templates' );
		$paged    = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$offset   = ( $paged - 1 ) * $per_page;
		$allowed  = array( 'name', 'email_type', 'updated_at' );
		$orderby  = in_array( $args['orderby'] ?? '', $allowed, true ) ? $args['orderby'] : 'name';
		$order    = ( isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ) ? 'DESC' : 'ASC';
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$type     = sanitize_key( (string) ( $args['email_type'] ?? '' ) );
		$where    = array( '1=1' );
		$params   = array( $table );
		if ( '' !== $search ) {
			$like     = '%' . DB::esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR subject LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( isset( Types::choices()[ $type ] ) ) {
			$where[]  = 'email_type = %s';
			$params[] = $type;
		}
		$where_sql = implode( ' AND ', $where );
		$order_sql = 'DESC' === $order ? 'DESC' : 'ASC';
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
	 * @return array<string,int>
	 */
	public static function type_counts() {
		$table  = Installer::table( 'templates' );
		$rows   = DB::get_results( 'SELECT email_type, COUNT(*) AS total FROM %i GROUP BY email_type', array( $table ) );
		$counts = array();
		foreach ( array_keys( Types::choices() ) as $type ) {
			$counts[ $type ] = 0;
		}
		foreach ( $rows as $row ) {
			$type = sanitize_key( (string) $row['email_type'] );
			if ( isset( $counts[ $type ] ) ) {
				$counts[ $type ] = (int) $row['total'];
			}
		}
		return $counts;
	}

	public static function get( $id ) {
		$table = Installer::table( 'templates' );
		$row   = DB::get_row( 'SELECT * FROM %i WHERE id = %d', array( $table, $id ) );
		return $row ? $row : null;
	}

	public static function get_by_system_key( $key ) {
		$table = Installer::table( 'templates' );
		$row   = DB::get_row(
			"SELECT * FROM %i WHERE email_type = 'transactional' AND system_key = %s ORDER BY id ASC LIMIT 1",
			array( $table, $key )
		);
		return $row ? $row : null;
	}

	/**
	 * @param array<string,mixed> $data
	 * @return int|\WP_Error
	 */
	public static function save( array $data, $id = 0 ) {
		$name = sanitize_text_field( $data['name'] ?? '' );
		if ( '' === $name ) {
			return new \WP_Error( 'dknm_nlsg_template_name', __( 'A template needs a name.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( isset( $data['email_type'] ) && '' !== (string) $data['email_type'] ) {
			$email_type = Types::sanitize( $data['email_type'] );
		} elseif ( 'system' === ( $data['kind'] ?? '' ) ) {
			$email_type = 'transactional';
		} else {
			$email_type = 'newsletter';
		}
		$kind = 'transactional' === $email_type ? 'system' : 'campaign';
		$key  = sanitize_key( $data['system_key'] ?? '' );
		if ( 'transactional' !== $email_type ) {
			$key = '';
		}
		$existing = $id ? self::get( (int) $id ) : null;
		$schedule = sanitize_key( (string) ( $existing['schedule'] ?? 'one_off' ) );
		if ( 'transactional' === $email_type || ! in_array( $schedule, array( 'one_off', 'recurring' ), true ) ) {
			$schedule = 'one_off';
		}
		$status = 'published' === ( $data['status'] ?? '' ) ? 'published' : 'draft';
		$row = array(
			'name'       => $name,
			'kind'       => $kind,
			'email_type' => $email_type,
			'schedule'   => $schedule,
			'status'     => $status,
			'system_key' => $key,
			'subject'    => sanitize_text_field( $data['subject'] ?? '' ),
			'preheader'  => sanitize_text_field( $data['preheader'] ?? '' ),
			'body'       => Email_Blocks::sanitize_stored( $data['body'] ?? '' ),
			'styles'     => wp_json_encode( Email_Blocks::theme_input( $data ) ),
			'updated_at' => current_time( 'mysql', true ),
		);
		$table = Installer::table( 'templates' );
		if ( $id ) {
			DB::update( $table, $row, array( 'id' => (int) $id ) );
			$saved = (int) $id;
		} else {
			$row['created_at'] = current_time( 'mysql', true );
			DB::insert( $table, $row );
			$saved = DB::insert_id();
		}
		self::sync_campaign_copies( $saved );
		return $saved;
	}

	/**
	 * Campaigns store a copy of the email type and subject. The email remains the source.
	 *
	 * @param int $id Email id.
	 */
	public static function sync_campaign_copies( $id ) {
		$template = self::get( (int) $id );
		if ( ! $template ) {
			return;
		}
		$type = Types::template_is_digest( $template ) ? 'newsletter' : Types::from_template( $template );
		DB::update(
			Installer::table( 'campaigns' ),
			array(
				'email_type'   => $type,
				'content_mode' => Types::is_digest( $type ) ? 'digest' : 'static',
				'commercial'   => Types::is_commercial( $type ) ? 1 : 0,
				'subject'      => (string) $template['subject'],
				'preheader'    => (string) ( $template['preheader'] ?? '' ),
			),
			array( 'template_id' => (int) $id )
		);
	}

	public static function delete( $id ) {
		DB::delete( Installer::table( 'templates' ), array( 'id' => (int) $id ) );
	}

	/**
	 * Copy one email. The copy is not the system template.
	 *
	 * @return int
	 */
	public static function duplicate( $id ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return 0;
		}
		$now = current_time( 'mysql', true );
		unset( $row['id'] );
		$row['name']       = trim( (string) $row['name'] ) . ' ' . __( 'copy', 'dk-newsletter-for-sendgrid' );
		$row['system_key'] = '';
		$row['status']     = 'draft';
		$row['created_at'] = $now;
		$row['updated_at'] = $now;
		DB::insert( Installer::table( 'templates' ), $row );
		return DB::insert_id();
	}
}
