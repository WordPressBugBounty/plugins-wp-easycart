<?php
/**
 * WP EasyCart — a spreadsheet format the spreadsheet importer reads ( 6.0.9 ).
 *
 * The spreadsheet importer ( wp_easycart_import_spreadsheet ) takes the export another platform already makes and names the
 * platform from its header row ( D1 of the importers plan ). Each platform
 * is one format, registered through the filter wp_easycart_import_sheet_formats ( id => class name or object ):
 *
 * - columns(): canonical key => list of header names ( any case, spaces collapsed ), every alias the platform has used, so a
 *   file is read by its header names, never by column position.
 * - required(): the canonical keys a file of this platform always has; score() counts the columns a file matches.
 * - other_export( $map ): a customers or orders export of the platform, recognized so the merchant is told what it is.
 * - begin(): a file is about to be read ( a format that counts rows keeps its count from here ).
 * - key( $row, $previous ): which product a row belongs to; product( $rows ): every row of one product as one product record
 *   ( see wp_easycart_import_spreadsheet::import_product() for its keys ).
 * - units(), redirect_bases(), left_out(), how(): what the file does not say, old addresses, what never comes across.
 *
 * wp_easycart_import_sheet_file reads the file: the separator sniffed from the header row ( comma, semicolon, tab ), a byte
 * order mark skipped, UTF-16 ( Excel's "Unicode text" ) turned into UTF-8 once, Windows-1252 ( Excel's "CSV" on Windows )
 * read cell by cell.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sheet' ) ) :

	/**
	 * A platform's export file.
	 */
	abstract class wp_easycart_import_sheet {

		/**
		 * Format id ( shopify, squarespace … ).
		 *
		 * @return string
		 */
		abstract public function id();

		/**
		 * The platform's name.
		 *
		 * @return string
		 */
		abstract public function label();

		/**
		 * Canonical key => header names.
		 *
		 * @return array
		 */
		abstract public function columns();

		/**
		 * The canonical keys every products export of this platform has.
		 *
		 * @return string[]
		 */
		abstract public function required();

		/**
		 * The product a row belongs to.
		 *
		 * @param array  $row      Canonical key => cell.
		 * @param string $previous The previous row's product key.
		 * @return string '' = not a product row ( skipped ).
		 */
		abstract public function key( $row, $previous );

		/**
		 * One product from its rows.
		 *
		 * @param string $key  Product key.
		 * @param array  $rows Its rows, in file order ( canonical key => cell ).
		 * @return array|null The product record, null to leave the rows out.
		 */
		abstract public function product( $key, $rows );

		/**
		 * A file is about to be read: called before its first row ( a format whose rows have no product id counts titles ).
		 */
		public function begin() {
		}

		/**
		 * How many columns of this platform a header row has ( 0 = not this platform's products export ).
		 *
		 * @param array $map Canonical key => column index, from map().
		 * @return int
		 */
		public function score( $map ) {
			foreach ( $this->required() as $key ) {
				if ( ! isset( $map[ $key ] ) ) {
					return 0;
				}
			}
			return count( $map );
		}

		/**
		 * The canonical key of each column of a header row.
		 *
		 * @param string[] $headers Header row.
		 * @return array canonical key => column index ( the first column with that name ).
		 */
		public function map( $headers ) {
			$names = array();
			foreach ( $this->columns() as $key => $aliases ) {
				foreach ( (array) $aliases as $alias ) {
					$names[ self::header_name( $alias ) ] = $key;
				}
			}
			$map = array();
			foreach ( (array) $headers as $index => $header ) {
				$name = self::header_name( $header );
				if ( isset( $names[ $name ] ) && ! isset( $map[ $names[ $name ] ] ) ) {
					$map[ $names[ $name ] ] = (int) $index;
				}
			}
			return $map;
		}

		/**
		 * A header as it is compared: trimmed, lower case, spaces collapsed.
		 *
		 * @param string $header Header.
		 * @return string
		 */
		public static function header_name( $header ) {
			$header = trim( (string) preg_replace( '/\s+/u', ' ', (string) $header ) );
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $header, 'UTF-8' ) : strtolower( $header );
		}

		/**
		 * A row as canonical key => cell.
		 *
		 * @param array $cells Cells.
		 * @param array $map   From map().
		 * @return array
		 */
		public function row( $cells, $map ) {
			$row = array();
			foreach ( $map as $key => $index ) {
				$row[ $key ] = isset( $cells[ $index ] ) ? trim( (string) $cells[ $index ] ) : '';
			}
			return $row;
		}

		/**
		 * Another export of this platform ( customers, orders ) from its header row.
		 *
		 * @param array $names Lower case header names => true.
		 * @return string '' | customers | orders.
		 */
		public function other_export( $names ) {
			return '';
		}

		/**
		 * The units the file's numbers are in ( '' = the file does not say: asked once, D15 ).
		 *
		 * @return array weight ( g | kg | lb | oz | '' ), dimension ( cm | in | '' ).
		 */
		public function units() {
			return array(
				'weight'    => '',
				'dimension' => '',
			);
		}

		/**
		 * What this file as a whole leaves out, from its header row ( a column the platform drops in some exports ).
		 *
		 * @param array $map From map().
		 * @return string[]
		 */
		public function file_notes( $map ) {
			return array();
		}

		/**
		 * The first parts of the platform's product addresses ( products/, collections/ ), for redirects.
		 *
		 * @return string[]
		 */
		public function redirect_bases() {
			return array();
		}

		/**
		 * What never comes across from this platform's file, in a line each.
		 *
		 * @return string[]
		 */
		public function left_out() {
			return array();
		}

		/**
		 * How the merchant makes the export, in one line.
		 *
		 * @return string
		 */
		public function how() {
			return '';
		}

		/**
		 * The platform's help page for the export.
		 *
		 * @return string
		 */
		public function help_url() {
			return '';
		}

		// ---- Helpers for products ----.

		/**
		 * A yes / no cell.
		 *
		 * @param string $value    Cell.
		 * @param bool   $fallback When empty.
		 * @return bool
		 */
		protected static function yes( $value, $fallback = false ) {
			$value = strtolower( trim( (string) $value ) );
			if ( '' === $value ) {
				return (bool) $fallback;
			}
			return in_array( $value, array( 'true', 'yes', 'y', '1', 'on', 'active', 'visible', 'published' ), true );
		}

		/**
		 * A number from a cell ( a comma decimal and thousands marks read the way the cell writes them ).
		 *
		 * @param string $value Cell.
		 * @return float|null Null when the cell holds no number.
		 */
		protected static function number( $value ) {
			$value = trim( (string) $value );
			$value = preg_replace( '/[^0-9,.\-]/', '', $value );
			if ( '' === $value || '-' === $value ) {
				return null;
			}
			$comma = strrpos( $value, ',' );
			$dot   = strrpos( $value, '.' );
			if ( false !== $comma && false !== $dot ) {
				if ( $comma > $dot ) {
					$value = str_replace( array( '.', ',' ), array( '', '.' ), $value ); /* 1.234,56 */
				} else {
					$value = str_replace( ',', '', $value ); /* 1,234.56 */
				}
			} elseif ( false !== $comma ) {
				/* One comma followed by exactly three digits is a thousands mark ( 1,234 ), else a decimal comma ( 12,5 ). */
				$value = preg_match( '/^-?\d{1,3}(,\d{3})+$/', $value ) ? str_replace( ',', '', $value ) : str_replace( ',', '.', $value );
			}
			return is_numeric( $value ) ? (float) $value : null;
		}

		/**
		 * A list from a cell ( comma separated, trimmed, without empty parts or repeats ).
		 *
		 * @param string $value     Cell.
		 * @param string $separator Separator.
		 * @return string[]
		 */
		protected static function split( $value, $separator = ',' ) {
			$out = array();
			foreach ( explode( $separator, (string) $value ) as $part ) {
				$part = trim( $part );
				if ( '' !== $part && ! in_array( $part, $out, true ) ) {
					$out[] = $part;
				}
			}
			return $out;
		}

		/**
		 * The first cell of the rows that is not empty.
		 *
		 * @param array  $rows Rows.
		 * @param string $key  Canonical key.
		 * @return string
		 */
		protected static function first( $rows, $key ) {
			foreach ( $rows as $row ) {
				if ( isset( $row[ $key ] ) && '' !== $row[ $key ] ) {
					return (string) $row[ $key ];
				}
			}
			return '';
		}

		/**
		 * A web address from a cell ( http or https only ), protocol-relative addresses given https.
		 *
		 * @param string $value Cell.
		 * @return string
		 */
		protected static function url( $value ) {
			$value = trim( (string) $value );
			if ( 0 === strpos( $value, '//' ) ) {
				$value = 'https:' . $value;
			}
			return preg_match( '#^https?://#i', $value ) ? esc_url_raw( $value ) : '';
		}

		/**
		 * A description as HTML: a cell with tags stays as it is, plain text with line breaks becomes paragraphs.
		 *
		 * @param string $value Cell.
		 * @return string
		 */
		protected static function html_text( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value || preg_match( '/<[a-z][^>]*>/i', $value ) ) {
				return $value;
			}
			return trim( wpautop( esc_html( $value ) ) );
		}

		/**
		 * A product's details as the Specifications tab shows them: one line a label.
		 *
		 * @param array $rows Label => value.
		 * @return string HTML.
		 */
		protected static function spec_rows( $rows ) {
			$html = '';
			foreach ( (array) $rows as $label => $value ) {
				$label = trim( wp_strip_all_tags( (string) $label ) );
				$value = trim( wp_strip_all_tags( (string) $value ) );
				if ( '' !== $label && '' !== $value ) {
					$html .= '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</li>';
				}
			}
			return '' !== $html ? '<ul>' . $html . '</ul>' : '';
		}

		/**
		 * An empty product record.
		 *
		 * @param string $key Product key.
		 * @return array
		 */
		protected static function blank( $key ) {
			return array(
				'key'         => (string) $key,
				'title'       => '',
				'description' => '',
				'short'       => '',
				'sku'         => '',
				'price'       => null,
				'list_price'  => null,
				'cost'        => null,
				'active'      => true,
				'status'      => '',
				'shippable'   => true,
				'taxable'     => true,
				'weight'      => null,
				'length'      => null,
				'width'       => null,
				'height'      => null,
				'stock'       => null,
				'backorders'  => false,
				'brand'       => '',
				'categories'  => array(),
				'images'      => array(),
				'options'     => array(),
				'variants'    => array(),
				'barcode'     => '',
				'seo'         => '',
				'slug'        => '',
				'path'        => '',
				'kind'        => 'physical',
				'notes'       => array(),
				'specs'       => '',
				'badge'       => '',
				'currency'    => '',
				'modifiers'   => array(),
			);
		}
	}

