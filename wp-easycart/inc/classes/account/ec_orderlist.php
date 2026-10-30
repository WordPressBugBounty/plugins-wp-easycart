<?php

class ec_orderlist{
	protected $mysqli;								// ec_db structure

	/**
	 * Every order as an ec_orderdisplay, newest first. 6.0.6: made the first time it is read ( __get() ), so a page that shows a few
	 * orders ( the dashboard, a page of the orders list ) builds only those: each one reads its fees and links.
	 *
	 * @var ec_orderdisplay[]
	 */
	public $orders = array();
	public $num_orders;								// INT

	private $user_id;								// INT

	/**
	 * The account's order rows ( ec_db::get_order_list() ), newest first ( 6.0.6 ).
	 *
	 * @var array
	 */
	private $rows = array();

	/**
	 * Orders built so far, by order id ( 6.0.6 ).
	 *
	 * @var ec_orderdisplay[]
	 */
	private $displays = array();

	function __construct( $user_id ){
		$this->mysqli = new ec_db();

		$this->user_id = $user_id;

		$this->get_orders( );
	}

	private function get_orders( ){

		$result = $this->mysqli->get_order_list( $this->user_id );
		$this->rows = is_array( $result ) ? array_values( $result ) : array();
		$this->num_orders = count( $this->rows );
		unset( $this->orders ); /* 6.0.6: built when first read */

	}

	/**
	 * Every order, built the first time $this->orders is read ( 6.0.6 ). By reference, so code that adds to the list still can.
	 *
	 * @param string $name Property.
	 * @return mixed
	 */
	public function &__get( $name ) {
		if ( 'orders' === $name ) {
			$orders = array();
			foreach ( $this->rows as $row ) {
				$orders[] = $this->display( $row );
			}
			$this->orders = $orders;
			return $this->orders;
		}
		$none = null;
		return $none;
	}

	/**
	 * isset() and empty() of $this->orders before it is built.
	 *
	 * @param string $name Property.
	 * @return bool
	 */
	public function __isset( $name ) {
		return ( 'orders' === $name );
	}

	/**
	 * An order row as an ec_orderdisplay, built once.
	 *
	 * @param object $row ec_db::get_order_list() row.
	 * @return ec_orderdisplay
	 */
	private function display( $row ) {
		$order_id = (int) $row->order_id;
		if ( ! isset( $this->displays[ $order_id ] ) ) {
			$this->displays[ $order_id ] = new ec_orderdisplay( $row );
		}
		return $this->displays[ $order_id ];
	}

	/**
	 * The list's entries: the orders when they were built or given ( the Elementor editor's samples set them ), else the rows.
	 *
	 * @return array
	 */
	private function entries() {
		if ( array_key_exists( 'orders', get_object_vars( $this ) ) ) {
			return array_values( (array) $this->orders );
		}
		return $this->rows;
	}

	/**
	 * The newest orders ( the dashboard's recent orders ), built.
	 *
	 * @since 6.0.6
	 * @param int $count How many.
	 * @return ec_orderdisplay[]
	 */
	public function recent( $count ) {
		$orders = array();
		foreach ( array_slice( $this->entries(), 0, max( 0, (int) $count ) ) as $entry ) {
			$orders[] = ( $entry instanceof ec_orderdisplay ) ? $entry : $this->display( $entry );
		}
		return $orders;
	}

	/**
	 * One page of the orders, after a search ( My Account › Orders ).
	 *
	 * @since 6.0.6
	 * @param array $args page ( 1 ), search ( '' ), per_page ( 10 ).
	 * @return object wp_easycart_account_lists::slice() keys, plus orders ( this page's, built ), search and all ( the account's
	 *                orders before the search ).
	 */
	public function view( $args = array() ) {
		$args    = wp_parse_args(
			$args,
			array(
				'page'     => 1,
				'search'   => '',
				'per_page' => 10,
			)
		);
		$entries = $this->entries();
		$search  = trim( (string) $args['search'] );
		if ( '' !== $search ) {
			$entries = $this->matching( $entries, $search );
		}
		$slice  = wp_easycart_account_lists::slice( count( $entries ), $args['page'], $args['per_page'] );
		$orders = array();
		foreach ( array_slice( $entries, $slice['offset'], $slice['per_page'] ) as $entry ) {
			$orders[] = ( $entry instanceof ec_orderdisplay ) ? $entry : $this->display( $entry );
		}
		return (object) array_merge(
			$slice,
			array(
				'orders' => $orders,
				'search' => $search,
				'all'    => (int) $this->num_orders,
			)
		);
	}

