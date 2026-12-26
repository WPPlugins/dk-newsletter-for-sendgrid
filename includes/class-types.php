<?php
/**
 * Email types: transactional, marketing, and newsletter.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Types {

	/**
	 * @return array<string,string>
	 */
	public static function choices() {
		return array(
			'transactional' => __( 'Transactional', 'dk-newsletter-for-sendgrid' ),
			'marketing'     => __( 'Marketing', 'dk-newsletter-for-sendgrid' ),
			'newsletter'    => __( 'Newsletter', 'dk-newsletter-for-sendgrid' ),
		);
	}

	public static function sanitize( $value ) {
		$value = sanitize_key( (string) $value );
		return isset( self::choices()[ $value ] ) ? $value : 'newsletter';
	}

	public static function label( $value ) {
		$choices = self::choices();
		$value   = sanitize_key( (string) $value );
		return $choices[ $value ] ?? $choices['newsletter'];
	}

	public static function is_digest( $type ) {
		return 'newsletter' === self::sanitize( $type );
	}

	/**
	 * Recurring marketing is the digest. A stored newsletter row is the same thing.
	 *
	 * @param array<string,mixed> $template
	 */
	public static function template_is_digest( array $template ) {
		if ( 'recurring' === sanitize_key( (string) ( $template['schedule'] ?? '' ) ) ) {
			return 'transactional' !== self::from_template( $template );
		}
		return self::is_digest( self::from_template( $template ) );
	}

	public static function is_commercial( $type ) {
		return 'transactional' !== self::sanitize( $type );
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	public static function from_campaign( array $campaign ) {
		$type = sanitize_key( (string) ( $campaign['email_type'] ?? '' ) );
		if ( isset( self::choices()[ $type ] ) ) {
			return $type;
		}
		if ( 'static' === ( $campaign['content_mode'] ?? '' ) ) {
			return empty( $campaign['commercial'] ) ? 'transactional' : 'marketing';
		}
		return 'newsletter';
	}

	/**
	 * @param array<string,mixed> $template
	 */
	public static function from_template( array $template ) {
		$type = sanitize_key( (string) ( $template['email_type'] ?? '' ) );
		if ( isset( self::choices()[ $type ] ) ) {
			return $type;
		}
		return 'system' === ( $template['kind'] ?? '' ) ? 'transactional' : 'newsletter';
	}
}
