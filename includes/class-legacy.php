<?php
/**
 * Moves leftover WordPress SendGrid data to the new names once.
 *
 * @package DK_Newsletter_For_SendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Legacy {

	const FLAG = 'dknm_nlsg_legacy_migrated';

	/**
	 * Option names used by the original WordPress SendGrid plugin, mapped to the new names.
	 *
	 * @return array<string,string>
	 */
	public static function option_map() {
		return array(
			'wpsg_settings'           => 'dknm_nlsg_settings',
			'wpsg_db_version'         => 'dknm_nlsg_db_version',
			'wpsg_emails_seeded'      => 'dknm_nlsg_emails_seeded',
			'wpsg_confirm_email'      => 'dknm_nlsg_confirm_email',
			'wpsg_messages'           => 'dknm_nlsg_messages',
			'wpsg_last_cron'          => 'dknm_nlsg_last_cron',
			'wpsg_click_sync'         => 'dknm_nlsg_click_sync',
			'wpsg_bounce_sync'        => 'dknm_nlsg_bounce_sync',
			'wpsg_empty_topics_rule'  => 'dknm_nlsg_empty_topics_rule',
			'wpsg_send_progress'      => 'dknm_nlsg_send_progress',
		);
	}

	/**
	 * Custom table suffixes (without the $wpdb->prefix).
	 *
	 * @return array<int,string>
	 */
	public static function table_suffixes() {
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
	 * Copy or rename leftover data, then rewrite stored email block comments.
	 */
	public static function migrate() {
		if ( get_option( self::FLAG ) ) {
			return;
		}

		global $wpdb;

		foreach ( self::option_map() as $old => $new ) {
			self::move_option( $old, $new );
		}

		foreach ( self::table_suffixes() as $suffix ) {
			$old = $wpdb->prefix . 'wpsg_' . $suffix;
			$new = $wpdb->prefix . 'dknm_nlsg_' . $suffix;
			if ( self::table_exists( $old ) && ! self::table_exists( $new ) ) {
				DB::schema( 'RENAME TABLE %i TO %i', array( $old, $new ) );
			}
		}

		if ( wp_next_scheduled( 'wpsg_hourly' ) ) {
			wp_clear_scheduled_hook( 'wpsg_hourly' );
			if ( ! wp_next_scheduled( 'dknm_nlsg_hourly' ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'dknm_nlsg_hourly' );
			}
		}

		$role = get_role( 'administrator' );
		if ( $role ) {
			if ( $role->has_cap( 'manage_wordpress_sendgrid' ) ) {
				$role->add_cap( 'manage_dknm_nlsg' );
				$role->remove_cap( 'manage_wordpress_sendgrid' );
			}
		}

		DB::query(
			'UPDATE %i SET meta_key = %s WHERE meta_key = %s',
			array( $wpdb->usermeta, 'dknm_nlsg_dashboard_period', 'wpsg_dashboard_period' )
		);

		self::rewrite_block_comments();

		update_option( self::FLAG, '1', false );
	}

	/**
	 * True when a post or template still has a legacy preferences shortcode.
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function has_preferences_shortcode( $content ) {
		$content = (string) $content;
		return has_shortcode( $content, 'dknm_nlsg_preferences' ) || has_shortcode( $content, 'wpsg_preferences' );
	}

	/**
	 * True when the content includes a subscribe or preferences shortcode, new or legacy.
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function has_public_shortcode( $content ) {
		$content = (string) $content;
		return false !== strpos( $content, '[dknm_nlsg_preferences' )
			|| false !== strpos( $content, '[dknm_nlsg_subscribe' )
			|| false !== strpos( $content, '[wpsg_preferences' )
			|| false !== strpos( $content, '[wpsg_subscribe' );
	}

	/**
	 * @param string $old Old option name.
	 * @param string $new New option name.
	 */
	private static function move_option( $old, $new ) {
		$sentinel = new \stdClass();
		$existing = get_option( $new, $sentinel );
		if ( $existing !== $sentinel ) {
			return;
		}
		$legacy = get_option( $old, $sentinel );
		if ( $legacy === $sentinel ) {
			return;
		}
		add_option( $new, $legacy, '', false );
		delete_option( $old );
	}

	/**
	 * @param string $table Full table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		$found = DB::get_var( 'SHOW TABLES LIKE %s', array( $table ) );
		return $found === $table;
	}

	/**
	 * Stored email markup used the old wpsg block namespace.
	 */
	private static function rewrite_block_comments() {
		foreach ( array( 'templates', 'campaigns' ) as $suffix ) {
			$table = DB::table( $suffix );
			if ( ! $table || ! self::table_exists( $table ) ) {
				continue;
			}
			DB::query(
				"UPDATE %i SET body = REPLACE(body, 'wp:wpsg/', 'wp:dknm-nlsg/') WHERE body LIKE %s",
				array( $table, '%' . DB::esc_like( 'wp:wpsg/' ) . '%' )
			);
		}
	}
}
