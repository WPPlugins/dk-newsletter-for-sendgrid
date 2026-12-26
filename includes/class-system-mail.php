<?php
/**
 * Optional wp_mail route through SendGrid. Idle while sending is off.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class System_Mail {

	/**
	 * @param null|bool        $short_circuit Returning true skips PHP mail.
	 * @param array<string,mixed> $atts wp_mail arguments.
	 * @return null|bool
	 */
	public function route( $short_circuit, $atts ) {
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		$settings = Settings::get();
		if ( empty( $settings['route_system_mail'] ) || ! Settings::sending_enabled() ) {
			return null;
		}

		$template = Settings::system_email();
		if ( ! $template ) {
			return null;
		}

		$headers = $this->header_map( $atts['headers'] ?? '' );
		$tos     = isset( $atts['to'] ) ? (array) $atts['to'] : array();
		$to      = array();
		foreach ( $tos as $recipient ) {
			$email = $this->address_only( $recipient );
			if ( ! is_email( $email ) ) {
				continue;
			}
			$row = array( 'email' => $email );
			$name = $this->name_only( $recipient );
			if ( '' !== $name ) {
				$row['name'] = $name;
			}
			$to[] = $row;
		}
		if ( ! $to ) {
			return null;
		}

		$subject = isset( $atts['subject'] ) ? (string) $atts['subject'] : '';
		$message = isset( $atts['message'] ) ? (string) $atts['message'] : '';
		$key     = Messages::match( $subject, $message );
		if ( 'generic' !== $key ) {
			$vars = Messages::vars_from_mail( $key, $subject, $message );
			if ( '' === $vars['email'] ) {
				$vars['email'] = $to[0]['email'];
			}
			$message = Messages::html( $key, $vars );
			$next    = Messages::subject( $key, $vars );
			if ( '' !== $next ) {
				$subject = $next;
			}
		} elseif ( $this->is_html( $headers['content_type'], $message ) ) {
			$message = Messages::html_from_html( $message );
		} else {
			$message = Messages::html_from_plain( $message );
		}
		$subject = Messages::unlink( $subject );
		$html = Renderer::system_document( $template, $subject, $message, $to[0]['email'], true );
		$person  = array(
			'to' => $to,
		);
		if ( $headers['cc'] ) {
			$person['cc'] = $headers['cc'];
		}
		if ( $headers['bcc'] ) {
			$person['bcc'] = $headers['bcc'];
		}
		$meta = array(
			'context'     => 'system',
			'attachments' => isset( $atts['attachments'] ) ? (array) $atts['attachments'] : array(),
		);
		if ( is_email( $headers['reply_to'] ) ) {
			$meta['reply_to'] = array( 'email' => $headers['reply_to'] );
		}

		$result = Mailer::send(
			$subject,
			$html,
			array( $person ),
			$meta
		);
		if ( is_wp_error( $result ) ) {
			return null;
		}
		return true;
	}

	/**
	 * @param mixed $headers
	 * @return array{cc:array<int,array<string,string>>,bcc:array<int,array<string,string>>,reply_to:string,content_type:string}
	 */
	private function header_map( $headers ) {
		if ( is_string( $headers ) ) {
			$headers = preg_split( '/\r\n|\n|\r/', $headers );
		}
		$map = array(
			'cc'           => array(),
			'bcc'          => array(),
			'reply_to'     => '',
			'content_type' => '',
		);
		foreach ( (array) $headers as $header ) {
			if ( ! is_string( $header ) || false === strpos( $header, ':' ) ) {
				continue;
			}
			list( $name, $value ) = explode( ':', $header, 2 );
			$name  = strtolower( trim( $name ) );
			$value = trim( $value );
			if ( 'cc' === $name || 'bcc' === $name ) {
				foreach ( explode( ',', $value ) as $address ) {
					$email = $this->address_only( $address );
					if ( is_email( $email ) ) {
						$row = array( 'email' => $email );
						$who = $this->name_only( $address );
						if ( '' !== $who ) {
							$row['name'] = $who;
						}
						$map[ $name ][] = $row;
					}
				}
			} elseif ( 'reply-to' === $name ) {
				$map['reply_to'] = $this->address_only( $value );
			} elseif ( 'content-type' === $name ) {
				$mime = strtolower( trim( strtok( $value, ';' ) ) );
				if ( 'text/html' === $mime || 'text/plain' === $mime ) {
					$map['content_type'] = $mime;
				}
			}
		}
		return $map;
	}

	/**
	 * Formidable and other HTML notifications set Content-Type. A missing
	 * type is HTML only when the body already contains markup.
	 */
	private function is_html( $content_type, $message ) {
		if ( 'text/html' === $content_type ) {
			return true;
		}
		if ( 'text/plain' === $content_type ) {
			return false;
		}
		return (bool) preg_match( '/<(?:table|div|p|html|body|br|h[1-6]|ul|ol)\b/i', (string) $message );
	}

	private function address_only( $to ) {
		if ( preg_match( '/<([^>]+)>/', (string) $to, $match ) ) {
			return sanitize_email( $match[1] );
		}
		return sanitize_email( $to );
	}

	private function name_only( $to ) {
		if ( preg_match( '/^\s*"?([^"<]+)"?\s*</', (string) $to, $match ) ) {
			return trim( $match[1] );
		}
		return '';
	}
}
