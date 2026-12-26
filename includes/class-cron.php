<?php
/**
 * Hourly schedule. Sends a due campaign when sending is on.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cron {

	public function run() {
		update_option( 'dknm_nlsg_last_cron', time(), false );
		Bounces::sync();
		Click_Stats::sync();
		if ( ! Settings::sending_enabled() ) {
			return;
		}
		Sender::run();
		Reminders::run();
	}
}
