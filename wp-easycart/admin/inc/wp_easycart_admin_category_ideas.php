<?php
/**
 * Smart category ideas ( 6.0.7 ).
 *
 * Categories that fill themselves ( WP EasyCart PRO's smart categories, ec_smart_categories ) start from ideas worked out
 * from the store's own catalog and sales: new arrivals, best sellers, on sale, under a price, gifts under a price ( November 1
 * to December 24 ), customer favourites, almost gone, a brand, a word many titles share, a kind of product, downloads and
 * subscriptions. Each idea shows only when it would hold at least three products today ( two for On sale ), never when the
 * store already has a category of that name or those rules, at most eight at once. Ideas carry the rules the category would
 * use ( the engine's shape: { mode, rules: [ { f, o, v } ] } ), their count and a few products.
 *
 * Ideas are a Free surface ( the counts are the store's own numbers ); creating a category that fills itself needs WP EasyCart
 * PRO ( trial first: upsell context smart_categories ). Ideas that need the rule fields of WP EasyCart PRO 6.0.7 ( units sold,
 * average rating, in stock, tracks stock, made as, is at least / at most ) say Update with an older PRO ( needs 2 against
 * ec_smart_categories::FIELDS_VERSION ).
 *
 * Also here: the sentence a set of rules reads as ( sentence(), the same words the browser uses: words() ), the data the
 * new category window and the category editor share ( js_data(), window.wpeasycart_category_smart, admin/js/category-smart-v2.js ),
 * the ideas strip above the categories list ( print_strip(), Not now per person for 30 days ) and the AJAX:
 * ecv2_category_ideas, ecv2_category_smart_preview, ecv2_category_ideas_hide ( ecv2_category_guard() ).
 *
 * @package wp-easycart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_category_ideas' ) ) :

	/**
	 * Smart category ideas.
	 */
	final class wp_easycart_admin_category_ideas {

		/**
		 * Cached ideas ( ten minutes; forgotten when a category or product changes ).
		 */
		const TRANSIENT = 'wpec_category_ideas';

		/**
		 * User meta: when the person put the ideas strip away ( it comes back after 30 days ).
		 */
		const HIDE_META = 'wp_easycart_category_ideas_hidden';

		/**
		 * Products an idea needs today.
		 */
		const MIN = 3;

		/**
		 * Ideas shown at once.
		 */
		const MAX = 8;

		/**
		 * Smart categories after which the strip stops showing.
		 */
		const ENOUGH = 3;

		/**
		 * Round prices an "Under" idea uses.
		 */
		const LADDER = array( 5, 10, 15, 20, 25, 30, 40, 50, 75, 100, 150, 200, 250, 300, 500, 750, 1000, 1500, 2000, 2500, 5000 );

		/**
		 * Hooks ( once ).
		 */
		public static function init() {
			static $done = false;
			if ( $done ) {
				return;
			}
			$done = true;
			add_action( 'wp_ajax_ecv2_category_ideas', array( __CLASS__, 'ajax_ideas' ) );
			add_action( 'wp_ajax_ecv2_category_smart_preview', array( __CLASS__, 'ajax_preview' ) );
			add_action( 'wp_ajax_ecv2_category_ideas_hide', array( __CLASS__, 'ajax_hide' ) );
			foreach ( array( 'wpeasycart_category_added', 'wpeasycart_category_updated', 'wpeasycart_category_deleted', 'wpeasycart_product_added', 'wpeasycart_product_updated', 'wpeasycart_product_deleted', 'wp_easycart_smart_category_synced' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'forget' ) );
			}
		}

		/**
		 * Forget the cached ideas.
		 */
		public static function forget() {
			delete_transient( self::TRANSIENT );
		}

		/* ------------------------------------------------------------------ */
		/* State and vocabulary                                                */
		/* ------------------------------------------------------------------ */

		/**
		 * Can this store make categories that fill themselves?
		 *
		 * @return array state ( enabled | upsell | update | license | inactive | db ), version ( the engine's rule fields ),
		 *               desc, url.
		 */
		public static function state() {
			if ( ! class_exists( 'ec_smart_categories_support' ) || ! ec_smart_categories_support::columns_exist() ) {
				return array(
					'state'   => 'db',
					'version' => 0,
					'desc'    => __( 'Smart categories need the latest database update.', 'wp-easycart' ),
					'url'     => '',
				);
			}
			$gate    = ec_smart_categories_support::gate();
			$version = ( class_exists( 'ec_smart_categories' ) && defined( 'ec_smart_categories::FIELDS_VERSION' ) ) ? (int) constant( 'ec_smart_categories::FIELDS_VERSION' ) : ( class_exists( 'ec_smart_categories' ) ? 1 : 0 );
			$state   = ( 'enabled' === $gate['state'] && ec_smart_categories_support::enabled() ) ? 'enabled' : (string) $gate['state'];
			return array(
				'state'   => $state,
				'version' => $version,
				'desc'    => isset( $gate['desc'] ) ? (string) $gate['desc'] : '',
				'url'     => isset( $gate['url'] ) ? (string) $gate['url'] : '',
			);
		}

		/**
		 * Rule fields: the engine's ( WP EasyCart PRO ), else the same names for showing rules on a store without it.
		 *
		 * @return array key => { label, type, source? }.
		 */
		public static function fields() {
			if ( class_exists( 'ec_smart_categories' ) && method_exists( 'ec_smart_categories', 'fields' ) ) {
				$out = array();
				foreach ( ec_smart_categories::fields() as $key => $field ) {
					$out[ $key ] = array(
						'label'  => $field['label'],
						'type'   => $field['type'],
						'source' => isset( $field['source'] ) ? $field['source'] : '',
					);
				}
				return $out;
			}
			$fields = array(
				'title'        => array( __( 'Product title', 'wp-easycart' ), 'text', '' ),
				'sku'          => array( __( 'SKU', 'wp-easycart' ), 'text', '' ),
				'price'        => array( __( 'Price', 'wp-easycart' ), 'number', '' ),
				'list_price'   => array( __( 'List price', 'wp-easycart' ), 'number', '' ),
				'on_sale'      => array( __( 'On sale (list price above price)', 'wp-easycart' ), 'bool', '' ),
				'sold'         => array( __( 'Units sold', 'wp-easycart' ), 'sold', '' ),
				'rating'       => array( __( 'Average rating', 'wp-easycart' ), 'number', '' ),
				'in_stock'     => array( __( 'In stock', 'wp-easycart' ), 'bool', '' ),
				'tracked'      => array( __( 'Tracks stock', 'wp-easycart' ), 'bool', '' ),
				'stock'        => array( __( 'Stock quantity', 'wp-easycart' ), 'number', '' ),
				'weight'       => array( __( 'Weight', 'wp-easycart' ), 'number', '' ),
				'manufacturer' => array( __( 'Manufacturer', 'wp-easycart' ), 'select', 'manufacturers' ),
				'category'     => array( __( 'In category', 'wp-easycart' ), 'select', 'categories' ),
				'kind'         => array( __( 'Made as', 'wp-easycart' ), 'kind', 'kinds' ),
				'added'        => array( __( 'Date added', 'wp-easycart' ), 'days', '' ),
				'active'       => array( __( 'Active in store', 'wp-easycart' ), 'bool', '' ),
				'download'     => array( __( 'Downloadable', 'wp-easycart' ), 'bool', '' ),
				'subscription' => array( __( 'Subscription', 'wp-easycart' ), 'bool', '' ),
			);
			$out    = array();
			foreach ( $fields as $key => $row ) {
				$out[ $key ] = array(
					'label'  => $row[0],
					'type'   => $row[1],
					'source' => $row[2],
				);
			}
			return $out;
		}

		/**
		 * Operators by field type ( the engine's, else the same words ).
		 *
		 * @return array
		 */
		public static function ops() {
			if ( class_exists( 'ec_smart_categories' ) && method_exists( 'ec_smart_categories', 'ops' ) ) {
				return ec_smart_categories::ops();
			}
			return array(
				'text'   => array(
					'contains'     => __( 'contains', 'wp-easycart' ),
					'not_contains' => __( 'does not contain', 'wp-easycart' ),
					'starts'       => __( 'starts with', 'wp-easycart' ),
					'eq'           => __( 'is exactly', 'wp-easycart' ),
				),
				'number' => array(
					'eq'  => __( 'is', 'wp-easycart' ),
					'lt'  => __( 'is less than', 'wp-easycart' ),
					'gt'  => __( 'is greater than', 'wp-easycart' ),
					'gte' => __( 'is at least', 'wp-easycart' ),
					'lte' => __( 'is at most', 'wp-easycart' ),
				),
				'select' => array(
					'is'     => __( 'is', 'wp-easycart' ),
					'is_not' => __( 'is not', 'wp-easycart' ),
				),
				'days'   => array(
					'within' => __( 'within the last … days', 'wp-easycart' ),
					'older'  => __( 'more than … days ago', 'wp-easycart' ),
				),
				'bool'   => array(
					'yes' => __( 'yes', 'wp-easycart' ),
					'no'  => __( 'no', 'wp-easycart' ),
				),
				'sold'   => array(
					'd30'  => __( 'in the last 30 days, at least', 'wp-easycart' ),
					'd90'  => __( 'in the last 90 days, at least', 'wp-easycart' ),
					'd365' => __( 'in the last year, at least', 'wp-easycart' ),
				),
				'kind'   => array(
					'is'     => __( 'is', 'wp-easycart' ),
					'is_not' => __( 'is not', 'wp-easycart' ),
				),
			);
		}

		/**
		 * Value lists for select fields ( the engine's, else read here for showing rules ).
		 *
		 * @return array source => list of { value, label }.
		 */
		public static function sources() {
			global $wpdb;
			static $cache = null;
			if ( null !== $cache ) {
				return $cache;
			}
			if ( class_exists( 'ec_smart_categories' ) && method_exists( 'ec_smart_categories', 'sources' ) ) {
				$sources = ec_smart_categories::sources();
			} else {
				$sources = array(
					'manufacturers' => $wpdb->get_results( 'SELECT manufacturer_id AS value, name AS label FROM ec_manufacturer ORDER BY name' ),
					'categories'    => $wpdb->get_results( 'SELECT category_id AS value, category_name AS label FROM ec_category ORDER BY category_name' ),
					'options'       => array(),
					'kinds'         => array(),
				);
			}
			foreach ( $sources as $key => $rows ) {
				$clean = array();
				foreach ( (array) $rows as $row ) {
					$row     = (object) $row;
					$clean[] = array(
						'value' => (string) $row->value,
						'label' => wp_specialchars_decode( wp_unslash( (string) $row->label ), ENT_QUOTES ),
					);
				}
				$sources[ $key ] = $clean;
			}
			$cache = $sources;
			return $sources;
		}

		/**
		 * The words a rule reads as, keyed "field:op" ( or "field" ), %s = the value. The browser builds the same sentences.
		 *
		 * @return array
		 */
		public static function words() {
			return array(
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'added:within'        => __( 'added in the last %s days', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'added:older'         => __( 'added more than %s days ago', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'sold:d30'            => __( 'with at least %s sold in the last 30 days', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'sold:d90'            => __( 'with at least %s sold in the last 90 days', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'sold:d365'           => __( 'with at least %s sold in the last year', 'wp-easycart' ),
				'on_sale:yes'         => __( 'on sale', 'wp-easycart' ),
				'on_sale:no'          => __( 'not on sale', 'wp-easycart' ),
				'in_stock:yes'        => __( 'in stock', 'wp-easycart' ),
				'in_stock:no'         => __( 'out of stock', 'wp-easycart' ),
				'tracked:yes'         => __( 'counting their stock', 'wp-easycart' ),
				'tracked:no'          => __( 'not counting their stock', 'wp-easycart' ),
				'active:no'           => __( 'hidden from the store', 'wp-easycart' ),
				'download:yes'        => __( 'downloadable', 'wp-easycart' ),
				'download:no'         => __( 'not downloadable', 'wp-easycart' ),
				'subscription:yes'    => __( 'sold as subscriptions', 'wp-easycart' ),
				'subscription:no'     => __( 'not subscriptions', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'price:lte'           => __( 'costing %s or less', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'price:lt'            => __( 'costing less than %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'price:gte'           => __( 'costing %s or more', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'price:gt'            => __( 'costing more than %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'price:eq'            => __( 'costing %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'rating:gte'          => __( 'rated %s stars or more', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'stock:lte'           => __( 'with %s or fewer left', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'stock:gte'           => __( 'with at least %s left', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'manufacturer:is'     => __( 'made by %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'manufacturer:is_not' => __( 'not made by %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'category:is'         => __( 'in %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'category:is_not'     => __( 'not in %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'option_set:is'       => __( 'with the option set %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'option_set:is_not'   => __( 'without the option set %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'kind:is'             => __( 'made as %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'kind:is_not'         => __( 'not made as %s', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'title:contains'      => __( 'whose title contains “%s”', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'title:not_contains'  => __( 'whose title doesn’t contain “%s”', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'title:starts'        => __( 'whose title starts with “%s”', 'wp-easycart' ),
				/* translators: %s: the value the rule compares with, such as 30, $25 or a brand. */
				'title:eq'            => __( 'titled “%s”', 'wp-easycart' ),
				/* translators: 1: field such as SKU, 2: operator such as "is less than", 3: the value. */
				'generic'             => __( 'whose %1$s %2$s %3$s', 'wp-easycart' ),
				/* translators: %s: the rules, such as "costing $25 or less and in stock". */
				'products'            => __( 'Products %s.', 'wp-easycart' ),
				'and'                 => __( 'and', 'wp-easycart' ),
				'or'                  => __( 'or', 'wp-easycart' ),
				'all_products'        => __( 'Every active product.', 'wp-easycart' ),
				'none'                => __( 'No rules yet.', 'wp-easycart' ),
			);
		}

		/**
		 * The sentence a set of rules reads as ( "Products costing $25 or less and in stock." ).
		 *
		 * @param array $rules { mode, rules } ( or the stored JSON ).
		 * @return string Plain text.
		 */
		public static function sentence( $rules ) {
			if ( is_string( $rules ) ) {
				$rules = class_exists( 'ec_smart_categories_support' ) ? ec_smart_categories_support::decode_rules( $rules ) : array();
			}
			$list   = isset( $rules['rules'] ) && is_array( $rules['rules'] ) ? $rules['rules'] : array();
			$words  = self::words();
			$fields = self::fields();
			$ops    = self::ops();
			$parts  = array();
			$source = null;
			foreach ( $list as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['f'], $rule['o'] ) || ! isset( $fields[ $rule['f'] ] ) ) {
					continue;
				}
				if ( 'active' === $rule['f'] && 'yes' === $rule['o'] ) {
					continue; /* every idea limits itself to active products; saying so adds nothing */
				}
				$field = $fields[ $rule['f'] ];
				$value = isset( $rule['v'] ) ? (string) $rule['v'] : '';
				if ( in_array( $field['type'], array( 'select', 'kind' ), true ) ) {
					if ( null === $source ) {
						$source = self::sources();
					}
					foreach ( isset( $source[ $field['source'] ] ) ? $source[ $field['source'] ] : array() as $row ) {
						if ( (string) $row['value'] === $value ) {
							$value = $row['label'];
							break;
						}
					}
				} elseif ( 'price' === $rule['f'] && is_numeric( $value ) ) {
					$value = self::money( (float) $value );
				}
				$key = $rule['f'] . ':' . $rule['o'];
				if ( isset( $words[ $key ] ) ) {
					$parts[] = sprintf( $words[ $key ], $value );
				} else {
					$op      = isset( $ops[ $field['type'] ][ $rule['o'] ] ) ? $ops[ $field['type'] ][ $rule['o'] ] : $rule['o'];
					$parts[] = trim( sprintf( $words['generic'], function_exists( 'mb_strtolower' ) ? mb_strtolower( $field['label'] ) : strtolower( $field['label'] ), $op, 'bool' === $field['type'] ? '' : $value ) );
				}
			}
			if ( ! $parts ) {
				return $list ? $words['all_products'] : $words['none'];
			}
			$join = ( isset( $rules['mode'] ) && 'any' === $rules['mode'] ) ? $words['or'] : $words['and'];
			$last = array_pop( $parts );
			$text = $parts ? implode( ', ', $parts ) . ' ' . $join . ' ' . $last : $last;
			return sprintf( $words['products'], $text );
		}

		/**
		 * An amount in the store's money, without cents when it is whole ( $25, 19,90 € ).
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		public static function money( $amount ) {
			$whole = abs( $amount - round( $amount ) ) < 0.005;
			if ( function_exists( 'wp_easycart_admin_money_text' ) ) {
				return wp_easycart_admin_money_text( $amount, $whole ? 0 : null );
			}
			return '$' . number_format( $amount, $whole ? 0 : 2 );
		}

		/**
		 * The rules' smallest WP EasyCart PRO rule vocabulary ( 2 for the 6.0.7 fields and operators ).
		 *
		 * @param array $rules { mode, rules }.
		 * @return int
		 */
		public static function needs( $rules ) {
			foreach ( isset( $rules['rules'] ) ? (array) $rules['rules'] : array() as $rule ) {
				if ( in_array( isset( $rule['f'] ) ? $rule['f'] : '', array( 'sold', 'rating', 'in_stock', 'tracked', 'kind' ), true ) || in_array( isset( $rule['o'] ) ? $rule['o'] : '', array( 'gte', 'lte' ), true ) ) {
					return 2;
				}
			}
			return 1;
		}

		/* ------------------------------------------------------------------ */
		/* Ideas                                                               */
		/* ------------------------------------------------------------------ */

		/**
		 * The store's ideas, strongest first ( cached ten minutes ).
		 *
		 * @param bool $fresh Work them out again.
		 * @return array List of { id, name, why, icon, rules, count, sample, needs, season }.
		 */
		public static function ideas( $fresh = false ) {
			$cached = $fresh ? false : get_transient( self::TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			$ideas = self::build();
			/**
			 * Smart category ideas ( 6.0.7 ).
			 *
			 * @since 6.0.7
			 * @param array $ideas List of { id, name, why, icon, rules, count, sample, needs, season }.
			 */
			$ideas = array_slice( array_values( (array) apply_filters( 'wp_easycart_category_ideas', $ideas ) ), 0, self::MAX );
			set_transient( self::TRANSIENT, $ideas, 10 * MINUTE_IN_SECONDS );
			return $ideas;
		}

		/**
		 * Work the ideas out.
		 *
		 * @return array
		 */
		private static function build() {
			global $wpdb;
			$active = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product WHERE activate_in_store = 1' );
			if ( $active < self::MIN ) {
				return array();
			}
			$taken = self::taken();
			$ideas = array();
			$in    = self::sql_in_stock();
			$on    = array(
				'f' => 'active',
				'o' => 'yes',
				'v' => '',
			);

			/* Best sellers: units on paid orders in the last 90 days, a threshold that keeps about the top 12 in stock. */
			$sold = $wpdb->get_col(
				'SELECT SUM( od.quantity ) AS q FROM ec_orderdetail od INNER JOIN ec_order o ON o.order_id = od.order_id INNER JOIN ec_orderstatus os ON os.status_id = o.orderstatus_id INNER JOIN ec_product p ON p.product_id = od.product_id WHERE os.is_approved = 1 AND p.activate_in_store = 1 AND o.order_date >= DATE_SUB( NOW(), INTERVAL 90 DAY ) AND ' . $in . ' GROUP BY od.product_id ORDER BY q DESC LIMIT 40' // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- literal SQL ( sql_in_stock() is a fixed condition ).
			);
			if ( count( $sold ) >= self::MIN ) {
				$at      = max( 1, (int) $sold[ min( 11, count( $sold ) - 1 ) ] );
				$ideas[] = self::idea(
					'best_sellers',
					__( 'Best sellers', 'wp-easycart' ),
					'chart',
					array(
						array(
							'f' => 'sold',
							'o' => 'd90',
							'v' => $at,
						),
						array(
							'f' => 'in_stock',
							'o' => 'yes',
							'v' => '',
						),
						$on,
					),
					$wpdb->prepare( 'p.activate_in_store = 1 AND ' . $in . ' AND ( SELECT COALESCE( SUM( sod.quantity ), 0 ) FROM ec_orderdetail sod INNER JOIN ec_order so ON so.order_id = sod.order_id INNER JOIN ec_orderstatus sos ON sos.status_id = so.orderstatus_id WHERE sod.product_id = p.product_id AND sos.is_approved = 1 AND so.order_date >= DATE_SUB( NOW(), INTERVAL 90 DAY ) ) >= %d', $at ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the fixed in-stock condition.
					/* translators: 1: a number of products, 2: units each sold at least. */
					__( 'Your top %1$d sellers of the last 90 days, each sold at least %2$d.', 'wp-easycart' ),
					array( $at ),
					$taken
				);
			}

			/* New arrivals: the last 30 days, else 60 or 90. */
			foreach ( array( 30, 60, 90 ) as $days ) {
				$where = $wpdb->prepare( 'p.activate_in_store = 1 AND p.added_to_db_date >= DATE_SUB( NOW(), INTERVAL %d DAY )', $days );
				if ( self::count( $where ) >= self::MIN ) {
					$ideas[] = self::idea(
						'new_arrivals',
						__( 'New arrivals', 'wp-easycart' ),
						'calendar',
						array(
							array(
								'f' => 'added',
								'o' => 'within',
								'v' => $days,
							),
							$on,
						),
						$where,
						/* translators: 1: number of products, 2: number of days. */
						__( '%1$d products were added in the last %2$d days.', 'wp-easycart' ),
						array( $days ),
						$taken
					);
					break;
				}
			}

			/* Prices: the round price under which about a third of the catalog sells, and the gift guide in season. */
			$prices = array_map( 'floatval', $wpdb->get_col( 'SELECT price FROM ec_product WHERE activate_in_store = 1 AND price > 0 AND is_subscription_item = 0 ORDER BY price ASC LIMIT 2000' ) );
			$season = self::gift_season();
			if ( count( $prices ) >= self::MIN * 2 ) {
				$under = self::round_price( $prices[ (int) floor( count( $prices ) * 0.35 ) ] );
				$gift  = max( 25, self::round_price( $prices[ (int) floor( count( $prices ) * 0.6 ) ] ) );
				if ( $season ) {
					$where = $wpdb->prepare( 'p.activate_in_store = 1 AND ' . $in . ' AND p.price > 0 AND p.price <= %f AND p.is_download = 0 AND p.is_subscription_item = 0', $gift ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the fixed in-stock condition.
					$ideas[] = self::idea(
						'gifts_under',
						/* translators: %s: a price, such as $50. */
						sprintf( __( 'Gifts under %s', 'wp-easycart' ), self::money( $gift ) ),
						'gift',
						array(
							array(
								'f' => 'price',
								'o' => 'lte',
								'v' => $gift,
							),
							array(
								'f' => 'in_stock',
								'o' => 'yes',
								'v' => '',
							),
							array(
								'f' => 'download',
								'o' => 'no',
								'v' => '',
							),
							array(
								'f' => 'subscription',
								'o' => 'no',
								'v' => '',
							),
							$on,
						),
						$where,
						/* translators: 1: number of products, 2: a price. */
						__( 'The holiday gift season is on. %1$d products cost %2$s or less.', 'wp-easycart' ),
						array( self::money( $gift ) ),
						$taken,
						true
					);
				}
				if ( ! $season || $under !== $gift ) {
					$where = $wpdb->prepare( 'p.activate_in_store = 1 AND ' . $in . ' AND p.price > 0 AND p.price <= %f', $under ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the fixed in-stock condition.
					$count = self::count( $where );
					if ( $count >= self::MIN && $count <= $active * 0.7 ) {
						$ideas[] = self::idea(
							'under_price',
							/* translators: %s: a price, such as $20. */
							sprintf( __( 'Under %s', 'wp-easycart' ), self::money( $under ) ),
							'tag',
							array(
								array(
									'f' => 'price',
									'o' => 'lte',
									'v' => $under,
								),
								array(
									'f' => 'in_stock',
									'o' => 'yes',
									'v' => '',
								),
								$on,
							),
							$where,
							/* translators: 1: number of products, 2: a price, 3: how many products the store has. */
							__( '%1$d of your %3$d products cost %2$s or less.', 'wp-easycart' ),
							array( self::money( $under ), $active ),
							$taken
						);
					}
				}
			}

			/* On sale ( two is enough ). */
			$ideas[] = self::idea(
				'on_sale',
				__( 'On sale', 'wp-easycart' ),
				'tag',
				array(
					array(
						'f' => 'on_sale',
						'o' => 'yes',
						'v' => '',
					),
					$on,
				),
				'p.activate_in_store = 1 AND p.list_price > 0 AND p.list_price > p.price',
				/* translators: %1$d: number of products. */
				__( '%1$d products have a compare-at price above their price.', 'wp-easycart' ),
				array(),
				$taken,
				false,
				2
			);

			/* Customer favourites: approved reviews averaging 4 or more. */
			$ideas[] = self::idea(
				'favourites',
				__( 'Customer favourites', 'wp-easycart' ),
				'star',
				array(
					array(
						'f' => 'rating',
						'o' => 'gte',
						'v' => 4,
					),
					$on,
				),
				'p.activate_in_store = 1 AND ( SELECT AVG( rv.rating ) FROM ec_review rv WHERE rv.product_id = p.product_id AND rv.approved = 1 ) >= 4',
				/* translators: %1$d: number of products. */
				__( '%1$d products average 4 stars or more.', 'wp-easycart' ),
				array(),
				$taken
			);

			/* Almost gone: stock counted, 1 to 5 left. */
			$ideas[] = self::idea(
				'almost_gone',
				__( 'Almost gone', 'wp-easycart' ),
				'clock',
				array(
					array(
						'f' => 'tracked',
						'o' => 'yes',
						'v' => '',
					),
					array(
						'f' => 'stock',
						'o' => 'lte',
						'v' => 5,
					),
					array(
						'f' => 'stock',
						'o' => 'gte',
						'v' => 1,
					),
					$on,
				),
				'p.activate_in_store = 1 AND ( p.show_stock_quantity = 1 OR p.use_optionitem_quantity_tracking = 1 ) AND p.stock_quantity <= 5 AND p.stock_quantity >= 1',
				/* translators: %1$d: number of products. */
				__( '%1$d products have 5 or fewer left.', 'wp-easycart' ),
				array(),
				$taken
			);

			/* Brands: the two with the most products and no category of their name. */
			$brands = $wpdb->get_results( 'SELECT m.manufacturer_id, m.name, COUNT(*) AS n FROM ec_product p INNER JOIN ec_manufacturer m ON m.manufacturer_id = p.manufacturer_id WHERE p.activate_in_store = 1 GROUP BY m.manufacturer_id, m.name HAVING n >= ' . (int) self::MIN . ' ORDER BY n DESC LIMIT 6' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- an integer constant.
			$made   = 0;
			foreach ( (array) $brands as $brand ) {
				$name = trim( wp_specialchars_decode( wp_unslash( (string) $brand->name ), ENT_QUOTES ) );
				if ( '' === $name || isset( $taken['names'][ self::key( $name ) ] ) || $made >= 2 ) {
					continue;
				}
				$idea = self::idea(
					'brand_' . (int) $brand->manufacturer_id,
					$name,
					'brand',
					array(
						array(
							'f' => 'manufacturer',
							'o' => 'is',
							'v' => (int) $brand->manufacturer_id,
						),
						$on,
					),
					$wpdb->prepare( 'p.activate_in_store = 1 AND p.manufacturer_id = %d', (int) $brand->manufacturer_id ),
					/* translators: %1$d: number of products. */
					__( '%1$d products from this brand, and no category for it yet.', 'wp-easycart' ),
					array(),
					$taken
				);
				if ( $idea ) {
					$ideas[] = $idea;
					++$made;
				}
			}

			/* Words many titles share ( Mugs, Candles ): never a category's name, a brand, or a word every product has. */
			foreach ( self::title_words( $active, $taken, $brands ) as $word ) {
				$ideas[] = self::idea(
					'word_' . sanitize_key( $word['match'] ),
					$word['name'],
					'search',
					array(
						array(
							'f' => 'title',
							'o' => 'contains',
							'v' => $word['match'],
						),
						$on,
					),
					$wpdb->prepare( 'p.activate_in_store = 1 AND p.title LIKE %s', '%' . $wpdb->esc_like( $word['match'] ) . '%' ),
					/* translators: 1: number of products, 2: a word from their titles. */
					__( '%1$d product titles mention “%2$s”.', 'wp-easycart' ),
					array( $word['match'] ),
					$taken
				);
			}

			/* Kinds of product made in the product builder ( eBooks, tickets ). */
			if ( self::kind_column() ) {
				$kinds = $wpdb->get_results( "SELECT product_kind, MAX( product_kind_label ) AS label, COUNT(*) AS n FROM ec_product WHERE activate_in_store = 1 AND product_kind != '' GROUP BY product_kind HAVING n >= " . (int) self::MIN . ' ORDER BY n DESC LIMIT 2' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- an integer constant.
				foreach ( (array) $kinds as $kind ) {
					$label = trim( wp_unslash( (string) $kind->label ) );
					$label = '' !== $label ? $label : self::kind_name( $kind->product_kind );
					if ( '' === $label ) {
						continue;
					}
					$label = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 ) : ucfirst( $label );
					$ideas[] = self::idea(
						'kind_' . sanitize_key( $kind->product_kind ),
						$label,
						'products',
						array(
							array(
								'f' => 'kind',
								'o' => 'is',
								'v' => sanitize_key( $kind->product_kind ),
							),
							$on,
						),
						$wpdb->prepare( 'p.activate_in_store = 1 AND p.product_kind = %s', sanitize_key( $kind->product_kind ) ),
						/* translators: 1: number of products, 2: a product type, such as eBook. */
						__( '%1$d products were made as %2$s.', 'wp-easycart' ),
						array( $label ),
						$taken
					);
				}
			}

			/* Downloads and subscriptions. */
			$ideas[] = self::idea(
				'downloads',
				__( 'Instant downloads', 'wp-easycart' ),
				'download',
				array(
					array(
						'f' => 'download',
						'o' => 'yes',
						'v' => '',
					),
					$on,
				),
				'p.activate_in_store = 1 AND p.is_download = 1',
				/* translators: %1$d: number of products. */
				__( '%1$d products download right after checkout.', 'wp-easycart' ),
				array(),
				$taken
			);
			$ideas[] = self::idea(
				'subscriptions',
				__( 'Memberships & subscriptions', 'wp-easycart' ),
				'update',
				array(
					array(
						'f' => 'subscription',
						'o' => 'yes',
						'v' => '',
					),
					$on,
				),
				'p.activate_in_store = 1 AND p.is_subscription_item = 1',
				/* translators: %1$d: number of products. */
				__( '%1$d products renew every month or year.', 'wp-easycart' ),
				array(),
				$taken
			);

			return array_values( array_filter( $ideas ) );
		}

		/**
		 * One idea, or null when it would hold too few products or the store has it already.
		 *
		 * @param string $id     Idea.
		 * @param string $name   Category name.
		 * @param string $icon   Icon key.
		 * @param array  $rules  Rules.
		 * @param string $where  SQL over ec_product p that the rules mean ( prepared ).
		 * @param string $why    Why, %1$d = the count, then $args.
		 * @param array  $args   More values for $why.
		 * @param array  $taken  taken().
		 * @param bool   $season A seasonal idea.
		 * @param int    $min    Products it needs.
		 * @return array|null
		 */
		private static function idea( $id, $name, $icon, $rules, $where, $why, $args, $taken, $season = false, $min = self::MIN ) {
			$rules = array(
				'mode'  => 'all',
				'rules' => array_values( $rules ),
			);
			if ( isset( $taken['names'][ self::key( $name ) ] ) || isset( $taken['rules'][ self::signature( $rules ) ] ) ) {
				return null;
			}
			$count = self::count( $where );
			if ( $count < $min ) {
				return null;
			}
			return array(
				'id'     => $id,
				'name'   => $name,
				'why'    => vsprintf( $why, array_merge( array( $count ), $args ) ),
				'icon'   => $icon,
				'rules'  => $rules,
				'count'  => $count,
				'sample' => self::sample( $where ),
				'needs'  => self::needs( $rules ),
				'season' => $season,
			);
		}

		/**
		 * Products that match.
		 *
		 * @param string $where Prepared SQL over ec_product p.
		 * @return int
		 */
		private static function count( $where ) {
			global $wpdb;
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_product p WHERE ' . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared by the caller.
		}

		/**
		 * A few of them: title and picture.
		 *
		 * @param string $where Prepared SQL over ec_product p.
		 * @return array
		 */
		private static function sample( $where ) {
			global $wpdb;
			$rows = $wpdb->get_results( 'SELECT p.product_id, p.title, p.image1, p.product_images, p.use_optionitem_images FROM ec_product p WHERE ' . $where . ' ORDER BY p.added_to_db_date DESC LIMIT 4' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared by the caller.
			$out  = array();
			foreach ( (array) $rows as $row ) {
				$out[] = array(
					'id'    => (int) $row->product_id,
					'title' => wp_specialchars_decode( wp_unslash( (string) $row->title ), ENT_QUOTES ),
					'image' => function_exists( 'wp_easycart_admin_catalog_v2_product_thumb' ) ? (string) wp_easycart_admin_catalog_v2_product_thumb( $row ) : '',
				);
			}
			return $out;
		}

		/**
		 * The store's category names and smart rules, so an idea it has already is left out.
		 *
		 * @return array names ( key => true ), rules ( signature => true ).
		 */
		private static function taken() {
			global $wpdb;
			$smart = class_exists( 'ec_smart_categories_support' ) && ec_smart_categories_support::columns_exist();
			$rows  = $wpdb->get_results( 'SELECT category_name' . ( $smart ? ', smart_mode, smart_rules' : '' ) . ' FROM ec_category' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- literal columns.
			$out   = array(
				'names' => array(),
				'rules' => array(),
			);
			foreach ( (array) $rows as $row ) {
				$out['names'][ self::key( wp_specialchars_decode( wp_unslash( (string) $row->category_name ), ENT_QUOTES ) ) ] = true;
				if ( $smart && ! empty( $row->smart_mode ) ) {
					$out['rules'][ self::signature( ec_smart_categories_support::decode_rules( $row->smart_rules ) ) ] = true;
				}
			}
			return $out;
		}

		/**
		 * A name as compared ( lower case, letters and digits only, a trailing s off ).
		 *
		 * @param string $name Name.
		 * @return string
		 */
		private static function key( $name ) {
			$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $name ) : strtolower( (string) $name );
			$name = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $name );
			return ( strlen( $name ) > 3 ) ? (string) preg_replace( '/s$/', '', $name ) : $name;
		}

		/**
		 * Rules as compared ( order and the active rule left out ).
		 *
		 * @param array $rules { mode, rules }.
		 * @return string
		 */
		public static function signature( $rules ) {
			$list = array();
			foreach ( isset( $rules['rules'] ) ? (array) $rules['rules'] : array() as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['f'], $rule['o'] ) || ( 'active' === $rule['f'] && 'yes' === $rule['o'] ) ) {
					continue;
				}
				$value  = isset( $rule['v'] ) ? (string) $rule['v'] : '';
				$value  = is_numeric( $value ) ? (string) (float) $value : strtolower( $value );
				$list[] = $rule['f'] . ':' . $rule['o'] . ':' . $value;
			}
			sort( $list );
			return ( isset( $rules['mode'] ) && 'any' === $rules['mode'] ? 'any' : 'all' ) . '|' . implode( '|', $list );
		}

		/**
		 * In stock: stock not counted, or some left ( the engine's in_stock rule ).
		 *
		 * @return string SQL over ec_product p.
		 */
		private static function sql_in_stock() {
			return '( ( p.show_stock_quantity = 0 AND p.use_optionitem_quantity_tracking = 0 ) OR p.stock_quantity > 0 )';
		}

		/**
		 * The round price at or above an amount.
		 *
		 * @param float $amount Amount.
		 * @return int
		 */
		private static function round_price( $amount ) {
			foreach ( self::LADDER as $step ) {
				if ( $amount <= $step ) {
					return $step;
				}
			}
			return (int) ( ceil( $amount / 1000 ) * 1000 );
		}

		/**
		 * November 1 to December 24 in the site's time zone.
		 *
		 * @return bool
		 */
		public static function gift_season() {
			$today = (int) current_time( 'md' );
			/**
			 * Whether the holiday gift guide idea is in season.
			 *
			 * @since 6.0.7
			 * @param bool $season November 1 to December 24.
			 */
			return (bool) apply_filters( 'wp_easycart_category_ideas_gift_season', $today >= 1101 && $today <= 1224 );
		}

		/**
		 * Does ec_product have the product builder's kind ( DB 137 )?
		 *
		 * @return bool
		 */
		private static function kind_column() {
			static $ready = null;
			if ( null === $ready ) {
				global $wpdb;
				$ready = (bool) $wpdb->get_var( "SHOW COLUMNS FROM ec_product LIKE 'product_kind'" );
			}
			return $ready;
		}

		/**
		 * A product builder kind's name.
		 *
		 * @param string $id Kind.
		 * @return string
		 */
		private static function kind_name( $id ) {
			if ( class_exists( 'wp_easycart_admin_product_builder' ) && method_exists( 'wp_easycart_admin_product_builder', 'kinds' ) ) {
				foreach ( (array) wp_easycart_admin_product_builder::kinds() as $kind ) {
					if ( isset( $kind['id'], $kind['name'] ) && $kind['id'] === $id ) {
						return (string) $kind['name'];
					}
				}
			}
			return '';
		}

		/**
		 * Words three or more active titles share that are not already a category, a brand or a word most products have
		 * ( D8: English common words are skipped; short words in every language ).
		 *
		 * @param int   $active Active products.
		 * @param array $taken  taken().
		 * @param array $brands Brand rows.
		 * @return array At most two of { match, name }.
		 */
		private static function title_words( $active, $taken, $brands ) {
			global $wpdb;
			$skip = array_flip( explode( ' ', 'with from your this that pack piece pieces size small medium large extra the and for set new item items product products gift gifts black white blue green grey gray brown pink purple yellow orange gold silver edition deluxe premium classic style each pair inch inches over under more best' ) );
			foreach ( (array) $brands as $brand ) {
				foreach ( preg_split( '/\s+/', strtolower( (string) $brand->name ) ) as $part ) {
					$skip[ $part ] = 1;
				}
			}
			$titles = $wpdb->get_col( 'SELECT title FROM ec_product WHERE activate_in_store = 1 ORDER BY product_id DESC LIMIT 2000' );
			$count  = array();
			$forms  = array();
			foreach ( (array) $titles as $title ) {
				$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( wp_strip_all_tags( wp_unslash( (string) $title ) ) ) : strtolower( wp_strip_all_tags( wp_unslash( (string) $title ) ) );
				$seen  = array();
				foreach ( preg_split( '/[^\p{L}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
					$len = function_exists( 'mb_strlen' ) ? mb_strlen( $word ) : strlen( $word );
					if ( $len < 4 || isset( $skip[ $word ] ) ) {
						continue;
					}
					$stem = self::key( $word );
					if ( isset( $seen[ $stem ] ) ) {
						continue;
					}
					$seen[ $stem ]           = true;
					$count[ $stem ]          = isset( $count[ $stem ] ) ? $count[ $stem ] + 1 : 1;
					$forms[ $stem ][ $word ] = isset( $forms[ $stem ][ $word ] ) ? $forms[ $stem ][ $word ] + 1 : 1;
				}
			}
			arsort( $count );
			$out = array();
			foreach ( $count as $stem => $n ) {
				if ( $n < self::MIN || count( $out ) >= 2 ) {
					break;
				}
				if ( $n > $active * 0.6 || isset( $taken['names'][ $stem ] ) ) {
					continue;
				}
				/* The shortest form matches them all ( "mug" finds Mug and Mugs ); the name is the longest, the plural when titles use one. */
				$all = array_keys( $forms[ $stem ] );
				usort(
					$all,
					function ( $a, $b ) {
						return strlen( $a ) - strlen( $b );
					}
				);
				$match = $all[0];
				$name  = end( $all );
				$out[] = array(
					'match' => $match,
					'name'  => function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ) : ucfirst( $name ),
				);
			}
			return $out;
		}

		/* ------------------------------------------------------------------ */
		/* Browser                                                             */
		/* ------------------------------------------------------------------ */

		/**
		 * What the new category window and the editor's rule builder read ( window.wpeasycart_category_smart ).
		 *
		 * @return array
		 */
		public static function js_data() {
			$state = self::state();
			$plan  = class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : 'Pro';
			$trial = class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'offers_trial' ) && wp_easycart_admin_edition::offers_trial();
			return array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'wp-easycart-ecv2-inline-update' ),
				'state'    => $state['state'],
				'version'  => $state['version'],
				'desc'     => $state['desc'],
				'url'      => $state['url'],
				'plan'     => $plan,
				'trial'    => $trial,
				'fields'   => self::fields(),
				'ops'      => self::ops(),
				'sources'  => self::sources(),
				'words'    => self::words(),
				'money'    => function_exists( 'wp_easycart_admin_money_format' ) ? wp_easycart_admin_money_format() : array(),
				'i18n'     => array(
					'pick_title'    => __( 'I’ll pick them', 'wp-easycart' ),
					'pick_desc'     => __( 'Choose each product yourself. Good for Staff picks or a collection you curate.', 'wp-easycart' ),
					'smart_title'   => __( 'Fill it automatically', 'wp-easycart' ),
					'smart_desc'    => __( 'Set a rule once. Products join and leave as their price, stock, sales or date change.', 'wp-easycart' ),
					'how'           => __( 'How do products get into it?', 'wp-easycart' ),
					'ideas'         => __( 'Ideas for your store', 'wp-easycart' ),
					'ideas_hint'    => __( 'Worked out from your products and the last 90 days of orders', 'wp-easycart' ),
					'ideas_none'    => __( 'No ideas yet: add a few more products, or build your own rule below.', 'wp-easycart' ),
					'own'           => __( 'Build your own', 'wp-easycart' ),
					'match'         => __( 'Include products that match', 'wp-easycart' ),
					'all'           => __( 'all', 'wp-easycart' ),
					'any'           => __( 'any', 'wp-easycart' ),
					'of_these'      => __( 'of these rules:', 'wp-easycart' ),
					'add_rule'      => __( 'Add a rule', 'wp-easycart' ),
					'remove_rule'   => __( 'Remove this rule', 'wp-easycart' ),
					'days'          => __( 'days', 'wp-easycart' ),
					'match_now'     => __( 'products match right now', 'wp-easycart' ),
					'match_note'    => __( 'Checked again whenever a product is saved and once an hour.', 'wp-easycart' ),
					'match_free'    => __( 'Today’s count. With Pro the category keeps itself up to date.', 'wp-easycart' ),
					'both'          => __( 'Also keep products I add by hand', 'wp-easycart' ),
					'locked'        => __( 'Categories that fill themselves are part of Pro.', 'wp-easycart' ),
					'locked_hint'   => __( 'You can still create this category and pick its products yourself.', 'wp-easycart' ),
					'trial'         => __( 'Try Pro free', 'wp-easycart' ),
					/* translators: %s: plan name ( Pro/Premium, Pro or Premium ). */
					'plans'         => sprintf( __( 'See %s', 'wp-easycart' ), class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::plan_name() : 'Pro' ),
					'update'        => __( 'Update WP EasyCart PRO to use this idea.', 'wp-easycart' ),
					'update_btn'    => __( 'Update', 'wp-easycart' ),
					'need_rule'     => __( 'Add a rule, or pick an idea above.', 'wp-easycart' ),
					'pick_products' => __( 'Create and pick products', 'wp-easycart' ),
					'in_season'     => __( 'In season', 'wp-easycart' ),
					'start_idea'    => __( 'Start from an idea', 'wp-easycart' ),
					'loading'       => __( 'Working out ideas from your store…', 'wp-easycart' ),
					'rules_dropped' => __( 'Your rules will be replaced by this idea’s.', 'wp-easycart' ),
				),
			);
		}

		/**
		 * The script and its data ( the categories list and the category editor ).
		 */
		public static function enqueue() {
			$js = plugins_url( 'wp-easycart/admin/js/', EC_PLUGIN_DIRECTORY );
			wp_enqueue_script( 'wp_easycart_admin_category_smart_v2_js', $js . 'category-smart-v2.js', array( 'jquery' ), EC_CURRENT_VERSION, true );
			wp_localize_script( 'wp_easycart_admin_category_smart_v2_js', 'wpeasycart_category_smart', self::js_data() );
		}

		/**
		 * The ideas strip above the categories list ( three ideas, Not now for 30 days per person, gone once the store has
		 * three smart categories ).
		 */
		public static function print_strip() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
				return;
			}
			$hidden = (int) get_user_meta( get_current_user_id(), self::HIDE_META, true );
			if ( $hidden && $hidden > time() - 30 * DAY_IN_SECONDS ) {
				return;
			}
			if ( class_exists( 'ec_smart_categories_support' ) && ec_smart_categories_support::count_smart() >= self::ENOUGH ) {
				return;
			}
			$ideas = array_slice( self::ideas(), 0, 3 );
			if ( ! $ideas ) {
				return;
			}
			?>
			<div class="eccat-ideas-strip" id="eccat_ideas_strip" role="region" aria-labelledby="eccat_ideas_strip_title">
				<span class="eccat-ideas-strip-mark" aria-hidden="true"><span class="dashicons dashicons-superhero-alt"></span></span>
				<div class="eccat-ideas-strip-text">
					<b id="eccat_ideas_strip_title"><?php esc_html_e( 'Categories that fill themselves', 'wp-easycart' ); ?></b>
					<span><?php esc_html_e( 'Ideas from your catalog. Products join and leave on their own.', 'wp-easycart' ); ?></span>
				</div>
				<div class="eccat-ideas-strip-list">
					<?php foreach ( $ideas as $idea ) : ?>
						<button type="button" class="eccat-ideas-pill" onclick="ecv2_catalog.new_category( 0, this, { idea: '<?php echo esc_js( $idea['id'] ); ?>' } ); return false;" title="<?php echo esc_attr( $idea['why'] ); ?>"><?php echo esc_html( $idea['name'] ); ?> <em><?php echo esc_html( number_format_i18n( $idea['count'] ) ); ?></em></button>
					<?php endforeach; ?>
					<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost" onclick="ecv2_catalog.new_category( 0, this, { smart: true } ); return false;"><?php esc_html_e( 'More ideas', 'wp-easycart' ); ?></button>
					<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-ghost" id="eccat_ideas_strip_hide"><?php esc_html_e( 'Not now', 'wp-easycart' ); ?></button>
				</div>
			</div>
			<?php
		}

		/* ------------------------------------------------------------------ */
		/* AJAX                                                                */
		/* ------------------------------------------------------------------ */

		/**
		 * AJAX ecv2_category_ideas: the ideas ( and whether this store can make them ).
		 */
		public static function ajax_ideas() {
			ecv2_category_guard();
			$state = self::state();
			wp_send_json_success(
				array(
					'ideas'   => self::ideas( ! empty( $_POST['fresh'] ) ),
					'state'   => $state['state'],
					'version' => $state['version'],
				)
			);
		}

		/**
		 * AJAX ecv2_category_smart_preview: what a set of rules matches now ( WP EasyCart PRO's engine ).
		 */
		public static function ajax_preview() {
			ecv2_category_guard();
			if ( ! class_exists( 'ec_smart_categories_support' ) || ! ec_smart_categories_support::enabled() || ! class_exists( 'ec_smart_categories' ) ) {
				wp_send_json_error( array( 'message' => class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::requires_text( __( 'Smart mode for categories', 'wp-easycart' ), 'pro' ) : '' ) );
			}
			$rules  = json_decode( isset( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : '{}', true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, cleaned by ec_smart_categories::sanitize_rules() inside preview().
			$pv     = ec_smart_categories::preview( is_array( $rules ) ? $rules : array(), isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0, 6 );
			$sample = array();
			foreach ( $pv['sample'] as $row ) {
				$sample[] = array(
					'id'     => (int) $row->product_id,
					'title'  => wp_specialchars_decode( wp_unslash( (string) $row->title ), ENT_QUOTES ),
					'image'  => function_exists( 'wp_easycart_admin_catalog_v2_product_thumb' ) ? (string) wp_easycart_admin_catalog_v2_product_thumb( $row ) : '',
					'active' => (bool) $row->activate_in_store,
				);
			}
			wp_send_json_success(
				array(
					'count'       => (int) $pv['count'],
					'sample'      => $sample,
					'empty_rules' => ! empty( $pv['empty_rules'] ),
				)
			);
		}

		/**
		 * AJAX ecv2_category_ideas_hide: Not now on the ideas strip ( 30 days, this person ).
		 */
		public static function ajax_hide() {
			ecv2_category_guard();
			update_user_meta( get_current_user_id(), self::HIDE_META, time() );
			wp_send_json_success();
		}
	}

	wp_easycart_admin_category_ideas::init();

endif;
