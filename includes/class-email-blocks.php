<?php
/**
 * Email blocks. The editor stores block comments. Rendering writes table HTML
 * with inline light colors. Dark mode and the narrow layout live in the document head.
 *
 * @package DKNM\NewsletterForSendGrid
 */

namespace DKNM\NewsletterForSendGrid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Blocks {

	/** @var array{font:string,family:string,text:string,link:string,background:string,width:int}|null */
	private static $theme = null;

	/** @var bool */
	private static $ready = false;

	/** @var array<string,array<string,mixed>> */
	private static $extras = array();

	/**
	 * Register one email block from another plugin.
	 *
	 * Call this during `dknm_nlsg_register_email_blocks` (the legacy hook `wpsg_register_email_blocks` still runs). The editor keeps the block,
	 * and `do_blocks` runs `render_callback` when the message is built.
	 *
	 * @param array{name:string,title:string,render_callback:callable,icon?:string,description?:string,category?:string,category_title?:string,attributes?:array<string,mixed>,fields?:array<int,array<string,mixed>>,parent?:array<int,string>} $block
	 */
	public static function register_extra( array $block ) {
		$name = isset( $block['name'] ) ? (string) $block['name'] : '';
		if ( ! preg_match( '/^[a-z0-9-]+\/[a-z0-9-]+$/', $name ) || 0 === strpos( $name, 'dknm-nlsg/' ) ) {
			return;
		}
		if ( empty( $block['title'] ) || ! is_callable( $block['render_callback'] ?? null ) ) {
			return;
		}
		self::$extras[ $name ] = $block;
		if ( self::$ready ) {
			self::register_one_extra( $block );
		}
	}

	/**
	 * @return array<int,string>
	 */
	public static function extra_names() {
		return array_keys( self::$extras );
	}

