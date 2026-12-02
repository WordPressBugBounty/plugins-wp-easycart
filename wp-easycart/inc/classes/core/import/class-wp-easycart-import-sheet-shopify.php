<?php
/**
 * WP EasyCart — Shopify's products export ( 6.0.9 ).
 *
 * Products › Export › "CSV for Excel, Numbers, or other spreadsheet programs". Both header sets are read: the names Shopify
 * uses since 2025 ( "URL handle", "Description", "SKU", "Price", "Inventory quantity", "Weight value (grams)", "Product image
 * URL" … ) and the older ones ( "Handle", "Body (HTML)", "Variant SKU", "Variant Price", "Variant Inventory Qty", "Variant
 * Grams", "Image Src" … ). Rows of a product share its handle; the first row holds the product's own columns and its first
 * variation, the next rows a variation each ( options, SKU, price, stock, weight … ) or only a picture ( handle, image URL,
 * position, alt text ). A product without options has one variation, Option1 name "Title" and value "Default Title".
 *
 * Weights are always grams. Stock is counted when the inventory tracker is set; a store keeping stock at more than one
 * location exports no quantity column. Collections are never exported.
 * Sources: https://help.shopify.com/en/manual/products/import-export/using-csv and its product template ( read 2026-11-23 ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sheet_shopify' ) ) :

	/**
	 * Shopify.
	 */
	class wp_easycart_import_sheet_shopify extends wp_easycart_import_sheet {

		/**
		 * Format id.
		 *
		 * @return string
		 */
		public function id() {
			return 'shopify';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Shopify';
		}

		/**
		 * Canonical key => header names ( the 2025 names first, then the older ones ).
		 *
		 * @return array
		 */
		public function columns() {
			return array(
				'handle'        => array( 'URL handle', 'Handle' ),
				'title'         => array( 'Title' ),
				'description'   => array( 'Description', 'Body (HTML)', 'Body HTML' ),
				'vendor'        => array( 'Vendor' ),
				'taxonomy'      => array( 'Product category', 'Standard Product Type', 'Standardized Product Type' ),
				'type'          => array( 'Type', 'Custom Product Type' ),
				'tags'          => array( 'Tags' ),
				'published'     => array( 'Published on online store', 'Published' ),
				'status'        => array( 'Status' ),
				'sku'           => array( 'SKU', 'Variant SKU' ),
				'barcode'       => array( 'Variant Barcodes', 'Barcodes', 'Variant Barcode', 'Barcode' ),
				'opt1_name'     => array( 'Option1 name' ),
				'opt1_value'    => array( 'Option1 value' ),
				'opt2_name'     => array( 'Option2 name' ),
				'opt2_value'    => array( 'Option2 value' ),
				'opt3_name'     => array( 'Option3 name' ),
				'opt3_value'    => array( 'Option3 value' ),
				'price'         => array( 'Price', 'Variant Price' ),
				'compare'       => array( 'Compare-at price', 'Variant Compare At Price', 'Compare At Price' ),
				'cost'          => array( 'Cost per item' ),
				'taxable'       => array( 'Charge tax', 'Variant Taxable' ),
				'tracker'       => array( 'Inventory tracker', 'Variant Inventory Tracker' ),
				'quantity'      => array( 'Inventory quantity', 'Variant Inventory Qty' ),
				'policy'        => array( 'Continue selling when out of stock', 'Variant Inventory Policy' ),
				'grams'         => array( 'Weight value (grams)', 'Variant Grams' ),
				'ships'         => array( 'Requires shipping', 'Variant Requires Shipping' ),
				'fulfillment'   => array( 'Fulfillment service', 'Variant Fulfillment Service' ),
				'image'         => array( 'Product image URL', 'Image Src' ),
				'image_pos'     => array( 'Image position' ),
				'image_alt'     => array( 'Image alt text' ),
				'variant_image' => array( 'Variant image URL', 'Variant Image' ),
				'gift'          => array( 'Gift card' ),
				'seo'           => array( 'SEO description' ),
				'pack_length'   => array( 'Packed product length' ),
				'pack_width'    => array( 'Packed product width' ),
				'pack_height'   => array( 'Packed product height' ),
				'pack_unit'     => array( 'Packed product dimension unit' ),
			);
		}

		/**
		 * Every Shopify products export has a handle and a title.
		 *
		 * @return string[]
		 */
		public function required() {
			return array( 'handle', 'title' );
		}

		/**
		 * A customers or orders export.
		 *
		 * @param array $names Header names.
		 * @return string
		 */
		public function other_export( $names ) {
			if ( isset( $names['financial status'], $names['lineitem name'] ) && ! isset( $names['order id'] ) ) {
				return 'orders';
			}
			if ( isset( $names['email'] ) && ( isset( $names['accepts email marketing'] ) || ( isset( $names['accepts marketing'], $names['first name'] ) && ! isset( $names['financial status'] ) ) ) ) {
				return 'customers';
			}
			return '';
		}

		/**
		 * The product a row belongs to: its handle.
		 *
		 * @param array  $row      Row.
		 * @param string $previous Previous key.
		 * @return string
		 */
		public function key( $row, $previous ) {
			$handle = isset( $row['handle'] ) ? strtolower( trim( (string) $row['handle'] ) ) : '';
			return '' !== $handle ? $handle : (string) $previous;
		}

		/**
		 * Weights are grams; packed sizes are turned into centimeters.
		 *
		 * @return array
		 */
		public function units() {
			return array(
				'weight'    => 'g',
				'dimension' => 'cm',
			);
		}

		/**
		 * Shopify's product addresses: /products/handle and /collections/x/products/handle.
		 *
		 * @return string[]
		 */
		public function redirect_bases() {
			return array( 'products', 'collections' );
		}

		/**
		 * What Shopify's export never has.
		 *
		 * @return string[]
		 */
		public function left_out() {
			return array(
				__( 'Collections are not in Shopify’s export: products come in with their type ( and tags, if you choose ) as categories.', 'wp-easycart' ),
			);
		}

		/**
		 * What this file leaves out.
		 *
		 * @param array $map Columns.
		 * @return string[]
		 */
		public function file_notes( $map ) {
			$notes = array();
			if ( isset( $map['tracker'] ) && ! isset( $map['quantity'] ) ) {
				$notes[] = __( 'This export has no stock quantities ( Shopify leaves them out when a store keeps stock at more than one location ). Stock isn’t counted until you set it on each product.', 'wp-easycart' );
			}
			return $notes;
		}

		/**
		 * How to make the export.
		 *
		 * @return string
		 */
		public function how() {
			return __( 'In Shopify, go to Products, click Export, choose All products and “CSV for Excel, Numbers, or other spreadsheet programs”.', 'wp-easycart' );
		}

		/**
		 * Shopify's help page.
		 *
		 * @return string
		 */
		public function help_url() {
			return 'https://help.shopify.com/en/manual/products/import-export/export-products';
		}

		/**
		 * A size in centimeters.
		 *
		 * @param string $value Cell.
		 * @param string $unit  Unit cell ( cm, mm, m, in, ft ).
		 * @return float|null
		 */
		private static function centimeters( $value, $unit ) {
			$number = self::number( $value );
			if ( null === $number || $number <= 0 ) {
				return null;
			}
			$factor = array(
				'cm' => 1,
				'mm' => 0.1,
				'm'  => 100,
				'in' => 2.54,
				'ft' => 30.48,
			);
			$unit   = strtolower( trim( (string) $unit ) );
			return round( $number * ( isset( $factor[ $unit ] ) ? $factor[ $unit ] : 1 ), 4 );
		}

		/**
		 * The first barcode a cell names: "ean:4006381333931; upc:036000291452", or a plain number.
		 *
		 * @param string $value Cell.
		 * @return string
		 */
		private static function barcode( $value ) {
			foreach ( preg_split( '/\s*;\s*/', (string) $value ) as $part ) {
				$part   = (string) preg_replace( '/^[a-z0-9_-]+\s*:\s*/i', '', trim( $part ) );
				$digits = (string) preg_replace( '/\D+/', '', $part );
				if ( in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
					return $digits;
				}
			}
			return '';
		}

		/**
		 * One product from its rows.
		 *
		 * @param string $key  Handle.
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
			$p['brand']       = self::first( $rows, 'vendor' );
			$p['seo']         = self::first( $rows, 'seo' );
			$p['slug']        = $key;
			$p['path']        = 'products/' . $key;

			/* On sale: status active ( or not given ) and published to the online store. */
			$status    = strtolower( self::first( $rows, 'status' ) );
			$published = self::yes( self::first( $rows, 'published' ), true );
			if ( in_array( $status, array( 'draft', 'archived' ), true ) ) {
				$p['active'] = false;
				$p['status'] = $status;
			} elseif ( ! $published ) {
				$p['active'] = false;
				$p['status'] = 'hidden';
			}
			if ( self::yes( self::first( $rows, 'gift' ) ) || 'gift_card' === strtolower( self::first( $rows, 'fulfillment' ) ) ) {
				$p['kind'] = 'giftcard';
			}

			/* Categories: the type, the standard category path, the tags ( the merchant chooses which come in ). */
			$type = self::first( $rows, 'type' );
			if ( '' !== $type ) {
				$p['categories'][] = array(
					'group' => 'type',
					'path'  => array( $type ),
				);
			}
			$taxonomy = self::first( $rows, 'taxonomy' );
			if ( '' !== $taxonomy ) {
				$p['categories'][] = array(
					'group' => 'taxonomy',
					'path'  => self::split( $taxonomy, '>' ),
				);
			}
			foreach ( self::split( self::first( $rows, 'tags' ) ) as $tag ) {
				$p['categories'][] = array(
					'group' => 'tags',
					'path'  => array( $tag ),
				);
			}

			/* Variations: every row with option values, a SKU or a price; picture rows have only a picture. */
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
				$any    = false;
				foreach ( $names as $n => $name ) {
					$value        = isset( $row[ 'opt' . $n . '_value' ] ) ? trim( (string) $row[ 'opt' . $n . '_value' ] ) : '';
					$values[ $n ] = $value;
					$any          = $any || '' !== $value;
				}
				$priced = ( isset( $row['price'] ) && '' !== $row['price'] ) || ( isset( $row['sku'] ) && '' !== $row['sku'] );
				if ( ! $any && ! $priced ) {
					continue;
				}
				$tracked    = isset( $row['tracker'] ) && '' !== trim( (string) $row['tracker'] ) && isset( $row['quantity'] );
				$variants[] = array(
					'values'     => array_values( $values ),
					'sku'        => isset( $row['sku'] ) ? (string) $row['sku'] : '',
					'price'      => isset( $row['price'] ) ? self::number( $row['price'] ) : null,
					'list_price' => isset( $row['compare'] ) ? self::number( $row['compare'] ) : null,
					'cost'       => isset( $row['cost'] ) ? self::number( $row['cost'] ) : null,
					'stock'      => $tracked ? (int) self::number( $row['quantity'] ) : null,
					'weight'     => isset( $row['grams'] ) ? self::number( $row['grams'] ) : null,
					'image'      => isset( $row['variant_image'] ) ? self::url( $row['variant_image'] ) : '',
					'barcode'    => isset( $row['barcode'] ) ? self::barcode( $row['barcode'] ) : '',
					'enabled'    => true,
					'backorders' => isset( $row['policy'] ) && 'continue' === strtolower( trim( (string) $row['policy'] ) ),
					'ships'      => isset( $row['ships'] ) ? self::yes( $row['ships'], true ) : true,
					'taxable'    => isset( $row['taxable'] ) ? self::yes( $row['taxable'], true ) : true,
					'length'     => isset( $row['pack_length'] ) ? self::centimeters( $row['pack_length'], isset( $row['pack_unit'] ) ? $row['pack_unit'] : '' ) : null,
					'width'      => isset( $row['pack_width'] ) ? self::centimeters( $row['pack_width'], isset( $row['pack_unit'] ) ? $row['pack_unit'] : '' ) : null,
					'height'     => isset( $row['pack_height'] ) ? self::centimeters( $row['pack_height'], isset( $row['pack_unit'] ) ? $row['pack_unit'] : '' ) : null,
				);
			}
			if ( ! $variants ) {
				$variants[] = array(
					'values'     => array(),
					'sku'        => '',
					'price'      => null,
					'list_price' => null,
					'cost'       => null,
					'stock'      => null,
					'weight'     => null,
					'image'      => '',
					'barcode'    => '',
					'enabled'    => true,
					'backorders' => false,
					'ships'      => true,
					'taxable'    => true,
					'length'     => null,
					'width'      => null,
					'height'     => null,
				);
			}

			/* No options: one variation named "Title" ( usually "Default Title" ). */
			$plain = ! $names || ( 1 === count( $names ) && 'title' === strtolower( reset( $names ) ) && ( 1 === count( $variants ) || 'default title' === strtolower( (string) $variants[0]['values'][0] ) ) );
			if ( ! $plain ) {
				foreach ( array_values( $names ) as $index => $name ) {
					$values = array();
					foreach ( $variants as $variant ) {
						$value = isset( $variant['values'][ $index ] ) ? (string) $variant['values'][ $index ] : '';
						if ( '' !== $value && ! in_array( $value, $values, true ) ) {
							$values[] = $value;
						}
					}
					$p['options'][] = array(
						'name'   => $name,
						'values' => $values,
					);
				}
			}

			/* The product's price is its lowest variation's; a product without options takes that variation's all. */
			$cheapest = $variants[0];
			foreach ( $variants as $variant ) {
				if ( null !== $variant['price'] && ( null === $cheapest['price'] || $variant['price'] < $cheapest['price'] ) ) {
					$cheapest = $variant;
				}
			}
			$p['price']      = $cheapest['price'];
			$p['list_price'] = $cheapest['list_price'];
			$p['cost']       = $cheapest['cost'];
			$p['shippable']  = false;
			$p['taxable']    = false;
			foreach ( $variants as $variant ) {
				$p['shippable']  = $p['shippable'] || $variant['ships'];
				$p['taxable']    = $p['taxable'] || $variant['taxable'];
				$p['backorders'] = $p['backorders'] || $variant['backorders'];
			}
			$p['length'] = $cheapest['length'];
			$p['width']  = $cheapest['width'];
			$p['height'] = $cheapest['height'];
			if ( $plain ) {
				$only          = $variants[0];
				$p['sku']      = $only['sku'];
				$p['stock']    = $only['stock'];
				$p['weight']   = $only['weight'];
				$p['barcode']  = $only['barcode'];
				$p['variants'] = array();
			} else {
				$p['weight']   = $cheapest['weight'];
				$p['variants'] = $variants;
			}

			/* Pictures: by position, then each variation's picture the gallery does not have yet. */
			$images = array();
			$order  = 0;
			foreach ( $rows as $row ) {
				$url = isset( $row['image'] ) ? self::url( $row['image'] ) : '';
				if ( '' === $url ) {
					continue;
				}
				$position = isset( $row['image_pos'] ) ? self::number( $row['image_pos'] ) : null;
				$images[] = array(
					'url'   => $url,
					'alt'   => isset( $row['image_alt'] ) ? (string) $row['image_alt'] : '',
					'order' => null !== $position ? $position : 100000 + $order,
					'seq'   => $order++,
				);
			}
			usort(
				$images,
				function ( $a, $b ) {
					return $a['order'] === $b['order'] ? $a['seq'] - $b['seq'] : ( $a['order'] < $b['order'] ? -1 : 1 );
				}
			);
			$seen = array();
			foreach ( $images as $image ) {
				if ( ! isset( $seen[ $image['url'] ] ) ) {
					$seen[ $image['url'] ] = true;
					$p['images'][]         = array(
						'url' => $image['url'],
						'alt' => $image['alt'],
					);
				}
			}
			foreach ( $variants as $variant ) {
				if ( '' !== $variant['image'] && ! isset( $seen[ $variant['image'] ] ) ) {
					$seen[ $variant['image'] ] = true;
					$p['images'][]             = array(
						'url' => $variant['image'],
						'alt' => '',
					);
				}
			}
			return $p;
		}
	}

endif;
