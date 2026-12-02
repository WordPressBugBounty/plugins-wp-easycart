<?php
/**
 * WP EasyCart — BigCommerce's products export ( 6.0.9 ).
 *
 * Products › Export. BigCommerce has two layouts, and both are read:
 *
 * - The legacy one ( the Bulk Edit template ): Item Type ( Product | SKU | Rule ), Product ID, Product Name, Product Type ( P | D ),
 *   Product Code/SKU, Brand Name, Product Description, Price, Cost Price, Retail Price, Sale Price, Product Weight / Width /
 *   Height / Depth, Allow Purchases?, Product Visible?, Track Inventory ( none | by product | by option ), Current Stock Level,
 *   Category ( "Shop All/Kitchen;Sale": paths by "/", separated by ";" ), Product Image File / URL / Description / Is Thumbnail /
 *   Sort - n, Meta Description, Product UPC/EAN, Product URL ( /blue-shirt/ ), Product Custom Fields ( Color=Blue;Material=Cotton ).
 *   A SKU row under its product names its choices in Product Name ( "[RT]Size=Small,[CS]Color=Blue:#0099CC" ) with its own SKU,
 *   stock, weight and UPC; a Rule row under it changes a choice's price or weight ( [ADD]5, [REMOVE]2, [FIXED]20, a % of the
 *   price ) or makes it unavailable.
 * - The newer one ( Multi-Storefront ): Item ( Product | Variant | Image | Video ), ID, Name, Type ( Physical | Digital ), SKU,
 *   Options ( "Type=Rectangle|Name=Size|Value=M", swatches "Value=Red[#FF5500]" ), Inventory Tracking ( none | product |
 *   variant ), Current Stock, Price, Cost Price, Retail Price, Sale Price, Brand ID, Categories, Description, Weight, Width,
 *   Height, Depth, Is Visible, Product URL, Meta Description, UPC/EAN, Custom Fields ( JSON ), Variant Image URL, Internal
 *   Image URL (Export), Image Description, Image is Thumbnail, Image Sort Order. Brands and categories are numbers only.
 *
 * A sale price below the price is the price, the price its compare-at price; else a retail price ( MSRP ) above it is. Weights
 * and sizes are in the store's units, which the file does not name ( asked once, D15 ).
 * Sources: support.bigcommerce.com Legacy-Product-Fields, Supported-Product-Fields, Legacy-to-Modern-Product-Transfer,
 * Importing-Product-Options-v2 and Importing-Complex-Attributes ( read 2026-11-23 ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sheet_bigcommerce' ) ) :

	/**
	 * BigCommerce.
	 */
	class wp_easycart_import_sheet_bigcommerce extends wp_easycart_import_sheet {

		/**
		 * Legacy picture columns read ( Product Image … - 1 to - n ).
		 */
		const IMAGES = 20;

		/**
		 * Names seen in this file, for products without an id.
		 *
		 * @var array
		 */
		private $seen = array();

		/**
		 * Format id.
		 *
		 * @return string
		 */
		public function id() {
			return 'bigcommerce';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'BigCommerce';
		}

		/**
		 * Canonical key => header names ( the legacy names first, then the newer ones ).
		 *
		 * @return array
		 */
		public function columns() {
			$columns = array(
				'item'          => array( 'Item Type', 'Item' ),
				'id'            => array( 'Product ID', 'ID' ),
				'name'          => array( 'Product Name', 'Name' ),
				'type'          => array( 'Product Type', 'Type' ),
				'sku'           => array( 'Product Code/SKU', 'Product SKU', 'SKU' ),
				'brand'         => array( 'Brand Name' ),
				'brand_id'      => array( 'Brand ID' ),
				'description'   => array( 'Product Description', 'Description' ),
				'price'         => array( 'Price' ),
				'cost'          => array( 'Cost Price' ),
				'retail'        => array( 'Retail Price' ),
				'sale'          => array( 'Sale Price' ),
				'weight'        => array( 'Product Weight', 'Weight' ),
				'width'         => array( 'Product Width', 'Width' ),
				'height'        => array( 'Product Height', 'Height' ),
				'depth'         => array( 'Product Depth', 'Depth' ),
				'allow'         => array( 'Allow Purchases?', 'Allow Purchases' ),
				'visible'       => array( 'Product Visible?', 'Product Visible', 'Is Visible' ),
				'tracking'      => array( 'Track Inventory', 'Inventory Tracking' ),
				'stock'         => array( 'Current Stock Level', 'Stock Level', 'Current Stock' ),
				'category'      => array( 'Category', 'Category String' ),
				'category_ids'  => array( 'Categories' ),
				'seo'           => array( 'Meta Description' ),
				'upc'           => array( 'Product UPC/EAN', 'UPC/EAN' ),
				'gtin'          => array( 'Global Trade Item Number', 'Global Trade Number', 'GPS Global Trade Item Number' ),
				'url'           => array( 'Product URL' ),
				'custom'        => array( 'Product Custom Fields', 'Custom Fields' ),
				'options'       => array( 'Options' ),
				'variant_image' => array( 'Variant Image URL' ),
				'img_export'    => array( 'Internal Image URL (Export)' ),
				'img_import'    => array( 'Image URL (Import)', 'Image URL' ),
				'img_desc'      => array( 'Image Description' ),
				'img_thumb'     => array( 'Image is Thumbnail' ),
				'img_sort'      => array( 'Image Sort Order' ),
			);
			for ( $n = 1; $n <= self::IMAGES; $n++ ) {
				$columns[ 'imgurl_' . $n ]   = array( 'Product Image URL - ' . $n );
				$columns[ 'imgfile_' . $n ]  = array( 'Product Image File - ' . $n, 'Product Image Path - ' . $n );
				$columns[ 'imgdesc_' . $n ]  = array( 'Product Image Description - ' . $n );
				$columns[ 'imgthumb_' . $n ] = array( 'Product Image Is Thumbnail - ' . $n );
				$columns[ 'imgsort_' . $n ]  = array( 'Product Image Sort - ' . $n );
			}
			return $columns;
		}

		/**
		 * Every BigCommerce products export has these.
		 *
		 * @return string[]
		 */
		public function required() {
			return array( 'item', 'name' );
		}

		/**
		 * A customers or orders export.
		 *
		 * @param array $names Header names.
		 * @return string
		 */
		public function other_export( $names ) {
			if ( isset( $names['item type'] ) || isset( $names['item'] ) ) {
				return '';
			}
			if ( isset( $names['order id'] ) && ( isset( $names['order total (inc tax)'] ) || isset( $names['subtotal (inc tax)'] ) ) ) {
				return 'orders';
			}
			if ( isset( $names['email'] ) && ( isset( $names['address line 1'] ) || isset( $names['store credit'] ) || isset( $names['customer group'] ) || isset( $names['receive marketing emails'] ) ) ) {
				return 'customers';
			}
			return '';
		}

		/**
		 * A file is about to be read.
		 */
		public function begin() {
			$this->seen = array();
		}

		/**
		 * The product a row belongs to: a Product row starts one ( by its id ); SKU, Rule, Variant and Image rows belong to it.
		 *
		 * @param array  $row      Row.
		 * @param string $previous Previous key.
		 * @return string
		 */
		public function key( $row, $previous ) {
			$item = strtolower( trim( isset( $row['item'] ) ? (string) $row['item'] : '' ) );
			if ( 'product' !== $item ) {
				return (string) $previous;
			}
			$id = isset( $row['id'] ) ? trim( (string) $row['id'] ) : '';
			if ( '' !== $id ) {
				return 'id:' . $id;
			}
			$name                = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			$base                = 'name:' . md5( function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name ) );
			$this->seen[ $base ] = isset( $this->seen[ $base ] ) ? $this->seen[ $base ] + 1 : 1;
			return 1 === $this->seen[ $base ] ? $base : $base . '#' . $this->seen[ $base ];
		}

		/**
		 * BigCommerce's product addresses are at the top of the site ( /blue-shirt/ ): each is matched as it was.
		 *
		 * @return string[]
		 */
		public function redirect_bases() {
			return array();
		}

		/**
		 * What BigCommerce's export never has.
		 *
		 * @return string[]
		 */
		public function left_out() {
			return array(
				__( 'BigCommerce’s export has no reviews or bulk pricing, the newer export has no modifier options, and digital products come without their files.', 'wp-easycart' ),
			);
		}

		/**
		 * What this file leaves out: the newer export names brands and categories by number only.
		 *
		 * @param array $map Columns.
		 * @return string[]
		 */
		public function file_notes( $map ) {
			$notes = array();
			if ( ( isset( $map['category_ids'] ) && ! isset( $map['category'] ) ) || ( isset( $map['brand_id'] ) && ! isset( $map['brand'] ) ) ) {
				$notes[] = __( 'This is BigCommerce’s newer export, which names categories and brands by number only, so they don’t come across. To bring them, export with BigCommerce’s legacy Bulk Edit template.', 'wp-easycart' );
			}
			return $notes;
		}

		/**
		 * How to make the export.
		 *
		 * @return string
		 */
		public function how() {
			return __( 'In BigCommerce, go to Products › Export and export your products as a CSV file. The legacy Bulk Edit template keeps category and brand names.', 'wp-easycart' );
		}

		/**
		 * BigCommerce's help page.
		 *
		 * @return string
		 */
		public function help_url() {
			return 'https://support.bigcommerce.com/articles/en_US/Knowledge/Modern-Import-Export-Overview';
		}

		/**
		 * Choices a legacy SKU or Rule row names: "[RT]Size=Small,[CS]Color=Blue:#0099CC".
		 *
		 * @param string $value Product Name cell.
		 * @return array list of name, value, swatch, skip ( '' a variation, C a checkbox, P a pick list ).
		 */
		private static function legacy_choices( $value ) {
			$out = array();
			foreach ( preg_split( '/,(?=\s*\[[A-Z]+\])/', trim( (string) $value ) ) as $part ) {
				if ( ! preg_match( '/^\s*\[([A-Z]+)\]\s*([^=]+?)\s*=\s*(.*)$/s', $part, $m ) ) {
					continue;
				}
				$code   = strtoupper( $m[1] );
				$choice = trim( $m[3] );
				$swatch = '';
				if ( 'CS' === $code && preg_match( '/^(.*?)\s*:\s*(#[0-9a-f]{3,6}|https?:\/\/\S+)\s*$/i', $choice, $c ) ) {
					$choice = trim( $c[1] );
					$swatch = preg_match( '/^#[0-9a-f]{6}$/i', $c[2] ) ? strtolower( $c[2] ) : '';
				}
				$out[] = array(
					'name'   => trim( $m[2] ),
					'value'  => $choice,
					'swatch' => $swatch,
					'skip'   => 'C' === $code ? 'C' : ( in_array( $code, array( 'P', 'PI' ), true ) ? 'P' : '' ),
				);
			}
			return $out;
		}

		/**
		 * Choices a newer Variant row names: "Type=Rectangle|Name=Size|Value=M", swatches "Value=Red[#FF5500]", several back to
		 * back or a line each.
		 *
		 * @param string $value Options cell.
		 * @return array list of name, value, swatch, skip.
		 */
		private static function modern_choices( $value ) {
			$out = array();
			if ( ! preg_match_all( '/Type=([^|]*)\|Name=([^|]*)\|Value=(.*?)(?=\s*Type=|$)/s', (string) $value, $sets, PREG_SET_ORDER ) ) {
				return $out;
			}
			foreach ( $sets as $m ) {
				$choice = trim( $m[3] );
				$swatch = '';
				if ( preg_match( '/^(.*?)\s*\[(.*)\]$/s', $choice, $c ) ) {
					$choice = trim( $c[1] );
					$first  = trim( (string) strtok( $c[2], ';' ) );
					$swatch = preg_match( '/^#[0-9a-f]{6}$/i', $first ) ? strtolower( $first ) : '';
				}
				$out[] = array(
					'name'   => trim( $m[2] ),
					'value'  => $choice,
					'swatch' => $swatch,
					'skip'   => false !== stripos( $m[1], 'picklist' ) ? 'P' : '',
				);
			}
			return $out;
		}

		/**
		 * A Rule's change: [ADD]5, [REMOVE]2, [FIXED]20, each maybe a % of the product's price.
		 *
		 * @param string $value Cell.
		 * @param float  $base  The product's value.
		 * @param float  $now   The variation's value so far.
		 * @return float|null Null when the cell changes nothing.
		 */
		private static function adjust( $value, $base, $now ) {
			if ( ! preg_match( '/^\s*\[(ADD|REMOVE|FIXED)\]\s*([0-9.,]+)\s*(%?)\s*$/i', (string) $value, $m ) ) {
				return null;
			}
			$amount = self::number( $m[2] );
			if ( null === $amount ) {
				return null;
			}
			if ( '%' === $m[3] ) {
				$amount = $base * $amount / 100;
			}
			$how = strtoupper( $m[1] );
			if ( 'FIXED' === $how ) {
				return round( $amount, 4 );
			}
			return round( 'ADD' === $how ? $now + $amount : max( 0, $now - $amount ), 4 );
		}

		/**
		 * Category paths: "Shop All/Kitchen;Sale" ( "\/" is a slash in a name ); numbers alone are the newer export's ids.
		 *
		 * @param string $value Cell.
		 * @return array list of name lists.
		 */
		private static function category_paths( $value ) {
			$paths = array();
			foreach ( self::split( $value, ';' ) as $part ) {
				if ( preg_match( '/^\d+$/', $part ) ) {
					continue;
				}
				$names = array();
				foreach ( preg_split( '/(?<!\\\\)\//', $part ) as $name ) {
					$name = trim( str_replace( '\\/', '/', $name ) );
					if ( '' !== $name ) {
						$names[] = $name;
					}
				}
				if ( $names ) {
					$paths[] = $names;
				}
			}
			return $paths;
		}

		/**
		 * Custom fields as label => value: "Color=Blue;Material=Cotton", or the newer export's JSON.
		 *
		 * @param string $value Cell.
		 * @return array
		 */
		private static function custom_fields( $value ) {
			$value = trim( (string) $value );
			$out   = array();
			if ( '' === $value ) {
				return $out;
			}
			$json = json_decode( $value, true );
			if ( is_array( $json ) ) {
				foreach ( $json as $field ) {
					if ( is_array( $field ) && isset( $field['name'], $field['value'] ) ) {
						$out[ (string) $field['name'] ] = (string) $field['value'];
					}
				}
				return $out;
			}
			foreach ( self::split( $value, ';' ) as $pair ) {
				$at = strpos( $pair, '=' );
				if ( false !== $at ) {
					$out[ trim( substr( $pair, 0, $at ) ) ] = trim( substr( $pair, $at + 1 ) );
				}
			}
			return $out;
		}

		/**
		 * A yes / no cell BigCommerce writes Y / N, TRUE / FALSE or 1 / 0.
		 *
		 * @param array  $row      Row.
		 * @param string $key      Canonical key.
		 * @param bool   $fallback When empty.
		 * @return bool
		 */
		private static function flag( $row, $key, $fallback ) {
			return isset( $row[ $key ] ) ? self::yes( $row[ $key ], $fallback ) : $fallback;
		}

		/**
		 * A number above 0.
		 *
		 * @param array  $row Row.
		 * @param string $key Canonical key.
		 * @return float|null
		 */
		private static function positive( $row, $key ) {
			$number = isset( $row[ $key ] ) ? self::number( $row[ $key ] ) : null;
			return ( null !== $number && $number > 0 ) ? $number : null;
		}

		/**
		 * One product from its rows.
		 *
		 * @param string $key  Key.
		 * @param array  $rows Rows.
		 * @return array|null
		 */
		public function product( $key, $rows ) {
			$main = $rows[0];
			if ( 'product' !== strtolower( trim( isset( $main['item'] ) ? (string) $main['item'] : '' ) ) ) {
				return null;
			}
			$p          = self::blank( $key );
			$p['title'] = isset( $main['name'] ) ? trim( (string) $main['name'] ) : '';
			if ( '' === $p['title'] ) {
				return null;
			}
			$p['description'] = self::html_text( isset( $main['description'] ) ? $main['description'] : '' );
			$p['brand']       = isset( $main['brand'] ) ? trim( (string) $main['brand'] ) : '';
			$p['sku']         = isset( $main['sku'] ) ? trim( (string) $main['sku'] ) : '';
			$p['seo']         = isset( $main['seo'] ) ? (string) $main['seo'] : '';
			$barcode          = isset( $main['upc'] ) ? (string) preg_replace( '/\D+/', '', (string) $main['upc'] ) : '';
			$p['barcode']     = '' !== $barcode ? $barcode : ( isset( $main['gtin'] ) ? (string) preg_replace( '/\D+/', '', (string) $main['gtin'] ) : '' );
			$url              = trim( (string) wp_parse_url( isset( $main['url'] ) ? (string) $main['url'] : '', PHP_URL_PATH ), '/' );
			if ( '' !== $url ) {
				$p['path'] = strtolower( $url );
				$parts     = explode( '/', $url );
				$p['slug'] = sanitize_title( (string) preg_replace( '/\.html?$/i', '', (string) end( $parts ) ) );
			}
			$type = strtolower( trim( isset( $main['type'] ) ? (string) $main['type'] : '' ) );
			if ( in_array( $type, array( 'd', 'digital' ), true ) ) {
				$p['kind'] = 'digital';
			}
			if ( ! self::flag( $main, 'visible', true ) ) {
				$p['active'] = false;
				$p['status'] = 'hidden';
			} elseif ( ! self::flag( $main, 'allow', true ) ) {
				$p['active']  = false;
				$p['status']  = 'hidden';
				$p['notes'][] = __( 'Purchases were turned off for it in BigCommerce.', 'wp-easycart' );
			}

			/* Prices. */
			$price  = isset( $main['price'] ) ? self::number( $main['price'] ) : null;
			$sale   = self::positive( $main, 'sale' );
			$retail = self::positive( $main, 'retail' );
			if ( null !== $sale && null !== $price && $sale < $price ) {
				$p['price']      = $sale;
				$p['list_price'] = $price;
			} else {
				$p['price']      = $price;
				$p['list_price'] = ( null !== $retail && null !== $price && $retail > $price ) ? $retail : null;
			}
			$base        = null !== $p['price'] ? (float) $p['price'] : 0.0;
			$p['cost']   = self::positive( $main, 'cost' );
			$p['weight'] = self::positive( $main, 'weight' );
			$p['width']  = self::positive( $main, 'width' );
			$p['height'] = self::positive( $main, 'height' );
			$p['length'] = self::positive( $main, 'depth' );
			$tracking    = strtolower( trim( isset( $main['tracking'] ) ? (string) $main['tracking'] : '' ) );
			$by_product  = in_array( $tracking, array( 'by product', 'product' ), true );
			$by_variant  = in_array( $tracking, array( 'by option', 'variant', 'by variant' ), true );
			if ( $by_product && isset( $main['stock'] ) && null !== self::number( $main['stock'] ) ) {
				$p['stock'] = max( 0, (int) self::number( $main['stock'] ) );
			}

			/* Categories by name ( the legacy layout ); the newer layout's numbers are left out ( file_notes() ). */
			$cells = array();
			if ( isset( $main['category'] ) ) {
				$cells[] = (string) $main['category'];
			}
			if ( isset( $main['category_ids'] ) ) {
				$cells[] = (string) $main['category_ids'];
			}
			foreach ( $cells as $cell ) {
				foreach ( self::category_paths( $cell ) as $path ) {
					$p['categories'][] = array(
						'group' => 'category',
						'path'  => $path,
					);
				}
			}

			/* Custom fields: the Specifications tab. */
			$p['specs'] = self::spec_rows( self::custom_fields( isset( $main['custom'] ) ? $main['custom'] : '' ) );

			/* Pictures: the thumbnail first, then by sort order. */
			$images = array();
			$seq    = 0;
			$add    = function ( $address, $alt, $thumb, $sort ) use ( &$images, &$seq ) {
				$address = self::url( $address );
				if ( '' !== $address ) {
					$images[] = array(
						'url'   => $address,
						'alt'   => trim( (string) $alt ),
						'thumb' => $thumb ? 0 : 1,
						'sort'  => null !== $sort ? $sort : 100000,
						'seq'   => $seq++,
					);
				}
			};
			for ( $n = 1; $n <= self::IMAGES; $n++ ) {
				$address = isset( $main[ 'imgurl_' . $n ] ) ? (string) $main[ 'imgurl_' . $n ] : '';
				$address = '' !== self::url( $address ) ? $address : ( isset( $main[ 'imgfile_' . $n ] ) ? (string) $main[ 'imgfile_' . $n ] : '' );
				$add( $address, isset( $main[ 'imgdesc_' . $n ] ) ? $main[ 'imgdesc_' . $n ] : '', self::flag( $main, 'imgthumb_' . $n, false ), isset( $main[ 'imgsort_' . $n ] ) ? self::number( $main[ 'imgsort_' . $n ] ) : null );
			}
			foreach ( $rows as $row ) {
				$item = strtolower( trim( isset( $row['item'] ) ? (string) $row['item'] : '' ) );
				if ( 'image' === $item || ( 'product' === $item && $row === $main ) ) {
					$address = isset( $row['img_export'] ) && '' !== self::url( $row['img_export'] ) ? $row['img_export'] : ( isset( $row['img_import'] ) ? $row['img_import'] : '' );
					$add( $address, isset( $row['img_desc'] ) ? $row['img_desc'] : '', self::flag( $row, 'img_thumb', false ), isset( $row['img_sort'] ) ? self::number( $row['img_sort'] ) : null );
				}
			}
			usort(
				$images,
				function ( $a, $b ) {
					if ( $a['thumb'] !== $b['thumb'] ) {
						return $a['thumb'] - $b['thumb'];
					}
					if ( $a['sort'] !== $b['sort'] ) {
						return $a['sort'] < $b['sort'] ? -1 : 1;
					}
					return $a['seq'] - $b['seq'];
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

			/* Variations: legacy SKU rows ( with the Rule rows under them ) or newer Variant rows. */
			$options  = array(); /* name => values, in the order they first come */
			$swatches = array();
			$variants = array();
			$skipped  = array(); /* pick lists: named in the report */
			$checks   = array(); /* checkboxes: name => what ticking it adds ( D14: the product's own modifier ) */
			$last     = -1;
			foreach ( $rows as $row ) {
				$item = strtolower( trim( isset( $row['item'] ) ? (string) $row['item'] : '' ) );
				if ( ! in_array( $item, array( 'sku', 'variant', 'rule' ), true ) ) {
					continue;
				}
				$choices = 'variant' === $item ? self::modern_choices( isset( $row['options'] ) ? $row['options'] : '' ) : self::legacy_choices( isset( $row['name'] ) ? $row['name'] : '' );
				$picked  = array();
				$ticked  = array();
				foreach ( $choices as $choice ) {
					if ( 'C' === $choice['skip'] && '' !== $choice['name'] ) {
						$checks[ $choice['name'] ] = isset( $checks[ $choice['name'] ] ) ? $checks[ $choice['name'] ] : 0.0;
						$ticked[]                  = $choice['name'];
						continue;
					}
					if ( '' !== $choice['skip'] ) {
						$skipped[ $choice['name'] ] = true;
						continue;
					}
					if ( '' === $choice['name'] || '' === $choice['value'] ) {
						continue;
					}
					$picked[ $choice['name'] ] = $choice['value'];
					if ( 'rule' !== $item ) {
						if ( ! isset( $options[ $choice['name'] ] ) ) {
							$options[ $choice['name'] ] = array();
						}
						if ( ! in_array( $choice['value'], $options[ $choice['name'] ], true ) ) {
							$options[ $choice['name'] ][] = $choice['value'];
						}
						if ( '' !== $choice['swatch'] ) {
							$swatches[ $choice['name'] ][ $choice['value'] ] = $choice['swatch'];
						}
					}
				}
				if ( 'rule' === $item && ! $picked && $ticked ) {
					/* A rule on a checkbox: what ticking it adds. */
					foreach ( $ticked as $name ) {
						$add = self::adjust( isset( $row['price'] ) ? $row['price'] : '', $base, 0.0 );
						if ( null !== $add ) {
							$checks[ $name ] = max( 0.0, $add );
						}
					}
					continue;
				}
				if ( 'rule' === $item ) {
					/* A rule changes the variations that have its choices, or the SKU row just above it. */
					$targets = array();
					foreach ( $variants as $index => $variant ) {
						$match = (bool) $picked;
						foreach ( $picked as $name => $value ) {
							$match = $match && isset( $variant['picked'][ $name ] ) && 0 === strcasecmp( $variant['picked'][ $name ], $value );
						}
						if ( $match ) {
							$targets[] = $index;
						}
					}
					if ( ! $picked && $last >= 0 ) {
						$targets = array( $last );
					}
					foreach ( $targets as $index ) {
						$now = null !== $variants[ $index ]['price'] ? (float) $variants[ $index ]['price'] : $base;
						$new = self::adjust( isset( $row['price'] ) ? $row['price'] : '', $base, $now );
						if ( null !== $new ) {
							$variants[ $index ]['price'] = $new;
						}
						$weight = null !== $variants[ $index ]['weight'] ? (float) $variants[ $index ]['weight'] : (float) $p['weight'];
						$heavy  = self::adjust( isset( $row['weight'] ) ? $row['weight'] : '', (float) $p['weight'], $weight );
						if ( null !== $heavy ) {
							$variants[ $index ]['weight'] = $heavy;
						}
						if ( ! self::flag( $row, 'allow', true ) || ! self::flag( $row, 'visible', true ) ) {
							$variants[ $index ]['enabled'] = false;
						}
						$picture = self::url( isset( $row['imgfile_1'] ) ? $row['imgfile_1'] : '' );
						if ( '' !== $picture ) {
							$variants[ $index ]['image'] = $picture;
						}
					}
					continue;
				}
				if ( ! $picked ) {
					continue;
				}
				$raw = isset( $row['price'] ) ? trim( (string) $row['price'] ) : '';
				$own = self::adjust( $raw, $base, $base ); /* a SKU row may carry its own [ADD] change */
				if ( null === $own && '' !== $raw && false === strpos( $raw, '[' ) ) {
					$own = self::number( $raw );
				}
				$own_off = 'variant' === $item ? self::positive( $row, 'sale' ) : null;
				if ( null !== $own_off && ( null === $own || $own_off < $own ) ) {
					$own = $own_off;
				}
				$stock      = ( $by_variant && isset( $row['stock'] ) && null !== self::number( $row['stock'] ) ) ? max( 0, (int) self::number( $row['stock'] ) ) : null;
				$upc        = isset( $row['upc'] ) ? (string) preg_replace( '/\D+/', '', (string) $row['upc'] ) : '';
				$variants[] = array(
					'picked'     => $picked,
					'sku'        => isset( $row['sku'] ) ? trim( (string) $row['sku'] ) : '',
					'price'      => $own,
					'list_price' => null,
					'cost'       => self::positive( $row, 'cost' ),
					'stock'      => $stock,
					'weight'     => self::positive( $row, 'weight' ),
					'image'      => self::url( isset( $row['variant_image'] ) ? $row['variant_image'] : '' ),
					'barcode'    => $upc,
					'enabled'    => self::flag( $row, 'allow', true ),
				);
				$last       = count( $variants ) - 1;
			}
			if ( $skipped ) {
				/* translators: %s: option names. */
				$p['notes'][] = sprintf( __( 'Not imported from BigCommerce: %s ( a pick list of other products ). Add it in Options & variants.', 'wp-easycart' ), '“' . implode( '”, “', array_keys( $skipped ) ) . '”' );
			}
			foreach ( $checks as $name => $add ) {
				$p['modifiers'][] = array(
					'type'     => 'checkbox',
					'name'     => $name,
					'required' => false,
					'items'    => array(
						array(
							'name'  => $name,
							'price' => round( $add, 2 ),
						),
					),
				);
			}
			foreach ( $options as $name => $values ) {
				$option = array(
					'name'   => $name,
					'values' => $values,
				);
				if ( ! empty( $swatches[ $name ] ) ) {
					$option['swatches'] = $swatches[ $name ];
				}
				$p['options'][] = $option;
			}
			foreach ( $variants as $variant ) {
				$values = array();
				foreach ( array_keys( $options ) as $name ) {
					$values[] = isset( $variant['picked'][ $name ] ) ? $variant['picked'][ $name ] : '';
				}
				$variant['values'] = $values;
				unset( $variant['picked'] );
				$p['variants'][] = $variant;
			}
			if ( $p['variants'] ) {
				$p['stock'] = $by_variant ? null : $p['stock'];
			}
			return $p;
		}
	}

endif;
