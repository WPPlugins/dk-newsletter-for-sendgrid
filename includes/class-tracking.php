<?php
/**
 * Campaign names and the UTM tags added to links at send time.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tracking {

	/**
	 * Human campaign name for this send. Tokens use the site timezone.
	 *
	 * @param array<string,mixed> $campaign
	 */
	public static function name( array $campaign, $timestamp = null ) {
		$timestamp = self::stamp( $timestamp );
		$name      = self::tokens( (string) ( $campaign['name'] ?? '' ), $timestamp );
		return '' !== $name ? $name : __( 'Email', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	public static function describe( array $campaign ) {
		$stamp = self::stamp( null );
		return sprintf(
			/* translators: 1: campaign name, 2: utm source, 3: utm medium, 4: utm campaign */
			__( 'This send the name is “%1$s”. Links are tagged source %2$s, medium %3$s, campaign %4$s.', 'dk-newsletter-for-sendgrid' ),
			self::name( $campaign, $stamp ),
			self::param( $campaign, 'utm_source', 'newsletter', $stamp ),
			self::param( $campaign, 'utm_medium', 'email', $stamp ),
			self::campaign_slug( $campaign, $stamp )
		);
	}

	/**
	 * Lowercase dated slug. A saved utm_campaign wins. Otherwise a weekly newsletter is weekly-digest-YYYY-MM-DD.
	 *
	 * @param array<string,mixed> $campaign
	 */
	public static function campaign_slug( array $campaign, $timestamp = null ) {
		$timestamp = self::stamp( $timestamp );
		$custom    = trim( (string) ( $campaign['utm_campaign'] ?? '' ) );
		if ( '' !== $custom ) {
			$slug = sanitize_title( self::tokens( $custom, $timestamp ) );
			return '' !== $slug ? $slug : 'email-' . wp_date( 'Y-m-d', $timestamp );
		}
		$type = Types::from_campaign( $campaign );
		if ( 'newsletter' === $type && 'recurring' === ( $campaign['type'] ?? '' ) && 'weekly' === ( $campaign['recurrence'] ?? '' ) ) {
			$base = 'weekly-digest';
		} elseif ( 'marketing' === $type ) {
			$base = 'marketing';
		} elseif ( 'transactional' === $type ) {
			$base = 'transactional';
		} else {
			$base = sanitize_title( self::tokens( (string) ( $campaign['name'] ?? '' ), $timestamp ) );
			$base = trim( (string) preg_replace( '/-(january|february|march|april|may|june|july|august|september|october|november|december).*$/', '', (string) $base ), '-' );
			if ( '' === $base ) {
				$base = 'email';
			}
		}
		return $base . '-' . wp_date( 'Y-m-d', $timestamp );
	}

	/**
	 * Add the campaign UTM tags to every http(s) link except unsubscribe and preferences.
	 *
	 * @param array<string,mixed> $campaign
	 */
	public static function apply( $html, array $campaign, $timestamp = null ) {
		$timestamp = self::stamp( $timestamp );
		$source    = self::param( $campaign, 'utm_source', 'newsletter', $timestamp );
		$medium    = self::param( $campaign, 'utm_medium', 'email', $timestamp );
		$slug      = self::campaign_slug( $campaign, $timestamp );
		$content   = trim( (string) ( $campaign['utm_content'] ?? '' ) );
		if ( '' === $source || '' === $medium || '' === $slug ) {
			return $html;
		}

		return preg_replace_callback(
			'/href=(["\'])(https?:\/\/[^"\']+)\1/i',
			static function ( $match ) use ( $source, $medium, $slug, $content, $campaign, $timestamp ) {
				$url = html_entity_decode( $match[2], ENT_QUOTES );
				if ( false !== stripos( $url, 'dknm_nlsg_action=' ) || preg_match( '/[?&]utm_source=/i', $url ) ) {
					return $match[0];
				}
				$args = array(
					'utm_source'   => $source,
					'utm_medium'   => $medium,
					'utm_campaign' => $slug,
				);
				$piece = self::content_value( $content, $url, $campaign, $timestamp );
				if ( '' !== $piece ) {
					$args['utm_content'] = $piece;
				}
				$tagged = add_query_arg( $args, $url );
				return 'href=' . $match[1] . esc_url( $tagged ) . $match[1];
			},
			(string) $html
		);
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	public static function tokens( $text, $timestamp ) {
		$timestamp = self::stamp( $timestamp );
		return strtr(
			(string) $text,
			array(
				'{date}'      => wp_date( 'Y-m-d', $timestamp ),
				'{date_long}' => wp_date( 'F j, Y', $timestamp ),
				'{week}'      => wp_date( 'o-\WW', $timestamp ),
				'{month}'     => wp_date( 'F Y', $timestamp ),
				'{year}'      => wp_date( 'Y', $timestamp ),
			)
		);
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	private static function param( array $campaign, $key, $default, $timestamp ) {
		$raw = trim( (string) ( $campaign[ $key ] ?? '' ) );
		if ( '' === $raw ) {
			$raw = $default;
		}
		$slug = sanitize_title( self::tokens( $raw, $timestamp ) );
		return '' !== $slug ? $slug : sanitize_title( $default );
	}

	/**
	 * @param array<string,mixed> $campaign
	 */
	private static function content_value( $content, $url, array $campaign, $timestamp ) {
		if ( '-' === $content ) {
			return '';
		}
		if ( '' === $content || '{link}' === $content ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$base = sanitize_title( basename( $path ) );
			if ( '' === $base || 'index' === $base ) {
				$base = sanitize_title( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			}
			return $base ? $base : 'link';
		}
		return sanitize_title( self::tokens( $content, $timestamp ) );
	}

	private static function stamp( $timestamp ) {
		return $timestamp ? (int) $timestamp : time();
	}

	/**
	 * Replace http links with a signed redirect that records the click.
	 * Unsubscribe and preference links already carry the subscriber token and are left alone.
	 *
	 * @param array<string,mixed> $subscriber
	 */
	public static function wrap_links( $html, $campaign_id, array $subscriber ) {
		$campaign_id = (int) $campaign_id;
		$token       = (string) ( $subscriber['token'] ?? '' );
		if ( $campaign_id < 1 || strlen( $token ) < 20 || 'preview' === $token ) {
			return $html;
		}
		$rewritten = preg_replace_callback(
			'/href=(["\'])(https?:[^"\']+)\1/i',
			static function ( $matches ) use ( $campaign_id, $token ) {
				$url = html_entity_decode( $matches[2], ENT_QUOTES, 'UTF-8' );
				if ( false !== stripos( $url, 'dknm_nlsg_action=' ) || false !== stripos( $url, 'token=' ) ) {
					return $matches[0];
				}
				$tracked = self::click_url( $campaign_id, $token, $url );
				if ( '' === $tracked ) {
					return $matches[0];
				}
				return 'href=' . $matches[1] . esc_url( $tracked ) . $matches[1];
			},
			(string) $html
		);
		return null === $rewritten ? (string) $html : $rewritten;
	}

	public static function click_url( $campaign_id, $token, $url ) {
		$url = esc_url_raw( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		return add_query_arg(
			array(
				'dknm_nlsg_action' => 'click',
				'c'           => (int) $campaign_id,
				'token'       => (string) $token,
				'u'           => $url,
				'm'           => self::click_mac( $campaign_id, $token, $url ),
			),
			home_url( '/' )
		);
	}

	public static function open_url( $campaign_id, $token ) {
		return add_query_arg(
			array(
				'dknm_nlsg_action' => 'open',
				'c'           => (int) $campaign_id,
				'token'       => (string) $token,
			),
			home_url( '/' )
		);
	}

	public static function click_mac( $campaign_id, $token, $url ) {
		return substr( hash_hmac( 'sha256', (int) $campaign_id . '|' . (string) $token . '|' . (string) $url, wp_salt( 'auth' ) ), 0, 20 );
	}

	public static function valid_click( $campaign_id, $token, $url, $mac ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		$expect = self::click_mac( $campaign_id, $token, $url );
		if ( ! hash_equals( $expect, (string) $mac ) ) {
			return '';
		}
		return $url;
	}
}
