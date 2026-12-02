<?php
/**
 * WP EasyCart: a product's badge and how its picture shows on store cards ( 6.0.9, the product design plan, D1–D11 ).
 *
 * The columns are the ones the Classic card has always read ( ec_product tag_type, tag_text, tag_bg_color, tag_text_color,
 * image_hover_type, image_effect_type ). A badge shows when it has words and a shape; its colours are the store's look
 * ( Classic: black with white words ) while both are empty, else the colours chosen ( the panels say when the words would be
 * hard to read, under WCAG 4.5:1, and offer black or white ).
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_badge' ) ) :

	/**
	 * A product's badge, its shapes and the picture's hover effects and frames.
	 */
	class wp_easycart_product_badge {

		/**
		 * The Classic card's badge shapes ( tag_type; 0 = no badge ).
		 */
		const SHAPES = array(
			1 => 'round',
			2 => 'square',
			3 => 'diagonal',
			4 => 'classy',
		);

		/**
		 * The Classic card's hover effects ( image_hover_type ), in the order they are offered.
		 */
		const HOVERS = array(
			3  => 'lighten',
			8  => 'brighten',
			7  => 'grey',
			5  => 'grow',
			6  => 'shrink',
			2  => 'crossfade',
			1  => 'flip',
			9  => 'slide',
			10 => 'flipbook',
			4  => 'none',
		);

		/**
		 * Hover effects that show the product's second photo.
		 */
		const SECOND_PHOTO = array( 1, 2, 9, 10 );

		/**
		 * The Classic card's picture frames ( image_effect_type ).
		 */
		const FRAMES = array( 'none', 'border', 'shadow' );

		/**
		 * The Classic card's badge colours while a product has none of its own ( ec_product.php ).
		 */
		const CLASSIC_BG = '#000000';
		const CLASSIC_FG = '#FFFFFF';

		/**
		 * The contrast words need on their badge.
		 */
		const TARGET = 4.5;

		/**
		 * What was read once a request.
		 *
		 * @var array
		 */
		private static $kept = array();

		/**
		 * Forget what was read ( tests, a save ).
		 */
		public static function forget() {
			self::$kept = array();
		}

		/**
		 * A colour as #RRGGBB, or '' for none or anything that is not a colour.
		 *
		 * @param mixed $value #rgb or #rrggbb, with or without the #.
		 * @return string
		 */
		public static function clean_color( $value ) {
			$value = strtoupper( ltrim( trim( (string) $value ), '#' ) );
			if ( preg_match( '/^[0-9A-F]{3}$/', $value ) ) {
				$value = $value[0] . $value[0] . $value[1] . $value[1] . $value[2] . $value[2];
			}
			return preg_match( '/^[0-9A-F]{6}$/', $value ) ? '#' . $value : '';
		}

		/**
		 * The contrast ratio of two #RRGGBB colours ( 1 to 21 ), the WCAG 2 formula.
		 *
		 * @param string $a A colour.
		 * @param string $b Another.
		 * @return float
		 */
		public static function ratio( $a, $b ) {
			$la = self::luminance( $a );
			$lb = self::luminance( $b );
			return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
		}

		/**
		 * The relative luminance of a #RRGGBB colour.
		 *
		 * @param string $hex A colour.
		 * @return float
		 */
		private static function luminance( $hex ) {
			$hex = self::clean_color( $hex );
			if ( '' === $hex ) {
				return 0.0;
			}
			$sum     = 0.0;
			$weights = array( 0.2126, 0.7152, 0.0722 );
			for ( $i = 0; $i < 3; $i++ ) {
				$v    = hexdec( substr( $hex, 1 + $i * 2, 2 ) ) / 255;
				$v    = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
				$sum += $v * $weights[ $i ];
			}
			return $sum;
		}

		/**
		 * The colours a badge is drawn with: a colour left empty is the Classic card's, and the words in the colour chosen. Until
		 * 6.0.9-card-design-effects words under 4.5:1 were drawn in black or white instead, which read as a colour picker that did
		 * nothing; the panels now say a pair is hard to read and offer the readable colour ( suggest ) in one click.
		 *
		 * @param string $bg The badge's colour ( tag_bg_color ).
		 * @param string $fg Its words' colour ( tag_text_color ).
		 * @return array bg, fg ( as drawn ), own ( either was chosen ), fixed ( the filter changed the words' colour ), ratio,
		 *               readable ( 4.5:1 or more ), suggest ( black or white, whichever reads better on the badge ).
		 */
		public static function colors( $bg, $fg ) {
			$bg_in = self::clean_color( $bg );
			$fg_in = self::clean_color( $fg );
			$bg    = '' !== $bg_in ? $bg_in : self::CLASSIC_BG;
			$fg    = '' !== $fg_in ? $fg_in : self::CLASSIC_FG;
			$ratio = self::ratio( $bg, $fg );
			$out   = array(
				'bg'       => $bg,
				'fg'       => $fg,
				'own'      => ( '' !== $bg_in || '' !== $fg_in ),
				'fixed'    => false,
				'ratio'    => round( $ratio, 2 ),
				'readable' => $ratio >= self::TARGET,
				'suggest'  => self::ratio( $bg, '#000000' ) >= self::ratio( $bg, '#FFFFFF' ) ? '#000000' : '#FFFFFF',
			);
			/**
			 * The colours a product's badge is drawn with ( words that always read: fg = suggest and fixed = true while readable
			 * is false ).
			 *
			 * @since 6.0.9
			 * @param array  $out bg, fg, own, fixed, ratio, readable, suggest.
			 * @param string $bg  The badge's colour as saved.
			 * @param string $fg  Its words' colour as saved.
			 */
			return apply_filters( 'wp_easycart_product_badge_colors', $out, $bg_in, $fg_in );
		}

		/**
		 * The colour a badge's words are drawn in, for templates that print a product's colours: the colour as saved, unless the
		 * wp_easycart_product_badge_colors filter changes it ( a colour that is not a colour comes back as it was ).
		 *
		 * @param string $bg The badge's colour.
		 * @param string $fg Its words' colour.
		 * @return string
		 */
		public static function readable_text( $bg, $fg ) {
			if ( '' === self::clean_color( $bg ) || '' === self::clean_color( $fg ) ) {
				return (string) $fg;
			}
			$colors = self::colors( $bg, $fg );
			return ! empty( $colors['fixed'] ) ? (string) $colors['fg'] : (string) $fg;
		}

		/**
		 * Whether shoppers see the product's badge ( words and a shape ).
		 *
		 * @param object|array $product A product row.
		 * @return bool
		 */
		public static function shows( $product ) {
			$product = (object) $product;
			$type    = isset( $product->tag_type ) ? (int) $product->tag_type : 0;
			$text    = isset( $product->tag_text ) ? trim( (string) $product->tag_text ) : '';
			return '' !== $text && isset( self::SHAPES[ $type ] );
		}

		/**
		 * The badges other products use, most used first ( never the product's own ).
		 *
		 * @param int $product_id The product being edited.
		 * @param int $limit      At most.
		 * @return array Rows text, count.
		 */
		public static function in_use( $product_id = 0, $limit = 8 ) {
			global $wpdb;
			$key = 'in_use_' . (int) $product_id . '_' . (int) $limit;
			if ( isset( self::$kept[ $key ] ) ) {
				return self::$kept[ $key ];
			}
			$draft = function_exists( 'wp_easycart_product_draft_sql' ) ? wp_easycart_product_draft_sql( 'ec_product' ) : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $draft is fixed SQL from wp_easycart_product_drafts::sql().
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ec_product.tag_text AS text, COUNT(*) AS used FROM ec_product WHERE ec_product.tag_text <> '' AND ec_product.tag_type > 0 AND ec_product.product_id <> %d" . $draft . ' GROUP BY ec_product.tag_text ORDER BY used DESC, ec_product.tag_text ASC LIMIT %d', (int) $product_id, max( 1, (int) $limit ) ) );
			$out  = array();
			foreach ( (array) $rows as $row ) {
				$text = trim( (string) $row->text );
				if ( '' === $text ) {
					continue;
				}
				$out[] = array(
					'text'  => $text,
					'label' => self::display_text( $text ),
					'count' => (int) $row->used,
				);
			}
			self::$kept[ $key ] = $out;
			return $out;
		}

		/**
		 * Badge words as shoppers read them ( the store's language when the words carry language tags ).
		 *
		 * @param string $text Saved words.
		 * @return string
		 */
		public static function display_text( $text ) {
			$text = (string) $text;
			if ( function_exists( 'wp_easycart_language' ) && false !== strpos( $text, '[' ) ) {
				$text = wp_easycart_language()->convert_text( $text );
			}
			return trim( wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
		}

		/**
		 * The shape a badge starts with: the one most of the store's badges use, else Round.
		 *
		 * @return int
		 */
		public static function default_shape() {
			global $wpdb;
			if ( isset( self::$kept['shape'] ) ) {
				return self::$kept['shape'];
			}
			$draft = function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( 'ec_product' ) ) : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL; $draft is wp_easycart_product_drafts::sql().
			$shape = (int) $wpdb->get_var( "SELECT ec_product.tag_type FROM ec_product WHERE ec_product.tag_type BETWEEN 1 AND 4 AND ec_product.tag_text <> ''" . $draft . ' GROUP BY ec_product.tag_type ORDER BY COUNT(*) DESC, ec_product.tag_type ASC LIMIT 1' );

			self::$kept['shape'] = isset( self::SHAPES[ $shape ] ) ? $shape : 1;
			return self::$kept['shape'];
		}

		/**
		 * Settings › Design's hover effect for store cards.
		 *
		 * @return int
		 */
		public static function store_hover() {
			$hover = (int) get_option( 'ec_option_default_product_image_hover_type', 3 );
			return isset( self::HOVERS[ $hover ] ) ? $hover : 3;
		}

		/**
		 * Settings › Design's picture frame for store cards.
		 *
		 * @return string
		 */
		public static function store_frame() {
			$frame = (string) get_option( 'ec_option_default_product_image_effect_type', 'none' );
			return in_array( $frame, self::FRAMES, true ) ? $frame : 'none';
		}

		/**
		 * A hover effect as saved ( an unknown one is none, as the Classic card draws it ).
		 *
		 * @param mixed $hover image_hover_type.
		 * @return int
		 */
		public static function clean_hover( $hover ) {
			$hover = (int) $hover;
			return isset( self::HOVERS[ $hover ] ) ? $hover : 4;
		}

		/**
		 * A frame as saved.
		 *
		 * @param mixed $frame image_effect_type.
		 * @return string
		 */
		public static function clean_frame( $frame ) {
			$frame = (string) $frame;
			return in_array( $frame, self::FRAMES, true ) ? $frame : 'none';
		}

		/**
		 * A shape as saved ( 0 = none ).
		 *
		 * @param mixed $shape tag_type.
		 * @return int
		 */
		public static function clean_shape( $shape ) {
			$shape = (int) $shape;
			return isset( self::SHAPES[ $shape ] ) ? $shape : 0;
		}

		/* ---------------------------------------------------------------- The store's look for new products ( PR 2, D7 ) */

		/**
		 * The hover effect and frame a new product starts with: Settings › Design's ( filter wp_easycart_new_product_look ).
		 *
		 * @return array hover ( int ), frame.
		 */
		public static function new_product_look() {
			$look = array(
				'hover' => self::store_hover(),
				'frame' => self::store_frame(),
			);
			/**
			 * The hover effect and frame a new product starts with.
			 *
			 * @since 6.0.9
			 * @param array $look hover ( image_hover_type ), frame ( image_effect_type ).
			 */
			$look = (array) apply_filters( 'wp_easycart_new_product_look', $look );
			return array(
				'hover' => self::clean_hover( isset( $look['hover'] ) ? $look['hover'] : 3 ),
				'frame' => self::clean_frame( isset( $look['frame'] ) ? $look['frame'] : 'none' ),
			);
		}

		/**
		 * Products whose look the code that made them already set ( the product writer ), left alone by start_look().
		 *
		 * @var array product_id => true.
		 */
		private static $set = array();

		/**
		 * Say a new product's look was set where it was made.
		 *
		 * @param int $product_id Product.
		 */
		public static function look_set( $product_id ) {
			self::$set[ (int) $product_id ] = true;
		}

		/**
		 * A product just made takes the store's hover effect and frame, while it still has the columns' own ( Lighten, no frame ):
		 * the editor's first save, the older quick add, drafts, the CSV importer ( a file without those columns ) and Square.
		 *
		 * @param int $product_id Product.
		 * @return bool Whether it changed.
		 */
		public static function start_look( $product_id ) {
			global $wpdb;
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || isset( self::$set[ $product_id ] ) ) {
				return false;
			}
			self::$set[ $product_id ] = true;
			$look                     = self::new_product_look();
			if ( 3 === $look['hover'] && 'none' === $look['frame'] ) {
				return false; /* the columns' own */
			}
			$done = (int) $wpdb->query( $wpdb->prepare( "UPDATE ec_product SET image_hover_type = %d, image_effect_type = %s WHERE product_id = %d AND image_hover_type = 3 AND image_effect_type = 'none'", $look['hover'], $look['frame'], $product_id ) );
			return $done > 0;
		}

		/**
		 * Action wpeasycart_product_added: the new product's look.
		 *
		 * @param int $product_id Product.
		 */
		public static function product_added( $product_id ) {
			self::start_look( $product_id );
		}

		/**
		 * How many products there are and how many look other than the store's choice.
		 *
		 * @return array total, other ( hover or frame differs ), hover, frame ( the store's ).
		 */
		public static function look_counts() {
			global $wpdb;
			$look  = self::new_product_look();
			$draft = function_exists( 'wp_easycart_product_draft_sql' ) ? wp_easycart_product_draft_sql( 'ec_product' ) : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $draft is fixed SQL from wp_easycart_product_drafts::sql().
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, SUM( CASE WHEN ec_product.image_hover_type <> %d OR ec_product.image_effect_type <> %s THEN 1 ELSE 0 END ) AS other FROM ec_product WHERE 1 = 1' . $draft, $look['hover'], $look['frame'] ) );
			return array(
				'total' => $row ? (int) $row->total : 0,
				'other' => $row ? (int) $row->other : 0,
				'hover' => $look['hover'],
				'frame' => $look['frame'],
			);
		}

		/**
		 * Every product takes the store's hover effect and frame. What each had is answered, grouped by value, so it can be put back.
		 *
		 * @return array changed ( products ), before ( hover => value => ids, frame => value => ids ), hover, frame.
		 */
		public static function use_store_look() {
			global $wpdb;
			$look   = self::new_product_look();
			$draft  = function_exists( 'wp_easycart_product_draft_sql' ) ? wp_easycart_product_draft_sql( 'ec_product' ) : '';
			$before = array(
				'hover' => array(),
				'frame' => array(),
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $draft is fixed SQL from wp_easycart_product_drafts::sql().
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_product.product_id, ec_product.image_hover_type, ec_product.image_effect_type FROM ec_product WHERE ( ec_product.image_hover_type <> %d OR ec_product.image_effect_type <> %s )' . $draft, $look['hover'], $look['frame'] ) );
			$ids  = array();
			foreach ( (array) $rows as $row ) {
				$id    = (int) $row->product_id;
				$ids[] = $id;
				if ( (int) $row->image_hover_type !== $look['hover'] ) {
					$before['hover'][ (string) (int) $row->image_hover_type ][] = $id;
				}
				if ( (string) $row->image_effect_type !== $look['frame'] ) {
					$before['frame'][ (string) $row->image_effect_type ][] = $id;
				}
			}
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the ids are integers.
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET image_hover_type = %d, image_effect_type = %s WHERE product_id IN ( ' . implode( ',', array_map( 'intval', $chunk ) ) . ' )', $look['hover'], $look['frame'] ) );
			}
			if ( $ids && class_exists( 'ec_db' ) ) {
				ec_db::product_cache_changed();
			}
			/**
			 * Every product took the store's hover effect and frame.
			 *
			 * @since 6.0.9
			 * @param int[] $ids  Products changed.
			 * @param array $look hover, frame.
			 */
			do_action( 'wp_easycart_products_store_look_used', $ids, $look );
			return array(
				'changed' => count( $ids ),
				'before'  => $before,
				'hover'   => $look['hover'],
				'frame'   => $look['frame'],
			);
		}

		/**
		 * Put back what use_store_look() replaced: each product still showing what it was given gets what it had.
		 *
		 * @param array  $before hover => value => ids, frame => value => ids.
		 * @param int    $hover  The hover effect that was given.
		 * @param string $frame The frame that was given.
		 * @return array restored ( products ), kept ( changed again since ).
		 */
		public static function restore_look( $before, $hover, $frame ) {
			global $wpdb;
			$restored = array();
			$asked    = array();
			foreach ( array( 'hover', 'frame' ) as $part ) {
				$by = isset( $before[ $part ] ) && is_array( $before[ $part ] ) ? $before[ $part ] : array();
				foreach ( $by as $value => $ids ) {
					$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
					foreach ( $ids as $id ) {
						$asked[ $id ] = true;
					}
					foreach ( array_chunk( $ids, 500 ) as $chunk ) {
						$in = implode( ',', $chunk );
						if ( 'hover' === $part ) {
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the ids are integers.
							$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET image_hover_type = %d WHERE image_hover_type = %d AND product_id IN ( ' . $in . ' )', self::clean_hover( $value ), (int) $hover ) );
						} else {
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the ids are integers.
							$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET image_effect_type = %s WHERE image_effect_type = %s AND product_id IN ( ' . $in . ' )', self::clean_frame( $value ), (string) $frame ) );
						}
					}
				}
				foreach ( $by as $value => $ids ) {
					$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
					if ( ! $ids ) {
						continue;
					}
					$column = 'hover' === $part ? 'image_hover_type' : 'image_effect_type';
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the column is one of two names; the ids are integers.
					$back = $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE ' . $column . ' = %s AND product_id IN ( ' . implode( ',', $ids ) . ' )', 'hover' === $part ? (string) self::clean_hover( $value ) : self::clean_frame( $value ) ) );
					foreach ( $back as $id ) {
						$restored[ (int) $id ] = true;
					}
				}
			}
			if ( $restored && class_exists( 'ec_db' ) ) {
				ec_db::product_cache_changed();
			}
			return array(
				'restored' => count( $restored ),
				'kept'     => count( array_diff_key( $asked, $restored ) ),
			);
		}
	}

	add_action( 'wpeasycart_product_added', array( 'wp_easycart_product_badge', 'product_added' ), 1 );

endif;