	/**
	 * The entries a search finds: the order number ( a # in front is fine ), a product's name or SKU on the order, or a tracking
	 * number ( the order's, or any of its packages' ). Letter case is ignored. A number of fewer than six digits is not looked for in
	 * tracking numbers ( "4" would find most of them ).
	 *
	 * @since 6.0.6
	 * @param array  $entries entries().
	 * @param string $search  Typed.
	 * @return array
	 */
	private function matching( $entries, $search ) {
		$number  = ltrim( trim( $search ), '#' );
		$number  = ( '' !== $number && ctype_digit( $number ) ) ? (int) $number : 0;
		$lower   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
		$tracked = ( 0 === $number || strlen( (string) $number ) >= 6 );
		$matched = $this->search_order_ids( $search, $tracked );
		$found   = array();
		foreach ( $entries as $entry ) {
			$order_id = (int) $entry->order_id;
			$tracking = isset( $entry->tracking_number ) ? (string) $entry->tracking_number : '';
			$tracking = function_exists( 'mb_strtolower' ) ? mb_strtolower( $tracking ) : strtolower( $tracking );
			if ( ( $number > 0 && $number === $order_id ) || isset( $matched[ $order_id ] ) || ( $tracked && '' !== $tracking && false !== strpos( $tracking, $lower ) ) ) {
				$found[] = $entry;
			}
		}
		return $found;
	}

	/**
	 * This account's orders with a line or a package matching a search, as order id => true.
	 *
	 * @since 6.0.6
	 * @param string $search  Typed.
	 * @param bool   $tracked Look in the packages' tracking numbers too.
	 * @return array
	 */
	private function search_order_ids( $search, $tracked = true ) {
		global $wpdb;
		$user_id = (int) $this->user_id;
		if ( $user_id <= 0 || '' === $search ) {
			return array();
		}
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$ids  = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT ec_orderdetail.order_id FROM ec_orderdetail INNER JOIN ec_order ON ec_order.order_id = ec_orderdetail.order_id WHERE ec_order.user_id = %d AND ( ec_orderdetail.title LIKE %s OR ec_orderdetail.model_number LIKE %s )', $user_id, $like, $like ) );
		if ( $tracked && class_exists( 'wp_easycart_shipments' ) && method_exists( 'wp_easycart_shipments', 'ready' ) && wp_easycart_shipments::ready() ) {
			$ids = array_merge( $ids, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT ec_order_shipment.order_id FROM ec_order_shipment INNER JOIN ec_order ON ec_order.order_id = ec_order_shipment.order_id WHERE ec_order.user_id = %d AND ec_order_shipment.tracking_number LIKE %s', $user_id, $like ) ) );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = true;
		}
		return $out;
	}

	/**
	 * The orders as rows ( ec_account_order_line.php ). 6.0.6: a view's orders when given ( view() ), else every order as before.
	 *
	 * @param int         $days_limit  Only orders of the last days ( 0 = all ).
	 * @param int         $order_limit At most this many ( 0 = all ).
	 * @param object|null $view        view().
	 */
	public function display_order_list( $days_limit = 0, $order_limit = 0, $view = null ){

		$orders = ( is_object( $view ) && isset( $view->orders ) ) ? array_values( (array) $view->orders ) : $this->orders;
		for( $i=0; $i < count( $orders ) && ($order_limit == 0 || $i < $order_limit); $i++ ){
			if( $days_limit == 0 || $this->date_within_range( $orders[$i]->order_date, $days_limit ) ){
				$order = $orders[$i];
				if( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_order_line.php' ) )
					include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option('ec_option_base_layout') . '/ec_account_order_line.php' );
				else
					include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option('ec_option_latest_layout') . '/ec_account_order_line.php' );
			}
		}

	}

