<?php
/**
 * WP EasyCart — Etsy's listings download ( 6.0.9 ).
 *
 * Shop Manager › Settings › Options › Download Data › "Currently for Sale Listings": one row a listing, in capitals: TITLE,
 * DESCRIPTION ( plain text with line breaks ), PRICE, CURRENCY_CODE, QUANTITY, TAGS, MATERIALS, IMAGE1 … IMAGE10, VARIATION 1
 * TYPE / NAME / VALUES, VARIATION 2 …, SKU. A variation's values are one cell ( "S,M,L" ); with variations, SKU lists the
 * variations' SKUs the same way. The file has no price, stock or SKU a variation of its own, no listing id or address, no
 * weights, sections or shipping profiles, and only active listings. Digital listings are not marked.
 * Sources: https://help.etsy.com/hc/en-us/articles/360000343508, https://help.shopify.com/en/manual/migrating-to-shopify/migrating-from-etsy
 * and https://woocommerce.com/document/importing-products-from-etsy/ ( read 2026-11-23 ). Etsy publishes no header row: every
 * name is matched without regard to case or spacing.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sheet_etsy' ) ) :

	/**
	 * Etsy.
	 */
	class wp_easycart_import_sheet_etsy extends wp_easycart_import_sheet {

		/**
		 * Titles seen in this file ( two listings with one title stay two products ).
		 *
		 * @var array
		 */
		private $seen = array();

		/**
		 * Rows read.
		 *
		 * @var int
		 */
		private $rows = 0;

		/**
		 * Format id.
		 *
		 * @return string
		 */
		public function id() {
			return 'etsy';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Etsy';
		}

		/**
		 * Canonical key => header names.
		 *
		 * @return array
		 */
		public function columns() {
			$columns = array(
				'listing_id'  => array( 'LISTING_ID', 'LISTING ID' ),
				'title'       => array( 'TITLE' ),
				'description' => array( 'DESCRIPTION' ),
				'price'       => array( 'PRICE' ),
				'currency'    => array( 'CURRENCY_CODE', 'CURRENCY CODE' ),
				'quantity'    => array( 'QUANTITY' ),
				'tags'        => array( 'TAGS' ),
				'materials'   => array( 'MATERIALS' ),
				'sku'         => array( 'SKU' ),
			);
			for ( $n = 1; $n <= 10; $n++ ) {
				$columns[ 'image' . $n ] = array( 'IMAGE' . $n, 'IMAGE ' . $n, 'IMAGE_' . $n );
			}
			for ( $n = 1; $n <= 2; $n++ ) {
				$columns[ 'var' . $n . '_type' ]   = array( 'VARIATION ' . $n . ' TYPE', 'VARIATION_' . $n . '_TYPE' );
				$columns[ 'var' . $n . '_name' ]   = array( 'VARIATION ' . $n . ' NAME', 'VARIATION_' . $n . '_NAME' );
				$columns[ 'var' . $n . '_values' ] = array( 'VARIATION ' . $n . ' VALUES', 'VARIATION_' . $n . '_VALUES' );
			}
			return $columns;
		}

		/**
		 * Every Etsy listings download has these.
		 *
		 * @return string[]
		 */
		public function required() {
			return array( 'title', 'price', 'quantity' );
		}

		/**
		 * An orders download ( order items, orders ).
		 *
		 * @param array $names Header names.
		 * @return string
		 */
		public function other_export( $names ) {
			if ( isset( $names['sale date'] ) && ( isset( $names['order id'] ) || isset( $names['item name'] ) ) ) {
				return 'orders';
			}
			return '';
		}

		/**
		 * A file is about to be read.
		 */
		public function begin() {
			$this->seen = array();
			$this->rows = 0;
		}

		/**
		 * The product a row belongs to: each row is a listing, named by its title ( a second listing with the same title gets
		 * "#2", so a rerun of the same file finds each again ).
		 *
		 * @param array  $row      Row.
		 * @param string $previous Previous key.
		 * @return string
		 */
		public function key( $row, $previous ) {
			++$this->rows;
			$id = isset( $row['listing_id'] ) ? trim( (string) $row['listing_id'] ) : '';
			if ( '' !== $id ) {
				return 'id:' . $id;
			}
			$title = isset( $row['title'] ) ? trim( (string) $row['title'] ) : '';
			if ( '' === $title ) {
				return 'row:' . $this->rows; /* no title: counted as left out */
			}
			$base                = 'title:' . md5( function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title ) );
			$this->seen[ $base ] = isset( $this->seen[ $base ] ) ? $this->seen[ $base ] + 1 : 1;
			return 1 === $this->seen[ $base ] ? $base : $base . '#' . $this->seen[ $base ];
		}

		/**
		 * What Etsy's download never has.
		 *
		 * @return string[]
		 */
		public function left_out() {
			return array(
				__( 'Etsy’s file has only active listings, with no weights, shop sections, shipping profiles or listing addresses. It doesn’t say which listings are digital: switch off shipping on those and add their files.', 'wp-easycart' ),
			);
		}

		/**
		 * How to make the download.
		 *
		 * @return string
		 */
		public function how() {
			return __( 'In Etsy, go to Shop Manager › Settings › Options › Download Data, and click Download CSV under Currently for Sale Listings.', 'wp-easycart' );
		}

		/**
		 * Etsy's help page.
		 *
		 * @return string
		 */
		public function help_url() {
			return 'https://help.etsy.com/hc/en-us/articles/360000343508';
		}

		/**
		 * A list cell: commas or pipes between values.
		 *
		 * @param string $value Cell.
		 * @return string[]
		 */
		private static function values( $value ) {
			return self::split( str_replace( '|', ',', (string) $value ) );
		}

		/**
		 * One product from its row.
		 *
		 * @param string $key  Key.
		 * @param array  $rows Its row.
		 * @return array|null
		 */
		public function product( $key, $rows ) {
			$row        = $rows[0];
			$p          = self::blank( $key );
			$p['title'] = isset( $row['title'] ) ? trim( (string) $row['title'] ) : '';
			if ( '' === $p['title'] ) {
				return null;
			}
			$p['description'] = self::html_text( isset( $row['description'] ) ? $row['description'] : '' );
			$p['price']       = isset( $row['price'] ) ? self::number( $row['price'] ) : null;
			$p['currency']    = isset( $row['currency'] ) ? strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', (string) $row['currency'] ) ) : '';
			$quantity         = isset( $row['quantity'] ) ? self::number( $row['quantity'] ) : null;
			$p['stock']       = null !== $quantity ? max( 0, (int) $quantity ) : null;
			foreach ( self::values( isset( $row['tags'] ) ? $row['tags'] : '' ) as $tag ) {
				$p['categories'][] = array(
					'group' => 'tags',
					'path'  => array( $tag ),
				);
			}
			$materials = self::values( isset( $row['materials'] ) ? $row['materials'] : '' );
			if ( $materials ) {
				$p['specs'] = self::spec_rows( array( __( 'Materials', 'wp-easycart' ) => implode( ', ', $materials ) ) );
			}
			for ( $n = 1; $n <= 10; $n++ ) {
				$address = isset( $row[ 'image' . $n ] ) ? self::url( $row[ 'image' . $n ] ) : '';
				if ( '' !== $address ) {
					$p['images'][] = array(
						'url' => $address,
						'alt' => '',
					);
				}
			}

			/* Variations: their names and values; the file has nothing a variation of its own but, with one variation, its SKUs. */
			for ( $n = 1; $n <= 2; $n++ ) {
				$name   = isset( $row[ 'var' . $n . '_name' ] ) ? trim( (string) $row[ 'var' . $n . '_name' ] ) : '';
				$name   = '' !== $name ? $name : ( isset( $row[ 'var' . $n . '_type' ] ) ? trim( (string) $row[ 'var' . $n . '_type' ] ) : '' );
				$values = self::values( isset( $row[ 'var' . $n . '_values' ] ) ? $row[ 'var' . $n . '_values' ] : '' );
				if ( '' !== $name && $values ) {
					$p['options'][] = array(
						'name'   => $name,
						'values' => $values,
					);
				}
			}
			$skus = self::split( isset( $row['sku'] ) ? $row['sku'] : '' );
			if ( ! $p['options'] ) {
				$p['sku'] = $skus ? $skus[0] : '';
				if ( count( $skus ) > 1 ) {
					/* translators: %s: SKUs. */
					$p['notes'][] = sprintf( __( 'Etsy listed more than one SKU for it ( %s ): the first was kept.', 'wp-easycart' ), implode( ', ', $skus ) );
				}
				return $p;
			}
			if ( 1 === count( $p['options'] ) && count( $skus ) === count( $p['options'][0]['values'] ) ) {
				foreach ( $p['options'][0]['values'] as $index => $value ) {
					$p['variants'][] = array(
						'values'     => array( $value ),
						'sku'        => $skus[ $index ],
						'price'      => null,
						'list_price' => null,
						'cost'       => null,
						'stock'      => null,
						'weight'     => null,
						'image'      => '',
						'barcode'    => '',
						'enabled'    => true,
					);
				}
			} elseif ( $skus ) {
				/* translators: %s: SKUs. */
				$p['notes'][] = sprintf( __( 'Its SKUs ( %s ) don’t match its variations one to one, so they were not copied.', 'wp-easycart' ), implode( ', ', $skus ) );
			}
			$p['notes'][] = __( 'Etsy’s file has no price or stock for each variation: they came in at the listing’s price and share its stock. Set their own in Options & variants.', 'wp-easycart' );
			return $p;
		}
	}

endif;
