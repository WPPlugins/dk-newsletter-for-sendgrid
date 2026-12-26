<?php
/**
 * SendGrid Mail Send transport. Uses the WordPress HTTP API.
 *
 * The request body matches the fields SendGrid\Mail\Mail serializes for
 * POST /v3/mail/send. Optional fields are omitted when empty. Dynamic
 * template data is sent only together with a template_id.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer {

	const ENDPOINT = 'https://api.sendgrid.com/v3/mail/send';

	/**
	 * Mail Send keys accepted on a message. Same set as Mail::jsonSerialize().
	 *
	 * @var array<int,string>
	 */
	const MESSAGE_KEYS = array(
		'personalizations',
		'from',
		'reply_to',
		'reply_to_list',
		'subject',
		'content',
		'attachments',
		'template_id',
		'sections',
		'headers',
		'categories',
		'custom_args',
		'send_at',
		'batch_id',
		'asm',
		'ip_pool_name',
		'substitutions',
		'mail_settings',
		'tracking_settings',
	);

	/**
	 * Ask SendGrid whether this key is accepted and can send mail. Does not send mail.
	 *
	 * @param string $key
	 * @return true|\WP_Error
	 */
	public static function check_key( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key || ! preg_match( '/^[A-Za-z0-9._-]+$/', $key ) ) {
			return new \WP_Error( 'dknm_nlsg_api_key', __( 'That API key is not a SendGrid key. It was not saved.', 'dk-newsletter-for-sendgrid' ) );
		}
		$response = wp_remote_get(
			'https://api.sendgrid.com/v3/scopes',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'dknm_nlsg_api_key', __( 'SendGrid could not be reached. The key was not saved.', 'dk-newsletter-for-sendgrid' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			return new \WP_Error( 'dknm_nlsg_api_key', __( 'SendGrid rejected that API key. It was not saved.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( 200 !== $code ) {
			return new \WP_Error(
				'dknm_nlsg_api_key',
				sprintf(
					/* translators: %d: HTTP status */
					__( 'SendGrid returned HTTP %d. The key was not saved.', 'dk-newsletter-for-sendgrid' ),
					$code
				)
			);
		}
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$scopes = ( is_array( $body ) && isset( $body['scopes'] ) && is_array( $body['scopes'] ) ) ? $body['scopes'] : array();
		if ( ! in_array( 'mail.send', $scopes, true ) ) {
			return new \WP_Error( 'dknm_nlsg_api_key', __( 'That API key cannot send mail. It was not saved.', 'dk-newsletter-for-sendgrid' ) );
		}
		return true;
	}

	/**
	 * Send rendered HTML. Each person is one personalization.
	 *
	 * A person may be the simple shape array( 'email', 'name', 'data' ) or the
	 * Mail Send personalization shape: to, cc, bcc, subject, headers,
	 * substitutions, dynamic_template_data, custom_args, send_at.
	 *
	 * Optional message fields travel in $meta under the same names as the API:
	 * reply_to, reply_to_list, attachments (file paths or API objects),
	 * sendgrid_template_id, sections, headers, categories, custom_args, send_at,
	 * batch_id, asm, ip_pool_name, substitutions, mail_settings,
	 * tracking_settings, content. sendgrid_template_id may replace content.
	 * meta template_id stays the local email id and is not sent to SendGrid.
	 *
	 * @param array<string,mixed> $meta Context plus any Mail Send fields.
	 * @return true|\WP_Error
	 */
	public static function send( $subject, $html, array $personalizations, array $meta = array() ) {
		if ( ! Settings::sending_enabled() ) {
			$error = new \WP_Error(
				'dknm_nlsg_sending_disabled',
				__( 'Sending is turned off. The message was not delivered.', 'dk-newsletter-for-sendgrid' )
			);
			self::record( 'blocked', $subject, $personalizations, $error->get_error_message(), $meta );
			return $error;
		}
		$settings = Settings::get();
		if ( '' === $settings['api_key'] ) {
			$error = new \WP_Error( 'dknm_nlsg_api_key', __( 'Add a SendGrid API key before sending.', 'dk-newsletter-for-sendgrid' ) );
			self::record( 'blocked', $subject, $personalizations, $error->get_error_message(), $meta );
			return $error;
		}
		if ( ! empty( $meta['commercial'] ) && ! Settings::preferences_ready() ) {
			$error = new \WP_Error(
				'dknm_nlsg_preferences_page',
				__( 'Publish the email preferences page before sending a marketing message. The message was not delivered.', 'dk-newsletter-for-sendgrid' )
			);
			self::record( 'blocked', $subject, $personalizations, $error->get_error_message(), $meta );
			return $error;
		}
		if ( ! empty( $meta['commercial'] ) && ! Settings::privacy_policy_ready() ) {
			$error = new \WP_Error(
				'dknm_nlsg_privacy_policy',
				__( 'Add a privacy policy URL before sending a marketing message. The message was not delivered.', 'dk-newsletter-for-sendgrid' )
			);
			self::record( 'blocked', $subject, $personalizations, $error->get_error_message(), $meta );
			return $error;
		}

		$sendgrid_template = isset( $meta['sendgrid_template_id'] ) ? (string) $meta['sendgrid_template_id'] : '';
		$message           = array(
			'personalizations' => self::personalizations( $personalizations, '' !== $sendgrid_template ),
			'from'             => self::address( $settings['from_email'], $settings['from_name'] ),
			'subject'          => (string) $subject,
		);
		if ( '' === $sendgrid_template ) {
			$message['content'] = isset( $meta['content'] ) && is_array( $meta['content'] )
				? $meta['content']
				: self::content( (string) $html );
		} else {
			$message['template_id'] = $sendgrid_template;
		}
		if ( ! empty( $settings['reply_to'] ) && empty( $meta['reply_to'] ) && empty( $meta['reply_to_list'] ) ) {
			$message['reply_to'] = self::address( $settings['reply_to'], '' );
		}
		foreach ( self::MESSAGE_KEYS as $key ) {
			if ( in_array( $key, array( 'personalizations', 'from', 'subject', 'content', 'template_id', 'attachments' ), true ) ) {
				continue;
			}
			if ( isset( $meta[ $key ] ) && ! isset( $message[ $key ] ) ) {
				$message[ $key ] = $meta[ $key ];
			}
		}
		if ( ! empty( $meta['attachments'] ) && is_array( $meta['attachments'] ) ) {
			$files = self::attachment_objects( $meta['attachments'] );
			if ( is_wp_error( $files ) ) {
				self::record( 'failed', $subject, $personalizations, $files->get_error_message(), $meta );
				return $files;
			}
			$message['attachments'] = $files;
		}

		$ready = self::prepare( $message );
		if ( is_wp_error( $ready ) ) {
			self::record( 'failed', $subject, $personalizations, $ready->get_error_message(), $meta );
			return $ready;
		}
		return self::post( $ready, $subject, $personalizations, $meta, $settings['api_key'] );
	}

	/**
	 * POST a Mail Send body that is already in API shape.
	 *
	 * @param array<string,mixed>                $message
	 * @param array<int,array<string,mixed>>     $personalizations
	 * @param array<string,mixed>                $meta
	 * @return true|\WP_Error
	 */
	private static function post( array $message, $subject, array $personalizations, array $meta, $key ) {
		$json = wp_json_encode( $message );
		if ( ! is_string( $json ) ) {
			$error = new \WP_Error( 'dknm_nlsg_json', __( 'The message could not be encoded for SendGrid.', 'dk-newsletter-for-sendgrid' ) );
			self::record( 'failed', $subject, $personalizations, $error->get_error_message(), $meta );
			return $error;
		}
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
					'User-Agent'    => 'dk-newsletter-for-sendgrid/' . DKNM_NLSG_VERSION . ';wordpress',
				),
				'body'    => $json,
			)
		);
		if ( is_wp_error( $response ) ) {
			self::record( 'failed', $subject, $personalizations, $response->get_error_message(), $meta );
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			$reason  = self::error_reason( wp_remote_retrieve_body( $response ) );
			$message = sprintf(
				/* translators: %d: HTTP status */
				__( 'SendGrid returned HTTP %d. The message was not accepted.', 'dk-newsletter-for-sendgrid' ),
				$code
			);
			if ( '' !== $reason ) {
				$message .= ' ' . $reason;
			}
			$error = new \WP_Error( 'dknm_nlsg_sendgrid', $message );
			self::record( 'failed', $subject, $personalizations, $error->get_error_message(), $meta );
			return $error;
		}
		$message_id = (string) wp_remote_retrieve_header( $response, 'x-message-id' );
		self::record( 'sent', $subject, $personalizations, $message_id, $meta );
		return true;
	}

	/**
	 * Drop empty Mail Send fields and enforce the rules the API rejects.
	 *
	 * @param array<string,mixed> $message
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function prepare( array $message ) {
		$out = array();
		foreach ( self::MESSAGE_KEYS as $key ) {
			if ( ! array_key_exists( $key, $message ) ) {
				continue;
			}
			$value = $message[ $key ];
			if ( null === $value || '' === $value || array() === $value ) {
				continue;
			}
			$out[ $key ] = $value;
		}
		if ( empty( $out['from']['email'] ) || ! is_email( $out['from']['email'] ) ) {
			return new \WP_Error( 'dknm_nlsg_from', __( 'Set a valid From address before sending.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( isset( $out['from']['name'] ) && '' === trim( (string) $out['from']['name'] ) ) {
			unset( $out['from']['name'] );
		}
		if ( empty( $out['personalizations'] ) || ! is_array( $out['personalizations'] ) ) {
			return new \WP_Error( 'dknm_nlsg_no_recipients', __( 'There is nobody to send this message to.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( count( $out['personalizations'] ) > 1000 ) {
			return new \WP_Error( 'dknm_nlsg_too_many', __( 'SendGrid accepts at most 1,000 personalizations in one request.', 'dk-newsletter-for-sendgrid' ) );
		}
		$template = ! empty( $out['template_id'] );
		foreach ( $out['personalizations'] as $index => $person ) {
			if ( ! $template && isset( $person['dynamic_template_data'] ) ) {
				unset( $out['personalizations'][ $index ]['dynamic_template_data'] );
			}
			$recipients = 0;
			foreach ( array( 'to', 'cc', 'bcc' ) as $field ) {
				if ( empty( $person[ $field ] ) || ! is_array( $person[ $field ] ) ) {
					continue;
				}
				$recipients += count( $person[ $field ] );
			}
			if ( 0 === $recipients ) {
				return new \WP_Error( 'dknm_nlsg_no_recipients', __( 'There is nobody to send this message to.', 'dk-newsletter-for-sendgrid' ) );
			}
		}
		$out['personalizations'] = array_values( $out['personalizations'] );
		if ( ! $template && '' === trim( (string) ( $out['subject'] ?? '' ) ) ) {
			$each = true;
			foreach ( $out['personalizations'] as $person ) {
				if ( '' === trim( (string) ( $person['subject'] ?? '' ) ) ) {
					$each = false;
				}
			}
			if ( ! $each ) {
				return new \WP_Error( 'dknm_nlsg_subject', __( 'The message needs a subject.', 'dk-newsletter-for-sendgrid' ) );
			}
		}
		if ( ! $template && empty( $out['content'] ) ) {
			return new \WP_Error( 'dknm_nlsg_content', __( 'The message has no body.', 'dk-newsletter-for-sendgrid' ) );
		}
		if ( ! empty( $out['content'] ) && is_array( $out['content'] ) ) {
			usort(
				$out['content'],
				static function ( $a, $b ) {
					$rank = array(
						'text/plain' => 0,
						'text/html'  => 1,
					);
					$left  = $rank[ $a['type'] ?? '' ] ?? 2;
					$right = $rank[ $b['type'] ?? '' ] ?? 2;
					return $left <=> $right;
				}
			);
		}
		if ( isset( $out['reply_to'], $out['reply_to_list'] ) ) {
			unset( $out['reply_to'] );
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $personalizations
	 * @return array<int,array<string,mixed>>
	 */
	private static function personalizations( array $personalizations, $allow_dynamic ) {
		$envelopes = array();
		foreach ( $personalizations as $person ) {
			if ( ! empty( $person['to'] ) && is_array( $person['to'] ) ) {
				$envelope = $person;
			} else {
				$email = isset( $person['email'] ) ? sanitize_email( (string) $person['email'] ) : '';
				if ( ! is_email( $email ) ) {
					continue;
				}
				$envelope = array(
					'to' => array( self::address( $email, (string) ( $person['name'] ?? '' ) ) ),
				);
				if ( $allow_dynamic && ! empty( $person['data'] ) && is_array( $person['data'] ) ) {
					$envelope['dynamic_template_data'] = $person['data'];
				}
				foreach ( array( 'cc', 'bcc', 'subject', 'headers', 'substitutions', 'custom_args', 'send_at' ) as $field ) {
					if ( isset( $person[ $field ] ) && '' !== $person[ $field ] && array() !== $person[ $field ] ) {
						$envelope[ $field ] = $person[ $field ];
					}
				}
			}
			$envelopes[] = $envelope;
		}
		return $envelopes;
	}

	/**
	 * Plain text first, then HTML, matching the library sample.
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function content( $html ) {
		$text = preg_replace( '/<\s*br\s*\/?\s*>/i', "\n", (string) $html );
		$text = preg_replace( '/<\/\s*p\s*>/i', "\n\n", (string) $text );
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( "/[ \t]+\n/", "\n", (string) preg_replace( "/\n{3,}/", "\n\n", $text ) ) );
		if ( '' === $text ) {
			$text = ' ';
		}
		return array(
			array(
				'type'  => 'text/plain',
				'value' => $text,
			),
			array(
				'type'  => 'text/html',
				'value' => (string) $html,
			),
		);
	}

	/**
	 * @param mixed $name
	 * @return array<string,string>
	 */
	private static function address( $email, $name ) {
		$address = array(
			'email' => sanitize_email( (string) $email ),
		);
		$name = trim( (string) $name );
		if ( '' !== $name ) {
			$address['name'] = $name;
		}
		return $address;
	}

	/**
	 * File paths become API attachment objects. Objects already in API shape pass through.
	 *
	 * @param array<int,mixed> $attachments
	 * @return array<int,array<string,string>>|\WP_Error
	 */
	private static function attachment_objects( array $attachments ) {
		$out = array();
		foreach ( $attachments as $attachment ) {
			if ( is_array( $attachment ) && ! empty( $attachment['content'] ) && ! empty( $attachment['filename'] ) ) {
				$out[] = $attachment;
				continue;
			}
			$path = (string) $attachment;
			if ( '' === $path || ! is_readable( $path ) ) {
				return new \WP_Error( 'dknm_nlsg_attachment', __( 'An attachment could not be read.', 'dk-newsletter-for-sendgrid' ) );
			}
			$size = filesize( $path );
			if ( false !== $size && $size > 20 * MB_IN_BYTES ) {
				return new \WP_Error( 'dknm_nlsg_attachment', __( 'An attachment is larger than SendGrid accepts.', 'dk-newsletter-for-sendgrid' ) );
			}
			$raw = file_get_contents( $path );
			if ( false === $raw ) {
				return new \WP_Error( 'dknm_nlsg_attachment', __( 'An attachment could not be read.', 'dk-newsletter-for-sendgrid' ) );
			}
			$type = wp_check_filetype( $path );
			$out[] = array(
				'content'     => base64_encode( $raw ),
				'type'        => ! empty( $type['type'] ) ? $type['type'] : 'application/octet-stream',
				'filename'    => wp_basename( $path ),
				'disposition' => 'attachment',
			);
		}
		return $out;
	}

	/**
	 * @return string
	 */
	private static function error_reason( $body ) {
		$decoded = json_decode( (string) $body, true );
		if ( ! is_array( $decoded ) || empty( $decoded['errors'] ) || ! is_array( $decoded['errors'] ) ) {
			return '';
		}
		$parts = array();
		foreach ( $decoded['errors'] as $error ) {
			if ( ! empty( $error['message'] ) ) {
				$parts[] = (string) $error['message'];
			}
		}
		return implode( ' ', $parts );
	}

	/**
	 * @param array<int,array<string,mixed>> $personalizations
	 * @param array<string,mixed>            $meta
	 */
	private static function record( $status, $subject, array $personalizations, $detail, array $meta ) {
		$emails = array();
		foreach ( $personalizations as $person ) {
			if ( ! empty( $person['email'] ) ) {
				$emails[] = (string) $person['email'];
			}
			if ( ! empty( $person['to'] ) && is_array( $person['to'] ) ) {
				foreach ( $person['to'] as $to ) {
					if ( is_array( $to ) && ! empty( $to['email'] ) ) {
						$emails[] = (string) $to['email'];
					}
				}
			}
		}
		Log::add(
			array(
				'context'     => (string) ( $meta['context'] ?? 'send' ),
				'status'      => $status,
				'subject'     => $subject,
				'emails'      => $emails,
				'recipients'  => count( $emails ),
				'campaign_id' => (int) ( $meta['campaign_id'] ?? 0 ),
				'template_id' => (int) ( $meta['template_id'] ?? 0 ),
				'detail'      => $detail,
			)
		);
	}
}
