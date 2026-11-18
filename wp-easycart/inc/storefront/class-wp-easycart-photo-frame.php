<?php
/**
 * The frame product photos sit in on store lists, and how each photo fills it ( WP EasyCart 6.1, the Modern storefront; Matt
 * 2026-10-15: "make it as easy as possible for their images to look good on the store list", stores whose photos come in every size ).
 *
 * A card's photo shape ( catalog.card's cardShape ) is "Match your photos" by default: every card's frame takes the shape most of the
 * store's photos share ( store_ratio(): the median of the first photos of the newest products, snapped to one of SHAPES ), so a store
 * of tall fashion photos gets tall frames and a store of wide shots gets wide ones, the same on every list. Portrait, Square and
 * Landscape stay fixed shapes. How each photo fills its frame ( cardFit ): Best fit crops a photo only when its shape is close to the
 * frame's ( LEEWAY ), and otherwise shows the whole photo on the card's soft background, so no product loses its top and bottom; Whole
 * photo always shows it all; Fill always crops. A photo whose size the store does not know ( an address from elsewhere ) is measured by
 * the card's script once it loads ( card.js ).
 *
 * Photo sizes: a media library picture's from WordPress ( and its srcset, so a wide card on a sharp screen gets a larger file ); a file
 * in wp-easycart-data/products/picsN measured once ( MAX_FILES a request ).
 *
 * @package WP EasyCart
 * @since 6.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_EasyCart_Photo_Frame' ) ) :

	/**
	 * Photo frames and fits for store lists.
	 */
	final class WP_EasyCart_Photo_Frame {

		/** The saved shape of the store's photos: ratio, css, n ( photos measured ), at, stale. */
		const OPTION = 'wp_easycart_photo_frame';

		/** The shapes a frame snaps to: CSS aspect-ratio ( width / height ) => height / width. */
		const SHAPES = array(
			'2 / 3' => 1.5,
			'3 / 4' => 1.3333,
			'4 / 5' => 1.25,
			'1'     => 1.0,
			'5 / 4' => 0.8,
			'4 / 3' => 0.75,
			'3 / 2' => 0.6667,
		);

		/** The fixed shapes ( height / width ). */
		const FIXED = array(
			'portrait'  => 1.25,
			'square'    => 1.0,
			'landscape' => 0.75,
		);

		/** Before the store has photos to go by. */
		const DEFAULT_RATIO = 1.25;

		/**
		 * How far a photo's shape may be from its frame's and still be cropped to fill it ( Best fit ): 26%, so at most about a fifth of the
		 * photo is cut ( a square photo fills a 4 : 5 frame; a 2 : 3 one in a square frame, or a wide one in a tall frame, is shown whole ).
		 */
		const LEEWAY = 0.26;

		/** Products whose first photos are measured. */
		const SAMPLE = 60;

		/** Files measured on disk in one request. */
		const MAX_FILES = 40;

		/** How long a working out lasts without a product change ( seconds ). */
		const MAX_AGE = 43200;

		/**
		 * This request's store ratio.
		 *
		 * @var float|null
		 */
		private static $store = null;

		/**
		 * Files measured this request.
		 *
		 * @var int
		 */
		private static $measured = 0;

		/**
		 * Hooks: a product change works the store's shape out again on the next store page.
		 */
		public static function init() {
			foreach ( array( 'wpeasycart_product_updated', 'wpeasycart_product_added', 'wpeasycart_product_deleted', 'wp_easycart_import_finished' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'forget' ) );
			}
		}

		/**
		 * Work the store's shape out again on the next store page ( a product, its photos or the catalog changed ).
		 */
		public static function forget() {
			$saved = get_option( self::OPTION );
			if ( is_array( $saved ) && empty( $saved['stale'] ) ) {
				$saved['stale'] = 1;
				update_option( self::OPTION, $saved, true );
			}
			self::$store = null;
		}

		/**
		 * A card's frame: its height / width and the CSS aspect-ratio.
		 *
		 * @param string $shape auto | portrait | square | landscape.
		 * @return array ratio, css.
		 */
		public static function frame( $shape ) {
			if ( isset( self::FIXED[ $shape ] ) ) {
				$ratio = self::FIXED[ $shape ];
			} else {
				$ratio = self::store_ratio();
			}
			return array(
				'ratio' => $ratio,
				'css'   => self::css( $ratio ),
			);
		}

		/**
		 * How a photo fills its frame.
		 *
		 * @param array  $picture A picture ( width, height; 0 when not known ).
		 * @param float  $frame   The frame's height / width.
		 * @param string $mode    auto ( Best fit ) | whole | fill.
		 * @return string whole | fill, or '' when the photo's size is not known ( the card's script decides once it loads ).
		 */
		public static function fit( $picture, $frame, $mode ) {
			if ( 'whole' === $mode || 'fill' === $mode ) {
				return $mode;
			}
			$width  = isset( $picture['width'] ) ? (int) $picture['width'] : 0;
			$height = isset( $picture['height'] ) ? (int) $picture['height'] : 0;
			if ( $width < 1 || $height < 1 || $frame <= 0 ) {
				return '';
			}
			return abs( log( ( $height / $width ) / $frame ) ) > log( 1 + self::LEEWAY ) ? 'whole' : 'fill';
		}

		/**
		 * The CSS aspect-ratio of a frame.
		 *
		 * @param float $ratio Height / width.
		 * @return string
		 */
		public static function css( $ratio ) {
			$best = '4 / 5';
			$off  = INF;
			foreach ( self::SHAPES as $css => $value ) {
				$distance = abs( log( $value / max( 0.01, (float) $ratio ) ) );
				if ( $distance < $off ) {
					$off  = $distance;
					$best = $css;
				}
			}
			return (string) $best; /* PHP keeps the key '1' as the number 1 */
		}

		/**
		 * The shape most of the store's photos share ( height / width, one of SHAPES ), worked out at most every MAX_AGE seconds and after a
		 * product change.
		 *
		 * @return float
		 */
		public static function store_ratio() {
			if ( null !== self::$store ) {
				return self::$store;
			}
			$saved = get_option( self::OPTION );
			$have  = is_array( $saved ) && isset( $saved['ratio'] ) ? (float) $saved['ratio'] : 0.0;
			if ( $have > 0 && empty( $saved['stale'] ) && isset( $saved['at'] ) && time() - (int) $saved['at'] < self::MAX_AGE ) {
				self::$store = $have;
				return self::$store;
			}
			/* One request works it out; the others keep the shape they had meanwhile. */
			if ( get_transient( 'wpec_photo_frame_busy' ) ) {
				self::$store = $have > 0 ? $have : self::DEFAULT_RATIO;
				return self::$store;
			}
			set_transient( 'wpec_photo_frame_busy', 1, 60 );
			$found = self::measure_store();
			update_option(
				self::OPTION,
				array(
					'ratio' => $found['ratio'],
					'css'   => self::css( $found['ratio'] ),
					'n'     => $found['n'],
					'at'    => time(),
				),
				true
			);
			delete_transient( 'wpec_photo_frame_busy' );
			self::$store = $found['ratio'];
			return self::$store;
		}

		/**
		 * Measure the first photos of the newest SAMPLE products the store shows.
		 *
		 * @return array ratio ( one of SHAPES ), n ( photos measured ).
		 */
		public static function measure_store() {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, use_optionitem_images, product_images, image1, image2, image3, image4, image5 FROM ec_product WHERE activate_in_store = 1 ORDER BY product_id DESC LIMIT %d', self::SAMPLE ) );
			$ids  = array();
			foreach ( (array) $rows as $row ) {
				foreach ( wp_easycart_product_image::tokens( $row ) as $token ) {
					if ( preg_match( '/^\d+$/', $token ) ) {
						$ids[] = (int) $token;
					}
				}
			}
			if ( $ids && function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( array_values( array_unique( $ids ) ), false, true );
			}
			$ratios = array();
			foreach ( (array) $rows as $row ) {
				$picture = self::first( $row, 'medium', null );
				if ( $picture && $picture['width'] > 0 && $picture['height'] > 0 ) {
					$ratios[] = $picture['height'] / $picture['width'];
				}
			}
			if ( ! $ratios ) {
				return array(
					'ratio' => self::DEFAULT_RATIO,
					'n'     => 0,
				);
			}
			sort( $ratios );
			$middle = (int) floor( count( $ratios ) / 2 );
			$median = ( count( $ratios ) % 2 ) ? $ratios[ $middle ] : ( $ratios[ $middle - 1 ] + $ratios[ $middle ] ) / 2;
			return array(
				'ratio' => self::SHAPES[ self::css( $median ) ],
				'n'     => count( $ratios ),
			);
		}

		/**
		 * The picture a product shows first, as wp_easycart_product_image::main_url() picks it, with its size.
		 *
		 * @param object|array     $row         An ec_product row ( product_id, use_optionitem_images, product_images, image1 to image5 ).
		 * @param string           $size        Media library size.
		 * @param array|null|false $option_rows Per-option picture rows ( null looks them up for a product that uses them ).
		 * @return array|null url, width, height, srcset.
		 */
		public static function first( $row, $size = 'medium', $option_rows = null ) {
			$row = (object) $row;
			if ( ! empty( $row->use_optionitem_images ) ) {
				if ( null === $option_rows ) {
					$option_rows = isset( $row->product_id ) ? wp_easycart_product_image::option_rows( (int) $row->product_id ) : array();
				}
				foreach ( (array) $option_rows as $option_row ) {
					$picture = self::row_first( (object) $option_row, $size );
					if ( $picture ) {
						return $picture;
					}
				}
			}
			return self::row_first( $row, $size );
		}

		/**
		 * A row's first picture, as wp_easycart_product_image::row_url() picks it.
		 *
		 * @param object $row  Row.
		 * @param string $size Media library size.
		 * @return array|null
		 */
		public static function row_first( $row, $size ) {
			foreach ( wp_easycart_product_image::tokens( $row ) as $token ) {
				$picture = self::from_token( $token, $row, $size );
				if ( $picture ) {
					return $picture;
				}
			}
			for ( $slot = 1; $slot <= 5; $slot++ ) {
				$picture = self::from_slot( isset( $row->{ 'image' . $slot } ) ? $row->{ 'image' . $slot } : '', $slot );
				if ( $picture ) {
					return $picture;
				}
			}
			return null;
		}

		/**
		 * One gallery entry's picture ( wp_easycart_product_image::token_url() ) with its size.
		 *
		 * @param string $token Entry.
		 * @param object $row   The row it belongs to.
		 * @param string $size  Media library size.
		 * @return array|null
		 */
		public static function from_token( $token, $row, $size ) {
			$url = (string) wp_easycart_product_image::token_url( $token, $row, $size );
			if ( '' === $url ) {
				return null;
			}
			$token = trim( (string) $token );
			if ( preg_match( '/^image([1-5])$/', $token, $match ) ) {
				return self::from_slot( isset( $row->{ 'image' . $match[1] } ) ? $row->{ 'image' . $match[1] } : '', (int) $match[1] );
			}
			$picture = self::picture( $url );
			if ( preg_match( '/^\d+$/', $token ) && function_exists( 'wp_get_attachment_image_src' ) ) {
				$src = wp_get_attachment_image_src( (int) $token, $size );
				if ( is_array( $src ) ) {
					$picture['width']  = (int) $src[1];
					$picture['height'] = (int) $src[2];
				}
				$srcset            = function_exists( 'wp_get_attachment_image_srcset' ) ? wp_get_attachment_image_srcset( (int) $token, $size ) : '';
				$picture['srcset'] = is_string( $srcset ) ? $srcset : '';
			}
			return $picture;
		}

		/**
		 * A picture column's picture ( wp_easycart_product_image::slot_url() ): a file in wp-easycart-data/products/picsN is measured.
		 *
		 * @param string $value Stored value.
		 * @param int    $slot  1 to 5.
		 * @return array|null
		 */
		public static function from_slot( $value, $slot ) {
			$url = (string) wp_easycart_product_image::slot_url( $value, $slot );
			if ( '' === $url ) {
				return null;
			}
			$picture = self::picture( $url );
			$value   = trim( (string) $value );
			if ( defined( 'EC_PLUGIN_DATA_DIRECTORY' ) && ! preg_match( '#^(https?:)?//#i', $value ) && false === strpos( $value, '..' ) ) {
				$size = self::file_size( EC_PLUGIN_DATA_DIRECTORY . '/products/pics' . max( 1, min( 5, (int) $slot ) ) . '/' . $value );
				if ( $size ) {
					$picture['width']  = $size[0];
					$picture['height'] = $size[1];
				}
			}
			return $picture;
		}

		/**
		 * A picture whose size is not known yet.
		 *
		 * @param string $url Address.
		 * @return array
		 */
		private static function picture( $url ) {
			return array(
				'url'    => (string) $url,
				'width'  => 0,
				'height' => 0,
				'srcset' => '',
			);
		}

		/**
		 * A file's width and height ( kept in the object cache ), or null.
		 *
		 * @param string $path File.
		 * @return int[]|null
		 */
		private static function file_size( $path ) {
			$key   = md5( $path );
			$found = wp_cache_get( $key, 'wpeasycart-photo-sizes' );
			if ( is_array( $found ) ) {
				return $found ? $found : null;
			}
			if ( self::$measured >= self::MAX_FILES || ! is_file( $path ) ) {
				return null;
			}
			++self::$measured;
			$info  = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that is not a picture answers false.
			$found = ( is_array( $info ) && $info[0] > 0 && $info[1] > 0 ) ? array( (int) $info[0], (int) $info[1] ) : array();
			wp_cache_set( $key, $found, 'wpeasycart-photo-sizes', DAY_IN_SECONDS );
			return $found ? $found : null;
		}
	}

endif;
