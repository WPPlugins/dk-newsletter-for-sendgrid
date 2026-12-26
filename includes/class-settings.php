<?php
/**
 * Plugin settings. Sending defaults to off.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	const OPTION = 'dknm_nlsg_settings';

	public static function defaults() {
		return array(
			'api_key'            => '',
			'sending_enabled'    => 0,
			'route_system_mail'  => 0,
			'system_email_id'    => 0,
			'from_name'          => '',
			'from_email'         => '',
			'reply_to'           => '',
			'company_name'       => '',
			'address'            => '',
			'privacy_policy_url' => '',
			'double_opt_in'      => 1,
			'confirm_reminders'  => 0,
			'confirm_reminder_days' => 3,
			'confirm_reminders_since' => 0,
			'suppress_hard_bounces' => 1,
			'digest_days'        => 7,
			'default_list_id'    => 0,
			'test_name'          => '',
			'test_email'         => '',
			'preferences_page_id' => 0,
		);
	}

	public static function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$settings = array_merge( self::defaults(), $stored );
		if ( self::api_key_from_constant() !== '' ) {
			$settings['api_key'] = self::api_key_from_constant();
		}
		return $settings;
	}

	/**
	 * API key from wp-config.php, or an empty string.
	 *
	 * @return string
	 */
	public static function api_key_from_constant() {
		if ( ! defined( 'DKNM_NLSG_API_KEY' ) ) {
			return '';
		}
		return trim( (string) DKNM_NLSG_API_KEY );
	}

	/**
	 * The key the mailer will use: the wp-config.php constant if set, otherwise the saved option.
	 *
	 * @return string
	 */
	public static function api_key() {
		return trim( (string) self::get()['api_key'] );
	}

	public static function update( array $changes ) {
		$next = array_merge( self::get(), $changes );
		if ( self::api_key_from_constant() !== '' ) {
			// Keep any previously stored key out of the option when the constant is in use.
			$next['api_key'] = '';
			if ( isset( $changes['api_key'] ) ) {
				unset( $changes['api_key'] );
			}
		}
		update_option( self::OPTION, $next, false );
		return $next;
	}

	public static function sending_enabled() {
		$settings = self::get();
		return ! empty( $settings['sending_enabled'] );
	}

	/**
	 * On by default. A missing stored value stays on.
	 */
	public static function double_opt_in() {
		return ! empty( self::get()['double_opt_in'] );
	}

	/**
	 * On by default. Before a campaign sends, hard-bounced addresses are unsubscribed.
	 */
	public static function suppress_hard_bounces() {
		return ! empty( self::get()['suppress_hard_bounces'] );
	}

	/**
	 * The published transactional email chosen for WordPress mail, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function system_email_id_ok( $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			return false;
		}
		$template = Templates::get( $id );
		return $template && 'transactional' === Types::from_template( $template ) && Templates::is_published( $template );
	}

	public static function system_email() {
		$id = (int) self::get()['system_email_id'];
		if ( ! self::system_email_id_ok( $id ) ) {
			return null;
		}
		return Templates::get( $id );
	}

	/**
	 * System mail can leave through SendGrid only when routing, sending, a key, and a transactional email are set.
	 */
	public static function system_mail_ready() {
		$settings = self::get();
		return ! empty( $settings['route_system_mail'] ) && self::sending_enabled() && '' !== trim( (string) $settings['api_key'] ) && self::system_email();
	}

	public static function address_ready() {
		$settings = self::get();
		return '' !== trim( (string) $settings['address'] ) && '' !== trim( (string) $settings['company_name'] );
	}

	/**
	 * An http or https address, or an empty string.
	 *
	 * @param string $url
	 */
	public static function clean_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Commercial mail links to this page. Empty until a valid URL is saved.
	 */
	public static function privacy_policy_url() {
		return self::clean_url( (string) self::get()['privacy_policy_url'] );
	}

	public static function privacy_policy_ready() {
		return '' !== self::privacy_policy_url();
	}

	/**
	 * Marketing mail needs a published page that contains the preferences shortcode.
	 */
	public static function preferences_ready() {
		$id = (int) self::get()['preferences_page_id'];
		if ( $id <= 0 || 'publish' !== get_post_status( $id ) ) {
			return false;
		}
		$post = get_post( $id );
		return $post && Legacy::has_preferences_shortcode( $post->post_content );
	}
}
