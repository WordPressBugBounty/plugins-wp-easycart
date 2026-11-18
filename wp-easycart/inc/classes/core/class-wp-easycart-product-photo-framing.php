<?php
/**
 * A product photo fitted to the store's shape ( 6.0.8, the product photos plan's PR 3: https://claude.ai/artifact/Twzkads4hFx7JeNj3PUqGH ).
 *
 * Five fits, each a new photo in the shape the cards use ( wp_easycart_product_photo_display::target_ratio() ); the original is never
 * changed ( D3 ):
 *   extend    pads the photo to the shape with its own edge colour ( first when the edges are even, a studio photo: D7 )
 *   crop      cuts it to the shape around its focus point ( first when they aren't )
 *   trim      trims the even border and pads back so the product fills as much of the frame as the store's other photos do ( the
 *             store's middle fill from the last check; Amazon asks for about 85%, Google 75–90% ); first for a product that looks small
 *   blur      the whole photo in front of a soft, enlarged copy of itself that fills the edges ( 6.0.8, Matt: a background from the
 *             photo, not one colour )
 *   backdrop  the same with the enlarged copy sharp
 * blur and backdrop are offered only for a photo on a scene ( edges not one colour ) whose shape leaves edges to fill, after crop ( never
 * first, so WP EasyCart PRO's Make the grid even and Fit on upload choose as before ). On white or one colour Extend carries the
 * background on, and an enlarged copy would put parts of the product in the edges.
 *
 * GD does the work ( WordPress's image editor has no padding ). previews() draws each fit from a small copy as a data: image; make() draws
 * the chosen one from the full photo ( at most MAX_LONG ) and adds it to the media library with every WordPress size, the original's alt
 * text and `_wp_easycart_framed_from` / `_wp_easycart_framed_fit`. wp_easycart_product_photo_fixes puts it on the products ( fix frame ).
 *
 * @since 6.0.8
 * @package WP_EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photo_framing' ) ) :

	/**
	 * Photo framing.
	 */
	class wp_easycart_product_photo_framing {

		/** The fits. */
		const FITS = array( 'extend', 'crop', 'trim', 'blur', 'backdrop' );

		/** The fits that fill the edges with the photo itself. */
		const BACKGROUNDS = array( 'blur', 'backdrop' );

		/** The long side of the small copy a blurred background is made from ( smaller = softer ). */
		const BLUR_SIDE = 40;

		/** A framed photo's long side at most. */
		const MAX_LONG = 2560;

		/** A preview's long side. */
		const PREVIEW = 360;

		/** JPEG quality. */
		const QUALITY = 90;

		/** The side of the copy the product's box is found on. */
		const BOX_SIDE = 320;

		/**
		 * Whether this server can frame photos ( GD ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagecreatefromstring' ) && function_exists( 'imagecopyresampled' );
		}

		/**
		 * The fits in the order they are offered ( D7 ), with their words. A photo on white fitted to its product page's frame offers
		 * Trim and re-frame first ( 6.0.8, Matt: white added around it looks just like the bars the page shows now ).
		 *
		 * @param object $row   A registry row of the photo.
		 * @param float  $ratio The shape ( height / width; 0 = the store cards' ); a fit to the product page's frame passes its shape.
		 * @return array[] fit, label, text, recommended, size ( w × h of the new photo ).
		 */
		public static function options( $row, $ratio = 0 ) {
			$page     = $ratio > 0;
			$ratio    = $ratio > 0 ? (float) $ratio : wp_easycart_product_photo_display::target_ratio();
			$even     = ! empty( $row->edge_even );
			$problems = array_filter( explode( ',', (string) $row->problems ) );
			if ( in_array( 'small_in_frame', $problems, true ) && ! in_array( 'odd_shape', $problems, true ) ) {
				$order = array( 'trim', 'extend', 'crop' );
			} elseif ( $even && $page && wp_easycart_product_photo_scan::on_white( $row ) ) {
				$order = array( 'trim', 'crop', 'extend' ); /* the page's frame on white: white added around it shows as the bars it has now */
			} elseif ( $even ) {
				$order = array( 'extend', 'crop', 'trim' );
			} else {
				$order = array( 'crop', 'extend' ); /* no even border to trim */
			}
			$w      = max( 1, (int) $row->width );
			$h      = max( 1, (int) $row->height );
			$taller = ( $h / $w ) > $ratio;
			if ( ! $even && abs( log( ( $h / $w ) / $ratio ) ) > 0.01 ) {
				// A photo on a scene with edges to fill: the photo itself behind it, after crop and before the edge colour's band ( on white or
				// one colour Extend already carries the background on, and the enlarged copy would put parts of the product in the edges ).
				$at = array_search( 'extend', $order, true );
				array_splice( $order, false === $at ? count( $order ) : $at, 0, self::BACKGROUNDS );
			}
			$shape = wp_easycart_product_photo_display::ratio_words( $ratio );
			$out   = array();
			foreach ( $order as $i => $fit ) {
				$plan = self::plan(
					$fit,
					$w,
					$h,
					$ratio,
					array(
						'x' => 50,
						'y' => 50,
					),
					null,
					self::fill_target()
				);
				$s    = min( 1, self::MAX_LONG / max( $plan['cw'], $plan['ch'] ) );
				switch ( $fit ) {
					case 'extend':
						$label = __( 'Extend the background', 'wp-easycart' );
						$text  = $taller ? __( 'Adds the photo’s own edge colour at the sides.', 'wp-easycart' ) : __( 'Adds the photo’s own edge colour above and below.', 'wp-easycart' );
						if ( ! $even ) {
							$text .= ' ' . __( 'Its edges aren’t one colour, so the added band may show.', 'wp-easycart' );
						}
						break;
					case 'blur':
						$label = __( 'Blurred background', 'wp-easycart' );
						$text  = $taller ? __( 'Fills the sides with a soft, enlarged copy of the photo.', 'wp-easycart' ) : __( 'Fills above and below with a soft, enlarged copy of the photo.', 'wp-easycart' );
						break;
					case 'backdrop':
						$label = __( 'Photo background', 'wp-easycart' );
						$text  = $taller ? __( 'Fills the sides with an enlarged copy of the photo, not blurred.', 'wp-easycart' ) : __( 'Fills above and below with an enlarged copy of the photo, not blurred.', 'wp-easycart' );
						break;
					case 'crop':
						$label = __( 'Crop around the focus', 'wp-easycart' );
						$cut   = (int) round( 100 * ( 1 - ( $plan['sw'] * $plan['sh'] ) / ( $w * $h ) ) );
						/* translators: %s: percent */
						$text = $taller ? sprintf( __( 'Cuts %s%% from the top and bottom.', 'wp-easycart' ), number_format_i18n( $cut ) ) : sprintf( __( 'Cuts %s%% from the sides.', 'wp-easycart' ), number_format_i18n( $cut ) );
						break;
					default:
						$label = __( 'Trim and re-frame', 'wp-easycart' );
						/* translators: %s: percent */
						$text = sprintf( __( 'The product fills %s%% of the frame, like your other photos.', 'wp-easycart' ), number_format_i18n( (int) round( 100 * self::fill_target() ) ) );
				}
				$out[] = array(
					'fit'         => $fit,
					'label'       => $label,
					'text'        => $text,
					'recommended' => 0 === $i,
					/* translators: 1: width, 2: height, 3: a shape, such as square */
					'size'        => sprintf( __( '%1$s × %2$s · %3$s', 'wp-easycart' ), number_format_i18n( (int) round( $plan['cw'] * $s ) ), number_format_i18n( (int) round( $plan['ch'] * $s ) ), $shape ),
				);
			}
			return $out;
		}

		/**
		 * How much of the frame a product should fill ( trim ): the store's middle fill from the last check, between 60% and 92%, else 80%.
		 *
		 * @return float 0 to 1.
		 */
		public static function fill_target() {
			$store = class_exists( 'wp_easycart_product_photo_scan' ) ? wp_easycart_product_photo_scan::state()['store'] : array();
			$fill  = isset( $store['fill'] ) ? (int) $store['fill'] : -1;
			return $fill >= 0 ? max( 0.6, min( 0.92, $fill / 100 ) ) : 0.8;
		}

		/**
		 * Where a fit puts the photo: a canvas cw × ch, and the part of the photo ( sx, sy, sw, sh ) drawn at dx, dy, in the photo's pixels.
		 *
		 * @param string     $fit   extend | crop | trim ( blur and backdrop draw the whole photo as extend does ).
		 * @param int        $w     Photo width.
		 * @param int        $h     Photo height.
		 * @param float      $ratio The shape ( height / width ).
		 * @param array      $focus x, y ( percent ).
		 * @param array|null $box   The product's box ( x, y, w, h ) for trim; null = the whole photo.
		 * @param float      $fill  trim: the share of the frame the product fills.
		 * @return array cw, ch, sx, sy, sw, sh, dx, dy.
		 */
		public static function plan( $fit, $w, $h, $ratio, $focus, $box, $fill ) {
			$w      = max( 1, (int) $w );
			$h      = max( 1, (int) $h );
			$taller = ( $h / $w ) > $ratio;
			if ( 'crop' === $fit ) {
				if ( $taller ) {
					$ch = max( 1, (int) round( $w * $ratio ) );
					$sy = (int) round( ( $h - $ch ) * $focus['y'] / 100 );
					return array( 'cw' => $w, 'ch' => $ch, 'sx' => 0, 'sy' => $sy, 'sw' => $w, 'sh' => $ch, 'dx' => 0, 'dy' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one plan.
				}
				$cw = max( 1, (int) round( $h / $ratio ) );
				$sx = (int) round( ( $w - $cw ) * $focus['x'] / 100 );
				return array( 'cw' => $cw, 'ch' => $h, 'sx' => $sx, 'sy' => 0, 'sw' => $cw, 'sh' => $h, 'dx' => 0, 'dy' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one plan.
			}
			if ( 'trim' === $fit && $box && $box['w'] > 0 && $box['h'] > 0 ) {
				$fill = max( 0.3, min( 1, (float) $fill ) );
				$cw   = max( $box['w'] / $fill, $box['h'] / ( $fill * $ratio ) );
				$ch   = $cw * $ratio;
				$x0   = $box['x'] + $box['w'] / 2 - $cw / 2;
				$y0   = $box['y'] + $box['h'] / 2 - $ch / 2;
				$sx   = max( 0, $x0 );
				$sy   = max( 0, $y0 );
				$ex   = min( $w, $x0 + $cw );
				$ey   = min( $h, $y0 + $ch );
				return array(
					'cw' => max( 1, (int) round( $cw ) ),
					'ch' => max( 1, (int) round( $ch ) ),
					'sx' => (int) round( $sx ),
					'sy' => (int) round( $sy ),
					'sw' => max( 1, (int) round( $ex - $sx ) ),
					'sh' => max( 1, (int) round( $ey - $sy ) ),
					'dx' => (int) round( $sx - $x0 ),
					'dy' => (int) round( $sy - $y0 ),
				);
			}
			/* extend ( and trim without a box ): the whole photo in the middle of a larger canvas */
			if ( $taller ) {
				$cw = max( $w, (int) round( $h / $ratio ) );
				return array( 'cw' => $cw, 'ch' => $h, 'sx' => 0, 'sy' => 0, 'sw' => $w, 'sh' => $h, 'dx' => (int) round( ( $cw - $w ) / 2 ), 'dy' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one plan.
			}
			$ch = max( $h, (int) round( $w * $ratio ) );
			return array( 'cw' => $w, 'ch' => $ch, 'sx' => 0, 'sy' => 0, 'sw' => $w, 'sh' => $h, 'dx' => 0, 'dy' => (int) round( ( $ch - $h ) / 2 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- one plan.
		}

		/**
		 * Draw a fit of a photo file.
		 *
		 * @param string $file     The photo.
		 * @param string $fit      Fit.
		 * @param float  $ratio    The shape.
		 * @param array  $focus    x, y.
		 * @param int    $max_long The drawing's long side at most.
		 * @param bool   $alpha    Keep see-through parts ( a PNG ) instead of filling with the edge colour.
		 * @return resource|GdImage|WP_Error
		 */
		public static function render( $file, $fit, $ratio, $focus, $max_long, $alpha = false ) {
			if ( ! self::ready() ) {
				return new WP_Error( 'wp_easycart_photo_gd', __( 'This server has no GD image library, so photos can’t be fitted here. Ask your host to turn on PHP’s GD extension.', 'wp-easycart' ) );
			}
			if ( ! is_file( $file ) || filesize( $file ) > 40 * MB_IN_BYTES ) {
				return new WP_Error( 'wp_easycart_photo_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
			$im   = false === $data ? false : @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file GD can't read answers false.
			unset( $data );
			if ( ! $im ) {
				return new WP_Error( 'wp_easycart_photo_read', __( 'This server can’t read that photo’s file type.', 'wp-easycart' ) );
			}
			$w    = imagesx( $im );
			$h    = imagesy( $im );
			$look = self::analyse( $im, $w, $h );
			$plan = self::plan( $fit, $w, $h, $ratio, $focus, 'trim' === $fit ? $look['box'] : null, self::fill_target() );
			$s    = min( 1, $max_long / max( $plan['cw'], $plan['ch'] ) );
			$ow   = max( 1, (int) round( $plan['cw'] * $s ) );
			$oh   = max( 1, (int) round( $plan['ch'] * $s ) );
			$out  = imagecreatetruecolor( $ow, $oh );
			if ( in_array( $fit, self::BACKGROUNDS, true ) ) {
				self::backdrop( $out, $im, $w, $h, 'blur' === $fit );
			} elseif ( $alpha ) {
				imagealphablending( $out, false );
				imagesavealpha( $out, true );
				imagefill( $out, 0, 0, imagecolorallocatealpha( $out, 255, 255, 255, 127 ) );
			} else {
				imagefill( $out, 0, 0, imagecolorallocate( $out, $look['edge'][0], $look['edge'][1], $look['edge'][2] ) );
			}
			imagecopyresampled(
				$out,
				$im,
				(int) round( $plan['dx'] * $s ),
				(int) round( $plan['dy'] * $s ),
				$plan['sx'],
				$plan['sy'],
				max( 1, (int) round( $plan['sw'] * $s ) ),
				max( 1, (int) round( $plan['sh'] * $s ) ),
				$plan['sw'],
				$plan['sh']
			);
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $im );
			}
			return $out;
		}

		/**
		 * Fill a canvas with the photo enlarged to cover it ( its middle kept ), sharp or blurred. The blur is made small and grown back:
		 * the photo shrunk to BLUR_SIDE on its long side, blurred, grown to a quarter of the canvas and blurred again, then to the canvas
		 * ( smooth, and as quick for a 2,560px photo as for a preview ).
		 *
		 * @param resource|GdImage $out  The canvas.
		 * @param resource|GdImage $im   The photo.
		 * @param int              $w    Its width.
		 * @param int              $h    Its height.
		 * @param bool             $blur Blurred.
		 */
		private static function backdrop( $out, $im, $w, $h, $blur ) {
			$ow = imagesx( $out );
			$oh = imagesy( $out );
			$s  = max( $ow / $w, $oh / $h );
			$sw = max( 1, (int) round( $ow / $s ) );
			$sh = max( 1, (int) round( $oh / $s ) );
			$sx = (int) round( ( $w - $sw ) / 2 );
			$sy = (int) round( ( $h - $sh ) / 2 );
			if ( ! $blur ) {
				imagecopyresampled( $out, $im, 0, 0, $sx, $sy, $ow, $oh, $sw, $sh );
				return;
			}
			$t    = self::BLUR_SIDE / max( $ow, $oh );
			$tw   = max( 2, (int) round( $ow * $t ) );
			$th   = max( 2, (int) round( $oh * $t ) );
			$tiny = imagecreatetruecolor( $tw, $th );
			imagecopyresampled( $tiny, $im, 0, 0, $sx, $sy, $tw, $th, $sw, $sh );
			for ( $i = 0; $i < 2; $i++ ) {
				imagefilter( $tiny, IMG_FILTER_GAUSSIAN_BLUR );
			}
			$mw  = max( $tw, (int) round( $ow / 4 ) );
			$mh  = max( $th, (int) round( $oh / 4 ) );
			$mid = imagecreatetruecolor( $mw, $mh );
			imagecopyresampled( $mid, $tiny, 0, 0, 0, 0, $mw, $mh, $tw, $th );
			for ( $i = 0; $i < 6; $i++ ) {
				imagefilter( $mid, IMG_FILTER_GAUSSIAN_BLUR );
			}
			imagecopyresampled( $out, $mid, 0, 0, 0, 0, $ow, $oh, $mw, $mh );
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $tiny );
				imagedestroy( $mid );
			}
		}

		/**
		 * A photo's edge colour and the box around its product ( everything not the edge colour ), read from a small copy.
		 *
		 * @param resource|GdImage $im The photo.
		 * @param int              $w  Width.
		 * @param int              $h  Height.
		 * @return array edge ( rgb ), even ( bool ), box ( x, y, w, h in the photo's pixels, or null ).
		 */
		private static function analyse( $im, $w, $h ) {
			$scale = min( 1, self::BOX_SIDE / max( $w, $h ) );
			$sw    = max( 1, (int) round( $w * $scale ) );
			$sh    = max( 1, (int) round( $h * $scale ) );
			$small = imagecreatetruecolor( $sw, $sh );
			imagefill( $small, 0, 0, imagecolorallocate( $small, 255, 255, 255 ) );
			imagecopyresampled( $small, $im, 0, 0, 0, 0, $sw, $sh, $w, $h );
			$border = array();
			for ( $x = 0; $x < $sw; $x++ ) {
				$border[] = imagecolorat( $small, $x, 0 );
				$border[] = imagecolorat( $small, $x, $sh - 1 );
			}
			for ( $y = 1; $y < $sh - 1; $y++ ) {
				$border[] = imagecolorat( $small, 0, $y );
				$border[] = imagecolorat( $small, $sw - 1, $y );
			}
			$sum = array( 0, 0, 0 );
			foreach ( $border as $c ) {
				$sum[0] += ( $c >> 16 ) & 255;
				$sum[1] += ( $c >> 8 ) & 255;
				$sum[2] += $c & 255;
			}
			$n    = max( 1, count( $border ) );
			$edge = array( (int) round( $sum[0] / $n ), (int) round( $sum[1] / $n ), (int) round( $sum[2] / $n ) );
			$near = 0;
			foreach ( $border as $c ) {
				if ( self::distance( $c, $edge ) <= 24 ) {
					++$near;
				}
			}
			$min_x = $sw;
			$min_y = $sh;
			$max_x = -1;
			$max_y = -1;
			for ( $y = 0; $y < $sh; $y++ ) {
				for ( $x = 0; $x < $sw; $x++ ) {
					if ( self::distance( imagecolorat( $small, $x, $y ), $edge ) > 32 ) {
						$min_x = min( $min_x, $x );
						$max_x = max( $max_x, $x );
						$min_y = min( $min_y, $y );
						$max_y = max( $max_y, $y );
					}
				}
			}
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $small );
			}
			$box = null;
			if ( $max_x >= 0 ) {
				/* back in the photo's pixels, a small pixel wider on each side */
				$x0  = max( 0, ( $min_x - 1 ) / $scale );
				$y0  = max( 0, ( $min_y - 1 ) / $scale );
				$x1  = min( $w, ( $max_x + 2 ) / $scale );
				$y1  = min( $h, ( $max_y + 2 ) / $scale );
				$box = array(
					'x' => $x0,
					'y' => $y0,
					'w' => $x1 - $x0,
					'h' => $y1 - $y0,
				);
			}
			return array(
				'edge' => $edge,
				'even' => ( $near / $n ) >= 0.9,
				'box'  => $box,
			);
		}

		/**
		 * The distance between a pixel and a colour.
		 *
		 * @param int   $c   Pixel.
		 * @param int[] $rgb Colour.
		 * @return float
		 */
		private static function distance( $c, $rgb ) {
			return sqrt( pow( ( ( $c >> 16 ) & 255 ) - $rgb[0], 2 ) + pow( ( ( $c >> 8 ) & 255 ) - $rgb[1], 2 ) + pow( ( $c & 255 ) - $rgb[2], 2 ) );
		}

		/**
		 * Each fit drawn small, as data: images ( the preview ).
		 *
		 * @param object $row   A registry row of the photo ( media ).
		 * @param string $only  'recommended' = only the fit offered first.
		 * @param float  $ratio The shape to fit to ( height / width; 0 = the cards' ): a gallery photo's main photo's.
		 * @return array[] options() with image.
		 */
		public static function previews( $row, $only = '', $ratio = 0 ) {
			$id      = (int) $row->attachment_id;
			$options = self::options( $row, $ratio );
			$ratio   = $ratio > 0 ? (float) $ratio : wp_easycart_product_photo_display::target_ratio();
			if ( 'recommended' === $only ) {
				/* WP EasyCart PRO's Make the grid even: the fit offered first alone */
				$options = array_slice( $options, 0, 1 );
			}
			$file  = self::small_file( $id );
			$focus = self::focus_of( $id );
			foreach ( $options as $i => $option ) {
				$im = self::render( $file, $option['fit'], $ratio, $focus, self::PREVIEW );
				if ( is_wp_error( $im ) ) {
					$options[ $i ]['error'] = $im->get_error_message();
					continue;
				}
				ob_start();
				imagejpeg( $im, null, 82 );
				$options[ $i ]['image'] = 'data:image/jpeg;base64,' . base64_encode( (string) ob_get_clean() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a preview image as a data: address.
				if ( PHP_VERSION_ID < 80000 ) {
					imagedestroy( $im );
				}
			}
			return $options;
		}

		/**
		 * A photo's focus point, else the middle.
		 *
		 * @param int $id Attachment.
		 * @return array x, y.
		 */
		public static function focus_of( $id ) {
			$focus = wp_easycart_product_photo_display::focus( (int) $id );
			return $focus ? $focus : array(
				'x' => 50,
				'y' => 50,
			);
		}

		/**
		 * A copy of the photo about 800px wide to draw previews from ( the file itself when there is none ).
		 *
		 * @param int $id Attachment.
		 * @return string
		 */
		private static function small_file( $id ) {
			$full = (string) get_attached_file( $id );
			if ( class_exists( 'wp_easycart_product_photos' ) ) {
				$copy = wp_easycart_product_photos::choose( $id, 800 );
				if ( $copy && '' !== $full ) {
					$path = trailingslashit( dirname( $full ) ) . basename( (string) preg_replace( '/[?#].*$/', '', $copy['url'] ) );
					if ( is_file( $path ) ) {
						return $path;
					}
				}
			}
			return $full;
		}

		/**
		 * The chosen fit drawn from the full photo and added to the media library.
		 *
		 * @param object $row   A registry row of the photo ( media ).
		 * @param string $fit   Fit.
		 * @param float  $ratio The shape to fit to ( height / width; 0 = the cards' ).
		 * @return int|WP_Error The new photo.
		 */
		public static function make( $row, $fit, $ratio = 0 ) {
			$id = (int) $row->attachment_id;
			if ( ! in_array( $fit, self::FITS, true ) ) {
				return new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			$file = (string) get_attached_file( $id );
			if ( '' === $file || ! is_file( $file ) ) {
				return new WP_Error( 'wp_easycart_photo_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			$mime = (string) get_post_mime_type( $id );
			/* a background from the photo fills every pixel: nothing stays see-through, so a JPEG */
			$alpha = 'image/png' === $mime && ! in_array( $fit, self::BACKGROUNDS, true ) && wp_easycart_product_photo_fixes::see_through( $file );
			$ratio = $ratio > 0 ? (float) $ratio : wp_easycart_product_photo_display::target_ratio();
			$im    = self::render( $file, $fit, $ratio, self::focus_of( $id ), self::MAX_LONG, $alpha );
			if ( is_wp_error( $im ) ) {
				return $im;
			}
			$dir  = wp_upload_dir();
			$base = preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', wp_basename( $file ) );
			$name = wp_unique_filename( $dir['path'], $base . '-' . sanitize_title( wp_easycart_product_photo_display::ratio_words( $ratio ) ) . '-' . $fit . ( $alpha ? '.png' : '.jpg' ) );
			$path = trailingslashit( $dir['path'] ) . $name;
			$done = $alpha ? imagepng( $im, $path, 6 ) : imagejpeg( $im, $path, self::QUALITY );
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $im );
			}
			if ( ! $done || ! is_file( $path ) ) {
				return new WP_Error( 'wp_easycart_photo_copy', __( 'The photo could not be copied: the uploads folder may not be writable.', 'wp-easycart' ) );
			}
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$new = wp_insert_attachment(
				array(
					'post_mime_type' => $alpha ? 'image/png' : 'image/jpeg',
					'post_title'     => get_the_title( $id ),
					'post_status'    => 'inherit',
				),
				$path,
				(int) wp_get_post_parent_id( $id ),
				true
			);
			if ( is_wp_error( $new ) ) {
				wp_delete_file( $path );
				return $new;
			}
			wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $path ) );
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			if ( '' !== $alt ) {
				update_post_meta( $new, '_wp_attachment_image_alt', $alt );
			}
			update_post_meta( $new, '_wp_easycart_framed_from', $id );
			update_post_meta( $new, '_wp_easycart_framed_fit', $fit );
			/**
			 * A photo was fitted to the store's shape.
			 *
			 * @since 6.0.8
			 *
			 * @param int    $new The new photo.
			 * @param int    $id  The original.
			 * @param string $fit extend | crop | trim | blur | backdrop.
			 */
			do_action( 'wp_easycart_product_photo_framed', (int) $new, $id, $fit );
			return (int) $new;
		}
	}

endif;
