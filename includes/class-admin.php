<?php
/**
 * Send admin menu.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

	public function register_menu() {
		$cap = 'manage_dknm_nlsg';
		add_menu_page(
			__( 'DK Newsletter', 'dk-newsletter-for-sendgrid' ),
			__( 'DK Newsletter', 'dk-newsletter-for-sendgrid' ),
			$cap,
			'dknm-nlsg',
			array( $this, 'dashboard' ),
			'dashicons-email-alt2',
			26
		);
		add_submenu_page( 'dknm-nlsg', __( 'Dashboard', 'dk-newsletter-for-sendgrid' ), __( 'Dashboard', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg', array( $this, 'dashboard' ) );
		add_submenu_page( 'dknm-nlsg', __( 'Campaigns', 'dk-newsletter-for-sendgrid' ), __( 'Campaigns', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg-campaigns', array( $this, 'campaigns' ) );
		add_submenu_page( 'dknm-nlsg', __( 'Lists', 'dk-newsletter-for-sendgrid' ), __( 'Lists', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg-lists', array( $this, 'lists' ) );
		add_submenu_page( 'dknm-nlsg', __( 'Subscribers', 'dk-newsletter-for-sendgrid' ), __( 'Subscribers', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg-subscribers', array( $this, 'subscribers' ) );
		add_submenu_page( 'dknm-nlsg', __( 'Emails', 'dk-newsletter-for-sendgrid' ), __( 'Emails', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg-emails', array( $this, 'emails' ) );
		add_submenu_page( 'dknm-nlsg', __( 'Log', 'dk-newsletter-for-sendgrid' ), __( 'Log', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg-log', array( $this, 'log' ) );
		add_submenu_page( 'dknm-nlsg', __( 'Settings', 'dk-newsletter-for-sendgrid' ), __( 'Settings', 'dk-newsletter-for-sendgrid' ), $cap, 'dknm-nlsg-settings', array( $this, 'settings' ) );
	}

	/**
	 * Date-range controls update the widgets in place.
	 *
	 * @param string $screen home or send.
	 */
	private function dashboard_script( $screen ) {
		wp_enqueue_script( 'dknm-nlsg-admin', DKNM_NLSG_URL . 'assets/admin.js', array(), DKNM_NLSG_VERSION, true );
		wp_localize_script(
			'dknm-nlsg-admin',
			'dknm_nlsgDash',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'dknm_nlsg_dashboard_period' ),
				'screen' => 'send' === $screen ? 'send' : 'home',
			)
		);
	}

	public function assets( $hook ) {
		if ( 'index.php' === $hook ) {
			if ( current_user_can( 'manage_dknm_nlsg' ) ) {
				wp_enqueue_style( 'dknm-nlsg-admin', DKNM_NLSG_URL . 'assets/admin.css', array(), DKNM_NLSG_VERSION );
				$this->dashboard_script( 'home' );
			}
			return;
		}
		if ( false === strpos( (string) $hook, 'dknm-nlsg' ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$deps   = array();
		if ( 'dknm-nlsg' === $page ) {
			$deps[] = 'postbox';
			wp_enqueue_style( 'dashboard' );
		}
		$editor = 'dknm-nlsg-emails' === $page && in_array( $action, array( 'edit', 'new' ), true );
		if ( Email_Images::on_editor_screen() && in_array( $action, array( 'edit', 'new' ), true ) ) {
			$deps[] = 'media-editor';
			wp_enqueue_media();
		}
		wp_enqueue_style( 'dknm-nlsg-admin', DKNM_NLSG_URL . 'assets/admin.css', array(), DKNM_NLSG_VERSION );
		wp_enqueue_script( 'dknm-nlsg-admin', DKNM_NLSG_URL . 'assets/admin.js', $deps, DKNM_NLSG_VERSION, true );
		if ( 'dknm-nlsg' === $page ) {
			$this->dashboard_script( 'send' );
		}
		if ( $editor ) {
			wp_enqueue_style( 'wp-components' );
			wp_enqueue_style( 'wp-block-editor' );
			wp_enqueue_style( 'wp-edit-blocks' );
			wp_enqueue_style( 'dknm-nlsg-editor', DKNM_NLSG_URL . 'assets/editor.css', array(), DKNM_NLSG_VERSION );
			wp_enqueue_script(
				'dknm-nlsg-blocks',
				DKNM_NLSG_URL . 'assets/blocks.js',
				array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-rich-text' ),
				DKNM_NLSG_VERSION,
				true
			);
			wp_add_inline_script(
				'dknm-nlsg-blocks',
				'window.dknm_nlsgBlockAttributes = ' . wp_json_encode( Email_Blocks::client_attributes(), JSON_FORCE_OBJECT ) . ';'
				. 'window.dknm_nlsgExtraBlocks = ' . wp_json_encode( Email_Blocks::client_extras() ) . ';'
				. 'window.dknm_nlsgFeedSources = ' . wp_json_encode( Email_Blocks::feed_sources() ) . ';',
				'before'
			);
			wp_enqueue_script(
				'dknm-nlsg-editor',
				DKNM_NLSG_URL . 'assets/editor.js',
				array( 'dknm-nlsg-blocks', 'wp-data' ),
				DKNM_NLSG_VERSION,
				true
			);
			$email_id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$stored   = $email_id ? Templates::get( $email_id ) : null;
			$initial  = $stored ? (string) $stored['body'] : Email_Blocks::markup( 'newsletter' );
			$settings = Settings::get();
			$page_id  = (int) $settings['preferences_page_id'];
			wp_add_inline_script(
				'dknm-nlsg-editor',
				'window.dknm_nlsgEmail = ' . wp_json_encode(
					array(
						'initial' => $initial,
						'theme'   => Email_Blocks::theme_from_template( $stored ? $stored : array() ),
						'preview' => $email_id ? admin_url( 'admin.php?page=dknm-nlsg-emails&action=preview&id=' . $email_id ) : '',
						'ready'   => array(
							'saved'       => $email_id > 0,
							'sending'     => Settings::sending_enabled(),
							'apiKey'      => '' !== trim( (string) $settings['api_key'] ),
							'address'     => Settings::address_ready(),
							'preferences' => Settings::preferences_ready(),
							'testEmail'   => sanitize_email( (string) $settings['test_email'] ),
							'links'       => array(
								'sending'     => admin_url( 'admin.php?page=dknm-nlsg-settings#dknm-nlsg-row-sending_enabled' ),
								'apiKey'      => admin_url( 'admin.php?page=dknm-nlsg-settings#dknm-nlsg-row-api_key' ),
								'company'     => admin_url( 'admin.php?page=dknm-nlsg-settings#dknm-nlsg-row-company_name' ),
								'address'     => admin_url( 'admin.php?page=dknm-nlsg-settings#dknm-nlsg-row-address' ),
								'preferences' => ( $page_id && get_edit_post_link( $page_id, 'raw' ) ) ? get_edit_post_link( $page_id, 'raw' ) : '',
							),
						),
					)
				) . ';',
				'before'
			);
		}
		$campaign_id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_localize_script(
			'dknm-nlsg-admin',
			'dknm_nlsgAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'dknm_nlsg_preview' ),
				'campaignId' => isset( $_GET['page'] ) && 'dknm-nlsg-campaigns' === $_GET['page'] ? $campaign_id : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'templateId' => isset( $_GET['page'] ) && 'dknm-nlsg-emails' === $_GET['page'] ? $campaign_id : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'keepRaster' => Email_Images::on_editor_screen(),
				'emailOk'         => __( 'An email is selected.', 'dk-newsletter-for-sendgrid' ),
				'emailBad'        => __( 'Select an email.', 'dk-newsletter-for-sendgrid' ),
				'emailSubjectBad' => __( 'The selected email needs a subject.', 'dk-newsletter-for-sendgrid' ),
				'emailDraft'      => __( 'Publish the email before a campaign can send it.', 'dk-newsletter-for-sendgrid' ),
			)
		);
	}

	/**
	 * Full-height email editor and preview screens.
	 *
	 * @param string $classes Existing admin body classes.
	 */
	public function body_class( $classes ) {
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'dknm-nlsg-emails' === $page && in_array( $action, array( 'edit', 'new' ), true ) ) {
			$classes .= ' dknm-nlsg-email-screen';
		}
		if ( 'dknm-nlsg-emails' === $page && 'preview' === $action ) {
			$classes .= ' dknm-nlsg-preview-screen';
		}
		return $classes;
	}

	public function handle_post() {
		if ( ! is_admin() || empty( $_POST['dknm_nlsg_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			wp_die( esc_html__( 'You cannot manage DK Newsletter for SendGrid.', 'dk-newsletter-for-sendgrid' ) );
		}
		$form = sanitize_key( wp_unslash( $_POST['dknm_nlsg_form'] ) );
		check_admin_referer( 'dknm_nlsg_' . $form );

		if ( 'settings' === $form ) {
			$this->save_settings();
		} elseif ( 'list' === $form ) {
			$this->save_list();
		} elseif ( 'subscriber' === $form ) {
			$this->save_subscriber();
		} elseif ( 'campaign' === $form ) {
			$this->save_campaign();
		} elseif ( 'template' === $form ) {
			$this->save_template();
		} elseif ( 'send_test' === $form ) {
			$this->send_test();
		}
	}

	public function preview() {
		check_ajax_referer( 'dknm_nlsg_preview' );
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			wp_die( esc_html__( 'You cannot preview this message.', 'dk-newsletter-for-sendgrid' ), '', array( 'response' => 403 ) );
		}
		$subscriber  = $this->persona_from_request();
		$campaign_id = isset( $_REQUEST['campaign_id'] ) ? (int) $_REQUEST['campaign_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$template_id = isset( $_REQUEST['template_id'] ) ? (int) $_REQUEST['template_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scheme = isset( $_POST['color_scheme'] ) ? sanitize_key( wp_unslash( $_POST['color_scheme'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		Renderer::$color_scheme = in_array( $scheme, array( 'light', 'dark' ), true ) ? $scheme : 'light';
		Renderer::$isolate      = true;

		if ( $campaign_id ) {
			$campaign = Campaigns::get( $campaign_id );
			if ( ! $campaign ) {
				wp_die( esc_html__( 'Save the campaign before previewing it.', 'dk-newsletter-for-sendgrid' ) );
			}
			$rendered = Renderer::campaign( $campaign, $subscriber );
			if ( $rendered['skipped'] ) {
				echo '<p style="font-family:Georgia,serif;padding:24px;">' . esc_html__( 'This subscriber would not receive this digest. None of their categories had a post in the current window.', 'dk-newsletter-for-sendgrid' ) . '</p>';
				exit;
			}
			echo Email_Blocks::sanitize_preview_document( $rendered['html'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Preview document is allowlisted by Email_Blocks::sanitize_preview_document().
			exit;
		}

		$template = $template_id ? Templates::get( $template_id ) : null;
		if ( ! $template ) {
			wp_die( esc_html__( 'Save the email before previewing it.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( isset( $_POST['body'] ) ) {
			$posted = Email_Blocks::sanitize_stored( wp_unslash( $_POST['body'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Email_Blocks::sanitize_stored().
			if ( '' !== trim( $posted ) ) {
				$template['body'] = $posted;
			}
		}
		echo Email_Blocks::sanitize_preview_document( Renderer::template_preview( $template, $subscriber ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Preview document is allowlisted by Email_Blocks::sanitize_preview_document().
		exit;
	}

	/**
	 * Shown on every admin screen when system mail is routed here but cannot be sent.
	 */
	public function system_notice() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return;
		}
		$settings = Settings::get();
		if ( empty( $settings['route_system_mail'] ) || Settings::system_mail_ready() ) {
			return;
		}
		$problems = array();
		if ( ! Settings::sending_enabled() ) {
			$problems[] = $this->settings_link( 'sending_enabled', __( 'sending is turned off', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( '' === trim( (string) $settings['api_key'] ) ) {
			$problems[] = $this->settings_link( 'api_key', __( 'no API key is saved', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( ! Settings::system_email() ) {
			$problems[] = $this->settings_link( 'system_email_id', __( 'no transactional email is selected', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( ! $problems ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . wp_kses(
			sprintf(
				/* translators: %s: linked reasons system mail cannot be sent */
				__( 'System messages cannot be sent. WordPress email is set to go through SendGrid, but %s.', 'dk-newsletter-for-sendgrid' ),
				implode( __( ' and ', 'dk-newsletter-for-sendgrid' ), $problems )
			),
			array( 'a' => array( 'href' => true ) )
		) . '</p></div>';
	}

	public function dashboard() {
		$this->open( __( 'Dashboard', 'dk-newsletter-for-sendgrid' ) );
		if ( ! Settings::sending_enabled() ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses(
				sprintf(
					/* translators: %s: link to the Enable sending setting */
					__( '%s Campaigns can be scheduled. Nothing is delivered.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'sending_enabled', __( 'Sending is off.', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			) . '</p></div>';
		}
		if ( ! Settings::preferences_ready() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Publish the email preferences page before you send a marketing message. Transactional mail does not use that page.', 'dk-newsletter-for-sendgrid' ) . '</p></div>';
		}
		if ( ! Settings::address_ready() ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses(
				sprintf(
					/* translators: 1: company name setting link, 2: postal address setting link */
					__( 'Add a %1$s and %2$s in Settings before you schedule a campaign. CAN-SPAM requires both in every commercial email.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'company_name', __( 'company name', 'dk-newsletter-for-sendgrid' ) ),
					$this->settings_link( 'address', __( 'postal address', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			) . '</p></div>';
		}
		if ( ! Settings::privacy_policy_ready() ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses(
				sprintf(
					/* translators: %s: privacy policy URL setting link */
					__( 'Add a %s before you send a marketing message.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'privacy_policy_url', __( 'privacy policy URL', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			) . '</p></div>';
		}
		if ( Click_Stats::scope_missing() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'SendGrid did not return clicked links. The API key needs permission to read email activity.', 'dk-newsletter-for-sendgrid' ) . '</p></div>';
		}
		$this->dashboard_board();
		$this->close();
	}

	/**
	 * Native postboxes on Send → Dashboard. The home screen uses the same markup for its widgets.
	 *
	 * @param \WP_Screen $screen Current screen.
	 */
	public function register_dashboard_screen( $screen ) {
		if ( ! $screen instanceof \WP_Screen || 'toplevel_page_dknm-nlsg' !== $screen->id ) {
			return;
		}
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return;
		}
		add_screen_option(
			'layout_columns',
			array(
				'max'     => 2,
				'default' => 2,
			)
		);
		add_meta_box( 'dknm_nlsg_list_growth', __( 'List Growth', 'dk-newsletter-for-sendgrid' ), array( Dashboard_Widget::class, 'list_growth' ), $screen, 'normal', 'core' );
		add_meta_box( 'dknm_nlsg_subscribers', __( 'Subscribers', 'dk-newsletter-for-sendgrid' ), array( $this, 'box_subscribers' ), $screen, 'normal', 'core' );
		add_meta_box( 'dknm_nlsg_campaigns', __( 'Campaigns', 'dk-newsletter-for-sendgrid' ), array( $this, 'box_campaigns' ), $screen, 'normal', 'core' );
		add_meta_box( 'dknm_nlsg_emails', __( 'Emails', 'dk-newsletter-for-sendgrid' ), array( $this, 'box_emails' ), $screen, 'normal', 'core' );
		add_meta_box( 'dknm_nlsg_emails_sent', __( 'Emails Sent', 'dk-newsletter-for-sendgrid' ), array( Dashboard_Widget::class, 'emails_sent' ), $screen, 'side', 'core' );
		add_meta_box( 'dknm_nlsg_lists', __( 'Lists', 'dk-newsletter-for-sendgrid' ), array( $this, 'box_lists' ), $screen, 'side', 'core' );
		add_meta_box( 'dknm_nlsg_log', __( 'Log', 'dk-newsletter-for-sendgrid' ), array( $this, 'box_log' ), $screen, 'side', 'core' );
	}

	/**
	 * WordPress dashboard columns. Order and open state are stored by core.
	 */
	private function dashboard_board() {
		$screen  = get_current_screen();
		$columns = $screen ? (int) $screen->get_columns() : 2;
		if ( $columns < 1 || $columns > 2 ) {
			$columns = 2;
		}
		echo '<div id="dashboard-widgets-wrap">';
		echo '<div id="dashboard-widgets" class="metabox-holder columns-' . (int) $columns . '">';
		echo '<div id="postbox-container-1" class="postbox-container">';
		do_meta_boxes( $screen, 'normal', null );
		echo '</div>';
		echo '<div id="postbox-container-2" class="postbox-container">';
		do_meta_boxes( $screen, 'side', null );
		echo '</div>';
		echo '<div id="postbox-container-3" class="postbox-container">';
		do_meta_boxes( $screen, 'column3', null );
		echo '</div>';
		echo '<div id="postbox-container-4" class="postbox-container">';
		do_meta_boxes( $screen, 'column4', null );
		echo '</div>';
		echo '</div>';
		wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
		wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce', false );
		echo '</div>';
		$last = (int) get_option( 'dknm_nlsg_last_cron' );
		if ( $last ) {
			echo '<p class="dknm-nlsg-scheduler">' . esc_html(
				sprintf(
					/* translators: %s: date and time */
					__( 'Scheduler last checked in at %s.', 'dk-newsletter-for-sendgrid' ),
					Time::format_stamp( $last )
				)
			) . '</p>';
		}
	}

	public function box_subscribers() {
		$summary = Stats::summary();
		$base = admin_url( 'admin.php?page=dknm-nlsg-subscribers' );
		echo '<table class="widefat striped"><tbody>';
		$statuses = array(
			'subscribed'   => __( 'Subscribed', 'dk-newsletter-for-sendgrid' ),
			'pending'      => __( 'Pending', 'dk-newsletter-for-sendgrid' ),
			'unsubscribed' => __( 'Unsubscribed', 'dk-newsletter-for-sendgrid' ),
			'hard_bounce'  => __( 'Hard bounced', 'dk-newsletter-for-sendgrid' ),
		);
		foreach ( $statuses as $key => $label ) {
			$url = add_query_arg( 'status', $key, $base );
			echo '<tr><th scope="row"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></th><td>' . esc_html( number_format_i18n( (int) $summary[ $key ] ) ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Joined in 7 days', 'dk-newsletter-for-sendgrid' ) . '</th><td>' . esc_html( number_format_i18n( (int) $summary['new_week'] ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Left in 7 days', 'dk-newsletter-for-sendgrid' ) . '</th><td>' . esc_html( number_format_i18n( (int) $summary['left_week'] ) ) . '</td></tr>';
		echo '</tbody></table>';
	}

	public function box_lists() {
		$counts = Lists::counts();
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=dknm-nlsg-lists' ) ) . '">' . esc_html__( 'All lists', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		$lists = Lists::all();
		if ( ! $lists ) {
			echo '<p>' . esc_html__( 'No lists yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'List', 'dk-newsletter-for-sendgrid' ) . '</th><th>' . esc_html__( 'Subscribed', 'dk-newsletter-for-sendgrid' ) . '</th><th>' . esc_html__( 'Hard bounced', 'dk-newsletter-for-sendgrid' ) . '</th></tr></thead><tbody>';
		foreach ( $lists as $list ) {
			$url   = admin_url( 'admin.php?page=dknm-nlsg-lists&action=edit&id=' . (int) $list['id'] );
			$count = $counts[ (int) $list['id'] ] ?? array(
				'subscribed'  => 0,
				'hard_bounce' => 0,
			);
			echo '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( (string) $list['name'] ) . '</a></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $count['subscribed'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) ( $count['hard_bounce'] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public function box_campaigns() {
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=dknm-nlsg-campaigns' ) ) . '">' . esc_html__( 'All campaigns', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		$campaigns = Campaigns::all();
		if ( ! $campaigns ) {
			echo '<p>' . esc_html__( 'No campaigns yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		$sent   = Stats::sent_totals();
		$opens  = Stats::event_totals( 'open' );
		$clicks = Stats::event_totals( 'click' );
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Campaign', 'dk-newsletter-for-sendgrid' ), __( 'Email', 'dk-newsletter-for-sendgrid' ), __( 'Schedule', 'dk-newsletter-for-sendgrid' ), __( 'Status', 'dk-newsletter-for-sendgrid' ), __( 'Next run', 'dk-newsletter-for-sendgrid' ), __( 'Sent', 'dk-newsletter-for-sendgrid' ), __( 'Opens', 'dk-newsletter-for-sendgrid' ), __( 'Clicks', 'dk-newsletter-for-sendgrid' ) ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $campaigns as $campaign ) {
			$cid      = (int) $campaign['id'];
			$url      = admin_url( 'admin.php?page=dknm-nlsg-campaigns&action=edit&id=' . $cid );
			$schedule = __( 'One-off', 'dk-newsletter-for-sendgrid' );
			if ( 'recurring' === ( $campaign['type'] ?? '' ) ) {
				$labels   = array(
					'daily'   => __( 'Daily', 'dk-newsletter-for-sendgrid' ),
					'weekly'  => __( 'Weekly', 'dk-newsletter-for-sendgrid' ),
					'monthly' => __( 'Monthly', 'dk-newsletter-for-sendgrid' ),
				);
				$schedule = $labels[ (string) ( $campaign['recurrence'] ?? 'weekly' ) ] ?? __( 'Recurring', 'dk-newsletter-for-sendgrid' );
			}
			$next     = Campaigns::next_run( $campaign );
			echo '<tr>';
			echo '<td><a href="' . esc_url( $url ) . '">' . esc_html( Tracking::name( $campaign ) ) . '</a></td>';
			echo '<td>' . wp_kses( $this->campaign_email_label( $campaign ), array( 'a' => array( 'href' => true ) ) ) . '</td>';
			echo '<td>' . esc_html( $schedule ) . '</td>';
			echo '<td>' . esc_html( Campaigns::send_label( $campaign ) ) . '</td>';
			echo '<td>' . esc_html( '' !== $next ? $next : '—' ) . '</td>';
			$delivered = (int) ( $sent[ $cid ] ?? 0 );
			echo '<td>' . esc_html( number_format_i18n( $delivered ) ) . '</td>';
			if ( $delivered < 1 ) {
				echo '<td>—</td><td>—</td>';
			} else {
				echo '<td>' . esc_html( number_format_i18n( (int) ( $opens[ $cid ] ?? 0 ) ) ) . '</td>';
				echo '<td>' . esc_html( number_format_i18n( (int) ( $clicks[ $cid ] ?? 0 ) ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	public function box_emails() {
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=dknm-nlsg-emails' ) ) . '">' . esc_html__( 'All emails', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		$emails = Templates::all();
		if ( ! $emails ) {
			echo '<p>' . esc_html__( 'No emails yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Email', 'dk-newsletter-for-sendgrid' ) . '</th><th>' . esc_html__( 'Type', 'dk-newsletter-for-sendgrid' ) . '</th></tr></thead><tbody>';
		foreach ( $emails as $email ) {
			$url = admin_url( 'admin.php?page=dknm-nlsg-emails&action=edit&id=' . (int) $email['id'] );
			echo '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( (string) $email['name'] ) . '</a></td><td>' . esc_html( Types::label( Types::from_template( $email ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public function box_log() {
		$counts = Log::counts();
		$base = admin_url( 'admin.php?page=dknm-nlsg-log' );
		echo '<table class="widefat striped"><tbody>';
		foreach ( array(
			'sent'    => __( 'Sent', 'dk-newsletter-for-sendgrid' ),
			'failed'  => __( 'Failed', 'dk-newsletter-for-sendgrid' ),
			'blocked' => __( 'Blocked', 'dk-newsletter-for-sendgrid' ),
		) as $key => $label ) {
			$url = add_query_arg( 'status', $key, $base );
			echo '<tr><th scope="row"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></th><td>' . esc_html( number_format_i18n( (int) ( $counts[ $key ] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public function campaigns() {
		$id     = $this->requested_id();
		$action = $this->requested_action();
		if ( 'delete' === $action && $id ) {
			$this->require_manage();
			check_admin_referer( 'dknm_nlsg_delete_campaign_' . $id );
			$existing = Campaigns::get( $id );
			if ( $existing && Campaigns::locked( $existing ) ) {
				self::flash( 'warning', __( 'A completed campaign cannot be deleted.', 'dk-newsletter-for-sendgrid' ) );
				wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-campaigns&view=completed' ) );
				exit;
			}
			Campaigns::delete( $id );
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-campaigns&updated=deleted' ) );
			exit;
		}
		if ( 'edit' === $action || 'new' === $action ) {
			$editing = 'edit' === $action ? Campaigns::get( $id ) : null;
			$title   = __( 'Add campaign', 'dk-newsletter-for-sendgrid' );
			if ( $editing && Campaigns::locked( $editing ) ) {
				$title = __( 'Completed campaign', 'dk-newsletter-for-sendgrid' );
			} elseif ( $editing ) {
				$title = __( 'Edit campaign', 'dk-newsletter-for-sendgrid' );
			}
			$this->open( $title );
			$this->campaign_form( $editing );
			$this->close();
			return;
		}
		$table = new List_Table_Campaigns();
		$table->process_bulk_action();
		$this->open( __( 'Campaigns', 'dk-newsletter-for-sendgrid' ), admin_url( 'admin.php?page=dknm-nlsg-campaigns&action=new' ) );
		if ( Bounces::scope_missing() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'SendGrid did not return hard bounces. The API key needs permission to read bounce suppressions.', 'dk-newsletter-for-sendgrid' ) . '</p></div>';
		}
		if ( Click_Stats::scope_missing() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'SendGrid did not return clicked links. The API key needs permission to read email activity.', 'dk-newsletter-for-sendgrid' ) . '</p></div>';
		}
		$this->render_table( $table, 'dknm-nlsg-campaigns', array( 'view' ) );
		$this->close();
	}

	public function lists() {
		$id     = $this->requested_id();
		$action = $this->requested_action();
		if ( 'delete' === $action && $id ) {
			$this->require_manage();
			check_admin_referer( 'dknm_nlsg_delete_list_' . $id );
			Lists::delete( $id );
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-lists&updated=deleted' ) );
			exit;
		}
		if ( 'edit' === $action || 'new' === $action ) {
			$this->open( 'edit' === $action ? __( 'Edit list', 'dk-newsletter-for-sendgrid' ) : __( 'Add list', 'dk-newsletter-for-sendgrid' ) );
			$this->list_form( 'edit' === $action ? Lists::get( $id ) : null );
			$this->close();
			return;
		}
		$table = new List_Table_Lists();
		$table->process_bulk_action();
		$this->open( __( 'Lists', 'dk-newsletter-for-sendgrid' ), admin_url( 'admin.php?page=dknm-nlsg-lists&action=new' ) );
		$this->render_table( $table, 'dknm-nlsg-lists' );
		$this->close();
	}

	public function subscribers() {
		$id     = $this->requested_id();
		$action = $this->requested_action();
		if ( 'delete' === $action && $id ) {
			$this->require_manage();
			check_admin_referer( 'dknm_nlsg_delete_subscriber_' . $id );
			Subscribers::delete( $id );
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-subscribers&updated=deleted' ) );
			exit;
		}
		if ( 'confirm' === $action && $id ) {
			$this->require_manage();
			check_admin_referer( 'dknm_nlsg_confirm_subscriber_' . $id );
			Subscribers::confirm( $id );
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-subscribers&updated=confirmed' ) );
			exit;
		}
		if ( 'edit' === $action || 'new' === $action ) {
			$this->open( 'edit' === $action ? __( 'Edit subscriber', 'dk-newsletter-for-sendgrid' ) : __( 'Add subscriber', 'dk-newsletter-for-sendgrid' ) );
			$this->subscriber_form( 'edit' === $action ? Subscribers::get( $id ) : null );
			if ( 'edit' === $action && $id ) {
				$this->subscriber_activity( $id );
			}
			$this->close();
			return;
		}
		$table = new List_Table_Subscribers();
		$table->process_bulk_action();
		$this->open( __( 'Subscribers', 'dk-newsletter-for-sendgrid' ), admin_url( 'admin.php?page=dknm-nlsg-subscribers&action=new' ) );
		$this->render_table( $table, 'dknm-nlsg-subscribers', array( 'status' ) );
		$this->close();
	}

	public function emails() {
		$id     = $this->requested_id();
		$action = $this->requested_action();
		if ( 'delete' === $action && $id ) {
			$this->require_manage();
			check_admin_referer( 'dknm_nlsg_delete_template_' . $id );
			Templates::delete( $id );
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-emails&updated=deleted' ) );
			exit;
		}
		if ( 'duplicate' === $action && $id ) {
			$this->require_manage();
			check_admin_referer( 'dknm_nlsg_duplicate_template_' . $id );
			$copy = Templates::duplicate( $id );
			if ( ! $copy ) {
				wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-emails' ) );
				exit;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-emails&action=edit&id=' . $copy . '&updated=duplicated' ) );
			exit;
		}
		if ( 'preview' === $action ) {
			$template = $id ? Templates::get( $id ) : null;
			if ( ! $template ) {
				wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-emails' ) );
				exit;
			}
			$this->open( '', '', true );
			$this->template_preview_screen( $template );
			$this->close();
			return;
		}
		if ( 'edit' === $action || 'new' === $action ) {
			$this->open( '', '', true );
			$this->template_form( 'edit' === $action ? Templates::get( $id ) : null );
			$this->close();
			return;
		}
		$table = new List_Table_Emails();
		$table->process_bulk_action();
		$this->open( __( 'Emails', 'dk-newsletter-for-sendgrid' ), admin_url( 'admin.php?page=dknm-nlsg-emails&action=new' ) );
		echo '<p>' . esc_html__( 'Transactional mail has no unsubscribe link. Marketing mail includes the address, unsubscribe link, and preferences link. Published means the email is approved for a campaign or a test. Publishing does not send it. One-time or recurring is set on the campaign.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		$this->render_table( $table, 'dknm-nlsg-emails', array( 'email_type' ) );
		$this->close();
	}

	public function log() {
		if ( 'clear-failed' === $this->requested_action() ) {
			if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
				wp_die( esc_html__( 'You cannot manage DK Newsletter for SendGrid.', 'dk-newsletter-for-sendgrid' ) );
			}
			check_admin_referer( 'dknm_nlsg_clear_failed_log' );
			$deleted = Log::delete_failed();
			self::flash(
				'success',
				sprintf(
					/* translators: %s: number of failed log rows removed */
					_n( '%s failed log item cleared. Sent and blocked rows were kept.', '%s failed log items cleared. Sent and blocked rows were kept.', $deleted, 'dk-newsletter-for-sendgrid' ),
					number_format_i18n( $deleted )
				)
			);
			wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-log&status=failed' ) );
			exit;
		}
		$this->open( __( 'Log', 'dk-newsletter-for-sendgrid' ) );
		echo '<p>' . esc_html__( 'Each test, campaign batch, and system message that this plugin handles is one row. A blocked test is recorded and is not delivered.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		$failed = (int) ( Log::counts()['failed'] ?? 0 );
		if ( $failed > 0 ) {
			$url = wp_nonce_url( admin_url( 'admin.php?page=dknm-nlsg-log&action=clear-failed' ), 'dknm_nlsg_clear_failed_log' );
			echo '<p><a class="button" href="' . esc_url( $url ) . '" onclick="return confirm(\'' . esc_js( __( 'Clear every failed log item? Sent and blocked rows stay.', 'dk-newsletter-for-sendgrid' ) ) . '\');">' . esc_html__( 'Clear failed', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		}
		$table = new List_Table_Log();
		$this->render_table( $table, 'dknm-nlsg-log', array( 'status' ) );
		$this->close();
	}

	public function settings() {
		$this->open( __( 'Settings', 'dk-newsletter-for-sendgrid' ) );
		$settings = Settings::get();
		echo '<p class="description dknm-nlsg-disclaimer">' . esc_html__( 'DK Newsletter for SendGrid is an independent plugin by DK New Media. It is not affiliated with, endorsed by, or sponsored by Twilio Inc., SendGrid, or Twilio SendGrid. Twilio, SendGrid, and Twilio SendGrid are trademarks of Twilio Inc. or its affiliates.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<form id="dknm-nlsg-settings-form" method="post">';
		wp_nonce_field( 'dknm_nlsg_settings' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="settings">';
		$tabs = array(
			'sending'   => __( 'Sending', 'dk-newsletter-for-sendgrid' ),
			'sender'    => __( 'Sender', 'dk-newsletter-for-sendgrid' ),
			'subscribers' => __( 'Subscribers', 'dk-newsletter-for-sendgrid' ),
			'wordpress' => __( 'WordPress email', 'dk-newsletter-for-sendgrid' ),
			'testing'   => __( 'Testing', 'dk-newsletter-for-sendgrid' ),
		);
		echo '<nav class="nav-tab-wrapper dknm-nlsg-settings-tabs" aria-label="' . esc_attr__( 'Settings sections', 'dk-newsletter-for-sendgrid' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			echo '<a href="#dknm-nlsg-settings-' . esc_attr( $slug ) . '" class="nav-tab' . ( 'sending' === $slug ? ' nav-tab-active' : '' ) . '" data-dknm-nlsg-settings-tab="' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		echo '<div id="dknm-nlsg-settings-sending" class="dknm-nlsg-settings-panel is-active" data-dknm-nlsg-settings-tab="sending">';
		echo '<table class="form-table"><tbody>';
		echo '<tr id="dknm-nlsg-row-api_key"><th><label for="dknm-nlsg-api_key">' . esc_html__( 'API key', 'dk-newsletter-for-sendgrid' ) . '</label></th><td>';
		$constant_key = Settings::api_key_from_constant() !== '';
		$stored_key   = ! $constant_key && '' !== Settings::api_key();
		if ( $constant_key ) {
			echo '<p>' . esc_html__( 'The API key is defined in wp-config.php as DKNM_NLSG_API_KEY. It is not stored in the database and is never shown on this page.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		} else {
			echo '<span class="dknm-nlsg-secret">';
			echo '<input id="dknm-nlsg-api_key" class="regular-text code" type="password" name="api_key" value="" autocomplete="off" spellcheck="false">';
			echo '<button type="button" class="dknm-nlsg-secret-toggle" aria-controls="dknm-nlsg-api_key" aria-pressed="false" aria-label="' . esc_attr__( 'Show API key', 'dk-newsletter-for-sendgrid' ) . '" data-show="' . esc_attr__( 'Show API key', 'dk-newsletter-for-sendgrid' ) . '" data-hide="' . esc_attr__( 'Hide API key', 'dk-newsletter-for-sendgrid' ) . '"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>';
			echo '</span>';
			if ( $stored_key ) {
				echo '<p class="description">' . esc_html__( 'A SendGrid API key is saved. The key is never shown on this page. Enter a new key to replace it, or check Remove API key and save to delete it.', 'dk-newsletter-for-sendgrid' ) . '</p>';
				echo '<p><label><input type="checkbox" name="remove_api_key" value="1"> ' . esc_html__( 'Remove API key', 'dk-newsletter-for-sendgrid' ) . '</label></p>';
			} else {
				echo '<p class="description">' . esc_html__( 'Paste a SendGrid API key. The plugin sends it only to api.sendgrid.com, and only after you save it. Keep it secret: anyone who has it can send mail from your SendGrid account. You can also define DKNM_NLSG_API_KEY in wp-config.php to keep the key out of the database.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			}
		}
		echo '<p class="description">' . esc_html__( 'Saving a new API key checks it with SendGrid. Outbound mail stays off until you enable sending. After a key is saved, bounce sync and click sync can still read SendGrid while sending is off.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '</td></tr>';
		$this->row_check( __( 'Enable sending', 'dk-newsletter-for-sendgrid' ), 'sending_enabled', ! empty( $settings['sending_enabled'] ), __( 'When this is on, the mailer can send through SendGrid and the hourly job delivers a due campaign. When this is off, campaigns, tests, and WordPress email are not sent. Saving a key, bounce sync, and click sync can still contact SendGrid.', 'dk-newsletter-for-sendgrid' ) );
		$this->row_check( __( 'Skip hard bounces', 'dk-newsletter-for-sendgrid' ), 'suppress_hard_bounces', Settings::suppress_hard_bounces(), __( 'When this is on and a key is saved, the hourly job reads SendGrid’s hard-bounce list even while sending is off, and a campaign checks that list before it sends. Matching addresses are unsubscribed. When this is off, those checks are skipped and a hard-bounced address stays subscribed.', 'dk-newsletter-for-sendgrid' ) );
		echo '</tbody></table></div>';
		echo '<div id="dknm-nlsg-settings-sender" class="dknm-nlsg-settings-panel" data-dknm-nlsg-settings-tab="sender">';
		echo '<table class="form-table"><tbody>';
		$this->row_text( __( 'From name', 'dk-newsletter-for-sendgrid' ), 'from_name', $settings['from_name'] );
		$this->row_text( __( 'From email', 'dk-newsletter-for-sendgrid' ), 'from_email', $settings['from_email'], 'email' );
		$this->row_text( __( 'Reply-to', 'dk-newsletter-for-sendgrid' ), 'reply_to', $settings['reply_to'], 'email' );
		$this->row_text( __( 'Company name', 'dk-newsletter-for-sendgrid' ), 'company_name', $settings['company_name'] );
		echo '<tr id="dknm-nlsg-row-address"><th><label for="dknm-nlsg-address">' . esc_html__( 'Postal address', 'dk-newsletter-for-sendgrid' ) . '</label></th><td><textarea id="dknm-nlsg-address" name="address" rows="4" class="large-text">' . esc_textarea( $settings['address'] ) . '</textarea><p class="description">' . esc_html__( 'Required on every commercial message.', 'dk-newsletter-for-sendgrid' ) . '</p></td></tr>';
		$this->row_text( __( 'Privacy policy URL', 'dk-newsletter-for-sendgrid' ), 'privacy_policy_url', $settings['privacy_policy_url'], 'url', __( 'Required on every commercial message. The footer links here.', 'dk-newsletter-for-sendgrid' ) );
		echo '</tbody></table></div>';
		echo '<div id="dknm-nlsg-settings-subscribers" class="dknm-nlsg-settings-panel" data-dknm-nlsg-settings-tab="subscribers">';
		echo '<table class="form-table"><tbody>';
		$this->row_check( __( 'Double opt-in', 'dk-newsletter-for-sendgrid' ), 'double_opt_in', Settings::double_opt_in(), __( 'When this is on, a new subscriber stays pending and receives the confirmation email. When this is off, a new subscriber is subscribed immediately and no confirmation email is sent.', 'dk-newsletter-for-sendgrid' ) );
		$this->reminder_rows( $settings );
		$this->row_text( __( 'Digest window (days)', 'dk-newsletter-for-sendgrid' ), 'digest_days', (string) $settings['digest_days'], 'number', __( 'Previews and one-time digests use this many days. A daily, weekly, or monthly campaign uses that frequency.', 'dk-newsletter-for-sendgrid' ) );
		echo '<tr id="dknm-nlsg-row-default_list_id"><th><label for="dknm-nlsg-default-list">' . esc_html__( 'Default list', 'dk-newsletter-for-sendgrid' ) . '</label></th><td><select id="dknm-nlsg-default-list" name="default_list_id">';
		echo '<option value="0">' . esc_html__( 'None', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( Lists::all() as $list ) {
			echo '<option value="' . esc_attr( (string) $list['id'] ) . '" ' . selected( (int) $settings['default_list_id'], (int) $list['id'], false ) . '>' . esc_html( $list['name'] ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '</tbody></table>';
		$page_id = (int) $settings['preferences_page_id'];
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			echo '<p>' . esc_html__( 'Preference page', 'dk-newsletter-for-sendgrid' ) . ': <a href="' . esc_url( (string) get_permalink( $page_id ) ) . '">' . esc_html( get_the_title( $page_id ) ) . '</a></p>';
		}
		echo '<p><code>[dknm_nlsg_preferences]</code> · <code>[dknm_nlsg_subscribe list="newsletter"]</code></p>';
		echo '</div>';
		echo '<div id="dknm-nlsg-settings-wordpress" class="dknm-nlsg-settings-panel" data-dknm-nlsg-settings-tab="wordpress">';
		echo '<table class="form-table"><tbody>';
		$this->row_check( __( 'Route WordPress email through SendGrid', 'dk-newsletter-for-sendgrid' ), 'route_system_mail', ! empty( $settings['route_system_mail'] ), __( 'When this and sending are both on, WordPress email uses the transactional email you select and is sent through SendGrid. If SendGrid rejects a message, WordPress sends that message instead. When this is off, WordPress sends its own email.', 'dk-newsletter-for-sendgrid' ) );
		$this->system_email_row( $settings );
		$this->standard_messages();
		echo '</tbody></table></div>';
		echo '<div id="dknm-nlsg-settings-testing" class="dknm-nlsg-settings-panel" data-dknm-nlsg-settings-tab="testing">';
		echo '<table class="form-table"><tbody>';
		$this->row_text( __( 'Default test name', 'dk-newsletter-for-sendgrid' ), 'test_name', $settings['test_name'], 'text', __( 'Fills the preview name on each email. You can still change it there.', 'dk-newsletter-for-sendgrid' ) );
		$this->row_text( __( 'Default test email', 'dk-newsletter-for-sendgrid' ), 'test_email', $settings['test_email'], 'email', __( 'Fills the preview address and the send-test address. You can still change either one.', 'dk-newsletter-for-sendgrid' ) );
		echo '</tbody></table></div>';
		submit_button( __( 'Save settings', 'dk-newsletter-for-sendgrid' ) );
		echo '</form>';
		$this->close();
	}

	private function campaign_form( $campaign ) {
		if ( $campaign && Campaigns::locked( $campaign ) ) {
			$this->campaign_locked( $campaign );
			return;
		}
		$campaign = $campaign ? $campaign : array(
			'id'           => 0,
			'name'         => '',
			'subject'      => '',
			'preheader'    => '',
			'type'         => 'recurring',
			'email_type'   => 'newsletter',
			'content_mode' => 'digest',
			'body'         => '',
			'template_id'  => 0,
			'list_id'      => (int) Settings::get()['default_list_id'],
			'status'       => 'draft',
			'commercial'   => 1,
			'recurrence'   => 'weekly',
			'day_of'       => 1,
			'send_time'    => '09:00',
			'send_at'      => '',
			'utm_source'   => 'newsletter',
			'utm_medium'   => 'email',
			'utm_campaign' => '',
			'utm_content'  => '{link}',
		);
		$emails         = Templates::published();
		$selected_email = null;
		foreach ( $emails as $email ) {
			if ( (int) $email['id'] === (int) $campaign['template_id'] ) {
				$selected_email = $email;
			}
		}
		if ( ! $selected_email && ! empty( $campaign['template_id'] ) ) {
			$current = Templates::get( (int) $campaign['template_id'] );
			if ( $current ) {
				$emails[]       = $current;
				$selected_email = $current;
			}
		}
		$send_mode = 'draft';
		if ( 'queued' === ( $campaign['status'] ?? '' ) ) {
			$send_mode = 'now';
		} elseif ( 'paused' === ( $campaign['status'] ?? '' ) ) {
			$send_mode = 'paused';
		} elseif ( 'scheduled' === ( $campaign['status'] ?? '' ) && 'recurring' === ( $campaign['type'] ?? '' ) ) {
			$send_mode = 'recurring';
		} elseif ( 'scheduled' === ( $campaign['status'] ?? '' ) ) {
			$send_mode = 'scheduled';
		}
		$email_type = $selected_email
			? ( Types::template_is_digest( $selected_email ) ? 'newsletter' : Types::from_template( $selected_email ) )
			: 'transactional';
		echo '<form method="post">';
		wp_nonce_field( 'dknm_nlsg_campaign' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="campaign">';
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $campaign['id'] ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->row_text(
			__( 'Name', 'dk-newsletter-for-sendgrid' ),
			'name',
			$campaign['name'],
			'text',
			__( 'Use {date_long} for the send date, {date} for YYYY-MM-DD, and {week} for the ISO week. A recurring campaign keeps the pattern. Each send fills in that week’s date, which is the name analytics should use.', 'dk-newsletter-for-sendgrid' )
		);
		echo '<tr><th><label for="dknm-nlsg-campaign-email">' . esc_html__( 'Email', 'dk-newsletter-for-sendgrid' ) . '</label></th><td>';
		echo '<select id="dknm-nlsg-campaign-email" name="template_id">';
		echo '<option value="0">' . esc_html__( 'Select an email', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( $emails as $email ) {
			$type       = Types::template_is_digest( $email ) ? 'newsletter' : Types::from_template( $email );
			$subject_ok = '' !== trim( wp_strip_all_tags( (string) $email['subject'] ) );
			$published  = Templates::is_published( $email );
			$label      = (string) $email['name'];
			if ( ! $published ) {
				$label .= ' (' . __( 'Draft', 'dk-newsletter-for-sendgrid' ) . ')';
			}
			echo '<option value="' . esc_attr( (string) $email['id'] ) . '" data-subject-ok="' . ( $subject_ok ? '1' : '0' ) . '" data-published="' . ( $published ? '1' : '0' ) . '" data-commercial="' . ( Types::is_commercial( $type ) ? '1' : '0' ) . '" ' . selected( (int) $campaign['template_id'], (int) $email['id'], false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		$edit_email = $selected_email ? admin_url( 'admin.php?page=dknm-nlsg-emails&action=edit&id=' . (int) $selected_email['id'] ) : '';
		echo '<a id="dknm-nlsg-email-edit" class="button" href="' . esc_url( $edit_email ? $edit_email : '#' ) . '"' . ( $selected_email ? '' : ' hidden' ) . '>' . esc_html__( 'Edit email', 'dk-newsletter-for-sendgrid' ) . '</a>';
		echo '<p class="description">' . esc_html__( 'A published email is approved for this campaign. Publishing it does not send it. A draft stays off this list.', 'dk-newsletter-for-sendgrid' ) . '</p></td></tr>';
		echo '<tr><th><label for="dknm-nlsg-send-mode">' . esc_html__( 'Send', 'dk-newsletter-for-sendgrid' ) . '</label></th><td><select id="dknm-nlsg-send-mode" name="send_mode">';
		$modes = array(
			'draft'     => __( 'Draft', 'dk-newsletter-for-sendgrid' ),
			'now'       => __( 'Send immediately', 'dk-newsletter-for-sendgrid' ),
			'scheduled' => __( 'Scheduled', 'dk-newsletter-for-sendgrid' ),
			'recurring' => __( 'Scheduled recurring', 'dk-newsletter-for-sendgrid' ),
		);
		if ( 'paused' === $send_mode ) {
			$modes['paused'] = __( 'Paused', 'dk-newsletter-for-sendgrid' );
		}
		foreach ( $modes as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $send_mode, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<div id="dknm-nlsg-schedule-checks" class="dknm-nlsg-schedule-checks" hidden>';
		echo '<p><strong>' . esc_html__( 'Checks before sending', 'dk-newsletter-for-sendgrid' ) . '</strong></p>';
		echo '<ul class="dknm-nlsg-checks">';
		$this->delivery_check_items( $email_type );
		echo '<li class="dknm-nlsg-check" data-dknm-nlsg-check="email">' . esc_html__( 'Select an email.', 'dk-newsletter-for-sendgrid' ) . '</li>';
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Send immediately, a scheduled time, or a recurring schedule uses a published email. This screen does not send. The hourly job sends a due campaign from posts published during its frequency. Readers who would receive the same posts share one message. The full set goes first, and each smaller set finishes before the next. People with no matching posts are skipped.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '</div></td></tr>';
		echo '<tr><th>' . esc_html__( 'List', 'dk-newsletter-for-sendgrid' ) . '</th><td><select name="list_id">';
		foreach ( Lists::all() as $list ) {
			echo '<option value="' . esc_attr( (string) $list['id'] ) . '" ' . selected( (int) $campaign['list_id'], (int) $list['id'], false ) . '>' . esc_html( $list['name'] ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr id="dknm-nlsg-recurrence-row"' . ( 'recurring' === $send_mode ? '' : ' hidden' ) . '><th>' . esc_html__( 'Recurrence', 'dk-newsletter-for-sendgrid' ) . '</th><td><select name="recurrence">';
		foreach ( array( 'daily', 'weekly', 'monthly' ) as $recurrence ) {
			echo '<option value="' . esc_attr( $recurrence ) . '" ' . selected( $campaign['recurrence'], $recurrence, false ) . '>' . esc_html( $recurrence ) . '</option>';
		}
		echo '</select> ';
		echo '<label>' . esc_html__( 'Day', 'dk-newsletter-for-sendgrid' ) . ' <input type="number" name="day_of" min="0" max="28" value="' . esc_attr( (string) $campaign['day_of'] ) . '" class="small-text"></label> ';
		echo '<label>' . esc_html__( 'Time', 'dk-newsletter-for-sendgrid' ) . ' <input type="time" name="send_time" value="' . esc_attr( $campaign['send_time'] ) . '"></label>';
		echo '<p class="description">' . esc_html__( 'Weekly uses the day as Sunday = 0 through Saturday = 6. Monthly uses the day of the month, capped at 28.', 'dk-newsletter-for-sendgrid' ) . '</p></td></tr>';
		$send_at = $campaign['send_at'] ? wp_date( 'Y-m-d\TH:i', strtotime( $campaign['send_at'] . ' UTC' ) ) : '';
		echo '<tr id="dknm-nlsg-send-at-row"' . ( 'scheduled' === $send_mode ? '' : ' hidden' ) . '><th><label for="dknm-nlsg-send-at">' . esc_html__( 'Send time', 'dk-newsletter-for-sendgrid' ) . '</label></th><td><input id="dknm-nlsg-send-at" type="datetime-local" name="send_at" value="' . esc_attr( $send_at ) . '"></td></tr>';
		$utm_source  = isset( $campaign['utm_source'] ) && '' !== (string) $campaign['utm_source'] ? (string) $campaign['utm_source'] : 'newsletter';
		$utm_medium  = isset( $campaign['utm_medium'] ) && '' !== (string) $campaign['utm_medium'] ? (string) $campaign['utm_medium'] : 'email';
		$utm_content = isset( $campaign['utm_content'] ) && '' !== (string) $campaign['utm_content'] ? (string) $campaign['utm_content'] : '{link}';
		echo '<tr><th>' . esc_html__( 'Link tags', 'dk-newsletter-for-sendgrid' ) . '</th><td>';
		echo '<label>' . esc_html__( 'Source', 'dk-newsletter-for-sendgrid' ) . ' <input type="text" name="utm_source" value="' . esc_attr( $utm_source ) . '" class="regular-text"></label><br>';
		echo '<label>' . esc_html__( 'Medium', 'dk-newsletter-for-sendgrid' ) . ' <input type="text" name="utm_medium" value="' . esc_attr( $utm_medium ) . '" class="regular-text"></label><br>';
		echo '<label>' . esc_html__( 'Campaign', 'dk-newsletter-for-sendgrid' ) . ' <input type="text" name="utm_campaign" value="' . esc_attr( (string) ( $campaign['utm_campaign'] ?? '' ) ) . '" class="regular-text" placeholder="weekly-digest-{date}"></label><br>';
		echo '<label>' . esc_html__( 'Content', 'dk-newsletter-for-sendgrid' ) . ' <input type="text" name="utm_content" value="' . esc_attr( $utm_content ) . '" class="regular-text"></label>';
		echo '<p class="description">' . esc_html__( 'These are added to every https link except unsubscribe and preferences. Leave campaign empty and a weekly newsletter uses weekly-digest- and the send date. {link} uses the last part of each address. A hyphen in content adds no content tag.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<p class="description">' . esc_html( Tracking::describe( $campaign ) ) . '</p>';
		echo '</td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save campaign', 'dk-newsletter-for-sendgrid' ) );
		echo '</form>';
	}

	/**
	 * Finished send. Fields stay off the form so a save cannot change them.
	 *
	 * @param array<string,mixed> $campaign Completed or in-progress campaign.
	 */
	private function campaign_locked( array $campaign ) {
		$id     = (int) $campaign['id'];
		$parent = (int) ( $campaign['parent_id'] ?? 0 );
		echo '<p>' . esc_html__( 'This send is finished and cannot be edited.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		if ( $parent ) {
			$url = admin_url( 'admin.php?page=dknm-nlsg-campaigns&action=edit&id=' . $parent );
			echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Edit the active campaign', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		}
		$map = Stats::metrics_map();
		$row = $map[ $id ] ?? array(
			'sent'    => 0,
			'opens'   => 0,
			'clicks'  => 0,
			'unsubs'  => 0,
			'bounces' => 0,
			'links'   => 0,
		);
		$sent = Time::format_mysql( (string) ( $campaign['send_at'] ?? '' ), true, true );
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th>' . esc_html__( 'Name', 'dk-newsletter-for-sendgrid' ) . '</th><td>' . esc_html( Tracking::name( $campaign ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Sent', 'dk-newsletter-for-sendgrid' ) . '</th><td>' . esc_html( '' !== $sent ? $sent : '—' ) . '</td></tr>';
		foreach (
			array(
				'sent'    => __( 'Emails sent', 'dk-newsletter-for-sendgrid' ),
				'opens'   => __( 'Opens', 'dk-newsletter-for-sendgrid' ),
				'clicks'  => __( 'Clicks', 'dk-newsletter-for-sendgrid' ),
				'unsubs'  => __( 'Unsubscribes', 'dk-newsletter-for-sendgrid' ),
				'bounces' => __( 'Hard bounces', 'dk-newsletter-for-sendgrid' ),
				'links'   => __( 'Links', 'dk-newsletter-for-sendgrid' ),
			) as $key => $label
		) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( number_format_i18n( (int) $row[ $key ] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( Bounces::scope_missing() ) {
			echo '<p class="description">' . esc_html__( 'Hard bounces were not read. The SendGrid API key needs permission to read bounce suppressions.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		if ( Click_Stats::scope_missing() ) {
			echo '<p class="description">' . esc_html__( 'Clicked links were not read. The SendGrid API key needs permission to read email activity.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
	}

	/**
	 * Linked email name for a campaign row. Empty when none is selected.
	 *
	 * @param array<string,mixed> $campaign Campaign row.
	 */
	private function campaign_email_label( array $campaign ) {
		$email_id = (int) ( $campaign['template_id'] ?? 0 );
		$email    = $email_id ? Templates::get( $email_id ) : null;
		if ( ! $email ) {
			return esc_html__( '—', 'dk-newsletter-for-sendgrid' );
		}
		$url = admin_url( 'admin.php?page=dknm-nlsg-emails&action=edit&id=' . (int) $email['id'] );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $email['name'] ) . '</a>';
	}

	private function list_form( $list ) {
		$list = $list ? $list : array(
			'id'          => 0,
			'name'        => '',
			'slug'        => '',
			'description' => '',
		);
		echo '<form method="post">';
		wp_nonce_field( 'dknm_nlsg_list' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="list"><input type="hidden" name="id" value="' . esc_attr( (string) $list['id'] ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->row_text( __( 'Name', 'dk-newsletter-for-sendgrid' ), 'name', $list['name'] );
		$this->row_text( __( 'Slug', 'dk-newsletter-for-sendgrid' ), 'slug', $list['slug'] );
		echo '<tr><th><label for="dknm-nlsg-description">' . esc_html__( 'Description', 'dk-newsletter-for-sendgrid' ) . '</label></th><td><textarea id="dknm-nlsg-description" name="description" rows="4" class="large-text">' . esc_textarea( $list['description'] ) . '</textarea></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save list', 'dk-newsletter-for-sendgrid' ) );
		echo '</form>';
	}

	private function subscriber_form( $subscriber ) {
		$subscriber = $subscriber ? $subscriber : array(
			'id'             => 0,
			'email'          => '',
			'first_name'     => '',
			'last_name'      => '',
			'status'         => 'subscribed',
			'all_categories' => 1,
		);
		$selected = $subscriber['id'] ? Subscribers::category_ids( (int) $subscriber['id'] ) : array();
		$member   = $subscriber['id'] ? Subscribers::list_ids( (int) $subscriber['id'] ) : array();
		$terms    = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}
		echo '<form method="post">';
		wp_nonce_field( 'dknm_nlsg_subscriber' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="subscriber"><input type="hidden" name="id" value="' . esc_attr( (string) $subscriber['id'] ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->row_text( __( 'Email', 'dk-newsletter-for-sendgrid' ), 'email', $subscriber['email'], 'email' );
		$this->row_text( __( 'First name', 'dk-newsletter-for-sendgrid' ), 'first_name', $subscriber['first_name'] );
		$this->row_text( __( 'Last name', 'dk-newsletter-for-sendgrid' ), 'last_name', $subscriber['last_name'] );
		echo '<tr><th>' . esc_html__( 'Status', 'dk-newsletter-for-sendgrid' ) . '</th><td><select name="status">';
		$status_labels = array(
			'pending'      => __( 'Pending', 'dk-newsletter-for-sendgrid' ),
			'subscribed'   => __( 'Subscribed', 'dk-newsletter-for-sendgrid' ),
			'unsubscribed' => __( 'Unsubscribed', 'dk-newsletter-for-sendgrid' ),
		);
		foreach ( $status_labels as $status => $label ) {
			echo '<option value="' . esc_attr( $status ) . '" ' . selected( $subscriber['status'], $status, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		$reason_label = Subscribers::reason_label( (string) ( $subscriber['unsubscribe_reason'] ?? '' ) );
		if ( '' !== $reason_label ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: unsubscribe reason */
					__( 'Reason: %s', 'dk-newsletter-for-sendgrid' ),
					$reason_label
				)
			) . '</p>';
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Lists', 'dk-newsletter-for-sendgrid' ) . '</th><td>';
		foreach ( Lists::all() as $list ) {
			echo '<label style="display:block;"><input type="checkbox" name="lists[]" value="' . esc_attr( (string) $list['id'] ) . '" ' . checked( in_array( (int) $list['id'], $member, true ), true, false ) . '> ' . esc_html( $list['name'] ) . '</label>';
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Topics', 'dk-newsletter-for-sendgrid' ) . '</th><td>';
		echo '<label><input type="radio" name="all_categories" value="1" ' . checked( ! empty( $subscriber['all_categories'] ), true, false ) . '> ' . esc_html__( 'All categories', 'dk-newsletter-for-sendgrid' ) . '</label><br>';
		echo '<label><input type="radio" name="all_categories" value="0" ' . checked( empty( $subscriber['all_categories'] ), true, false ) . '> ' . esc_html__( 'Only selected categories', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'All categories, or at least one category. Saving with none selected unsubscribes this person.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<div style="margin-top:8px;columns:2;">';
		foreach ( $terms as $term ) {
			echo '<label style="display:block;"><input type="checkbox" name="categories[]" value="' . esc_attr( (string) $term->term_id ) . '" ' . checked( in_array( (int) $term->term_id, $selected, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
		}
		echo '</div></td></tr>';
		echo '</tbody></table>';
		if ( ! $subscriber['id'] ) {
			echo '<input type="hidden" name="consent" value="1">';
			echo '<p class="description">' . esc_html__( 'Adding someone here records consent from this admin action and creates a WordPress user with the subscriber role when the address is new.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		submit_button( __( 'Save subscriber', 'dk-newsletter-for-sendgrid' ) );
		echo '</form>';
	}

	/**
	 * Opens and clicks for one subscriber. Click rows include the address,
	 * including unsubscribe and preferences.
	 */
	private function subscriber_activity( $subscriber_id ) {
		$rows = Subscribers::activity( (int) $subscriber_id );
		echo '<h2>' . esc_html__( 'Activity', 'dk-newsletter-for-sendgrid' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Opens and clicks, newest first. A click shows the link, including unsubscribe and preferences. A click is also recorded as an open when the image did not load. Accepting a double opt-in confirmation is listed as Accepted, with the time and IP address.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No opens, clicks, or confirmations yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped dknm-nlsg-activity"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'dk-newsletter-for-sendgrid' ) . '</th>';
		echo '<th>' . esc_html__( 'Activity', 'dk-newsletter-for-sendgrid' ) . '</th>';
		echo '<th>' . esc_html__( 'Campaign', 'dk-newsletter-for-sendgrid' ) . '</th>';
		echo '<th>' . esc_html__( 'Link', 'dk-newsletter-for-sendgrid' ) . '</th>';
		echo '</tr></thead><tbody>';
		$names = array();
		foreach ( $rows as $row ) {
			$stamp = strtotime( (string) $row['created_at'] . ' UTC' );
			$when  = $stamp ? Time::format_stamp( $stamp ) : '';
			$type  = (string) $row['event_type'];
			if ( 'confirm' === $type ) {
				$label = __( 'Accepted', 'dk-newsletter-for-sendgrid' );
			} elseif ( 'open' === $type ) {
				$label = __( 'Open', 'dk-newsletter-for-sendgrid' );
			} elseif ( 'unsubscribe' === $type ) {
				$label = __( 'Unsubscribe', 'dk-newsletter-for-sendgrid' );
			} elseif ( 'bounce' === $type ) {
				$label = __( 'Hard bounce', 'dk-newsletter-for-sendgrid' );
			} else {
				$label = __( 'Click', 'dk-newsletter-for-sendgrid' );
			}
			$cid   = (int) $row['campaign_id'];
			if ( $cid && ! isset( $names[ $cid ] ) ) {
				$campaign      = Campaigns::get( $cid );
				$names[ $cid ] = $campaign ? Tracking::name( $campaign ) : (string) $cid;
			}
			$url = (string) ( $row['url'] ?? '' );
			echo '<tr>';
			echo '<td>' . esc_html( $when ) . '</td>';
			echo '<td>' . esc_html( $label ) . '</td>';
			echo '<td>' . esc_html( $cid && isset( $names[ $cid ] ) ? $names[ $cid ] : '—' ) . '</td>';
			echo '<td>';
			if ( 'confirm' === $type ) {
				$ip = (string) ( $row['ip'] ?? '' );
				echo '' !== $ip ? esc_html( $ip ) : '—';
			} elseif ( 'bounce' === $type ) {
				echo '' !== $url ? esc_html( $url ) : '—';
			} elseif ( '' !== $url ) {
				echo '<a href="' . esc_url( $url ) . '" title="' . esc_attr( $url ) . '">' . esc_html( $url ) . '</a>';
			} elseif ( 'unsubscribe' === $type ) {
				echo esc_html__( 'Unsubscribe', 'dk-newsletter-for-sendgrid' );
			} else {
				echo '—';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Reasons a commercial or any message cannot be sent or scheduled.
	 *
	 * @return array<int,string> HTML fragments safe for a notice.
	 */
	private function delivery_blockers( $email_type, $subject ) {
		$items = array();
		if ( '' === trim( wp_strip_all_tags( (string) $subject ) ) ) {
			$items[] = esc_html__( 'Add a subject before sending or scheduling.', 'dk-newsletter-for-sendgrid' );
		}
		if ( ! Settings::sending_enabled() ) {
			$items[] = sprintf(
				/* translators: %s: link to the Enable sending setting */
				esc_html__( '%s is turned off.', 'dk-newsletter-for-sendgrid' ),
				$this->settings_link( 'sending_enabled', __( 'Sending', 'dk-newsletter-for-sendgrid' ) )
			);
		}
		if ( '' === trim( (string) Settings::get()['api_key'] ) ) {
			$items[] = sprintf(
				/* translators: %s: link to the API key setting */
				esc_html__( 'Add a SendGrid %s.', 'dk-newsletter-for-sendgrid' ),
				$this->settings_link( 'api_key', __( 'API key', 'dk-newsletter-for-sendgrid' ) )
			);
		}
		if ( Types::is_commercial( $email_type ) ) {
			if ( ! Settings::address_ready() ) {
				$items[] = sprintf(
					/* translators: 1: company name setting link, 2: postal address setting link */
					esc_html__( 'Add a %1$s and %2$s. CAN-SPAM requires both before a marketing message is sent or scheduled.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'company_name', __( 'company name', 'dk-newsletter-for-sendgrid' ) ),
					$this->settings_link( 'address', __( 'postal address', 'dk-newsletter-for-sendgrid' ) )
				);
			}
			if ( ! Settings::preferences_ready() ) {
				$items[] = esc_html__( 'Publish the preferences page before a marketing message is sent or scheduled.', 'dk-newsletter-for-sendgrid' );
			}
			if ( ! Settings::privacy_policy_ready() ) {
				$items[] = sprintf(
					/* translators: %s: privacy policy URL setting link */
					esc_html__( 'Add a %s before a marketing message is sent or scheduled.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'privacy_policy_url', __( 'privacy policy URL', 'dk-newsletter-for-sendgrid' ) )
				);
			}
		}
		return $items;
	}

	/**
	 * Checklist rows for the campaign schedule control.
	 *
	 * @param string $email_type Campaign email type.
	 */
	private function delivery_check_items( $email_type ) {
		$ok = '<span class="dashicons dashicons-yes" aria-hidden="true"></span> ';
		$no = '<span class="dashicons dashicons-no" aria-hidden="true"></span> ';
		$sending = Settings::sending_enabled();
		echo '<li class="dknm-nlsg-check ' . ( $sending ? 'is-ok' : 'is-bad' ) . '">' . ( $sending ? $ok : $no ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $sending
			? esc_html__( 'Sending is on.', 'dk-newsletter-for-sendgrid' )
			: wp_kses(
				sprintf(
					/* translators: %s: link to the Enable sending setting */
					__( '%s is turned off.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'sending_enabled', __( 'Sending', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			);
		echo '</li>';
		$key = '' !== trim( (string) Settings::get()['api_key'] );
		echo '<li class="dknm-nlsg-check ' . ( $key ? 'is-ok' : 'is-bad' ) . '">' . ( $key ? $ok : $no ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $key
			? esc_html__( 'API key is saved.', 'dk-newsletter-for-sendgrid' )
			: wp_kses(
				sprintf(
					/* translators: %s: link to the API key setting */
					__( 'Add a SendGrid %s.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'api_key', __( 'API key', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			);
		echo '</li>';
		$commercial = Types::is_commercial( $email_type );
		$address = Settings::address_ready();
		echo '<li class="dknm-nlsg-check dknm-nlsg-commercial-check ' . ( $address ? 'is-ok' : 'is-bad' ) . '"' . ( $commercial ? '' : ' hidden' ) . '>' . ( $address ? $ok : $no ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $address
			? esc_html__( 'Company name and postal address are saved.', 'dk-newsletter-for-sendgrid' )
			: wp_kses(
				sprintf(
					/* translators: 1: company name setting link, 2: postal address setting link */
					__( 'Add a %1$s and %2$s.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'company_name', __( 'company name', 'dk-newsletter-for-sendgrid' ) ),
					$this->settings_link( 'address', __( 'postal address', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			);
		echo '</li>';
		$prefs = Settings::preferences_ready();
		echo '<li class="dknm-nlsg-check dknm-nlsg-commercial-check ' . ( $prefs ? 'is-ok' : 'is-bad' ) . '"' . ( $commercial ? '' : ' hidden' ) . '>' . ( $prefs ? $ok : $no ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $prefs
			? esc_html__( 'Preferences page is published.', 'dk-newsletter-for-sendgrid' )
			: esc_html__( 'Publish the preferences page.', 'dk-newsletter-for-sendgrid' );
		echo '</li>';
		$privacy = Settings::privacy_policy_ready();
		echo '<li class="dknm-nlsg-check dknm-nlsg-commercial-check ' . ( $privacy ? 'is-ok' : 'is-bad' ) . '"' . ( $commercial ? '' : ' hidden' ) . '>' . ( $privacy ? $ok : $no ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $privacy
			? esc_html__( 'Privacy policy URL is saved.', 'dk-newsletter-for-sendgrid' )
			: wp_kses(
				sprintf(
					/* translators: %s: privacy policy URL setting link */
					__( 'Add a %s.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'privacy_policy_url', __( 'privacy policy URL', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			);
		echo '</li>';
	}

	/**
	 * Email document fields. The block editor moves this node into the sidebar.
	 *
	 * @param array<string,mixed> $template
	 */
	private function template_document_fields( $template, $email_type ) {
		echo '<div id="dknm-nlsg-document-fields" class="dknm-nlsg-document-fields">';
		$this->side_field( __( 'Name', 'dk-newsletter-for-sendgrid' ), 'name', (string) $template['name'] );
		$email_status = Templates::is_published( $template ) && ! empty( $template['id'] ) ? 'published' : 'draft';
		if ( empty( $template['id'] ) ) {
			$email_status = 'draft';
		} elseif ( isset( $template['status'] ) && 'published' === $template['status'] ) {
			$email_status = 'published';
		} elseif ( isset( $template['status'] ) ) {
			$email_status = 'draft';
		}
		echo '<label for="dknm-nlsg-email-status">' . esc_html__( 'Status', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select id="dknm-nlsg-email-status" name="status">';
		echo '<option value="draft" ' . selected( $email_status, 'draft', false ) . '>' . esc_html__( 'Draft', 'dk-newsletter-for-sendgrid' ) . '</option>';
		echo '<option value="published" ' . selected( $email_status, 'published', false ) . '>' . esc_html__( 'Published', 'dk-newsletter-for-sendgrid' ) . '</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Published means this email is approved for a campaign or a test. Publishing does not send it. A draft cannot be selected or tested. One-time or recurring is set on the campaign.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		$this->side_field( __( 'Subject', 'dk-newsletter-for-sendgrid' ), 'subject', (string) $template['subject'] );
		$this->side_field( __( 'Preheader', 'dk-newsletter-for-sendgrid' ), 'preheader', (string) ( $template['preheader'] ?? '' ) );
		echo '<label for="dknm-nlsg-template-type">' . esc_html__( 'Email type', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select id="dknm-nlsg-template-type" name="email_type">';
		foreach ( array( 'transactional', 'marketing' ) as $key ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $email_type, $key, false ) . '>' . esc_html( Types::label( $key ) ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Marketing adds the postal address, an unsubscribe link, a preferences link, and the privacy policy link. Transactional leaves those off.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<div id="dknm-nlsg-system-key-field">';
		echo '<label for="dknm-nlsg-system-key">' . esc_html__( 'System key', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select id="dknm-nlsg-system-key" name="system_key">';
		echo '<option value="">' . esc_html__( 'None', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( array( 'generic', 'confirm', 'new_user', 'password_reset', 'comment_moderation' ) as $key ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $template['system_key'], $key, false ) . '>' . esc_html( $key ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Transactional only. The confirm key is the double opt-in email. WordPress email uses the transactional email selected in Settings.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Tags: {first_name} {last_name} {email} {site_name} {date} {date_long} {week} {unsubscribe_url} {preferences_url} {confirm_url}. Use the URL tags as a link address. Each reader gets their own page. Shortcodes in the content are rendered first, then these tags are filled in. Images stay PNG, GIF, or JPEG.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		$theme = Email_Blocks::theme_from_template( $template );
		echo '<label for="dknm-nlsg-email-font">' . esc_html__( 'Font', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select id="dknm-nlsg-email-font" name="email_font">';
		foreach ( array(
			'sans'    => __( 'Arial, Helvetica', 'dk-newsletter-for-sendgrid' ),
			'serif'   => __( 'Georgia, Times New Roman', 'dk-newsletter-for-sendgrid' ),
			'verdana' => __( 'Verdana', 'dk-newsletter-for-sendgrid' ),
		) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $theme['font'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<label for="dknm-nlsg-email-text">' . esc_html__( 'Text color', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<input id="dknm-nlsg-email-text" type="color" name="email_text" value="' . esc_attr( $theme['text'] ) . '">';
		echo '<label for="dknm-nlsg-email-link">' . esc_html__( 'Link color', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<input id="dknm-nlsg-email-link" type="color" name="email_link" value="' . esc_attr( $theme['link'] ) . '">';
		echo '<label for="dknm-nlsg-email-background">' . esc_html__( 'Background', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<input id="dknm-nlsg-email-background" type="color" name="email_background" value="' . esc_attr( $theme['background'] ) . '">';
		echo '<label for="dknm-nlsg-email-width">' . esc_html__( 'Width', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select id="dknm-nlsg-email-width" name="email_width">';
		echo '<option value="600" ' . selected( (int) $theme['width'], 600, false ) . '>600</option>';
		echo '<option value="660" ' . selected( (int) $theme['width'], 660, false ) . '>660</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'These are written as inline styles. Email clients use this font stack. They do not load a web font.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<p class="dknm-nlsg-fallback-save">';
		submit_button( __( 'Save email', 'dk-newsletter-for-sendgrid' ), 'primary', 'submit', false );
		echo '</p>';
		echo '</div>';
	}

	private function side_field( $label, $name, $value ) {
		$id = 'dknm-nlsg-' . $name;
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input id="' . esc_attr( $id ) . '" type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}

	private function template_form( $template ) {
		$new_type = 'marketing';
		if ( ! $template && isset( $_GET['email_type'] ) && 'transactional' === sanitize_key( wp_unslash( $_GET['email_type'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$new_type = 'transactional';
		}
		$template = $template ? $template : array(
			'id'         => 0,
			'name'       => '',
			'email_type' => $new_type,
			'kind'       => 'transactional' === $new_type ? 'system' : 'campaign',
			'system_key' => '',
			'subject'    => '',
			'preheader'  => '',
			'status'     => 'draft',
			'body'       => Email_Blocks::markup( $new_type ),
		);
		$email_type = Types::from_template( $template );
		if ( 'newsletter' === $email_type ) {
			$email_type = 'marketing';
		}
		echo '<h1 class="screen-reader-text">' . esc_html( $template['id'] ? __( 'Edit email', 'dk-newsletter-for-sendgrid' ) : __( 'Add email', 'dk-newsletter-for-sendgrid' ) ) . '</h1>';
		echo '<form method="post" class="dknm-nlsg-email-form">';
		wp_nonce_field( 'dknm_nlsg_template' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="template"><input type="hidden" name="id" value="' . esc_attr( (string) $template['id'] ) . '">';
		echo '<textarea id="dknm-nlsg-body-field" name="body" style="display:none;">' . esc_textarea( (string) $template['body'] ) . '</textarea>';
		echo '<div id="dknm-nlsg-document-park">';
		$this->template_document_fields( $template, $email_type );
		echo '</div>';
		if ( $template['id'] ) {
			$preview_url = admin_url( 'admin.php?page=dknm-nlsg-emails&action=preview&id=' . (int) $template['id'] );
			echo '<p class="dknm-nlsg-preview-fallback"><a class="button button-primary" href="' . esc_url( $preview_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		}
		echo '<div id="dknm-nlsg-block-editor"></div>';
		echo '</form>';
	}

	/**
	 * Full-height preview. The iframe uses the saved email. The sidebar persona does not create a subscriber.
	 *
	 * @param array<string,mixed> $template
	 */
	private function template_preview_screen( array $template ) {
		$persona = $this->default_persona();
		$type    = Types::from_template( $template );
		if ( 'newsletter' === $type ) {
			$type = 'marketing';
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}
		echo '<h1 class="screen-reader-text">' . esc_html__( 'Preview email', 'dk-newsletter-for-sendgrid' ) . '</h1>';
		echo '<div class="dknm-nlsg-preview-layout">';
		echo '<iframe name="dknm-nlsg-preview-frame" id="dknm-nlsg-preview-frame" title="' . esc_attr__( 'Email preview', 'dk-newsletter-for-sendgrid' ) . '" srcdoc="&lt;!DOCTYPE html&gt;&lt;html&gt;&lt;head&gt;&lt;meta name=&quot;color-scheme&quot; content=&quot;light&quot;&gt;&lt;/head&gt;&lt;body style=&quot;margin:0;background:#fff&quot;&gt;&lt;/body&gt;&lt;/html&gt;"></iframe>';
		echo '<aside class="dknm-nlsg-preview-side">';
		echo '<div class="dknm-nlsg-scheme" role="group" aria-label="' . esc_attr__( 'Appearance', 'dk-newsletter-for-sendgrid' ) . '">';
		echo '<button type="button" class="dknm-nlsg-scheme-choice is-current" data-scheme="light" aria-pressed="true">' . esc_html__( 'Light', 'dk-newsletter-for-sendgrid' ) . '</button>';
		echo '<button type="button" class="dknm-nlsg-scheme-choice" data-scheme="dark" aria-pressed="false">' . esc_html__( 'Dark', 'dk-newsletter-for-sendgrid' ) . '</button>';
		echo '</div>';
		echo '<p class="dknm-nlsg-preview-kicker">' . esc_html__( 'Preview', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<h2>' . esc_html( (string) $template['name'] ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'This is the saved email. The name, address, and categories are filled into it as you edit them. Nothing is saved, and no subscriber is created.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '<form id="dknm-nlsg-preview-form" class="dknm-nlsg-preview-fields" method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" target="dknm-nlsg-preview-frame">';
		echo '<input type="hidden" name="action" value="dknm_nlsg_preview">';
		wp_nonce_field( 'dknm_nlsg_preview' );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( (string) $template['id'] ) . '">';
		echo '<input type="hidden" name="color_scheme" id="dknm-nlsg-color-scheme" value="light">';
		echo '<label for="dknm-nlsg-preview-name">' . esc_html__( 'Name', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<input type="text" name="preview_name" id="dknm-nlsg-preview-name" value="' . esc_attr( $persona['name'] ) . '">';
		echo '<label for="dknm-nlsg-preview-email">' . esc_html__( 'Email', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<input type="email" name="preview_email" id="dknm-nlsg-preview-email" value="' . esc_attr( $persona['email'] ) . '">';
		echo '<label class="dknm-nlsg-preview-all"><input type="checkbox" name="all_categories" id="dknm-nlsg-preview-all" value="1" checked> ' . esc_html__( 'All categories', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<label for="dknm-nlsg-preview-categories">' . esc_html__( 'Categories', 'dk-newsletter-for-sendgrid' ) . '</label>';
		echo '<select name="preview_categories[]" id="dknm-nlsg-preview-categories" multiple size="6">';
		foreach ( $terms as $term ) {
			echo '<option value="' . esc_attr( (string) $term->term_id ) . '">' . esc_html( $term->name ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Leave All categories checked, or clear it and choose topics. A digest with no matching post is not sent.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		echo '</form>';
		$this->preview_send_form( $template, $persona, $type );
		echo '</aside></div>';
	}

	/**
	 * Send the saved email to the sidebar address. Disabled while a delivery check fails.
	 *
	 * @param array<string,mixed> $template
	 * @param array{name:string,email:string} $persona
	 * @param string $type
	 */
	private function preview_send_form( array $template, array $persona, $type ) {
		$subject_ok = '' !== trim( wp_strip_all_tags( (string) $template['subject'] ) );
		$published  = Templates::is_published( $template );
		$sending    = Settings::sending_enabled();
		$key        = '' !== trim( (string) Settings::get()['api_key'] );
		$commercial = Types::is_commercial( $type );
		$address    = Settings::address_ready();
		$prefs      = Settings::preferences_ready();
		$privacy    = Settings::privacy_policy_ready();
		$email_ok   = (bool) is_email( $persona['email'] );
		$blocked    = ! $published || ! $subject_ok || ! $sending || ! $key || ! $email_ok || ( $commercial && ( ! $address || ! $prefs || ! $privacy ) );

		echo '<ul id="dknm-nlsg-preview-checks" class="dknm-nlsg-checks">';
		$this->check_item( $published, $published ? esc_html__( 'Email is approved for sending.', 'dk-newsletter-for-sendgrid' ) : esc_html__( 'A draft is not approved. Publish the email before a test can use it. Publishing does not send it.', 'dk-newsletter-for-sendgrid' ) );
		$this->check_item( $subject_ok, esc_html__( 'Subject is set.', 'dk-newsletter-for-sendgrid' ) );
		$this->check_item( true, esc_html__( 'The saved email is what this preview shows.', 'dk-newsletter-for-sendgrid' ) );
		$this->check_item(
			$sending,
			$sending
				? esc_html__( 'Sending is on.', 'dk-newsletter-for-sendgrid' )
				: wp_kses(
					sprintf(
						/* translators: %s: link to the Enable sending setting */
						__( '%s is turned off.', 'dk-newsletter-for-sendgrid' ),
						$this->settings_link( 'sending_enabled', __( 'Sending', 'dk-newsletter-for-sendgrid' ) )
					),
					array( 'a' => array( 'href' => true ) )
				)
		);
		$this->check_item(
			$key,
			$key
				? esc_html__( 'API key is saved.', 'dk-newsletter-for-sendgrid' )
				: wp_kses(
					sprintf(
						/* translators: %s: link to the API key setting */
						__( 'Add a SendGrid %s.', 'dk-newsletter-for-sendgrid' ),
						$this->settings_link( 'api_key', __( 'API key', 'dk-newsletter-for-sendgrid' ) )
					),
					array( 'a' => array( 'href' => true ) )
				)
		);
		if ( $commercial ) {
			$this->check_item(
				$address,
				$address
					? esc_html__( 'Company name and postal address are saved.', 'dk-newsletter-for-sendgrid' )
					: wp_kses(
						sprintf(
							/* translators: 1: company name setting link, 2: postal address setting link */
							__( 'Add a %1$s and %2$s.', 'dk-newsletter-for-sendgrid' ),
							$this->settings_link( 'company_name', __( 'company name', 'dk-newsletter-for-sendgrid' ) ),
							$this->settings_link( 'address', __( 'postal address', 'dk-newsletter-for-sendgrid' ) )
						),
						array( 'a' => array( 'href' => true ) )
					)
			);
			$this->check_item(
				$prefs,
				$prefs
					? esc_html__( 'Preferences page is published.', 'dk-newsletter-for-sendgrid' )
					: esc_html__( 'Publish the preferences page.', 'dk-newsletter-for-sendgrid' )
			);
			$this->check_item(
				$privacy,
				$privacy
					? esc_html__( 'Privacy policy URL is saved.', 'dk-newsletter-for-sendgrid' )
					: wp_kses(
						sprintf(
							/* translators: %s: privacy policy URL setting link */
							__( 'Add a %s.', 'dk-newsletter-for-sendgrid' ),
							$this->settings_link( 'privacy_policy_url', __( 'privacy policy URL', 'dk-newsletter-for-sendgrid' ) )
						),
						array( 'a' => array( 'href' => true ) )
					)
			);
		}
		$this->check_item(
			$email_ok,
			'<span class="dknm-nlsg-check-text">' . esc_html__( 'Test address is valid.', 'dk-newsletter-for-sendgrid' ) . '</span>',
			'test-address'
		);
		echo '</ul>';
		echo '<form method="post" id="dknm-nlsg-test-form">';
		wp_nonce_field( 'dknm_nlsg_send_test' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="send_test">';
		echo '<input type="hidden" name="dknm_nlsg_return" value="preview">';
		echo '<input type="hidden" name="test_context" value="template">';
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $template['id'] ) . '">';
		echo '<input type="hidden" name="preview_name" id="dknm-nlsg-test-name" value="' . esc_attr( $persona['name'] ) . '">';
		echo '<input type="hidden" name="preview_email" id="dknm-nlsg-test-email" value="' . esc_attr( $persona['email'] ) . '">';
		echo '<input type="hidden" name="all_categories" id="dknm-nlsg-test-all" value="1">';
		echo '<input type="hidden" name="test_email" id="dknm-nlsg-test-recipient" value="' . esc_attr( $persona['email'] ) . '">';
		echo '<div id="dknm-nlsg-test-categories"></div>';
		echo '<button type="submit" class="button button-primary dknm-nlsg-preview-send" id="dknm-nlsg-preview-send"' . ( $blocked ? ' disabled' : '' ) . '>' . esc_html__( 'Send', 'dk-newsletter-for-sendgrid' ) . '</button>';
		echo '</form>';
	}

	/**
	 * @param bool   $ok
	 * @param string $content Already escaped HTML.
	 * @param string $key
	 */
	private function check_item( $ok, $content, $key = '' ) {
		echo '<li class="dknm-nlsg-check ' . ( $ok ? 'is-ok' : 'is-bad' ) . '"' . ( '' !== $key ? ' data-dknm-nlsg-check="' . esc_attr( $key ) . '" data-ok="' . esc_attr__( 'Test address is valid.', 'dk-newsletter-for-sendgrid' ) . '" data-bad="' . esc_attr__( 'Enter a valid email address.', 'dk-newsletter-for-sendgrid' ) . '"' : '' ) . '>';
		echo '<span class="dashicons ' . esc_attr( $ok ? 'dashicons-yes' : 'dashicons-no' ) . '" aria-hidden="true"></span> ';
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</li>';
	}

	private function editor_tabs() {
		echo '<nav class="nav-tab-wrapper dknm-nlsg-editor-tabs">';
		echo '<a href="#dknm-nlsg-panel-edit" class="nav-tab nav-tab-active" data-dknm-nlsg-tab="edit">' . esc_html__( 'Edit', 'dk-newsletter-for-sendgrid' ) . '</a>';
		echo '<a href="#dknm-nlsg-panel-preview" class="nav-tab" data-dknm-nlsg-tab="preview">' . esc_html__( 'Preview', 'dk-newsletter-for-sendgrid' ) . '</a>';
		echo '</nav>';
	}

	private function preview_box( $context ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}
		echo '<form id="dknm-nlsg-preview-form" class="dknm-nlsg-preview-grid" method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" target="dknm-nlsg-preview-frame">';
		echo '<input type="hidden" name="action" value="dknm_nlsg_preview">';
		wp_nonce_field( 'dknm_nlsg_preview' );
		echo '<input type="hidden" name="' . esc_attr( 'template' === $context ? 'template_id' : 'campaign_id' ) . '" value="' . esc_attr( (string) $this->requested_id() ) . '">';
		if ( 'template' === $context ) {
			echo '<input type="hidden" name="body" id="dknm-nlsg-preview-body" value="">';
		}
		$persona = $this->default_persona();
		echo '<p><label>' . esc_html__( 'Name', 'dk-newsletter-for-sendgrid' ) . ' <input type="text" name="preview_name" id="dknm-nlsg-preview-name" value="' . esc_attr( $persona['name'] ) . '"></label>';
		echo ' <label>' . esc_html__( 'Email', 'dk-newsletter-for-sendgrid' ) . ' <input type="email" name="preview_email" id="dknm-nlsg-preview-email" value="' . esc_attr( $persona['email'] ) . '"></label></p>';
		echo '<p><label><input type="checkbox" name="all_categories" id="dknm-nlsg-preview-all" value="1" checked> ' . esc_html__( 'All categories', 'dk-newsletter-for-sendgrid' ) . '</label></p>';
		echo '<select name="preview_categories[]" id="dknm-nlsg-preview-categories" multiple size="8">';
		foreach ( $terms as $term ) {
			echo '<option value="' . esc_attr( (string) $term->term_id ) . '">' . esc_html( $term->name ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Leave All categories checked, or clear it and choose topics. A newsletter with no matching post is not sent to that person. Preview does not send.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		submit_button( __( 'Preview', 'dk-newsletter-for-sendgrid' ), 'secondary', 'preview', false );
		echo '</form>';
		echo '<iframe name="dknm-nlsg-preview-frame" id="dknm-nlsg-preview-frame" title="' . esc_attr__( 'Email preview', 'dk-newsletter-for-sendgrid' ) . '" style="width:100%;min-height:720px;border:1px solid #c3c4c7;background:#eef2f7;"></iframe>';
	}

	private function test_form( $context, $id ) {
		echo '<h2>' . esc_html__( 'Send test', 'dk-newsletter-for-sendgrid' ) . '</h2>';
		if ( ! Settings::sending_enabled() ) {
			echo '<p>' . wp_kses(
				sprintf(
					/* translators: %s: link to the Enable sending setting */
					__( 'Tests stay off while %s.', 'dk-newsletter-for-sendgrid' ),
					$this->settings_link( 'sending_enabled', __( 'sending is turned off', 'dk-newsletter-for-sendgrid' ) )
				),
				array( 'a' => array( 'href' => true ) )
			) . '</p>';
			return;
		}
		$user    = wp_get_current_user();
		$saved   = sanitize_email( (string) Settings::get()['test_email'] );
		$send_to = is_email( $saved ) ? $saved : $user->user_email;
		echo '<form method="post" id="dknm-nlsg-test-form">';
		wp_nonce_field( 'dknm_nlsg_send_test' );
		echo '<input type="hidden" name="dknm_nlsg_form" value="send_test">';
		echo '<input type="hidden" name="test_context" value="' . esc_attr( $context ) . '">';
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		echo '<input type="hidden" name="preview_name" id="dknm-nlsg-test-name" value="">';
		echo '<input type="hidden" name="preview_email" id="dknm-nlsg-test-email" value="">';
		echo '<input type="hidden" name="all_categories" id="dknm-nlsg-test-all" value="">';
		echo '<div id="dknm-nlsg-test-categories"></div>';
		echo '<table class="form-table"><tbody>';
		$this->row_text( __( 'Send to', 'dk-newsletter-for-sendgrid' ), 'test_email', $send_to, 'email', __( 'One address. The message is rendered with the name, email, and categories in Preview, then addressed to this inbox.', 'dk-newsletter-for-sendgrid' ) );
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'A newsletter uses those topics. If none of them have a post in the digest window, the test is not sent.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		submit_button( __( 'Send test', 'dk-newsletter-for-sendgrid' ), 'secondary' );
		echo '</form>';
	}


	/**
	 * Integer posted by a verified admin form.
	 *
	 * @param string $key     Post field name.
	 * @param int    $default Fallback when the field is absent.
	 */
	private static function posted_int( $key, $default = 0 ) {
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only from admin form handlers after check_admin_referer().
			return (int) $default;
		}
		return absint( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only from admin form handlers after check_admin_referer().
	}

	private function save_settings() {
		check_admin_referer( 'dknm_nlsg_settings' );
		$posted = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		$remove = ! empty( $_POST['remove_api_key'] );
		if ( Settings::api_key_from_constant() !== '' ) {
			$key = '';
		} elseif ( $remove ) {
			$key = '';
		} elseif ( '' !== $posted ) {
			$valid = Mailer::check_key( $posted );
			if ( is_wp_error( $valid ) ) {
				self::flash( 'error', $valid->get_error_message() );
				$this->redirect( 'dknm-nlsg-settings', array( 'updated' => '' ) );
			}
			$key = $posted;
		} else {
			$key = Settings::api_key();
		}
		$route     = empty( $_POST['route_system_mail'] ) ? 0 : 1;
		$before    = Settings::get();
		$reminders = empty( $_POST['confirm_reminders'] ) ? 0 : 1;
		$email_id  = self::posted_int( 'system_email_id' );
		if ( $route && ! Settings::system_email_id_ok( $email_id ) ) {
			self::flash( 'error', __( 'Choose a published transactional email for WordPress mail, or create one and publish it.', 'dk-newsletter-for-sendgrid' ) );
			$this->redirect( 'dknm-nlsg-settings', array( 'updated' => '' ) );
		}
		Settings::update(
			array(
				'api_key'           => $key,
				'sending_enabled'   => empty( $_POST['sending_enabled'] ) ? 0 : 1,
				'route_system_mail' => $route,
				'system_email_id'   => Settings::system_email_id_ok( $email_id ) ? $email_id : 0,
				'from_name'         => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) ),
				'from_email'        => sanitize_email( wp_unslash( $_POST['from_email'] ?? '' ) ),
				'reply_to'          => sanitize_email( wp_unslash( $_POST['reply_to'] ?? '' ) ),
				'company_name'      => sanitize_text_field( wp_unslash( $_POST['company_name'] ?? '' ) ),
				'address'            => sanitize_textarea_field( wp_unslash( $_POST['address'] ?? '' ) ),
				'privacy_policy_url' => Settings::clean_url( sanitize_text_field( wp_unslash( $_POST['privacy_policy_url'] ?? '' ) ) ),
				'double_opt_in'     => empty( $_POST['double_opt_in'] ) ? 0 : 1,
				'confirm_reminders' => $reminders,
				'confirm_reminder_days' => min( 30, max( 1, self::posted_int( 'confirm_reminder_days', 3 ) ) ),
				'confirm_reminders_since' => $reminders ? ( (int) $before['confirm_reminders_since'] > 0 && ! empty( $before['confirm_reminders'] ) ? (int) $before['confirm_reminders_since'] : time() ) : 0,
				'suppress_hard_bounces' => empty( $_POST['suppress_hard_bounces'] ) ? 0 : 1,
				'digest_days'       => max( 1, self::posted_int( 'digest_days', 7 ) ),
				'default_list_id'   => self::posted_int( 'default_list_id' ),
				'test_name'         => sanitize_text_field( wp_unslash( $_POST['test_name'] ?? '' ) ),
				'test_email'        => sanitize_email( wp_unslash( $_POST['test_email'] ?? '' ) ),
			)
		);
		if ( isset( $_POST['dknm_nlsg_message'] ) ) {
			$posted_messages = wp_unslash( $_POST['dknm_nlsg_message'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each subject and body is sanitized in the loop below.
			$clean_messages  = array();
			if ( is_array( $posted_messages ) ) {
				foreach ( $posted_messages as $message_key => $fields ) {
					$fields = is_array( $fields ) ? $fields : array();
					$clean_messages[ sanitize_key( (string) $message_key ) ] = array(
						'subject' => isset( $fields['subject'] ) ? sanitize_text_field( (string) $fields['subject'] ) : '',
						'body'    => isset( $fields['body'] ) ? sanitize_textarea_field( (string) $fields['body'] ) : '',
					);
				}
			}
			Messages::save( $clean_messages );
		}
		$this->redirect( 'dknm-nlsg-settings' );
	}

	private function save_list() {
		check_admin_referer( 'dknm_nlsg_list' );
		$result = Lists::save(
			array(
				'name'        => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
				'slug'        => sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) ),
				'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			),
			self::posted_int( 'id' )
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		$this->redirect( 'dknm-nlsg-lists', array( 'action' => 'edit', 'id' => $result, 'updated' => 'saved' ) );
	}

	private function save_subscriber() {
		check_admin_referer( 'dknm_nlsg_subscriber' );
		$id = self::posted_int( 'id' );
		$data = array(
			'email'             => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'first_name'        => sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) ),
			'last_name'         => sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) ),
			'status'            => sanitize_key( wp_unslash( $_POST['status'] ?? 'subscribed' ) ),
			'honor_status'      => 1,
			'consent'           => $id ? 0 : 1,
			'allow_resubscribe' => true,
		);
		if ( $id ) {
			$existing = Subscribers::get( $id );
			if ( ! $existing ) {
				wp_die( esc_html__( 'That subscriber no longer exists.', 'dk-newsletter-for-sendgrid' ) );
			}
			$data['email'] = $existing['email'];
			$result        = $id;
			DB::update(
				Installer::table( 'subscribers' ),
				array(
					'first_name' => sanitize_text_field( $data['first_name'] ),
					'last_name'  => sanitize_text_field( $data['last_name'] ),
					'updated_at' => current_time( 'mysql', true ),
				),
				array( 'id' => $id )
			);
			$reason = 'admin';
			if ( 'hard_bounce' === (string) ( $existing['unsubscribe_reason'] ?? '' ) && 'unsubscribed' === $data['status'] ) {
				$reason = 'hard_bounce';
			}
			Subscribers::set_status( $id, $data['status'], 0, '', $reason );
		} else {
			$result = Subscribers::subscribe( $data );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ) );
			}
		}
		$lists = isset( $_POST['lists'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['lists'] ) ) : array();
		Subscribers::set_lists( (int) $result, $lists );
		$all  = isset( $_POST['all_categories'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['all_categories'] ) );
		$cats = isset( $_POST['categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['categories'] ) ) : array();
		Subscribers::set_preferences( (int) $result, $all, $cats );
		$this->redirect( 'dknm-nlsg-subscribers', array( 'action' => 'edit', 'id' => $result, 'updated' => 'saved' ) );
	}

	private function save_campaign() {
		check_admin_referer( 'dknm_nlsg_campaign' );
		$id          = self::posted_int( 'id' );
		$existing    = $id ? Campaigns::get( $id ) : null;
		if ( $existing && Campaigns::locked( $existing ) ) {
			self::flash( 'warning', __( 'This campaign has been sent and cannot be edited.', 'dk-newsletter-for-sendgrid' ) );
			$this->redirect( 'dknm-nlsg-campaigns', array( 'action' => 'edit', 'id' => $id, 'updated' => '' ) );
		}
		$mode        = sanitize_key( wp_unslash( $_POST['send_mode'] ?? 'draft' ) );
		if ( ! in_array( $mode, array( 'draft', 'now', 'scheduled', 'recurring', 'paused' ), true ) ) {
			$mode = 'draft';
		}
		$template_id = self::posted_int( 'template_id' );
		$email       = $template_id ? Templates::get( $template_id ) : null;
		$email_type  = 'marketing';
		$subject     = '';
		$preheader   = '';
		if ( $email ) {
			$email_type = Types::template_is_digest( $email ) ? 'newsletter' : Types::from_template( $email );
			$subject    = (string) $email['subject'];
			$preheader  = (string) ( $email['preheader'] ?? '' );
		} elseif ( $existing ) {
			$email_type = Types::from_campaign( $existing );
			$subject    = (string) $existing['subject'];
			$preheader  = (string) ( $existing['preheader'] ?? '' );
		}
		$status = 'draft';
		$type   = $existing ? (string) $existing['type'] : 'one_off';
		if ( 'now' === $mode ) {
			$status = 'queued';
			$type   = 'one_off';
		} elseif ( 'scheduled' === $mode ) {
			$status = 'scheduled';
			$type   = 'one_off';
		} elseif ( 'recurring' === $mode ) {
			$status = 'scheduled';
			$type   = 'recurring';
		} elseif ( 'paused' === $mode ) {
			$status = 'paused';
		}
		$send_at = sanitize_text_field( wp_unslash( $_POST['send_at'] ?? '' ) );
		if ( 'now' === $mode ) {
			$send_at = wp_date( 'Y-m-d\TH:i' );
		}
		if ( 'draft' !== $mode && 'paused' !== $mode ) {
			$blockers = array();
			if ( ! $email || ! Templates::is_published( $email ) ) {
				$blockers[] = esc_html__( 'Select a published email. A draft is not approved, and publishing does not send it.', 'dk-newsletter-for-sendgrid' );
			}
			if ( 'scheduled' === $mode && '' === trim( (string) $send_at ) ) {
				$blockers[] = esc_html__( 'Choose a send time.', 'dk-newsletter-for-sendgrid' );
			}
			$blockers = array_merge( $blockers, $this->delivery_blockers( $email_type, $subject ) );
			if ( $blockers ) {
				self::flash( 'error', implode( ' ', $blockers ) );
				$this->redirect(
					'dknm-nlsg-campaigns',
					$id ? array(
					'action'  => 'edit',
					'id'      => $id,
					'updated' => '',
				) : array(
					'action'  => 'new',
					'updated' => '',
				)
				);
			}
		}
		$result = Campaigns::save(
			array(
				'name'         => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
				'subject'      => $subject,
				'preheader'    => $preheader,
				'utm_source'   => sanitize_text_field( wp_unslash( $_POST['utm_source'] ?? '' ) ),
				'utm_medium'   => sanitize_text_field( wp_unslash( $_POST['utm_medium'] ?? '' ) ),
				'utm_campaign' => sanitize_text_field( wp_unslash( $_POST['utm_campaign'] ?? '' ) ),
				'utm_content'  => sanitize_text_field( wp_unslash( $_POST['utm_content'] ?? '' ) ),
				'type'         => $type,
				'email_type'   => $email_type,
				'template_id'  => $template_id,
				'list_id'      => self::posted_int( 'list_id' ),
				'status'       => $status,
				'recurrence'   => sanitize_key( wp_unslash( $_POST['recurrence'] ?? '' ) ),
				'day_of'       => self::posted_int( 'day_of', 1 ),
				'send_time'    => sanitize_text_field( wp_unslash( $_POST['send_time'] ?? '' ) ),
				'send_at'      => $send_at,
			),
			$id
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		$this->redirect( 'dknm-nlsg-campaigns', array( 'action' => 'edit', 'id' => $result, 'updated' => 'saved' ) );
	}

	private function save_template() {
		check_admin_referer( 'dknm_nlsg_template' );
		$result = Templates::save(
			array(
				'name'       => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
				'email_type' => sanitize_key( wp_unslash( $_POST['email_type'] ?? '' ) ),
				'system_key' => sanitize_key( wp_unslash( $_POST['system_key'] ?? '' ) ),
				'status'     => sanitize_key( wp_unslash( $_POST['status'] ?? '' ) ),
				'subject'    => sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ),
				'preheader'  => sanitize_text_field( wp_unslash( $_POST['preheader'] ?? '' ) ),
				'body'       => Email_Blocks::sanitize_stored( isset( $_POST['body'] ) ? wp_unslash( $_POST['body'] ) : '' ),
				'email_font' => sanitize_text_field( wp_unslash( $_POST['email_font'] ?? '' ) ),
				'email_text' => sanitize_text_field( wp_unslash( $_POST['email_text'] ?? '' ) ),
				'email_link' => sanitize_text_field( wp_unslash( $_POST['email_link'] ?? '' ) ),
				'email_background' => sanitize_text_field( wp_unslash( $_POST['email_background'] ?? '' ) ),
				'email_width' => sanitize_text_field( wp_unslash( $_POST['email_width'] ?? '' ) ),
			),
			self::posted_int( 'id' )
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		$this->redirect( 'dknm-nlsg-emails', array( 'action' => 'edit', 'id' => $result, 'updated' => 'saved' ) );
	}

	/**
	 * @return array<string,mixed>
	 */
	/**
	 * @return array{name:string,email:string}
	 */
	private function default_persona() {
		$settings = Settings::get();
		$name     = trim( (string) $settings['test_name'] );
		$email    = sanitize_email( (string) $settings['test_email'] );
		if ( '' === $name ) {
			$name = __( 'Reader', 'dk-newsletter-for-sendgrid' );
		}
		if ( ! is_email( $email ) ) {
			$email = 'reader@example.com';
		}
		return array(
			'name'  => $name,
			'email' => $email,
		);
	}

	private function persona_from_request() {
		$fallback = $this->default_persona();
		$name     = isset( $_POST['preview_name'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email    = isset( $_POST['preview_email'] ) ? sanitize_email( wp_unslash( $_POST['preview_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $name ) {
			$name = $fallback['name'];
		}
		if ( ! is_email( $email ) ) {
			$email = $fallback['email'];
		}
		$all  = isset( $_POST['all_categories'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['all_categories'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cats = isset( $_POST['preview_categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['preview_categories'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return array(
			'id'                 => 0,
			'email'              => $email,
			'first_name'         => $name,
			'last_name'          => '',
			'token'              => 'preview',
			'all_categories'     => $all ? 1 : 0,
			'preview_categories' => $all ? array() : $cats,
		);
	}

	private function standard_messages() {
		echo '<tr id="dknm-nlsg-row-messages"><td colspan="2"><h2 style="margin:1.5em 0 0.4em;">' . esc_html__( 'Standard messages', 'dk-newsletter-for-sendgrid' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The email template supplies the layout. These fields are the subject and the message the reader sees. Write {button:Label|{tag}} on its own line for a link. That line becomes a button, with the address in small type underneath. A button whose link is empty is left out. Other WordPress mail keeps the words WordPress wrote, and a link in that mail is drawn the same way.', 'dk-newsletter-for-sendgrid' ) . '</p></td></tr>';
		foreach ( Messages::definitions() as $key => $row ) {
			$current = Messages::get( $key );
			$sid     = 'dknm-nlsg-message-' . $key . '-subject';
			$bid     = 'dknm-nlsg-message-' . $key . '-body';
			echo '<tr id="dknm-nlsg-row-message-' . esc_attr( $key ) . '"><th scope="row"><label for="' . esc_attr( $bid ) . '">' . esc_html( $row['label'] ) . '</label></th><td>';
			echo '<label for="' . esc_attr( $sid ) . '" class="screen-reader-text">' . esc_html__( 'Subject', 'dk-newsletter-for-sendgrid' ) . '</label>';
			echo '<input id="' . esc_attr( $sid ) . '" type="text" class="large-text" name="dknm_nlsg_message[' . esc_attr( $key ) . '][subject]" value="' . esc_attr( $current['subject'] ) . '">';
			echo '<textarea id="' . esc_attr( $bid ) . '" name="dknm_nlsg_message[' . esc_attr( $key ) . '][body]" rows="8" class="large-text code" style="margin-top:8px;">' . esc_textarea( $current['body'] ) . '</textarea>';
			echo '<p class="description">' . esc_html( $row['help'] ) . '</p>';
			echo '</td></tr>';
		}
	}

	/**
	 * Opt-in reminders: switch, number of days, and who is followed.
	 *
	 * @param array<string,mixed> $settings
	 */
	private function reminder_rows( $settings ) {
		$on      = ! empty( $settings['confirm_reminders'] );
		$since   = (int) $settings['confirm_reminders_since'];
		$summary = Reminders::pending_summary();
		$help    = __( 'When this is on, a pending subscriber gets one Opt-in reminder a day, with the same confirm link, for the number of days below. Each one says how many days are left, and the last one says it is the final reminder. Reminders stop when they confirm, unsubscribe, bounce, or are deleted. After the last day they stay pending and nothing more is sent. Only confirmation emails sent after this is turned on are followed. When this is off, no reminders are sent. The wording is Opt-in reminder on the WordPress email tab.', 'dk-newsletter-for-sendgrid' );
		$this->row_check( __( 'Opt-in reminders', 'dk-newsletter-for-sendgrid' ), 'confirm_reminders', $on, $help );
		$this->row_text( __( 'Reminder days', 'dk-newsletter-for-sendgrid' ), 'confirm_reminder_days', (string) Reminders::days(), 'number', __( 'One reminder a day for this many days after the confirmation email (1 to 30).', 'dk-newsletter-for-sendgrid' ) );
		$note = sprintf(
			/* translators: 1: pending count, 2: oldest date, 3: newest date */
			__( 'Pending now: %1$d (signed up %2$s to %3$s).', 'dk-newsletter-for-sendgrid' ),
			$summary['total'],
			$summary['oldest'] ? Time::format_mysql( $summary['oldest'], false ) : '—',
			$summary['newest'] ? Time::format_mysql( $summary['newest'], false ) : '—'
		);
		if ( $on && $since > 0 ) {
			$note .= ' ' . sprintf(
				/* translators: 1: date, 2: count, 3: count */
				__( 'On since %1$s. Being followed: %2$d. Due now: %3$d.', 'dk-newsletter-for-sendgrid' ),
				Time::format_stamp( $since ),
				$summary['followed'],
				count( Reminders::due() )
			);
		}
		echo '<tr id="dknm-nlsg-row-confirm_reminders_status"><th></th><td><p class="description">' . esc_html( $note ) . '</p></td></tr>';
	}

	private function row_text( $label, $name, $value, $type = 'text', $help = '' ) {
		$id = 'dknm-nlsg-' . $name;
		echo '<tr id="dknm-nlsg-row-' . esc_attr( $name ) . '"><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text">';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	private function system_email_row( $settings ) {
		$selected = (int) $settings['system_email_id'];
		$emails   = array();
		foreach ( Templates::all( 'transactional' ) as $email ) {
			if ( Templates::is_published( $email ) ) {
				$emails[] = $email;
			}
		}
		$create = admin_url( 'admin.php?page=dknm-nlsg-emails&action=new&email_type=transactional' );
		echo '<tr id="dknm-nlsg-row-system_email_id"><th><label for="dknm-nlsg-system_email_id">' . esc_html__( 'Transactional email', 'dk-newsletter-for-sendgrid' ) . '</label></th><td>';
		echo '<select id="dknm-nlsg-system_email_id" name="system_email_id">';
		echo '<option value="">' . esc_html__( 'Select a transactional email', 'dk-newsletter-for-sendgrid' ) . '</option>';
		foreach ( $emails as $email ) {
			echo '<option value="' . esc_attr( (string) $email['id'] ) . '" ' . selected( $selected, (int) $email['id'], false ) . '>' . esc_html( $email['name'] ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Required while WordPress email is routed through SendGrid. This email supplies the layout. The standard messages below supply the words. A draft cannot be selected.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		if ( ! $emails ) {
			echo '<p class="description">' . esc_html__( 'There is no published transactional email yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		echo '<p><a href="' . esc_url( $create ) . '">' . esc_html__( 'Add a transactional email', 'dk-newsletter-for-sendgrid' ) . '</a></p>';
		echo '</td></tr>';
	}

	private function row_check( $label, $name, $checked, $help ) {
		$id = 'dknm-nlsg-' . $name;
		echo '<tr id="dknm-nlsg-row-' . esc_attr( $name ) . '"><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input id="' . esc_attr( $id ) . '" type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Link a notice to one row on the settings screen.
	 */
	private function settings_link( $name, $label ) {
		$url = admin_url( 'admin.php?page=dknm-nlsg-settings#dknm-nlsg-row-' . $name );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * @param string $type success|error|warning|info
	 */
	public static function flash( $type, $message ) {
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ) {
			$type = 'info';
		}
		set_transient(
			'dknm_nlsg_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	private function notice() {
		$key   = 'dknm_nlsg_notice_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( is_array( $flash ) && ! empty( $flash['message'] ) ) {
			delete_transient( $key );
			$type = isset( $flash['type'] ) ? $flash['type'] : 'info';
			if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ) {
				$type = 'info';
			}
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . wp_kses( (string) $flash['message'], array( 'a' => array( 'href' => true ) ) ) . '</p></div>';
		}
		$updated = isset( $_GET['updated'] ) ? sanitize_key( wp_unslash( $_GET['updated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'saved'      => __( 'Saved.', 'dk-newsletter-for-sendgrid' ),
			'deleted'    => __( 'Deleted.', 'dk-newsletter-for-sendgrid' ),
			'duplicated' => __( 'Email duplicated. No message was sent.', 'dk-newsletter-for-sendgrid' ),
			'confirmed'  => __( 'Subscriber confirmed. No email was sent.', 'dk-newsletter-for-sendgrid' ),
		);
		if ( isset( $messages[ $updated ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $updated ] ) . '</p></div>';
		}
	}

	private function open( $title, $add_url = '', $bare = false ) {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			wp_die( esc_html__( 'You cannot manage DK Newsletter for SendGrid.', 'dk-newsletter-for-sendgrid' ) );
		}
		echo '<div class="wrap' . ( $bare ? ' dknm-nlsg-bare' : '' ) . '">';
		if ( $bare ) {
			$this->notice();
			return;
		}
		if ( $add_url ) {
			echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
			echo ' <a href="' . esc_url( $add_url ) . '" class="page-title-action">' . esc_html__( 'Add New', 'dk-newsletter-for-sendgrid' ) . '</a>';
			echo '<hr class="wp-header-end">';
		} else {
			echo '<h1>' . esc_html( $title ) . '</h1>';
		}
		$this->notice();
	}

	/**
	 * @param array<int,string> $preserve
	 */
	private function render_table( $table, $page, array $preserve = array() ) {
		$table->prepare_items();
		$table->views();
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( $page ) . '">';
		foreach ( $preserve as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! isset( $_GET[ $key ] ) || is_array( $_GET[ $key ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			if ( '' === $value ) {
				continue;
			}
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		$table->search_box( __( 'Search', 'dk-newsletter-for-sendgrid' ), $page );
		$table->display();
		echo '</form>';
	}

	/**
	 * Stop a privileged admin action when the current user cannot manage the plugin.
	 */
	private function require_manage() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			wp_die( esc_html__( 'You cannot manage DK Newsletter for SendGrid.', 'dk-newsletter-for-sendgrid' ) );
		}
	}

	private function requested_action() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
	}

	private function requested_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['id'] ) || is_array( $_GET['id'] ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return (int) $_GET['id'];
	}

	private function send_test() {
		check_admin_referer( 'dknm_nlsg_send_test' );
		$context = isset( $_POST['test_context'] ) ? sanitize_key( wp_unslash( $_POST['test_context'] ) ) : '';
		$id      = self::posted_int( 'id' );
		$email = sanitize_email( wp_unslash( $_POST['test_email'] ?? '' ) );
		$page   = 'template' === $context ? 'dknm-nlsg-emails' : 'dknm-nlsg-campaigns';
		$return = isset( $_POST['dknm_nlsg_return'] ) ? sanitize_key( wp_unslash( $_POST['dknm_nlsg_return'] ) ) : '';
		$back   = ( 'preview' === $return && 'template' === $context )
			? admin_url( 'admin.php?page=dknm-nlsg-emails&action=preview&id=' . $id )
			: admin_url( 'admin.php?page=' . $page . '&action=edit&id=' . $id );

		$subscriber = $this->persona_from_request();

		if ( ! is_email( $email ) ) {
			$detail = __( 'Enter a valid test address. Nothing was sent.', 'dk-newsletter-for-sendgrid' );
			Log::add(
				array(
					'context'    => 'test',
					'status'     => 'blocked',
					'recipient'  => $email,
					'recipients' => 0,
					'detail'     => $detail,
				)
			);
			self::flash( 'error', $detail );
			wp_safe_redirect( $back );
			exit;
		}

		$commercial = false;
		if ( 'template' === $context ) {
			$template = Templates::get( $id );
			if ( ! $template ) {
				$detail = __( 'Save the email before sending a test.', 'dk-newsletter-for-sendgrid' );
				Log::add(
					array(
						'context'     => 'test',
						'status'      => 'blocked',
						'recipient'   => $email,
						'recipients'  => 1,
						'template_id' => $id,
						'detail'      => $detail,
					)
				);
				self::flash( 'error', $detail );
				wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-emails' ) );
				exit;
			}
			if ( ! Templates::is_published( $template ) ) {
				$detail = __( 'A draft is not approved for sending. Publish the email first. Publishing does not send it.', 'dk-newsletter-for-sendgrid' );
				Log::add(
					array(
						'context'     => 'test',
						'status'      => 'blocked',
						'recipient'   => $email,
						'recipients'  => 1,
						'template_id' => $id,
						'detail'      => $detail,
					)
				);
				self::flash( 'error', $detail );
				wp_safe_redirect( $back );
				exit;
			}
			$commercial = Types::is_commercial( Types::from_template( $template ) );
			$rendered   = Renderer::template_message( $template, $subscriber );
		} else {
			$campaign = Campaigns::get( $id );
			if ( ! $campaign ) {
				$detail = __( 'Save the campaign before sending a test.', 'dk-newsletter-for-sendgrid' );
				Log::add(
					array(
						'context'     => 'test',
						'status'      => 'blocked',
						'recipient'   => $email,
						'recipients'  => 1,
						'campaign_id' => $id,
						'detail'      => $detail,
					)
				);
				self::flash( 'error', $detail );
				wp_safe_redirect( admin_url( 'admin.php?page=dknm-nlsg-campaigns' ) );
				exit;
			}
			$linked = ! empty( $campaign['template_id'] ) ? Templates::get( (int) $campaign['template_id'] ) : null;
			if ( $linked && ! Templates::is_published( $linked ) ) {
				$detail = __( 'A draft is not approved for sending. Publish the email first. Publishing does not send it.', 'dk-newsletter-for-sendgrid' );
				Log::add(
					array(
						'context'     => 'test',
						'status'      => 'blocked',
						'recipient'   => $email,
						'recipients'  => 1,
						'campaign_id' => $id,
						'template_id' => (int) $campaign['template_id'],
						'detail'      => $detail,
					)
				);
				self::flash( 'error', $detail );
				wp_safe_redirect( $back );
				exit;
			}
			$commercial = Types::is_commercial( Types::from_campaign( $campaign ) );
			$rendered   = Renderer::campaign( $campaign, $subscriber, true );
		}

		if ( ! empty( $rendered['skipped'] ) ) {
			$detail = __( 'This subscriber would not receive this newsletter. None of their topics had a post in the current window. The test was not sent.', 'dk-newsletter-for-sendgrid' );
			Log::add(
				array(
					'context'     => 'test',
					'status'      => 'blocked',
					'subject'     => (string) ( $rendered['subject'] ?? '' ),
					'recipient'   => $email,
					'recipients'  => 1,
					'template_id' => 'template' === $context ? $id : 0,
					'campaign_id' => 'campaign' === $context ? $id : 0,
					'detail'      => $detail,
				)
			);
			self::flash( 'warning', $detail );
			wp_safe_redirect( $back );
			exit;
		}

		$blockers = $this->delivery_blockers(
			$commercial ? 'marketing' : 'transactional',
			(string) ( $rendered['subject'] ?? '' )
		);
		if ( $blockers ) {
			$detail = wp_strip_all_tags( implode( ' ', $blockers ) );
			Log::add(
				array(
					'context'     => 'test',
					'status'      => 'blocked',
					'subject'     => (string) ( $rendered['subject'] ?? '' ),
					'recipient'   => $email,
					'recipients'  => 1,
					'template_id' => 'template' === $context ? $id : 0,
					'campaign_id' => 'campaign' === $context ? $id : 0,
					'detail'      => $detail,
				)
			);
			self::flash( 'error', implode( ' ', $blockers ) );
			wp_safe_redirect( $back );
			exit;
		}

		$name    = trim( (string) ( $subscriber['first_name'] ?? '' ) . ' ' . (string) ( $subscriber['last_name'] ?? '' ) );
		$subject = html_entity_decode( (string) $rendered['subject'], ENT_QUOTES, 'UTF-8' );
		$result  = Mailer::send(
			$subject,
			$rendered['html'],
			array(
				array(
					'email' => $email,
					'name'  => $name,
					'data'  => array(
						'subject' => $subject,
					),
				),
			),
			array(
				'context'     => 'test',
				'template_id' => 'template' === $context ? $id : 0,
				'campaign_id' => 'campaign' === $context ? $id : 0,
				'commercial'  => $commercial ? 1 : 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
		} else {
			self::flash(
				'success',
				sprintf(
					/* translators: %s: email address */
					__( 'Test sent to %s.', 'dk-newsletter-for-sendgrid' ),
					$email
				)
			);
		}
		wp_safe_redirect( $back );
		exit;
	}

	private function close() {
		echo '</div>';
	}

	private function redirect( $page, array $args = array() ) {
		$url = add_query_arg(
			array_merge(
				array(
					'page'    => $page,
					'updated' => 'saved',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
