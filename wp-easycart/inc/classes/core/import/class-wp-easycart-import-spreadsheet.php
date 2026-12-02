<?php
/**
 * WP EasyCart — import a spreadsheet another store exported ( 6.0.9 ).
 *
 * PR 1 of the importers plan ( D1–D17 as recommended, Matt 2026-11-23 ): one
 * source, "A spreadsheet from another store". The merchant uploads the products export their platform already makes; the file
 * is named from its header row ( D1: a format, wp_easycart_import_sheet, per platform: Shopify and Squarespace here ) and read
 * once into one product per line ( a JSON lines file beside it ), so the rows of a product may be anywhere in the file and the
 * run reads a line at a time. A file this importer does not know goes to the products CSV import ( WP EasyCart's own columns );
 * a platform's customers or orders export is named as such ( they come with the customers and orders PR ).
 *
 * - The file waits in the products CSV import's private folder ( wp-content/uploads/wp-easycart-imports, denied to the web )
 *   under option OPTION until its full import is done, or a day ( KEEP ) when no import runs from it.
 * - Products through wp_easycart_product_writer ( every product hook fires ): title, description, SKU, prices, cost, stock,
 *   weight and size in the store's units ( D15: a unit the file does not name is asked once ), ships, taxable, status ( drafts
 *   come in switched off ), up to five variation sets with each variation's SKU, price, stock, weight, cost, picture and barcode,
 *   the gallery copied into the media library once per address ( D2 ), the brand as a manufacturer, categories ( kept by name
 *   path: the platform's types, standard categories and tags as the merchant chooses ), the barcode as Search & AI's GTIN.
 * - Gift cards and digital products come in switched off with a note ( their files and balances are not in an export ).
 * - Old addresses ( D3 ): kept only when the file names them and the merchant ticks "My domain is moving here".
 * - VAT ( D4 ): asked once when the store charges VAT; when the answer differs from the store's, the report says so and no
 *   price is changed.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_spreadsheet' ) ) :

	/**
	 * The spreadsheet source.
	 */
	class wp_easycart_import_spreadsheet extends wp_easycart_import_source {

		const OPTION   = 'wp_easycart_import_spreadsheet';
		const DIR      = 'wp-easycart-imports';
		const MAX_ROWS = 250000;
		const KEEP     = 86400;
		const SAMPLE   = 3;

		/**
		 * Formats for this request, id => wp_easycart_import_sheet.
		 *
		 * @var array|null
		 */
		private static $formats = null;

		/**
		 * The answer of detect() for this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * Categories looked up in this request: map key => category id.
		 *
		 * @var array
		 */
		private $categories = array();

		// ---- Formats ----.

		/**
		 * Every format, id => object.
		 *
		 * @return wp_easycart_import_sheet[]
		 */
		public static function formats() {
			if ( null === self::$formats ) {
				/**
				 * The spreadsheet importer's formats: id => class name ( or an object ) extending wp_easycart_import_sheet.
				 *
				 * @since 6.0.9
				 * @param array $formats Formats.
				 */
				$classes       = apply_filters(
					'wp_easycart_import_sheet_formats',
					array(
						'shopify'     => 'wp_easycart_import_sheet_shopify',
						'squarespace' => 'wp_easycart_import_sheet_squarespace',
						'wix'         => 'wp_easycart_import_sheet_wix',
						'etsy'        => 'wp_easycart_import_sheet_etsy',
						'bigcommerce' => 'wp_easycart_import_sheet_bigcommerce',
					)
				);
				self::$formats = array();
				foreach ( (array) $classes as $class ) {
					$format = is_object( $class ) ? $class : ( ( is_string( $class ) && class_exists( $class ) ) ? new $class() : null );
					if ( $format instanceof wp_easycart_import_sheet ) {
						self::$formats[ $format->id() ] = $format;
					}
				}
			}
			return self::$formats;
		}

		/**
		 * One format.
		 *
		 * @param string $id Format id.
		 * @return wp_easycart_import_sheet|null
		 */
		public static function format( $id ) {
			$formats = self::formats();
			return isset( $formats[ (string) $id ] ) ? $formats[ (string) $id ] : null;
		}

		/**
		 * Forget the formats read in this request ( tests ).
		 */
		public static function forget_formats() {
			self::$formats = null;
		}

		/**
		 * The platforms' names, "Shopify and Squarespace" ( or "Shopify or Squarespace" ).
		 *
		 * @param bool $either Join the last two with "or".
		 * @return string
		 */
		private static function platform_names( $either = false ) {
			$names = array();
			foreach ( self::formats() as $format ) {
				$names[] = $format->label();
			}
			if ( count( $names ) < 2 ) {
				return implode( '', $names );
			}
			$last = array_pop( $names );
			if ( $either ) {
				/* translators: 1: platform names joined by commas, 2: the last platform's name. */
				return sprintf( __( '%1$s or %2$s', 'wp-easycart' ), implode( ', ', $names ), $last );
			}
			/* translators: 1: platform names joined by commas, 2: the last platform's name. */
			return sprintf( __( '%1$s and %2$s', 'wp-easycart' ), implode( ', ', $names ), $last );
		}

		// ---- The source ----.

		/**
		 * Source id.
		 *
		 * @return string
		 */
		public function id() {
			return 'spreadsheet';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return __( 'A spreadsheet from another store', 'wp-easycart' );
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			/* translators: %s: platform names ( Shopify and Squarespace ). */
			return sprintf( __( 'The products export from %s', 'wp-easycart' ), self::platform_names() );
		}

		/**
		 * The map rows belong to the platform the file came from ( a handle is a product's id only within its platform ).
		 *
		 * @return string
		 */
		public function site() {
			$kept = self::kept();
			return $kept ? (string) $kept['format'] : 'file';
		}

		// ---- The file ----.

		/**
		 * The private folder ( the products CSV import's ), made with its deny rules on first use.
		 *
		 * @return string '' when it cannot be made.
		 */
		public static function folder() {
			if ( ! function_exists( 'wp_upload_dir' ) ) {
				return '';
			}
			$uploads = wp_upload_dir( null, false );
			$dir     = trailingslashit( (string) $uploads['basedir'] ) . self::DIR;
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			if ( ! is_dir( $dir ) ) {
				return '';
			}
			if ( ! file_exists( $dir . '/index.html' ) ) {
				file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- marker file in the plugin's own upload folder.
			}
			if ( ! file_exists( $dir . '/.htaccess' ) ) {
				file_put_contents( $dir . '/.htaccess', "Order deny,allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- marker file in the plugin's own upload folder.
			}
			return $dir;
		}

		/**
		 * The file kept now, while its products are still on disk.
		 *
		 * @return array|null token, name, size, time, user, format, products ( path of the product lines ), stats.
		 */
		public static function kept() {
			$kept = get_option( self::OPTION );
			if ( ! is_array( $kept ) || empty( $kept['products'] ) ) {
				return null;
			}
			$dir = self::folder();
			if ( '' === $dir || 0 !== strpos( (string) $kept['products'], $dir . '/' ) || ! is_file( (string) $kept['products'] ) ) {
				return null;
			}
			return $kept;
		}

		/**
		 * An import from the kept file is running or paused.
		 *
		 * @return bool
		 */
		private function job_open() {
			$job = wp_easycart_import::job();
			return $job && $this->id() === $job['source'] && wp_easycart_import::is_open( $job );
		}

		/**
		 * Forget the kept file ( and any of this importer's files left in the folder ).
		 */
		public static function forget() {
			$kept = get_option( self::OPTION );
			if ( is_array( $kept ) && ! empty( $kept['products'] ) && is_file( (string) $kept['products'] ) ) {
				wp_delete_file( (string) $kept['products'] );
			}
			delete_option( self::OPTION );
		}

		/**
		 * A file kept more than a day with no import running from it goes; so do this importer's files nothing points at.
		 */
		private function tidy() {
			$kept = get_option( self::OPTION );
			if ( is_array( $kept ) && ! empty( $kept['time'] ) && time() - (int) $kept['time'] > self::KEEP && ! $this->job_open() ) {
				self::forget();
				$kept = null;
			}
			$dir = self::folder();
			if ( '' === $dir ) {
				return;
			}
			foreach ( array_merge( (array) glob( $dir . '/sheet-*.csv' ), (array) glob( $dir . '/sheet-*.jsonl' ) ) as $path ) {
				if ( ! $path || ! is_file( $path ) ) {
					continue;
				}
				$mine = is_array( $kept ) && ! empty( $kept['products'] ) && (string) $kept['products'] === $path;
				if ( ! $mine && filemtime( $path ) < time() - 3600 ) {
					wp_delete_file( $path );
				}
			}
		}

		/**
		 * Take an uploaded export: checked, read into product lines, kept until its import is done.
		 *
		 * @param array $file One $_FILES entry.
		 * @return array|WP_Error message.
		 */
		public function upload( $file ) {
			if ( $this->job_open() ) {
				return new WP_Error( 'wp_easycart_import_busy', __( 'An import is already running. Let it finish, or stop it first.', 'wp-easycart' ) );
			}
			$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
			$limit = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
			if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
				/* translators: %s: the server's upload limit, such as 8 MB. */
				return new WP_Error( 'wp_easycart_sheet_size', sprintf( __( 'That file is over this server’s upload limit of %s. Ask your host to raise it, or export fewer products at a time.', 'wp-easycart' ), size_format( $limit ) ) );
			}
			$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
			if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
				return new WP_Error( 'wp_easycart_sheet_upload', __( 'The upload did not finish. Please try again.', 'wp-easycart' ) );
			}
			$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : 'export.csv';
			if ( ! in_array( strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'csv', 'txt', 'tsv' ), true ) ) {
				return new WP_Error( 'wp_easycart_sheet_type', __( 'Choose a .csv file: the products export your old store made.', 'wp-easycart' ) );
			}
			$size = (int) filesize( $tmp );
			if ( $size <= 0 ) {
				return new WP_Error( 'wp_easycart_sheet_empty', __( 'That file is empty.', 'wp-easycart' ) );
			}
			$this->tidy();
			$dir = self::folder();
			if ( '' === $dir || ! wp_is_writable( $dir ) ) {
				return new WP_Error( 'wp_easycart_sheet_folder', __( 'The uploads folder is not writable, so the file could not be kept.', 'wp-easycart' ) );
			}
			$token = strtolower( wp_generate_password( 32, false, false ) );
			$path  = $dir . '/sheet-' . $token . '.csv';
			if ( ! @move_uploaded_file( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_move_uploaded_file -- kept out of the media library on purpose ( a private folder, deleted after the import ).
				return new WP_Error( 'wp_easycart_sheet_upload', __( 'The file could not be kept. Please try again.', 'wp-easycart' ) );
			}
			$result = $this->take( $path, $name, $size, $token );
			wp_delete_file( $path ); /* the product lines are what the import reads */
			return $result;
		}

		/**
		 * Read a file that is already on this server ( the upload, WP-CLI, tests ) and keep it.
		 *
		 * @param string $path  Path.
		 * @param string $name  The file's name as the merchant knows it.
		 * @param int    $size  Bytes.
		 * @param string $token Token ( '' = a new one ).
		 * @return array|WP_Error message.
		 */
		public function take( $path, $name, $size = 0, $token = '' ) {
			$dir   = self::folder();
			$token = '' !== $token ? $token : strtolower( wp_generate_password( 32, false, false ) );
			if ( '' === $dir ) {
				return new WP_Error( 'wp_easycart_sheet_folder', __( 'The uploads folder is not writable, so the file could not be kept.', 'wp-easycart' ) );
			}
			$lines = $dir . '/sheet-' . $token . '.jsonl';
			$read  = self::read( $path, $lines );
			if ( is_wp_error( $read ) ) {
				if ( is_file( $lines ) ) {
					wp_delete_file( $lines );
				}
				return $read;
			}
			self::forget();
			update_option(
				self::OPTION,
				array(
					'token'    => $token,
					'name'     => (string) $name,
					'size'     => $size > 0 ? (int) $size : (int) @filesize( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing size is 0.
					'time'     => time(),
					'user'     => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
					'format'   => $read['format'],
					'products' => $lines,
					'stats'    => $read['stats'],
				),
				false
			);
			$this->detected = null;
			$format         = self::format( $read['format'] );
			return array(
				'message' => self::summary( $format, $read['stats'] ),
			);
		}

		/**
		 * Read a spreadsheet into product lines.
		 *
		 * @param string $path  The file.
		 * @param string $lines Where the product lines go.
		 * @return array|WP_Error format, stats.
		 */
		public static function read( $path, $lines ) {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns where disabled.
			}
			$file = wp_easycart_import_sheet_file::open( $path );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			$headers = $file->row();
			while ( null !== $headers && wp_easycart_import_sheet_file::blank( $headers ) ) {
				$headers = $file->row();
			}
			if ( null === $headers ) {
				$file->close();
				return new WP_Error( 'wp_easycart_sheet_empty', __( 'That file is empty: its first row must be the column names.', 'wp-easycart' ) );
			}
			$names = array();
			foreach ( $headers as $header ) {
				$names[ wp_easycart_import_sheet::header_name( $header ) ] = true;
			}
			if ( isset( $names['product_id'], $names['model_number'] ) ) {
				$file->close();
				return new WP_Error( 'wp_easycart_sheet_easycart', __( 'This is a WP EasyCart products file. Import it with the products CSV import, which reads WP EasyCart’s own columns.', 'wp-easycart' ), array( 'csv' => true ) );
			}
			$best  = null;
			$score = 0;
			foreach ( self::formats() as $format ) {
				$points = $format->score( $format->map( $headers ) );
				if ( $points > $score ) {
					$best  = $format;
					$score = $points;
				}
			}
			if ( ! $best ) {
				foreach ( self::formats() as $format ) {
					$other = $format->other_export( $names );
					if ( '' !== $other ) {
						$file->close();
						$words = ( 'orders' === $other )
							/* translators: %s: platform name. */
							? sprintf( __( 'This is %s’s orders export. Past orders come in a later update: for now, upload the products export.', 'wp-easycart' ), $format->label() )
							/* translators: %s: platform name. */
							: sprintf( __( 'This is %s’s customers export. Customers come in a later update: for now, upload the products export.', 'wp-easycart' ), $format->label() );
						return new WP_Error( 'wp_easycart_sheet_other', $words );
					}
				}
				$file->close();
				/* translators: %s: platform names. */
				return new WP_Error( 'wp_easycart_sheet_unknown', sprintf( __( 'WP EasyCart doesn’t recognize the columns of this file. Upload the products export from %s as it was downloaded, or use the products CSV import with WP EasyCart’s own columns.', 'wp-easycart' ), self::platform_names( true ) ), array( 'csv' => true ) );
			}
			$map = $best->map( $headers );

			/* Pass 1: where each product's rows are. */
			$best->begin();
			$order    = array();
			$offsets  = array();
			$previous = '';
			$rows     = 0;
			while ( true ) {
				$at    = $file->tell();
				$cells = $file->row();
				if ( null === $cells ) {
					break;
				}
				if ( wp_easycart_import_sheet_file::blank( $cells ) ) {
					continue;
				}
				if ( ++$rows > self::MAX_ROWS ) {
					$file->close();
					/* translators: %s: number of rows. */
					return new WP_Error( 'wp_easycart_sheet_rows', sprintf( __( 'That file has more than %s rows. Export your products in parts ( by collection or type ) and import each file.', 'wp-easycart' ), number_format_i18n( self::MAX_ROWS ) ) );
				}
				$key = $best->key( $best->row( $cells, $map ), $previous );
				if ( '' === $key ) {
					continue;
				}
				if ( ! isset( $offsets[ $key ] ) ) {
					$order[]         = $key;
					$offsets[ $key ] = '';
				}
				$offsets[ $key ] .= pack( 'N', $at );
				$previous         = $key;
			}

			/* Pass 2: one product a line. */
			$out = fopen( $lines, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the plugin's own upload folder.
			if ( ! $out ) {
				$file->close();
				return new WP_Error( 'wp_easycart_sheet_folder', __( 'The uploads folder is not writable, so the file could not be kept.', 'wp-easycart' ) );
			}
			$stats = self::blank_stats( $rows );
			foreach ( $order as $key ) {
				$product_rows = array();
				foreach ( unpack( 'N*', $offsets[ $key ] ) as $at ) {
					$file->seek( $at );
					$cells = $file->row();
					if ( null !== $cells ) {
						$product_rows[] = $best->row( $cells, $map );
					}
				}
				unset( $offsets[ $key ] );
				$product = $best->product( $key, $product_rows );
				if ( ! is_array( $product ) ) {
					++$stats['left_out'];
					continue;
				}
				self::count( $stats, $product );
				fwrite( $out, (string) wp_json_encode( $product ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- the plugin's own upload folder.
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the plugin's own upload folder.
			$file->close();
			if ( ! $stats['products'] ) {
				/* translators: %s: platform name. */
				return new WP_Error( 'wp_easycart_sheet_none', sprintf( __( 'This %s export has no products in it.', 'wp-easycart' ), $best->label() ) );
			}
			$stats['groups']     = array_map( 'count', $stats['groups'] );
			$stats['brands']     = count( $stats['brands'] );
			$stats['currencies'] = array_keys( $stats['currencies'] );
			$stats['notes']      = array_values( array_map( 'strval', (array) $best->file_notes( $map ) ) );
			return array(
				'format' => $best->id(),
				'stats'  => $stats,
			);
		}

		/**
		 * The counts a file starts with.
		 *
		 * @param int $rows Rows read.
		 * @return array
		 */
		private static function blank_stats( $rows ) {
			return array(
				'rows'       => (int) $rows,
				'products'   => 0,
				'variations' => 0,
				'images'     => 0,
				'inactive'   => 0,
				'brands'     => array(),
				'groups'     => array(
					'type'     => array(),
					'taxonomy' => array(),
					'tags'     => array(),
					'category' => array(),
				),
				'kinds'      => array(
					'giftcard' => 0,
					'digital'  => 0,
					'service'  => 0,
				),
				'weights'    => 0,
				'sizes'      => 0,
				'paths'      => 0,
				'stock'      => 0,
				'many'       => 0,
				'left_out'   => 0,
				'sample'     => array(),
				'currencies' => array(),
			);
		}

		/**
		 * Count a product in the file's counts.
		 *
		 * @param array $stats   Counts.
		 * @param array $product Product record.
		 */
		private static function count( &$stats, $product ) {
			++$stats['products'];
			$stats['variations'] += count( (array) $product['variants'] ) > 1 || ! empty( $product['options'] ) ? count( (array) $product['variants'] ) : 0;
			$stats['images']     += count( (array) $product['images'] );
			if ( empty( $product['active'] ) ) {
				++$stats['inactive'];
			}
			if ( '' !== (string) $product['brand'] ) {
				$stats['brands'][ strtolower( (string) $product['brand'] ) ] = true;
			}
			foreach ( (array) $product['categories'] as $category ) {
				$group = isset( $category['group'] ) ? (string) $category['group'] : 'category';
				if ( isset( $stats['groups'][ $group ] ) ) {
					$stats['groups'][ $group ][ strtolower( implode( '>', (array) $category['path'] ) ) ] = true;
				}
			}
			if ( isset( $stats['kinds'][ $product['kind'] ] ) ) {
				++$stats['kinds'][ $product['kind'] ];
			}
			$weighed = null !== $product['weight'];
			$sized   = null !== $product['length'] || null !== $product['width'] || null !== $product['height'];
			foreach ( (array) $product['variants'] as $variant ) {
				$weighed = $weighed || ( isset( $variant['weight'] ) && null !== $variant['weight'] );
			}
			$stats['weights'] += $weighed ? 1 : 0;
			$stats['sizes']   += $sized ? 1 : 0;
			$stats['paths']   += '' !== (string) $product['path'] ? 1 : 0;
			$tracked           = null !== $product['stock'];
			foreach ( (array) $product['variants'] as $variant ) {
				$tracked = $tracked || ( isset( $variant['stock'] ) && null !== $variant['stock'] );
			}
			$stats['stock'] += $tracked ? 1 : 0;
			$stats['many']  += count( (array) $product['options'] ) > 5 ? 1 : 0;
			$currency        = isset( $product['currency'] ) ? strtoupper( (string) $product['currency'] ) : '';
			if ( preg_match( '/^[A-Z]{3}$/', $currency ) ) {
				$stats['currencies'][ $currency ] = true;
			}
			if ( count( $stats['sample'] ) < self::SAMPLE ) {
				$stats['sample'][] = (string) $product['title'];
			}
		}

		/**
		 * "Shopify products export: 214 products, 1,032 variations" ( no article: "a Etsy" would read wrong ).
		 *
		 * @param wp_easycart_import_sheet|null $format Format.
		 * @param array                         $stats  Counts.
		 * @return string
		 */
		private static function summary( $format, $stats ) {
			$label = $format ? $format->label() : __( 'Another store', 'wp-easycart' );
			/* translators: %s: number of products. */
			$products = sprintf( _n( '%s product', '%s products', (int) $stats['products'], 'wp-easycart' ), number_format_i18n( (int) $stats['products'] ) );
			if ( ! empty( $stats['variations'] ) ) {
				/* translators: 1: platform name, 2: products, such as "214 products", 3: number of variations. */
				return sprintf( _n( '%1$s products export: %2$s, %3$s variation', '%1$s products export: %2$s, %3$s variations', (int) $stats['variations'], 'wp-easycart' ), $label, $products, number_format_i18n( (int) $stats['variations'] ) );
			}
			/* translators: 1: platform name, 2: products, such as "214 products". */
			return sprintf( __( '%1$s products export: %2$s', 'wp-easycart' ), $label, $products );
		}

		/**
		 * Forget the uploaded file.
		 *
		 * @return array|WP_Error message.
		 */
		public function forget_file() {
			if ( $this->job_open() ) {
				return new WP_Error( 'wp_easycart_import_busy', __( 'An import is already running. Let it finish, or stop it first.', 'wp-easycart' ) );
			}
			self::forget();
			$this->detected = null;
			return array( 'message' => __( 'The file was removed.', 'wp-easycart' ) );
		}

		/**
		 * What the Import page asks for: the export file.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function file_form( $detect ) {
			$formats = array();
			foreach ( self::formats() as $format ) {
				$formats[] = array(
					'id'    => $format->id(),
					'label' => $format->label(),
					'how'   => $format->how(),
					'url'   => $format->help_url(),
				);
			}
			$kept = self::kept();
			$file = null;
			if ( $kept ) {
				$format = self::format( $kept['format'] );
				$file   = array(
					'name'    => (string) $kept['name'],
					'size'    => size_format( (int) $kept['size'] ),
					'label'   => $format ? $format->label() : '',
					'format'  => (string) $kept['format'],
					'summary' => self::summary( $format, (array) $kept['stats'] ),
					'sample'  => isset( $kept['stats']['sample'] ) ? array_values( (array) $kept['stats']['sample'] ) : array(),
				);
			}
			$limit = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
			return array(
				'title'   => __( 'Upload your products export', 'wp-easycart' ),
				/* translators: %s: platform names. */
				'intro'   => sprintf( __( 'Export your products from %s as a CSV file, then choose it here. Nothing is imported until you start.', 'wp-easycart' ), self::platform_names( true ) ),
				'accept'  => '.csv,.txt,.tsv,text/csv',
				'button'  => __( 'Choose a file', 'wp-easycart' ),
				'drop'    => __( 'or drop it here', 'wp-easycart' ),
				/* translators: %s: the server's upload limit, such as 64 MB. */
				'limit'   => $limit > 0 ? sprintf( __( 'Up to %s', 'wp-easycart' ), size_format( $limit ) ) : '',
				'max'     => $limit,
				'formats' => $formats,
				'file'    => $file,
				'change'  => __( 'Choose another file', 'wp-easycart' ),
				'remove'  => __( 'Remove the file', 'wp-easycart' ),
				'reading' => __( 'Reading the file…', 'wp-easycart' ),
				'how'     => __( 'How to export your products', 'wp-easycart' ),
			);
		}

		/**
		 * What the kept file holds.
		 *
		 * @param bool $fresh Read again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			global $wpdb;
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$this->tidy();
			$kept = self::kept();
			if ( ! $kept ) {
				$this->detected = array(
					'available' => false,
					'connected' => false,
					'status'    => __( 'Upload the products export from your old store.', 'wp-easycart' ),
					'counts'    => array(),
					'checks'    => array(),
				);
				return $this->detected;
			}
			$format = self::format( $kept['format'] );
			if ( ! $format ) {
				self::forget();
				return $this->detect( true );
			}
			$stats    = (array) $kept['stats'];
			$checks   = array();
			$checks[] = array( 'ok', self::summary( $format, $stats ), (string) $kept['name'] );
			foreach ( $format->left_out() as $line ) {
				$checks[] = array( 'info', __( 'Not in the file', 'wp-easycart' ), $line );
			}
			foreach ( isset( $stats['notes'] ) ? (array) $stats['notes'] : array() as $line ) {
				$checks[] = array( 'warn', __( 'Not in this file', 'wp-easycart' ), (string) $line );
			}
			$units = $format->units();
			if ( '' !== $units['weight'] && ! empty( $stats['weights'] ) ) {
				/* translators: 1: the file's weight unit, 2: the store's weight unit. */
				$checks[] = array( 'info', __( 'Weights', 'wp-easycart' ), sprintf( __( 'Weights in the file are in %1$s. They are converted to %2$s, your store’s unit.', 'wp-easycart' ), $units['weight'], $this->store_weight_unit() ) );
			}
			if ( ! empty( $stats['kinds']['giftcard'] ) ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'warn', __( 'Gift cards', 'wp-easycart' ), sprintf( _n( '%d gift card comes in switched off: its balances stay with your old store. Set it up as a WP EasyCart gift card before switching it on.', '%d gift cards come in switched off: their balances stay with your old store. Set them up as WP EasyCart gift cards before switching them on.', (int) $stats['kinds']['giftcard'], 'wp-easycart' ), (int) $stats['kinds']['giftcard'] ) );
			}
			if ( ! empty( $stats['kinds']['digital'] ) ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'warn', __( 'Digital products', 'wp-easycart' ), sprintf( _n( '%d digital product comes in switched off: its file is not in the export. Add the file to the product, then switch it on.', '%d digital products come in switched off: their files are not in the export. Add each file to its product, then switch it on.', (int) $stats['kinds']['digital'], 'wp-easycart' ), (int) $stats['kinds']['digital'] ) );
			}
			if ( ! empty( $stats['many'] ) ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'warn', __( 'More than five options', 'wp-easycart' ), sprintf( _n( '%d product has more than five options. A WP EasyCart product has at most five variation sets: the rest are left out and named in the report.', '%d products have more than five options. A WP EasyCart product has at most five variation sets: the rest are left out and named in the report.', (int) $stats['many'], 'wp-easycart' ), (int) $stats['many'] ) );
			}
			if ( ! empty( $stats['left_out'] ) ) {
				/* translators: %d: number of rows. */
				$checks[] = array( 'info', __( 'Rows left out', 'wp-easycart' ), sprintf( _n( '%d product in the file had nothing to import ( no title ).', '%d products in the file had nothing to import ( no title ).', (int) $stats['left_out'], 'wp-easycart' ), (int) $stats['left_out'] ) );
			}
			$before = wp_easycart_import::ready() ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = %s AND source_site = %s AND entity = 'product' AND target_id > 0", $this->id(), $format->id() ) ) : 0;
			if ( $before ) {
				/* translators: 1: number of products, 2: platform name. */
				$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%1$d product from %2$s was imported before. Choose below whether to skip it or update it.', '%1$d products from %2$s were imported before. Choose below whether to skip them or update them.', $before, 'wp-easycart' ), $before, $format->label() ) );
			}
			$other = self::other_currencies( isset( $stats['currencies'] ) ? (array) $stats['currencies'] : array() );
			if ( $other ) {
				/* translators: 1: currency codes in the file, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Currency', 'wp-easycart' ), sprintf( __( 'Prices in the file are in %1$s and your store sells in %2$s ( Settings › Store details ). They are copied as they are: check them before you sell.', 'wp-easycart' ), implode( ', ', $other ), self::store_currency() ) );
			}
			$checks[]       = array( 'info', __( 'Customers and orders', 'wp-easycart' ), __( 'Customers and past orders come in a later update.', 'wp-easycart' ) );
			$this->detected = array(
				'available' => (int) $stats['products'] > 0,
				'connected' => true,
				'status'    => self::summary( $format, $stats ),
				'counts'    => array(
					'products'   => (int) $stats['products'],
					'variations' => (int) $stats['variations'],
					'images'     => (int) $stats['images'],
				),
				'checks'    => $checks,
				'format'    => $format->id(),
				'stats'     => $stats,
			);
			return $this->detected;
		}

		/**
		 * The products list's start screen: offered on every store ( the file is on the merchant's computer ).
		 *
		 * @return array
		 */
		public function glance() {
			return array(
				'state'  => 'ready',
				'status' => $this->description(),
				'note'   => '',
				'count'  => null,
				'url'    => '',
				'action' => '',
			);
		}

		/**
		 * What can come across.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function entities( $detect ) {
			$c    = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$next = __( 'Coming in the next update', 'wp-easycart' );
			return array(
				'products'  => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: 1: number of products, 2: number of variations. */
					'desc'      => sprintf( __( '%1$s products and %2$s variations, with their pictures, categories and stock', 'wp-easycart' ), number_format_i18n( isset( $c['products'] ) ? (int) $c['products'] : 0 ), number_format_i18n( isset( $c['variations'] ) ? (int) $c['variations'] : 0 ) ),
					'count'     => isset( $c['products'] ) ? (int) $c['products'] : 0,
					'available' => ! empty( $c['products'] ),
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'From the customers export', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => $next,
				),
				'orders'    => array(
					'label'     => __( 'Orders', 'wp-easycart' ),
					'desc'      => __( 'From the orders export', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => $next,
				),
			);
		}

		/**
		 * The merchant's choices, as the file needs them.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function fields( $detect ) {
			$stats  = isset( $detect['stats'] ) ? (array) $detect['stats'] : array();
			$format = isset( $detect['format'] ) ? self::format( $detect['format'] ) : null;
			$label  = $format ? $format->label() : '';
			$groups = isset( $stats['groups'] ) ? (array) $stats['groups'] : array();
			$fields = array(
				'existing' => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'A product imported before from this platform, or one with the same SKU.', 'wp-easycart' ),
					'options' => array(
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
						/* translators: %s: platform name. */
						'update' => sprintf( __( 'Update them from the %s file', 'wp-easycart' ), $label ),
					),
					'default' => 'skip',
				),
			);
			if ( ! empty( $stats['inactive'] ) ) {
				$fields['drafts'] = array(
					'type'    => 'select',
					'label'   => __( 'Drafts and hidden products', 'wp-easycart' ),
					/* translators: %d: number of products. */
					'desc'    => sprintf( _n( '%d product is not on sale in the file.', '%d products are not on sale in the file.', (int) $stats['inactive'], 'wp-easycart' ), (int) $stats['inactive'] ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				);
			}
			if ( ! empty( $groups['type'] ) ) {
				$fields['types'] = array(
					'type'    => 'select',
					'label'   => __( 'Product types', 'wp-easycart' ),
					/* translators: %d: number of product types. */
					'desc'    => sprintf( _n( '%d product type in the file.', '%d product types in the file.', (int) $groups['type'], 'wp-easycart' ), (int) $groups['type'] ),
					'options' => array(
						'categories' => __( 'Make each type a category', 'wp-easycart' ),
						'skip'       => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'categories',
				);
			}
			if ( ! empty( $groups['taxonomy'] ) ) {
				$fields['taxonomy'] = array(
					'type'    => 'select',
					/* translators: %s: platform name. */
					'label'   => sprintf( __( '%s’s standard product categories', 'wp-easycart' ), $label ),
					'desc'    => __( 'Such as Apparel & Accessories › Clothing › Shirts & Tops.', 'wp-easycart' ),
					'options' => array(
						'last' => __( 'Make the last part a category ( Shirts & Tops )', 'wp-easycart' ),
						'tree' => __( 'Make the whole path a category tree', 'wp-easycart' ),
						'skip' => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => empty( $groups['type'] ) ? 'last' : 'skip',
				);
			}
			if ( ! empty( $groups['tags'] ) ) {
				$fields['tags'] = array(
					'type'    => 'select',
					'label'   => __( 'Tags', 'wp-easycart' ),
					/* translators: %d: number of tags. */
					'desc'    => sprintf( _n( '%d tag in the file. Your store has no tags: they can become categories.', '%d tags in the file. Your store has no tags: they can become categories.', (int) $groups['tags'], 'wp-easycart' ), (int) $groups['tags'] ),
					'options' => array(
						'skip'       => __( 'Leave them out', 'wp-easycart' ),
						'categories' => __( 'Make them categories', 'wp-easycart' ),
					),
					'default' => 'skip',
				);
			}
			if ( ! empty( $stats['brands'] ) ) {
				$fields['brands'] = array(
					'type'    => 'select',
					'label'   => __( 'Brands', 'wp-easycart' ),
					'desc'    => __( 'Products without a brand get your store’s first manufacturer.', 'wp-easycart' ),
					'options' => array(
						'manufacturers' => __( 'Make them manufacturers', 'wp-easycart' ),
						'skip'          => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'manufacturers',
				);
			}
			$units = $format ? $format->units() : array(
				'weight'    => '',
				'dimension' => '',
			);
			if ( '' === $units['weight'] && ! empty( $stats['weights'] ) ) {
				/* D15: a unit the file does not name, asked once ( the store's by default ). */
				$fields['weight_unit'] = array(
					'type'    => 'select',
					'label'   => __( 'Weights in the file are in', 'wp-easycart' ),
					/* translators: %s: the store's weight unit. */
					'desc'    => sprintf( __( 'The file does not say. Your store weighs in %s; other units are converted.', 'wp-easycart' ), $this->store_weight_unit() ),
					'options' => array(
						'kg'  => __( 'Kilograms', 'wp-easycart' ),
						'g'   => __( 'Grams', 'wp-easycart' ),
						'lbs' => __( 'Pounds', 'wp-easycart' ),
						'oz'  => __( 'Ounces', 'wp-easycart' ),
					),
					'default' => $this->store_weight_unit(),
				);
			}
			if ( '' === $units['dimension'] && ! empty( $stats['sizes'] ) ) {
				$fields['dimension_unit'] = array(
					'type'    => 'select',
					'label'   => __( 'Sizes in the file are in', 'wp-easycart' ),
					/* translators: %s: the store's dimension unit. */
					'desc'    => sprintf( __( 'The file does not say. Your store measures in %s; other units are converted.', 'wp-easycart' ), $this->store_dimension_unit() ),
					'options' => array(
						'cm' => __( 'Centimeters', 'wp-easycart' ),
						'in' => __( 'Inches', 'wp-easycart' ),
					),
					'default' => $this->store_dimension_unit(),
				);
			}
			$vat = class_exists( 'wp_easycart_tax_request' ) ? wp_easycart_tax_request::store_vat() : array( 'store' => false );
			if ( ! empty( $vat['store'] ) ) {
				/* D4: asked once, the store's setting by default; nothing is converted. */
				$fields['vat'] = array(
					'type'    => 'select',
					'label'   => __( 'Prices in the file', 'wp-easycart' ),
					'desc'    => __( 'Prices are copied as they are. When this differs from your store, the report says so.', 'wp-easycart' ),
					'options' => array(
						'included' => __( 'Include VAT', 'wp-easycart' ),
						'added'    => __( 'Don’t include VAT', 'wp-easycart' ),
					),
					'default' => ! empty( $vat['included'] ) ? 'included' : 'added',
				);
			}
			if ( ! empty( $stats['paths'] ) ) {
				/* D3: only when the merchant's domain moves here. */
				$fields['redirects'] = array(
					'type'    => 'toggle',
					/* translators: %s: platform name. */
					'label'   => sprintf( __( 'My domain is moving here from %s', 'wp-easycart' ), $label ),
					/* translators: %s: platform name. */
					'desc'    => sprintf( __( 'Old %s product addresses go to the new pages ( a permanent redirect ) once your domain points at this site.', 'wp-easycart' ), $label ),
					'default' => '0',
				);
			}
			return $fields;
		}

		// ---- Phases ----.

		/**
		 * The phases.
		 *
		 * @param array $settings Settings.
		 * @param bool  $trial    Trial.
		 * @return string[]
		 */
		public function phases( $settings, $trial ) {
			return array( 'products' );
		}

		/**
		 * A phase's name.
		 *
		 * @param string $phase Phase.
		 * @return string
		 */
		public function phase_label( $phase ) {
			return 'products' === $phase ? __( 'Products', 'wp-easycart' ) : parent::phase_label( $phase );
		}

		/**
		 * How many items a phase has.
		 *
		 * @param string $phase    Phase.
		 * @param array  $settings Settings.
		 * @param bool   $trial    Trial.
		 * @return int
		 */
		public function phase_total( $phase, $settings, $trial ) {
			$kept  = self::kept();
			$total = $kept ? (int) $kept['stats']['products'] : 0;
			return $trial ? min( wp_easycart_import::TRIAL, $total ) : $total;
		}

		/**
		 * Work on a phase.
		 *
		 * @param string $phase    Phase.
		 * @param mixed  $cursor   Where the last slice stopped: offset and products read.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		public function run( $phase, $cursor, &$job, $deadline ) {
			$kept = self::kept();
			if ( ! $kept ) {
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => 0,
					'error'  => __( 'The file this import reads is gone. Upload it again, then resume.', 'wp-easycart' ),
				);
			}
			$at    = is_array( $cursor ) && isset( $cursor['offset'] ) ? max( 0, (int) $cursor['offset'] ) : 0;
			$trial = ! empty( $job['trial'] );
			$count = 0;
			$fh    = fopen( (string) $kept['products'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the plugin's own upload folder.
			if ( ! $fh ) {
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => 0,
					'error'  => __( 'The uploaded file could not be opened.', 'wp-easycart' ),
				);
			}
			fseek( $fh, $at );
			$done = false;
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					$done = true;
					break;
				}
				$line = fgets( $fh );
				if ( false === $line ) {
					$done = true;
					break;
				}
				$at      = (int) ftell( $fh );
				$product = json_decode( $line, true );
				++$count;
				if ( ! is_array( $product ) ) {
					continue;
				}
				try {
					$this->import_product( $product, $job );
				} catch ( \Throwable $e ) {
					$this->record(
						$job,
						'product',
						self::source_key( (string) $product['key'] ),
						'failed',
						array(
							'label'   => isset( $product['title'] ) ? (string) $product['title'] : '',
							'message' => $e->getMessage(),
						)
					);
				}
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the plugin's own upload folder.
			return array(
				'cursor' => array( 'offset' => $at ),
				'done'   => $done,
				'count'  => $count,
			);
		}

		/**
		 * Every phase is done: old addresses when the domain moves here; the file goes once the full import is in.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			global $wpdb;
			$format = self::format( (string) $job['site'] );
			if ( $format && '1' === $this->field( $job['settings'], 'redirects', '0' ) ) {
				/* The platform's own bases, and the first part of every address this run kept ( a Squarespace store page ). */
				$bases = $format->redirect_bases();
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT SUBSTRING_INDEX( source_path, '/', 1 ) FROM ec_import_map WHERE run_id = %d AND entity = 'product' AND source_path LIKE %s", (int) $job['id'], '%/%' ) ) as $base ) {
					$bases[] = (string) $base;
				}
				wp_easycart_import::redirect_bases( array_slice( array_unique( $bases ), 0, 10 ) );
				update_option( wp_easycart_import::REDIRECTS_OPTION, '1', false );
			}
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_woo_imported', time(), false ); /* the launch checklist's "Import your products" */
				self::forget();
			}
		}

		// ---- Writing a product ----.

		/**
		 * The map's id of a product key ( a long handle is hashed ).
		 *
		 * @param string $key Product key.
		 * @return string
		 */
		public static function source_key( $key ) {
			$key = (string) $key;
			return strlen( $key ) <= 100 ? $key : 'k:' . md5( $key );
		}

		/**
		 * Import one product record.
		 *
		 * Keys: key, title, description ( HTML ), short, sku, price, list_price, cost ( null = not set ), active, status ( draft |
		 * archived | hidden | '' ), shippable, taxable, weight, length, width, height ( in the file's units ), stock ( null = not
		 * counted ), backorders, brand, categories ( list of group type | taxonomy | tags | category, path: names from the top ),
		 * images ( list of url, alt ), options ( list of name, values, swatches: value => #rrggbb ), variants ( list of values ( one
		 * per option, in order ), sku, price, list_price, cost, stock, weight, image, barcode, enabled ), barcode, seo, slug, path
		 * ( the old address ), kind ( physical | digital | service | giftcard ), notes, specs ( HTML for the Specifications tab ), badge
		 * ( the badge's words ), currency ( the prices' ISO code, '' = the file does not say ), modifiers ( list of type text | textarea |
		 * date | file | checkbox | combo | radio, name, required, max_length, items ( name, price ): the product's own questions and
		 * choices, on every plan, D14 ).
		 *
		 * @param array $p   Product record.
		 * @param array $job Job.
		 */
		public function import_product( $p, &$job ) {
			global $wpdb;
			$p        = array_merge( self::defaults(), (array) $p );
			$id       = self::source_key( (string) $p['key'] );
			$settings = $job['settings'];
			$label    = (string) $p['title'];
			$path     = '1' === $this->field( $settings, 'redirects', '0' ) ? (string) $p['path'] : '';
			$notes    = array();
			foreach ( (array) $p['notes'] as $index => $note ) {
				$notes[ 'file' . $index ] = (string) $note;
			}

			/* Already in the store: imported before ( the map ), or a product with the same SKU. */
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $id );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				$existing = 0; /* deleted since */
			}
			$sku = trim( (string) $p['sku'] );
			if ( ! $existing && '' !== $sku ) {
				$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				if ( $existing && $wpdb->get_var( $wpdb->prepare( "SELECT map_id FROM ec_import_map WHERE entity = 'product' AND target_id = %d AND NOT ( source = %s AND source_site = %s AND source_id = %s ) LIMIT 1", $existing, $this->id(), $job['site'], $id ) ) ) {
					$existing = 0; /* that SKU belongs to another imported product */
				}
				if ( $existing ) {
					$notes['linked'] = __( 'Matched a product your store already has with the same SKU.', 'wp-easycart' );
				}
			}
			if ( $existing && 'update' !== $this->field( $settings, 'existing', 'skip' ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'target_id' => $existing,
						'label'     => $label,
						'created'   => false,
						'path'      => $path,
						'message'   => isset( $notes['linked'] ) ? $notes['linked'] : '',
					)
				);
				return;
			}
			if ( '' === trim( $label ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'failed',
					array( 'message' => __( 'A product without a title: left out.', 'wp-easycart' ) )
				);
				return;
			}
			if ( empty( $p['active'] ) && 'skip' === $this->field( $settings, 'drafts', 'inactive' ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'Not on sale in the file: left out.', 'wp-easycart' ),
					)
				);
				return;
			}

			$data = $this->product_data( $p, $job, $notes );
			if ( $existing ) {
				$data['product_id'] = $existing;
				unset( $data['post_slug'] ); /* an update never moves the product's page to another address */
			}
			$product_id = wp_easycart_product_writer::save( $data );
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number_taken' === $product_id->get_error_code() ) {
				$taken                = $data['model_number'];
				$data['model_number'] = $this->free_model_number( $taken );
				/* translators: 1: SKU, 2: the SKU used instead. */
				$notes['sku'] = sprintf( __( 'Another product already uses the SKU %1$s, so this one is %2$s.', 'wp-easycart' ), $taken, $data['model_number'] );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number' === $product_id->get_error_code() ) {
				unset( $data['model_number'] );
				/* translators: %s: SKU. */
				$notes['sku'] = sprintf( __( 'The SKU %s uses characters WP EasyCart’s SKUs don’t, so it was not copied.', 'wp-easycart' ), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'failed',
					array(
						'label'   => $label,
						'message' => $product_id->get_error_message(),
						'path'    => $path,
					)
				);
				return;
			}
			$product_id = (int) $product_id;

			$this->save_options( $product_id, $p, $job, $notes );
			$this->save_modifiers( $product_id, $p, (bool) $existing, $notes );
			$this->save_images( $product_id, $p, $label, $notes );
			$this->save_categories( $product_id, $p, (bool) $existing, $job );
			if ( count( (array) $p['variants'] ) <= 1 && empty( $p['options'] ) ) {
				$this->save_identifier( $product_id, (string) $p['barcode'] );
			}
			$this->vat_note( $job );
			$this->currency_note( $job, (string) $p['currency'] );

			$this->record(
				$job,
				'product',
				$id,
				$existing ? 'updated' : 'imported',
				array(
					'target_id' => $product_id,
					'label'     => $label,
					'message'   => implode( ' ', array_filter( $notes ) ),
					'path'      => $path,
					'hash'      => md5( wp_json_encode( $p ) ),
				)
			);
		}

		/**
		 * A product record's keys with nothing in them.
		 *
		 * @return array
		 */
		private static function defaults() {
			return array(
				'key'         => '',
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

		/**
		 * The product's columns for the writer.
		 *
		 * @param array $p     Product record.
		 * @param array $job   Job.
		 * @param array $notes Notes.
		 * @return array
		 */
		private function product_data( $p, &$job, &$notes ) {
			$settings = $job['settings'];
			$price    = null !== $p['price'] ? (float) $p['price'] : null;
			$list     = null !== $p['list_price'] ? (float) $p['list_price'] : 0.0;
			$format   = self::format( (string) $job['site'] );
			$platform = $format ? $format->label() : '';
			$data     = array(
				'title'               => (string) $p['title'],
				'description'         => (string) $p['description'],
				'short_description'   => (string) $p['short'],
				'model_number'        => trim( (string) $p['sku'] ),
				'price'               => null === $price ? 0 : $price,
				'list_price'          => ( null !== $price && $list > $price ) ? $list : 0,
				'is_shippable'        => ! empty( $p['shippable'] ) && ! in_array( $p['kind'], array( 'digital', 'service', 'giftcard' ), true ),
				'is_taxable'          => ! empty( $p['taxable'] ),
				'activate_in_store'   => ! empty( $p['active'] ),
				'show_stock_quantity' => null !== $p['stock'],
				'stock_quantity'      => null !== $p['stock'] ? max( 0, (int) $p['stock'] ) : 0,
				'extra'               => array(
					'use_customer_reviews' => 1,
					'allow_backorders'     => ! empty( $p['backorders'] ) ? 1 : 0,
				),
			);
			if ( null === $price ) {
				$notes['price'] = __( 'No price in the file: imported at 0.', 'wp-easycart' );
			}
			if ( empty( $p['active'] ) ) {
				$words           = array(
					/* translators: %s: platform name. */
					'draft'    => __( 'A draft in %s: switched off here.', 'wp-easycart' ),
					/* translators: %s: platform name. */
					'archived' => __( 'Archived in %s: switched off here.', 'wp-easycart' ),
					/* translators: %s: platform name. */
					'hidden'   => __( 'Hidden in %s: switched off here.', 'wp-easycart' ),
				);
				$status          = isset( $words[ $p['status'] ] ) ? $p['status'] : 'hidden';
				$notes['status'] = sprintf( $words[ $status ], $platform );
			}
			if ( null !== $p['cost'] && (float) $p['cost'] > 0 ) {
				$data['product_cost'] = (float) $p['cost'];
			}
			$weight = $this->weight( $p['weight'], $job );
			if ( null !== $weight ) {
				$data['weight'] = $weight;
			}
			foreach ( array( 'length', 'width', 'height' ) as $key ) {
				$value = $this->dimension( $p[ $key ], $job );
				if ( null !== $value ) {
					$data[ $key ] = $value;
				}
			}
			$slug = sanitize_title( (string) $p['slug'] );
			if ( '' !== $slug ) {
				$data['post_slug'] = $slug;
			}
			if ( '' !== trim( (string) $p['seo'] ) ) {
				$data['seo_description'] = wp_strip_all_tags( (string) $p['seo'] );
			}

			/* The Specifications tab ( Wix's info sections, BigCommerce's custom fields, Etsy's materials ) and the badge ( Wix's ribbon ). */
			if ( '' !== trim( wp_strip_all_tags( (string) $p['specs'] ) ) ) {
				$data['specifications']              = (string) $p['specs'];
				$data['extra']['use_specifications'] = 1;
			}
			$badge = trim( wp_strip_all_tags( (string) $p['badge'] ) );
			if ( '' !== $badge ) {
				$data['extra']['tag_text'] = function_exists( 'mb_substr' ) ? mb_substr( $badge, 0, 50, 'UTF-8' ) : substr( $badge, 0, 50 );
				$data['extra']['tag_type'] = class_exists( 'wp_easycart_product_badge' ) ? wp_easycart_product_badge::default_shape() : 1;
			}

			/* Brand. */
			$manufacturer = 0;
			if ( '' !== trim( (string) $p['brand'] ) && 'skip' !== $this->field( $settings, 'brands', 'manufacturers' ) ) {
				$manufacturer = $this->brand( trim( (string) $p['brand'] ), $job );
			}
			$data['manufacturer_id'] = $manufacturer ? $manufacturer : $this->default_manufacturer( $job );

			/* Kinds an export cannot carry: they come in switched off. */
			if ( 'giftcard' === $p['kind'] ) {
				$data['activate_in_store'] = false;
				unset( $notes['status'] );
				/* translators: %s: platform name. */
				$notes['kind'] = sprintf( __( 'A gift card in %s: it came in switched off and its balances stay there. Set it up as a WP EasyCart gift card before switching it on.', 'wp-easycart' ), $platform );
			} elseif ( 'digital' === $p['kind'] ) {
				$data['activate_in_store'] = false;
				unset( $notes['status'] );
				/* translators: %s: platform name. */
				$notes['kind'] = sprintf( __( 'A digital product in %s: its file is not in the export, so it came in switched off. Add the file to the product, then switch it on.', 'wp-easycart' ), $platform );
			}
			return $data;
		}

		/**
		 * A weight in the store's unit.
		 *
		 * @param mixed $value The file's number.
		 * @param array $job   Job.
		 * @return float|null
		 */
		private function weight( $value, $job ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
				return null;
			}
			$format = self::format( (string) $job['site'] );
			$units  = $format ? $format->units() : array( 'weight' => '' );
			$from   = '' !== $units['weight'] ? $units['weight'] : $this->field( $job['settings'], 'weight_unit', $this->store_weight_unit() );
			$from   = 'lb' === $from ? 'lbs' : $from;
			$kg     = array(
				'kg'  => 1,
				'g'   => 0.001,
				'lbs' => 0.45359237,
				'oz'  => 0.028349523125,
			);
			$to     = $this->store_weight_unit();
			if ( ! isset( $kg[ $from ] ) || $from === $to ) {
				return round( (float) $value, 4 );
			}
			return round( (float) $value * $kg[ $from ] / $kg[ $to ], 4 );
		}

		/**
		 * A size in the store's unit.
		 *
		 * @param mixed $value The file's number.
		 * @param array $job   Job.
		 * @return float|null
		 */
		private function dimension( $value, $job ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
				return null;
			}
			$format = self::format( (string) $job['site'] );
			$units  = $format ? $format->units() : array( 'dimension' => '' );
			$from   = '' !== $units['dimension'] ? $units['dimension'] : $this->field( $job['settings'], 'dimension_unit', $this->store_dimension_unit() );
			$to     = $this->store_dimension_unit();
			if ( $from === $to ) {
				return round( (float) $value, 4 );
			}
			return round( 'cm' === $from ? (float) $value / 2.54 : (float) $value * 2.54, 4 );
		}

		/**
		 * The store's weight unit: kg, g, lbs or oz.
		 *
		 * @return string
		 */
		private function store_weight_unit() {
			$unit = class_exists( 'wp_easycart_packages' ) ? (string) wp_easycart_packages::units()['weight'] : strtolower( (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' ) );
			if ( 0 === strpos( $unit, 'k' ) ) {
				return 'kg';
			}
			if ( 'g' === $unit || 'gram' === substr( $unit, 0, 4 ) ) {
				return 'g';
			}
			if ( 0 === strpos( $unit, 'oz' ) ) {
				return 'oz';
			}
			return 'lbs';
		}

		/**
		 * The store's size unit: cm or in.
		 *
		 * @return string
		 */
		private function store_dimension_unit() {
			return get_option( 'ec_option_enable_metric_unit_display' ) ? 'cm' : 'in';
		}

		/**
		 * A SKU no product uses, made from one that is taken.
		 *
		 * @param string $sku SKU.
		 * @return string
		 */
		private function free_model_number( $sku ) {
			global $wpdb;
			for ( $i = 2; $i < 1000; $i++ ) {
				$try = substr( $sku, 0, 240 ) . '-' . $i;
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s', $try ) ) ) {
					return $try;
				}
			}
			return substr( $sku, 0, 230 ) . '-' . wp_rand( 100000, 999999 );
		}

		/**
		 * A manufacturer for a brand ( recorded once, so undo removes it when this import made it ).
		 *
		 * @param string $name Brand.
		 * @param array  $job  Job.
		 * @return int
		 */
		private function brand( $name, &$job ) {
			global $wpdb;
			$lower  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
			$key    = 'brand:' . md5( $lower );
			$mapped = wp_easycart_import::map_target( $this->id(), $job['site'], 'brand', $key );
			if ( $mapped && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', $mapped ) ) ) {
				return $mapped;
			}
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( `name` ) = %s ORDER BY manufacturer_id ASC LIMIT 1', $lower ) );
			$id    = wp_easycart_product_writer::manufacturer( $name );
			if ( is_wp_error( $id ) || ! $id ) {
				return 0;
			}
			$this->record(
				$job,
				'brand',
				$key,
				$found ? 'skipped' : 'imported',
				array(
					'target_id' => (int) $id,
					'label'     => $name,
					'created'   => ! $found,
				)
			);
			return (int) $id;
		}

		/**
		 * The manufacturer for a product without a brand: the store's first one, else one named after the store.
		 *
		 * @param array $job Job.
		 * @return int
		 */
		private function default_manufacturer( &$job ) {
			global $wpdb;
			if ( ! empty( $job['state']['manufacturer'] ) && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $job['state']['manufacturer'] ) ) ) {
				return (int) $job['state']['manufacturer'];
			}
			$id = (int) $wpdb->get_var( 'SELECT manufacturer_id FROM ec_manufacturer ORDER BY manufacturer_id ASC LIMIT 1' );
			if ( ! $id ) {
				$name = function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : '';
				$name = '' !== trim( $name ) ? $name : __( 'My store', 'wp-easycart' );
				$made = wp_easycart_product_writer::manufacturer( $name );
				if ( ! is_wp_error( $made ) && $made ) {
					$id = (int) $made;
					$this->record(
						$job,
						'brand',
						'store-default',
						'imported',
						array(
							'target_id' => $id,
							'label'     => $name,
						)
					);
				}
			}
			$job['state']['manufacturer'] = $id;
			return $id;
		}

		/**
		 * The product's variation sets and variations.
		 *
		 * @param int   $product_id EasyCart product.
		 * @param array $p          Product record.
		 * @param array $job        Job.
		 * @param array $notes      Notes.
		 */
		private function save_options( $product_id, $p, &$job, &$notes ) {
			global $wpdb;
			$sets  = array();
			$slots = array();
			$extra = array();
			foreach ( (array) $p['options'] as $index => $option ) {
				$name   = isset( $option['name'] ) ? trim( (string) $option['name'] ) : '';
				$values = isset( $option['values'] ) ? array_values( array_filter( array_map( 'strval', (array) $option['values'] ), 'strlen' ) ) : array();
				if ( '' === $name || ! $values ) {
					continue;
				}
				if ( count( $sets ) >= 5 ) {
					$extra[] = $name;
					continue;
				}
				$swatches = isset( $option['swatches'] ) ? (array) $option['swatches'] : array();
				$items    = array();
				foreach ( $values as $value ) {
					$item = array(
						'key'  => $value,
						'name' => $value,
					);
					if ( isset( $swatches[ $value ] ) && preg_match( '/^#[0-9a-f]{6}$/i', (string) $swatches[ $value ] ) ) {
						$item['swatch'] = strtolower( (string) $swatches[ $value ] );
					}
					$items[] = $item;
				}
				$sets[]          = array(
					'name'  => $name,
					'label' => $name,
					'type'  => $swatches ? 'basic-swatch' : 'basic-combo',
					'items' => $items,
				);
				$slots[ $index ] = count( $sets );
			}
			if ( $extra ) {
				/* translators: %s: option names. */
				$notes['options'] = sprintf( __( 'A product has at most five variation sets: %s left out.', 'wp-easycart' ), implode( ', ', $extra ) );
			}
			$saved = wp_easycart_product_writer::save_options( $product_id, $sets );
			if ( is_wp_error( $saved ) ) {
				$notes['variations'] = $saved->get_error_message();
				return;
			}
			if ( ! $sets ) {
				return;
			}
			$base        = null !== $p['price'] ? (float) $p['price'] : 0.0;
			$variants    = array();
			$per_variant = false;
			$unmatched   = 0;
			$lists       = array();
			$barcodes    = array();
			foreach ( (array) $p['variants'] as $variant ) {
				$values = isset( $variant['values'] ) ? array_values( (array) $variant['values'] ) : array();
				$items  = array();
				foreach ( $slots as $index => $slot ) {
					$value = isset( $values[ $index ] ) ? (string) $values[ $index ] : '';
					$map   = isset( $saved['items'][ $slot ] ) ? (array) $saved['items'][ $slot ] : array();
					$found = isset( $map[ $value ] ) ? (int) $map[ $value ] : 0;
					if ( ! $found ) {
						foreach ( $map as $key => $item_id ) {
							if ( 0 === strcasecmp( (string) $key, $value ) ) {
								$found = (int) $item_id;
								break;
							}
						}
					}
					if ( $found ) {
						$items[ $slot ] = $found;
					}
				}
				if ( count( $items ) !== count( $slots ) ) {
					++$unmatched;
					continue;
				}
				$tracked = isset( $variant['stock'] ) && null !== $variant['stock'];
				if ( $tracked ) {
					$per_variant = true;
				}
				$price  = isset( $variant['price'] ) && null !== $variant['price'] ? (float) $variant['price'] : null;
				$row    = array(
					'items'    => $items,
					'sku'      => isset( $variant['sku'] ) ? (string) $variant['sku'] : '',
					'price'    => ( null === $price || abs( $price - $base ) < 0.0001 ) ? -1 : $price,
					'enabled'  => ! isset( $variant['enabled'] ) || ! empty( $variant['enabled'] ),
					'tracking' => $tracked,
					'quantity' => $tracked ? max( 0, (int) $variant['stock'] ) : 0,
				);
				$weight = $this->weight( isset( $variant['weight'] ) ? $variant['weight'] : null, $job );
				if ( null !== $weight ) {
					$row['weight'] = $weight;
				}
				if ( isset( $variant['cost'] ) && null !== $variant['cost'] && (float) $variant['cost'] > 0 ) {
					$row['cost'] = (float) $variant['cost'];
				}
				if ( ! empty( $variant['image'] ) ) {
					$row['image'] = (string) $variant['image'];
				}
				if ( isset( $variant['list_price'] ) && null !== $variant['list_price'] ) {
					$lists[ (string) (float) $variant['list_price'] ] = true;
				}
				$variants[] = $row;
				$barcodes[] = isset( $variant['barcode'] ) ? (string) $variant['barcode'] : '';
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = %d WHERE product_id = %d', $per_variant ? 1 : 0, $product_id ) );
			$rows = wp_easycart_product_writer::save_variants( $product_id, $variants, array( 'rollup' => $per_variant ) );
			$keep = array_map( 'intval', array_values( $rows ) );
			if ( $keep ) {
				$off = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET is_enabled = 0 WHERE product_id = %d AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				if ( $off ) {
					/* translators: %d: number of combinations. */
					$notes['combinations'] = sprintf( _n( '%d choice combination the file has no variation for was switched off: switch it on in Options & variants if you sell it.', '%d choice combinations the file has no variation for were switched off: switch them on in Options & variants if you sell them.', $off, 'wp-easycart' ), $off );
				}
			}
			/* Each variation's barcode as its GTIN ( Search & AI reads it from the variation's Google Merchant fields ). */
			foreach ( array_values( $variants ) as $index => $variant ) {
				$gtin = preg_replace( '/\D+/', '', isset( $barcodes[ $index ] ) ? $barcodes[ $index ] : '' );
				$key  = implode( '-', wp_easycart_variants::slots( $variant['items'] ) );
				if ( isset( $rows[ $key ] ) && in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
					$current  = $wpdb->get_var( $wpdb->prepare( 'SELECT google_merchant FROM ec_optionitemquantity WHERE optionitemquantity_id = %d', (int) $rows[ $key ] ) );
					$merchant = json_decode( (string) $current, true );
					$merchant = is_array( $merchant ) ? $merchant : array();
					if ( empty( $merchant['gtin'] ) ) {
						$merchant['gtin'] = $gtin;
						$wpdb->update( 'ec_optionitemquantity', array( 'google_merchant' => (string) wp_json_encode( $merchant ) ), array( 'optionitemquantity_id' => (int) $rows[ $key ] ) );
					}
				}
			}
			if ( $unmatched ) {
				/* translators: %d: number of variations. */
				$notes['unmatched'] = sprintf( _n( '%d variation uses a choice the product does not have and was left out.', '%d variations use a choice the product does not have and were left out.', $unmatched, 'wp-easycart' ), $unmatched );
			}
			if ( count( $lists ) > 1 ) {
				$notes['compare'] = __( 'Its variations had different compare-at prices: WP EasyCart keeps one for the product ( the lowest-priced variation’s ).', 'wp-easycart' );
			}
			if ( $per_variant ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_stock_quantity = 0 WHERE product_id = %d', $product_id ) );
				wp_easycart_product_writer::rollup_stock( $product_id );
			}
		}

		/**
		 * The product's own questions and choices ( Wix's text fields, BigCommerce's checkboxes; D14: on every plan, as Square's ). An
		 * update draws each of them again by name; modifiers the store added itself stay.
		 *
		 * @param int   $product_id EasyCart product.
		 * @param array $p          Product record.
		 * @param bool  $existing   An update.
		 * @param array $notes      Notes.
		 */
		private function save_modifiers( $product_id, $p, $existing, &$notes ) {
			global $wpdb;
			$inputs = array( 'text', 'textarea', 'date', 'file' );
			foreach ( (array) $p['modifiers'] as $modifier ) {
				$modifier = (array) $modifier;
				$name     = isset( $modifier['name'] ) ? trim( wp_strip_all_tags( (string) $modifier['name'] ) ) : '';
				$type     = isset( $modifier['type'] ) ? (string) $modifier['type'] : 'text';
				if ( '' === $name ) {
					continue;
				}
				if ( $existing ) {
					foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM ec_option WHERE owner_product_id = %d AND option_name = %s AND option_type NOT IN ( 'basic-combo', 'basic-swatch' )", $product_id, $name ) ) as $option_id ) {
						wp_easycart_product_writer::detach_modifier( $product_id, (int) $option_id );
					}
				}
				if ( in_array( $type, $inputs, true ) ) {
					$made = wp_easycart_product_writer::add_owned_input(
						$product_id,
						array(
							'type'       => $type,
							'label'      => $name,
							'required'   => ! empty( $modifier['required'] ),
							'max_length' => isset( $modifier['max_length'] ) ? (int) $modifier['max_length'] : 0,
						)
					);
				} else {
					$items = array();
					foreach ( isset( $modifier['items'] ) ? (array) $modifier['items'] : array() as $item ) {
						$item = (array) $item;
						$text = isset( $item['name'] ) ? trim( wp_strip_all_tags( (string) $item['name'] ) ) : '';
						if ( '' !== $text ) {
							$items[] = array(
								'name'  => $text,
								'price' => isset( $item['price'] ) ? max( 0, (float) $item['price'] ) : 0,
							);
						}
					}
					if ( ! $items ) {
						continue;
					}
					$made = wp_easycart_product_writer::add_owned_modifier(
						$product_id,
						array(
							'name'     => $name,
							'type'     => in_array( $type, array( 'checkbox', 'radio' ), true ) ? $type : 'combo',
							'required' => ! empty( $modifier['required'] ),
							'items'    => $items,
						)
					);
				}
				if ( is_wp_error( $made ) ) {
					$notes[ 'modifier-' . md5( $name ) ] = $made->get_error_message();
				}
			}
		}

		/**
		 * The product's gallery, copied into the media library once per address, with its alt text.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param array  $p          Product record.
		 * @param string $label      Its title.
		 * @param array  $notes      Notes.
		 */
		private function save_images( $product_id, $p, $label, &$notes ) {
			$ids    = array();
			$failed = 0;
			foreach ( (array) $p['images'] as $image ) {
				$url = isset( $image['url'] ) ? esc_url_raw( (string) $image['url'] ) : '';
				if ( '' === $url ) {
					continue;
				}
				$attachment = wp_easycart_product_writer::attachment( $url, $product_id, $label );
				if ( is_wp_error( $attachment ) || ! $attachment ) {
					++$failed;
					continue;
				}
				$attachment = (int) $attachment;
				if ( in_array( $attachment, $ids, true ) ) {
					continue;
				}
				$ids[] = $attachment;
				$alt   = isset( $image['alt'] ) ? trim( wp_strip_all_tags( (string) $image['alt'] ) ) : '';
				if ( '' !== $alt && '' === (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) {
					update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
				}
			}
			if ( $ids ) {
				wp_easycart_product_writer::set_images( $product_id, $ids );
			}
			if ( $failed ) {
				/* translators: %d: number of pictures. */
				$notes['images'] = sprintf( _n( '%d picture could not be copied: add it in the product’s Media.', '%d pictures could not be copied: add them in the product’s Media.', $failed, 'wp-easycart' ), $failed );
			}
		}

		/**
		 * The product's categories, as the merchant chose ( an update keeps the categories the store added itself ).
		 *
		 * @param int   $product_id EasyCart product.
		 * @param array $p          Product record.
		 * @param bool  $existing   An update.
		 * @param array $job        Job.
		 */
		private function save_categories( $product_id, $p, $existing, &$job ) {
			global $wpdb;
			$settings     = $job['settings'];
			$category_ids = array();
			foreach ( (array) $p['categories'] as $category ) {
				$group = isset( $category['group'] ) ? (string) $category['group'] : 'category';
				$path  = isset( $category['path'] ) ? array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $category['path'] ) ), 'strlen' ) ) : array();
				if ( ! $path ) {
					continue;
				}
				if ( 'type' === $group && 'skip' === $this->field( $settings, 'types', 'categories' ) ) {
					continue;
				}
				if ( 'tags' === $group && 'categories' !== $this->field( $settings, 'tags', 'skip' ) ) {
					continue;
				}
				if ( 'taxonomy' === $group ) {
					$how = $this->field( $settings, 'taxonomy', 'skip' );
					if ( 'skip' === $how ) {
						continue;
					}
					if ( 'last' === $how ) {
						$path = array( end( $path ) );
					}
				}
				$category_id = $this->category( $path, $job );
				if ( $category_id ) {
					$category_ids[] = $category_id;
				}
			}
			$category_ids = array_values( array_unique( array_filter( $category_ids ) ) );
			if ( ! $category_ids && ! $existing ) {
				return;
			}
			$keep = array();
			if ( $existing ) {
				$imported = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT target_id FROM ec_import_map WHERE source = %s AND source_site = %s AND entity = 'category'", $this->id(), $job['site'] ) ) );
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_categoryitem WHERE product_id = %d', $product_id ) ) as $current ) {
					if ( ! in_array( (int) $current, $imported, true ) ) {
						$keep[] = (int) $current;
					}
				}
			}
			wp_easycart_product_writer::set_categories( $product_id, array_merge( $category_ids, $keep ) );
		}

		/**
		 * A category by its name path ( each level found by name under its parent, else made ), recorded so undo removes the
		 * ones this import made.
		 *
		 * @param string[] $path Names from the top.
		 * @param array    $job  Job.
		 * @return int Category id ( 0 when it could not be made ).
		 */
		private function category( $path, &$job ) {
			global $wpdb;
			$parent = 0;
			$walked = array();
			foreach ( $path as $name ) {
				$name     = sanitize_text_field( $name );
				$walked[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
				$key      = 'cat:' . md5( implode( "\x1f", $walked ) );
				if ( isset( $this->categories[ $key ] ) ) {
					$parent = $this->categories[ $key ];
					continue;
				}
				$mapped = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $key );
				if ( $mapped && $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE category_id = %d', $mapped ) ) ) {
					$parent                   = $mapped;
					$this->categories[ $key ] = $mapped;
					continue;
				}
				$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s AND parent_id = %d ORDER BY category_id ASC LIMIT 1', end( $walked ), $parent ) );
				$id    = $found ? $found : wp_easycart_product_writer::category( $name, $parent );
				if ( is_wp_error( $id ) || ! $id ) {
					return 0;
				}
				$this->record(
					$job,
					'category',
					$key,
					$found ? 'skipped' : 'imported',
					array(
						'target_id' => (int) $id,
						'label'     => $name,
						'created'   => ! $found,
						'message'   => $found ? __( 'Matched a category your store already has.', 'wp-easycart' ) : '',
					)
				);
				$parent                   = (int) $id;
				$this->categories[ $key ] = (int) $id;
			}
			return $parent;
		}

		/**
		 * A barcode as the product's GTIN ( Search & AI ), unless the store set one.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param string $barcode    Barcode.
		 */
		private function save_identifier( $product_id, $barcode ) {
			global $wpdb;
			$gtin = preg_replace( '/\D+/', '', (string) $barcode );
			if ( ! in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
				return;
			}
			$raw        = $wpdb->get_var( $wpdb->prepare( 'SELECT attribute_value FROM ec_product_google_attributes WHERE product_id = %d', $product_id ) );
			$attributes = json_decode( (string) $raw, true );
			$attributes = is_array( $attributes ) ? $attributes : array();
			if ( ! empty( $attributes['gtin'] ) ) {
				return;
			}
			$attributes['gtin']              = $gtin;
			$attributes['identifier_exists'] = 'yes';
			$json                            = (string) wp_json_encode( $attributes );
			if ( null !== $raw ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product_google_attributes SET attribute_value = %s WHERE product_id = %d', $json, $product_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_product_google_attributes( product_id, attribute_value ) VALUES( %d, %s )', $product_id, $json ) );
			}
		}

		/**
		 * The store's currency code.
		 *
		 * @return string
		 */
		private static function store_currency() {
			return strtoupper( substr( (string) preg_replace( '/[^A-Za-z]/', '', (string) get_option( 'ec_option_base_currency', 'USD' ) ), 0, 3 ) );
		}

		/**
		 * The file's currencies that are not the store's.
		 *
		 * @param string[] $currencies ISO codes.
		 * @return string[]
		 */
		private static function other_currencies( $currencies ) {
			$store = self::store_currency();
			$out   = array();
			foreach ( (array) $currencies as $code ) {
				$code = strtoupper( (string) $code );
				if ( preg_match( '/^[A-Z]{3}$/', $code ) && $code !== $store && ! in_array( $code, $out, true ) ) {
					$out[] = $code;
				}
			}
			return $out;
		}

		/**
		 * Prices in another currency than the store's: said once in the report, nothing converted.
		 *
		 * @param array  $job      Job.
		 * @param string $currency The product's currency.
		 */
		private function currency_note( &$job, $currency ) {
			$other = self::other_currencies( array( $currency ) );
			if ( ! $other || ! empty( $job['state']['currency_noted'] ) ) {
				return;
			}
			$job['state']['currency_noted'] = true;
			$this->record(
				$job,
				'notice',
				'currency-' . (int) $job['id'], /* a note a run: a fixed key would stay with the first run that said it */
				'skipped',
				array(
					'label'   => __( 'Currency', 'wp-easycart' ),
					'created' => false,
					/* translators: 1: the file's currency code, 2: the store's currency code. */
					'message' => sprintf( __( 'Prices in your file are in %1$s and your store sells in %2$s ( Settings › Store details ). They were copied as they are: check them before you sell.', 'wp-easycart' ), $other[0], self::store_currency() ),
				)
			);
		}

		/**
		 * D4: the prices' VAT differs from the store's: said once in the report, nothing changed.
		 *
		 * @param array $job Job.
		 */
		private function vat_note( &$job ) {
			if ( ! empty( $job['state']['vat_noted'] ) ) {
				return;
			}
			$job['state']['vat_noted'] = true;
			$answer                    = $this->field( $job['settings'], 'vat', '' );
			$vat                       = class_exists( 'wp_easycart_tax_request' ) ? wp_easycart_tax_request::store_vat() : array( 'store' => false );
			if ( '' === $answer || empty( $vat['store'] ) || ( 'included' === $answer ) === ! empty( $vat['included'] ) ) {
				return;
			}
			$this->record(
				$job,
				'notice',
				'vat-' . (int) $job['id'],
				'skipped',
				array(
					'label'   => __( 'VAT', 'wp-easycart' ),
					'created' => false,
					'message' => ( 'included' === $answer )
						? __( 'The prices in your file include VAT and your store’s prices don’t ( Settings › Taxes ). They were copied as they are: check them before you sell.', 'wp-easycart' )
						: __( 'The prices in your file don’t include VAT and your store’s prices do ( Settings › Taxes ). They were copied as they are: check them before you sell.', 'wp-easycart' ),
				)
			);
		}
	}

endif;

require_once __DIR__ . '/class-wp-easycart-import-sheet.php';
require_once __DIR__ . '/class-wp-easycart-import-sheet-shopify.php';
require_once __DIR__ . '/class-wp-easycart-import-sheet-squarespace.php';
require_once __DIR__ . '/class-wp-easycart-import-sheet-wix.php';
require_once __DIR__ . '/class-wp-easycart-import-sheet-etsy.php';
require_once __DIR__ . '/class-wp-easycart-import-sheet-bigcommerce.php';
