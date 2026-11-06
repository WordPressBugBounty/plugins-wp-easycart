<?php
/**
 * Colour contrast ( WP EasyCart 6.1, the Modern storefront ).
 *
 * The contrast guard's arithmetic, shared by the design tokens ( WP_EasyCart_Tokens::guard() ) and, later, the Store Designer's style
 * check: read a CSS colour, its WCAG 2 contrast with another, and the nearest colour of the same hue that reaches a ratio. The browser
 * half ( design/modern/contrast.js ) does the same for colours only the page knows ( a theme's variables ).
 *
 * Colours are arrays r, g, b ( 0–255 ) and a ( 0–1 ).
 *
 * @package WP EasyCart
 * @since 6.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_EasyCart_Contrast' ) ) :

	/**
	 * WCAG contrast, and colours moved until they read.
	 */
	class WP_EasyCart_Contrast {

		/**
		 * A CSS colour as r, g, b, a, or null for anything this cannot read ( a variable, currentColor, color-mix() … ).
		 *
		 * @param mixed $value #rgb, #rgba, #rrggbb, #rrggbbaa, rgb() / rgba() ( commas or spaces, numbers or percentages ), white,
		 *                     black, transparent.
		 * @return array|null
		 */
		public static function parse( $value ) {
			if ( ! is_string( $value ) ) {
				return null;
			}
			$value = strtolower( trim( $value ) );
			$named = array(
				'white'       => array( 255, 255, 255, 1 ),
				'black'       => array( 0, 0, 0, 1 ),
				'transparent' => array( 0, 0, 0, 0 ),
			);
			if ( isset( $named[ $value ] ) ) {
				return array_combine( array( 'r', 'g', 'b', 'a' ), $named[ $value ] );
			}
			if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value, $m ) ) {
				$hex = $m[1];
				if ( strlen( $hex ) <= 4 ) {
					$hex = preg_replace( '/(.)/', '$1$1', $hex );
				}
				return array(
					'r' => hexdec( substr( $hex, 0, 2 ) ),
					'g' => hexdec( substr( $hex, 2, 2 ) ),
					'b' => hexdec( substr( $hex, 4, 2 ) ),
					'a' => 8 === strlen( $hex ) ? round( hexdec( substr( $hex, 6, 2 ) ) / 255, 3 ) : 1,
				);
			}
			if ( preg_match( '/^rgba?\(\s*([^)]*)\)$/', $value, $m ) ) {
				$parts = preg_split( '/\s*[,\/]\s*|\s+/', trim( $m[1] ) );
				if ( count( $parts ) < 3 || count( $parts ) > 4 ) {
					return null;
				}
				$out = array();
				foreach ( array( 'r', 'g', 'b' ) as $i => $key ) {
					if ( ! preg_match( '/^(\d+(?:\.\d+)?|\.\d+)(%?)$/', $parts[ $i ], $n ) ) {
						return null;
					}
					$out[ $key ] = (int) round( max( 0, min( 255, '%' === $n[2] ? (float) $n[1] * 2.55 : (float) $n[1] ) ) );
				}
				$out['a'] = 1;
				if ( isset( $parts[3] ) ) {
					if ( ! preg_match( '/^(\d+(?:\.\d+)?|\.\d+)(%?)$/', $parts[3], $n ) ) {
						return null;
					}
					$out['a'] = max( 0, min( 1, '%' === $n[2] ? (float) $n[1] / 100 : (float) $n[1] ) );
				}
				return $out;
			}
			return null;
		}

		/**
		 * A colour as #rrggbb ( alpha left out: only opaque colours are written ).
		 *
		 * @param array $color A colour.
		 * @return string
		 */
		public static function hex( $color ) {
			return sprintf( '#%02x%02x%02x', (int) $color['r'], (int) $color['g'], (int) $color['b'] );
		}

		/**
		 * A colour seen over another ( alpha blended as browsers do, in sRGB ).
		 *
		 * @param array $top    A colour, perhaps see-through.
		 * @param array $bottom An opaque colour.
		 * @return array
		 */
		public static function over( $top, $bottom ) {
			$a = (float) $top['a'];
			if ( $a >= 1 ) {
				return $top;
			}
			$out = array( 'a' => 1 );
			foreach ( array( 'r', 'g', 'b' ) as $key ) {
				$out[ $key ] = (int) round( $a * $top[ $key ] + ( 1 - $a ) * $bottom[ $key ] );
			}
			return $out;
		}

		/**
		 * WCAG 2 relative luminance.
		 *
		 * @param array $color An opaque colour.
		 * @return float
		 */
		public static function luminance( $color ) {
			$lin = array();
			foreach ( array( 'r', 'g', 'b' ) as $key ) {
				$c           = $color[ $key ] / 255;
				$lin[ $key ] = $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			return 0.2126 * $lin['r'] + 0.7152 * $lin['g'] + 0.0722 * $lin['b'];
		}

		/**
		 * WCAG 2 contrast ratio of two opaque colours ( 1 to 21 ).
		 *
		 * @param array $a A colour.
		 * @param array $b Another.
		 * @return float
		 */
		public static function ratio( $a, $b ) {
			$la = self::luminance( $a );
			$lb = self::luminance( $b );
			return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
		}

		/**
		 * The colour nearest to $fg, of the same hue, that reaches $target on $bg: its OKLCH lightness moved toward black on a light
		 * background ( white on a dark one ), its chroma lowered only as far as sRGB needs. $fg itself when it already reads; black or
		 * white, whichever reads better, when nothing of that hue can.
		 *
		 * @param array $fg     The text's colour ( opaque ).
		 * @param array $bg     What it sits on ( opaque ).
		 * @param float $target The ratio to reach ( 4.5 for text, 3 for large text and outlines ).
		 * @return array
		 */
		public static function readable( $fg, $bg, $target = 4.5 ) {
			if ( self::ratio( $fg, $bg ) >= $target ) {
				return $fg;
			}
			$black = array(
				'r' => 0,
				'g' => 0,
				'b' => 0,
				'a' => 1,
			);
			$white = array(
				'r' => 255,
				'g' => 255,
				'b' => 255,
				'a' => 1,
			);
			$dark  = self::ratio( $black, $bg );
			$light = self::ratio( $white, $bg );
			$ends  = $dark >= $light ? array( 0.0, 1.0 ) : array( 1.0, 0.0 );
			$lch   = self::to_oklch( $fg );
			foreach ( $ends as $end ) {
				if ( self::ratio( 0.0 === $end ? $black : $white, $bg ) < $target ) {
					continue;
				}
				/* The smallest step toward the end that reads ( the ratio grows along the way ). */
				$lo = 0.0;
				$hi = 1.0;
				for ( $i = 0; $i < 24; $i++ ) {
					$mid   = ( $lo + $hi ) / 2;
					$color = self::from_oklch( $lch['l'] + ( $end - $lch['l'] ) * $mid, $lch['c'], $lch['h'] );
					if ( self::ratio( $color, $bg ) >= $target ) {
						$hi = $mid;
					} else {
						$lo = $mid;
					}
				}
				$color = self::from_oklch( $lch['l'] + ( $end - $lch['l'] ) * $hi, $lch['c'], $lch['h'] );
				if ( self::ratio( $color, $bg ) >= $target ) {
					return $color;
				}
				return 0.0 === $end ? $black : $white;
			}
			return $dark >= $light ? $black : $white;
		}

		/**
		 * An sRGB colour in OKLCH.
		 *
		 * @param array $color A colour.
		 * @return array l ( 0–1 ), c, h ( radians ).
		 */
		public static function to_oklch( $color ) {
			$lin = array();
			foreach ( array( 'r', 'g', 'b' ) as $key ) {
				$c           = $color[ $key ] / 255;
				$lin[ $key ] = $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			$l  = self::cbrt( 0.4122214708 * $lin['r'] + 0.5363325363 * $lin['g'] + 0.0514459929 * $lin['b'] );
			$m  = self::cbrt( 0.2119034982 * $lin['r'] + 0.6806995451 * $lin['g'] + 0.1073969566 * $lin['b'] );
			$s  = self::cbrt( 0.0883024619 * $lin['r'] + 0.2817188376 * $lin['g'] + 0.6299787005 * $lin['b'] );
			$ok = array(
				0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
				1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
				0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
			);
			return array(
				'l' => $ok[0],
				'c' => sqrt( $ok[1] * $ok[1] + $ok[2] * $ok[2] ),
				'h' => atan2( $ok[2], $ok[1] ),
			);
		}

		/**
		 * An OKLCH colour in sRGB, its chroma lowered until it fits.
		 *
		 * @param float $l Lightness ( 0–1 ).
		 * @param float $c Chroma.
		 * @param float $h Hue ( radians ).
		 * @return array
		 */
		public static function from_oklch( $l, $c, $h ) {
			$l   = max( 0.0, min( 1.0, (float) $l ) );
			$rgb = self::oklab_rgb( $l, $c * cos( $h ), $c * sin( $h ) );
			if ( null === $rgb ) {
				$lo = 0.0;
				$hi = 1.0;
				for ( $i = 0; $i < 16; $i++ ) {
					$mid = ( $lo + $hi ) / 2;
					if ( null === self::oklab_rgb( $l, $c * $mid * cos( $h ), $c * $mid * sin( $h ) ) ) {
						$hi = $mid;
					} else {
						$lo = $mid;
					}
				}
				$rgb = self::oklab_rgb( $l, $c * $lo * cos( $h ), $c * $lo * sin( $h ) );
			}
			if ( null === $rgb ) {
				$rgb = array( $l, $l, $l );
			}
			$out = array( 'a' => 1 );
			foreach ( array( 'r', 'g', 'b' ) as $i => $key ) {
				$v           = max( 0.0, min( 1.0, $rgb[ $i ] ) );
				$v           = $v <= 0.0031308 ? 12.92 * $v : 1.055 * pow( $v, 1 / 2.4 ) - 0.055;
				$out[ $key ] = (int) round( max( 0.0, min( 1.0, $v ) ) * 255 );
			}
			return $out;
		}

		/**
		 * OKLab to linear sRGB, or null when it falls outside sRGB.
		 *
		 * @param float $l L.
		 * @param float $a a.
		 * @param float $b b.
		 * @return array|null
		 */
		private static function oklab_rgb( $l, $a, $b ) {
			$l_  = pow( $l + 0.3963377774 * $a + 0.2158037573 * $b, 3 );
			$m_  = pow( $l - 0.1055613458 * $a - 0.0638541728 * $b, 3 );
			$s_  = pow( $l - 0.0894841775 * $a - 1.2914855480 * $b, 3 );
			$rgb = array(
				4.0767416621 * $l_ - 3.3077115913 * $m_ + 0.2309699292 * $s_,
				-1.2684380046 * $l_ + 2.6097574011 * $m_ - 0.3413193965 * $s_,
				-0.0041960863 * $l_ - 0.7034186147 * $m_ + 1.7076147010 * $s_,
			);
			foreach ( $rgb as $v ) {
				if ( $v < -0.0001 || $v > 1.0001 ) {
					return null;
				}
			}
			return $rgb;
		}

		/**
		 * A cube root that keeps the sign.
		 *
		 * @param float $x A number.
		 * @return float
		 */
		private static function cbrt( $x ) {
			return $x < 0 ? -pow( -$x, 1 / 3 ) : pow( $x, 1 / 3 );
		}
	}

endif;
