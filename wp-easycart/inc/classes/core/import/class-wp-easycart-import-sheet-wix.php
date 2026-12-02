<?php
/**
 * WP EasyCart — Wix Stores' products export ( 6.0.9 ).
 *
 * Store Products › Products › More Actions › Export. Wix has two layouts, and both are read:
 *
 * - The older one ( "handleId" first ): handleId, fieldType ( Product | Variant ), name, description ( HTML ), productImageUrl
 *   ( addresses or Wix media names, separated by semicolons ), collection ( semicolons ), sku, ribbon, price, surcharge,
 *   visible, discountMode ( PERCENT | AMOUNT ), discountValue, inventory ( InStock | OutOfStock | a number ), weight, cost,
 *   productOptionName / Type ( DROP_DOWN | COLOR ) / Description for up to 6 options, additionalInfoTitle / Description for up
 *   to 6 info sections, customTextField / CharLimit / Mandatory for up to 2 text fields, brand. A variant row holds its own
 *   choice in productOptionDescription and adds its surcharge to the product's price.
 * - The newer one ( "handle" first, Wix's new product page ): handle, fieldType ( PRODUCT | VARIANT | MEDIA ), name, visible,
 *   plainDescription, categorySlugs, primaryCategorySlug, media, mediaAltText ( one picture a MEDIA row ), ribbon, brand,
 *   price, strikethroughPrice, cost, inventory ( IN_STOCK | OUT_OF_STOCK | a number ), preOrderEnabled, sku, barcode, weight,
 *   packageLength / Width / Height / Unit, productOptionName[1] / Type[1] ( TEXT_CHOICES | SWATCH_CHOICES ) / Choices[1],
 *   modifierName[1] … A variant row has its own price.
 *
 * Color choices are written "#000000:Black". Weights are in the site's unit, which the file does not name ( asked once, D15 ).
 * Digital products are never exported, and the file has no product page addresses ( /product-page/slug ), so no redirects.
 * Sources: https://support.wix.com/en/article/wix-stores-importing-products-to-wix-stores and
 * https://support.wix.com/en/article/wix-stores-exporting-and-importing-your-products ( read 2026-11-23 ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sheet_wix' ) ) :

	/**
	 * Wix.
	 */
	class wp_easycart_import_sheet_wix extends wp_easycart_import_sheet {

		/**
		 * Wix's address for a media name.
		 */
		const MEDIA = 'https://static.wixstatic.com/media/';

		/**
		 * Format id.
		 *
		 * @return string
		 */
		public function id() {
			return 'wix';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Wix';
		}

		/**
		 * Canonical key => header names ( the older layout's, then the newer one's ).
		 *
		 * @return array
		 */
		public function columns() {
			$columns = array(
				'handle'      => array( 'handleId', 'handle' ),
				'field_type'  => array( 'fieldType' ),
				'name'        => array( 'name' ),
				'description' => array( 'description', 'plainDescription' ),
				'images'      => array( 'productImageUrl', 'media' ),
				'image_alt'   => array( 'mediaAltText' ),
				'collection'  => array( 'collection' ),
				'slugs'       => array( 'categorySlugs' ),
				'sku'         => array( 'sku' ),
				'ribbon'      => array( 'ribbon' ),
				'price'       => array( 'price' ),
				'surcharge'   => array( 'surcharge' ),
				'strike'      => array( 'strikethroughPrice' ),
				'visible'     => array( 'visible' ),
				'disc_mode'   => array( 'discountMode' ),
				'disc_value'  => array( 'discountValue' ),
				'inventory'   => array( 'inventory' ),
				'preorder'    => array( 'preOrderEnabled' ),
				'weight'      => array( 'weight' ),
				'cost'        => array( 'cost' ),
				'brand'       => array( 'brand' ),
				'barcode'     => array( 'barcode' ),
				'pack_length' => array( 'packageLength' ),
				'pack_width'  => array( 'packageWidth' ),
				'pack_height' => array( 'packageHeight' ),
				'pack_unit'   => array( 'packageUnit' ),
			);
			for ( $n = 1; $n <= 6; $n++ ) {
				$plain                             = 1 === $n; /* a file with one option may write the names without a number */
				$columns[ 'opt' . $n . '_name' ]   = array_merge( array( 'productOptionName' . $n, 'productOptionName[' . $n . ']' ), $plain ? array( 'productOptionName' ) : array() );
				$columns[ 'opt' . $n . '_type' ]   = array_merge( array( 'productOptionType' . $n, 'productOptionType[' . $n . ']' ), $plain ? array( 'productOptionType' ) : array() );
				$columns[ 'opt' . $n . '_values' ] = array_merge( array( 'productOptionDescription' . $n, 'productOptionChoices[' . $n . ']' ), $plain ? array( 'productOptionDescription', 'productOptionChoices' ) : array() );
				$columns[ 'info' . $n . '_title' ] = array_merge( array( 'additionalInfoTitle' . $n ), $plain ? array( 'additionalInfoTitle' ) : array() );
				$columns[ 'info' . $n . '_text' ]  = array_merge( array( 'additionalInfoDescription' . $n ), $plain ? array( 'additionalInfoDescription' ) : array() );
				$columns[ 'mod' . $n . '_name' ]   = array_merge( array( 'customTextField' . $n, 'modifierName[' . $n . ']' ), $plain ? array( 'customTextField', 'modifierName' ) : array() );
				$columns[ 'mod' . $n . '_type' ]   = array( 'modifierType[' . $n . ']' );
				$columns[ 'mod' . $n . '_limit' ]  = array_merge( array( 'customTextCharLimit' . $n, 'modifierCharLimit[' . $n . ']' ), $plain ? array( 'customTextCharLimit', 'modifierCharLimit' ) : array() );
				$columns[ 'mod' . $n . '_needed' ] = array_merge( array( 'customTextMandatory' . $n, 'modifierMandatory[' . $n . ']' ), $plain ? array( 'customTextMandatory', 'modifierMandatory' ) : array() );
				$columns[ 'mod' . $n . '_desc' ]   = array( 'modifierDescription[' . $n . ']' );
			}
			return $columns;
		}

		/**
		 * Every Wix products export has these.
		 *
		 * @return string[]
		 */
		public function required() {
			return array( 'handle', 'field_type', 'name' );
		}

		/**
		 * The product a row belongs to: its handle.
		 *
		 * @param array  $row      Row.
		 * @param string $previous Previous key.
		 * @return string
		 */
		public function key( $row, $previous ) {
			$handle = isset( $row['handle'] ) ? trim( (string) $row['handle'] ) : '';
			return '' !== $handle ? $handle : (string) $previous;
		}

		/**
		 * Weights are in the site's unit ( asked ); package sizes are turned into centimeters.
		 *
		 * @return array
		 */
		public function units() {
			return array(
				'weight'    => '',
				'dimension' => 'cm',
			);
		}

		/**
		 * What Wix's export never has.
		 *
		 * @return string[]
		 */
		public function left_out() {
			return array(
				__( 'Wix doesn’t export digital products or product page addresses.', 'wp-easycart' ),
			);
		}

		/**
		 * How to make the export.
		 *
		 * @return string
		 */
		public function how() {
			return __( 'In Wix, go to Store Products › Products, click More Actions, choose Export and download the CSV file.', 'wp-easycart' );
		}

		/**
		 * Wix's help page.
		 *
		 * @return string
		 */
		public function help_url() {
			return 'https://support.wix.com/en/article/wix-stores-exporting-and-importing-your-products';
		}

		/**
		 * A picture's address: a web address, or a Wix media name ( 8bb438_1a2b~mv2.jpg ) on Wix's media server.
		 *
		 * @param string $value Cell part.
		 * @return string
		 */
		private static function media_url( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return '';
			}
			if ( preg_match( '#^(https?:)?//#i', $value ) ) {
				return self::url( $value );
			}
			$value = (string) preg_replace( '#^(wix:image://v1/|/?media/)#i', '', $value );
			$value = (string) strtok( $value, '/#?' );
			return preg_match( '/^[A-Za-z0-9_~.\-]+\.(jpe?g|png|gif|webp)$/i', $value ) ? self::url( self::MEDIA . $value ) : '';
		}

		/**
		 * A choice: its name, and its color when it is written "#000000:Black".
		 *
		 * @param string $value Choice.
		 * @return array name, swatch.
		 */
		private static function choice( $value ) {
			$value = trim( (string) $value );
			if ( preg_match( '/^(#[0-9a-f]{6})\s*:\s*(.+)$/i', $value, $m ) ) {
				return array(
					'name'   => trim( $m[2] ),
					'swatch' => strtolower( $m[1] ),
				);
			}
			return array(
				'name'   => $value,
				'swatch' => '',
			);
		}

		/**
		 * A stock cell: a number is counted, out of stock is 0, in stock ( or nothing ) is not counted.
		 *
		 * @param string $value Cell.
		 * @return int|null
		 */
		private static function stock( $value ) {
			$value = strtolower( (string) preg_replace( '/[\s_]+/', '', (string) $value ) );
			if ( 'outofstock' === $value ) {
				return 0;
			}
			$number = self::number( $value );
			return ( '' !== $value && 'instock' !== $value && null !== $number ) ? max( 0, (int) $number ) : null;
		}

		/**
		 * A package size in centimeters.
		 *
		 * @param string $value Cell.
		 * @param string $unit  Unit cell ( mm, cm, m, in, ft, yd ).
		 * @return float|null
		 */
		private static function centimeters( $value, $unit ) {
			$number = self::number( $value );
			if ( null === $number || $number <= 0 ) {
				return null;
			}
			$factor = array(
				'mm' => 0.1,
				'cm' => 1,
				'm'  => 100,
				'in' => 2.54,
				'ft' => 30.48,
				'yd' => 91.44,
			);
			$unit   = strtolower( trim( (string) $unit ) );
			return round( $number * ( isset( $factor[ $unit ] ) ? $factor[ $unit ] : 1 ), 4 );
		}

		/**
		 * One product from its rows.
		 *
		 * @param string $key  Handle.
		 * @param array  $rows Rows.
		 * @return array|null
		 */
		public function product( $key, $rows ) {
			$main     = null;
			$variants = array();
			$media    = array();
			foreach ( $rows as $row ) {
				$type = strtolower( trim( isset( $row['field_type'] ) ? (string) $row['field_type'] : '' ) );
				if ( 'variant' === $type ) {
					$variants[] = $row;
				} elseif ( 'media' === $type ) {
					$media[] = $row;
				} elseif ( null === $main && ( 'product' === $type || '' === $type ) ) {
					$main = $row;
				}
			}
			if ( null === $main || '' === trim( isset( $main['name'] ) ? (string) $main['name'] : '' ) ) {
				return null;
			}
			$p                = self::blank( $key );
			$p['title']       = trim( (string) $main['name'] );
			$p['description'] = self::html_text( isset( $main['description'] ) ? $main['description'] : '' );
			$p['brand']       = isset( $main['brand'] ) ? trim( (string) $main['brand'] ) : '';
			$p['badge']       = isset( $main['ribbon'] ) ? trim( (string) $main['ribbon'] ) : '';
			$p['sku']         = isset( $main['sku'] ) ? trim( (string) $main['sku'] ) : '';
			$p['barcode']     = isset( $main['barcode'] ) ? (string) preg_replace( '/\D+/', '', (string) $main['barcode'] ) : '';
			if ( isset( $main['visible'] ) && '' !== trim( (string) $main['visible'] ) && ! self::yes( $main['visible'] ) ) {
				$p['active'] = false;
				$p['status'] = 'hidden';
			}

			/* Prices: an older file's discount, a newer file's strikethrough price. */
			$regular         = isset( $main['price'] ) ? self::number( $main['price'] ) : null;
			$mode            = strtoupper( trim( isset( $main['disc_mode'] ) ? (string) $main['disc_mode'] : '' ) );
			$off             = isset( $main['disc_value'] ) ? self::number( $main['disc_value'] ) : null;
			$sale            = function ( $price ) use ( $mode, $off ) {
				if ( null === $price || null === $off || $off <= 0 ) {
					return $price;
				}
				if ( 'PERCENT' === $mode && $off < 100 ) {
					return round( $price * ( 100 - $off ) / 100, 2 );
				}
				if ( 'AMOUNT' === $mode && $off < $price ) {
					return round( $price - $off, 2 );
				}
				return $price;
			};
			$strike          = isset( $main['strike'] ) ? self::number( $main['strike'] ) : null;
			$p['price']      = $sale( $regular );
			$p['list_price'] = ( null !== $regular && $p['price'] < $regular ) ? $regular : ( ( null !== $strike && null !== $regular && $strike > $regular ) ? $strike : null );
			$p['cost']       = isset( $main['cost'] ) ? self::number( $main['cost'] ) : null;
			$p['stock']      = isset( $main['inventory'] ) ? self::stock( $main['inventory'] ) : null;
			$p['backorders'] = isset( $main['preorder'] ) && self::yes( $main['preorder'] );
			$weight          = isset( $main['weight'] ) ? self::number( $main['weight'] ) : null;
			$p['weight']     = ( null !== $weight && $weight > 0 ) ? $weight : null;
			$unit            = isset( $main['pack_unit'] ) ? (string) $main['pack_unit'] : '';
			$p['length']     = isset( $main['pack_length'] ) ? self::centimeters( $main['pack_length'], $unit ) : null;
			$p['width']      = isset( $main['pack_width'] ) ? self::centimeters( $main['pack_width'], $unit ) : null;
			$p['height']     = isset( $main['pack_height'] ) ? self::centimeters( $main['pack_height'], $unit ) : null;

			/* Categories: an older file's collections by name, a newer file's category slugs. */
			foreach ( self::split( isset( $main['collection'] ) ? $main['collection'] : '', ';' ) as $name ) {
				if ( 'all products' !== strtolower( $name ) ) {
					$p['categories'][] = array(
						'group' => 'category',
						'path'  => array( $name ),
					);
				}
			}
			foreach ( self::split( isset( $main['slugs'] ) ? $main['slugs'] : '', ';' ) as $slug ) {
				$name = trim( str_replace( array( '-', '_' ), ' ', rawurldecode( $slug ) ) );
				if ( '' !== $name && 'all products' !== strtolower( $name ) ) {
					$p['categories'][] = array(
						'group' => 'category',
						'path'  => array( function_exists( 'mb_convert_case' ) ? mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' ) : ucwords( $name ) ),
					);
				}
			}

			/* Pictures: the product row's list, then one a MEDIA row. */
			$seen = array();
			$add  = function ( $address, $alt ) use ( &$p, &$seen ) {
				$address = self::media_url( $address );
				if ( '' !== $address && ! isset( $seen[ $address ] ) ) {
					$seen[ $address ] = true;
					$p['images'][]    = array(
						'url' => $address,
						'alt' => trim( (string) $alt ),
					);
				}
			};
			foreach ( self::split( isset( $main['images'] ) ? $main['images'] : '', ';' ) as $part ) {
				$add( $part, isset( $main['image_alt'] ) ? $main['image_alt'] : '' );
			}
			foreach ( $media as $row ) {
				foreach ( self::split( isset( $row['images'] ) ? $row['images'] : '', ';' ) as $part ) {
					$add( $part, isset( $row['image_alt'] ) ? $row['image_alt'] : '' );
				}
			}

			/* Info sections: the Specifications tab. */
			$specs = '';
			for ( $n = 1; $n <= 6; $n++ ) {
				$title = isset( $main[ 'info' . $n . '_title' ] ) ? trim( wp_strip_all_tags( (string) $main[ 'info' . $n . '_title' ] ) ) : '';
				$text  = isset( $main[ 'info' . $n . '_text' ] ) ? trim( (string) $main[ 'info' . $n . '_text' ] ) : '';
				if ( '' !== $text ) {
					$specs .= ( '' !== $title ? '<h3>' . esc_html( $title ) . '</h3>' : '' ) . self::html_text( $text );
				}
			}
			$p['specs'] = $specs;

			/* Custom text fields and modifiers: the product's own questions and choices ( D14: on every plan ). */
			for ( $n = 1; $n <= 6; $n++ ) {
				$name = isset( $main[ 'mod' . $n . '_name' ] ) ? trim( wp_strip_all_tags( (string) $main[ 'mod' . $n . '_name' ] ) ) : '';
				if ( '' === $name ) {
					continue;
				}
				$type     = strtoupper( trim( isset( $main[ 'mod' . $n . '_type' ] ) ? (string) $main[ 'mod' . $n . '_type' ] : '' ) );
				$required = isset( $main[ 'mod' . $n . '_needed' ] ) && self::yes( $main[ 'mod' . $n . '_needed' ] );
				if ( in_array( $type, array( 'TEXT_CHOICES', 'SWATCH_CHOICES' ), true ) ) {
					$items = array();
					foreach ( self::split( isset( $main[ 'mod' . $n . '_desc' ] ) ? $main[ 'mod' . $n . '_desc' ] : '', ';' ) as $part ) {
						$choice = self::choice( $part );
						if ( '' !== $choice['name'] ) {
							$items[] = array(
								'name'  => $choice['name'],
								'price' => 0,
							);
						}
					}
					if ( $items ) {
						$p['modifiers'][] = array(
							'type'     => 'combo',
							'name'     => $name,
							'required' => $required,
							'items'    => $items,
						);
					}
					continue;
				}
				/* An older file's custom text field, or a newer file's FREE_TEXT modifier. */
				$limit            = isset( $main[ 'mod' . $n . '_limit' ] ) ? self::number( $main[ 'mod' . $n . '_limit' ] ) : null;
				$p['modifiers'][] = array(
					'type'       => 'text',
					'name'       => $name,
					'required'   => $required,
					'max_length' => null !== $limit && $limit > 0 ? (int) $limit : 0,
				);
			}

			/* Options: the product row lists every choice ( colors as "#000000:Black" ). */
			$slots = array();
			for ( $n = 1; $n <= 6; $n++ ) {
				$name = isset( $main[ 'opt' . $n . '_name' ] ) ? trim( (string) $main[ 'opt' . $n . '_name' ] ) : '';
				if ( '' === $name ) {
					continue;
				}
				$values   = array();
				$swatches = array();
				foreach ( self::split( isset( $main[ 'opt' . $n . '_values' ] ) ? $main[ 'opt' . $n . '_values' ] : '', ';' ) as $part ) {
					$choice = self::choice( $part );
					if ( '' !== $choice['name'] && ! in_array( $choice['name'], $values, true ) ) {
						$values[] = $choice['name'];
						if ( '' !== $choice['swatch'] ) {
							$swatches[ $choice['name'] ] = $choice['swatch'];
						}
					}
				}
				foreach ( $variants as $row ) {
					$choice = self::choice( isset( $row[ 'opt' . $n . '_values' ] ) ? $row[ 'opt' . $n . '_values' ] : '' );
					if ( '' !== $choice['name'] && ! in_array( $choice['name'], $values, true ) ) {
						$values[] = $choice['name'];
					}
				}
				if ( ! $values ) {
					continue;
				}
				$option = array(
					'name'   => $name,
					'values' => $values,
				);
				if ( $swatches ) {
					$option['swatches'] = $swatches;
				}
				$p['options'][] = $option;
				$slots[]        = $n;
			}

			/* Variations: an older file adds the surcharge to the product's price; a newer file gives each its price. */
			foreach ( $slots ? $variants : array() as $row ) {
				$values = array();
				foreach ( $slots as $n ) {
					$choice   = self::choice( isset( $row[ 'opt' . $n . '_values' ] ) ? $row[ 'opt' . $n . '_values' ] : '' );
					$values[] = $choice['name'];
				}
				$own       = isset( $row['price'] ) ? self::number( $row['price'] ) : null;
				$surcharge = isset( $row['surcharge'] ) ? self::number( $row['surcharge'] ) : null;
				if ( null === $own && null !== $regular ) {
					$own = $regular + ( null !== $surcharge ? $surcharge : 0 );
				}
				$price           = $sale( $own );
				$weight          = isset( $row['weight'] ) ? self::number( $row['weight'] ) : null;
				$p['variants'][] = array(
					'values'     => $values,
					'sku'        => isset( $row['sku'] ) ? trim( (string) $row['sku'] ) : '',
					'price'      => $price,
					'list_price' => ( null !== $own && null !== $price && $price < $own ) ? $own : null,
					'cost'       => isset( $row['cost'] ) ? self::number( $row['cost'] ) : null,
					'stock'      => isset( $row['inventory'] ) ? self::stock( $row['inventory'] ) : null,
					'weight'     => ( null !== $weight && $weight > 0 ) ? $weight : null,
					'image'      => '',
					'barcode'    => isset( $row['barcode'] ) ? (string) preg_replace( '/\D+/', '', (string) $row['barcode'] ) : '',
					'enabled'    => ! isset( $row['visible'] ) || '' === trim( (string) $row['visible'] ) || self::yes( $row['visible'] ),
				);
			}
			if ( $p['variants'] ) {
				/* The product's price is its lowest variation's. */
				$cheapest = null;
				foreach ( $p['variants'] as $variant ) {
					if ( null !== $variant['price'] && ( null === $cheapest || $variant['price'] < $cheapest['price'] ) ) {
						$cheapest = $variant;
					}
				}
				if ( null !== $cheapest ) {
					$p['price']      = $cheapest['price'];
					$p['list_price'] = null !== $cheapest['list_price'] ? $cheapest['list_price'] : $p['list_price'];
				}
				$p['stock'] = null;
			}
			return $p;
		}
	}

endif;
