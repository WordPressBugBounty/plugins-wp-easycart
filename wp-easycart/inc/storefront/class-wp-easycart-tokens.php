<?php
/**
 * Design tokens ( WP EasyCart 6.1, the Modern storefront ).
 *
 * One documented list of --wpec-* CSS variables. The names are the ones WP EasyCart's Elementor widgets already read ( the Site Settings
 * tab, class-wp-easycart-elementor-dynamic-kit-tab.php ) and Classic prints ( head_content.php ), so unstyled widgets follow the
 * Store Designer on a Modern store. A token's value comes from, first to last:
 *
 * 1. the design's own choice ( style.tokens in the design record );
 * 2. Match my theme ( style.match, on unless the design turns it off ): the theme's own colours and fonts, written as references to
 *    the theme's CSS variables where it has them ( var( --ast-global-color-0, #046bd2 ) ), so they follow the Customizer and the
 *    Site Editor as the merchant changes them;
 * 3. the store's Classic settings ( Main color, Second color, the dark background switch, the font );
 * 4. the default.
 *
 * Every value is checked before it is printed ( sanitize() ): no way out of the declaration, the style block or into a url().
 *
 * @package WP EasyCart
 * @since 6.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_EasyCart_Tokens' ) ) :

	/**
	 * The --wpec-* tokens: their list, where each value comes from, and the CSS that sets them.
	 */
	class WP_EasyCart_Tokens {

		/**
		 * The resolved values this request, by design.
		 *
		 * @var array
		 */
		private static $values = array();

		/**
		 * The colours Modern works out from others, kept readable where the browser can ( CSS relative colours, inside @supports ):
		 * text in the accent ( links, sale prices ) is darkened while it is too light to read on a light panel ( lightened on a store
		 * with the dark background ), and the text on a fill ( badges, buttons ) is white or black, whichever reads, so the fill keeps
		 * its colour. Only for tokens at their defaults: a colour the design, the theme or the store chose is printed as it is. Found
		 * on Divi, whose accent ( #2ea3f2 ) gave the sale line and the badges 2.7:1. token => array( text | ink, the colour it comes
		 * from or sits on ).
		 *
		 * @var array
		 */
		const READABLE = array(
			'link-color'         => array( 'text', '--wpec-main-color' ),
			'sale-price-color'   => array( 'text', '--wpec-main-color' ),
			'badge-color'        => array( 'ink', '--wpec-badge-bg' ),
			'button-color'       => array( 'ink', '--wpec-button-bg' ),
			'button-hover-color' => array( 'ink', '--wpec-button-hover-bg' ),
		);

		/**
		 * The browsers that read the readable colours ( relative colour syntax with math in a channel ).
		 *
		 * @var string
		 */
		const READABLE_SUPPORTS = '(color:oklch(from red clamp(0,(0.58 - l) * 1000,1) 0 0))';

		/**
		 * The contrast guard's pairs: a colour token => array( what it sits on: panel ( the panels, over the page's background ) or
		 * another token, the WCAG ratio it must reach: 4.5 for text, 3 for the focus ring ). guard() checks every pair whose colours it
		 * can read and moves the first colour only as far as it must; design/modern/contrast.js checks the rest in the browser.
		 *
		 * @var array
		 */
		const CONTRAST = array(
			'text-color'          => array( 'panel', 4.5 ),
			'heading-color'       => array( 'panel', 4.5 ),
			'muted-color'         => array( 'panel', 4.5 ),
			'link-color'          => array( 'panel', 4.5 ),
			'price-color'         => array( 'panel', 4.5 ),
			'sale-price-color'    => array( 'panel', 4.5 ),
			'regular-price-color' => array( 'panel', 4.5 ),
			'success-color'       => array( 'panel', 4.5 ),
			'error-color'         => array( 'panel', 4.5 ),
			'badge-color'         => array( 'badge-bg', 4.5 ),
			'button-color'        => array( 'button-bg', 4.5 ),
			'button-hover-color'  => array( 'button-hover-bg', 4.5 ),
			'focus-color'         => array( 'panel', 3 ),
		);

		/**
		 * The strongest tint Modern sets text on: the text colour over the panel at 8% ( color-mix( in srgb, currentColor 8%, the panel ):
		 * notices, cart lines, the account's boxes ). A colour checked against the panel is checked against that tint too and the worse
		 * one decides, so a colour the guard moves to 4.5:1 is not 4.3:1 inside a box ( Stage 10, piece 102: Divi's link colour, moved
		 * to #007cc1, read 4.28:1 on the order's details ).
		 *
		 * @var float
		 */
		const TEXT_TINT = 0.08;

		/**
		 * Hook in ( from inc/storefront/load.php ).
		 */
		public static function init() {
			add_action( 'wp_head', array( __CLASS__, 'print_tokens' ), 7 );
			add_filter( 'wp_easycart_storefront_script_config', array( __CLASS__, 'script_config' ) );
		}

		/**
		 * The contrast guard's pairs for the page script ( design/modern/contrast.js checks the ones guard() could not read ).
		 *
		 * @param array $config What the Modern scripts read from the page.
		 * @return array
		 */
		public static function script_config( $config ) {
			$config             = (array) $config;
			$config['contrast'] = array( 'pairs' => self::contrast_pairs() );
			return $config;
		}

		/**
		 * Every token: key ( the variable without --wpec- ) => type, default, label. Derived tokens default to another token. Text and
		 * borders default to the theme's own text colour ( currentColor ); an empty default is not printed, so a part's own fallback
		 * ( inherit, for the fonts ) keeps the theme's.
		 *
		 * @return array
		 */
		public static function catalog() {
			$catalog = array(
				'main-color'            => array( 'color', '#222222', __( 'Accent', 'wp-easycart' ) ),
				'second-color'          => array( 'color', '#666666', __( 'Second accent', 'wp-easycart' ) ),
				'text-color'            => array( 'color', 'currentColor', __( 'Text', 'wp-easycart' ) ),
				'heading-color'         => array( 'color', 'currentColor', __( 'Headings', 'wp-easycart' ) ),
				'muted-color'           => array( 'color', 'color-mix(in srgb, currentColor 68%, transparent)', __( 'Secondary text', 'wp-easycart' ) ),
				'link-color'            => array( 'color', 'var(--wpec-main-color)', __( 'Links', 'wp-easycart' ) ),
				'surface-color'         => array( 'color', 'transparent', __( 'Background', 'wp-easycart' ) ),
				'panel-color'           => array( 'color', '#ffffff', __( 'Panels', 'wp-easycart' ) ),
				'border-color'          => array( 'color', 'color-mix(in srgb, currentColor 16%, transparent)', __( 'Borders', 'wp-easycart' ) ),
				'focus-color'           => array( 'color', 'var(--wpec-main-color)', __( 'Focus ring', 'wp-easycart' ) ),
				'success-color'         => array( 'color', '#1d6837', __( 'Success', 'wp-easycart' ) ),
				'error-color'           => array( 'color', 'rgb(122,9,22)', __( 'Error', 'wp-easycart' ) ),
				'price-color'           => array( 'color', 'var(--wpec-text-color)', __( 'Price', 'wp-easycart' ) ),
				'sale-price-color'      => array( 'color', 'var(--wpec-main-color)', __( 'Sale price', 'wp-easycart' ) ),
				'regular-price-color'   => array( 'color', 'var(--wpec-muted-color)', __( 'Regular price ( struck through )', 'wp-easycart' ) ),
				'badge-bg'              => array( 'color', 'var(--wpec-main-color)', __( 'Badge background', 'wp-easycart' ) ),
				'badge-color'           => array( 'color', '#ffffff', __( 'Badge text', 'wp-easycart' ) ),
				'button-bg'             => array( 'color', 'var(--wpec-main-color)', __( 'Button background', 'wp-easycart' ) ),
				'button-color'          => array( 'color', '#ffffff', __( 'Button text', 'wp-easycart' ) ),
				'button-hover-bg'       => array( 'color', 'var(--wpec-second-color)', __( 'Button background on hover', 'wp-easycart' ) ),
				'button-hover-color'    => array( 'color', 'var(--wpec-button-color)', __( 'Button text on hover', 'wp-easycart' ) ),
				'button-radius'         => array( 'size', '4px', __( 'Button corners', 'wp-easycart' ) ),
				'button-font-family'    => array( 'font', '', __( 'Button font', 'wp-easycart' ) ),
				'button-font-size'      => array( 'size', '1rem', __( 'Button text size', 'wp-easycart' ) ),
				'button-font-weight'    => array( 'number', '600', __( 'Button text weight', 'wp-easycart' ) ),
				'button-text-transform' => array( 'keyword', 'none', __( 'Button capitals', 'wp-easycart' ) ),
				'button-letter-spacing' => array( 'size', 'normal', __( 'Button letter spacing', 'wp-easycart' ) ),
				'font-main'             => array( 'font', '', __( 'Text font', 'wp-easycart' ) ),
				'font-heading'          => array( 'font', '', __( 'Headings font', 'wp-easycart' ) ),
				'radius'                => array( 'size', '8px', __( 'Card corners', 'wp-easycart' ) ),
				'gap'                   => array( 'size', '1.5rem', __( 'Space between items', 'wp-easycart' ) ),
			);
			/**
			 * The design tokens: key ( --wpec-<key> ) => array( type color | font | size | number | keyword, default, label ).
			 *
			 * @since 6.1.0
			 *
			 * @param array $catalog The tokens.
			 */
			return (array) apply_filters( 'wp_easycart_storefront_tokens', $catalog );
		}

		/**
		 * The store's Classic look as tokens ( Settings › Design ), so a store keeps its colours when it moves to Modern.
		 *
		 * @return array key => value.
		 */
		public static function store() {
			$out  = array();
			$main = (string) get_option( 'ec_option_details_main_color' );
			$sec  = (string) get_option( 'ec_option_details_second_color' );
			$font = (string) get_option( 'ec_option_font_main' );
			$dark = (bool) get_option( 'ec_option_use_dark_bg' );
			$hex  = '/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/';
			if ( preg_match( $hex, $main ) ) {
				$out['main-color'] = $main;
			}
			if ( preg_match( $hex, $sec ) ) {
				$out['second-color'] = $sec;
			}
			if ( $dark ) {
				$out['text-color']    = '#ffffff';
				$out['muted-color']   = '#cccccc';
				$out['panel-color']   = 'rgba(255,255,255,.06)';
				$out['surface-color'] = '#111111';
				$out['border-color']  = 'rgba(255,255,255,.2)';
				$out['error-color']   = '#ffb4b4';
			}
			if ( $font ) { // As Classic reads it: '0' and '' mean no font.
				$family           = 'custom' === $font ? (string) get_option( 'ec_option_font_custom' ) : $font;
				$out['font-main'] = '"' . str_replace( '"', '', $family ) . '", sans-serif';
			}
			return $out;
		}

		/**
		 * Match my theme: what the active theme says about its colours and fonts.
		 *
		 * @return array key => array( value, source ).
		 */
		public static function theme() {
			$found = array();
			foreach ( self::theme_json() as $key => $value ) {
				$found[ $key ] = array( $value, 'theme.json' );
			}
			$template = strtolower( (string) get_template() );
			$adapter  = self::adapters();
			if ( isset( $adapter[ $template ] ) ) {
				foreach ( $adapter[ $template ][1] as $key => $variable ) {
					$found[ $key ] = array( 'var(' . $variable . ')', $adapter[ $template ][0] );
				}
			}
			/**
			 * Match my theme's guesses: key => array( value, source label ). A theme can answer for itself here.
			 *
			 * @since 6.1.0
			 *
			 * @param array  $found    The guesses so far ( theme.json, then a built-in adapter for the theme ).
			 * @param string $template The parent theme's folder, lower case.
			 */
			$found = apply_filters( 'wp_easycart_storefront_theme_match', $found, $template );
			$out   = array();
			foreach ( (array) $found as $key => $guess ) {
				$guess = array_values( (array) $guess );
				$value = isset( $guess[0] ) ? self::sanitize( $key, $guess[0] ) : '';
				if ( '' !== $value ) {
					$out[ $key ] = array( $value, isset( $guess[1] ) ? (string) $guess[1] : '' );
				}
			}
			return $out;
		}

		/**
		 * The themes Match my theme knows by name: parent theme folder => array( source label, token => the theme's CSS variable ).
		 * Each name was read off the theme's own pages ( harness 610/theme_tokens_probe.js, 2026-10-07 ) and is set on html or body,
		 * where the tokens are declared. A theme keeps its values in these variables as the merchant changes them in its Customizer.
		 *
		 * @return array
		 */
		public static function adapters() {
			return array(
				'astra'           => array(
					'Astra',
					array(
						'main-color'    => '--ast-global-color-0',
						'second-color'  => '--ast-global-color-1',
						'link-color'    => '--ast-global-color-0',
						'heading-color' => '--ast-global-color-2',
						'text-color'    => '--ast-global-color-3',
						'surface-color' => '--ast-global-color-primary',
						'panel-color'   => '--ast-global-color-4',
						'border-color'  => '--ast-global-color-subtle-background',
					),
				),
				'kadence'         => array(
					'Kadence',
					array(
						'main-color'         => '--global-palette1',
						'second-color'       => '--global-palette2',
						'link-color'         => '--global-palette1',
						'heading-color'      => '--global-palette3',
						'text-color'         => '--global-palette4',
						'muted-color'        => '--global-palette6',
						'border-color'       => '--global-palette7',
						'surface-color'      => '--global-palette8',
						'panel-color'        => '--global-palette9',
						'button-bg'          => '--global-palette-btn-bg',
						'button-color'       => '--global-palette-btn',
						'button-hover-bg'    => '--global-palette-btn-bg-hover',
						'button-hover-color' => '--global-palette-btn-hover',
						'font-main'          => '--global-body-font-family',
					),
				),
				'blocksy'         => array(
					'Blocksy',
					array(
						'main-color'         => '--theme-palette-color-1',
						'second-color'       => '--theme-palette-color-2',
						'link-color'         => '--theme-link-initial-color',
						'heading-color'      => '--theme-palette-color-4',
						'text-color'         => '--theme-text-color',
						'border-color'       => '--theme-palette-color-5',
						'surface-color'      => '--theme-palette-color-7',
						'panel-color'        => '--theme-palette-color-8',
						'button-bg'          => '--theme-button-background-initial-color',
						'button-color'       => '--theme-button-text-initial-color',
						'button-hover-bg'    => '--theme-button-background-hover-color',
						'button-hover-color' => '--theme-button-text-hover-color',
						'button-font-size'   => '--theme-button-font-size',
						'button-font-weight' => '--theme-button-font-weight',
						'font-main'          => '--theme-font-family',
					),
				),
				'generatepress'   => array(
					'GeneratePress',
					array(
						'main-color'    => '--accent',
						'link-color'    => '--accent',
						'heading-color' => '--contrast',
						'text-color'    => '--contrast',
						'muted-color'   => '--contrast-2',
						'border-color'  => '--contrast-3',
						'surface-color' => '--base-2',
						'panel-color'   => '--base-3',
					),
				),
				'neve'            => array(
					'Neve',
					array(
						'main-color'         => '--nv-primary-accent',
						'second-color'       => '--nv-secondary-accent',
						'link-color'         => '--nv-primary-accent',
						'text-color'         => '--nv-text-color',
						'surface-color'      => '--nv-site-bg',
						'panel-color'        => '--nv-site-bg',
						'button-bg'          => '--primarybtnbg',
						'button-color'       => '--primarybtncolor',
						'button-hover-bg'    => '--primarybtnhoverbg',
						'button-hover-color' => '--primarybtnhovercolor',
						'button-radius'      => '--primarybtnborderradius',
					),
				),
				'oceanwp'         => array(
					'OceanWP',
					array(
						'main-color'         => '--owp-primary-color',
						'second-color'       => '--owp-primary-color-hover',
						'link-color'         => '--owp-link-color',
						'button-bg'          => '--owp-button-bg-color',
						'button-hover-bg'    => '--owp-button-bg-color-hover',
						'button-font-weight' => '--owp-button-font-weight',
					),
				),
				'twentytwentyone' => array(
					'Twenty Twenty-One',
					array(
						'main-color'    => '--global--color-primary',
						'second-color'  => '--global--color-secondary',
						'link-color'    => '--global--color-primary',
						'heading-color' => '--global--color-primary',
						'text-color'    => '--global--color-primary',
						'surface-color' => '--global--color-background',
						'panel-color'   => '--global--color-background',
						'border-color'  => '--form--border-color',
						'button-bg'     => '--button--color-background',
						'button-color'  => '--button--color-text',
						'font-main'     => '--global--font-secondary',
						'font-heading'  => '--global--font-primary',
					),
				),
				'divi'            => array(
					'Divi',
					array(
						'main-color'    => '--gcid-primary-color',
						'second-color'  => '--gcid-secondary-color',
						'link-color'    => '--gcid-link-color',
						'heading-color' => '--gcid-heading-color',
						'text-color'    => '--gcid-body-color',
						'font-main'     => '--et_global_body_font',
						'font-heading'  => '--et_global_heading_font',
					),
				),
				'hello-elementor' => array(
					__( 'Elementor Site Settings', 'wp-easycart' ),
					array(
						'main-color'    => '--e-global-color-accent',
						'second-color'  => '--e-global-color-secondary',
						'link-color'    => '--e-global-color-accent',
						'heading-color' => '--e-global-color-primary',
						'text-color'    => '--e-global-color-text',
						'font-main'     => '--e-global-typography-text-font-family',
						'font-heading'  => '--e-global-typography-primary-font-family',
					),
				),
			);
		}

		/**
		 * The theme's theme.json styles ( merged with the merchant's Site Editor changes ), when the theme has a theme.json.
		 *
		 * @return array key => value.
		 */
		public static function theme_json() {
			if ( ! function_exists( 'wp_get_global_styles' ) || ! function_exists( 'wp_theme_has_theme_json' ) || ! wp_theme_has_theme_json() ) {
				return array();
			}
			$map = array(
				'text-color'         => array( 'color', 'text' ),
				'surface-color'      => array( 'color', 'background' ),
				'link-color'         => array( 'elements', 'link', 'color', 'text' ),
				'heading-color'      => array( 'elements', 'heading', 'color', 'text' ),
				'button-bg'          => array( 'elements', 'button', 'color', 'background' ),
				'button-color'       => array( 'elements', 'button', 'color', 'text' ),
				'button-radius'      => array( 'elements', 'button', 'border', 'radius' ),
				'button-font-family' => array( 'elements', 'button', 'typography', 'fontFamily' ),
				'font-main'          => array( 'typography', 'fontFamily' ),
				'font-heading'       => array( 'elements', 'heading', 'typography', 'fontFamily' ),
			);
			$out = array();
			foreach ( $map as $key => $path ) {
				$value = wp_get_global_styles( $path );
				if ( is_string( $value ) && '' !== $value && 'currentColor' !== $value ) {
					$out[ $key ] = self::preset( $value );
				}
			}
			if ( isset( $out['button-bg'] ) ) {
				$out['main-color'] = $out['button-bg'];
			} elseif ( isset( $out['link-color'] ) ) {
				$out['main-color'] = $out['link-color'];
			}
			return $out;
		}

		/**
		 * A theme.json value as CSS: var:preset|color|base → var(--wp--preset--color--base).
		 *
		 * @param string $value The value.
		 * @return string
		 */
		public static function preset( $value ) {
			if ( 0 === strpos( $value, 'var:' ) ) {
				return 'var(--wp--' . str_replace( '|', '--', substr( $value, 4 ) ) . ')';
			}
			return $value;
		}

		/**
		 * Every token's value for a design.
		 *
		 * @param array|null $style A design's style ( tokens, match ), or this request's.
		 * @return array key => array( value, source ): source design | theme label | store | default.
		 */
		public static function values( $style = null ) {
			if ( null === $style ) {
				$style = class_exists( 'WP_EasyCart_Designs' ) ? WP_EasyCart_Designs::context()['style'] : array();
			}
			$style = is_array( $style ) ? $style : array();
			$key   = md5( (string) wp_json_encode( $style ) );
			if ( isset( self::$values[ $key ] ) ) {
				return self::$values[ $key ];
			}
			$chosen = isset( $style['tokens'] ) && is_array( $style['tokens'] ) ? $style['tokens'] : array();
			$match  = ! isset( $style['match'] ) || false !== $style['match'];
			$theme  = $match ? self::theme() : array();
			$store  = self::store();
			$out    = array();
			foreach ( self::catalog() as $token => $def ) {
				$def   = array_values( (array) $def );
				$value = isset( $chosen[ $token ] ) ? self::sanitize( $token, $chosen[ $token ] ) : '';
				if ( '' !== $value ) {
					$out[ $token ] = array( $value, 'design' );
				} elseif ( isset( $theme[ $token ] ) ) {
					$out[ $token ] = $theme[ $token ];
					// 6.0.9 ( #940 ): a theme's colour variable that a page never sets ( an Elementor kit with no stylesheet on the store's pages )
					// falls through to what the token would have been without the theme, never to nothing ( a transparent button ). Fonts are
					// left as they are: an unset font variable already leaves the theme's own font.
					if ( isset( $def[0] ) && 'color' === $def[0] ) {
						$out[ $token ][0] = self::with_fallback( $token, $out[ $token ][0], isset( $store[ $token ] ) && '' !== self::sanitize( $token, $store[ $token ] ) ? $store[ $token ] : ( isset( $def[1] ) ? (string) $def[1] : '' ) );
					}
				} elseif ( isset( $store[ $token ] ) && '' !== self::sanitize( $token, $store[ $token ] ) ) {
					$out[ $token ] = array( self::sanitize( $token, $store[ $token ] ), 'store' );
				} else {
					$out[ $token ] = array( isset( $def[1] ) ? (string) $def[1] : '', 'default' );
				}
			}
			// 6.1 Stage 8, piece 71: a design that sets its own accent ( a style kit, or the Designer's Accent ) and no second accent hovers
			// in that accent, a little darker ( the prototype hovers in the accent ). The store's Classic second colour, or the default grey,
			// belongs to the store's own accent: a Warm or Bold button turned grey on hover.
			if ( isset( $out['main-color'], $out['second-color'] ) && 'design' === $out['main-color'][1] && 'design' !== $out['second-color'][1] ) {
				$out['second-color'] = array( 'color-mix(in srgb, var(--wpec-main-color) 84%, #000000)', 'default' );
			}
			self::$values[ $key ] = $out;
			return $out;
		}

		/**
		 * A theme's bare variable ( var( --x ) ) with a fallback, so a page that does not set the variable still has a value.
		 *
		 * @since 6.0.9
		 * @param string $token    The token.
		 * @param string $value    The theme's value.
		 * @param string $fallback The value without the theme ( the store's own, else the token's default ).
		 * @return string
		 */
		public static function with_fallback( $token, $value, $fallback ) {
			$fallback = self::sanitize( $token, $fallback );
			if ( '' === $fallback || ! preg_match( '/^var\(\s*(--[A-Za-z0-9_-]+)\s*\)$/', trim( (string) $value ), $m ) ) {
				return $value;
			}
			$with = self::sanitize( $token, 'var(' . $m[1] . ', ' . $fallback . ')' );
			return '' !== $with ? $with : $value;
		}

		/**
		 * A token value that is safe to print inside a declaration, or ''.
		 *
		 * @param string $token The token key.
		 * @param mixed  $value The value.
		 * @return string
		 */
		public static function sanitize( $token, $value ) {
			if ( ! is_scalar( $value ) ) {
				return '';
			}
			$value = trim( (string) $value );
			if ( '' === $value || strlen( $value ) > 300 ) {
				return '';
			}
			// Nothing that ends the declaration, the rule or the style block, starts a comment or an escape, or loads anything.
			if ( preg_match( '/[;{}<>\\\\@!]|\/\*|\*\//', $value ) || preg_match( '/\b(?:url|expression|image|image-set|element|attr)\s*\(/i', $value ) ) {
				return '';
			}
			if ( ! preg_match( '/^[a-zA-Z0-9#%(),.\s\/"\'_+*-]+$/', $value ) ) {
				return '';
			}
			// Brackets and quotes must pair up.
			if ( substr_count( $value, '(' ) !== substr_count( $value, ')' ) || 0 !== substr_count( $value, '"' ) % 2 || 0 !== substr_count( $value, "'" ) % 2 ) {
				return '';
			}
			return $value;
		}

		/**
		 * The CSS that sets every token.
		 *
		 * @param array|null $values   values()'s answer, or this request's.
		 * @param string     $selector Where the tokens are set. :root:root wins over Classic's :root wherever it prints; body too, so a
		 *                             theme variable set on body ( an Elementor kit's ) resolves, while a kit's own --wpec-* settings on
		 *                             .elementor-kit-N still win for its widgets.
		 * @return string
		 */
		public static function css( $values = null, $selector = ':root:root,body' ) {
			$values = null === $values ? self::values() : $values;
			$guard  = self::guard( (array) $values );
			$css    = '';
			foreach ( $guard['values'] as $token => $value ) {
				$value = self::sanitize( $token, is_array( $value ) ? reset( $value ) : $value );
				if ( '' !== $value && preg_match( '/^[a-z0-9-]+$/', (string) $token ) ) {
					$css .= '--wpec-' . $token . ':' . $value . ';';
				}
			}
			$readable = self::readable( $guard['values'], null, $guard['known'] );
			return $selector . '{' . $css . '}' . ( '' === $readable ? '' : '@supports ' . self::READABLE_SUPPORTS . '{' . $selector . '{' . $readable . '}}' );
		}

		/**
		 * The contrast guard ( CONTRAST ): for every pair whose two colours it can read ( #hex, rgb(), another token's, the panel
		 * over the page's background ), the ratio, and a colour that reaches it when the pair falls short: the same hue, its lightness
		 * moved only as far as it must ( WP_EasyCart_Contrast::readable() ). A colour that already reads is left as it is, whoever chose
		 * it; a pair it cannot read ( a theme's variable, currentColor ) is checked in the browser ( design/modern/contrast.js ).
		 *
		 * @param array $values values()'s answer ( token => array( value, source ) ).
		 * @return array values ( corrected values keep their source and add the colour chosen as a third item ), known ( the tokens
		 *               read here ), report ( token, on, target, ratio, from, to, ratio_after ) for the Store Designer.
		 */
		public static function guard( array $values ) {
			$out    = $values;
			$known  = array();
			$report = array();
			$panel  = self::panel( $values );
			foreach ( self::contrast_pairs() as $token => $pair ) {
				if ( ! isset( $values[ $token ] ) ) {
					continue;
				}
				$on    = (string) $pair[0];
				$fg    = self::color_of( $token, $out );
				$bg    = 'panel' === $on ? $panel : self::color_of( $on, $out );
				$entry = array(
					'token'  => $token,
					'on'     => $on,
					'target' => (float) $pair[1],
					'ratio'  => null,
				);
				if ( $fg && $bg && $bg['a'] >= 1 ) {
					if ( 'panel' === $on ) {
						$bg = self::text_surface( $fg, $bg, $out );
					}
					$fg             = WP_EasyCart_Contrast::over( $fg, $bg );
					$known[]        = $token;
					$ratio          = WP_EasyCart_Contrast::ratio( $fg, $bg );
					$entry['ratio'] = round( $ratio, 2 );
					if ( $ratio < $entry['target'] ) {
						$fixed                = WP_EasyCart_Contrast::readable( $fg, $bg, $entry['target'] );
						$entry['from']        = WP_EasyCart_Contrast::hex( $fg );
						$entry['to']          = WP_EasyCart_Contrast::hex( $fixed );
						$entry['ratio_after'] = round( WP_EasyCart_Contrast::ratio( $fixed, $bg ), 2 );
						$was                  = is_array( $values[ $token ] ) ? array_values( $values[ $token ] ) : array( (string) $values[ $token ], '' );
						$out[ $token ]        = array( $entry['to'], isset( $was[1] ) ? $was[1] : '', $was[0] );
					}
				}
				$report[] = $entry;
			}
			return array(
				'values' => $out,
				'known'  => $known,
				'report' => $report,
			);
		}

		/**
		 * What a colour on the panels is read against: the panel, or the panel tinted toward the text ( TEXT_TINT ), whichever it reads
		 * worse on.
		 *
		 * @since 6.1.0
		 * @param array $fg     The colour ( r, g, b, a ).
		 * @param array $panel  The panel ( opaque ).
		 * @param array $values The tokens as the guard has them so far.
		 * @return array
		 */
		public static function text_surface( $fg, $panel, array $values ) {
			$text = self::color_of( 'text-color', $values );
			if ( ! $text ) {
				return $panel;
			}
			$text['a'] = self::TEXT_TINT * ( isset( $text['a'] ) ? (float) $text['a'] : 1 );
			$tint      = WP_EasyCart_Contrast::over( $text, $panel );
			$on_panel  = WP_EasyCart_Contrast::ratio( WP_EasyCart_Contrast::over( $fg, $panel ), $panel );
			$on_tint   = WP_EasyCart_Contrast::ratio( WP_EasyCart_Contrast::over( $fg, $tint ), $tint );
			return $on_tint < $on_panel ? $tint : $panel;
		}

		/**
		 * The guard's pairs ( CONTRAST ), for the page script too.
		 *
		 * @return array
		 */
		public static function contrast_pairs() {
			/**
			 * The colour pairs the contrast guard keeps readable: token => array( panel or a token, ratio ).
			 *
			 * @since 6.1.0
			 *
			 * @param array $pairs WP_EasyCart_Tokens::CONTRAST.
			 */
			$pairs = (array) apply_filters( 'wp_easycart_storefront_contrast_pairs', self::CONTRAST );
			$out   = array();
			foreach ( $pairs as $token => $pair ) {
				$pair = array_values( (array) $pair );
				if ( preg_match( '/^[a-z0-9-]+$/', (string) $token ) && isset( $pair[0], $pair[1] ) && preg_match( '/^[a-z0-9-]+$/', (string) $pair[0] ) && (float) $pair[1] >= 1 ) {
					$out[ $token ] = array( (string) $pair[0], min( 21.0, (float) $pair[1] ) );
				}
			}
			return $out;
		}

		/**
		 * A token's colour when it can be read here: a colour, or another token's ( var( --wpec-x ), its fallback when that one cannot
		 * be read ); null for a theme's variable, currentColor, color-mix() and the like.
		 *
		 * @param string $token  The token.
		 * @param array  $values Token => array( value, source ) or value.
		 * @param int    $depth  References followed so far.
		 * @return array|null
		 */
		public static function color_of( $token, array $values, $depth = 0 ) {
			if ( $depth > 8 || ! isset( $values[ $token ] ) ) {
				return null;
			}
			$value = is_array( $values[ $token ] ) ? (string) reset( $values[ $token ] ) : (string) $values[ $token ];
			return self::read_color( $value, $values, $depth );
		}

		/**
		 * See color_of().
		 *
		 * @param string $value  A value.
		 * @param array  $values The tokens.
		 * @param int    $depth  References followed so far.
		 * @return array|null
		 */
		private static function read_color( $value, array $values, $depth ) {
			$color = WP_EasyCart_Contrast::parse( $value );
			if ( $color ) {
				return $color;
			}
			if ( preg_match( '/^var\(\s*--wpec-([a-z0-9-]+)\s*(?:,\s*(.+))?\)$/i', trim( $value ), $m ) ) {
				$color = self::color_of( strtolower( $m[1] ), $values, $depth + 1 );
				if ( ! $color && isset( $m[2] ) ) {
					$color = self::read_color( $m[2], $values, $depth + 1 );
				}
				return $color;
			}
			return null;
		}

		/**
		 * What the panels look like: the panel colour, over the page's background when it is see-through; null when that cannot be
		 * read here ( a theme's background ).
		 *
		 * @param array $values The tokens.
		 * @return array|null An opaque colour.
		 */
		public static function panel( array $values ) {
			$panel = self::color_of( 'panel-color', $values );
			if ( $panel && $panel['a'] < 1 ) {
				$surface = self::color_of( 'surface-color', $values );
				$panel   = $surface && $surface['a'] >= 1 ? WP_EasyCart_Contrast::over( $panel, $surface ) : null;
			}
			return $panel;
		}

		/**
		 * The readable versions of the tokens left at their defaults ( READABLE ) that the guard could not read here ( their colours
		 * come from the theme ), as declarations.
		 *
		 * @param array     $values values()'s answer ( token => array( value, source ) ).
		 * @param bool|null $dark   A dark store ( Classic's dark background switch ), null = the store's setting.
		 * @param array     $known  Tokens guard() read and kept readable itself.
		 * @return string
		 */
		public static function readable( array $values, $dark = null, $known = array() ) {
			$dark = ( null === $dark ) ? (bool) get_option( 'ec_option_use_dark_bg' ) : (bool) $dark;
			$css  = '';
			foreach ( self::READABLE as $token => $rule ) {
				if ( in_array( $token, (array) $known, true ) || ! isset( $values[ $token ] ) || ! is_array( $values[ $token ] ) || ! isset( $values[ $token ][1] ) || 'default' !== $values[ $token ][1] ) {
					continue;
				}
				if ( 'ink' === $rule[0] ) {
					/* White on a fill darker than about OKLCH 0.58, black on a lighter one ( where the two read the same ). */
					$value = 'oklch(from var(' . $rule[1] . ') clamp(0,(0.58 - l) * 1000,1) 0 0)';
				} else {
					/* OKLCH 0.5 is about 6:1 on white; 0.75 about 8:1 on near black. */
					$value = 'oklch(from var(' . $rule[1] . ') ' . ( $dark ? 'max(l,0.75)' : 'min(l,0.5)' ) . ' c h)';
				}
				$css .= '--wpec-' . $token . ':' . $value . ';';
			}
			return $css;
		}

		/**
		 * Print the tokens on a page Modern draws.
		 */
		public static function print_tokens() {
			if ( ! class_exists( 'WP_EasyCart_Storefront' ) || ! WP_EasyCart_Storefront::is_modern() ) {
				return;
			}
			echo '<style id="wpec-tokens">' . self::css() . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value passed sanitize(), names are [a-z0-9-].
		}

		/**
		 * Forget the values worked out this request ( after the design or the theme changed ).
		 */
		public static function forget() {
			self::$values = array();
		}
	}

endif;
