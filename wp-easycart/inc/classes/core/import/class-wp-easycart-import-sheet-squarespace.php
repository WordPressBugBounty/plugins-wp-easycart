<?php
/**
 * WP EasyCart — Squarespace's products export ( 6.0.9 ).
 *
 * Inventory › Export, the same columns as Squarespace's import template ( v2, and v3 of 2026 with GTIN and MPN after the SKU ):
 * "Product ID [Non Editable]", "Variant ID [Non Editable]", "Product Type [Non Editable]", "Product Page", "Product URL",
 * "Title", "Description", "SKU", "Option Name 1" … "Option Value 3", "Price", "Sale Price", "On Sale", "Stock", "Categories",
 * "Tags", "Weight", "Length", "Width", "Height", "Visible", "Hosted Image URLs". Each variation is a row; the product's own
 * columns ( Product URL, Title, Description, Categories, Tags, Visible, Hosted Image URLs ) are on its first row only.
 *
 * Numbers are in the site's own units, which the file does not name ( asked once, D15 ). Stock "Unlimited" is not counted.
 * Pictures are web addresses separated by spaces or line breaks; variation pictures, alt text and digital products are not
 * exported. Categories are written as slugs ( /clothing/blouses ) or names.
 * Sources: https://support.squarespace.com/hc/en-us/articles/115000378108, /360000694948 and the import templates
 * product_import-v2.csv / -v3.csv ( read 2026-11-23 ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sheet_squarespace' ) ) :

	/**
	 * Squarespace.
	 */
	class wp_easycart_import_sheet_squarespace extends wp_easycart_import_sheet {

		/**
		 * Format id.
		 *
		 * @return string
		 */
		public function id() {
			return 'squarespace';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Squarespace';
		}

		/**
		 * Canonical key => header names.
		 *
		 * @return array
		 */
		public function columns() {
			return array(
				'product_id'  => array( 'Product ID [Non Editable]', 'Product ID' ),
				'variant_id'  => array( 'Variant ID [Non Editable]', 'Variant ID' ),
				'type'        => array( 'Product Type [Non Editable]', 'Product Type' ),
				'page'        => array( 'Product Page' ),
				'url'         => array( 'Product URL' ),
				'title'       => array( 'Title' ),
				'description' => array( 'Description' ),
				'sku'         => array( 'SKU' ),
				'gtin'        => array( 'GTIN' ),
				'opt1_name'   => array( 'Option Name 1' ),
				'opt1_value'  => array( 'Option Value 1' ),
				'opt2_name'   => array( 'Option Name 2' ),
				'opt2_value'  => array( 'Option Value 2' ),
				'opt3_name'   => array( 'Option Name 3' ),
				'opt3_value'  => array( 'Option Value 3' ),
				'price'       => array( 'Price' ),
				'sale'        => array( 'Sale Price' ),
				'on_sale'     => array( 'On Sale' ),
				'stock'       => array( 'Stock' ),
				'categories'  => array( 'Categories' ),
				'tags'        => array( 'Tags' ),
				'weight'      => array( 'Weight' ),
				'length'      => array( 'Length' ),
				'width'       => array( 'Width' ),
				'height'      => array( 'Height' ),
				'visible'     => array( 'Visible' ),
				'images'      => array( 'Hosted Image URLs' ),
			);
		}

		/**
		 * Every Squarespace products export has these.
		 *
		 * @return string[]
		 */
		public function required() {
			return array( 'product_id', 'title', 'visible' );
		}

		/**
		 * An orders export.
		 *
		 * @param array $names Header names.
		 * @return string
		 */
		public function other_export( $names ) {
			if ( isset( $names['order id'], $names['lineitem name'] ) ) {
				return 'orders';
			}
			return '';
		}

		/**
		 * The product a row belongs to: its product ID; in a file without IDs, a row with a title starts a product.
		 *
		 * @param array  $row      Row.
		 * @param string $previous Previous key.
		 * @return string
		 */
		public function key( $row, $previous ) {
			$id = isset( $row['product_id'] ) ? trim( (string) $row['product_id'] ) : '';
			if ( '' !== $id ) {
				return $id;
			}
			$title = isset( $row['title'] ) ? trim( (string) $row['title'] ) : '';
			if ( '' !== $title ) {
				$url = isset( $row['url'] ) ? sanitize_title( (string) $row['url'] ) : '';
				return '' !== $url ? 'url:' . $url : 'title:' . md5( $title );
			}
			return (string) $previous;
		}

		/**
		 * What Squarespace's export never has.
		 *
		 * @return string[]
		 */
		public function left_out() {
			return array(
				__( 'Squarespace’s export has no brands, costs, SEO descriptions, picture alt text or variation pictures.', 'wp-easycart' ),
			);
		}

		/**
		 * How to make the export.
		 *
		 * @return string
		 */
		public function how() {
			return __( 'In Squarespace, open your products’ Inventory, click Export All and save the CSV file.', 'wp-easycart' );
		}

		/**
		 * Squarespace's help page.
		 *
		 * @return string
		 */
		public function help_url() {
			return 'https://support.squarespace.com/hc/en-us/articles/360000694948';
		}

		/**
		 * Category paths from a Categories cell: slugs ( /clothing/blouses ) become names, names stay.
		 *
		 * @param string $value Cell.
		 * @return array list of name lists.
		 */
		private static function category_paths( $value ) {
			$paths = array();
			foreach ( self::split( $value ) as $part ) {
				if ( '/' === substr( $part, 0, 1 ) ) {
					$names = array();
					foreach ( self::split( $part, '/' ) as $slug ) {
						$name    = trim( str_replace( array( '-', '_' ), ' ', rawurldecode( $slug ) ) );
						$names[] = function_exists( 'mb_convert_case' ) ? mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' ) : ucwords( $name );
					}
					if ( $names ) {
						$paths[] = $names;
					}
				} else {
					$paths[] = array( $part );
				}
			}
			return $paths;
		}

		/**
		 * One product from its rows.
		 *
		 * @param string $key  Product ID.
		 * @param array  $rows Rows.
		 * @return array|null
		 */
		public function product( $key, $rows ) {
			$p          = self::blank( $key );
			$p['title'] = self::first( $rows, 'title' );
			if ( '' === trim( $p['title'] ) ) {
				return null;
			}
			$first            = $rows[0];
			$p['description'] = self::first( $rows, 'description' );
			$url              = sanitize_title( self::first( $rows, 'url' ) );
			$page             = trim( self::first( $rows, 'page' ), '/' );
			$p['slug']        = $url;
			if ( '' !== $url ) {
				/* 7.1 addresses are /store-page/p/product; 7.0's /store-page/product find it by its last part. */
				$p['path'] = '' !== $page ? sanitize_title( $page ) . '/p/' . $url : $url;
			}
			$visible = self::first( $rows, 'visible' );
			if ( '' !== $visible && ! self::yes( $visible ) ) {
				$p['active'] = false;
				$p['status'] = 'hidden';
			}
			$type = strtoupper( (string) preg_replace( '/[^a-z_]/i', '', self::first( $rows, 'type' ) ) );
			if ( in_array( $type, array( 'DIGITAL', 'DOWNLOAD' ), true ) ) {
				$p['kind'] = 'digital';
			} elseif ( 'SERVICE' === $type ) {
				$p['kind']      = 'service';
				$p['shippable'] = false;
			} elseif ( in_array( $type, array( 'GIFTCARD', 'GIFT_CARD' ), true ) ) {
				$p['kind'] = 'giftcard';
			}
			foreach ( self::category_paths( self::first( $rows, 'categories' ) ) as $path ) {
				$p['categories'][] = array(
					'group' => 'category',
					'path'  => $path,
				);
			}
			foreach ( self::split( self::first( $rows, 'tags' ) ) as $tag ) {
				$p['categories'][] = array(
					'group' => 'tags',
					'path'  => array( $tag ),
				);
			}
			foreach ( preg_split( '/\s+/', self::first( $rows, 'images' ) ) as $address ) {
				$address = self::url( $address );
				if ( '' !== $address ) {
					$p['images'][] = array(
						'url' => $address,
						'alt' => '',
					);
				}
			}

			$names = array();
			for ( $n = 1; $n <= 3; $n++ ) {
				$name = trim( (string) ( isset( $first[ 'opt' . $n . '_name' ] ) ? $first[ 'opt' . $n . '_name' ] : '' ) );
				if ( '' !== $name ) {
					$names[ $n ] = $name;
				}
			}
			$variants = array();
			foreach ( $rows as $row ) {
				$values = array();
				foreach ( $names as $n => $name ) {
					$values[] = isset( $row[ 'opt' . $n . '_value' ] ) ? trim( (string) $row[ 'opt' . $n . '_value' ] ) : '';
				}
				$regular    = isset( $row['price'] ) ? self::number( $row['price'] ) : null;
				$sale       = isset( $row['sale'] ) ? self::number( $row['sale'] ) : null;
				$on_sale    = isset( $row['on_sale'] ) && self::yes( $row['on_sale'] ) && null !== $sale && null !== $regular && $sale < $regular;
				$stock      = isset( $row['stock'] ) ? trim( (string) $row['stock'] ) : '';
				$counted    = '' !== $stock && 'unlimited' !== strtolower( $stock ) && null !== self::number( $stock );
				$variants[] = array(
					'values'     => $values,
					'sku'        => isset( $row['sku'] ) ? (string) $row['sku'] : '',
					'price'      => $on_sale ? $sale : $regular,
					'list_price' => $on_sale ? $regular : null,
					'cost'       => null,
					'stock'      => $counted ? (int) self::number( $stock ) : null,
					'weight'     => isset( $row['weight'] ) ? self::positive( $row['weight'] ) : null,
					'length'     => isset( $row['length'] ) ? self::positive( $row['length'] ) : null,
					'width'      => isset( $row['width'] ) ? self::positive( $row['width'] ) : null,
					'height'     => isset( $row['height'] ) ? self::positive( $row['height'] ) : null,
					'image'      => '',
					'barcode'    => isset( $row['gtin'] ) ? (string) preg_replace( '/\D+/', '', (string) $row['gtin'] ) : '',
					'enabled'    => true,
				);
			}
			if ( $names ) {
				foreach ( array_values( $names ) as $index => $name ) {
					$values = array();
					foreach ( $variants as $variant ) {
						$value = (string) $variant['values'][ $index ];
						if ( '' !== $value && ! in_array( $value, $values, true ) ) {
							$values[] = $value;
						}
					}
					if ( $values ) {
						$p['options'][] = array(
							'name'   => $name,
							'values' => $values,
						);
					}
				}
			}
			$cheapest = $variants[0];
			foreach ( $variants as $variant ) {
				if ( null !== $variant['price'] && ( null === $cheapest['price'] || $variant['price'] < $cheapest['price'] ) ) {
					$cheapest = $variant;
				}
			}
			$p['price']      = $cheapest['price'];
			$p['list_price'] = $cheapest['list_price'];
			$p['weight']     = $cheapest['weight'];
			$p['length']     = $cheapest['length'];
			$p['width']      = $cheapest['width'];
			$p['height']     = $cheapest['height'];
			if ( ! $p['options'] ) {
				$p['sku']     = $variants[0]['sku'];
				$p['stock']   = $variants[0]['stock'];
				$p['barcode'] = $variants[0]['barcode'];
			} else {
				$p['variants'] = $variants;
			}
			return $p;
		}

		/**
		 * A number above 0 ( Squarespace writes 0 for a size that is not set ).
		 *
		 * @param string $value Cell.
		 * @return float|null
		 */
		private static function positive( $value ) {
			$number = self::number( $value );
			return ( null !== $number && $number > 0 ) ? $number : null;
		}
	}

endif;
