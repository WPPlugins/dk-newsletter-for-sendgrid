<?php
/**
 * Removes everything this plugin stores: tables, options (including the API
 * key), cron events, transients, user meta, capabilities, generated email
 * image copies, and leftover data from the earlier WordPress SendGrid plugin
 * if it is still present. On multisite every site is cleaned.
 *
 * The Email Preferences page the plugin may have created is content and is
 * left in place.
 *
 * @package DK_Newsletter_For_SendGrid
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function dknm_nlsg_uninstall_site() {
	global $wpdb;

	$dknm_nlsg_suffixes = array(
		'logs',
		'message_clicks',
		'events',
		'subscriber_categories',
		'list_subscribers',
		'campaigns',
		'templates',
		'subscribers',
		'lists',
	);

	foreach ( $dknm_nlsg_suffixes as $dknm_nlsg_suffix ) {
		foreach ( array( 'dknm_nlsg_', 'wpsg_' ) as $dknm_nlsg_prefix ) {
			$dknm_nlsg_table = $wpdb->prefix . $dknm_nlsg_prefix . $dknm_nlsg_suffix;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Uninstall drops this plugin's custom tables and leftover legacy tables; the table name is prepared with %i.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $dknm_nlsg_table ) );
		}
	}

	$dknm_nlsg_options = array(
		'dknm_nlsg_settings',
		'dknm_nlsg_db_version',
		'dknm_nlsg_emails_seeded',
		'dknm_nlsg_confirm_email',
		'dknm_nlsg_messages',
		'dknm_nlsg_last_cron',
		'dknm_nlsg_click_sync',
		'dknm_nlsg_bounce_sync',
		'dknm_nlsg_empty_topics_rule',
		'dknm_nlsg_send_progress',
		'dknm_nlsg_legacy_migrated',
		'wpsg_settings',
		'wpsg_db_version',
		'wpsg_emails_seeded',
		'wpsg_confirm_email',
		'wpsg_messages',
		'wpsg_last_cron',
		'wpsg_click_sync',
		'wpsg_bounce_sync',
		'wpsg_empty_topics_rule',
		'wpsg_send_progress',
	);

	foreach ( $dknm_nlsg_options as $dknm_nlsg_option ) {
		delete_option( $dknm_nlsg_option );
	}

	// Remaining options and transients stored under this plugin's own prefix.
	// Legacy WordPress SendGrid leftovers are removed only by the exact names listed above.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Uninstall sweeps this plugin's remaining options, transients, and site transients; identifiers and LIKE values are prepared.
	$dknm_nlsg_left = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( 'dknm_nlsg_' ) . '%',
			$wpdb->esc_like( '_transient_dknm_nlsg_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_dknm_nlsg_' ) . '%',
			$wpdb->esc_like( '_site_transient_dknm_nlsg_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_dknm_nlsg_' ) . '%'
		)
	);
	foreach ( (array) $dknm_nlsg_left as $dknm_nlsg_option ) {
		delete_option( $dknm_nlsg_option );
	}

	foreach ( array( 'dknm_nlsg_hourly', 'wpsg_hourly' ) as $dknm_nlsg_hook ) {
		wp_clear_scheduled_hook( $dknm_nlsg_hook );
	}
	wp_unschedule_hook( 'dknm_nlsg_hourly' );
	wp_unschedule_hook( 'wpsg_hourly' );

	delete_metadata( 'user', 0, 'dknm_nlsg_dashboard_period', '', true );
	delete_metadata( 'user', 0, 'wpsg_dashboard_period', '', true );

	// Screen Options and meta box layout WordPress saves per user for this plugin's dashboard screen.
	foreach ( array( 'screen_layout_', 'metaboxhidden_', 'closedpostboxes_', 'meta-box-order_' ) as $dknm_nlsg_meta_prefix ) {
		delete_metadata( 'user', 0, $dknm_nlsg_meta_prefix . 'toplevel_page_dknm-nlsg', '', true );
	}

	foreach ( wp_roles()->roles as $dknm_nlsg_role_name => $dknm_nlsg_role_info ) {
		$dknm_nlsg_role = get_role( $dknm_nlsg_role_name );
		if ( $dknm_nlsg_role ) {
			$dknm_nlsg_role->remove_cap( 'manage_dknm_nlsg' );
			$dknm_nlsg_role->remove_cap( 'manage_wordpress_sendgrid' );
		}
	}

	// JPEG and PNG copies generated from WebP or AVIF featured images for email clients.
	$dknm_nlsg_uploads = wp_get_upload_dir();
	$dknm_nlsg_dir     = trailingslashit( $dknm_nlsg_uploads['basedir'] ) . 'dknm-nlsg-email';
	if ( empty( $dknm_nlsg_uploads['error'] ) && is_dir( $dknm_nlsg_dir ) ) {
		$dknm_nlsg_files = glob( trailingslashit( $dknm_nlsg_dir ) . '*' );
		foreach ( (array) $dknm_nlsg_files as $dknm_nlsg_file ) {
			if ( is_file( $dknm_nlsg_file ) && preg_match( '/^\d+-[a-f0-9]{32}\.(jpg|png)$/', basename( $dknm_nlsg_file ) ) ) {
				wp_delete_file( $dknm_nlsg_file );
			}
		}
		$dknm_nlsg_files = glob( trailingslashit( $dknm_nlsg_dir ) . '*' );
		if ( empty( $dknm_nlsg_files ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Removes only this plugin's now-empty generated-image folder.
			@rmdir( $dknm_nlsg_dir );
		}
	}
}

if ( is_multisite() ) {
	$dknm_nlsg_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $dknm_nlsg_site_ids as $dknm_nlsg_site_id ) {
		switch_to_blog( (int) $dknm_nlsg_site_id );
		dknm_nlsg_uninstall_site();
		restore_current_blog();
	}
} else {
	dknm_nlsg_uninstall_site();
}

wp_cache_flush();
