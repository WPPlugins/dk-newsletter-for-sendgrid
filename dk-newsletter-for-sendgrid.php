<?php
/**
 * Plugin Name:       DK Newsletter for SendGrid
 * Description:       Lists, subscriber preferences, campaigns, and email templates, sent through your own SendGrid account. Sending stays off until you enable it.
 * Version:           1.0.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            DK New Media
 * Author URI:        https://dknewmedia.com/?utm_source=wordpress.org&utm_medium=plugin&utm_campaign=dk-newsletter-for-sendgrid&utm_content=author
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dk-newsletter-for-sendgrid
 * Domain Path:       /languages
 *
 * @package DK_Newsletter_For_SendGrid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DKNM_NLSG_VERSION', '1.0.2' );
define( 'DKNM_NLSG_FILE', __FILE__ );
define( 'DKNM_NLSG_DIR', plugin_dir_path( __FILE__ ) );
define( 'DKNM_NLSG_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'DKNM\NewsletterForSendGrid\\';
		if ( strpos( $class, $prefix ) !== 0 ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$relative = strtolower( str_replace( array( '\\', '_' ), array( '/', '-' ), $relative ) );
		$file     = DKNM_NLSG_DIR . 'includes/class-' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( DKNM_NLSG_FILE, array( 'DKNM\NewsletterForSendGrid\\Installer', 'activate' ) );
register_deactivation_hook( DKNM_NLSG_FILE, array( 'DKNM\NewsletterForSendGrid\\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		DKNM\NewsletterForSendGrid\Plugin::instance()->boot();
	}
);
