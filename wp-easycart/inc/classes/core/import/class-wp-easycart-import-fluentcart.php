<?php
/**
 * WP EasyCart — import from FluentCart on this site ( 6.0.9, PR 5 of the importers plan ).
 *
 * Reads FluentCart's posts, terms and tables ( fct_product_details, fct_product_variations, fct_product_downloads, fct_product_meta,
 * fct_atts_*, fct_product_reviews ), so it works whether FluentCart is active or already switched off. Money is in cents.
 *
 * - fluent-products posts with their categories ( product-categories ) and brands ( product-brands, as manufacturers ), the gallery
 *   ( post meta fluent-products-gallery-image, its first picture the main one ) and status.
 * - A simple product's one variation is the product: price, compare-at price, cost, SKU, stock, weight and size.
 * - Variations ( one option: simple_variations; attribute groups and terms: advanced_variations ) become variation sets with a
 *   variation per FluentCart variation: its price, SKU, stock and picture ( fct_product_meta product_thumbnail, JSON or serialized ).
 * - Subscription variations become subscription products ( D9: never the live subscriptions ): interval ( quarterly as 3 months,
 *   half-yearly as 6 ), number of payments, trial days, sign-up fee. One subscription variation is the product; several, or beside
 *   one-time variations, are a product each ( "Name – Monthly" ).
 * - Files from fct_product_downloads ( local in uploads/fluent-cart; S3 files are noted ): a file for every variation is the
 *   product's download with its download limit and expiry ( months, from the purchase ); files for some variations of a product with
 *   one option make the option a modifier whose choices carry their files.
 * - Approved reviews with their rating, the verified mark and the store's reply.
 * - Left out with a note: bundles, license keys ( Pro ), pricing tables, plan upgrade paths, live subscriptions.
 * - Old addresses ( item/<slug> by default, product-categories/<path> ) are kept for the redirects.
 *
 * Customers, orders and coupons come with the customers and orders PR.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_fluentcart' ) && class_exists( 'wp_easycart_import_site_source' ) ) :

	/**
	 * FluentCart source.
	 */
	class wp_easycart_import_fluentcart extends wp_easycart_import_site_source {

		/**
		 * The answer of detect() for this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * The batch's product details rows: post id => row.
		 *
		 * @var array
		 */
		private $details = array();

		/**
		 * The batch's variations: post id => list of rows ( serial_index order ).
		 *
		 * @var array
		 */
		private $variations = array();

		/**
		 * The batch's files: post id => list of rows.
		 *
		 * @var array
		 */
		private $downloads = array();

		/**
		 * The batch's variation pictures: variation id => attachment id or address.
		 *
		 * @var array
		 */
		private $pictures = array();

		/**
		 * The batch's attribute choices: variation id => list of array( group_id, term_id ).
		 *
		 * @var array
		 */
		private $relations = array();

		/**
		 * Attribute groups and terms read in this request: group id => row, term id => row.
		 *
		 * @var array
		 */
		private $groups = array();

		/**
		 * Attribute terms.
		 *
		 * @var array
		 */
		private $att_terms = array();

		/**
		 * Products of the batch that hand out license keys: post id => true.
		 *
		 * @var array
		 */
		private $licensed = array();

		/**
		 * Variations of the batch that have upgrade paths: variation id => true.
		 *
		 * @var array
		 */
		private $upgrades = array();

		/**
		 * Source id.
		 *
		 * @return string
		 */
		public function id() {
			return 'fluentcart';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'FluentCart';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products, variations, subscriptions, files, categories, brands and reviews from this WordPress site.', 'wp-easycart' );
		}

		/**
		 * The report's "Before you switch over" list ( the Import page reads it through each source ).
		 *
		 * @return string[]
		 */
		public function checklist() {
			return array(
				__( 'Open a few products and check their prices, choices, pictures and download files', 'wp-easycart' ),
				__( 'Connect your payment gateway and place a test order', 'wp-easycart' ),
				__( 'Switch FluentCart off when you are ready: your products and their addresses keep working', 'wp-easycart' ),
			);
		}

		/**
		 * Its main file ( switching it off makes the rewrite rules again ).
		 *
		 * @return string
		 */
		protected function plugin_file() {
			return 'fluent-cart/fluent-cart.php';
		}

		/**
		 * The products' post type.
		 *
		 * @return string
		 */
		protected function post_type() {
			return 'fluent-products';
		}

		/**
		 * The meta keys a batch of products needs.
		 *
		 * @return string[]
		 */
		protected function meta_keys() {
			return array( 'fluent-products-gallery-image', '_thumbnail_id', '_yoast_wpseo_metadesc', 'rank_math_description' );
		}

		/**
		 * A FluentCart table's full name.
		 *
		 * @param string $name fct_… name.
		 * @return string
		 */
		private function table( $name ) {
			global $wpdb;
			return $wpdb->prefix . $name;
		}

		/**
		 * FluentCart's tables are on this site ( it was installed here ).
		 *
		 * @return bool
		 */
		private function tables_ready() {
			static $ready = null;
			if ( null === $ready ) {
				$ready = $this->table_exists( $this->table( 'fct_product_details' ) ) && $this->table_exists( $this->table( 'fct_product_variations' ) );
			}
			return $ready;
		}

		/**
		 * FluentCart is active.
		 *
		 * @return bool
		 */
		private function active() {
			return defined( 'FLUENTCART_VERSION' ) || function_exists( 'fluentCart' );
		}

		/**
		 * FluentCart's version on this site.
		 *
		 * @return string
		 */
		private function version() {
			return defined( 'FLUENTCART_VERSION' ) ? (string) FLUENTCART_VERSION : '';
		}

		/**
		 * FluentCart's store settings ( option fluent_cart_store_settings ).
		 *
		 * @param string $key      Key.
		 * @param string $fallback Value when it was never saved.
		 * @return string
		 */
		private function store_setting( $key, $fallback = '' ) {
			$settings = get_option( 'fluent_cart_store_settings', array() );
			$settings = is_array( $settings ) ? $settings : array();
			return ( isset( $settings[ $key ] ) && '' !== (string) $settings[ $key ] ) ? (string) $settings[ $key ] : (string) $fallback;
		}

		/**
		 * FluentCart's product address base ( item by default ).
		 *
		 * @return string
		 */
		private function slug() {
			$slug = trim( strtolower( $this->store_setting( 'product_slug', 'item' ) ), '/' );
			return '' !== $slug ? $slug : 'item';
		}

		/**
		 * The first part of every old address.
		 *
		 * @return string[]
		 */
		protected function address_bases() {
			$parts = explode( '/', $this->slug() );
			return array( $parts[0], 'product-categories' );
		}

		/**
		 * FluentCart's weight unit: kg, g, lbs or oz.
		 *
		 * @return string
		 */
		private function fct_weight_unit() {
			$unit = strtolower( $this->store_setting( 'weight_unit', 'kg' ) );
			return in_array( $unit, array( 'kg', 'g', 'lbs', 'lb', 'oz' ), true ) ? ( 'lb' === $unit ? 'lbs' : $unit ) : 'kg';
		}

		/**
		 * FluentCart's dimension unit.
		 *
		 * @return string
		 */
		private function fct_dimension_unit() {
			$unit = strtolower( $this->store_setting( 'dimension_unit', 'cm' ) );
			return in_array( $unit, array( 'cm', 'mm', 'in', 'm' ), true ) ? $unit : 'cm';
		}

		/**
		 * Money in cents as an amount.
		 *
		 * @param mixed $cents Cents.
		 * @return float
		 */
		private static function money( $cents ) {
			return round( (float) $cents / 100, 2 );
		}

		/**
		 * A JSON or serialized value as an array.
		 *
		 * @param mixed $value Stored value.
		 * @return array
		 */
		private static function decode( $value ) {
			if ( is_array( $value ) ) {
				return $value;
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return array();
			}
			$json = json_decode( $value, true );
			if ( is_array( $json ) ) {
				return $json;
			}
			$plain = maybe_unserialize( $value );
			if ( is_string( $plain ) ) {
				$json = json_decode( $plain, true );
				return is_array( $json ) ? $json : array();
			}
			return is_array( $plain ) ? $plain : array();
		}

		// ---- What is here ----.

		/**
		 * What FluentCart left on this site.
		 *
		 * @param bool $fresh Ask again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			global $wpdb;
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$products = $this->tables_ready() ? $this->product_count() : 0;
			$status   = $this->status_sql();
			$vars     = $this->table( 'fct_product_variations' );
			$details  = $this->table( 'fct_product_details' );
			$counts   = array(
				'products'      => $products,
				'items'         => $products,
				'variations'    => 0,
				'subscriptions' => 0,
				'files'         => 0,
				'categories'    => $this->term_count( 'product-categories' ),
				'brands'        => $this->term_count( 'product-brands' ),
				'reviews'       => 0,
				'bundles'       => 0,
				'licensed'      => 0,
				'live'          => 0,
				'customers'     => 0,
				'orders'        => 0,
				'coupons'       => 0,
			);
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names from $wpdb and a fixed status list.
			if ( $products ) {
				$counts['variations']    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$vars} v INNER JOIN {$wpdb->posts} p ON p.ID = v.post_id WHERE p.post_type = 'fluent-products' AND p.post_status IN ( $status ) AND v.item_status = 'active'" );
				$counts['subscriptions'] = (int) $wpdb->get_var( "SELECT COUNT( DISTINCT v.post_id ) FROM {$vars} v INNER JOIN {$wpdb->posts} p ON p.ID = v.post_id WHERE p.post_type = 'fluent-products' AND p.post_status IN ( $status ) AND v.payment_type = 'subscription'" );
				/* other_info is a JSON column on MySQL ( stored as {"key": "value"} ) and text elsewhere: read, then decode. */
				foreach ( (array) $wpdb->get_col( "SELECT d.other_info FROM {$details} d INNER JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_type = 'fluent-products' AND p.post_status IN ( $status ) AND d.other_info LIKE '%is_bundle_product%'" ) as $other ) {
					$other              = self::decode( $other );
					$counts['bundles'] += ( isset( $other['is_bundle_product'] ) && 'yes' === $other['is_bundle_product'] ) ? 1 : 0;
				}
				if ( $this->table_exists( $this->table( 'fct_product_downloads' ) ) ) {
					$counts['files'] = (int) $wpdb->get_var( "SELECT COUNT( DISTINCT d.post_id ) FROM {$this->table( 'fct_product_downloads' )} d INNER JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.post_type = 'fluent-products' AND p.post_status IN ( $status )" );
				}
				if ( $this->table_exists( $this->table( 'fct_product_meta' ) ) ) {
					$counts['licensed'] = (int) $wpdb->get_var( "SELECT COUNT( DISTINCT m.object_id ) FROM {$this->table( 'fct_product_meta' )} m INNER JOIN {$wpdb->posts} p ON p.ID = m.object_id WHERE p.post_type = 'fluent-products' AND m.meta_key = 'license_settings'" );
				}
				if ( $this->table_exists( $this->table( 'fct_product_reviews' ) ) ) {
					$counts['reviews'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table( 'fct_product_reviews' )} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE p.post_type = 'fluent-products' AND r.parent_id IS NULL AND r.status = 'approved' AND r.rating BETWEEN 1 AND 5" );
				}
			}
			if ( $this->table_exists( $this->table( 'fct_subscriptions' ) ) ) {
				$counts['live'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table( 'fct_subscriptions' )} WHERE status IN ( 'active', 'trialing', 'expiring', 'past_due', 'failing', 'paused' )" );
			}
			foreach ( array(
				'customers' => 'fct_customers',
				'orders'    => 'fct_orders',
				'coupons'   => 'fct_coupons',
			) as $key => $name ) {
				if ( $this->table_exists( $this->table( $name ) ) ) {
					$counts[ $key ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table( $name )}" );
				}
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
			$checks = array();
			if ( $products ) {
				$fct_currency = strtoupper( $this->store_setting( 'currency', 'USD' ) );
				$ec_currency  = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
				if ( $fct_currency !== $ec_currency ) {
					/* translators: 1: FluentCart's currency code, 2: the store's currency code. */
					$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'FluentCart prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $fct_currency, $ec_currency ) );
				} else {
					/* translators: %s: currency code. */
					$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $fct_currency ) );
				}
				if ( $this->fct_weight_unit() !== $this->store_weight_unit() ) {
					/* translators: 1: FluentCart's weight unit, 2: the store's weight unit. */
					$checks[] = array( 'info', __( 'Weight units', 'wp-easycart' ), sprintf( __( 'FluentCart weighs in %1$s and your store in %2$s. Choose below whether to convert the weights.', 'wp-easycart' ), $this->fct_weight_unit(), $this->store_weight_unit() ) );
				}
				if ( $counts['subscriptions'] ) {
					$ready    = ! class_exists( 'wp_easycart_subscription_gateway' ) || wp_easycart_subscription_gateway::ready();
					$checks[] = array(
						$ready ? 'ok' : 'warn',
						__( 'Subscription products', 'wp-easycart' ),
						$ready
							/* translators: %s: number of products. */
							? sprintf( _n( '%s product sells a subscription. It comes across as a subscription product with its interval, trial and sign-up fee.', '%s products sell subscriptions. They come across as subscription products with their interval, trial and sign-up fee.', $counts['subscriptions'], 'wp-easycart' ), number_format_i18n( $counts['subscriptions'] ) )
							/* translators: %s: number of products. */
							: sprintf( _n( '%s product sells a subscription. It comes across as a subscription product, which your store can sell once Stripe takes your payments ( Settings › Payments ).', '%s products sell subscriptions. They come across as subscription products, which your store can sell once Stripe takes your payments ( Settings › Payments ).', $counts['subscriptions'], 'wp-easycart' ), number_format_i18n( $counts['subscriptions'] ) ),
					);
				}
				if ( $counts['live'] ) {
					/* translators: %s: number of subscriptions. */
					$checks[] = array( 'warn', __( 'Live subscriptions', 'wp-easycart' ), sprintf( _n( '%s customer subscription keeps billing through FluentCart and your payment account: subscriptions don’t move. Ask subscribers to sign up again here when you switch.', '%s customer subscriptions keep billing through FluentCart and your payment account: subscriptions don’t move. Ask subscribers to sign up again here when you switch.', $counts['live'], 'wp-easycart' ), number_format_i18n( $counts['live'] ) ) );
				}
				if ( $counts['files'] ) {
					/* translators: %s: number of products. */
					$checks[] = array( 'ok', __( 'Download files', 'wp-easycart' ), sprintf( _n( '%s product has files. They are copied into your store’s protected downloads folder, with their download limit.', '%s products have files. They are copied into your store’s protected downloads folder, with their download limit.', $counts['files'], 'wp-easycart' ), number_format_i18n( $counts['files'] ) ) );
				}
				if ( $counts['bundles'] ) {
					/* translators: %s: number of bundles. */
					$checks[] = array( 'warn', __( 'Bundles', 'wp-easycart' ), sprintf( _n( '%s bundle is left out: its products come across one by one, so you can sell them together with a bundle offer.', '%s bundles are left out: their products come across one by one, so you can sell them together with a bundle offer.', $counts['bundles'], 'wp-easycart' ), number_format_i18n( $counts['bundles'] ) ) );
				}
				if ( $counts['licensed'] ) {
					/* translators: %s: number of products. */
					$checks[] = array( 'warn', __( 'License keys', 'wp-easycart' ), sprintf( _n( '%s product hands out license keys. The product comes across; its keys and license settings do not.', '%s products hand out license keys. The products come across; their keys and license settings do not.', $counts['licensed'], 'wp-easycart' ), number_format_i18n( $counts['licensed'] ) ) );
				}
				$before = wp_easycart_import::ready() ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = %s AND source_site = %s AND entity = 'product' AND target_id > 0", $this->id(), $this->site() ) ) : 0;
				if ( $before ) {
					/* translators: %d: number of products. */
					$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product was imported before. Choose below whether to skip it or update it.', '%d products were imported before. Choose below whether to skip them or update them.', $before, 'wp-easycart' ), $before ) );
				}
			}
			if ( $products ) {
				/* translators: %s: FluentCart's version. */
				$line = $this->active() ? ( '' !== $this->version() ? sprintf( __( 'Found on this site · FluentCart %s', 'wp-easycart' ), $this->version() ) : __( 'Found on this site', 'wp-easycart' ) ) : __( 'FluentCart is switched off, but its products are still on this site.', 'wp-easycart' );
			} else {
				$line = __( 'No FluentCart products on this site.', 'wp-easycart' );
			}
			$this->detected = array(
				'available' => ( $products > 0 ),
				'connected' => ( $products > 0 ),
				'active'    => $this->active(),
				'version'   => $this->version(),
				'status'    => $line,
				'counts'    => $counts,
				'checks'    => $checks,
			);
			return $this->detected;
		}

		/**
		 * The products list's start screen: one count of FluentCart's products on this site. A store that never had FluentCart is not
		 * offered it.
		 *
		 * @return array
		 */
		public function glance() {
			$products = $this->tables_ready() ? $this->product_count() : 0;
			if ( $products > 0 ) {
				return array(
					'state'  => 'found',
					/* translators: %s: number of products. */
					'status' => sprintf( _n( 'Found on this site · %s product', 'Found on this site · %s products', $products, 'wp-easycart' ), number_format_i18n( $products ) ),
					'note'   => $this->active() ? '' : __( 'FluentCart is switched off, but its products are still here.', 'wp-easycart' ),
					'count'  => $products,
					'url'    => '',
					'action' => '',
				);
			}
			return array(
				'state'  => ( $this->active() || $this->tables_ready() ) ? 'none' : 'off',
				'status' => __( 'On this site, with no products yet', 'wp-easycart' ),
				'note'   => __( 'Reads FluentCart installed on this same WordPress site.', 'wp-easycart' ),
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
					/* translators: 1: number of products, 2: number of variations. */
					'desc'      => sprintf( __( '%1$s products and %2$s variations, with their pictures, files, stock and subscriptions', 'wp-easycart' ), number_format_i18n( $n( 'products' ) ), number_format_i18n( $n( 'variations' ) ) ),
					'count'     => $n( 'products' ),
					'available' => $n( 'products' ) > 0,
					'default'   => true,
				),
				'reviews'   => array(
					'label'     => __( 'Reviews', 'wp-easycart' ),
					'desc'      => __( 'Approved reviews with the reviewer, rating, verified buyer mark and your reply', 'wp-easycart' ),
					'count'     => $n( 'reviews' ),
					'available' => $n( 'reviews' ) > 0,
					'default'   => true,
					'requires'  => array( 'products' ),
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Accounts with their addresses', 'wp-easycart' ),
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
					'label'     => __( 'Coupons', 'wp-easycart' ),
					'desc'      => __( 'Coupon codes', 'wp-easycart' ),
					'count'     => $n( 'coupons' ),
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
						'update' => __( 'Update them from FluentCart', 'wp-easycart' ),
					),
					'default' => 'skip',
				),
				'drafts'   => array(
					'type'    => 'select',
					'label'   => __( 'Drafts and private products', 'wp-easycart' ),
					'desc'    => __( 'Published products come across switched on.', 'wp-easycart' ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave drafts out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				),
			);
			if ( ! empty( $c['brands'] ) ) {
				$fields['brands'] = array(
					'type'    => 'select',
					'label'   => __( 'Brands', 'wp-easycart' ),
					'desc'    => __( 'Products without a brand get your store\'s first manufacturer.', 'wp-easycart' ),
					'options' => array(
						'manufacturers' => __( 'Make them manufacturers', 'wp-easycart' ),
						'skip'          => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'manufacturers',
				);
			}
			if ( $this->fct_weight_unit() !== $this->store_weight_unit() ) {
				$fields['weight'] = array(
					'type'    => 'select',
					'label'   => __( 'Weights', 'wp-easycart' ),
					/* translators: 1: FluentCart's weight unit, 2: the store's weight unit. */
					'desc'    => sprintf( __( 'FluentCart: %1$s. Your store: %2$s.', 'wp-easycart' ), $this->fct_weight_unit(), $this->store_weight_unit() ),
					'options' => array(
						/* translators: %s: weight unit. */
						'convert' => sprintf( __( 'Convert to %s', 'wp-easycart' ), $this->store_weight_unit() ),
						'keep'    => __( 'Keep the numbers as they are', 'wp-easycart' ),
					),
					'default' => 'convert',
				);
			}
			$fields['redirects'] = array(
				'type'    => 'toggle',
				'label'   => __( 'Send old FluentCart addresses to the new pages', 'wp-easycart' ),
				'desc'    => __( 'Links and search results that point at your FluentCart products and categories keep working ( a permanent redirect ).', 'wp-easycart' ),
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
			if ( 'manufacturers' === $this->field( $settings, 'brands', 'skip' ) ) {
				$phases[] = 'brands';
			}
			$phases[] = 'products';
			if ( ! $trial && $this->wants( $settings, 'reviews' ) ) {
				$phases[] = 'reviews';
			}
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
				'brands'     => __( 'Brands', 'wp-easycart' ),
				'products'   => __( 'Products', 'wp-easycart' ),
				'reviews'    => __( 'Reviews', 'wp-easycart' ),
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
					return $this->term_count( 'product-categories' );
				case 'brands':
					return $this->term_count( 'product-brands' );
				case 'products':
					$total = $this->product_count( $settings );
					return $trial ? min( wp_easycart_import::TRIAL, $total ) : $total;
				case 'reviews':
					$detect = $this->detect();
					return (int) $detect['counts']['reviews'];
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
					return $this->run_terms( 'product-categories', 'category', 'product-categories', $cursor, $job, $deadline, '', true );
				case 'brands':
					return $this->run_brand_terms( 'product-brands', $cursor, $job, $deadline );
				case 'products':
					$this->store_notices( $job );
					return $this->run_posts( $cursor, $job, $deadline );
				case 'reviews':
					return $this->run_reviews( $cursor, $job, $deadline );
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
				update_option( 'ec_option_cart_importer_fluentcart_imported', time(), false );
			}
		}

		/**
		 * Notes about the whole store that don't come across, once a run.
		 *
		 * @param array $job Job.
		 */
		private function store_notices( &$job ) {
			$detect = $this->detect();
			if ( ! empty( $detect['counts']['live'] ) ) {
				$live = (int) $detect['counts']['live'];
				$this->notice(
					$job,
					'fct-live-subscriptions',
					__( 'Live subscriptions', 'wp-easycart' ),
					/* translators: %s: number of subscriptions. */
					sprintf( _n( '%s customer subscription keeps billing through FluentCart and your payment account: subscriptions don’t move. Ask subscribers to sign up again here when you switch.', '%s customer subscriptions keep billing through FluentCart and your payment account: subscriptions don’t move. Ask subscribers to sign up again here when you switch.', $live, 'wp-easycart' ), number_format_i18n( $live ) )
				);
			}
		}

		// ---- The batch ----.

		/**
		 * Load the batch's details, variations, files, pictures, attribute choices, licenses and upgrade paths.
		 *
		 * @param int[] $ids Post ids.
		 */
		protected function prime_more( $ids ) {
			global $wpdb;
			$this->details    = array();
			$this->variations = array();
			$this->downloads  = array();
			$this->pictures   = array();
			$this->relations  = array();
			$this->licensed   = array();
			$this->upgrades   = array();
			$in               = implode( ',', array_map( 'intval', $ids ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- (int) ids and table names from $wpdb.
			foreach ( (array) $wpdb->get_results( "SELECT * FROM {$this->table( 'fct_product_details' )} WHERE post_id IN ( $in )" ) as $row ) {
				$this->details[ (int) $row->post_id ] = $row;
			}
			$var_ids = array();
			foreach ( (array) $wpdb->get_results( "SELECT * FROM {$this->table( 'fct_product_variations' )} WHERE post_id IN ( $in ) ORDER BY serial_index ASC, id ASC" ) as $row ) {
				$this->variations[ (int) $row->post_id ][] = $row;
				$var_ids[]                                 = (int) $row->id;
			}
			if ( $this->table_exists( $this->table( 'fct_product_downloads' ) ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT * FROM {$this->table( 'fct_product_downloads' )} WHERE post_id IN ( $in ) ORDER BY serial ASC, id ASC" ) as $row ) {
					$this->downloads[ (int) $row->post_id ][] = $row;
				}
			}
			if ( $this->table_exists( $this->table( 'fct_product_meta' ) ) ) {
				if ( $var_ids ) {
					foreach ( (array) $wpdb->get_results( "SELECT object_id, meta_value FROM {$this->table( 'fct_product_meta' )} WHERE object_type = 'product_variant_info' AND meta_key = 'product_thumbnail' AND object_id IN ( " . implode( ',', $var_ids ) . ' ) ORDER BY id ASC' ) as $row ) {
						$picture = self::decode( $row->meta_value );
						$first   = isset( $picture[0] ) && is_array( $picture[0] ) ? $picture[0] : $picture;
						if ( ! empty( $first['id'] ) ) {
							$this->pictures[ (int) $row->object_id ] = (int) $first['id'];
						} elseif ( ! empty( $first['url'] ) ) {
							$this->pictures[ (int) $row->object_id ] = esc_url_raw( (string) $first['url'] );
						}
					}
				}
				foreach ( (array) $wpdb->get_col( "SELECT object_id FROM {$this->table( 'fct_product_meta' )} WHERE meta_key = 'license_settings' AND object_id IN ( $in )" ) as $post_id ) {
					$this->licensed[ (int) $post_id ] = true;
				}
			}
			if ( $var_ids && $this->table_exists( $this->table( 'fct_atts_relations' ) ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT object_id, group_id, term_id FROM {$this->table( 'fct_atts_relations' )} WHERE object_id IN ( " . implode( ',', $var_ids ) . ' ) ORDER BY id ASC' ) as $row ) {
					$this->relations[ (int) $row->object_id ][] = array( (int) $row->group_id, (int) $row->term_id );
				}
			}
			if ( $var_ids && $this->table_exists( $this->table( 'fct_meta' ) ) ) {
				foreach ( (array) $wpdb->get_col( "SELECT object_id FROM {$this->table( 'fct_meta' )} WHERE object_type = 'variant_upgrade' AND meta_key = 'variant_upgrade_path' AND object_id IN ( " . implode( ',', $var_ids ) . ' )' ) as $var_id ) {
					$this->upgrades[ (int) $var_id ] = true;
				}
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		}

		/**
		 * An attribute group or term ( read once a request ).
		 *
		 * @param string $kind group | term.
		 * @param int    $id   Id.
		 * @return object|null
		 */
		private function attribute( $kind, $id ) {
			global $wpdb;
			$cache = ( 'group' === $kind ) ? 'groups' : 'att_terms';
			if ( ! array_key_exists( (int) $id, $this->$cache ) ) {
				$table                       = $this->table( 'group' === $kind ? 'fct_atts_groups' : 'fct_atts_terms' );
				$this->{$cache}[ (int) $id ] = $this->table_exists( $table ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			}
			return $this->{$cache}[ (int) $id ];
		}

		/**
		 * A row's other_info as an array.
		 *
		 * @param object|null $row Row.
		 * @return array
		 */
		private static function info( $row ) {
			return ( $row && isset( $row->other_info ) ) ? self::decode( $row->other_info ) : array();
		}

		// ---- Products ----.

		/**
		 * Import one FluentCart product: the product, and a product for each subscription variation that can't be a variation.
		 *
		 * @param object $post Product post.
		 * @param array  $job  Job.
		 */
		protected function import_product( $post, &$job ) {
			$id      = (int) $post->ID;
			$label   = wp_specialchars_decode( (string) $post->post_title, ENT_QUOTES );
			$path    = strtolower( rawurldecode( $this->slug() . '/' . (string) $post->post_name ) );
			$details = isset( $this->details[ $id ] ) ? $this->details[ $id ] : null;
			$info    = self::info( $details );
			$all     = isset( $this->variations[ $id ] ) ? $this->variations[ $id ] : array();
			if ( ! $details || ! $all ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'path'    => $path,
						'message' => __( 'FluentCart has no price for it ( no variation ): left out.', 'wp-easycart' ),
					)
				);
				return;
			}
			if ( isset( $info['is_bundle_product'] ) && 'yes' === $info['is_bundle_product'] ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'path'    => $path,
						'message' => __( 'A bundle: left out. Its products come across one by one; sell them together with a bundle offer ( Offers ).', 'wp-easycart' ),
					)
				);
				return;
			}
			$onetime = array();
			$subs    = array();
			foreach ( $all as $variation ) {
				if ( 'subscription' === (string) $variation->payment_type ) {
					$subs[] = $variation;
				} else {
					$onetime[] = $variation;
				}
			}
			/* One-time variations are the product; each subscription variation is a subscription product of its own. */
			$units = array();
			if ( $onetime ) {
				$units[] = array(
					'source' => (string) $id,
					'main'   => true,
					'list'   => $onetime,
					'sub'    => null,
				);
			}
			foreach ( $subs as $index => $variation ) {
				$main    = ! $onetime && 0 === $index;
				$units[] = array(
					'source' => $main ? (string) $id : $id . ':v' . (int) $variation->id,
					'main'   => $main,
					'list'   => array( $variation ),
					'sub'    => $variation,
				);
			}
			$many = count( $units ) > 1;
			foreach ( $units as $unit ) {
				$this->import_unit( $post, $details, $info, $unit, $many, $path, $job );
			}
		}

		/**
		 * Import one product of a FluentCart product.
		 *
		 * @param object $post    Product post.
		 * @param object $details Its fct_product_details row.
		 * @param array  $info    Its other_info.
		 * @param array  $unit    source, main, list ( its variations ), sub ( the subscription variation ).
		 * @param bool   $many    The FluentCart product became several products.
		 * @param string $path    Its old address.
		 * @param array  $job     Job.
		 */
		private function import_unit( $post, $details, $info, $unit, $many, $path, &$job ) {
			$id       = (int) $post->ID;
			$settings = $job['settings'];
			$title    = wp_specialchars_decode( (string) $post->post_title, ENT_QUOTES );
			$rows_in  = $unit['list'];
			$single   = ( 1 === count( $rows_in ) );
			$first    = $rows_in[0];
			if ( $many && $unit['sub'] ) {
				$title .= ' – ' . wp_specialchars_decode( (string) $unit['sub']->variation_title, ENT_QUOTES );
			}
			$notes    = array();
			$sku      = $single ? trim( (string) $first->sku ) : '';
			$existing = $this->existing_product( $unit['source'], $sku, $job, $notes );
			$own_path = $unit['main'] ? $path : null;
			if ( $existing && 'update' !== $this->field( $settings, 'existing', 'skip' ) ) {
				$this->record(
					$job,
					'product',
					$unit['source'],
					'skipped',
					array(
						'target_id' => $existing,
						'label'     => $title,
						'created'   => false,
						'path'      => $own_path,
						'message'   => isset( $notes['linked'] ) ? $notes['linked'] : '',
					)
				);
				return;
			}
			$data = $this->product_data( $post, $details, $info, $unit, $title, $job, $notes );
			if ( $existing ) {
				$data['product_id'] = $existing;
				unset( $data['post_slug'] );
			}
			$product_id = $this->save_product( $data, $notes );
			if ( is_wp_error( $product_id ) ) {
				$this->record(
					$job,
					'product',
					$unit['source'],
					'failed',
					array(
						'label'   => $title,
						'message' => $product_id->get_error_message(),
						'path'    => $own_path,
					)
				);
				return;
			}

			$files = $this->unit_files( $id, $rows_in );
			if ( $single ) {
				$this->detach_own_modifiers( $product_id, (bool) $existing );
				wp_easycart_product_writer::save_options( $product_id, array() );
				$this->save_download( $product_id, $files['all'], $notes );
			} elseif ( $files['by'] && 'advanced_variations' !== (string) $details->variation_type ) {
				/* Files differ by variation: the one option as a modifier whose choices carry their files. */
				$this->save_file_choices( $product_id, $rows_in, $files, (float) $data['price'], $notes );
			} else {
				$this->detach_own_modifiers( $product_id, (bool) $existing );
				$this->save_variations( $product_id, $details, $rows_in, $job, $notes );
				if ( $files['by'] ) {
					$notes['by_variation'] = __( 'Some files belonged to some variations only: WP EasyCart’s variations can’t add a file, so only the files every variation got came across.', 'wp-easycart' );
				}
				$this->save_download( $product_id, $files['all'], $notes );
			}

			$this->save_gallery( $product_id, $id, $notes );
			$category_ids = array();
			foreach ( $this->t( $id, 'product-categories' ) as $term ) {
				$category_ids[] = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $term->term_id );
			}
			$this->save_categories( $product_id, $category_ids, (bool) $existing, $job );

			$this->record(
				$job,
				'product',
				$unit['source'],
				$existing ? 'updated' : 'imported',
				array(
					'target_id' => $product_id,
					'label'     => $title,
					'message'   => implode( ' ', array_filter( $notes ) ),
					'path'      => $own_path,
					'hash'      => md5( (string) $post->post_modified_gmt ),
				)
			);
		}

		/**
		 * Take a product's own modifiers away before an update draws them again ( never doubled ).
		 *
		 * @param int  $product_id EasyCart product.
		 * @param bool $existing   An update.
		 */
		private function detach_own_modifiers( $product_id, $existing ) {
			global $wpdb;
			if ( ! $existing ) {
				return;
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM ec_option WHERE owner_product_id = %d AND option_type NOT IN ( 'basic-combo', 'basic-swatch' )", $product_id ) ) as $option_id ) {
				wp_easycart_product_writer::detach_modifier( $product_id, (int) $option_id );
			}
		}

		/**
		 * The product's columns for the writer.
		 *
		 * @param object $post    Product post.
		 * @param object $details Its details row.
		 * @param array  $info    Its other_info.
		 * @param array  $unit    The product being made.
		 * @param string $title   Its title.
		 * @param array  $job     Job.
		 * @param array  $notes   Notes.
		 * @return array
		 */
		private function product_data( $post, $details, $info, $unit, $title, &$job, &$notes ) {
			$id       = (int) $post->ID;
			$settings = $job['settings'];
			$rows_in  = $unit['list'];
			$single   = ( 1 === count( $rows_in ) );
			$first    = $rows_in[0];
			$vinfo    = self::info( $first );
			$active   = array_filter(
				$rows_in,
				function ( $v ) {
					return 'inactive' !== (string) $v->item_status;
				}
			);
			$price    = null;
			$compare  = 0.0;
			foreach ( $active ? $active : $rows_in as $variation ) {
				$p = self::money( $variation->item_price );
				if ( null === $price || $p < $price ) {
					$price   = $p;
					$compare = self::money( $variation->compare_price );
				}
			}
			$published = ( 'publish' === $post->post_status );
			$digital   = in_array( (string) $details->fulfillment_type, array( 'digital', 'service' ), true );
			if ( $single ) {
				$digital = $digital || 'digital' === (string) $first->fulfillment_type;
			}
			$stock_on = ! empty( $details->manage_stock ) && $single && ! empty( $first->manage_stock );
			$data     = array(
				'title'               => $title,
				'description'         => $this->html( $post->post_content ),
				'short_description'   => $this->html( $post->post_excerpt ),
				'model_number'        => $single ? trim( (string) $first->sku ) : '',
				'price'               => null === $price ? 0 : (float) $price,
				'list_price'          => ( $single && $compare > (float) $price ) ? $compare : 0,
				'is_shippable'        => ! $digital,
				'is_taxable'          => ! ( isset( $info['tax_exempt'] ) && 'yes' === $info['tax_exempt'] ) && ! ( $single && isset( $vinfo['tax_exempt'] ) && 'yes' === $vinfo['tax_exempt'] ),
				'activate_in_store'   => $published && ( ! $single || 'inactive' !== (string) $first->item_status ),
				'show_stock_quantity' => $stock_on,
				'stock_quantity'      => $stock_on ? max( 0, (int) $first->available ) : 0,
				'manufacturer_id'     => $this->product_brand( $id, $job ),
				'extra'               => array(
					'use_customer_reviews' => ( isset( $info['reviews_enabled'] ) && 'no' === $info['reviews_enabled'] ) ? 0 : 1,
					'allow_backorders'     => ( $single && ! empty( $first->backorders ) ) ? 1 : 0,
					'sort_position'        => (int) $post->menu_order,
				),
			);
			if ( $unit['main'] ) {
				$data['post_slug'] = (string) $post->post_name;
			} elseif ( $unit['sub'] ) {
				$data['post_slug'] = (string) $post->post_name . '-' . sanitize_title( (string) $unit['sub']->variation_title );
			}
			if ( $single && 'true' === (string) $first->manage_cost && (float) $first->item_cost > 0 ) {
				$data['product_cost'] = self::money( $first->item_cost );
			}
			if ( $single ) {
				foreach ( $this->measures( $first, $settings ) as $key => $value ) {
					$data[ $key ] = $value;
				}
				if ( ! empty( $first->sold_individually ) ) {
					$data['extra']['max_purchase_quantity'] = 1;
				}
			}
			if ( isset( $info['sold_individually'] ) && 'yes' === $info['sold_individually'] ) {
				$data['extra']['max_purchase_quantity'] = 1;
			}
			if ( ! $published ) {
				/* translators: %s: the status in FluentCart. */
				$notes['status'] = ( 'private' === $post->post_status ) ? __( 'Private in FluentCart ( sold by its link only ): switched off here.', 'wp-easycart' ) : __( 'Not published in FluentCart: switched off here.', 'wp-easycart' );
			} elseif ( $single && 'inactive' === (string) $first->item_status ) {
				$notes['status'] = __( 'Switched off in FluentCart: switched off here too.', 'wp-easycart' );
			}
			$seo = '' !== trim( $this->m( $id, '_yoast_wpseo_metadesc' ) ) ? $this->m( $id, '_yoast_wpseo_metadesc' ) : $this->m( $id, 'rank_math_description' );
			if ( '' !== trim( $seo ) && false === strpos( $seo, '%%' ) && false === strpos( $seo, '%excerpt%' ) ) {
				$data['seo_description'] = $seo;
			}
			if ( $unit['sub'] ) {
				$this->subscription_columns( $unit['sub'], $data, $notes );
			}

			/* Left out, named on the product. */
			if ( ! empty( $this->licensed[ $id ] ) ) {
				$notes['licensing'] = __( 'Handed out license keys in FluentCart: the keys and license settings did not come across.', 'wp-easycart' );
			}
			if ( isset( $info['use_pricing_table'] ) && 'yes' === $info['use_pricing_table'] ) {
				$notes['pricing_table'] = __( 'Shown as a pricing table in FluentCart: here each plan is its own product. Put them in a pricing table again ( Products › Subscription plans ).', 'wp-easycart' );
			}
			foreach ( $rows_in as $variation ) {
				if ( ! empty( $this->upgrades[ (int) $variation->id ] ) ) {
					$notes['upgrades'] = __( 'Its plan upgrade paths did not come across: set which plans customers can change to again ( Products › Subscription plans ).', 'wp-easycart' );
					break;
				}
			}
			return $data;
		}

		/**
		 * A variation's weight and size in the store's units.
		 *
		 * @param object $variation Variation.
		 * @param array  $settings  Settings.
		 * @return array weight, length, width, height ( the ones it has ).
		 */
		private function measures( $variation, $settings ) {
			$vinfo = self::info( $variation );
			$out   = array();
			$w     = self::number( isset( $vinfo['weight'] ) ? $vinfo['weight'] : '' );
			if ( null !== $w && $w > 0 ) {
				$unit          = isset( $vinfo['weight_unit'] ) && '' !== (string) $vinfo['weight_unit'] ? strtolower( (string) $vinfo['weight_unit'] ) : $this->fct_weight_unit();
				$out['weight'] = ( 'keep' === $this->field( $settings, 'weight', 'convert' ) ) ? $w : $this->convert_weight( $w, 'lb' === $unit ? 'lbs' : $unit );
			}
			foreach ( array( 'length', 'width', 'height' ) as $key ) {
				$value = self::number( isset( $vinfo[ $key ] ) ? $vinfo[ $key ] : '' );
				if ( null !== $value && $value > 0 ) {
					$out[ $key ] = $this->convert_dimension( $value, $this->fct_dimension_unit() );
				}
			}
			return $out;
		}

		/**
		 * A subscription variation's billing as the product's subscription columns.
		 *
		 * @param object $variation Variation.
		 * @param array  $data      The writer's data.
		 * @param array  $notes     Notes.
		 */
		private function subscription_columns( $variation, &$data, &$notes ) {
			$vinfo     = self::info( $variation );
			$intervals = array(
				'daily'       => array( 1, 'D' ),
				'weekly'      => array( 1, 'W' ),
				'monthly'     => array( 1, 'M' ),
				'quarterly'   => array( 3, 'M' ),
				'half_yearly' => array( 6, 'M' ),
				'yearly'      => array( 1, 'Y' ),
			);
			$interval  = isset( $vinfo['repeat_interval'] ) ? (string) $vinfo['repeat_interval'] : 'yearly';
			$bill      = isset( $intervals[ $interval ] ) ? $intervals[ $interval ] : $intervals['yearly'];
			$times     = isset( $vinfo['times'] ) ? max( 0, (int) $vinfo['times'] ) : 0;
			$fee       = ( isset( $vinfo['manage_setup_fee'] ) && 'yes' === $vinfo['manage_setup_fee'] && ! empty( $vinfo['signup_fee'] ) ) ? self::money( $vinfo['signup_fee'] ) : 0;

			$data['extra']['is_subscription_item']            = 1;
			$data['extra']['subscription_bill_length']        = $bill[0];
			$data['extra']['subscription_bill_period']        = $bill[1];
			$data['extra']['subscription_bill_duration']      = $times;
			$data['extra']['trial_period_days']               = isset( $vinfo['trial_days'] ) ? max( 0, min( 730, (int) $vinfo['trial_days'] ) ) : 0;
			$data['extra']['subscription_signup_fee']         = $fee;
			$data['extra']['subscription_shipping_recurring'] = empty( $data['is_shippable'] ) ? 0 : 1;
			if ( isset( $vinfo['installment'] ) && 'yes' === $vinfo['installment'] ) {
				/* translators: %d: number of payments. */
				$notes['installment'] = sprintf( __( 'Paid in installments in FluentCart: here it bills %d times and stops.', 'wp-easycart' ), $times );
			}
		}

		/**
		 * The manufacturer of a product: its first brand, else the store's first.
		 *
		 * @param int   $id  Product post.
		 * @param array $job Job.
		 * @return int
		 */
		private function product_brand( $id, &$job ) {
			if ( 'manufacturers' === $this->field( $job['settings'], 'brands', 'skip' ) ) {
				foreach ( $this->t( $id, 'product-brands' ) as $term ) {
					$brand = wp_easycart_import::map_target( $this->id(), $job['site'], 'brand', 'term:' . (int) $term->term_id );
					if ( $brand ) {
						return $brand;
					}
				}
			}
			return $this->default_manufacturer( $job );
		}

		/**
		 * A product's files that the variations of a product get: all ( every variation ) and by ( variation id => files ).
		 *
		 * @param int   $id   Product post.
		 * @param array $rows_in Its variations.
		 * @return array all, by.
		 */
		private function unit_files( $id, $rows_in ) {
			$ids = array_map(
				function ( $v ) {
					return (int) $v->id;
				},
				$rows_in
			);
			$all = array();
			$by  = array();
			foreach ( isset( $this->downloads[ $id ] ) ? $this->downloads[ $id ] : array() as $file ) {
				$for = array_values( array_filter( array_map( 'intval', (array) self::decode( $file->product_variation_id ) ) ) );
				if ( ! $for ) {
					$all[] = $file;
					continue;
				}
				$mine = array_values( array_intersect( $for, $ids ) );
				if ( count( $ids ) > 1 && count( $mine ) === count( $ids ) ) {
					$all[] = $file; /* named for every variation of this product */
					continue;
				}
				foreach ( $mine as $var_id ) {
					$by[ $var_id ][] = $file;
				}
			}
			if ( 1 === count( $ids ) && isset( $by[ $ids[0] ] ) ) {
				$all = array_merge( $all, $by[ $ids[0] ] ); /* a product of one variation: its own files are the product's */
				$by  = array();
			}
			return array(
				'all' => $all,
				'by'  => $by,
			);
		}

		/**
		 * Copy one FluentCart file into the downloads folder.
		 *
		 * @param int    $id     Product post.
		 * @param object $file   fct_product_downloads row.
		 * @param array  $failed Files that did not come across ( name ( why ) ).
		 * @return string The stored name, '' when it did not come across.
		 */
		private function copy_file( $id, $file, &$failed ) {
			$label = '' !== trim( (string) $file->title ) ? (string) $file->title : (string) $file->file_name;
			if ( 'local' !== strtolower( (string) $file->driver ) ) {
				/* translators: %s: the storage the file is kept in. */
				$failed[] = $label . ' ( ' . sprintf( __( 'kept in %s', 'wp-easycart' ), 's3' === strtolower( (string) $file->driver ) ? 'Amazon S3' : (string) $file->driver ) . ' )';
				return '';
			}
			$uploads = wp_upload_dir( null, false );
			$rel     = '' !== trim( (string) $file->file_path ) ? (string) $file->file_path : (string) $file->file_name;
			$rel     = ltrim( str_replace( '\\', '/', $rel ), '/' );
			if ( false !== strpos( $rel, '..' ) ) {
				$failed[] = $label . ' ( ' . __( 'The file is not on this server', 'wp-easycart' ) . ' )';
				return '';
			}
			$path = $uploads['basedir'] . '/fluent-cart/' . $rel;
			/* FluentCart names an upload "name__fluent-cart__.time.ext": the copy keeps the name and the type. */
			$name = wp_basename( $rel );
			if ( preg_match( '/^(.*?)_{2,}fluent-cart_{2,}.*?(\.[A-Za-z0-9]+)$/', $name, $m ) && '' !== $m[1] ) {
				$name = ( strtolower( substr( $m[1], -strlen( $m[2] ) ) ) === strtolower( $m[2] ) ) ? $m[1] : $m[1] . $m[2];
			}
			$stored = $this->copy_download( $path, 'fct-' . $id . '-', $name, $name );
			if ( is_wp_error( $stored ) ) {
				$failed[] = $label . ' ( ' . $stored->get_error_message() . ' )';
				return '';
			}
			return (string) $stored;
		}

		/**
		 * A product's download: its first file for every variation, with that file's download limit and expiry.
		 *
		 * @param int   $product_id EasyCart product.
		 * @param array $all        Files every variation gets.
		 * @param array $notes      Notes.
		 */
		private function save_download( $product_id, $all, &$notes ) {
			global $wpdb;
			$failed = array();
			$main   = '';
			$limit  = 0;
			$expiry = 0;
			foreach ( $all as $file ) {
				$main = $this->copy_file( (int) $file->post_id, $file, $failed );
				if ( '' !== $main ) {
					list( $limit, $expiry ) = self::file_limits( $file );
					break;
				}
			}
			if ( count( $all ) > 1 ) {
				/* translators: %d: number of files. */
				$notes['files'] = sprintf( __( 'Only the first of %d files came across: WP EasyCart gives a product one file, and a choice one more.', 'wp-easycart' ), count( $all ) );
			}
			$wpdb->update(
				'ec_product',
				array(
					'is_download'                => '' !== $main ? 1 : 0,
					'download_file_name'         => $main,
					'maximum_downloads_allowed'  => $limit,
					'download_timelimit_seconds' => $expiry,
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
		 * A file's download limit and expiry ( FluentCart counts months from the order ).
		 *
		 * @param object $file fct_product_downloads row.
		 * @return array( limit, seconds )
		 */
		private static function file_limits( $file ) {
			$settings = self::decode( isset( $file->settings ) ? $file->settings : '' );
			$limit    = isset( $settings['download_limit'] ) ? max( 0, (int) $settings['download_limit'] ) : 0;
			$months   = isset( $settings['download_expiry'] ) ? max( 0, (int) $settings['download_expiry'] ) : 0;
			return array( $limit, $months * ( defined( 'MONTH_IN_SECONDS' ) ? MONTH_IN_SECONDS : 2592000 ) );
		}

		/**
		 * A product of one option whose files differ by variation: the option as a modifier whose choices carry their files.
		 *
		 * @param int   $product_id EasyCart product.
		 * @param array $rows_in       Its variations.
		 * @param array $files      all, by.
		 * @param float $base       The product's price.
		 * @param array $notes      Notes.
		 */
		private function save_file_choices( $product_id, $rows_in, $files, $base, &$notes ) {
			global $wpdb;
			$failed = array();
			$main   = '';
			$limit  = 0;
			$expiry = 0;
			foreach ( $files['all'] as $file ) {
				$main = $this->copy_file( (int) $file->post_id, $file, $failed );
				if ( '' !== $main ) {
					list( $limit, $expiry ) = self::file_limits( $file );
					break;
				}
			}
			$choices = array();
			$extra   = 0;
			$lost    = false;
			foreach ( $rows_in as $variation ) {
				if ( 'inactive' === (string) $variation->item_status ) {
					continue;
				}
				$own  = isset( $files['by'][ (int) $variation->id ] ) ? $files['by'][ (int) $variation->id ] : array();
				$file = $own ? $this->copy_file( (int) $own[0]->post_id, $own[0], $failed ) : '';
				if ( '' !== $file && 0 === $limit && '' === $main ) {
					list( $limit, $expiry ) = self::file_limits( $own[0] );
				}
				$extra    += max( 0, count( $own ) - 1 );
				$lost      = $lost || ! empty( $variation->manage_stock ) || '' !== trim( (string) $variation->sku );
				$choices[] = array(
					'name'    => wp_specialchars_decode( (string) $variation->variation_title, ENT_QUOTES ),
					'price'   => self::money( $variation->item_price ),
					'file'    => $file,
					'replace' => ( '' === $main ),
				);
			}
			if ( '' === $main ) {
				foreach ( $choices as $choice ) {
					if ( '' !== $choice['file'] ) {
						$main = $choice['file'];
						break;
					}
				}
			}
			$made = $this->file_choices( $product_id, __( 'Option', 'wp-easycart' ), $base, $choices );
			if ( is_wp_error( $made ) ) {
				$notes['options'] = $made->get_error_message();
			} else {
				$notes['by_variation'] = __( 'Its files differ by variation, so its variations are a choice ( a modifier ) whose choices each add their file.', 'wp-easycart' );
				if ( $lost ) {
					$notes['by_variation_stock'] = __( 'The variations’ own SKUs and stock did not come across with them: a modifier’s choices have none.', 'wp-easycart' );
				}
			}
			if ( $extra ) {
				/* translators: %d: number of files. */
				$notes['option_files'] = sprintf( _n( '%d more file of a variation did not come across: a choice adds one file.', '%d more files of variations did not come across: a choice adds one file.', $extra, 'wp-easycart' ), $extra );
			}
			$wpdb->update(
				'ec_product',
				array(
					'is_download'                => '' !== $main ? 1 : 0,
					'download_file_name'         => $main,
					'maximum_downloads_allowed'  => $limit,
					'download_timelimit_seconds' => $expiry,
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
		 * The product's variation sets and variations: one option ( the choices are the variations' names ), or FluentCart's
		 * attribute groups and terms.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $details    Its details row.
		 * @param array  $rows_in       Its variations.
		 * @param array  $job        Job.
		 * @param array  $notes      Notes.
		 */
		private function save_variations( $product_id, $details, $rows_in, &$job, &$notes ) {
			global $wpdb;
			$advanced = ( 'advanced_variations' === (string) $details->variation_type );
			$sets     = array();
			$order    = array(); /* slot => group id ( advanced ) */
			$keys     = array(); /* variation id => slot => item key */
			if ( $advanced ) {
				$groups = array();
				foreach ( $rows_in as $variation ) {
					foreach ( isset( $this->relations[ (int) $variation->id ] ) ? $this->relations[ (int) $variation->id ] : array() as $pair ) {
						list( $group_id, $term_id )      = $pair;
						$groups[ $group_id ][ $term_id ] = true;
					}
				}
				$extra = array();
				foreach ( $groups as $group_id => $terms ) {
					$group = $this->attribute( 'group', $group_id );
					$name  = $group ? trim( wp_specialchars_decode( (string) $group->title, ENT_QUOTES ) ) : '';
					if ( '' === $name ) {
						$name = sprintf( /* translators: %d: attribute group id. */ __( 'Option %d', 'wp-easycart' ), (int) $group_id );
					}
					if ( count( $sets ) >= 5 ) {
						$extra[] = $name;
						continue;
					}
					$gset  = $group ? self::decode( $group->settings ) : array();
					$color = isset( $gset['type'] ) && 'color' === $gset['type'];
					$rows  = array();
					foreach ( array_keys( $terms ) as $term_id ) {
						$term = $this->attribute( 'term', $term_id );
						if ( $term ) {
							$rows[] = $term;
						}
					}
					usort(
						$rows,
						function ( $a, $b ) {
							return ( (int) $a->serial - (int) $b->serial ) ? (int) $a->serial - (int) $b->serial : (int) $a->id - (int) $b->id;
						}
					);
					$items = array();
					foreach ( $rows as $term ) {
						$item = array(
							'key'  => 'fct-term-' . (int) $term->id,
							'name' => wp_specialchars_decode( (string) $term->title, ENT_QUOTES ),
						);
						$tset = self::decode( $term->settings );
						if ( $color && ! empty( $tset['color'] ) && preg_match( '/^#?[0-9a-f]{6}$/i', (string) $tset['color'] ) ) {
							$item['swatch'] = '#' . ltrim( strtolower( (string) $tset['color'] ), '#' );
						}
						$items[] = $item;
					}
					if ( ! $items ) {
						continue;
					}
					$sets[]  = array(
						'name'  => $name,
						'label' => $name,
						'type'  => $color ? 'basic-swatch' : 'basic-combo',
						'items' => $items,
					);
					$order[] = (int) $group_id;
				}
				if ( $extra ) {
					/* translators: %s: option names. */
					$notes['attributes'] = sprintf( __( 'A product has at most five variation sets: %s left out.', 'wp-easycart' ), implode( ', ', $extra ) );
				}
				foreach ( $rows_in as $variation ) {
					foreach ( isset( $this->relations[ (int) $variation->id ] ) ? $this->relations[ (int) $variation->id ] : array() as $pair ) {
						$slot = array_search( (int) $pair[0], $order, true );
						if ( false !== $slot ) {
							$keys[ (int) $variation->id ][ $slot + 1 ] = 'fct-term-' . (int) $pair[1];
						}
					}
				}
			} else {
				$items = array();
				foreach ( $rows_in as $variation ) {
					$items[]                         = array(
						'key'  => 'fct-variation-' . (int) $variation->id,
						'name' => wp_specialchars_decode( (string) $variation->variation_title, ENT_QUOTES ),
					);
					$keys[ (int) $variation->id ][1] = 'fct-variation-' . (int) $variation->id;
				}
				$sets[] = array(
					'name'  => __( 'Option', 'wp-easycart' ),
					'label' => __( 'Choose an option', 'wp-easycart' ),
					'type'  => 'basic-combo',
					'items' => $items,
				);
			}
			if ( ! $sets ) {
				wp_easycart_product_writer::save_options( $product_id, array() );
				$notes['variations'] = __( 'FluentCart’s variations named no choices: imported without them.', 'wp-easycart' );
				return;
			}
			$saved = wp_easycart_product_writer::save_options( $product_id, $sets );
			if ( is_wp_error( $saved ) ) {
				$notes['variations'] = $saved->get_error_message();
				return;
			}
			$variants    = array();
			$per_variant = false;
			$unmatched   = 0;
			foreach ( $rows_in as $variation ) {
				$items = array();
				foreach ( isset( $keys[ (int) $variation->id ] ) ? $keys[ (int) $variation->id ] : array() as $slot => $key ) {
					if ( isset( $saved['items'][ $slot ][ $key ] ) ) {
						$items[ $slot ] = (int) $saved['items'][ $slot ][ $key ];
					}
				}
				if ( count( $items ) !== count( $sets ) ) {
					++$unmatched;
					continue;
				}
				$tracked = ! empty( $details->manage_stock ) && ! empty( $variation->manage_stock );
				if ( $tracked ) {
					$per_variant = true;
				}
				$variant  = array(
					'items'    => $items,
					'sku'      => (string) $variation->sku,
					'price'    => self::money( $variation->item_price ),
					'enabled'  => 'inactive' !== (string) $variation->item_status,
					'tracking' => $tracked,
					'quantity' => $tracked ? max( 0, (int) $variation->available ) : 0,
				);
				$measures = $this->measures( $variation, $job['settings'] );
				if ( isset( $measures['weight'] ) ) {
					$variant['weight'] = $measures['weight'];
				}
				if ( 'true' === (string) $variation->manage_cost && (float) $variation->item_cost > 0 ) {
					$variant['cost'] = self::money( $variation->item_cost );
				}
				if ( isset( $this->pictures[ (int) $variation->id ] ) ) {
					$variant['image'] = $this->pictures[ (int) $variation->id ];
				}
				$variants[] = $variant;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = %d WHERE product_id = %d', $per_variant ? 1 : 0, $product_id ) );
			$rows = wp_easycart_product_writer::save_variants( $product_id, $variants, array( 'rollup' => $per_variant ) );
			$keep = array_map( 'intval', array_values( $rows ) );
			if ( $keep ) {
				$off = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET is_enabled = 0 WHERE product_id = %d AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				if ( $off ) {
					/* translators: %d: number of combinations. */
					$notes['combinations'] = sprintf( _n( '%d choice combination FluentCart has no variation for was switched off.', '%d choice combinations FluentCart has no variation for were switched off.', $off, 'wp-easycart' ), $off );
				}
			}
			if ( $unmatched ) {
				/* translators: %d: number of variations. */
				$notes['unmatched'] = sprintf( _n( '%d variation names a choice the product no longer has and was left out.', '%d variations name a choice the product no longer has and were left out.', $unmatched, 'wp-easycart' ), $unmatched );
			}
			if ( $per_variant ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_stock_quantity = 0 WHERE product_id = %d', $product_id ) );
				wp_easycart_product_writer::rollup_stock( $product_id );
			}
		}

		/**
		 * The product's gallery ( FluentCart's first picture is the main one ).
		 *
		 * @param int   $product_id EasyCart product.
		 * @param int   $id         Product post.
		 * @param array $notes      Notes.
		 */
		private function save_gallery( $product_id, $id, &$notes ) {
			$images  = array();
			$thumb   = (int) $this->m( $id, '_thumbnail_id' );
			$gallery = self::decode( $this->m( $id, 'fluent-products-gallery-image' ) );
			if ( $thumb > 0 ) {
				$images[] = $thumb;
			}
			foreach ( $gallery as $picture ) {
				if ( ! is_array( $picture ) ) {
					continue;
				}
				$image = ! empty( $picture['id'] ) ? (int) $picture['id'] : ( ! empty( $picture['url'] ) ? esc_url_raw( (string) $picture['url'] ) : '' );
				if ( '' !== $image && 0 !== $image && ! in_array( $image, $images, true ) ) {
					$images[] = $image;
				}
			}
			if ( ! $images ) {
				return;
			}
			$set = wp_easycart_product_writer::set_images( $product_id, $images );
			if ( is_wp_error( $set ) ) {
				$notes['images'] = $set->get_error_message();
			}
		}

		// ---- Reviews ----.

		/**
		 * Approved reviews of imported products, with the store's reply.
		 *
		 * @param mixed $cursor   Last review id done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_reviews( $cursor, &$job, $deadline ) {
			global $wpdb;
			$table = $this->table( 'fct_product_reviews' );
			$last  = max( 0, (int) $cursor );
			$count = 0;
			if ( ! $this->table_exists( $table ) ) {
				return array(
					'cursor' => $last,
					'done'   => true,
					'count'  => 0,
				);
			}
			$replies = (bool) $wpdb->get_var( "SHOW COLUMNS FROM ec_review LIKE 'reply_text'" );
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE parent_id IS NULL AND status = 'approved' AND id > %d ORDER BY id ASC LIMIT 100", $last ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
				if ( ! $rows ) {
					return array(
						'cursor' => $last,
						'done'   => true,
						'count'  => $count,
					);
				}
				foreach ( $rows as $row ) {
					$review_id = (int) $row->id;
					$last      = $review_id;
					++$count;
					$label   = wp_html_excerpt( wp_strip_all_tags( (string) $row->reviewer_name . ': ' . ( '' !== (string) $row->title ? $row->title . ' – ' : '' ) . $row->review ), 80, '…' );
					$product = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', (string) (int) $row->post_id );
					$rating  = (int) $row->rating;
					if ( ! $product || wp_easycart_import::map_target( $this->id(), $job['site'], 'review', $review_id ) ) {
						$this->record( $job, 'review', $review_id, 'skipped', array( 'label' => $label ) );
						continue;
					}
					if ( $rating < 1 || $rating > 5 ) {
						$this->record(
							$job,
							'review',
							$review_id,
							'skipped',
							array(
								'label'   => $label,
								'message' => __( 'A review without a star rating: left out.', 'wp-easycart' ),
							)
						);
						continue;
					}
					$columns = array(
						'product_id'     => $product,
						'approved'       => 1,
						'rating'         => $rating,
						'title'          => sanitize_text_field( (string) $row->title ),
						'description'    => wp_kses_post( (string) $row->review ),
						'date_submitted' => '' !== (string) $row->created_at ? (string) $row->created_at : current_time( 'mysql' ),
						'reviewer_name'  => sanitize_text_field( (string) $row->reviewer_name ),
						'reviewer_email' => sanitize_email( (string) $row->reviewer_email ),
						'verified'       => ! empty( $row->is_verified ) ? 1 : 0,
					);
					if ( $replies ) {
						$reply = $wpdb->get_row( $wpdb->prepare( "SELECT review, created_at FROM {$table} WHERE parent_id = %d AND is_admin_reply = 1 AND status = 'approved' ORDER BY id DESC LIMIT 1", $review_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
						if ( $reply && '' !== trim( (string) $reply->review ) ) {
							$columns['reply_text'] = wp_kses_post( (string) $reply->review );
							$columns['reply_date'] = (string) $reply->created_at;
						}
					}
					$wpdb->insert( 'ec_review', $columns );
					$new = (int) $wpdb->insert_id;
					if ( $new ) {
						$this->record(
							$job,
							'review',
							$review_id,
							'imported',
							array(
								'target_id' => $new,
								'label'     => $label,
							)
						);
					} else {
						$this->record(
							$job,
							'review',
							$review_id,
							'failed',
							array(
								'label'   => $label,
								'message' => __( 'The review could not be saved.', 'wp-easycart' ),
							)
						);
					}
				}
			}
			return array(
				'cursor' => $last,
				'done'   => false,
				'count'  => $count,
			);
		}
	}

endif;
