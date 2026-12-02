<?php
/**
 * Every product photo in the store, measured and checked ( 6.0.8, the product photos plan's PR 2 ).
 *
 * The registry, ec_product_photo ( EC_UPGRADE_DB 142 ), keeps one row per photo a product uses: where it is ( the product's gallery or
 * one of its image1 to image5 columns, or an option's picture set in ec_optionitemimage ), the value stored there, and what the scan
 * found: the media library photo behind it ( or an old wp-easycart-data/products/picsN file, or an address on another site ), its
 * width, height, bytes, copies and alt text, and from a small copy of it ( GD ) the colour of its edges, how much of the frame the
 * product fills and a hash for duplicates. A photo several products show has one photo_key on each of their rows, so a fix reaches
 * every product that shows it.
 *
 * Checks ( problems, a comma list; needs = any CHECKS_NEEDS ): missing, small_copy, too_small, too_large, no_copies, outside ( one
 * photo on its own ), then odd_shape, gallery_shape, small_in_frame, off_background, duplicate against the store's own middle values
 * ( finish() ). too_small is a photo the product page stretches: narrower than the box the store shows it in, measured on the
 * store ( wp_easycart_product_photo_sizes; a new measurement checks every row again: recheck_sizes() ). The product page keeps one
 * photo frame, its main photo's shape ( ec-store.js wpeasycart_photo_frame() ), and shows every other photo in it, each choice's
 * photos too: gallery_shape is a photo in another shape ( PAGE_LEEWAY ), which shows with bars beside it or above and below it.
 * Rules: rules(), filter wp_easycart_product_photo_rules. Nothing here changes a product: fixes are wp_easycart_product_photo_fixes.
 *
 * The scan runs in batches within a time budget ( the Diagnostics tab drives it, WP-CLI runs it whole, WP-Cron goes on with it every
 * night ); a product that changes is checked again at the end of that request ( queue() ). A scan made with older checks
 * ( CHECKS_VERSION ) is outdated(): WP-Cron and the Diagnostics tab check every photo again.
 *
 * @since 6.0.8
 * @package WP_EasyCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_photo_scan' ) ) :

	/**
	 * The product photo registry and its checks.
	 */
	class wp_easycart_product_photo_scan {

		/** The table. */
		const TABLE = 'ec_product_photo';

		/** The scan's state: started, cursor, done ( time ), products, store ( ratio, css, fill, white ), counts. */
		const OPTION = 'wp_easycart_product_photos';

		/** WP-Cron: the nightly scan, going on until it reaches the end. */
		const CRON = 'wp_easycart_product_photos_scan';

		/** Products a batch reads at most. */
		const BATCH = 25;

		/** Seconds a batch may take. */
		const BUDGET = 8;

		/** Addresses on other sites asked about ( HEAD ) in one batch. */
		const MAX_REMOTE = 10;

		/** Problems that need the store owner; the rest are good to know. */
		const CHECKS_NEEDS = array( 'missing', 'small_copy', 'too_small', 'too_large', 'no_copies', 'outside', 'odd_shape', 'gallery_shape' );

		/** How far from the main photo's shape another photo of a product may be before the product page shows it with bars ( 10% ). */
		const PAGE_LEEWAY = 0.1;

		/** The long side of the copy sharpness() reads ( larger finds softer blur, slower ). */
		const SHARP_SIDE = 256;

		/** A difference hash with no edges in it ( an empty or one-colour photo ): never a duplicate of another. */
		const BLANK_HASH = '0000000000000000';

		/**
		 * The checks' version, kept with the scan when it ends. Raise it whenever a check, or what a check reads, changes: a scan made
		 * before is outdated() and every store checks its photos again ( 6.0.8, Matt: after #863 the product editor said a choice's
		 * photo was not its main photo's shape while Diagnostics, still showing the last nightly scan, called every photo ready ).
		 * 2 = one product-page frame ( gallery_shape ).
		 */
		const CHECKS_VERSION = 2;

		/** Every problem, in the order the tab shows them. */
		const CHECKS = array( 'missing', 'small_copy', 'too_small', 'too_large', 'outside', 'no_copies', 'odd_shape', 'gallery_shape', 'no_alt', 'small_in_frame', 'blurry', 'off_background', 'duplicate' );

		/**
		 * Products to check again at the end of this request.
		 *
		 * @var int[]
		 */
		private static $queued = array();

		/**
		 * This request's measurements per photo_key.
		 *
		 * @var array
		 */
		private static $seen = array();

		/**
		 * Remote addresses asked about this batch.
		 *
		 * @var int
		 */
		private static $remote = 0;

		/**
		 * Hooks: a product's photos are checked again when it changes; the nightly scan.
		 */
		public static function init() {
			foreach ( array( 'wpeasycart_product_updated', 'wpeasycart_product_added', 'wpeasycart_product_duplicated' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'queue' ), 50 );
			}
			add_action( 'wpeasycart_product_deleted', array( __CLASS__, 'forget_product' ), 50 );
			add_action( self::CRON, array( __CLASS__, 'cron' ) );
			add_action( self::CRON . '_more', array( __CLASS__, 'cron' ) );
			add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		}

		/**
		 * Whether the registry is there ( DB 142 ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= 142 || self::table_exists();
		}

		/**
		 * Whether the table exists ( asked once a request ).
		 *
		 * @return bool
		 */
		private static function table_exists() {
			static $exists = null;
			if ( null === $exists ) {
				global $wpdb;
				$exists = ( self::TABLE === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::TABLE ) ) );
			}
			return $exists;
		}

		/**
		 * The rules, filtered.
		 *
		 * @return array
		 */
		public static function rules() {
			/**
			 * The product photo checks' numbers.
			 *
			 * @since 6.0.8
			 *
			 * @param array $rules too_small ( px: how wide the product page shows its main photo, measured on the store; a photo it stretches
			 *                     is too small ), tiny ( px: Google Shopping's minimum from 2027 ), too_large ( px ),
			 *                     too_large_bytes, no_copies ( px: a photo this wide needs smaller copies ), fill_small ( % ),
			 *                     fill_store ( %: the store's middle fill that makes fill_small worth saying ), white ( colour
			 *                     distance from white ), white_share ( share of even-edged main photos on white ), even ( share of
			 *                     edge pixels near the edge colour ), sharp_min ( a photo less sharp than this, 0 to 100, may look
			 *                     blurry ), sharp_gap ( and this much less sharp than the store's middle photo ), leeway ( how far from the store's shape a main photo may be ),
			 *                     page_leeway ( how far from the main photo's shape the product's other photos may be ).
			 */
			$rules = apply_filters(
				'wp_easycart_product_photo_rules',
				array(
					'too_small'       => class_exists( 'wp_easycart_product_photo_sizes' ) ? wp_easycart_product_photo_sizes::page_width() : 600,
					'tiny'            => 500,
					'too_large'       => 3000,
					'too_large_bytes' => 2097152,
					'no_copies'       => 300,
					'fill_small'      => 50,
					'fill_store'      => 65,
					'white'           => 14,
					'white_share'     => 0.6,
					'even'            => 0.9,
					'sharp_min'       => 58,
					'sharp_gap'       => 15,
					'leeway'          => class_exists( 'WP_EasyCart_Photo_Frame' ) ? WP_EasyCart_Photo_Frame::LEEWAY : 0.26,
					'page_leeway'     => self::PAGE_LEEWAY,
				)
			);
			return is_array( $rules ) ? $rules : array();
		}

		/**
		 * The scan's state.
		 *
		 * @return array
		 */
		public static function state() {
			$state = get_option( self::OPTION );
			return wp_parse_args(
				is_array( $state ) ? $state : array(),
				array(
					'started'  => 0,
					'cursor'   => 0,
					'done'     => 0,
					'products' => 0,
					'store'    => array(),
					// The checks the last whole scan was made with, and the ones the running scan started with ( one begun before an
					// update finishes outdated ).
					'checks'   => 0,
					'run'      => 0,
				)
			);
		}

		/**
		 * Save the scan's state.
		 *
		 * @param array $state State.
		 */
		private static function save_state( $state ) {
			update_option( self::OPTION, $state, false );
		}

		/**
		 * Whether a scan is part way.
		 *
		 * @return bool
		 */
		public static function running() {
			$state = self::state();
			return $state['started'] > 0 && $state['started'] > $state['done'];
		}

		/**
		 * Whether the last whole scan was made with older checks ( CHECKS_VERSION ): its answers may be wrong until a scan with
		 * these checks reaches the end ( also while it runs ). Never before the first scan.
		 *
		 * @return bool
		 */
		public static function outdated() {
			if ( ! self::ready() ) {
				return false;
			}
			$state = self::state();
			return $state['done'] > 0 && self::CHECKS_VERSION !== (int) $state['checks'];
		}

		/**
		 * Start a scan from the first product ( every product is read again ).
		 */
		public static function start() {
			$state             = self::state();
			$state['started']  = time();
			$state['cursor']   = 0;
			$state['run']      = self::CHECKS_VERSION;
			$state['products'] = (int) self::product_count();
			self::save_state( $state );
		}

		/**
		 * How many products the store has.
		 *
		 * @return int
		 */
		public static function product_count() {
			global $wpdb;
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product' );
		}

		/**
		 * One batch: the next products after the cursor, within BATCH and BUDGET; the store's checks once the end is reached.
		 *
		 * @param int $budget Seconds.
		 * @return array done ( bool ), read ( products this batch ), at ( products read so far ), of ( products ).
		 */
		public static function step( $budget = self::BUDGET ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return array(
					'done' => true,
					'read' => 0,
					'at'   => 0,
					'of'   => 0,
				);
			}
			$state = self::state();
			if ( ! self::running() ) {
				self::start();
				$state = self::state();
			}
			$until        = microtime( true ) + max( 1, (int) $budget );
			self::$remote = 0;
			$read         = 0;
			$ids          = $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id > %d ORDER BY product_id LIMIT %d', (int) $state['cursor'], self::BATCH ) );
			foreach ( $ids as $product_id ) {
				self::scan_product( (int) $product_id, false );
				$state['cursor'] = (int) $product_id;
				++$read;
				if ( microtime( true ) > $until ) {
					break;
				}
			}
			$done = count( $ids ) < self::BATCH && count( $ids ) === $read;
			if ( $done ) {
				self::save_state( $state );
				self::finish();
				$state           = self::state();
				$state['done']   = time();
				$state['checks'] = (int) $state['run'];
			}
			self::save_state( $state );
			$at = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_product WHERE product_id <= %d', (int) $state['cursor'] ) );
			return array(
				'done' => $done,
				'read' => $read,
				'at'   => $done ? (int) $state['products'] : $at,
				'of'   => (int) $state['products'],
			);
		}

		/**
		 * The whole scan, start to end ( WP-CLI ).
		 *
		 * @param callable|null $tick Called after each batch with step()'s answer.
		 * @return array The last step().
		 */
		public static function run( $tick = null ) {
			self::start();
			do {
				$step = self::step( 30 );
				if ( $tick ) {
					call_user_func( $tick, $step );
				}
			} while ( ! $step['done'] );
			return $step;
		}

		/**
		 * WP-Cron: once a day, then on until the end ( each run one budget ).
		 */
		public static function cron() {
			if ( ! self::ready() ) {
				return;
			}
			$state = self::state();
			if ( ! self::running() && ! self::outdated() && $state['done'] > time() - DAY_IN_SECONDS + HOUR_IN_SECONDS ) {
				return;
			}
			$step = self::step( 20 );
			if ( ! $step['done'] ) {
				wp_schedule_single_event( time() + 120, self::CRON . '_more' );
			}
		}

		/**
		 * Schedule the nightly scan, and a scan within a minute when the last one was made with older checks ( on a page load in the
		 * admin, not its AJAX requests ).
		 */
		public static function schedule() {
			if ( ! self::ready() ) {
				return;
			}
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_event( strtotime( 'tomorrow 03:15' ), 'daily', self::CRON );
			}
			if ( ! wp_doing_ajax() && ! wp_doing_cron() && self::outdated() && ! self::running() && ! wp_next_scheduled( self::CRON . '_more' ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON . '_more' );
			}
		}

		/**
		 * A product changed: check its photos again at the end of the request.
		 *
		 * @param int $product_id Product.
		 */
		public static function queue( $product_id ) {
			$product_id = (int) $product_id;
			if ( ! $product_id || ! self::ready() || ! self::state()['done'] ) {
				return; /* before the first scan there is nothing to keep up to date */
			}
			if ( ! self::$queued ) {
				add_action( 'shutdown', array( __CLASS__, 'scan_queued' ) );
			}
			self::$queued[ $product_id ] = true;
		}

		/**
		 * Check the queued products' photos.
		 */
		public static function scan_queued() {
			foreach ( array_keys( self::$queued ) as $product_id ) {
				self::scan_product( (int) $product_id, true );
			}
			self::$queued = array();
		}

		/**
		 * A deleted product's rows go.
		 *
		 * @param int $product_id Product.
		 */
		public static function forget_product( $product_id ) {
			global $wpdb;
			if ( self::ready() ) {
				$wpdb->delete( self::TABLE, array( 'product_id' => (int) $product_id ) );
			}
		}

		/**
		 * Read one product's photos into the registry.
		 *
		 * @param int  $product_id Product.
		 * @param bool $context    Also the checks against the store's middle values ( a single product checked again ).
		 * @param bool $announce   Fire wp_easycart_product_photos_added for photos it didn't have ( false: Diagnostics reading a
		 *                         product again that nobody changed ).
		 * @return int Rows written.
		 */
		public static function scan_product( $product_id, $context = true, $announce = true ) {
			global $wpdb;
			$product = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, title, use_optionitem_images, use_advanced_optionset, option_id_1, product_images, image1, image2, image3, image4, image5 FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			$before = $context ? $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT photo_key FROM ' . self::TABLE . ' WHERE product_id = %d', (int) $product_id ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
			$wpdb->delete( self::TABLE, array( 'product_id' => (int) $product_id ) );
			if ( ! $product ) {
				return 0;
			}
			$refs = array();
			if ( ! empty( $product->use_optionitem_images ) ) {
				/* the Default set first, then the choices in their order, as the product page and the store cards read them */
				$sets = $wpdb->get_results( $wpdb->prepare( 'SELECT ec_optionitemimage.optionitemimage_id, ec_optionitemimage.optionitem_id, ec_optionitemimage.product_images, ec_optionitemimage.image1, ec_optionitemimage.image2, ec_optionitemimage.image3, ec_optionitemimage.image4, ec_optionitemimage.image5 FROM ec_optionitemimage LEFT JOIN ec_optionitem ON ec_optionitem.optionitem_id = ec_optionitemimage.optionitem_id WHERE ec_optionitemimage.product_id = %d ORDER BY ec_optionitemimage.optionitem_id = 0 DESC, ec_optionitem.optionitem_order, ec_optionitemimage.optionitem_id, ec_optionitemimage.optionitemimage_id', (int) $product_id ) );
				// Only the sets the product page offers: Default and the choices of the option that drives galleries ( 6.0.8, Matt: a set
				// saved for the other option's choices never shows, yet the products list counted its photos ).
				$shown = class_exists( 'wp_easycart_product_image' ) && method_exists( 'wp_easycart_product_image', 'shown_choices' ) ? array_flip( wp_easycart_product_image::shown_choices( $product ) ) : null;
				$first = true;
				foreach ( (array) $sets as $set ) {
					if ( null !== $shown && 0 !== (int) $set->optionitem_id && ! isset( $shown[ (int) $set->optionitem_id ] ) ) {
						continue;
					}
					$got   = self::refs_of( $set, 'set', (int) $set->optionitemimage_id, $first );
					$refs  = array_merge( $refs, $got );
					$first = $first && ! $got; /* a set with no photos leaves the main photo to the next */
				}
			}
			if ( ! $refs ) {
				$refs = self::refs_of( $product, 'product', (int) $product_id, true );
			}
			$now     = current_time( 'mysql', true );
			$written = 0;
			$frame   = 0;
			$one     = self::one_frame();
			foreach ( $refs as $ref ) {
				$photo = self::measure( $ref );
				/* the main photo fills the product page's box and sets its frame; every other photo, each choice's too, shows in it ( too_small ) */
				if ( ! empty( $ref['is_main'] ) && empty( $photo['missing'] ) && (int) $photo['width'] > 0 && (int) $photo['height'] > 0 ) {
					$frame = (int) $photo['height'] / (int) $photo['width'];
				}
				$ref['leads']    = ! $one || ! empty( $ref['is_main'] );
				$ref['lead']     = $frame;
				$row             = array_merge(
					array(
						'product_id' => (int) $product_id,
						'owner'      => $ref['owner'],
						'owner_id'   => $ref['owner_id'],
						'field'      => $ref['field'],
						'position'   => $ref['position'],
						'is_main'    => $ref['is_main'] ? 1 : 0,
						'value'      => substr( $ref['value'], 0, 1000 ),
						'checked_at' => $now,
					),
					$photo
				);
				$row['problems'] = implode( ',', self::problems( $ref, $photo ) );
				$row['needs']    = self::needs( $row['problems'] ) ? 1 : 0;
				if ( $wpdb->insert( self::TABLE, $row ) ) {
					++$written;
				}
			}
			if ( $context ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::TABLE . ' WHERE product_id = %d', (int) $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
				self::finish_rows( $rows, self::state()['store'] );
				$new = array_values( array_diff( array_unique( wp_list_pluck( (array) $rows, 'photo_key' ) ), (array) $before ) );
				if ( $new && $announce ) {
					/**
					 * A product checked again has photos it didn't have at its last check ( a product saved with new photos; never in a
					 * whole scan ). WP EasyCart PRO's Frame on upload listens.
					 *
					 * @since 6.0.8
					 *
					 * @param int      $product_id Product.
					 * @param string[] $new        The new photos' keys.
					 */
					do_action( 'wp_easycart_product_photos_added', (int) $product_id, $new );
				}
			}
			return $written;
		}

		/**
		 * A row's photo references: its gallery's entries ( image1 to image5 tokens point at those columns ), else every filled picture
		 * column. Videos are left out ( their poster is not the product's photo ).
		 *
		 * @param object $row      ec_product or ec_optionitemimage row.
		 * @param string $owner    product | set.
		 * @param int    $owner_id Its id.
		 * @param bool   $main     Whether its first photo is the product's main photo.
		 * @return array[] owner, owner_id, field, position, is_main, value.
		 */
		public static function refs_of( $row, $owner, $owner_id, $main ) {
			$refs     = array();
			$position = 0;
			$tokens   = class_exists( 'wp_easycart_product_image' ) ? wp_easycart_product_image::tokens( $row ) : array();
			if ( $tokens ) {
				foreach ( $tokens as $token ) {
					if ( preg_match( '/^(video|youtube|vimeo):/', $token ) ) {
						continue;
					}
					if ( preg_match( '/^image([1-5])$/', $token, $match ) ) {
						$value = isset( $row->{ 'image' . $match[1] } ) ? trim( (string) $row->{ 'image' . $match[1] } ) : '';
						if ( '' === $value ) {
							continue;
						}
						$refs[] = array(
							'owner'    => $owner,
							'owner_id' => (int) $owner_id,
							'field'    => 'image' . $match[1],
							'position' => $position,
							'is_main'  => $main && 0 === $position,
							'value'    => $value,
							'slot'     => (int) $match[1],
						);
					} else {
						$refs[] = array(
							'owner'    => $owner,
							'owner_id' => (int) $owner_id,
							'field'    => 'gallery',
							'position' => $position,
							'is_main'  => $main && 0 === $position,
							'value'    => $token,
							'slot'     => 0,
						);
					}
					++$position;
				}
				return $refs;
			}
			for ( $slot = 1; $slot <= 5; $slot++ ) {
				$value = isset( $row->{ 'image' . $slot } ) ? trim( (string) $row->{ 'image' . $slot } ) : '';
				if ( '' === $value ) {
					continue;
				}
				$refs[] = array(
					'owner'    => $owner,
					'owner_id' => (int) $owner_id,
					'field'    => 'image' . $slot,
					'position' => $position,
					'is_main'  => $main && 0 === $position,
					'value'    => $value,
					'slot'     => $slot,
				);
				++$position;
			}
			return $refs;
		}

		/**
		 * Where a reference's photo is and what it is: photo_key, attachment_id, source ( media | folder | address ), url, width,
		 * height, bytes, mime, copies, alt, edge, edge_even, fill, hash ( kept per photo for the request ).
		 *
		 * @param array $ref A reference from refs_of().
		 * @return array
		 */
		public static function measure( $ref ) {
			$where = self::locate( $ref );
			$key   = $where['photo_key'];
			if ( isset( self::$seen[ $key ] ) ) {
				return self::$seen[ $key ];
			}
			$photo = array_merge(
				$where,
				array(
					'width'     => 0,
					'height'    => 0,
					'bytes'     => 0,
					'mime'      => '',
					'copies'    => 0,
					'alt'       => 0,
					'edge'      => '',
					'edge_even' => 0,
					'fill'      => -1,
					'hash'      => '',
					'sharp'     => -1,
					'missing'   => 0,
				)
			);
			$file  = '';
			if ( 'media' === $where['source'] ) {
				$id   = (int) $where['attachment_id'];
				$meta = wp_get_attachment_metadata( $id );
				$path = (string) get_attached_file( $id );
				if ( ! get_post( $id ) || ! is_array( $meta ) ) {
					$photo['missing'] = 1;
				} else {
					$photo['width']  = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
					$photo['height'] = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
					$photo['bytes']  = isset( $meta['filesize'] ) ? (int) $meta['filesize'] : ( is_file( $path ) ? (int) filesize( $path ) : 0 );
					$photo['mime']   = (string) get_post_mime_type( $id );
					$photo['copies'] = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? count( $meta['sizes'] ) : 0;
					$photo['alt']    = '' !== trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ? 1 : 0;
					if ( '' !== $path && ! is_file( $path ) && self::local_url( (string) wp_get_attachment_url( $id ) ) ) {
						$photo['missing'] = 1;
					}
					$small = class_exists( 'wp_easycart_product_photos' ) ? wp_easycart_product_photos::choose( $id, 400 ) : null;
					$file  = ( $small && '' !== $path ) ? trailingslashit( dirname( $path ) ) . basename( (string) preg_replace( '/[?#].*$/', '', $small['url'] ) ) : $path;
				}
			} elseif ( 'folder' === $where['source'] ) {
				$path = $where['path'];
				if ( ! is_file( $path ) ) {
					$photo['missing'] = 1;
				} else {
					$info            = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that is not a photo answers false.
					$photo['width']  = is_array( $info ) ? (int) $info[0] : 0;
					$photo['height'] = is_array( $info ) ? (int) $info[1] : 0;
					$photo['mime']   = is_array( $info ) && isset( $info['mime'] ) ? (string) $info['mime'] : '';
					$photo['bytes']  = (int) filesize( $path );
					$file            = ( $photo['width'] * $photo['height'] <= 16000000 ) ? $path : '';
				}
			} elseif ( 'address' === $where['source'] && self::$remote < self::MAX_REMOTE ) {
				++self::$remote;
				$head = wp_remote_head(
					$where['url'],
					array(
						'timeout'     => 4,
						'redirection' => 3,
					)
				);
				$code = is_wp_error( $head ) ? 0 : (int) wp_remote_retrieve_response_code( $head );
				if ( 404 === $code || 410 === $code ) {
					$photo['missing'] = 1;
				}
				$photo['bytes'] = is_wp_error( $head ) ? 0 : (int) wp_remote_retrieve_header( $head, 'content-length' );
			}
			if ( '' !== $file && ! $photo['missing'] ) {
				$photo = array_merge( $photo, self::look( $file ) );
			}
			unset( $photo['path'] );
			self::$seen[ $key ] = $photo;
			return $photo;
		}

		/**
		 * Where a reference points: photo_key, attachment_id, source, url, path ( a folder file ).
		 *
		 * @param array $ref Reference.
		 * @return array
		 */
		public static function locate( $ref ) {
			$value = trim( (string) $ref['value'] );
			if ( 'gallery' === $ref['field'] && ctype_digit( $value ) ) {
				return array(
					'photo_key'     => md5( 'a:' . (int) $value ),
					'attachment_id' => (int) $value,
					'source'        => 'media',
					'url'           => (string) wp_get_attachment_url( (int) $value ),
					'path'          => '',
				);
			}
			if ( 0 === strpos( $value, 'image:' ) ) {
				$value = trim( substr( $value, 6 ) );
			}
			if ( ! preg_match( '#^(https?:)?//#i', $value ) ) {
				/* a file name in wp-easycart-data/products/picsN */
				$slot = isset( $ref['slot'] ) && $ref['slot'] ? (int) $ref['slot'] : 1;
				$name = basename( str_replace( '\\', '/', $value ) );
				$path = defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ? EC_PLUGIN_DATA_DIRECTORY . '/products/pics' . $slot . '/' . $name : '';
				return array(
					'photo_key'     => md5( 'f:' . $path ),
					'attachment_id' => 0,
					'source'        => 'folder',
					'url'           => class_exists( 'wp_easycart_product_image' ) ? wp_easycart_product_image::slot_url( $name, $slot ) : '',
					'path'          => $path,
				);
			}
			$url = class_exists( 'wp_easycart_product_image' ) ? wp_easycart_product_image::absolute( $value ) : $value;
			if ( preg_match( '~/wp-easycart-data/products/pics([1-5])/([^/?#]+)~', $url, $match ) && defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ) {
				$path = EC_PLUGIN_DATA_DIRECTORY . '/products/pics' . $match[1] . '/' . rawurldecode( $match[2] );
				return array(
					'photo_key'     => md5( 'f:' . $path ),
					'attachment_id' => 0,
					'source'        => 'folder',
					'url'           => $url,
					'path'          => $path,
				);
			}
			$id = class_exists( 'wp_easycart_product_photos' ) ? wp_easycart_product_photos::attachment_id( $url ) : 0;
			if ( $id ) {
				return array(
					'photo_key'     => md5( 'a:' . $id ),
					'attachment_id' => $id,
					'source'        => 'media',
					'url'           => $url,
					'path'          => '',
				);
			}
			return array(
				'photo_key'     => md5( 'u:' . preg_replace( '#^https?:#i', '', $url ) ),
				'attachment_id' => 0,
				'source'        => 'address',
				'url'           => $url,
				'path'          => '',
			);
		}

		/**
		 * Whether an address is on this site ( not an offload plugin's other host ).
		 *
		 * @param string $url Address.
		 * @return bool
		 */
		private static function local_url( $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			return '' === $host || preg_replace( '/^www\./', '', $host ) === preg_replace( '/^www\./', '', $home );
		}

		/**
		 * Read a photo's pixels from a small copy ( GD ): the colour of its edges and whether they are even, how much of the frame the
		 * product fills ( the box around everything that is not the edge colour ), how sharp it is ( sharpness() ),
		 * and a hash for duplicates.
		 *
		 * @param string $file A file of the photo, best a small copy.
		 * @return array edge, edge_even, fill ( -1 when the edges are not even ), hash, sharp; empty when the file can't be read.
		 */
		public static function look( $file ) {
			if ( ! function_exists( 'imagecreatefromstring' ) || ! is_file( $file ) || filesize( $file ) > 20 * MB_IN_BYTES ) {
				return array();
			}
			$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
			$im   = false === $data ? false : @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file GD can't read answers false.
			unset( $data );
			if ( ! $im ) {
				return array();
			}
			$w     = imagesx( $im );
			$h     = imagesy( $im );
			$scale = min( 1, 160 / max( 1, max( $w, $h ) ) );
			$sw    = max( 1, (int) round( $w * $scale ) );
			$sh    = max( 1, (int) round( $h * $scale ) );
			$small = imagecreatetruecolor( $sw, $sh );
			imagefill( $small, 0, 0, imagecolorallocate( $small, 255, 255, 255 ) ); /* transparent areas read as white, as a page shows them */
			imagecopyresampled( $small, $im, 0, 0, 0, 0, $sw, $sh, $w, $h );
			$hash  = self::dhash( $im, $w, $h );
			$sharp = self::sharpness( $im, $w, $h );
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $im );
			}
			/* the edge: every pixel around the border */
			$border = array();
			for ( $x = 0; $x < $sw; $x++ ) {
				$border[] = imagecolorat( $small, $x, 0 );
				$border[] = imagecolorat( $small, $x, $sh - 1 );
			}
			for ( $y = 1; $y < $sh - 1; $y++ ) {
				$border[] = imagecolorat( $small, 0, $y );
				$border[] = imagecolorat( $small, $sw - 1, $y );
			}
			$r = 0;
			$g = 0;
			$b = 0;
			foreach ( $border as $c ) {
				$r += ( $c >> 16 ) & 255;
				$g += ( $c >> 8 ) & 255;
				$b += $c & 255;
			}
			$n    = max( 1, count( $border ) );
			$edge = array( (int) round( $r / $n ), (int) round( $g / $n ), (int) round( $b / $n ) );
			$near = 0;
			foreach ( $border as $c ) {
				if ( self::distance( array( ( $c >> 16 ) & 255, ( $c >> 8 ) & 255, $c & 255 ), $edge ) <= 24 ) {
					++$near;
				}
			}
			$rules = self::rules();
			$even  = ( $near / $n ) >= ( isset( $rules['even'] ) ? (float) $rules['even'] : 0.9 );
			$fill  = -1;
			if ( $even ) {
				$min_x = $sw;
				$min_y = $sh;
				$max_x = -1;
				$max_y = -1;
				for ( $y = 0; $y < $sh; $y++ ) {
					for ( $x = 0; $x < $sw; $x++ ) {
						$c = imagecolorat( $small, $x, $y );
						if ( self::distance( array( ( $c >> 16 ) & 255, ( $c >> 8 ) & 255, $c & 255 ), $edge ) > 32 ) {
							$min_x = min( $min_x, $x );
							$max_x = max( $max_x, $x );
							$min_y = min( $min_y, $y );
							$max_y = max( $max_y, $y );
						}
					}
				}
				/* the share of the frame's longer side the product spans, the way shoppers judge size in a grid */
				$fill = $max_x < 0 ? 0 : (int) round( 100 * max( ( $max_x - $min_x + 1 ) / $sw, ( $max_y - $min_y + 1 ) / $sh ) );
			}
			/* the whole photo's average colour: the grey hash alone matches the same shirt in two colours */
			$one = imagecreatetruecolor( 1, 1 );
			imagecopyresampled( $one, $small, 0, 0, 0, 0, 1, 1, $sw, $sh );
			$mean = imagecolorat( $one, 0, 0 );
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $small );
				imagedestroy( $one );
			}
			return array(
				'edge'      => sprintf( '#%02x%02x%02x', $edge[0], $edge[1], $edge[2] ),
				'edge_even' => $even ? 1 : 0,
				'fill'      => $fill,
				/* a duplicate is the same picture, colours and shape: the grey hash, the average colour ( 4 bits a channel ), the shape */
				'sharp'     => $sharp,
				'hash'      => $hash . ':' . sprintf( '%x%x%x', ( ( $mean >> 16 ) & 255 ) >> 4, ( ( $mean >> 8 ) & 255 ) >> 4, ( $mean & 255 ) >> 4 ) . ':' . (int) round( 100 * $h / max( 1, $w ) ),
			);
		}

		/**
		 * How sharp a photo is, 0 to 100, whatever the product's colours: blur it a little more and see how much its edges change
		 * ( Crété-Roffet's re-blur measure: a sharp photo's edges soften a lot, a blurred or blown-up one's hardly at all ). Read
		 * from a SHARP_SIDE copy's grey, across and down; the softer of the two counts.
		 *
		 * @param resource|GdImage $im The photo.
		 * @param int              $w  Width.
		 * @param int              $h  Height.
		 * @return int -1 when the photo is too small or flat to tell.
		 */
		private static function sharpness( $im, $w, $h ) {
			$scale = min( 1, self::SHARP_SIDE / max( 1, max( $w, $h ) ) );
			$sw    = (int) round( $w * $scale );
			$sh    = (int) round( $h * $scale );
			if ( $sw < 24 || $sh < 24 ) {
				return -1;
			}
			$copy = imagecreatetruecolor( $sw, $sh );
			imagefill( $copy, 0, 0, imagecolorallocate( $copy, 255, 255, 255 ) );
			imagecopyresampled( $copy, $im, 0, 0, 0, 0, $sw, $sh, $w, $h );
			$grey = array();
			for ( $y = 0; $y < $sh; $y++ ) {
				for ( $x = 0; $x < $sw; $x++ ) {
					$grey[ $y ][ $x ] = self::grey( imagecolorat( $copy, $x, $y ) );
				}
			}
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $copy );
			}
			$worst = 1.0;
			$found = false;
			foreach ( array( 'across', 'down' ) as $way ) {
				$run   = 'across' === $way ? $sw : $sh;
				$other = 'across' === $way ? $sh : $sw;
				$edges = 0.0;
				$kept  = 0.0;
				for ( $j = 0; $j < $other; $j++ ) {
					$line = array();
					for ( $i = 0; $i < $run; $i++ ) {
						$line[] = 'across' === $way ? $grey[ $j ][ $i ] : $grey[ $i ][ $j ];
					}
					/* the line blurred by a 9-pixel average ( a running sum ) */
					$prefix = array( 0.0 );
					for ( $i = 0; $i < $run; $i++ ) {
						$prefix[] = $prefix[ $i ] + $line[ $i ];
					}
					$last = null;
					for ( $i = 0; $i < $run; $i++ ) {
						$lo   = max( 0, $i - 4 );
						$hi   = min( $run - 1, $i + 4 );
						$blur = ( $prefix[ $hi + 1 ] - $prefix[ $lo ] ) / ( $hi - $lo + 1 );
						if ( null !== $last ) {
							$step   = abs( $line[ $i ] - $line[ $i - 1 ] );
							$edges += $step;
							$kept  += max( 0, $step - abs( $blur - $last ) );
						}
						$last = $blur;
					}
				}
				if ( $edges < $run * $other * 0.5 ) {
					continue; /* nearly flat this way: nothing to tell */
				}
				$found = true;
				$worst = min( $worst, $kept / $edges );
			}
			return $found ? (int) round( 100 * $worst ) : -1;
		}

		/**
		 * A 64-bit difference hash ( 9 × 8 grey, each pixel brighter than the next ), as 16 hex digits.
		 *
		 * @param resource|GdImage $im The photo.
		 * @param int              $w  Width.
		 * @param int              $h  Height.
		 * @return string
		 */
		private static function dhash( $im, $w, $h ) {
			$tiny = imagecreatetruecolor( 9, 8 );
			imagefill( $tiny, 0, 0, imagecolorallocate( $tiny, 255, 255, 255 ) );
			imagecopyresampled( $tiny, $im, 0, 0, 0, 0, 9, 8, $w, $h );
			$bits = '';
			for ( $y = 0; $y < 8; $y++ ) {
				for ( $x = 0; $x < 8; $x++ ) {
					$bits .= self::grey( imagecolorat( $tiny, $x, $y ) ) > self::grey( imagecolorat( $tiny, $x + 1, $y ) ) ? '1' : '0';
				}
			}
			if ( PHP_VERSION_ID < 80000 ) {
				imagedestroy( $tiny );
			}
			$hex = '';
			foreach ( str_split( $bits, 4 ) as $nibble ) {
				$hex .= dechex( bindec( $nibble ) );
			}
			return $hex;
		}

		/**
		 * A pixel's grey.
		 *
		 * @param int $c Colour.
		 * @return float
		 */
		private static function grey( $c ) {
			return 0.299 * ( ( $c >> 16 ) & 255 ) + 0.587 * ( ( $c >> 8 ) & 255 ) + 0.114 * ( $c & 255 );
		}

		/**
		 * The distance between two colours.
		 *
		 * @param int[] $a RGB.
		 * @param int[] $b RGB.
		 * @return float
		 */
		private static function distance( $a, $b ) {
			return sqrt( pow( $a[0] - $b[0], 2 ) + pow( $a[1] - $b[1], 2 ) + pow( $a[2] - $b[2], 2 ) );
		}

		/**
		 * A photo's own problems ( the ones that need nothing else from the store ).
		 *
		 * @param array $ref   Reference.
		 * @param array $photo measure()'s answer.
		 * @return string[]
		 */
		public static function problems( $ref, $photo ) {
			$rules = self::rules();
			$found = array();
			if ( ! empty( $photo['missing'] ) ) {
				return array( 'missing' );
			}
			if ( 'media' === $photo['source'] && ( 'gallery' !== $ref['field'] || 0 === strpos( (string) $ref['value'], 'image:' ) ) ) {
				$value = 0 === strpos( (string) $ref['value'], 'image:' ) ? substr( (string) $ref['value'], 6 ) : (string) $ref['value'];
				if ( preg_match( '/-\d+x\d+\.[a-z0-9]+(?:[?#].*)?$/i', $value ) && class_exists( 'wp_easycart_product_photos' ) ) {
					$copies = wp_easycart_product_photos::copies( (int) $photo['attachment_id'] );
					$name   = basename( (string) preg_replace( '/[?#].*$/', '', $value ) );
					foreach ( $copies as $copy ) {
						if ( 'full' !== $copy['name'] && basename( $copy['url'] ) === $name && $copy['width'] < $photo['width'] ) {
							$found[] = 'small_copy';
							break;
						}
					}
				}
			}
			$long = max( (int) $photo['width'], (int) $photo['height'] );
			if ( ! in_array( 'small_copy', $found, true ) && self::stretched( $photo, ! empty( $ref['is_main'] ) || ! empty( $ref['leads'] ), isset( $ref['lead'] ) ? (float) $ref['lead'] : 0, $rules ) ) {
				$found[] = 'too_small';
			}
			if ( 'media' !== $photo['source'] || 'image/png' === $photo['mime'] ) {
				if ( $long > (int) $rules['too_large'] || (int) $photo['bytes'] > (int) $rules['too_large_bytes'] ) {
					$found[] = 'too_large';
				}
			} elseif ( (int) $photo['bytes'] > (int) $rules['too_large_bytes'] ) {
				$found[] = 'too_large';
			}
			if ( 'media' === $photo['source'] && 0 === (int) $photo['copies'] && (int) $photo['width'] > (int) $rules['no_copies'] ) {
				$found[] = 'no_copies';
			}
			if ( 'folder' === $photo['source'] || 'address' === $photo['source'] ) {
				$found[] = 'outside';
			}
			if ( 'media' === $photo['source'] && empty( $photo['alt'] ) ) {
				$found[] = 'no_alt';
			}
			return $found;
		}

		/**
		 * Whether the product page stretches a photo: shows it wider than it is, so it looks blurry on every screen. The photo leading
		 * its gallery fills the page's box ( rules' too_small: its width, measured on the store ); the others show in its frame.
		 *
		 * @param array|object $photo width, height.
		 * @param bool         $leads It leads its gallery.
		 * @param float        $lead  Its gallery's leading photo's shape ( height / width ), 0 = not known.
		 * @param array|null   $rules rules().
		 * @return bool
		 */
		public static function stretched( $photo, $leads, $lead = 0, $rules = null ) {
			$photo = (array) $photo;
			$rules = null === $rules ? self::rules() : $rules;
			$box   = isset( $rules['too_small'] ) ? (int) $rules['too_small'] : 0;
			$w     = isset( $photo['width'] ) ? (int) $photo['width'] : 0;
			$h     = isset( $photo['height'] ) ? (int) $photo['height'] : 0;
			if ( $box <= 0 || $w <= 0 || $h <= 0 ) {
				return false;
			}
			if ( class_exists( 'wp_easycart_product_photo_sizes' ) ) {
				$density = wp_easycart_product_photo_sizes::density( $w, $h, $leads, $lead, $box );
			} else {
				$density = max( $w, $h ) / $box;
			}
			/* half a percent of leeway: a 535px photo in a box measured 535.8px wide is not stretched */
			return $density > 0 && $density < 0.995;
		}

		/**
		 * Whether a problems list has one that needs the store owner.
		 *
		 * @param string $problems Comma list.
		 * @return bool
		 */
		public static function needs( $problems ) {
			return (bool) array_intersect( array_filter( explode( ',', (string) $problems ) ), self::CHECKS_NEEDS );
		}

		/**
		 * After a whole scan: the store's middle values ( the shape most main photos share, how much of the frame products fill, whether
		 * the store's photos are on white ), then each row's checks against them.
		 */
		public static function finish() {
			global $wpdb;
			/* rows of products deleted without WP EasyCart's hooks ( a direct SQL delete, an old importer ) never count */
			$wpdb->query( 'DELETE p FROM ' . self::TABLE . ' p LEFT JOIN ec_product e ON e.product_id = p.product_id WHERE e.product_id IS NULL' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
			$rows           = $wpdb->get_results( 'SELECT * FROM ' . self::TABLE ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
			$store          = self::store_values( $rows );
			$state          = self::state();
			$state['store'] = $store;
			self::save_state( $state );
			self::finish_rows( $rows, $store );
		}

		/**
		 * The store's middle values from its main photos.
		 *
		 * @param object[] $rows Registry rows.
		 * @return array ratio ( height / width, one of the photo frame's shapes ), css, fill ( median, -1 unknown ), white ( share of
		 *               even-edged main photos on white ), sharp ( median sharpness of every photo ), main ( main photos measured ),
		 *               shapes ( css => count ).
		 */
		public static function store_values( $rows ) {
			$rules  = self::rules();
			$ratios = array();
			$fills  = array();
			$sharps = array();
			$even   = 0;
			$white  = 0;
			$shapes = array();
			foreach ( (array) $rows as $row ) {
				if ( empty( $row->is_main ) || (int) $row->width < 1 || (int) $row->height < 1 ) {
					continue;
				}
				$ratio          = (int) $row->height / (int) $row->width;
				$ratios[]       = $ratio;
				$css            = class_exists( 'WP_EasyCart_Photo_Frame' ) ? WP_EasyCart_Photo_Frame::css( $ratio ) : '1';
				$shapes[ $css ] = isset( $shapes[ $css ] ) ? $shapes[ $css ] + 1 : 1;
				if ( (int) $row->fill >= 0 && ! empty( $row->edge_even ) ) {
					$fills[] = (int) $row->fill;
				}
				if ( isset( $row->sharp ) && (int) $row->sharp >= 0 ) {
					$sharps[] = (int) $row->sharp;
				}
				if ( ! empty( $row->edge_even ) ) {
					++$even;
					if ( self::distance( self::rgb( $row->edge ), array( 255, 255, 255 ) ) <= (float) $rules['white'] ) {
						++$white;
					}
				}
			}
			arsort( $shapes );
			$median = self::median( $ratios );
			$css    = $median > 0 && class_exists( 'WP_EasyCart_Photo_Frame' ) ? WP_EasyCart_Photo_Frame::css( $median ) : '1';
			$values = array(
				'ratio'  => $median > 0 && class_exists( 'WP_EasyCart_Photo_Frame' ) ? WP_EasyCart_Photo_Frame::SHAPES[ $css ] : 1.0,
				'css'    => (string) $css,
				'fill'   => $fills ? (int) round( self::median( $fills ) ) : -1,
				'white'  => $even ? round( $white / $even, 2 ) : 0,
				'sharp'  => $sharps ? (int) round( self::median( $sharps ) ) : -1,
				'main'   => count( $ratios ),
				'shapes' => $shapes,
			);
			/**
			 * The store's middle values the photo checks compare each photo with.
			 *
			 * @since 6.0.8
			 *
			 * @param array    $values ratio, css, fill, white, sharp, main, shapes.
			 * @param object[] $rows   The registry rows they come from.
			 */
			return (array) apply_filters( 'wp_easycart_product_photo_store', $values, $rows );
		}

		/**
		 * Each row's checks against the store's values: odd_shape ( a main photo ), gallery_shape ( another photo of the product in
		 * another shape than its main photo, whose frame the product page shows it in ), small_in_frame, blurry, off_background, duplicate.
		 *
		 * @param object[] $rows  Registry rows ( the whole table for duplicates; one product's after a single scan ).
		 * @param array    $store store_values().
		 */
		private static function finish_rows( $rows, $store ) {
			global $wpdb;
			$rules  = self::rules();
			$hashes = array();
			if ( count( (array) $rows ) > 0 && ! empty( $rows[0] ) ) {
				/* duplicates are looked for across the whole store, also after a single product's scan */
				$all = $wpdb->get_results( 'SELECT photo_key, hash FROM ' . self::TABLE . " WHERE hash <> ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
				foreach ( (array) $all as $one ) {
					$hashes[ $one->hash ][ $one->photo_key ] = true;
				}
			}
			/* the cards' frame when the store chose one ( PR 3 ), else the store's middle shape */
			$frame = class_exists( 'wp_easycart_product_photo_display' ) && wp_easycart_product_photo_display::frame() ? wp_easycart_product_photo_display::target_ratio() : ( isset( $store['ratio'] ) ? (float) $store['ratio'] : 0 );
			/* the product page's frame: its main photo's shape, which every other photo of the product shows in ( each choice's too ) */
			$one   = self::one_frame();
			$pages = array();
			foreach ( (array) $rows as $row ) {
				if ( ! empty( $row->is_main ) && empty( $row->missing ) && (int) $row->width > 0 && (int) $row->height > 0 ) {
					$pages[ (int) $row->product_id ] = (int) $row->height / (int) $row->width;
				}
			}
			$page_leeway = log( 1 + ( isset( $rules['page_leeway'] ) ? (float) $rules['page_leeway'] : self::PAGE_LEEWAY ) );
			foreach ( (array) $rows as $row ) {
				/* mixed_shapes ( 6.0.8 before gallery_shape ) is no longer looked for */
				$list = array_diff( array_filter( explode( ',', (string) $row->problems ) ), array( 'too_small', 'odd_shape', 'gallery_shape', 'small_in_frame', 'blurry', 'off_background', 'duplicate', 'mixed_shapes' ) );
				$page = $one && isset( $pages[ (int) $row->product_id ] ) ? $pages[ (int) $row->product_id ] : 0;
				if ( ! in_array( 'missing', $list, true ) ) {
					/* against the product page's box as measured now ( a new measurement checks every row again ) */
					if ( ! in_array( 'small_copy', $list, true ) && self::stretched( $row, ! $one || ! empty( $row->is_main ), $page, $rules ) ) {
						$list[] = 'too_small';
					}
					/* shown in the main photo's frame: another shape gets bars beside it or above and below it */
					if ( empty( $row->is_main ) && $page > 0 && (int) $row->width > 0 && (int) $row->height > 0 && abs( log( ( (int) $row->height / (int) $row->width ) / $page ) ) > $page_leeway ) {
						$list[] = 'gallery_shape';
					}
					if ( ! empty( $row->is_main ) && $frame > 0 && (int) $row->width > 0 && (int) $row->height > 0 ) {
						if ( abs( log( ( (int) $row->height / (int) $row->width ) / $frame ) ) > log( 1 + (float) $rules['leeway'] ) ) {
							$list[] = 'odd_shape';
						}
					}
					if ( (int) $row->fill >= 0 && ! empty( $row->edge_even ) && isset( $store['fill'] ) && (int) $store['fill'] >= (int) $rules['fill_store'] && (int) $row->fill < (int) $rules['fill_small'] ) {
						$list[] = 'small_in_frame';
					}
					if ( isset( $row->sharp, $store['sharp'] ) && (int) $row->sharp >= 0 && (int) $store['sharp'] >= 0 && (int) $row->sharp < (int) $rules['sharp_min'] && (int) $row->sharp <= (int) $store['sharp'] - (int) $rules['sharp_gap'] ) {
						$list[] = 'blurry';
					}
					if ( ! empty( $row->is_main ) && ! empty( $row->edge_even ) && isset( $store['white'] ) && (float) $store['white'] >= (float) $rules['white_share'] && self::distance( self::rgb( $row->edge ), array( 255, 255, 255 ) ) > (float) $rules['white'] ) {
						$list[] = 'off_background';
					}
					if ( '' !== (string) $row->hash && 0 !== strpos( (string) $row->hash, self::BLANK_HASH ) && isset( $hashes[ $row->hash ] ) && count( $hashes[ $row->hash ] ) > 1 ) {
						$list[] = 'duplicate';
					}
				}
				$problems = implode( ',', array_values( array_unique( $list ) ) );
				if ( $problems !== (string) $row->problems ) {
					$wpdb->update(
						self::TABLE,
						array(
							'problems' => $problems,
							'needs'    => self::needs( $problems ) ? 1 : 0,
						),
						array( 'photo_id' => (int) $row->photo_id )
					);
				}
			}
		}

		/**
		 * Whether a photo sits on white: even edges near white ( rules' white ).
		 *
		 * @param array|object $row edge_even, edge ( hex ).
		 * @return bool
		 */
		public static function on_white( $row ) {
			$row = (object) $row;
			if ( empty( $row->edge_even ) || ! isset( $row->edge ) || 6 !== strlen( ltrim( (string) $row->edge, '#' ) ) ) {
				return false;
			}
			$rules = self::rules();
			return self::distance( self::rgb( $row->edge ), array( 255, 255, 255 ) ) <= (float) $rules['white'];
		}

		/**
		 * Whether the product page keeps one photo frame, its main photo's shape, and shows every other photo in it ( ec-store.js
		 * wpeasycart_photo_frame(); filter wp_easycart_product_page_one_frame: off, each photo shows in its own shape ).
		 *
		 * @return bool
		 */
		public static function one_frame() {
			return (bool) apply_filters( 'wp_easycart_product_page_one_frame', true );
		}

		/**
		 * A product page's frame as the registry has it: its main photo's shape ( height / width; 0 = not known, or the page keeps
		 * no one frame ).
		 *
		 * @param int $product_id Product.
		 * @return float
		 */
		public static function page_frame( $product_id ) {
			global $wpdb;
			if ( ! self::ready() || ! self::one_frame() ) {
				return 0;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT width, height FROM ' . self::TABLE . ' WHERE product_id = %d AND is_main = 1 AND missing = 0 AND width > 0 AND height > 0 LIMIT 1', (int) $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
			return $row ? (int) $row->height / (int) $row->width : 0;
		}

		/**
		 * Every row checked again against the product page's box ( after it was measured again ): too_small and the store's other
		 * checks, from what the registry keeps ( no photo is read ).
		 */
		public static function recheck_sizes() {
			global $wpdb;
			if ( ! self::ready() ) {
				return;
			}
			$rows  = $wpdb->get_results( 'SELECT * FROM ' . self::TABLE ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
			$state = self::state();
			self::finish_rows( (array) $rows, isset( $state['store'] ) ? (array) $state['store'] : array() );
		}

		/**
		 * A colour from #rrggbb.
		 *
		 * @param string $hex Hex.
		 * @return int[]
		 */
		private static function rgb( $hex ) {
			$hex = ltrim( (string) $hex, '#' );
			if ( 6 !== strlen( $hex ) ) {
				return array( 255, 255, 255 );
			}
			return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		}

		/**
		 * The median of a list.
		 *
		 * @param float[] $numbers Numbers.
		 * @return float 0 for none.
		 */
		private static function median( $numbers ) {
			if ( ! $numbers ) {
				return 0;
			}
			sort( $numbers );
			$middle = (int) floor( count( $numbers ) / 2 );
			return ( count( $numbers ) % 2 ) ? (float) $numbers[ $middle ] : ( $numbers[ $middle - 1 ] + $numbers[ $middle ] ) / 2;
		}

		/**
		 * The tab's numbers: photos, products, needs ( photos that need the store owner ), products_needing, saved ( bytes a web copy
		 * would save, roughly ), per problem ( photos ), and the products with no photo. Only one product's photos when one is given
		 * ( Diagnostics' product filter; no_photo is then 0 ).
		 *
		 * @param int $product_id A product ( 0 = every one ).
		 * @return array
		 */
		public static function summary( $product_id = 0 ) {
			global $wpdb;
			$out = array(
				'photos'           => 0,
				'products'         => 0,
				'needs'            => 0,
				'products_needing' => 0,
				'saved'            => 0,
				'no_photo'         => 0,
				'counts'           => array_fill_keys( self::CHECKS, 0 ),
			);
			if ( ! self::ready() ) {
				return $out;
			}
			$table                   = self::TABLE;
			$only                    = self::only_sql( $product_id );
			$out['photos']           = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT photo_key) FROM {$table} WHERE 1 = 1{$only}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
			$out['products']         = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT product_id) FROM {$table} WHERE 1 = 1{$only}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
			$out['needs']            = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT photo_key) FROM {$table} WHERE needs = 1{$only}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
			$out['products_needing'] = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT product_id) FROM {$table} WHERE needs = 1{$only}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
			foreach ( self::CHECKS as $code ) {
				$out['counts'][ $code ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT photo_key) FROM {$table} WHERE FIND_IN_SET( %s, problems ){$only}", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
			}
			$large = $wpdb->get_results( "SELECT photo_key, MAX(bytes) AS bytes, MAX(width) AS width, MAX(height) AS height FROM {$table} WHERE FIND_IN_SET( 'too_large', problems ){$only} GROUP BY photo_key" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
			foreach ( (array) $large as $one ) {
				$long          = max( 1, (int) $one->width, (int) $one->height );
				$share         = $long > 2560 ? pow( 2560 / $long, 2 ) : 0.6;
				$out['saved'] += (int) round( (int) $one->bytes * ( 1 - $share ) );
			}
			$out['no_photo'] = $product_id > 0 ? 0 : (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1 AND product_id NOT IN ( SELECT product_id FROM {$table} )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
			return $out;
		}

		/**
		 * " AND product_id = N" for one product's rows, '' for every product.
		 *
		 * @param int $product_id A product ( 0 = every one ).
		 * @return string
		 */
		private static function only_sql( $product_id ) {
			return (int) $product_id > 0 ? ' AND product_id = ' . (int) $product_id : '';
		}

		/**
		 * The photos with a problem, one row a photo: photo_key, the first row's fields, products ( how many show it ), product_id and
		 * title of the first.
		 *
		 * @param string $code       Problem.
		 * @param int    $limit      Rows.
		 * @param int    $offset     Offset.
		 * @param int    $product_id Only this product's photos ( 0 = every product's ).
		 * @return object[]
		 */
		public static function photos_with( $code, $limit = 5, $offset = 0, $product_id = 0 ) {
			global $wpdb;
			if ( ! self::ready() || ! in_array( $code, self::CHECKS, true ) ) {
				return array();
			}
			$table = self::TABLE;
			$only  = self::only_sql( $product_id );
			/* grouped first ( only aggregates, so ONLY_FULL_GROUP_BY is happy ), then each photo's first row and its product's title */
			$groups = (array) $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer.
					"SELECT photo_key, COUNT(DISTINCT product_id) AS products, MIN(photo_id) AS photo_id, MIN(product_id) AS first_product FROM {$table} WHERE FIND_IN_SET( %s, problems ){$only} GROUP BY photo_key ORDER BY MIN(product_id), MIN(owner), MIN(owner_id), MIN(position), photo_key LIMIT %d OFFSET %d",
					$code,
					(int) $limit,
					(int) $offset
				)
			);
			if ( ! $groups ) {
				return array();
			}
			$ids = array_map( 'intval', wp_list_pluck( $groups, 'photo_id' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, the ids are integers.
			$rows = $wpdb->get_results( "SELECT p.*, e.title, e.model_number FROM {$table} p LEFT JOIN ec_product e ON e.product_id = p.product_id WHERE p.photo_id IN ( " . implode( ',', $ids ) . ' )', OBJECT_K );
			$out  = array();
			foreach ( $groups as $group ) {
				if ( isset( $rows[ (int) $group->photo_id ] ) ) {
					$row                = $rows[ (int) $group->photo_id ];
					$row->products      = (int) $group->products;
					$row->first_product = (int) $group->first_product;
					$out[]              = $row;
				}
			}
			return $out;
		}

		/**
		 * How many photos have a problem ( the tab's "Show N more" ).
		 *
		 * @param string   $code       Problem.
		 * @param int      $product_id Only this product's photos ( 0 = every product's ).
		 * @param string[] $except     Photo keys left out of the count ( 6.0.9: those a Fix all already tried ).
		 * @return int
		 */
		public static function count_with( $code, $product_id = 0, $except = array() ) {
			global $wpdb;
			if ( ! self::ready() || ! in_array( $code, self::CHECKS, true ) ) {
				return 0;
			}
			$keys = self::key_list( $except );
			$not  = '' !== $keys ? ' AND photo_key NOT IN ( ' . $keys . ' )' : '';
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT photo_key) FROM ' . self::TABLE . ' WHERE FIND_IN_SET( %s, problems )' . self::only_sql( $product_id ) . $not, $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer, key_list() quoted photo keys ( 32 hex ).
		}

		/**
		 * Which of these photos still have a problem ( 6.0.9: Fix all hands them back, so its next batch goes on after them ).
		 *
		 * @param string   $code       Problem.
		 * @param string[] $keys       Photo keys.
		 * @param int      $product_id Only this product's photos ( 0 = every product's ).
		 * @return string[]
		 */
		public static function keys_with( $code, $keys, $product_id = 0 ) {
			global $wpdb;
			$list = self::key_list( $keys );
			if ( '' === $list || ! self::ready() || ! in_array( $code, self::CHECKS, true ) ) {
				return array();
			}
			return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT photo_key FROM ' . self::TABLE . ' WHERE FIND_IN_SET( %s, problems )' . self::only_sql( $product_id ) . ' AND photo_key IN ( ' . $list . ' )', $code ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, only_sql() an integer, key_list() quoted photo keys ( 32 hex ).
		}

		/**
		 * Photo keys quoted for an IN list ( anything that is not a photo key is left out ).
		 *
		 * @param string[] $keys Keys.
		 * @return string '' for none.
		 */
		private static function key_list( $keys ) {
			$keys = array_unique( array_filter( array_map( 'strval', (array) $keys ), array( __CLASS__, 'is_photo_key' ) ) );
			return $keys ? "'" . implode( "','", $keys ) . "'" : '';
		}

		/**
		 * Whether a value is a photo key ( an md5: 32 lower-case hex ).
		 *
		 * @param string $key Value.
		 * @return bool
		 */
		public static function is_photo_key( $key ) {
			return 1 === preg_match( '/^[a-f0-9]{32}$/', (string) $key );
		}

		/**
		 * Products with photos in the registry whose name or SKU has the words typed ( Diagnostics' product filter ), the ones with
		 * photos that need the store owner first.
		 *
		 * @param string $q     What was typed ( '' = the products with the most photos that need the store owner ).
		 * @param int    $limit Products.
		 * @return object[] product_id, title, model_number, photos, needs.
		 */
		public static function find_products( $q, $limit = 8 ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return array();
			}
			$table = self::TABLE;
			$where = '';
			$q     = trim( (string) $q );
			if ( '' !== $q ) {
				$like  = '%' . $wpdb->esc_like( $q ) . '%';
				$where = ctype_digit( $q ) ? $wpdb->prepare( ' AND ( e.product_id = %d OR e.title LIKE %s OR e.model_number LIKE %s )', (int) $q, $like, $like ) : $wpdb->prepare( ' AND ( e.title LIKE %s OR e.model_number LIKE %s )', $like, $like );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant, $where prepared above.
			return (array) $wpdb->get_results( "SELECT e.product_id, e.title, e.model_number, COUNT(DISTINCT r.photo_key) AS photos, COUNT(DISTINCT CASE WHEN r.needs = 1 THEN r.photo_key END) AS needs FROM {$table} r INNER JOIN ec_product e ON e.product_id = r.product_id WHERE 1 = 1{$where} GROUP BY e.product_id, e.title, e.model_number ORDER BY needs DESC, e.title LIMIT " . max( 1, min( 25, (int) $limit ) ) );
		}

		/**
		 * A product's rows.
		 *
		 * @param int $product_id Product.
		 * @return object[]
		 */
		public static function rows_of_product( $product_id ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return array();
			}
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::TABLE . ' WHERE product_id = %d ORDER BY owner, owner_id, position', (int) $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
		}

		/**
		 * Every row of a photo ( every product showing it ).
		 *
		 * @param string $photo_key Key.
		 * @return object[]
		 */
		public static function rows_of_photo( $photo_key ) {
			global $wpdb;
			if ( ! self::ready() ) {
				return array();
			}
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::TABLE . ' WHERE photo_key = %s', (string) $photo_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
		}

		/**
		 * The products list's filter: products with a photo that needs the store owner ( or one problem ).
		 *
		 * @param string $code '' for any that needs the store owner, else a problem.
		 * @return string SQL for ec_product.
		 */
		public static function product_sql( $code = '' ) {
			if ( ! self::ready() ) {
				return '1 = 0';
			}
			if ( '' !== $code && in_array( $code, self::CHECKS, true ) ) {
				return 'ec_product.product_id IN ( SELECT product_id FROM ' . self::TABLE . " WHERE FIND_IN_SET( '" . esc_sql( $code ) . "', problems ) )";
			}
			return 'ec_product.product_id IN ( SELECT product_id FROM ' . self::TABLE . ' WHERE needs = 1 )';
		}

		/**
		 * Products with a photo that needs the store owner ( the products list's tile ).
		 *
		 * @return int
		 */
		public static function products_needing() {
			global $wpdb;
			if ( ! self::ready() || ! self::state()['done'] ) {
				return 0;
			}
			return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT product_id) FROM ' . self::TABLE . ' WHERE needs = 1' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the table name is a constant.
		}

		/**
		 * Forget this request's measurements ( tests, and after a fix ).
		 */
		public static function forget() {
			self::$seen   = array();
			self::$remote = 0;
		}
	}

endif;
