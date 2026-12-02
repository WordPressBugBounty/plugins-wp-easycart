<?php
/**
 * Store filters ( 6.0.9, S1 of the product sections and filters plan, D7 / D12 / D13 ).
 *
 * The store page's sidebar as a filter panel: real tick boxes and choices in one GET form ( the page reloads, as before; S3 makes it
 * live ), the filters applied as chips above the list with Clear all, groups that fold ( details ), category and brand navigation that
 * marks where the shopper is, and on phones ( or always, for the slide-in positions ) a drawer with Escape, a focus trap and an Apply
 * button ( D7 ). The store's own colours ( --wpec-main-color ).
 *
 * Addresses: the form posts to this page's address without the filter keys ( KEYS: filter_option, group_id_0..19, pricepoint, ec_search,
 * pagenum ), so the page's own query ( ?page_id=, ?lang= ) and the sort, page size, menu and brand stay, and paging starts again.
 * Ticked values post as lists ( filter_option[]=1 ); normalize_request() joins them into ec_filter's comma lists, and ec-store.js
 * builds the same short address itself.
 *
 * LOOK_OPTION new | classic ( never saved = new, D12 ). A store's own copy of ec_product_page.php keeps the classic sidebar.
 * Filters: wp_easycart_store_filters ( false = the classic sidebar ), wp_easycart_store_filters_look, wp_easycart_store_filters_chips.
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_store_filters' ) ) :

	/**
	 * Store filters.
	 */
	class wp_easycart_store_filters {

		const LOOK_OPTION = 'ec_option_store_filters_look';

		/** The looks: new ( the filter panel ) and classic ( the sidebar before 6.0.9 ). */
		const LOOKS = array( 'new', 'classic' );

		/** Category filter groups ec_filter reads ( group_id_0 .. group_id_19 ). */
		const GROUPS = 20;

		/**
		 * Panels drawn on this page ( ids ).
		 *
		 * @var int
		 */
		private static $count = 0;

		/**
		 * The last panel's id ( the toolbar's Filters button controls it ).
		 *
		 * @var string
		 */
		private static $last = '';

		/** Hooks. */
		public static function init() {
			add_action( 'init', array( __CLASS__, 'normalize_request' ), 0 );
		}

		/** Forget what this request read ( tests ). */
		public static function forget() {
			self::$count = 0;
			self::$last  = '';
		}

		/* ---------------------------------------------------------------- Settings */

		/** The look: new | classic ( never saved = new, D12 ). */
		public static function look() {
			$look = (string) get_option( self::LOOK_OPTION, 'new' );
			/**
			 * The store filters' look ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param string $look new | classic.
			 */
			$look = (string) apply_filters( 'wp_easycart_store_filters_look', $look );
			return in_array( $look, self::LOOKS, true ) ? $look : 'new';
		}

		/** Whether the store page draws the new panel ( the template asks; a store's own copy never does ). */
		public static function takes() {
			/**
			 * Draw the store sidebar as the filter panel ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool $takes True while the look is new.
			 */
			return (bool) apply_filters( 'wp_easycart_store_filters', 'new' === self::look() );
		}

		/** New stores start with the sidebar on: search, categories, price ( D13 ). */
		public static function seed_new_store() {
			update_option( 'ec_option_show_store_sidebar', '1' );
			update_option( 'ec_option_store_sidebar_include_search', '1' );
			update_option( 'ec_option_store_sidebar_include_categories', '1' );
			update_option( 'ec_option_store_sidebar_include_pricepoints', '1' );
		}

		/** Uninstall. */
		public static function uninstall() {
			delete_option( self::LOOK_OPTION );
		}

		/* ---------------------------------------------------------------- Words */

		/**
		 * Live updates ( S3 ): on wider screens a choice changes the products without loading the page ( the same address fetched by GET,
		 * so cached pages serve it ), and in the drawer Show results says how many products the choices find as they change.
		 *
		 * @return bool
		 */
		public static function live() {
			/**
			 * The store filters change the list without loading the page ( 6.0.9 ). False: every choice loads the page, as in S1.
			 *
			 * @since 6.0.9
			 * @param bool $live True.
			 */
			return (bool) apply_filters( 'wp_easycart_store_filters_live', true );
		}

		/** The English words, also the fallback before a store's language data has the section. */
		public static function phrases() {
			return array(
				'filters'       => 'Filters',
				'close'         => 'Close filters',
				'applied'       => 'Filters applied',
				'remove'        => 'Remove [filter]',
				'clear_all'     => 'Clear all',
				'show_products' => 'Show [count] products',
				'show_one'      => 'Show 1 product',
				'show_none'     => 'No products match',
				'apply'         => 'Show results',
				'any_price'     => 'Any price',
				'search'        => 'Search',
				'search_chip'   => 'Search: [term]',
				'chip'          => '[group]: [value]',
				'categories'    => 'Categories',
				'brands'        => 'Brands',
				'price'         => 'Price',
				'in_stock'      => 'In stock',
				'in_stock_only' => 'In stock only',
				'price_from'    => 'From [price]',
				'price_to'      => 'Up to [price]',
				'price_range'   => '[from] – [to]',
				'min'           => 'Min',
				'max'           => 'Max',
				'show_more'     => 'Show [count] more',
				'show_less'     => 'Show less',
				'find'          => 'Search [group]',
				'find_none'     => 'No matches',
				'found_many'    => '[count] products found',
				'found_one'     => '1 product found',
			);
		}

		/**
		 * One phrase as plain text ( the store's wording, else English ), with [tokens] swapped.
		 *
		 * @param string $key   Key in phrases().
		 * @param array  $swaps token => value.
		 * @return string
		 */
		public static function text( $key, $swaps = array() ) {
			$english = self::phrases();
			$text    = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( 'store_filters', $key ) : '';
			$text    = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
			if ( '' === trim( $text ) ) {
				$text = isset( $english[ $key ] ) ? $english[ $key ] : '';
			}
			foreach ( $swaps as $token => $value ) {
				$text = str_replace( '[' . $token . ']', (string) $value, $text );
			}
			return $text;
		}

		/**
		 * A store phrase from another section as plain text, else $fallback.
		 *
		 * @param string $section  Language section.
		 * @param string $key      Phrase.
		 * @param string $fallback Words while the store has none.
		 * @return string
		 */
		private static function store_text( $section, $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? html_entity_decode( wp_strip_all_tags( (string) wp_easycart_language()->get_text( $section, $key ) ), ENT_QUOTES, 'UTF-8' ) : '';
			return '' !== trim( $text ) ? $text : $fallback;
		}

		/* ---------------------------------------------------------------- Addresses */

		/** The address keys this panel owns: the form sets them, paging starts again. */
		public static function keys() {
			$keys = array( 'filter_option', 'pricepoint', 'ec_search', 'pagenum', 'brands', 'price_min', 'price_max', 'in_stock' );
			for ( $i = 0; $i < self::GROUPS; $i++ ) {
				$keys[] = 'group_id_' . $i;
			}
			return $keys;
		}

		/**
		 * A posted list ( "1,2" or array( 1, 2 ) ) as whole numbers above 0, once each.
		 *
		 * @param mixed $raw The list.
		 * @return int[]
		 */
		public static function id_list( $raw ) {
			$raw = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
			$out = array();
			foreach ( $raw as $id ) {
				$id = (int) ( is_scalar( $id ) ? $id : 0 );
				if ( $id > 0 && ! in_array( $id, $out, true ) ) {
					$out[] = $id;
				}
			}
			return $out;
		}

		/**
		 * The form without script posts lists ( filter_option[]=1&filter_option[]=2 ): join them into the comma lists ec_filter reads,
		 * and drop empty filters ( an empty price choice, an empty search ).
		 */
		public static function normalize_request() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- the store's public filters, read only; each value forced to whole numbers here.
			$keys = array( 'filter_option', 'brands', 'pricepoint' );
			for ( $i = 0; $i < self::GROUPS; $i++ ) {
				$keys[] = 'group_id_' . $i;
			}
			foreach ( $keys as $key ) {
				if ( ! isset( $_GET[ $key ] ) || ! is_array( $_GET[ $key ] ) ) {
					continue;
				}
				$list = implode( ',', self::id_list( wp_unslash( $_GET[ $key ] ) ) );
				if ( '' === $list ) {
					unset( $_GET[ $key ], $_REQUEST[ $key ] );
				} else {
					$_GET[ $key ]     = $list;
					$_REQUEST[ $key ] = $list;
				}
			}
			if ( isset( $_GET['pricepoint'] ) && ( is_array( $_GET['pricepoint'] ) || '' === trim( (string) $_GET['pricepoint'] ) || 0 === (int) $_GET['pricepoint'] ) ) {
				unset( $_GET['pricepoint'], $_REQUEST['pricepoint'] );
			}
			foreach ( array( 'price_min', 'price_max' ) as $key ) {
				if ( isset( $_GET[ $key ] ) && '' === self::price_value( $_GET[ $key ] ) ) {
					unset( $_GET[ $key ], $_REQUEST[ $key ] );
				}
			}
			if ( isset( $_GET['in_stock'] ) && ( ! is_scalar( $_GET['in_stock'] ) || '1' !== (string) $_GET['in_stock'] ) ) {
				unset( $_GET['in_stock'], $_REQUEST['in_stock'] );
			}
			if ( isset( $_GET['ec_search'] ) && ( is_array( $_GET['ec_search'] ) || '' === trim( (string) $_GET['ec_search'] ) ) ) {
				unset( $_GET['ec_search'], $_REQUEST['ec_search'] );
			}
			// phpcs:enable
		}

		/**
		 * A price typed in a box: a number of 0 or more, else ''. Either mark can be the decimal one: with both, the last
		 * ( 1,234.50 and 1.234,50 ); with one, a single mark before one or two digits ( 14,99 ), else thousands ( 1,500 or 1.500 ).
		 *
		 * @param mixed $raw What was typed.
		 * @return float|string
		 */
		public static function price_value( $raw ) {
			if ( ! is_scalar( $raw ) ) {
				return '';
			}
			$raw   = preg_replace( '/[^0-9.,]/', '', (string) $raw );
			$dot   = strrpos( $raw, '.' );
			$comma = strrpos( $raw, ',' );
			if ( false !== $dot && false !== $comma ) {
				$mark = $dot > $comma ? '.' : ',';
			} elseif ( false !== $dot || false !== $comma ) {
				$mark = false !== $dot ? '.' : ',';
				$mark = ( 1 === substr_count( $raw, $mark ) && preg_match( '/[.,]\d{1,2}$/', $raw ) ) ? $mark : '';
			} else {
				$mark = '';
			}
			$at    = '' !== $mark ? strrpos( $raw, $mark ) : false;
			$whole = str_replace( array( '.', ',' ), '', false !== $at ? substr( $raw, 0, $at ) : $raw );
			$raw   = $whole . ( false !== $at ? '.' . str_replace( array( '.', ',' ), '', substr( $raw, $at + 1 ) ) : '' );
			return ( '' !== $raw && '.' !== $raw && is_numeric( $raw ) ) ? round( (float) $raw, 2 ) : '';
		}

		/** This page's address without the panel's keys ( relative to the site, as the request has it ). */
		public static function base_url() {
			return remove_query_arg( self::keys() );
		}

		/**
		 * The filters on the address now.
		 *
		 * @return array options ( ids ), groups ( index => ids ), pricepoint ( the first ), pricepoints, search, manufacturer ( the raw
		 *               ?manufacturer= ), brands, price_min / price_max ( '' none ), in_stock
		 */
		public static function current() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only storefront filters.
			$groups = array();
			for ( $i = 0; $i < self::GROUPS; $i++ ) {
				if ( isset( $_GET[ 'group_id_' . $i ] ) ) {
					$ids = self::id_list( wp_unslash( $_GET[ 'group_id_' . $i ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- forced to whole numbers.
					if ( $ids ) {
						$groups[ $i ] = $ids;
					}
				}
			}
			$points = isset( $_GET['pricepoint'] ) ? self::id_list( wp_unslash( $_GET['pricepoint'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- forced to whole numbers.
			$state  = array(
				'options'      => isset( $_GET['filter_option'] ) ? self::id_list( wp_unslash( $_GET['filter_option'] ) ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- forced to whole numbers.
				'groups'       => $groups,
				'pricepoint'   => $points ? $points[0] : 0,
				'pricepoints'  => $points,
				'search'       => isset( $_GET['ec_search'] ) && is_scalar( $_GET['ec_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['ec_search'] ) ) ) : '',
				'manufacturer' => isset( $_GET['manufacturer'] ) && is_scalar( $_GET['manufacturer'] ) ? sanitize_text_field( wp_unslash( $_GET['manufacturer'] ) ) : '',
				'brands'       => isset( $_GET['brands'] ) ? self::id_list( wp_unslash( $_GET['brands'] ) ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- forced to whole numbers.
				'price_min'    => isset( $_GET['price_min'] ) ? self::price_value( wp_unslash( $_GET['price_min'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read as a number.
				'price_max'    => isset( $_GET['price_max'] ) ? self::price_value( wp_unslash( $_GET['price_max'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read as a number.
				'in_stock'     => isset( $_GET['in_stock'] ) && is_scalar( $_GET['in_stock'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['in_stock'] ) ),
			);
			// phpcs:enable
			if ( '' !== $state['price_min'] && '' !== $state['price_max'] && $state['price_min'] > $state['price_max'] ) {
				$low                = $state['price_max']; /* Typed the wrong way round. */
				$state['price_max'] = $state['price_min'];
				$state['price_min'] = $low;
			}
			return $state;
		}

		/**
		 * The address for a set of filters: this page without the panel's keys, then each filter set ( lists joined by commas ).
		 *
		 * @param array $state current() changed.
		 * @return string Not escaped.
		 */
		public static function url_for( $state ) {
			$url = self::base_url();
			if ( isset( $state['manufacturer'] ) && '' === $state['manufacturer'] ) {
				$url = remove_query_arg( 'manufacturer', $url );
			}
			$args = array();
			if ( ! empty( $state['options'] ) ) {
				$args['filter_option'] = implode( ',', self::id_list( $state['options'] ) );
			}
			foreach ( (array) ( isset( $state['groups'] ) ? $state['groups'] : array() ) as $i => $ids ) {
				$ids = self::id_list( $ids );
				if ( $ids && (int) $i >= 0 && (int) $i < self::GROUPS ) {
					$args[ 'group_id_' . (int) $i ] = implode( ',', $ids );
				}
			}
			$points = isset( $state['pricepoints'] ) ? self::id_list( $state['pricepoints'] ) : ( ! empty( $state['pricepoint'] ) ? array( (int) $state['pricepoint'] ) : array() );
			if ( $points ) {
				$args['pricepoint'] = implode( ',', $points );
			}
			if ( ! empty( $state['brands'] ) ) {
				$args['brands'] = implode( ',', self::id_list( $state['brands'] ) );
			}
			foreach ( array( 'price_min', 'price_max' ) as $key ) {
				if ( isset( $state[ $key ] ) && '' !== $state[ $key ] ) {
					$args[ $key ] = rtrim( rtrim( number_format( (float) $state[ $key ], 2, '.', '' ), '0' ), '.' );
				}
			}
			if ( ! empty( $state['in_stock'] ) ) {
				$args['in_stock'] = 1;
			}
			if ( isset( $state['search'] ) && '' !== $state['search'] ) {
				$args['ec_search'] = rawurlencode( $state['search'] );
			}
			/* Added last, as given: add_query_arg() encodes the address's own values again, which would write the lists' commas as %2C. */
			return $args ? add_query_arg( $args, $url ) : $url;
		}

		/**
		 * Whether links can be built from this request's address ( not in AJAX or WP-CLI, where it is not the page's ).
		 *
		 * @return bool
		 */
		public static function links_ready() {
			$ready = ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! empty( $_SERVER['REQUEST_URI'] );
			/**
			 * Whether the store page's filter, paging and page size links are built from this request's address ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool $ready Not in AJAX or WP-CLI, with an address.
			 */
			return (bool) apply_filters( 'wp_easycart_store_filters_links_ready', $ready );
		}

		/**
		 * This page's address with some keys set and others taken off ( the store page's paging and page size links ), the
		 * page's own query and the filters kept.
		 *
		 * @param array $set    key => value.
		 * @param array $remove Keys to take off.
		 * @return string Not escaped.
		 */
		public static function page_link( $set, $remove = array() ) {
			return add_query_arg( $set, remove_query_arg( array_merge( array_keys( $set ), (array) $remove ) ) );
		}

		/**
		 * The classic sidebar's links ( ec_storepage::get_option_filter_url() ): a choice ticked or not, a category filter group's
		 * category ticked or not, or clear.
		 *
		 * @param int|string $optionitem_id A choice, 'clear', or '' for a category.
		 * @param int        $cat_i         The category filter group.
		 * @param int|false  $category_id   Its category.
		 * @return string Not escaped.
		 */
		public static function toggle_url( $optionitem_id, $cat_i = 0, $category_id = false ) {
			if ( 'clear' === $optionitem_id ) {
				return self::clear_url();
			}
			$now = self::current();
			if ( $category_id ) {
				$i                   = max( 0, min( self::GROUPS - 1, (int) $cat_i ) );
				$ids                 = isset( $now['groups'][ $i ] ) ? $now['groups'][ $i ] : array();
				$ids                 = in_array( (int) $category_id, $ids, true ) ? array_values( array_diff( $ids, array( (int) $category_id ) ) ) : array_merge( $ids, array( (int) $category_id ) );
				$now['groups'][ $i ] = $ids;
			} elseif ( (int) $optionitem_id > 0 ) {
				$id             = (int) $optionitem_id;
				$now['options'] = in_array( $id, $now['options'], true ) ? array_values( array_diff( $now['options'], array( $id ) ) ) : array_merge( $now['options'], array( $id ) );
			}
			return self::url_for( $now );
		}

		/** Every filter off: the search and a ?manufacturer= brand too, the category and menu kept. */
		public static function clear_url() {
			return remove_query_arg( array_merge( self::keys(), array( 'manufacturer' ) ) );
		}

		/* ---------------------------------------------------------------- What is applied */

		/**
		 * The filters applied as chips: kind, label, url ( the address without it ).
		 *
		 * @param ec_storepage|null $storepage The store page ( names a ?manufacturer= brand ).
		 * @return array
		 */
		public static function chips( $storepage = null ) {
			global $wpdb;
			$now   = self::current();
			$chips = array();
			if ( '' !== $now['search'] ) {
				$chips[] = array(
					'kind'  => 'search',
					'label' => self::text( 'search_chip', array( 'term' => $now['search'] ) ),
					'url'   => self::url_for( array_merge( $now, array( 'search' => '' ) ) ),
				);
			}
			if ( $now['options'] ) {
				$rows  = $wpdb->get_results( 'SELECT oi.optionitem_id, oi.optionitem_name, o.option_label FROM ec_optionitem oi LEFT JOIN ec_option o ON o.option_id = oi.option_id WHERE oi.optionitem_id IN ( ' . implode( ',', array_map( 'intval', $now['options'] ) ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only ( id_list() ).
				$names = array();
				foreach ( (array) $rows as $row ) {
					$names[ (int) $row->optionitem_id ] = self::chip_label( (string) $row->option_label, (string) $row->optionitem_name );
				}
				foreach ( $now['options'] as $id ) {
					if ( isset( $names[ $id ] ) ) {
						$chips[] = array(
							'kind'  => 'option',
							'label' => $names[ $id ],
							'url'   => self::url_for( array_merge( $now, array( 'options' => array_values( array_diff( $now['options'], array( $id ) ) ) ) ) ),
						);
					}
				}
			}
			$cat_ids = array();
			foreach ( $now['groups'] as $ids ) {
				$cat_ids = array_merge( $cat_ids, $ids );
			}
			if ( $cat_ids ) {
				$rows  = $wpdb->get_results( 'SELECT c.category_id, c.category_name, p.category_name AS parent_name FROM ec_category c LEFT JOIN ec_category p ON p.category_id = c.parent_id WHERE c.category_id IN ( ' . implode( ',', array_map( 'intval', $cat_ids ) ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only ( id_list() ).
				$names = array();
				foreach ( (array) $rows as $row ) {
					$names[ (int) $row->category_id ] = self::chip_label( (string) $row->parent_name, (string) $row->category_name );
				}
				foreach ( $now['groups'] as $i => $ids ) {
					foreach ( $ids as $id ) {
						if ( isset( $names[ $id ] ) ) {
							$groups       = $now['groups'];
							$groups[ $i ] = array_values( array_diff( $ids, array( $id ) ) );
							$chips[]      = array(
								'kind'  => 'category',
								'label' => $names[ $id ],
								'url'   => self::url_for( array_merge( $now, array( 'groups' => $groups ) ) ),
							);
						}
					}
				}
			}
			foreach ( $now['pricepoints'] as $id ) {
				$label = self::pricepoint_label( $id );
				if ( '' !== $label ) {
					$chips[] = array(
						'kind'  => 'price',
						'label' => $label,
						'url'   => self::url_for( array_merge( $now, array( 'pricepoints' => array_values( array_diff( $now['pricepoints'], array( $id ) ) ) ) ) ),
					);
				}
			}
			if ( '' !== $now['price_min'] || '' !== $now['price_max'] ) {
				$chips[] = array(
					'kind'  => 'price-range',
					'label' => self::price_words( $now['price_min'], $now['price_max'] ),
					'url'   => self::url_for(
						array_merge(
							$now,
							array(
								'price_min' => '',
								'price_max' => '',
							)
						)
					),
				);
			}
			if ( $now['brands'] ) {
				$rows  = $wpdb->get_results( 'SELECT manufacturer_id, name FROM ec_manufacturer WHERE manufacturer_id IN ( ' . implode( ',', array_map( 'intval', $now['brands'] ) ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only ( id_list() ).
				$names = array();
				foreach ( (array) $rows as $row ) {
					$names[ (int) $row->manufacturer_id ] = self::chip_label( '', (string) $row->name );
				}
				foreach ( $now['brands'] as $id ) {
					if ( isset( $names[ $id ] ) ) {
						$chips[] = array(
							'kind'  => 'brand',
							'label' => $names[ $id ],
							'url'   => self::url_for( array_merge( $now, array( 'brands' => array_values( array_diff( $now['brands'], array( $id ) ) ) ) ) ),
						);
					}
				}
			}
			if ( $now['in_stock'] ) {
				$chips[] = array(
					'kind'  => 'stock',
					'label' => self::text( 'in_stock' ),
					'url'   => self::url_for( array_merge( $now, array( 'in_stock' => false ) ) ),
				);
			}
			if ( '' !== $now['manufacturer'] ) {
				$name = '';
				$list = self::list_of( $storepage );
				if ( isset( $list->filter->manufacturer ) && is_object( $list->filter->manufacturer ) && ! empty( $list->filter->manufacturer->name ) ) {
					$name = (string) $list->filter->manufacturer->name;
				}
				if ( '' === $name ) {
					/* ec_filter makes its brand with the id alone ( new ec_manufacturer( $id, '' ) ): the name from the brand's row. */
					$id   = ( isset( $list->filter->manufacturer->manufacturer_id ) && (int) $list->filter->manufacturer->manufacturer_id ) ? (int) $list->filter->manufacturer->manufacturer_id : (int) $now['manufacturer'];
					$name = $id ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ec_manufacturer WHERE manufacturer_id = %d', $id ) ) : '';
				}
				if ( '' !== $name ) {
					$chips[] = array(
						'kind'  => 'brand',
						'label' => self::chip_label( '', $name ),
						'url'   => self::url_for( array_merge( $now, array( 'manufacturer' => '' ) ) ),
					);
				}
			}
			/**
			 * The filters applied, as chips ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param array $chips kind, label, url.
			 * @param array $now   current().
			 */
			return (array) apply_filters( 'wp_easycart_store_filters_chips', $chips, $now );
		}

		/**
		 * A chip's words: "Size: M" ( the group's name, then the choice ), each in the shopper's language.
		 *
		 * @param string $group The option set's or the filter group's name.
		 * @param string $value The choice.
		 * @return string Plain text.
		 */
		private static function chip_label( $group, $value ) {
			$plain = function ( $text ) {
				$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $text ) : $text;
				return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
			};
			$group = rtrim( $plain( $group ), ': ' );
			$value = $plain( $value );
			return '' === $group ? $value : self::text(
				'chip',
				array(
					'group' => $group,
					'value' => $value,
				)
			);
		}

		/**
		 * A price typed in the boxes, in words: "$10.00 – $50.00", "From $10.00", "Up to $50.00".
		 *
		 * @param float|string $min From ( '' none ).
		 * @param float|string $max To ( '' none ).
		 * @return string
		 */
		public static function price_words( $min, $max ) {
			$money = function ( $v ) {
				return ( isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ) ? html_entity_decode( wp_strip_all_tags( (string) $GLOBALS['currency']->get_currency_display( $v ) ), ENT_QUOTES, 'UTF-8' ) : number_format( (float) $v, 2 );
			};
			if ( '' !== $min && '' !== $max ) {
				return self::text(
					'price_range',
					array(
						'from' => $money( $min ),
						'to'   => $money( $max ),
					)
				);
			}
			return '' !== $min ? self::text( 'price_from', array( 'price' => $money( $min ) ) ) : self::text( 'price_to', array( 'price' => $money( $max ) ) );
		}

		/**
		 * A price range's words ( as the sidebar writes them ).
		 *
		 * @param int $id Price point.
		 * @return string
		 */
		public static function pricepoint_label( $id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_pricepoint WHERE pricepoint_id = %d', (int) $id ) );
			if ( ! $row || ! isset( $GLOBALS['currency'] ) || ! is_object( $GLOBALS['currency'] ) ) {
				return '';
			}
			if ( ! empty( $row->is_less_than ) ) {
				return self::store_text( 'ec_pricepoint_widget', 'less_than', 'Less than' ) . ' ' . $GLOBALS['currency']->get_currency_display( $row->high_point );
			}
			if ( ! empty( $row->is_greater_than ) ) {
				return self::store_text( 'ec_pricepoint_widget', 'greater_than', 'Greater than' ) . ' ' . $GLOBALS['currency']->get_currency_display( $row->low_point );
			}
			return $GLOBALS['currency']->get_currency_display( $row->low_point ) . ' - ' . $GLOBALS['currency']->get_currency_display( $row->high_point );
		}

		/** How many filters are applied ( the Filters button's badge ). */
		public static function applied_count() {
			$now = self::current();
			$n   = count( $now['options'] ) + count( $now['pricepoints'] ) + count( $now['brands'] ) + ( '' !== $now['search'] ? 1 : 0 ) + ( '' !== $now['manufacturer'] ? 1 : 0 );
			$n  += ( '' !== $now['price_min'] || '' !== $now['price_max'] ? 1 : 0 ) + ( $now['in_stock'] ? 1 : 0 );
			foreach ( $now['groups'] as $ids ) {
				$n += count( $ids );
			}
			return $n;
		}

		/**
		 * The chips above the list, with Clear all ( nothing while no filter is applied ).
		 *
		 * @param ec_storepage $storepage The store page.
		 */
		public static function print_chips( $storepage ) {
			$chips = self::chips( $storepage );
			if ( ! $chips ) {
				return;
			}
			$x = '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
			echo '<div class="wpec-filters-applied"><span class="screen-reader-text">' . esc_html( self::text( 'applied' ) ) . '</span><ul class="wpec-filters-chips">';
			foreach ( $chips as $chip ) {
				echo '<li><a class="wpec-filters-chip wpec-filters-chip-' . esc_attr( sanitize_html_class( $chip['kind'] ) ) . '" href="' . esc_url( $chip['url'] ) . '" aria-label="' . esc_attr( self::text( 'remove', array( 'filter' => $chip['label'] ) ) ) . '"><span>' . esc_html( $chip['label'] ) . '</span>' . $x . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $x is static SVG.
			}
			echo '</ul><a class="wpec-filters-clearall" href="' . esc_url( self::clear_url() ) . '">' . esc_html( self::text( 'clear_all' ) ) . '</a></div>';
		}

		/**
		 * The toolbar's Filters button ( phones, or always for the slide-in positions ) with how many filters are applied.
		 *
		 * @param string $position left | right | slide-left | slide-right.
		 */
		public static function print_toggle( $position ) {
			if ( '' === self::$last ) {
				return;
			}
			$n     = self::applied_count();
			$slide = in_array( $position, array( 'slide-left', 'slide-right' ), true );
			echo '<button type="button" class="wpec-filters-toggle' . ( $slide ? ' is-always' : '' ) . '" aria-controls="' . esc_attr( self::$last ) . '" aria-expanded="false" data-wpec-filters-open>';
			/* 6.0.9: sliders ( the store's other filter icons are line icons ). */
			echo '<svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M3 6h8M15 6h2M3 14h2M9 14h8"/><circle cx="13" cy="6" r="2"/><circle cx="7" cy="14" r="2"/></svg>';
			echo '<span>' . esc_html( self::store_text( 'product_page', 'product_page_filters', self::text( 'filters' ) ) ) . '</span>';
			if ( $n ) {
				echo '<span class="wpec-filters-badge">' . esc_html( number_format_i18n( $n ) ) . '</span>';
			}
			echo '</button>';
		}

		/* ---------------------------------------------------------------- The panel */

		/**
		 * The filter panel ( the template's sidebar while takes() says yes ).
		 *
		 * @param ec_storepage $storepage The store page.
		 * @param array        $o         The sidebar's settings as the template has them ( sidebar_position, sidebar_include_* … ).
		 */
		public static function panel( $storepage, $o ) {
			global $wpdb;
			++self::$count;
			$id         = 'wpec_filters_' . self::$count;
			self::$last = $id;
			$form       = $id . '_form';
			$position   = isset( $o['sidebar_position'] ) && in_array( $o['sidebar_position'], array( 'left', 'right', 'slide-left', 'slide-right' ), true ) ? $o['sidebar_position'] : 'left';
			$slide      = in_array( $position, array( 'slide-left', 'slide-right' ), true );
			$now        = self::current();
			$base       = self::base_url();
			$action     = (string) strtok( $base, '?' );
			$list       = self::list_of( $storepage );
			$total      = isset( $list->num_products ) ? (int) $list->num_products : 0;
			$on         = function ( $key ) use ( $o ) {
				return ! empty( $o[ $key ] );
			};
			$filter     = ( isset( $list->filter ) && $list->filter instanceof ec_filter ) ? $list->filter : null;
			$facets     = $filter && class_exists( 'wp_easycart_store_facets' ) && wp_easycart_store_facets::active();
			$counts_on  = $facets && wp_easycart_store_facets::show_counts();
			$chev       = '<svg class="wpec-filters-chev" viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M3 6l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2"/></svg>';

			echo '<div class="ec_product_page_sidebar wpec-filters' . ( $slide ? ' is-slide' : '' ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '_title" data-drawer="' . ( $slide ? 'always' : 'phone' ) . '" data-side="' . ( in_array( $position, array( 'right', 'slide-right' ), true ) ? 'right' : 'left' ) . '" data-live="' . ( self::live() ? '1' : '0' ) . '">';
			echo '<div class="wpec-filters-head"><h2 class="wpec-filters-title" id="' . esc_attr( $id ) . '_title" tabindex="-1">' . esc_html( self::store_text( 'product_page', 'product_page_filters', self::text( 'filters' ) ) ) . '</h2>';
			echo '<button type="button" class="wpec-filters-close" aria-label="' . esc_attr( self::text( 'close' ) ) . '" data-wpec-filters-close><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></div>';
			echo '<form class="wpec-filters-form" id="' . esc_attr( $form ) . '" method="get" action="' . esc_url( '' !== $action ? $action : home_url( '/' ) ) . '" data-total="' . esc_attr( (string) $total ) . '" data-found-many="' . esc_attr( self::text( 'found_many' ) ) . '" data-found-one="' . esc_attr( self::text( 'found_one' ) ) . '" data-found-none="' . esc_attr( self::text( 'show_none' ) ) . '">';
			if ( function_exists( 'wp_easycart_print_form_query_inputs' ) ) {
				wp_easycart_print_form_query_inputs( $base, array() );
			}
			echo '</form>';

			if ( $on( 'sidebar_include_location' ) && get_option( 'ec_option_pickup_enable_locations' ) && get_option( 'ec_option_pickup_location_select_enabled' ) && isset( $GLOBALS['ec_cart_data'] ) ) {
				$label = self::store_text( 'product_details', 'store_select_button', __( 'Choose a pickup location', 'wp-easycart' ) );
				if ( ! empty( $GLOBALS['ec_cart_data']->cart_data->pickup_location ) ) {
					$loc   = $wpdb->get_row( $wpdb->prepare( 'SELECT location_label FROM ec_location WHERE location_id = %d', (int) $GLOBALS['ec_cart_data']->cart_data->pickup_location ) );
					$label = $loc ? (string) $loc->location_label : $label;
				}
				echo '<div class="ec_product_sidebar_locations wpec-filters-location"><button type="button" class="ec_product_select_location"><span class="dashicons dashicons-store" aria-hidden="true"></span><p>' . esc_html( $label ) . '</p></button></div>';
			}

			if ( $on( 'sidebar_include_search' ) ) {
				echo '<div class="wpec-filters-search" role="search"><label class="screen-reader-text" for="' . esc_attr( $id ) . '_q">' . esc_html( self::text( 'search' ) ) . '</label>';
				echo '<input type="search" form="' . esc_attr( $form ) . '" id="' . esc_attr( $id ) . '_q" name="ec_search" value="' . esc_attr( $now['search'] ) . '" placeholder="' . esc_attr( self::store_text( 'product_details', 'product_details_search', self::text( 'search' ) ) ) . '" autocomplete="off" />';
				echo '<button type="submit" form="' . esc_attr( $form ) . '" class="wpec-filters-search-go" aria-label="' . esc_attr( self::text( 'search' ) ) . '"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="9" cy="9" r="6" fill="none" stroke="currentColor" stroke-width="2"/><path d="M13.5 13.5L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></div>';
			}

			if ( $facets && wp_easycart_store_facets::stock_on() ) {
				$stock = wp_easycart_store_facets::counts( $filter, 'stock' );
				/* Only while it would change something: a store that counts no stock gets no switch. */
				if ( $now['in_stock'] || $stock['in'] < $stock['total'] ) {
					echo '<div class="wpec-filters-stock"><label class="wpec-filters-switch" for="' . esc_attr( $id ) . '_stock">';
					echo '<input type="checkbox" role="switch" form="' . esc_attr( $form ) . '" id="' . esc_attr( $id ) . '_stock" name="in_stock" value="1"' . checked( $now['in_stock'], true, false ) . ' />';
					echo '<span class="wpec-filters-label">' . esc_html( self::text( 'in_stock_only' ) ) . '</span>';
					if ( $counts_on ) {
						echo '<span class="wpec-filters-count">' . esc_html( number_format_i18n( (int) $stock['in'] ) ) . '</span>';
					}
					echo '</label></div>';
				}
			}

			do_action( 'wpeasycart_sidebar_position1', $storepage );

			if ( $on( 'sidebar_include_categories' ) && $on( 'sidebar_include_categories_first' ) ) {
				self::print_categories( $storepage, $o, $id );
			}

			do_action( 'wpeasycart_sidebar_position2', $storepage );

			if ( $on( 'sidebar_include_category_filters' ) && ! empty( $o['sidebar_category_filter_id'] ) ) {
				$tops = $wpdb->get_results( $wpdb->prepare( 'SELECT category_id, category_name FROM ec_category WHERE parent_id = %d AND is_active = 1 ORDER BY priority DESC', (int) $o['sidebar_category_filter_id'] ) );
				$open = isset( $o['sidebar_category_filter_open'] ) ? (string) $o['sidebar_category_filter_open'] : '1';
				foreach ( (array) $tops as $i => $top ) {
					if ( $i >= self::GROUPS ) {
						break;
					}
					$items = $wpdb->get_results( $wpdb->prepare( 'SELECT category_id, category_name FROM ec_category WHERE parent_id = %d AND is_active = 1 ORDER BY priority DESC', (int) $top->category_id ) );
					if ( ! $items ) {
						continue;
					}
					$picked  = isset( $now['groups'][ $i ] ) ? $now['groups'][ $i ] : array();
					$counts  = $facets ? wp_easycart_store_facets::counts( $filter, 'cat' . $i, wp_list_pluck( $items, 'category_id' ) ) : null;
					$choices = array();
					foreach ( $items as $item ) {
						$choices[] = self::choice( (int) $item->category_id, (string) $item->category_name, in_array( (int) $item->category_id, $picked, true ), $counts );
					}
					$is_open = $picked || ( '0' !== $open && ( '2' !== $open || 0 === $i ) );
					self::print_group( $id, $form, 'group_id_' . $i . '[]', 'cat' . $i, (string) $top->category_name, $choices, 'checkbox', $is_open, $chev, array( 'counts' => $counts_on ) );
				}
			}

			do_action( 'wpeasycart_sidebar_position3', $storepage );

			if ( $on( 'sidebar_include_option_filters' ) && ! empty( $o['sidebar_option_filters'] ) ) {
				foreach ( self::id_list( $o['sidebar_option_filters'] ) as $option_id ) {
					$set = new ec_optionset( $option_id );
					if ( empty( $set->option_id ) || empty( $set->optionset ) ) {
						continue;
					}
					$counts  = $facets ? wp_easycart_store_facets::counts( $filter, 'opt' . (int) $option_id, wp_list_pluck( $set->optionset, 'optionitem_id' ) ) : null;
					$choices = array();
					$look    = 'check';
					$short   = true;
					foreach ( $set->optionset as $item ) {
						$label            = function_exists( 'wp_easycart_language' ) ? wp_strip_all_tags( wp_easycart_language()->convert_text( $item->optionitem_name ) ) : (string) $item->optionitem_name;
						$choice           = self::choice( (int) $item->optionitem_id, $label, in_array( (int) $item->optionitem_id, $now['options'], true ), $counts );
						$choice['swatch'] = self::swatch_style( isset( $item->optionitem_icon ) ? (string) $item->optionitem_icon : '' );
						$choices[]        = $choice;
						$short            = $short && ( function_exists( 'mb_strlen' ) ? mb_strlen( $label ) : strlen( $label ) ) <= 4;
					}
					if ( $facets && in_array( (string) $set->option_type, array( 'basic-swatch', 'swatch' ), true ) && array_filter( wp_list_pluck( $choices, 'swatch' ) ) ) {
						$look = 'swatch';
					} elseif ( $facets && $short ) {
						$look = 'pill';
					}
					$title = wp_strip_all_tags( function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->convert_text( $set->option_label ) : $set->option_label );
					self::print_group(
						$id,
						$form,
						'filter_option[]',
						'opt' . (int) $option_id,
						$title,
						$choices,
						'checkbox',
						true,
						$chev,
						array(
							'look'   => $look,
							'counts' => $counts_on,
						)
					);
				}
			}

			do_action( 'wpeasycart_sidebar_position4', $storepage );

			if ( $on( 'sidebar_include_categories' ) && ! $on( 'sidebar_include_categories_first' ) ) {
				self::print_categories( $storepage, $o, $id );
			}

			do_action( 'wpeasycart_sidebar_position5', $storepage );

			if ( $facets && $on( 'sidebar_include_pricepoints' ) ) {
				self::print_price( $filter, $id, $form, $now, $chev, $counts_on );
			} elseif ( $on( 'sidebar_include_pricepoints' ) && method_exists( $storepage, 'get_sidebar_pricepoints' ) ) {
				$points = $storepage->get_sidebar_pricepoints();
				if ( $points ) {
					$choices = array(
						array(
							'value'   => '',
							'label'   => self::text( 'any_price' ),
							'checked' => ! $now['pricepoint'],
						),
					);
					foreach ( $points as $point ) {
						$choices[] = array(
							'value'   => (int) $point->pricepoint_id,
							'label'   => (string) $point->label,
							'count'   => (int) $point->count,
							'checked' => (bool) $point->selected,
						);
					}
					$title = self::store_text( 'ec_pricepoint_widget', 'sidebar_title', self::text( 'price' ) );
					self::print_group( $id, $form, 'pricepoint', 'price', $title, $choices, 'radio', true, $chev );
				}
			}

			if ( $facets && $on( 'sidebar_include_manufacturers' ) ) {
				$brands = wp_easycart_store_facets::brands( $filter, isset( $o['sidebar_manufacturers'] ) ? $o['sidebar_manufacturers'] : '' );
				if ( $brands ) {
					$counts  = wp_easycart_store_facets::counts( $filter, 'brand', array_keys( $brands ) );
					$choices = array();
					foreach ( $brands as $man_id => $name ) {
						$choices[] = self::choice( $man_id, $name, in_array( $man_id, $now['brands'], true ), $counts );
					}
					self::print_group( $id, $form, 'brands[]', 'brand', self::store_text( 'product_details', 'product_details_manufacturer', self::text( 'brands' ) ), $choices, 'checkbox', true, $chev, array( 'counts' => $counts_on ) );
				}
			} elseif ( $on( 'sidebar_include_manufacturers' ) && ! empty( $o['sidebar_manufacturers'] ) && isset( $GLOBALS['ec_manufacturers'] ) ) {
				$current = ( isset( $list->filter->manufacturer ) && is_object( $list->filter->manufacturer ) ) ? (int) $list->filter->manufacturer->manufacturer_id : 0;
				$links   = array();
				foreach ( self::id_list( $o['sidebar_manufacturers'] ) as $man_id ) {
					$man = $GLOBALS['ec_manufacturers']->get_manufacturer( $man_id );
					if ( $man ) {
						$links[] = array(
							'url'     => $storepage->get_manufacturer_link( $man ),
							'label'   => (string) $man->name,
							'current' => (int) $man->manufacturer_id === $current,
						);
					}
				}
				self::print_nav( $id . '_brands', self::store_text( 'product_details', 'product_details_manufacturer', self::text( 'brands' ) ), $links );
			}

			do_action( 'wpeasycart_sidebar_position6', $storepage );

			$words = 1 === $total ? self::text( 'show_one' ) : ( 0 === $total ? self::text( 'show_none' ) : self::text( 'show_products', array( 'count' => number_format_i18n( $total ) ) ) );
			echo '<div class="wpec-filters-actions">';
			echo '<button type="submit" form="' . esc_attr( $form ) . '" class="wpec-filters-apply" data-apply="' . esc_attr( self::text( 'apply' ) ) . '">' . esc_html( $words ) . '</button>';
			if ( $on( 'sidebar_filter_clear' ) && self::applied_count() ) {
				echo '<a class="wpec-filters-clear" href="' . esc_url( self::clear_url() ) . '">' . esc_html( self::text( 'clear_all' ) ) . '</a>';
			}
			echo '</div>';
			echo '</div>';
			echo '<div class="wpec-filters-backdrop" data-wpec-filters-close hidden></div>';
		}

		/**
		 * A group of choices: a fold ( details ) with a fieldset of tick boxes or one-of choices.
		 *
		 * @param string $panel   The panel's id.
		 * @param string $form    The form's id.
		 * @param string $name    Field name ( filter_option[], group_id_0[], pricepoint ).
		 * @param string $key     The group's key ( ids ).
		 * @param string $title   Its heading.
		 * @param array  $choices value, label, checked, count.
		 * @param string $type    checkbox | radio.
		 * @param bool   $open    Unfolded.
		 * @param string $chev    The fold's arrow ( SVG ).
		 * @param array  $args    look check | swatch | pill, counts ( show them ), before ( markup above the choices ).
		 */
		private static function print_group( $panel, $form, $name, $key, $title, $choices, $type, $open, $chev, $args = array() ) {
			$args   = array_merge(
				array(
					'look'   => 'check',
					'counts' => true,
					'before' => '',
					'picked' => 0,
				),
				(array) $args
			);
			$title  = rtrim( trim( $title ), ':' );
			$gid    = $panel . '_' . sanitize_html_class( $key );
			$picked = 0;
			foreach ( $choices as $choice ) {
				if ( $choice['checked'] && '' !== (string) $choice['value'] ) {
					++$picked;
				}
			}
			$picked += (int) $args['picked'];
			echo '<details class="wpec-filters-group" id="' . esc_attr( $gid ) . '"' . ( $open ? ' open' : '' ) . '>';
			echo '<summary class="wpec-filters-group-head"><span class="wpec-filters-group-title">' . esc_html( $title ) . '</span>' . ( $picked ? '<span class="wpec-filters-picked">' . esc_html( number_format_i18n( $picked ) ) . '</span>' : '' ) . $chev . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $chev is static SVG.
			$look = in_array( $args['look'], array( 'check', 'swatch', 'pill' ), true ) ? $args['look'] : 'check';
			$fold = 'check' === $look && count( $choices ) > wp_easycart_store_facets::MORE;
			$find = 'check' === $look && count( $choices ) >= wp_easycart_store_facets::FIND_AT;
			echo '<fieldset class="wpec-filters-fieldset"' . ( $fold ? ' data-more="' . esc_attr( (string) wp_easycart_store_facets::MORE ) . '"' : '' ) . '><legend class="screen-reader-text">' . esc_html( $title ) . '</legend>';
			echo $args['before']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			if ( $find ) {
				$words = self::text( 'find', array( 'group' => $title ) );
				echo '<div class="wpec-filters-find" data-none="' . esc_attr( self::text( 'find_none' ) ) . '" hidden><input type="search" id="' . esc_attr( $gid ) . '_find" aria-label="' . esc_attr( $words ) . '" placeholder="' . esc_attr( $words ) . '" autocomplete="off" /><p class="wpec-filters-find-none" role="status"></p></div>';
			}
			echo '<ul class="wpec-filters-choices is-' . esc_attr( $type ) . ' is-look-' . esc_attr( $look ) . '" id="' . esc_attr( $gid ) . '_list">';
			$shown = 0;
			foreach ( $choices as $n => $choice ) {
				$cid   = $gid . '_' . $n;
				$empty = ! empty( $choice['empty'] );
				$extra = $fold && ! $choice['checked'] && $shown >= wp_easycart_store_facets::MORE;
				if ( ! $extra ) {
					++$shown;
				}
				echo '<li' . ( $extra ? ' class="is-extra"' : '' ) . '><label class="wpec-filters-choice' . ( $empty ? ' is-empty' : '' ) . '" for="' . esc_attr( $cid ) . '"' . ( 'swatch' === $look ? ' title="' . esc_attr( $choice['label'] ) . '"' : '' ) . '>';
				echo '<input type="' . esc_attr( $type ) . '" form="' . esc_attr( $form ) . '" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $choice['value'] ) . '"' . checked( $choice['checked'], true, false ) . ( $empty ? ' disabled' : '' ) . ' />';
				if ( 'swatch' === $look ) {
					/* A colour or picture; a choice without one shows its first letter. The words stay for screen readers and the title. */
					$letter = function_exists( 'mb_substr' ) ? mb_substr( $choice['label'], 0, 1 ) : substr( $choice['label'], 0, 1 );
					echo '<span class="wpec-filters-dot' . ( empty( $choice['swatch'] ) ? ' is-blank' : '' ) . '" aria-hidden="true"' . ( ! empty( $choice['swatch'] ) ? ' style="' . esc_attr( $choice['swatch'] ) . '"' : '' ) . '>' . ( empty( $choice['swatch'] ) ? esc_html( $letter ) : '' ) . '</span>';
				}
				echo 'pill' === $look ? '<span class="wpec-filters-pill">' : '';
				echo '<span class="wpec-filters-label">' . esc_html( $choice['label'] ) . '</span>';
				if ( isset( $choice['count'] ) && $args['counts'] ) {
					echo '<span class="wpec-filters-count">' . esc_html( number_format_i18n( (int) $choice['count'] ) ) . '</span>';
				}
				echo 'pill' === $look ? '</span>' : '';
				echo '</label></li>';
			}
			echo '</ul>';
			if ( $fold && count( $choices ) > $shown ) {
				$more = self::text( 'show_more', array( 'count' => number_format_i18n( count( $choices ) - $shown ) ) );
				echo '<button type="button" class="wpec-filters-more" aria-expanded="false" aria-controls="' . esc_attr( $gid ) . '_list" data-more="' . esc_attr( $more ) . '" data-less="' . esc_attr( self::text( 'show_less' ) ) . '" hidden>' . esc_html( $more ) . '</button>';
			}
			echo '</fieldset></details>';
		}

		/**
		 * One choice: its count, and whether it finds nothing ( never one that is ticked ).
		 *
		 * @param int        $value   Its id.
		 * @param string     $label   Its words.
		 * @param bool       $checked Ticked.
		 * @param array|null $counts  value => count ( null without the engine ).
		 * @return array
		 */
		private static function choice( $value, $label, $checked, $counts ) {
			$choice = array(
				'value'   => (int) $value,
				'label'   => $label,
				'checked' => (bool) $checked,
			);
			if ( is_array( $counts ) ) {
				$choice['count'] = isset( $counts[ (int) $value ] ) ? (int) $counts[ (int) $value ] : 0;
				$choice['empty'] = 0 === $choice['count'] && ! $checked;
			}
			return $choice;
		}

		/**
		 * A swatch's look from its icon: a colour ( #hex ) or a picture.
		 *
		 * @param string $icon ec_optionitem.optionitem_icon.
		 * @return string CSS, or ''.
		 */
		private static function swatch_style( $icon ) {
			$icon = trim( $icon );
			if ( '' === $icon ) {
				return '';
			}
			$hex = sanitize_hex_color( $icon );
			if ( $hex ) {
				return 'background-color:' . $hex;
			}
			if ( preg_match( '#^(https?:)?//|^/#', $icon ) ) {
				return 'background-image:url("' . esc_url_raw( $icon ) . '")';
			}
			if ( defined( 'EC_PLUGIN_DATA_DIRECTORY' ) && file_exists( EC_PLUGIN_DATA_DIRECTORY . '/products/swatches/' . basename( $icon ) ) ) {
				return 'background-image:url("' . esc_url_raw( plugins_url( 'wp-easycart-data/products/swatches/' . basename( $icon ) ) ) . '")';
			}
			return '';
		}

		/**
		 * Price ( the engine, D9 ): a from / to pair of boxes, and the store's price ranges as tick boxes ( several OR'd ) with counts.
		 *
		 * @param ec_filter $filter    The list's filter.
		 * @param string    $panel     The panel's id.
		 * @param string    $form      The form's id.
		 * @param array     $now       current().
		 * @param string    $chev      The fold's arrow.
		 * @param bool      $counts_on Show counts.
		 */
		private static function print_price( $filter, $panel, $form, $now, $chev, $counts_on ) {
			$counts  = wp_easycart_store_facets::counts( $filter, 'price' );
			$symbol  = ( isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) && method_exists( $GLOBALS['currency'], 'get_symbol' ) ) ? html_entity_decode( wp_strip_all_tags( (string) $GLOBALS['currency']->get_symbol() ), ENT_QUOTES, 'UTF-8' ) : '$';
			$low     = isset( $counts['low'] ) && null !== $counts['low'] ? (string) floor( (float) $counts['low'] ) : '';
			$high    = isset( $counts['high'] ) && null !== $counts['high'] ? (string) ceil( (float) $counts['high'] ) : '';
			$box     = function ( $key, $words, $value, $hint ) use ( $panel, $form, $symbol ) {
				$bid = $panel . '_' . $key;
				return '<label class="wpec-filters-price-box" for="' . esc_attr( $bid ) . '"><span class="wpec-filters-price-words">' . esc_html( $words ) . '</span><span class="wpec-filters-price-in"><span aria-hidden="true">' . esc_html( $symbol ) . '</span>'
					. '<input type="number" form="' . esc_attr( $form ) . '" id="' . esc_attr( $bid ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( '' === $value ? '' : (string) $value ) . '" min="0" step="any" inputmode="decimal" placeholder="' . esc_attr( $hint ) . '" /></span></label>';
			};
			$before  = '<div class="wpec-filters-price">' . $box( 'price_min', self::text( 'min' ), $now['price_min'], $low ) . '<span class="wpec-filters-price-dash" aria-hidden="true">–</span>' . $box( 'price_max', self::text( 'max' ), $now['price_max'], $high ) . '</div>';
			$choices = array();
			foreach ( wp_easycart_store_facets::pricepoints() as $point_id => $point ) {
				$picked = in_array( (int) $point_id, $now['pricepoints'], true );
				$choice = self::choice( $point_id, self::pricepoint_label( $point_id ), $picked, $counts );
				if ( ! $picked && 0 === $choice['count'] ) {
					continue; /* As before: a range with nothing in it is left out. */
				}
				$choices[] = $choice;
			}
			$title = self::store_text( 'ec_pricepoint_widget', 'sidebar_title', self::text( 'price' ) );
			self::print_group(
				$panel,
				$form,
				'pricepoint[]',
				'price',
				$title,
				$choices,
				'checkbox',
				true,
				$chev,
				array(
					'counts' => $counts_on,
					'before' => $before,
					'picked' => ( '' !== $now['price_min'] || '' !== $now['price_max'] ) ? 1 : 0,
				)
			);
		}

		/**
		 * The list a store page shows ( ec_storepage keeps it private; a stand-in may hold it as a property ).
		 *
		 * @param object $storepage The store page.
		 * @return object|null ec_productlist
		 */
		public static function list_of( $storepage ) {
			if ( ! is_object( $storepage ) ) {
				return null;
			}
			if ( method_exists( $storepage, 'get_filter_product_list' ) ) {
				return $storepage->get_filter_product_list();
			}
			return ( isset( $storepage->product_list ) && is_object( $storepage->product_list ) ) ? $storepage->product_list : null;
		}

		/**
		 * Category navigation: the chosen categories, else the store's top ones; the one shown now marked.
		 *
		 * @param ec_storepage $storepage The store page.
		 * @param array        $o         The sidebar's settings.
		 * @param string       $panel     The panel's id.
		 */
		private static function print_categories( $storepage, $o, $panel ) {
			global $wpdb;
			$ids = ! empty( $o['sidebar_categories'] ) ? self::id_list( $o['sidebar_categories'] ) : array();
			if ( ! $ids ) {
				/* None picked: the top-level categories, but not the one the category filter groups come from. */
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE parent_id = 0 AND is_active = 1 AND category_id != %d ORDER BY priority DESC, category_name ASC LIMIT 30', ! empty( $o['sidebar_include_category_filters'] ) ? (int) $o['sidebar_category_filter_id'] : 0 ) ) );
			}
			$current = 0;
			$list    = self::list_of( $storepage );
			if ( isset( $list->filter->group_id ) ) {
				$group   = explode( ',', (string) $list->filter->group_id );
				$current = (int) $group[0];
			}
			$links = array();
			foreach ( $ids as $cat_id ) {
				$row = isset( $GLOBALS['ec_categories'] ) ? $GLOBALS['ec_categories']->get_category( $cat_id ) : null;
				if ( ! $row ) {
					continue;
				}
				$cat     = new ec_category( $row );
				$links[] = array(
					'url'     => $cat->get_category_link(),
					'label'   => (string) $cat->options->category_name,
					'current' => (int) $cat_id === $current,
				);
			}
			self::print_nav( $panel . '_cats', self::store_text( 'product_details', 'product_details_categories', self::text( 'categories' ) ), $links );
		}

		/**
		 * A list of links ( categories, brands ) with the one shown now marked.
		 *
		 * @param string $id    The list's id.
		 * @param string $title Its heading.
		 * @param array  $links url, label, current.
		 */
		private static function print_nav( $id, $title, $links ) {
			if ( ! $links ) {
				return;
			}
			echo '<nav class="wpec-filters-nav" aria-labelledby="' . esc_attr( $id ) . '_title"><h3 class="wpec-filters-nav-title" id="' . esc_attr( $id ) . '_title">' . esc_html( rtrim( trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) ), ':' ) ) . '</h3><ul>';
			foreach ( $links as $link ) {
				echo '<li><a href="' . esc_url( $link['url'] ) . '"' . ( $link['current'] ? ' aria-current="page" class="is-current"' : '' ) . '>' . esc_html( wp_strip_all_tags( $link['label'] ) ) . '</a></li>';
			}
			echo '</ul></nav>';
		}

		/* ---------------------------------------------------------------- Store Status */

		/** A store's own copy of the store page template made before 6.0.9 ( '' none ): it keeps the classic sidebar. */
		public static function template_copy() {
			if ( ! defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ) {
				return '';
			}
			$file = EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_product_page.php';
			if ( ! is_readable( $file ) ) {
				return '';
			}
			$code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local template file.
			return false === strpos( $code, 'wp_easycart_store_filters' ) ? $file : '';
		}

		/** Store Status: a store's own copy of the store page keeps the classic sidebar. */
		public static function store_status_rows() {
			if ( 'new' !== self::look() || '' === self::template_copy() || ! get_option( 'ec_option_show_store_sidebar' ) ) {
				return;
			}
			$copy = self::template_copy();
			$text = sprintf(
				/* translators: %s: a file path */
				__( 'Your store has its own copy of the store page template ( %s ), so the store page keeps the older sidebar instead of the filter panel. Remove the copy, or copy WP EasyCart’s template again, to use it.', 'wp-easycart' ),
				wp_basename( dirname( $copy ) ) . '/' . wp_basename( $copy )
			);
			echo '<div class="ec_status_warning"><div class="dashicons-before dashicons-warning"></div><span class="ec_status_label">' . esc_html( $text ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=products#pr_list' ) ) . '">' . esc_html__( 'Open Settings › Products', 'wp-easycart' ) . '</a></span></div>';
		}
	}

	wp_easycart_store_filters::init();

endif;
