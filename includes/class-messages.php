<?php
/**
 * Standard message copy. The email template only supplies the layout.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Messages {

	const OPTION = 'dknm_nlsg_messages';

	/**
	 * @return array<string,array{label:string,help:string,subject:string,body:string}>
	 */
	public static function definitions() {
		return array(
			'confirm'            => array(
				'label'   => __( 'Double opt-in', 'dk-newsletter-for-sendgrid' ),
				'help'    => __( 'Sent when double opt-in is on. Tags: {first_name} {email} {site_name} {confirm_url}.', 'dk-newsletter-for-sendgrid' ),
				'subject' => __( 'Confirm your subscription to {site_name}', 'dk-newsletter-for-sendgrid' ),
				'body'    => __( "Hi {first_name},\n\nConfirm your address to receive email from {site_name}.\n\n{button:Confirm subscription|{confirm_url}}\n\nIf you did not ask for this, you can ignore this message.", 'dk-newsletter-for-sendgrid' ),
			),
			'confirm_reminder'   => array(
				'label'   => __( 'Opt-in reminder', 'dk-newsletter-for-sendgrid' ),
				'help'    => __( 'Sent once a day while a subscriber is pending, when Opt-in reminders is on (Subscribers tab). Tags: {first_name} {email} {site_name} {confirm_url} {days_left} {days_left_text} ("3 days" or "1 day") {deadline_note} (the days-left sentence, or the final-reminder sentence) {final_label} ("Final reminder: " on the last one, otherwise empty) {reminder_number} {reminder_total}.', 'dk-newsletter-for-sendgrid' ),
				'subject' => __( '{final_label}Please confirm your subscription to {site_name}', 'dk-newsletter-for-sendgrid' ),
				'body'    => __( "Hi {first_name},\n\nYou asked to receive email from {site_name}, but your address is not confirmed yet. We will not send you anything until you confirm.\n\n{deadline_note}\n\n{button:Confirm subscription|{confirm_url}}\n\nIf you did not ask for this, you can ignore this message.", 'dk-newsletter-for-sendgrid' ),
			),
			'password_reset'     => array(
				'label'   => __( 'Lost password', 'dk-newsletter-for-sendgrid' ),
				'help'    => __( 'Replaces the WordPress password email. Tags: {site_name} {user_login} {reset_url} {requester_note}.', 'dk-newsletter-for-sendgrid' ),
				'subject' => __( '[{site_name}] Password Reset', 'dk-newsletter-for-sendgrid' ),
				'body'    => __( "Someone requested a password reset for {user_login} on {site_name}.\n\nIf you did not ask for this, you can ignore this message. Nothing will change.\n\n{button:Reset password|{reset_url}}\n\n{requester_note}", 'dk-newsletter-for-sendgrid' ),
			),
			'new_user'           => array(
				'label'   => __( 'New account', 'dk-newsletter-for-sendgrid' ),
				'help'    => __( 'Replaces the login-details email sent to a new account. Tags: {site_name} {user_login} {reset_url}.', 'dk-newsletter-for-sendgrid' ),
				'subject' => __( '[{site_name}] Login Details', 'dk-newsletter-for-sendgrid' ),
				'body'    => __( "An account was created for you on {site_name}.\n\nUsername: {user_login}\n\n{button:Set your password|{reset_url}}", 'dk-newsletter-for-sendgrid' ),
			),
			'new_user_admin'     => array(
				'label'   => __( 'New account, to the admin', 'dk-newsletter-for-sendgrid' ),
				'help'    => __( 'Replaces the new-account notice sent to the site admin. Tags: {site_name} {user_login} {email}.', 'dk-newsletter-for-sendgrid' ),
				'subject' => __( '[{site_name}] New User Registration', 'dk-newsletter-for-sendgrid' ),
				'body'    => __( "A new account was registered on {site_name}.\n\nUsername: {user_login}\nEmail: {email}", 'dk-newsletter-for-sendgrid' ),
			),
			'comment_moderation' => array(
				'label'   => __( 'Comment moderation', 'dk-newsletter-for-sendgrid' ),
				'help'    => __( 'Replaces the moderation email. Tags: {site_name} {post_title} {author_line} {comment} {post_url} {approve_url} {trash_url} {spam_url} {waiting_note} {moderation_url}.', 'dk-newsletter-for-sendgrid' ),
				'subject' => __( '[{site_name}] Please moderate: "{post_title}"', 'dk-newsletter-for-sendgrid' ),
				'body'    => __( "A new comment on \"{post_title}\" is waiting for your approval.\n\n{author_line}\n\n{comment}\n\n{button:View post|{post_url}}\n\n{button:Approve|{approve_url}}\n\n{button:Trash|{trash_url}}\n\n{button:Spam|{spam_url}}\n\n{waiting_note}\n\n{button:Moderation panel|{moderation_url}}", 'dk-newsletter-for-sendgrid' ),
			),
		);
	}

	/**
	 * @return array{label:string,help:string,subject:string,body:string}
	 */
	public static function get( $key ) {
		$definitions = self::definitions();
		$key         = (string) $key;
		$row         = isset( $definitions[ $key ] ) ? $definitions[ $key ] : array(
			'label'   => '',
			'help'    => '',
			'subject' => '',
			'body'    => '',
		);
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) || empty( $stored[ $key ] ) || ! is_array( $stored[ $key ] ) ) {
			return $row;
		}
		$subject = trim( (string) ( $stored[ $key ]['subject'] ?? '' ) );
		$body    = trim( (string) ( $stored[ $key ]['body'] ?? '' ) );
		if ( '' !== $subject ) {
			$row['subject'] = $subject;
		}
		if ( '' !== $body ) {
			$row['body'] = $body;
		}
		return $row;
	}

	/**
	 * @param array<string,mixed> $posted
	 */
	public static function save( array $posted ) {
		$current = get_option( self::OPTION, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		$posted = wp_unslash( $posted );
		foreach ( self::definitions() as $key => $default ) {
			if ( empty( $posted[ $key ] ) || ! is_array( $posted[ $key ] ) ) {
				continue;
			}
			$subject = sanitize_text_field( (string) ( $posted[ $key ]['subject'] ?? '' ) );
			$body    = sanitize_textarea_field( (string) ( $posted[ $key ]['body'] ?? '' ) );
			if ( '' === $subject ) {
				$subject = $default['subject'];
			}
			if ( '' === trim( $body ) ) {
				$body = $default['body'];
			}
			$current[ $key ] = array(
				'subject' => $subject,
				'body'    => $body,
			);
		}
		update_option( self::OPTION, $current, false );
	}

	/**
	 * Which standard message a WordPress email is, or generic.
	 */
	public static function match( $subject, $message ) {
		$subject = (string) $subject;
		$message = (string) $message;
		if ( false !== stripos( $subject, 'Please moderate' ) || ( false !== stripos( $message, 'comment.php' ) && false !== stripos( $message, 'action=approve' ) ) ) {
			return 'comment_moderation';
		}
		if ( false !== stripos( $subject, 'New User Registration' ) || false !== stripos( $message, 'New user registration on your site' ) ) {
			return 'new_user_admin';
		}
		$reset = false !== stripos( $subject, 'Password Reset' ) || false !== stripos( $message, 'password reset' ) || false !== stripos( $message, 'If this was a mistake' );
		$new   = false !== stripos( $subject, 'Login Details' ) || false !== stripos( $message, 'To set your password' );
		if ( ! $reset && ( $new || ( false !== stripos( $message, 'action=rp' ) && false === stripos( $message, 'Username:' ) ) ) ) {
			return 'new_user';
		}
		if ( $reset || false !== stripos( $message, 'action=rp' ) ) {
			return 'password_reset';
		}
		return 'generic';
	}

	/**
	 * @return array<string,string>
	 */
	public static function vars_from_mail( $key, $subject, $message ) {
		unset( $key );
		$message = str_replace( array( "\r\n", "\r" ), "\n", (string) $message );
		$vars    = self::sample_vars();
		foreach ( $vars as $name => $value ) {
			unset( $value );
			$vars[ $name ] = '';
		}
		$vars['site_name'] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( preg_match( '/Username:\s*(.+)/i', $message, $match ) ) {
			$vars['user_login'] = trim( $match[1] );
		}
		if ( preg_match( '/^Email:\s*(.+)$/mi', $message, $match ) ) {
			$vars['email'] = trim( $match[1] );
		}
		if ( preg_match( '#https?://\S+action=rp\S*#i', $message, $match ) ) {
			$vars['reset_url'] = self::clean_url( $match[0] );
		}
		if ( '' === $vars['user_login'] && '' !== $vars['reset_url'] ) {
			$query = wp_parse_url( $vars['reset_url'], PHP_URL_QUERY );
			$args  = array();
			parse_str( (string) $query, $args );
			if ( ! empty( $args['login'] ) ) {
				$vars['user_login'] = (string) $args['login'];
			}
		}
		if ( preg_match_all( '#https?://[^\s<>"\']+#', $message, $found ) ) {
			foreach ( $found[0] as $url ) {
				$url = self::clean_url( $url );
				if ( '' === $url ) {
					continue;
				}
				if ( false !== strpos( $url, 'action=approve' ) ) {
					$vars['approve_url'] = $url;
				} elseif ( false !== strpos( $url, 'action=trash' ) || false !== strpos( $url, 'action=delete' ) ) {
					$vars['trash_url'] = $url;
				} elseif ( false !== strpos( $url, 'action=spam' ) ) {
					$vars['spam_url'] = $url;
				} elseif ( false !== strpos( $url, 'edit-comments.php' ) ) {
					$vars['moderation_url'] = $url;
				} elseif ( '' === $vars['post_url'] && false === strpos( $url, '/wp-admin/' ) && false === strpos( $url, 'wp-login.php' ) ) {
					$vars['post_url'] = $url;
				}
			}
		}
		if ( preg_match( '/Please moderate:\s*"(.+)"/', (string) $subject, $match ) ) {
			$vars['post_title'] = $match[1];
		} elseif ( preg_match( '/"([^"]+)"/', $message, $match ) ) {
			$vars['post_title'] = $match[1];
		}
		$author = '';
		if ( preg_match( '/Author:\s*(.+?)\s*\(IP address:/i', $message, $match ) ) {
			$author = trim( $match[1] );
		} elseif ( preg_match( '/Website:\s*(.+?)\s*\(IP address:/i', $message, $match ) ) {
			$author = trim( $match[1] );
		}
		if ( '' !== $author ) {
			$vars['author_line'] = sprintf(
				/* translators: %s: comment author name */
				__( '%s wrote:', 'dk-newsletter-for-sendgrid' ),
				$author
			);
		}
		if ( preg_match( '/(?:Comment|Trackback excerpt|Pingback excerpt):\s*(.+?)(?:\n\nApprove it:|\n\nTrash it:|\n\nDelete it:|\n\nSpam it:)/s', $message, $match ) ) {
			$vars['comment'] = trim( $match[1] );
		}
		if ( preg_match( '/originated from the IP address\s+(\S+)/i', $message, $match ) ) {
			$vars['requester_note'] = sprintf(
				/* translators: %s: IP address */
				__( 'This request came from %s.', 'dk-newsletter-for-sendgrid' ),
				rtrim( $match[1], '.' )
			);
		}
		if ( preg_match( '/Currently .+moderation panel:/i', $message, $match ) ) {
			$vars['waiting_note'] = trim( preg_replace( '/\s+/', ' ', $match[0] ) );
		}
		return $vars;
	}

	/**
	 * @return array<string,string>
	 */
	public static function sample_vars() {
		return array(
			'site_name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'first_name'     => __( 'Reader', 'dk-newsletter-for-sendgrid' ),
			'last_name'      => '',
			'email'          => 'reader@example.com',
			'user_login'     => 'reader',
			'confirm_url'    => 'https://example.com/confirm',
			'days_left'      => '3',
			'days_left_text' => __( '3 days', 'dk-newsletter-for-sendgrid' ),
			'deadline_note'  => __( 'You have 3 days left to confirm before we stop asking.', 'dk-newsletter-for-sendgrid' ),
			'final_label'    => '',
			'reminder_number' => '1',
			'reminder_total' => '3',
			'reset_url'      => 'https://example.com/wp-login.php?action=rp&key=sample&login=reader',
			'post_title'     => __( 'A sample post', 'dk-newsletter-for-sendgrid' ),
			'author_line'    => __( 'A reader wrote:', 'dk-newsletter-for-sendgrid' ),
			'comment'        => __( 'This is the comment.', 'dk-newsletter-for-sendgrid' ),
			'post_url'       => 'https://example.com/sample-post',
			'approve_url'    => 'https://example.com/wp-admin/comment.php?action=approve&c=1',
			'trash_url'      => 'https://example.com/wp-admin/comment.php?action=trash&c=1',
			'spam_url'       => 'https://example.com/wp-admin/comment.php?action=spam&c=1',
			'moderation_url' => 'https://example.com/wp-admin/edit-comments.php?comment_status=moderated',
			'requester_note' => __( 'This request came from 203.0.113.10.', 'dk-newsletter-for-sendgrid' ),
			'waiting_note'   => __( 'Currently 1 comment is waiting for approval. Please visit the moderation panel:', 'dk-newsletter-for-sendgrid' ),
		);
	}

	/**
	 * @param array<string,string> $vars
	 */
	public static function subject( $key, array $vars ) {
		return trim( self::fill_plain( (string) self::get( $key )['subject'], $vars ) );
	}

	/**
	 * @param array<string,string> $vars
	 */
	public static function html( $key, array $vars ) {
		return self::render_body( (string) self::get( $key )['body'], $vars );
	}

	/**
	 * HTML WordPress mail, such as a Formidable notification. Kept as markup
	 * inside the transactional layout. wpautop drops the closing paragraph
	 * tag before a table cell, which would otherwise show the value inside
	 * an open paragraph.
	 */
	public static function html_from_html( $message ) {
		$message = (string) $message;
		if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $message, $match ) ) {
			$message = $match[1];
		}
		$message = preg_replace( '/<!DOCTYPE[^>]*>/i', '', $message );
		$message = preg_replace( '/<\/?(?:html|head|body)\b[^>]*>/i', '', (string) $message );
		$message = preg_replace( '#<p(?:\s[^>]*)?>([^<]*)</(td|th)>#i', '$1</$2>', (string) $message );
		$message = preg_replace( '#<(script|style|iframe|object)\b[^>]*>.*?</\1>#is', '', (string) $message );
		$allowed = wp_kses_allowed_html( 'post' );
		$extra   = array(
			'style'       => true,
			'align'       => true,
			'valign'      => true,
			'width'       => true,
			'height'      => true,
			'bgcolor'     => true,
			'cellpadding' => true,
			'cellspacing' => true,
			'border'      => true,
			'role'        => true,
			'colspan'     => true,
			'rowspan'     => true,
		);
		foreach ( array( 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'div', 'p', 'span', 'a', 'img', 'h1', 'h2', 'h3' ) as $tag ) {
			if ( ! isset( $allowed[ $tag ] ) || ! is_array( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = array();
			}
			$allowed[ $tag ] = array_merge( $allowed[ $tag ], $extra );
		}
		$allowed['img']['src'] = true;
		$allowed['img']['alt'] = true;
		return trim( wp_kses( (string) $message, $allowed ) );
	}

	/**
	 * Button label for a link in plain WordPress mail. $text is the "Label:" before
	 * the URL, or (when $standalone) the line above a bare URL.
	 */
	private static function link_label( $text, $url, $standalone = false ) {
		$text = trim( (string) $text );
		$key  = strtolower( rtrim( $text, ': ' ) );
		$map  = array(
			'permalink'  => __( 'View comment', 'dk-newsletter-for-sendgrid' ),
			'approve it' => __( 'Approve comment', 'dk-newsletter-for-sendgrid' ),
			'trash it'   => __( 'Trash comment', 'dk-newsletter-for-sendgrid' ),
			'delete it'  => __( 'Delete comment', 'dk-newsletter-for-sendgrid' ),
			'spam it'    => __( 'Mark as spam', 'dk-newsletter-for-sendgrid' ),
			'url'        => __( 'Visit website', 'dk-newsletter-for-sendgrid' ),
			'website'    => __( 'Visit website', 'dk-newsletter-for-sendgrid' ),
		);
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		if ( ! $standalone ) {
			return $text;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$frag = (string) wp_parse_url( $url, PHP_URL_FRAGMENT );
		$qry  = (string) wp_parse_url( $url, PHP_URL_QUERY );
		if ( 'comments' === $frag || false !== stripos( $key, 'all comments' ) ) {
			return __( 'View comments', 'dk-newsletter-for-sendgrid' );
		}
		if ( false !== stripos( $key, 'moderation' ) || ( false !== strpos( $path, 'edit-comments.php' ) && false !== strpos( $qry, 'moderated' ) ) ) {
			return __( 'Moderate comments', 'dk-newsletter-for-sendgrid' );
		}
		if ( false !== strpos( $path, 'edit-comments.php' ) || 0 === strpos( $frag, 'comment-' ) ) {
			return __( 'View comment', 'dk-newsletter-for-sendgrid' );
		}
		if ( false !== stripos( $key, 'reset' ) || false !== strpos( $qry, 'action=rp' ) ) {
			return __( 'Reset password', 'dk-newsletter-for-sendgrid' );
		}
		if ( false !== strpos( $path, 'wp-login.php' ) || false !== strpos( $path, '/wp-admin' ) ) {
			return __( 'Log in', 'dk-newsletter-for-sendgrid' );
		}
		if ( false !== stripos( $key, 'post' ) && false === strpos( $path, '/wp-admin' ) ) {
			return __( 'View post', 'dk-newsletter-for-sendgrid' );
		}
		if ( preg_match( '/^(?:to |please )?(?:view|see|visit|open|review|read)\b/i', $key ) && strlen( $key ) <= 40 ) {
			return ucfirst( $key );
		}
		return __( 'Open link', 'dk-newsletter-for-sendgrid' );
	}

	/**
	 * Plain WordPress mail. A link becomes a button with the address under it.
	 */
	public static function html_from_plain( $message ) {
		$message = str_replace( array( "\r\n", "\r" ), "\n", (string) $message );
		$lines   = explode( "\n", $message );
		$html    = '';
		$buffer  = array();
		$prev    = '';
		$flush   = function () use ( &$buffer, &$html ) {
			if ( ! $buffer ) {
				return;
			}
			$text   = trim( implode( "\n", $buffer ) );
			$buffer = array();
			if ( '' === $text ) {
				return;
			}
			$html .= self::paragraph( $text );
		};
		foreach ( $lines as $line ) {
			$trim = trim( $line );
			if ( preg_match( '/^(.{1,80}?):\s+(https?:\/\/\S+)$/', $trim, $match ) ) {
				$flush();
				$html .= self::button( self::link_label( $match[1], $match[2] ), $match[2] );
				$prev  = '';
				continue;
			}
			if ( preg_match( '/^https?:\/\/\S+$/', $trim ) ) {
				$flush();
				$html .= self::button( self::link_label( $prev, $trim, true ), $trim );
				$prev  = '';
				continue;
			}
			if ( '' === $trim ) {
				$flush();
				continue;
			}
			$buffer[] = $line;
			$prev     = $trim;
		}
		$flush();
		return $html;
	}

	/**
	 * @param array<string,string> $vars
	 */
	private static function render_body( $body, array $vars ) {
		$body  = str_replace( array( "\r\n", "\r" ), "\n", (string) $body );
		$lines = explode( "\n", $body );
		$html  = '';
		$buf   = array();
		$flush = function () use ( &$buf, &$html, $vars ) {
			if ( ! $buf ) {
				return;
			}
			$text = trim( self::fill_plain( implode( "\n", $buf ), $vars ) );
			$buf  = array();
			if ( '' === $text ) {
				return;
			}
			$html .= self::paragraph( $text );
		};
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\{button:\s*([^|{}]+?)\s*\|(?:\{([A-Za-z0-9_]+)\}|(https?:\/\/\S+))\}\s*$/', trim( $line ), $match ) ) {
				$flush();
				$url = '';
				if ( ! empty( $match[2] ) ) {
					$url = (string) ( $vars[ $match[2] ] ?? '' );
				} elseif ( ! empty( $match[3] ) ) {
					$url = $match[3];
				}
				$html .= self::button( $match[1], $url );
				continue;
			}
			if ( '' === trim( $line ) ) {
				$flush();
				continue;
			}
			$buf[] = $line;
		}
		$flush();
		return $html;
	}

	/**
	 * @param array<string,string> $vars
	 */
	private static function fill_plain( $text, array $vars ) {
		$map = array();
		foreach ( $vars as $name => $value ) {
			$map[ '{' . $name . '}' ] = (string) $value;
		}
		return strtr( (string) $text, $map );
	}

	private static function paragraph( $text ) {
		return '<p class="dknm-nlsg-body" style="margin:0 0 16px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#334155;">' . nl2br( esc_html( self::unlink( $text ) ) ) . '</p>';
	}

	/**
	 * Email-safe button, then the address in small type. An empty link is omitted.
	 */
	private static function button( $label, $url ) {
		$label = trim( wp_strip_all_tags( (string) $label ) );
		$url   = self::clean_url( $url );
		$href  = $url ? esc_url( $url ) : '';
		if ( '' === $label || '' === $href ) {
			return '';
		}
		$shown = esc_html( $url );
		$font  = 'font-family:\'Open Sans\',Helvetica,Arial,sans-serif;';
		return '<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" style="width:100%;margin:0 0 6px 0;"><tr><td align="center" style="text-align:center;">'
			. '<table align="center" cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 auto;"><tr><td class="dknm-nlsg-btn" align="center" bgcolor="#1880BA" style="border-radius:8px;background-color:#1880BA;"><a href="' . $href . '" class="dknm-nlsg-btn-link" style="display:inline-block;padding:12px 22px;' . $font . 'font-size:15px;font-weight:700;line-height:1;color:#ffffff;text-decoration:none;border-radius:8px;background-color:#1880BA;border:1px solid #1880BA;">' . esc_html( $label ) . '</a></td></tr></table>'
			. '</td></tr></table>'
			. '<p class="dknm-nlsg-muted" align="center" style="margin:0 0 16px 0;text-align:center;' . $font . 'font-size:12px;line-height:1.45;color:#64748b;word-break:break-all;"><a href="' . $href . '" class="dknm-nlsg-muted" style="color:#64748b;text-decoration:underline;">' . $shown . '</a></p>';
	}

	/**
	 * Stops mail clients from auto-linking domain-like words (e.g. "Siteimprove.ai")
	 * with a zero-width space after a dot between letters. Real URLs, www. hosts
	 * and email addresses are left alone.
	 */
	public static function unlink( $text ) {
		return (string) preg_replace_callback(
			'/\S+/u',
			function ( $m ) {
				$word = $m[0];
				if ( false !== strpos( $word, '://' ) || false !== strpos( $word, '@' ) || 0 === stripos( ltrim( $word, '("\'<' ), 'www.' ) ) {
					return $word;
				}
				return preg_replace( '/(?<=[A-Za-z0-9])\.(?=[A-Za-z])/', ".\u{200B}", $word );
			},
			(string) $text
		);
	}

	private static function clean_url( $url ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
		$url = rtrim( $url, " \t\r\n).,>\"'" );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		return $url;
	}
}
