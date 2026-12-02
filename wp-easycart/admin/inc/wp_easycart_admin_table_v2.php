<?php
/**
 * WP EasyCart Admin Table V2 - Base Class
 *
 * Modern, reusable admin table with support for:
 * - Table, Card, and Spreadsheet view modes
 * - Health dashboard stat cards
 * - Pill-based filters
 * - Inline editing
 * - Bulk edit modal
 * - Toast notifications
 * - Undo history
 *
 * Extended by page-specific classes (e.g., wp_easycart_admin_product_table)
 * to add custom columns, views, and AJAX endpoints.
 *
 * @since 5.x.x
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_table_v2' ) ) :

	class wp_easycart_admin_table_v2 {

		protected $wpdb;

		/* Core table config */
		protected $table;
		protected $table_id;
		protected $table_class = '';
		protected $key;
		protected $custom_header;
		protected $icon;
		/** Extra context shown after the record count in the header's context line. @since 6.0.0 */
		protected $subline;

		/* Add new */
		protected $add_new = true;
		protected $add_new_action = 'add-new';
		protected $add_new_label;
		protected $add_new_reset = false;
		protected $add_new_reset_var = '';
		protected $add_new_reset_val = '';
		protected $add_new_js = '';
		protected $add_new_css = 'ec_page_title_button ec_admin_process_click';

		/* Cancel */
		protected $cancel = false;
		protected $cancel_link = '';
		protected $cancel_label;

		/* Docs */
		protected $docs_guide;
		protected $docs_link;

		/* Sorting */
		protected $current_sort_column;
		protected $default_sort_column;
		protected $current_sort_direction;
		protected $default_sort_direction;

		/* Columns */
		protected $list_columns = array();
		protected $search_columns = array();

		/* Pagination */
		protected $current_page;
		protected $perpage;
		protected $perpage_options;

		/* Actions */
		protected $bulk_actions;
		protected $bulk_variables;
		protected $actions;

		/* Filters */
		protected $filters = array();
		/** The drawer's order of the filters, as indices of $filters ( set_filter_order() ). @since 6.0.4 */
		protected $filter_order = array();
		protected $search_term;
		protected $search_disabled = false;

		/* Labels */
		protected $item_label;
		protected $item_label_plural;

		/* Data */
		protected $record_count = 0;
		protected $showing = 0;
		protected $total_pages;
		protected $results;

		/* Joins / custom SQL */
		protected $custom_join = '';
		protected $join = '';
		protected $custom_where = '';
		protected $custom_select = '';

		/* Importer */
		protected $importer = false;
		protected $importer_button;

		/* Misc */
		protected $sortable = false;
		protected $get_vars = array();
		protected $page_url;
		protected $query_params;
		protected $date_diff;

		/* V2-specific config */
		protected $view_modes = array( 'table', 'card', 'spreadsheet' );
		protected $current_view_mode = 'table';
		protected $health_stats = array();

		/**
		 * Names of quick filters that have no tile of their own ( health_filter => label ), for the filter tag. @since 6.0.5
		 *
		 * @var array
		 */
		protected $health_labels = array();
		protected $inline_editable_columns = array();
		protected $spreadsheet_columns = array();
		protected $completeness_fields = array();
		protected $row_menu_actions = array();
		protected $bulk_edit_fields = array();

		/* Columns chooser ( 6.0.2, see set_list_columns() ) */
		/** Option: each list's store default columns, table id => array( 'order', 'hidden' ). @since 6.0.2 */
		const COLUMNS_OPTION = 'wp_easycart_admin_list_columns';
		/** User meta prefix ( + table id ) for a person's own columns. @since 6.0.2 */
		const COLUMNS_META = 'ecv2_list_columns_';
		/** Nonce action of ecv2_list_columns_save. @since 6.0.2 */
		const COLUMNS_NONCE = 'wp-easycart-ecv2-list-columns';
		/**
		 * Lists that WP EasyCart PRO draws with a cell for every column, up to the PRO version that skips hidden ones: they
		 * keep their declared columns while an older PRO is active ( the gift card list before PRO 6.0.2 ). @since 6.0.2
		 */
		const COLUMNS_PRO_MIN = array( 'wp_easycart_admin_giftcard_table' => '6.0.2' );
		/**
		 * Whether this list offers the Columns chooser ( set_column_chooser() ).
		 *
		 * @since 6.0.2
		 * @var bool
		 */
		protected $column_chooser = true;
		/**
		 * The columns as declared, before the viewer's choice is applied to $list_columns.
		 *
		 * @since 6.0.2
		 * @var array
		 */
		protected $column_definitions = array();
		/**
		 * The chooser's rows in display order: array( 'key', 'label', 'locked', 'shown' ).
		 *
		 * @since 6.0.2
		 * @var array
		 */
		protected $column_catalog = array();
		/**
		 * Where the columns shown come from: user | store | default.
		 *
		 * @since 6.0.2
		 * @var string
		 */
		protected $column_choice_source = 'default';

		public function __construct() {
			global $wpdb;
			$this->wpdb = $wpdb;

			$this->add_new_label = __( 'Add New', 'wp-easycart' );
			$this->cancel_label = __( 'Cancel', 'wp-easycart' );

			// Calculate date offset for display.
			$now_server = $this->wpdb->get_var( 'SELECT NOW() AS the_time' );
			$now_timestamp = strtotime( $now_server );
			$now_gmt_timestamp = time();
			$storage_offset = $now_timestamp - $now_gmt_timestamp;
			$local_offset = get_option( 'gmt_offset' ) * 60 * 60;
			$this->date_diff = $local_offset - $storage_offset;

			// Read GET params for sorting / paging.
			if ( isset( $_GET['orderby'] ) && '' != $_GET['orderby'] ) {
				$this->current_sort_column = sanitize_text_field( preg_replace( '/[^a-zA-Z0-9\_\.]/', '', wp_unslash( $_GET['orderby'] ) ) );
			}
			$this->current_sort_direction = ( isset( $_GET['order'] ) && 'desc' == strtolower( $_GET['order'] ) ) ? 'desc' : 'asc';

			if ( isset( $_GET['pagenum'] ) && '' != $_GET['pagenum'] ) {
				$this->current_page = (int) $_GET['pagenum'];
			} else {
				$this->current_page = 1;
			}
			$this->perpage_options = array( 10, 25, 50, 100, 250, 500 );
			if ( isset( $_GET['perpage'] ) ) {
				$this->perpage = $this->clamp_perpage( (int) $_GET['perpage'] );
			} else if ( isset( $_COOKIE['wpeasycart_admin_perpage'] ) ) {
				$this->perpage = $this->clamp_perpage( (int) $_COOKIE['wpeasycart_admin_perpage'] );
			} else if ( (int) get_option( 'ec_option_admin_default_perpage' ) > 0 ) {
				$this->perpage = $this->clamp_perpage( (int) get_option( 'ec_option_admin_default_perpage' ) );
			} else {
				$this->perpage = 25;
			}

			// Default bulk actions.
			$this->bulk_actions = array(
				array( 'name' => 'delete', 'label' => __( 'Delete', 'wp-easycart' ) ),
				array( 'name' => 'export', 'label' => __( 'Export', 'wp-easycart' ) ),
			);

			// Parse URL.
			$uri_parts = explode( '?', sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 2 );
			$this->page_url = $uri_parts[0];
			$this->query_params = array();
			if ( isset( $uri_parts[1] ) ) {
				$params = explode( '&', $uri_parts[1] );
				foreach ( $params as $param ) {
					$this->query_params[] = explode( '=', $param );
				}
			}

			// View mode from GET or cookie.
			if ( isset( $_GET['view_mode'] ) && in_array( $_GET['view_mode'], $this->view_modes, true ) ) {
				$this->current_view_mode = sanitize_key( $_GET['view_mode'] );
			} else if ( isset( $_COOKIE['wpeasycart_admin_view_mode'] ) && in_array( $_COOKIE['wpeasycart_admin_view_mode'], $this->view_modes, true ) ) {
				$this->current_view_mode = sanitize_key( $_COOKIE['wpeasycart_admin_view_mode'] );
			}
		}

		public function set_table( $table, $key ) {
			$this->table = $table;
			$this->key = $key;
			$this->resolve_perpage();
		}
		/**
		 * Clamp a requested page size to the declared per-page options: never below 1
		 * ( division by zero in total_pages ) and never above the largest option, so
		 * ?perpage=1000000 cannot make a list load or render a whole table.
		 *
		 * @since 6.0.0
		 *
		 * @param int $perpage Requested rows per page.
		 * @return int
		 */
		protected function clamp_perpage( $perpage ) {
			$perpage = (int) $perpage;
			if ( $perpage < 1 ) {
				return 25;
			}
			$max = ( is_array( $this->perpage_options ) && ! empty( $this->perpage_options ) ) ? (int) max( $this->perpage_options ) : 500;
			return min( $perpage, max( 1, $max ) );
		}

		protected function resolve_perpage() {
			$user_id = get_current_user_id();
			$meta_key = 'wpeasycart_admin_perpage_' . $this->table;

			if ( isset( $_GET['perpage'] ) ) {
				$this->perpage = $this->clamp_perpage( (int) $_GET['perpage'] );
				if ( $user_id && in_array( $this->perpage, $this->perpage_options, true ) ) {
					update_user_meta( $user_id, $meta_key, $this->perpage );
				}
				return;
			}

			if ( $user_id ) {
				$saved = (int) get_user_meta( $user_id, $meta_key, true );
				if ( $saved && in_array( $saved, $this->perpage_options, true ) ) {
					$this->perpage = $saved;
					return;
				}
			}

			if ( isset( $_COOKIE['wpeasycart_admin_perpage'] ) && in_array( (int) $_COOKIE['wpeasycart_admin_perpage'], $this->perpage_options, true ) ) {
				$this->perpage = (int) $_COOKIE['wpeasycart_admin_perpage'];
				return;
			}

			$default = (int) get_option( 'ec_option_admin_default_perpage' );
			if ( $default && in_array( $default, $this->perpage_options, true ) ) {
				$this->perpage = $default;
				return;
			}

			$this->perpage = 25;
		}
		/**
		 * The list's id: the table's HTML id, and the key of each person's column choice.
		 *
		 * @since 6.0.2 Setting it applies the viewer's column choice.
		 *
		 * @param string $table_id Table id.
		 */
		public function set_table_id( $table_id ) {
			$this->table_id = $table_id;
			$this->apply_column_choice();
		}
		/**
		 * Extra class(es) on the <table> so child tables can scope layout CSS
		 * (e.g. fixed column widths) without affecting other V2 lists.
		 */
		public function set_table_class( $table_class ) {
			$this->table_class = trim( (string) $table_class );
		}
		public function set_default_sort( $default_sort_column, $default_sort_direction ) {
			$this->default_sort_column = $default_sort_column;
			$this->default_sort_direction = $default_sort_direction;
		}
		public function set_header( $header ) {
			$this->custom_header = $header;
		}
		/**
		 * Append page context to the header's context line, after the record count.
		 * Plain text, one short phrase ( "6 low stock" ). @since 6.0.0
		 */
		public function set_subline( $text ) {
			$this->subline = $text;
		}

		public function set_icon( $icon ) {
			$this->icon = $icon;
		}
		public function set_add_new( $add_new, $add_new_action = '', $add_new_label = '', $add_new_reset = false, $add_new_reset_var = '', $add_new_reset_val = '' ) {
			$this->add_new = $add_new;
			$this->add_new_action = $add_new_action;
			$this->add_new_label = $add_new_label;
			$this->add_new_reset = $add_new_reset;
			$this->add_new_reset_var = $add_new_reset_var;
			$this->add_new_reset_val = $add_new_reset_val;
		}
		public function set_add_new_js( $add_new_js ) {
			$this->add_new_js = $add_new_js;
		}

		/**
		 * 6.0.4: the Add new button's own address ( '' = the list's add-new action ).
		 *
		 * @var string
		 */
		protected $add_new_href = '';

		/**
		 * The Add new button's own address, in place of the list's add-new action.
		 *
		 * @since 6.0.4
		 * @param string $href Address.
		 */
		public function set_add_new_href( $href ) {
			$this->add_new_href = (string) $href;
		}

		/**
		 * The Add new button's address.
		 *
		 * @since 6.0.4
		 * @return string
		 */
		protected function add_new_url() {
			return '' !== $this->add_new_href ? $this->add_new_href : $this->get_url( 'ec_admin_form_action', $this->add_new_action, $this->add_new_reset, $this->add_new_reset_var, $this->add_new_reset_val );
		}
		public function set_add_new_css( $add_new_css ) {
			$this->add_new_css = $add_new_css;
		}
		public function set_cancel( $cancel, $cancel_link, $cancel_label ) {
			$this->cancel = $cancel;
			$this->cancel_link = $cancel_link;
			$this->cancel_label = $cancel_label;
		}
		/**
		 * The list's columns, in order. Each column is an array:
		 *
		 *  - name            The result field ( or the alias its 'select' gives ). Also the column's key, its cell class
		 *                    ( ecv2-cell-<name> ) and its sort key.
		 *  - label           Header text.
		 *  - format          How the cell is drawn ( print_cell_content() ). 'hidden' = data for other cells: selected,
		 *                    never printed, never offered in the Columns chooser.
		 *  - select, is_concat + concat, orderby, width, tablet_hide, laptop_hide, mobile_hide, linked, is_id: as before.
		 *  - primary         ( 6.0.2 ) true on the column that carries the row's link or main control when that is not the
		 *                    first column marked 'linked' ( or, with none, the first column with a label ). That column is
		 *                    always shown; the row checkbox and the row actions are never columns, so they always show too.
		 *  - default_hidden  ( 6.0.2 ) true: the column starts hidden and each person ( or the store default ) can turn it
		 *                    on under Columns. For a column an extension adds to a busy list, such as the orders list,
		 *                    through its columns filter. Only lists with the chooser use it.
		 *  - chooser_label   ( 6.0.2 ) The column's name in the Columns chooser when its header is blank ( an image ).
		 *
		 * Columns chooser ( 6.0.2 ): each person can hide and reorder a list's printed columns from the toolbar. Their own
		 * choice ( user meta COLUMNS_META . table id ) beats the store default ( option COLUMNS_OPTION, saved by someone
		 * with manage_options ), and both beat the declaration. A saved column that is no longer declared is ignored; a
		 * column declared since shows, before the column declared after it, unless it is default_hidden. The choice is
		 * applied here and in set_table_id(): $list_columns comes back in the chosen order and a hidden column keeps its
		 * place with 'format' => 'hidden' ( 'chooser_format' holds its own ), so its data is still selected for other
		 * cells, sorting and search, and every loop that skips 'hidden' columns leaves out its header and cells.
		 * $column_definitions keeps the list as declared. A list that draws its cells another way turns the chooser off
		 * with set_column_chooser( false ).
		 *
		 * @since 6.0.2 Applies the viewer's column choice.
		 *
		 * @param array $list_columns Column definitions.
		 */
		public function set_list_columns( $list_columns ) {
			$this->list_columns       = $list_columns;
			$this->column_definitions = is_array( $list_columns ) ? $list_columns : array();
			$this->apply_column_choice();
		}

		/**
		 * Offer the Columns chooser on this list ( on by default ). Off, every declared column shows, default_hidden
		 * ones included.
		 *
		 * @since 6.0.2
		 *
		 * @param bool $on Whether the list offers the chooser.
		 */
		public function set_column_chooser( $on ) {
			$this->column_chooser = (bool) $on;
			$this->apply_column_choice();
		}

		/**
		 * Rebuild $list_columns from the declaration and the viewer's choice ( see set_list_columns() ).
		 *
		 * @since 6.0.2
		 */
		protected function apply_column_choice() {
			$this->column_catalog       = array();
			$this->column_choice_source = 'default';
			if ( empty( $this->column_definitions ) ) {
				return;
			}
			$this->list_columns = $this->column_definitions;
			if ( ! $this->column_chooser_on() ) {
				return;
			}
			$defs      = self::chooser_columns( $this->column_definitions );
			$choosable = 0;
			foreach ( $defs as $def ) {
				if ( ! $def['locked'] ) {
					++$choosable;
				}
			}
			if ( $choosable < 1 ) {
				return;
			}
			$saved                      = self::saved_column_choice( $this->table_id, get_current_user_id() );
			$this->column_choice_source = $saved['source'];
			$shown                      = self::arrange_columns( $defs, $saved['choice'] );
			$order                      = array_keys( $shown );

			/* The chooser's columns trade places among their own slots; data columns ( and anything else ) stay put. */
			$by_key = array();
			foreach ( $this->column_definitions as $col ) {
				if ( self::is_chooser_slot( $col, $by_key ) ) {
					$by_key[ (string) $col['name'] ] = $col;
				}
			}
			$columns = array();
			$seen    = array();
			$slot    = 0;
			foreach ( $this->column_definitions as $col ) {
				if ( ! self::is_chooser_slot( $col, $seen ) ) {
					$columns[] = $col;
					continue;
				}
				$seen[ (string) $col['name'] ] = true;
				$key                           = (string) $order[ $slot ];
				++$slot;
				$column = $by_key[ $key ];
				if ( ! $shown[ $key ] ) {
					$column['chooser_format'] = isset( $column['format'] ) ? $column['format'] : '';
					$column['format']         = 'hidden';
				}
				$columns[] = $column;
			}
			$this->list_columns = $columns;
			foreach ( $shown as $key => $on ) {
				$this->column_catalog[] = array(
					'key'    => (string) $key,
					'label'  => $defs[ $key ]['label'],
					'locked' => $defs[ $key ]['locked'],
					'shown'  => (bool) $on,
				);
			}
		}

		/**
		 * Whether this list applies and offers the Columns chooser now.
		 *
		 * @since 6.0.2
		 *
		 * @return bool
		 */
		protected function column_chooser_on() {
			if ( ! $this->column_chooser || ! is_string( $this->table_id ) || '' === sanitize_key( $this->table_id ) ) {
				return false;
			}
			return self::column_chooser_supported( get_class( $this ), defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) ? WP_EASYCART_ADMIN_PRO_VERSION : '' );
		}

		/**
		 * False for a list in COLUMNS_PRO_MIN while the active WP EasyCart PRO is older than the version named there.
		 *
		 * @since 6.0.2
		 *
		 * @param string $class_name  The list's class.
		 * @param string $pro_version WP_EASYCART_ADMIN_PRO_VERSION, '' without PRO.
		 * @return bool
		 */
		public static function column_chooser_supported( $class_name, $pro_version ) {
			$minimums   = self::COLUMNS_PRO_MIN;
			$class_name = strtolower( (string) $class_name );
			if ( ! isset( $minimums[ $class_name ] ) ) {
				return true;
			}
			return '' !== (string) $pro_version && version_compare( (string) $pro_version, $minimums[ $class_name ], '>=' );
		}

		/**
		 * A column's key is its name when that is a plain identifier ( letters, digits, _ and -, not starting with a
		 * digit ). A printed column without one is always shown and not listed in the chooser.
		 *
		 * @since 6.0.2
		 *
		 * @param mixed $key Column name.
		 * @return bool
		 */
		public static function is_column_key( $key ) {
			return is_string( $key ) && 1 === preg_match( '/^[A-Za-z_][A-Za-z0-9_\-]{0,99}$/', $key );
		}

		/**
		 * A printed column with a plain key that is not already in $seen ( only the first of two same-named columns ).
		 *
		 * @since 6.0.2
		 *
		 * @param mixed $col  Column definition.
		 * @param array $seen Keys already taken.
		 * @return bool
		 */
		protected static function is_chooser_slot( $col, $seen ) {
			return is_array( $col ) && ( ! isset( $col['format'] ) || 'hidden' !== $col['format'] ) && isset( $col['name'] ) && self::is_column_key( $col['name'] ) && ! isset( $seen[ (string) $col['name'] ] );
		}

		/**
		 * The columns the chooser lists, in declared order: key => array( 'label', 'locked', 'default_hidden' ). The
		 * locked one is the primary column ( see set_list_columns() ).
		 *
		 * @since 6.0.2
		 *
		 * @param array $columns Column definitions.
		 * @return array
		 */
		public static function chooser_columns( $columns ) {
			$printable = array();
			foreach ( (array) $columns as $col ) {
				if ( self::is_chooser_slot( $col, $printable ) ) {
					$printable[ (string) $col['name'] ] = $col;
				}
			}
			if ( empty( $printable ) ) {
				return array();
			}
			$primary = '';
			foreach ( array( 'primary', 'linked' ) as $flag ) {
				foreach ( $printable as $key => $col ) {
					if ( '' === $primary && ! empty( $col[ $flag ] ) ) {
						$primary = (string) $key;
					}
				}
			}
			if ( '' === $primary ) {
				foreach ( $printable as $key => $col ) {
					if ( '' === $primary && isset( $col['label'] ) && '' !== trim( wp_strip_all_tags( (string) $col['label'] ) ) ) {
						$primary = (string) $key;
					}
				}
			}
			if ( '' === $primary ) {
				$keys    = array_keys( $printable );
				$primary = (string) $keys[0];
			}
			$defs = array();
			foreach ( $printable as $key => $col ) {
				$label = '';
				foreach ( array( 'chooser_label', 'label' ) as $field ) {
					if ( '' === $label && isset( $col[ $field ] ) ) {
						$label = trim( wp_strip_all_tags( (string) $col[ $field ] ) );
					}
				}
				$defs[ (string) $key ] = array(
					'label'          => '' !== $label ? $label : ucwords( str_replace( array( '_', '-' ), ' ', (string) $key ) ),
					'locked'         => ( (string) $key === $primary ),
					'default_hidden' => ( (string) $key !== $primary && ! empty( $col['default_hidden'] ) ),
				);
			}
			return $defs;
		}

		/**
		 * Which columns show, in which order: key => shown, in display order. Without a choice, the declared order with
		 * default_hidden columns off. With one, its order and hidden columns; a key it does not know yet goes before the
		 * nearest column declared after it ( so a column an extension puts "before Fulfillment" lands there, and one it
		 * appends lands at the end ) and follows default_hidden; a key it holds that is no longer declared is dropped.
		 * The locked column always shows.
		 *
		 * @since 6.0.2
		 *
		 * @param array      $defs   chooser_columns().
		 * @param array|null $choice array( 'order' => keys, 'hidden' => keys ), or null.
		 * @return array
		 */
		public static function arrange_columns( $defs, $choice ) {
			$declared = array();
			foreach ( array_keys( (array) $defs ) as $key ) {
				$declared[] = (string) $key;
			}
			$shown = array();
			if ( ! is_array( $choice ) || empty( $choice['order'] ) ) {
				foreach ( $declared as $key ) {
					$shown[ $key ] = $defs[ $key ]['locked'] || ! $defs[ $key ]['default_hidden'];
				}
				return $shown;
			}
			$known  = array_values( array_unique( array_map( 'strval', (array) $choice['order'] ) ) );
			$hidden = array_map( 'strval', isset( $choice['hidden'] ) ? (array) $choice['hidden'] : array() );
			$order  = array_values( array_intersect( $known, $declared ) );
			$count  = count( $declared );
			foreach ( $declared as $i => $key ) {
				if ( in_array( $key, $known, true ) ) {
					continue;
				}
				$at = count( $order );
				for ( $j = $i + 1; $j < $count; $j++ ) {
					$next = array_search( $declared[ $j ], $order, true );
					if ( false !== $next ) {
						$at = $next;
						break;
					}
				}
				array_splice( $order, $at, 0, array( $key ) );
			}
			foreach ( $order as $key ) {
				if ( $defs[ $key ]['locked'] ) {
					$shown[ $key ] = true;
				} elseif ( in_array( $key, $known, true ) ) {
					$shown[ $key ] = ! in_array( $key, $hidden, true );
				} else {
					$shown[ $key ] = ! $defs[ $key ]['default_hidden'];
				}
			}
			return $shown;
		}

		/**
		 * A stored choice cleaned up: array( 'order' => keys, 'hidden' => keys ), or null when there is none.
		 *
		 * @since 6.0.2
		 *
		 * @param mixed $raw User meta or option value.
		 * @return array|null
		 */
		public static function clean_column_choice( $raw ) {
			if ( ! is_array( $raw ) || empty( $raw['order'] ) || ! is_array( $raw['order'] ) ) {
				return null;
			}
			$order  = array_values( array_unique( array_filter( $raw['order'], array( __CLASS__, 'is_column_key' ) ) ) );
			$hidden = isset( $raw['hidden'] ) && is_array( $raw['hidden'] ) ? array_values( array_unique( array_filter( $raw['hidden'], array( __CLASS__, 'is_column_key' ) ) ) ) : array();
			if ( empty( $order ) ) {
				return null;
			}
			return array(
				'order'  => $order,
				'hidden' => array_values( array_intersect( $hidden, $order ) ),
			);
		}

		/**
		 * The store default for a list, or null.
		 *
		 * @since 6.0.2
		 *
		 * @param string $table_id List's table id.
		 * @return array|null
		 */
		public static function store_column_choice( $table_id ) {
			$all      = get_option( self::COLUMNS_OPTION, array() );
			$table_id = sanitize_key( $table_id );
			return ( is_array( $all ) && '' !== $table_id && isset( $all[ $table_id ] ) ) ? self::clean_column_choice( $all[ $table_id ] ) : null;
		}

		/**
		 * The choice that applies to a person on a list: their own, else the store default, else none.
		 *
		 * @since 6.0.2
		 *
		 * @param string $table_id List's table id.
		 * @param int    $user_id  WordPress user ( 0 = nobody signed in ).
		 * @return array array( 'choice' => array|null, 'source' => 'user'|'store'|'default' ).
		 */
		public static function saved_column_choice( $table_id, $user_id ) {
			$table_id = sanitize_key( $table_id );
			$choice   = null;
			$source   = 'default';
			if ( '' !== $table_id && (int) $user_id > 0 ) {
				$choice = self::clean_column_choice( get_user_meta( (int) $user_id, self::COLUMNS_META . $table_id, true ) );
				$source = ( null !== $choice ) ? 'user' : 'default';
			}
			if ( '' !== $table_id && null === $choice ) {
				$choice = self::store_column_choice( $table_id );
				$source = ( null !== $choice ) ? 'store' : 'default';
			}
			return array(
				'choice' => $choice,
				'source' => $source,
			);
		}

		/**
		 * What the chooser signs when it draws, so a save can only name the columns that list offered.
		 *
		 * @since 6.0.2
		 *
		 * @param string   $table_id List's table id.
		 * @param string[] $keys     Every listed key, in the order the panel sends them.
		 * @param string[] $locked   The keys that cannot be hidden.
		 * @param int      $user_id  The person.
		 * @return string
		 */
		public static function column_signature( $table_id, $keys, $locked, $user_id ) {
			return wp_hash( 'ecv2-list-columns|' . (int) $user_id . '|' . sanitize_key( $table_id ) . '|' . implode( ',', (array) $keys ) . '|' . implode( ',', (array) $locked ) );
		}

		/**
		 * Someone who works in the EasyCart admin lists ( any of its screens ).
		 *
		 * @since 6.0.2
		 *
		 * @return bool
		 */
		public static function can_choose_columns() {
			foreach ( array( 'manage_options', 'wpec_manager', 'wpec_products', 'wpec_orders', 'wpec_users', 'wpec_marketing', 'wpec_settings', 'wpec_diagnostics' ) as $capability ) {
				if ( current_user_can( $capability ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- a fixed list of WordPress and EasyCart capabilities.
					return true;
				}
			}
			return false;
		}

		/**
		 * Save a Columns chooser request ( ecv2_list_columns_save, after its guard ).
		 *
		 * @since 6.0.2
		 *
		 * @param string   $op       user ( my columns ) | reset ( drop mine ) | store ( default for everyone ) | clear_store.
		 * @param string   $table_id List's table id.
		 * @param string[] $keys     Keys the panel was drawn with.
		 * @param string[] $locked   Keys it could not hide.
		 * @param string   $sig      column_signature() of those.
		 * @param string[] $order    Chosen order.
		 * @param string[] $hidden   Chosen hidden keys.
		 * @param int      $user_id  The person saving.
		 * @return array|WP_Error array( 'op', 'choice', 'message' ).
		 */
		public static function save_column_choice( $op, $table_id, $keys, $locked, $sig, $order, $hidden, $user_id ) {
			$table_id = sanitize_key( $table_id );
			$keys     = array_values( array_map( 'strval', (array) $keys ) );
			$locked   = array_values( array_map( 'strval', (array) $locked ) );
			$user_id  = (int) $user_id;
			$expired  = new WP_Error( 'ecv2_list_columns_changed', __( 'This list has changed since the page loaded. Reload the page and try again.', 'wp-easycart' ) );
			if ( '' === $table_id || $user_id < 1 || empty( $keys ) || count( $keys ) !== count( array_filter( $keys, array( __CLASS__, 'is_column_key' ) ) ) || array_diff( $locked, $keys ) ) {
				return $expired;
			}
			if ( ! is_string( $sig ) || '' === $sig || ! hash_equals( self::column_signature( $table_id, $keys, $locked, $user_id ), $sig ) ) {
				return $expired;
			}
			if ( ! in_array( $op, array( 'user', 'reset', 'store', 'clear_store' ), true ) ) {
				return new WP_Error( 'ecv2_list_columns_op', __( 'Your columns could not be saved. Try again.', 'wp-easycart' ) );
			}
			if ( in_array( $op, array( 'store', 'clear_store' ), true ) && ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'ecv2_list_columns_store', __( 'Only an administrator can change the default for everyone.', 'wp-easycart' ) );
			}
			$meta_key = self::COLUMNS_META . $table_id;
			$all      = get_option( self::COLUMNS_OPTION, array() );
			$all      = is_array( $all ) ? $all : array();
			$choice   = null;
			if ( in_array( $op, array( 'user', 'store' ), true ) ) {
				/* Only keys this list offered; every offered key is recorded, so a column added later is known to be new. */
				$chosen = array();
				foreach ( array_merge( array_map( 'strval', (array) $order ), $keys ) as $key ) {
					if ( in_array( $key, $keys, true ) && ! in_array( $key, $chosen, true ) ) {
						$chosen[] = $key;
					}
				}
				$off = array();
				foreach ( array_map( 'strval', (array) $hidden ) as $key ) {
					if ( in_array( $key, $keys, true ) && ! in_array( $key, $locked, true ) && ! in_array( $key, $off, true ) ) {
						$off[] = $key;
					}
				}
				$choice = array(
					'order'  => $chosen,
					'hidden' => $off,
				);
			}
			if ( 'user' === $op ) {
				update_user_meta( $user_id, $meta_key, $choice );
				$message = __( 'Columns saved.', 'wp-easycart' );
			} elseif ( 'reset' === $op ) {
				delete_user_meta( $user_id, $meta_key );
				$message = __( 'Columns reset to the default.', 'wp-easycart' );
			} elseif ( 'store' === $op ) {
				$all[ $table_id ] = $choice;
				update_option( self::COLUMNS_OPTION, $all, false );
				/* The administrator now sees what everyone sees. */
				delete_user_meta( $user_id, $meta_key );
				$message = __( 'These columns are now the default for everyone.', 'wp-easycart' );
			} else {
				unset( $all[ $table_id ] );
				update_option( self::COLUMNS_OPTION, $all, false );
				$message = __( 'The default for everyone is cleared.', 'wp-easycart' );
			}
			return array(
				'op'      => $op,
				'choice'  => $choice,
				'message' => $message,
			);
		}

		public function set_search_columns( $search_columns ) {
			$this->search_columns = $search_columns;
		}
		public function set_search_disabled( $search_disabled ) {
			$this->search_disabled = $search_disabled;
		}
		public function set_per_page( $per_page ) {
			$this->perpage = $this->clamp_perpage( $per_page );
		}

		/**
		 * Current value of filter N from the request, sanitized ( '' when unset ).
		 *
		 * @since 6.0.0
		 *
		 * @param int $index Filter index.
		 * @return string
		 */
		protected function filter_value( $index ) {
			$key = 'filter_' . (int) $index;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter; the value only selects which rows are shown.
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		}
		/**
		 * @since 6.0.1 Anything that deletes goes to the end of the menu, whatever order a list declares its actions
		 * in, so the destructive choice is never next to an everyday one.
		 */
		public function set_bulk_actions( $bulk_actions ) {
			$keep   = array();
			$delete = array();
			foreach ( (array) $bulk_actions as $action ) {
				$name = isset( $action['name'] ) ? (string) $action['name'] : '';
				if ( '' !== $name && false !== strpos( $name, 'delete' ) ) {
					$delete[] = $action;
				} else {
					$keep[] = $action;
				}
			}
			$this->bulk_actions = array_merge( $keep, $delete );
		}
		public function set_bulk_action_hidden_variables( $bulk_variables ) {
			$this->bulk_variables = $bulk_variables;
		}
		public function set_actions( $actions ) {
			$this->actions = $actions;
		}
		public function set_filters( $filters ) {
			$this->filters = $filters;
		}
		/**
		 * The order the drawer and the active filter tags show the filters in. A filter's index is its name in the address
		 * ( filter_N ), which links from other screens and bookmarks carry, so a list adds a filter at the end and shows it
		 * where it belongs with this. Indices left out follow in their own order.
		 *
		 * @since 6.0.4
		 * @param int[] $indices Indices of the filters, in the order to show them.
		 */
		public function set_filter_order( $indices ) {
			$this->filter_order = array_map( 'intval', (array) $indices );
		}
		/**
		 * Every filter's index, in the order the drawer shows them.
		 *
		 * @since 6.0.4
		 * @return int[]
		 */
		protected function filter_display_order() {
			$count = count( $this->filters );
			$order = array();
			foreach ( $this->filter_order as $index ) {
				if ( $index >= 0 && $index < $count && ! in_array( $index, $order, true ) ) {
					$order[] = $index;
				}
			}
			for ( $i = 0; $i < $count; $i++ ) {
				if ( ! in_array( $i, $order, true ) ) {
					$order[] = $i;
				}
			}
			return $order;
		}
		public function set_label( $single, $plural ) {
			$this->item_label = $single;
			$this->item_label_plural = $plural;
		}
		public function set_join( $join ) {
			$this->join = $join;
		}
		public function set_custom_where( $custom_where ) {
			$this->custom_where = $custom_where;
		}
		public function set_custom_select( $custom_select ) {
			$this->custom_select = $custom_select;
		}
		public function set_docs_link( $guide, $docs_link ) {
			$this->docs_guide = $guide;
			$this->docs_link = $docs_link;
		}
		public function set_importer( $importer, $importer_button ) {
			$this->importer = $importer;
			$this->importer_button = $importer_button;
		}
		public function set_get_vars( $get_vars ) {
			$this->get_vars = $get_vars;
		}
		public function set_sortable( $sortable ) {
			$this->sortable = $sortable;
		}

		/* V2-specific setters */
		/**
		 * @since 6.0.0 The view mode is resolved in the constructor, before a list says which modes it has, so a "card"
		 * cookie set on another list used to stick here: the table was hidden, the generic card view took over and the
		 * toggle was not printed ( one mode ), leaving no way back. A mode this list does not offer now falls back to
		 * its first one.
		 */
		public function set_view_modes( $modes ) {
			$this->view_modes = $modes;
			if ( ! in_array( $this->current_view_mode, $this->view_modes, true ) ) {
				$this->current_view_mode = ( isset( $this->view_modes[0] ) && in_array( 'table', $this->view_modes, true ) ) ? 'table' : ( isset( $this->view_modes[0] ) ? $this->view_modes[0] : 'table' );
			}
		}
		public function set_health_stats( $stats ) {
			$this->health_stats = $stats;
		}
		public function set_inline_editable_columns( $columns ) {
			$this->inline_editable_columns = $columns;
		}
		public function set_spreadsheet_columns( $columns ) {
			$this->spreadsheet_columns = $columns;
		}
		public function set_completeness_fields( $fields ) {
			$this->completeness_fields = $fields;
		}
		public function set_row_menu_actions( $actions ) {
			$this->row_menu_actions = $actions;
		}
		public function set_bulk_edit_fields( $fields ) {
			$this->bulk_edit_fields = $fields;
		}

		public function print_table() {
			$this->get_data();

			echo '<div class="ecv2-wrap" data-table-id="' . esc_attr( $this->table_id ) . '" data-key="' . esc_attr( $this->key ) . '" data-view-mode="' . esc_attr( $this->current_view_mode ) . '">';

			$this->print_page_header();

			echo '<form id="ecv2-posts-filter" method="get">';
			$this->print_hidden_fields();

			$this->print_health_dashboard();
			$this->print_toolbar();

			// Table view.
			echo '<div class="ecv2-view ecv2-view-table" ' . ( $this->current_view_mode !== 'table' ? 'style="display:none;"' : '' ) . '>';
			$this->print_table_view();
			echo '</div>';

			// Card view.
			echo '<div class="ecv2-view ecv2-view-card" ' . ( $this->current_view_mode !== 'card' ? 'style="display:none;"' : '' ) . '>';
			$this->print_card_view();
			echo '</div>';

			// Spreadsheet view.
			echo '<div class="ecv2-view ecv2-view-spreadsheet" ' . ( $this->current_view_mode !== 'spreadsheet' ? 'style="display:none;"' : '' ) . '>';
			$this->print_spreadsheet_view();
			echo '</div>';

			$this->print_pagination();
			echo '</form>';

			// Modals.
			$this->print_bulk_edit_modal();
			$this->print_confirm_dialog();
			$this->print_custom_modals();
			do_action( 'wp_easycart_admin_ecv2_render_modals', $this->table_id );

			// Toast container.
			echo '<div id="ecv2-toast-container"></div>';

			// Undo button (hidden by default).
			echo '<div id="ecv2-undo-bar" style="display:none;">';
			echo '<span id="ecv2-undo-message"></span>';
			echo '<button type="button" id="ecv2-undo-button" class="ecv2-btn ecv2-btn-sm">' . esc_html__( 'Undo', 'wp-easycart' ) . '</button>';
			echo '</div>';

			echo '</div>'; // .ecv2-wrap
		}

		/**
		 * Page header: icon tile, title and a muted context line on the left, actions on the right.
		 * The record count moved into the context line but keeps .ecv2-record-count on its own element —
		 * products-v2.js and settings-lists-v2.js rewrite that text after a bulk action. @since 6.0.0
		 */
		protected function print_page_header() {
			echo '<div class="ecv2-page-header">';
			echo '<div class="ecv2-page-header-left">';
			if ( isset( $this->icon ) ) {
				echo '<span class="dashicons dashicons-' . esc_attr( $this->icon ) . ' ecv2-page-header-icon"></span>';
			}
			echo '<div class="ecv2-page-header-text">';
			echo '<h1 class="ecv2-page-title">' . esc_html( isset( $this->custom_header ) ? $this->custom_header : $this->item_label_plural ) . '</h1>';
			echo '<p class="ecv2-page-subline"><span class="ecv2-record-count">' . esc_html( $this->record_count ) . ' ' . esc_html( $this->record_count == 1 ? $this->item_label : $this->item_label_plural ) . '</span>';
			if ( isset( $this->subline ) && '' !== $this->subline ) {
				echo ' &middot; ' . esc_html( $this->subline );
			}
			echo '</p>';
			echo '</div>'; // .ecv2-page-header-text
			echo '</div>'; // .ecv2-page-header-left

			echo '<div class="ecv2-page-header-right">';

			// Keyboard hint — only meaningful when this table has inline-editable cells.
			if ( ! empty( $this->inline_editable_columns ) ) {
				echo '<span class="ecv2-keyboard-hint"><span class="dashicons dashicons-info-outline"></span> ' . esc_html__( 'Double-click any cell to edit inline', 'wp-easycart' ) . '</span>';
			}

			// Help link.
			if ( isset( $this->docs_guide ) ) {
				echo '<a href="' . esc_url( wp_easycart_admin()->helpsystem->print_docs_url( $this->docs_guide, $this->docs_link, 'master-record' ) ) . '" target="_blank" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" title="' . esc_attr__( 'Help', 'wp-easycart' ) . '"><span class="dashicons dashicons-editor-help"></span> <span class="ecv2-btn-label">' . esc_html__( 'Help', 'wp-easycart' ) . '</span></a>';
			}

			// Importer.
			if ( $this->importer ) {
				$subpage = isset( $_GET['subpage'] ) ? sanitize_key( $_GET['subpage'] ) : 'products';
				echo '<a onclick="ec_admin_importer_open_close(\'' . esc_attr( $subpage ) . '_importer\');" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm"><span class="dashicons dashicons-upload"></span> <span class="ecv2-btn-label">' . esc_html( $this->importer_button ) . '</span></a>';
			}

			// Add new.
			if ( $this->add_new ) {
				echo '<a href="' . esc_url( $this->add_new_url() ) . '" class="ecv2-btn ecv2-btn-primary" data-ecv2-add-new="1"' . ( $this->add_new_js ? ' onclick="' . esc_attr( $this->add_new_js ) . '"' : '' ) . ' title="' . esc_attr( $this->add_new_label ) . '"><span class="dashicons dashicons-plus-alt2"></span> <span class="ecv2-btn-label">' . esc_html( $this->add_new_label ) . '</span></a>';
			}

			echo '</div>'; // .ecv2-page-header-right
			echo '</div>'; // .ecv2-page-header

			// Print importer form if active (reuses v1 markup for compatibility).
			if ( $this->importer ) {
				$subpage = isset( $_GET['subpage'] ) ? sanitize_key( $_GET['subpage'] ) : 'products';
				echo '<div id="' . esc_attr( $subpage ) . '_importer" class="ec_importer_form">';
				echo '<a href="https://docs.wpeasycart.com/docs/administrative-console-guide/product-importer/" target="_blank" class="ec_admin_importer_help_link">' . esc_html__( 'Need Help?', 'wp-easycart' ) . '</a>';
				echo ' <input type="hidden" name="' . esc_attr( $subpage ) . '_import_file" id="' . esc_attr( $subpage ) . '_import_file" class="wpec-admin-upload-input" />';
				echo '<input type="button" class="ecv2-btn ecv2-btn-sm" value="' . esc_attr__( 'Browse', 'wp-easycart' ) . '" id="' . esc_attr( $subpage ) . '_browse_button" onclick="ec_admin_import_file_upload( \'' . esc_attr( $subpage ) . '_import_file\', \'' . esc_attr( $subpage ) . '_import_button\', \'' . esc_attr( $subpage ) . '_importer_status\', \'' . esc_attr( $subpage ) . '_browse_button\', \'' . esc_attr__( 'Browse', 'wp-easycart' ) . '\');" />';
				echo '<input type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" value="' . esc_attr__( 'Import File', 'wp-easycart' ) . '" id="' . esc_attr( $subpage ) . '_import_button" onclick="ec_admin_start_importer( \'' . esc_attr( $subpage ) . '_import_file\', \'' . esc_attr( $subpage ) . '_importer_status\', \'' . esc_attr( wp_create_nonce( 'wp-easycart-start-import' ) ) . '\' );" />';
				echo '</div>';
				echo '<div id="' . esc_attr( $subpage ) . '_importer_status" class="ec_importer_status"></div>';
			}
		}

		protected function print_health_dashboard() {
			if ( empty( $this->health_stats ) ) {
				return;
			}

			// Get hidden stats from user meta.
			$user_id    = get_current_user_id();
			$meta_key   = 'ecv2_hidden_stats_' . sanitize_key( $this->table_id );
			$hidden_raw = get_user_meta( $user_id, $meta_key, true );
			$hidden     = array();
			if ( is_array( $hidden_raw ) ) {
				$hidden = array_map( 'sanitize_key', $hidden_raw );
			}
			$all_hidden = ( isset( $hidden[0] ) && '__all' === $hidden[0] );

			// Stat card visibility toggle bar.
			echo '<div class="ecv2-stat-toggle-bar">';
			echo '<button type="button" class="ecv2-stat-toggle-btn" id="ecv2-stat-toggle-btn" aria-expanded="false" title="' . esc_attr__( 'Show/hide stat tiles', 'wp-easycart' ) . '">';
			echo '<span class="dashicons dashicons-visibility"></span>';
			echo '</button>';

			// Inline toggle panel (hidden by default).
			echo '<div class="ecv2-stat-toggle-panel" id="ecv2-stat-toggle-panel">';

			// "Hide all" checkbox.
			echo '<label class="ecv2-stat-toggle-item ecv2-stat-toggle-hide-all">';
			echo '<input type="checkbox" class="ecv2-stat-toggle-cb" data-stat-key="__all"' . ( $all_hidden ? ' checked' : '' ) . ' /> ';
			echo '<span>' . esc_html__( 'Hide all', 'wp-easycart' ) . '</span>';
			echo '</label>';

			echo '<span class="ecv2-stat-toggle-sep"></span>';

			// Individual stat checkboxes (checked = visible).
			foreach ( $this->health_stats as $stat ) {
				$key     = $stat['filter_value'];
				$label   = $stat['label'];
				if ( '' === $key ) {
					$key = '__total';
				}
				$is_visible = ! $all_hidden && ! in_array( $key, $hidden, true );
				echo '<label class="ecv2-stat-toggle-item">';
				echo '<input type="checkbox" class="ecv2-stat-toggle-cb ecv2-stat-toggle-individual" data-stat-key="' . esc_attr( $key ) . '"' . ( $is_visible ? ' checked' : '' ) . ( $all_hidden ? ' disabled' : '' ) . ' /> ';
				echo '<span>' . esc_html( $label ) . '</span>';
				echo '</label>';
			}

			echo '</div>'; // .ecv2-stat-toggle-panel
			echo '</div>'; // .ecv2-stat-toggle-bar

			// Stat cards container. Stats may carry 'group' (renders grouped strips),
			// 'sub' (secondary value under the number) and 'sub_label'.
			$grouped = false;
			foreach ( $this->health_stats as $stat ) {
				if ( ! empty( $stat['group'] ) ) {
					$grouped = true;
					break;
				}
			}
			echo '<div class="ecv2-health-dashboard' . ( $grouped ? ' ecv2-health-dashboard-grouped' : '' ) . ( $all_hidden ? ' ecv2-stats-all-hidden' : '' ) . '" id="ecv2-health-dashboard">';
			$open_group = null;
			foreach ( $this->health_stats as $stat ) {
				if ( $grouped ) {
					$group = ! empty( $stat['group'] ) ? $stat['group'] : 'default';
					if ( $group !== $open_group ) {
						if ( null !== $open_group ) {
							echo '</div>';
						}
						echo '<div class="ecv2-health-group ecv2-health-group-' . esc_attr( $group ) . '">';
						$open_group = $group;
					}
				}
				$key = $stat['filter_value'];
				if ( '' === $key ) {
					$key = '__total';
				}
				$active_class = '';
				if ( isset( $_GET['health_filter'] ) && $_GET['health_filter'] === $stat['filter_value'] ) {
					$active_class = ' ecv2-stat-active';
				}
				$hidden_class = '';
				if ( $all_hidden || in_array( $key, $hidden, true ) ) {
					$hidden_class = ' ecv2-stat-hidden';
				}
				$zero_class = ( is_numeric( $stat['value'] ) && 0 == $stat['value'] ) ? ' ecv2-stat-zero' : '';
				$static     = ( isset( $stat['clickable'] ) && false === $stat['clickable'] );
				if ( $static ) {
					/* Informational tile: no filter, no hover, ignored by the click handler. */
					echo '<div class="ecv2-stat-card ecv2-stat-static' . esc_attr( $hidden_class ) . esc_attr( $zero_class ) . ( isset( $stat['color'] ) ? ' ecv2-stat-' . esc_attr( $stat['color'] ) : '' ) . '" data-stat-key="' . esc_attr( $key ) . '">';
				} else {
					echo '<div class="ecv2-stat-card' . esc_attr( $active_class ) . esc_attr( $hidden_class ) . esc_attr( $zero_class ) . ( isset( $stat['color'] ) ? ' ecv2-stat-' . esc_attr( $stat['color'] ) : '' ) . '" data-filter="' . esc_attr( $stat['filter_value'] ) . '" data-stat-key="' . esc_attr( $key ) . '" role="button" tabindex="0"' . ( ! empty( $stat['title'] ) ? ' title="' . esc_attr( $stat['title'] ) . '"' : '' ) . '>';
				}
				echo '<div class="ecv2-stat-main">';
				echo '<div class="ecv2-stat-value">' . esc_html( $stat['value'] ) . '</div>';
				echo '<div class="ecv2-stat-label">' . esc_html( $stat['label'] ) . '</div>';
				echo '</div>';
				if ( isset( $stat['sub'] ) && '' !== (string) $stat['sub'] ) {
					echo '<div class="ecv2-stat-sub">';
					echo '<span class="ecv2-stat-sub-value">' . esc_html( $stat['sub'] ) . '</span>';
					if ( ! empty( $stat['sub_label'] ) ) {
						echo '<span class="ecv2-stat-sub-label">' . esc_html( $stat['sub_label'] ) . '</span>';
					}
					echo '</div>';
				}
				echo '</div>';
			}
			if ( $grouped && null !== $open_group ) {
				echo '</div>';
			}
			echo '</div>';

			// Hidden field for the nonce (used by JS AJAX save).
			echo '<input type="hidden" id="ecv2-stat-toggle-nonce" value="' . esc_attr( wp_create_nonce( 'wp-easycart-ecv2-stat-toggle' ) ) . '" />';
			echo '<input type="hidden" id="ecv2-stat-toggle-table-id" value="' . esc_attr( $this->table_id ) . '" />';
		}

		protected function print_toolbar() {
			echo '<div class="ecv2-toolbar">';

			// Left: Bulk actions + Filters.
			echo '<div class="ecv2-toolbar-left">';
			$this->print_bulk_actions_toolbar();
			$this->print_filter_button();
			echo '</div>';

			// Right: Search + Columns + View toggles.
			echo '<div class="ecv2-toolbar-right">';
			if ( ! $this->search_disabled ) {
				$this->print_search_box();
			}
			$this->print_columns_control();
			$this->print_view_toggle();
			echo '</div>';

			echo '</div>'; // .ecv2-toolbar

			// Expandable filter panel.
			$this->print_filter_panel();
		}

		protected function print_bulk_actions_toolbar() {
			if ( ! isset( $this->bulk_actions ) || ! is_array( $this->bulk_actions ) || count( $this->bulk_actions ) == 0 ) {
				return;
			}
			echo '<div class="ecv2-bulk-actions">';
			echo '<span class="ecv2-bulk-count" style="display:none;"><span id="ecv2-selected-count">0</span> ' . esc_html__( 'selected', 'wp-easycart' ) . '</span>';
			echo '<select id="ecv2-bulk-action" name="ec_admin_form_action" class="ecv2-select" aria-label="' . esc_attr__( 'Bulk actions', 'wp-easycart' ) . '">';
			echo '<option value="">' . esc_html__( 'Bulk Actions', 'wp-easycart' ) . '</option>';
			foreach ( $this->bulk_actions as $action ) {
				echo '<option value="' . esc_attr( $action['name'] ) . '">' . esc_html( $action['label'] ) . '</option>';
			}
			echo '</select>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecv2-bulk-apply" onclick="ecv2_bulk_apply_validate( this );">' . esc_html__( 'Apply', 'wp-easycart' ) . '</button>';

			// Bulk edit button (shown when items selected).
			if ( ! empty( $this->bulk_edit_fields ) ) {
				echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" id="ecv2-bulk-edit-btn" style="display:none;" onclick="ecv2_open_bulk_edit();">';
				echo '<span class="dashicons dashicons-edit"></span> ' . esc_html__( 'Bulk Edit', 'wp-easycart' ) . '</button>';
			}
			echo '</div>';
		}

		protected function print_filter_button() {
			if ( empty( $this->filters ) ) {
				return;
			}
			$active_count = 0;
			$active_tags = array();
			foreach ( $this->filter_display_order() as $i ) {
				if ( isset( $_GET[ 'filter_' . $i ] ) && '' != sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ) {
					$active_count++;
					$val = sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) );
					$label = $this->filters[ $i ]['label'];
					// Find the human-readable value.
					$val_label = $val;
					if ( isset( $this->filters[ $i ]['data'] ) && is_array( $this->filters[ $i ]['data'] ) ) {
						foreach ( $this->filters[ $i ]['data'] as $option ) {
							if ( isset( $option->value ) && (string) $option->value === $val ) {
								$val_label = isset( $option->label ) ? $option->label : $val;
								break;
							}
						}
					}
					$active_tags[] = array( 'index' => $i, 'group' => $label, 'value' => $val_label );
				}
			}
			if ( isset( $_GET['health_filter'] ) && '' != $_GET['health_filter'] ) {
				$active_count++;
			}
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" id="ecv2-filter-toggle" onclick="ecv2_open_filter_drawer();">';
			echo '<span class="dashicons dashicons-filter"></span> ' . esc_html__( 'Filters', 'wp-easycart' );
			if ( $active_count > 0 ) {
				echo ' <span class="ecv2-filter-badge">' . esc_html( $active_count ) . '</span>';
			}
			echo '</button>';

			// Active filter tags shown inline in the toolbar (including health filter).
			$health_filter_val = isset( $_GET['health_filter'] ) ? sanitize_key( $_GET['health_filter'] ) : '';
			$has_any_tags = ! empty( $active_tags ) || '' !== $health_filter_val;

			// Active filter tags shown inline in the toolbar.
			if ( ! empty( $active_tags ) ) {
				echo '<div class="ecv2-active-filter-tags">';

				// Health filter tag.
				if ( '' !== $health_filter_val ) {
					$health_label = ucwords( str_replace( '_', ' ', $health_filter_val ) );
					// Match the label from the health stats config.
					if ( isset( $this->health_labels[ $health_filter_val ] ) ) {
						$health_label = $this->health_labels[ $health_filter_val ];
					}
					if ( ! empty( $this->health_stats ) ) {
						foreach ( $this->health_stats as $stat ) {
							if ( $stat['filter_value'] === $health_filter_val ) {
								$health_label = $stat['label'];
								break;
							}
						}
					}
					echo '<span class="ecv2-active-tag">';
					echo '<span class="ecv2-active-tag-label">' . esc_html__( 'Quick Filter', 'wp-easycart' ) . ':</span> ';
					echo esc_html( $health_label );
					echo '<button type="button" class="ecv2-active-tag-remove" data-filter="health_filter" title="' . esc_attr__( 'Remove filter', 'wp-easycart' ) . '">&times;</button>';
					echo '</span>';
				}

				// Regular filter tags.
				foreach ( $active_tags as $tag ) {
					echo '<span class="ecv2-active-tag">';
					echo '<span class="ecv2-active-tag-label">' . esc_html( $tag['group'] ) . ':</span> ';
					echo esc_html( $tag['value'] );
					echo '<button type="button" class="ecv2-active-tag-remove" data-filter="filter_' . esc_attr( $tag['index'] ) . '" title="' . esc_attr__( 'Remove filter', 'wp-easycart' ) . '">&times;</button>';
					echo '</span>';
				}
				if ( $active_count > 1 ) {
					echo '<button type="button" class="ecv2-active-tag ecv2-active-tag-clear-all" onclick="ecv2_clear_filters();">' . esc_html__( 'Clear all', 'wp-easycart' ) . '</button>';
				}
				echo '</div>';
			}
		}

		protected function print_filter_panel() {
			if ( empty( $this->filters ) ) {
				return;
			}
			$active_count = 0;
			for ( $i = 0; $i < count( $this->filters ); $i++ ) {
				if ( isset( $_GET[ 'filter_' . $i ] ) && '' != sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ) {
					$active_count++;
				}
			}
			if ( isset( $_GET['health_filter'] ) && '' != $_GET['health_filter'] ) {
				$active_count++;
			}

			// Backdrop overlay.
			echo '<div class="ecv2-drawer-backdrop" id="ecv2-drawer-backdrop"></div>';

			// Drawer.
			echo '<div class="ecv2-filter-drawer" id="ecv2-filter-drawer" role="dialog" aria-label="' . esc_attr__( 'Product Filters', 'wp-easycart' ) . '">';

			// Drawer header.
			echo '<div class="ecv2-drawer-header">';
			echo '<div class="ecv2-drawer-header-left">';
			echo '<span class="dashicons dashicons-filter ecv2-drawer-header-icon"></span>';
			echo '<h3 class="ecv2-drawer-title">' . esc_html__( 'Filters', 'wp-easycart' ) . '</h3>';
			if ( $active_count > 0 ) {
				echo '<span class="ecv2-drawer-active-badge">' . esc_html( $active_count ) . ' ' . esc_html__( 'active', 'wp-easycart' ) . '</span>';
			}
			echo '</div>';
			echo '<button type="button" class="ecv2-drawer-close" id="ecv2-drawer-close" aria-label="' . esc_attr__( 'Close filters', 'wp-easycart' ) . '">';
			echo '<span class="dashicons dashicons-no-alt"></span>';
			echo '</button>';
			echo '</div>';

			// Drawer body (scrollable).
			echo '<div class="ecv2-drawer-body">';

			// Quick Filter group — mirrors the health stat cards.
			if ( ! empty( $this->health_stats ) ) {
				$health_val = isset( $_GET['health_filter'] ) ? sanitize_key( $_GET['health_filter'] ) : '';
				$health_active = ( '' !== $health_val );

				echo '<div class="ecv2-drawer-filter-group' . ( $health_active ? ' ecv2-drawer-filter-group-active' : '' ) . '">';
				echo '<div class="ecv2-drawer-filter-label">';
				echo '<span>' . esc_html__( 'Quick Filter', 'wp-easycart' ) . '</span>';
				if ( $health_active ) {
					echo '<button type="button" class="ecv2-drawer-filter-clear ecv2-drawer-health-clear" title="' . esc_attr__( 'Clear this filter', 'wp-easycart' ) . '">';
					echo '<span class="dashicons dashicons-dismiss"></span>';
					echo '</button>';
				}
				echo '</div>';
				echo '<div class="ecv2-drawer-pills">';
				echo '<button type="button" class="ecv2-drawer-pill ecv2-drawer-health-pill' . ( '' === $health_val ? ' ecv2-drawer-pill-active' : '' ) . '" data-health-value="">' . esc_html__( 'All', 'wp-easycart' ) . '</button>';
				foreach ( $this->health_stats as $stat ) {
					if ( '' === $stat['filter_value'] ) {
						continue; // Skip the "Total" card.
					}
					echo '<button type="button" class="ecv2-drawer-pill ecv2-drawer-health-pill' . ( $health_val === $stat['filter_value'] ? ' ecv2-drawer-pill-active' : '' ) . '" data-health-value="' . esc_attr( $stat['filter_value'] ) . '">';
					echo esc_html( $stat['label'] );
					if ( (int) $stat['value'] > 0 ) {
						echo ' <span style="opacity:.6;">(' . esc_html( $stat['value'] ) . ')</span>';
					}
					echo '</button>';
				}
				echo '</div>';
				echo '</div>';
			}

			foreach ( $this->filter_display_order() as $i ) {
				$filter = $this->filters[ $i ];
				$current_val = isset( $_GET[ 'filter_' . $i ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) : '';
				$filter_type = isset( $filter['type'] ) ? $filter['type'] : 'pills';
				$is_active = ( '' !== $current_val );

				echo '<div class="ecv2-drawer-filter-group' . ( $is_active ? ' ecv2-drawer-filter-group-active' : '' ) . '">';
				echo '<div class="ecv2-drawer-filter-label">';
				echo '<span>' . esc_html( $filter['label'] ) . '</span>';
				if ( $is_active ) {
					echo '<button type="button" class="ecv2-drawer-filter-clear" data-filter="filter_' . esc_attr( $i ) . '" title="' . esc_attr__( 'Clear this filter', 'wp-easycart' ) . '">';
					echo '<span class="dashicons dashicons-dismiss"></span>';
					echo '</button>';
				}
				echo '</div>';

				if ( $filter_type === 'select' ) {
					// Searchable select dropdown — isolated from v1 CSS.
					/*
					 * 'ajax' => array( 'action', 'nonce', 'nonce_key', 'term_key', 'min' ) turns the select into a
					 * typeahead ( @since 6.0.0 ): 'data' then carries only the currently selected option, and the
					 * page JS fetches choices from the named admin-ajax action as the merchant types. Big
					 * catalogs no longer print every category / product / customer into the drawer.
					 */
					$ajax_attrs = '';
					if ( ! empty( $filter['ajax'] ) && is_array( $filter['ajax'] ) && ! empty( $filter['ajax']['action'] ) ) {
						$ajax_attrs .= ' data-ajax-action="' . esc_attr( $filter['ajax']['action'] ) . '"';
						foreach ( array( 'nonce', 'nonce_key', 'term_key', 'min' ) as $ajax_key ) {
							if ( isset( $filter['ajax'][ $ajax_key ] ) && '' !== (string) $filter['ajax'][ $ajax_key ] ) {
								$ajax_attrs .= ' data-ajax-' . str_replace( '_', '-', $ajax_key ) . '="' . esc_attr( $filter['ajax'][ $ajax_key ] ) . '"';
							}
						}
					}
					echo '<div class="ecv2-drawer-select-wrap">';
					echo '<select class="ecv2-filter-select ecv2-drawer-select' . ( '' !== $ajax_attrs ? ' ecv2-filter-ajax' : '' ) . '" aria-label="' . esc_attr( $filter['label'] ) . '" data-filter="filter_' . esc_attr( $i ) . '" data-placeholder="' . esc_attr( sprintf( __( 'Search %s...', 'wp-easycart' ), strtolower( $filter['label'] ) ) ) . '"' . $ajax_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ajax_attrs is built above from literal attribute names and esc_attr() values.
					echo '<option value="">' . esc_html( sprintf( __( 'All %s', 'wp-easycart' ), $filter['label'] ) ) . '</option>';
					if ( isset( $filter['data'] ) && is_array( $filter['data'] ) ) {
						foreach ( $filter['data'] as $option ) {
							$val = isset( $option->value ) ? $option->value : '';
							$label = isset( $option->label ) ? $option->label : '';
							echo '<option value="' . esc_attr( $val ) . '"' . selected( $current_val, $val, false ) . '>' . esc_html( $label ) . '</option>';
						}
					}
					echo '</select>';
					if ( ! empty( $filter['hint'] ) ) {
						echo '<div class="ecv2-drawer-filter-hint ecv2-sub">' . esc_html( $filter['hint'] ) . '</div>';
					}
					echo '</div>';
				} elseif ( $filter_type === 'range' ) {
					// Price / numeric range inputs.
					$range_min = '';
					$range_max = '';
					if ( $current_val ) {
						$parts = explode( '-', $current_val, 2 );
						$range_min = isset( $parts[0] ) ? $parts[0] : '';
						$range_max = isset( $parts[1] ) ? $parts[1] : '';
					}
					echo '<div class="ecv2-drawer-range">';
					echo '<div class="ecv2-drawer-range-field">';
					echo '<label class="ecv2-drawer-range-label">' . esc_html__( 'Min', 'wp-easycart' ) . '</label>';
					echo '<input type="number" class="ecv2-drawer-range-input" data-filter="filter_' . esc_attr( $i ) . '" data-range="min" value="' . esc_attr( $range_min ) . '" placeholder="' . esc_attr( isset( $filter['placeholder_min'] ) ? $filter['placeholder_min'] : '0' ) . '" min="0" step="any" />';
					echo '</div>';
					echo '<span class="ecv2-drawer-range-sep">&ndash;</span>';
					echo '<div class="ecv2-drawer-range-field">';
					echo '<label class="ecv2-drawer-range-label">' . esc_html__( 'Max', 'wp-easycart' ) . '</label>';
					echo '<input type="number" class="ecv2-drawer-range-input" data-filter="filter_' . esc_attr( $i ) . '" data-range="max" value="' . esc_attr( $range_max ) . '" placeholder="' . esc_attr( isset( $filter['placeholder_max'] ) ? $filter['placeholder_max'] : 'No limit' ) . '" min="0" step="any" />';
					echo '</div>';
					echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary ecv2-drawer-range-apply" data-filter="filter_' . esc_attr( $i ) . '" style="display:none;">' . esc_html__( 'Apply', 'wp-easycart' ) . '</button>';
					echo '</div>';
				} else {
					// Pill-based filter.
					echo '<div class="ecv2-drawer-pills">';

					echo '<button type="button" class="ecv2-drawer-pill' . ( $current_val === '' ? ' ecv2-drawer-pill-active' : '' ) . '" data-filter="filter_' . esc_attr( $i ) . '" data-value="">' . esc_html__( 'All', 'wp-easycart' ) . '</button>';

					if ( isset( $filter['data'] ) && is_array( $filter['data'] ) ) {
						foreach ( $filter['data'] as $option ) {
							$val = isset( $option->value ) ? $option->value : '';
							$label = isset( $option->label ) ? $option->label : '';
							$icon = isset( $option->icon ) ? $option->icon : '';
							echo '<button type="button" class="ecv2-drawer-pill' . ( $current_val == $val ? ' ecv2-drawer-pill-active' : '' ) . '" data-filter="filter_' . esc_attr( $i ) . '" data-value="' . esc_attr( $val ) . '">';
							if ( $icon ) {
								echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span> ';
							}
							echo esc_html( $label );
							/* 6.0.4: an option may carry how many rows it finds, shown as the Quick Filter shows its counts. */
							if ( isset( $option->count ) && (int) $option->count > 0 ) {
								echo ' <span class="ecv2-drawer-pill-count" style="opacity:.6;">(' . esc_html( number_format_i18n( (int) $option->count ) ) . ')</span>';
							}
							echo '</button>';
						}
					}
					echo '</div>';
				}

				echo '</div>'; // .ecv2-drawer-filter-group
			}

			echo '</div>'; // .ecv2-drawer-body

			// Drawer footer.
			echo '<div class="ecv2-drawer-footer">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost" id="ecv2-drawer-clear-all" onclick="ecv2_clear_filters();">';
			echo '<span class="dashicons dashicons-dismiss"></span> ' . esc_html__( 'Clear all', 'wp-easycart' );
			if ( $active_count > 0 ) {
				echo ' <span class="ecv2-drawer-clear-count">(' . esc_html( $active_count ) . ')</span>';
			}
			echo '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecv2-drawer-apply" onclick="ecv2_apply_drawer_filters();">';
			echo '<span class="dashicons dashicons-yes"></span> ' . esc_html__( 'Show Results', 'wp-easycart' ) . '</button>';
			echo '</div>';

			echo '</div>'; // .ecv2-filter-drawer
		}

		protected function print_search_box() {
			$search_val = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
			$has_search = '' !== $search_val;
			echo '<div class="ecv2-search">';
			echo '<input type="search" id="ecv2-search-input" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" name="s" value="' . esc_attr( $search_val ) . '" placeholder="' . esc_attr__( 'Search', 'wp-easycart' ) . ' ' . esc_attr( strtolower( $this->item_label_plural ) ) . '..." />';
			echo '<span class="ecv2-search-loading" id="ecv2-search-loading" style="display:none;"><span class="dashicons dashicons-update ecv2-spin"></span></span>';
			echo '<button type="button" class="ecv2-search-clear" id="ecv2-search-clear" ' . ( $has_search ? '' : 'style="display:none;"' ) . ' title="' . esc_attr__( 'Clear search', 'wp-easycart' ) . '"><span class="dashicons dashicons-no-alt"></span></button>';
			echo '<button type="button" class="ecv2-search-submit" id="ecv2-search-submit" title="' . esc_attr__( 'Search', 'wp-easycart' ) . '"><span class="dashicons dashicons-search"></span></button>';
			echo '</div>';
		}

		/**
		 * The toolbar's Columns button and its panel ( admin/js/list-columns-v2.js ): show, hide and order this list's
		 * columns for me, go back to the default, and ( manage_options ) make my columns the default for everyone. The
		 * panel only acts on the table view, so CSS hides it in the card and spreadsheet views. Its inputs have no name:
		 * the toolbar sits inside the list's GET form.
		 *
		 * @since 6.0.2
		 */
		protected function print_columns_control() {
			if ( count( $this->column_catalog ) < 2 ) {
				return;
			}
			$keys   = array();
			$locked = array();
			$off    = 0;
			foreach ( $this->column_catalog as $column ) {
				$keys[] = $column['key'];
				if ( $column['locked'] ) {
					$locked[] = $column['key'];
				}
				if ( ! $column['shown'] ) {
					++$off;
				}
			}
			$user_id   = get_current_user_id();
			$is_admin  = current_user_can( 'manage_options' );
			$has_store = $is_admin && null !== self::store_column_choice( $this->table_id );
			$id        = 'ecv2-cols-' . sanitize_html_class( sanitize_key( $this->table_id ) );
			$texts     = array(
				'saving' => __( 'Saving…', 'wp-easycart' ),
				'error'  => __( 'Your columns could not be saved. Try again.', 'wp-easycart' ),
				/* translators: 1: column name, 2: its new position, 3: how many columns there are. */
				'moved'  => __( '%1$s moved to position %2$d of %3$d.', 'wp-easycart' ),
			);

			echo '<div class="ecv2-cols" data-ecv2-cols>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-cols-btn" id="' . esc_attr( $id ) . '-btn" aria-haspopup="dialog" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">';
			echo '<span class="dashicons dashicons-columns" aria-hidden="true"></span> <span class="ecv2-cols-btn-label">' . esc_html__( 'Columns', 'wp-easycart' ) . '</span>';
			if ( $off > 0 ) {
				/* translators: %d: how many of the list's columns are hidden. */
				echo ' <span class="ecv2-cols-badge" aria-hidden="true">' . esc_html( $off ) . '</span><span class="screen-reader-text"> (' . esc_html( sprintf( __( '%d hidden', 'wp-easycart' ), $off ) ) . ')</span>';
			}
			echo '</button>';

			echo '<div class="ecv2-cols-panel" id="' . esc_attr( $id ) . '" role="dialog" aria-labelledby="' . esc_attr( $id ) . '-title" hidden';
			echo ' data-table-id="' . esc_attr( sanitize_key( $this->table_id ) ) . '"';
			echo ' data-keys="' . esc_attr( wp_json_encode( $keys ) ) . '"';
			echo ' data-locked="' . esc_attr( wp_json_encode( $locked ) ) . '"';
			echo ' data-sig="' . esc_attr( self::column_signature( $this->table_id, $keys, $locked, $user_id ) ) . '"';
			echo ' data-nonce="' . esc_attr( wp_create_nonce( self::COLUMNS_NONCE ) ) . '"';
			echo ' data-ajax-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"';
			echo ' data-text="' . esc_attr( wp_json_encode( $texts ) ) . '">';

			echo '<div class="ecv2-cols-head">';
			echo '<h3 class="ecv2-cols-title" id="' . esc_attr( $id ) . '-title">' . esc_html__( 'Show these columns', 'wp-easycart' ) . '</h3>';
			if ( 'user' === $this->column_choice_source ) {
				echo '<p class="ecv2-cols-sub">' . esc_html__( 'Your own columns for this list.', 'wp-easycart' ) . '</p>';
			} elseif ( 'store' === $this->column_choice_source ) {
				echo '<p class="ecv2-cols-sub">' . esc_html__( 'The store’s default columns for this list.', 'wp-easycart' ) . '</p>';
			}
			echo '</div>';

			echo '<ul class="ecv2-cols-list">';
			$count = count( $this->column_catalog );
			foreach ( $this->column_catalog as $i => $column ) {
				echo '<li class="ecv2-cols-item' . ( $column['locked'] ? ' is-locked' : '' ) . '" data-key="' . esc_attr( $column['key'] ) . '">';
				echo '<label class="ecv2-cols-check"><input type="checkbox"' . checked( $column['shown'], true, false ) . disabled( $column['locked'], true, false ) . ' /> <span class="ecv2-cols-name">' . esc_html( $column['label'] ) . '</span></label>';
				if ( $column['locked'] ) {
					echo '<span class="ecv2-cols-lock">' . esc_html__( 'Always shown', 'wp-easycart' ) . '</span>';
				}
				echo '<span class="ecv2-cols-move">';
				/* translators: %s: column name. */
				echo '<button type="button" class="ecv2-cols-up" aria-label="' . esc_attr( sprintf( __( 'Move %s up', 'wp-easycart' ), $column['label'] ) ) . '"' . disabled( 0 === $i, true, false ) . '><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>';
				/* translators: %s: column name. */
				echo '<button type="button" class="ecv2-cols-down" aria-label="' . esc_attr( sprintf( __( 'Move %s down', 'wp-easycart' ), $column['label'] ) ) . '"' . disabled( $count - 1 === $i, true, false ) . '><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
				echo '</span>';
				echo '</li>';
			}
			echo '</ul>';

			echo '<p class="ecv2-cols-status" role="status" aria-live="polite"></p>';
			echo '<div class="ecv2-cols-foot">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-cols-op="reset"' . disabled( 'user' !== $this->column_choice_source, true, false ) . '>' . esc_html__( 'Reset to default', 'wp-easycart' ) . '</button>';
			echo '<span class="ecv2-cols-foot-right">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm" data-cols-cancel>' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" data-cols-op="user">' . esc_html__( 'Save', 'wp-easycart' ) . '</button>';
			echo '</span>';
			echo '</div>';
			if ( $is_admin ) {
				echo '<div class="ecv2-cols-store">';
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm" data-cols-op="store">' . esc_html__( 'Use as the default for everyone', 'wp-easycart' ) . '</button>';
				echo '<p class="ecv2-cols-hint">' . esc_html__( 'Everyone who has not picked their own columns sees these.', 'wp-easycart' ) . '</p>';
				if ( $has_store ) {
					echo '<button type="button" class="ecv2-cols-link" data-cols-op="clear_store">' . esc_html__( 'Clear the default for everyone', 'wp-easycart' ) . '</button>';
				}
				echo '</div>';
			}
			echo '</div>'; // .ecv2-cols-panel
			echo '</div>'; // .ecv2-cols
		}

		protected function print_view_toggle() {
			if ( count( $this->view_modes ) <= 1 ) {
				return;
			}
			echo '<div class="ecv2-view-toggle">';
			if ( in_array( 'table', $this->view_modes ) ) {
				echo '<button type="button" class="ecv2-view-btn' . ( $this->current_view_mode === 'table' ? ' ecv2-view-btn-active' : '' ) . '" data-mode="table" title="' . esc_attr__( 'Table View', 'wp-easycart' ) . '"><span class="dashicons dashicons-list-view"></span></button>';
			}
			if ( in_array( 'card', $this->view_modes ) ) {
				echo '<button type="button" class="ecv2-view-btn' . ( $this->current_view_mode === 'card' ? ' ecv2-view-btn-active' : '' ) . '" data-mode="card" title="' . esc_attr__( 'Card View', 'wp-easycart' ) . '"><span class="dashicons dashicons-grid-view"></span></button>';
			}
			if ( in_array( 'spreadsheet', $this->view_modes ) ) {
				echo '<button type="button" class="ecv2-view-btn' . ( $this->current_view_mode === 'spreadsheet' ? ' ecv2-view-btn-active' : '' ) . '" data-mode="spreadsheet" title="' . esc_attr__( 'Spreadsheet View', 'wp-easycart' ) . '"><span class="dashicons dashicons-editor-table"></span></button>';
			}
			echo '</div>';
		}

		protected function print_hidden_fields() {
			wp_easycart_admin_verification()->print_nonce_field( 'wp_easycart_nonce', 'wp-easycart-bulk-' . ( isset( $_GET['subpage'] ) ? sanitize_key( $_GET['subpage'] ) : '' ) );
			wp_easycart_admin()->preloader->print_preloader( 'ec_admin_table_display_loader' );

			echo '<input type="hidden" name="page" value="' . esc_attr( sanitize_key( $_GET['page'] ) ) . '" />';
			if ( isset( $_GET['subpage'] ) ) {
				echo '<input type="hidden" name="subpage" value="' . esc_attr( sanitize_key( $_GET['subpage'] ) ) . '" />';
			}
			if ( count( $this->get_vars ) ) {
				foreach ( $this->get_vars as $var ) {
					if ( isset( $_GET[ $var ] ) ) {
						echo '<input type="hidden" name="' . esc_attr( $var ) . '" id="' . esc_attr( $var ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET[ $var ] ) ) ) . '" />';
					}
				}
			}
			echo '<input type="hidden" name="orderby" value="' . esc_attr( $this->current_sort_column ) . '" />';
			echo '<input type="hidden" name="order" value="' . esc_attr( $this->current_sort_direction ) . '" />';

			// Hidden filter fields (for form submission).
			for ( $i = 0; $i < count( $this->filters ); $i++ ) {
				$val = isset( $_GET[ 'filter_' . $i ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) : '';
				echo '<input type="hidden" name="filter_' . esc_attr( $i ) . '" id="ecv2-filter-input-' . esc_attr( $i ) . '" value="' . esc_attr( $val ) . '" />';
			}

			// Health filter.
			$health_val = isset( $_GET['health_filter'] ) ? sanitize_key( $_GET['health_filter'] ) : '';
			echo '<input type="hidden" name="health_filter" id="ecv2-health-filter-input" value="' . esc_attr( $health_val ) . '" />';

			// Bulk action variables.
			if ( isset( $this->bulk_variables ) ) {
				foreach ( $this->bulk_variables as $bv ) {
					echo '<input type="hidden" name="' . esc_attr( $bv['name'] ) . '" value="' . esc_attr( $bv['label'] ) . '" />';
				}
			}
		}

		protected function print_table_view() {
			/* Scroll wrapper: when the visible columns still exceed the container the
			   table scrolls inside its card instead of stretching the whole page. */
			echo '<div class="ecv2-table-scroll">';
			echo '<table class="ecv2-table' . ( '' !== $this->table_class ? ' ' . esc_attr( $this->table_class ) : '' ) . '" id="' . esc_attr( $this->table_id ) . '">';
			$this->print_table_thead();
			echo '<tbody>';
			foreach ( $this->results as $result ) {
				$this->print_table_row( $result );
			}
			if ( empty( $this->results ) ) {
				$visible_cols = 0;
				foreach ( $this->list_columns as $col ) {
					if ( ! isset( $col['format'] ) || $col['format'] !== 'hidden' ) {
						$visible_cols++;
					}
				}
				echo '<tr><td colspan="' . ( $visible_cols + 2 ) . '" class="ecv2-empty-state">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $visible_cols is an integer counter.
				$this->print_empty_state();
				$this->print_search_everywhere();
				echo '</td></tr>';
			}
			echo '</tbody>';
			echo '</table>';
			echo '</div>'; // .ecv2-table-scroll
		}

		protected function print_table_thead() {
			echo '<thead><tr>';
			echo '<th class="ecv2-col-check"><input type="checkbox" id="ecv2-select-all" class="ecv2-check-all" aria-label="' . esc_attr__( 'Select every row on this page', 'wp-easycart' ) . '" /></th>';

			foreach ( $this->list_columns as $col ) {
				if ( isset( $col['format'] ) && $col['format'] === 'hidden' ) {
					continue;
				}
				$sort = 'asc';
				if ( $this->current_sort_column == $col['name'] && 'asc' == $this->current_sort_direction ) {
					$sort = 'desc';
				}
				$sorted_class = ( $this->current_sort_column == $col['name'] ) ? ' ecv2-sorted ecv2-sorted-' . $this->current_sort_direction : '';
				$width_attr = isset( $col['width'] ) ? ' style="width:' . esc_attr( $col['width'] ) . 'px;"' : '';

				$extra_classes = '';
				if ( isset( $col['tablet_hide'] ) && $col['tablet_hide'] ) {
					$extra_classes .= ' ecv2-hide-tablet';
				}
				if ( isset( $col['laptop_hide'] ) && $col['laptop_hide'] ) {
					$extra_classes .= ' ecv2-hide-laptop';
				}
				if ( isset( $col['mobile_hide'] ) && $col['mobile_hide'] ) {
					$extra_classes .= ' ecv2-hide-mobile';
				}

				echo '<th class="ecv2-col ecv2-col-' . esc_attr( $col['name'] ) . $sorted_class . $extra_classes . '"' . $width_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sorted_class only carries the asc/desc value whitelisted in the constructor, $extra_classes is static literals, $width_attr is built from esc_attr().
				/* 6.0.5 ( admin review M14 ): a column with no heading ( the picture ) still names its sort link. */
				$sort_name = ( '' === trim( (string) $col['label'] ) ) ? ( ! empty( $col['chooser_label'] ) ? (string) $col['chooser_label'] : ucwords( str_replace( array( '_', '1' ), array( ' ', '' ), (string) $col['name'] ) ) ) : '';
				/* translators: %s: a column, e.g. Image. */
				echo '<a href="' . esc_url( $this->get_url( 'orderby', $col['name'], false, 'order', $sort ) ) . '" class="ecv2-sort-link"' . ( '' !== $sort_name ? ' aria-label="' . esc_attr( sprintf( __( 'Sort by %s', 'wp-easycart' ), $sort_name ) ) . '"' : '' ) . '>';
				echo esc_html( $col['label'] );
				if ( $this->current_sort_column == $col['name'] ) {
					echo '<span class="ecv2-sort-arrow">' . ( $this->current_sort_direction === 'asc' ? '&#9650;' : '&#9660;' ) . '</span>';
				}
				echo '</a></th>';
			}

			echo '<th class="ecv2-col-actions">' . esc_html__( 'Actions', 'wp-easycart' ) . '</th>';
			echo '</tr></thead>';
		}

		protected function print_table_row( $result ) {
			$row_id = $result->{ $this->key };
			echo '<tr class="ecv2-row" data-id="' . esc_attr( $row_id ) . '">';

			// Checkbox.
			echo '<td class="ecv2-col-check"><input type="checkbox" name="bulk[]" value="' . esc_attr( $row_id ) . '" class="ecv2-row-check" /></td>';

			// Data columns.
			foreach ( $this->list_columns as $col ) {
				if ( isset( $col['format'] ) && $col['format'] === 'hidden' ) {
					continue;
				}
				$extra_classes = '';
				if ( isset( $col['tablet_hide'] ) && $col['tablet_hide'] ) {
					$extra_classes .= ' ecv2-hide-tablet';
				}
				if ( isset( $col['laptop_hide'] ) && $col['laptop_hide'] ) {
					$extra_classes .= ' ecv2-hide-laptop';
				}
				if ( isset( $col['mobile_hide'] ) && $col['mobile_hide'] ) {
					$extra_classes .= ' ecv2-hide-mobile';
				}
				$editable_attr = '';
				if ( in_array( $col['name'], $this->inline_editable_columns ) ) {
					$editable_attr = ' data-editable="true" data-field="' . esc_attr( $col['name'] ) . '"';
				}
				echo '<td class="ecv2-cell ecv2-cell-' . esc_attr( $col['name'] ) . $extra_classes . '"' . $editable_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra_classes is static literals, $editable_attr is built from esc_attr().
				$this->print_cell_content( $result, $col );
				echo '</td>';
			}

			// Actions.
			echo '<td class="ecv2-col-actions">';
			$this->print_row_actions( $result );
			echo '</td>';

			echo '</tr>';
		}

		/**
		 * Print cell content - override in child classes for custom formats.
		 */
		protected function print_cell_content( $result, $col ) {
			if ( ! isset( $col['format'] ) ) {
				echo esc_html( isset( $result->{ $col['name'] } ) ? $result->{ $col['name'] } : '' );
				return;
			}

			switch ( $col['format'] ) {
				case 'int':
					echo esc_html( ( isset( $col['is_id'] ) && $col['is_id'] ? '#' : '' ) . (int) $result->{ $col['name'] } );
					break;
				case 'string':
					if ( isset( $col['linked'] ) && $col['linked'] ) {
						echo '<a href="' . esc_url( $this->get_url( $this->key, $result->{ $this->key }, false, 'ec_admin_form_action', 'edit' ) ) . '" class="ecv2-link-primary">';
						echo esc_html( isset( $result->{ $col['name'] } ) ? strip_tags( wp_unslash( $result->{ $col['name'] } ) ) : '' );
						echo '</a>';
					} else {
						echo esc_html( isset( $result->{ $col['name'] } ) ? strip_tags( wp_unslash( $result->{ $col['name'] } ) ) : '' );
					}
					break;
				case 'currency':
					echo esc_html( $GLOBALS['currency']->get_currency_display( $result->{ $col['name'] } ) );
					break;
				case 'yes_no':
					echo ( (bool) $result->{ $col['name'] } ) ? esc_html__( 'Yes', 'wp-easycart' ) : esc_html__( 'No', 'wp-easycart' );
					break;
				case 'date':
					$ts = empty( $result->{ $col['name'] } ) ? 0 : strtotime( $result->{ $col['name'] } ); // Empty or NULL columns print nothing ( strtotime( null ) is deprecated on PHP 8.1+ ).
					echo $ts > 0 ? esc_html( wp_easycart_admin_date( $ts, 'date' ) ) : '';
					break;
				case 'datetime':
					$ts = empty( $result->{ $col['name'] } ) ? 0 : strtotime( $result->{ $col['name'] } );
					if ( $ts > 0 && isset( $col['localize_timestamp'] ) && $col['localize_timestamp'] ) {
						$ts += $this->date_diff;
					}
					echo $ts > 0 ? esc_html( $this->format_relative_date( $ts, time() + ( isset( $col['localize_timestamp'] ) && $col['localize_timestamp'] ? $this->date_diff : 0 ) ) ) : '';
					break;
				case 'bool':
					echo $result->{ $col['name'] } ? esc_html__( 'Yes', 'wp-easycart' ) : esc_html__( 'No', 'wp-easycart' );
					break;
				default:
					echo esc_html( $result->{ $col['name'] } );
					break;
			}
		}

		/**
		 * Print row actions - menu. Override in child for custom actions.
		 */
		protected function print_row_actions( $result ) {
			if ( empty( $this->row_menu_actions ) && ! empty( $this->actions ) ) {
				// Fallback: render v1-style icon actions.
				foreach ( $this->actions as $action ) {
					if ( isset( $action['min_id'] ) && $result->{ $this->key } < $action['min_id'] ) {
						continue;
					}
					$label = esc_attr( $action['label'] );
					$icon = esc_attr( $action['icon'] );
					if ( $action['icon'] == 'hidden' && ! $result->is_visible ) {
						$label = __( 'Activate', 'wp-easycart' );
						$icon = 'visibility';
					}
					$href = isset( $action['custom'] )
						? $this->get_url( $this->key, $result->{ $this->key }, true, $action['custom'], $action['name'] )
						: $this->get_url( $this->key, $result->{ $this->key }, false, 'ec_admin_form_action', $action['name'] );

					echo '<a href="' . esc_url( $href ) . '" class="ecv2-action-icon" title="' . esc_attr( $label ) . '"';
					if ( 'Delete' == $label ) {
						/* 6.0.1: the V2 dialog, not the browser box ( catalog-v2.js picks this up ). */
						/* translators: %s: what one row is, e.g. order. */
						/* translators: %s: what one row is, e.g. order. */
						echo ' data-ecv2-confirm="' . esc_attr( sprintf( __( 'Delete this %s?', 'wp-easycart' ), $this->item_label ) ) . '"';
						/* translators: %s: what one row is, e.g. order. */
						echo ' data-ecv2-confirm-text="' . esc_attr( sprintf( __( 'This %s is removed from your store. This cannot be undone.', 'wp-easycart' ), $this->item_label ) ) . '"';
						echo ' data-ecv2-confirm-ok="' . esc_attr__( 'Delete', 'wp-easycart' ) . '"';
					}
					echo '><span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span></a>';
				}
				return;
			}

			// Modern menu.
			echo '<div class="ecv2-row-menu-wrap">';
			echo '<button type="button" class="ecv2-row-menu-trigger" onclick="ecv2_toggle_row_menu(this);">&#8943;</button>';
			echo '<div class="ecv2-row-menu">';
			foreach ( $this->row_menu_actions as $action ) {
				if ( isset( $action['min_id'] ) && $result->{ $this->key } < $action['min_id'] ) {
					continue;
				}
				// 'show_if' => 'column': only offer the action when that column has a value on this row.
				if ( isset( $action['show_if'] ) && empty( $result->{ $action['show_if'] } ) ) {
					continue;
				}
				$this->print_row_menu_item( $result, $action );
			}
			echo '</div>'; // .ecv2-row-menu
			echo '</div>'; // .ecv2-row-menu-wrap
		}

		protected function print_row_menu_item( $result, $action ) {
			$label  = $action['label'];
			$icon   = isset( $action['icon'] ) ? $action['icon'] : 'admin-generic';
			$danger = isset( $action['danger'] ) && $action['danger'];

			// Disabled state: render as a non-interactive span instead of a link.
			if ( isset( $action['disabled'] ) && $action['disabled'] ) {
				$title_attr = isset( $action['disabled_title'] ) ? $action['disabled_title'] : '';
				echo '<span class="ecv2-row-menu-item ecv2-row-menu-item-disabled"';
				if ( '' !== $title_attr ) {
					echo ' title="' . esc_attr( $title_attr ) . '"';
				}
				echo '>';
				echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span> ';
				echo esc_html( $label );
				echo '</span>';
				return;
			}

			echo '<a href="';
			if ( isset( $action['href'] ) ) {
				echo esc_url( str_replace( '{id}', $result->{ $this->key }, $action['href'] ) );
			} else if ( isset( $action['action'] ) ) {
				$action_url = $this->get_url( $this->key, $result->{ $this->key }, false, 'ec_admin_form_action', $action['action'] );
				/* 6.0.9: the link carries wp-easycart-action-<action> unless the row action names the nonce its handler checks
				   ( 'nonce' ): Login as Customer's handler checks wp-easycart-action-login-as-user, so the list's item did nothing. */
				if ( ! empty( $action['nonce'] ) ) {
					$action_url = add_query_arg( 'wp_easycart_nonce', wp_create_nonce( $action['nonce'] ), $action_url );
				}
				echo esc_url( $action_url );
			} else {
				echo '#';
			}
			echo '" class="ecv2-row-menu-item' . ( $danger ? ' ecv2-row-menu-item-danger' : '' ) . '"';
			if ( isset( $action['onclick'] ) ) {
				echo ' onclick="' . esc_attr( str_replace( '{id}', $result->{ $this->key }, $action['onclick'] ) ) . '"';
			}
			if ( isset( $action['confirm'] ) && $action['confirm'] && ! isset( $action['onclick'] ) ) {
				/* 6.0.1: the V2 dialog, not the browser box ( catalog-v2.js picks this up ). A row action that already
				   has its own onclick handles its own asking. */
				/* translators: %s: what one row is, e.g. order. */
				$confirm_q = isset( $action['confirm_title'] ) ? $action['confirm_title'] : sprintf( __( 'Delete this %s?', 'wp-easycart' ), $this->item_label );
				echo ' data-ecv2-confirm="' . esc_attr( $confirm_q ) . '"';
				/* 6.0.1: without this the dialog opened on an empty body, where the bulk action version explains
				   itself. A list that has nothing more specific to say still gets the plain warning. */
				/* translators: %s: what one row is, e.g. order. */
				$confirm_body = ! empty( $action['confirm_text'] ) ? $action['confirm_text'] : sprintf( __( 'This %s is removed from your store. This cannot be undone.', 'wp-easycart' ), $this->item_label );
				echo ' data-ecv2-confirm-text="' . esc_attr( $confirm_body ) . '"';
				echo ' data-ecv2-confirm-ok="' . esc_attr( $action['label'] ) . '"';
				/* 6.0.8: a <template> whose fields ( data-ecv2-confirm-param ) the question shows and adds to the address. */
				if ( ! empty( $action['confirm_extra'] ) ) {
					echo ' data-ecv2-confirm-extra="' . esc_attr( $action['confirm_extra'] ) . '"';
				}
			}
			if ( isset( $action['target'] ) && '' !== $action['target'] ) {
				$allowed_targets = array( '_blank', '_self', '_parent', '_top' );
				$target = in_array( $action['target'], $allowed_targets, true ) ? $action['target'] : '_self';
				echo ' target="' . esc_attr( $target ) . '"';
				if ( '_blank' === $target ) {
					echo ' rel="noopener noreferrer"';
				}
			}
			echo '>';
			echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span> ';
			echo esc_html( $label );
			echo '</a>';
		}

		protected function print_card_view() {
			echo '<div class="ecv2-card-grid">';
			foreach ( $this->results as $result ) {
				$this->print_card( $result );
			}
			if ( empty( $this->results ) ) {
				echo '<div class="ecv2-empty-state">';
				$this->print_empty_state();
				$this->print_search_everywhere();
				echo '</div>';
			}
			echo '</div>';
		}

		/**
		 * What an empty result set says, in every view ( table, card, spreadsheet ).
		 *
		 * The caller has already opened the centred .ecv2-empty-state container. Override in a
		 * subclass to print a richer message — for example a short explanation of the screen and
		 * a button to create the first record when the store has nothing of this kind yet. The
		 * default output is the plain "No items found." line every list showed before.
		 *
		 * @since 6.0.0
		 */
		protected function print_empty_state() {
			echo '<span class="dashicons dashicons-info-outline"></span> ';
			echo esc_html__( 'No items found.', 'wp-easycart' );
		}

		/**
		 * Under an empty list that was searched: "Search everywhere for …", which opens the admin search with the same words
		 * ( a customer typed into the orders list, an order number into the products list ).
		 *
		 * @since 6.0.5
		 */
		protected function print_search_everywhere() {
			$term = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the list's own read-only search box.
			if ( '' === $term || ! class_exists( 'wp_easycart_admin_search' ) ) {
				return;
			}
			/* translators: %s: what was typed in the list's search box. */
			$text = sprintf( __( 'Search everywhere for “%s”', 'wp-easycart' ), $term );
			echo '<p class="ecv2-empty-everywhere"><button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" data-wpec-search-open="' . esc_attr( $term ) . '"><span class="dashicons dashicons-search" aria-hidden="true"></span> ' . esc_html( $text ) . '</button></p>';
		}

		/**
		 * Print a single card. Override in child classes for custom card layout.
		 */
		protected function print_card( $result ) {
			/* 6.0.2: the first column as declared, whatever order the Columns chooser shows the table in. */
			$declared = ! empty( $this->column_definitions ) ? $this->column_definitions : $this->list_columns;
			$first    = reset( $declared );
			echo '<div class="ecv2-card" data-id="' . esc_attr( $result->{ $this->key } ) . '">';
			echo '<div class="ecv2-card-body">';
			echo '<h3 class="ecv2-card-title">' . esc_html( $result->{ $first['name'] } ) . '</h3>';
			echo '</div>';
			echo '<div class="ecv2-card-footer">';
			echo '<input type="checkbox" name="bulk[]" value="' . esc_attr( $result->{ $this->key } ) . '" class="ecv2-row-check" />';
			echo '</div>';
			echo '</div>';
		}

		protected function print_spreadsheet_view() {
			/* 6.0.2: the spreadsheet keeps its own Columns picker, so it starts from the declared columns, not the table's choice. */
			$columns = ! empty( $this->spreadsheet_columns ) ? $this->spreadsheet_columns : ( ! empty( $this->column_definitions ) ? $this->column_definitions : $this->list_columns );

			// Column toggle toolbar.
			echo '<div class="ecv2-ss-toolbar">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm" id="ecv2-ss-col-toggle-btn" onclick="ecv2_toggle_ss_column_picker(this);">';
			echo '<span class="dashicons dashicons-columns"></span> ' . esc_html__( 'Columns', 'wp-easycart' ) . '</button>';
			echo '<div class="ecv2-ss-col-picker" id="ecv2-ss-col-picker" style="display:none;">';
			echo '<div class="ecv2-ss-col-picker-header">' . esc_html__( 'Show/Hide Columns', 'wp-easycart' ) . '</div>';

			// Determine which columns are hidden: cookie overrides defaults.
			$has_cookie = isset( $_COOKIE['wpeasycart_ss_hidden_cols'] );
			$cookie_hidden = array();
			if ( $has_cookie ) {
				$cookie_hidden = array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_COOKIE['wpeasycart_ss_hidden_cols'] ) ) ) ) );
			}
			$default_hidden = array();
			foreach ( $columns as $col ) {
				if ( isset( $col['ss_default_hidden'] ) && $col['ss_default_hidden'] ) {
					$default_hidden[] = $col['name'];
				}
			}
			$hidden_cols = $has_cookie ? $cookie_hidden : $default_hidden;

			foreach ( $columns as $idx => $col ) {
				if ( isset( $col['format'] ) && $col['format'] === 'hidden' ) {
					continue;
				}
				$col_key = esc_attr( $col['name'] );
				$always_on = isset( $col['is_id'] ) && $col['is_id'];
				$is_hidden = in_array( $col['name'], $hidden_cols, true );
				$checked = $is_hidden ? '' : ' checked';
				echo '<label class="ecv2-ss-col-picker-item' . ( $always_on ? ' ecv2-ss-col-picker-locked' : '' ) . '">';
				echo '<input type="checkbox" data-ss-col="' . $col_key . '"' . $checked . ( $always_on ? ' disabled' : '' ) . ' onchange="ecv2_toggle_ss_column(\'' . $col_key . '\', this.checked);" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $col_key is built from esc_attr() above, $checked is a static literal.
				echo ' ' . esc_html( $col['label'] );
				echo '</label>';
			}
			echo '</div>'; // .ecv2-ss-col-picker
			echo '</div>'; // .ecv2-ss-toolbar

			echo '<div class="ecv2-spreadsheet-wrapper">';

			if ( empty( $this->results ) ) {
				// Empty state: white background centered message matching table/card views.
				echo '<div class="ecv2-empty-state ecv2-empty-state-ss">';
				$this->print_empty_state();
				$this->print_search_everywhere();
				echo '</div>';
			} else {
				echo '<table class="ecv2-spreadsheet">';
				echo '<thead><tr>';
				echo '<th class="ecv2-col-check"><input type="checkbox" id="ecv2-ss-select-all" class="ecv2-check-all" /></th>';
				foreach ( $columns as $col ) {
					if ( isset( $col['format'] ) && $col['format'] === 'hidden' ) {
						continue;
					}
					$hide_style = in_array( $col['name'], $hidden_cols, true ) ? ' style="display:none;"' : '';
					echo '<th class="ecv2-ss-col ecv2-ss-col-' . esc_attr( $col['name'] ) . '"' . $hide_style . '>' . esc_html( $col['label'] ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $hide_style is a static literal.
				}
				echo '<th class="ecv2-ss-col ecv2-ss-col-actions">' . esc_html__( 'Actions', 'wp-easycart' ) . '</th>';
				echo '</tr></thead>';
				echo '<tbody>';
				foreach ( $this->results as $result ) {
					echo '<tr class="ecv2-ss-row" data-id="' . esc_attr( $result->{ $this->key } ) . '">';
					echo '<td class="ecv2-col-check"><input type="checkbox" name="bulk[]" value="' . esc_attr( $result->{ $this->key } ) . '" class="ecv2-row-check" /></td>';
					foreach ( $columns as $col ) {
						if ( isset( $col['format'] ) && $col['format'] === 'hidden' ) {
							continue;
						}
						$editable = isset( $col['ss_editable'] ) && $col['ss_editable'];
						$hide_style = in_array( $col['name'], $hidden_cols, true ) ? ' style="display:none;"' : '';
						echo '<td class="ecv2-ss-cell ecv2-ss-col ecv2-ss-col-' . esc_attr( $col['name'] ) . ( $editable ? ' ecv2-ss-editable' : '' ) . '" data-field="' . esc_attr( $col['name'] ) . '"' . ( $editable ? ' contenteditable="false"' : '' ) . $hide_style . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $hide_style is a static literal.
						$this->print_spreadsheet_cell( $result, $col );
						echo '</td>';
					}
					// Actions column with 3-dot menu.
					echo '<td class="ecv2-ss-cell ecv2-ss-col ecv2-ss-col-actions">';
					$this->print_row_actions( $result );
					echo '</td>';
					echo '</tr>';
				}
				echo '</tbody></table>';
			}

			echo '</div>'; // .ecv2-spreadsheet-wrapper
		}

		/**
		 * Print a spreadsheet cell. Override in child for custom formats.
		 */
		protected function print_spreadsheet_cell( $result, $col ) {
			$this->print_cell_content( $result, $col );
		}

		protected function print_pagination() {
			echo '<div class="ecv2-pagination">';

			// Left: per page selector.
			echo '<div class="ecv2-pagination-left">';
			echo '<select name="perpage" class="ecv2-select ecv2-select-sm ecv2-perpage-select" aria-label="' . esc_attr__( 'Rows per page', 'wp-easycart' ) . '">';
			foreach ( $this->perpage_options as $pp ) {
				echo '<option value="' . esc_attr( $pp ) . '"' . selected( $this->perpage, $pp, false ) . '>' . esc_html( $pp ) . ' ' . esc_html__( 'per page', 'wp-easycart' ) . '</option>';
			}
			echo '</select>';
			echo '</div>';

			// Center: info.
			echo '<div class="ecv2-pagination-center">';
			$start = ( ( $this->current_page - 1 ) * $this->perpage ) + 1;
			$end = min( $start + $this->showing - 1, $this->record_count );
			if ( $this->record_count > 0 ) {
				echo esc_html( sprintf( __( 'Showing %1$d–%2$d of %3$d', 'wp-easycart' ), $start, $end, $this->record_count ) );
			} else {
				echo esc_html__( 'No items', 'wp-easycart' );
			}
			echo '</div>';

			// Right: page nav.
			echo '<div class="ecv2-pagination-right">';
			if ( $this->total_pages > 1 ) {
				$disabled_prev = $this->current_page <= 1 ? ' disabled' : '';
				$disabled_next = $this->current_page >= $this->total_pages ? ' disabled' : '';

				echo '<a href="' . esc_url( $this->get_url( 'pagenum', '1', false ) ) . '" class="ecv2-page-btn' . $disabled_prev . '" title="' . esc_attr__( 'First', 'wp-easycart' ) . '">&laquo;</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disabled_prev is a static literal.
				echo '<a href="' . esc_url( $this->get_url( 'pagenum', max( 1, $this->current_page - 1 ), false ) ) . '" class="ecv2-page-btn' . $disabled_prev . '" title="' . esc_attr__( 'Previous', 'wp-easycart' ) . '">&lsaquo;</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disabled_prev is a static literal.
				echo '<span class="ecv2-page-info">';
				echo '<input type="text" name="pagenum" class="ecv2-page-input" value="' . esc_attr( $this->current_page ) . '" size="1" /> / ' . esc_html( $this->total_pages );
				echo '</span>';
				echo '<a href="' . esc_url( $this->get_url( 'pagenum', min( $this->total_pages, $this->current_page + 1 ), false ) ) . '" class="ecv2-page-btn' . $disabled_next . '" title="' . esc_attr__( 'Next', 'wp-easycart' ) . '">&rsaquo;</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disabled_next is a static literal.
				echo '<a href="' . esc_url( $this->get_url( 'pagenum', $this->total_pages, false ) ) . '" class="ecv2-page-btn' . $disabled_next . '" title="' . esc_attr__( 'Last', 'wp-easycart' ) . '">&raquo;</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disabled_next is a static literal.
			}
			echo '</div>';

			echo '</div>'; // .ecv2-pagination
		}

		protected function print_bulk_edit_modal() {
			if ( empty( $this->bulk_edit_fields ) ) {
				return;
			}
			echo '<div class="ecv2-modal-overlay" id="ecv2-bulk-edit-modal" style="display:none;">';
			echo '<div class="ecv2-modal">';
			echo '<div class="ecv2-modal-header">';
			echo '<h2>' . esc_html__( 'Bulk Edit', 'wp-easycart' ) . ' <span id="ecv2-bulk-edit-count"></span></h2>';
			echo '<button type="button" class="ecv2-modal-close" onclick="ecv2_close_bulk_edit();">&times;</button>';
			echo '</div>';
			echo '<div class="ecv2-modal-body">';
			foreach ( $this->bulk_edit_fields as $field ) {
				echo '<div class="ecv2-modal-field">';
				echo '<label class="ecv2-modal-label">' . esc_html( $field['label'] ) . '</label>';
				$this->print_bulk_edit_field( $field );
				echo '</div>';
			}
			echo '</div>';
			echo '<div class="ecv2-modal-footer">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost" onclick="ecv2_close_bulk_edit();">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" onclick="ecv2_apply_bulk_edit();">' . esc_html__( 'Apply Changes', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '</div>'; // .ecv2-modal
			echo '</div>'; // .ecv2-modal-overlay
		}

		protected function print_confirm_dialog() {
			echo '<div class="ecv2-modal-overlay" id="ecv2-confirm-dialog" style="display:none;">';
			echo '<div class="ecv2-modal ecv2-modal-confirm">';
			echo '<div class="ecv2-modal-header">';
			echo '<h2 id="ecv2-confirm-title">' . esc_html__( 'Confirm', 'wp-easycart' ) . '</h2>';
			echo '<button type="button" class="ecv2-modal-close" onclick="ecv2_confirm_cancel();">&times;</button>';
			echo '</div>';
			echo '<div class="ecv2-modal-body" id="ecv2-confirm-body">';
			echo '<p id="ecv2-confirm-message"></p>';
			echo '</div>';
			echo '<div class="ecv2-modal-footer">';
			echo '<div class="ecv2-modal-footer-right">';
			echo '<button type="button" class="ecv2-btn ecv2-btn-ghost" onclick="ecv2_confirm_cancel();">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecv2-confirm-ok" onclick="ecv2_confirm_ok();">' . esc_html__( 'Confirm', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '</div>'; // .ecv2-modal
			echo '</div>'; // .ecv2-modal-overlay

			/*
			 * 6.0.1: every row action carrying data-ecv2-confirm asks here rather than in the browser's box.
			 * It lives beside the dialog it drives, not in one list's script, because each list page loads a
			 * different one ( catalog-v2.js, orders-v2.js, products-v2.js, users-v2.js ) and they disagree on
			 * whether ecv2_show_confirm() returns a promise or takes a callback, so both shapes are handled.
			 */
			?>
			<script>
			jQuery( function( $ ) {
				$( document ).on( 'click', '[data-ecv2-confirm]', function( e ) {
					var $link = $( this );
					if ( $link.data( 'ecv2ConfirmGo' ) ) { $link.removeData( 'ecv2ConfirmGo' ); return; }
					if ( e.metaKey || e.ctrlKey || e.shiftKey || 1 === e.button ) { return; }
					e.preventDefault();
					if ( window.ecv2_close_row_menus ) { ecv2_close_row_menus(); }
					else { $( '.ecv2-row-menu' ).removeClass( 'ecv2-row-menu-open ecv2-menu-fixed' ).css( { top: '', right: '', left: '' } ); }

					var href = $link.attr( 'href' ) || '';
					var $ok = $( '#ecv2-confirm-ok' ), was = $ok.text(), label = $link.attr( 'data-ecv2-confirm-ok' );
					var danger = $link.hasClass( 'ecv2-row-menu-item-danger' ) || $link.hasClass( 'ecv2-action-icon' );
					if ( label ) { $ok.text( label ); }
					$ok.toggleClass( 'ecv2-btn-danger', !! danger );

					/* 6.0.8: the action's own choices ( a <template> named by data-ecv2-confirm-extra ) go in the question and with the link. */
					$( '#ecv2-confirm-extra' ).remove();
					var extraTpl = document.getElementById( String( $link.attr( 'data-ecv2-confirm-extra' ) || '' ) );
					if ( extraTpl && extraTpl.content ) {
						$( '#ecv2-confirm-body' ).append( $( '<div id="ecv2-confirm-extra"></div>' ).append( document.importNode( extraTpl.content, true ) ) );
					}

					var settled = false;
					function done( go ) {
						if ( settled ) { return; }
						settled = true;
						var extra = '';
						$( '#ecv2-confirm-extra [data-ecv2-confirm-param]' ).each( function() {
							if ( this.name ) { extra += '&' + encodeURIComponent( this.name ) + '=' + encodeURIComponent( $( this ).val() || '' ); }
						} );
						$( '#ecv2-confirm-extra' ).remove();
						$( '#ecv2-confirm-dialog' ).off( 'click.ecv2confirm' );
						$ok.text( was ).removeClass( 'ecv2-btn-danger' );
						if ( ! go ) { return; }
						if ( href && '#' !== href ) { window.location.href = href + ( extra && -1 === href.indexOf( '?' ) ? '?' + extra.substr( 1 ) : extra ); return; }
						$link.data( 'ecv2ConfirmGo', true ).trigger( 'click' );
					}

					var title = String( $link.attr( 'data-ecv2-confirm' ) || '' );
					var text  = String( $link.attr( 'data-ecv2-confirm-text' ) || '' );
					$( '#ecv2-confirm-body' ).toggle( '' !== text || !! extraTpl );
					if ( ! window.ecv2_show_confirm ) { done( window.confirm( title ) ); return; }
					/* Cancel and close only resolve the promise shape, so catch them for the callback shape too. */
					$( '#ecv2-confirm-dialog' ).one( 'click.ecv2confirm', '.ecv2-modal-close, .ecv2-btn-ghost', function() { done( false ); } );
					var asked = window.ecv2_show_confirm( title, text, function() { done( true ); } );
					if ( asked && 'function' === typeof asked.then ) { asked.then( done ); }
				} );
			} );
			</script>
			<?php
		}

		protected function print_bulk_edit_field( $field ) {
			switch ( $field['type'] ) {
				case 'select':
					/* 6.0.8: a field another plugin adds ( 'extra' ) is sent by the list's script by its name ( data-ecv2-be-extra ). */
					echo '<select id="ecv2-be-' . esc_attr( $field['name'] ) . '" class="ecv2-select" aria-label="' . esc_attr( isset( $field['label'] ) ? $field['label'] : $field['name'] ) . '"' . ( ! empty( $field['extra'] ) ? ' data-ecv2-be-extra="' . esc_attr( $field['name'] ) . '"' : '' ) . '>';
					echo '<option value="">- ' . esc_html__( 'No Change', 'wp-easycart' ) . ' -</option>';
					foreach ( $field['options'] as $option ) {
						echo '<option value="' . esc_attr( $option['value'] ) . '">' . esc_html( $option['label'] ) . '</option>';
					}
					echo '</select>';
					if ( ! empty( $field['hint'] ) ) {
						echo '<div class="ecv2-modal-hint ecv2-sub">' . esc_html( $field['hint'] ) . '</div>';
					}
					break;
				case 'price':
					echo '<div class="ecv2-be-price-wrap">';
					echo '<select id="ecv2-be-' . esc_attr( $field['name'] ) . '-mode" class="ecv2-select ecv2-select-sm" aria-label="' . esc_attr( isset( $field['label'] ) ? $field['label'] : $field['name'] ) . '">';
					echo '<option value="">- ' . esc_html__( 'No Change', 'wp-easycart' ) . ' -</option>';
					echo '<option value="set">' . esc_html__( 'Set to', 'wp-easycart' ) . '</option>';
					echo '<option value="increase">' . esc_html__( 'Increase by', 'wp-easycart' ) . '</option>';
					echo '<option value="decrease">' . esc_html__( 'Decrease by', 'wp-easycart' ) . '</option>';
					echo '<option value="percent_increase">' . esc_html__( 'Increase by %', 'wp-easycart' ) . '</option>';
					echo '<option value="percent_decrease">' . esc_html__( 'Decrease by %', 'wp-easycart' ) . '</option>';
					echo '</select>';
					echo '<input type="number" id="ecv2-be-' . esc_attr( $field['name'] ) . '-value" class="ecv2-input ecv2-input-sm" step="0.01" placeholder="0.00" />';
					echo '</div>';
					break;
				case 'number':
					echo '<div class="ecv2-be-number-wrap">';
					echo '<select id="ecv2-be-' . esc_attr( $field['name'] ) . '-mode" class="ecv2-select ecv2-select-sm" aria-label="' . esc_attr( isset( $field['label'] ) ? $field['label'] : $field['name'] ) . '">';
					echo '<option value="">- ' . esc_html__( 'No Change', 'wp-easycart' ) . ' -</option>';
					echo '<option value="set">' . esc_html__( 'Set to', 'wp-easycart' ) . '</option>';
					echo '<option value="increase">' . esc_html__( 'Increase by', 'wp-easycart' ) . '</option>';
					echo '<option value="decrease">' . esc_html__( 'Decrease by', 'wp-easycart' ) . '</option>';
					echo '</select>';
					echo '<input type="number" id="ecv2-be-' . esc_attr( $field['name'] ) . '-value" class="ecv2-input ecv2-input-sm" step="1" placeholder="0" />';
					echo '</div>';
					break;
				case 'text':
					echo '<input type="text" id="ecv2-be-' . esc_attr( $field['name'] ) . '" class="ecv2-input" placeholder="' . esc_attr__( 'Leave empty for no change', 'wp-easycart' ) . '" />';
					break;
			}
		}

		protected function print_custom_modals() {
			// Stub — override in subclasses.
		}

		protected function get_data() {
			$sql = $this->get_query();
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- both queries are assembled from table/column names and filter templates set by the subclass; request values are whitelisted ( ORDER BY ), (int) cast ( LIMIT ) or passed through $wpdb->prepare() ( filters and search ) in get_filter().
			$this->results = $this->wpdb->get_results( $sql );
			$this->showing = count( $this->results );
			$record_count_row = $this->wpdb->get_row( 'SELECT COUNT( ' . $this->table . '.' . $this->key . ' ) AS total_rows' . $this->get_filter_select() . ' FROM ' . $this->table . ' ' . $this->join . $this->get_filter() );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			$this->record_count = ( $record_count_row && isset( $record_count_row->total_rows ) ) ? $record_count_row->total_rows : 0;
			$this->total_pages = ceil( $this->record_count / $this->perpage );
			if ( $this->current_page > $this->total_pages && $this->record_count == 0 ) {
				$this->current_page = 1;
			} else if ( $this->current_page > $this->total_pages ) {
				$this->current_page = $this->total_pages;
				$this->get_data();
			}
		}

		protected function is_valid_sort_column( $column ) {
			if ( ! is_string( $column ) || '' === $column ) {
				return false;
			}
			$allowed = array();
			if ( is_array( $this->list_columns ) ) {
				foreach ( $this->list_columns as $list_column ) {
					if ( isset( $list_column['name'] ) ) {
						$allowed[] = $list_column['name'];
					}
					if ( isset( $list_column['orderby'] ) ) {
						$allowed[] = $list_column['orderby'];
					}
				}
			}
			if ( isset( $this->key ) ) {
				$allowed[] = $this->key;
			}
			if ( is_array( $this->default_sort_column ) ) {
				$allowed = array_merge( $allowed, $this->default_sort_column );
			} else if ( isset( $this->default_sort_column ) ) {
				$allowed[] = $this->default_sort_column;
			}
			return in_array( $column, $allowed, true );
		}

		protected function get_query() {
			$secondary_sort = '';
			if ( isset( $this->current_sort_column ) && $this->is_valid_sort_column( $this->current_sort_column ) ) {
				$sort_column = $this->current_sort_column;
				$sort_direction = $this->current_sort_direction;
			} else if ( is_array( $this->default_sort_column ) ) {
				$sort_column = '';
				for ( $i = 0; $i < count( $this->default_sort_column ); $i++ ) {
					if ( $i > 0 ) {
						$sort_column .= ', ';
					}
					$sort_column .= $this->default_sort_column[ $i ] . ' ' . $this->default_sort_direction[ $i ];
				}
				$sort_direction = '';
			} else {
				$sort_column = $this->current_sort_column = $this->default_sort_column;
				$sort_direction = $this->current_sort_direction = $this->default_sort_direction;
			}
			if ( $sort_column != $this->default_sort_column ) {
				if ( ! is_array( $this->default_sort_column ) && ! is_array( $this->default_sort_direction ) ) {
					$secondary_sort = ', ' . $this->default_sort_column . ' ' . $this->default_sort_direction;
				}
			}

			$sql = 'SELECT ';
			$is_first = true;
			foreach ( $this->list_columns as $col ) {
				if ( ! $is_first ) {
					$sql .= ', ';
				}
				if ( isset( $col['select'] ) ) {
					$sql .= $col['select'];
				} else if ( isset( $col['is_concat'] ) && $col['is_concat'] && isset( $col['concat'] ) ) {
					$sql .= $col['concat'];
				} else {
					$sql .= $this->table . '.' . $col['name'];
				}
				$is_first = false;
			}
			$sql .= ', ' . $this->table . '.' . $this->key;

			if ( $this->custom_select ) {
				$sql .= ', ' . $this->custom_select;
			}

			$sql .= $this->get_filter_select() . ' FROM ' . $this->table . ' ' . $this->join . $this->get_filter() . ' ORDER BY ' . $sort_column . ' ' . $sort_direction . $secondary_sort . ' LIMIT ' . ( $this->current_page - 1 ) * $this->perpage . ', ' . $this->perpage;
			return $sql;
		}

		/**
		 * 6.0.4: rows a list never shows, whatever its filters ( the products list's unsaved new-product drafts ).
		 *
		 * @since 6.0.4
		 * @return string " AND …" or ''.
		 */
		protected function base_where() {
			return '';
		}

		protected function get_filter() {
			$join = '';
			$where = ' WHERE 1=1' . $this->base_where() . $this->custom_where;
			$having = '';

			// Health filter.
			if ( isset( $_GET['health_filter'] ) && '' != $_GET['health_filter'] ) {
				$health_where = $this->get_health_filter_where( sanitize_key( $_GET['health_filter'] ) );
				if ( $health_where ) {
					$where .= ' AND ' . $health_where;
				}
			}

			for ( $i = 0; $i < count( $this->filters ); $i++ ) {
				if ( isset( $_GET[ 'filter_' . $i ] ) && '' != sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ) {
					// Handle where_callback type filters (e.g., stock filter with custom logic).
					if ( isset( $this->filters[ $i ]['where_callback'] ) && $this->filters[ $i ]['where_callback'] ) {
						$callback_where = $this->get_filter_callback_where( $i, sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) );
						if ( $callback_where ) {
							$where .= ' AND (' . $callback_where . ')';
						}
						continue;
					}

					if ( isset( $this->filters[ $i ]['join'] ) && '' != $this->filters[ $i ]['join'] ) {
						$join .= ' ' . $this->filters[ $i ]['join'];
					}
					if ( isset( $this->filters[ $i ]['where'] ) && '' != $this->filters[ $i ]['where'] ) {
						$where .= ' AND ( ' . $this->wpdb->prepare( $this->filters[ $i ]['where'], sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the SQL template comes from set_filters() in the subclass; the request value is the prepare() argument.
					}
					if ( isset( $this->filters[ $i ]['where2'] ) && '' != $this->filters[ $i ]['where2'] ) {
						$where .= ' OR ' . $this->wpdb->prepare( $this->filters[ $i ]['where2'], sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the SQL template comes from set_filters() in the subclass; the request value is the prepare() argument.
					}
					if ( isset( $this->filters[ $i ]['where'] ) && '' != $this->filters[ $i ]['where'] ) {
						$where .= ' )';
					}
					if ( isset( $this->filters[ $i ]['having'] ) && '' == $having && '' != $this->filters[ $i ]['having'] ) {
						$having .= ' HAVING ' . $this->wpdb->prepare( $this->filters[ $i ]['having'], sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the SQL template comes from set_filters() in the subclass; the request value is the prepare() argument.
					} else if ( isset( $this->filters[ $i ]['having'] ) && '' != $this->filters[ $i ]['having'] ) {
						$having .= ' AND ' . $this->wpdb->prepare( $this->filters[ $i ]['having'], sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the SQL template comes from set_filters() in the subclass; the request value is the prepare() argument.
					} else if ( isset( $this->filters[ $i ]['group'] ) && '' != $this->filters[ $i ]['group'] ) {
						$having .= ' ' . $this->filters[ $i ]['group'];
					}
				}
			}

			if ( isset( $_GET['s'] ) && '' != sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) {
				$search = trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) );
				$where .= ' AND (';
				for ( $i = 0; $i < count( $this->search_columns ); $i++ ) {
					if ( $i > 0 ) {
						$where .= ' OR ';
					}
					$where .= ' ' . $this->search_columns[ $i ] . ' LIKE ' . $this->wpdb->prepare( '%s', '%' . $search . '%' );
				}
				$where .= ')';
			}

			return $join . $where . $having;
		}

		protected function get_filter_select() {
			$filter_select = '';
			for ( $i = 0; $i < count( $this->filters ); $i++ ) {
				if ( isset( $_GET[ 'filter_' . $i ] ) && '' != sanitize_text_field( wp_unslash( $_GET[ 'filter_' . $i ] ) ) && isset( $this->filters[ $i ]['select'] ) ) {
					$filter_select .= ', ' . $this->filters[ $i ]['select'];
				}
			}
			return $filter_select;
		}

		/**
		 * Override in child classes to support health dashboard filtering.
		 */
		protected function get_health_filter_where( $filter_key ) {
			return '';
		}

		/**
		 * Override in child classes to support callback-type filters.
		 */
		protected function get_filter_callback_where( $filter_index, $value ) {
			return '';
		}

		protected function get_url( $param, $value, $reset_params, $alt_param = null, $alt_value = null ) {
			$url = $this->page_url;
			if ( ! $reset_params ) {
				$url .= '?';
				foreach ( $this->query_params as $query_param ) {
					if ( 'orderby' == $param && 'pagenum' == $query_param[0] ) {
						// Ignore pagenum when resorting.
					} else if ( 'subpage' == $alt_param && 'subpage' == $query_param[0] ) {
						// Skip.
					} else if ( 'success' == $query_param[0] || 'undo' == $query_param[0] || 'trash' == $query_param[0] || 'restored' == $query_param[0] ) {
						// Skip: one-shot notices. 6.0.1 adds the undo keys ( trash = a safe-delete Undo ) so sorting or paging does not re-offer a spent Undo.
					} else if ( isset( $query_param[0] ) && isset( $query_param[1] ) && $query_param[0] != $param && ( ! $alt_param || $query_param[0] != $alt_param ) ) {
						$url .= '&' . $query_param[0] . '=' . $query_param[1];
					}
				}
				$url .= '&' . $param . '=' . str_replace( '%', '%25', $value );
				if ( $alt_param && 'subpage' != $alt_param ) {
					$url .= '&' . $alt_param . '=' . str_replace( '%', '%25', $alt_value );
				}
				if ( $alt_param && 'ec_admin_form_action' == $alt_param ) {
					$url .= '&wp_easycart_nonce=' . wp_create_nonce( 'wp-easycart-action-' . preg_replace( '/[^A-Za-z0-9\-\_]/', '', $alt_value ) );
				}
			} else {
				$url .= '?page=' . sanitize_key( $_GET['page'] );
				if ( $alt_param == 'subpage' ) {
					$url .= '&subpage=' . sanitize_key( $alt_value );
				} else if ( isset( $_GET['subpage'] ) ) {
					$url .= '&subpage=' . sanitize_key( $_GET['subpage'] );
				}
				if ( $param ) {
					$url .= '&' . $param . '=' . str_replace( '%', '%25', $value );
				}
				if ( $alt_param && $alt_param != 'subpage' ) {
					$url .= '&' . $alt_param . '=' . str_replace( '%', '%25', $alt_value );
				}
			}
			return esc_url_raw( $url );
		}

		/**
		 * A list's date: Today / Yesterday with the time, a weekday within the week, else the day ( the year when not this year ), in
		 * the store's order and language ( 6.0.5, wp_easycart_dates::relative() ).
		 *
		 * @param int $date_timestamp Wall clock timestamp.
		 * @param int $now_timestamp  The same clock now.
		 * @return string
		 */
		protected function format_relative_date( $date_timestamp, $now_timestamp ) {
			return wp_easycart_dates::relative( $date_timestamp, $now_timestamp );
		}

		/**
		 * Get product image URL helper - shared utility.
		 */
		public static function get_image_url( $image_value ) {
			if ( empty( $image_value ) ) {
				return '';
			}
			if ( substr( $image_value, 0, 7 ) === 'http://' || substr( $image_value, 0, 8 ) === 'https://' ) {
				return $image_value;
			}
			return plugins_url( '/wp-easycart-data/products/pics1/' . $image_value, EC_PLUGIN_DATA_DIRECTORY );
		}
	}

endif;

add_action( 'wp_ajax_ecv2_save_stat_visibility', 'ecv2_save_stat_visibility' );
function ecv2_save_stat_visibility() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) && ! current_user_can( 'wpec_orders' ) && ! current_user_can( 'wpec_users' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-ecv2-stat-toggle' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ) );
	}

	$table_id   = isset( $_POST['table_id'] ) ? sanitize_key( $_POST['table_id'] ) : '';
	$hidden_raw = isset( $_POST['hidden'] ) ? $_POST['hidden'] : array();

	if ( empty( $table_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid table ID.', 'wp-easycart' ) ) );
	}

	// Sanitize the hidden array.
	$hidden = array();
	if ( is_array( $hidden_raw ) ) {
		foreach ( $hidden_raw as $val ) {
			$hidden[] = sanitize_key( $val );
		}
	}

	$user_id  = get_current_user_id();
	$meta_key = 'ecv2_hidden_stats_' . $table_id;
	update_user_meta( $user_id, $meta_key, $hidden );

	wp_send_json_success( array( 'hidden' => $hidden ) );
}

if ( ! function_exists( 'ecv2_list_columns_guard' ) ) {
	/**
	 * The Columns chooser's saves ( ecv2_list_columns_save ): someone who works in the EasyCart admin lists, and the
	 * chooser's nonce. The default for everyone also needs manage_options ( checked by the save ).
	 *
	 * @since 6.0.2
	 */
	function ecv2_list_columns_guard() {
		if ( ! wp_easycart_admin_table_v2::can_choose_columns() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
		}
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), wp_easycart_admin_table_v2::COLUMNS_NONCE ) ) {
			wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'wp-easycart' ) ) );
		}
	}
}

