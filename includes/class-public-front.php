<?php
/**
 * Preference page, public subscribe form, confirm, and unsubscribe.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Public_Front {

	public function assets() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! Legacy::has_public_shortcode( $post->post_content ) ) {
			return;
		}
		wp_enqueue_style( 'dknm-nlsg-preferences', DKNM_NLSG_URL . 'assets/preferences.css', array(), DKNM_NLSG_VERSION );
		if ( Legacy::has_preferences_shortcode( $post->post_content ) ) {
			wp_enqueue_script( 'dknm-nlsg-preferences', DKNM_NLSG_URL . 'assets/preferences.js', array(), DKNM_NLSG_VERSION, true );
		}
	}

	/**
	 * Keep a preferences page on record. Existing draft or private pages stay unpublished.
	 *
	 * @return int Page id, or 0 when it could not be created.
	 */
	public static function ensure_page() {
		// wp_insert_post() may call get_permalink() and needs rewrite rules.
		// Maybe_upgrade() runs on plugins_loaded, which is too early in WP-CLI.
		if ( ! did_action( 'init' ) ) {
			if ( ! has_action( 'init', array( __CLASS__, 'ensure_page' ) ) ) {
				add_action( 'init', array( __CLASS__, 'ensure_page' ) );
			}
			return 0;
		}
		$settings = Settings::get();
		$id       = (int) $settings['preferences_page_id'];
		$post     = $id ? get_post( $id ) : null;
		if ( $post && 'page' === $post->post_type && 'trash' !== $post->post_status && Legacy::has_preferences_shortcode( $post->post_content ) ) {
			if ( 'publish' === $post->post_status ) {
				self::mark_unlisted( $id );
			}
			return $id;
		}

		global $wpdb;
		$found = (int) DB::get_var(
			"SELECT ID FROM %i WHERE post_type = 'page' AND post_status IN ('publish','draft','private','pending') AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY FIELD(post_status,'publish','private','draft','pending'), ID ASC LIMIT 1",
			array(
				$wpdb->posts,
				'%' . DB::esc_like( '[dknm_nlsg_preferences' ) . '%',
				'%' . DB::esc_like( '[wpsg_preferences' ) . '%',
			)
		);
		if ( $found ) {
			if ( 'publish' === get_post_status( $found ) ) {
				self::mark_unlisted( $found );
			}
			Settings::update( array( 'preferences_page_id' => $found ) );
			return $found;
		}

		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		$created = wp_insert_post(
			array(
				'post_title'     => __( 'Email Preferences', 'dk-newsletter-for-sendgrid' ),
				'post_name'      => 'email-preferences',
				'post_content'   => '[dknm_nlsg_preferences]',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'post_author'    => $admins ? (int) $admins[0] : 0,
				'comment_status' => 'closed',
			),
			true
		);
		if ( is_wp_error( $created ) || ! $created ) {
			return 0;
		}
		self::mark_unlisted( (int) $created );
		Settings::update( array( 'preferences_page_id' => (int) $created ) );
		return (int) $created;
	}

	/**
	 * Keep the preference page out of search results when Rank Math is active.
	 *
	 * @param int $page_id Page id.
	 */
	private static function mark_unlisted( $page_id ) {
		if ( ! function_exists( 'rank_math' ) ) {
			return;
		}
		$current = get_post_meta( $page_id, 'rank_math_robots', true );
		if ( is_array( $current ) && isset( $current['index'] ) && 'noindex' === $current['index'] ) {
			return;
		}
		update_post_meta(
			$page_id,
			'rank_math_robots',
			array(
				'index'  => 'noindex',
				'follow' => 'nofollow',
			)
		);
	}

	public static function privacy_headers() {
		if ( ! self::viewing_preferences() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress page-cache convention; the constant name is required for cache plugins to honor it.
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
	}

	/**
	 * WordPress prints a boolean directive when the value is true.
	 *
	 * @param array<string,bool|string> $robots
	 * @return array<string,bool|string>
	 */
	public static function robots( $robots ) {
		if ( ! is_array( $robots ) ) {
			$robots = array();
		}
		if ( ! self::viewing_preferences() ) {
			return $robots;
		}
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	}

	/**
	 * Rank Math prints each array value, and it uses index/follow keys.
	 *
	 * @param array<string,string> $robots
	 * @return array<string,string>
	 */
	public static function rank_math_robots( $robots ) {
		if ( ! is_array( $robots ) ) {
			$robots = array();
		}
		if ( ! self::viewing_preferences() ) {
			return $robots;
		}
		unset( $robots['noindex'], $robots['nofollow'] );
		$robots['index']  = 'noindex';
		$robots['follow'] = 'nofollow';
		return $robots;
	}

	/**
	 * Drop the preference page from the Rank Math XML sitemap.
	 *
	 * @param array<string,string>|mixed $url
	 * @param string                     $type
	 * @param object                     $object
	 * @return array<string,string>|mixed
	 */
	public static function sitemap_entry( $url, $type, $object ) {
		if ( 'post' !== $type || ! is_object( $object ) ) {
			return $url;
		}
		$page_id = (int) Settings::get()['preferences_page_id'];
		if ( $page_id && (int) $object->ID === $page_id ) {
			return array();
		}
		return $url;
	}

	/**
	 * Drop the preference page from the WordPress core sitemap.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function core_sitemap_args( $args ) {
		$page_id = (int) Settings::get()['preferences_page_id'];
		if ( ! $page_id ) {
			return $args;
		}
		$excluded              = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
		$args['post__not_in'] = array_merge( $excluded, array( $page_id ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Excludes only the private preferences page from the core sitemap.
		return $args;
	}

	private static function viewing_preferences() {
		$id = (int) Settings::get()['preferences_page_id'];
		if ( $id && is_page( $id ) ) {
			return true;
		}
		return ! empty( $_GET['dknm_nlsg_action'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function handle_request() {
		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && isset( $_POST['dknm_nlsg_preferences_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Branches on request method; save_preferences() verifies the nonce before writing.
			self::save_preferences();
		}
		if ( empty( $_GET['dknm_nlsg_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['dknm_nlsg_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token  = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'unsubscribe' === $action ) {
			self::unsubscribe( $token );
		}
		if ( 'confirm' === $action ) {
			self::confirm( $token );
		}
		if ( 'open' === $action ) {
			self::record_open( $token );
		}
		if ( 'click' === $action ) {
			self::record_click( $token );
		}
	}

	public function preferences( $atts = array() ) {
		unset( $atts );
		$subscriber = $this->current_subscriber();
		if ( ! $subscriber ) {
			return '<p class="dknm-nlsg-note">' . esc_html__( 'Open the preferences link from your email. That link identifies the address these topics belong to.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		$notice_key = isset( $_GET['dknm_nlsg_notice'] ) ? sanitize_key( wp_unslash( $_GET['dknm_nlsg_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$quiet      = in_array( $notice_key, array( 'subscribed', 'unsubscribed', 'saved', 'expired' ), true );
		if ( 'GET' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && ! $quiet && ! current_user_can( 'manage_dknm_nlsg' ) ) {
			$campaign_id = isset( $_GET['c'] ) ? absint( wp_unslash( $_GET['c'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			Subscribers::log_open_once( $campaign_id, (int) $subscriber['id'] );
		}
		$notice = self::notice_html();

		$unsubscribed = 'unsubscribed' === (string) $subscriber['status'];
		$selected     = $unsubscribed ? array() : Subscribers::category_ids( (int) $subscriber['id'] );
		$all          = ! $unsubscribed && ! empty( $subscriber['all_categories'] );
		$terms    = get_terms(
			array(
				'taxonomy'   => 'category',
				'parent'     => 0,
				'hide_empty' => true,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}
		$shown = array();
		foreach ( $terms as $term ) {
			$shown[ (int) $term->term_id ] = $term;
		}
		foreach ( $selected as $term_id ) {
			if ( isset( $shown[ $term_id ] ) ) {
				continue;
			}
			$extra = get_term( $term_id, 'category' );
			if ( $extra && ! is_wp_error( $extra ) ) {
				$shown[ $term_id ] = $extra;
			}
		}

		ob_start();
		echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
		<form class="dknm-nlsg-preferences" method="post" action="<?php echo esc_url( Renderer::action_url( 'preferences', (string) $subscriber['token'] ) ); ?>">
			<?php wp_nonce_field( 'dknm_nlsg_preferences_' . $subscriber['id'], 'dknm_nlsg_preferences_nonce' ); ?>
			<input type="hidden" name="token" value="<?php echo esc_attr( (string) $subscriber['token'] ); ?>">
			<p class="dknm-nlsg-note"><?php echo esc_html( sprintf(
				/* translators: %s: subscriber email address */
				__( 'Topics for %s. Unsubscribe from all turns every other choice off. Choose All posts, or at least one topic, to receive messages. A post in more than one topic is included once.', 'dk-newsletter-for-sendgrid' ),
				$subscriber['email']
			) ); ?></p>
			<label class="dknm-nlsg-choice dknm-nlsg-unsubscribe-all">
				<input type="checkbox" name="dknm_nlsg_unsubscribe_all" value="1" <?php checked( $unsubscribed ); ?>>
				<?php esc_html_e( 'Unsubscribe from all', 'dk-newsletter-for-sendgrid' ); ?>
			</label>
			<fieldset>
				<legend><?php esc_html_e( 'What to include', 'dk-newsletter-for-sendgrid' ); ?></legend>
				<label class="dknm-nlsg-choice">
					<input type="radio" name="dknm_nlsg_all" value="1" <?php checked( $all ); ?>>
					<?php esc_html_e( 'All posts', 'dk-newsletter-for-sendgrid' ); ?>
				</label>
				<label class="dknm-nlsg-choice">
					<input type="radio" name="dknm_nlsg_all" value="0" <?php checked( ! $unsubscribed && ! $all ); ?>>
					<?php esc_html_e( 'Only the topics I select', 'dk-newsletter-for-sendgrid' ); ?>
				</label>
			</fieldset>
			<fieldset class="dknm-nlsg-topics"<?php echo ( ! $unsubscribed && ! $all ) ? '' : ' hidden'; ?>>
				<legend><?php esc_html_e( 'Topics', 'dk-newsletter-for-sendgrid' ); ?></legend>
				<div class="dknm-nlsg-topic-list">
					<?php foreach ( $shown as $term ) : ?>
						<label class="dknm-nlsg-choice">
							<input type="checkbox" name="dknm_nlsg_categories[]" value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $selected, true ) ); ?>>
							<?php echo esc_html( $term->name ); ?>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="description"><?php esc_html_e( 'A topic includes its subcategories.', 'dk-newsletter-for-sendgrid' ); ?></p>
			</fieldset>
			<button type="submit"><?php esc_html_e( 'Save topics', 'dk-newsletter-for-sendgrid' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	public function subscribe_form( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'list' => '',
			),
			$atts,
			'dknm_nlsg_subscribe'
		);
		$list = $atts['list'] ? Lists::get_by_slug( sanitize_title( $atts['list'] ) ) : null;
		if ( ! $list ) {
			$settings = Settings::get();
			$list     = $settings['default_list_id'] ? Lists::get( (int) $settings['default_list_id'] ) : null;
		}
		if ( ! $list ) {
			return '<p class="dknm-nlsg-note">' . esc_html__( 'This form is not attached to a list yet.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}

		$notice = '';
		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) && isset( $_POST['dknm_nlsg_subscribe_nonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dknm_nlsg_subscribe_nonce'] ) ), 'dknm_nlsg_subscribe_' . $list['id'] ) ) {
				$notice = '<p class="dknm-nlsg-note">' . esc_html__( 'That form expired. Reload the page and try again.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			} elseif ( self::subscribe_honeypot_filled() ) {
				return self::subscribe_success_html();
			} elseif ( empty( $_POST['dknm_nlsg_consent'] ) ) {
				$notice = '<p class="dknm-nlsg-note">' . esc_html__( 'Consent is required before you can join the list.', 'dk-newsletter-for-sendgrid' ) . '</p>';
			} else {
				$result = Subscribers::subscribe(
					array(
						'email'      => isset( $_POST['dknm_nlsg_email'] ) ? sanitize_email( wp_unslash( $_POST['dknm_nlsg_email'] ) ) : '',
						'first_name' => isset( $_POST['dknm_nlsg_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['dknm_nlsg_first_name'] ) ) : '',
						'last_name'  => isset( $_POST['dknm_nlsg_last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['dknm_nlsg_last_name'] ) ) : '',
						'list_id'    => (int) $list['id'],
						'consent'    => 1,
					)
				);
				if ( is_wp_error( $result ) ) {
					$notice = '<p class="dknm-nlsg-note">' . esc_html( $result->get_error_message() ) . '</p>';
				} else {
					return self::subscribe_success_html();
				}
			}
		}

		$company = Settings::get()['company_name'];
		ob_start();
		echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
		<form class="dknm-nlsg-preferences" method="post">
			<?php wp_nonce_field( 'dknm_nlsg_subscribe_' . $list['id'], 'dknm_nlsg_subscribe_nonce' ); ?>
			<div class="dknm-nlsg-hp" aria-hidden="true">
				<label for="dknm-nlsg-website"><?php esc_html_e( 'Website', 'dk-newsletter-for-sendgrid' ); ?></label>
				<input id="dknm-nlsg-website" type="text" name="dknm_nlsg_website" value="" tabindex="-1" autocomplete="off">
			</div>
			<p>
				<label for="dknm-nlsg-email"><?php esc_html_e( 'Email', 'dk-newsletter-for-sendgrid' ); ?></label>
				<input id="dknm-nlsg-email" type="email" name="dknm_nlsg_email" required>
			</p>
			<p>
				<label for="dknm-nlsg-first"><?php esc_html_e( 'First name', 'dk-newsletter-for-sendgrid' ); ?></label>
				<input id="dknm-nlsg-first" type="text" name="dknm_nlsg_first_name">
			</p>
			<p>
				<label for="dknm-nlsg-last"><?php esc_html_e( 'Last name', 'dk-newsletter-for-sendgrid' ); ?></label>
				<input id="dknm-nlsg-last" type="text" name="dknm_nlsg_last_name">
			</p>
			<label class="dknm-nlsg-choice">
				<input type="checkbox" name="dknm_nlsg_consent" value="1" required>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: company or site name */
						__( 'I agree to receive email from %s. I can unsubscribe at any time.', 'dk-newsletter-for-sendgrid' ),
						$company ? $company : get_bloginfo( 'name' )
					)
				);
				?>
			</label>
			<button type="submit"><?php esc_html_e( 'Subscribe', 'dk-newsletter-for-sendgrid' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * True when the hidden subscribe honeypot was filled.
	 *
	 * @return bool
	 */
	private static function subscribe_honeypot_filled() {
		if ( ! isset( $_POST['dknm_nlsg_website'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only after the subscribe nonce is verified.
			return false;
		}
		$value = wp_unslash( $_POST['dknm_nlsg_website'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Presence is the trap; the value is not stored.
		if ( is_array( $value ) ) {
			return true;
		}
		return '' !== trim( (string) $value );
	}

	/**
	 * Neutral subscribe success or pending notice. Used for real signups and honeypot rejects.
	 *
	 * @return string
	 */
	private static function subscribe_success_html() {
		if ( Settings::double_opt_in() && Settings::sending_enabled() ) {
			$message = __( 'Check your email and confirm your address.', 'dk-newsletter-for-sendgrid' );
		} elseif ( Settings::double_opt_in() ) {
			$message = __( 'You are on the list as pending. A confirmation email is not sent while sending is off. An administrator can confirm you from Subscribers.', 'dk-newsletter-for-sendgrid' );
		} else {
			$message = __( 'You are subscribed. No email was sent.', 'dk-newsletter-for-sendgrid' );
		}
		return '<p class="dknm-nlsg-note dknm-nlsg-saved">' . esc_html( $message ) . '</p>';
	}

	private function current_subscriber() {
		$token = self::request_token();
		if ( '' !== $token && 'preview' !== $token ) {
			return Subscribers::get_by_token( $token );
		}
		if ( ! is_user_logged_in() ) {
			return null;
		}
		return Subscribers::get_for_user( get_current_user_id() );
	}

	private static function request_token() {
		foreach ( array( 'GET', 'POST' ) as $source ) {
			$bag = 'GET' === $source ? $_GET : $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Reads the public preference token; the token is the authenticator.
			if ( ! isset( $bag['token'] ) || is_array( $bag['token'] ) ) {
				continue;
			}
			$token = sanitize_text_field( wp_unslash( $bag['token'] ) );
			if ( '' !== $token ) {
				return $token;
			}
		}
		return '';
	}

	/**
	 * Save the preference form before the page renders, then redirect so a reload matches the saved choice.
	 */
	private static function save_preferences() {
		$token      = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$subscriber = ( '' !== $token ) ? Subscribers::get_by_token( $token ) : null;
		if ( ! $subscriber ) {
			return;
		}
		$nonce = isset( $_POST['dknm_nlsg_preferences_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['dknm_nlsg_preferences_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'dknm_nlsg_preferences_' . $subscriber['id'] ) ) {
			self::redirect_notice( $subscriber, 'expired' );
		}
		$unsubscribe_all = isset( $_POST['dknm_nlsg_unsubscribe_all'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['dknm_nlsg_unsubscribe_all'] ) );
		$was             = (string) $subscriber['status'];
		if ( $unsubscribe_all ) {
			if ( 'unsubscribed' !== $was ) {
				Subscribers::set_status(
					(int) $subscriber['id'],
					'unsubscribed',
					0,
					Renderer::action_url( 'unsubscribe', (string) $subscriber['token'] ),
					'preference'
				);
			}
			Subscribers::set_preferences( (int) $subscriber['id'], false, array() );
			self::redirect_notice( $subscriber, 'unsubscribed' );
		}
		$all  = isset( $_POST['dknm_nlsg_all'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['dknm_nlsg_all'] ) );
		$ids  = isset( $_POST['dknm_nlsg_categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['dknm_nlsg_categories'] ) ) : array();
		$kept = Subscribers::set_preferences( (int) $subscriber['id'], $all, $ids );
		if ( $kept && 'unsubscribed' === $was ) {
			Subscribers::set_status( (int) $subscriber['id'], 'subscribed' );
			self::restore_lists( (int) $subscriber['id'] );
		}
		self::redirect_notice( $subscriber, $kept ? 'saved' : 'unsubscribed' );
	}

	/**
	 * @param array<string,mixed> $subscriber Subscriber row.
	 * @param string              $notice     subscribed, unsubscribed, saved, or expired.
	 */
	private static function redirect_notice( array $subscriber, $notice ) {
		$destination = add_query_arg(
			'dknm_nlsg_notice',
			sanitize_key( $notice ),
			Renderer::action_url( 'preferences', (string) $subscriber['token'] )
		);
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		wp_safe_redirect( $destination );
		exit;
	}

	/**
	 * @return string Notice markup, or an empty string.
	 */
	private static function notice_html() {
		$notice = isset( $_GET['dknm_nlsg_notice'] ) ? sanitize_key( wp_unslash( $_GET['dknm_nlsg_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'subscribed' === $notice ) {
			return '<p class="dknm-nlsg-note dknm-nlsg-saved">' . esc_html__( 'You are subscribed.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		if ( 'saved' === $notice ) {
			return '<p class="dknm-nlsg-note dknm-nlsg-saved">' . esc_html__( 'Your topics are saved. Nothing was emailed. A post that belongs to more than one topic is included once.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		if ( 'unsubscribed' === $notice ) {
			return '<p class="dknm-nlsg-note">' . esc_html__( 'You are unsubscribed from all. No further messages will be sent to this address.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		if ( 'expired' === $notice ) {
			return '<p class="dknm-nlsg-note">' . esc_html__( 'That form expired. Reload the page and try again.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		return '';
	}

	private static function unsubscribe( $token ) {
		$subscriber = Subscribers::get_by_token( $token );
		if ( ! $subscriber ) {
			self::screen( __( 'This unsubscribe link is not valid.', 'dk-newsletter-for-sendgrid' ) );
		}
		$campaign_id = isset( $_GET['c'] ) ? absint( wp_unslash( $_GET['c'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url         = Renderer::action_url( 'unsubscribe', (string) $subscriber['token'], $campaign_id );
		Subscribers::log_open_once( $campaign_id, (int) $subscriber['id'] );
		if ( 'unsubscribed' !== $subscriber['status'] ) {
			Subscribers::set_status( (int) $subscriber['id'], 'unsubscribed', $campaign_id, $url );
		}
		Subscribers::set_preferences( (int) $subscriber['id'], false, array() );
		$destination = add_query_arg(
			'dknm_nlsg_notice',
			'unsubscribed',
			Renderer::action_url( 'preferences', (string) $subscriber['token'], $campaign_id )
		);
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		wp_safe_redirect( $destination );
		exit;
	}

	/**
	 * Put list membership back when a person opts in again from the preference page.
	 *
	 * @param int $subscriber_id Subscriber id.
	 */
	private static function restore_lists( $subscriber_id ) {
		$table = Installer::table( 'list_subscribers' );
		$ids   = DB::get_col(
			"SELECT list_id FROM %i WHERE subscriber_id = %d AND status = 'unsubscribed'",
			array( $table, (int) $subscriber_id )
		);
		foreach ( $ids ? $ids : array() as $list_id ) {
			Subscribers::join_list( (int) $subscriber_id, (int) $list_id, 'subscribed' );
		}
	}

	private static function record_open( $token ) {
		$campaign_id = isset( $_GET['c'] ) ? absint( wp_unslash( $_GET['c'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$subscriber  = ( '' !== $token && 'preview' !== $token ) ? Subscribers::get_by_token( $token ) : null;
		if ( $subscriber && $campaign_id ) {
			Subscribers::log_event( $campaign_id, (int) $subscriber['id'], 'open' );
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode,WordPress.Security.EscapeOutput.OutputNotEscaped -- 1x1 GIF pixel, not HTML.
		exit;
	}

	private static function record_click( $token ) {
		$campaign_id = isset( $_GET['c'] ) ? absint( wp_unslash( $_GET['c'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url         = ( isset( $_GET['u'] ) && ! is_array( $_GET['u'] ) ) ? wp_unslash( $_GET['u'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$mac         = isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$target      = Tracking::valid_click( $campaign_id, $token, $url, $mac );
		if ( '' === $target ) {
			self::screen( __( 'This link is not valid.', 'dk-newsletter-for-sendgrid' ) );
		}
		$subscriber = ( '' !== $token && 'preview' !== $token ) ? Subscribers::get_by_token( $token ) : null;
		if ( $subscriber && $campaign_id ) {
			Subscribers::log_open_once( $campaign_id, (int) $subscriber['id'] );
			Subscribers::log_event( $campaign_id, (int) $subscriber['id'], 'click', $target );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		wp_redirect( $target ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	private static function confirm( $token ) {
		$subscriber = Subscribers::get_by_token( $token );
		if ( ! $subscriber ) {
			self::screen( __( 'This confirmation link is not valid.', 'dk-newsletter-for-sendgrid' ) );
		}
		Subscribers::confirm( (int) $subscriber['id'], true );
		$url = add_query_arg(
			'dknm_nlsg_notice',
			'subscribed',
			Renderer::action_url( 'preferences', (string) $subscriber['token'] )
		);
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		wp_safe_redirect( $url );
		exit;
	}

	private static function screen( $message, $escape = true ) {
		status_header( 200 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'CDN-Cache-Control: no-store' );
		header( 'Cloudflare-CDN-Cache-Control: no-store' );
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow"><title>' . esc_html( get_bloginfo( 'name' ) ) . '</title></head><body style="font-family:Georgia,serif;max-width:36rem;margin:4rem auto;padding:0 1rem;">';
		echo $escape ? '<p>' . esc_html( $message ) . '</p>' : $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</body></html>';
		exit;
	}
}
