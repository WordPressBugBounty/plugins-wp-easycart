<?php
/**
 * Product sections ( 6.0.9 ): the area under a product's buy box, drawn as collapsible sections, a refreshed tab row or
 * every section open. Plan and decisions D1–D14 ( Matt, 2026-11-19, all as recommended ).
 *
 * The Classic product templates build Description, Specifications and Customer Reviews exactly as before and hand them over
 * through the same seam WP EasyCart Tabs 3 uses ( wp_easycart_product_tabs_takeover(), the panels from
 * wp_easycart_product_tabs_panel() ). When no extension draws the area, takes() says yes and area() draws it: the panels
 * keep their classes and ids ( the review form, pagination and front-end editing work as before ), other plugins' tabs printed
 * on the classic hooks ( Product safety, WP EasyCart Tabs in its classic style ) are cut out of the printed HTML and placed as
 * sections ( addon_items(), never re-parsed: a parser would break an SVG or a script ), and the store's own Shipping & returns
 * section is built from settings it already has ( shipping_facts() ).
 *
 * Settings ( Settings › Products › Product details ):
 * - LOOK_OPTION accordion | tabs | open. Never saved = tabs ( D1: stores set up before 6.0.9 keep their tab row, refreshed );
 *   seed_new_store() starts new stores on accordion.
 * - FIRST_OPTION open the first section ( accordion ).
 * - LIST_OPTION the sections in order: key, on, label ( '' = the store's phrase ), icon. Never saved = defaults(), with
 *   Shipping & returns off; new stores get it on.
 * - NOTE_OPTION a note the store writes under Shipping & returns ( D4 ).
 * - OWN_OPTION sections of the store's own ( P2, D3 ): id own-<n>, title, content ( text, or a published page ), categories. Their
 *   place, switch and icon are rows of LIST_OPTION like the built-ins. Free shows one, on every product ( the first with no
 *   categories ); WP EasyCart PRO answers wp_easycart_product_sections_own_limit ( 0 = no limit ), _targeting and _own_for
 *   ( which a product shows, by category ). The content ( draw() ) is drawn as WordPress draws a page, Elementor pages through
 *   Elementor, and runs shortcodes but never the store's pages or product blocks ( wp_easycart_buyer_notes::run(), context
 *   section ); own_problem() says why a page shows nothing.
 *
 * A store's own copy of ec_product_details_page.php never asks ( D6 ): it keeps the classic tabs, and Store Status says so
 * ( template_copy() ). Filters: wp_easycart_product_sections ( false = the classic tabs ), wp_easycart_product_sections_look,
 * wp_easycart_product_sections_list, wp_easycart_product_sections_items, wp_easycart_product_sections_shipping,
 * wp_easycart_product_sections_own_limit, wp_easycart_product_sections_targeting, wp_easycart_product_sections_own_for,
 * wp_easycart_product_sections_own_html.
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_sections' ) ) :

	/**
	 * Product sections.
	 */
	class wp_easycart_product_sections {

		const LOOK_OPTION  = 'ec_option_product_sections_look';
		const FIRST_OPTION = 'ec_option_product_sections_first_open';
		const LIST_OPTION  = 'ec_option_product_sections';
		const NOTE_OPTION  = 'ec_option_product_sections_shipping_note';
		const OWN_OPTION   = 'ec_option_product_sections_own';

		/** At most this many sections of the store's own, whatever the plan. */
		const OWN_MAX = 50;

		/** A section's text is cut at this many characters. */
		const OWN_TEXT_MAX = 10000;

		/** The looks: accordion ( collapsible rows ), tabs ( one row of tabs; rows on phones ), open ( every section shown ). */
		const LOOKS = array( 'accordion', 'tabs', 'open' );

		/** WP EasyCart's own sections, in their default order. */
		const BUILT_IN = array( 'description', 'specifications', 'shipping', 'safety', 'reviews' );

		/** An icon per section ( D5: a small set in Free; the 100-icon library stays in WP EasyCart Tabs ). Line icons on a 24 grid. */
		const ICONS = array(
			'text'     => '<path d="M4 6h16M4 11h16M4 16h10"/>',
			'list'     => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
			'truck'    => '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>',
			'return'   => '<path d="M4 12a8 8 0 1 0 2.6-5.9M4 4v4h4"/>',
			'ruler'    => '<path d="M3 15 15 3l6 6L9 21z"/><path d="m7 11 2 2M10 8l2 2M13 5l2 2"/>',
			'shield'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
			'star'     => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
			'leaf'     => '<path d="M5 19C5 10 10 5 20 4c-1 10-6 15-15 15z"/><path d="M5 19 13 11"/>',
			'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
			'question' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7M12 17v.5"/>',
			'gift'     => '<path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13"/><path d="M12 7C10 3 6 4 7 7M12 7c2-4 6-3 5 0"/>',
			'box'      => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
			'heart'    => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/>',
			'file'     => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
		);

		/** Product blocks drawn by this class on this request ( product_id_rand => true ): its own hooks stay quiet there. */
		private static $own = array();

		/** How many section areas this page drew ( the first one answers #reviews and the like ). */
		private static $areas = 0;

		/** Kept per request. */
		private static $list = null;
		private static $facts = null;

		/** The store's own sections, kept per request. */
		private static $own_list = null;

		/** True while an own section's content is drawn ( nothing it draws gets sections of its own ). */
		private static $drawing_own = false;

		/** Classic tab pairs worked out for a product block ( product_id_rand => items ). */
		private static $classic = array();

		/** Hooks. */
		public static function init() {
			// Shipping & returns as a classic tab pair wherever this class does not draw the area itself: a store's own copy of the
			// product template, WP EasyCart Tabs, the Elementor Product Tabs widget's extension tabs.
			add_action( 'wpeasycart_addon_product_details_tab', array( __CLASS__, 'classic_tab' ), 20, 2 );
			add_action( 'wpeasycart_addon_product_details_tab_content', array( __CLASS__, 'classic_panel' ), 20, 2 );
		}

		/** Forget what this request read ( tests, a settings save ). */
		public static function forget() {
			self::$list     = null;
			self::$facts    = null;
			self::$own_list = null;
			self::$classic  = array();
		}

		/* ---------------------------------------------------------------- Settings */

		/** Whether WP EasyCart draws product sections at all ( filter wp_easycart_product_sections, false = the classic tabs ). */
		public static function enabled() {
			/**
			 * Draw the product page's area as product sections ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool $enabled True.
			 */
			return (bool) apply_filters( 'wp_easycart_product_sections', true );
		}

		/** The look: accordion | tabs | open ( never saved = tabs, D1 ). */
		public static function look() {
			$look = (string) get_option( self::LOOK_OPTION, 'tabs' );
			/**
			 * The product sections' look.
			 *
			 * @since 6.0.9
			 * @param string $look accordion | tabs | open.
			 */
			$look = (string) apply_filters( 'wp_easycart_product_sections_look', $look );
			return in_array( $look, self::LOOKS, true ) ? $look : 'tabs';
		}

		/** Whether the accordion opens its first section. */
		public static function first_open() {
			return '0' !== (string) get_option( self::FIRST_OPTION, '1' );
		}

		/** The note the store writes under Shipping & returns ( plain text ). */
		public static function note() {
			return trim( (string) get_option( self::NOTE_OPTION, '' ) );
		}

		/**
		 * The built-in sections as a store that never saved them has them.
		 *
		 * @param bool $new_store Shipping & returns on ( new stores ).
		 * @return array
		 */
		public static function defaults( $new_store = false ) {
			return array(
				array( 'key' => 'description', 'on' => true, 'label' => '', 'icon' => 'text' ),
				array( 'key' => 'specifications', 'on' => true, 'label' => '', 'icon' => 'list' ),
				array( 'key' => 'shipping', 'on' => (bool) $new_store, 'label' => '', 'icon' => 'truck' ),
				array( 'key' => 'safety', 'on' => true, 'label' => '', 'icon' => 'shield' ),
				array( 'key' => 'reviews', 'on' => true, 'label' => '', 'icon' => 'star' ),
			);
		}

		/**
		 * A list of sections cleaned: built-ins once each in the order given, the missing ones added where they belong, labels
		 * as plain text ( 60 characters ), icons from ICONS. Safety's switch is Settings › Products › Product safety ( always on
		 * here ). Add-on keys ( x-<id> ) are kept as they are given; the store's own ( own-<n> ) while the section exists, and one
		 * not placed yet goes before Customer reviews ( its name is the section's title, never a label ).
		 *
		 * @param mixed $raw A JSON string or an array.
		 * @return array
		 */
		public static function clean_list( $raw ) {
			$rows = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
			$rows = is_array( $rows ) ? $rows : array();
			$out     = array();
			$seen    = array();
			$own_ids = wp_list_pluck( self::own(), 'id' );
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
					continue;
				}
				$key = strtolower( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $row['key'] ) );
				$is_own = 0 === strpos( $key, 'own-' );
				if ( '' === $key || isset( $seen[ $key ] ) || ( ! in_array( $key, self::BUILT_IN, true ) && 0 !== strpos( $key, 'x-' ) && ! ( $is_own && in_array( $key, $own_ids, true ) ) ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$label        = isset( $row['label'] ) ? trim( sanitize_text_field( (string) $row['label'] ) ) : '';
				$label        = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 60 ) : substr( $label, 0, 60 );
				$icon         = isset( $row['icon'] ) ? sanitize_key( (string) $row['icon'] ) : '';
				$out[]        = array(
					'key'   => $key,
					'on'    => 'safety' === $key ? true : ! empty( $row['on'] ) && 'false' !== $row['on'],
					'label' => $is_own ? '' : $label,
					'icon'  => isset( self::ICONS[ $icon ] ) ? $icon : '',
				);
			}
			// The built-ins left out go back where the default order puts them ( after the one before them ).
			$defaults = self::defaults();
			foreach ( $defaults as $i => $row ) {
				if ( isset( $seen[ $row['key'] ] ) ) {
					continue;
				}
				$at = 0;
				for ( $j = $i - 1; $j >= 0; $j-- ) {
					foreach ( $out as $n => $have ) {
						if ( $have['key'] === $defaults[ $j ]['key'] ) {
							$at = $n + 1;
							break 2;
						}
					}
				}
				array_splice( $out, $at, 0, array( $row ) );
				$seen[ $row['key'] ] = true;
			}
			foreach ( $own_ids as $id ) {
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				$at = count( $out );
				foreach ( $out as $n => $have ) {
					if ( 'reviews' === $have['key'] ) {
						$at = $n;
						break;
					}
				}
				array_splice( $out, $at, 0, array( array( 'key' => $id, 'on' => true, 'label' => '', 'icon' => 'info' ) ) );
				$seen[ $id ] = true;
			}
			foreach ( $out as $n => $row ) {
				if ( '' === $row['icon'] ) {
					foreach ( $defaults as $d ) {
						if ( $d['key'] === $row['key'] ) {
							$out[ $n ]['icon'] = $d['icon'];
						}
					}
					if ( '' === $out[ $n ]['icon'] ) {
						$out[ $n ]['icon'] = 'info';
					}
				}
			}
			return $out;
		}

		/** The list as a JSON string ( the settings registry's sanitize ). */
		public static function sanitize_list( $raw ) {
			return wp_json_encode( self::clean_list( $raw ) );
		}

		/** The store's sections in order ( saved, else defaults() ). */
		public static function saved_list() {
			if ( null !== self::$list ) {
				return self::$list;
			}
			$saved = get_option( self::LIST_OPTION, null );
			$list  = self::clean_list( ( null === $saved || '' === $saved || false === $saved ) ? self::defaults() : $saved );
			/**
			 * The store's product sections, in order.
			 *
			 * @since 6.0.9
			 * @param array $list key, on, label, icon.
			 */
			self::$list = self::clean_list( apply_filters( 'wp_easycart_product_sections_list', $list ) );
			return self::$list;
		}

		/** One section's row from the store's list ( null when unknown ). */
		public static function row( $key ) {
			foreach ( self::saved_list() as $row ) {
				if ( $row['key'] === $key ) {
					return $row;
				}
			}
			return null;
		}

		/** New stores start on collapsible sections with Shipping & returns on ( D1, D4 ). */
		public static function seed_new_store() {
			add_option( self::LOOK_OPTION, 'accordion' );
			add_option( self::LIST_OPTION, wp_json_encode( self::defaults( true ) ) );
		}

		/** Uninstall. */
		public static function uninstall() {
			foreach ( array( self::LOOK_OPTION, self::FIRST_OPTION, self::LIST_OPTION, self::NOTE_OPTION, self::OWN_OPTION ) as $option ) {
				delete_option( $option );
			}
		}

		/* ---------------------------------------------------------------- Sections of the store's own ( P2 ) */

		/**
		 * The store's own sections, cleaned ( id, title, source text | page, text, page, categories ).
		 *
		 * @return array
		 */
		public static function own() {
			if ( null === self::$own_list ) {
				self::$own_list = self::clean_own( get_option( self::OWN_OPTION, '' ) );
			}
			return self::$own_list;
		}

		/**
		 * Own sections cleaned: ids own-<n> once each, a title as plain text ( 60 characters ), text through wp_kses_post()
		 * ( OWN_TEXT_MAX characters ), a page id, category ids. At most OWN_MAX; nothing is dropped for the plan ( a lapsed Pro
		 * license keeps every section it made ).
		 *
		 * @param mixed $raw A JSON string or an array.
		 * @return array
		 */
		public static function clean_own( $raw ) {
			$rows = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
			$rows = is_array( $rows ) ? $rows : array();
			$out  = array();
			$seen = array();
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! isset( $row['id'] ) || ! preg_match( '/^own-[1-9][0-9]{0,5}$/', (string) $row['id'] ) || isset( $seen[ (string) $row['id'] ] ) || count( $out ) >= self::OWN_MAX ) {
					continue;
				}
				$id          = (string) $row['id'];
				$seen[ $id ] = true;
				$title       = isset( $row['title'] ) ? trim( sanitize_text_field( (string) $row['title'] ) ) : '';
				$title       = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 60 ) : substr( $title, 0, 60 );
				$text        = isset( $row['text'] ) ? trim( wp_kses_post( (string) $row['text'] ) ) : '';
				$cut         = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::OWN_TEXT_MAX ) : substr( $text, 0, self::OWN_TEXT_MAX );
				if ( $cut !== $text ) {
					$text = trim( wp_kses_post( force_balance_tags( $cut ) ) );
				}
				$cats = array();
				foreach ( ( isset( $row['categories'] ) && is_array( $row['categories'] ) ) ? $row['categories'] : array() as $cat ) {
					$cat = absint( is_array( $cat ) && isset( $cat['value'] ) ? $cat['value'] : $cat );
					if ( $cat && ! in_array( $cat, $cats, true ) && count( $cats ) < 200 ) {
						$cats[] = $cat;
					}
				}
				$out[] = array(
					'id'         => $id,
					'title'      => $title,
					'source'     => ( isset( $row['source'] ) && 'page' === $row['source'] ) ? 'page' : 'text',
					'text'       => $text,
					'page'       => isset( $row['page'] ) ? absint( $row['page'] ) : 0,
					'categories' => $cats,
				);
			}
			return $out;
		}

		/** The own sections as a JSON string ( the settings registry's sanitize ). */
		public static function sanitize_own( $raw ) {
			return wp_json_encode( self::clean_own( $raw ) );
		}

		/** One own section ( null when there is none ). */
		public static function own_section( $id ) {
			foreach ( self::own() as $section ) {
				if ( $section['id'] === (string) $id ) {
					return $section;
				}
			}
			return null;
		}

		/** How many own sections the store may have ( 0 = no limit; Free 1, WP EasyCart PRO answers the filter ). */
		public static function own_limit() {
			/**
			 * How many sections of its own a store may have ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param int $limit 1; 0 = no limit.
			 */
			return max( 0, (int) apply_filters( 'wp_easycart_product_sections_own_limit', 1 ) );
		}

		/** Whether an own section can show on some categories only ( WP EasyCart PRO ). */
		public static function targeting() {
			/**
			 * Whether a section of the store's own can show on some categories only ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool $targeting False.
			 */
			return (bool) apply_filters( 'wp_easycart_product_sections_targeting', false );
		}

		/** Whether the store may add another own section. */
		public static function can_add() {
			$limit = self::own_limit();
			$count = count( self::own() );
			return $count < self::OWN_MAX && ( 0 === $limit || $count < $limit );
		}

		/** The id a new own section gets. */
		public static function next_own_id() {
			$max = 0;
			foreach ( self::own() as $section ) {
				$max = max( $max, (int) substr( $section['id'], 4 ) );
			}
			return 'own-' . ( $max + 1 );
		}

		/**
		 * The own sections a product shows ( ids ). Free: the first with no categories, on every product. WP EasyCart PRO answers
		 * the filter with every section for the product's categories.
		 *
		 * @param object $product A product ( product_id ).
		 * @return string[]
		 */
		public static function own_for( $product ) {
			$all  = self::own();
			$show = array();
			foreach ( $all as $section ) {
				if ( empty( $section['categories'] ) ) {
					$show[] = $section['id'];
					break;
				}
			}
			/**
			 * The sections of the store's own one product shows ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param string[] $show    Ids ( own-<n> ).
			 * @param object   $product The product ( product_id ).
			 * @param array    $all     Every own section ( own() ).
			 */
			$show = apply_filters( 'wp_easycart_product_sections_own_for', $show, $product, $all );
			$ids  = array();
			foreach ( (array) $show as $id ) {
				if ( is_string( $id ) && self::own_section( $id ) && ! in_array( $id, $ids, true ) ) {
					$ids[] = $id;
				}
			}
			return $ids;
		}

		/**
		 * An own section's content ( '' when it has none to show ): its text, or a published page, drawn as WordPress draws a page
		 * ( draw() ). Shortcodes run, but never the store's pages or product blocks ( wp_easycart_buyer_notes, context section ), and
		 * nothing it draws gets sections.
		 *
		 * @param array       $section own() row.
		 * @param object|null $product The product shown ( for the filter ).
		 * @return string
		 */
		public static function own_html( $section, $product = null ) {
			if ( self::$drawing_own || ! is_array( $section ) ) {
				return '';
			}
			$elementor = 0;
			if ( 'page' === $section['source'] ) {
				$post = $section['page'] ? get_post( $section['page'] ) : null;
				if ( ! $post || 'publish' !== $post->post_status || 'ec_store' === $post->post_type || post_password_required( $post ) ) {
					return '';
				}
				$raw       = (string) $post->post_content;
				$elementor = self::built_with_elementor( $post->ID ) ? (int) $post->ID : 0;
			} else {
				$raw = (string) $section['text'];
			}
			if ( '' === trim( $raw ) && ! $elementor ) {
				return '';
			}
			self::$drawing_own = true;
			$html              = self::draw( $raw, $elementor );
			self::$drawing_own = false;
			if ( self::drawn_empty( $html ) ) {
				return '';
			}
			/**
			 * A section of the store's own as one product shows it ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param string      $html    The content.
			 * @param array       $section own() row.
			 * @param object|null $product The product.
			 */
			return (string) apply_filters( 'wp_easycart_product_sections_own_html', '<div class="wpec-section-own">' . $html . '</div>', $section, $product );
		}

		/**
		 * A section's text or page as the product page shows it ( 6.0.9 ): a page built with Elementor through Elementor ( its post
		 * content is only a plain copy ), else its blocks or paragraphs, then its shortcodes, as the_content's own filters draw them
		 * ( the_content itself is not run: other plugins, and Elementor, hook it for the page being viewed, here the product ). The
		 * store's pages and product blocks show their stand-ins. Printed as WordPress prints a page: the text was checked when it was
		 * saved ( wp_kses_post(), a page by WordPress for authors without unfiltered_html ), and what a shortcode draws is its own
		 * ( a pricing table keeps its data attributes ).
		 *
		 * @param string $raw       The text or the page's content.
		 * @param int    $elementor A page built with Elementor ( 0: none ).
		 * @return string HTML.
		 */
		private static function draw( $raw, $elementor = 0 ) {
			$draw = function () use ( $raw, $elementor ) {
				if ( $elementor && is_callable( array( \Elementor\Plugin::$instance->frontend, 'get_builder_content_for_display' ) ) ) {
					$html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $elementor, true );
					if ( ! self::drawn_empty( $html ) ) {
						return $html;
					}
				}
				$raw = class_exists( 'wp_easycart_buyer_notes' ) ? wp_easycart_buyer_notes::strip( (string) $raw, 'section' ) : (string) $raw;
				if ( function_exists( 'has_blocks' ) && has_blocks( $raw ) ) {
					$raw = wptexturize( do_blocks( $raw ) );
				} else {
					$raw = wpautop( wptexturize( $raw ) );
				}
				$raw = shortcode_unautop( $raw );
				if ( function_exists( 'wp_filter_content_tags' ) ) {
					$raw = wp_filter_content_tags( $raw, 'the_content' );
				}
				return str_replace( ']]>', ']]&gt;', do_shortcode( $raw ) );
			};
			return class_exists( 'wp_easycart_buyer_notes' ) ? wp_easycart_buyer_notes::run( 'section', $draw ) : (string) call_user_func( $draw );
		}

		/** Whether a page is built with Elementor and Elementor can draw it here. */
		private static function built_with_elementor( $post_id ) {
			return 'builder' === get_post_meta( (int) $post_id, '_elementor_edit_mode', true ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->frontend );
		}

		/** Whether drawn HTML shows nothing: no words ( styles and scripts left out ), pictures, video, embeds, tables or forms. */
		private static function drawn_empty( $html ) {
			$html = (string) $html;
			if ( '' === trim( $html ) ) {
				return true;
			}
			if ( preg_match( '/<(img|picture|svg|video|audio|iframe|embed|object|canvas|table|input|button|form|select)\b/i', (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $html ) ) ) {
				return false;
			}
			$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
			return '' === (string) preg_replace( '/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $text );
		}

		/**
		 * Why a section of the store's own that shows a page shows nothing ( 6.0.9: Settings › Products and the product editor say it,
		 * since the product page leaves an empty section out ). Read from the page as saved, so a page whose shortcodes draw nothing
		 * is not found here.
		 *
		 * @since 6.0.9
		 * @param array $section own() row.
		 * @return array Empty when the page shows, else code ( missing | unpublished | password | store | elementor_off | empty |
		 *               blocked ), reason ( it isn't published … ), text ( Shows nothing: reason ) and tags ( the shortcodes it
		 *               can't show, for blocked ).
		 */
		public static function own_problem( $section ) {
			if ( ! is_array( $section ) || 'page' !== $section['source'] ) {
				return array();
			}
			$post = ! empty( $section['page'] ) ? get_post( (int) $section['page'] ) : null;
			$code = '';
			$tags = array();
			if ( ! $post || 'trash' === $post->post_status ) {
				$code = 'missing';
			} elseif ( 'publish' !== $post->post_status ) {
				$code = 'unpublished';
			} elseif ( '' !== (string) $post->post_password ) {
				$code = 'password';
			} elseif ( 'ec_store' === $post->post_type ) {
				$code = 'store';
			} elseif ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
				if ( ! self::built_with_elementor( $post->ID ) ) {
					$code = self::text_empty( $post->post_content ) ? 'elementor_off' : '';
				} else {
					$data = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
					$code = ( is_array( $data ) && $data ) ? '' : 'empty';
				}
			} elseif ( self::text_empty( $post->post_content ) ) {
				$code = 'empty';
			} elseif ( class_exists( 'wp_easycart_buyer_notes' ) ) {
				$tags = wp_easycart_buyer_notes::found( (string) $post->post_content, 'section' );
				if ( $tags ) {
					$rest = (string) preg_replace( '/' . get_shortcode_regex( $tags ) . '/', '', (string) $post->post_content );
					$code = self::text_empty( $rest ) ? 'blocked' : '';
				}
			}
			if ( '' === $code ) {
				return array();
			}
			$reasons = array(
				'missing'       => __( 'its page is gone', 'wp-easycart' ),
				'unpublished'   => __( 'it isn\'t published', 'wp-easycart' ),
				'password'      => __( 'it needs a password', 'wp-easycart' ),
				'store'         => __( 'it\'s one of your store\'s pages, which a section can\'t show', 'wp-easycart' ),
				'elementor_off' => __( 'it was built with Elementor, which is switched off', 'wp-easycart' ),
				'empty'         => __( 'it\'s empty', 'wp-easycart' ),
				/* translators: %s: shortcodes, such as [ec_store] */
				'blocked'       => sprintf( __( 'it only holds %s, which a section can\'t show', 'wp-easycart' ), '[' . implode( '], [', $tags ) . ']' ),
			);
			return array(
				'code'   => $code,
				'reason' => $reasons[ $code ],
				/* translators: %s: why, such as it isn't published */
				'text'   => sprintf( __( 'Shows nothing: %s', 'wp-easycart' ), $reasons[ $code ] ),
				'tags'   => $tags,
			);
		}

		/* ---------------------------------------------------------------- Words */

		/** The English words, also the fallback before a store's language data has the section. */
		public static function phrases() {
			return array(
				'sections_label'       => 'Product details',
				'section_shipping'     => 'Shipping & returns',
				'specs_count'          => '[count] details',
				'specs_one'            => '1 detail',
				'reviews_none'         => 'No reviews yet',
				'reviews_link'         => '[count] reviews',
				'reviews_link_one'     => '1 review',
				'reviews_write'        => 'Write a review',
				'ships_in'             => 'Ships in [days] business days',
				'ships_in_one'         => 'Ships in 1 business day',
				'ships_short'          => 'Ships in [days] days',
				'delivery'             => 'Delivery takes [days] days after it ships.',
				'free_over'            => 'Free shipping on orders over [price]',
				'free_over_short'      => 'Free shipping over [price]',
				'no_ship'              => 'Nothing to ship: you get it right after you order.',
				'returns_free'         => 'Free returns within [days] days',
				'returns_days'         => 'Returns within [days] days',
				'returns_short'        => '[days]-day returns',
				'returns_free_short'   => 'Free returns',
				'returns_any'          => 'Returns accepted at any time',
				'returns_none'         => 'All sales are final',
				'returns_customer'     => 'Return shipping is paid by you.',
				'returns_fee'          => 'Return shipping costs [price].',
				'returns_store'        => 'You can also return it in store.',
				'returns_exchange'     => 'Exchanges and store credit are offered too.',
				'returns_policy_link'  => 'Read the full return policy',
			);
		}

		/**
		 * One phrase as plain text ( the store's wording, else English ), with [tokens] swapped.
		 *
		 * @param string $key   Key in phrases().
		 * @param array  $swaps token => value.
		 * @return string
		 */
		public static function text( $key, $swaps = array() ) {
			$english = self::phrases();
			$text    = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( 'product_sections', $key ) : '';
			$text    = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
			if ( '' === trim( $text ) ) {
				$text = isset( $english[ $key ] ) ? $english[ $key ] : '';
			}
			foreach ( $swaps as $token => $value ) {
				$text = str_replace( '[' . $token . ']', (string) $value, $text );
			}
			return $text;
		}

		/** A section's name: the store's own ( Settings ), else the store's phrase; an own section's title. */
		public static function title( $key, $fallback = '' ) {
			if ( 0 === strpos( (string) $key, 'own-' ) ) {
				$section = self::own_section( $key );
				return ( $section && '' !== $section['title'] ) ? $section['title'] : $fallback;
			}
			$row = self::row( $key );
			if ( $row && '' !== $row['label'] ) {
				return $row['label'];
			}
			return self::default_title( $key, $fallback );
		}

		/** A built-in section's name before the store renames it: the store's phrase ( its language ), else $fallback. */
		public static function default_title( $key, $fallback = '' ) {
			$phrases = array(
				'description'    => array( 'product_details', 'product_details_description' ),
				'specifications' => array( 'product_details', 'product_details_specifications' ),
				'reviews'        => array( 'product_details', 'product_details_customer_reviews' ),
				'safety'         => array( 'product_details', 'product_details_safety_tab' ),
			);
			if ( 'shipping' === $key ) {
				return self::text( 'section_shipping' );
			}
			if ( isset( $phrases[ $key ] ) && function_exists( 'wp_easycart_language' ) ) {
				$text = html_entity_decode( wp_strip_all_tags( (string) wp_easycart_language()->get_text( $phrases[ $key ][0], $phrases[ $key ][1] ) ), ENT_QUOTES, 'UTF-8' );
				if ( '' !== trim( $text ) ) {
					return $text;
				}
			}
			return $fallback;
		}

		/** An icon ( decorative ). */
		public static function icon( $name, $class = 'wpec-section-icon' ) {
			$name = isset( self::ICONS[ $name ] ) ? $name : 'info';
			return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::ICONS[ $name ] . '</svg>';
		}

		/** The icons' names and their words ( the settings card ). */
		public static function icon_names() {
			return array(
				'text'     => __( 'Text', 'wp-easycart' ),
				'list'     => __( 'List', 'wp-easycart' ),
				'truck'    => __( 'Truck', 'wp-easycart' ),
				'return'   => __( 'Return', 'wp-easycart' ),
				'ruler'    => __( 'Ruler', 'wp-easycart' ),
				'shield'   => __( 'Shield', 'wp-easycart' ),
				'star'     => __( 'Star', 'wp-easycart' ),
				'leaf'     => __( 'Leaf', 'wp-easycart' ),
				'info'     => __( 'Info', 'wp-easycart' ),
				'question' => __( 'Question', 'wp-easycart' ),
				'gift'     => __( 'Gift', 'wp-easycart' ),
				'box'      => __( 'Box', 'wp-easycart' ),
				'heart'    => __( 'Heart', 'wp-easycart' ),
				'file'     => __( 'File', 'wp-easycart' ),
			);
		}

		/** Money in the store's format. */
		private static function money( $amount ) {
			return ( isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ) ? (string) $GLOBALS['currency']->get_currency_display( $amount ) : number_format( (float) $amount, 2 );
		}

		/* ---------------------------------------------------------------- Shipping & returns */

		/**
		 * What the store's settings say about shipping and returns ( D4 ), once a request:
		 * - handling: Search & AI › Shipping's handling days ( "1-2" ), transit: its delivery days;
		 * - free_over: the lowest "free over" of the flat rates that apply everywhere else ( zone 0 ) while the store charges
		 *   by named rates; live rates and bands never promise one;
		 * - returns: wp_easycart_return_instructions::policy() ( Search & AI › Returns ).
		 *
		 * @return array handling ( int[]|null ), transit ( int[]|null ), free_over ( float, 0 none ), returns ( array|null ), note.
		 */
		public static function shipping_facts() {
			if ( null !== self::$facts ) {
				return self::$facts;
			}
			global $wpdb;
			$range = function ( $raw ) {
				if ( class_exists( 'wp_easycart_store_schema' ) ) {
					return wp_easycart_store_schema::day_range( (string) $raw );
				}
				return preg_match( '/^\s*(\d{1,3})\s*(?:[-–to]+\s*(\d{1,3}))?\s*$/u', (string) $raw, $m ) ? array( (int) $m[1], isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : (int) $m[1] ) : null;
			};
			$facts = array(
				'ships'     => (bool) get_option( 'ec_option_use_shipping' ),
				'handling'  => $range( get_option( 'ec_option_shipping_handling_days', '' ) ),
				'transit'   => $range( get_option( 'ec_option_shipping_transit_days', '' ) ),
				'free_over' => 0.0,
				'returns'   => null,
				'note'      => self::note(),
			);
			if ( $facts['ships'] ) {
				$method = $wpdb->get_var( 'SELECT shipping_method FROM ec_setting WHERE setting_id = 1' );
				$method = (string) apply_filters( 'wp_easycart_shipping_method', (string) $method );
				if ( 'method' === $method ) {
					$free = $wpdb->get_var( 'SELECT MIN( free_shipping_at ) FROM ec_shippingrate WHERE is_method_based = 1 AND zone_id = 0 AND free_shipping_at > 0' );
					$facts['free_over'] = $free ? (float) $free : 0.0;
				}
			}
			if ( class_exists( 'wp_easycart_return_instructions' ) ) {
				$policy = wp_easycart_return_instructions::policy();
				if ( isset( $policy['policy'] ) && in_array( $policy['policy'], array( 'finite', 'unlimited', 'none' ), true ) ) {
					$facts['returns'] = $policy;
				}
			}
			/**
			 * What Shipping & returns says ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param array $facts ships, handling, transit, free_over, returns, note.
			 */
			self::$facts = (array) apply_filters( 'wp_easycart_product_sections_shipping', $facts );
			return self::$facts;
		}

		/** A day range in words ( "1–2", "3" ). */
		private static function days( $range ) {
			if ( ! is_array( $range ) ) {
				return '';
			}
			return ( (int) $range[0] === (int) $range[1] ) ? (string) (int) $range[0] : (int) $range[0] . '–' . (int) $range[1];
		}

		/** Whether a product goes in the post ( shipping lines apply ). */
		public static function ships( $product ) {
			return ! empty( $product->is_shippable ) && empty( $product->is_download ) && empty( $product->is_giftcard ) && empty( $product->is_donation );
		}

		/**
		 * Shipping & returns for one product: rows ( icon, title, text ), the summary, empty when there is nothing to say.
		 *
		 * @param ec_product $product Product.
		 * @return array rows, summary, link ( the return policy page ), note.
		 */
		public static function shipping_content( $product ) {
			$facts   = self::shipping_facts();
			$rows    = array();
			$summary = array();
			$ships   = self::ships( $product ) && $facts['ships'];
			if ( $ships ) {
				$title = '';
				$text  = array();
				if ( $facts['free_over'] > 0 ) {
					$title     = self::text( 'free_over', array( 'price' => self::money( $facts['free_over'] ) ) );
					$summary[] = self::text( 'free_over_short', array( 'price' => self::money( $facts['free_over'] ) ) );
				}
				if ( $facts['handling'] ) {
					$days = self::days( $facts['handling'] );
					$ship = '1' === $days ? self::text( 'ships_in_one' ) : self::text( 'ships_in', array( 'days' => $days ) );
					if ( '' === $title ) {
						$title = $ship;
					} else {
						$text[] = $ship . '.';
					}
					if ( ! $summary ) {
						$summary[] = self::text( 'ships_short', array( 'days' => $days ) );
					}
				}
				if ( $facts['transit'] ) {
					$text[] = self::text( 'delivery', array( 'days' => self::days( $facts['transit'] ) ) );
				}
				if ( '' !== $title || $text ) {
					$rows[] = array(
						'icon'  => 'truck',
						'title' => '' !== $title ? $title : array_shift( $text ),
						'text'  => implode( ' ', $text ),
					);
				}
			} elseif ( ! empty( $product->is_download ) ) {
				$rows[] = array(
					'icon'  => 'file',
					'title' => self::text( 'no_ship' ),
					'text'  => '',
				);
			}
			$link = '';
			if ( $facts['returns'] ) {
				$r    = $facts['returns'];
				$text = array();
				if ( 'none' === $r['policy'] ) {
					$title     = self::text( 'returns_none' );
					$summary[] = $title;
				} elseif ( 'unlimited' === $r['policy'] ) {
					$title     = self::text( 'returns_any' );
					$summary[] = $title;
				} else {
					$days      = max( 1, (int) $r['days'] );
					$free      = 'free' === $r['fees'];
					$title     = $free ? self::text( 'returns_free', array( 'days' => $days ) ) : self::text( 'returns_days', array( 'days' => $days ) );
					$summary[] = $free ? self::text( 'returns_free_short' ) : self::text( 'returns_short', array( 'days' => $days ) );
				}
				if ( 'none' !== $r['policy'] ) {
					if ( 'customer' === $r['fees'] ) {
						$text[] = self::text( 'returns_customer' );
					} elseif ( 'flat' === $r['fees'] && $r['fee_amount'] > 0 ) {
						$text[] = self::text( 'returns_fee', array( 'price' => self::money( $r['fee_amount'] ) ) );
					}
					if ( in_array( 'store', (array) $r['methods'], true ) ) {
						$text[] = self::text( 'returns_store' );
					}
					if ( array_intersect( array( 'exchange', 'credit' ), (array) $r['outcomes'] ) ) {
						$text[] = self::text( 'returns_exchange' );
					}
				}
				$rows[] = array(
					'icon'  => 'return',
					'title' => $title,
					'text'  => implode( ' ', $text ),
				);
				$link = isset( $r['url'] ) ? (string) $r['url'] : '';
			}
			if ( ! $rows && '' === $facts['note'] ) {
				return array(
					'rows'    => array(),
					'summary' => '',
					'link'    => '',
					'note'    => '',
				);
			}
			return array(
				'rows'    => $rows,
				'summary' => implode( ' · ', array_slice( $summary, 0, 2 ) ),
				'link'    => $link,
				'note'    => $facts['note'],
			);
		}

		/** Shipping & returns as HTML ( '' when there is nothing to say ). */
		public static function shipping_html( $product ) {
			$c = self::shipping_content( $product );
			if ( ! $c['rows'] && '' === $c['note'] ) {
				return '';
			}
			$html = '<div class="wpec-shipping-returns">';
			foreach ( $c['rows'] as $row ) {
				$html .= '<div class="wpec-shipping-row">' . self::icon( $row['icon'], 'wpec-shipping-icon' ) . '<div><strong>' . esc_html( $row['title'] ) . '</strong>' . ( '' !== $row['text'] ? '<span>' . esc_html( $row['text'] ) . '</span>' : '' ) . '</div></div>';
			}
			if ( '' !== $c['note'] ) {
				$html .= '<p class="wpec-shipping-note">' . nl2br( esc_html( $c['note'] ) ) . '</p>';
			}
			if ( '' !== $c['link'] ) {
				$html .= '<p class="wpec-shipping-link"><a href="' . esc_url( $c['link'] ) . '">' . esc_html( self::text( 'returns_policy_link' ) ) . '</a></p>';
			}
			return $html . '</div>';
		}

		/* ---------------------------------------------------------------- Empty text */

		/**
		 * Whether a product's text shows nothing ( '', white space, empty paragraphs or &nbsp; ). Pictures, video, embeds, tables and
		 * shortcodes count as something.
		 *
		 * @since 6.0.9
		 * @param string $html The text as saved.
		 * @return bool
		 */
		public static function text_empty( $html ) {
			$html = stripslashes( (string) $html );
			if ( '' === trim( $html ) ) {
				return true;
			}
			if ( false !== strpos( $html, '[' ) || preg_match( '/<(img|picture|svg|video|audio|iframe|embed|object|canvas|table|hr|input|button|form)\b/i', $html ) ) {
				return false;
			}
			$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
			return '' === (string) preg_replace( '/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $text );
		}

		/**
		 * A Description or Specifications panel the product page leaves out: the product's text shows nothing. Kept while the
		 * panel holds the live editor ( a store manager browsing the store can still fill it in ).
		 *
		 * @since 6.0.9
		 * @param string     $key     description | specifications | reviews.
		 * @param ec_product $product Product.
		 * @param string     $html    The panel as the template printed it.
		 * @return bool
		 */
		public static function panel_empty( $key, $product, $html = '' ) {
			if ( ! in_array( $key, array( 'description', 'specifications' ), true ) || false !== strpos( (string) $html, 'ec_details_edit_buttons' ) ) {
				return false;
			}
			$empty = self::text_empty( isset( $product->{$key} ) ? $product->{$key} : '' );
			/**
			 * Leave a product's Description or Specifications section out when its text shows nothing ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool       $empty   The text shows nothing.
			 * @param string     $key     description | specifications.
			 * @param ec_product $product Product.
			 */
			return (bool) apply_filters( 'wp_easycart_product_section_empty', $empty, $key, $product );
		}

		/**
		 * The sections one product's page shows, for the product editor ( 6.0.9 ): the store's rows in order, each with whether this
		 * product shows it. Built from the product's saved fields ( no panels ), so a section another plugin adds is not listed.
		 *
		 * @since 6.0.9
		 * @param object $product The product row ( product_id, description, specifications, use_customer_reviews, is_shippable … ).
		 * @return array key, title, icon, on ( the store shows it ), shown ( this product shows it ), why ( '' | off | empty | none |
		 *               page: a section of the store's own whose page shows nothing ), check ( description | specifications: the field
		 *               whose text decides ), problem ( for page: own_problem()'s words ).
		 */
		public static function outline( $product ) {
			$out = array();
			if ( ! is_object( $product ) ) {
				return $out;
			}
			$own = self::own_for( $product );
			foreach ( self::saved_list() as $row ) {
				$key     = $row['key'];
				$is_own  = 0 === strpos( $key, 'own-' );
				$section = $is_own ? self::own_section( $key ) : null;
				if ( $is_own && ! $section ) {
					continue;
				}
				$title = '' !== $row['label'] ? $row['label'] : ( $is_own ? (string) $section['title'] : self::title( $key, $key ) );
				$why     = '';
				$check   = '';
				$problem = array();
				if ( ! $row['on'] ) {
					$why = 'off';
				} elseif ( 'description' === $key || 'specifications' === $key ) {
					$check = $key;
					$why   = self::text_empty( isset( $product->{$key} ) ? $product->{$key} : '' ) ? 'empty' : '';
				} elseif ( 'shipping' === $key ) {
					$c   = self::shipping_content( $product );
					$why = ( $c['rows'] || '' !== $c['note'] ) ? '' : 'none';
				} elseif ( 'safety' === $key ) {
					$pid = isset( $product->product_id ) ? (int) $product->product_id : 0;
					$why = ( class_exists( 'wp_easycart_product_safety' ) && wp_easycart_product_safety::applies() && $pid && wp_easycart_product_safety::details( $pid ) ) ? '' : 'none';
				} elseif ( 'reviews' === $key ) {
					$why = empty( $product->use_customer_reviews ) ? 'none' : '';
				} elseif ( $is_own ) {
					$why = in_array( $key, $own, true ) ? '' : 'none';
					if ( '' === $why ) {
						$problem = self::own_problem( $section );
						$why     = $problem ? 'page' : '';
					}
				}
				if ( '' === trim( $title ) ) {
					continue;
				}
				$out[] = array(
					'key'     => $key,
					'title'   => $title,
					'icon'    => $row['icon'],
					'on'      => (bool) $row['on'],
					'shown'   => '' === $why,
					'why'     => $why,
					'check'   => $check,
					'problem' => $problem ? $problem['text'] : '',
				);
			}
			return $out;
		}

		/* ---------------------------------------------------------------- Summaries */

		/** How many label / value lines a product's specifications hold ( list items, else "Label: value" lines ). */
		public static function specs_count( $specifications ) {
			$html = (string) $specifications;
			if ( '' === trim( $html ) || 0 === strpos( $html, '[ec' ) ) {
				return 0;
			}
			$items = preg_match_all( '/<li[\s>]/i', $html );
			if ( $items ) {
				return (int) $items;
			}
			$text  = preg_replace( '/<\s*(br|\/p|\/div|\/tr)\s*\/?>/i', "\n", $html );
			$lines = array_filter( array_map( 'trim', explode( "\n", wp_strip_all_tags( $text ) ) ) );
			$count = 0;
			foreach ( $lines as $line ) {
				if ( preg_match( '/^[^:]{1,40}:\s*\S/u', $line ) ) {
					++$count;
				}
			}
			return $count;
		}

		/** The reviews' average and count ( approved reviews, as the page lists them ). */
		public static function rating( $product ) {
			$rows  = ( isset( $product->reviews ) && is_array( $product->reviews ) ) ? $product->reviews : array();
			$count = count( $rows );
			$sum   = 0;
			foreach ( $rows as $row ) {
				$sum += (int) ( is_object( $row ) ? $row->rating : ( is_array( $row ) && isset( $row['rating'] ) ? $row['rating'] : 0 ) );
			}
			return array(
				'count'   => $count,
				'average' => $count ? round( $sum / $count, 1 ) : 0,
			);
		}

		/**
		 * The link beside the stars near a product's title: "2 reviews" to its Customer reviews section ( D: the stars link to
		 * reviews ). '' while reviews are off for the product or the store hides them.
		 *
		 * @param ec_product $product Product.
		 * @param int|string $rand    The block's id on the page.
		 * @return string
		 */
		public static function reviews_link( $product, $rand ) {
			if ( empty( $product->use_customer_reviews ) || ! self::enabled() ) {
				return '';
			}
			$row = self::row( 'reviews' );
			if ( $row && ! $row['on'] ) {
				return '';
			}
			$r     = self::rating( $product );
			$words = $r['count'] ? ( 1 === $r['count'] ? self::text( 'reviews_link_one' ) : self::text( 'reviews_link', array( 'count' => number_format_i18n( $r['count'] ) ) ) ) : self::text( 'reviews_write' );
			return '<a class="ec_details_reviews_link" href="#reviews" data-wpec-reviews-link data-product-id="' . esc_attr( $product->product_id ) . '" data-rand-id="' . esc_attr( $rand ) . '">' . esc_html( $words ) . '</a>';
		}

		/* ---------------------------------------------------------------- Drawing the area */

		/**
		 * Whether this class draws a product's area ( the templates ask after an extension declined ).
		 *
		 * @param ec_product $product Product.
		 * @param int|string $rand    The block's id on the page.
		 * @param array|null $atts    Shortcode attributes.
		 * @return bool
		 */
		public static function takes( $product, $rand, $atts = array() ) {
			if ( ! is_object( $product ) || ! self::enabled() || self::$drawing_own ) {
				return false;
			}
			self::$own[ (int) $product->product_id . '_' . $rand ] = true;
			return true;
		}

		/** Whether a product block on this page is drawn as sections ( its classic hooks stay quiet ). */
		private static function is_own( $product_id, $rand ) {
			return isset( self::$own[ (int) $product_id . '_' . $rand ] );
		}

		/**
		 * Draw the area ( the templates' end of the tab area while takes() said yes ).
		 *
		 * @param ec_product $product Product.
		 * @param int|string $rand    The block's id on the page.
		 * @param array      $panels  description / specifications / reviews ( wp_easycart_product_tabs_panel() ), addon_tabs.
		 * @param array|null $atts    Shortcode attributes.
		 */
		public static function area( $product, $rand, $panels, $atts = array() ) {
			ob_start();
			do_action( 'wpeasycart_addon_product_details_tab_content', $product->product_id, $rand );
			$panels['addon_panels'] = (string) ob_get_clean();
			if ( ! isset( $panels['addon_tabs'] ) ) {
				$panels['addon_tabs'] = '';
			}
			$addons = self::addon_items( $panels );
			$items  = self::items( $product, $rand, $panels, $addons['items'], is_array( $atts ) ? $atts : array() );
			echo self::render( $items, $product, $rand ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in render(): escaped there, panels as the template printed them.
			echo self::leftovers( $addons, $product, $rand ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- other plugins' markup as they printed it.
		}

		/**
		 * The sections a product shows, in the store's order: key, title, icon, summary, count, html, anchor.
		 *
		 * @param ec_product $product Product.
		 * @param int|string $rand    The block's id on the page.
		 * @param array      $panels  Built-in panels.
		 * @param array      $addons  addon_items()['items'].
		 * @param array      $atts    Shortcode attributes.
		 * @return array
		 */
		public static function items( $product, $rand, $panels, $addons, $atts = array() ) {
			$by_key = array();
			foreach ( array( 'description', 'specifications', 'reviews' ) as $key ) {
				if ( ! empty( $panels[ $key ] ) && is_array( $panels[ $key ] ) && '' !== trim( (string) $panels[ $key ]['html'] ) && ! self::panel_empty( $key, $product, (string) $panels[ $key ]['html'] ) ) {
					$by_key[ $key ] = $panels[ $key ];
				}
			}
			$show_shipping = ! isset( $atts['show_shipping'] ) || $atts['show_shipping'];
			$shipping      = $show_shipping ? self::shipping_html( $product ) : '';
			if ( '' !== $shipping ) {
				$by_key['shipping'] = array(
					'key'  => 'shipping',
					'html' => $shipping,
				);
			}
			$extra = array();
			foreach ( (array) $addons as $item ) {
				$key = 'safety' === $item['addon'] ? 'safety' : $item['key'];
				if ( isset( $by_key[ $key ] ) ) {
					continue;
				}
				$by_key[ $key ] = $item;
				if ( 'safety' !== $key ) {
					$extra[] = $key;
				}
			}
			foreach ( self::own_for( $product ) as $id ) {
				$section = self::own_section( $id );
				$html    = $section ? self::own_html( $section, $product ) : '';
				if ( '' !== $html ) {
					$by_key[ $id ] = array(
						'key'   => $id,
						'title' => $section['title'],
						'html'  => $html,
					);
				}
			}
			$list  = self::saved_list();
			$known = wp_list_pluck( $list, 'key' );
			// Other plugins' sections the store has not placed go before Customer reviews ( reviews stay last ).
			foreach ( $extra as $key ) {
				if ( in_array( $key, $known, true ) ) {
					continue;
				}
				$at = array_search( 'reviews', $known, true );
				$at = false === $at ? count( $list ) : $at;
				array_splice( $list, $at, 0, array( array( 'key' => $key, 'on' => true, 'label' => '', 'icon' => 'info' ) ) );
				array_splice( $known, $at, 0, array( $key ) );
			}
			$items = array();
			$pid   = (int) $product->product_id;
			foreach ( $list as $row ) {
				$key = $row['key'];
				if ( ! $row['on'] || ! isset( $by_key[ $key ] ) ) {
					continue;
				}
				$panel   = $by_key[ $key ];
				$title   = self::title( $key, isset( $panel['title'] ) ? (string) $panel['title'] : '' );
				$summary = '';
				$count   = null;
				if ( '' !== $row['label'] ) {
					$title = $row['label'];
				}
				if ( 'specifications' === $key ) {
					$n       = self::specs_count( isset( $product->specifications ) ? $product->specifications : '' );
					$summary = $n > 1 ? self::text( 'specs_count', array( 'count' => number_format_i18n( $n ) ) ) : ( 1 === $n ? self::text( 'specs_one' ) : '' );
				} elseif ( 'shipping' === $key ) {
					$c       = self::shipping_content( $product );
					$summary = $c['summary'];
				} elseif ( 'reviews' === $key ) {
					$r       = self::rating( $product );
					$count   = $r['count'];
					$summary = $r['count'] ? '★ ' . number_format_i18n( $r['average'], 1 ) . ' (' . number_format_i18n( $r['count'] ) . ')' : self::text( 'reviews_none' );
				}
				if ( '' === trim( $title ) ) {
					continue;
				}
				$items[] = array(
					'key'     => $key,
					'title'   => $title,
					'icon'    => $row['icon'],
					'summary' => $summary,
					'count'   => $count,
					'html'    => (string) $panel['html'],
					'anchor'  => 'wpec-section-' . sanitize_html_class( $key ) . '-' . $pid . '-' . sanitize_html_class( (string) $rand ),
				);
			}
			/**
			 * The sections one product shows ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param array      $items   key, title, icon, summary, count, html, anchor.
			 * @param ec_product $product Product.
			 * @param int|string $rand    The block's id on the page.
			 */
			return (array) apply_filters( 'wp_easycart_product_sections_items', $items, $product, $rand );
		}

		/**
		 * The sections' markup for the store's look.
		 *
		 * @param array      $items   items().
		 * @param ec_product $product Product.
		 * @param int|string $rand    The block's id on the page.
		 * @param string     $look    accordion | tabs | open ( '' = the store's ).
		 * @return string
		 */
		public static function render( $items, $product, $rand, $look = '' ) {
			if ( ! $items ) {
				return '';
			}
			$look  = in_array( $look, self::LOOKS, true ) ? $look : self::look();
			$pid   = (int) $product->product_id;
			$label = self::text( 'sections_label' );
			++self::$areas;
			$chev = '<svg class="wpec-section-chevron" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path d="M3 6l5 5 5-5"/></svg>';
			$html = '<div class="wpec-sections wpec-sections-' . esc_attr( $look ) . '" data-look="' . esc_attr( $look ) . '" data-product-id="' . esc_attr( $pid ) . '" data-rand-id="' . esc_attr( $rand ) . '"' . ( 1 === self::$areas ? ' data-wpec-sections-first="1"' : '' ) . '>';
			if ( 'tabs' === $look && count( $items ) > 1 ) {
				// The tab row ( desktop, with script: ec-store.js shows it and hides the rows' heads ); rows below are the
				// fallback without script and the layout on phones.
				$html .= '<div class="wpec-sections-tablist" role="tablist" aria-label="' . esc_attr( $label ) . '" hidden>';
				foreach ( $items as $i => $item ) {
					$html .= '<button type="button" class="wpec-sections-tab" role="tab" id="' . esc_attr( $item['anchor'] ) . '-tab" aria-controls="' . esc_attr( $item['anchor'] ) . '-body" aria-selected="' . ( 0 === $i ? 'true' : 'false' ) . '" tabindex="' . ( 0 === $i ? '0' : '-1' ) . '" data-key="' . esc_attr( $item['key'] ) . '">' . esc_html( $item['title'] ) . ( null !== $item['count'] ? ' <span class="wpec-sections-count">' . esc_html( number_format_i18n( (int) $item['count'] ) ) . '</span>' : '' ) . '</button>';
				}
				$html .= '</div>';
			}
			if ( 'open' === $look ) {
				if ( count( $items ) > 2 ) {
					$html .= '<nav class="wpec-sections-jump" aria-label="' . esc_attr( $label ) . '">';
					foreach ( $items as $item ) {
						$html .= '<a href="#' . esc_attr( $item['anchor'] ) . '" data-key="' . esc_attr( $item['key'] ) . '">' . esc_html( $item['title'] ) . '</a>';
					}
					$html .= '</nav>';
				}
				foreach ( $items as $item ) {
					$html .= '<section class="wpec-section wpec-section-' . esc_attr( sanitize_html_class( $item['key'] ) ) . '" id="' . esc_attr( $item['anchor'] ) . '" data-key="' . esc_attr( $item['key'] ) . '" aria-labelledby="' . esc_attr( $item['anchor'] ) . '-title">';
					$html .= '<h2 class="wpec-section-heading" id="' . esc_attr( $item['anchor'] ) . '-title">' . self::icon( $item['icon'] ) . '<span class="wpec-section-title">' . esc_html( $item['title'] ) . '</span>' . ( '' !== $item['summary'] ? '<span class="wpec-section-summary">' . esc_html( $item['summary'] ) . '</span>' : '' ) . '</h2>';
					$html .= '<div class="wpec-section-body" id="' . esc_attr( $item['anchor'] ) . '-body">' . $item['html'] . '</div></section>';
				}
				return $html . '</div>';
			}
			$first = 'tabs' === $look ? true : self::first_open();
			foreach ( $items as $i => $item ) {
				$open  = 0 === $i && $first;
				$html .= '<details class="wpec-section wpec-section-' . esc_attr( sanitize_html_class( $item['key'] ) ) . '" id="' . esc_attr( $item['anchor'] ) . '" data-key="' . esc_attr( $item['key'] ) . '"' . ( $open ? ' open' : '' ) . '>';
				$html .= '<summary class="wpec-section-head">' . self::icon( $item['icon'] ) . '<span class="wpec-section-title">' . esc_html( $item['title'] ) . '</span>' . ( '' !== $item['summary'] ? '<span class="wpec-section-summary">' . esc_html( $item['summary'] ) . '</span>' : '' ) . $chev . '</summary>';
				$html .= '<div class="wpec-section-body" id="' . esc_attr( $item['anchor'] ) . '-body"' . ( 'tabs' === $look && count( $items ) > 1 ? ' role="tabpanel" aria-labelledby="' . esc_attr( $item['anchor'] ) . '-tab"' : '' ) . '>' . $item['html'] . '</div></details>';
			}
			return $html . '</div>';
		}

		/** What could not be placed as a section, as it was printed ( other plugins' lone list items and panels ). */
		private static function leftovers( $addons, $product, $rand ) {
			$tabs   = (string) $addons['tabs'];
			$panels = (string) $addons['panels'];
			if ( '' === trim( $tabs . $panels ) ) {
				return '';
			}
			return ( '' !== trim( $tabs ) ? '<ul class="ec_details_tabs" data-product-id="' . esc_attr( $product->product_id ) . '" data-rand-id="' . esc_attr( $rand ) . '">' . $tabs . '</ul>' : '' ) . $panels;
		}

		/* ---------------------------------------------------------------- Shipping & returns and own sections as classic tabs */

		/** Action wpeasycart_addon_product_details_tab: the list items, where this class does not draw the area. */
		public static function classic_tab( $product_id, $rand = '' ) {
			foreach ( self::classic_items( $product_id, $rand ) as $item ) {
				echo '<li class="ec_details_tab ec_details_tab_' . esc_attr( $product_id . '_' . $rand ) . ' ec_details_' . esc_attr( $item['id'] ) . '_tab_link" data-tab-id="' . esc_attr( $item['id'] ) . '">' . esc_html( $item['title'] ) . '</li>';
			}
		}

		/** Action wpeasycart_addon_product_details_tab_content: the panels. */
		public static function classic_panel( $product_id, $rand = '' ) {
			foreach ( self::classic_items( $product_id, $rand ) as $item ) {
				echo '<div class="ec_details_' . esc_attr( $item['id'] ) . '_tab ec_details_' . esc_attr( $item['id'] ) . '_tab_' . esc_attr( $product_id . '_' . $rand ) . '" style="display:none">' . $item['html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shipping_html() escapes; own_html() draws the section's text ( wp_kses_post() on save ) or page as WordPress prints a page.
			}
		}

		/**
		 * The classic tab pairs of a product block where this class does not draw the area ( a store's own copy of the template,
		 * WP EasyCart Tabs, the Elementor Product Tabs widget ): Shipping & returns while on, and the store's own sections the
		 * product shows, in the store's order. id ( data-tab-id ), title, html.
		 *
		 * @param int        $product_id Product.
		 * @param int|string $rand       The block's id on the page.
		 * @return array
		 */
		private static function classic_items( $product_id, $rand ) {
			$at = (int) $product_id . '_' . $rand;
			if ( isset( self::$classic[ $at ] ) ) {
				return self::$classic[ $at ];
			}
			self::$classic[ $at ] = array();
			if ( self::is_own( $product_id, $rand ) || ! self::enabled() || self::$drawing_own ) {
				return array();
			}
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, is_shippable, is_download, is_giftcard, is_donation FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			if ( ! $product ) {
				return array();
			}
			$own   = self::own_for( $product );
			$items = array();
			foreach ( self::saved_list() as $row ) {
				if ( ! $row['on'] ) {
					continue;
				}
				if ( 'shipping' === $row['key'] ) {
					$html = self::shipping_html( $product );
					if ( '' !== $html ) {
						$items[] = array(
							'id'    => 'wpec-shipping',
							'title' => self::title( 'shipping' ),
							'html'  => $html,
						);
					}
				} elseif ( in_array( $row['key'], $own, true ) ) {
					$section = self::own_section( $row['key'] );
					$html    = $section ? self::own_html( $section, $product ) : '';
					if ( '' !== $html && '' !== $section['title'] ) {
						$items[] = array(
							'id'    => 'wpec-' . $row['key'],
							'title' => $section['title'],
							'html'  => $html,
						);
					}
				}
			}
			self::$classic[ $at ] = $items;
			return $items;
		}

		/* ---------------------------------------------------------------- Other plugins' tabs */

		/**
		 * Other plugins' tabs as sections: each li.ec_details_tab[data-tab-id] whose panel ( class ec_details_<id>_tab ) was
		 * printed becomes an item, its name the list item's text and its body the panel as printed with only what hides it taken
		 * off ( display:none, hidden, role, aria-labelledby, tabindex ). Cut from the printed HTML, never re-serialized; anything
		 * that can't be paired is returned as printed. The same rule as WP EasyCart Tabs 3 ( wp_easycart_tabs_storefront::addon_items() ).
		 *
		 * @param array $panels addon_tabs, addon_panels.
		 * @return array items ( key x-<id>, title, addon, html ), tabs ( list items left ), panels ( markup left ).
		 */
		public static function addon_items( $panels ) {
			$tabs   = isset( $panels['addon_tabs'] ) ? (string) $panels['addon_tabs'] : '';
			$others = isset( $panels['addon_panels'] ) ? (string) $panels['addon_panels'] : '';
			$out    = array(
				'items'  => array(),
				'tabs'   => $tabs,
				'panels' => $others,
			);
			if ( '' === trim( $tabs ) || '' === trim( $others ) ) {
				return $out;
			}
			$lis   = self::top_elements( $tabs );
			$boxes = self::top_elements( $others );
			$found = array();
			foreach ( $boxes as $i => $box ) {
				if ( preg_match_all( '/(?:^|\s)ec_details_([A-Za-z0-9_-]+?)_tab(?=\s|$)/', self::attr( $box['attrs'], 'class' ), $m ) ) {
					foreach ( $m[1] as $id ) {
						if ( ! isset( $found[ $id ] ) ) {
							$found[ $id ] = $i;
						}
					}
				}
			}
			$used_li  = array();
			$used_box = array();
			foreach ( $lis as $n => $li ) {
				$id = self::attr( $li['attrs'], 'data-tab-id' );
				if ( 'li' !== $li['tag'] || '' === $id || ! isset( $found[ $id ] ) || isset( $used_box[ $found[ $id ] ] ) ) {
					continue;
				}
				$box   = $boxes[ $found[ $id ] ];
				$title = trim( html_entity_decode( wp_strip_all_tags( substr( $tabs, $li['inner'], $li['close'] - $li['inner'] ) ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' === $title ) {
					continue;
				}
				$used_li[ $n ]             = true;
				$used_box[ $found[ $id ] ] = true;
				$out['items'][]            = array(
					'key'   => 'x-' . strtolower( preg_replace( '/[^A-Za-z0-9_-]/', '', $id ) ),
					'title' => $title,
					'addon' => $id,
					'html'  => self::visible_open_tag( $box ) . substr( $others, $box['end_open'], $box['end'] - $box['end_open'] ),
				);
			}
			if ( ! $out['items'] ) {
				return $out;
			}
			$out['tabs']   = self::without( $tabs, $lis, $used_li );
			$out['panels'] = self::without( $others, $boxes, $used_box );
			return $out;
		}

		/**
		 * The top-level elements of a piece of HTML, as offsets into it ( comments, text and raw text skipped; unclosed
		 * elements end where the HTML ends ).
		 *
		 * @param string $html HTML.
		 * @return array tag, attrs, start, end_open, inner, close, end.
		 */
		private static function top_elements( $html ) {
			$voids = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
			$raw   = array( 'script', 'style', 'textarea', 'title' );
			$len   = strlen( $html );
			$pos   = 0;
			$stack = array();
			$out   = array();
			$open  = null;
			while ( $pos < $len ) {
				$lt = strpos( $html, '<', $pos );
				if ( false === $lt ) {
					break;
				}
				if ( '<!--' === substr( $html, $lt, 4 ) ) {
					$end = strpos( $html, '-->', $lt + 4 );
					$pos = false === $end ? $len : $end + 3;
					continue;
				}
				if ( ! preg_match( '/\G<(\/?)([A-Za-z][A-Za-z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $html, $m, 0, $lt ) ) {
					$pos = $lt + 1;
					continue;
				}
				$after = $lt + strlen( $m[0] );
				$tag   = strtolower( $m[2] );
				if ( '/' === $m[1] ) {
					$at = array_search( $tag, array_reverse( $stack, true ), true );
					if ( false !== $at ) {
						$stack = array_slice( $stack, 0, $at );
						if ( ! $stack && $open ) {
							$open['close'] = $lt;
							$open['end']   = $after;
							$out[]         = $open;
							$open          = null;
						}
					}
					$pos = $after;
					continue;
				}
				if ( ! $stack ) {
					$open = array(
						'tag'      => $tag,
						'attrs'    => $m[3],
						'start'    => $lt,
						'end_open' => $after,
						'inner'    => $after,
						'close'    => $after,
						'end'      => $after,
					);
				}
				$self = '/' === substr( rtrim( $m[3] ), -1 );
				if ( in_array( $tag, $raw, true ) ) {
					$end   = stripos( $html, '</' . $tag, $after );
					$close = false === $end ? $len : $end;
					$gt    = false === $end ? false : strpos( $html, '>', $end );
					$after = false === $gt ? $len : $gt + 1;
					if ( ! $stack && $open ) {
						$open['close'] = $close;
						$open['end']   = $after;
						$out[]         = $open;
						$open          = null;
					}
					$pos = $after;
					continue;
				}
				if ( in_array( $tag, $voids, true ) || $self ) {
					if ( ! $stack && $open ) {
						$out[] = $open;
						$open  = null;
					}
				} else {
					$stack[] = $tag;
				}
				$pos = $after;
			}
			if ( $open ) {
				$open['close'] = $len;
				$open['end']   = $len;
				$out[]         = $open;
			}
			return $out;
		}

		/** One attribute's value from an opening tag's attribute text ( entities decoded ), or ''. */
		private static function attr( $attrs, $name ) {
			foreach ( self::attr_list( $attrs ) as $row ) {
				if ( $name === $row[0] ) {
					return html_entity_decode( (string) $row[1], ENT_QUOTES, 'UTF-8' );
				}
			}
			return '';
		}

		/** An opening tag's attributes: name ( lower case ), value as printed ( null without one ), the text as printed. */
		private static function attr_list( $attrs ) {
			$out = array();
			if ( preg_match_all( '/([^\s=\/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+)))?/', (string) $attrs, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $row ) {
					$value = null;
					foreach ( array( 2, 3, 4 ) as $k ) {
						if ( isset( $row[ $k ] ) && '' !== $row[ $k ] ) {
							$value = $row[ $k ];
						}
					}
					if ( null === $value && false !== strpos( $row[0], '=' ) ) {
						$value = '';
					}
					$out[] = array( strtolower( $row[1] ), $value, $row[0] );
				}
			}
			return $out;
		}

		/** A panel's opening tag, shown: display:none taken out of its style, hidden, role, aria-labelledby and tabindex left out. */
		private static function visible_open_tag( $box ) {
			$tag = '<' . $box['tag'];
			foreach ( self::attr_list( $box['attrs'] ) as $row ) {
				if ( in_array( $row[0], array( 'hidden', 'role', 'aria-labelledby', 'tabindex' ), true ) ) {
					continue;
				}
				if ( 'style' === $row[0] ) {
					$style = trim( preg_replace( '/(^|;)\s*display\s*:\s*none\s*(!\s*important\s*)?(?=;|$)/i', '$1', (string) $row[1] ), " \t\n;" );
					if ( '' !== $style ) {
						$tag .= ' style="' . str_replace( '"', '&quot;', $style ) . '"';
					}
					continue;
				}
				$tag .= ' ' . ( null === $row[1] ? $row[0] : $row[0] . '="' . str_replace( '"', '&quot;', $row[1] ) . '"' );
			}
			return $tag . '>';
		}

		/** HTML without some of its top-level elements. */
		private static function without( $html, $elements, $drop ) {
			$out = '';
			$pos = 0;
			foreach ( $elements as $i => $el ) {
				if ( empty( $drop[ $i ] ) ) {
					continue;
				}
				$out .= substr( $html, $pos, $el['start'] - $pos );
				$pos  = $el['end'];
			}
			return $out . substr( $html, $pos );
		}

		/* ---------------------------------------------------------------- Store Status ( D6 ) */

		/**
		 * A store's own copy of the product template, which keeps the classic tabs ( '' none ). Copies read before 6.0.9 never
		 * call takes(); one that does ( a copy made from 6.0.9 ) draws sections.
		 *
		 * @return string The copy's path.
		 */
		public static function template_copy() {
			if ( ! defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ) {
				return '';
			}
			$file = EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_product_details_page.php';
			if ( ! file_exists( $file ) ) {
				return '';
			}
			$text = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local template file.
			return false === strpos( $text, 'wp_easycart_product_sections' ) ? $file : '';
		}

		/** Store Status ( D6 ): a store's own copy of the product template keeps the classic tabs. */
		public static function store_status_rows() {
			$copy = self::template_copy();
			if ( '' === $copy ) {
				return;
			}
			$text = sprintf(
				/* translators: %s: a file path */
				__( 'Your store has its own copy of the product page template ( %s ), so product pages keep the older tab row instead of the product sections set on Settings › Products. Remove the copy, or copy WP EasyCart’s template again, to use them.', 'wp-easycart' ),
				wp_basename( dirname( $copy ) ) . '/' . wp_basename( $copy )
			);
			echo '<div class="ec_status_warning"><div class="dashicons-before dashicons-warning"></div><span class="ec_status_label">' . esc_html( $text ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=products#pr_details' ) ) . '">' . esc_html__( 'Open Settings › Products', 'wp-easycart' ) . '</a></span></div>';
		}
	}

	wp_easycart_product_sections::init();

endif;
