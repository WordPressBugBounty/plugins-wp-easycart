<?php
/**
 * One-click fixes for the product photo checks ( 6.0.8, the product photos plan's PR 2 ).
 *
 * Every fix reaches each product that shows the photo ( the registry's rows with its photo_key ) and is listed in Recent changes:
 * a fix that points products at another photo keeps each row's picture columns before and after ( kind product_photo ), and Undo puts
 * a row back only while it still shows what the fix wrote. Photos are never deleted: a web copy, a photo moved into the media library
 * and the original all stay in the media library.
 *
 * Fixes ( code => the problem it answers ): use_bigger ( small_copy: the original in place of a small copy ), rebuild ( no_copies:
 * WordPress makes the smaller copies ), move_in ( outside: an old wp-easycart-data file or another site's address copied into the media
 * library ), web_copy ( too_large: a copy at most WEB_LONG pixels on its long side, the original kept ), alt_from_name ( no_alt: the
 * product's name as the alt text ), remove ( missing: the reference taken off the product ).
 *
 * @since 6.0.8
 * @package WP_EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photo_fixes' ) ) :

	/**
	 * Product photo fixes.
	 */
	class wp_easycart_product_photo_fixes {

		/** The history kind. */
		const KIND = 'product_photo';

		/** The long side of a web copy. */
		const WEB_LONG = 2560;

		/** A web copy's JPEG / WebP quality. */
		const WEB_QUALITY = 82;

		/** Problem => the fix that answers it. */
		const FIXES = array(
			'small_copy'     => 'use_bigger',
			'no_copies'      => 'rebuild',
			'outside'        => 'move_in',
			'too_large'      => 'web_copy',
			'no_alt'         => 'alt_from_name',
			'missing'        => 'remove',
			/* 6.0.8 PR 3: a copy in the store's shape ( wp_easycart_product_photo_framing; one at a time on every plan, all at once with WP EasyCart PRO ) */
			'odd_shape'      => 'frame',
			'small_in_frame' => 'frame',
			/* any photo but the main one: a copy in the main photo's shape, the product page's frame */
			'gallery_shape'  => 'frame',
		);

		/** The picture columns a row's swap touches. */
		const COLUMNS = array( 'product_images', 'image1', 'image2', 'image3', 'image4', 'image5' );

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_' . self::KIND, array( __CLASS__, 'undo' ), 10, 2 );
		}

		/**
		 * The fix for a problem, or ''.
		 *
		 * @param string $problem Problem.
		 * @return string
		 */
		public static function fix_for( $problem ) {
			/**
			 * The one-click fix offered for a product photo problem ( '' = none ).
			 *
			 * @since 6.0.8
			 *
			 * @param string $fix     Fix code.
			 * @param string $problem Problem.
			 */
			return (string) apply_filters( 'wp_easycart_product_photo_fix', isset( self::FIXES[ $problem ] ) ? self::FIXES[ $problem ] : '', $problem );
		}

		/**
		 * Whether a fix can run for a photo now ( the web copy needs an image editor, a missing photo can only be removed ).
		 *
		 * @param string $fix Fix.
		 * @param object $row A registry row of the photo.
		 * @return bool
		 */
		public static function can( $fix, $row ) {
			switch ( $fix ) {
				case 'use_bigger':
				case 'rebuild':
				case 'alt_from_name':
					return 'media' === $row->source && (int) $row->attachment_id > 0;
				case 'web_copy':
					return 'media' === $row->source && (int) $row->attachment_id > 0 && self::editor_ready( (string) $row->mime );
				case 'move_in':
					return 'folder' === $row->source || 'address' === $row->source;
				case 'remove':
					return ! empty( $row->missing );
				case 'frame':
					return 'media' === $row->source && (int) $row->attachment_id > 0 && empty( $row->missing ) && class_exists( 'wp_easycart_product_photo_framing' ) && wp_easycart_product_photo_framing::ready();
			}
			return false;
		}

		/**
		 * Whether the server's image editor can read and write a type.
		 *
		 * @param string $mime Type.
		 * @return bool
		 */
		private static function editor_ready( $mime ) {
			if ( ! function_exists( 'wp_image_editor_supports' ) ) {
				require_once ABSPATH . 'wp-includes/media.php';
			}
			return '' !== $mime && wp_image_editor_supports( array( 'mime_type' => $mime ) );
		}

		/**
		 * Run a fix on one photo, everywhere it shows. The caller commits the history batch.
		 *
		 * @param string $fix        Fix.
		 * @param string $photo_key  Photo.
		 * @param int    $product_id Only this product ( 0 = every product that shows it, D4 ).
		 * @param array  $args       frame: fit ( extend | crop | trim | blur | backdrop; '' = the one offered first ), problem
		 *                           ( the one the fix was asked for: gallery_shape fits a photo that is not a main photo to its product page's frame ).
		 * @return array|WP_Error done ( words ), products ( ids ), attachment_id ( a new one ).
		 */
		public static function run( $fix, $photo_key, $product_id = 0, $args = array() ) {
			$rows = self::rows( $photo_key, $product_id );
			if ( ! $rows ) {
				return new WP_Error( 'wp_easycart_photo_gone', __( 'That photo is no longer on any product. Check again to see the store as it is now.', 'wp-easycart' ) );
			}
			$first = $rows[0];
			if ( ! self::can( $fix, $first ) ) {
				return new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			switch ( $fix ) {
				case 'use_bigger':
					$id     = (int) $first->attachment_id;
					$result = self::swap( $rows, $id, (string) wp_get_attachment_url( $id ), $fix, __( 'Product photo: the original in place of a small copy', 'wp-easycart' ) );
					break;
				case 'rebuild':
					$result = self::rebuild( (int) $first->attachment_id, $rows );
					break;
				case 'move_in':
					$result = self::move_in( $first, $rows );
					break;
				case 'web_copy':
					$result = self::web_copy( $first, $rows );
					break;
				case 'alt_from_name':
					$result = self::alt_from_name( $first, $rows );
					break;
				case 'remove':
					$result = self::swap( $rows, 0, '', $fix, __( 'Product photo removed ( its file is gone )', 'wp-easycart' ) );
					break;
				case 'frame':
					$target = self::frame_target( $rows, isset( $args['problem'] ) ? sanitize_key( (string) $args['problem'] ) : '' );
					$result = self::frame( $target['first'], $target['rows'], isset( $args['fit'] ) ? sanitize_key( (string) $args['fit'] ) : '', $target['ratio'] );
					break;
				default:
					$result = new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			wp_easycart_product_photo_scan::forget();
			foreach ( $result['products'] as $product_id ) {
				wp_easycart_product_photo_scan::scan_product( (int) $product_id, true );
			}
			/**
			 * A product photo fix ran.
			 *
			 * @since 6.0.8
			 *
			 * @param string $fix       Fix.
			 * @param string $photo_key Photo.
			 * @param array  $result    done, products, attachment_id.
			 */
			do_action( 'wp_easycart_product_photo_fixed', $fix, $photo_key, $result );
			return $result;
		}

		/**
		 * A photo's registry rows, those of one product when asked.
		 *
		 * @param string $photo_key  Photo.
		 * @param int    $product_id Product ( 0 = all ).
		 * @return object[]
		 */
		private static function rows( $photo_key, $product_id = 0 ) {
			$rows = wp_easycart_product_photo_scan::rows_of_photo( $photo_key );
			if ( $product_id > 0 ) {
				$rows = array_values(
					array_filter(
						$rows,
						function ( $row ) use ( $product_id ) {
							return (int) $row->product_id === (int) $product_id;
						}
					)
				);
			}
			return $rows;
		}

		/**
		 * The shape a frame fix fits a photo to, and the rows it changes. A main photo fits the store cards' shape; any other photo the
		 * product page's frame, its product's main photo's shape ( the cards never show it; wp_easycart_product_photo_scan::page_frame() ).
		 * Rows of products that need another shape are left as they are.
		 *
		 * @param object[] $rows    The photo's registry rows.
		 * @param string   $problem The problem the fix was asked for: gallery_shape starts from a row that is not a main photo, the others
		 *                          from a main photo's row when there is one.
		 * @return array first ( the row the copy is made from ), rows ( first first ), ratio ( height / width; 0 = the cards' shape ).
		 */
		private static function frame_target( $rows, $problem = '' ) {
			$want_main = 'gallery_shape' !== $problem;
			$first     = $rows[0];
			foreach ( $rows as $row ) {
				if ( ! empty( $row->is_main ) === $want_main ) {
					$first = $row;
					break;
				}
			}
			$ratio = empty( $first->is_main ) ? wp_easycart_product_photo_scan::page_frame( (int) $first->product_id ) : 0;
			$keep  = array( $first );
			foreach ( $rows as $row ) {
				if ( $row === $first ) {
					continue;
				}
				$own = empty( $row->is_main ) ? wp_easycart_product_photo_scan::page_frame( (int) $row->product_id ) : 0;
				if ( ( $ratio <= 0 && $own <= 0 ) || ( $ratio > 0 && $own > 0 && abs( log( $own / $ratio ) ) < 0.01 ) ) {
					$keep[] = $row;
				}
			}
			return array(
				'first' => $first,
				'rows'  => $keep,
				'ratio' => $ratio,
			);
		}

		/**
		 * Whether a service manages the product's photos ( Square, a fulfillment partner: the product lock ).
		 *
		 * @param int $product_id Product.
		 * @return bool
		 */
		public static function locked( $product_id ) {
			return class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( (int) $product_id, 'images' );
		}

		/**
		 * What a fix would do, before it runs ( D4: the products it reaches, those it can't, and the photo after ).
		 *
		 * @param string $fix       Fix.
		 * @param string $photo_key Photo.
		 * @param array  $args      problem ( the one the fix was asked for: frame_target() ).
		 * @return array|WP_Error fix, photo ( words ), after ( words ), products ( id, title, locked ), locked_text.
		 */
		public static function preview( $fix, $photo_key, $args = array() ) {
			global $wpdb;
			$rows = wp_easycart_product_photo_scan::rows_of_photo( $photo_key );
			if ( ! $rows ) {
				return new WP_Error( 'wp_easycart_photo_gone', __( 'That photo is no longer on any product. Check again to see the store as it is now.', 'wp-easycart' ) );
			}
			if ( ! self::can( $fix, $rows[0] ) ) {
				return new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			$ratio = 0;
			if ( 'frame' === $fix ) {
				/* the products this copy fits: a main photo's to the cards, the others' to their product page's frame */
				$target = self::frame_target( $rows, isset( $args['problem'] ) ? sanitize_key( (string) $args['problem'] ) : '' );
				$rows   = $target['rows'];
				$ratio  = (float) $target['ratio'];
			}
			$ids      = array_values( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ) ) );
			$titles   = $wpdb->get_results( 'SELECT product_id, title, model_number, use_optionitem_images, product_images, image1, image2, image3, image4, image5 FROM ec_product WHERE product_id IN ( ' . implode( ',', $ids ) . ' )', OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- a list of integers.
			$products = array();
			$locked   = '';
			foreach ( $ids as $id ) {
				$is_locked  = self::changes_products( $fix ) && self::locked( $id );
				$found      = isset( $titles[ $id ] ) ? $titles[ $id ] : null;
				$products[] = array(
					'id'     => $id,
					'title'  => $found ? wp_strip_all_tags( (string) $found->title ) : '#' . $id,
					'sku'    => $found ? (string) $found->model_number : '',
					'thumb'  => $found && class_exists( 'wp_easycart_product_image' ) ? (string) wp_easycart_product_image::main_url( $found, 'thumbnail' ) : '',
					'locked' => $is_locked,
				);
				if ( $is_locked && '' === $locked ) {
					$locked = wp_easycart_product_lock::message( $id );
				}
			}
			$out = array(
				'fix'         => $fix,
				'photo'       => self::photo_words( $rows[0] ),
				'after'       => self::after_words( $fix, $rows[0], $ratio ),
				'now'         => self::now_card( $rows[0] ),
				'next'        => self::next_card( $fix, $rows[0], isset( $products[0] ) ? $products[0]['title'] : '', $ratio ),
				'products'    => $products,
				'locked_text' => $locked,
			);
			if ( 'frame' === $fix ) {
				/* each fit drawn small, the one offered first first ( D7 ), and the photo to set its focus point on */
				$out['options'] = wp_easycart_product_photo_framing::previews( $rows[0], '', $ratio );
				$src            = wp_get_attachment_image_src( (int) $rows[0]->attachment_id, 'medium_large' );
				$out['focus']   = array_merge( wp_easycart_product_photo_framing::focus_of( (int) $rows[0]->attachment_id ), array( 'image' => $src ? (string) $src[0] : '' ) );
			}
			return $out;
		}

		/**
		 * Whether a fix changes the products' pictures ( the others change only the media library photo ).
		 *
		 * @param string $fix Fix.
		 * @return bool
		 */
		public static function changes_products( $fix ) {
			return in_array( $fix, array( 'use_bigger', 'move_in', 'web_copy', 'remove', 'frame' ), true );
		}

		/**
		 * What the products show after a fix, in words.
		 *
		 * @param string $fix   Fix.
		 * @param object $row   A registry row.
		 * @param float  $ratio frame: the shape it fits ( 0 = the cards' ).
		 * @return string
		 */
		private static function after_words( $fix, $row, $ratio = 0 ) {
			switch ( $fix ) {
				case 'use_bigger':
					/* translators: 1: width, 2: height */
					return sprintf( __( 'The original photo, %1$d × %2$d. The store picks the right copy of it for each place.', 'wp-easycart' ), (int) $row->width, (int) $row->height );
				case 'rebuild':
					return __( 'The same photo, with the smaller copies WordPress makes for every photo. Nothing on the products changes.', 'wp-easycart' );
				case 'move_in':
					return __( 'A copy in your media library, with smaller copies for each place. The old file stays where it is.', 'wp-easycart' );
				case 'web_copy':
					/* translators: %d: pixels */
					return sprintf( __( 'A web copy at most %d pixels on its long side. The original stays in your media library.', 'wp-easycart' ), self::WEB_LONG );
				case 'alt_from_name':
					return __( 'The product’s name as the photo’s alt text.', 'wp-easycart' );
				case 'remove':
					return __( 'No photo in its place. The product keeps its other photos.', 'wp-easycart' );
				case 'frame':
					if ( $ratio > 0 ) {
						/* translators: %s: a shape, such as square */
						return sprintf( __( 'A copy in its main photo’s shape ( %s ), so it fills the product page’s photo frame with no bars. The original stays in your media library.', 'wp-easycart' ), wp_easycart_product_photo_display::ratio_words( $ratio ) );
					}
					/* translators: %s: a shape, such as square */
					return sprintf( __( 'A copy in your cards’ shape ( %s ). The original stays in your media library.', 'wp-easycart' ), wp_easycart_product_photo_display::ratio_words( wp_easycart_product_photo_display::target_ratio() ) );
			}
			return '';
		}

		/**
		 * The photo as it is now, for a fix's preview: a small copy, its name and its facts as chips.
		 *
		 * @param object $row A registry row.
		 * @return array thumb, name, chips ( text, tone ok | warn | bad | quiet, icon ).
		 */
		private static function now_card( $row ) {
			$chips = array();
			$bytes = (int) $row->bytes > 0 ? size_format( (int) $row->bytes, (int) $row->bytes < MB_IN_BYTES ? 0 : 1 ) : '';
			if ( ! empty( $row->missing ) ) {
				$chips[] = self::chip( __( 'The file is gone', 'wp-easycart' ), 'bad', 'x' );
			}
			if ( 'address' === $row->source ) {
				$host = (string) preg_replace( '/^www\./', '', (string) wp_parse_url( (string) $row->url, PHP_URL_HOST ) );
				/* translators: %s: a website, such as example.com */
				$chips[] = self::chip( '' !== $host ? sprintf( __( 'On %s', 'wp-easycart' ), $host ) : __( 'Another site', 'wp-easycart' ), 'warn', 'external' );
			} elseif ( 'folder' === $row->source ) {
				$chips[] = self::chip( __( 'Old WP EasyCart folder', 'wp-easycart' ), 'warn', 'box' );
			}
			$name   = wp_basename( (string) wp_parse_url( (string) $row->url, PHP_URL_PATH ) );
			$width  = (int) $row->width;
			$height = (int) $row->height;
			/* a product that shows one of WordPress's smaller copies: that copy's size, not the original's */
			if ( 'media' === $row->source && preg_match( '/-(\d+)x(\d+)\.[a-z0-9]+$/i', $name, $copy ) && (int) $copy[1] < $width ) {
				$width  = (int) $copy[1];
				$height = (int) $copy[2];
			}
			if ( $width > 0 ) {
				$rules   = wp_easycart_product_photo_scan::rules();
				$long    = max( $width, $height );
				$chips[] = self::chip( number_format_i18n( $width ) . ' × ' . number_format_i18n( $height ), $long < (int) $rules['too_small'] ? 'warn' : 'quiet', 'image' );
			}
			if ( '' !== $bytes ) {
				$chips[] = self::chip( $bytes, (int) $row->bytes > 2 * MB_IN_BYTES ? 'warn' : 'quiet', 'download' );
			}
			if ( 'media' !== $row->source || ( (int) $row->copies < 1 && empty( $row->missing ) ) ) {
				/* translators: %s: file size */
				$chips[] = self::chip( '' !== $bytes ? sprintf( __( 'Every page loads all %s', 'wp-easycart' ), $bytes ) : __( 'No smaller copies', 'wp-easycart' ), 'warn', 'layers' );
			}
			if ( ( false !== strpos( ',' . $row->problems . ',', ',odd_shape,' ) || false !== strpos( ',' . $row->problems . ',', ',gallery_shape,' ) ) && (int) $row->width > 0 && class_exists( 'wp_easycart_product_photo_display' ) ) {
				$chips[] = self::chip( wp_easycart_product_photo_display::ratio_words( (int) $row->height / (int) $row->width ), 'warn', 'grid' );
			}
			if ( false !== strpos( ',' . $row->problems . ',', ',no_alt,' ) ) {
				$chips[] = self::chip( __( 'No alt text', 'wp-easycart' ), 'warn', 'type' );
			}
			return array(
				'thumb' => self::thumb_of( $row ),
				'name'  => $name,
				'chips' => $chips,
			);
		}

		/**
		 * The photo as a fix leaves it, for its preview.
		 *
		 * @param string $fix   Fix.
		 * @param object $row   A registry row.
		 * @param string $title The product's name ( alt text from the name ).
		 * @param float  $ratio frame: the shape it fits ( 0 = the cards' ).
		 * @return array thumb, name, chips.
		 */
		private static function next_card( $fix, $row, $title, $ratio = 0 ) {
			$chips = array();
			switch ( $fix ) {
				case 'move_in':
					$chips[] = self::chip( __( 'In your media library', 'wp-easycart' ), 'ok', 'check' );
					$chips[] = self::chip( __( 'A small copy for each place', 'wp-easycart' ), 'ok', 'layers' );
					$chips[] = self::chip( __( 'Faster store cards', 'wp-easycart' ), 'ok', 'zap' );
					break;
				case 'web_copy':
					/* translators: %s: pixels */
					$chips[] = self::chip( sprintf( __( 'At most %s px', 'wp-easycart' ), number_format_i18n( self::WEB_LONG ) ), 'ok', 'image' );
					$chips[] = self::chip( __( 'Same look, far lighter', 'wp-easycart' ), 'ok', 'zap' );
					$chips[] = self::chip( __( 'The original is kept', 'wp-easycart' ), 'quiet', 'check' );
					break;
				case 'use_bigger':
					$chips[] = self::chip( number_format_i18n( (int) $row->width ) . ' × ' . number_format_i18n( (int) $row->height ), 'ok', 'image' );
					$chips[] = self::chip( __( 'Sharp on the product page', 'wp-easycart' ), 'ok', 'check' );
					break;
				case 'rebuild':
					$chips[] = self::chip( __( 'A small copy for each place', 'wp-easycart' ), 'ok', 'layers' );
					$chips[] = self::chip( __( 'The same photo', 'wp-easycart' ), 'quiet', 'check' );
					break;
				case 'alt_from_name':
					$chips[] = self::chip( '' !== $title ? '“' . $title . '”' : __( 'The product’s name', 'wp-easycart' ), 'ok', 'type' );
					break;
				case 'remove':
					$chips[] = self::chip( __( 'Taken off the product', 'wp-easycart' ), 'ok', 'check' );
					$chips[] = self::chip( __( 'Its other photos stay', 'wp-easycart' ), 'quiet', 'image' );
					break;
				case 'frame':
					$chips[] = self::chip( wp_easycart_product_photo_display::ratio_words( $ratio > 0 ? $ratio : wp_easycart_product_photo_display::target_ratio() ), 'ok', 'grid' );
					if ( $ratio > 0 ) {
						$chips[] = self::chip( __( 'No bars on the product page', 'wp-easycart' ), 'ok', 'check' );
					}
					$chips[] = self::chip( __( 'The original is kept', 'wp-easycart' ), 'quiet', 'check' );
					break;
			}
			return array(
				'thumb' => 'remove' === $fix ? '' : self::thumb_of( $row ),
				'name'  => '',
				'chips' => $chips,
			);
		}

		/**
		 * A chip.
		 *
		 * @param string $text Words.
		 * @param string $tone ok | warn | bad | quiet.
		 * @param string $icon Icon name.
		 * @return array
		 */
		private static function chip( $text, $tone, $icon ) {
			return array(
				'text' => (string) $text,
				'tone' => (string) $tone,
				'icon' => (string) $icon,
			);
		}

		/**
		 * A small copy of a registry row's photo to show it with.
		 *
		 * @param object $row A registry row.
		 * @return string
		 */
		public static function thumb_of( $row ) {
			if ( ! empty( $row->missing ) ) {
				return '';
			}
			if ( 'media' === $row->source && (int) $row->attachment_id > 0 ) {
				$src = wp_get_attachment_image_src( (int) $row->attachment_id, 'medium' );
				return is_array( $src ) ? (string) $src[0] : '';
			}
			return (string) $row->url;
		}

		/**
		 * Fix every photo with a problem, within a time budget ( the tab and WP-CLI call it again until nothing is left ).
		 *
		 * Photos a fix could not help keep their problem ( stuck ). The caller hands them back as $skip on its next call, so a run never
		 * tries one twice and goes on to the photos after it: a photo from another site that does not answer takes the whole budget ( up
		 * to a minute ), and before 6.0.9 every call tried it first again, so Fix all said "Fixed 0 photos" and never reached the rest.
		 *
		 * @param string   $problem    Problem.
		 * @param int      $budget     Seconds.
		 * @param int      $product_id Only this product's photos, changed on it alone ( Diagnostics' product filter; 0 = every product ).
		 * @param string[] $skip       Photo keys this run already tried and could not fix ( 6.0.9 ).
		 * @return array fixed, failed ( photo_key => message, this call's ), tried ( photos this call tried ), stuck ( keys of those that
		 *               still have the problem: failed, or fixed and still not right ), left ( photos with the problem not tried yet ),
		 *               card_before, card_after ( bytes the store cards loaded for the photos fixed, and load now ).
		 */
		public static function run_all( $problem, $budget = 8, $product_id = 0, $skip = array() ) {
			$fix    = self::fix_for( $problem );
			$out    = array(
				'fixed'       => 0,
				'failed'      => array(),
				'tried'       => 0,
				'stuck'       => array(),
				'left'        => 0,
				'card_before' => 0,
				'card_after'  => 0,
			);
			$until  = microtime( true ) + max( 1, (int) $budget );
			$tried  = array();
			$now    = array();
			$offset = 0;
			foreach ( (array) $skip as $key ) {
				if ( wp_easycart_product_photo_scan::is_photo_key( $key ) ) {
					$tried[ (string) $key ] = true;
				}
			}
			if ( 'frame' === $fix ) {
				/* fitting every photo at once is WP EasyCart PRO's Make the grid even; one at a time here */
				$out['left'] = wp_easycart_product_photo_scan::count_with( $problem, $product_id );
				return $out;
			}
			while ( '' !== $fix && microtime( true ) < $until ) {
				$photos = wp_easycart_product_photo_scan::photos_with( $problem, 10, $offset, $product_id );
				if ( ! $photos ) {
					break;
				}
				/* photos on this page that keep the problem ( tried before, or a fix could not help ): the next page starts after them */
				$stay = 0;
				foreach ( $photos as $photo ) {
					if ( isset( $tried[ $photo->photo_key ] ) ) {
						++$stay;
						continue;
					}
					$tried[ $photo->photo_key ] = true;
					$now[]                      = $photo->photo_key;
					++$out['tried'];
					if ( ! self::can( $fix, $photo ) ) {
						$out['failed'][ $photo->photo_key ] = __( 'This photo needs a look by hand.', 'wp-easycart' );
						++$stay;
						continue;
					}
					$was    = class_exists( 'wp_easycart_product_photo_check' ) ? wp_easycart_product_photo_check::loads( (array) $photo ) : null;
					$result = self::run( $fix, $photo->photo_key, (int) $product_id );
					if ( is_wp_error( $result ) ) {
						$out['failed'][ $photo->photo_key ] = $result->get_error_message();
						++$stay;
					} else {
						++$out['fixed'];
						/* what the store cards load now, for the run's words ( a new photo, or the same one with its copies ) */
						$now_id = (int) $result['attachment_id'] > 0 ? (int) $result['attachment_id'] : ( 'rebuild' === $fix ? (int) $photo->attachment_id : 0 );
						if ( $was && $now_id && $was['card'] > 0 ) {
							$now = wp_easycart_product_photo_check::loads(
								array(
									'source'        => 'media',
									'attachment_id' => $now_id,
									'bytes'         => 0,
									'missing'       => 0,
								)
							);
							if ( $now['card'] > 0 ) {
								$out['card_before'] += $was['card'];
								$out['card_after']  += $now['card'];
							}
						}
					}
					if ( microtime( true ) > $until ) {
						break;
					}
				}
				$offset += $stay;
			}
			$out['stuck'] = wp_easycart_product_photo_scan::keys_with( $problem, $now, $product_id );
			$out['left']  = wp_easycart_product_photo_scan::count_with( $problem, $product_id, array_keys( $tried ) );
			return $out;
		}

		/**
		 * Point every row showing a photo at another one: a gallery's media id token becomes $id ( or goes when $id is 0 ), an address
		 * becomes $url ( or goes ). Each row's picture columns before and after are noted for Undo.
		 *
		 * @param object[] $rows  Registry rows of the photo.
		 * @param int      $id    New attachment ( 0 = none ).
		 * @param string   $url   Its address ( '' = take the photo off ).
		 * @param string   $fix   Fix code.
		 * @param string   $label History label.
		 * @return array|WP_Error
		 */
		private static function swap( $rows, $id, $url, $fix, $label ) {
			global $wpdb;
			$kept     = array(
				'product' => array(),
				'set'     => array(),
			);
			$after    = $kept;
			$products = array();
			$by_owner = array();
			$skipped  = array();
			foreach ( $rows as $row ) {
				if ( self::locked( (int) $row->product_id ) ) {
					$skipped[ (int) $row->product_id ] = true;
					continue;
				}
				$by_owner[ $row->owner . ':' . (int) $row->owner_id ][] = $row;
			}
			if ( ! $by_owner && $skipped ) {
				return new WP_Error( 'wp_easycart_photo_locked', wp_easycart_product_lock::message( (int) key( $skipped ) ) );
			}
			foreach ( $by_owner as $owner_key => $owned ) {
				list( $owner, $owner_id ) = explode( ':', $owner_key );
				$table                    = 'set' === $owner ? 'ec_optionitemimage' : 'ec_product';
				$column                   = 'set' === $owner ? 'optionitemimage_id' : 'product_id';
				$now                      = $wpdb->get_row( $wpdb->prepare( 'SELECT product_images, image1, image2, image3, image4, image5 FROM ' . $table . ' WHERE ' . $column . ' = %d', (int) $owner_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table and column come from the two above.
				if ( ! $now ) {
					continue;
				}
				$new = self::replaced( $now, $owned, $id, $url );
				if ( $new === $now ) {
					continue;
				}
				$wpdb->update( $table, $new, array( $column => (int) $owner_id ) );
				$kept[ $owner ][ (int) $owner_id ]       = $now;
				$after[ $owner ][ (int) $owner_id ]      = $new;
				$products[ (int) $owned[0]->product_id ] = true;
			}
			if ( ! $products ) {
				if ( $skipped ) {
					/* the products it could change already show what the fix makes; the rest are managed by a service */
					return new WP_Error( 'wp_easycart_photo_locked', wp_easycart_product_lock::message( (int) key( $skipped ) ) );
				}
				return new WP_Error( 'wp_easycart_photo_changed', __( 'The products show other photos now. Check again to see the store as it is now.', 'wp-easycart' ) );
			}
			foreach ( array_keys( $products ) as $product_id ) {
				if ( class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'updated' ) ) {
					wp_easycart_product_writer::updated( (int) $product_id );
				}
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			self::note(
				array(
					'key'      => 'photo:' . $fix . ':' . $rows[0]->photo_key,
					'label'    => $label,
					'old'      => $kept,
					'new'      => $after,
					'old_text' => self::photo_words( $rows[0] ),
					'new_text' => $url ? wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) : __( 'No photo', 'wp-easycart' ),
				)
			);
			return array(
				/* translators: %d: products */
				'done'          => sprintf( _n( 'Fixed on %d product.', 'Fixed on %d products.', count( $products ), 'wp-easycart' ), count( $products ) ),
				'products'      => array_keys( $products ),
				'attachment_id' => (int) $id,
			);
		}

		/**
		 * A row's picture columns with the photo's references replaced.
		 *
		 * @param array    $now   product_images, image1 to image5.
		 * @param object[] $owned The photo's registry rows for this owner.
		 * @param int      $id    New attachment ( 0 = take it off ).
		 * @param string   $url   New address ( '' = take it off ).
		 * @return array
		 */
		private static function replaced( $now, $owned, $id, $url ) {
			$new    = $now;
			$values = array();
			foreach ( $owned as $row ) {
				$values[ (string) $row->field ][] = (string) $row->value;
			}
			if ( isset( $values['gallery'] ) && '' !== trim( (string) $now['product_images'] ) ) {
				$tokens = array_map( 'trim', explode( ',', (string) $now['product_images'] ) );
				$out    = array();
				foreach ( $tokens as $token ) {
					if ( in_array( $token, $values['gallery'], true ) ) {
						if ( $id > 0 ) {
							$out[] = (string) $id;
						} elseif ( '' !== $url ) {
							$out[] = 'image:' . $url;
						}
						continue;
					}
					$out[] = $token;
				}
				$new['product_images'] = implode( ',', array_values( array_unique( $out ) ) );
			}
			for ( $slot = 1; $slot <= 5; $slot++ ) {
				$column = 'image' . $slot;
				if ( isset( $values[ $column ] ) && in_array( trim( (string) $now[ $column ] ), $values[ $column ], true ) ) {
					$new[ $column ] = $url;
				}
			}
			return $new;
		}

		/**
		 * Ask WordPress for the photo's smaller copies.
		 *
		 * @param int      $id   Attachment.
		 * @param object[] $rows Registry rows.
		 * @return array|WP_Error
		 */
		private static function rebuild( $id, $rows ) {
			$meta = self::make_copies( $id );
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}
			self::note(
				array(
					'kind'     => 'note',
					'key'      => 'photo:rebuild:' . $rows[0]->photo_key,
					'label'    => __( 'Product photo: smaller copies made', 'wp-easycart' ),
					'old'      => 0,
					'new'      => count( $meta['sizes'] ),
					'old_text' => self::photo_words( $rows[0] ),
					/* translators: %d: copies */
					'new_text' => sprintf( _n( '%d copy', '%d copies', count( $meta['sizes'] ), 'wp-easycart' ), count( $meta['sizes'] ) ),
				)
			);
			return array(
				/* translators: %d: copies */
				'done'          => sprintf( _n( 'WordPress made %d smaller copy.', 'WordPress made %d smaller copies.', count( $meta['sizes'] ), 'wp-easycart' ), count( $meta['sizes'] ) ),
				'products'      => array_values( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ) ) ),
				'attachment_id' => 0,
			);
		}

		/**
		 * Ask WordPress for a photo's smaller copies ( the same photo: nothing on any product changes ).
		 *
		 * @param int $id Attachment.
		 * @return array|WP_Error The photo's metadata with its sizes.
		 */
		public static function make_copies( $id ) {
			if ( ! function_exists( 'wp_update_image_subsizes' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$file = get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) ) {
				return new WP_Error( 'wp_easycart_photo_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			$mime = (string) get_post_mime_type( $id );
			if ( ! self::editor_ready( $mime ) ) {
				/* translators: %s: file type, such as image/webp */
				return new WP_Error( 'wp_easycart_photo_editor', sprintf( __( 'This server\'s image editor can\'t read %s files, so WordPress can\'t make smaller copies. Ask the host to turn on WebP / AVIF support in GD or Imagick, or add the photo as a JPEG.', 'wp-easycart' ), $mime ) );
			}
			$meta = wp_get_attachment_metadata( $id );
			if ( ! is_array( $meta ) || empty( $meta['width'] ) ) {
				$meta = wp_generate_attachment_metadata( $id, $file );
				if ( is_array( $meta ) ) {
					wp_update_attachment_metadata( $id, $meta );
				}
			} else {
				$meta = wp_update_image_subsizes( $id );
			}
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}
			$meta = wp_get_attachment_metadata( $id );
			if ( empty( $meta['sizes'] ) ) {
				return new WP_Error( 'wp_easycart_photo_sizes', __( 'WordPress made no smaller copies: the server may lack the memory for a photo this large. Use Make a web copy, or add a smaller version ( 2000 pixels on its long side is plenty ).', 'wp-easycart' ) );
			}
			if ( class_exists( 'wp_easycart_product_photos' ) ) {
				wp_easycart_product_photos::forget();
			}
			return $meta;
		}

		/**
		 * Copy an old wp-easycart-data file, or another site's photo, into the media library and point the products at it.
		 *
		 * @param object   $first A registry row.
		 * @param object[] $rows  Registry rows.
		 * @return array|WP_Error
		 */
		private static function move_in( $first, $rows ) {
			$id = self::copy_in( $first, self::product_title( (int) $first->product_id ), (int) $first->product_id );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			return self::swap( $rows, (int) $id, (string) wp_get_attachment_url( (int) $id ), 'move_in', __( 'Product photo moved into the media library', 'wp-easycart' ) );
		}

		/**
		 * An old wp-easycart-data file, or another site's photo, as a media library photo, with the product's name as its alt text when it
		 * has none ( nothing on any product changes: the product editor puts it in place before the product is saved, a fix swaps it ).
		 *
		 * @param object $row        source ( folder | address ), url, value, field ( a registry row or one like it ).
		 * @param string $title      The product's name.
		 * @param int    $product_id Product ( its page is the photo's parent ).
		 * @return int|WP_Error
		 */
		public static function copy_in( $row, $title, $product_id ) {
			if ( 'folder' === $row->source ) {
				$id = self::sideload_folder_file( $row, $title, (int) $product_id );
			} elseif ( 'address' === $row->source && class_exists( 'wp_easycart_product_writer' ) ) {
				$id = wp_easycart_product_writer::attachment( (string) $row->url, (int) $product_id, $title );
			} else {
				$id = new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			if ( ! $id ) {
				return new WP_Error( 'wp_easycart_photo_copy', __( 'The photo could not be copied: the other site did not send it.', 'wp-easycart' ) );
			}
			self::alt_if_none( (int) $id, $title );
			update_post_meta( (int) $id, '_wp_easycart_photo_moved_in', time() );
			return (int) $id;
		}

		/**
		 * An old wp-easycart-data/products/picsN file as a media library photo ( once: the same file again answers the same photo ).
		 *
		 * @param object $row        Registry row ( url = the file's address ).
		 * @param string $title      The product's name.
		 * @param int    $product_id Product.
		 * @return int|WP_Error
		 */
		private static function sideload_folder_file( $row, $title, $product_id ) {
			global $wpdb;
			$url   = (string) $row->url;
			$known = (int) $wpdb->get_var( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_easycart_source_url' AND pm.meta_value = %s AND p.post_type = 'attachment' ORDER BY pm.post_id ASC LIMIT 1", $url ) );
			if ( $known ) {
				return $known;
			}
			$path = self::folder_path( $row );
			if ( '' === $path || ! is_file( $path ) ) {
				return new WP_Error( 'wp_easycart_photo_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			if ( ! function_exists( 'media_handle_sideload' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$tmp = wp_tempnam( wp_basename( $path ) );
			if ( ! $tmp || ! copy( $path, $tmp ) ) {
				return new WP_Error( 'wp_easycart_photo_copy', __( 'The photo could not be copied: the uploads folder may not be writable.', 'wp-easycart' ) );
			}
			$post_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			$id      = media_handle_sideload(
				array(
					'name'     => wp_basename( $path ),
					'tmp_name' => $tmp,
				),
				$post_id,
				$title
			);
			if ( is_wp_error( $id ) ) {
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				return $id;
			}
			update_post_meta( (int) $id, '_wp_easycart_source_url', $url );
			return (int) $id;
		}

		/**
		 * A folder row's file on the server.
		 *
		 * @param object $row Registry row.
		 * @return string
		 */
		private static function folder_path( $row ) {
			if ( ! defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ) {
				return '';
			}
			$value = 0 === strpos( (string) $row->value, 'image:' ) ? substr( (string) $row->value, 6 ) : (string) $row->value;
			if ( preg_match( '~/wp-easycart-data/products/pics([1-5])/([^/?#]+)~', (string) $row->url, $match ) ) {
				return EC_PLUGIN_DATA_DIRECTORY . '/products/pics' . $match[1] . '/' . sanitize_file_name( rawurldecode( $match[2] ) );
			}
			$slot = preg_match( '/^image([1-5])$/', (string) $row->field, $m ) ? (int) $m[1] : 1;
			return EC_PLUGIN_DATA_DIRECTORY . '/products/pics' . $slot . '/' . sanitize_file_name( wp_basename( str_replace( '\\', '/', $value ) ) );
		}

		/**
		 * A copy in the store's shape on every product that shows the photo ( or, for a photo that is not a main photo, its product page's
		 * frame ).
		 *
		 * @param object   $first A registry row.
		 * @param object[] $rows  Registry rows.
		 * @param string   $fit   extend | crop | trim | blur | backdrop ( '' = the one offered first ).
		 * @param float    $ratio The shape to fit ( height / width; 0 = the cards' ).
		 * @return array|WP_Error
		 */
		private static function frame( $first, $rows, $fit, $ratio = 0 ) {
			$options = wp_easycart_product_photo_framing::options( $first, $ratio );
			$fits    = wp_list_pluck( $options, 'fit' );
			if ( '' === $fit ) {
				$fit = (string) $fits[0];
			}
			if ( ! in_array( $fit, $fits, true ) ) {
				return new WP_Error( 'wp_easycart_photo_fix', __( 'That fix does not apply to this photo.', 'wp-easycart' ) );
			}
			$label = wp_list_pluck( $options, 'label', 'fit' );
			$new   = wp_easycart_product_photo_framing::make( $first, $fit, $ratio );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			if ( $ratio > 0 ) {
				/* translators: 1: a shape, such as square, 2: how, such as Extend the background */
				$words = sprintf( __( 'Product photo fitted to its main photo’s shape, %1$s ( %2$s )', 'wp-easycart' ), wp_easycart_product_photo_display::ratio_words( $ratio ), $label[ $fit ] );
			} else {
				/* translators: 1: a shape, such as square, 2: how, such as Extend the background */
				$words = sprintf( __( 'Product photo fitted to %1$s ( %2$s )', 'wp-easycart' ), wp_easycart_product_photo_display::ratio_words( wp_easycart_product_photo_display::target_ratio() ), $label[ $fit ] );
			}
			return self::swap( $rows, (int) $new, (string) wp_get_attachment_url( (int) $new ), 'frame', $words );
		}

		/**
		 * A smaller copy of a large photo as a photo of its own ( at most WEB_LONG on its long side; a PNG without see-through parts
		 * becomes a JPEG ), in the products' place. The original stays.
		 *
		 * @param object   $first A registry row.
		 * @param object[] $rows  Registry rows.
		 * @return array|WP_Error
		 */
		private static function web_copy( $first, $rows ) {
			$new = self::lighter_copy( (int) $first->attachment_id );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			return self::swap( $rows, (int) $new, (string) wp_get_attachment_url( $new ), 'web_copy', __( 'Product photo: a web copy in place of a large file', 'wp-easycart' ) );
		}

		/**
		 * A web copy of a large photo as a media library photo of its own, its alt text copied ( nothing on any product changes ).
		 *
		 * @param int $id The large photo.
		 * @return int|WP_Error The copy.
		 */
		public static function lighter_copy( $id ) {
			$id   = (int) $id;
			$path = function_exists( 'wp_get_original_image_path' ) ? (string) wp_get_original_image_path( $id ) : '';
			if ( '' === $path || ! is_file( $path ) ) {
				$path = (string) get_attached_file( $id );
			}
			if ( '' === $path || ! is_file( $path ) ) {
				return new WP_Error( 'wp_easycart_photo_file', __( 'The photo\'s file is missing from the server.', 'wp-easycart' ) );
			}
			$editor = wp_get_image_editor( $path );
			if ( is_wp_error( $editor ) ) {
				return $editor;
			}
			$size = $editor->get_size();
			$long = max( (int) $size['width'], (int) $size['height'] );
			if ( $long > self::WEB_LONG ) {
				$resized = $editor->resize( self::WEB_LONG, self::WEB_LONG, false );
				if ( is_wp_error( $resized ) ) {
					return $resized;
				}
			}
			$mime = (string) get_post_mime_type( $id );
			$to   = $mime;
			if ( 'image/png' === $mime && ! self::see_through( $path ) ) {
				$to = 'image/jpeg'; /* a photo saved as PNG; one with see-through parts stays a PNG ( D13: other conversions are WordPress's and performance plugins' ) */
			}
			$editor->set_quality( self::WEB_QUALITY );
			$ext   = array(
				'image/jpeg' => 'jpg',
				'image/webp' => 'webp',
				'image/png'  => 'png',
				'image/avif' => 'avif',
			);
			$dir   = wp_upload_dir();
			$base  = preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', wp_basename( $path ) );
			$name  = wp_unique_filename( $dir['path'], $base . '-web.' . ( isset( $ext[ $to ] ) ? $ext[ $to ] : 'jpg' ) );
			$saved = $editor->save( trailingslashit( $dir['path'] ) . $name, $to );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$shown = (string) get_attached_file( $id );
			if ( (int) @filesize( $saved['path'] ) >= (int) @filesize( is_file( $shown ) ? $shown : $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- files on this server.
				wp_delete_file( $saved['path'] );
				return new WP_Error( 'wp_easycart_photo_web', __( 'A web copy would not be any lighter than this photo. Add a version saved for the web ( a JPEG about 2000 pixels on its long side ).', 'wp-easycart' ) );
			}
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$parent = (int) wp_get_post_parent_id( $id );
			$new    = wp_insert_attachment(
				array(
					'post_mime_type' => $saved['mime-type'],
					'post_title'     => get_the_title( $id ),
					'post_status'    => 'inherit',
				),
				$saved['path'],
				$parent,
				true
			);
			if ( is_wp_error( $new ) ) {
				wp_delete_file( $saved['path'] );
				return $new;
			}
			wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $saved['path'] ) );
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			if ( '' !== $alt ) {
				update_post_meta( $new, '_wp_attachment_image_alt', $alt );
			}
			update_post_meta( $new, '_wp_easycart_web_copy_of', $id );
			return (int) $new;
		}

		/**
		 * Whether a PNG has see-through parts ( read from a small copy ).
		 *
		 * @param string $path File.
		 * @return bool
		 */
		public static function see_through( $path ) {
			if ( ! function_exists( 'imagecreatefrompng' ) ) {
				return true;
			}
			$im = @imagecreatefrompng( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file GD can't read answers false.
			if ( ! $im ) {
				return true;
			}
			$w     = imagesx( $im );
			$h     = imagesy( $im );
			$found = false;
			if ( imageistruecolor( $im ) ) {
				$step = max( 1, (int) floor( max( $w, $h ) / 200 ) );
				for ( $y = 0; $y < $h && ! $found; $y += $step ) {
					for ( $x = 0; $x < $w; $x += $step ) {
						if ( ( ( imagecolorat( $im, $x, $y ) >> 24 ) & 127 ) > 0 ) {
							$found = true;
							break;
						}
					}
				}
			} else {
				$found = imagecolortransparent( $im ) >= 0;
			}
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $im );
			}
			return $found;
		}

		/**
		 * The product's name as the photo's alt text.
		 *
		 * @param object   $first A registry row.
		 * @param object[] $rows  Registry rows.
		 * @return array|WP_Error
		 */
		private static function alt_from_name( $first, $rows ) {
			$id    = (int) $first->attachment_id;
			$title = self::product_title( (int) $first->product_id );
			if ( '' === $title ) {
				return new WP_Error( 'wp_easycart_photo_alt', __( 'The product has no name to use.', 'wp-easycart' ) );
			}
			$old = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			if ( '' !== trim( $old ) ) {
				return new WP_Error( 'wp_easycart_photo_changed', __( 'The photo has alt text now. Check again to see the store as it is now.', 'wp-easycart' ) );
			}
			update_post_meta( $id, '_wp_attachment_image_alt', $title );
			self::note(
				array(
					'key'      => 'photo:alt:' . $id,
					'label'    => __( 'Product photo alt text', 'wp-easycart' ),
					'old'      => array( 'alt' => $old ),
					'new'      => array( 'alt' => $title ),
					'old_text' => __( 'None', 'wp-easycart' ),
					'new_text' => $title,
				)
			);
			return array(
				/* translators: %s: alt text */
				'done'          => sprintf( __( 'Alt text set to “%s”.', 'wp-easycart' ), $title ),
				'products'      => array_values( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ) ) ),
				'attachment_id' => 0,
			);
		}

		/**
		 * A new photo's alt text, when it has none.
		 *
		 * @param int    $id    Attachment.
		 * @param string $title Words.
		 */
		private static function alt_if_none( $id, $title ) {
			if ( '' !== $title && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', $title );
			}
		}

		/**
		 * A product's name.
		 *
		 * @param int $product_id Product.
		 * @return string
		 */
		private static function product_title( $product_id ) {
			global $wpdb;
			return trim( wp_strip_all_tags( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', (int) $product_id ) ) ) );
		}

		/**
		 * A photo in words for Recent changes ( its file name and size ).
		 *
		 * @param object $row Registry row.
		 * @return string
		 */
		public static function photo_words( $row ) {
			$name = wp_basename( (string) wp_parse_url( (string) $row->url, PHP_URL_PATH ) );
			if ( '' === $name ) {
				$name = wp_basename( (string) $row->value );
			}
			/* a product that shows one of WordPress's smaller copies: that copy's size, not the original's */
			if ( 'media' === $row->source && preg_match( '/-(\d+)x(\d+)\.[a-z0-9]+$/i', $name, $copy ) && (int) $copy[1] < (int) $row->width ) {
				/* translators: 1: file name, 2: width, 3: height */
				return sprintf( __( '%1$s ( %2$d × %3$d )', 'wp-easycart' ), $name, (int) $copy[1], (int) $copy[2] );
			}
			if ( (int) $row->width > 0 ) {
				/* translators: 1: file name, 2: width, 3: height */
				return sprintf( __( '%1$s ( %2$d × %3$d )', 'wp-easycart' ), $name, (int) $row->width, (int) $row->height );
			}
			return $name;
		}

		/**
		 * Note a history row ( the history class loaded where it is not: WP-CLI, the storefront ).
		 *
		 * @param array $row Row.
		 */
		private static function note( $row ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
				wp_easycart_settings_history_load();
			}
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array_merge(
						array(
							'kind' => self::KIND,
							'page' => 'product-photos',
						),
						$row
					)
				);
			}
		}

		/**
		 * Commit the noted fixes as one batch.
		 *
		 * @param string $source Where ( product-photos, cli ).
		 * @return string Batch.
		 */
		public static function commit( $source = 'product-photos' ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
				wp_easycart_settings_history_load();
			}
			return class_exists( 'wp_easycart_settings_history' ) ? (string) wp_easycart_settings_history::commit( $source ) : '';
		}

		/**
		 * Undo a fix ( filter wp_easycart_settings_history_undo_product_photo ): each row back only while it still shows what the fix
		 * wrote; alt text back only while it is still the name the fix wrote. New photos stay in the media library.
		 *
		 * @param true|WP_Error $result So far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo( $result, $row ) {
			global $wpdb;
			$old = json_decode( (string) $row->old_value, true );
			$new = json_decode( (string) $row->new_value, true );
			$old = is_array( $old ) && array_key_exists( 'v', $old ) ? $old['v'] : null;
			$new = is_array( $new ) && array_key_exists( 'v', $new ) ? $new['v'] : null;
			if ( ! is_array( $old ) || ! is_array( $new ) ) {
				return new WP_Error( 'none', __( 'Nothing was kept to put back.', 'wp-easycart' ) );
			}
			if ( preg_match( '/^photo:focus:(\d+)$/', (string) $row->setting_key, $m ) ) {
				$id = (int) $m[1];
				if ( (string) get_post_meta( $id, wp_easycart_product_photo_display::FOCUS_META, true ) !== (string) $new['focus'] ) {
					return new WP_Error( 'changed', __( 'The photo\'s focus point was changed since.', 'wp-easycart' ) );
				}
				if ( '' === (string) $old['focus'] ) {
					delete_post_meta( $id, wp_easycart_product_photo_display::FOCUS_META );
				} else {
					update_post_meta( $id, wp_easycart_product_photo_display::FOCUS_META, (string) $old['focus'] );
				}
				return true;
			}
			if ( preg_match( '/^photo:alt:(\d+)$/', (string) $row->setting_key, $m ) ) {
				$id = (int) $m[1];
				if ( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) !== (string) $new['alt'] ) {
					return new WP_Error( 'changed', __( 'The photo\'s alt text was changed since.', 'wp-easycart' ) );
				}
				if ( '' === (string) $old['alt'] ) {
					delete_post_meta( $id, '_wp_attachment_image_alt' );
				} else {
					update_post_meta( $id, '_wp_attachment_image_alt', (string) $old['alt'] );
				}
				return true;
			}
			$back     = 0;
			$products = array();
			foreach ( array(
				'product' => array( 'ec_product', 'product_id' ),
				'set'     => array( 'ec_optionitemimage', 'optionitemimage_id' ),
			) as $part => $table ) {
				foreach ( isset( $old[ $part ] ) ? (array) $old[ $part ] : array() as $id => $values ) {
					$now = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, product_images, image1, image2, image3, image4, image5 FROM ' . $table[0] . ' WHERE ' . $table[1] . ' = %d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table and column come from the list above.
					if ( ! $now || ! isset( $new[ $part ][ $id ] ) ) {
						continue;
					}
					$product_id = (int) $now['product_id'];
					unset( $now['product_id'] );
					if ( array_map( 'strval', $now ) !== array_map( 'strval', (array) $new[ $part ][ $id ] ) ) {
						continue;
					}
					$wpdb->update( $table[0], array_map( 'strval', array_intersect_key( (array) $values, array_flip( self::COLUMNS ) ) ), array( $table[1] => (int) $id ) );
					++$back;
					$products[ $product_id ] = true;
				}
			}
			foreach ( array_keys( $products ) as $product_id ) {
				if ( class_exists( 'wp_easycart_product_writer' ) && method_exists( 'wp_easycart_product_writer', 'updated' ) ) {
					wp_easycart_product_writer::updated( (int) $product_id );
				}
				if ( wp_easycart_product_photo_scan::ready() ) {
					wp_easycart_product_photo_scan::scan_product( (int) $product_id, true );
				}
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			return $back ? true : new WP_Error( 'changed', __( 'The products show other photos now.', 'wp-easycart' ) );
		}
	}

endif;
