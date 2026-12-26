<?php
/**
 * Prepared access to this plugin's custom tables, with object caching.
 *
 * Table names go through $wpdb->prepare() %i placeholders (WordPress 6.2+).
 * Read results are stored in the dknm_nlsg cache group. Writes bump a
 * generation key so cached reads are not reused after a change.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DB {

	const GROUP = 'dknm_nlsg';

	/**
	 * @return array<int,string>
	 */
	public static function suffixes() {
		return array(
			'lists',
			'subscribers',
			'list_subscribers',
			'subscriber_categories',
			'campaigns',
			'templates',
			'events',
			'message_clicks',
			'logs',
		);
	}

	/**
	 * Prefixed custom table name, or an empty string when the suffix is unknown.
	 *
	 * @param string $suffix Table suffix without the plugin prefix.
	 */
	public static function table( $suffix ) {
		global $wpdb;
		$suffix = (string) $suffix;
		if ( ! in_array( $suffix, self::suffixes(), true ) ) {
			return '';
		}
		return $wpdb->prefix . 'dknm_nlsg_' . $suffix;
	}

	/**
	 * @param string $text Raw string for a LIKE value, before wildcards.
	 */
	public static function esc_like( $text ) {
		global $wpdb;
		return $wpdb->esc_like( $text );
	}

	/**
	 * @param string $sql  SQL with %i / %d / %s placeholders.
	 * @param mixed  ...$args Replacement values, or a single array of values.
	 * @return string
	 */
	public static function prepare( $sql, ...$args ) {
		global $wpdb;
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$args = array_values( $args );
		if ( ! $args ) {
			return (string) $sql;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is a statement template; values in $args are bound by $wpdb->prepare() using %i/%s/%d placeholders.
		$prepared = $wpdb->prepare( $sql, $args );
		return is_string( $prepared ) ? $prepared : '';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_results( $sql, $args = array(), $cache_key = '' ) {
		$cached = self::cache_get( $sql, $args, $cache_key );
		if ( $cached['hit'] ) {
			return is_array( $cached['v'] ) ? $cached['v'] : array();
		}
		global $wpdb;
		$prepared = self::prepare( $sql, $args );
		if ( '' === $prepared ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table read; $prepared is the return value of $wpdb->prepare() with %i/%s/%d placeholders; cached in the dknm_nlsg group.
		$rows = $wpdb->get_results( $prepared, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		self::cache_set( $sql, $args, $cache_key, $rows );
		return $rows;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function get_row( $sql, $args = array(), $cache_key = '' ) {
		$cached = self::cache_get( $sql, $args, $cache_key );
		if ( $cached['hit'] ) {
			return is_array( $cached['v'] ) ? $cached['v'] : null;
		}
		global $wpdb;
		$prepared = self::prepare( $sql, $args );
		if ( '' === $prepared ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table read; $prepared is the return value of $wpdb->prepare() with %i/%s/%d placeholders; cached in the dknm_nlsg group.
		$row = $wpdb->get_row( $prepared, ARRAY_A );
		if ( ! is_array( $row ) ) {
			$row = null;
		}
		self::cache_set( $sql, $args, $cache_key, $row );
		return $row;
	}

	/**
	 * @return array<int,mixed>
	 */
	public static function get_col( $sql, $args = array(), $cache_key = '' ) {
		$cached = self::cache_get( $sql, $args, $cache_key );
		if ( $cached['hit'] ) {
			return is_array( $cached['v'] ) ? $cached['v'] : array();
		}
		global $wpdb;
		$prepared = self::prepare( $sql, $args );
		if ( '' === $prepared ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table read; $prepared is the return value of $wpdb->prepare() with %i/%s/%d placeholders; cached in the dknm_nlsg group.
		$rows = $wpdb->get_col( $prepared );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		self::cache_set( $sql, $args, $cache_key, $rows );
		return $rows;
	}

	/**
	 * @return mixed
	 */
	public static function get_var( $sql, $args = array(), $cache_key = '' ) {
		$cached = self::cache_get( $sql, $args, $cache_key );
		if ( $cached['hit'] ) {
			return $cached['v'];
		}
		global $wpdb;
		$prepared = self::prepare( $sql, $args );
		if ( '' === $prepared ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table read; $prepared is the return value of $wpdb->prepare() with %i/%s/%d placeholders; cached in the dknm_nlsg group.
		$value = $wpdb->get_var( $prepared );
		self::cache_set( $sql, $args, $cache_key, array( 'v' => $value ) );
		return $value;
	}

	/**
	 * @return int|false
	 */
	public static function query( $sql, $args = array() ) {
		global $wpdb;
		$prepared = self::prepare( $sql, $args );
		if ( '' === $prepared ) {
			return false;
		}
		self::bump();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table write; $prepared is the return value of $wpdb->prepare() with %i/%s/%d placeholders; cache generation bumped.
		return $wpdb->query( $prepared );
	}

	/**
	 * Schema change on a custom plugin table (ALTER, DROP, RENAME, etc.).
	 *
	 * @return int|false
	 */
	public static function schema( $sql, $args = array() ) {
		global $wpdb;
		$prepared = self::prepare( $sql, $args );
		if ( '' === $prepared ) {
			return false;
		}
		self::bump();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema change on a custom plugin table; $prepared is the return value of $wpdb->prepare() with %i placeholders.
		return $wpdb->query( $prepared );
	}

	/**
	 * @param string               $table  Prefixed table name.
	 * @param array<string,mixed>  $data
	 * @param array<int,string>|null $format
	 * @return int|false
	 */
	public static function insert( $table, $data, $format = null ) {
		global $wpdb;
		self::bump();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table write via $wpdb->insert(); cache generation bumped.
		return $wpdb->insert( $table, $data, $format );
	}

	/**
	 * @param string                   $table Prefixed table name.
	 * @param array<string,mixed>      $data
	 * @param array<string,mixed>      $where
	 * @param array<int,string>|null   $format
	 * @param array<int,string>|null   $where_format
	 * @return int|false
	 */
	public static function update( $table, $data, $where, $format = null, $where_format = null ) {
		global $wpdb;
		self::bump();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table write via $wpdb->update(); cache generation bumped.
		return $wpdb->update( $table, $data, $where, $format, $where_format );
	}

	/**
	 * @param string                 $table Prefixed table name.
	 * @param array<string,mixed>    $where
	 * @param array<int,string>|null $where_format
	 * @return int|false
	 */
	public static function delete( $table, $where, $where_format = null ) {
		global $wpdb;
		self::bump();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table write via $wpdb->delete(); cache generation bumped.
		return $wpdb->delete( $table, $where, $where_format );
	}

	/**
	 * @param string                  $table Prefixed table name.
	 * @param array<string,mixed>     $data
	 * @param array<int,string>|null  $format
	 * @return int|false
	 */
	public static function replace( $table, $data, $format = null ) {
		global $wpdb;
		self::bump();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table write via $wpdb->replace(); cache generation bumped.
		return $wpdb->replace( $table, $data, $format );
	}


	public static function insert_id() {
		global $wpdb;
		return (int) $wpdb->insert_id;
	}

	/**
	 * @return int
	 */
	public static function generation() {
		$generation = wp_cache_get( 'generation', self::GROUP );
		if ( false === $generation ) {
			$generation = 1;
			wp_cache_set( 'generation', $generation, self::GROUP );
		}
		return (int) $generation;
	}

	public static function bump() {
		wp_cache_set( 'generation', self::generation() + 1, self::GROUP );
	}

	/**
	 * @return array{hit:bool,v:mixed}
	 */
	private static function cache_get( $sql, $args, $cache_key ) {
		$key     = self::cache_key( $sql, $args, $cache_key );
		$wrapped = wp_cache_get( $key, self::GROUP );
		if ( ! is_array( $wrapped ) || ! array_key_exists( 'v', $wrapped ) ) {
			return array(
				'hit' => false,
				'v'   => null,
			);
		}
		return array(
			'hit' => true,
			'v'   => $wrapped['v'],
		);
	}

	/**
	 * @param mixed $value
	 */
	private static function cache_set( $sql, $args, $cache_key, $value ) {
		wp_cache_set( self::cache_key( $sql, $args, $cache_key ), array( 'v' => $value ), self::GROUP );
	}

	/**
	 * @param mixed $args
	 */
	private static function cache_key( $sql, $args, $cache_key ) {
		$base = '' !== (string) $cache_key ? (string) $cache_key : md5( (string) $sql . '|' . wp_json_encode( $args ) );
		return self::generation() . ':' . $base;
	}
}
