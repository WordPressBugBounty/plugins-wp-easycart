<?php
/**
 * WP EasyCart: one photo checked the moment it's chosen ( 6.0.8, the product photos plan's PR 4 ).
 *
 * The product editor, the product builder, Quick edit and the products list's Photos panel ask it about a photo before anything is
 * saved: its size and shape, where it shows in this store and how well ( store cards, the product page, zoom, the cart, orders and
 * emails, Google Shopping when the store sends a feed ), the problems Diagnostics › Product photos would list, a one-line note in the
 * store's own words, and the fixes that apply. It reads the photo with the scan's own measure() and problems(), and the store's
 * shape, fill and sharpness from the last scan, so the two never disagree.
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photo_check' ) ) :

	/**
	 * A photo's check.
	 *
	 * @since 6.0.8
	 */
	final class wp_easycart_product_photo_check {

		/** How many times a place's width a photo needs to look sharp there ( screens with twice the pixels ). */
		const SHARP = 2;

		/** Zoom shows a photo at 1.5 times its box ( ec-store.js's magnifier turns off below that ). */
		const ZOOM = 1.5;

		/** Google Shopping refuses product photos under 500px from January 31, 2027, and recommends 1500px. */
		const GOOGLE_MIN = 500;

		/** Google's recommended size. */
		const GOOGLE_BEST = 1500;

		/** Problems the note speaks of, most serious first. */
		const ORDER = array( 'missing', 'too_small', 'small_copy', 'odd_shape', 'gallery_shape', 'small_in_frame', 'too_large', 'outside', 'blurry', 'off_background', 'no_copies', 'no_alt' );

		/**
		 * A photo's check.
		 *
		 * @param int|string $source An attachment id, or a stored value ( an address, an image: address, a picsN file name ).
		 * @param array      $args   slot ( 1–5, for a file name ), main ( bool: it leads the product's photos; default true ).
		 * @return array|WP_Error id, url, thumb, width, height, shape, type, bytes, source, size_text, mark ( ok | warn | bad ),
		 *                        label, problems ( code => words ), note, places, alt, fixes, copies, host ( another site's ),
		 *                        loads ( card, page: bytes those places load ), ratio ( height / width ), frame ( the cards' ratio
		 *                        and shape ), issues ( code, title, why, tone: each problem in a line ).
		 */
		public static function check( $source, $args = array() ) {
			if ( ! class_exists( 'wp_easycart_product_photo_scan' ) ) {
				return new WP_Error( 'wp_easycart_photo_check', __( 'Photo checks need WP EasyCart 6.0.8.', 'wp-easycart' ) );
			}
			$args = array_merge(
				array(
					'slot'    => 1,
					'main'    => true,
					'gallery' => 0,
				),
				(array) $args
			);
			/* any photo but the main one: the main photo's shape ( the product page keeps its frame and shows every other photo in it, each choice's too ) */
			$gallery = $args['main'] ? 0 : self::clean_ratio( $args['gallery'] );
			$id      = is_numeric( $source ) ? (int) $source : 0;
			$ref  = array(
				'owner'    => 'product',
				'owner_id' => 0,
				'field'    => $id ? 'gallery' : 'image' . max( 1, min( 5, (int) $args['slot'] ) ),
				'position' => 0,
				'is_main'  => (bool) $args['main'],
				'value'    => $id ? (string) $id : trim( (string) $source ),
				'slot'     => max( 1, min( 5, (int) $args['slot'] ) ),
				'lead'     => $gallery,
			);
			if ( '' === $ref['value'] || ( $id && ! wp_attachment_is_image( $id ) ) ) {
				return new WP_Error( 'wp_easycart_photo_check', __( 'That isn\'t a photo in your media library.', 'wp-easycart' ) );
			}
			$photo    = wp_easycart_product_photo_scan::measure( $ref );
			$problems = wp_easycart_product_photo_scan::problems( $ref, $photo );
			$problems = array_merge( $problems, self::store_problems( $photo, (bool) $args['main'], $gallery ) );
			$problems = self::sorted( $problems );
			$places   = self::places(
				$photo,
				array(
					'main' => (bool) $args['main'],
					'lead' => $gallery,
				)
			);
			$out      = array(
				'id'       => 'media' === $photo['source'] ? (int) $photo['attachment_id'] : 0,
				'key'      => (string) $photo['photo_key'],
				'url'      => (string) $photo['url'],
				'thumb'    => self::thumb( $photo ),
				'width'    => (int) $photo['width'],
				'height'   => (int) $photo['height'],
				'shape'    => (int) $photo['width'] > 0 && (int) $photo['height'] > 0 && class_exists( 'wp_easycart_product_photo_display' ) ? wp_easycart_product_photo_display::ratio_words( (int) $photo['height'] / (int) $photo['width'] ) : '',
				'type'     => self::type_words( (string) $photo['mime'], (string) $photo['url'] ),
				'bytes'    => (int) $photo['bytes'],
				'source'   => (string) $photo['source'],
				'problems' => array(),
				'places'   => $places,
				'alt'      => 'media' === $photo['source'] ? (string) get_post_meta( (int) $photo['attachment_id'], '_wp_attachment_image_alt', true ) : '',
				'fixes'    => self::fixes( $photo, $problems, $gallery ),
				'framed'   => 'media' === $photo['source'] && '' !== (string) get_post_meta( (int) $photo['attachment_id'], '_wp_easycart_framed_from', true ),
				'copies'   => (int) $photo['copies'],
				'host'     => 'address' === $photo['source'] ? (string) preg_replace( '/^www\./', '', (string) wp_parse_url( (string) $photo['url'], PHP_URL_HOST ) ) : '',
				'loads'    => self::loads( $photo ),
				'ratio'    => (int) $photo['width'] > 0 && (int) $photo['height'] > 0 ? round( (int) $photo['height'] / (int) $photo['width'], 4 ) : 0,
				'main'     => (bool) $args['main'],
				'frame'    => self::frame_facts(),
				'gallery'  => $gallery > 0 ? array(
					'ratio' => round( $gallery, 4 ),
					'shape' => class_exists( 'wp_easycart_product_photo_display' ) ? wp_easycart_product_photo_display::ratio_words( $gallery ) : '',
				) : null,
			);
			foreach ( $problems as $code ) {
				$out['problems'][ $code ] = self::problem_words( $code );
			}
			$out['size_text'] = self::size_text( $out );
			$out['mark']      = self::mark( $problems );
			$out['label']     = self::label( $out );
			$out['note']      = self::note( $out, $problems, $places );
			$out['issues']    = self::issues( $out, $problems, $places );
			/**
			 * A photo's check, before it is shown.
			 *
			 * @since 6.0.8
			 *
			 * @param array      $out    The check.
			 * @param int|string $source What was checked.
			 * @param array      $args   slot, main, gallery.
			 */
			return apply_filters( 'wp_easycart_product_photo_check', $out, $source, $args );
		}

		/**
		 * A shape ( height / width ) a request names, or 0 when it names none that makes sense.
		 *
		 * @param mixed $ratio The shape.
		 * @return float
		 */
		public static function clean_ratio( $ratio ) {
			$ratio = is_numeric( $ratio ) ? (float) $ratio : 0;
			return $ratio >= 0.2 && $ratio <= 5 ? round( $ratio, 4 ) : 0;
		}

		/**
		 * The problems that need the store's photos to judge: another shape than the cards' ( main photos ), a small product in its frame,
		 * soft beside the store's other photos, another background than the store's white.
		 *
		 * @param array $photo   measure()'s answer.
		 * @param bool  $main    It leads the product's photos.
		 * @param float $gallery Any photo but the main one: the main photo's shape, the product page's frame ( 0 = not known ).
		 * @return string[]
		 */
		private static function store_problems( $photo, $main, $gallery = 0 ) {
			$found = array();
			if ( ! empty( $photo['missing'] ) ) {
				return $found;
			}
			$rules = wp_easycart_product_photo_scan::rules();
			$state = wp_easycart_product_photo_scan::state();
			$store = isset( $state['store'] ) ? (array) $state['store'] : array();
			$w     = (int) $photo['width'];
			$h     = (int) $photo['height'];
			$frame = 0;
			if ( class_exists( 'wp_easycart_product_photo_display' ) && wp_easycart_product_photo_display::frame() ) {
				$frame = wp_easycart_product_photo_display::target_ratio();
			} elseif ( isset( $store['ratio'] ) ) {
				$frame = (float) $store['ratio'];
			}
			if ( $main && $frame > 0 && $w > 0 && $h > 0 && abs( log( ( $h / $w ) / $frame ) ) > log( 1 + (float) $rules['leeway'] ) ) {
				$found[] = 'odd_shape';
			}
			/* the product page shows every photo in its main photo's frame ( each choice's too ): another shape gets bars */
			$page_leeway = isset( $rules['page_leeway'] ) ? (float) $rules['page_leeway'] : wp_easycart_product_photo_scan::PAGE_LEEWAY;
			if ( ! $main && $gallery > 0 && $w > 0 && $h > 0 && wp_easycart_product_photo_scan::one_frame() && abs( log( ( $h / $w ) / $gallery ) ) > log( 1 + $page_leeway ) ) {
				$found[] = 'gallery_shape';
			}
			if ( (int) $photo['fill'] >= 0 && ! empty( $photo['edge_even'] ) && isset( $store['fill'] ) && (int) $store['fill'] >= (int) $rules['fill_store'] && (int) $photo['fill'] < (int) $rules['fill_small'] ) {
				$found[] = 'small_in_frame';
			}
			if ( isset( $photo['sharp'], $store['sharp'] ) && (int) $photo['sharp'] >= 0 && (int) $store['sharp'] >= 0 && (int) $photo['sharp'] < (int) $rules['sharp_min'] && (int) $photo['sharp'] <= (int) $store['sharp'] - (int) $rules['sharp_gap'] ) {
				$found[] = 'blurry';
			}
			return $found;
		}

		/**
		 * Problems in ORDER, once each.
		 *
		 * @param string[] $problems Codes.
		 * @return string[]
		 */
		private static function sorted( $problems ) {
			$problems = array_values( array_unique( (array) $problems ) );
			usort(
				$problems,
				function ( $a, $b ) {
					$x = array_search( $a, self::ORDER, true );
					$y = array_search( $b, self::ORDER, true );
					return ( false === $x ? 99 : $x ) - ( false === $y ? 99 : $y );
				}
			);
			return $problems;
		}

		/**
		 * Where the photo shows in this store and how well: each place with its width, state ( sharp | ok | soft | off | bad ) and words.
		 * Filter wp_easycart_product_photo_places.
		 *
		 * The product page and store cards are judged against their boxes as measured on the store ( wp_easycart_product_photo_sizes; 600px
		 * and 300px until then ): the product page stretches a photo narrower than its box ( soft: blurry on every screen ), shows one at
		 * least twice as wide sharp on every screen, and the ones between sharp on most screens ( ok ).
		 *
		 * @param array $photo measure()'s answer.
		 * @param array $args  main ( it leads its gallery; default true ), lead ( its gallery's leading photo's shape, 0 = not known ).
		 * @return array[] key, label, state, text; the page also needs ( px it fills ) and sharp ( px to look sharp on every screen ).
		 */
		public static function places( $photo, $args = array() ) {
			$args     = array_merge(
				array(
					'main' => true,
					'lead' => 0,
				),
				(array) $args
			);
			$long     = max( (int) $photo['width'], (int) $photo['height'] );
			$width    = (int) $photo['width'];
			$height   = (int) $photo['height'];
			$slots    = class_exists( 'wp_easycart_product_photos' ) ? wp_easycart_product_photos::SLOTS : array();
			$sizes    = class_exists( 'wp_easycart_product_photo_sizes' );
			$card     = $sizes ? wp_easycart_product_photo_sizes::card_width() : 300;
			$page     = $sizes ? wp_easycart_product_photo_sizes::page_width() : 600;
			$measured = $sizes && wp_easycart_product_photo_sizes::measured();
			$cart     = isset( $slots['cart']['width'] ) ? (int) $slots['cart']['width'] : 72;
			$places   = array();
			if ( $width <= 0 ) {
				return $places;
			}
			/* translators: %d: pixels */
			$needs    = __( 'Soft: needs %dpx', 'wp-easycart' );
			$places[] = self::place( 'card', sprintf( /* translators: %d: pixels */ __( 'Store cards ( %dpx )', 'wp-easycart' ), $card ), $width, $card, $needs );
			/* how many times its box's width the product page shows it at ( the main photo fills the box, the others its frame ) */
			$density  = $sizes ? wp_easycart_product_photo_sizes::density( $width, $height, (bool) $args['main'], (float) $args['lead'], $page ) : $width / $page;
			$density  = $density > 0 ? $density : $width / $page;
			$places[] = self::page_place( $width, $density, $page, $measured );
			if ( get_option( 'ec_option_show_magnification' ) ) {
				/* the storefront's magnifier turns off below 1.5 times the box ( ec-store.js ) */
				$zoom     = (int) ceil( $width * self::ZOOM / $density );
				$places[] = array(
					'key'   => 'zoom',
					'label' => __( 'Zoom on hover', 'wp-easycart' ),
					'state' => $density >= self::ZOOM ? 'sharp' : 'off',
					/* translators: %s: pixels */
					'text'  => $density >= self::ZOOM ? __( 'Works', 'wp-easycart' ) : sprintf( __( 'Off: needs %spx', 'wp-easycart' ), number_format_i18n( $zoom ) ),
				);
			}
			$places[] = self::place( 'orders', __( 'Cart, orders and emails', 'wp-easycart' ), $width, $cart, $needs );
			if ( self::sends_feed() ) {
				if ( $long >= self::GOOGLE_BEST ) {
					$state = 'sharp';
					$text  = __( 'Sharp', 'wp-easycart' );
				} elseif ( $long >= self::GOOGLE_MIN ) {
					$state = 'ok';
					/* translators: %d: pixels */
					$text = sprintf( __( 'Accepted ( Google recommends %dpx )', 'wp-easycart' ), self::GOOGLE_BEST );
				} else {
					$state = 'bad';
					/* translators: %d: pixels */
					$text = sprintf( __( 'Refused from January 31, 2027: needs %dpx', 'wp-easycart' ), self::GOOGLE_MIN );
				}
				$places[] = array(
					'key'   => 'google',
					'label' => __( 'Google Shopping', 'wp-easycart' ),
					'state' => $state,
					'text'  => $text,
				);
			}
			/**
			 * Where a photo shows and how well.
			 *
			 * @since 6.0.8
			 *
			 * @param array[] $places key, label, state, text.
			 * @param array   $photo  The photo as measured.
			 */
			return (array) apply_filters( 'wp_easycart_product_photo_places', $places, $photo );
		}

		/**
		 * A place by its width: sharp at twice it, fine at it, soft below.
		 *
		 * @param string $key   Key.
		 * @param string $label Words.
		 * @param int    $width The photo's width.
		 * @param int    $shown The place's width.
		 * @param string $needs Words with %d.
		 * @return array
		 */
		private static function place( $key, $label, $width, $shown, $needs ) {
			$sharp = $shown * self::SHARP;
			if ( $width >= $sharp ) {
				$state = 'sharp';
				$text  = __( 'Sharp', 'wp-easycart' );
			} elseif ( $width >= $shown ) {
				$state = 'ok';
				/* translators: %d: pixels */
				$text = sprintf( __( 'Fine; sharp from %dpx', 'wp-easycart' ), $sharp );
			} else {
				$state = 'soft';
				$text  = sprintf( $needs, $sharp );
			}
			return array(
				'key'   => $key,
				'label' => $label,
				'state' => $state,
				'text'  => $text,
			);
		}

		/**
		 * The product page, by how many times its box's width the photo is shown at.
		 *
		 * @param int   $width    The photo's width.
		 * @param float $density  Times its box ( 1 = exactly ).
		 * @param int   $page     The box's width.
		 * @param bool  $measured The box was measured on the store.
		 * @return array key, label, state, text, needs, sharp, box, measured.
		 */
		private static function page_place( $width, $density, $page, $measured ) {
			$needs = (int) ceil( $width / $density );
			$sharp = (int) ceil( $width * self::SHARP / $density );
			if ( $density >= self::SHARP ) {
				$state = 'sharp';
				$text  = __( 'Sharp on every screen', 'wp-easycart' );
			} elseif ( $density >= 0.995 ) {
				$state = 'ok';
				/* translators: %s: pixels, such as 1,072 */
				$text = sprintf( __( 'Sharp on most screens; on every screen from %spx', 'wp-easycart' ), number_format_i18n( $sharp ) );
			} else {
				$state = 'soft';
				/* translators: 1: pixels it is stretched to, such as 536, 2: pixels to look sharp on every screen */
				$text = sprintf( __( 'Stretched: needs %1$spx, sharp on every screen from %2$spx', 'wp-easycart' ), number_format_i18n( $needs ), number_format_i18n( $sharp ) );
			}
			return array(
				'key'      => 'page',
				/* translators: %d: pixels */
				'label'    => $measured ? sprintf( __( 'Product page ( %dpx wide )', 'wp-easycart' ), $page ) : sprintf( /* translators: %d: pixels */ __( 'Product page ( about %dpx )', 'wp-easycart' ), $page ),
				'state'    => $state,
				'text'     => $text,
				'needs'    => $needs,
				'sharp'    => $sharp,
				'box'      => (int) $page,
				'measured' => (bool) $measured,
			);
		}

		/**
		 * Whether the store sends a product feed to Google ( WP EasyCart PRO's feed built, or filter wp_easycart_product_photo_check_google ).
		 *
		 * @return bool
		 */
		public static function sends_feed() {
			$feed = get_option( 'wp_easycart_google_feed_state' );
			/**
			 * Whether the photo check speaks of Google Shopping.
			 *
			 * @since 6.0.8
			 *
			 * @param bool $sends The store's feed was built.
			 */
			return (bool) apply_filters( 'wp_easycart_product_photo_check_google', is_array( $feed ) && ! empty( $feed['built'] ) );
		}

		/**
		 * A small copy to show it with.
		 *
		 * @param array $photo The photo.
		 * @return string
		 */
		private static function thumb( $photo ) {
			if ( 'media' === $photo['source'] && (int) $photo['attachment_id'] ) {
				$src = wp_get_attachment_image_src( (int) $photo['attachment_id'], 'medium' );
				if ( $src ) {
					return (string) $src[0];
				}
			}
			return (string) $photo['url'];
		}

		/**
		 * JPEG, PNG, WebP … from the type or the address.
		 *
		 * @param string $mime Type.
		 * @param string $url  Address.
		 * @return string
		 */
		private static function type_words( $mime, $url ) {
			if ( '' === $mime ) {
				$ext  = strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
				$mime = '' !== $ext ? 'image/' . ( 'jpg' === $ext ? 'jpeg' : $ext ) : '';
			}
			$type = strtoupper( (string) preg_replace( '#^image/#', '', $mime ) );
			return 'SVG+XML' === $type ? 'SVG' : $type;
		}

		/**
		 * "640 × 480 · JPEG · 212 KB · 4:3 · Media library".
		 *
		 * @param array $out The check so far.
		 * @return string
		 */
		private static function size_text( $out ) {
			$parts = array();
			if ( $out['width'] > 0 ) {
				/* translators: 1: width, 2: height */
				$parts[] = sprintf( __( '%1$s × %2$s', 'wp-easycart' ), number_format_i18n( $out['width'] ), number_format_i18n( $out['height'] ) );
			}
			if ( '' !== $out['type'] ) {
				$parts[] = $out['type'];
			}
			if ( $out['bytes'] > 0 ) {
				$parts[] = size_format( $out['bytes'], $out['bytes'] < MB_IN_BYTES ? 0 : 1 );
			}
			if ( '' !== $out['shape'] ) {
				$parts[] = $out['shape'];
			}
			$where   = array(
				'media'   => __( 'Media library', 'wp-easycart' ),
				'folder'  => __( 'An old WP EasyCart folder', 'wp-easycart' ),
				'address' => __( 'Another site', 'wp-easycart' ),
			);
			$parts[] = isset( $where[ $out['source'] ] ) ? $where[ $out['source'] ] : '';
			return implode( ' · ', array_filter( $parts ) );
		}

		/**
		 * The mark ( ok, warn or bad ) from the problems.
		 *
		 * @param string[] $problems Codes.
		 * @return string
		 */
		private static function mark( $problems ) {
			if ( array_intersect( $problems, array( 'missing' ) ) ) {
				return 'bad';
			}
			if ( array_intersect( $problems, array_merge( wp_easycart_product_photo_scan::CHECKS_NEEDS, array( 'gallery_shape' ) ) ) ) {
				return 'warn';
			}
			return 'ok';
		}

		/**
		 * The tile's short words: "2048²", "640×480".
		 *
		 * @param array $out The check.
		 * @return string
		 */
		private static function label( $out ) {
			if ( $out['width'] <= 0 ) {
				return 'address' === $out['source'] ? __( 'Another site', 'wp-easycart' ) : '';
			}
			return $out['width'] === $out['height'] ? $out['width'] . '²' : $out['width'] . '×' . $out['height'];
		}

		/**
		 * A problem's short words ( the Diagnostics tab's titles when it is loaded ).
		 *
		 * @param string $code Problem.
		 * @return string
		 */
		public static function problem_words( $code ) {
			$words = array(
				'missing'        => __( 'Broken', 'wp-easycart' ),
				'small_copy'     => __( 'A small copy of a bigger photo', 'wp-easycart' ),
				'too_small'      => __( 'Stretched on your product page', 'wp-easycart' ),
				'too_large'      => __( 'Very large file', 'wp-easycart' ),
				'no_copies'      => __( 'No smaller copies', 'wp-easycart' ),
				'outside'        => __( 'Not in the media library', 'wp-easycart' ),
				'odd_shape'      => __( 'Not your cards\' shape', 'wp-easycart' ),
				'gallery_shape'  => __( 'Not your main photo\'s shape', 'wp-easycart' ),
				'no_alt'         => __( 'No alt text', 'wp-easycart' ),
				'small_in_frame' => __( 'Product looks small in its photo', 'wp-easycart' ),
				'blurry'         => __( 'Softer than your other photos', 'wp-easycart' ),
				'off_background' => __( 'Not on your usual background', 'wp-easycart' ),
			);
			return isset( $words[ $code ] ) ? $words[ $code ] : $code;
		}

		/**
		 * The fixes that apply to the photo now, in the problems' order: bigger ( the original of a small copy ), frame ( fits ),
		 * web_copy ( a lighter copy of a very large file ), move_in ( a photo on another site or in an old folder, copied into the media
		 * library ), rebuild ( the smaller copies WordPress never made ).
		 *
		 * @param array    $photo    The photo.
		 * @param string[] $problems Codes.
		 * @param float    $gallery  A gallery photo: the shape of the photo leading its gallery.
		 * @return array[] fix, label, fits and ratio ( frame: the shape it fits to, 0 = the cards' ).
		 */
		private static function fixes( $photo, $problems, $gallery = 0 ) {
			$fixes = array();
			if ( ! empty( $photo['missing'] ) ) {
				return $fixes;
			}
			$row = (object) array(
				'source'        => (string) $photo['source'],
				'attachment_id' => (int) $photo['attachment_id'],
				'mime'          => (string) $photo['mime'],
				'missing'       => 0,
			);
			if ( in_array( 'outside', $problems, true ) && class_exists( 'wp_easycart_product_photo_fixes' ) && wp_easycart_product_photo_fixes::can( 'move_in', $row ) ) {
				$fixes[] = array(
					'fix'   => 'move_in',
					'label' => __( 'Move into your media library', 'wp-easycart' ),
				);
			}
			if ( 'media' !== $photo['source'] || ! (int) $photo['attachment_id'] ) {
				return $fixes;
			}
			if ( in_array( 'small_copy', $problems, true ) ) {
				$fixes[] = array(
					'fix'   => 'bigger',
					'label' => __( 'Use the full photo', 'wp-easycart' ),
					'url'   => (string) wp_get_attachment_url( (int) $photo['attachment_id'] ),
				);
			}
			if ( in_array( 'too_large', $problems, true ) && class_exists( 'wp_easycart_product_photo_fixes' ) && wp_easycart_product_photo_fixes::can( 'web_copy', $row ) ) {
				$fixes[] = array(
					'fix'   => 'web_copy',
					'label' => __( 'Make a lighter copy', 'wp-easycart' ),
				);
			}
			if ( in_array( 'no_copies', $problems, true ) && class_exists( 'wp_easycart_product_photo_fixes' ) && wp_easycart_product_photo_fixes::can( 'rebuild', $row ) ) {
				$fixes[] = array(
					'fix'   => 'rebuild',
					'label' => __( 'Make the smaller copies', 'wp-easycart' ),
				);
			}
			$shaped = in_array( 'odd_shape', $problems, true ) || in_array( 'gallery_shape', $problems, true );
			if ( ( $shaped || in_array( 'small_in_frame', $problems, true ) ) && class_exists( 'wp_easycart_product_photo_framing' ) && wp_easycart_product_photo_framing::ready() ) {
				/* any photo but the main one fits the product page's frame, its main photo's shape ( the cards never show it ); a main photo the cards' */
				$ratio   = (float) $gallery;
				$row     = self::row( $photo, $problems );
				$fits    = wp_easycart_product_photo_framing::options( $row, $ratio );
				$shape   = class_exists( 'wp_easycart_product_photo_display' ) ? wp_easycart_product_photo_display::ratio_words( $ratio > 0 ? $ratio : wp_easycart_product_photo_display::target_ratio() ) : '';
				$fixes[] = array(
					'fix'   => 'frame',
					/* translators: %s: a shape, such as square */
					'label' => $shaped ? sprintf( __( 'Fit to %s', 'wp-easycart' ), $shape ) : __( 'Trim and re-frame', 'wp-easycart' ),
					'ratio' => $ratio,
					'fits'  => array_map(
						function ( $o ) {
							return array_intersect_key( $o, array_flip( array( 'fit', 'label', 'text', 'recommended' ) ) );
						},
						$fits
					),
				);
			}
			/* the fix for the most serious problem first ( the one the note leads with ) */
			$answers = array(
				'bigger'   => 'small_copy',
				'frame'    => in_array( 'odd_shape', $problems, true ) ? 'odd_shape' : ( in_array( 'gallery_shape', $problems, true ) ? 'gallery_shape' : 'small_in_frame' ),
				'web_copy' => 'too_large',
				'move_in'  => 'outside',
				'rebuild'  => 'no_copies',
			);
			usort(
				$fixes,
				function ( $a, $b ) use ( $answers ) {
					$x = array_search( $answers[ $a['fix'] ], self::ORDER, true );
					$y = array_search( $answers[ $b['fix'] ], self::ORDER, true );
					return ( false === $x ? 99 : $x ) - ( false === $y ? 99 : $y );
				}
			);
			return $fixes;
		}

		/**
		 * What the store cards and the product page load for the photo, in bytes ( 0 = not known ): the copy each place picks
		 * ( wp_easycart_product_photos::choose(), at least twice the place's width ), or the whole file for a photo with no copies.
		 *
		 * @param array $photo measure()'s answer ( or a registry row as an array: source, attachment_id, bytes, missing ).
		 * @return array card, page.
		 */
		public static function loads( $photo ) {
			$out = array(
				'card' => 0,
				'page' => 0,
			);
			if ( ! empty( $photo['missing'] ) ) {
				return $out;
			}
			$id = 'media' === $photo['source'] ? (int) $photo['attachment_id'] : 0;
			if ( ! $id || ! class_exists( 'wp_easycart_product_photos' ) ) {
				$out['card'] = (int) $photo['bytes'];
				$out['page'] = (int) $photo['bytes'];
				return $out;
			}
			$slots = wp_easycart_product_photos::SLOTS;
			$width = array(
				'card' => isset( $slots['card']['width'] ) ? (int) $slots['card']['width'] : 300,
				'page' => isset( $slots['details']['width'] ) ? (int) $slots['details']['width'] : 600,
			);
			foreach ( $width as $place => $shown ) {
				$copy          = wp_easycart_product_photos::choose( $id, 2 * $shown );
				$out[ $place ] = $copy ? self::copy_bytes( $id, $copy ) : (int) $photo['bytes'];
			}
			return $out;
		}

		/**
		 * A copy's bytes: WordPress's record ( 6.0+ ), else the file's size on this server.
		 *
		 * @param int   $id   Attachment.
		 * @param array $copy A copy from wp_easycart_product_photos::copies().
		 * @return int
		 */
		private static function copy_bytes( $id, $copy ) {
			if ( ! empty( $copy['filesize'] ) ) {
				return (int) $copy['filesize'];
			}
			$file = (string) get_attached_file( $id );
			if ( '' === $file ) {
				return 0;
			}
			$path = trailingslashit( dirname( $file ) ) . wp_basename( (string) wp_parse_url( (string) $copy['url'], PHP_URL_PATH ) );
			return is_file( $path ) ? (int) filesize( $path ) : 0;
		}

		/**
		 * The cards' shape the shape check judges by: the card frame's, else the shape most of the store's main photos share.
		 *
		 * @return array ratio ( height / width, 0 = none yet ), shape ( words, such as 1:1 ), name ( such as square ).
		 */
		private static function frame_facts() {
			$ratio = 0;
			if ( class_exists( 'wp_easycart_product_photo_display' ) ) {
				$ratio = (float) wp_easycart_product_photo_display::target_ratio();
			}
			if ( $ratio <= 0 && class_exists( 'wp_easycart_product_photo_scan' ) ) {
				$state = wp_easycart_product_photo_scan::state();
				$ratio = isset( $state['store']['ratio'] ) ? (float) $state['store']['ratio'] : 0;
			}
			return array(
				'ratio' => round( $ratio, 4 ),
				'shape' => $ratio > 0 && class_exists( 'wp_easycart_product_photo_display' ) ? wp_easycart_product_photo_display::ratio_words( $ratio ) : '',
				'cards' => class_exists( 'wp_easycart_product_photo_display' ) && wp_easycart_product_photo_display::frame() ? 1 : 0,
			);
		}

		/**
		 * Each problem in a line: its title, why it matters for this photo in a few words, its tone and its icon ( the note's compact
		 * form; the whole note stays in note ). Filter wp_easycart_product_photo_issues.
		 *
		 * @param array    $out      The check so far.
		 * @param string[] $problems Codes.
		 * @param array[]  $places   places().
		 * @return array[] code, title, why, tone ( bad | warn | info ), icon.
		 */
		private static function issues( $out, $problems, $places ) {
			$soft = array();
			foreach ( $places as $place ) {
				if ( 'page' === $place['key'] && 'soft' === $place['state'] ) {
					/* translators: %s: pixels, such as 536 */
					$soft[] = sprintf( __( 'your product page shows it %spx wide, so it looks blurry', 'wp-easycart' ), number_format_i18n( $place['needs'] ) );
				}
				if ( 'zoom' === $place['key'] && 'off' === $place['state'] ) {
					$soft[] = __( 'no zoom', 'wp-easycart' );
				}
				if ( 'google' === $place['key'] && 'bad' === $place['state'] ) {
					$soft[] = __( 'Google Shopping refuses it from 2027', 'wp-easycart' );
				}
			}
			$bytes = $out['bytes'] > 0 ? size_format( $out['bytes'], $out['bytes'] < MB_IN_BYTES ? 0 : 1 ) : '';
			$frame = $out['frame']['shape'];
			$icons = array(
				'missing'        => 'x',
				'too_small'      => 'search',
				'small_copy'     => 'image',
				'odd_shape'      => 'grid',
				'gallery_shape'  => 'grid',
				'small_in_frame' => 'target',
				'too_large'      => 'download',
				'outside'        => 'external',
				'blurry'         => 'eye',
				'off_background' => 'palette',
				'no_copies'      => 'layers',
				'no_alt'         => 'type',
			);
			$list  = array();
			foreach ( $problems as $code ) {
				switch ( $code ) {
					case 'missing':
						$why = __( 'The file is gone, so shoppers see an empty space.', 'wp-easycart' );
						break;
					case 'too_small':
						/* translators: 1: size, such as 640 × 480, 2: what it means, such as soft on your product page and no zoom */
						$why = $soft ? sprintf( __( '%1$s: %2$s.', 'wp-easycart' ), self::size_words( $out ), self::join( $soft ) ) : self::size_words( $out );
						break;
					case 'small_copy':
						$why = __( 'One of WordPress’s small copies of a bigger photo, so it looks soft.', 'wp-easycart' );
						break;
					case 'odd_shape':
						/* translators: 1: the photo's shape, 2: the cards' shape */
						$why = '' !== $frame && $out['frame']['cards'] ? sprintf( __( 'It’s %1$s and your cards are %2$s, so they cut or pad it.', 'wp-easycart' ), $out['shape'], $frame ) : sprintf( /* translators: 1: the photo's shape, 2: the store's shape */ __( 'It’s %1$s; most of your photos are %2$s, so rows won’t line up.', 'wp-easycart' ), $out['shape'], '' !== $frame ? $frame : __( 'another shape', 'wp-easycart' ) );
						break;
					case 'gallery_shape':
						$main_shape = $out['gallery'] ? $out['gallery']['shape'] : __( 'another shape', 'wp-easycart' );
						if ( $out['gallery'] && (float) $out['ratio'] < (float) $out['gallery']['ratio'] ) {
							/* translators: 1: the photo's shape, such as 3:2, 2: the main photo's, such as square */
							$why = sprintf( __( 'It’s %1$s and your main photo is %2$s: your product page shows every photo, each choice’s too, in the main photo’s frame, so this one gets bars above and below it.', 'wp-easycart' ), $out['shape'], $main_shape );
						} else {
							/* translators: 1: the photo's shape, such as 2:3, 2: the main photo's, such as square */
							$why = sprintf( __( 'It’s %1$s and your main photo is %2$s: your product page shows every photo, each choice’s too, in the main photo’s frame, so this one gets bars beside it.', 'wp-easycart' ), $out['shape'], $main_shape );
						}
						break;
					case 'small_in_frame':
						$why = __( 'The product fills little of the photo, so it looks smaller than the others.', 'wp-easycart' );
						break;
					case 'too_large':
						/* translators: %s: file size, such as 3.4 MB */
						$why = '' !== $bytes ? sprintf( __( 'A %s file slows the pages that load it whole: zoom, the large view, Google.', 'wp-easycart' ), $bytes ) : __( 'A very large file slows the pages that load it whole.', 'wp-easycart' );
						break;
					case 'outside':
						if ( '' !== $out['host'] ) {
							/* translators: 1: a website, such as example.com, 2: file size */
							$why = '' !== $bytes ? sprintf( __( 'On %1$s, with no smaller copies: every page loads all %2$s.', 'wp-easycart' ), $out['host'], $bytes ) : sprintf( /* translators: %s: a website */ __( 'On %s, with no smaller copies: every page loads the whole file.', 'wp-easycart' ), $out['host'] );
						} else {
							$why = __( 'In an old WP EasyCart folder, with no smaller copies: every page loads the whole file.', 'wp-easycart' );
						}
						break;
					case 'blurry':
						$why = __( 'Softer than your other photos.', 'wp-easycart' );
						break;
					case 'off_background':
						$why = __( 'Not on the background most of your photos have.', 'wp-easycart' );
						break;
					case 'no_copies':
						$why = __( 'WordPress made no smaller copies, so every page loads the whole file.', 'wp-easycart' );
						break;
					case 'no_alt':
						$why = __( 'Screen readers and search engines read nothing for it.', 'wp-easycart' );
						break;
					default:
						$why = '';
				}
				$list[] = array(
					'code'  => $code,
					'title' => self::problem_words( $code ),
					'why'   => $why,
					'tone'  => 'missing' === $code ? 'bad' : ( 'gallery_shape' === $code || in_array( $code, wp_easycart_product_photo_scan::CHECKS_NEEDS, true ) ? 'warn' : 'info' ),
					'icon'  => isset( $icons[ $code ] ) ? $icons[ $code ] : 'image',
				);
			}
			/**
			 * A photo's problems in a line each.
			 *
			 * @since 6.0.8
			 *
			 * @param array[] $list code, title, why, tone, icon.
			 * @param array   $out  The check.
			 */
			return (array) apply_filters( 'wp_easycart_product_photo_issues', $list, $out );
		}

		/**
		 * What a fix improved, from the photo's check before and after: its shape, size, place, what the store cards and the product
		 * page load, its file, its alt text. At most four lines; filter wp_easycart_product_photo_gains.
		 *
		 * @param array $before The check before.
		 * @param array $after  The check after ( the new photo's, or the same photo checked again ).
		 * @return array[] kind ( shape | size | library | speed | weight | alt | fixed ), text.
		 */
		public static function gains( $before, $after ) {
			$out = array();
			if ( ! is_array( $before ) || ! is_array( $after ) ) {
				return $out;
			}
			$was  = array_keys( (array) $before['problems'] );
			$now  = array_keys( (array) $after['problems'] );
			$gone = array_values( array_diff( $was, $now ) );
			if ( in_array( 'odd_shape', $gone, true ) && '' !== $after['shape'] ) {
				$out[] = array(
					'kind' => 'shape',
					/* translators: 1: the new shape, such as 1:1, 2: the old one */
					'text' => sprintf( __( 'Now %1$s like your other photos ( it was %2$s ), so your store page rows line up.', 'wp-easycart' ), $after['shape'], $before['shape'] ),
				);
			}
			if ( in_array( 'gallery_shape', $gone, true ) && '' !== $after['shape'] ) {
				$out[] = array(
					'kind' => 'shape',
					/* translators: 1: the new shape, such as 1:1, 2: the old one */
					'text' => sprintf( __( 'Now %1$s like your main photo ( it was %2$s ), so it fills your product page’s photo frame with no bars.', 'wp-easycart' ), $after['shape'], $before['shape'] ),
				);
			}
			if ( in_array( 'small_in_frame', $gone, true ) ) {
				$out[] = array(
					'kind' => 'shape',
					'text' => __( 'The product now fills its photo like your other products do.', 'wp-easycart' ),
				);
			}
			$was_long = max( (int) $before['width'], (int) $before['height'] );
			$now_long = max( (int) $after['width'], (int) $after['height'] );
			if ( in_array( 'small_copy', $gone, true ) && $now_long > 0 ) {
				$out[] = array(
					'kind' => 'size',
					/* translators: %s: size, such as 1,600 × 1,600 */
					'text' => sprintf( __( 'The full photo, %s, so it looks sharp on your product page and in zoom.', 'wp-easycart' ), self::size_words( $after ) ),
				);
			} elseif ( $was_long > 0 && $now_long >= $was_long * 1.25 ) {
				$out[] = array(
					'kind' => 'size',
					/* translators: 1: the new size, such as 1,600 × 1,600, 2: the old one */
					'text' => sprintf( __( '%1$s instead of %2$s, so it looks sharp on your product page.', 'wp-easycart' ), self::size_words( $after ), self::size_words( $before ) ),
				);
			}
			if ( 'media' !== $before['source'] && 'media' === $after['source'] ) {
				$out[] = array(
					'kind' => 'library',
					/* translators: %s: copies */
					'text' => $after['copies'] > 0 ? sprintf( _n( 'In your media library, with %s smaller copy WordPress made for it.', 'In your media library, with %s smaller copies WordPress made for each place.', (int) $after['copies'], 'wp-easycart' ), number_format_i18n( (int) $after['copies'] ) ) : __( 'In your media library.', 'wp-easycart' ),
				);
			} elseif ( 'media' === $after['source'] && (int) $before['copies'] < 1 && (int) $after['copies'] > 0 ) {
				$out[] = array(
					'kind' => 'library',
					/* translators: %s: copies */
					'text' => sprintf( _n( 'WordPress made %s smaller copy of it.', 'WordPress made %s smaller copies of it, one for each place.', (int) $after['copies'], 'wp-easycart' ), number_format_i18n( (int) $after['copies'] ) ),
				);
			}
			if ( in_array( 'too_large', $gone, true ) && (int) $after['bytes'] > 0 && (int) $before['bytes'] > (int) $after['bytes'] ) {
				$out[] = array(
					'kind' => 'weight',
					/* translators: 1: the new file size, 2: the old one */
					'text' => sprintf( __( 'A %1$s file instead of %2$s, and it looks the same.', 'wp-easycart' ), size_format( (int) $after['bytes'], (int) $after['bytes'] < MB_IN_BYTES ? 0 : 1 ), size_format( (int) $before['bytes'], (int) $before['bytes'] < MB_IN_BYTES ? 0 : 1 ) ),
				);
			}
			/* store cards show the main photo only */
			foreach ( isset( $after['main'] ) && ! $after['main'] ? array( 'page' ) : array( 'card', 'page' ) as $place ) {
				$was_bytes = isset( $before['loads'][ $place ] ) ? (int) $before['loads'][ $place ] : 0;
				$now_bytes = isset( $after['loads'][ $place ] ) ? (int) $after['loads'][ $place ] : 0;
				if ( $was_bytes > 0 && $now_bytes > 0 && $now_bytes <= $was_bytes * 0.8 ) {
					$was_words = size_format( $was_bytes, $was_bytes < MB_IN_BYTES ? 0 : 1 );
					$now_words = size_format( $now_bytes, $now_bytes < MB_IN_BYTES ? 0 : 1 );
					$out[]     = array(
						'kind' => 'speed',
						/* translators: 1: bytes now, 2: bytes before */
						'text' => 'card' === $place ? sprintf( __( 'Store cards load %1$s instead of %2$s.', 'wp-easycart' ), $now_words, $was_words ) : sprintf( /* translators: 1: bytes now, 2: bytes before */ __( 'Your product page loads %1$s instead of %2$s.', 'wp-easycart' ), $now_words, $was_words ),
					);
				}
			}
			if ( in_array( 'no_alt', $gone, true ) && '' !== (string) $after['alt'] ) {
				$out[] = array(
					'kind' => 'alt',
					/* translators: %s: alt text */
					'text' => sprintf( __( 'Screen readers and search engines read “%s”.', 'wp-easycart' ), (string) $after['alt'] ),
				);
			}
			if ( ! $out && $gone ) {
				$out[] = array(
					'kind' => 'fixed',
					/* translators: %s: problems, such as Very large file */
					'text' => sprintf( __( 'Fixed: %s.', 'wp-easycart' ), implode( ', ', array_map( array( __CLASS__, 'problem_words' ), $gone ) ) ),
				);
			}
			/**
			 * What a photo fix improved.
			 *
			 * @since 6.0.8
			 *
			 * @param array[] $out    kind, text.
			 * @param array   $before The check before.
			 * @param array   $after  The check after.
			 */
			return array_slice( (array) apply_filters( 'wp_easycart_product_photo_gains', $out, $before, $after ), 0, 4 );
		}

		/**
		 * A registry-like row for the framing class.
		 *
		 * @param array    $photo    The photo.
		 * @param string[] $problems Codes.
		 * @return object
		 */
		public static function row( $photo, $problems ) {
			return (object) array(
				'attachment_id' => (int) $photo['attachment_id'],
				'source'        => (string) $photo['source'],
				'width'         => (int) $photo['width'],
				'height'        => (int) $photo['height'],
				'edge_even'     => ! empty( $photo['edge_even'] ) ? 1 : 0,
				'edge'          => isset( $photo['edge'] ) ? (string) $photo['edge'] : '',
				'fill'          => isset( $photo['fill'] ) ? (int) $photo['fill'] : -1,
				'missing'       => ! empty( $photo['missing'] ) ? 1 : 0,
				'problems'      => implode( ',', (array) $problems ),
			);
		}

		/**
		 * The note: what this photo means for this store, in one or two sentences ( '' when all is well ).
		 *
		 * @param array    $out      The check.
		 * @param string[] $problems Codes.
		 * @param array[]  $places   places().
		 * @return string
		 */
		private static function note( $out, $problems, $places ) {
			if ( in_array( 'missing', $problems, true ) ) {
				return __( 'This photo\'s file is gone, so shoppers would see an empty space. Choose another photo.', 'wp-easycart' );
			}
			$says = array();
			$soft = array();
			foreach ( $places as $place ) {
				if ( 'page' === $place['key'] && 'soft' === $place['state'] ) {
					/* translators: %s: pixels, such as 536 */
					$soft[] = sprintf( __( 'your product page stretches it to %spx wide, so it looks blurry', 'wp-easycart' ), number_format_i18n( $place['needs'] ) );
				}
				if ( 'zoom' === $place['key'] && 'off' === $place['state'] ) {
					$soft[] = __( 'it won\'t zoom', 'wp-easycart' );
				}
				if ( 'google' === $place['key'] && 'bad' === $place['state'] ) {
					$soft[] = __( 'Google Shopping refuses it from January 31, 2027', 'wp-easycart' );
				}
			}
			if ( in_array( 'small_copy', $problems, true ) ) {
				$says[] = __( 'This is one of WordPress\'s small copies of a bigger photo, so it looks soft; the full photo is in your media library.', 'wp-easycart' );
			} elseif ( $soft ) {
				/* translators: 1: size, such as 640 × 480 ( 4:3 ), 2: what it means, such as it will look soft on your product page and it won't zoom */
				$says[] = sprintf( __( 'This photo is %1$s: %2$s.', 'wp-easycart' ), self::size_words( $out ), self::join( $soft ) );
			}
			if ( in_array( 'odd_shape', $problems, true ) ) {
				$frame = class_exists( 'wp_easycart_product_photo_display' ) && wp_easycart_product_photo_display::frame() ? wp_easycart_product_photo_display::ratio_words( wp_easycart_product_photo_display::target_ratio() ) : '';
				if ( '' !== $frame ) {
					/* translators: 1: the photo's shape, 2: the cards' shape */
					$says[] = sprintf( __( 'It is %1$s and your cards are %2$s, so they will cut or pad it.', 'wp-easycart' ), $out['shape'], $frame );
				} else {
					/* translators: %s: the photo's shape */
					$says[] = sprintf( __( 'It is %s, unlike most of your photos, so your store page rows won\'t line up.', 'wp-easycart' ), $out['shape'] );
				}
			}
			if ( in_array( 'small_in_frame', $problems, true ) ) {
				$says[] = __( 'The product fills little of the photo, so it will look smaller than your other products.', 'wp-easycart' );
			}
			if ( in_array( 'too_large', $problems, true ) ) {
				$says[] = __( 'The file is very large, so it slows the page where WordPress has no smaller copy.', 'wp-easycart' );
			}
			if ( in_array( 'outside', $problems, true ) ) {
				$says[] = __( 'It isn\'t in your media library, so it has no smaller copies and every page loads the whole file.', 'wp-easycart' );
			}
			if ( in_array( 'blurry', $problems, true ) ) {
				$says[] = __( 'It looks softer than your other photos.', 'wp-easycart' );
			}
			return implode( ' ', $says );
		}

		/**
		 * "640 × 480 ( 4:3 )".
		 *
		 * @param array $out The check.
		 * @return string
		 */
		private static function size_words( $out ) {
			/* translators: 1: width, 2: height */
			$size = sprintf( __( '%1$s × %2$s', 'wp-easycart' ), number_format_i18n( $out['width'] ), number_format_i18n( $out['height'] ) );
			/* translators: 1: size, 2: shape */
			return '' !== $out['shape'] ? sprintf( __( '%1$s ( %2$s )', 'wp-easycart' ), $size, $out['shape'] ) : $size;
		}

		/**
		 * "a, b and c".
		 *
		 * @param string[] $parts Parts.
		 * @return string
		 */
		private static function join( $parts ) {
			$last = array_pop( $parts );
			/* translators: 1: a list, 2: its last item */
			return $parts ? sprintf( __( '%1$s and %2$s', 'wp-easycart' ), implode( ', ', $parts ), $last ) : $last;
		}

		/**
		 * A copy of an attachment fitted to the cards' shape ( the upload check's Fit, before the product is saved: nothing on any product
		 * changes, so there is no Undo to keep ).
		 *
		 * @param int    $attachment_id The photo.
		 * @param string $fit           extend | crop | trim | blur | backdrop ( '' = the one recommended ).
		 * @param float  $ratio         The shape to fit to ( height / width; 0 = the cards' ): a gallery photo's main photo's.
		 * @return int|WP_Error The new photo.
		 */
		public static function fit( $attachment_id, $fit = '', $ratio = 0 ) {
			$ratio = self::clean_ratio( $ratio );
			if ( ! class_exists( 'wp_easycart_product_photo_framing' ) || ! wp_easycart_product_photo_framing::ready() ) {
				return new WP_Error( 'wp_easycart_photo_gd', __( 'This server has no GD image library, so photos can’t be fitted here. Ask your host to turn on PHP’s GD extension.', 'wp-easycart' ) );
			}
			$ref   = array(
				'owner'    => 'product',
				'owner_id' => 0,
				'field'    => 'gallery',
				'position' => 0,
				'is_main'  => true,
				'value'    => (string) (int) $attachment_id,
				'slot'     => 0,
			);
			$photo = wp_easycart_product_photo_scan::measure( $ref );
			if ( 'media' !== $photo['source'] || ! empty( $photo['missing'] ) ) {
				return new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			$problems = array_merge( wp_easycart_product_photo_scan::problems( $ref, $photo ), self::store_problems( $photo, true ) );
			$row      = self::row( $photo, $problems );
			$fits     = wp_list_pluck( wp_easycart_product_photo_framing::options( $row, $ratio ), 'fit' );
			$fit      = '' === $fit ? (string) $fits[0] : $fit;
			if ( ! in_array( $fit, $fits, true ) ) {
				return new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			return wp_easycart_product_photo_framing::make( $row, $fit, $ratio );
		}

		/**
		 * Each fit drawn small, for the upload check's choices.
		 *
		 * @param int   $attachment_id The photo.
		 * @param float $ratio         The shape to fit to ( 0 = the cards' ).
		 * @return array[]
		 */
		public static function previews( $attachment_id, $ratio = 0 ) {
			$ref   = array(
				'owner'    => 'product',
				'owner_id' => 0,
				'field'    => 'gallery',
				'position' => 0,
				'is_main'  => true,
				'value'    => (string) (int) $attachment_id,
				'slot'     => 0,
			);
			$photo = wp_easycart_product_photo_scan::measure( $ref );
			if ( 'media' !== $photo['source'] || ! empty( $photo['missing'] ) || ! class_exists( 'wp_easycart_product_photo_framing' ) ) {
				return array();
			}
			$problems = array_merge( wp_easycart_product_photo_scan::problems( $ref, $photo ), self::store_problems( $photo, true ) );
			return wp_easycart_product_photo_framing::previews( self::row( $photo, $problems ), '', self::clean_ratio( $ratio ) );
		}

		/**
		 * Alt text from the product's name: "Sage linen apron", and the choice or the photo's place when given ( "Sage linen apron, red",
		 * "Sage linen apron, photo 2" ).
		 *
		 * @param string $title  The product's name.
		 * @param string $choice A choice the photo shows.
		 * @param int    $number Its place among the product's photos ( 1 = main ).
		 * @return string
		 */
		public static function alt_from_name( $title, $choice = '', $number = 1 ) {
			$title = trim( wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' !== trim( (string) $choice ) ) {
				/* translators: 1: product name, 2: a choice, such as red */
				return sprintf( __( '%1$s, %2$s', 'wp-easycart' ), $title, trim( (string) $choice ) );
			}
			if ( (int) $number > 1 ) {
				/* translators: 1: product name, 2: number */
				return sprintf( __( '%1$s, photo %2$d', 'wp-easycart' ), $title, (int) $number );
			}
			return $title;
		}
	}

endif;
