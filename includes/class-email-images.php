<?php
/**
 * Keeps images inserted into emails as PNG, GIF, or JPEG.
 *
 * WebP is not shown by most mail clients. Uploads from the email and campaign
 * editors are limited to those three types, and converters are asked to leave
 * the file alone.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Images {

	public static function register() {
		add_filter( 'plupload_default_params', array( __CLASS__, 'plupload_params' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'limit_mimes' ), 9999 );
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'reject_other_types' ) );
		add_filter( 'wp_handle_upload', array( __CLASS__, 'restore_raster' ), 100 );
		add_filter( 'wp_handle_sideload', array( __CLASS__, 'restore_raster' ), 100 );
		add_filter( 'image_editor_output_format', array( __CLASS__, 'output_format' ) );
		add_filter( 'mtz_opt_skip_webp', array( __CLASS__, 'skip_webp' ) );
	}

	/**
	 * @param array<string,string> $params
	 * @return array<string,string>
	 */
	public static function plupload_params( $params ) {
		if ( self::on_editor_screen() && current_user_can( 'manage_dknm_nlsg' ) ) {
			$params['dknm_nlsg_email_image'] = '1';
		}
		return $params;
	}

	/**
	 * @param array<string,string> $mimes
	 * @return array<string,string>
	 */
	public static function limit_mimes( $mimes ) {
		if ( ! self::should_limit() ) {
			return $mimes;
		}
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
		);
	}

	/**
	 * @param array<string,mixed> $file
	 * @return array<string,mixed>
	 */
	public static function reject_other_types( $file ) {
		if ( ! self::is_email_upload() || ! empty( $file['error'] ) ) {
			return $file;
		}
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		$type    = isset( $checked['type'] ) ? $checked['type'] : '';
		if ( ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/gif' ), true ) ) {
			$file['error'] = __( 'Email images must be a PNG, GIF, or JPEG. WebP is not displayed by most email clients.', 'dk-newsletter-for-sendgrid' );
		}
		return $file;
	}

	/**
	 * If a converter already replaced the upload with WebP, write a JPEG beside it and drop the WebP.
	 *
	 * @param array<string,mixed> $upload
	 * @return array<string,mixed>
	 */
	public static function restore_raster( $upload ) {
		if ( ! self::is_email_upload() || empty( $upload['file'] ) || 'image/webp' !== ( $upload['type'] ?? '' ) ) {
			return $upload;
		}
		$editor = wp_get_image_editor( $upload['file'] );
		if ( is_wp_error( $editor ) ) {
			return $upload;
		}
		$dir  = dirname( $upload['file'] );
		$base = preg_replace( '/\.webp$/i', '', wp_basename( $upload['file'] ) );
		$name = wp_unique_filename( $dir, $base . '.jpg' );
		$saved = $editor->save( trailingslashit( $dir ) . $name, 'image/jpeg' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return $upload;
		}
		wp_delete_file( $upload['file'] );
		$upload['file'] = $saved['path'];
		$upload['url']  = trailingslashit( dirname( (string) $upload['url'] ) ) . wp_basename( $saved['path'] );
		$upload['type'] = 'image/jpeg';
		return $upload;
	}

	/**
	 * @param array<string,string> $formats
	 * @return array<string,string>
	 */
	public static function output_format( $formats ) {
		if ( ! self::is_email_upload() ) {
			return $formats;
		}
		unset( $formats['image/jpeg'], $formats['image/png'], $formats['image/gif'] );
		$formats['image/webp'] = 'image/jpeg';
		return $formats;
	}

	/**
	 * @param bool $skip
	 */
	public static function skip_webp( $skip ) {
		if ( $skip || self::is_email_upload() ) {
			return true;
		}
		return $skip;
	}

	public static function on_editor_screen() {
		if ( ! is_admin() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, array( 'dknm-nlsg-emails', 'dknm-nlsg-campaigns' ), true );
	}

	public static function is_email_upload() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_REQUEST['dknm_nlsg_email_image'] ) && '1' === sanitize_text_field( wp_unslash( $_REQUEST['dknm_nlsg_email_image'] ) );
	}

	private static function should_limit() {
		if ( ! current_user_can( 'manage_dknm_nlsg' ) ) {
			return false;
		}
		return self::on_editor_screen() || self::is_email_upload();
	}
}
