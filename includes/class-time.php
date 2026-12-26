<?php
/**
 * Admin dates and times, using Settings → General.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Time {

	/**
	 * @param int  $timestamp Unix timestamp.
	 * @param bool $with_time Include the time format.
	 */
	public static function format_stamp( $timestamp, $with_time = true ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp < 1 ) {
			return '';
		}
		return wp_date( self::pattern( $with_time ), $timestamp );
	}

	/**
	 * @param string $mysql     MySQL datetime.
	 * @param bool   $with_time Include the time format.
	 * @param bool   $gmt       True when the stored clock is GMT.
	 */
	public static function format_mysql( $mysql, $with_time = true, $gmt = true ) {
		$mysql = trim( (string) $mysql );
		if ( '' === $mysql || '0000-00-00 00:00:00' === $mysql ) {
			return '';
		}
		try {
			$zone = $gmt ? new \DateTimeZone( 'UTC' ) : wp_timezone();
			$when = new \DateTimeImmutable( $mysql, $zone );
		} catch ( \Exception $e ) {
			return '';
		}
		return self::format_stamp( $when->getTimestamp(), $with_time );
	}

	/**
	 * @param bool $with_time Include the time format.
	 */
	private static function pattern( $with_time ) {
		$date = (string) get_option( 'date_format' );
		if ( '' === $date ) {
			$date = 'F j, Y';
		}
		if ( ! $with_time ) {
			return $date;
		}
		$time = (string) get_option( 'time_format' );
		if ( '' === $time ) {
			$time = 'g:i a';
		}
		return $date . ' ' . $time;
	}
}
