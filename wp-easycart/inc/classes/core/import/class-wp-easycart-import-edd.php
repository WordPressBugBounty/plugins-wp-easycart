<?php
/**
 * WP EasyCart — import from Easy Digital Downloads on this site ( 6.0.9, PR 5 of the importers plan; D6 ).
 *
 * Reads EDD's posts, postmeta and terms ( the same in EDD 2 and 3: only customers and orders moved to EDD 3's tables ), so it
 * works whether EDD is active or already switched off.
 *
 * - download posts with their categories ( download_category ), tags ( download_tag, as categories when asked ), featured image,
 *   price, SKU and status; every product is a download that does not ship.
 * - Price options ( variable pricing ) become a variation set whose choices carry their own price. When a file belongs to one price
 *   option ( a file's condition is that option's id ), the options become a required modifier instead, each choice adding its
 *   price and carrying its file ( WP EasyCart's variation set choices can't add a file to an order ).
 * - The file every option gets ( condition "all" ) is copied from this server ( uploads/edd ) into the store's downloads folder;
 *   the download limit comes across.
 * - Left out, named per product in the report ( D6 ): more than one file for every option, buying several options at once, bundles,
 *   license keys ( Software Licensing ), Recurring subscriptions ( the product comes in switched off ); link expiry once for the
 *   whole import ( EDD's links expired after some hours; WP EasyCart's downloads count from the purchase ).
 * - Old addresses ( downloads/<slug>, downloads/category/<path>, downloads/tag/<slug> ) are kept for the redirects.
 *
 * Customers, orders and discount codes come with the customers and orders PR.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_edd' ) && class_exists( 'wp_easycart_import_site_source' ) ) :

	/**
	 * Easy Digital Downloads source.
	 */
	class wp_easycart_import_edd extends wp_easycart_import_site_source {

		/**
		 * The answer of detect() for this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * Source id.
		 *
		 * @return string
		 */
		public function id() {
			return 'edd';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Easy Digital Downloads';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Downloads with their price options, files, categories and tags from this WordPress site.', 'wp-easycart' );
		}

		/**
		 * The report's "Before you switch over" list ( the Import page reads it through each source ).
		 *
		 * @return string[]
		 */
		public function checklist() {
			return array(
				__( 'Open a few products and check their prices, choices and download files', 'wp-easycart' ),
				__( 'Connect your payment gateway and buy a download yourself to see it in My Account', 'wp-easycart' ),
				__( 'Switch Easy Digital Downloads off when you are ready: your products and their addresses keep working', 'wp-easycart' ),
			);
		}

		/**
		 * Its main file ( switching it off makes the rewrite rules again ).
		 *
		 * @return string
		 */
		protected function plugin_file() {
			return 'easy-digital-downloads/easy-digital-downloads.php';
		}

		/**
		 * The products' post type.
		 *
		 * @return string
		 */
		protected function post_type() {
			return 'download';
		}

		/**
		 * The meta keys a batch of products needs.
		 *
		 * @return string[]
		 */
		protected function meta_keys() {
			return array( 'edd_price', '_variable_pricing', 'edd_variable_prices', '_edd_default_price_id', '_edd_price_options_mode', 'edd_download_files', '_edd_download_limit', 'edd_sku', '_edd_product_type', '_edd_bundled_products', '_thumbnail_id', '_edd_download_tax_exclusive', '_edd_sl_enabled', 'edd_recurring', 'edd_period', 'edd_times', 'edd_signup_fee', 'edd_product_notes', '_yoast_wpseo_metadesc', 'rank_math_description', '_edd_hide_purchase_link', '_edd_quantities_disabled', '_edd_das_enabled', '_edd_refundability', '_edd_refund_window' );
		}

		// ---- EDD's settings ----.

		/**
		 * EDD's settings ( option edd_settings ).
		 *
		 * @return array
		 */
		private function settings() {
			$settings = get_option( 'edd_settings', array() );
			return is_array( $settings ) ? $settings : array();
		}

		/**
		 * One of EDD's settings.
		 *
		 * @param string $key      Key.
		 * @param mixed  $fallback Value when it was never saved.
		 * @return mixed
		 */
		private function setting( $key, $fallback = '' ) {
			$settings = $this->settings();
			return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
		}

		/**
		 * EDD's address base for downloads ( EDD_SLUG, downloads by default ).
		 *
		 * @return string
		 */
		private function slug() {
			$slug = defined( 'EDD_SLUG' ) ? (string) EDD_SLUG : 'downloads'; /* EDD 3.7: only the constant changes it */
			$slug = trim( strtolower( $slug ), '/' );
			return '' !== $slug ? $slug : 'downloads';
		}

		/**
		 * The first part of every old address.
		 *
		 * @return string[]
		 */
		protected function address_bases() {
			$parts = explode( '/', $this->slug() );
			return array( $parts[0] );
		}

		/**
		 * EDD 3's orders are in its own tables ( its migrate_orders upgrade ran ), else in posts ( EDD 2 ).
		 *
		 * @return bool
		 */
		private function edd3() {
			$done = get_option( 'edd_completed_upgrades', array() );
			return is_array( $done ) && in_array( 'migrate_orders', $done, true );
		}

		/**
		 * EDD's version on this site ( '' when it was never installed ).
		 *
		 * @return string
		 */
		private function version() {
			if ( defined( 'EDD_VERSION' ) ) {
				return (string) EDD_VERSION;
			}
			return (string) get_option( 'edd_version', '' );
		}

		/**
		 * EDD is installed ( active or not ).
		 *
		 * @return bool
		 */
		private function installed() {
			return class_exists( 'Easy_Digital_Downloads' ) || ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/easy-digital-downloads/easy-digital-downloads.php' ) ) || '' !== $this->version();
		}

		// ---- What is here ----.

		/**
		 * What EDD left on this site.
		 *
		 * @param bool $fresh Ask again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			global $wpdb;
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$products = $this->product_count();
			$counts   = array(
				'products'   => $products,
				'items'      => $products,
				'categories' => $this->term_count( 'download_category' ),
				'tags'       => $this->term_count( 'download_tag' ),
				'variable'   => $products ? $this->meta_count( '_variable_pricing', array( '1' ) ) : 0,
				'files'      => $products ? $this->meta_count( 'edd_download_files' ) : 0,
				'bundles'    => $products ? $this->meta_count( '_edd_product_type', array( 'bundle' ) ) : 0,
				'licensing'  => $products ? $this->meta_count( '_edd_sl_enabled', array( '1' ) ) : 0,
				'recurring'  => $products ? $this->recurring_count() : 0,
				'reviews'    => $products ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.post_type = 'download' AND c.comment_type = 'edd_review'" ) : 0, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb.
				'customers'  => $this->customer_count(),
				'orders'     => $this->order_count(),
				'discounts'  => $this->discount_count(),
			);
			$active   = class_exists( 'Easy_Digital_Downloads' ) || function_exists( 'EDD' );
			$version  = $this->version();
			$checks   = array();
			if ( $products ) {
				$edd_currency = strtoupper( (string) $this->setting( 'currency', 'USD' ) );
				$ec_currency  = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
				if ( '' !== $edd_currency && $edd_currency !== $ec_currency ) {
					/* translators: 1: EDD's currency code, 2: the store's currency code. */
					$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'Easy Digital Downloads prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $edd_currency, $ec_currency ) );
				} else {
					/* translators: %s: currency code. */
					$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $edd_currency ) );
				}
				if ( in_array( (string) $this->setting( 'prices_include_tax', 'no' ), array( 'yes', '1' ), true ) ) {
					$checks[] = array( 'warn', __( 'Prices include tax', 'wp-easycart' ), __( 'Easy Digital Downloads prices include tax. They are copied as they are, so check how your store adds tax ( Settings › Taxes ).', 'wp-easycart' ) );
				}
				if ( $counts['files'] ) {
					/* translators: %s: number of products. */
					$checks[] = array( 'ok', __( 'Download files', 'wp-easycart' ), sprintf( _n( '%s product has files. They are copied into your store’s protected downloads folder, with their download limit.', '%s products have files. They are copied into your store’s protected downloads folder, with their download limit.', $counts['files'], 'wp-easycart' ), number_format_i18n( $counts['files'] ) ) );
				}
				if ( $counts['bundles'] ) {
					/* translators: %s: number of bundles. */
					$checks[] = array( 'warn', __( 'Bundles', 'wp-easycart' ), sprintf( _n( '%s bundle is left out: its downloads come across one by one, so you can sell them together with a bundle offer.', '%s bundles are left out: their downloads come across one by one, so you can sell them together with a bundle offer.', $counts['bundles'], 'wp-easycart' ), number_format_i18n( $counts['bundles'] ) ) );
				}
				if ( $counts['recurring'] ) {
					/* translators: %s: number of products. */
					$checks[] = array( 'warn', __( 'Subscriptions ( Recurring Payments )', 'wp-easycart' ), sprintf( _n( '%s product is sold as a subscription. It comes in switched off: set it up again as a subscription product. Live subscriptions stay with EDD and your payment account.', '%s products are sold as subscriptions. They come in switched off: set them up again as subscription products. Live subscriptions stay with EDD and your payment account.', $counts['recurring'], 'wp-easycart' ), number_format_i18n( $counts['recurring'] ) ) );
				}
				if ( $counts['licensing'] ) {
					/* translators: %s: number of products. */
					$checks[] = array( 'warn', __( 'License keys ( Software Licensing )', 'wp-easycart' ), sprintf( _n( '%s product hands out license keys. The product comes across; its keys and license settings do not.', '%s products hand out license keys. The products come across; their keys and license settings do not.', $counts['licensing'], 'wp-easycart' ), number_format_i18n( $counts['licensing'] ) ) );
				}
				if ( $counts['reviews'] ) {
					/* translators: %s: number of reviews. */
					$checks[] = array( 'info', __( 'Reviews', 'wp-easycart' ), sprintf( _n( '%s review from the EDD Reviews extension was found. Reviews come across in a later update.', '%s reviews from the EDD Reviews extension were found. Reviews come across in a later update.', $counts['reviews'], 'wp-easycart' ), number_format_i18n( $counts['reviews'] ) ) );
				}
				$before = wp_easycart_import::ready() ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = %s AND source_site = %s AND entity = 'product' AND target_id > 0", $this->id(), $this->site() ) ) : 0;
				if ( $before ) {
					/* translators: %d: number of products. */
					$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product was imported before. Choose below whether to skip it or update it.', '%d products were imported before. Choose below whether to skip them or update them.', $before, 'wp-easycart' ), $before ) );
				}
			}
			if ( $products ) {
				/* translators: %s: EDD's version. */
				$status = $active ? ( '' !== $version ? sprintf( __( 'Found on this site · Easy Digital Downloads %s', 'wp-easycart' ), $version ) : __( 'Found on this site', 'wp-easycart' ) ) : __( 'Easy Digital Downloads is switched off, but its downloads are still on this site.', 'wp-easycart' );
			} else {
				$status = __( 'No Easy Digital Downloads products on this site.', 'wp-easycart' );
			}
			$this->detected = array(
				'available' => ( $products > 0 ),
				'connected' => ( $products > 0 ),
				'active'    => $active,
				'version'   => $version,
				'edd3'      => $this->edd3(),
				'status'    => $status,
				'counts'    => $counts,
				'checks'    => $checks,
			);
			return $this->detected;
		}

		/**
		 * How many products EDD Recurring sells as subscriptions ( the product, or one of its price options ).
		 *
		 * @return int
		 */
		private function recurring_count() {
			global $wpdb;
			return (int) $wpdb->get_var( "SELECT COUNT( DISTINCT p.ID ) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type = 'download' AND p.post_status IN ( " . $this->status_sql() . " ) AND ( ( pm.meta_key = 'edd_recurring' AND pm.meta_value = 'yes' ) OR ( pm.meta_key = 'edd_variable_prices' AND pm.meta_value LIKE '%\"recurring\";s:3:\"yes\"%' ) )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb and a fixed status list.
		}

		/**
		 * How many customers EDD has ( EDD 3's table, else EDD 2's ).
		 *
		 * @return int
		 */
		private function customer_count() {
			global $wpdb;
			$table = $wpdb->prefix . 'edd_customers';
			return $this->table_exists( $table ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		}

		/**
		 * How many orders EDD has ( EDD 3's table, else EDD 2's payment posts ).
		 *
		 * @return int
		 */
		private function order_count() {
			global $wpdb;
			$table = $wpdb->prefix . 'edd_orders';
			if ( $this->edd3() && $this->table_exists( $table ) ) {
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE type = 'sale' AND status NOT IN ( 'trash' )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			}
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'edd_payment' AND post_status NOT IN ( 'trash', 'auto-draft' )" );
		}

		/**
		 * How many discount codes EDD has.
		 *
		 * @return int
		 */
		private function discount_count() {
			global $wpdb;
			$table = $wpdb->prefix . 'edd_adjustments';
			if ( $this->edd3() && $this->table_exists( $table ) ) {
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE type = 'discount'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			}
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'edd_discount' AND post_status NOT IN ( 'trash', 'auto-draft' )" );
		}

		/**
		 * The products list's start screen: one count of EDD's downloads on this site. A store that never had EDD is not offered it.
		 *
		 * @return array
		 */
		public function glance() {
			$products = $this->product_count();
			if ( $products > 0 ) {
				return array(
					'state'  => 'found',
					/* translators: %s: number of products. */
					'status' => sprintf( _n( 'Found on this site · %s download', 'Found on this site · %s downloads', $products, 'wp-easycart' ), number_format_i18n( $products ) ),
					'note'   => ( class_exists( 'Easy_Digital_Downloads' ) || function_exists( 'EDD' ) ) ? '' : __( 'Easy Digital Downloads is switched off, but its downloads are still here.', 'wp-easycart' ),
					'count'  => $products,
					'url'    => '',
					'action' => '',
				);
			}
			return array(
				'state'  => $this->installed() ? 'none' : 'off',
				'status' => __( 'On this site, with no downloads yet', 'wp-easycart' ),
				'note'   => __( 'Reads Easy Digital Downloads installed on this same WordPress site.', 'wp-easycart' ),
				'count'  => 0,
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
			$n    = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			$next = __( 'Coming in the next update', 'wp-easycart' );
			return array(
				'products'  => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: 1: number of products, 2: number of products with files. */
					'desc'      => sprintf( __( '%1$s downloads, %2$s with files, with their price options, categories and pictures', 'wp-easycart' ), number_format_i18n( $n( 'products' ) ), number_format_i18n( $n( 'files' ) ) ),
					'count'     => $n( 'products' ),
					'available' => $n( 'products' ) > 0,
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Accounts, with the downloads they bought', 'wp-easycart' ),
					'count'     => $n( 'customers' ),
					'available' => false,
					'note'      => $next,
				),
				'orders'    => array(
					'label'     => __( 'Orders', 'wp-easycart' ),
					'desc'      => __( 'Order history and refunds', 'wp-easycart' ),
					'count'     => $n( 'orders' ),
					'available' => false,
					'note'      => $next,
				),
				'coupons'   => array(
					'label'     => __( 'Discount codes', 'wp-easycart' ),
					'desc'      => __( 'Discount codes', 'wp-easycart' ),
					'count'     => $n( 'discounts' ),
					'available' => false,
					'note'      => $next,
				),
			);
		}

		/**
		 * The merchant's choices.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function fields( $detect ) {
			$c      = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$fields = array(
				'existing' => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'A product imported before, or one with the same SKU.', 'wp-easycart' ),
					'options' => array(
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
						'update' => __( 'Update them from Easy Digital Downloads', 'wp-easycart' ),
					),
					'default' => 'skip',
				),
				'drafts'   => array(
					'type'    => 'select',
					'label'   => __( 'Drafts and private downloads', 'wp-easycart' ),
					'desc'    => __( 'Published downloads come across switched on.', 'wp-easycart' ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave drafts out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				),
			);
			if ( ! empty( $c['tags'] ) ) {
				$fields['tags'] = array(
					'type'    => 'select',
					'label'   => __( 'Download tags', 'wp-easycart' ),
					'desc'    => __( 'Your store has no tags. They can become categories.', 'wp-easycart' ),
					'options' => array(
						'skip'       => __( 'Leave them out', 'wp-easycart' ),
						'categories' => __( 'Make them categories', 'wp-easycart' ),
					),
					'default' => 'skip',
				);
			}
			$fields['redirects'] = array(
				'type'    => 'toggle',
				'label'   => __( 'Send old Easy Digital Downloads addresses to the new pages', 'wp-easycart' ),
				'desc'    => __( 'Links and search results that point at your downloads and their categories keep working ( a permanent redirect ).', 'wp-easycart' ),
				'default' => '1',
			);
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
			$phases = array( 'categories' );
			if ( 'categories' === $this->field( $settings, 'tags', 'skip' ) ) {
				$phases[] = 'tags';
			}
			$phases[] = 'products';
			return $phases;
		}

		/**
		 * A phase's name.
		 *
		 * @param string $phase Phase.
		 * @return string
		 */
		public function phase_label( $phase ) {
			$labels = array(
				'categories' => __( 'Categories', 'wp-easycart' ),
				'tags'       => __( 'Tags', 'wp-easycart' ),
				'products'   => __( 'Products', 'wp-easycart' ),
			);
			return isset( $labels[ $phase ] ) ? $labels[ $phase ] : parent::phase_label( $phase );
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
			switch ( $phase ) {
				case 'categories':
					return $this->term_count( 'download_category' );
				case 'tags':
					return $this->term_count( 'download_tag' );
				case 'products':
					$total = $this->product_count( $settings );
					return $trial ? min( wp_easycart_import::TRIAL, $total ) : $total;
			}
			return 0;
		}

		/**
		 * Work on a phase.
		 *
		 * @param string $phase    Phase.
		 * @param mixed  $cursor   Cursor.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		public function run( $phase, $cursor, &$job, $deadline ) {
			switch ( $phase ) {
				case 'categories':
					return $this->run_terms( 'download_category', 'category', $this->slug() . '/category', $cursor, $job, $deadline, 'download_term_image' );
				case 'tags':
					return $this->run_terms( 'download_tag', 'tag', $this->slug() . '/tag', $cursor, $job, $deadline, 'download_term_image' );
				case 'products':
					$this->store_notices( $job );
					return $this->run_posts( $cursor, $job, $deadline );
			}
			return array(
				'cursor' => null,
				'done'   => true,
				'count'  => 0,
			);
		}

		/**
		 * Every phase is done: the redirects, the launch checklist.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			parent::finish( $job );
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_edd_imported', time(), false );
			}
		}

		/**
		 * Notes about EDD settings that don't come across, once a run ( D6 ).
		 *
		 * @param array $job Job.
		 */
		private function store_notices( &$job ) {
			$hours = (int) $this->setting( 'download_link_expiration', 24 );
			if ( $hours > 0 && $this->meta_count( 'edd_download_files' ) ) {
				$this->notice(
					$job,
					'edd-link-expiry',
					__( 'Download links', 'wp-easycart' ),
					/* translators: %d: hours. */
					sprintf( _n( 'Easy Digital Downloads made download links that stopped working %d hour after they were sent. WP EasyCart’s downloads open from the customer’s account for as long as the product allows ( its download limit, and a time limit you can set per product ).', 'Easy Digital Downloads made download links that stopped working %d hours after they were sent. WP EasyCart’s downloads open from the customer’s account for as long as the product allows ( its download limit, and a time limit you can set per product ).', $hours, 'wp-easycart' ), $hours )
				);
			}
		}

		// ---- Products ----.

		/**
		 * The product's old address.
		 *
		 * @param object $post Download post.
		 * @return string
		 */
		private function product_path( $post ) {
			return strtolower( rawurldecode( $this->slug() . '/' . (string) $post->post_name ) );
		}

		/**
		 * A download's price options, in EDD's order: list of array( id, name, amount, recurring ).
		 *
		 * @param int $id Download.
		 * @return array
		 */
		private function price_options( $id ) {
			if ( ! self::truthy( $this->m( $id, '_variable_pricing' ) ) ) {
				return array();
			}
			$prices = maybe_unserialize( $this->m( $id, 'edd_variable_prices' ) );
			if ( ! is_array( $prices ) ) {
				return array();
			}
			$out = array();
			foreach ( $prices as $key => $price ) {
				if ( ! is_array( $price ) ) {
					continue;
				}
				$name  = isset( $price['name'] ) ? trim( wp_strip_all_tags( wp_specialchars_decode( (string) $price['name'], ENT_QUOTES ) ) ) : '';
				$pid   = (string) $key; /* the array key is the price id ( a file's condition names it ); index only repeats it */
				$out[] = array(
					'id'        => $pid,
					'name'      => '' !== $name ? $name : sprintf( /* translators: %s: price option number. */ __( 'Option %s', 'wp-easycart' ), $pid ),
					'amount'    => null !== self::number( isset( $price['amount'] ) ? $price['amount'] : '' ) ? (float) $price['amount'] : 0.0,
					'recurring' => isset( $price['recurring'] ) && 'yes' === (string) $price['recurring'],
				);
			}
			return $out;
		}

		/**
		 * A download's files: list of array( name, file, condition ( 'all' or a price option id ) ).
		 *
		 * @param int $id Download.
		 * @return array
		 */
		private function files( $id ) {
			$files = maybe_unserialize( $this->m( $id, 'edd_download_files' ) );
			if ( ! is_array( $files ) ) {
				return array();
			}
			$out = array();
			foreach ( $files as $file ) {
				if ( ! is_array( $file ) || empty( $file['file'] ) ) {
					continue;
				}
				$condition = isset( $file['condition'] ) ? (string) $file['condition'] : 'all';
				$out[]     = array(
					'name'       => isset( $file['name'] ) ? (string) $file['name'] : '',
					'file'       => (string) $file['file'],
					'attachment' => isset( $file['attachment_id'] ) ? (int) $file['attachment_id'] : 0,
					'condition'  => ( '' === $condition || 'all' === $condition ) ? 'all' : $condition,
				);
			}
			return $out;
		}

		/**
		 * Import one download.
		 *
		 * @param object $post Download post.
		 * @param array  $job  Job.
		 */
		protected function import_product( $post, &$job ) {
			$id       = (int) $post->ID;
			$settings = $job['settings'];
			$label    = wp_specialchars_decode( (string) $post->post_title, ENT_QUOTES );
			$path     = $this->product_path( $post );
			$notes    = array();
			$sku      = trim( $this->m( $id, 'edd_sku' ) );
			$existing = $this->existing_product( (string) $id, $sku, $job, $notes );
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
			if ( 'bundle' === $this->m( $id, '_edd_product_type' ) ) {
				$bundled = array_filter( array_map( 'intval', (array) maybe_unserialize( $this->m( $id, '_edd_bundled_products' ) ) ) );
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'path'    => $path,
						/* translators: %d: number of downloads in the bundle. */
						'message' => sprintf( _n( 'A bundle of %d download: left out. Its download comes across on its own; sell downloads together with a bundle offer ( Offers ).', 'A bundle of %d downloads: left out. Its downloads come across one by one; sell them together with a bundle offer ( Offers ).', max( 1, count( $bundled ) ), 'wp-easycart' ), max( 1, count( $bundled ) ) ),
					)
				);
				return;
			}

			$options = $this->price_options( $id );
			$files   = $this->files( $id );
			$data    = $this->product_data( $post, $options, $job, $notes );
			if ( $existing ) {
				$data['product_id'] = $existing;
				unset( $data['post_slug'] ); /* an update never moves the product's page to another address */
			}
			$product_id = $this->save_product( $data, $notes );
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

			$this->save_files_and_options( $product_id, $id, $options, $files, (float) $data['price'], (bool) $existing, $notes );

			$thumb = (int) $this->m( $id, '_thumbnail_id' );
			if ( $thumb > 0 ) {
				$set = wp_easycart_product_writer::set_images( $product_id, array( $thumb ) );
				if ( is_wp_error( $set ) ) {
					$notes['images'] = $set->get_error_message();
				}
			}

			$category_ids = array();
			foreach ( $this->t( $id, 'download_category' ) as $term ) {
				$category_ids[] = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $term->term_id );
			}
			if ( 'categories' === $this->field( $settings, 'tags', 'skip' ) ) {
				foreach ( $this->t( $id, 'download_tag' ) as $term ) {
					$category_ids[] = wp_easycart_import::map_target( $this->id(), $job['site'], 'tag', $term->term_id );
				}
			}
			$this->save_categories( $product_id, $category_ids, (bool) $existing, $job );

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
					'hash'      => md5( (string) $post->post_modified_gmt ),
				)
			);
		}

		/**
		 * The product's columns for the writer.
		 *
		 * @param object $post    Download post.
		 * @param array  $options Its price options.
		 * @param array  $job     Job.
		 * @param array  $notes   Notes.
		 * @return array
		 */
		private function product_data( $post, $options, &$job, &$notes ) {
			$id    = (int) $post->ID;
			$price = self::number( $this->m( $id, 'edd_price' ) );
			if ( $options ) {
				$price = null;
				foreach ( $options as $option ) {
					if ( null === $price || $option['amount'] < $price ) {
						$price = $option['amount'];
					}
				}
			}
			$active = ( 'publish' === $post->post_status );
			$data   = array(
				'title'               => wp_specialchars_decode( (string) $post->post_title, ENT_QUOTES ),
				'description'         => $this->html( $post->post_content ),
				'short_description'   => $this->html( $post->post_excerpt ),
				'model_number'        => trim( $this->m( $id, 'edd_sku' ) ),
				'price'               => null === $price ? 0 : (float) $price,
				'list_price'          => 0,
				'is_shippable'        => false,
				'is_taxable'          => '1' !== $this->m( $id, '_edd_download_tax_exclusive' ),
				'activate_in_store'   => $active,
				'show_stock_quantity' => false,
				'stock_quantity'      => 0,
				'post_slug'           => (string) $post->post_name,
				'manufacturer_id'     => $this->default_manufacturer( $job ),
				'extra'               => array(
					'use_customer_reviews' => ( 'open' === $post->comment_status ) ? 1 : 0,
					'sort_position'        => (int) $post->menu_order,
				),
			);
			if ( ! $active ) {
				$notes['status'] = __( 'Not published in Easy Digital Downloads: switched off here.', 'wp-easycart' );
			}
			$seo = '' !== trim( $this->m( $id, '_yoast_wpseo_metadesc' ) ) ? $this->m( $id, '_yoast_wpseo_metadesc' ) : $this->m( $id, 'rank_math_description' );
			if ( '' !== trim( $seo ) && false === strpos( $seo, '%%' ) && false === strpos( $seo, '%excerpt%' ) ) {
				$data['seo_description'] = $seo;
			}

			/* Left out, named on the product ( D6 ). */
			$recurring = ( 'yes' === $this->m( $id, 'edd_recurring' ) );
			foreach ( $options as $option ) {
				$recurring = $recurring || $option['recurring'];
			}
			if ( $recurring ) {
				$data['activate_in_store'] = false;
				unset( $notes['status'] );
				$notes['recurring'] = __( 'Sold as a subscription with Recurring Payments: it came in switched off. Set it up again as a subscription product before switching it on. Live subscriptions stay with Easy Digital Downloads and your payment account.', 'wp-easycart' );
			}
			if ( self::truthy( $this->m( $id, '_edd_sl_enabled' ) ) ) {
				$notes['licensing'] = __( 'Hands out license keys with Software Licensing: the keys and license settings did not come across.', 'wp-easycart' );
			}
			if ( $options && self::truthy( $this->m( $id, '_edd_price_options_mode' ) ) ) {
				$notes['multi'] = __( 'Customers could buy several price options at once: here they choose one, and add the product again for another.', 'wp-easycart' );
			}
			if ( 'service' === $this->m( $id, '_edd_product_type' ) || self::truthy( $this->m( $id, '_edd_das_enabled' ) ) ) {
				$notes['service'] = __( 'A service in Easy Digital Downloads: it came in as a product with nothing to download or ship.', 'wp-easycart' );
			}
			if ( self::truthy( $this->m( $id, '_edd_hide_purchase_link' ) ) ) {
				$notes['button'] = __( 'Its purchase button was hidden in Easy Digital Downloads; here the product page shows Add to cart.', 'wp-easycart' );
			}
			if ( '' !== $this->m( $id, '_edd_refundability' ) || '' !== $this->m( $id, '_edd_refund_window' ) ) {
				$notes['refunds'] = __( 'Its own refund rules did not come across: WP EasyCart refunds an order when you choose to.', 'wp-easycart' );
			}
			if ( self::truthy( $this->m( $id, '_edd_quantities_disabled' ) ) ) {
				$data['extra']['max_purchase_quantity'] = 1; /* EDD sold one at a time */
			}
			/* Download instructions ( shown with the receipt in EDD ): the order email and the confirmation page. */
			$instructions = trim( $this->m( $id, 'edd_product_notes' ) );
			if ( '' !== $instructions ) {
				$data['extra']['order_completed_email_note'] = wp_kses_post( $this->html( $instructions ) );
				$data['extra']['order_completed_note']       = wp_kses_post( $this->html( $instructions ) );
			}
			return $data;
		}

		/**
		 * The product's files and price options ( D6 ): the file for every option is the product's download; a file for one option
		 * makes the options a modifier whose choices carry their files; otherwise the options are a variation set with their prices.
		 *
		 * @param int   $product_id EasyCart product.
		 * @param int   $id         Download.
		 * @param array $options    Its price options.
		 * @param array $files      Its files.
		 * @param float $base       The product's price.
		 * @param bool  $existing   An update.
		 * @param array $notes      Notes.
		 */
		private function save_files_and_options( $product_id, $id, $options, $files, $base, $existing, &$notes ) {
			global $wpdb;
			$prefix = 'edd-' . $id . '-';
			$all    = array();
			$by     = array();
			foreach ( $files as $file ) {
				if ( 'all' === $file['condition'] || ! $options ) {
					$all[] = $file;
				} else {
					$by[ $file['condition'] ][] = $file;
				}
			}
			$known = wp_list_pluck( $options, 'id' );
			foreach ( array_keys( $by ) as $condition ) {
				if ( ! in_array( (string) $condition, $known, true ) ) {
					unset( $by[ $condition ] ); /* a file for a price option the download no longer has */
				}
			}
			$failed = array();
			$copy   = function ( $file ) use ( $prefix, &$failed ) {
				/* EDD hands out an attachment's own file when the file is one ( process-download.php ), else the address. */
				$local  = ( $file['attachment'] > 0 && function_exists( 'get_attached_file' ) ) ? (string) get_attached_file( $file['attachment'] ) : '';
				$stored = $this->copy_download( ( '' !== $local && is_file( $local ) ) ? $local : $file['file'], $prefix, $file['name'] );
				if ( is_wp_error( $stored ) ) {
					$failed[] = ( '' !== trim( $file['name'] ) ? $file['name'] : wp_basename( (string) strtok( $file['file'], '?' ) ) ) . ' ( ' . $stored->get_error_message() . ' )';
					return '';
				}
				return (string) $stored;
			};

			$main = '';
			if ( $all ) {
				$main = $copy( $all[0] );
				if ( count( $all ) > 1 ) {
					/* translators: %d: number of files. */
					$notes['files'] = sprintf( __( 'Only the first of %d files every customer got came across: WP EasyCart gives a product one file, and a choice one more.', 'wp-easycart' ), count( $all ) );
				}
			}

			if ( $options && $by ) {
				/* Files differ by price option: the options as a modifier whose choices carry their files. */
				$choices = array();
				$extra   = 0;
				foreach ( $options as $option ) {
					$own  = isset( $by[ $option['id'] ] ) ? $by[ $option['id'] ] : array();
					$file = $own ? $copy( $own[0] ) : '';
					if ( count( $own ) > 1 ) {
						$extra += count( $own ) - 1;
					}
					$choices[] = array(
						'name'    => $option['name'],
						'price'   => $option['amount'],
						'file'    => $file,
						'replace' => ( '' === $main ),
					);
				}
				if ( '' === $main ) {
					/* No file for every option: each choice's file takes the product's file's place. */
					foreach ( $choices as $choice ) {
						if ( '' !== $choice['file'] ) {
							$main = $choice['file'];
							break;
						}
					}
				}
				$made = $this->file_choices( $product_id, __( 'Price option', 'wp-easycart' ), $base, $choices );
				if ( is_wp_error( $made ) ) {
					$notes['options'] = $made->get_error_message();
				} else {
					$notes['by_option'] = __( 'Its files differ by price option, so the price options are a choice ( a modifier ) whose choices each add their file.', 'wp-easycart' );
				}
				if ( $extra ) {
					/* translators: %d: number of files. */
					$notes['option_files'] = sprintf( _n( '%d more file of a price option did not come across: a choice adds one file.', '%d more files of price options did not come across: a choice adds one file.', $extra, 'wp-easycart' ), $extra );
				}
			} else {
				if ( $existing ) {
					foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM ec_option WHERE owner_product_id = %d AND option_type NOT IN ( 'basic-combo', 'basic-swatch' )", $product_id ) ) as $option_id ) {
						wp_easycart_product_writer::detach_modifier( $product_id, (int) $option_id );
					}
				}
				$this->save_price_set( $product_id, $options, $notes );
			}

			/* The product's limit, else EDD's store-wide one ( 0 = no limit ). */
			$limit = '' !== $this->m( $id, '_edd_download_limit' ) ? (int) $this->m( $id, '_edd_download_limit' ) : (int) $this->setting( 'file_download_limit', 0 );
			$wpdb->update(
				'ec_product',
				array(
					'is_download'                => '' !== $main ? 1 : 0,
					'download_file_name'         => $main,
					'maximum_downloads_allowed'  => '' !== $main && $limit > 0 ? $limit : 0,
					'download_timelimit_seconds' => 0,
					'is_amazon_download'         => 0,
				),
				array( 'product_id' => $product_id )
			);
			wp_easycart_product_writer::flush_cache( $product_id );
			if ( $failed ) {
				/* translators: %s: the files with why. */
				$notes['download'] = sprintf( __( 'Not copied: %s. Add the file to the product again.', 'wp-easycart' ), implode( '; ', $failed ) );
			}
		}

		/**
		 * Price options without files of their own: a variation set whose choices sell at their own price.
		 *
		 * @param int   $product_id EasyCart product.
		 * @param array $options    Price options.
		 * @param array $notes      Notes.
		 */
		private function save_price_set( $product_id, $options, &$notes ) {
			if ( ! $options ) {
				wp_easycart_product_writer::save_options( $product_id, array() );
				return;
			}
			$items = array();
			foreach ( $options as $option ) {
				$items[] = array(
					'key'  => 'edd-price-' . $option['id'],
					'name' => $option['name'],
				);
			}
			$saved = wp_easycart_product_writer::save_options(
				$product_id,
				array(
					array(
						'name'  => __( 'Price option', 'wp-easycart' ),
						'label' => __( 'Price option', 'wp-easycart' ),
						'type'  => 'basic-combo',
						'items' => $items,
					),
				)
			);
			if ( is_wp_error( $saved ) ) {
				$notes['options'] = $saved->get_error_message();
				return;
			}
			$variants = array();
			foreach ( $options as $option ) {
				$item = isset( $saved['items'][1][ 'edd-price-' . $option['id'] ] ) ? (int) $saved['items'][1][ 'edd-price-' . $option['id'] ] : 0;
				if ( $item ) {
					$variants[] = array(
						'items'    => array( 1 => $item ),
						'price'    => (float) $option['amount'],
						'enabled'  => true,
						'tracking' => false,
					);
				}
			}
			wp_easycart_product_writer::save_variants( $product_id, $variants, array( 'rollup' => false ) );
		}
	}

endif;
