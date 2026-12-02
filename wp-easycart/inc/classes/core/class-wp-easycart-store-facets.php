<?php
/**
 * Store facets ( 6.0.9, S2 of the product sections and filters plan, D8–D11 / D14 ).
 *
 * The filter engine behind the store page's filter panel ( wp_easycart_store_filters ), shared so the Elementor Shop widget and the
 * 6.1 Modern catalog can draw from it. While the panel's new look is on ( `active()` ), or for a list that asks for it whatever the look
 * ( `ec_filter::$facets` true: the Elementor Shop widget, whose category or manufacturer is `ec_filter::$scope_sql` ), ec_filter hands it
 * the filters:
 *
 * - Option choices: OR within an option set, AND across sets ( D10 ), on one switched-on variation ( Navy and M = a variation that is
 *   Navy and M ), as `EXISTS` on ec_optionitemquantity.
 * - Category filter groups: OR within a group, AND or OR across groups as Settings › Products says ( `group_filter_method` ).
 * - Brands ( `brands=1,2` ), price ranges ( `pricepoint=1,2`, OR'd ), a price from / to ( `price_min`, `price_max`, D9 ), all on the
 *   shopper's price ( a role price where they have one ).
 * - In stock ( `in_stock=1`, D11 ): stock not counted, or above 0; per variation for products counted that way. Backorders are not in
 *   stock.
 *
 * Counts ( D8 ): each group is counted with every other group's choices applied and its own left out, on the same list the page shows
 * ( roles, the store page's own rules, the search, the category, a pickup location ), one query a group, kept for the request.
 *
 * Filters: wp_easycart_store_facets_active, wp_easycart_store_facets_counts ( show counts ), wp_easycart_store_facets_conditions.
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_store_facets' ) ) :

	/**
	 * Store facets.
	 */
	class wp_easycart_store_facets {

		/** Counts beside the choices ( never saved = shown, D8 ). */
		const COUNTS_OPTION = 'ec_option_store_filters_counts';

		/** The In stock switch in the panel ( never saved = shown, D11 ). */
		const STOCK_OPTION = 'ec_option_store_sidebar_include_in_stock';

		/** Choices shown before Show more. */
		const MORE = 8;

		/** A group with this many choices gets a search box. */
		const FIND_AT = 12;

		/**
		 * Counts and lookups kept for the request.
		 *
		 * @var array
		 */
		private static $kept = array();

		/** Forget what this request read ( tests ). */
		public static function forget() {
			self::$kept = array();
		}

		/**
		 * The engine is on with the panel's new look ( the Classic look keeps the older filters ).
		 *
		 * @return bool
		 */
		public static function active() {
			$on = class_exists( 'wp_easycart_store_filters' ) && 'new' === wp_easycart_store_filters::look();
			/**
			 * The store filters' engine ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool $on True with the panel's new look.
			 */
			return (bool) apply_filters( 'wp_easycart_store_facets_active', $on );
		}

		/**
		 * Counts beside the choices ( D8 ).
		 *
		 * @return bool
		 */
		public static function show_counts() {
			/**
			 * Show how many products each filter choice finds ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool $show Settings › Products ( never saved = on ).
			 */
			return (bool) apply_filters( 'wp_easycart_store_facets_counts', '0' !== (string) get_option( self::COUNTS_OPTION, '1' ) );
		}

		/**
		 * The In stock switch shows in the panel.
		 *
		 * @return bool
		 */
		public static function stock_on() {
			return '0' !== (string) get_option( self::STOCK_OPTION, '1' );
		}

		/* ---------------------------------------------------------------- What is asked for */

		/**
		 * The filters on the address, with the option choices sorted into their option sets.
		 *
		 * @return array sets ( option_id => ids ), groups ( index => ids ), brands, pricepoints, price_min, price_max ( '' none ), in_stock
		 */
		public static function state() {
			$now  = wp_easycart_store_filters::current();
			$sets = array();
			if ( $now['options'] ) {
				foreach ( self::option_of( $now['options'] ) as $id => $set ) {
					$sets[ $set ][] = $id;
				}
			}
			return array(
				'sets'        => $sets,
				'groups'      => $now['groups'],
				'brands'      => $now['brands'],
				'pricepoints' => $now['pricepoints'],
				'price_min'   => $now['price_min'],
				'price_max'   => $now['price_max'],
				'in_stock'    => $now['in_stock'],
			);
		}

		/**
		 * Whether any facet is asked for.
		 *
		 * @param array $state state().
		 * @return bool
		 */
		public static function has_any( $state ) {
			return $state['sets'] || $state['groups'] || $state['brands'] || $state['pricepoints'] || '' !== $state['price_min'] || '' !== $state['price_max'] || $state['in_stock'];
		}

		/**
		 * Each choice's option set ( choices that don't exist are left out ).
		 *
		 * @param int[] $ids Choices.
		 * @return array optionitem_id => option_id
		 */
		public static function option_of( $ids ) {
			global $wpdb;
			$ids = wp_easycart_store_filters::id_list( $ids );
			if ( ! $ids ) {
				return array();
			}
			$key = 'of:' . implode( ',', $ids );
			if ( ! isset( self::$kept[ $key ] ) ) {
				$out = array();
				foreach ( (array) $wpdb->get_results( 'SELECT optionitem_id, option_id FROM ec_optionitem WHERE optionitem_id IN ( ' . implode( ',', $ids ) . ' )' ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
					$out[ (int) $row->optionitem_id ] = (int) $row->option_id;
				}
				self::$kept[ $key ] = $out;
			}
			return self::$kept[ $key ];
		}

		/* ---------------------------------------------------------------- SQL */

		/**
		 * The shopper's price: a role price where they have one, else the product's. In cents: prices are single-precision columns
		 * ( float(15,3) ), so $14.99 is stored as 14.98999… and would fail "at least 14.99".
		 *
		 * @return string SQL on `product`.
		 */
		public static function price_sql() {
			global $wpdb;
			$level = ( isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) && isset( $GLOBALS['ec_user']->user_level ) ) ? (string) $GLOBALS['ec_user']->user_level : '';
			if ( '' === $level ) {
				return 'ROUND( product.price, 2 )';
			}
			return $wpdb->prepare( 'ROUND( COALESCE( ( SELECT MIN( rp.role_price ) FROM ec_roleprice rp WHERE rp.product_id = product.product_id AND rp.role_label = %s ), product.price ), 2 )', $level );
		}

		/**
		 * The store's price ranges.
		 *
		 * @return array pricepoint_id => row
		 */
		public static function pricepoints() {
			global $wpdb;
			if ( ! isset( self::$kept['points'] ) ) {
				$out = array();
				foreach ( (array) $wpdb->get_results( 'SELECT * FROM ec_pricepoint ORDER BY pricepoint_order ASC, pricepoint_id ASC' ) as $row ) {
					$out[ (int) $row->pricepoint_id ] = $row;
				}
				self::$kept['points'] = $out;
			}
			return self::$kept['points'];
		}

		/**
		 * A price range as SQL on a price.
		 *
		 * @param object $row   ec_pricepoint row.
		 * @param string $price The price SQL.
		 * @return string
		 */
		public static function point_sql( $row, $price ) {
			$low  = (float) $row->low_point;
			$high = (float) $row->high_point;
			if ( ! empty( $row->is_less_than ) ) {
				return '( ' . $price . ' < ' . $high . ' )';
			}
			if ( ! empty( $row->is_greater_than ) ) {
				return '( ' . $price . ' > ' . $low . ' )';
			}
			return '( ' . $price . ' >= ' . $low . ' AND ' . $price . ' <= ' . $high . ' )';
		}

		/**
		 * One option set's choices on a variation row: in any of its five slots.
		 *
		 * @param string $alias The ec_optionitemquantity alias.
		 * @param int[]  $ids   Choices.
		 * @return string
		 */
		public static function slot_sql( $alias, $ids ) {
			$list  = implode( ',', array_map( 'intval', $ids ) );
			$parts = array();
			for ( $n = 1; $n <= 5; $n++ ) {
				$parts[] = $alias . '.optionitem_id_' . $n . ' IN ( ' . $list . ' )';
			}
			return '( ' . implode( ' OR ', $parts ) . ' )';
		}

		/**
		 * A variation in stock ( for a product counted per variation ).
		 *
		 * @param string $alias The ec_optionitemquantity alias.
		 * @return string
		 */
		public static function variant_stock_sql( $alias ) {
			return '( product.use_optionitem_quantity_tracking = 0 OR ' . $alias . '.is_stock_tracking_enabled = 0 OR ' . $alias . '.quantity > 0 )';
		}

		/**
		 * In stock: stock not counted, or above 0; a product counted per variation needs a switched-on variation in stock.
		 *
		 * @return string
		 */
		public static function stock_sql() {
			return '( ( product.use_optionitem_quantity_tracking = 0 AND ( product.show_stock_quantity = 0 OR product.stock_quantity > 0 ) ) OR ( product.use_optionitem_quantity_tracking = 1 AND EXISTS ( SELECT 1 FROM ec_optionitemquantity qs WHERE qs.product_id = product.product_id AND qs.is_enabled = 1 AND ( qs.is_stock_tracking_enabled = 0 OR qs.quantity > 0 ) ) ) )';
		}

		/**
		 * The conditions for the facets asked for, by group, each self-contained on `product`.
		 *
		 * @param array  $state  state().
		 * @param string $skip   A group to leave out ( its own count ): opt ( every option set ), opt<set>, cat ( every group ), cat<i>,
		 *                       brand, price, stock; '' none.
		 * @param string $method AND or OR across category filter groups.
		 * @return array key => SQL
		 */
		public static function conditions( $state, $skip = '', $method = 'AND' ) {
			$c     = array();
			$stock = $state['in_stock'] && 'stock' !== $skip;
			$opt   = array();
			if ( 'opt' !== $skip ) {
				foreach ( $state['sets'] as $set => $ids ) {
					if ( 'opt' . $set !== $skip && $ids ) {
						$opt[] = self::slot_sql( 'q', $ids );
					}
				}
			}
			if ( $opt ) {
				$c['opt'] = 'EXISTS ( SELECT 1 FROM ec_optionitemquantity q WHERE q.product_id = product.product_id AND q.is_enabled = 1 AND ' . implode( ' AND ', $opt ) . ( $stock ? ' AND ' . self::variant_stock_sql( 'q' ) : '' ) . ' )';
			}
			if ( $stock ) {
				$c['stock'] = self::stock_sql();
			}
			$groups = array();
			$or     = 'OR' === strtoupper( (string) $method );
			if ( 'cat' !== $skip && ! ( $or && 0 === strpos( $skip, 'cat' ) ) ) {
				foreach ( $state['groups'] as $i => $ids ) {
					if ( 'cat' . $i !== $skip && $ids ) {
						$groups[ $i ] = 'EXISTS ( SELECT 1 FROM ec_categoryitem ci WHERE ci.product_id = product.product_id AND ci.category_id IN ( ' . implode( ',', array_map( 'intval', $ids ) ) . ' ) )';
					}
				}
			}
			if ( $groups && $or ) {
				$c['cat'] = '( ' . implode( ' OR ', $groups ) . ' )';
			} else {
				foreach ( $groups as $i => $sql ) {
					$c[ 'cat' . $i ] = $sql;
				}
			}
			if ( $state['brands'] && 'brand' !== $skip ) {
				$c['brand'] = 'product.manufacturer_id IN ( ' . implode( ',', array_map( 'intval', $state['brands'] ) ) . ' )';
			}
			if ( 'price' !== $skip ) {
				$price = self::price_sql();
				$parts = array();
				if ( $state['pricepoints'] ) {
					$points = self::pricepoints();
					$any    = array();
					foreach ( $state['pricepoints'] as $id ) {
						if ( isset( $points[ $id ] ) ) {
							$any[] = self::point_sql( $points[ $id ], $price );
						}
					}
					if ( $any ) {
						$parts[] = '( ' . implode( ' OR ', $any ) . ' )';
					}
				}
				if ( '' !== $state['price_min'] ) {
					$parts[] = '( ' . $price . ' >= ' . (float) $state['price_min'] . ' )';
				}
				if ( '' !== $state['price_max'] ) {
					$parts[] = '( ' . $price . ' <= ' . (float) $state['price_max'] . ' )';
				}
				if ( $parts ) {
					$c['price'] = implode( ' AND ', $parts );
				}
			}
			/**
			 * The store filters' conditions ( 6.0.9 ), key => SQL on `product`.
			 *
			 * @since 6.0.9
			 * @param array  $c     The conditions.
			 * @param array  $state state().
			 * @param string $skip  The group being counted.
			 */
			return (array) apply_filters( 'wp_easycart_store_facets_conditions', $c, $state, $skip );
		}

		/**
		 * What ec_filter::get_where_query() appends: every condition, or all but one group while that group is counted
		 * ( `$filter->facet_skip` ), or none ( 'all' ).
		 *
		 * @param ec_filter $filter The list's filter.
		 * @return string ' AND …' or ''.
		 */
		public static function where( $filter ) {
			$skip = isset( $filter->facet_skip ) ? (string) $filter->facet_skip : '';
			if ( 'all' === $skip ) {
				return '';
			}
			$c = self::conditions( self::state(), $skip, isset( $filter->group_filter_method ) ? $filter->group_filter_method : 'AND' );
			return $c ? ' AND ' . implode( ' AND ', $c ) : '';
		}

		/* ---------------------------------------------------------------- Counts */

		/**
		 * The list's FROM and WHERE with one group left out, as ec_db::get_product_list() builds them ( the joins its WHERE needs,
		 * the shopper's role ).
		 *
		 * @param ec_filter $filter The list's filter.
		 * @param string    $skip   The group left out.
		 * @return array from, where
		 */
		public static function base( $filter, $skip ) {
			global $wpdb;
			$was                = isset( $filter->facet_skip ) ? $filter->facet_skip : '';
			$filter->facet_skip = $skip;
			$where              = (string) $filter->get_where_query();
			$joins              = (string) $filter->get_extra_left_joins();
			$filter->facet_skip = $was;
			$from               = ' FROM ec_product AS product ';
			if ( false !== strpos( $where, 'ec_roleprice.' ) ) {
				$level = ( isset( $GLOBALS['ec_user']->user_level ) ) ? (string) $GLOBALS['ec_user']->user_level : '';
				$from .= $wpdb->prepare( ' LEFT JOIN ec_roleprice ON ( ec_roleprice.product_id = product.product_id AND ec_roleprice.role_label = %s ) ', $level );
			}
			if ( false !== strpos( $where, 'manufacturer.' ) ) {
				$from .= ' LEFT JOIN ec_manufacturer AS manufacturer ON manufacturer.manufacturer_id = product.manufacturer_id ';
			}
			if ( false !== strpos( $where, 'ec_categoryitem.' ) ) {
				$from .= ' LEFT JOIN ec_categoryitem ON ec_categoryitem.product_id = product.product_id ';
			}
			$from .= $joins;
			if ( false !== strpos( $where, 'ec_menulevel1.' ) || false !== strpos( $where, 'ec_menulevel2.' ) || false !== strpos( $where, 'ec_menulevel3.' ) ) {
				$from .= ' LEFT JOIN ec_menulevel1 ON ( ec_menulevel1.menulevel1_id = product.menulevel1_id_1 OR ec_menulevel1.menulevel1_id = product.menulevel2_id_1 OR ec_menulevel1.menulevel1_id = product.menulevel3_id_1 )'
					. ' LEFT JOIN ec_menulevel2 ON ( ec_menulevel2.menulevel2_id = product.menulevel1_id_2 OR ec_menulevel2.menulevel2_id = product.menulevel2_id_2 OR ec_menulevel2.menulevel2_id = product.menulevel3_id_2 )'
					. ' LEFT JOIN ec_menulevel3 ON ( ec_menulevel3.menulevel3_id = product.menulevel1_id_3 OR ec_menulevel3.menulevel3_id = product.menulevel2_id_3 OR ec_menulevel3.menulevel3_id = product.menulevel3_id_3 ) ';
			}
			$where = trim( $where );
			if ( 0 !== stripos( $where, 'WHERE' ) ) {
				$where = 'WHERE 1 = 1 ' . $where;
			}
			$role_id = ( isset( $GLOBALS['ec_user'] ) && is_object( $GLOBALS['ec_user'] ) && ! empty( $GLOBALS['ec_user']->role_id ) ) ? (int) $GLOBALS['ec_user']->role_id : 0;
			$where  .= $role_id ? $wpdb->prepare( ' AND ( product.role_id = 0 OR product.role_id = %d ) ', $role_id ) : ' AND ( product.role_id = 0 OR product.role_id = -1 ) ';
			return array(
				'from'  => $from,
				'where' => ' ' . $where . ' ',
			);
		}

		/**
		 * How many products each choice of a group finds, with every other group's choices applied.
		 *
		 * @param ec_filter $filter The list's filter.
		 * @param string    $group  opt<set>, cat<i>, brand, price, stock.
		 * @param array     $values The group's choices ( option items, categories, brands ); unused for price and stock.
		 * @return array value => count ( price: pricepoint_id => count, plus low / high; stock: count )
		 */
		public static function counts( $filter, $group, $values = array() ) {
			global $wpdb;
			$values = wp_easycart_store_filters::id_list( $values );
			if ( ! $values && ( 0 === strpos( $group, 'opt' ) || 0 === strpos( $group, 'cat' ) ) ) {
				return array();
			}
			// Every option set's choices are on the variation being counted, so the whole option condition is left out of an option set's
			// count. The key holds the list's own FROM and WHERE: two lists on one page ( a store page and an Elementor Shop widget ) differ.
			$b     = self::base( $filter, ( 0 === strpos( $group, 'opt' ) ) ? 'opt' : $group );
			$state = self::state();
			$key   = 'c:' . $group . ':' . implode( ',', $values ) . ':' . md5( $b['from'] . $b['where'] . (string) wp_json_encode( $state ) );
			if ( isset( self::$kept[ $key ] ) ) {
				return self::$kept[ $key ];
			}
			$out = array();
			if ( 0 === strpos( $group, 'opt' ) ) {
				$set = (int) substr( $group, 3 );
				if ( $values ) {
					// The other sets ( and In stock ) are put on the variation being counted.
					$more = '';
					foreach ( $state['sets'] as $other => $ids ) {
						if ( (int) $other !== $set && $ids ) {
							$more .= ' AND ' . self::slot_sql( 'qv', $ids );
						}
					}
					if ( $state['in_stock'] ) {
						$more .= ' AND ' . self::variant_stock_sql( 'qv' );
					}
					$list = implode( ',', $values );
					$sql  = 'SELECT oi.optionitem_id AS v, COUNT( DISTINCT product.product_id ) AS n ' . $b['from']
						. ' INNER JOIN ec_optionitemquantity qv ON ( qv.product_id = product.product_id AND qv.is_enabled = 1 )'
						. ' INNER JOIN ec_optionitem oi ON ( oi.optionitem_id IN ( ' . $list . ' ) AND oi.optionitem_id IN ( qv.optionitem_id_1, qv.optionitem_id_2, qv.optionitem_id_3, qv.optionitem_id_4, qv.optionitem_id_5 ) )'
						. $b['where'] . $more . ' GROUP BY oi.optionitem_id';
					$out  = self::pairs( $wpdb->get_results( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from whole numbers and the list's own prepared WHERE.
				}
			} elseif ( 0 === strpos( $group, 'cat' ) ) {
				if ( $values ) {
					$sql = 'SELECT cg.category_id AS v, COUNT( DISTINCT product.product_id ) AS n ' . $b['from']
						. ' INNER JOIN ec_categoryitem cg ON ( cg.product_id = product.product_id AND cg.category_id IN ( ' . implode( ',', $values ) . ' ) )'
						. $b['where'] . ' GROUP BY cg.category_id';
					$out = self::pairs( $wpdb->get_results( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from whole numbers and the list's own prepared WHERE.
				}
			} elseif ( 'brand' === $group ) {
				$sql = 'SELECT product.manufacturer_id AS v, COUNT( DISTINCT product.product_id ) AS n ' . $b['from'] . $b['where']
					. ( $values ? ' AND product.manufacturer_id IN ( ' . implode( ',', $values ) . ' )' : '' ) . ' GROUP BY product.manufacturer_id';
				$out = self::pairs( $wpdb->get_results( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from whole numbers and the list's own prepared WHERE.
			} elseif ( 'price' === $group ) {
				$price = self::price_sql();
				$cols  = array( 'MIN( t.p ) AS low', 'MAX( t.p ) AS high', 'COUNT(*) AS total' );
				foreach ( self::pricepoints() as $id => $row ) {
					$cols[] = 'SUM( CASE WHEN ' . self::point_sql( $row, 't.p' ) . ' THEN 1 ELSE 0 END ) AS pp' . (int) $id;
				}
				$sql = 'SELECT ' . implode( ', ', $cols ) . ' FROM ( SELECT DISTINCT product.product_id, ' . $price . ' AS p ' . $b['from'] . $b['where'] . ' ) t';
				$row = $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from the store's price ranges and the list's own prepared WHERE.
				foreach ( self::pricepoints() as $id => $point ) {
					$out[ $id ] = isset( $row[ 'pp' . $id ] ) ? (int) $row[ 'pp' . $id ] : 0;
				}
				$out['low']  = ( isset( $row['low'] ) && null !== $row['low'] ) ? (float) $row['low'] : null;
				$out['high'] = ( isset( $row['high'] ) && null !== $row['high'] ) ? (float) $row['high'] : null;
			} elseif ( 'stock' === $group ) {
				$out['in']    = (int) $wpdb->get_var( 'SELECT COUNT( DISTINCT product.product_id ) ' . $b['from'] . $b['where'] . ' AND ' . self::stock_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the list's own prepared WHERE.
				$out['total'] = (int) $wpdb->get_var( 'SELECT COUNT( DISTINCT product.product_id ) ' . $b['from'] . $b['where'] ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the list's own prepared WHERE.
			}
			self::$kept[ $key ] = $out;
			return $out;
		}

		/**
		 * Query rows ( v, n ) as value => count.
		 *
		 * @param array $rows Rows.
		 * @return array
		 */
		private static function pairs( $rows ) {
			$out = array();
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->v ] = (int) $row->n;
			}
			return $out;
		}

		/**
		 * The products the list shows ( every page ), for tests and the Elementor Shop widget.
		 *
		 * @param ec_filter $filter The list's filter.
		 * @return int[]
		 */
		public static function product_ids( $filter ) {
			global $wpdb;
			$b = self::base( $filter, '' );
			return array_map( 'intval', (array) $wpdb->get_col( 'SELECT DISTINCT product.product_id ' . $b['from'] . $b['where'] . ' ORDER BY product.product_id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the list's own prepared WHERE.
		}

		/* ---------------------------------------------------------------- Brands */

		/**
		 * The brands the panel offers: the ones picked in Settings, else every brand with a product in the list.
		 *
		 * @param ec_filter $filter The list's filter.
		 * @param string    $picked The picked brands ( comma list ).
		 * @return array manufacturer_id => name
		 */
		public static function brands( $filter, $picked ) {
			global $wpdb;
			$ids = wp_easycart_store_filters::id_list( $picked );
			if ( ! $ids ) {
				$ids = array_keys( array_filter( self::counts( $filter, 'brand' ) ) );
			}
			$state = self::state();
			$ids   = array_values( array_unique( array_merge( $ids, $state['brands'] ) ) );
			if ( ! $ids ) {
				return array();
			}
			$out  = array();
			$rows = $wpdb->get_results( 'SELECT manufacturer_id, name FROM ec_manufacturer WHERE manufacturer_id IN ( ' . implode( ',', array_map( 'intval', $ids ) ) . ' ) ORDER BY name ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->manufacturer_id ] = (string) $row->name;
			}
			if ( wp_easycart_store_filters::id_list( $picked ) ) {
				$order = array();
				foreach ( $ids as $id ) {
					if ( isset( $out[ $id ] ) ) {
						$order[ $id ] = $out[ $id ];
					}
				}
				$out = $order;
			}
			return $out;
		}
	}

endif;
