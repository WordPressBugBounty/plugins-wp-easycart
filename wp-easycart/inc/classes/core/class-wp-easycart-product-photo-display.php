<?php
/**
 * How store cards show product photos ( 6.0.8, the product photos plan's PR 3: https://claude.ai/artifact/Twzkads4hFx7JeNj3PUqGH ).
 *
 * The display layer changes no files and works the moment it's chosen. Card shape ( `ec_option_card_photo_shape`, 6.0.7's setting with
 * Automatic added ): auto ( the shape most of the store's main photos share, 6.1's WP_EasyCart_Photo_Frame::store_ratio() ) | square |
 * portrait | landscape | original ( each photo its own shape ). Fit ( `ec_option_card_photo_fit` ): best ( crop a photo whose shape is
 * close to the frame's, show the whole of one that isn't: 6.1's LEEWAY ) | whole | fill ( 6.0.7's look, and every store's until it
 * chooses: never saved = fill ). New stores start at Automatic and Best fit ( D6, seed_new_store() ).
 *
 * A focus point ( `_wp_easycart_focus` on the photo, "x,y" in percent ) keeps that part of a photo in view when a card fills its frame
 * and when a photo is cropped to the store's shape ( wp_easycart_product_photo_framing ).
 *
 * @since 6.0.8
 * @package WP_EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photo_display' ) ) :

	/**
	 * Card shape, fit and focus points.
	 */
	class wp_easycart_product_photo_display {

		/** The card shape ( 6.0.7 ). */
		const SHAPE_OPTION = 'ec_option_card_photo_shape';

		/** How a photo fills the card's frame. */
		const FIT_OPTION = 'ec_option_card_photo_fit';

		/** A photo's focus point: "x,y" in percent. */
		const FOCUS_META = '_wp_easycart_focus';

		/** The shapes, in the order they are offered. */
		const SHAPES = array( 'auto', 'square', 'portrait', 'landscape', 'original' );

		/** The fits. */
		const FITS = array( 'best', 'whole', 'fill' );

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'body_class', array( __CLASS__, 'body_class' ), 20 );
			add_action( 'wp_head', array( __CLASS__, 'head_css' ), 20 );
		}

		/**
		 * The card shape.
		 *
		 * @return string auto | square | portrait | landscape | original
		 */
		public static function shape() {
			$shape = sanitize_key( (string) get_option( self::SHAPE_OPTION, 'original' ) );
			return in_array( $shape, self::SHAPES, true ) ? $shape : 'original';
		}

		/**
		 * How photos fill the frame.
		 *
		 * @return string best | whole | fill
		 */
		public static function fit() {
			$fit = sanitize_key( (string) get_option( self::FIT_OPTION, 'fill' ) );
			return in_array( $fit, self::FITS, true ) ? $fit : 'fill';
		}

		/**
		 * The cards' frame: height / width and the CSS aspect-ratio, or null when each photo keeps its own shape.
		 *
		 * @param string $shape A shape ( '' = the store's ).
		 * @return array|null ratio, css.
		 */
		public static function frame( $shape = '' ) {
			$shape = '' === $shape ? self::shape() : $shape;
			if ( 'original' === $shape || ! class_exists( 'WP_EasyCart_Photo_Frame' ) ) {
				return null;
			}
			$frame = WP_EasyCart_Photo_Frame::frame( 'auto' === $shape ? 'auto' : $shape );
			/**
			 * The store cards' photo frame.
			 *
			 * @since 6.0.8
			 *
			 * @param array  $frame ratio ( height / width ), css ( aspect-ratio ).
			 * @param string $shape The card shape.
			 */
			return apply_filters( 'wp_easycart_card_photo_frame', $frame, $shape );
		}

		/**
		 * The shape the photo checks and the framing fixes aim for: the cards' frame, else the store's middle shape from the last check.
		 *
		 * @return float Height / width.
		 */
		public static function target_ratio() {
			$frame = self::frame();
			if ( $frame ) {
				return (float) $frame['ratio'];
			}
			if ( class_exists( 'wp_easycart_product_photo_scan' ) ) {
				$store = wp_easycart_product_photo_scan::state()['store'];
				if ( ! empty( $store['ratio'] ) ) {
					return (float) $store['ratio'];
				}
			}
			return class_exists( 'WP_EasyCart_Photo_Frame' ) ? WP_EasyCart_Photo_Frame::store_ratio() : 1.0;
		}

		/**
		 * How one photo fills the cards' frame.
		 *
		 * @param int $width  Photo width.
		 * @param int $height Photo height.
		 * @return string whole | fill, or '' ( each photo its own shape, or a size not known: the card's script decides once it loads ).
		 */
		public static function card_fit( $width, $height ) {
			$frame = self::frame();
			if ( ! $frame ) {
				return '';
			}
			$fit = self::fit();
			if ( 'best' !== $fit ) {
				return $fit;
			}
			return WP_EasyCart_Photo_Frame::fit(
				array(
					'width'  => (int) $width,
					'height' => (int) $height,
				),
				(float) $frame['ratio'],
				'auto'
			);
		}

		/**
		 * A store card photo's own attributes: how it fills the frame and its focus point.
		 *
		 * @param array $picture wp_easycart_product_photos::picture() ( id, width, height ).
		 * @return string
		 */
		public static function card_attributes( $picture ) {
			if ( ! self::frame() ) {
				return '';
			}
			$html = '';
			$fit  = self::card_fit( isset( $picture['width'] ) ? (int) $picture['width'] : 0, isset( $picture['height'] ) ? (int) $picture['height'] : 0 );
			if ( '' !== $fit ) {
				$html .= ' data-wpec-fit="' . esc_attr( $fit ) . '"';
			}
			$focus = ! empty( $picture['id'] ) ? self::focus( (int) $picture['id'] ) : null;
			if ( $focus ) {
				$html .= ' style="object-position:' . (float) $focus['x'] . '% ' . (float) $focus['y'] . '%"';
			}
			return $html;
		}

		/**
		 * The body classes the card CSS is scoped to: the shape ( wp_easycart_classic_theme adds it ), and the fit.
		 *
		 * @param array $classes Classes.
		 * @return array
		 */
		public static function body_class( $classes ) {
			if ( ! is_admin() && 'original' !== self::shape() ) {
				$classes[] = 'wpec-card-fit-' . self::fit();
			}
			return $classes;
		}

		/**
		 * Automatic's frame, as a CSS variable the cards read.
		 */
		public static function head_css() {
			if ( is_admin() || 'auto' !== self::shape() ) {
				return;
			}
			$frame = self::frame();
			if ( ! $frame ) {
				return;
			}
			echo '<style id="wpec-card-photo-frame">body.wpec-card-photo-auto{--wpec-card-photo-ratio:' . esc_html( (string) $frame['css'] ) . ';}</style>' . "\n";
		}

		/**
		 * A photo's focus point.
		 *
		 * @param int $attachment_id Photo.
		 * @return array|null x, y ( percent ).
		 */
		public static function focus( $attachment_id ) {
			$value = (string) get_post_meta( (int) $attachment_id, self::FOCUS_META, true );
			if ( ! preg_match( '/^(\d{1,3}(?:\.\d+)?),(\d{1,3}(?:\.\d+)?)$/', $value, $m ) ) {
				return null;
			}
			return array(
				'x' => max( 0, min( 100, (float) $m[1] ) ),
				'y' => max( 0, min( 100, (float) $m[2] ) ),
			);
		}

		/**
		 * Set a photo's focus point ( a note in Recent changes, with Undo ).
		 *
		 * @param int   $attachment_id Photo.
		 * @param float $x             Percent across.
		 * @param float $y             Percent down.
		 * @return array x, y.
		 */
		public static function set_focus( $attachment_id, $x, $y ) {
			$point = array(
				'x' => round( max( 0, min( 100, (float) $x ) ), 1 ),
				'y' => round( max( 0, min( 100, (float) $y ) ), 1 ),
			);
			$old   = (string) get_post_meta( (int) $attachment_id, self::FOCUS_META, true );
			update_post_meta( (int) $attachment_id, self::FOCUS_META, $point['x'] . ',' . $point['y'] );
			if ( ! class_exists( 'wp_easycart_settings_history' ) && function_exists( 'wp_easycart_settings_history_load' ) ) {
				wp_easycart_settings_history_load();
			}
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'product_photo',
						'page'     => 'product-photos',
						'key'      => 'photo:focus:' . (int) $attachment_id,
						'label'    => __( 'Photo focus point', 'wp-easycart' ),
						'old'      => array( 'focus' => $old ),
						'new'      => array( 'focus' => $point['x'] . ',' . $point['y'] ),
						'old_text' => '' === $old ? __( 'Middle', 'wp-easycart' ) : str_replace( ',', ' / ', $old ),
						'new_text' => $point['x'] . ' / ' . $point['y'],
					)
				);
			}
			return $point;
		}

		/**
		 * A shape in words ( Automatic names the shape it is now ).
		 *
		 * @param string $shape Shape.
		 * @return string
		 */
		public static function shape_label( $shape ) {
			$labels = array(
				'square'    => __( 'Square', 'wp-easycart' ),
				'portrait'  => __( 'Portrait ( 4:5 )', 'wp-easycart' ),
				'landscape' => __( 'Landscape ( 4:3 )', 'wp-easycart' ),
				'original'  => __( 'Original', 'wp-easycart' ),
			);
			if ( 'auto' === $shape ) {
				$frame = self::frame( 'auto' );
				/* translators: %s: a shape, such as 4:5 */
				return $frame ? sprintf( __( 'Automatic: %s', 'wp-easycart' ), self::ratio_words( (float) $frame['ratio'] ) ) : __( 'Automatic', 'wp-easycart' );
			}
			return isset( $labels[ $shape ] ) ? $labels[ $shape ] : $shape;
		}

		/**
		 * A frame's shape in words: square, or width:height.
		 *
		 * @param float $ratio Height / width.
		 * @return string
		 */
		public static function ratio_words( $ratio ) {
			$css = class_exists( 'WP_EasyCart_Photo_Frame' ) ? (string) WP_EasyCart_Photo_Frame::css( $ratio ) : '1';
			return '1' === $css ? __( 'square', 'wp-easycart' ) : str_replace( ' / ', ':', $css );
		}

		/**
		 * A fit in words.
		 *
		 * @param string $fit Fit.
		 * @return string
		 */
		public static function fit_label( $fit ) {
			$labels = array(
				'best'  => __( 'Best fit', 'wp-easycart' ),
				'whole' => __( 'Show the whole photo', 'wp-easycart' ),
				'fill'  => __( 'Fill the frame', 'wp-easycart' ),
			);
			return isset( $labels[ $fit ] ) ? $labels[ $fit ] : $fit;
		}

		/**
		 * New stores start at Automatic and Best fit ( D6; ec_db_manager::seed_new_store_options() ). add_option() keeps a saved choice.
		 */
		public static function seed_new_store() {
			add_option( self::SHAPE_OPTION, 'auto' );
			add_option( self::FIT_OPTION, 'best' );
		}
	}

endif;
