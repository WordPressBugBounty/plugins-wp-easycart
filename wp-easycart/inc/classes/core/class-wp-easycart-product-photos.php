<?php
/**
 * The right copy of a product photo for each place it shows ( 6.0.8, the product photos plan's PR 1:
 * https://claude.ai/artifact/Twzkads4hFx7JeNj3PUqGH ).
 *
 * Before 6.0.8 every place asked for WordPress's 1024px "large" copy, or the original: a 72px cart line, a 56px checkout summary
 * line, a 64px order line and a 70px email photo loaded 200 to 330 times the pixels they show, and the order line saved that
 * address for every later email. src() and attributes() take the address a template already has ( or a media library id ) and the
 * place's name ( a slot: SLOTS ), find the media library photo behind the address ( attachment_id(): this site's uploads, http or
 * https, a "-300x300" or "-scaled" copy ), and answer the lightest copy at least twice the size the place shows ( by the bytes WordPress keeps for each copy ). Only copies of the
 * same shape as the address given are chosen, so a photo never shows differently, only lighter; emails and PDFs only get JPEG, PNG
 * or GIF copies. An address this site's media library does not hold ( an old wp-easycart-data/products/picsN file, a photo on
 * another site ) is printed as it is, with its width and height when it is a picsN file ( WP_EasyCart_Photo_Frame measures it ).
 *
 * Filters: wp_easycart_product_photo_slots ( the slots ), wp_easycart_product_photo ( a picture chosen ),
 * wp_easycart_product_photo_hosts ( hosts whose uploads addresses are this site's: a CDN in front of the uploads folder ).
 *
 * @since 6.0.8
 * @package WP_EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photos' ) ) :

	/**
	 * Product photos sized for the place they show.
	 */
	class wp_easycart_product_photos {

		/** Object cache group for address lookups. */
		const GROUP = 'wpeasycart-product-photos';

		/**
		 * The places a product photo shows: width = the CSS pixels it shows at ( the copy is at least twice that ), srcset = print a
		 * srcset and sizes, mail = JPEG / PNG / GIF only, keep = the address given stays the src ( a script swaps it ), full = the
		 * largest copy WordPress has.
		 */
		const SLOTS = array(
			'card'         => array(
				'width'  => 300,
				'srcset' => true,
			),
			'widget'       => array(
				'width'  => 300,
				'srcset' => true,
			),
			'details'      => array(
				'width' => 600,
				'keep'  => true,
			),
			'zoom'         => array( 'full' => true ),
			'cart'         => array( 'width' => 72 ),
			'summary'      => array( 'width' => 64 ),
			'mini'         => array( 'width' => 56 ),
			'line'         => array( 'width' => 64 ),
			'subscription' => array( 'width' => 88 ),
			'email'        => array(
				'width' => 70,
				'mail'  => true,
			),
			'share'        => array(
				'width' => 600,
				'mail'  => true,
			),
		);

		/**
		 * This request's address lookups ( address => attachment id, 0 for none ).
		 *
		 * @var int[]
		 */
		private static $ids = array();

		/**
		 * This request's copies per attachment.
		 *
		 * @var array
		 */
		private static $copies = array();

		/**
		 * Store cards printed this request ( the first row loads first ).
		 *
		 * @var int
		 */
		private static $cards = 0;

		/**
		 * Media library ids products built this request show ( looked up together on the first lookup ).
		 *
		 * @var int[]
		 */
		private static $pending = array();

		/**
		 * Media library ids a product's gallery names, so a list's photos are read together before its first card prints: every copy's
		 * address is then known without a lookup ( ec_prodimages calls it for each product it builds ).
		 *
		 * @param array $tokens Gallery entries ( ids, image: addresses, video entries, image1 to image5 ).
		 */
		public static function expect( $tokens ) {
			foreach ( (array) $tokens as $token ) {
				$token = trim( (string) $token );
				if ( '' !== $token && ctype_digit( $token ) && ! isset( self::$copies[ (int) $token ] ) ) {
					self::$pending[ (int) $token ] = true;
				}
			}
		}

		/**
		 * Read the expected photos ( one query for their posts, one for their meta ) and know every copy's address.
		 */
		private static function read_pending() {
			if ( ! self::$pending ) {
				return;
			}
			$ids           = array_keys( self::$pending );
			self::$pending = array();
			if ( function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $ids, false, true );
			}
			foreach ( $ids as $id ) {
				foreach ( self::copies( $id ) as $copy ) {
					self::$ids[ md5( $copy['url'] ) ] = (int) $id;
				}
			}
		}

		/**
		 * The slots, filtered.
		 *
		 * @return array
		 */
		public static function slots() {
			/**
			 * The places a product photo shows and how big it shows there.
			 *
			 * @since 6.0.8
			 *
			 * @param array $slots name => width, srcset, mail, keep, full.
			 */
			$slots = apply_filters( 'wp_easycart_product_photo_slots', self::SLOTS );
			return is_array( $slots ) ? $slots : self::SLOTS;
		}

		/**
		 * One slot's settings.
		 *
		 * @param string $slot Slot.
		 * @return array width, srcset, mail, keep, full.
		 */
		public static function slot( $slot ) {
			$slots = self::slots();
			$found = isset( $slots[ $slot ] ) && is_array( $slots[ $slot ] ) ? $slots[ $slot ] : array();
			return array(
				'width'  => isset( $found['width'] ) ? max( 0, (int) $found['width'] ) : 0,
				'srcset' => ! empty( $found['srcset'] ),
				'mail'   => ! empty( $found['mail'] ),
				'keep'   => ! empty( $found['keep'] ),
				'full'   => ! empty( $found['full'] ),
			);
		}

		/**
		 * The address of the copy a place shows.
		 *
		 * @param string|int $source An address or a media library id.
		 * @param string     $slot   Slot name.
		 * @param int        $width  The CSS pixels it shows at, when the caller knows ( 0 = the slot's ).
		 * @return string The address given when no better copy is found.
		 */
		public static function src( $source, $slot, $width = 0 ) {
			$picture = self::picture( $source, $slot, $width );
			return $picture['url'];
		}

		/**
		 * The copy a place shows.
		 *
		 * @param string|int $source An address or a media library id.
		 * @param string     $slot   Slot name.
		 * @param int        $width  The CSS pixels it shows at ( 0 = the slot's ).
		 * @return array url, width, height, srcset, sizes, id ( 0 when the photo is not in this site's media library ).
		 */
		public static function picture( $source, $slot, $width = 0 ) {
			$settings = self::slot( $slot );
			$width    = $width > 0 ? (int) $width : $settings['width'];
			$given    = is_numeric( $source ) ? '' : trim( (string) $source );
			$picture  = array(
				'url'    => $given,
				'width'  => 0,
				'height' => 0,
				'srcset' => '',
				'sizes'  => '',
				'id'     => 0,
			);
			$id       = self::attachment_id( $source );
			if ( $id ) {
				$copy = self::choose( $id, $settings['full'] ? 0 : 2 * $width, $given, $settings['mail'] );
				if ( $copy ) {
					$picture['id']     = $id;
					$picture['width']  = $copy['width'];
					$picture['height'] = $copy['height'];
					if ( ! $settings['keep'] || '' === $given ) {
						$picture['url'] = $copy['url'];
					} elseif ( $given !== $copy['url'] ) {
						/* the address stays: its own size, when it is one of the copies */
						$own               = self::copy_named( $id, $given );
						$picture['width']  = $own ? $own['width'] : 0;
						$picture['height'] = $own ? $own['height'] : 0;
					}
					if ( $settings['srcset'] && ! $settings['keep'] ) {
						$picture['srcset'] = self::srcset( $id, $copy );
						$picture['sizes']  = '' !== $picture['srcset'] ? self::sizes( $slot, $width ) : '';
					}
				}
			} elseif ( '' !== $given ) {
				$size = self::legacy_size( $given );
				if ( $size ) {
					$picture['width']  = $size[0];
					$picture['height'] = $size[1];
				}
			}
			/**
			 * The copy of a product photo a place shows.
			 *
			 * @since 6.0.8
			 *
			 * @param array      $picture url, width, height, srcset, sizes, id.
			 * @param string|int $source  The address or media library id given.
			 * @param string     $slot    Slot name.
			 * @param int        $width   CSS pixels it shows at.
			 */
			$picture = apply_filters( 'wp_easycart_product_photo', $picture, $source, $slot, $width );
			return is_array( $picture ) && isset( $picture['url'] ) ? $picture : array(
				'url'    => $given,
				'width'  => 0,
				'height' => 0,
				'srcset' => '',
				'sizes'  => '',
				'id'     => 0,
			);
		}

		/**
		 * An img tag's photo attributes ( src, srcset, sizes, width, height, loading, decoding, fetchpriority ), escaped, each with a
		 * leading space: <img<?php echo attributes( … ); ?> alt="…">.
		 *
		 * @param string|int $source An address or a media library id.
		 * @param string     $slot   Slot name.
		 * @param array      $args   escaped ( the source was printed with esc_attr() ), loading ( lazy | eager | '' ), priority ( bool ),
		 *                           zoom ( add data-zoom-src: the largest copy ), width ( CSS pixels ).
		 * @return string
		 */
		public static function attributes( $source, $slot, $args = array() ) {
			if ( ! empty( $args['escaped'] ) && ! is_numeric( $source ) ) {
				$source = wp_specialchars_decode( trim( (string) $source ), ENT_QUOTES );
			}
			$picture = self::picture( $source, $slot, isset( $args['width'] ) ? (int) $args['width'] : 0 );
			$html    = ' src="' . esc_attr( $picture['url'] ) . '"';
			if ( 'details' === $slot || 'card' === $slot ) {
				$html .= ' data-wpec-photo="' . $slot . '"'; /* 6.0.8: Diagnostics measures how wide the store shows it ( wp_easycart_product_photo_sizes ) */
			}
			if ( '' !== $picture['srcset'] ) {
				$html .= ' srcset="' . esc_attr( $picture['srcset'] ) . '" sizes="' . esc_attr( $picture['sizes'] ) . '"';
			}
			if ( $picture['width'] > 0 && $picture['height'] > 0 ) {
				$html .= ' width="' . (int) $picture['width'] . '" height="' . (int) $picture['height'] . '"';
			}
			if ( ! empty( $args['zoom'] ) ) {
				$zoom = self::src( $source, 'zoom' );
				if ( '' !== $zoom ) {
					$html .= ' data-zoom-src="' . esc_attr( $zoom ) . '"';
				}
			}
			$loading = isset( $args['loading'] ) ? (string) $args['loading'] : '';
			if ( 'lazy' === $loading || 'eager' === $loading ) {
				$html .= ' loading="' . $loading . '"';
			}
			$html .= ' decoding="async"';
			if ( ! empty( $args['priority'] ) ) {
				$html .= ' fetchpriority="high"';
			}
			if ( 'card' === $slot && class_exists( 'wp_easycart_product_photo_display' ) ) {
				$html .= wp_easycart_product_photo_display::card_attributes( $picture ); /* 6.0.8 PR 3: how it fills the frame, its focus point */
			}
			return $html;
		}

		/**
		 * Print attributes() ( templates: <img<?php wp_easycart_product_photos::print_attributes( … ); ?> alt="…"> ).
		 *
		 * @param string|int $source An address or a media library id.
		 * @param string     $slot   Slot name.
		 * @param array      $args   See attributes().
		 */
		public static function print_attributes( $source, $slot, $args = array() ) {
			echo self::attributes( $source, $slot, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes() escapes every value.
		}

		/**
		 * A store card's photo attributes, loading as card_loading() says ( the template printed the address with esc_attr() ).
		 *
		 * @param string $printed What the template printed as the src.
		 * @param bool   $main    The card's first photo ( a hover photo loads as today ).
		 */
		public static function print_card( $printed, $main = true ) {
			$args = array( 'escaped' => true );
			if ( $main ) {
				$args = array_merge( $args, self::card_loading() );
			}
			self::print_attributes( $printed, 'card', $args );
		}

		/**
		 * A product page's main photo: its own address ( the page's script swaps it for each thumbnail ), its width and height, the
		 * largest copy for zoom and the large view ( data-zoom-src ), and the first one on the page first ( fetchpriority ).
		 *
		 * @param string $printed What the template printed as the src.
		 * @param bool   $escaped Whether it was printed with esc_attr().
		 */
		public static function print_main( $printed, $escaped = true ) {
			static $first = true;
			self::print_attributes(
				$printed,
				'details',
				array(
					'escaped'  => $escaped,
					'zoom'     => true,
					'loading'  => 'eager',
					'priority' => $first,
				)
			);
			$first = false;
		}

		/**
		 * The copy zoom and the large view show ( the largest WordPress has ), from what a template printed.
		 *
		 * @param string $printed What the template printed ( escaped with esc_attr() ).
		 * @return string
		 */
		public static function zoom_src( $printed ) {
			return self::src( wp_specialchars_decode( trim( (string) $printed ), ENT_QUOTES ), 'zoom' );
		}

		/**
		 * How a store card's photo loads: the first card first ( fetchpriority ), the rest of the first row at once, later rows when
		 * they come near.
		 *
		 * @return array loading, priority.
		 */
		public static function card_loading() {
			++self::$cards;
			$row = max( 1, (int) self::columns( 'desktop', 3 ) );
			return array(
				'loading'  => self::$cards <= $row ? 'eager' : 'lazy',
				'priority' => 1 === self::$cards,
			);
		}

		/**
		 * A slot's sizes attribute. Store cards follow the store's columns per screen size ( head_content.php's bands ).
		 *
		 * @param string $slot  Slot.
		 * @param int    $width CSS pixels.
		 * @return string
		 */
		public static function sizes( $slot, $width ) {
			if ( 'card' !== $slot ) {
				return '(max-width: ' . (int) $width . 'px) 100vw, ' . (int) $width . 'px';
			}
			$bands = array(
				480  => self::columns( 'smartphone', 1 ),
				767  => self::columns( 'tablet', 2 ),
				989  => self::columns( 'tablet_wide', 2 ),
				1139 => self::columns( 'laptop', 3 ),
			);
			$parts = array();
			foreach ( $bands as $max => $columns ) {
				$parts[] = '(max-width: ' . $max . 'px) ' . self::number( 100 / max( 1, $columns ) ) . 'vw';
			}
			$parts[] = (int) ceil( 1140 / max( 1, self::columns( 'desktop', 3 ) ) ) . 'px';
			return implode( ', ', $parts );
		}

		/**
		 * The store page's columns for a screen size ( Settings › Design ).
		 *
		 * @param string $band     smartphone | tablet | tablet_wide | laptop | desktop.
		 * @param int    $fallback Columns when none is saved.
		 * @return int
		 */
		private static function columns( $band, $fallback ) {
			$saved = function_exists( 'get_option' ) ? (int) get_option( 'ec_option_default_' . $band . '_columns' ) : 0;
			return $saved > 0 ? min( 12, $saved ) : (int) $fallback;
		}

		/**
		 * A number without trailing zeros ( 33.33 ).
		 *
		 * @param float $value Value.
		 * @return string
		 */
		private static function number( $value ) {
			return rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' );
		}

		/**
		 * The media library photo an address belongs to: this site's uploads ( http or https, or a host from
		 * wp_easycart_product_photo_hosts ), the address, then without its sized copy's "-WxH", then WordPress's "-scaled" copy of a
		 * large upload. 0 for none. Kept for the request and a day in the object cache.
		 *
		 * @param string|int $source An address or a media library id.
		 * @return int
		 */
		public static function attachment_id( $source ) {
			if ( is_int( $source ) || ( is_string( $source ) && ctype_digit( $source ) ) ) {
				return (int) $source;
			}
			$address = trim( (string) $source );
			if ( '' === $address ) {
				return 0;
			}
			$key = md5( $address );
			self::read_pending();
			if ( isset( self::$ids[ $key ] ) ) {
				return self::$ids[ $key ];
			}
			$cached = function_exists( 'wp_cache_get' ) ? wp_cache_get( $key, self::GROUP ) : false;
			if ( false !== $cached ) {
				self::$ids[ $key ] = (int) $cached;
				return self::$ids[ $key ];
			}
			self::prime( array( $address ) );
			return isset( self::$ids[ $key ] ) ? self::$ids[ $key ] : 0;
		}

		/**
		 * Look many addresses up with one query ( a cart's lines, an order's lines ).
		 *
		 * @param string[] $addresses Addresses.
		 */
		public static function prime( $addresses ) {
			global $wpdb;
			self::read_pending();
			$wanted = array();
			foreach ( (array) $addresses as $address ) {
				$address = trim( (string) $address );
				if ( '' === $address || ctype_digit( $address ) ) {
					continue;
				}
				$key = md5( $address );
				if ( isset( self::$ids[ $key ] ) ) {
					continue;
				}
				$cached = function_exists( 'wp_cache_get' ) ? wp_cache_get( $key, self::GROUP ) : false;
				if ( false !== $cached ) {
					self::$ids[ $key ] = (int) $cached;
					continue;
				}
				$path = self::upload_path( $address );
				if ( '' === $path ) {
					self::remember( $key, 0 );
					continue;
				}
				$wanted[ $key ] = self::file_candidates( $path );
			}
			if ( ! $wanted ) {
				return;
			}
			$all = array();
			foreach ( $wanted as $candidates ) {
				$all = array_merge( $all, $candidates );
			}
			$all   = array_values( array_unique( $all ) );
			$found = array();
			if ( is_object( $wpdb ) && $all ) {
				foreach ( array_chunk( $all, 200 ) as $chunk ) {
					$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $marks is a list of %s placeholders.
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ( {$marks} )", $chunk ) );
					foreach ( (array) $rows as $row ) {
						if ( ! isset( $found[ $row->meta_value ] ) ) {
							$found[ $row->meta_value ] = (int) $row->post_id;
						}
					}
				}
			}
			foreach ( $wanted as $key => $candidates ) {
				$id = 0;
				foreach ( $candidates as $candidate ) {
					if ( isset( $found[ $candidate ] ) ) {
						$id = $found[ $candidate ];
						break;
					}
				}
				self::remember( $key, $id );
			}
		}

		/**
		 * Look up the photos of a list of lines at once: cart items ( get_image_url() ) or order lines ( image1 ).
		 *
		 * @param array $items ec_cartitem or ec_orderdetail objects, or rows with image1.
		 */
		public static function prime_lines( $items ) {
			$addresses = array();
			foreach ( (array) $items as $item ) {
				if ( is_object( $item ) && method_exists( $item, 'get_image_url' ) ) {
					$addresses[] = (string) $item->get_image_url();
				} elseif ( is_object( $item ) && isset( $item->image1 ) ) {
					$addresses[] = (string) $item->image1;
				}
			}
			self::prime( $addresses );
		}

		/**
		 * Keep an address lookup.
		 *
		 * @param string $key Address md5.
		 * @param int    $id  Attachment id or 0.
		 */
		private static function remember( $key, $id ) {
			self::$ids[ $key ] = (int) $id;
			if ( function_exists( 'wp_cache_set' ) ) {
				wp_cache_set( $key, (int) $id, self::GROUP, defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
			}
		}

		/**
		 * An uploads address's file relative to the uploads folder ( as _wp_attached_file keeps it ), or '' for an address elsewhere.
		 *
		 * @param string $address Address.
		 * @return string
		 */
		public static function upload_path( $address ) {
			if ( ! function_exists( 'wp_get_upload_dir' ) ) {
				return '';
			}
			$clean = preg_replace( '/[?#].*$/', '', trim( (string) $address ) );
			if ( ! preg_match( '#^(https?:)?//#i', $clean ) ) {
				return '';
			}
			$uploads = wp_get_upload_dir();
			$base    = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
			$host    = self::host( (string) wp_parse_url( ( 0 === strpos( $clean, '//' ) ? 'https:' : '' ) . $clean, PHP_URL_HOST ) );
			if ( '' === $base || '' === $host || ! in_array( $host, self::hosts( $base ), true ) ) {
				return '';
			}
			$base_path = rtrim( (string) wp_parse_url( $base, PHP_URL_PATH ), '/' ) . '/';
			$path      = rawurldecode( (string) wp_parse_url( ( 0 === strpos( $clean, '//' ) ? 'https:' : '' ) . $clean, PHP_URL_PATH ) );
			if ( '/' === $base_path || 0 !== strpos( $path, $base_path ) ) {
				return '';
			}
			$file = substr( $path, strlen( $base_path ) );
			return ( '' === $file || false !== strpos( $file, '..' ) ) ? '' : $file;
		}

		/**
		 * The hosts this site's uploads are served from.
		 *
		 * @param string $base Uploads base address.
		 * @return string[]
		 */
		private static function hosts( $base ) {
			static $hosts = null;
			if ( null === $hosts ) {
				$list = array( wp_parse_url( $base, PHP_URL_HOST ) );
				if ( function_exists( 'home_url' ) ) {
					$list[] = wp_parse_url( home_url(), PHP_URL_HOST );
					$list[] = wp_parse_url( site_url(), PHP_URL_HOST );
				}
				/**
				 * Hosts whose uploads addresses belong to this site ( a CDN in front of the uploads folder ).
				 *
				 * @since 6.0.8
				 *
				 * @param string[] $list Hosts.
				 */
				$list  = (array) apply_filters( 'wp_easycart_product_photo_hosts', $list );
				$hosts = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'host' ), $list ) ) ) );
			}
			return $hosts;
		}

		/**
		 * A host in lower case without www.
		 *
		 * @param string $host Host.
		 * @return string
		 */
		private static function host( $host ) {
			$host = strtolower( trim( (string) $host ) );
			return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		}

		/**
		 * The _wp_attached_file values an uploads file may belong to: itself, the photo a "-WxH" copy was made from, and WordPress's
		 * "-scaled" copy of either.
		 *
		 * @param string $file File relative to uploads.
		 * @return string[]
		 */
		private static function file_candidates( $file ) {
			$original = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $file );
			$list     = array( $file, $original );
			foreach ( array( $file, $original ) as $one ) {
				if ( ! preg_match( '/-scaled\.[a-z0-9]+$/i', $one ) ) {
					$list[] = preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $one );
				}
			}
			return array_values( array_unique( $list ) );
		}

		/**
		 * An attachment's copies, smallest first: name, url, width, height, mime.
		 *
		 * @param int $id Attachment.
		 * @return array[]
		 */
		public static function copies( $id ) {
			$id = (int) $id;
			if ( isset( self::$copies[ $id ] ) ) {
				return self::$copies[ $id ];
			}
			$list = array();
			$meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $id ) : false;
			if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$mime = (string) get_post_mime_type( $id );
				$full = wp_get_attachment_image_src( $id, 'full' );
				if ( is_array( $full ) && ! empty( $full[0] ) ) {
					$list[] = array(
						'name'     => 'full',
						'url'      => (string) $full[0],
						'width'    => (int) $meta['width'],
						'height'   => (int) $meta['height'],
						'mime'     => $mime,
						'filesize' => isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0, /* WordPress 6.0+ keeps each copy's bytes */
					);
				}
				foreach ( ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array() ) as $name => $size ) {
					if ( empty( $size['file'] ) || empty( $size['width'] ) || empty( $size['height'] ) ) {
						continue;
					}
					$src = wp_get_attachment_image_src( $id, $name );
					if ( ! is_array( $src ) || empty( $src[0] ) || basename( (string) $src[0] ) !== basename( (string) $size['file'] ) ) {
						continue; /* WordPress answered another copy ( a size no longer kept ) */
					}
					$list[] = array(
						'name'     => (string) $name,
						'url'      => (string) $src[0],
						'width'    => (int) $size['width'],
						'height'   => (int) $size['height'],
						'mime'     => isset( $size['mime-type'] ) ? (string) $size['mime-type'] : $mime,
						'filesize' => isset( $size['filesize'] ) ? (int) $size['filesize'] : 0,
					);
				}
				usort(
					$list,
					function ( $a, $b ) {
						return $a['width'] - $b['width'];
					}
				);
			}
			self::$copies[ $id ] = $list;
			return $list;
		}

		/**
		 * The copy an address is ( by file name ), or null.
		 *
		 * @param int    $id      Attachment.
		 * @param string $address Address.
		 * @return array|null
		 */
		private static function copy_named( $id, $address ) {
			$name = basename( (string) preg_replace( '/[?#].*$/', '', (string) $address ) );
			foreach ( self::copies( $id ) as $copy ) {
				if ( basename( (string) preg_replace( '/[?#].*$/', '', $copy['url'] ) ) === $name ) {
					return $copy;
				}
			}
			return null;
		}

		/**
		 * The lightest copy at least $need pixels wide, of the same shape as the address given ( or the full photo ): by its bytes
		 * where WordPress kept them ( 6.0+; a resized PNG can weigh more than its original ), else the narrowest. The largest of that
		 * shape when none is wide enough; the largest of all with $need 0. Null when the attachment has no copies ( or, for mail, none
		 * that email clients show ).
		 *
		 * @param int    $id    Attachment.
		 * @param int    $need  Pixels wide ( 0 = the largest ).
		 * @param string $given The address the template has ( '' for an id ).
		 * @param bool   $mail  JPEG, PNG and GIF only.
		 * @return array|null
		 */
		public static function choose( $id, $need, $given = '', $mail = false ) {
			$same = self::same_shape_copies( $id, $given, $mail );
			if ( ! $same ) {
				return null;
			}
			if ( $need <= 0 ) {
				return end( $same );
			}
			$wide = array();
			foreach ( $same as $copy ) {
				if ( $copy['width'] >= $need ) {
					$wide[] = $copy;
				}
			}
			if ( ! $wide ) {
				return end( $same );
			}
			$best = $wide[0];
			foreach ( $wide as $copy ) {
				if ( $copy['filesize'] > 0 && $best['filesize'] > 0 && $copy['filesize'] < $best['filesize'] ) {
					$best = $copy;
				}
			}
			return $best;
		}

		/**
		 * The copies of the shape the address given shows ( or the full photo's ), narrowest first.
		 *
		 * @param int    $id    Attachment.
		 * @param string $given Address ( '' for an id ).
		 * @param bool   $mail  JPEG, PNG and GIF only.
		 * @return array[]
		 */
		private static function same_shape_copies( $id, $given, $mail ) {
			$copies = self::copies( $id );
			if ( ! $copies ) {
				return array();
			}
			$shape = ( '' !== $given ) ? self::copy_named( $id, $given ) : null;
			if ( ! $shape ) {
				foreach ( $copies as $copy ) {
					if ( 'full' === $copy['name'] ) {
						$shape = $copy;
					}
				}
			}
			if ( ! $shape ) {
				$shape = end( $copies );
			}
			$same = array();
			foreach ( $copies as $copy ) {
				if ( ! self::same_shape( $copy, $shape ) ) {
					continue;
				}
				if ( $mail && ! in_array( strtolower( $copy['mime'] ), array( 'image/jpeg', 'image/jpg', 'image/png', 'image/gif' ), true ) ) {
					continue;
				}
				$same[] = $copy;
			}
			return $same;
		}

		/**
		 * A srcset of the chosen copy's shape, up to WordPress's max_srcset_image_width ( 2048 ), leaving out a copy a wider one
		 * weighs no more than ( so the browser never picks a heavier file for a smaller screen ). '' with fewer than two.
		 *
		 * @param int   $id   Attachment.
		 * @param array $copy The copy chosen for src.
		 * @return string
		 */
		private static function srcset( $id, $copy ) {
			$max  = (int) apply_filters( 'max_srcset_image_width', 2048, array( $copy['width'], $copy['height'] ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own srcset limit.
			$list = array();
			foreach ( self::same_shape_copies( $id, $copy['url'], false ) as $one ) {
				if ( $one['width'] <= max( $max, $copy['width'] ) ) {
					$list[ $one['width'] ] = $one;
				}
			}
			krsort( $list );
			$keep  = array();
			$light = PHP_INT_MAX;
			foreach ( $list as $width => $one ) {
				if ( $one['filesize'] > 0 && $one['filesize'] >= $light && $one['url'] !== $copy['url'] ) {
					continue; /* a wider copy weighs no more */
				}
				if ( $one['filesize'] > 0 ) {
					$light = min( $light, $one['filesize'] );
				}
				$keep[ $width ] = str_replace( ' ', '%20', $one['url'] ) . ' ' . (int) $width . 'w';
			}
			if ( count( $keep ) < 2 ) {
				return '';
			}
			ksort( $keep );
			return implode( ', ', $keep );
		}

		/**
		 * Whether two copies have one shape ( WordPress's own rule, else a pixel either way ).
		 *
		 * @param array $a Copy.
		 * @param array $b Copy.
		 * @return bool
		 */
		private static function same_shape( $a, $b ) {
			if ( function_exists( 'wp_image_matches_ratio' ) ) {
				return wp_image_matches_ratio( $a['width'], $a['height'], $b['width'], $b['height'] );
			}
			if ( $a['width'] < 1 || $b['width'] < 1 ) {
				return false;
			}
			return abs( $a['height'] - round( $a['width'] * $b['height'] / $b['width'] ) ) <= 1;
		}

		/**
		 * The width and height of an old wp-easycart-data/products/picsN file ( measured once by WP_EasyCart_Photo_Frame ), or null.
		 *
		 * @param string $address Address.
		 * @return int[]|null
		 */
		private static function legacy_size( $address ) {
			if ( ! class_exists( 'WP_EasyCart_Photo_Frame' ) || ! preg_match( '~/wp-easycart-data/products/pics([1-5])/([^/?#]+)~', (string) $address, $match ) ) {
				return null;
			}
			$picture = WP_EasyCart_Photo_Frame::from_slot( rawurldecode( $match[2] ), (int) $match[1] );
			return ( $picture && $picture['width'] > 0 && $picture['height'] > 0 ) ? array( (int) $picture['width'], (int) $picture['height'] ) : null;
		}

		/**
		 * Forget this request's lookups ( tests ).
		 */
		public static function forget() {
			self::$ids     = array();
			self::$copies  = array();
			self::$cards   = 0;
			self::$pending = array();
		}
	}

endif;