endif;

if ( ! class_exists( 'wp_easycart_import_sheet_file' ) ) :

	/**
	 * Reads an uploaded spreadsheet: separator, encoding, rows.
	 */
	class wp_easycart_import_sheet_file {

		/**
		 * File handle.
		 *
		 * @var resource|false
		 */
		private $handle = false;

		/**
		 * Separator.
		 *
		 * @var string
		 */
		public $separator = ',';

		/**
		 * The file is Windows-1252, not UTF-8.
		 *
		 * @var bool
		 */
		public $legacy = false;

		/**
		 * Open a file ( a UTF-16 file is rewritten as UTF-8 first ).
		 *
		 * @param string $path Path.
		 * @return wp_easycart_import_sheet_file|WP_Error
		 */
		public static function open( $path ) {
			$head = (string) file_get_contents( $path, false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own upload, first 64 KB.
			$bom  = substr( $head, 0, 2 );
			if ( "\xFF\xFE" === $bom || "\xFE\xFF" === $bom ) {
				$converted = self::from_utf16( $path, ( "\xFE\xFF" === $bom ) ? 'UTF-16BE' : 'UTF-16LE' );
				if ( is_wp_error( $converted ) ) {
					return $converted;
				}
				$head = (string) file_get_contents( $path, false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own upload, first 64 KB.
			}
			if ( false !== strpos( $head, "\0" ) ) {
				return new WP_Error( 'wp_easycart_sheet_binary', __( 'That is not a CSV file. Export the products as CSV from your old store, or save the sheet as CSV, and try again.', 'wp-easycart' ) );
			}
			$file         = new self();
			$file->handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streamed read of the plugin's own upload.
			if ( ! $file->handle ) {
				return new WP_Error( 'wp_easycart_sheet_open', __( 'The uploaded file could not be opened.', 'wp-easycart' ) );
			}
			$file->separator = self::sniff( $head );
			$sample          = strlen( $head ) > 4 ? substr( $head, 0, strlen( $head ) - 3 ) : $head; /* a character cut at the end is not an error */
			$file->legacy    = ! preg_match( '//u', $sample );
			if ( "\xEF\xBB\xBF" === substr( $head, 0, 3 ) ) {
				fseek( $file->handle, 3 );
			}
			return $file;
		}

		/**
		 * Rewrite a UTF-16 file as UTF-8 ( in place ).
		 *
		 * @param string $path     Path.
		 * @param string $encoding UTF-16LE or UTF-16BE.
		 * @return true|WP_Error
		 */
		private static function from_utf16( $path, $encoding ) {
			if ( ! function_exists( 'mb_convert_encoding' ) ) {
				return new WP_Error( 'wp_easycart_sheet_encoding', __( 'This file is saved as Unicode text. Save it as "CSV UTF-8" and try again.', 'wp-easycart' ) );
			}
			$in  = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the plugin's own upload.
			$out = fopen( $path . '.utf8', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the plugin's own upload.
			if ( ! $in || ! $out ) {
				return new WP_Error( 'wp_easycart_sheet_open', __( 'The uploaded file could not be opened.', 'wp-easycart' ) );
			}
			fread( $in, 2 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- skip the byte order mark.
			while ( ! feof( $in ) ) {
				$chunk = (string) fread( $in, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- an even number of bytes: whole UTF-16 units.
				if ( '' !== $chunk ) {
					fwrite( $out, (string) mb_convert_encoding( $chunk, 'UTF-8', $encoding ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- the plugin's own upload.
				}
			}
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the plugin's own upload.
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the plugin's own upload.
			return @rename( $path . '.utf8', $path ) ? true : new WP_Error( 'wp_easycart_sheet_open', __( 'The uploaded file could not be opened.', 'wp-easycart' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename -- a failure is reported.
		}

		/**
		 * The separator of the header row: comma, semicolon or tab, whichever it has most of outside quotes.
		 *
		 * @param string $head The file's first bytes.
		 * @return string
		 */
		public static function sniff( $head ) {
			$line   = '';
			$quoted = false;
			$length = strlen( $head );
			for ( $i = 0; $i < $length; $i++ ) {
				$char = $head[ $i ];
				if ( '"' === $char ) {
					$quoted = ! $quoted;
				} elseif ( ! $quoted && ( "\n" === $char || "\r" === $char ) ) {
					break;
				}
				if ( ! $quoted ) {
					$line .= $char;
				}
			}
			$best  = ',';
			$count = substr_count( $line, ',' );
			foreach ( array( ';', "\t" ) as $separator ) {
				if ( substr_count( $line, $separator ) > $count ) {
					$best  = $separator;
					$count = substr_count( $line, $separator );
				}
			}
			return $best;
		}

		/**
		 * The next row ( cells in UTF-8 ), or null at the end.
		 *
		 * @return array|null
		 */
		public function row() {
			if ( ! $this->handle ) {
				return null;
			}
			$cells = fgetcsv( $this->handle, 0, $this->separator, '"', '\\' );
			if ( false === $cells || null === $cells ) {
				return null;
			}
			if ( $this->legacy ) {
				foreach ( $cells as $index => $cell ) {
					$cells[ $index ] = self::to_utf8( (string) $cell );
				}
			}
			return $cells;
		}

		/**
		 * Where the next row starts.
		 *
		 * @return int
		 */
		public function tell() {
			return $this->handle ? (int) ftell( $this->handle ) : 0;
		}

		/**
		 * Go to a row.
		 *
		 * @param int $offset From tell().
		 */
		public function seek( $offset ) {
			if ( $this->handle ) {
				fseek( $this->handle, (int) $offset );
			}
		}

		/**
		 * Close the file.
		 */
		public function close() {
			if ( $this->handle ) {
				fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streamed read.
			}
			$this->handle = false;
		}

		/**
		 * A Windows-1252 cell in UTF-8.
		 *
		 * @param string $cell Cell.
		 * @return string
		 */
		public static function to_utf8( $cell ) {
			if ( '' === $cell || preg_match( '//u', $cell ) ) {
				return $cell;
			}
			if ( function_exists( 'mb_convert_encoding' ) ) {
				return (string) mb_convert_encoding( $cell, 'UTF-8', 'Windows-1252' );
			}
			if ( function_exists( 'iconv' ) ) {
				$out = iconv( 'Windows-1252', 'UTF-8//IGNORE', $cell ); /* a server without mbstring */
				return false !== $out ? (string) $out : $cell;
			}
			return $cell;
		}

		/**
		 * A row that holds nothing.
		 *
		 * @param array|null $cells Cells.
		 * @return bool
		 */
		public static function blank( $cells ) {
			if ( ! is_array( $cells ) ) {
				return true;
			}
			foreach ( $cells as $cell ) {
				if ( null !== $cell && '' !== trim( (string) $cell ) ) {
					return false;
				}
			}
			return true;
		}
	}

endif;