	/**
	 * True when stored content is email block markup, including blocks from another plugin.
	 *
	 * @param string $html
	 */
	public static function is_block_markup( $html ) {
		$html = (string) $html;
		if ( false !== strpos( $html, 'wp:dknm-nlsg/' ) || false !== strpos( $html, 'wp:wpsg/' ) ) {
			return true;
		}
		foreach ( self::$extras as $name => $block ) {
			unset( $block );
			if ( false !== strpos( $html, 'wp:' . $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Editor payload for blocks registered by another plugin. No callbacks.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function client_extras() {
		$out = array();
		foreach ( self::$extras as $block ) {
			$out[] = array(
				'name'        => (string) $block['name'],
				'title'       => (string) $block['title'],
				'icon'        => isset( $block['icon'] ) ? (string) $block['icon'] : 'block-default',
				'description' => isset( $block['description'] ) ? (string) $block['description'] : (string) $block['title'],
				'category'    => isset( $block['category'] ) ? (string) $block['category'] : 'dknm-nlsg',
				'attributes'  => ( isset( $block['attributes'] ) && is_array( $block['attributes'] ) ) ? $block['attributes'] : array(),
				'fields'      => ( isset( $block['fields'] ) && is_array( $block['fields'] ) ) ? $block['fields'] : array(),
				'parent'      => ( isset( $block['parent'] ) && is_array( $block['parent'] ) ) ? array_values( $block['parent'] ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Sources for the generic Email List block.
	 *
	 * @return array<string,string>
	 */
	public static function feed_sources() {
		$sources = array(
			'tools' => __( 'Tools', 'dk-newsletter-for-sendgrid' ),
		);
		$filtered = apply_filters( 'dknm_nlsg_email_feed_sources', $sources );
		if ( ! is_array( $filtered ) ) {
			return $sources;
		}
		$out = array();
		foreach ( $filtered as $key => $label ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			$out[ $key ] = sanitize_text_field( (string) $label );
		}
		return $out ? $out : $sources;
	}

	public static function register() {
		if ( self::$ready ) {
			return;
		}
		self::$ready = true;
		do_action( 'dknm_nlsg_register_email_blocks' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy hook retained so existing email-block integrations keep working.
		do_action( 'wpsg_register_email_blocks' );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
		add_filter( 'dknm_nlsg_email_feed_items', array( __CLASS__, 'feed_tools' ), 10, 2 );
		$blocks = array(
			'group'     => array( __CLASS__, 'render_group' ),
			'columns'   => array( __CLASS__, 'render_columns' ),
			'column'    => array( __CLASS__, 'render_column' ),
			'card'      => array( __CLASS__, 'render_card' ),
			'heading'   => array( __CLASS__, 'render_heading' ),
			'paragraph' => array( __CLASS__, 'render_paragraph' ),
			'image'     => array( __CLASS__, 'render_image' ),
			'button'    => array( __CLASS__, 'render_button' ),
			'divider'   => array( __CLASS__, 'render_divider' ),
			'byline'    => array( __CLASS__, 'render_byline' ),
			'posts'     => array( __CLASS__, 'render_posts' ),
			'content'   => array( __CLASS__, 'render_content' ),
			'feed'      => array( __CLASS__, 'render_feed' ),
			'footer'    => array( __CLASS__, 'render_footer' ),
		);
		foreach ( $blocks as $name => $callback ) {
			if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'dknm-nlsg/' . $name ) ) {
				continue;
			}
			register_block_type(
				DKNM_NLSG_DIR . 'blocks/' . $name,
				array(
					'render_callback' => self::sanitized_callback( $callback ),
				)
			);
		}
		foreach ( self::$extras as $block ) {
			self::register_one_extra( $block );
		}
	}

	/**
	 * @param array<string,mixed> $block
	 */
	private static function register_one_extra( array $block ) {
		$name = (string) $block['name'];
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
			return;
		}
		$args = array(
			'api_version'     => 3,
			'title'           => (string) $block['title'],
			'category'        => isset( $block['category'] ) ? sanitize_key( (string) $block['category'] ) : 'dknm-nlsg',
			'attributes'      => ( isset( $block['attributes'] ) && is_array( $block['attributes'] ) ) ? $block['attributes'] : array(),
			'render_callback' => self::sanitized_callback( $block['render_callback'] ),
		);
		if ( ! empty( $block['description'] ) ) {
			$args['description'] = (string) $block['description'];
		}
		if ( ! empty( $block['parent'] ) && is_array( $block['parent'] ) ) {
			$args['parent'] = array_values( $block['parent'] );
		}
		register_block_type( $name, $args );
	}

	/**
	 * Attribute schemas from block.json, for the editor script.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function client_attributes() {
		$out = array();
		foreach ( array( 'group', 'columns', 'column', 'card', 'heading', 'paragraph', 'image', 'button', 'divider', 'byline', 'posts', 'content', 'feed', 'footer' ) as $name ) {
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'dknm-nlsg/' . $name );
			if ( $type && is_array( $type->attributes ) ) {
				$out[ $name ] = $type->attributes;
				continue;
			}
			$json = wp_json_file_decode( DKNM_NLSG_DIR . 'blocks/' . $name . '/block.json', array( 'associative' => true ) );
			$out[ $name ] = ( is_array( $json ) && isset( $json['attributes'] ) && is_array( $json['attributes'] ) ) ? $json['attributes'] : array();
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $categories
	 * @return array<int,array<string,mixed>>
	 */
	public static function category( $categories ) {
		$categories[] = array(
			'slug'  => 'dknm-nlsg',
			'title' => __( 'Email', 'dk-newsletter-for-sendgrid' ),
		);
		$seen = array();
		foreach ( $categories as $category ) {
			if ( isset( $category['slug'] ) ) {
				$seen[ (string) $category['slug'] ] = true;
			}
		}
		foreach ( self::$extras as $block ) {
			$slug = isset( $block['category'] ) ? sanitize_key( (string) $block['category'] ) : '';
			if ( '' === $slug || 'dknm-nlsg' === $slug || isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$title         = isset( $block['category_title'] ) ? (string) $block['category_title'] : $slug;
			$categories[]  = array(
				'slug'  => $slug,
				'title' => $title,
			);
		}
		return $categories;
	}

	/**
	 * Allowlist stored email HTML. Block comments stay so the editor can round-trip.
	 *
	 * @param string $html Stored template body.
	 * @return string
	 */
	public static function sanitize_stored( $html ) {
		$html = (string) $html;
		if ( self::is_block_markup( $html ) && function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' ) ) {
			return serialize_blocks( self::sanitize_blocks( parse_blocks( $html ) ) );
		}
		return self::sanitize_email_html( $html );
	}

	/**
	 * Safe email HTML for storage, rendering, and shortcode output.
	 *
	 * @param string $html Markup fragment.
	 * @return string
	 */
	public static function sanitize_email_html( $html ) {
		self::allow_email_styles();
		$clean = wp_kses( (string) $html, self::email_allowed_html(), self::email_allowed_protocols() );
		self::restore_email_styles();
		return $clean;
	}

	/**
	 * Sanitize a rendered preview document, including the plugin-generated shell.
	 *
	 * @param string $html Full preview document.
	 * @return string
	 */
	public static function sanitize_preview_document( $html ) {
		$html    = (string) $html;
		$doctype = '';
		if ( preg_match( '/^<!DOCTYPE html>/i', $html ) ) {
			$doctype = '<!DOCTYPE html>';
			$html    = (string) preg_replace( '/^<!DOCTYPE html>/i', '', $html, 1 );
		}
		$allowed           = self::email_allowed_html();
		$allowed['html']   = array( 'lang' => true );
		$allowed['head']   = array();
		$allowed['body']   = array(
			'class' => true,
			'style' => true,
		);
		$allowed['meta']   = array(
			'charset'    => true,
			'name'       => true,
			'content'    => true,
			'http-equiv' => true,
		);
		$allowed['title']  = array();
		$allowed['style']  = array( 'type' => true );
		$allowed['base']   = array(
			'target' => true,
			'href'   => true,
		);
		self::allow_email_styles();
		$clean = wp_kses( $html, $allowed, self::email_allowed_protocols() );
		self::restore_email_styles();
		return $doctype . $clean;
	}

	/**
	 * @param callable $callback Block render callback.
	 * @return callable
	 */
	private static function sanitized_callback( $callback ) {
		return static function ( $attrs, $content = '', $block = null ) use ( $callback ) {
			$attrs   = is_array( $attrs ) ? $attrs : array();
			$content = (string) $content;
			try {
				$html = ( null !== $block )
					? call_user_func( $callback, $attrs, $content, $block )
					: call_user_func( $callback, $attrs, $content );
			} catch ( \ArgumentCountError $e ) {
				unset( $e );
				$html = call_user_func( $callback, $attrs, $content );
			}
			return self::sanitize_email_html( (string) $html );
		};
	}

	/**
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sanitize_blocks( array $blocks ) {
		foreach ( $blocks as $index => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$block['attrs'] = self::sanitize_block_attrs( $block['attrs'] );
			}
			if ( isset( $block['innerHTML'] ) ) {
				$block['innerHTML'] = self::sanitize_email_html( (string) $block['innerHTML'] );
			}
			if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
				foreach ( $block['innerContent'] as $chunk_index => $chunk ) {
					if ( is_string( $chunk ) ) {
						$block['innerContent'][ $chunk_index ] = self::sanitize_email_html( $chunk );
					}
				}
			}
			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::sanitize_blocks( $block['innerBlocks'] );
			}
			$blocks[ $index ] = $block;
		}
		return $blocks;
	}

	/**
	 * @param array<string,mixed> $attrs Block attributes.
	 * @return array<string,mixed>
	 */
	private static function sanitize_block_attrs( array $attrs ) {
		$clean = array();
		foreach ( $attrs as $key => $value ) {
			$key = (string) $key;
			if ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize_block_attrs( $value );
				continue;
			}
			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
				$clean[ $key ] = $value;
				continue;
			}
			$value = (string) $value;
			if ( in_array( $key, array( 'url', 'href', 'src' ), true ) ) {
				$clean[ $key ] = self::sanitize_url_value( $value );
				continue;
			}
			if ( false !== strpos( $value, '<' ) ) {
				$clean[ $key ] = wp_kses(
					$value,
					array(
						'a'      => array(
							'href'  => true,
							'class' => true,
						),
						'strong' => array(),
						'em'     => array(),
						'br'     => array(),
					),
					self::email_allowed_protocols()
				);
				continue;
			}
			$clean[ $key ] = $value;
		}
		return $clean;
	}

	/**
	 * @param string $url Attribute URL or merge tag.
	 * @return string
	 */
	private static function sanitize_url_value( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '/^\{[a-z0-9_]+\}$/', $url ) ) {
			return $url;
		}
		$clean = esc_url_raw( $url, self::email_allowed_protocols() );
		return $clean ? $clean : '';
	}

	/**
	 * @return array<int,string>
	 */
	private static function email_allowed_protocols() {
		return array( 'http', 'https', 'mailto', 'tel' );
	}

	/**
	 * Email layout tags and attributes. Scripts, frames, forms, and handlers are omitted.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private static function email_allowed_html() {
		$common = array(
			'class'  => true,
			'style'  => true,
			'id'     => true,
			'align'  => true,
			'valign' => true,
			'width'  => true,
			'height' => true,
			'dir'    => true,
			'role'   => true,
		);
		$cell   = array_merge(
			$common,
			array(
				'bgcolor'     => true,
				'colspan'     => true,
				'rowspan'     => true,
				'cellpadding' => true,
				'cellspacing' => true,
				'border'      => true,
			)
		);
		return array(
			'table'      => array_merge(
				$cell,
				array(
					'cellpadding' => true,
					'cellspacing' => true,
					'border'      => true,
					'bgcolor'     => true,
				)
			),
			'thead'      => $common,
			'tbody'      => $common,
			'tfoot'      => $common,
			'tr'         => $cell,
			'td'         => $cell,
			'th'         => $cell,
			'div'        => $common,
			'p'          => $common,
			'span'       => $common,
			'h1'         => $common,
			'h2'         => $common,
			'h3'         => $common,
			'h4'         => $common,
			'h5'         => $common,
			'h6'         => $common,
			'ul'         => $common,
			'ol'         => $common,
			'li'         => $common,
			'blockquote' => $common,
			'strong'     => $common,
			'em'         => $common,
			'b'          => $common,
			'i'          => $common,
			'u'          => $common,
			'br'         => array(),
			'hr'         => $common,
			'a'          => array_merge(
				$common,
				array(
					'href'   => true,
					'title'  => true,
					'target' => true,
					'rel'    => true,
				)
			),
			'img'        => array_merge(
				$common,
				array(
					'src'    => true,
					'alt'    => true,
					'title'  => true,
					'border' => true,
				)
			),
		);
	}

	/**
	 * Keep email layout CSS properties that core's safe list omits.
	 */
	private static function allow_email_styles() {
		add_filter( 'safe_style_css', array( __CLASS__, 'email_style_css' ) );
	}

	/**
	 * Remove the email style filter after sanitizing.
	 */
	private static function restore_email_styles() {
		remove_filter( 'safe_style_css', array( __CLASS__, 'email_style_css' ) );
	}

	/**
	 * @param array<int,string> $styles Allowed CSS properties.
	 * @return array<int,string>
	 */
	public static function email_style_css( $styles ) {
		$styles = is_array( $styles ) ? $styles : array();
		foreach ( array( 'letter-spacing', 'text-transform', 'border-radius', 'overflow', 'max-height', 'box-sizing', 'opacity' ) as $property ) {
			if ( ! in_array( $property, $styles, true ) ) {
				$styles[] = $property;
			}
		}
		return $styles;
	}

	/**
	 * @param string $which newsletter|transactional
	 */
	public static function markup( $which ) {
		if ( 'transactional' === $which ) {
			return self::transactional_markup();
		}
		if ( 'marketing' === $which ) {
			return self::marketing_markup();
		}
		return self::newsletter_markup();
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_group( $attrs, $content ) {
		$pad    = self::padding( isset( $attrs['padding'] ) ? (string) $attrs['padding'] : '' );
		$align  = ( isset( $attrs['align'] ) && 'center' === $attrs['align'] ) ? 'center' : 'left';
		$radius = isset( $attrs['radius'] ) ? (string) $attrs['radius'] : 'none';
		$corner = '0';
		if ( 'top' === $radius ) {
			$corner = '14px 14px 0 0';
		} elseif ( 'bottom' === $radius ) {
			$corner = '0 0 14px 14px';
		} elseif ( 'all' === $radius ) {
			$corner = '14px';
		}
		return '<table class="dknm-nlsg-wrap" align="center" width="660" cellpadding="0" cellspacing="0" border="0" role="presentation" bgcolor="#ffffff" style="width:100%;max-width:660px;background-color:#ffffff;margin:0 auto;border-radius:' . esc_attr( $corner ) . ';overflow:hidden;">'
			. '<tr><td class="dknm-nlsg-pad dknm-nlsg-bg" align="' . esc_attr( $align ) . '" bgcolor="#ffffff" style="padding:' . esc_attr( $pad ) . ';background-color:#ffffff;text-align:' . esc_attr( $align ) . ';">'
			. self::sanitize_email_html( (string) $content )
			. '</td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_columns( $attrs, $content ) {
		unset( $attrs );
		return '<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"><tr>' . self::sanitize_email_html( (string) $content ) . '</tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_column( $attrs, $content ) {
		$width = isset( $attrs['width'] ) ? (string) $attrs['width'] : '50%';
		if ( ! preg_match( '/^\d{1,3}(\.\d+)?%$/', $width ) ) {
			$width = '50%';
		}
		return '<th class="dknm-nlsg-stack" valign="top" align="left" width="' . esc_attr( $width ) . '" style="font-weight:normal;width:' . esc_attr( $width ) . ';vertical-align:top;padding:0 6px 12px 0;">' . self::sanitize_email_html( (string) $content ) . '</th>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_card( $attrs, $content ) {
		unset( $attrs );
		return '<table class="dknm-nlsg-card" width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation" bgcolor="#f1f7fd" style="background-color:#f1f7fd;border-radius:12px;"><tr><td style="padding:24px 20px;">' . self::sanitize_email_html( (string) $content ) . '</td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_heading( $attrs, $content ) {
		unset( $content );
		$level = isset( $attrs['level'] ) ? (int) $attrs['level'] : 2;
		if ( ! in_array( $level, array( 1, 2, 3 ), true ) ) {
			$level = 2;
		}
		$sizes = array(
			1 => '34px',
			2 => '26px',
			3 => '20px',
		);
		return '<h' . $level . ' class="dknm-nlsg-text" style="margin:0 0 12px 0;font-family:\'DM Sans\',\'Helvetica Neue\',Helvetica,Arial,sans-serif;font-size:' . $sizes[ $level ] . ';line-height:1.25;font-weight:700;color:#0f172a;">' . self::inline( $attrs['content'] ?? '' ) . '</h' . $level . '>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_paragraph( $attrs, $content ) {
		unset( $content );
		$variant = isset( $attrs['variant'] ) ? (string) $attrs['variant'] : 'body';
		$text    = self::inline( $attrs['content'] ?? '' );
		if ( 'pill' === $variant ) {
			return '<span class="dknm-nlsg-pill" style="display:inline-block;padding:6px 14px;border-radius:999px;background-color:#f1f5f9;color:#475569;font-family:\'DM Sans\',Helvetica,Arial,sans-serif;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">' . $text . '</span>';
		}
		if ( 'eyebrow' === $variant ) {
			return '<p class="dknm-nlsg-eyebrow" style="margin:0 0 8px 0;font-family:\'DM Sans\',Helvetica,Arial,sans-serif;font-size:12px;font-weight:700;letter-spacing:0.1em;text-transform:uppercase;color:#1B60AA;">' . $text . '</p>';
		}
		if ( 'muted' === $variant ) {
			return '<p class="dknm-nlsg-muted" style="margin:0 0 8px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:13px;line-height:1.5;color:#64748b;">' . $text . '</p>';
		}
		if ( 'small' === $variant ) {
			return '<p class="dknm-nlsg-body" style="margin:0 0 14px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;color:#334155;">' . $text . '</p>';
		}
		return '<p class="dknm-nlsg-body" style="margin:0 0 12px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#334155;">' . $text . '</p>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_image( $attrs, $content ) {
		unset( $content );
		$url = self::href( $attrs['url'] ?? '' );
		if ( '' === $url ) {
			return '';
		}
		$width  = max( 32, min( 600, (int) ( $attrs['width'] ?? 200 ) ) );
		$alt    = esc_attr( (string) ( $attrs['alt'] ?? '' ) );
		$radius = ! empty( $attrs['round'] ) ? '999px' : '0';
		$img    = '<img src="' . $url . '" width="' . $width . '" alt="' . $alt . '" style="display:block;width:' . $width . 'px;max-width:100%;height:auto;border:0;border-radius:' . $radius . ';margin:0 auto;">';
		$link   = self::href( $attrs['href'] ?? '' );
		if ( '' !== $link ) {
			$img = '<a href="' . $link . '" class="dknm-nlsg-link">' . $img . '</a>';
		}
		$align = ( isset( $attrs['align'] ) && 'left' === $attrs['align'] ) ? 'left' : 'center';
		return '<table cellpadding="0" cellspacing="0" border="0" role="presentation" align="' . esc_attr( $align ) . '"><tr><td align="' . esc_attr( $align ) . '">' . $img . '</td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_button( $attrs, $content ) {
		unset( $content );
		$url  = self::href( $attrs['url'] ?? '' );
		$text = self::inline( $attrs['text'] ?? '' );
		if ( '' === $url || '' === $text ) {
			return '';
		}
		return '<table cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 0 4px 0;"><tr><td class="dknm-nlsg-btn" align="center" bgcolor="#1880BA" style="border-radius:8px;background-color:#1880BA;"><a href="' . $url . '" class="dknm-nlsg-btn-link" style="display:inline-block;padding:12px 22px;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:15px;font-weight:700;line-height:1;color:#ffffff;text-decoration:none;border-radius:8px;">' . $text . '</a></td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_divider( $attrs, $content ) {
		unset( $attrs, $content );
		return '<table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td class="dknm-nlsg-divider" style="border-top:1px solid #e2e8f0;font-size:0;line-height:0;">&nbsp;</td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_byline( $attrs, $content ) {
		unset( $content );
		$url  = self::href( $attrs['url'] ?? '' );
		$name = esc_html( (string) ( $attrs['name'] ?? '' ) );
		$role = esc_html( (string) ( $attrs['role'] ?? '' ) );
		$photo = '';
		if ( '' !== $url ) {
			$alt   = esc_attr( $name );
			$photo = '<td valign="middle" style="vertical-align:middle;padding-right:14px;"><img src="' . $url . '" width="56" height="56" alt="' . $alt . '" style="display:block;width:56px;height:56px;border-radius:999px;border:0;"></td>';
		}
		return '<table cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin-top:8px;"><tr>' . $photo
			. '<td valign="middle" style="vertical-align:middle;"><p class="dknm-nlsg-body" style="margin:0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.4;color:#334155;"><strong class="dknm-nlsg-text" style="color:#0f172a;">' . $name . '</strong><br><span class="dknm-nlsg-muted" style="color:#64748b;">' . $role . '</span></p></td></tr></table>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_posts( $attrs, $content ) {
		unset( $attrs, $content );
		$subscriber = isset( Renderer::$context['subscriber'] ) ? Renderer::$context['subscriber'] : Renderer::sample_subscriber();
		return self::sanitize_email_html( Renderer::articles_html( Renderer::posts_for( $subscriber ) ) );
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_content( $attrs, $content ) {
		unset( $attrs, $content );
		$html = isset( Renderer::$context['content'] ) ? (string) Renderer::$context['content'] : '';
		return '<div class="dknm-nlsg-content">' . self::sanitize_email_html( $html ) . '</div>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_feed( $attrs, $content ) {
		unset( $content );
		$source = isset( $attrs['source'] ) ? sanitize_key( (string) $attrs['source'] ) : '';
		return self::item_list_html( self::feed_items( $source ) );
	}

	/**
	 * Email-safe list. Each item is label, text, and an optional url.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	public static function item_list_html( array $items ) {
		if ( ! $items ) {
			return '<p class="dknm-nlsg-muted" style="margin:0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;color:#64748b;">' . esc_html__( 'Nothing scheduled.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		$lis = '';
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$label = esc_html( (string) ( $item['label'] ?? '' ) );
			$text  = esc_html( (string) ( $item['text'] ?? '' ) );
			$url   = self::href( $item['url'] ?? '' );
			if ( '' !== $url && '' !== $text ) {
				$text = '<a href="' . $url . '" class="dknm-nlsg-link" style="color:#1880BA;text-decoration:none;font-weight:600;">' . $text . '</a>';
			}
			$line = $label;
			if ( '' !== $text ) {
				$line = '' !== $label ? $label . ': ' . $text : $text;
			}
			if ( '' === $line ) {
				continue;
			}
			$lis .= '<li class="dknm-nlsg-body" style="margin:0 0 6px 0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;color:#334155;">' . $line . '</li>';
		}
		if ( '' === $lis ) {
			return '<p class="dknm-nlsg-muted" style="margin:0;font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;color:#64748b;">' . esc_html__( 'Nothing scheduled.', 'dk-newsletter-for-sendgrid' ) . '</p>';
		}
		return '<ul style="margin:0 0 14px 18px;padding:0;">' . $lis . '</ul>';
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	public static function render_footer( $attrs, $content ) {
		unset( $content );
		$note      = isset( $attrs['note'] ) ? self::inline( $attrs['note'] ) : '';
		$note_html = '' !== $note ? '<p class="dknm-nlsg-muted" style="margin:0 0 8px 0;font-size:12px;line-height:1.5;color:#64748b;">' . $note . '</p>' : '';
		$type      = isset( Renderer::$context['campaign']['email_type'] ) ? (string) Renderer::$context['campaign']['email_type'] : 'transactional';
		$legal     = '<p class="dknm-nlsg-muted" style="margin:0 0 8px 0;">{reason}</p>'
			. '<p class="dknm-nlsg-muted" style="margin:0 0 8px 0;">{company_name}<br>{postal_address}</p>';
		if ( Types::is_commercial( $type ) ) {
			$privacy = Settings::privacy_policy_ready()
				? ' &nbsp;/&nbsp; <a href="{privacy_policy_url}" class="dknm-nlsg-link" style="color:#64748b;text-decoration:underline;">{privacy_policy_label}</a>'
				: '';
			$legal   = '<p class="dknm-nlsg-muted" style="margin:0 0 8px 0;">{promo}</p>'
				. $legal
				. '<p class="dknm-nlsg-muted" style="margin:0;"><a href="{unsubscribe_url}" class="dknm-nlsg-link" style="color:#64748b;text-decoration:underline;">{unsubscribe_label}</a>'
				. ' &nbsp;/&nbsp; <a href="{preferences_url}" class="dknm-nlsg-link" style="color:#64748b;text-decoration:underline;">{preferences_label}</a>'
				. $privacy
				. '</p>';
		}
		return '<div class="dknm-nlsg-legal" style="font-family:\'Open Sans\',Helvetica,Arial,sans-serif;font-size:12px;line-height:1.5;color:#64748b;text-align:center;">'
			. $note_html
			. $legal
			. '</div>';
	}

	/**
	 * Fallback when a saved email has no footer block.
	 */
	public static function legal_fallback() {
		return self::render_footer( array( 'note' => '© {year} {company_name}' ), '' );
	}

	/**
	 * Email-client values. Web fonts, fluid type, and CSS variables are not used.
	 *
	 * @param array<string,mixed> $template
	 * @return array{font:string,family:string,text:string,link:string,background:string,width:int}
	 */
	public static function theme_from_template( $template ) {
		$raw = array();
		if ( is_array( $template ) && ! empty( $template['styles'] ) ) {
			$decoded = json_decode( (string) $template['styles'], true );
			if ( is_array( $decoded ) ) {
				$raw = $decoded;
			}
		}
		return self::normalize_theme( $raw );
	}

	/**
	 * @param array<string,mixed> $data Request fields or a stored theme.
	 * @return array{font:string,text:string,link:string,background:string,width:int}
	 */
	public static function theme_input( array $data ) {
		$theme = self::normalize_theme(
			array(
				'font'       => $data['email_font'] ?? ( $data['font'] ?? '' ),
				'text'       => $data['email_text'] ?? ( $data['text'] ?? '' ),
				'link'       => $data['email_link'] ?? ( $data['link'] ?? '' ),
				'background' => $data['email_background'] ?? ( $data['background'] ?? '' ),
				'width'      => $data['email_width'] ?? ( $data['width'] ?? 0 ),
			)
		);
		unset( $theme['family'] );
		return $theme;
	}

	public static function use_theme( $template ) {
		self::$theme = self::theme_from_template( is_array( $template ) ? $template : array() );
	}

	/**
	 * Write the document font, colors, and width into inline styles.
	 *
	 * @param string $html
	 */
	public static function paint( $html ) {
		$theme  = self::$theme ? self::$theme : self::normalize_theme( array() );
		$family = $theme['family'];
		$html   = str_replace(
			array(
				"font-family:'Open Sans',Helvetica,Arial,sans-serif",
				"font-family:'DM Sans','Helvetica Neue',Helvetica,Arial,sans-serif",
				"font-family:'DM Sans',Helvetica,Arial,sans-serif",
				'font-family:Arial,sans-serif',
			),
			'font-family:' . $family,
			(string) $html
		);
		if ( '#334155' !== $theme['text'] ) {
			$html = str_replace( array( 'color:#334155', 'color:#0f172a' ), 'color:' . $theme['text'], $html );
		}
		$link = strtolower( $theme['link'] );
		if ( '#1880ba' !== $link ) {
			$html = str_replace( array( 'color:#1880BA', 'color:#1880ba' ), 'color:' . $theme['link'], $html );
		}
		$width = (int) $theme['width'];
		if ( 660 !== $width ) {
			$html = str_replace(
				array( 'width="660"', 'max-width:660px' ),
				array( 'width="' . $width . '"', 'max-width:' . $width . 'px' ),
				$html
			);
		}
		return $html;
	}

	public static function background() {
		if ( ! empty( Renderer::$system_mail ) ) {
			return self::system_palette()['page'];
		}
		$theme = self::$theme ? self::$theme : self::normalize_theme( array() );
		return $theme['background'];
	}

	/**
	 * Dark high-contrast palette for transactional system mail.
	 * Matches the existing dark-mode header: navy page, slate surface, light type.
	 *
	 * @return array{page:string,surface:string,row:string,text:string,label:string,muted:string,link:string,border:string,button:string,button_text:string,pill_bg:string,pill_text:string}
	 */
	public static function system_palette() {
		return array(
			'page'        => '#0b1220',
			'surface'     => '#111827',
			'row'         => '#1f2937',
			'text'        => '#e5e7eb',
			'label'       => '#9ca3af',
			'muted'       => '#94a3b8',
			'link'        => '#7dd3fc',
			'border'      => '#334155',
			'button'      => '#1880BA',
			'button_text' => '#ffffff',
			'pill_bg'     => '#1f2937',
			'pill_text'   => '#e5e7eb',
		);
	}

	/**
	 * Rewrite a system-mail body so every wrapper, row, and cell has an explicit
	 * color and background-color. Inline styles must work without a style tag.
	 *
	 * @param string $html Painted block HTML, before the document shell.
	 * @return string
	 */
	public static function contrast_system( $html ) {
		$c    = self::system_palette();
		$html = self::remap_system_colors( (string) $html, $c );
		$html = self::contrast_system_tags( $html, $c );
		$html = self::contrast_system_links( $html, $c );
		return $html;
	}

	/**
	 * Swap known light-theme colors inside style and bgcolor attributes.
	 *
	 * @param array{page:string,surface:string,row:string,text:string,label:string,muted:string,link:string,border:string,button:string,button_text:string,pill_bg:string,pill_text:string} $c
	 */
	private static function remap_system_colors( $html, array $c ) {
		return (string) preg_replace_callback(
			'/\s(style|bgcolor)=(["\x27])(.*?)\2/is',
			function ( $m ) use ( $c ) {
				$attr = strtolower( $m[1] );
				$q    = $m[2];
				$val  = $m[3];
				if ( 'bgcolor' === $attr ) {
					return ' bgcolor=' . $q . self::map_system_hex( $val, $c, 'background' ) . $q;
				}
				return ' style=' . $q . self::map_system_style( $val, $c ) . $q;
			},
			$html
		);
	}

	/**
	 * @param array{page:string,surface:string,row:string,text:string,label:string,muted:string,link:string,border:string,button:string,button_text:string,pill_bg:string,pill_text:string} $c
	 */
	private static function map_system_style( $style, array $c ) {
		$out = array();
		foreach ( self::style_decls( $style ) as $prop => $value ) {
			$important = (bool) preg_match( '/!important\s*$/i', $value );
			$raw       = trim( preg_replace( '/\s*!important\s*$/i', '', $value ) );
			if ( 'color' === $prop ) {
				$raw = self::map_system_hex( $raw, $c, 'color' );
			} elseif ( in_array( $prop, array( 'background-color', 'background', 'bgcolor' ), true ) ) {
				$raw = self::map_system_hex( $raw, $c, 'background' );
			} elseif ( 0 === strpos( $prop, 'border' ) ) {
				$raw = self::map_system_border( $raw, $c );
			}
			$out[ $prop ] = $raw . ( $important ? ' !important' : '' );
		}
		$parts = array();
		foreach ( $out as $prop => $value ) {
			$parts[] = $prop . ':' . $value;
		}
		return implode( ';', $parts );
	}

	/**
	 * @return array<string,string>
	 */
	private static function style_decls( $style ) {
		$decls = array();
		foreach ( explode( ';', (string) $style ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk || false === strpos( $chunk, ':' ) ) {
				continue;
			}
			list( $prop, $value ) = explode( ':', $chunk, 2 );
			$prop = strtolower( trim( $prop ) );
			if ( '' !== $prop ) {
				$decls[ $prop ] = trim( $value );
			}
		}
		return $decls;
	}

	/**
	 * @param array{page:string,surface:string,row:string,text:string,label:string,muted:string,link:string,border:string,button:string,button_text:string,pill_bg:string,pill_text:string} $c
	 * @param string                                                                                                                                                                         $role color, background, or border.
	 */
	private static function map_system_hex( $value, array $c, $role ) {
		$norm = strtolower( trim( (string) $value ) );
		if ( in_array( $norm, array( '#fff', '#ffffff', 'white' ), true ) ) {
			return 'color' === $role ? $c['button_text'] : $c['surface'];
		}
		$backgrounds = array(
			'#eef2f7' => $c['page'],
			'#eaecf0' => $c['page'],
			'#f7f7f7' => $c['row'],
			'#f1f7fd' => $c['row'],
			'#f1f5f9' => $c['pill_bg'],
			'#f8fafc' => $c['row'],
			'#f5f5f5' => $c['row'],
			'#fafafa' => $c['row'],
		);
		if ( 'color' !== $role && isset( $backgrounds[ $norm ] ) ) {
			return $backgrounds[ $norm ];
		}
		$texts = array(
			'#0f172a' => $c['text'],
			'#334155' => $c['text'],
			'#3d3d3d' => $c['text'],
			'#444444' => $c['text'],
			'#444'    => $c['text'],
			'#333333' => $c['text'],
			'#333'    => $c['text'],
			'#222222' => $c['text'],
			'#000000' => $c['text'],
			'#000'    => $c['text'],
			'black'   => $c['text'],
			'#475467' => $c['text'],
			'#475569' => $c['label'],
			'#64748b' => $c['muted'],
			'#1b60aa' => $c['link'],
			'#1880ba' => $c['link'],
			'#4199fd' => $c['link'],
		);
		if ( 'background' !== $role && isset( $texts[ $norm ] ) ) {
			return $texts[ $norm ];
		}
		$borders = array(
			'#dddddd' => $c['border'],
			'#ddd'    => $c['border'],
			'#e2e8f0' => $c['border'],
			'#eaecf0' => $c['border'],
		);
		if ( 'color' !== $role && isset( $borders[ $norm ] ) ) {
			return $borders[ $norm ];
		}
		return $value;
	}

	/**
	 * @param array{border:string} $c
	 */
	private static function map_system_border( $value, array $c ) {
		return (string) preg_replace_callback(
			'/#(?:[0-9a-f]{3}){1,2}\b|\b(?:white|black)\b/i',
			function ( $m ) use ( $c ) {
				return self::map_system_hex( $m[0], $c, 'border' );
			},
			$value
		);
	}

	/**
	 * Ensure every relevant tag has an explicit color and background-color.
	 *
	 * @param array{page:string,surface:string,row:string,text:string,label:string,muted:string,link:string,border:string,button:string,button_text:string,pill_bg:string,pill_text:string} $c
	 */
	private static function contrast_system_tags( $html, array $c ) {
		$tags = 'table|thead|tbody|tfoot|tr|td|th|div|p|h1|h2|h3|h4|h5|h6|ul|ol|li|blockquote';
		return (string) preg_replace_callback(
			'/<(' . $tags . ')(\s[^>]*)?>/i',
			function ( $m ) use ( $c ) {
				$tag   = strtolower( $m[1] );
				$attrs = isset( $m[2] ) ? $m[2] : '';
				if ( preg_match( '/display\s*:\s*none/i', $attrs ) ) {
					return $m[0];
				}
				$is_btn = (bool) preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\bdknm-nlsg-btn(?:-link)?\b/i', $attrs );
				if ( $is_btn ) {
					return $m[0];
				}
				$bg    = $c['row'];
				$color = $c['text'];
				if ( preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\b(?:dknm-nlsg-wrap|dknm-nlsg-bg|dknm-nlsg-pad)\b/i', $attrs ) || in_array( $tag, array( 'table', 'thead', 'tbody', 'tfoot' ), true ) ) {
					$bg = $c['surface'];
				}
				if ( preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\bdknm-nlsg-page\b/i', $attrs ) ) {
					$bg = $c['page'];
				}
				if ( 'th' === $tag || preg_match( '/font-weight\s*:\s*(600|700|bold)/i', $attrs ) ) {
					$color = $c['label'];
					$bg    = $c['row'];
				}
				if ( preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\b(?:dknm-nlsg-muted|dknm-nlsg-legal)\b/i', $attrs ) ) {
					$color = $c['muted'];
				}
				if ( preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\bdknm-nlsg-pill\b/i', $attrs ) ) {
					$bg    = $c['pill_bg'];
					$color = $c['pill_text'];
				}
				if ( preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\bdknm-nlsg-text\b/i', $attrs ) ) {
					$color = $c['text'];
				}
				return self::merge_contrast_attrs( $tag, $attrs, $color, $bg, $c );
			},
			$html
		);
	}

	/**
	 * @param array{link:string,row:string,button:string,button_text:string} $c
	 */
	private static function contrast_system_links( $html, array $c ) {
		return (string) preg_replace_callback(
			'/<a(\s[^>]*)?>/i',
			function ( $m ) use ( $c ) {
				$attrs = $m[1];
				if ( preg_match( '/\bclass\s*=\s*["\x27][^"\x27]*\bdknm-nlsg-btn-link\b/i', $attrs ) ) {
					return self::merge_contrast_attrs( 'a', $attrs, $c['button_text'], $c['button'], $c, false );
				}
				return self::merge_contrast_attrs( 'a', $attrs, $c['link'], $c['row'], $c );
			},
			$html
		);
	}

	/**
	 * @param array{border:string} $c
	 */
	private static function merge_contrast_attrs( $tag, $attrs, $color, $bg, array $c, $add_gradient = true ) {
		$style = '';
		if ( preg_match( '/\sstyle=(["\x27])(.*?)\1/is', $attrs, $sm ) ) {
			$style = $sm[2];
			$attrs = (string) preg_replace( '/\sstyle=(["\x27])(.*?)\1/is', '', $attrs );
		}
		$style = self::set_css_decl( $style, 'color', $color, true );
		$style = self::set_css_decl( $style, 'background-color', $bg, true );
		if ( $add_gradient ) {
			$style = self::set_css_decl( $style, 'background-image', 'linear-gradient(' . $bg . ',' . $bg . ')', false );
		}
		if ( in_array( $tag, array( 'table', 'td', 'th', 'tr' ), true ) ) {
			$attrs = (string) preg_replace( '/\sbgcolor=(["\x27])(.*?)\1/i', '', $attrs );
			$attrs .= ' bgcolor="' . $bg . '"';
		}
		$attrs = rtrim( $attrs );
		return '<' . $tag . $attrs . ' style="' . $style . '">';
	}

	/**
	 * @param string $style Existing style attribute value.
	 */
	private static function set_css_decl( $style, $prop, $value, $important = false ) {
		$style = trim( (string) $style );
		$style = (string) preg_replace( '/(?:^|;)\s*' . preg_quote( $prop, '/' ) . '\s*:\s*[^;]*;?/i', ';', $style );
		$style = trim( $style, " 	;" );
		$decl  = $prop . ':' . $value . ( $important ? ' !important' : '' );
		return ( '' === $style ) ? $decl : $style . ';' . $decl;
	}

	/**
	 * @param array<string,mixed> $raw
	 * @return array{font:string,family:string,text:string,link:string,background:string,width:int}
	 */
	private static function normalize_theme( array $raw ) {
		$fonts = array(
			'sans'    => 'Arial, Helvetica, sans-serif',
			'serif'   => "Georgia, 'Times New Roman', Times, serif",
			'verdana' => 'Verdana, Geneva, sans-serif',
		);
		$font  = isset( $raw['font'] ) ? sanitize_key( (string) $raw['font'] ) : 'sans';
		if ( ! isset( $fonts[ $font ] ) ) {
			$font = 'sans';
		}
		$text = sanitize_hex_color( isset( $raw['text'] ) ? (string) $raw['text'] : '' );
		$link = sanitize_hex_color( isset( $raw['link'] ) ? (string) $raw['link'] : '' );
		$bg   = sanitize_hex_color( isset( $raw['background'] ) ? (string) $raw['background'] : '' );
		$width = (int) ( $raw['width'] ?? 660 );
		if ( 600 !== $width ) {
			$width = 660;
		}
		return array(
			'font'       => $font,
			'family'     => $fonts[ $font ],
			'text'       => $text ? $text : '#334155',
			'link'       => $link ? $link : '#1880BA',
			'background' => $bg ? $bg : '#eef2f7',
			'width'      => $width,
		);
	}

	/**
	 * @return array<int,array{label:string,text:string,url:string}>
	 */
	public static function feed_items( $source ) {
		$items = apply_filters( 'dknm_nlsg_email_feed_items', null, sanitize_key( (string) $source ) );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * @param array<int,array<string,mixed>> $items
	 * @return array<int,array<string,mixed>>
	 */
	public static function feed_tools( $items, $source ) {
		if ( is_array( $items ) || 'tools' !== $source || ! class_exists( 'MTZ_Apps_Directory' ) ) {
			return $items;
		}
		return self::tool_items();
	}

	/**
	 * A JPEG or PNG address for a featured image. WebP is rewritten into uploads/dknm-nlsg-email.
	 */
	public static function raster_url( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( ! $attachment_id ) {
			return '';
		}
		$src = wp_get_attachment_image_url( $attachment_id, 'large' );
		if ( ! $src ) {
			return '';
		}
		$uploads = wp_get_upload_dir();
		$file    = '';
		if ( 0 === strpos( $src, $uploads['baseurl'] ) ) {
			$file = $uploads['basedir'] . substr( $src, strlen( $uploads['baseurl'] ) );
		}
		if ( ( ! $file || ! file_exists( $file ) ) ) {
			$file = get_attached_file( $attachment_id );
		}
		if ( ! $file || ! file_exists( $file ) || ! preg_match( '/\.(webp|avif)$/i', $file ) ) {
			return $src;
		}
		$dir = $uploads['basedir'] . '/dknm-nlsg-email';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$dest = $dir . '/' . $attachment_id . '-' . md5( $file . '|' . (string) filemtime( $file ) ) . '.jpg';
		if ( ! file_exists( $dest ) ) {
			$editor = wp_get_image_editor( $file );
			if ( is_wp_error( $editor ) ) {
				return $src;
			}
			$editor->set_quality( 82 );
			$saved = $editor->save( $dest, 'image/jpeg' );
			if ( is_wp_error( $saved ) || ! file_exists( $dest ) ) {
				return $src;
			}
		}
		return $uploads['baseurl'] . '/dknm-nlsg-email/' . basename( $dest );
	}

	private static function newsletter_markup() {
		$parts   = array();
		$parts[] = self::group(
			array( 'padding' => '32px 40px 16px 40px', 'align' => 'center', 'radius' => 'top' ),
			self::block( 'image', array( 'alt' => '{site_name}', 'href' => '{site_url}', 'width' => 200, 'align' => 'center' ) )
			. self::block( 'paragraph', array( 'content' => '{site_name}', 'variant' => 'pill' ) )
		);
		$parts[] = self::group(
			array( 'padding' => '28px 40px 8px 40px' ),
			self::block( 'heading', array( 'level' => 1, 'content' => __( 'Hello {first_name}', 'dk-newsletter-for-sendgrid' ) ) )
			. self::block( 'paragraph', array( 'content' => __( 'Here is this week’s digest from {site_name}.', 'dk-newsletter-for-sendgrid' ) ) )
		);
		$parts[] = self::group(
			array( 'padding' => '32px 40px 0 40px' ),
			self::block( 'heading', array( 'level' => 2, 'content' => __( 'Latest from {site_name}', 'dk-newsletter-for-sendgrid' ) ) )
			. self::block( 'posts' )
		);
		$parts[] = self::group(
			array( 'padding' => '8px 40px 32px 40px', 'align' => 'center', 'radius' => 'bottom' ),
			self::block( 'footer', array( 'note' => '© {year} {company_name}' ) )
		);
		return implode( '', $parts );
	}

	private static function marketing_markup() {
		$parts   = array();
		$parts[] = self::group(
			array( 'padding' => '32px 40px 16px 40px', 'align' => 'center', 'radius' => 'top' ),
			self::block( 'image', array( 'alt' => '{site_name}', 'href' => '{site_url}', 'width' => 200, 'align' => 'center' ) )
			. self::block( 'paragraph', array( 'content' => '{site_name}', 'variant' => 'pill' ) )
		);
		$parts[] = self::group(
			array( 'padding' => '16px 40px 0 40px' ),
			self::block( 'divider' )
		);
		$parts[] = self::group(
			array( 'padding' => '24px 40px 8px 40px' ),
			self::block( 'heading', array( 'level' => 1, 'content' => __( 'Hello {first_name},', 'dk-newsletter-for-sendgrid' ) ) )
			. self::block( 'paragraph', array( 'content' => __( 'Here is a note from {site_name}.', 'dk-newsletter-for-sendgrid' ) ) )
			. self::block( 'content' )
		);
		$parts[] = self::group(
			array( 'padding' => '8px 40px 32px 40px', 'align' => 'center', 'radius' => 'bottom' ),
			self::block( 'footer', array( 'note' => '© {year} {company_name}' ) )
		);
		return implode( '', $parts );
	}

	private static function transactional_markup() {
		$parts   = array();
		$parts[] = self::group(
			array( 'padding' => '32px 40px 16px 40px', 'align' => 'center', 'radius' => 'top' ),
			self::block( 'image', array( 'alt' => '{site_name}', 'href' => '{site_url}', 'width' => 200, 'align' => 'center' ) )
			. self::block( 'paragraph', array( 'content' => '{site_name}', 'variant' => 'pill' ) )
		);
		$parts[] = self::group(
			array( 'padding' => '16px 40px 0 40px' ),
			self::block( 'divider' )
		);
		$parts[] = self::group(
			array( 'padding' => '24px 40px 8px 40px' ),
			self::block( 'heading', array( 'level' => 1, 'content' => '{subject}' ) )
			. self::block( 'content' )
		);
		$parts[] = self::group(
			array( 'padding' => '8px 40px 32px 40px', 'align' => 'center', 'radius' => 'bottom' ),
			self::block( 'footer', array( 'note' => '© {year} {company_name}' ) )
		);
		return implode( '', $parts );
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	private static function group( array $attrs, $inner ) {
		$inner = (string) $inner;
		return serialize_block(
			array(
				'blockName'    => 'dknm-nlsg/group',
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => $inner,
				'innerContent' => array( $inner ),
			)
		);
	}

	/**
	 * @param array<int,string> $columns
	 * @param array<int,string> $widths
	 */
	private static function columns( array $columns, array $widths = array() ) {
		if ( ! $widths ) {
			$widths = array( '33.33%', '33.33%', '33.34%' );
		}
		$inner = '';
		foreach ( $columns as $index => $html ) {
			$width  = $widths[ $index ] ?? '50%';
			$html   = (string) $html;
			$inner .= serialize_block(
				array(
					'blockName'    => 'dknm-nlsg/column',
					'attrs'        => array( 'width' => $width ),
					'innerBlocks'  => array(),
					'innerHTML'    => $html,
					'innerContent' => array( $html ),
				)
			);
		}
		return serialize_block(
			array(
				'blockName'    => 'dknm-nlsg/columns',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => $inner,
				'innerContent' => array( $inner ),
			)
		);
	}

	/**
	 * @param array<string,mixed> $attrs
	 */
	private static function block( $name, array $attrs = array() ) {
		return serialize_block(
			array(
				'blockName'    => 'dknm-nlsg/' . $name,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	/**
	 * @return array<int,array{label:string,text:string,url:string}>
	 */
	private static function tool_items() {
		if ( ! function_exists( 'wp_get_nav_menu_items' ) ) {
			return array();
		}
		$menus = (array) apply_filters( 'dknm_nlsg_apps_directory_menus', array() );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Optional Martech Zone apps-directory integration; the hook name must stay compatible.
		$menus = (array) apply_filters( 'mtz_apps_directory_menus', $menus );
		$apps  = array();
		foreach ( $menus as $slug ) {
			$menu = wp_get_nav_menu_object( $slug );
			if ( ! $menu ) {
				continue;
			}
			$items = wp_get_nav_menu_items( $menu->term_id );
			if ( ! $items ) {
				continue;
			}
			foreach ( $items as $item ) {
				$title = trim( (string) $item->title );
				if ( '' === $title || isset( $apps[ $title ] ) ) {
					continue;
				}
				$apps[ $title ] = array(
					'text' => $title,
					'desc' => trim( (string) $item->description ),
					'url'  => trim( (string) $item->url ),
				);
			}
		}
		if ( ! $apps ) {
			return array();
		}
		$names = array_keys( $apps );
		shuffle( $names );
		$names = array_slice( $names, 0, 5 );
		natcasesort( $names );
		$out = array();
		foreach ( $names as $name ) {
			$out[] = array(
				'label' => '',
				'text'  => $apps[ $name ]['desc'] ? $apps[ $name ]['text'] . ' — ' . $apps[ $name ]['desc'] : $apps[ $name ]['text'],
				'url'   => $apps[ $name ]['url'],
			);
		}
		return $out;
	}

	private static function padding( $value ) {
		$allowed = array(
			'32px 40px 16px 40px',
			'16px 40px 0 40px',
			'28px 40px 8px 40px',
			'32px 40px 0 40px',
			'24px 40px 0 40px',
			'24px 40px 8px 40px',
			'24px 40px 40px 40px',
			'8px 40px 0 40px',
			'8px 40px 24px 40px',
			'8px 40px 32px 40px',
			'24px 40px',
		);
		return in_array( $value, $allowed, true ) ? $value : '24px 40px';
	}

	private static function href( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '/^\{[a-z0-9_]+\}$/', $url ) ) {
			return esc_attr( $url );
		}
		return esc_url( $url, self::email_allowed_protocols() );
	}

	private static function inline( $html ) {
		$raw  = (string) $html;
		$html = Renderer::prepare_content( $raw, 'html' );
		if ( $html !== $raw ) {
			return $html;
		}
		return wp_kses(
			$html,
			array(
				'a'      => array(
					'href'  => true,
					'class' => true,
				),
				'strong' => array(),
				'em'     => array(),
				'br'     => array(),
			),
			self::email_allowed_protocols()
		);
	}

}
