<?php
/**
 * Boots hooks that do not belong to the admin UI.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot() {
		Legacy::migrate();
		Installer::maybe_upgrade();

		add_action( 'init', array( $this, 'register_public' ) );
		if ( is_admin() ) {
			Email_Images::register();
			$admin = new Admin();
			add_action( 'admin_menu', array( $admin, 'register_menu' ) );
			add_action( 'admin_notices', array( $admin, 'system_notice' ) );
			add_action( 'admin_init', array( $admin, 'handle_post' ) );
			add_action( 'admin_enqueue_scripts', array( $admin, 'assets' ) );
			add_filter( 'admin_body_class', array( $admin, 'body_class' ) );
			add_action( 'wp_ajax_dknm_nlsg_preview', array( $admin, 'preview' ) );
			add_action( 'wp_ajax_dknm_nlsg_dashboard_period', array( Dashboard_Widget::class, 'ajax_period' ) );
			add_action( 'current_screen', array( $admin, 'register_dashboard_screen' ) );
			add_action( 'wp_dashboard_setup', array( Dashboard_Widget::class, 'register' ) );
		}
		add_action( 'wp_enqueue_scripts', array( new Public_Front(), 'assets' ) );
		add_action( 'template_redirect', array( Public_Front::class, 'privacy_headers' ) );
		add_filter( 'wp_robots', array( Public_Front::class, 'robots' ) );
		add_filter( 'rank_math/frontend/robots', array( Public_Front::class, 'rank_math_robots' ) );
		add_filter( 'rank_math/sitemap/entry', array( Public_Front::class, 'sitemap_entry' ), 10, 3 );
		add_filter( 'wp_sitemaps_posts_query_args', array( Public_Front::class, 'core_sitemap_args' ) );
		add_action( 'dknm_nlsg_hourly', array( new Cron(), 'run' ) );
		add_filter( 'frm_registered_form_actions', array( $this, 'register_formidable' ) );
		add_filter( 'frm_lite_form_actions', array( $this, 'formidable_lite_actions' ) );
		add_filter( 'frm_action_groups', array( $this, 'formidable_groups' ) );
		add_filter( 'pre_wp_mail', array( new System_Mail(), 'route' ), 10, 2 );

		$dknm_nlsg_front = new Public_Front();
		add_shortcode( 'dknm_nlsg_preferences', array( $dknm_nlsg_front, 'preferences' ) );
		add_shortcode( 'dknm_nlsg_subscribe', array( $dknm_nlsg_front, 'subscribe_form' ) );
		add_shortcode( 'wpsg_preferences', array( $dknm_nlsg_front, 'preferences' ) );
		add_shortcode( 'wpsg_subscribe', array( $dknm_nlsg_front, 'subscribe_form' ) );
	}

	public function register_public() {
		Email_Blocks::register();
		Public_Front::handle_request();
	}

	/**
	 * @param array<string,string> $actions Action slug => class name.
	 * @return array<string,string>
	 */
	public function register_formidable( $actions ) {
		if ( ! class_exists( 'FrmFormAction' ) ) {
			return $actions;
		}
		$actions['dknm_nlsg_subscribe'] = Formidable_Action::class;
		$actions['wpsg_subscribe']       = Formidable_Action::class;
		return $actions;
	}

	/**
	 * Keep this action usable when Formidable treats unknown actions as paid add-ons.
	 *
	 * @param array<int,string> $actions Action slugs.
	 * @return array<int,string>
	 */
	public function formidable_lite_actions( $actions ) {
		if ( ! class_exists( 'FrmFormAction' ) ) {
			return $actions;
		}
		$actions[] = 'dknm_nlsg_subscribe';
		$actions[] = 'wpsg_subscribe';
		return $actions;
	}

	/**
	 * Show Subscribe under Marketing.
	 *
	 * @param array<string,array<string,mixed>> $groups Formidable action groups.
	 * @return array<string,array<string,mixed>>
	 */
	public function formidable_groups( $groups ) {
		if ( isset( $groups['misc']['actions'] ) && is_array( $groups['misc']['actions'] ) ) {
			$groups['misc']['actions'] = array_values( array_diff( $groups['misc']['actions'], array( 'dknm_nlsg_subscribe', 'wpsg_subscribe' ) ) );
		}
		if ( isset( $groups['marketing']['actions'] ) && is_array( $groups['marketing']['actions'] ) ) {
			foreach ( array( 'dknm_nlsg_subscribe', 'wpsg_subscribe' ) as $dknm_nlsg_action ) {
				if ( ! in_array( $dknm_nlsg_action, $groups['marketing']['actions'], true ) ) {
					$groups['marketing']['actions'][] = $dknm_nlsg_action;
				}
			}
		}
		return $groups;
	}
}
