<?php
/**
 * WP EasyCart: how wide this store really shows its product photos ( 6.0.8, Matt's review of the photo checks ).
 *
 * The checks used to judge every photo against fixed numbers ( a 600px product page, 1200px to look sharp ), so an 800px photo was
 * called small on a store whose product page shows it 536px wide. Diagnostics › Product photos and the product editor now open one of
 * the store's product pages and its store page out of sight, in a frame as wide as a laptop screen ( admin/js/product-photo-measure-v2.js,
 * as Cart fit does ), read how wide the theme shows the main photo and a store card's photo, and keep it here. The checks read it:
 * a photo narrower than the box it fills is stretched ( Needs you ), one at least twice as wide is sharp on every screen, the ones
 * between look sharp on most screens.
 *
 * Measured again on its own after a theme change, a change to the product page's columns or its Elementor template, and every 30 days;
 * Diagnostics' Measure again any time. Until then the checks use 600px for the product page and 300px for cards.
 *
 * @package WP EasyCart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photo_sizes' ) ) :

	/**
	 * The store's measured photo sizes.
	 *
	 * @since 6.0.8
	 */
	final class wp_easycart_product_photo_sizes {

		/** Option: page, page_h, card, viewport, at, sig, url, product_id, fail, tried. */
		const OPTION = 'wp_easycart_product_photo_sizes';

		/** A measurement is taken again after 30 days. */
		const MAX_AGE = 2592000;

		/** A measurement that failed ( the page would not open in a frame, no photo on it ) is tried again after 6 hours. */
		const RETRY = 21600;

		/** The frame's width: a laptop screen ( Cart fit's too ). */
		const VIEWPORT = 1440;

		/** The product page's photo box until it is measured ( the details slot ). */
		const PAGE_DEFAULT = 600;

		/** A store card's photo until it is measured. */
		const CARD_DEFAULT = 300;

		/** A measured width outside these is not taken ( a hidden or broken layout ). */
		const MIN = 100;

		/** Largest width taken. */
		const MAX = 3000;

		/** A photo this many times its box's width looks sharp on every screen ( screens with twice the pixels ). */
		const SHARP = 2;

		/** This request's reading. */
		private static $kept = null;

		/**
		 * What was measured.
		 *
		 * @return array page ( px, 0 = not yet ), page_h, card ( px, 0 = not found ), viewport, at ( time ), sig, url, product_id,
		 *               fail ( '' | blocked | none ), tried ( the last try's time ).
		 */
		public static function get() {
			if ( null === self::$kept ) {
				$saved      = get_option( self::OPTION );
				self::$kept = wp_parse_args(
					is_array( $saved ) ? $saved : array(),
					array(
						'page'       => 0,
						'page_h'     => 0,
						'card'       => 0,
						'viewport'   => 0,
						'at'         => 0,
						'sig'        => '',
						'url'        => '',
						'product_id' => 0,
						'fail'       => '',
						'tried'      => 0,
					)
				);
			}
			return self::$kept;
		}

		/** Forget this request's reading ( tests, and after a save ). */
		public static function forget() {
			self::$kept = null;
		}

		/** Whether the product page has been measured. */
		public static function measured() {
			return (int) self::get()['page'] > 0;
		}

		/**
		 * How wide the product page shows its main photo, in CSS pixels: measured, else 600. Filter wp_easycart_product_photo_page_width.
		 *
		 * @return int
		 */
		public static function page_width() {
			$width = self::measured() ? (int) self::get()['page'] : self::PAGE_DEFAULT;
			/**
			 * How wide the product page shows its main photo, in CSS pixels.
			 *
			 * @since 6.0.8
			 *
			 * @param int  $width    Pixels.
			 * @param bool $measured Measured on the store ( false = the 600px default ).
			 */
			return max( 1, (int) apply_filters( 'wp_easycart_product_photo_page_width', $width, self::measured() ) );
		}

		/**
		 * How wide a store card shows its photo: measured, else 300. Filter wp_easycart_product_photo_card_width.
		 *
		 * @return int
		 */
		public static function card_width() {
			$card = (int) self::get()['card'];
			/**
			 * How wide a store card shows its photo, in CSS pixels.
			 *
			 * @since 6.0.8
			 *
			 * @param int  $width    Pixels.
			 * @param bool $measured Measured on the store.
			 */
			return max( 1, (int) apply_filters( 'wp_easycart_product_photo_card_width', $card > 0 ? $card : self::CARD_DEFAULT, $card > 0 ) );
		}

		/**
		 * What a new measurement is needed after: the theme, the product page's columns, its Elementor template.
		 *
		 * @return string
		 */
		public static function signature() {
			$parts = array(
				(string) get_option( 'stylesheet' ),
				(string) get_option( 'template' ),
				(string) get_option( 'ec_option_details_columns_desktop' ),
				(string) get_option( 'ec_option_details_columns_laptop' ),
				(string) get_option( 'ec_option_elementor_product_template' ),
			);
			/**
			 * What the product page photo's measurement depends on: a change measures it again.
			 *
			 * @since 6.0.8
			 *
			 * @param string[] $parts Parts.
			 */
			return md5( implode( '|', (array) apply_filters( 'wp_easycart_product_photo_sizes_signature', $parts ) ) );
		}

		/**
		 * Whether it should be measured now: never, the theme or the product page changed, or 30 days old; not again within 6 hours
		 * of a try that failed.
		 *
		 * @return bool
		 */
		public static function stale() {
			$saved = self::get();
			if ( (int) $saved['tried'] > 0 && '' !== (string) $saved['fail'] && time() - (int) $saved['tried'] < self::RETRY ) {
				return false;
			}
			if ( ! self::measured() ) {
				return true;
			}
			return (string) $saved['sig'] !== self::signature() || time() - (int) $saved['at'] > self::MAX_AGE;
		}

		/**
		 * Keep a measurement ( the frame's answer ): page / page_h / card widths in CSS pixels, viewport, url, product_id, fail.
		 * A width WP EasyCart doesn't take ( out of MIN–MAX ) is a failed try. Checks the registry's photos again when the product page
		 * width changed. Action wp_easycart_product_photo_sizes_measured.
		 *
		 * @param array $data The frame's answer.
		 * @return array changed ( the product page or card width moved ), saved ( get() ).
		 */
		public static function save( $data ) {
			$before = self::get();
			$page   = isset( $data['page'] ) ? (int) round( (float) $data['page'] ) : 0;
			$card   = isset( $data['card'] ) ? (int) round( (float) $data['card'] ) : 0;
			$fail   = isset( $data['fail'] ) ? sanitize_key( (string) $data['fail'] ) : '';
			$value  = $before;
			if ( $page >= self::MIN && $page <= self::MAX ) {
				$value['page']       = $page;
				$value['page_h']     = isset( $data['page_h'] ) ? max( 0, min( self::MAX * 3, (int) round( (float) $data['page_h'] ) ) ) : 0;
				$value['card']       = $card >= 40 && $card <= self::MAX ? $card : 0;
				$value['viewport']   = isset( $data['viewport'] ) ? max( 0, min( 10000, (int) $data['viewport'] ) ) : 0;
				$value['url']        = isset( $data['url'] ) ? esc_url_raw( (string) $data['url'] ) : '';
				$value['product_id'] = isset( $data['product_id'] ) ? absint( $data['product_id'] ) : 0;
				$value['at']         = time();
				$value['sig']        = self::signature();
				$value['fail']       = '';
			} else {
				$value['fail'] = '' !== $fail ? $fail : 'none';
			}
			$value['tried'] = time();
			update_option( self::OPTION, $value, false );
			self::forget();
			$changed = (int) $before['page'] !== (int) $value['page'] || (int) $before['card'] !== (int) $value['card'];
			if ( $changed && class_exists( 'wp_easycart_product_photo_scan' ) && wp_easycart_product_photo_scan::ready() && wp_easycart_product_photo_scan::state()['done'] ) {
				wp_easycart_product_photo_scan::recheck_sizes();
			}
			/**
			 * The store's photo sizes were measured.
			 *
			 * @since 6.0.8
			 *
			 * @param array $value  What is kept now.
			 * @param array $before What was kept.
			 */
			do_action( 'wp_easycart_product_photo_sizes_measured', $value, $before );
			return array(
				'changed' => $changed,
				'saved'   => self::get(),
			);
		}

		/**
		 * The frame's answer from a request ( the AJAX handlers of Diagnostics and the product editor ).
		 *
		 * @param array $post $_POST, unslashed.
		 * @return array
		 */
		public static function posted( $post ) {
			$out = array();
			foreach ( array( 'page', 'page_h', 'card', 'viewport', 'product_id' ) as $key ) {
				if ( isset( $post[ $key ] ) && is_numeric( $post[ $key ] ) ) {
					$out[ $key ] = (float) $post[ $key ];
				}
			}
			$out['fail'] = isset( $post['fail'] ) ? sanitize_key( (string) $post['fail'] ) : '';
			$out['url']  = isset( $post['url'] ) ? esc_url_raw( (string) $post['url'] ) : '';
			return $out;
		}

		/**
		 * How many times its box's width a photo is shown at ( 1 = exactly, under 1 = stretched ). The main photo fills the box's
		 * width; the product page shows the other photos in the main photo's frame ( ec-store.js's one frame ), so a taller one fills its
		 * height instead. A photo whose gallery's shape isn't known is taken as shown in a square.
		 *
		 * @param int   $width  Photo width.
		 * @param int   $height Photo height.
		 * @param bool  $main   It leads its gallery.
		 * @param float $lead   The leading photo's shape ( height / width ), 0 = not known.
		 * @param int   $box    The box's width ( 0 = page_width() ).
		 * @return float 0 for a photo with no size.
		 */
		public static function density( $width, $height, $main, $lead = 0, $box = 0 ) {
			$width  = (int) $width;
			$height = (int) $height;
			$box    = $box > 0 ? (int) $box : self::page_width();
			if ( $width <= 0 || $height <= 0 || $box <= 0 ) {
				return 0;
			}
			if ( $main ) {
				return $width / $box;
			}
			$lead = (float) $lead > 0 ? (float) $lead : 1;
			return max( $width / $box, $height / ( $box * $lead ) );
		}

		/**
		 * The width a photo needs to look sharp on every screen ( twice its box ).
		 *
		 * @return int
		 */
		public static function sharp_width() {
			return self::page_width() * self::SHARP;
		}

		/**
		 * The page the frame measures: a product of this store that's switched on, with a photo and a store page ( the one given when
		 * it can be ), and the store page ( for a card ). Filter wp_easycart_product_photo_sizes_target.
		 *
		 * @param int $product_id A product to measure on first ( the one being edited ).
		 * @return array url ( '' = nothing to measure ), stem ( the photo's file name without its size and extension ), product_id,
		 *               store ( the store page's address ).
		 */
		public static function target( $product_id = 0 ) {
			global $wpdb;
			$out  = array(
				'url'        => '',
				'stem'       => '',
				'product_id' => 0,
				'store'      => '',
			);
			$rows = array();
			if ( $product_id > 0 ) {
				$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d AND activate_in_store = 1 AND post_id > 0', (int) $product_id ) );
			}
			if ( ! $rows && class_exists( 'wp_easycart_product_photo_scan' ) && wp_easycart_product_photo_scan::ready() ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
				$rows = (array) $wpdb->get_results( 'SELECT e.* FROM ec_product e INNER JOIN ' . wp_easycart_product_photo_scan::TABLE . " r ON r.product_id = e.product_id AND r.is_main = 1 AND r.missing = 0 AND r.width > 0 WHERE e.activate_in_store = 1 AND e.post_id > 0 AND e.model_number NOT LIKE '#draft#%' ORDER BY r.width DESC, e.product_id LIMIT 5" );
			}
			if ( ! $rows ) {
				$rows = (array) $wpdb->get_results( "SELECT * FROM ec_product WHERE activate_in_store = 1 AND post_id > 0 AND ( image1 <> '' OR product_images <> '' ) AND model_number NOT LIKE '#draft#%' ORDER BY product_id LIMIT 5" );
			}
			foreach ( $rows as $row ) {
				$photo = class_exists( 'wp_easycart_product_image' ) ? (string) wp_easycart_product_image::main_url( $row, 'full' ) : (string) $row->image1;
				$post  = get_post( (int) $row->post_id );
				if ( '' === $photo || ! $post || 'publish' !== $post->post_status ) {
					continue;
				}
				$out['url']        = function_exists( 'wp_easycart_store_post_link' ) ? (string) wp_easycart_store_post_link( (int) $row->post_id ) : (string) get_permalink( (int) $row->post_id );
				$out['stem']       = self::stem( $photo );
				$out['product_id'] = (int) $row->product_id;
				break;
			}
			$store = (int) get_option( 'ec_option_storepage' );
			if ( $store > 0 && 'publish' === get_post_status( $store ) ) {
				$out['store'] = (string) get_permalink( $store );
			}
			/**
			 * The pages the photo sizes are measured on.
			 *
			 * @since 6.0.8
			 *
			 * @param array $out        url, stem, product_id, store.
			 * @param int   $product_id The product asked for first.
			 */
			return (array) apply_filters( 'wp_easycart_product_photo_sizes_target', $out, $product_id );
		}

		/**
		 * A photo's file name without its folder, extension, WordPress's -WxH and -scaled ( every copy of it starts with it ).
		 *
		 * @param string $url An address.
		 * @return string
		 */
		public static function stem( $url ) {
			$name = wp_basename( (string) preg_replace( '/[?#].*$/', '', (string) $url ) );
			$name = (string) preg_replace( '/\.[a-z0-9]+$/i', '', $name );
			$name = (string) preg_replace( '/-\d+x\d+$/', '', $name );
			return (string) preg_replace( '/-scaled$/', '', $name );
		}

		/**
		 * What the measuring script needs: whether to measure now, the pages, the frame's width.
		 *
		 * @param int  $product_id A product to measure on first.
		 * @param bool $always     The pages too when it isn't stale ( Diagnostics' Measure again ).
		 * @return array stale ( '1' | '0' ), url, stem, product_id, store, viewport. Values are text ( wp_localize_script() ).
		 */
		public static function config( $product_id = 0, $always = false ) {
			$stale  = self::stale();
			$target = $stale || $always ? self::target( $product_id ) : array(
				'url'        => '',
				'stem'       => '',
				'product_id' => 0,
				'store'      => '',
			);
			return array(
				'stale'      => $stale && '' !== $target['url'] ? '1' : '0',
				'url'        => (string) $target['url'],
				'stem'       => (string) $target['stem'],
				'product_id' => (string) (int) $target['product_id'],
				'store'      => (string) $target['store'],
				'viewport'   => (string) self::VIEWPORT,
			);
		}

		/**
		 * The measurement in words ( Diagnostics' line, the checks' ⓘ ).
		 *
		 * @return array page ( "536px wide" ), card, when ( "2 days ago" ), measured ( bool ), fail.
		 */
		public static function facts() {
			$saved = self::get();
			return array(
				'measured' => self::measured(),
				'page'     => self::page_width(),
				'card'     => self::card_width(),
				'sharp'    => self::sharp_width(),
				'when'     => (int) $saved['at'] > 0 ? human_time_diff( (int) $saved['at'], time() ) : '',
				'fail'     => (string) $saved['fail'],
				'url'      => (string) $saved['url'],
			);
		}
	}

endif;