add_action( 'wp_ajax_ecv2_list_columns_save', 'ecv2_list_columns_save' );
if ( ! function_exists( 'ecv2_list_columns_save' ) ) {
	/**
	 * Columns chooser: save my columns for a list, reset them, or ( manage_options ) set or clear the default for
	 * everyone. Only the keys the panel was drawn with count ( signed when drawn ).
	 *
	 * @since 6.0.2
	 */
	function ecv2_list_columns_save() {
		ecv2_list_columns_guard();
		$table_id = isset( $_POST['table_id'] ) ? sanitize_key( wp_unslash( $_POST['table_id'] ) ) : '';
		$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$sig      = isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : '';
		$keys     = ( isset( $_POST['keys'] ) && is_array( $_POST['keys'] ) ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['keys'] ) ) : array();
		$locked   = ( isset( $_POST['locked'] ) && is_array( $_POST['locked'] ) ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['locked'] ) ) : array();
		$order    = ( isset( $_POST['order'] ) && is_array( $_POST['order'] ) ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['order'] ) ) : array();
		$hidden   = ( isset( $_POST['hidden'] ) && is_array( $_POST['hidden'] ) ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['hidden'] ) ) : array();

		$result = wp_easycart_admin_table_v2::save_column_choice( $op, $table_id, $keys, $locked, $sig, $order, $hidden, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}
}