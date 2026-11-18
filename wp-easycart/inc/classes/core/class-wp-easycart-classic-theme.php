<?php
/**
 * Match my theme for the Classic store ( 6.0.7, Batch 6 of the AI store makeover plan: the café's site wore cream, espresso and green,
 * the store kept white cards, red card prices, its own fonts in capitals and grey labels, and fixing it took 9 KB of CSS ).
 *
 * While Settings › Design › Match my theme is on ( ec_option_match_theme; on for new stores, off for stores that exist until chosen ),
 * the store's colours and fonts come from the theme: 6.1's theme reader ( WP_EasyCart_Tokens: theme.json, the adapters for popular
 * themes, the store's own colours where the theme says nothing, every pair checked for contrast ) prints the --wpec-* tokens,
 * head_content.php writes Main and Second as var( --wpec-main-color ) / var( --wpec-second-color ) and drops the forced store font,
 * and ec-store.css's "Match my theme" block ( body.wpec-match-theme ) gives cards the site's surface and a hairline, titles the
 * heading font with no capitals, prices the text colour ( sale prices the accent ), labels and option names readable sizes,
 * selects a drawn arrow and checkout titles the heading font.
 *
 * Also here: the product page breadcrumb's store link named after the store page, and the store's own CSS in named parts for AI
 * assistants ( get-store-css / update-store-css ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_classic_theme' ) ) :

	/**
	 * Match my theme on the Classic store.
	 */
	class wp_easycart_classic_theme {

		/** The switch ( Settings › Design ). */
		const OPTION = 'ec_option_match_theme';

		/** Card photo shape ( Settings › Design › Product grid ): original | square | portrait | landscape. */
		const SHAPE_OPTION = 'ec_option_card_photo_shape';

		/** The marks around a named part of the store's Custom CSS ( ec_option_custom_css ). */
		const PART_OPEN  = '/* wpec-part: %s */';
		const PART_CLOSE = '/* /wpec-part: %s */';

		/**
		 * Hook in ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		}

		/**
		 * Load 6.1's theme reader ( shared unchanged with the Modern storefront ).
		 *
		 * @return bool Whether it is there.
		 */
		public static function load() {
			if ( ! class_exists( 'WP_EasyCart_Contrast' ) && file_exists( EC_PLUGIN_DIRECTORY . '/inc/storefront/class-wp-easycart-contrast.php' ) ) {
				require_once EC_PLUGIN_DIRECTORY . '/inc/storefront/class-wp-easycart-contrast.php';
			}
			if ( ! class_exists( 'WP_EasyCart_Tokens' ) && file_exists( EC_PLUGIN_DIRECTORY . '/inc/storefront/class-wp-easycart-tokens.php' ) ) {
				require_once EC_PLUGIN_DIRECTORY . '/inc/storefront/class-wp-easycart-tokens.php';
			}
			return class_exists( 'WP_EasyCart_Tokens' ) && class_exists( 'WP_EasyCart_Contrast' );
		}

		/**
		 * Whether the store follows the theme.
		 *
		 * @return bool
		 */
		public static function enabled() {
			$on = '1' === (string) get_option( self::OPTION, '0' );
			/**
			 * Whether the Classic store takes the theme's colours and fonts ( Settings › Design › Match my theme ).
			 *
			 * @since 6.0.7
			 * @param bool $on The setting.
			 */
			return (bool) apply_filters( 'wp_easycart_classic_match_theme', $on ) && self::load();
		}

		/**
		 * New stores start matching their theme ( ec_db_manager::seed_new_store_options() ); add_option() keeps a saved choice.
		 */
		public static function seed_new_store() {
			add_option( self::OPTION, '1' );
		}

		/**
		 * The body class the CSS is scoped to.
		 *
		 * @param array $classes Classes.
		 * @return array
		 */
		public static function body_class( $classes ) {
			if ( ! is_admin() && self::enabled() ) {
				$classes[] = 'wpec-match-theme';
			}
			$shape = self::shape();
			if ( 'original' !== $shape ) {
				$classes[] = 'wpec-card-photo-' . $shape;
			}
			return $classes;
		}

		/**
		 * The card photo shape.
		 *
		 * @return string original | auto | square | portrait | landscape
		 */
		public static function shape() {
			if ( class_exists( 'wp_easycart_product_photo_display' ) ) {
				return wp_easycart_product_photo_display::shape(); /* 6.0.8: Automatic too */
			}
			$shape = sanitize_key( (string) get_option( self::SHAPE_OPTION, 'original' ) );
			return in_array( $shape, array( 'square', 'portrait', 'landscape' ), true ) ? $shape : 'original';
		}

		/**
		 * The tokens Match my theme prints: the theme's, then the store's colours; the store's own font gives way to the theme's.
		 *
		 * @return array key => array( value, source ).
		 */
		public static function values() {
			if ( ! self::load() ) {
				return array();
			}
			$values = WP_EasyCart_Tokens::values( array( 'match' => true ) );
			foreach ( array( 'font-main', 'font-heading', 'button-font-family' ) as $font ) {
				if ( isset( $values[ $font ] ) && 'store' === $values[ $font ][1] ) {
					$values[ $font ] = array( '', 'default' ); /* the theme's own font, which the store's text inherits */
				}
			}
			return $values;
		}

		/**
		 * The CSS that sets the tokens ( head_content.php prints it in place of the store's own :root line ).
		 *
		 * @return string
		 */
		public static function root_css() {
			return self::load() ? WP_EasyCart_Tokens::css( self::values(), ':root:root,body' ) : '';
		}

		/**
		 * Where each colour and font comes from, for Settings › Design and the assistant: key => array( value, source ).
		 *
		 * @return array
		 */
		public static function sources() {
			$out = array();
			foreach ( self::values() as $key => $value ) {
				if ( in_array( $key, array( 'main-color', 'second-color', 'text-color', 'heading-color', 'surface-color', 'panel-color', 'link-color', 'button-bg', 'button-color', 'font-main', 'font-heading' ), true ) ) {
					$out[ $key ] = $value;
				}
			}
			return $out;
		}

		/**
		 * A token value as a store owner reads it: var( --wp--preset--color--contrast ) is "your theme's Contrast color", a font preset its
		 * name, another theme variable "set in your theme", a colour as it is.
		 *
		 * @param string $value Value.
		 * @return string
		 */
		public static function words( $value ) {
			$value = trim( (string) $value );
			if ( preg_match( '/^var\(\s*--wp--preset--color--([a-z0-9-]+)/i', $value, $m ) ) {
				/* translators: %s: the theme's color name */
				return sprintf( __( 'your theme’s %s color', 'wp-easycart' ), ucwords( str_replace( '-', ' ', $m[1] ) ) );
			}
			if ( preg_match( '/^var\(\s*--wp--preset--font-family--([a-z0-9-]+)/i', $value, $m ) ) {
				return ucwords( str_replace( '-', ' ', $m[1] ) );
			}
			if ( 0 === strpos( $value, 'var(' ) ) {
				return __( 'set in your theme', 'wp-easycart' );
			}
			return $value;
		}

		/**
		 * What shoppers see, as far as the server can read the colours ( a colour from the theme's CSS variable is read in the browser ):
		 * the card, the price, the sale price and the button.
		 *
		 * @return array part => array( color, background, ratio ) ( '' where it is the theme's CSS variable ).
		 */
		public static function preview() {
			if ( ! self::load() ) {
				return array();
			}
			$values = self::values();
			$guard  = WP_EasyCart_Tokens::guard( $values );
			$values = $guard['values'];
			$read   = function ( $token ) use ( $values ) {
				$color = WP_EasyCart_Tokens::color_of( $token, $values );
				return $color ? WP_EasyCart_Contrast::hex( $color ) : '';
			};
			$panel  = WP_EasyCart_Tokens::panel( $values );
			$panel  = $panel ? WP_EasyCart_Contrast::hex( $panel ) : '';
			$page   = $read( 'surface-color' ); /* the cards are see-through, so the site's background is what they show */
			$panel  = '' !== $page ? $page : $panel;
			$pair   = function ( $fg, $bg ) {
				if ( '' === $fg || '' === $bg ) {
					return null;
				}
				return round( WP_EasyCart_Contrast::ratio( WP_EasyCart_Contrast::parse( $fg ), WP_EasyCart_Contrast::parse( $bg ) ), 2 );
			};
			$price   = $read( 'price-color' );
			$sale    = $read( 'sale-price-color' );
			$button  = $read( 'button-bg' );
			$on_btn  = $read( 'button-color' );
			$out     = array(
				'card'       => array(
					'background' => $panel,
					'border'     => $read( 'border-color' ),
				),
				'price'      => array(
					'color'      => $price,
					'background' => $panel,
					'ratio'      => $pair( $price, $panel ),
				),
				'sale_price' => array(
					'color'      => $sale,
					'background' => $panel,
					'ratio'      => $pair( $sale, $panel ),
				),
				'button'     => array(
					'color'      => $on_btn,
					'background' => $button,
					'ratio'      => $pair( $on_btn, $button ),
				),
			);
			$moved = array();
			foreach ( (array) $guard['report'] as $entry ) {
				if ( isset( $entry['to'] ) ) {
					$moved[] = $entry; /* a colour the guard made readable */
				}
			}
			if ( $moved ) {
				$out['moved'] = $moved;
			}
			return $out;
		}

		/**
		 * The product page breadcrumb's store link: the store page's title while the words are the default ( "Shop", which named the
		 * café's "Store" page wrongly ), else the store's own words.
		 *
		 * @return string Plain text.
		 */
		public static function store_crumb() {
			$words = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( 'product_details', 'product_details_store_link' ) : '';
			if ( '' !== $words && 'shop' !== strtolower( trim( $words ) ) ) {
				return $words;
			}
			$page  = (int) get_option( 'ec_option_storepage' );
			$title = $page ? trim( wp_strip_all_tags( get_the_title( $page ) ) ) : '';
			return '' !== $title ? $title : ( '' !== $words ? $words : __( 'Store', 'wp-easycart' ) );
		}

		/* ---- The store's Custom CSS in named parts ( AI assistants ) ---- */

		/**
		 * A part's name as it is written in its marks.
		 *
		 * @param string $name Name.
		 * @return string '' when no name is left.
		 */
		public static function part_name( $name ) {
			$name = strtolower( trim( preg_replace( '/[^a-zA-Z0-9 _-]+/', '', (string) $name ) ) );
			return substr( preg_replace( '/\s+/', ' ', $name ), 0, 60 );
		}

		/**
		 * The store's Custom CSS split into its named parts and the rest.
		 *
		 * @param string|null $css The CSS ( the option when null ).
		 * @return array array( 'parts' => name => css, 'rest' => css written outside any part ).
		 */
		public static function parts( $css = null ) {
			$css   = null === $css ? (string) get_option( 'ec_option_custom_css', '' ) : (string) $css;
			$parts = array();
			$rest  = preg_replace_callback(
				'#/\* wpec-part: ([a-z0-9 _-]+) \*/\R?(.*?)\R?/\* /wpec-part: \1 \*/\R?#s',
				function ( $m ) use ( &$parts ) {
					$parts[ $m[1] ] = $m[2];
					return '';
				},
				$css
			);
			return array(
				'parts' => $parts,
				'rest'  => trim( (string) $rest ),
			);
		}

		/**
		 * The Custom CSS with one part added, replaced or taken out ( '' ), the others and the rest kept as they are.
		 *
		 * @param string $name Part.
		 * @param string $css  Its CSS, '' to take it out.
		 * @return string
		 */
		public static function with_part( $name, $css ) {
			$all   = (string) get_option( 'ec_option_custom_css', '' );
			$name  = self::part_name( $name );
			$block = sprintf( self::PART_OPEN, $name ) . "\n" . trim( (string) $css ) . "\n" . sprintf( self::PART_CLOSE, $name );
			$found = false;
			$out   = preg_replace_callback(
				'#/\* wpec-part: ' . preg_quote( $name, '#' ) . ' \*/\R?.*?\R?/\* /wpec-part: ' . preg_quote( $name, '#' ) . ' \*/(\R?)#s',
				function ( $m ) use ( $block, $css, &$found ) {
					$found = true;
					return '' === trim( (string) $css ) ? '' : $block . $m[1];
				},
				$all,
				1
			);
			if ( ! $found && '' !== trim( (string) $css ) ) {
				$out = rtrim( $all ) . ( '' === trim( $all ) ? '' : "\n\n" ) . $block . "\n";
			}
			return (string) $out;
		}

		/**
		 * Why a part's CSS can't be saved, or ''.
		 *
		 * @param string $css CSS.
		 * @return string
		 */
		public static function css_problem( $css ) {
			$css = (string) $css;
			if ( strlen( $css ) > 20000 ) {
				return __( 'A part holds at most 20,000 characters.', 'wp-easycart' );
			}
			if ( preg_match( '#</?\s*style|<\s*script|<\?#i', $css ) ) {
				return __( 'CSS can’t close the style block or hold a script.', 'wp-easycart' );
			}
			if ( preg_match( '#wpec-part:#', $css ) ) {
				return __( 'CSS can’t hold another part’s marks.', 'wp-easycart' );
			}
			$bare = preg_replace( '#/\*.*?\*/#s', '', $css );
			$bare = preg_replace( '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/s', '""', $bare );
			if ( substr_count( $bare, '{' ) !== substr_count( $bare, '}' ) ) {
				return __( 'Its braces don’t pair up ( a { without its } ).', 'wp-easycart' );
			}
			$depth = 0;
			foreach ( str_split( $bare ) as $char ) {
				$depth += '{' === $char ? 1 : ( '}' === $char ? -1 : 0 );
				if ( $depth < 0 ) {
					return __( 'Its braces don’t pair up ( a } before its { ).', 'wp-easycart' );
				}
			}
			if ( preg_match_all( '#url\(\s*([\'"]?)([^\'")]*)\1\s*\)#i', $css, $urls ) ) {
				$home = wp_parse_url( home_url(), PHP_URL_HOST );
				foreach ( $urls[2] as $url ) {
					$host = wp_parse_url( trim( $url ), PHP_URL_HOST );
					if ( preg_match( '#^\s*(?:javascript|data):#i', $url ) || ( $host && strtolower( (string) $host ) !== strtolower( (string) $home ) ) ) {
						/* translators: %s: address */
						return sprintf( __( 'url() may only load files from this site, not %s.', 'wp-easycart' ), $url );
					}
				}
			}
			if ( preg_match( '#@import#i', $bare ) ) {
				return __( '@import loads CSS from elsewhere: copy the rules in instead.', 'wp-easycart' );
			}
			return '';
		}

		/**
		 * The store's main classes, so an assistant can write CSS without the plugin's source: class => what it is.
		 *
		 * @return array
		 */
		public static function classes() {
			return array(
				'body.wpec-match-theme'        => __( 'On every page while Match my theme is on.', 'wp-easycart' ),
				'.ec_product_page'             => __( 'The store page ( the product list ).', 'wp-easycart' ),
				'.ec_product_li'               => __( 'One product card in the list.', 'wp-easycart' ),
				'.ec_product_type1 … 6'        => __( 'A card in each of the six grid styles ( Settings › Design › Product grid ).', 'wp-easycart' ),
				'.ec_product_title_type1 … 5'  => __( 'A card\'s product name.', 'wp-easycart' ),
				'.ec_price_type1 … 5'          => __( 'A card\'s price.', 'wp-easycart' ),
				'.ec_list_price_type1 … 5'     => __( 'A card\'s struck-through regular price.', 'wp-easycart' ),
				'.ec_product_addtocart'        => __( 'A card\'s button.', 'wp-easycart' ),
				'.ec_product_page_sort select' => __( 'The sort menu above the list.', 'wp-easycart' ),
				'.ec_product_details_page'     => __( 'The product page.', 'wp-easycart' ),
				'.ec_details_title'            => __( 'The product page\'s name.', 'wp-easycart' ),
				'.ec_details_price'            => __( 'The product page\'s price.', 'wp-easycart' ),
				'.ec_details_option_label'     => __( 'An option\'s label on the product page.', 'wp-easycart' ),
				'.ec_details_option_data select' => __( 'An option\'s dropdown.', 'wp-easycart' ),
				'.ec_details_add_to_cart > input' => __( 'The product page\'s Add to cart button.', 'wp-easycart' ),
				'.ec_details_breadcrumbs'      => __( 'The product page\'s breadcrumbs.', 'wp-easycart' ),
				'.ec_details_magbox'           => __( 'The hover zoom box beside the photo.', 'wp-easycart' ),
				'.ec_cart_page'                => __( 'The cart and every checkout step.', 'wp-easycart' ),
				'.ec_cart_header'              => __( 'A checkout section\'s title.', 'wp-easycart' ),
				'.ec_cart_button'              => __( 'A checkout button.', 'wp-easycart' ),
				'.ec_cart_input_row'           => __( 'A checkout field with its label.', 'wp-easycart' ),
				'.ec_cart_option_row'          => __( 'A shipping or payment choice.', 'wp-easycart' ),
				'.ec_account_page'             => __( 'My Account.', 'wp-easycart' ),
				'--wpec-main-color'            => __( 'The accent ( buttons, links ); also --wpec-second-color ( hover ), --wpec-text-color, --wpec-panel-color, --wpec-border-color, --wpec-font-main, --wpec-font-heading.', 'wp-easycart' ),
			);
		}
	}

endif;
