<?php
/**
 * WP EasyCart — shared email design ( building blocks for every store email ).
 *
 * One look for all emails: 600px table layout, inline styles, accent bar in the store color
 * ( ec_option_details_main_color ), logo or store name header, cards, bulletproof buttons, address cards with a
 * country-aware formatter, item table, totals and footer. Mail-client auto-linking of addresses / numbers is
 * neutralised, RTL is supported and columns stack below 620px.
 *
 * Usage inside a template ( every method echoes; the get_*() twin returns the same HTML ):
 *
 *   $ed = 'wp_easycart_email_design';
 *   $ed::open( array( 'title' => $subject, 'preheader' => $first_line ) );
 *   $ed::section_start();
 *   $ed::heading( esc_html( $headline ) );
 *   $ed::paragraph( wp_kses_post( $intro ) );
 *   $ed::section_end();
 *   $ed::button_row( $url, $label );
 *   $ed::close();
 *
 * Argument naming: anything ending in _html ( and $html ) is inserted as given, so escape it first ( esc_html(),
 * wp_kses_post(), or HTML returned by another method here ). Every other value is escaped by this class.
 *
 * Filters: wp_easycart_email_accent_color, wp_easycart_email_design_context, wp_easycart_ecv2_tracking_url_map,
 *          wp_easycart_email_address_lines, wp_easycart_email_footer_html.
 *
 * @package wp-easycart
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_email_design' ) ) :

	/**
	 * Email building blocks.
	 *
	 * @since 6.0.0
	 */
	final class wp_easycart_email_design {

		/**
		 * Look of the email being built ( set by open(), defaults otherwise ).
		 *
		 * @var array|null
		 */
		private static $ctx = null;

		/**
		 * Flat mode ( no page wrapper / card ), used by PDF renderers. Set by open().
		 *
		 * @var bool
		 */
		private static $flat = false;

		/**
		 * 6.0.3: flat because a PDF renderer asked ( filter 'wp_easycart_email_design_flat' ), which drops the side padding.
		 *
		 * @var bool
		 */
		private static $pdf = false;

		/**
		 * 6.0.9: width in pixels of a content row ( the 600px card less its border and the rows' 32px sides ), for Outlook's image sizes.
		 *
		 * @var int
		 */
		const BOX = 534;

		/**
		 * 6.0.3: the email value, or the tighter one flat ( PDF / print ) pages use, so a typical invoice fits on one page.
		 *
		 * @param mixed $email Value in emails.
		 * @param mixed $flat  Value on flat pages.
		 * @return mixed
		 */
		private static function fit( $email, $flat ) {
			return self::$flat ? $flat : $email;
		}

		/* ------------------------------------------------------------------ */
		/* Context and styles                                                  */
		/* ------------------------------------------------------------------ */

		/**
		 * Resolve colors, direction, store name / URL / logo.
		 *
		 * @param array $args accent, rtl, logo_url, store_url, store_name.
		 * @return array
		 */
		public static function context( $args = array() ) {
			$args   = is_array( $args ) ? $args : array();
			$accent = isset( $args['accent'] ) ? (string) $args['accent'] : ( function_exists( 'get_option' ) ? (string) get_option( 'ec_option_details_main_color' ) : '' );
			$accent = function_exists( 'apply_filters' ) ? (string) apply_filters( 'wp_easycart_email_accent_color', $accent, $args ) : $accent;
			if ( ! preg_match( '/^#(?:[0-9a-fA-F]{3}){1,2}$/', $accent ) ) {
				$accent = '#222222';
			}
			$hex = ltrim( $accent, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$luma = ( 0.299 * hexdec( substr( $hex, 0, 2 ) ) + 0.587 * hexdec( substr( $hex, 2, 2 ) ) + 0.114 * hexdec( substr( $hex, 4, 2 ) ) ) / 255;
			$rtl  = isset( $args['rtl'] ) ? (bool) $args['rtl'] : ( function_exists( 'is_rtl' ) && is_rtl() );

			$store_name = isset( $args['store_name'] ) ? (string) $args['store_name'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			if ( isset( $args['store_url'] ) ) {
				$store_url = (string) $args['store_url'];
			} else {
				$store_url = '';
				$page_id   = get_option( 'ec_option_storepage' );
				if ( $page_id && function_exists( 'get_permalink' ) ) {
					$store_url = (string) get_permalink( $page_id );
				}
				if ( '' === $store_url ) {
					$store_url = home_url( '/' );
				}
			}
			$ctx = array(
				'accent'     => $accent,
				'on_accent'  => ( $luma > 0.62 ) ? '#111827' : '#ffffff',
				'rtl'        => $rtl,
				'start'      => $rtl ? 'right' : 'left',
				'end'        => $rtl ? 'left' : 'right',
				'font'       => "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif",
				'mono'       => "Menlo, Consolas, 'Courier New', monospace",
				'store_name' => $store_name,
				'store_url'  => $store_url,
				'logo_url'   => isset( $args['logo_url'] ) ? (string) $args['logo_url'] : (string) get_option( 'ec_option_email_logo' ),
				/* 6.0.1: the header image is sized and placed by the merchant. Width is a share of the email body,
				   height is a ceiling in pixels ( 0 = no ceiling ), and the default stays the old 80px / centered. */
				/* A document can size and place its own logo ( Settings › Documents, wp_easycart_documents::open_args() ). */
				'logo_align' => ( isset( $args['logo_align'] ) && in_array( $args['logo_align'], array( 'left', 'center', 'right' ), true ) ) ? $args['logo_align'] : self::logo_align(),
				'logo_max_w' => isset( $args['logo_max_w'] ) ? max( 5, min( 100, (int) $args['logo_max_w'] ) ) : self::logo_number( 'ec_option_email_logo_max_width', 40, 5, 100 ),
				'logo_max_h' => isset( $args['logo_max_h'] ) ? max( 0, min( 600, (int) $args['logo_max_h'] ) ) : self::logo_number( 'ec_option_email_logo_max_height', 80, 0, 600 ),
			);
			return (array) apply_filters( 'wp_easycart_email_design_context', $ctx, $args );
		}

		/**
		 * Where the header image sits: left, center ( the default ) or right.
		 *
		 * @since 6.0.1
		 * @return string
		 */
		public static function logo_align() {
			$align = (string) get_option( 'ec_option_email_logo_align' );
			return in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'center';
		}

		/**
		 * One of the header image's size settings, kept inside sane bounds.
		 *
		 * @since 6.0.1
		 * @param string $option  Option name.
		 * @param int    $default Value when the option was never set.
		 * @param int    $min     Lowest allowed.
		 * @param int    $max     Highest allowed.
		 * @return int
		 */
		public static function logo_number( $option, $default, $min, $max ) {
			$value = get_option( $option );
			if ( '' === $value || null === $value || false === $value ) {
				return (int) $default;
			}
			$value = (int) $value;
			if ( $value < $min ) {
				return (int) $min;
			}
			return ( $value > $max ) ? (int) $max : $value;
		}
		/**
		 * Current context ( the one open() set, else defaults ).
		 *
		 * @return array
		 */
		public static function ctx() {
			if ( null === self::$ctx ) {
				self::$ctx = self::context();
			}
			return self::$ctx;
		}

		/**
		 * Inline style fragment.
		 *
		 * @param string $key text | small | label | link | heading | strong | muted | mono.
		 * @return string
		 */
		public static function css( $key ) {
			$c = self::ctx();
			$f = 'font-family:' . $c['font'] . ';';
			/* Flat pages: smaller type and leading ( 14px text in a PDF reads as large print ). */
			$t = self::fit( 'font-size:14px;line-height:1.55;', 'font-size:10.5px;line-height:1.35;' );
			switch ( $key ) {
				case 'small':
					return $f . self::fit( 'font-size:12px;line-height:1.5;', 'font-size:9.5px;line-height:1.3;' ) . 'color:#6b7280;';
				case 'label':
					return $f . self::fit( 'font-size:11px;', 'font-size:9px;' ) . 'line-height:1.4;color:#6b7280;text-transform:uppercase;letter-spacing:.06em;font-weight:600;';
				case 'link':
					return 'color:' . $c['accent'] . ';text-decoration:underline;';
				case 'heading':
					return $f . self::fit( 'font-size:22px;', 'font-size:15px;' ) . 'line-height:1.3;font-weight:700;color:#111827;';
				case 'strong':
					return $f . $t . 'color:#111827;font-weight:600;';
				case 'muted':
					return $f . $t . 'color:#6b7280;';
				case 'mono':
					return 'font-family:' . $c['mono'] . ';' . self::fit( 'font-size:14px;', 'font-size:11px;' ) . 'font-weight:600;color:#111827;word-break:break-all;';
				default:
					return $f . $t . 'color:#374151;';
			}
		}

		/**
		 * Text that must stay left-to-right inside RTL emails ( amounts, codes, tracking numbers ).
		 *
		 * @param string $text Plain text.
		 * @return string HTML.
		 */
		public static function ltr( $text ) {
			return '<span dir="ltr">' . esc_html( (string) $text ) . '</span>';
		}

		/**
		 * Formatted amount ( store currency ), LTR-safe.
		 *
		 * @param float $amount Amount.
		 * @return string HTML.
		 */
		public static function money( $amount ) {
			$text = isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? $GLOBALS['currency']->get_currency_display( $amount ) : number_format( (float) $amount, 2 );
			return self::ltr( $text );
		}

		/* ------------------------------------------------------------------ */
		/* Document                                                            */
		/* ------------------------------------------------------------------ */

		/**
		 * Doctype, head, body, preheader, 600px container, accent bar and header.
		 *
		 * @param array $args title, preheader, lang, accent, rtl, logo_url, store_url, store_name,
		 *                    header ( bool, default true ), header_align ( start | center ), eyebrow ( small label above the content ),
		 *                    @since 6.0.1 top_html ( escaped HTML above the accent bar: the Invoice PDF's business details and heading ).
		 * @return string
		 */
		public static function get_open( $args = array() ) {
			$args       = is_array( $args ) ? $args : array();
			self::$ctx  = self::context( $args );
			self::$pdf  = (bool) apply_filters( 'wp_easycart_email_design_flat', false, $args );
			self::$flat = ! empty( $args['flat'] ) || self::$pdf;
			$c          = self::$ctx;
			$lang      = isset( $args['lang'] ) ? (string) $args['lang'] : get_bloginfo( 'language' );
			$title     = isset( $args['title'] ) ? wp_strip_all_tags( (string) $args['title'] ) : $c['store_name'];
			$preheader = isset( $args['preheader'] ) ? trim( wp_strip_all_tags( (string) $args['preheader'] ) ) : '';
			/* 6.0.1: the header image's own alignment setting, unless the caller asked for one. */
			$align     = isset( $args['header_align'] ) ? ( 'center' === $args['header_align'] ? 'center' : $c['start'] ) : ( 'left' === $c['logo_align'] ? $c['start'] : ( 'right' === $c['logo_align'] ? $c['end'] : 'center' ) );

			$h  = '<!DOCTYPE html>' . "\n";
			$h .= '<html lang="' . esc_attr( $lang ) . '" dir="' . ( $c['rtl'] ? 'rtl' : 'ltr' ) . '" xmlns="http://www.w3.org/1999/xhtml"' . ( self::$flat ? '' : ' xmlns:o="urn:schemas-microsoft-com:office:office"' ) . '>' . "\n";
			$h .= '<head>' . "\n";
			$h .= '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . "\n";
			$h .= '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n";
			$h .= '<meta name="x-apple-disable-message-reformatting" />' . "\n";
			$h .= '<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no" />' . "\n";
			$h .= '<title>' . esc_html( $title ) . '</title>' . "\n";
			/* 6.0.9: Outlook on Windows ( Word's renderer ) reads pixel sizes at 96 dpi, so the images sized for it below keep their size on a scaled screen. */
			if ( ! self::$flat ) {
				$h .= '<!--[if gte mso 9]><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->' . "\n";
			}
			$h .= '<style type="text/css">'
				. 'body,table,td,a{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;}'
				. 'table,td{mso-table-lspace:0pt;mso-table-rspace:0pt;}'
				. 'img{-ms-interpolation-mode:bicubic;border:0;outline:none;text-decoration:none;}'
				. 'body{margin:0 !important;padding:0 !important;width:100% !important;}'
				/* Addresses, phone numbers and dates that mail clients turn into links keep the surrounding text style. */
				. 'a[x-apple-data-detectors],.ec-email-nolink a{color:inherit !important;text-decoration:none !important;font-size:inherit !important;font-family:inherit !important;font-weight:inherit !important;line-height:inherit !important;}'
				. 'u + #ec-email-body .ec-email-nolink a,#MessageViewBody .ec-email-nolink a{color:inherit !important;text-decoration:none !important;font-size:inherit !important;font-family:inherit !important;font-weight:inherit !important;line-height:inherit !important;}'
				. '@media only screen and (max-width:620px){'
				. '.ec-email-container{width:100% !important;}'
				. '.ec-email-pad{padding-left:20px !important;padding-right:20px !important;}'
				. '.ec-email-col{display:block !important;width:100% !important;box-sizing:border-box;}'
				. '.ec-email-col-gap{display:none !important;}'
				. '.ec-email-hide-sm{display:none !important;}'
				. '}'
				. ( isset( $args['extra_css'] ) ? (string) $args['extra_css'] : '' )
				. '</style>' . "\n";
			$h .= '</head>' . "\n";
			/* Flat ( PDF ) pages are white: a PDF renderer paints the body colour down to the foot of the page. */
			$h .= '<body id="ec-email-body" style="margin:0;padding:0;background-color:' . ( self::$flat ? '#ffffff' : '#f3f4f6' ) . ';">' . "\n";
			if ( '' !== $preheader ) {
				$h .= '<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">' . esc_html( $preheader ) . '</div>' . "\n";
			}
			/*
			 * "Flat" leaves out the grey page wrapper and the card border so the content table is a direct child of
			 * <body>: PDF renderers ( dompdf, PRO PDF receipt ) cannot split a nested table across pages, so a long
			 * receipt would otherwise start on a blank page and be cut off.
			 */
			if ( ! empty( $args['top_html'] ) ) {
				$h .= (string) $args['top_html'] . "\n";
			}
			if ( ! self::$flat ) {
				$h .= '<table role="presentation" class="ec-email-bg" width="100%" border="0" cellpadding="0" cellspacing="0" bgcolor="#f3f4f6" style="background-color:#f3f4f6;"><tr><td class="ec-email-shell" align="center" style="padding:24px 12px;">' . "\n";
				$h .= '<table role="presentation" class="ec-email-container" width="600" border="0" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:10px;border-collapse:separate;">' . "\n";
			} else {
				$h .= '<table role="presentation" class="ec-email-container" width="100%" border="0" cellpadding="0" cellspacing="0" style="width:100%;background-color:#ffffff;border-collapse:collapse;">' . "\n";
			}
			/* 6.0.3: a flat page with its own ruled heading block ( top_html ) skips the accent bar: two rules in a row. */
			if ( ! self::$flat || empty( $args['top_html'] ) ) {
				/* 6.0.9: mso-line-height-rule, or Outlook draws the 4px bar as tall as a line of text. */
				$h .= '<tr><td style="height:4px;line-height:4px;font-size:4px;' . ( self::$flat ? '' : 'mso-line-height-rule:exactly;' ) . 'background-color:' . esc_attr( $c['accent'] ) . ';border-radius:10px 10px 0 0;">&nbsp;</td></tr>' . "\n";
			}
			if ( ! isset( $args['header'] ) || $args['header'] ) {
				$h .= '<tr><td class="ec-email-pad" align="' . esc_attr( $align ) . '" style="padding:' . self::fit( '24px 32px 8px 32px', '10px 32px 2px 32px' ) . ';">';
				$h .= self::logo_markup( $c, 'center' === $align ? 'inline-block' : 'block', $c['logo_max_w'], self::$flat ? 0 : self::BOX );
				$h .= '</td></tr>' . "\n";
			}
			if ( ! empty( $args['eyebrow'] ) ) {
				$h .= '<tr><td class="ec-email-pad" align="' . esc_attr( $c['start'] ) . '" style="padding:12px 32px 0 32px;"><span style="display:inline-block;padding:3px 10px;border-radius:999px;background-color:#f3f4f6;' . esc_attr( self::css( 'label' ) ) . '">' . esc_html( $args['eyebrow'] ) . '</span></td></tr>' . "\n";
			}
			return $h;
		}

		/**
		 * The header's logo: the image, or the store name when there is none, linked to the store.
		 *
		 * @param array  $c       Context.
		 * @param string $display CSS display of the image ( block | inline-block ).
		 * @param int    $max_w   Widest the image may be, in % of the box it sits in.
		 * @param int    $box     @since 6.0.9 Width of that box in pixels, for Outlook ( 0: no Outlook twin, as on PDF and print pages ).
		 * @return string
		 */
		private static function logo_markup( $c, $display, $max_w, $box = 0 ) {
			if ( '' !== $c['logo_url'] ) {
				$logo_style = 'display:' . $display . ';max-width:' . (int) $max_w . '%;width:auto;height:auto;';
				if ( (int) $c['logo_max_h'] > 0 ) {
					$logo_style .= 'max-height:' . (int) $c['logo_max_h'] . 'px;';
				}
				$img = '<img src="' . esc_url( $c['logo_url'] ) . '" alt="' . esc_attr( $c['store_name'] ) . '" style="' . esc_attr( $logo_style ) . '" />';
				return '<a href="' . esc_url( $c['store_url'] ) . '" target="_blank" style="text-decoration:none;">' . ( $box > 0 ? self::mso_image( $img, $c['logo_url'], $c['store_name'], $display, (int) floor( $box * (int) $max_w / 100 ), (int) $c['logo_max_h'] ) : $img ) . '</a>';
			}
			return '<a href="' . esc_url( $c['store_url'] ) . '" target="_blank" style="font-family:' . esc_attr( $c['font'] ) . ';font-size:20px;font-weight:700;color:#111827;text-decoration:none;">' . esc_html( $c['store_name'] ) . '</a>';
		}

		/**
		 * An image sized by CSS only ( max-width in %, max-height ), with a twin in pixels for Outlook on Windows, which ignores
		 * that CSS and draws the file at its own size ( a 1500px logo stretched the 600px card ). The twin is in a conditional
		 * comment only Outlook reads, and every other client gets the image exactly as before. An image whose size can't be read
		 * without fetching it ( another site, an SVG ) stays as it is. Callers leave it out of flat ( PDF, print ) pages.
		 *
		 * @since 6.0.9
		 * @param string $img     The image tag every other client gets.
		 * @param string $url     The image's address.
		 * @param string $alt     Alternative text ( plain ).
		 * @param string $display CSS display ( block | inline-block ).
		 * @param int    $max_w   Widest it may be, in pixels.
		 * @param int    $max_h   Tallest it may be, in pixels ( 0 = no limit ).
		 * @return string
		 */
		private static function mso_image( $img, $url, $alt, $display, $max_w, $max_h ) {
			$fit = self::image_fit( $url, $max_w, $max_h );
			if ( ! $fit ) {
				return $img;
			}
			$mso = '<img src="' . esc_url( $url ) . '" width="' . (int) $fit[0] . '" height="' . (int) $fit[1] . '" border="0" alt="' . esc_attr( $alt ) . '" style="display:' . esc_attr( $display ) . ';width:' . (int) $fit[0] . 'px;height:' . (int) $fit[1] . 'px;border:0;" />';
			return '<!--[if mso]>' . $mso . '<![endif]--><!--[if !mso]><!-->' . $img . '<!--<![endif]-->';
		}

		/**
		 * The size an image shows at in every client but Outlook: its own size, made smaller to fit the width and the height
		 * limit as CSS does ( keeping its shape ). Null when its size is not known.
		 *
		 * @since 6.0.9
		 * @param string $url   Image address.
		 * @param int    $max_w Widest, in pixels.
		 * @param int    $max_h Tallest, in pixels ( 0 = no limit ).
		 * @return array|null array( width, height ).
		 */
		public static function image_fit( $url, $max_w, $max_h = 0 ) {
			$size = self::image_size( $url );
			if ( ! $size ) {
				return null;
			}
			$w = (float) $size[0];
			$h = (float) $size[1];
			if ( $max_w > 0 && $w > $max_w ) {
				$h = $h * $max_w / $w;
				$w = $max_w;
			}
			if ( $max_h > 0 && $h > $max_h ) {
				$w = $w * $max_h / $h;
				$h = $max_h;
			}
			return array( max( 1, (int) round( $w ) ), max( 1, (int) round( $h ) ) );
		}

		/**
		 * An image's own width and height, read only from this site's files ( the media library, wp-easycart-data ): an email is
		 * never held up fetching an image from another site. Kept for the request.
		 *
		 * @since 6.0.9
		 * @param string $url Image address.
		 * @return array|null array( width, height ).
		 */
		public static function image_size( $url ) {
			static $sizes = array();
			$url          = (string) $url;
			if ( '' === $url ) {
				return null;
			}
			if ( array_key_exists( $url, $sizes ) ) {
				return $sizes[ $url ];
			}
			/**
			 * An email image's own size ( array( width, height ) ), for an image this site can't read itself ( a CDN ).
			 *
			 * @since 6.0.9
			 * @param array|null $size Null to let WP EasyCart read it.
			 * @param string     $url  Image address.
			 */
			$size = apply_filters( 'wp_easycart_email_image_size', null, $url );
			if ( null === $size ) {
				$file = self::local_file( $url );
				if ( '' !== $file ) {
					$read = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that is not an image answers false.
					if ( is_array( $read ) && ! empty( $read[0] ) && ! empty( $read[1] ) ) {
						$size = array( (int) $read[0], (int) $read[1] );
					}
				}
			}
			$sizes[ $url ] = ( is_array( $size ) && isset( $size[0], $size[1] ) && (int) $size[0] > 0 && (int) $size[1] > 0 ) ? array( (int) $size[0], (int) $size[1] ) : null;
			return $sizes[ $url ];
		}

		/**
		 * The file on this site an address points at ( under wp-content: uploads and wp-easycart-data ), or ''.
		 *
		 * @since 6.0.9
		 * @param string $url Address.
		 * @return string
		 */
		private static function local_file( $url ) {
			if ( ! function_exists( 'content_url' ) || ! defined( 'WP_CONTENT_DIR' ) ) {
				return '';
			}
			$strip = static function ( $address ) {
				$address = (string) preg_replace( '#[?\#].*$#', '', (string) $address );
				return (string) preg_replace( '#^(?:https?:)?//(?:www\.)?#i', '', $address );
			};
			$base  = rtrim( $strip( content_url() ), '/' );
			$here  = $strip( $url );
			if ( '' === $base || 0 !== stripos( $here, $base . '/' ) ) {
				return '';
			}
			$rest = rawurldecode( substr( $here, strlen( $base ) ) );
			if ( false !== strpos( $rest, '..' ) || false !== strpos( $rest, "\0" ) ) {
				return '';
			}
			$file = rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' ) . $rest;
			return is_file( $file ) ? $file : '';
		}

		/**
		 * The logo on its own, for a document that places it somewhere other than the header row ( Settings › Documents ›
		 * Logo position: the Invoice PDF's heading, beside the packing slip's title ). The same image, size, link and store name
		 * fallback as the header. Its width setting is a share of the page, so in a narrower box it is worked out against that
		 * box: 40% of the page in a box that takes 55% of it is 73% of the box.
		 *
		 * @since 6.0.5
		 * @param array $args open() arguments that pick the logo ( logo_url, logo_max_w, logo_max_h, logo_align, store_url,
		 *                    store_name; wp_easycart_documents::open_args() gives a document's ).
		 * @param array $opts share ( int, % of the page the box it sits in takes; default 100 ), row ( bool: a full-width table
		 *                    lined up as the header row is, by logo_align; default false: the link alone ).
		 * @return string
		 */
		public static function get_logo( $args = array(), $opts = array() ) {
			$args  = is_array( $args ) ? $args : array();
			$opts  = is_array( $opts ) ? $opts : array();
			$c     = self::context( $args );
			$share = isset( $opts['share'] ) ? max( 1, min( 100, (int) $opts['share'] ) ) : 100;
			/* 6.0.9: an Outlook twin only in emails ( the packing slip sent by email ), never on PDF or print pages. */
			$flat = ! empty( $args['flat'] ) || self::$flat || (bool) apply_filters( 'wp_easycart_email_design_flat', false, $args );
			$logo = self::logo_markup( $c, 'inline-block', min( 100, (int) round( $c['logo_max_w'] * 100 / $share ) ), $flat ? 0 : (int) round( self::BOX * $share / 100 ) );
			if ( empty( $opts['row'] ) ) {
				return $logo;
			}
			$align = ( 'left' === $c['logo_align'] ) ? $c['start'] : ( ( 'right' === $c['logo_align'] ) ? $c['end'] : 'center' );
			return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="width:100%;"><tr><td align="' . esc_attr( $align ) . '" style="text-align:' . esc_attr( $align ) . ';">' . $logo . '</td></tr></table>';
		}

		/**
		 * Signature ( optional ), footer with the store link, closing tags.
		 *
		 * @param array $args footer_html ( e.g. an unsubscribe link ), after_html ( e.g. an open-tracking pixel ),
		 *                    signature ( bool, default true: ec_option_email_signature_text / _image ),
		 *                    @since 6.0.1 signature_text ( bool, default true ), signature_image ( URL, '' for none, default the
		 *                    store's ), signature_image_w ( % ), signature_image_h ( px ) — see get_signature(); store_address ( text
 *                    printed under the store name in the footer ).
		 * @return string
		 */
		public static function get_close( $args = array() ) {
			$args = is_array( $args ) ? $args : array();
			$c    = self::ctx();
			$h    = '';
			if ( ! isset( $args['signature'] ) || $args['signature'] ) {
				$h .= self::get_signature( $args );
			}
			$footer = '<a href="' . esc_url( $c['store_url'] ) . '" target="_blank" style="color:#6b7280;text-decoration:none;">' . esc_html( $c['store_name'] ) . '</a>';
			/* 6.0.1: the store address, for documents whose profile shows it ( wp_easycart_documents::close_args() ). */
			if ( ! empty( $args['store_address'] ) && is_string( $args['store_address'] ) ) {
				$footer .= '<br /><span class="ec-email-nolink">' . nl2br( esc_html( trim( $args['store_address'] ) ) ) . '</span>';
			}
			/* 6.0.5: the business details ( registered name, address, VAT or ABN number ) for documents whose profile shows them. */
			if ( ! empty( $args['seller_details'] ) && is_string( $args['seller_details'] ) ) {
				$footer .= '<br /><span class="ec-email-nolink ec-email-seller">' . nl2br( esc_html( trim( $args['seller_details'] ) ) ) . '</span>';
			}
			if ( ! empty( $args['footer_html'] ) ) {
				$footer .= '<br />' . $args['footer_html'];
			}
			$footer = (string) apply_filters( 'wp_easycart_email_footer_html', $footer, $args );
			$h     .= '<tr><td class="ec-email-pad" align="center" style="padding:' . self::fit( '24px 32px 24px 32px', '12px 32px 0 32px' ) . ';"><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding-top:' . self::fit( 16, 8 ) . 'px;border-top:1px solid #e5e7eb;' . esc_attr( self::css( 'small' ) ) . '">' . $footer . '</td></tr></table></td></tr>' . "\n";
			$h     .= '</table>' . "\n" . ( self::$flat ? '' : '</td></tr></table>' . "\n" );
			if ( ! empty( $args['after_html'] ) ) {
				$h .= $args['after_html'] . "\n";
			}
			$h        .= '</body>' . "\n" . '</html>' . "\n";
			self::$ctx  = null;
			self::$flat = false;
			self::$pdf  = false;
			return $h;
		}

		/**
		 * Signature text / image from Settings › Email ( '' when neither is set ).
		 *
		 * @since 6.0.1 $args: signature_text ( bool ), signature_image ( URL, '' for none; the store's when not given ),
		 *              signature_image_w ( % of the email ), signature_image_h ( px ceiling, 0 = none ). The store's image
		 *              size comes from ec_option_email_signature_image_max_width / _max_height ( 100 % / none ).
		 * @param array $args Overrides ( Settings › Documents, wp_easycart_documents::close_args() ).
		 * @return string
		 */
		public static function get_signature( $args = array() ) {
			$args  = is_array( $args ) ? $args : array();
			$text  = ( ! isset( $args['signature_text'] ) || $args['signature_text'] ) ? (string) get_option( 'ec_option_email_signature_text' ) : '';
			$image = isset( $args['signature_image'] ) ? (string) $args['signature_image'] : (string) get_option( 'ec_option_email_signature_image' );
			if ( '' === $text && '' === $image ) {
				return '';
			}
			$width  = isset( $args['signature_image_w'] ) ? max( 5, min( 100, (int) $args['signature_image_w'] ) ) : self::logo_number( 'ec_option_email_signature_image_max_width', 100, 5, 100 );
			$height = isset( $args['signature_image_h'] ) ? max( 0, min( 600, (int) $args['signature_image_h'] ) ) : self::logo_number( 'ec_option_email_signature_image_max_height', 0, 0, 600 );
			$c      = self::ctx();
			$h      = '<tr><td class="ec-email-pad" align="' . esc_attr( $c['start'] ) . '" style="padding:' . self::fit( 12, 8 ) . 'px 32px 0 32px;' . esc_attr( self::css( 'text' ) ) . '">';
			if ( '' !== $text ) {
				$h .= '<div style="margin:0 0 10px 0;">' . nl2br( esc_html( $text ) ) . '</div>';
			}
			if ( '' !== $image ) {
				$style = 'display:block;max-width:' . (int) $width . '%;width:auto;height:auto;' . ( $height > 0 ? 'max-height:' . (int) $height . 'px;' : '' );
				$img   = '<img src="' . esc_url( $image ) . '" alt="' . esc_attr( $c['store_name'] ) . '" style="' . esc_attr( $style ) . '" />';
				/* 6.0.9: the footer image in pixels for Outlook, as the logo. */
				$h .= self::$flat ? $img : self::mso_image( $img, $image, $c['store_name'], 'block', (int) floor( self::BOX * (int) $width / 100 ), (int) $height );
			}
			return $h . '</td></tr>' . "\n";
		}

		/* ------------------------------------------------------------------ */
		/* Sections and text                                                   */
		/* ------------------------------------------------------------------ */

		/**
		 * Open a full-width content row.
		 *
		 * @param array $args top ( px, default 16 ), bottom ( px, default 0 ), align ( start | center | end ), style ( extra CSS ).
		 * @return string
		 */
		public static function get_section_start( $args = array() ) {
			$c      = self::ctx();
			$top    = isset( $args['top'] ) ? (int) $args['top'] : self::fit( 16, 10 );
			$bottom = isset( $args['bottom'] ) ? (int) $args['bottom'] : 0;
			$align  = isset( $args['align'] ) ? ( 'center' === $args['align'] ? 'center' : ( 'end' === $args['align'] ? $c['end'] : $c['start'] ) ) : $c['start'];
			$style  = isset( $args['style'] ) ? (string) $args['style'] : '';
			return '<tr><td class="ec-email-pad" align="' . esc_attr( $align ) . '" style="padding:' . $top . 'px 32px ' . $bottom . 'px 32px;' . esc_attr( self::css( 'text' ) . $style ) . '">' . "\n";
		}

		/** @return string */
		public static function get_section_end() {
			return '</td></tr>' . "\n";
		}

		/**
		 * A whole section around ready-made HTML.
		 *
		 * @param string $html Inner HTML ( escaped ).
		 * @param array  $args See get_section_start().
		 * @return string
		 */
		public static function get_block( $html, $args = array() ) {
			return self::get_section_start( $args ) . $html . self::get_section_end();
		}

		/**
		 * Headline.
		 *
		 * @param string $html Escaped HTML.
		 * @return string
		 */
		public static function get_heading( $html ) {
			return '<p style="margin:0 0 ' . self::fit( 12, 6 ) . 'px 0;' . esc_attr( self::css( 'heading' ) ) . '">' . $html . '</p>' . "\n";
		}

		/**
		 * The greeting that opens a letter ( "Dear Jane Doe," ): the size of the text around it, bold, never a headline.
		 *
		 * @since 6.0.3 ( the receipt, shipped and password emails, the printable receipt and the invoice PDF drew it with heading(),
		 *              the size of a title; a customer asked why "Dear:" was bigger than the rest of the email )
		 * @param string $salutation_html Escaped HTML: the "Dear" phrase. A colon or comma at its end is dropped ( the English receipt's
		 *                                is "Dear:" ).
		 * @param string $name            Plain text: the customer's name, or ''. @since 6.0.9 With no name there is no greeting line
		 *                                ( it read "Dear," on accounts made without a name ), unless args alone says the salutation
		 *                                reads on its own.
		 * @param array  $args            comma ( bool, default true: end with a comma ), margin ( CSS ), @since 6.0.9 alone ( bool,
		 *                                default false: keep the salutation when there is no name, for one such as "Hello" ).
		 * @return string
		 */
		public static function get_greeting( $salutation_html, $name = '', $args = array() ) {
			$args       = is_array( $args ) ? $args : array();
			$salutation = rtrim( trim( (string) $salutation_html ), ":, \t" );
			$name       = trim( (string) $name );
			if ( '' === $name && empty( $args['alone'] ) ) {
				return '';
			}
			$html = $salutation . ( '' !== $name ? ( '' !== $salutation ? ' ' : '' ) . esc_html( $name ) : '' );
			if ( '' === $html ) {
				return '';
			}
			if ( ! isset( $args['comma'] ) || $args['comma'] ) {
				$html .= ',';
			}
			return self::get_paragraph(
				$html,
				array(
					'tone'   => 'strong',
					'margin' => isset( $args['margin'] ) ? (string) $args['margin'] : self::fit( '0 0 12px 0', '0 0 6px 0' ),
				)
			);
		}

		/**
		 * Paragraph.
		 *
		 * @param string $html Escaped HTML.
		 * @param array  $args tone ( text | small | muted | strong ), margin ( CSS, default "0 0 16px 0" ), nolink ( bool ).
		 * @return string
		 */
		public static function get_paragraph( $html, $args = array() ) {
			$tone   = isset( $args['tone'] ) ? (string) $args['tone'] : 'text';
			$margin = isset( $args['margin'] ) ? (string) $args['margin'] : self::fit( '0 0 16px 0', '0 0 6px 0' );
			return '<p' . ( ! empty( $args['nolink'] ) ? ' class="ec-email-nolink"' : '' ) . ' style="margin:' . esc_attr( $margin ) . ';' . esc_attr( self::css( $tone ) ) . '">' . $html . '</p>' . "\n";
		}

		/**
		 * Small uppercase label.
		 *
		 * @param string $html Escaped HTML.
		 * @return string
		 */
		public static function get_label( $html ) {
			return '<div style="margin:0 0 ' . self::fit( 6, 3 ) . 'px 0;' . esc_attr( self::css( 'label' ) ) . '">' . $html . '</div>';
		}

		/**
		 * Colored status banner ( payment failed, refunded, pre-order pickup … ) as a whole section.
		 *
		 * @param string $html Escaped HTML.
		 * @param string $tone success | danger | warning | info.
		 * @return string
		 */
		public static function get_notice( $html, $tone = 'info' ) {
			$tones = array(
				'success' => array( '#ecfdf5', '#16a34a', '#14532d' ),
				'danger'  => array( '#fef2f2', '#dc2626', '#7f1d1d' ),
				'warning' => array( '#fffbeb', '#d97706', '#78350f' ),
				'info'    => array( '#eff6ff', '#2563eb', '#1e3a8a' ),
			);
			$t = isset( $tones[ $tone ] ) ? $tones[ $tone ] : $tones['info'];
			$c = self::ctx();
			return '<tr><td class="ec-email-pad" style="padding:' . self::fit( 16, 10 ) . 'px 32px 0 32px;"><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-collapse:separate;"><tr>'
				. '<td align="' . esc_attr( $c['start'] ) . '" style="background-color:' . $t[0] . ';border-' . esc_attr( $c['start'] ) . ':4px solid ' . $t[1] . ';border-radius:6px;padding:' . self::fit( '12px 16px', '8px 12px' ) . ';' . esc_attr( self::css( 'strong' ) ) . 'color:' . $t[2] . ';">' . $html . '</td>'
				. '</tr></table></td></tr>' . "\n";
		}

		/* ------------------------------------------------------------------ */
		/* Cards, key / values, buttons                                        */
		/* ------------------------------------------------------------------ */

		/**
		 * Open a grey rounded card ( inside a section ).
		 *
		 * @param array $args padding ( CSS, default "16px 20px" ), background, border ( bool ).
		 * @return string
		 */
		public static function get_card_start( $args = array() ) {
			$c   = self::ctx();
			$pad = isset( $args['padding'] ) ? (string) $args['padding'] : '16px 20px';
			$bg  = isset( $args['background'] ) ? (string) $args['background'] : '#f9fafb';
			$bd  = isset( $args['dashed'] ) && $args['dashed'] ? '1px dashed #cbd5e1' : '1px solid #e5e7eb';
			return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="background-color:' . esc_attr( $bg ) . ';border:' . $bd . ';border-radius:8px;border-collapse:separate;"><tr><td align="' . esc_attr( $c['start'] ) . '" style="padding:' . esc_attr( $pad ) . ';' . esc_attr( self::css( 'text' ) ) . '">' . "\n";
		}

		/** @return string */
		public static function get_card_end() {
			return '</td></tr></table>' . "\n";
		}

		/**
		 * Label / value columns that stack on phones ( carrier + tracking, order number + date … ).
		 *
		 * @param array $pairs Each: array( 'label' => html, 'value' => html, 'mono' => bool ).
		 * @param array $args  @since 6.0.2 per_row ( int, default 0 = every pair on one row ): at most this many pairs side by
		 *                     side; the rest start new rows with the same column widths ( email clients that ignore the
		 *                     phone media query otherwise squeeze every pair into one row ).
		 *                     @since 6.0.5 align ( start | end, default start ): end puts the pairs at the end of the row, each
		 *                     lined up there ( the packing slip's facts beside its logo ).
		 * @return string
		 */
		public static function get_key_values( $pairs, $args = array() ) {
			$c       = self::ctx();
			$per_row = ( is_array( $args ) && isset( $args['per_row'] ) ) ? max( 0, (int) $args['per_row'] ) : 0;
			$at_end  = ( is_array( $args ) && isset( $args['align'] ) && 'end' === $args['align'] );
			$side    = $at_end ? $c['end'] : $c['start'];
			$gap     = $at_end ? $c['start'] : $c['end'];
			$cells   = array();
			foreach ( (array) $pairs as $pair ) {
				if ( ! isset( $pair['value'] ) || '' === trim( (string) $pair['value'] ) ) {
					continue;
				}
				$cells[] = $pair;
			}
			if ( ! $cells ) {
				return '';
			}
			$rows  = ( $per_row > 0 && count( $cells ) > $per_row ) ? array_chunk( $cells, $per_row ) : array( $cells );
			$width = ( count( $rows ) > 1 ) ? ( floor( 100 / $per_row ) . '%' ) : '';
			$html  = '';
			foreach ( $rows as $row_index => $row ) {
				$html .= '<tr>';
				foreach ( $row as $pair ) {
					$value_css = ! empty( $pair['mono'] ) ? self::css( 'mono' ) : 'font-family:' . $c['font'] . ';font-size:15px;font-weight:600;color:#111827;';
					$html     .= '<td class="ec-email-col" valign="top" align="' . esc_attr( $side ) . '"' . ( '' !== $width ? ' width="' . esc_attr( $width ) . '"' : '' ) . ' style="' . ( '' !== $width ? 'width:' . esc_attr( $width ) . ';' : '' ) . 'padding-top:' . ( $row_index > 0 ? 10 : 4 ) . 'px;padding-bottom:4px;padding-' . esc_attr( $gap ) . ':16px;' . ( $at_end ? 'text-align:' . esc_attr( $side ) . ';' : '' ) . esc_attr( self::css( 'text' ) ) . '">'
						. '<div style="' . esc_attr( self::css( 'label' ) ) . '">' . ( isset( $pair['label'] ) ? $pair['label'] : '' ) . '</div>'
						. '<div style="' . esc_attr( $value_css ) . '">' . $pair['value'] . '</div></td>';
				}
				/* A short last row keeps the columns above it: empty cells, hidden on phones where the columns stack. */
				for ( $i = count( $row ); '' !== $width && $i < $per_row; $i++ ) {
					$html .= '<td class="ec-email-col-gap" width="' . esc_attr( $width ) . '" style="width:' . esc_attr( $width ) . ';font-size:0;line-height:0;">&nbsp;</td>';
				}
				$html .= '</tr>';
			}
			return '<table role="presentation"' . ( $at_end ? ' align="' . esc_attr( $side ) . '"' : ' width="100%"' ) . ' border="0" cellpadding="0" cellspacing="0">' . $html . '</table>' . "\n";
		}

		/**
		 * Bulletproof button ( table cell with the accent background ).
		 *
		 * @param string $url  Link.
		 * @param string $text Plain text label.
		 * @param array  $args variant ( primary | secondary ), margin ( CSS ), arrow ( bool ).
		 * @return string
		 */
		public static function get_button( $url, $text, $args = array() ) {
			if ( '' === (string) $url ) {
				return '';
			}
			$c         = self::ctx();
			$secondary = isset( $args['variant'] ) && 'secondary' === $args['variant'];
			$bg        = $secondary ? '#ffffff' : $c['accent'];
			$fg        = $secondary ? '#111827' : $c['on_accent'];
			$line      = $secondary ? '#d1d5db' : $c['accent'];
			$border    = '1px solid ' . $line;
			$margin    = isset( $args['margin'] ) ? (string) $args['margin'] : '0';
			$label     = esc_html( wp_strip_all_tags( (string) $text ) ) . ( ! empty( $args['arrow'] ) ? ' &rarr;' : '' );
			$align     = ( isset( $args['align'] ) && 'center' === $args['align'] ) ? ' align="center"' : '';
			$table     = function ( $margin_css, $mso ) use ( $url, $c, $bg, $fg, $line, $border, $label, $align, $secondary ) {
				return '<table role="presentation" border="0" cellpadding="0" cellspacing="0"' . ( null !== $margin_css ? ' style="margin:' . esc_attr( $margin_css ) . ';"' : '' ) . $align . '><tr>'
					. '<td align="center" bgcolor="' . esc_attr( $bg ) . '" style="border-radius:6px;background-color:' . esc_attr( $bg ) . ';' . ( $mso ? 'mso-padding-alt:11px 22px;' . ( $secondary ? 'mso-border-alt:solid ' . esc_attr( $line ) . ' .75pt;' : '' ) : '' ) . '">'
					. '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:11px 22px;font-family:' . esc_attr( $c['font'] ) . ';font-size:14px;font-weight:600;color:' . esc_attr( $fg ) . ';text-decoration:none;border-radius:6px;border:' . esc_attr( $border ) . ';' . ( $mso ? 'mso-border-alt:none;' : '' ) . '">' . ( $mso ? '<span style="color:' . esc_attr( $fg ) . ';">' . $label . '</span>' : $label ) . '</a>'
					. '</td></tr></table>';
			};
			if ( self::$flat ) {
				return $table( $margin, false ) . "\n";
			}

			/*
			 * 6.0.9: Outlook on Windows ( Word's renderer ) ignores the link's padding, draws its border around the words only, turns
			 * a visited link purple and puts the table's bottom margin inside the coloured cell. It gets the padding on the cell and, for
			 * a white button, the border ( mso-padding-alt, mso-border-alt, which other clients ignore; on a coloured button the cell's
			 * border left a hairline ), none on the link, the label's colour on a span, and a button with a
			 * margin as a copy in a wrapper cell whose padding is the margin, in a conditional comment only Outlook reads; every other
			 * client gets the button it always got ( the copy for them is hidden from Outlook ).
			 */
			if ( '' === trim( (string) preg_replace( '/[0\s]|px/', '', $margin ) ) ) {
				return $table( $margin, true ) . "\n";
			}
			return '<!--[if mso]><table role="presentation" border="0" cellpadding="0" cellspacing="0"' . $align . '><tr><td style="padding:' . esc_attr( $margin ) . ';">' . $table( null, true ) . '</td></tr></table><![endif]-->'
				. '<!--[if !mso]><!-->' . $table( $margin, false ) . '<!--<![endif]-->' . "\n";
		}

		/**
		 * A link printed as its own address ( for clients that block buttons ), which wraps anywhere, in Outlook too: Outlook
		 * ignores word-break, so the address sits in a fixed-layout table, where a long one wraps instead of stretching the card.
		 *
		 * @since 6.0.9
		 * @param string $url  Address.
		 * @param array  $args tone ( small | text | muted, default small ), margin ( CSS, default 0 ), before_html ( escaped HTML on the
		 *                     line above the link, such as "If the button does not work, copy this link into your browser:" ).
		 * @return string
		 */
		public static function get_plain_link( $url, $args = array() ) {
			$url = (string) $url;
			if ( '' === $url ) {
				return '';
			}
			$args   = is_array( $args ) ? $args : array();
			$tone   = isset( $args['tone'] ) ? (string) $args['tone'] : 'small';
			$margin = isset( $args['margin'] ) ? (string) $args['margin'] : '0';
			$before = isset( $args['before_html'] ) && '' !== (string) $args['before_html'] ? (string) $args['before_html'] . '<br />' : '';
			$c      = self::ctx();
			return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="table-layout:fixed;width:100%;margin:' . esc_attr( $margin ) . ';"><tr>'
				. '<td align="' . esc_attr( $c['start'] ) . '" style="' . esc_attr( self::css( $tone ) ) . 'word-wrap:break-word;">'
				. $before . '<a href="' . esc_url( $url ) . '" target="_blank" style="' . esc_attr( self::css( 'link' ) ) . 'word-break:break-all;">' . esc_html( $url ) . '</a>'
				. '</td></tr></table>' . "\n";
		}

		/**
		 * A section holding one button.
		 *
		 * @param string $url  Link.
		 * @param string $text Label.
		 * @param array  $args Button args plus top / bottom / align.
		 * @return string
		 */
		public static function get_button_row( $url, $text, $args = array() ) {
			$button = self::get_button( $url, $text, $args );
			if ( '' === $button ) {
				return '';
			}
			$section = array(
				'top'    => isset( $args['top'] ) ? $args['top'] : 8,
				'bottom' => isset( $args['bottom'] ) ? $args['bottom'] : 8,
				'align'  => isset( $args['align'] ) ? $args['align'] : 'start',
			);
			return self::get_block( $button, $section );
		}

		/**
		 * Dashed coupon / code box.
		 *
		 * @param string $code      Code ( plain ).
		 * @param string $label_html Escaped label.
		 * @param string $note_html  Escaped note under the code.
		 * @return string
		 */
		public static function get_code_box( $code, $label_html = '', $note_html = '' ) {
			$h  = self::get_card_start(
				array(
					'dashed'     => true,
					'background' => '#f8fafc',
					'padding'    => '14px 18px',
				)
			);
			$h .= ( '' !== $label_html ? '<div style="' . esc_attr( self::css( 'text' ) ) . '">' . $label_html . '</div>' : '' );
			$h .= '<div style="' . esc_attr( self::css( 'mono' ) ) . 'font-size:18px;letter-spacing:.04em;margin-top:4px;">' . self::ltr( $code ) . '</div>';
			$h .= ( '' !== $note_html ? '<div style="margin-top:4px;' . esc_attr( self::css( 'small' ) ) . '">' . $note_html . '</div>' : '' );
			return $h . self::get_card_end();
		}

		/* ------------------------------------------------------------------ */
		/* Addresses                                                           */
		/* ------------------------------------------------------------------ */

		/**
		 * Address lines in the destination country's order.
		 *
		 * @param object|array $source Order / user row.
		 * @param string       $side   Field prefix, e.g. 'billing' or 'shipping' ( '' for none ).
		 * @param array        $map    Field => property overrides ( first_name, last_name, company_name, address_line_1,
		 *                             address_line_2, city, state, zip, country, country_name, phone ).
		 * @return array array( 'lines' => string[], 'phone' => string, 'has' => bool ).
		 */
		public static function address( $source, $side = 'billing', $map = array() ) {
			$source = is_array( $source ) ? (object) $source : $source;
			$get    = function ( $field ) use ( $source, $side, $map ) {
				$key = isset( $map[ $field ] ) ? $map[ $field ] : ( '' !== $side ? $side . '_' . $field : $field );
				return ( is_object( $source ) && isset( $source->{$key} ) && is_scalar( $source->{$key} ) ) ? trim( (string) $source->{$key} ) : '';
			};
			$city = $get( 'city' );
			$zip  = $get( 'zip' );
			if ( class_exists( 'wp_easycart_address' ) ) { /* 6.0.5: one rule for every address WP EasyCart prints */
				$parts = wp_easycart_address::parts( $source, $side, $map );
				$lines = (array) apply_filters( 'wp_easycart_email_address_lines', wp_easycart_address::render( $parts ), $side, $source );
				return array(
					'lines' => $lines,
					'phone' => $parts['phone'],
					'has'   => ( '' !== $parts['line1'] || '' !== $parts['city'] || '' !== $parts['zip'] ),
				);
			}
			$lines   = array();
			$lines[] = trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) );
			$lines[] = $get( 'company_name' );
			$lines[] = $get( 'address_line_1' );
			$lines[] = $get( 'address_line_2' );
			$country = strtoupper( $get( 'country' ) );
			$state   = $get( 'state' );
			if ( in_array( $country, array( 'GB', 'IE', 'IM', 'JE', 'GG' ), true ) ) {
				$lines[] = $city;
				$lines[] = $state;
				$lines[] = $zip;
			} elseif ( in_array( $country, array( 'AT', 'BE', 'BG', 'CH', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IS', 'IT', 'LI', 'LT', 'LU', 'MC', 'NL', 'NO', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'TR' ), true ) ) {
				$lines[] = trim( $zip . ' ' . $city );
				$lines[] = $state;
			} else {
				$line = $city;
				if ( '' !== $state ) {
					$line .= ( '' !== $line ? ', ' : '' ) . $state;
				}
				if ( '' !== $zip ) {
					$line .= ( '' !== $line ? ' ' : '' ) . $zip;
				}
				$lines[] = $line;
			}
			$country_name = $get( 'country_name' );
			$lines[]      = ( '' !== $country_name ) ? $country_name : $get( 'country' );
			$lines        = array_values( array_filter( $lines, 'strlen' ) );
			$lines        = (array) apply_filters( 'wp_easycart_email_address_lines', $lines, $side, $source );
			return array(
				'lines' => $lines,
				'phone' => $get( 'phone' ),
				'has'   => ( '' !== $get( 'address_line_1' ) || '' !== $city || '' !== $zip ),
			);
		}

		/**
		 * One or two address cards side by side ( stacked on phones ). Cards without an address are skipped.
		 *
		 * @param array  $cards      Each: array( 'label' => html, 'address' => address() result ).
		 * @param string $extra_html Escaped HTML under the cards ( e.g. VAT number ).
		 * @return string Whole section, '' when there is nothing to show.
		 */
		public static function get_address_cards( $cards, $extra_html = '' ) {
			$c     = self::ctx();
			$cards = array_values(
				array_filter(
					(array) $cards,
					function ( $card ) {
						return ! empty( $card['address']['has'] );
					}
				)
			);
			if ( ! $cards && '' === $extra_html ) {
				return '';
			}
			$width = ( 2 === count( $cards ) ) ? '48%' : '100%';
			$cells = '';
			foreach ( $cards as $i => $card ) {
				if ( $i > 0 ) {
					$cells .= '<td class="ec-email-col-gap" width="4%" style="width:4%;font-size:0;line-height:0;">&nbsp;</td>';
				}
				$body = implode( '<br />', array_map( 'esc_html', $card['address']['lines'] ) );
				if ( '' !== $card['address']['phone'] ) {
					$body .= '<br /><span style="color:#6b7280;">' . esc_html( $card['address']['phone'] ) . '</span>';
				}
				$cells .= '<td class="ec-email-col" width="' . $width . '" valign="top" align="' . esc_attr( $c['start'] ) . '" style="width:' . $width . ';padding:0 0 ' . self::fit( 12, 4 ) . 'px 0;">'
					. '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:8px;border-collapse:separate;"><tr>'
					. '<td align="' . esc_attr( $c['start'] ) . '" style="padding:' . self::fit( '14px 16px', '6px 10px' ) . ';">'
					. self::get_label( isset( $card['label'] ) ? $card['label'] : '' )
					. '<div class="ec-email-nolink" style="' . esc_attr( self::css( 'text' ) ) . 'color:#111827;">' . $body . '</div>'
					. '</td></tr></table></td>';
			}
			$h  = '<tr><td class="ec-email-pad" style="padding:' . self::fit( '16px 32px 8px 32px', '10px 32px 2px 32px' ) . ';"><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">';
			$h .= $cells ? '<tr>' . $cells . '</tr>' : '';
			if ( '' !== $extra_html ) {
				$h .= '<tr><td colspan="' . max( 1, ( 2 * count( $cards ) ) - 1 ) . '" align="' . esc_attr( $c['start'] ) . '" style="padding:0 0 8px 0;' . esc_attr( self::css( 'small' ) ) . '">' . $extra_html . '</td></tr>';
			}
			return $h . '</table></td></tr>' . "\n";
		}

		/* ------------------------------------------------------------------ */
		/* Items and totals                                                    */
		/* ------------------------------------------------------------------ */

		/**
		 * Open the item table ( as a section ) with its header row.
		 *
		 * @param array $labels product, qty, unit, total ( escaped HTML; a missing / null key drops that column ).
		 * @return string
		 */
		public static function get_items_start( $labels = array() ) {
			$c  = self::ctx();
			$th = 'border-bottom:2px solid #111827;' . self::css( 'label' );
			$b  = self::fit( 8, 5 );
			if ( self::$flat ) {
				/*
				 * 6.0.3: flat pages close the content table and give the items a table of their own, a direct child of
				 * <body>, so dompdf can break between item rows. Nested in one row, the whole list moved to the next page.
				 */
				$h = '</table>' . "\n" . '<table role="presentation" class="ec-email-items"' . ( self::$pdf ? ' width="100%"' : '' ) . ' border="0" cellpadding="0" cellspacing="0" style="' . ( self::$pdf ? 'width:100%;margin:10px 0 0 0;' : 'margin:10px 32px 0 32px;' ) . 'border-collapse:collapse;"><thead><tr>';
			} else {
				$h = '<tr><td class="ec-email-pad" style="padding:16px 32px 0 32px;"><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-collapse:collapse;"><tr>';
			}
			/* Without a table width ( side margins on a page ), the product column takes the rest of the line. */
			$h .= '<td align="' . esc_attr( $c['start'] ) . '"' . ( self::$flat && ! self::$pdf ? ' width="100%"' : '' ) . ' style="padding:0 0 ' . $b . 'px 0;' . esc_attr( $th ) . '">' . ( isset( $labels['product'] ) ? $labels['product'] : '' ) . '</td>';
			if ( isset( $labels['qty'] ) ) {
				$h .= '<td align="center" width="44" style="padding:0 4px ' . $b . 'px 4px;' . esc_attr( $th ) . '">' . $labels['qty'] . '</td>';
			}
			if ( isset( $labels['unit'] ) ) {
				$h .= '<td class="ec-email-hide-sm" align="' . esc_attr( $c['end'] ) . '" width="90" style="padding:0 4px ' . $b . 'px 4px;' . esc_attr( $th ) . '">' . $labels['unit'] . '</td>';
			}
			if ( isset( $labels['total'] ) ) {
				$h .= '<td align="' . esc_attr( $c['end'] ) . '" width="90" style="padding:0 0 ' . $b . 'px 4px;' . esc_attr( $th ) . '">' . $labels['total'] . '</td>';
			}
			if ( self::$flat ) {
				return $h . '</tr></thead><tbody>' . "\n";
			}
			return $h . '</tr>' . "\n";
		}

		/**
		 * Open one item row: image cell, then a details table whose first row is the title.
		 * Echo detail rows ( get_detail() or any "<tr><td>…</td></tr>" a hook prints ) before item_end().
		 *
		 * @param array $args image_url, image_alt, image_width ( default 70 ), title_html.
		 * @return string
		 */
		public static function get_item_start( $args = array() ) {
			$c     = self::ctx();
			$width = isset( $args['image_width'] ) ? max( 32, min( 120, (int) $args['image_width'] ) ) : 70;
			$width = self::$flat ? min( $width, 44 ) : $width;
			$h     = '<tr><td valign="top" align="' . esc_attr( $c['start'] ) . '" style="padding:' . self::fit( 14, 6 ) . 'px 0;border-bottom:1px solid #e5e7eb;"><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr>';
			if ( ! empty( $args['image_url'] ) ) {
				/* 6.0.8: a JPEG or PNG copy about twice the width shown ( it was the 1024px copy the order saved ) */
				$image_url = class_exists( 'wp_easycart_product_photos' ) ? wp_easycart_product_photos::src( (string) $args['image_url'], 'email', $width ) : (string) $args['image_url'];
				$h .= '<td class="ec_receipt_item_image" valign="top" width="' . ( $width + 12 ) . '" style="width:' . ( $width + 12 ) . 'px;padding-' . esc_attr( $c['end'] ) . ':' . self::fit( 12, 10 ) . 'px;">'
					. '<img src="' . esc_url( $image_url ) . '" width="' . $width . '" alt="' . esc_attr( isset( $args['image_alt'] ) ? wp_strip_all_tags( (string) $args['image_alt'] ) : '' ) . '" style="display:block;width:' . $width . 'px;max-width:' . $width . 'px;height:auto;border-radius:6px;border:1px solid #e5e7eb;" /></td>';
			}
			$h .= '<td valign="top" align="' . esc_attr( $c['start'] ) . '" style="' . esc_attr( self::css( 'text' ) ) . 'word-wrap:break-word;overflow-wrap:anywhere;">';
			$h .= '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="' . esc_attr( self::css( 'small' ) ) . '">';
			$h .= '<tr><td style="font-family:' . esc_attr( $c['font'] ) . ';font-size:' . self::fit( 14, 11 ) . 'px;line-height:1.4;font-weight:600;color:#111827;padding:0 0 ' . self::fit( 2, 1 ) . 'px 0;">' . ( isset( $args['title_html'] ) ? $args['title_html'] : '' ) . '</td></tr>' . "\n";
			return $h;
		}

		/**
		 * One detail row under an item title ( SKU, option, gift message, download link … ).
		 *
		 * @param string $html Escaped HTML.
		 * @param array  $args nolink ( bool ), style ( extra CSS ).
		 * @return string
		 */
		public static function get_detail( $html, $args = array() ) {
			return '<tr><td' . ( ! empty( $args['nolink'] ) ? ' class="ec-email-nolink"' : '' ) . ' style="' . esc_attr( self::css( 'small' ) . ( isset( $args['style'] ) ? $args['style'] : '' ) ) . '">' . $html . '</td></tr>' . "\n";
		}

		/**
		 * "Label: value" detail row.
		 *
		 * @param string $label_html Escaped label.
		 * @param string $value_html Escaped value.
		 * @return string
		 */
		public static function get_option_detail( $label_html, $value_html ) {
			return self::get_detail( ( '' !== $label_html ? '<strong style="color:#374151;">' . $label_html . ':</strong> ' : '' ) . $value_html );
		}

		/**
		 * Close an item row with its quantity / price cells.
		 *
		 * @param array $args qty ( plain ), unit_html, total_html ( escaped; omit a key to omit that column, matching items_start() ).
		 * @return string
		 */
		public static function get_item_end( $args = array() ) {
			$c    = self::ctx();
			$cell = 'border-bottom:1px solid #e5e7eb;' . self::css( 'text' );
			$pad  = self::fit( 14, 6 );
			$h    = '</table></td></tr></table></td>';
			if ( array_key_exists( 'qty', $args ) ) {
				$h .= '<td valign="top" align="center" style="padding:' . $pad . 'px 4px;' . esc_attr( $cell ) . '">' . esc_html( (string) $args['qty'] ) . '</td>';
			}
			if ( array_key_exists( 'unit_html', $args ) ) {
				$h .= '<td class="ec-email-hide-sm" valign="top" align="' . esc_attr( $c['end'] ) . '" style="padding:' . $pad . 'px 4px;white-space:nowrap;' . esc_attr( $cell ) . '">' . $args['unit_html'] . '</td>';
			}
			if ( array_key_exists( 'total_html', $args ) ) {
				$h .= '<td valign="top" align="' . esc_attr( $c['end'] ) . '" style="padding:' . $pad . 'px 0 ' . $pad . 'px 4px;white-space:nowrap;' . esc_attr( $cell ) . 'color:#111827;font-weight:600;">' . $args['total_html'] . '</td>';
			}
			return $h . '</tr>' . "\n";
		}

		/** @return string */
		public static function get_items_end() {
			if ( self::$flat ) {
				/* Reopen the content table items_start() closed; get_close() ends it. */
				return '</tbody></table>' . "\n" . '<table role="presentation" class="ec-email-container" width="100%" border="0" cellpadding="0" cellspacing="0" style="width:100%;background-color:#ffffff;border-collapse:collapse;">' . "\n";
			}
			return '</table></td></tr>' . "\n";
		}

		/**
		 * Totals block ( a section ).
		 *
		 * @param array $rows  Each: array( label_html, value_html ) or array( 'label' => html, 'value' => html, 'tone' => 'danger'|'success'|'strong' ).
		 * @param array $grand Optional array( label_html, value_html ) shown bold under a rule.
		 * @return string
		 */
		public static function get_totals( $rows, $grand = array() ) {
			$c = self::ctx();
			$h = '<tr><td class="ec-email-pad" style="padding:' . self::fit( '12px 32px 8px 32px', '6px 32px 2px 32px' ) . ';"><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">';
			foreach ( (array) $rows as $row ) {
				$label = isset( $row['label'] ) ? $row['label'] : ( isset( $row[0] ) ? $row[0] : '' );
				$value = isset( $row['value'] ) ? $row['value'] : ( isset( $row[1] ) ? $row[1] : '' );
				$tone  = isset( $row['tone'] ) ? $row['tone'] : '';
				$color = ( 'danger' === $tone ) ? '#b91c1c' : ( ( 'success' === $tone ) ? '#15803d' : '#111827' );
				$h    .= '<tr><td align="' . esc_attr( $c['end'] ) . '" style="padding:' . self::fit( 3, 2 ) . 'px 12px ' . self::fit( 3, 2 ) . 'px 0;' . esc_attr( self::css( 'muted' ) ) . ( 'strong' === $tone ? 'font-weight:700;color:#111827;' : '' ) . '">' . $label . '</td>'
					. '<td align="' . esc_attr( $c['end'] ) . '" width="120" style="padding:' . self::fit( 3, 2 ) . 'px 0;white-space:nowrap;' . esc_attr( self::css( 'text' ) ) . 'color:' . $color . ';' . ( 'strong' === $tone ? 'font-weight:700;' : '' ) . '">' . $value . '</td></tr>';
			}
			if ( ! empty( $grand ) ) {
				$big = 'font-family:' . $c['font'] . ';font-size:' . self::fit( 15, 12 ) . 'px;font-weight:700;color:#111827;';
				$h  .= '<tr><td align="' . esc_attr( $c['end'] ) . '" style="padding:' . self::fit( 10, 6 ) . 'px 12px 0 0;border-top:1px solid #e5e7eb;' . esc_attr( $big ) . '">' . $grand[0] . '</td>'
					. '<td align="' . esc_attr( $c['end'] ) . '" width="120" style="padding:' . self::fit( 10, 6 ) . 'px 0 0 0;border-top:1px solid #e5e7eb;white-space:nowrap;' . esc_attr( $big ) . '">' . $grand[1] . '</td></tr>';
			}
			return $h . '</table></td></tr>' . "\n";
		}

		/**
		 * Simple data table for admin digests ( low stock report, etc. ).
		 *
		 * @param array $head  Escaped header cells; array( html, 'align' ) pairs allowed.
		 * @param array $rows  Rows of escaped cells.
		 * @return string Table HTML ( place it inside a section ).
		 */
		public static function get_table( $head, $rows ) {
			$c  = self::ctx();
			$h  = '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-collapse:collapse;"><tr>';
			$al = array();
			foreach ( (array) $head as $i => $cell ) {
				$html     = is_array( $cell ) ? $cell[0] : $cell;
				$al[ $i ] = ( is_array( $cell ) && isset( $cell[1] ) && 'end' === $cell[1] ) ? $c['end'] : $c['start'];
				$h       .= '<td align="' . esc_attr( $al[ $i ] ) . '" style="padding:0 6px 8px 6px;border-bottom:2px solid #111827;' . esc_attr( self::css( 'label' ) ) . '">' . $html . '</td>';
			}
			$h .= '</tr>';
			foreach ( (array) $rows as $row ) {
				$h .= '<tr>';
				foreach ( array_values( (array) $row ) as $i => $cell ) {
					$h .= '<td align="' . esc_attr( isset( $al[ $i ] ) ? $al[ $i ] : $c['start'] ) . '" valign="top" style="padding:10px 6px;border-bottom:1px solid #e5e7eb;' . esc_attr( self::css( 'text' ) ) . '">' . $cell . '</td>';
				}
				$h .= '</tr>';
			}
			return $h . '</table>' . "\n";
		}

		/* ------------------------------------------------------------------ */
		/* Data helpers                                                        */
		/* ------------------------------------------------------------------ */

		/**
		 * Carrier tracking page for a tracking number ( '' when the carrier is unknown ).
		 *
		 * @param string $carrier  Carrier name.
		 * @param string $tracking Tracking number.
		 * @return string
		 */
		public static function tracking_url( $carrier, $tracking ) {
			/* 6.0.3: every carrier the order screens offer ( wp_easycart_carriers ); the map below is for an older load order. */
			if ( class_exists( 'wp_easycart_carriers' ) ) {
				return wp_easycart_carriers::tracking_url( $carrier, $tracking );
			}
			$carrier  = strtolower( trim( (string) $carrier ) );
			$tracking = trim( (string) $tracking );
			if ( '' === $carrier || '' === $tracking ) {
				return '';
			}
			$map = (array) apply_filters(
				'wp_easycart_ecv2_tracking_url_map',
				array(
					'usps'           => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=%s',
					'ups'            => 'https://www.ups.com/track?tracknum=%s',
					'fedex'          => 'https://www.fedex.com/fedextrack/?trknbr=%s',
					'dhl'            => 'https://www.dhl.com/en/express/tracking.html?AWB=%s',
					'canada post'    => 'https://www.canadapost-postescanada.ca/track-reperage/en#/search?searchFor=%s',
					'royal mail'     => 'https://www.royalmail.com/track-your-item#/tracking-results/%s',
					'auspost'        => 'https://auspost.com.au/mypost/track/#/details/%s',
					'australia post' => 'https://auspost.com.au/mypost/track/#/details/%s',
				)
			);
			if ( isset( $map[ $carrier ] ) ) {
				return sprintf( $map[ $carrier ], rawurlencode( $tracking ) );
			}
			foreach ( $map as $key => $url ) {
				if ( '' !== (string) $key && false !== strpos( $carrier, (string) $key ) ) {
					return sprintf( $url, rawurlencode( $tracking ) );
				}
			}
			return '';
		}

		/**
		 * Product image for an order / cart line, with the store's fallbacks ( same order as the legacy templates ).
		 *
		 * @param string $image1           image1 value.
		 * @param bool   $is_deconetwork   DecoNetwork line.
		 * @param string $deconetwork_link DecoNetwork image path.
		 * @return string URL ( https kept ).
		 */
		public static function product_image_url( $image1, $is_deconetwork = false, $deconetwork_link = '' ) {
			$image1 = (string) $image1;
			if ( $is_deconetwork ) {
				return 'https://' . get_option( 'ec_option_deconetwork_url' ) . $deconetwork_link;
			}
			if ( 'http://' === substr( $image1, 0, 7 ) || 'https://' === substr( $image1, 0, 8 ) ) {
				return $image1;
			}
			if ( '' !== $image1 && defined( 'EC_PLUGIN_DATA_DIRECTORY' ) && file_exists( EC_PLUGIN_DATA_DIRECTORY . '/products/pics1/' . $image1 ) && ! is_dir( EC_PLUGIN_DATA_DIRECTORY . '/products/pics1/' . $image1 ) ) {
				return plugins_url( 'wp-easycart-data/products/pics1/' . $image1, EC_PLUGIN_DATA_DIRECTORY );
			}
			if ( '' !== (string) get_option( 'ec_option_product_image_default' ) ) {
				return (string) get_option( 'ec_option_product_image_default' );
			}
			if ( defined( 'EC_PLUGIN_DATA_DIRECTORY' ) && file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg' ) ) {
				return plugins_url( 'wp-easycart-data/design/theme/' . get_option( 'ec_option_base_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DATA_DIRECTORY );
			}
			return plugins_url( 'wp-easycart/design/theme/' . get_option( 'ec_option_latest_theme' ) . '/images/ec_image_not_found.jpg', EC_PLUGIN_DIRECTORY );
		}

		/**
		 * Wrap a plain-text or bare-HTML message ( built in PHP, not a template ) in the store design.
		 *
		 * @param string $body_html Escaped HTML body ( paragraphs / links ).
		 * @param array  $args      open() args plus heading ( plain ), button_url, button_text, eyebrow, footer_html.
		 * @return string Complete HTML email.
		 */
		public static function wrap( $body_html, $args = array() ) {
			$args = is_array( $args ) ? $args : array();
			$h    = self::get_open( $args );
			$h   .= self::get_section_start();
			if ( ! empty( $args['heading'] ) ) {
				$h .= self::get_heading( esc_html( $args['heading'] ) );
			}
			$h .= '<div style="' . esc_attr( self::css( 'text' ) ) . '">' . $body_html . '</div>';
			$h .= self::get_section_end();
			if ( ! empty( $args['button_url'] ) && ! empty( $args['button_text'] ) ) {
				$h .= self::get_button_row( $args['button_url'], $args['button_text'], array( 'top' => 16 ) );
			}
			$h .= self::get_close( array( 'footer_html' => isset( $args['footer_html'] ) ? $args['footer_html'] : '' ) );
			return $h;
		}

		/* ------------------------------------------------------------------ */
		/* Echo twins ( templates )                                            */
		/* ------------------------------------------------------------------ */

		/**
		 * Echo the get_*() twin of a method. Output is escaped inside each get_*() method.
		 *
		 * @param string $name Method.
		 * @param array  $args Arguments.
		 */
		public static function __callStatic( $name, $args ) {
			$getter = 'get_' . $name;
			if ( method_exists( __CLASS__, $getter ) ) {
				echo call_user_func_array( array( __CLASS__, $getter ), $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every get_*() method escapes its plain arguments; *_html arguments are documented as pre-escaped.
				return;
			}
			if ( function_exists( '_doing_it_wrong' ) ) {
				_doing_it_wrong( esc_html( __CLASS__ . '::' . $name ), 'Unknown email design block.', '6.0.0' );
			}
		}
	}

endif;