	/**
	 * The orders as cards ( 6.0.4, My Account's orders page; template ec_account_order_card.php, one per order ). 6.0.6: a view's
	 * orders when given ( view() ), else every order as before.
	 *
	 * @since 6.0.4
	 * @param object|null $view view().
	 */
	public function display_order_cards( $view = null ) {
		$file = EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_order_card.php';
		if ( ! file_exists( $file ) ) {
			$file = EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_account_order_card.php';
		}
		$orders = ( is_object( $view ) && isset( $view->orders ) ) ? array_values( (array) $view->orders ) : $this->orders;
		$this->line_batch = array();
		foreach ( $orders as $order ) {
			$this->line_batch[] = (int) $order->order_id;
		}
		foreach ( $orders as $i => $order ) {
			$lines = $this->order_lines( $order->order_id );
			include $file;
		}
		$this->line_batch = null;
	}

	/**
	 * Whether the store keeps its own copy of the order row template ( ec_account_order_line.php ): its orders page then keeps the
	 * table that copy draws.
	 *
	 * @since 6.0.4
	 * @return bool
	 */
	public function uses_line_copy() {
		return file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_order_line.php' );
	}

	/** @var array Lines of the orders read so far, by order id ( order_lines() ). */
	private $line_summaries = array();

	/** @var int[]|null The orders being drawn ( display_order_cards() ): their lines are read together. */
	private $line_batch = null;

	/**
	 * An order's lines for its card: title, quantity and picture, read in one query for the orders being drawn ( 6.0.6: a page of
	 * the list ), else for every order in the list.
	 *
	 * @since 6.0.4
	 * @param int $order_id Order.
	 * @return array[] Each: title, quantity, image ( address or '' ).
	 */
	public function order_lines( $order_id ) {
		global $wpdb;
		$order_id = (int) $order_id;
		if ( ! isset( $this->line_summaries[ $order_id ] ) ) {
			$ids = array();
			if ( is_array( $this->line_batch ) ) {
				$ids = $this->line_batch;
			} else {
				foreach ( $this->entries() as $entry ) {
					$ids[] = (int) $entry->order_id;
				}
			}
			$ids[] = $order_id;
			$todo  = array();
			foreach ( array_unique( array_filter( $ids ) ) as $id ) {
				if ( ! isset( $this->line_summaries[ $id ] ) ) {
					$todo[] = $id;
					$this->line_summaries[ $id ] = array();
				}
			}
			if ( $todo ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT orderdetail_id, order_id, title, quantity, image1, is_deconetwork, deconetwork_image_link FROM ec_orderdetail WHERE order_id IN ( ' . implode( ',', array_fill( 0, count( $todo ), '%d' ) ) . ' ) ORDER BY orderdetail_id ASC', $todo ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- one %d per id.
				foreach ( (array) $rows as $row ) {
					$this->line_summaries[ (int) $row->order_id ][] = array(
						'title'    => trim( wp_strip_all_tags( wp_easycart_language()->convert_text( (string) $row->title ) ) ),
						'quantity' => max( 1, (int) $row->quantity ),
						'image'    => class_exists( 'wp_easycart_order_confirmation' ) ? wp_easycart_order_confirmation::line_image( $row ) : '',
					);
				}
			}
		}
		return isset( $this->line_summaries[ $order_id ] ) ? $this->line_summaries[ $order_id ] : array();
	}

	private function date_within_range( $order_date, $limit ){
		$order_strtotime = strtotime( $order_date );
		$limit_date = strtotime( "-" . $limit . " day" );

		if( $order_strtotime > $limit_date )		return true;
		else										return false;
	}

}

?>