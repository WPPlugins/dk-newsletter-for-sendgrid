<?php
/**
 * Activation, schema, and default records.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Installer {

	const DB_VERSION = '15';

	public static function activate() {
		Legacy::migrate();
		self::install_tables();
		self::grant_caps();
		$settings = Settings::get();
		if ( empty( $settings['from_email'] ) ) {
			Settings::update(
				array(
					'from_name'    => get_bloginfo( 'name' ),
					'from_email'   => get_option( 'admin_email' ),
					'reply_to'     => get_option( 'admin_email' ),
					'company_name' => get_bloginfo( 'name' ),
				)
			);
		}
		self::seed();
		update_option( 'dknm_nlsg_db_version', self::DB_VERSION );
		self::install_starter_emails();
		if ( ! wp_next_scheduled( 'dknm_nlsg_hourly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'dknm_nlsg_hourly' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'dknm_nlsg_hourly' );
	}

	public static function maybe_upgrade() {
		Legacy::migrate();
		$current = (string) get_option( 'dknm_nlsg_db_version' );
		if ( $current !== self::DB_VERSION ) {
			self::install_tables();
			if ( version_compare( $current, '2', '<' ) ) {
				self::migrate_email_types();
			}
			if ( version_compare( $current, '5', '<' ) ) {
				self::migrate_email_schedules();
			}
			if ( version_compare( $current, '8', '<' ) ) {
				self::publish_existing_emails();
			}
			if ( version_compare( $current, '10', '<' ) ) {
				self::ensure_campaign_issue_columns();
				Campaigns::archive_past_sends();
			}
			if ( version_compare( $current, '11', '<' ) ) {
				self::ensure_unsubscribe_reason();
				Subscribers::mark_hard_bounces();
			}
			if ( version_compare( $current, '12', '<' ) ) {
				self::ensure_click_sync_column();
			}
			if ( version_compare( $current, '13', '<' ) ) {
				Campaigns::discard_unsent_stats();
			}
			if ( version_compare( $current, '14', '<' ) ) {
				self::collapse_repeat_clicks();
			}
			if ( version_compare( $current, '15', '<' ) ) {
				self::ensure_reminder_columns();
			}
			self::grant_caps();
			update_option( 'dknm_nlsg_db_version', self::DB_VERSION );
		}
		self::install_starter_emails();
		self::ensure_confirm_email();
		Public_Front::ensure_page();
		Subscribers::unsubscribe_empty_topics();
	}

	/**
	 * dbDelta sometimes skips a column added to an existing table.
	 */
	/**
	 * A recipient counts once per link. Repeated events were stored as a higher count.
	 */
	private static function collapse_repeat_clicks() {
		$table = self::table( 'message_clicks' );
		DB::query( "UPDATE %i SET clicks = 1 WHERE clicks > 1", array( $table ) );
	}

	private static function ensure_click_sync_column() {
		$table   = self::table( 'campaigns' );
		$columns = DB::get_col( 'SHOW COLUMNS FROM %i', array( $table ) );
		if ( ! in_array( 'clicks_synced_at', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD clicks_synced_at datetime NULL", array( $table ) );
		}
	}

	/**
	 * dbDelta sometimes skips a column added in the middle of an existing table.
	 */
	private static function ensure_unsubscribe_reason() {
		$table   = self::table( 'subscribers' );
		$columns = DB::get_col( 'SHOW COLUMNS FROM %i', array( $table ) );
		if ( ! in_array( 'unsubscribe_reason', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD unsubscribe_reason varchar(32) NOT NULL DEFAULT ''", array( $table ) );
		}
	}

	/**
	 * Opt-in reminder tracking on each subscriber.
	 */
	private static function ensure_reminder_columns() {
		$table   = self::table( 'subscribers' );
		$columns = DB::get_col( 'SHOW COLUMNS FROM %i', array( $table ) );
		if ( ! in_array( 'confirm_sent_at', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD confirm_sent_at datetime NULL", array( $table ) );
		}
		if ( ! in_array( 'reminders_sent', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD reminders_sent smallint(5) unsigned NOT NULL DEFAULT 0", array( $table ) );
		}
		if ( ! in_array( 'reminder_sent_at', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD reminder_sent_at datetime NULL", array( $table ) );
		}
	}

	/**
	 * dbDelta sometimes skips a column added in the middle of an existing table.
	 */
	private static function ensure_campaign_issue_columns() {
		$table   = self::table( 'campaigns' );
		$columns = DB::get_col( 'SHOW COLUMNS FROM %i', array( $table ) );
		if ( ! in_array( 'parent_id', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD parent_id bigint(20) unsigned NOT NULL DEFAULT 0", array( $table ) );
		}
		if ( ! in_array( 'occurrence', $columns, true ) ) {
			DB::schema( "ALTER TABLE %i ADD occurrence varchar(32) NOT NULL DEFAULT ''", array( $table ) );
		}
	}

	public static function table( $name ) {
		return DB::table( $name );
	}

	private static function grant_caps() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( 'manage_dknm_nlsg' ) ) {
			$role->add_cap( 'manage_dknm_nlsg' );
		}
	}

	private static function install_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$lists   = self::table( 'lists' );
		$subs    = self::table( 'subscribers' );
		$members = self::table( 'list_subscribers' );
		$cats    = self::table( 'subscriber_categories' );
		$camps   = self::table( 'campaigns' );
		$tpls    = self::table( 'templates' );
		$events  = self::table( 'events' );
		$clicks  = self::table( 'message_clicks' );
		$logs    = self::table( 'logs' );

		$sql = "CREATE TABLE {$lists} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL DEFAULT '',
			slug varchar(191) NOT NULL DEFAULT '',
			description text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) {$charset};
		CREATE TABLE {$subs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(191) NOT NULL DEFAULT '',
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			all_categories tinyint(1) NOT NULL DEFAULT 1,
			token varchar(64) NOT NULL DEFAULT '',
			consent_at datetime NULL,
			consent_ip varchar(45) NOT NULL DEFAULT '',
			unsubscribed_at datetime NULL,
			unsubscribe_reason varchar(32) NOT NULL DEFAULT '',
			confirm_sent_at datetime NULL,
			reminders_sent smallint(5) unsigned NOT NULL DEFAULT 0,
			reminder_sent_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY user_id (user_id),
			KEY status (status),
			KEY token (token)
		) {$charset};
		CREATE TABLE {$members} (
			list_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'subscribed',
			created_at datetime NOT NULL,
			PRIMARY KEY  (list_id,subscriber_id),
			KEY subscriber_id (subscriber_id)
		) {$charset};
		CREATE TABLE {$cats} (
			subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			term_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (subscriber_id,term_id)
		) {$charset};
		CREATE TABLE {$camps} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			occurrence varchar(32) NOT NULL DEFAULT '',
			name varchar(191) NOT NULL DEFAULT '',
			subject varchar(191) NOT NULL DEFAULT '',
			preheader varchar(191) NOT NULL DEFAULT '',
			type varchar(20) NOT NULL DEFAULT 'one_off',
			email_type varchar(20) NOT NULL DEFAULT 'newsletter',
			content_mode varchar(20) NOT NULL DEFAULT 'digest',
			body longtext NULL,
			template_id bigint(20) unsigned NOT NULL DEFAULT 0,
			list_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'draft',
			commercial tinyint(1) NOT NULL DEFAULT 1,
			recurrence varchar(20) NOT NULL DEFAULT 'weekly',
			day_of tinyint(3) unsigned NOT NULL DEFAULT 1,
			send_time char(5) NOT NULL DEFAULT '09:00',
			send_at datetime NULL,
			utm_source varchar(100) NOT NULL DEFAULT '',
			utm_medium varchar(100) NOT NULL DEFAULT '',
			utm_campaign varchar(191) NOT NULL DEFAULT '',
			utm_content varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			clicks_synced_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY list_id (list_id),
			KEY email_type (email_type),
			KEY parent_id (parent_id)
		) {$charset};
		CREATE TABLE {$tpls} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'campaign',
			email_type varchar(20) NOT NULL DEFAULT 'newsletter',
			schedule varchar(20) NOT NULL DEFAULT 'one_off',
			status varchar(20) NOT NULL DEFAULT 'draft',
			system_key varchar(50) NOT NULL DEFAULT '',
			subject varchar(191) NOT NULL DEFAULT '',
			preheader varchar(191) NOT NULL DEFAULT '',
			body longtext NULL,
			styles longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY kind (kind),
			KEY email_type (email_type),
			KEY status (status),
			KEY system_key (system_key)
		) {$charset};
		CREATE TABLE {$events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(20) NOT NULL DEFAULT '',
			url varchar(500) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY campaign_id (campaign_id),
			KEY subscriber_id (subscriber_id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) {$charset};
		CREATE TABLE {$clicks} (
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			message_id varchar(191) NOT NULL DEFAULT '',
			url_hash char(40) NOT NULL DEFAULT '',
			url varchar(500) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT '',
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (campaign_id,message_id,url_hash)
		) {$charset};
		CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			context varchar(20) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			subject varchar(191) NOT NULL DEFAULT '',
			recipient varchar(191) NOT NULL DEFAULT '',
			recipients int(10) unsigned NOT NULL DEFAULT 0,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			template_id bigint(20) unsigned NOT NULL DEFAULT 0,
			detail varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY status (status)
		) {$charset};";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Creating this plugin's custom tables through dbDelta().
		dbDelta( $sql );
	}

	/**
	 * Map the first-release kind column onto transactional, marketing, and newsletter.
	 */
	public static function migrate_email_types() {
		$templates = self::table( 'templates' );
		$columns   = DB::get_col( 'SHOW COLUMNS FROM %i', array( $templates ) );
		if ( in_array( 'email_type', $columns, true ) && in_array( 'kind', $columns, true ) ) {
			DB::query( "UPDATE %i SET email_type = 'transactional' WHERE kind = 'system'", array( $templates ) );
		}
		$campaigns = self::table( 'campaigns' );
		$columns   = DB::get_col( 'SHOW COLUMNS FROM %i', array( $campaigns ) );
		if ( ! in_array( 'email_type', $columns, true ) ) {
			return;
		}
		DB::query( "UPDATE %i SET email_type = 'marketing' WHERE content_mode = 'static' AND commercial = 1", array( $campaigns ) );
		DB::query( "UPDATE %i SET email_type = 'transactional' WHERE content_mode = 'static' AND commercial = 0", array( $campaigns ) );
	}

	private static function seed() {

		$lists = self::table( 'lists' );
		$exists = (int) DB::get_var( 'SELECT COUNT(*) FROM %i', array( $lists ) );
		if ( 0 === $exists ) {
			$now = current_time( 'mysql', true );
			DB::insert(
				$lists,
				array(
					'name'        => __( 'Newsletter', 'dk-newsletter-for-sendgrid' ),
					'slug'        => 'newsletter',
					'description' => __( 'Default list.', 'dk-newsletter-for-sendgrid' ),
					'created_at'  => $now,
					'updated_at'  => $now,
				)
			);
			Settings::update( array( 'default_list_id' => DB::insert_id() ) );
		}

		$templates = self::table( 'templates' );
		$tpl_count = (int) DB::get_var( 'SELECT COUNT(*) FROM %i', array( $templates ) );
		if ( 0 === $tpl_count ) {
			$now  = current_time( 'mysql', true );
			$body = '<p>' . esc_html__( 'Hi {first_name},', 'dk-newsletter-for-sendgrid' ) . '</p>{posts}<p><a href="{preferences_url}">' . esc_html__( 'Update your topics', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
			DB::insert(
				$templates,
				array(
					'name'       => __( 'Digest', 'dk-newsletter-for-sendgrid' ),
					'kind'       => 'campaign',
					'email_type' => 'marketing',
					'schedule'   => 'recurring',
					'status'     => 'published',
					'system_key' => '',
					'subject'    => __( 'This week', 'dk-newsletter-for-sendgrid' ),
					'body'       => $body,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
			DB::insert(
				$templates,
				array(
					'name'       => __( 'System email', 'dk-newsletter-for-sendgrid' ),
					'kind'       => 'system',
					'email_type' => 'transactional',
					'schedule'   => 'one_off',
					'status'     => 'published',
					'system_key' => 'generic',
					'subject'    => '{subject}',
					'body'       => '{content}',
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
		}
	}

	/**
	 * Write the starter emails once. A later plugin update does not replace a saved body.
	 */
	public static function install_starter_emails() {
		if ( get_option( 'dknm_nlsg_emails_seeded' ) ) {
			return;
		}
		$templates = self::table( 'templates' );
		$rows      = DB::get_results( 'SELECT * FROM %i ORDER BY id ASC', array( $templates ) );
		$now       = current_time( 'mysql', true );
		if ( ! $rows ) {
			self::seed();
			$rows = DB::get_results( 'SELECT * FROM %i ORDER BY id ASC', array( $templates ) );
		}
		foreach ( $rows as $row ) {
			if ( ! self::is_stub_body( (string) $row['body'] ) ) {
				continue;
			}
			$type = 'transactional' === (string) $row['email_type'] ? 'transactional' : 'newsletter';
			DB::update(
				$templates,
				array(
					'name'       => 'transactional' === $type ? __( 'Transactional', 'dk-newsletter-for-sendgrid' ) : __( 'Weekly digest', 'dk-newsletter-for-sendgrid' ),
					'subject'    => 'transactional' === $type ? '{subject}' : '{site_name} — {date_long}',
					'preheader'  => 'transactional' === $type ? '' : __( 'A few things worth your time from {site_name}.', 'dk-newsletter-for-sendgrid' ),
					'body'       => Email_Blocks::markup( $type ),
					'updated_at' => $now,
				),
				array( 'id' => (int) $row['id'] )
			);
		}

		$campaigns = self::table( 'campaigns' );
		$count     = (int) DB::get_var( 'SELECT COUNT(*) FROM %i', array( $campaigns ) );
		$digest    = (int) DB::get_var( "SELECT id FROM %i WHERE email_type = 'marketing' AND schedule = 'recurring' ORDER BY id ASC LIMIT 1", array( $templates ) );
		if ( 0 === $count && $digest ) {
			DB::insert(
				$campaigns,
				array(
					'name'         => __( 'Weekly digest', 'dk-newsletter-for-sendgrid' ) . ' — {date_long}',
					'subject'      => '{site_name} — {date_long}',
					'preheader'    => __( 'A few things worth your time from {site_name}.', 'dk-newsletter-for-sendgrid' ),
					'type'         => 'recurring',
					'email_type'   => 'newsletter',
					'content_mode' => 'digest',
					'body'         => '',
					'template_id'  => $digest,
					'list_id'      => (int) Settings::get()['default_list_id'],
					'status'       => 'draft',
					'commercial'   => 1,
					'recurrence'   => 'weekly',
					'day_of'       => 1,
					'send_time'    => '09:00',
					'utm_source'   => 'newsletter',
					'utm_medium'   => 'email',
					'utm_campaign' => '',
					'utm_content'  => '{link}',
					'created_at'   => $now,
					'updated_at'   => $now,
				)
			);
		}
		update_option( 'dknm_nlsg_emails_seeded', '1', false );
	}

	/**
	 * Mark the existing digest as recurring marketing and add one one-time marketing email.
	 * Saved bodies are not replaced.
	 */
	/**
	 * Emails saved before draft status existed stay published.
	 */
	/**
	 * Add the confirmation email once. A later update does not replace its body.
	 */
	public static function ensure_confirm_email() {
		if ( get_option( 'dknm_nlsg_confirm_email' ) ) {
			return (int) get_option( 'dknm_nlsg_confirm_email' );
		}
		$table = self::table( 'templates' );
		$id    = (int) DB::get_var( "SELECT id FROM %i WHERE system_key = 'confirm' ORDER BY id ASC LIMIT 1", array( $table ) );
		if ( ! $id ) {
			$now = current_time( 'mysql', true );
			DB::insert(
				$table,
				array(
					'name'       => __( 'Confirm subscription', 'dk-newsletter-for-sendgrid' ),
					'kind'       => 'system',
					'email_type' => 'transactional',
					'schedule'   => 'one_off',
					'status'     => 'published',
					'system_key' => 'confirm',
					'subject'    => __( 'Confirm your subscription to {site_name}', 'dk-newsletter-for-sendgrid' ),
					'preheader'  => __( 'Confirm your address to receive email from {site_name}.', 'dk-newsletter-for-sendgrid' ),
					'body'       => Email_Blocks::markup( 'transactional' ),
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
			$id = DB::insert_id();
		}
		if ( $id ) {
			update_option( 'dknm_nlsg_confirm_email', (string) $id, false );
		}
		return $id;
	}

	public static function publish_existing_emails() {
		$table   = self::table( 'templates' );
		$columns = DB::get_col( 'SHOW COLUMNS FROM %i', array( $table ) );
		if ( ! in_array( 'status', $columns, true ) ) {
			return;
		}
		DB::query( "UPDATE %i SET status = 'published' WHERE status = '' OR status = 'draft'", array( $table ) );
	}

	public static function migrate_email_schedules() {
		$templates = self::table( 'templates' );
		$columns   = DB::get_col( 'SHOW COLUMNS FROM %i', array( $templates ) );
		if ( ! in_array( 'schedule', $columns, true ) ) {
			return;
		}
		DB::query( "UPDATE %i SET email_type = 'marketing', schedule = 'recurring' WHERE email_type = 'newsletter'", array( $templates ) );
		$one = (int) DB::get_var( "SELECT COUNT(*) FROM %i WHERE email_type = 'marketing' AND schedule = 'one_off'", array( $templates ) );
		if ( 0 === $one ) {
			$now = current_time( 'mysql', true );
			DB::insert(
				$templates,
				array(
					'name'       => __( 'Marketing', 'dk-newsletter-for-sendgrid' ),
					'kind'       => 'campaign',
					'email_type' => 'marketing',
					'schedule'   => 'one_off',
					'status'     => 'published',
					'system_key' => '',
					'subject'    => '{site_name}',
					'preheader'  => __( 'A note from {site_name}.', 'dk-newsletter-for-sendgrid' ),
					'body'       => Email_Blocks::markup( 'marketing' ),
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
		}
	}

	private static function is_stub_body( $body ) {
		$body = trim( $body );
		if ( '' === $body || '{content}' === $body || '{posts}' === $body ) {
			return true;
		}
		if ( Email_Blocks::is_block_markup( $body ) ) {
			return false;
		}
		return false !== strpos( $body, '{first_name}' ) && false !== strpos( $body, '{posts}' );
	}
}
