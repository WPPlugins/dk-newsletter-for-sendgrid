<?php
/**
 * Builds a subscriber-specific message without sending it.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Renderer {

	/**
	 * Subscriber, campaign, and message body while blocks render.
	 *
	 * @var array<string,mixed>
	 */
	public static $context = array();

	/**
	 * Preview-only appearance. Empty follows the viewer's color scheme. Sent mail stays empty.
	 *
	 * @var string
	 */
	public static $color_scheme = '';

	/**
	 * True while a transactional system document is being built.
	 * Campaign and newsletter previews keep the light inline palette.
	 *
	 * @var bool
	 */
	public static $system_mail = false;

	/**
	 * Preview document. Blocks theme and admin stylesheets. Sent mail stays false.
	 *
	 * @var bool
	 */
	public static $isolate = false;

	/**
	 * Posts from the digest window, newest first.
	 *
	 * A subscriber on "all categories" receives every post. Anyone else receives
	 * a post when it is in at least one selected category. Each post is included once.
	 *
	 * @return array<int,\WP_Post>
	 */
	public static function posts_for( array $subscriber, $campaign = null ) {
		if ( null === $campaign && ! empty( self::$context['campaign'] ) && is_array( self::$context['campaign'] ) ) {
			$campaign = self::$context['campaign'];
		}
		$wanted = array_fill_keys( self::digest_post_ids( $subscriber, $campaign ), true );
		if ( ! $wanted ) {
			return array();
		}
		$posts = array();
		foreach ( self::window_posts( $campaign ) as $post ) {
			if ( isset( $wanted[ (int) $post->ID ] ) ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}

	/**
	 * Post ids this person would receive, newest first.
	 * A saved recurring campaign uses its frequency. Anything else uses the digest window.
	 *
	 * @param array<string,mixed>      $subscriber
	 * @param array<string,mixed>|null $campaign
	 * @return array<int,int>
	 */
	public static function digest_post_ids( array $subscriber, $campaign = null ) {
		$posts = self::window_posts( $campaign );
		if ( ! $posts ) {
			return array();
		}
		if ( ! empty( $subscriber['all_categories'] ) ) {
			return array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );
		}
		if ( isset( $subscriber['preview_categories'] ) ) {
			$terms = (array) $subscriber['preview_categories'];
		} elseif ( isset( $subscriber['term_ids'] ) && is_array( $subscriber['term_ids'] ) ) {
			$terms = $subscriber['term_ids'];
		} else {
			$terms = Subscribers::category_ids( (int) ( $subscriber['id'] ?? 0 ) );
		}
		$terms = self::expanded_terms( $terms );
		if ( ! $terms ) {
			return array();
		}
		$by_post = self::window_terms( $posts );
		$ids     = array();
		foreach ( $posts as $post ) {
			$post_terms = $by_post[ (int) $post->ID ] ?? array();
			if ( array_intersect( $terms, $post_terms ) ) {
				$ids[] = (int) $post->ID;
			}
		}
		return $ids;
	}

	/**
	 * How far back a digest looks. Daily, weekly, and monthly campaigns use that
	 * frequency. Previews and one-time digests use the digest window setting.
	 *
	 * @param array<string,mixed>|null $campaign
	 */
	public static function window_after( $campaign = null ) {
		if ( is_array( $campaign ) && ! empty( $campaign['id'] ) && 'recurring' === ( $campaign['type'] ?? '' ) ) {
			$recurrence = (string) ( $campaign['recurrence'] ?? '' );
			if ( 'daily' === $recurrence ) {
				return '1 day ago';
			}
			if ( 'monthly' === $recurrence ) {
				return '1 month ago';
			}
			if ( 'weekly' === $recurrence ) {
				return '7 days ago';
			}
		}
		$days = max( 1, (int) Settings::get()['digest_days'] );
		return $days . ' days ago';
	}

	/**
	 * Selected topics plus their subcategories.
	 *
	 * @param array<int,int|string> $term_ids
	 * @return array<int,int>
	 */
	public static function expanded_terms( array $term_ids ) {
		$out = array();
		foreach ( $term_ids as $term_id ) {
			$term_id = (int) $term_id;
			if ( $term_id <= 0 ) {
				continue;
			}
			$out[ $term_id ] = $term_id;
			$children        = get_term_children( $term_id, 'category' );
			if ( is_wp_error( $children ) ) {
				continue;
			}
			foreach ( $children as $child ) {
				$child         = (int) $child;
				$out[ $child ] = $child;
			}
		}
		return array_values( $out );
	}

	/**
	 * One row per post, even when the post is in several selected topics.
	 *
	 * @param array<int,\WP_Post> $posts
	 * @return array<int,\WP_Post>
	 */
	public static function unique_posts( array $posts ) {
		$seen   = array();
		$unique = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post || isset( $seen[ $post->ID ] ) ) {
				continue;
			}
			$seen[ $post->ID ] = true;
			$unique[]          = $post;
		}
		return $unique;
	}

	/**
	 * @return array{subject:string,html:string,skipped:bool,post_count:int}
	 */
	public static function campaign( array $campaign, array $subscriber, $track = false, $keep_personal = false ) {
		$template = ! empty( $campaign['template_id'] ) ? Templates::get( (int) $campaign['template_id'] ) : null;
		if ( $template ) {
			$type = Types::template_is_digest( $template ) ? 'newsletter' : Types::from_template( $template );
			$campaign['email_type'] = $type;
			$campaign['subject']    = (string) $template['subject'];
			$campaign['preheader']  = (string) ( $template['preheader'] ?? '' );
			$layout                 = (string) $template['body'];
			$content                = '';
		} else {
			$type    = Types::from_campaign( $campaign );
			$layout  = '{content}{posts}';
			$content = (string) $campaign['body'];
		}
		$posts   = array();
		$skipped = false;
		if ( Types::is_digest( $type ) ) {
			$posts = self::posts_for( $subscriber, $campaign );
			if ( ! $posts ) {
				$skipped = true;
			}
		}

		Email_Blocks::use_theme( $template );
		if ( ! Email_Blocks::is_block_markup( $layout ) ) {
			$layout = str_replace(
				array( '{content}', '{posts}' ),
				array( $content, self::articles_html( $posts ) ),
				$layout
			);
			if ( Types::is_digest( $type ) && false === strpos( (string) ( $template['body'] ?? '' ), '{posts}' ) && false === strpos( $layout, 'dknm-nlsg-article' ) ) {
				$layout .= self::articles_html( $posts );
			}
			$html = $layout;
		} else {
			$html = self::render_blocks( $layout, $subscriber, $campaign, $content );
		}

		$html = self::finish( $html, $subscriber, $campaign, Types::is_commercial( $type ), (string) $campaign['subject'], true, (bool) $track, (bool) $keep_personal );
		$subject = self::tags( (string) $campaign['subject'], $subscriber, $campaign, false, (bool) $keep_personal );

		return array(
			'subject'    => $subject,
			'html'       => $html,
			'skipped'    => $skipped,
			'post_count' => count( $posts ),
		);
	}

	/**
	 * @param array<string,mixed>|null $subscriber
	 */
	public static function template_preview( array $template, $subscriber ) {
		return self::template_message( $template, $subscriber ? $subscriber : self::sample_subscriber() )['html'];
	}

	/**
	 * Saved email rendered for one subscriber. A newsletter with no matching posts is skipped.
	 *
	 * @param array<string,mixed>      $template
	 * @param array<string,mixed>|null $subscriber
	 * @return array{subject:string,html:string,skipped:bool}
	 */
	public static function template_message( array $template, $subscriber, $content = null, $ready = false ) {
		Email_Blocks::use_theme( $template );
		$subscriber = $subscriber ? $subscriber : self::sample_subscriber();
		$type       = Types::from_template( $template );
		$digest     = Types::template_is_digest( $template );
		$render     = $digest ? 'newsletter' : $type;
		$skipped    = false;
		$posts      = array();
		if ( $digest ) {
			$posts = self::posts_for( $subscriber );
			if ( ! $posts ) {
				$skipped = true;
			}
		}
		if ( null === $content && 'confirm' === (string) ( $template['system_key'] ?? '' ) ) {
			$sample             = Messages::sample_vars();
			$content            = Messages::html( 'confirm', $sample );
			$template['subject'] = Messages::subject( 'confirm', $sample );
			$ready              = true;
		}
		$campaign = array(
			'list_id'      => (int) Settings::get()['default_list_id'],
			'email_type'   => $render,
			'subject'      => $template['subject'],
			'preheader'    => (string) ( $template['preheader'] ?? '' ),
			'name'         => (string) ( $template['name'] ?? '' ),
			'type'         => $digest ? 'recurring' : 'one_off',
			'recurrence'   => 'weekly',
			'utm_source'   => 'newsletter',
			'utm_medium'   => 'email',
			'utm_campaign' => '',
			'utm_content'  => '{link}',
		);
		if ( null === $content ) {
			$content = '<p class="dknm-nlsg-body" style="margin:0 0 12px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#334155;">' . esc_html__( 'Message body', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		$html    = self::compose( (string) $template['body'], $subscriber, $campaign, $content, self::articles_html( $posts ), $ready );
		$subject = self::tags( (string) $template['subject'], $subscriber, $campaign );
		return array(
			'subject' => $subject,
			'html'    => self::finish( $html, $subscriber, $campaign, Types::is_commercial( $render ), (string) $template['subject'] ),
			'skipped' => $skipped,
		);
	}

	/**
	 * Transactional shell for a WordPress system message. Does not add campaign UTM tags.
	 *
	 * @param array<string,mixed>|null $template
	 */
	public static function system_document( $template, $subject, $message, $email, $ready = false ) {
		$previous          = self::$system_mail;
		self::$system_mail = true;
		try {
			return self::build_system_document( $template, $subject, $message, $email, $ready );
		} finally {
			self::$system_mail = $previous;
		}
	}

	/**
	 * @param array<string,mixed>|null $template
	 */
	private static function build_system_document( $template, $subject, $message, $email, $ready = false ) {
		Email_Blocks::use_theme( $template );
		$subscriber = array(
			'id'             => 0,
			'email'          => (string) $email,
			'first_name'     => '',
			'last_name'      => '',
			'token'          => '',
			'all_categories' => 1,
		);
		$content = $ready ? (string) $message : wpautop( esc_html( $message ) );
		$plain   = '';
		if ( preg_match( '/<p\b[^>]*>(.*?)<\/p>/s', $content, $snippet ) ) {
			$plain = $snippet[1];
		} else {
			$plain = $content;
		}
		$plain = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $plain ) ) );
		if ( strlen( $plain ) > 140 ) {
			$plain = substr( $plain, 0, 137 ) . '…';
		}
		$campaign = array(
			'list_id'    => (int) Settings::get()['default_list_id'],
			'email_type' => 'transactional',
			'subject'    => $subject,
			'preheader'  => $plain,
			'name'       => 'Transactional',
		);
		$body = $template ? (string) $template['body'] : '{content}';
		$html = self::compose( $body, $subscriber, $campaign, $content, '', $ready );
		return self::finish( $html, $subscriber, $campaign, false, $subject, false );
	}

	public static function sample_subscriber() {
		return array(
			'id'             => 0,
			'email'          => 'reader@example.com',
			'first_name'     => __( 'Reader', 'dk-newsletter-for-sendgrid' ),
			'last_name'      => '',
			'token'          => 'preview',
			'all_categories' => 1,
		);
	}

	/**
	 * How many subscribed list members would receive this campaign.
	 *
	 * @return array{recipients:int,skipped:int}
	 */
	public static function audience_counts( array $campaign ) {
		$people = Subscribers::audience( (int) $campaign['list_id'] );
		if ( ! Types::is_digest( Types::from_campaign( $campaign ) ) ) {
			return array(
				'recipients' => count( $people ),
				'skipped'    => 0,
			);
		}
		$wanted     = Subscribers::categories_grouped( wp_list_pluck( $people, 'id' ) );
		$recipients = 0;
		foreach ( $people as $person ) {
			if ( empty( $person['all_categories'] ) ) {
				$person['term_ids'] = $wanted[ (int) $person['id'] ] ?? array();
			}
			if ( self::digest_post_ids( $person, $campaign ) ) {
				++$recipients;
			}
		}
		return array(
			'recipients' => $recipients,
			'skipped'    => count( $people ) - $recipients,
		);
	}

	/**
	 * @param array<string,mixed>|null $campaign
	 * @return array<int,\WP_Post>
	 */
	private static function window_posts( $campaign = null ) {
		static $cache = array();
		$after        = self::window_after( $campaign );
		if ( isset( $cache[ $after ] ) ) {
			return $cache[ $after ];
		}
		$cache[ $after ] = get_posts(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => 50,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'date_query'          => array(
					array(
						'after'     => $after,
						'inclusive' => true,
					),
				),
			)
		);
		return $cache[ $after ];
	}

	/**
	 * @param array<int,\WP_Post> $posts
	 * @return array<int,array<int,int>>
	 */
	private static function window_terms( array $posts ) {
		static $cache = array();
		$ids          = array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );
		$key          = implode( ',', $ids );
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}
		$by_post = array();
		if ( $ids ) {
			$terms = wp_get_object_terms( $ids, 'category', array( 'fields' => 'all_with_object_id' ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$by_post[ (int) $term->object_id ][] = (int) $term->term_id;
				}
			}
		}
		$cache[ $key ] = $by_post;
		return $by_post;
	}

	/**
	 * @param array<string,mixed> $subscriber
	 * @param array<string,mixed> $campaign
	 */
	private static function compose( $stored, array $subscriber, array $campaign, $content, $posts_html, $ready = false ) {
		$stored = (string) $stored;
		if ( Email_Blocks::is_block_markup( $stored ) ) {
			return self::render_blocks( $stored, $subscriber, $campaign, $content, $ready );
		}
		$piece = $ready ? (string) $content : self::prepare_content( (string) $content, 'html' );
		return str_replace(
			array( '{content}', '{posts}', '{subject}' ),
			array( $piece, (string) $posts_html, esc_html( (string) ( $campaign['subject'] ?? '' ) ) ),
			self::expand_shortcodes( $stored )
		);
	}

	/**
	 * @param array<string,mixed> $subscriber
	 * @param array<string,mixed> $campaign
	 */
	private static function render_blocks( $stored, array $subscriber, array $campaign, $content, $ready = false ) {
		$previous      = self::$context;
		self::$context = array(
			'subscriber' => $subscriber,
			'campaign'   => $campaign,
			'content'    => $ready ? (string) $content : self::prepare_content( (string) $content, 'html' ),
		);
		$html          = do_blocks( (string) $stored );
		self::$context = $previous;
		return $html;
	}

	/**
	 * @param array<string,mixed> $subscriber
	 * @param array<string,mixed> $campaign
	 */
	private static function finish( $html, array $subscriber, array $campaign, $commercial, $subject, $utm = true, $track = false, $keep_personal = false ) {
		if ( false === strpos( (string) $html, 'dknm-nlsg-legal' ) ) {
			$html .= Email_Blocks::legal_fallback();
		}
		$html = apply_filters( 'dknm_nlsg_email_html', $html, $subscriber, $campaign );
		$html = self::tags( $html, $subscriber, $campaign, $commercial, (bool) $keep_personal );
		if ( $utm && ! empty( $campaign['id'] ) ) {
			$html = Tracking::apply( $html, $campaign );
		}
		if ( $track && ! empty( $campaign['id'] ) ) {
			if ( $keep_personal ) {
				$html .= '<img src="{open_url}" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;">';
			} else {
				$html  = Tracking::wrap_links( $html, (int) $campaign['id'], $subscriber );
				$token = (string) ( $subscriber['token'] ?? '' );
				if ( strlen( $token ) >= 20 && 'preview' !== $token ) {
					$html .= '<img src="' . esc_url( Tracking::open_url( (int) $campaign['id'], $token ) ) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;">';
				}
			}
		}
		$title     = self::tags( (string) $subject, $subscriber, $campaign, $commercial, (bool) $keep_personal );
		$preheader = self::tags( (string) ( $campaign['preheader'] ?? '' ), $subscriber, $campaign, $commercial, (bool) $keep_personal );
		$html      = Email_Blocks::paint( $html );
		if ( self::$system_mail ) {
			$html = Email_Blocks::contrast_system( $html );
		}
		$html = Email_Blocks::sanitize_email_html( $html );
		return self::document( $html, $preheader, $title );
	}

	/**
	 * @param array<int,\WP_Post> $posts
	 */
	public static function articles_html( array $posts ) {
		if ( ! $posts ) {
			return '';
		}
		$html = '';
		foreach ( $posts as $post ) {
			$title    = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
			$source   = $post->post_excerpt ? (string) $post->post_excerpt : (string) $post->post_content;
			$previous = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
			setup_postdata( $post );
			$source          = self::prepare_content( $source, 'text' );
			$GLOBALS['post'] = $previous;
			if ( $previous instanceof \WP_Post ) {
				setup_postdata( $previous );
			} else {
				wp_reset_postdata();
			}
			$excerpt = wp_trim_words( $source, 45, '…' );
			$url     = get_permalink( $post );
			$image   = Email_Blocks::raster_url( (int) get_post_thumbnail_id( $post ) );
			$img     = '';
			if ( $image ) {
				$alt = trim( (string) get_post_meta( (int) get_post_thumbnail_id( $post ), '_wp_attachment_image_alt', true ) );
				if ( '' === $alt ) {
					$alt = $title;
				}
				$img = '<a href="' . esc_url( $url ) . '"><img src="' . esc_url( $image ) . '" width="580" alt="' . esc_attr( $alt ) . '" style="display:block;width:100%;max-width:580px;height:auto;border:0;border-radius:10px;"></a>';
			}
			$html .= '<table class="dknm-nlsg-article" width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:28px 0 0 0;">';
			$html .= '<h2 class="dknm-nlsg-text" style="margin:0 0 14px 0;font-family:\'DM Sans\',\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:22px;line-height:1.3;font-weight:700;color:#0f172a;"><a href="' . esc_url( $url ) . '" class="dknm-nlsg-text" style="color:#0f172a;text-decoration:none;">' . esc_html( $title ) . '</a></h2>';
			$html .= $img;
			$html .= '<p class="dknm-nlsg-body" style="margin:18px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#334155;">' . esc_html( $excerpt ) . '</p>';
			$html .= '<table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td class="dknm-nlsg-btn" align="center" bgcolor="#1880BA" style="border-radius:8px;background-color:#1880BA;"><a href="' . esc_url( $url ) . '" class="dknm-nlsg-btn-link" style="display:inline-block;padding:12px 22px;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:15px;font-weight:700;line-height:1;color:#ffffff;text-decoration:none;">' . esc_html__( 'Continue reading', 'dk-newsletter-for-sendgrid' ) . ' →</a></td></tr></table>';
			$html .= '</td></tr><tr><td style="padding:24px 0 0 0;"><table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td class="dknm-nlsg-divider" style="border-top:1px solid #e2e8f0;font-size:0;line-height:0;">&nbsp;</td></tr></table></td></tr></table>';
		}
		return $html;
	}

	/**
	 * Prepare authored content before the template receives it.
	 * Shortcodes run first. Reader tags stay literal until the template is filled.
	 *
	 * @param string $html   Content HTML, or excerpt text when $format is text.
	 * @param string $format html or text.
	 */
	public static function prepare_content( $html, $format = 'html' ) {
		$format = 'text' === $format ? 'text' : 'html';
		$html   = (string) apply_filters( 'dknm_nlsg_email_content', (string) $html, $format );
		$had    = false !== strpos( $html, '[' );
		if ( $had ) {
			$html = self::expand_shortcodes( $html );
		}
		if ( 'text' === $format ) {
			return wp_strip_all_tags( $html );
		}
		return Email_Blocks::sanitize_email_html( $html );
	}

	/**
	 * Render every shortcode WordPress has registered on this install.
	 * Script tags are removed. The plugin does not register content shortcodes of its own.
	 *
	 * @param string $html Content HTML.
	 */
	public static function expand_shortcodes( $html ) {
		$html = (string) $html;
		if ( false === strpos( $html, '[' ) ) {
			return $html;
		}
		$html = do_shortcode( $html );
		return Email_Blocks::sanitize_email_html( $html );
	}

	/**
	 * @param array<string,mixed> $subscriber
	 * @param array<string,mixed> $campaign
	 */
	private static function tags( $html, array $subscriber, array $campaign, $commercial = false, $keep_personal = false ) {
		$html     = Tracking::tokens( (string) $html, time() );
		$settings = Settings::get();
		$list     = ! empty( $campaign['list_id'] ) ? Lists::get( (int) $campaign['list_id'] ) : null;
		$company  = $settings['company_name'] ? $settings['company_name'] : get_bloginfo( 'name' );
		$reason   = $commercial
			? ( $list
				? sprintf(
					/* translators: %s: list name */
					__( 'You are receiving this because you subscribed to %s.', 'dk-newsletter-for-sendgrid' ),
					$list['name']
				)
				: __( 'You are receiving this because you subscribed.', 'dk-newsletter-for-sendgrid' ) )
			: sprintf(
				/* translators: %s: company or site name */
				__( 'This is an account message from %s.', 'dk-newsletter-for-sendgrid' ),
				$company
			);
		$promo = $commercial
			? sprintf(
				/* translators: %s: company or site name */
				__( 'This is a promotional message from %s.', 'dk-newsletter-for-sendgrid' ),
				$company
			)
			: '';
		$map = array(
			'{first_name}'         => $subscriber['first_name'] ? $subscriber['first_name'] : __( 'there', 'dk-newsletter-for-sendgrid' ),
			'{last_name}'          => (string) ( $subscriber['last_name'] ?? '' ),
			'{email}'              => (string) $subscriber['email'],
			'{list_name}'          => $list ? $list['name'] : '',
			'{company_name}'       => (string) $settings['company_name'],
			'{site_name}'          => get_bloginfo( 'name' ),
			'{reason}'             => $reason,
			'{promo}'              => $promo,
			'{unsubscribe_label}'    => __( 'Unsubscribe', 'dk-newsletter-for-sendgrid' ),
			'{preferences_label}'    => __( 'Email Preferences', 'dk-newsletter-for-sendgrid' ),
			'{privacy_policy_label}' => __( 'Privacy policy', 'dk-newsletter-for-sendgrid' ),
			'{subject}'            => (string) ( $campaign['subject'] ?? '' ),
		);
		$safe = array();
		foreach ( $map as $tag => $value ) {
			$safe[ $tag ] = esc_html( $value );
		}
		$safe['{postal_address}']    = nl2br( esc_html( (string) $settings['address'] ) );
		$safe['{site_url}']          = esc_url( home_url( '/' ) );
		$safe['{privacy_policy_url}'] = esc_url( Settings::privacy_policy_url() );
		if ( $keep_personal ) {
			unset( $safe['{first_name}'], $safe['{last_name}'], $safe['{email}'] );
		} else {
			$safe['{unsubscribe_url}'] = esc_url( self::action_url( 'unsubscribe', $subscriber['token'] ?? '', (int) ( $campaign['id'] ?? 0 ) ) );
			$safe['{preferences_url}'] = esc_url( self::action_url( 'preferences', $subscriber['token'] ?? '' ) );
			$safe['{confirm_url}']     = esc_url( self::action_url( 'confirm', $subscriber['token'] ?? '' ) );
		}
		return strtr( $html, $safe );
	}

	private static function document( $body, $preheader, $title ) {
		$background = Email_Blocks::background();
		$system     = self::$system_mail;
		$palette    = $system ? Email_Blocks::system_palette() : null;
		$text       = $palette ? $palette['text'] : '';
		$hidden     = '';
		if ( '' !== trim( wp_strip_all_tags( (string) $preheader ) ) ) {
			$hidden = '<div style="display:none;max-height:0;overflow:hidden;font-size:1px;line-height:1px;color:#eef2f7;">' . esc_html( wp_strip_all_tags( (string) $preheader ) ) . '</div>';
		}
		$scheme = self::scheme_token();
		$csp    = self::$isolate
			? '<meta http-equiv="Content-Security-Policy" content="default-src &#039;none&#039;; img-src https: data: blob:; style-src &#039;unsafe-inline&#039;; font-src data:; media-src &#039;none&#039;; script-src &#039;none&#039;;"><base target="_blank">'
			: '';
		$body_class = 'dknm-nlsg-page-bg' . ( $system ? ' dknm-nlsg-system' : '' );
		$body_style = 'margin:0;padding:0;background-color:' . esc_attr( $background ) . ';';
		$td_style   = 'padding:32px 12px;';
		$td_bg      = '';
		if ( $system ) {
			$body_style .= 'background-color:' . esc_attr( $background ) . ' !important;color:' . esc_attr( $text ) . ' !important;';
			$td_style   .= 'background-color:' . esc_attr( $background ) . ' !important;color:' . esc_attr( $text ) . ' !important;';
			$td_bg       = ' bgcolor="' . esc_attr( $background ) . '"';
		}
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
			. $csp
			. '<meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<meta name="x-apple-disable-message-reformatting">'
			. '<meta name="color-scheme" content="' . esc_attr( $scheme ) . '">'
			. '<meta name="supported-color-schemes" content="' . esc_attr( $scheme ) . '">'
			. '<title>' . esc_html( wp_strip_all_tags( (string) $title ) ) . '</title>'
			. '<style>' . self::head_css() . '</style></head>'
			. '<body class="' . esc_attr( $body_class ) . '" style="' . $body_style . '">'
			. $hidden
			. '<table class="dknm-nlsg-page" width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" bgcolor="' . esc_attr( $background ) . '" style="background-color:' . esc_attr( $background ) . ( $system ? ' !important' : '' ) . ';"><tr><td align="center"' . $td_bg . ' style="' . $td_style . '">'
			. $body
			. '</td></tr></table></body></html>';
	}

	private static function head_css() {
		$rules = array(
			'.dknm-nlsg-page,.dknm-nlsg-page-bg{background-color:#0b1220!important}',
			'.dknm-nlsg-bg{background-color:#111827!important}',
			'.dknm-nlsg-text,.dknm-nlsg-text a{color:#e5e7eb!important}',
			'.dknm-nlsg-body{color:#cbd5e1!important}',
			'.dknm-nlsg-muted,.dknm-nlsg-legal,.dknm-nlsg-legal a{color:#94a3b8!important}',
			'.dknm-nlsg-eyebrow,.dknm-nlsg-link{color:#7dd3fc!important}',
			'.dknm-nlsg-pill{background-color:#1f2937!important;color:#e5e7eb!important}',
			'.dknm-nlsg-card{background-color:#1e293b!important}',
			'.dknm-nlsg-divider{border-top-color:#334155!important}',
		);
		$dark = implode( '', $rules );
		$og   = '';
		foreach ( $rules as $rule ) {
			$parts     = explode( '{', $rule, 2 );
			$selectors = array_map( 'trim', explode( ',', $parts[0] ) );
			$prefixed  = array();
			foreach ( $selectors as $selector ) {
				$prefixed[] = '[data-ogsc] ' . $selector;
			}
			$og .= implode( ',', $prefixed ) . '{' . $parts[1];
		}
		$scheme = self::$color_scheme;
		if ( 'dark' === $scheme ) {
			$color = ':root{color-scheme:only dark}' . $dark;
		} elseif ( 'light' === $scheme ) {
			$color = ':root{color-scheme:only light}';
		} else {
			$color = ':root{color-scheme:light dark;supported-color-schemes:light dark}'
				. '@media (prefers-color-scheme:dark){' . $dark . '}';
		}
		$system = '';
		if ( self::$system_mail ) {
			$system = self::system_head_css();
			$og    .= self::system_ogsc_css();
		}
		return $color
			. 'body{margin:0;padding:0}'
			. 'table{border-collapse:collapse}'
			. 'img{border:0;height:auto;line-height:100%;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic}'
			. '@media (max-width:640px){.dknm-nlsg-stack{display:block!important;width:100%!important;box-sizing:border-box}.dknm-nlsg-pad{padding-left:24px!important;padding-right:24px!important}}'
			. $system
			. $og;
	}

	/**
	 * Always-on contrast for transactional system mail. Inline styles must still
	 * stand alone; these rules help clients that honor a style tag.
	 */
	private static function system_head_css() {
		return implode( '', self::system_contrast_rules() );
	}

	/**
	 * Outlook.com dark-mode selectors for the system contrast rules.
	 */
	private static function system_ogsc_css() {
		$og = '';
		foreach ( self::system_contrast_rules() as $rule ) {
			$parts     = explode( '{', $rule, 2 );
			$selectors = array_map( 'trim', explode( ',', $parts[0] ) );
			$prefixed  = array();
			foreach ( $selectors as $selector ) {
				$prefixed[] = '[data-ogsc] ' . $selector;
			}
			$og .= implode( ',', $prefixed ) . '{' . $parts[1];
		}
		return $og;
	}

	/**
	 * @return array<int,string>
	 */
	private static function system_contrast_rules() {
		$c = Email_Blocks::system_palette();
		return array(
			'.dknm-nlsg-system,.dknm-nlsg-system .dknm-nlsg-page,.dknm-nlsg-system .dknm-nlsg-page-bg{background-color:' . $c['page'] . '!important;color:' . $c['text'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-wrap,.dknm-nlsg-system .dknm-nlsg-bg{background-color:' . $c['surface'] . '!important;color:' . $c['text'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-text,.dknm-nlsg-system .dknm-nlsg-text a{color:' . $c['text'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-body{color:' . $c['text'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-muted,.dknm-nlsg-system .dknm-nlsg-legal,.dknm-nlsg-system .dknm-nlsg-legal a{color:' . $c['muted'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-eyebrow,.dknm-nlsg-system .dknm-nlsg-link,.dknm-nlsg-system .dknm-nlsg-content a{color:' . $c['link'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-pill{background-color:' . $c['pill_bg'] . '!important;color:' . $c['pill_text'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-card{background-color:' . $c['row'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-divider{border-top-color:' . $c['border'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-content,.dknm-nlsg-system .dknm-nlsg-content table,.dknm-nlsg-system .dknm-nlsg-content tr,.dknm-nlsg-system .dknm-nlsg-content td{background-color:' . $c['row'] . '!important;color:' . $c['text'] . '!important;border-color:' . $c['border'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-content th{background-color:' . $c['row'] . '!important;color:' . $c['label'] . '!important;border-color:' . $c['border'] . '!important}',
			'.dknm-nlsg-system .dknm-nlsg-btn,.dknm-nlsg-system .dknm-nlsg-btn-link{background-color:' . $c['button'] . '!important;color:' . $c['button_text'] . '!important}',
		);
	}

	/**
	 * @return string Meta color-scheme value.
	 */
	private static function scheme_token() {
		if ( 'dark' === self::$color_scheme ) {
			return 'dark';
		}
		if ( 'light' === self::$color_scheme ) {
			return 'light';
		}
		return 'light dark';
	}

	public static function action_url( $action, $token, $campaign_id = 0 ) {
		$page_id = (int) Settings::get()['preferences_page_id'];
		$base    = ( $page_id && 'publish' === get_post_status( $page_id ) ) ? get_permalink( $page_id ) : home_url( '/' );
		$args    = array(
			'token' => (string) $token,
		);
		if ( 'preferences' !== $action ) {
			$args['dknm_nlsg_action'] = $action;
		}
		if ( (int) $campaign_id > 0 ) {
			$args['c'] = (int) $campaign_id;
		}
		return add_query_arg( $args, $base ? $base : home_url( '/' ) );
	}
}
