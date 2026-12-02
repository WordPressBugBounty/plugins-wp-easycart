<?php
/**
 * WP EasyCart import: BigCommerce through its API ( 6.0.9, PR 7 of the importers plan ).
 *
 * The merchant makes a store-level API account with read-only Products, Customers, Orders and Information & settings, and pastes its
 * API path and access token. That token never expires, so the report says to delete the account once the import is done ( D5: the
 * import itself keeps it only for this import ). The V3 catalog brings products with their variants, options, modifiers ( D14 ),
 * pictures and custom fields, ten a page; categories with their tree, brands by name, product addresses for redirects ( D3 );
 * customers ( V3, with addresses ) and orders ( V2, with products, shipping addresses, shipments and refunds ) go through
 * wp_easycart_import_history. Requests are paced on BigCommerce's rate limit headers ( 150 in 30 seconds on most plans, shared
 * with the store's other apps ). Digital products' files can't be read through the API, so they are noted.
 *
 * @package WP EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_bigcommerce' ) ) :

	/**
	 * BigCommerce.
	 */
	class wp_easycart_import_bigcommerce extends wp_easycart_import_api_source {

		/** The connection. */
		const OPTION = 'wp_easycart_import_bigcommerce';

		/** The API's address. */
		const API = 'https://api.bigcommerce.com/stores/';

		/** Products a page ( the catalog's own advice with options and modifiers included ). */
		const PRODUCTS_PAGE = 10;

		/** Customers and orders a page. */
		const PAGE = 50;

		/** Requests kept back for the store's other apps. */
		const RATE_SPARE = 5;

		/**
		 * What the last answer said about the rate limit: left, reset ( ms ).
		 *
		 * @var array
		 */
		private $rate = array(
			'left'  => null,
			'reset' => 0,
		);

		/**
		 * What detect() found this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * The option that keeps the connection.
		 *
		 * @return string
		 */
		protected function option_name() {
			return self::OPTION;
		}

		/**
		 * Id.
		 *
		 * @return string
		 */
		public function id() {
			return 'bigcommerce';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'BigCommerce';
		}

		/**
		 * In a line.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products, categories, brands, customers and past orders, read through BigCommerce’s API with a key you make there.', 'wp-easycart' );
		}

		/**
		 * The store this connection reads ( one map per BigCommerce store ).
		 *
		 * @return string
		 */
		public function site() {
			$hash = (string) $this->saved()['account'];
			return '' !== $hash ? substr( 'store:' . $hash, 0, 40 ) : 'bigcommerce';
		}

		/**
		 * The saved connection.
		 *
		 * @return array
		 */
		public function saved() {
			return array_merge(
				array(
					'domain'      => '',
					'weight_unit' => '',
					'size_unit'   => '',
				),
				parent::saved()
			);
		}

		/**
		 * A store hash from what a merchant pastes ( the API path, or the hash ).
		 *
		 * @param string $value Value.
		 * @return string '' when it is not one.
		 */
		public static function clean_hash( $value ) {
			$value = trim( (string) $value );
			if ( preg_match( '#stores/([a-z0-9]+)#i', $value, $m ) ) {
				return strtolower( $m[1] );
			}
			if ( preg_match( '#store-([a-z0-9]+)\.mybigcommerce\.com#i', $value, $m ) ) {
				return strtolower( $m[1] );
			}
			return preg_match( '/^[a-z0-9]{4,20}$/i', $value ) ? strtolower( $value ) : '';
		}

		/**
		 * A connection the import may use.
		 *
		 * @return array|null
		 */
		public function connection() {
			$saved = $this->saved();
			return ( '' !== $saved['account'] && '' !== $saved['token'] && $this->key_live() ) ? $saved : null;
		}

		/**
		 * A request to the API.
		 *
		 * @param string     $path       Path after the store ( v3/catalog/products ).
		 * @param array      $query      Query.
		 * @param array|null $connection Connection ( null = the saved one ).
		 * @return mixed|WP_Error The answer ( an empty list for no content ).
		 */
		public function api( $path, $query = array(), $connection = null ) {
			$connection = ( null === $connection ) ? $this->connection() : $connection;
			if ( ! $connection ) {
				return new WP_Error( 'wp_easycart_bigcommerce_connect', __( 'Connect your BigCommerce store first.', 'wp-easycart' ) );
			}
			$url    = self::API . rawurlencode( (string) $connection['account'] ) . '/' . ltrim( $path, '/' ) . ( $query ? '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : '' );
			$answer = $this->http( 'GET', $url, array( 'X-Auth-Token' => (string) $connection['token'] ) );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$left       = wp_remote_retrieve_header( $answer['response'], 'x-rate-limit-requests-left' );
			$reset      = wp_remote_retrieve_header( $answer['response'], 'x-rate-limit-time-reset-ms' );
			$this->rate = array(
				'left'  => is_numeric( $left ) ? (int) $left : null,
				'reset' => is_numeric( $reset ) ? (int) $reset : 0,
			);
			$status     = $answer['status'];
			if ( 429 === $status ) {
				return new WP_Error( 'wp_easycart_bigcommerce_rate', __( 'BigCommerce asked for a short break. The import carries on in a moment.', 'wp-easycart' ), array( 'wait' => max( 1, (int) ceil( $this->rate['reset'] / 1000 ) ) ) );
			}
			if ( 204 === $status ) {
				return array();
			}
			if ( 401 === $status ) {
				return new WP_Error( 'wp_easycart_bigcommerce_auth', __( 'BigCommerce refused the access token. Check that you copied the whole token, and that the API account is still there.', 'wp-easycart' ), array( 'status' => 401 ) );
			}
			if ( 403 === $status ) {
				return new WP_Error( 'wp_easycart_bigcommerce_scope', __( 'Your BigCommerce API account doesn’t have permission to read this. Set Products, Customers, Orders and Information & settings to read-only, save, and connect again.', 'wp-easycart' ), array( 'status' => 403 ) );
			}
			if ( 404 === $status && 0 === strpos( $path, 'v2/store' ) ) {
				return new WP_Error( 'wp_easycart_bigcommerce_store', __( 'BigCommerce has no store at that API path. Copy the API path from the API account’s page again.', 'wp-easycart' ), array( 'status' => 404 ) );
			}
			if ( $status < 200 || $status >= 300 ) {
				/* translators: %d: HTTP status. */
				return new WP_Error( 'wp_easycart_bigcommerce_http', sprintf( __( 'BigCommerce did not answer ( %d ). Press Resume to try again.', 'wp-easycart' ), $status ), array( 'status' => $status ) );
			}
			return null === $answer['data'] ? array() : $answer['data'];
		}

		/**
		 * Seconds to wait before the next request, to keep inside the rate limit ( 0 = go on ).
		 *
		 * @return int
		 */
		private function paced() {
			if ( null === $this->rate['left'] || $this->rate['left'] > self::RATE_SPARE ) {
				return 0;
			}
			return max( 1, (int) ceil( $this->rate['reset'] / 1000 ) );
		}

		/**
		 * The list of a V3 answer.
		 *
		 * @param mixed $answer Answer.
		 * @return array
		 */
		private static function rows( $answer ) {
			if ( is_object( $answer ) && isset( $answer->data ) ) {
				return (array) $answer->data;
			}
			return is_array( $answer ) ? $answer : array();
		}

		/**
		 * The total of a V3 list.
		 *
		 * @param mixed $answer Answer.
		 * @return int
		 */
		private static function total( $answer ) {
			return is_object( $answer ) && isset( $answer->meta->pagination->total ) ? (int) $answer->meta->pagination->total : 0;
		}

		// ---- Connecting ----.

		/**
		 * The connect step.
		 *
		 * @param array $detect From detect().
		 * @return array|null
		 */
		public function connect_form( $detect ) {
			if ( ! empty( $detect['connected'] ) && empty( $detect['refused'] ) ) {
				return null;
			}
			$saved = $this->saved();
			$form  = array(
				'title'  => __( 'Connect your BigCommerce store', 'wp-easycart' ),
				'intro'  => __( 'WP EasyCart reads your store through BigCommerce’s API with a key you make. It only reads: nothing changes in BigCommerce.', 'wp-easycart' ),
				'site'   => null,
				'steps'  => array(
					__( 'In your BigCommerce control panel, open Settings › Store-level API accounts and press Create API account.', 'wp-easycart' ),
					__( 'Choose V2/V3 API token, name it WP EasyCart, and set these to read-only: Products, Customers, Orders, Information & settings. Leave the rest as None.', 'wp-easycart' ),
					__( 'Press Save, then copy the API path and the Access token.', 'wp-easycart' ),
				),
				'fields' => array(
					array(
						'key'         => 'path',
						'type'        => 'text',
						'label'       => __( 'API path', 'wp-easycart' ),
						'help'        => __( 'It looks like https://api.bigcommerce.com/stores/abc123/v3/', 'wp-easycart' ),
						'placeholder' => 'https://api.bigcommerce.com/stores/…/v3/',
						'value'       => '' !== (string) $saved['account'] ? self::API . $saved['account'] . '/v3/' : '',
					),
					array(
						'key'         => 'token',
						'type'        => 'secret',
						'label'       => __( 'Access token', 'wp-easycart' ),
						'help'        => __( 'Kept only for this import, and sent only to BigCommerce.', 'wp-easycart' ),
						'placeholder' => '',
						'value'       => '',
					),
				),
				'button' => __( 'Connect', 'wp-easycart' ),
				'note'   => __( 'BigCommerce’s tokens don’t expire: delete the API account in BigCommerce once the import is done.', 'wp-easycart' ),
				'help'   => array(
					'label' => __( 'How to make an API account', 'wp-easycart' ),
					'url'   => 'https://support.bigcommerce.com/s/article/Store-API-Accounts',
				),
			);
			if ( ! empty( $detect['refused'] ) && ! empty( $detect['status'] ) ) {
				$form['error'] = (string) $detect['status'];
			}
			return $form;
		}

		/**
		 * Connect: checked with BigCommerce first; the key is kept only for this import ( D5 ).
		 *
		 * @param array $values path, token.
		 * @return array|WP_Error message.
		 */
		public function connect( $values ) {
			$values = (array) $values;
			$hash   = self::clean_hash( isset( $values['path'] ) ? $values['path'] : '' );
			$token  = isset( $values['token'] ) ? preg_replace( '/\s+/', '', (string) $values['token'] ) : '';
			if ( '' === $hash ) {
				return new WP_Error( 'wp_easycart_bigcommerce_path', __( 'Paste the API path from your API account’s page.', 'wp-easycart' ), array( 'field' => 'path' ) );
			}
			if ( '' === $token || ! preg_match( '/^[A-Za-z0-9_\-]{10,200}$/', $token ) ) {
				return new WP_Error( 'wp_easycart_bigcommerce_token', __( 'Paste the access token from your API account’s page.', 'wp-easycart' ), array( 'field' => 'token' ) );
			}
			$connection = array_merge(
				$this->saved(),
				array(
					'account' => $hash,
					'token'   => $token,
				)
			);
			$store      = $this->api( 'v2/store', array(), $connection );
			if ( is_wp_error( $store ) ) {
				$data  = $store->get_error_data();
				$field = array(
					'wp_easycart_bigcommerce_auth'  => 'token',
					'wp_easycart_bigcommerce_scope' => 'token',
					'wp_easycart_bigcommerce_store' => 'path',
				);
				if ( isset( $field[ $store->get_error_code() ] ) ) {
					$store->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'field' => $field[ $store->get_error_code() ] ) ) );
				}
				return $store;
			}
			$check = $this->api( 'v3/catalog/products', array( 'limit' => 1 ), $connection );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
			$weights = array(
				'lbs'    => 'lb',
				'pounds' => 'lb',
				'kgs'    => 'kg',
				'ounces' => 'oz',
				'grams'  => 'g',
			);
			$weight  = isset( $store->weight_units ) ? strtolower( (string) $store->weight_units ) : '';
			$this->save_key(
				array_merge(
					$connection,
					array(
						'name'        => isset( $store->name ) ? (string) $store->name : '',
						'currency'    => isset( $store->currency ) ? strtoupper( (string) $store->currency ) : '',
						'domain'      => isset( $store->domain ) ? (string) $store->domain : '',
						'weight_unit' => isset( $weights[ $weight ] ) ? $weights[ $weight ] : 'lb',
						'size_unit'   => ( isset( $store->dimension_units ) && 0 === stripos( (string) $store->dimension_units, 'cent' ) ) ? 'cm' : 'in',
					)
				)
			);
			$this->detected = null;
			delete_transient( $this->counts_key() );
			/* translators: %s: store name. */
			return array( 'message' => sprintf( __( 'Connected to %s.', 'wp-easycart' ), isset( $store->name ) ? (string) $store->name : $hash ) );
		}

		/**
		 * Forget the key.
		 */
		public function drop_key() {
			delete_transient( $this->counts_key() );
			parent::drop_key();
			$this->detected = null;
		}

		/**
		 * The counts' transient.
		 *
		 * @return string
		 */
		private function counts_key() {
			return 'wpec_import_bigcommerce_counts_' . md5( (string) $this->saved()['account'] );
		}

		// ---- What is there ----.

		/**
		 * The products list's start screen: never a request to BigCommerce.
		 *
		 * @return array
		 */
		public function glance() {
			$connected = (bool) $this->connection();
			$counts    = $connected ? get_transient( $this->counts_key() ) : false;
			$name      = (string) $this->saved()['name'];
			return array(
				'state'  => $connected ? ( is_array( $counts ) ? 'found' : 'ready' ) : 'connect',
				/* translators: 1: store name, 2: number of products. */
				'status' => $connected ? ( is_array( $counts ) ? sprintf( __( 'Connected to %1$s · %2$s products', 'wp-easycart' ), $name, number_format_i18n( (int) $counts['products'] ) ) : sprintf( __( 'Connected to %s', 'wp-easycart' ), $name ) ) : __( 'Products, categories, customers and orders, with a key you make in BigCommerce', 'wp-easycart' ),
				'note'   => '',
				'count'  => is_array( $counts ) ? (int) $counts['products'] : null,
				'url'    => '',
				'action' => $connected ? '' : __( 'Connect BigCommerce', 'wp-easycart' ),
			);
		}

		/**
		 * The store's counts ( kept 10 minutes; -1 = the key may not read it ).
		 *
		 * @param bool $fresh Ask again.
		 * @return array|WP_Error
		 */
		private function counts( $fresh ) {
			$kept = $fresh ? false : get_transient( $this->counts_key() );
			if ( is_array( $kept ) ) {
				return $kept;
			}
			$counts = array();
			foreach ( array(
				'products'   => 'v3/catalog/products',
				'categories' => 'v3/catalog/categories',
				'brands'     => 'v3/catalog/brands',
				'customers'  => 'v3/customers',
			) as $key => $path ) {
				$answer = $this->api( $path, array( 'limit' => 1 ) );
				if ( is_wp_error( $answer ) && 'wp_easycart_bigcommerce_scope' !== $answer->get_error_code() ) {
					return $answer;
				}
				$counts[ $key ] = is_wp_error( $answer ) ? -1 : self::total( $answer );
			}
			$orders           = $this->api( 'v2/orders/count' );
			$counts['orders'] = is_wp_error( $orders ) ? -1 : ( isset( $orders->count ) ? (int) $orders->count : 0 );
			set_transient( $this->counts_key(), $counts, 10 * MINUTE_IN_SECONDS );
			return $counts;
		}

		/**
		 * What the store has.
		 *
		 * @param bool $fresh Ask again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$saved = $this->saved();
			if ( ! $this->connection() ) {
				$this->detected = array(
					'available' => false,
					'connected' => false,
					'status'    => __( 'Connect your BigCommerce store to see what can come across.', 'wp-easycart' ),
					'counts'    => array(),
					'checks'    => array(),
				);
				return $this->detected;
			}
			$counts = $this->counts( $fresh );
			if ( is_wp_error( $counts ) ) {
				$this->detected = array(
					'available'  => false,
					'connected'  => true,
					'disconnect' => true,
					'refused'    => true,
					'status'     => $counts->get_error_message(),
					'counts'     => array(),
					'checks'     => array(),
				);
				return $this->detected;
			}
			$checks  = array();
			$missing = array();
			if ( $counts['customers'] < 0 ) {
				$missing[] = __( 'Customers', 'wp-easycart' );
			}
			if ( $counts['orders'] < 0 ) {
				$missing[] = __( 'Orders', 'wp-easycart' );
			}
			if ( $missing ) {
				/* translators: %s: permission names. */
				$checks[] = array( 'warn', __( 'Missing permissions', 'wp-easycart' ), sprintf( __( 'Your API account can’t read %s. Set them to read-only in BigCommerce, then connect again.', 'wp-easycart' ), implode( ', ', $missing ) ) );
			}
			$ec_currency = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( '' !== $saved['currency'] && $saved['currency'] !== $ec_currency ) {
				/* translators: 1: BigCommerce's currency code, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'BigCommerce prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $saved['currency'], $ec_currency ) );
			} elseif ( '' !== $saved['currency'] ) {
				/* translators: %s: currency code. */
				$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $saved['currency'] ) );
			}
			if ( $counts['customers'] > 0 ) {
				$checks[] = array( 'info', __( 'Newsletter sign-ups', 'wp-easycart' ), __( 'BigCommerce keeps newsletter subscribers apart from customers, so nobody is signed up here. Export them from Customers › Subscribers and add them in Marketing › Subscribers.', 'wp-easycart' ) );
			}
			$checks[]       = array( 'info', __( 'Digital files', 'wp-easycart' ), __( 'BigCommerce doesn’t share digital products’ files through its API: the report names each one, to upload its file in WP EasyCart.', 'wp-easycart' ) );
			$this->detected = array(
				'available'  => $counts['products'] > 0 || $counts['customers'] > 0 || $counts['orders'] > 0,
				'connected'  => true,
				'disconnect' => true,
				/* translators: 1: store name, 2: store address. */
				'status'     => sprintf( __( 'Connected to %1$s ( %2$s )', 'wp-easycart' ), $saved['name'], '' !== $saved['domain'] ? $saved['domain'] : $saved['account'] ),
				'counts'     => $counts,
				'checks'     => $checks,
			);
			return $this->detected;
		}

		/**
		 * What can come across.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function entities( $detect ) {
			$c     = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n     = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			$ready = wp_easycart_import_history::ready();
			return array(
				'products'  => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: 1: number of categories, 2: number of brands. */
					'desc'      => sprintf( __( 'With their variants, options, stock, pictures and custom fields, %1$s categories and %2$s brands', 'wp-easycart' ), number_format_i18n( max( 0, $n( 'categories' ) ) ), number_format_i18n( max( 0, $n( 'brands' ) ) ) ),
					'count'     => max( 0, $n( 'products' ) ),
					'available' => $n( 'products' ) > 0,
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Accounts with their addresses. Passwords never come across: the report emails each customer a link to choose one.', 'wp-easycart' ),
					'count'     => max( 0, $n( 'customers' ) ),
					'available' => $ready && $n( 'customers' ) > 0,
					'default'   => true,
					'note'      => $n( 'customers' ) < 0 ? __( 'Needs Customers: read-only', 'wp-easycart' ) : '',
				),
				'orders'    => array(
					'label'     => __( 'Past orders', 'wp-easycart' ),
					'desc'      => __( 'Every order with its refunds and tracking, kept as it was. No emails go out and no stock is taken.', 'wp-easycart' ),
					'count'     => max( 0, $n( 'orders' ) ),
					'available' => $ready && $n( 'orders' ) > 0,
					'default'   => true,
					'note'      => $n( 'orders' ) < 0 ? __( 'Needs Orders: read-only', 'wp-easycart' ) : '',
				),
			);
		}

		/**
		 * The choices.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function fields( $detect ) {
			return $this->hosted_fields( (string) $this->saved()['domain'] );
		}

		/**
		 * The phases.
		 *
		 * @param array $settings Settings.
		 * @param bool  $trial    Trial.
		 * @return string[]
		 */
		public function phases( $settings, $trial ) {
			$phases = array();
			if ( $this->wants( $settings, 'products' ) ) {
				$phases = array( 'categories', 'brands', 'products' );
			}
			foreach ( array( 'customers', 'orders' ) as $entity ) {
				if ( $this->wants( $settings, $entity ) ) {
					$phases[] = $entity;
				}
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
				'customers'  => __( 'Customers', 'wp-easycart' ),
				'orders'     => __( 'Past orders', 'wp-easycart' ),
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
			$c = $this->detect()['counts'];
			$n = isset( $c[ $phase ] ) ? max( 0, (int) $c[ $phase ] ) : 0;
			return ( $trial && in_array( $phase, array( 'products', 'customers', 'orders' ), true ) ) ? min( wp_easycart_import::TRIAL, $n ) : $n;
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
			if ( 'categories' === $phase ) {
				return $this->run_categories( $cursor, $job, $deadline );
			}
			if ( 'brands' === $phase ) {
				return $this->run_brands( $cursor, $job, $deadline );
			}
			if ( in_array( $phase, array( 'products', 'customers', 'orders' ), true ) ) {
				return $this->run_pages( $phase, $cursor, $job, $deadline );
			}
			return array(
				'cursor' => null,
				'done'   => true,
				'count'  => 0,
			);
		}

		/**
		 * Every phase is done.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			unset( $job['state']['bc_categories'], $job['state']['bc_brands'] );
			$this->finish_hosted( $job, array() ); /* BigCommerce's addresses sit at the root: each is matched whole */
		}

		/**
		 * The report's next steps: delete the API account ( its token never expires ).
		 *
		 * @param array $job Job.
		 * @return array
		 */
		public function next_steps( $job ) {
			$hash = (string) $this->saved()['account'];
			return array(
				$this->key_step(
					__( 'Delete the API account in BigCommerce', 'wp-easycart' ),
					__( 'Its token never expires. Once you are done importing, delete it in Settings › Store-level API accounts.', 'wp-easycart' ),
					'' !== $hash ? 'https://store-' . rawurlencode( $hash ) . '.mybigcommerce.com/manage/settings/api-accounts' : '',
					__( 'Open API accounts', 'wp-easycart' )
				),
			);
		}

		// ---- Categories and brands ----.

		/**
		 * An address path as the map keeps it ( /shop-all/ → shop-all ).
		 *
		 * @param mixed $custom_url custom_url object, or a path.
		 * @return string
		 */
		private static function path_of( $custom_url ) {
			$url = is_object( $custom_url ) ? ( isset( $custom_url->url ) ? (string) $custom_url->url : '' ) : (string) $custom_url;
			$url = (string) wp_parse_url( $url, PHP_URL_PATH );
			return strtolower( rawurldecode( trim( $url, '/' ) ) );
		}

		/**
		 * The categories phase: every page read first, then written parents first.
		 *
		 * @param mixed $cursor   page | i.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_categories( $cursor, &$job, $deadline ) {
			$cursor = is_array( $cursor ) ? $cursor : array( 'page' => 1 );
			if ( isset( $cursor['page'] ) ) {
				$list = isset( $job['state']['bc_categories'] ) ? (array) $job['state']['bc_categories'] : array();
				while ( true ) {
					$answer = $this->api(
						'v3/catalog/categories',
						array(
							'limit' => 250,
							'page'  => (int) $cursor['page'],
						)
					);
					if ( is_wp_error( $answer ) ) {
						$job['state']['bc_categories'] = $list;
						return $this->failed_slice( $answer, $cursor );
					}
					foreach ( self::rows( $answer ) as $c ) {
						$list[] = array(
							'id'     => (string) $c->id,
							'parent' => isset( $c->parent_id ) ? (string) $c->parent_id : '0',
							'name'   => isset( $c->name ) ? (string) $c->name : '',
							'desc'   => isset( $c->description ) ? (string) $c->description : '',
							'image'  => isset( $c->image_url ) ? (string) $c->image_url : '',
							'active' => ! isset( $c->is_visible ) || ! empty( $c->is_visible ),
							'path'   => self::path_of( isset( $c->custom_url ) ? $c->custom_url : '' ),
						);
					}
					$pages = is_object( $answer ) && isset( $answer->meta->pagination->total_pages ) ? (int) $answer->meta->pagination->total_pages : 1;
					if ( (int) $cursor['page'] >= $pages ) {
						break;
					}
					++$cursor['page'];
					if ( ! $this->time_left( $deadline ) || $this->paced() ) {
						$job['state']['bc_categories'] = $list;
						return array(
							'cursor' => $cursor,
							'done'   => false,
							'count'  => 0,
							'wait'   => $this->paced(),
						);
					}
				}
				$job['state']['bc_categories'] = self::parents_first( $list );
				$cursor                        = array( 'i' => 0 );
			}
			$list  = isset( $job['state']['bc_categories'] ) ? (array) $job['state']['bc_categories'] : array();
			$count = 0;
			$total = count( $list );
			for ( $i = (int) $cursor['i']; $i < $total; $i++ ) {
				if ( $count > 0 && ! $this->time_left( $deadline ) ) {
					return array(
						'cursor' => array( 'i' => $i ),
						'done'   => false,
						'count'  => $count,
					);
				}
				$c = $list[ $i ];
				$this->import_category(
					$job,
					$c['id'],
					array(
						'name'        => $c['name'],
						'parent'      => '0' !== $c['parent'] ? $c['parent'] : '',
						'description' => $c['desc'],
						'image'       => $c['image'],
						'active'      => $c['active'],
						'path'        => '' !== $c['path'] ? $c['path'] : null,
					)
				);
				++$count;
			}
			unset( $job['state']['bc_categories'] );
			return array(
				'cursor' => null,
				'done'   => true,
				'count'  => $count,
			);
		}

		/**
		 * Categories with every parent before its children.
		 *
		 * @param array $categories Categories.
		 * @return array
		 */
		public static function parents_first( $categories ) {
			$by_id = array();
			foreach ( $categories as $c ) {
				$by_id[ $c['id'] ] = $c;
			}
			$out  = array();
			$seen = array();
			$add  = function ( $id, $depth ) use ( &$add, &$out, &$seen, $by_id ) {
				if ( isset( $seen[ $id ] ) || ! isset( $by_id[ $id ] ) || $depth > 50 ) {
					return;
				}
				$parent = $by_id[ $id ]['parent'];
				if ( '0' !== $parent && isset( $by_id[ $parent ] ) ) {
					$add( $parent, $depth + 1 );
				}
				if ( ! isset( $seen[ $id ] ) ) {
					$seen[ $id ] = true;
					$out[]       = $by_id[ $id ];
				}
			};
			foreach ( $categories as $c ) {
				$add( $c['id'], 0 );
			}
			return $out;
		}

		/**
		 * The brands phase: each brand a manufacturer, kept by BigCommerce's id for the products.
		 *
		 * @param mixed $cursor   page.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_brands( $cursor, &$job, $deadline ) {
			$page  = is_array( $cursor ) && ! empty( $cursor['page'] ) ? (int) $cursor['page'] : 1;
			$count = 0;
			while ( true ) {
				$answer = $this->api(
					'v3/catalog/brands',
					array(
						'limit' => 250,
						'page'  => $page,
					)
				);
				if ( is_wp_error( $answer ) ) {
					return $this->failed_slice( $answer, array( 'page' => $page ), $count );
				}
				foreach ( self::rows( $answer ) as $b ) {
					if ( isset( $b->name ) && '' !== trim( (string) $b->name ) ) {
						$job['state']['bc_brands'][ (string) $b->id ] = $this->brand( (string) $b->name, $job );
						++$count;
					}
				}
				$pages = is_object( $answer ) && isset( $answer->meta->pagination->total_pages ) ? (int) $answer->meta->pagination->total_pages : 1;
				if ( $page >= $pages ) {
					return array(
						'cursor' => null,
						'done'   => true,
						'count'  => $count,
					);
				}
				++$page;
				if ( ! $this->time_left( $deadline ) || $this->paced() ) {
					return array(
						'cursor' => array( 'page' => $page ),
						'done'   => false,
						'count'  => $count,
						'wait'   => $this->paced(),
					);
				}
			}
		}

		// ---- Products, customers, orders: page by page ----.

		/**
		 * A paged phase: a page is read again where a slice stopped inside it.
		 *
		 * @param string $phase    products | customers | orders.
		 * @param mixed  $cursor   page, i.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		private function run_pages( $phase, $cursor, &$job, $deadline ) {
			$cursor = is_array( $cursor ) ? $cursor : array();
			$page   = ! empty( $cursor['page'] ) ? (int) $cursor['page'] : 1;
			$skip   = ! empty( $cursor['i'] ) ? (int) $cursor['i'] : 0;
			$entity = array(
				'products'  => 'product',
				'customers' => 'customer',
				'orders'    => 'order',
			)[ $phase ];
			$count  = 0;
			$users  = array();
			while ( true ) {
				if ( 'products' === $phase ) {
					$answer = $this->api(
						'v3/catalog/products',
						array(
							'include' => 'variants,images,custom_fields,options,modifiers',
							'limit'   => self::PRODUCTS_PAGE,
							'page'    => $page,
							'sort'    => 'id',
						)
					);
				} elseif ( 'customers' === $phase ) {
					$answer = $this->api(
						'v3/customers',
						array(
							'include' => 'addresses',
							'limit'   => self::PAGE,
							'page'    => $page,
							'sort'    => 'date_created:asc',
						)
					);
				} else {
					$answer = $this->api(
						'v2/orders',
						array(
							'limit' => self::PAGE,
							'page'  => $page,
							'sort'  => 'id:asc',
						)
					);
				}
				if ( is_wp_error( $answer ) ) {
					$this->users_changed( $users );
					return $this->failed_slice(
						$answer,
						array(
							'page' => $page,
							'i'    => $skip,
						),
						$count
					);
				}
				$rows  = self::rows( $answer );
				$total = count( $rows );
				for ( $i = $skip; $i < $total; $i++ ) {
					$room = $this->trial_room( $job, $entity );
					if ( null !== $room && $room <= 0 ) {
						$this->users_changed( $users );
						return array(
							'cursor' => null,
							'done'   => true,
							'count'  => $count,
						);
					}
					$wait = $this->paced();
					if ( $count > 0 && ( $wait || ! $this->time_left( $deadline ) ) ) {
						$this->users_changed( $users );
						return array(
							'cursor' => array(
								'page' => $page,
								'i'    => $i,
							),
							'done'   => false,
							'count'  => $count,
							'wait'   => $wait,
						);
					}
					if ( 'products' === $phase ) {
						$this->import_product( $rows[ $i ], $job );
					} elseif ( 'customers' === $phase ) {
						$this->bc_customer( $rows[ $i ], $job );
					} else {
						$user = $this->bc_order( $rows[ $i ], $job );
						if ( is_wp_error( $user ) ) {
							$this->users_changed( $users );
							return $this->failed_slice(
								$user,
								array(
									'page' => $page,
									'i'    => $i,
								),
								$count
							);
						}
						if ( $user ) {
							$users[] = $user;
						}
					}
					++$count;
				}
				$skip = 0;
				$last = ( 'orders' === $phase ) ? count( $rows ) < self::PAGE : ( ! is_object( $answer ) || ! isset( $answer->meta->pagination->total_pages ) || $page >= (int) $answer->meta->pagination->total_pages );
				if ( $last || ! $rows ) {
					$this->users_changed( $users );
					return array(
						'cursor' => null,
						'done'   => true,
						'count'  => $count,
					);
				}
				++$page;
				$wait = $this->paced();
				if ( $wait || ! $this->time_left( $deadline ) ) {
					$this->users_changed( $users );
					return array(
						'cursor' => array( 'page' => $page ),
						'done'   => false,
						'count'  => $count,
						'wait'   => $wait,
					);
				}
			}
		}

		/**
		 * Accounts whose totals changed in a slice.
		 *
		 * @param int[] $users Accounts.
		 */
		private function users_changed( $users ) {
			if ( $users ) {
				wp_easycart_import_history::customers_changed( $users );
			}
		}

		// ---- Products ----.

		/**
		 * The price a shopper pays ( calculated_price: a sale price taken in ).
		 *
		 * @param object $row Product or variant.
		 * @return float|null
		 */
		private static function paid_price( $row ) {
			if ( isset( $row->calculated_price ) && is_numeric( $row->calculated_price ) ) {
				return (float) $row->calculated_price;
			}
			if ( isset( $row->sale_price ) && (float) $row->sale_price > 0 ) {
				return (float) $row->sale_price;
			}
			return isset( $row->price ) && is_numeric( $row->price ) ? (float) $row->price : null;
		}

		/**
		 * One product with its variants, options, modifiers, pictures and custom fields.
		 *
		 * @param object $p   Product.
		 * @param array  $job Job.
		 */
		private function import_product( $p, &$job ) {
			$id       = (string) $p->id;
			$label    = isset( $p->name ) ? wp_specialchars_decode( (string) $p->name, ENT_QUOTES ) : '';
			$path     = self::path_of( isset( $p->custom_url ) ? $p->custom_url : '' );
			$settings = $job['settings'];
			$saved    = $this->saved();
			$notes    = array();
			$visible  = ! isset( $p->is_visible ) || ! empty( $p->is_visible );
			if ( ! $visible && 'skip' === $this->field( $settings, 'drafts', 'inactive' ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'Hidden in BigCommerce: left out.', 'wp-easycart' ),
					)
				);
				return;
			}
			$options       = array();
			$product_lists = array();
			foreach ( isset( $p->options ) ? (array) $p->options : array() as $option ) {
				if ( isset( $option->type ) && false !== strpos( (string) $option->type, 'product_list' ) ) {
					$product_lists[] = isset( $option->display_name ) ? (string) $option->display_name : '';
					continue;
				}
				$options[] = $option;
			}
			$variants = isset( $p->variants ) ? (array) $p->variants : array();
			$single   = ! $options;
			$sku      = isset( $p->sku ) ? trim( (string) $p->sku ) : '';
			$existing = $this->existing_product( $id, $sku, $job, $notes );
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
				$this->record( $job, 'product', $id, 'failed', array( 'message' => __( 'A product without a name: left out.', 'wp-easycart' ) ) );
				return;
			}
			$price    = (float) self::paid_price( $p );
			$regular  = isset( $p->price ) ? (float) $p->price : $price;
			$retail   = isset( $p->retail_price ) ? (float) $p->retail_price : 0.0;
			$list     = $regular > $price + 0.004 ? $regular : ( $retail > $price + 0.004 ? $retail : 0 );
			$tracking = isset( $p->inventory_tracking ) ? (string) $p->inventory_tracking : 'none';
			$digital  = isset( $p->type ) && 'digital' === (string) $p->type;
			$brand_id = isset( $p->brand_id ) ? (string) $p->brand_id : '0';
			$data     = array(
				'title'               => $label,
				'description'         => isset( $p->description ) ? (string) $p->description : '',
				'model_number'        => '' !== $sku ? $sku : ( '' !== $path ? substr( sanitize_title( basename( $path ) ), 0, 50 ) : 'bc-' . $id ),
				'price'               => $price,
				'list_price'          => $list,
				'is_shippable'        => ! $digital,
				'activate_in_store'   => $visible && ( ! isset( $p->availability ) || 'disabled' !== (string) $p->availability ),
				'show_stock_quantity' => 'product' === $tracking,
				'stock_quantity'      => 'product' === $tracking ? max( 0, (int) $p->inventory_level ) : 0,
				'manufacturer_id'     => ( '0' !== $brand_id && ! empty( $job['state']['bc_brands'][ $brand_id ] ) ) ? (int) $job['state']['bc_brands'][ $brand_id ] : $this->default_manufacturer( $job ),
				'extra'               => array( 'use_customer_reviews' => 1 ),
			);
			if ( ! $visible ) {
				$notes['status'] = __( 'Hidden in BigCommerce: switched off here.', 'wp-easycart' );
			} elseif ( ! $data['activate_in_store'] ) {
				$notes['status'] = __( 'Not for sale in BigCommerce: switched off here.', 'wp-easycart' );
			}
			if ( isset( $p->availability ) && 'preorder' === (string) $p->availability ) {
				$notes['preorder'] = __( 'A pre-order in BigCommerce: set up its pre-order date in WP EasyCart.', 'wp-easycart' );
			}
			if ( isset( $p->cost_price ) && (float) $p->cost_price > 0 ) {
				$data['product_cost'] = (float) $p->cost_price;
			}
			$weight = $this->weight_in_store( isset( $p->weight ) ? $p->weight : null, (string) $saved['weight_unit'] );
			if ( null !== $weight ) {
				$data['weight'] = $weight;
			}
			foreach ( array(
				'depth'  => 'length',
				'width'  => 'width',
				'height' => 'height',
			) as $from => $key ) {
				$size = $this->size_in_store( isset( $p->$from ) ? $p->$from : null, (string) $saved['size_unit'] );
				if ( null !== $size ) {
					$data[ $key ] = $size;
				}
			}
			if ( '' !== $path ) {
				$data['post_slug'] = sanitize_title( basename( $path ) );
			}
			if ( isset( $p->meta_description ) && '' !== trim( (string) $p->meta_description ) ) {
				$data['seo_description'] = wp_strip_all_tags( (string) $p->meta_description );
			}
			foreach ( array(
				'order_quantity_minimum' => 'min_purchase_quantity',
				'order_quantity_maximum' => 'max_purchase_quantity',
			) as $from => $column ) {
				if ( isset( $p->$from ) && (int) $p->$from > 0 ) {
					$data['extra'][ $column ] = (int) $p->$from;
				}
			}
			$specs = array();
			foreach ( isset( $p->custom_fields ) ? (array) $p->custom_fields : array() as $field ) {
				if ( isset( $field->name, $field->value ) && '' !== trim( (string) $field->value ) ) {
					$specs[] = '<strong>' . esc_html( (string) $field->name ) . ':</strong> ' . esc_html( (string) $field->value );
				}
			}
			if ( $specs ) {
				$data['extra']['specifications']     = implode( '<br />', $specs );
				$data['extra']['use_specifications'] = 1;
			}
			if ( $digital ) {
				$notes['download'] = __( 'A digital product: BigCommerce doesn’t share its file through the API. Add the file in the product’s Download settings.', 'wp-easycart' );
			}
			if ( $product_lists ) {
				/* translators: %s: option names. */
				$notes['product_list'] = sprintf( __( 'Options that pick another product ( %s ) were left out.', 'wp-easycart' ), implode( ', ', array_filter( $product_lists ) ) );
			}
			if ( $existing ) {
				$data['product_id'] = $existing;
				unset( $data['post_slug'] );
			}
			$product_id = $this->write_product( $data, $sku, $notes );
			if ( is_wp_error( $product_id ) ) {
				$this->record_product( $job, $id, $label, $product_id, $existing, $notes, $path );
				return;
			}
			$product_id = (int) $product_id;
			if ( ! $single ) {
				$this->product_variations( $product_id, $options, $variants, $price, $tracking, $notes );
			}
			$this->product_modifiers( $product_id, isset( $p->modifiers ) ? (array) $p->modifiers : array(), $price, (bool) $existing, $notes );
			$images = isset( $p->images ) ? (array) $p->images : array();
			usort(
				$images,
				function ( $a, $b ) {
					$main = (int) ! empty( $b->is_thumbnail ) - (int) ! empty( $a->is_thumbnail );
					return 0 !== $main ? $main : (int) ( isset( $a->sort_order ) ? $a->sort_order : 0 ) - (int) ( isset( $b->sort_order ) ? $b->sort_order : 0 );
				}
			);
			$pictures = array();
			foreach ( $images as $image ) {
				$url = isset( $image->url_zoom ) && '' !== (string) $image->url_zoom ? (string) $image->url_zoom : ( isset( $image->url_standard ) ? (string) $image->url_standard : '' );
				if ( '' !== $url ) {
					$pictures[] = array(
						'url' => $url,
						'alt' => isset( $image->description ) ? (string) $image->description : '',
					);
				}
			}
			$this->save_images( $product_id, $pictures, $label, $notes );
			$this->save_categories( $product_id, isset( $p->categories ) ? array_map( 'strval', (array) $p->categories ) : array(), (bool) $existing, $job );
			$gtin = isset( $p->gtin ) && '' !== (string) $p->gtin ? (string) $p->gtin : ( isset( $p->upc ) ? (string) $p->upc : '' );
			$this->save_gtin( $product_id, $gtin );
			$this->record_product( $job, $id, $label, $product_id, $existing, $notes, $path, isset( $p->date_modified ) ? (string) $p->date_modified : '' );
		}

		/**
		 * A product's options as variation sets, its variants as variations.
		 *
		 * @param int    $product_id Product.
		 * @param array  $options    Options.
		 * @param array  $variants   Variants.
		 * @param float  $price      The product's price.
		 * @param string $tracking   none | product | variant.
		 * @param array  $notes      Notes.
		 */
		private function product_variations( $product_id, $options, $variants, $price, $tracking, &$notes ) {
			$saved = $this->saved();
			$sets  = array();
			$names = array();
			foreach ( $options as $option ) {
				$items  = array();
				$swatch = isset( $option->type ) && 'swatch' === (string) $option->type;
				foreach ( isset( $option->option_values ) ? (array) $option->option_values : array() as $value ) {
					$item = array( 'name' => (string) $value->label );
					if ( $swatch && isset( $value->value_data->colors[0] ) && preg_match( '/^#?[0-9a-f]{6}$/i', (string) $value->value_data->colors[0] ) ) {
						$item['swatch'] = '#' . ltrim( strtolower( (string) $value->value_data->colors[0] ), '#' );
					}
					$items[] = $item;
				}
				$name                          = isset( $option->display_name ) ? (string) $option->display_name : '';
				$names[ (string) $option->id ] = $name;
				$sets[]                        = array(
					'name'  => $name,
					'type'  => $swatch ? 'basic-swatch' : 'basic-combo',
					'items' => $items,
				);
			}
			$rows = array();
			foreach ( $variants as $variant ) {
				$choices = array();
				foreach ( isset( $variant->option_values ) ? (array) $variant->option_values : array() as $value ) {
					$set = isset( $names[ (string) $value->option_id ] ) ? $names[ (string) $value->option_id ] : ( isset( $value->option_display_name ) ? (string) $value->option_display_name : '' );
					if ( '' !== $set ) {
						$choices[ $set ] = (string) $value->label;
					}
				}
				if ( ! $choices ) {
					continue; /* the base variant of a product with options */
				}
				$row  = array(
					'choices'  => $choices,
					'sku'      => isset( $variant->sku ) ? (string) $variant->sku : '',
					'enabled'  => empty( $variant->purchasing_disabled ),
					'tracking' => 'variant' === $tracking,
					'quantity' => 'variant' === $tracking ? max( 0, (int) $variant->inventory_level ) : 0,
					'weight'   => isset( $variant->weight ) && null !== $variant->weight ? $this->weight_in_store( $variant->weight, (string) $saved['weight_unit'] ) : null,
					'image'    => isset( $variant->image_url ) ? esc_url_raw( (string) $variant->image_url ) : '',
				);
				$paid = self::paid_price( $variant );
				if ( null !== $paid && abs( $paid - $price ) >= 0.005 ) {
					$row['price'] = $paid;
				}
				if ( isset( $variant->cost_price ) && (float) $variant->cost_price > 0 ) {
					$row['cost'] = (float) $variant->cost_price;
				}
				$rows[] = $row;
			}
			$this->save_variation_sets( $product_id, $sets, $rows, $notes );
		}

		/**
		 * Modifiers as the product's own modifiers and questions ( D14 ).
		 *
		 * @param int   $product_id Product.
		 * @param array $modifiers  BigCommerce's modifiers.
		 * @param float $price      The product's price ( for percentage adjusters ).
		 * @param bool  $existing   An update.
		 * @param array $notes      Notes.
		 */
		private function product_modifiers( $product_id, $modifiers, $price, $existing, &$notes ) {
			$kinds = array(
				'checkbox'          => 'checkbox',
				'dropdown'          => 'combo',
				'radio_buttons'     => 'radio',
				'rectangles'        => 'radio',
				'swatch'            => 'radio',
				'text'              => 'text',
				'numbers_only_text' => 'text',
				'multi_line_text'   => 'textarea',
				'date'              => 'date',
				'file'              => 'file',
			);
			$list  = array();
			$pct   = false;
			foreach ( $modifiers as $modifier ) {
				$type = isset( $modifier->type ) ? (string) $modifier->type : '';
				$name = isset( $modifier->display_name ) ? (string) $modifier->display_name : '';
				if ( ! isset( $kinds[ $type ] ) ) {
					/* translators: %s: option name. */
					$notes[ 'modifier-' . md5( $name ) ] = sprintf( __( 'The option %s is a kind WP EasyCart doesn’t have: left out.', 'wp-easycart' ), $name );
					continue;
				}
				$items = array();
				foreach ( isset( $modifier->option_values ) ? (array) $modifier->option_values : array() as $value ) {
					$add = 0.0;
					if ( isset( $value->adjusters->price->adjuster_value ) && is_numeric( $value->adjusters->price->adjuster_value ) ) {
						$add = (float) $value->adjusters->price->adjuster_value;
						if ( isset( $value->adjusters->price->adjuster ) && 'percentage' === (string) $value->adjusters->price->adjuster ) {
							$add = round( $price * $add / 100, 2 );
							$pct = true;
						}
					}
					$items[] = array(
						'name'  => 'checkbox' === $type ? $name : (string) $value->label,
						'price' => $add,
					);
					if ( 'checkbox' === $type ) {
						break; /* the box's one ticked value */
					}
				}
				$list[] = array(
					'kind'     => $kinds[ $type ],
					'name'     => $name,
					'required' => ! empty( $modifier->required ),
					'items'    => $items,
				);
			}
			if ( $pct ) {
				$notes['percent'] = __( 'An option that added a percentage now adds that share of today’s price.', 'wp-easycart' );
			}
			if ( $list || $existing ) {
				$this->save_modifiers( $product_id, $list, $existing, $notes );
			}
		}

		// ---- Customers ----.

		/**
		 * A V2 or V3 address as the history writer takes it.
		 *
		 * @param object|null $a Address.
		 * @return array
		 */
		private static function address( $a ) {
			if ( ! is_object( $a ) ) {
				return array();
			}
			$get = function ( $keys ) use ( $a ) {
				foreach ( (array) $keys as $key ) {
					if ( isset( $a->$key ) && '' !== (string) $a->$key ) {
						return (string) $a->$key;
					}
				}
				return '';
			};
			return array(
				'first_name'     => $get( 'first_name' ),
				'last_name'      => $get( 'last_name' ),
				'company_name'   => $get( 'company' ),
				'address_line_1' => $get( array( 'address1', 'street_1' ) ),
				'address_line_2' => $get( array( 'address2', 'street_2' ) ),
				'city'           => $get( 'city' ),
				'state'          => $get( array( 'state_or_province', 'state' ) ),
				'zip'            => $get( array( 'postal_code', 'zip' ) ),
				'country'        => $get( array( 'country_code', 'country_iso2' ) ),
				'phone'          => $get( 'phone' ),
			);
		}

		/**
		 * One customer.
		 *
		 * @param object $c   Customer.
		 * @param array  $job Job.
		 */
		private function bc_customer( $c, &$job ) {
			$first     = isset( $c->first_name ) ? (string) $c->first_name : '';
			$last      = isset( $c->last_name ) ? (string) $c->last_name : '';
			$email     = isset( $c->email ) ? (string) $c->email : '';
			$addresses = isset( $c->addresses ) ? array_values( (array) $c->addresses ) : array();
			$billing   = $addresses ? self::address( $addresses[0] ) : array();
			if ( ! $addresses ) {
				$billing = array(
					'first_name'   => $first,
					'last_name'    => $last,
					'company_name' => isset( $c->company ) ? (string) $c->company : '',
					'phone'        => isset( $c->phone ) ? (string) $c->phone : '',
				);
			}
			$this->import_customer(
				$job,
				(string) $c->id,
				trim( trim( $first . ' ' . $last ) . ' · ' . $email, ' ·' ),
				array(
					'email'      => $email,
					'first_name' => $first,
					'last_name'  => $last,
					'billing'    => $billing,
					'shipping'   => isset( $addresses[1] ) ? self::address( $addresses[1] ) : array(),
					'subscribed' => false,
					'registered' => isset( $c->date_created ) ? (int) strtotime( (string) $c->date_created ) : 0,
					'notes'      => isset( $c->notes ) ? (string) $c->notes : '',
				)
			);
		}

		// ---- Orders ----.

		/**
		 * What an order's status means here ( null = leave it out ).
		 *
		 * @param int $status_id BigCommerce's status.
		 * @return string|null
		 */
		public static function order_kind( $status_id ) {
			$status_id = (int) $status_id;
			if ( in_array( $status_id, array( 2, 10 ), true ) ) {
				return 'fulfilled';
			}
			if ( in_array( $status_id, array( 3, 4, 8, 9, 11, 13, 14 ), true ) ) {
				return 'paid';
			}
			if ( 5 === $status_id ) {
				return 'cancelled';
			}
			if ( 6 === $status_id ) {
				return 'failed';
			}
			if ( in_array( $status_id, array( 1, 7, 12 ), true ) ) {
				return 'unpaid';
			}
			return null; /* 0: an incomplete checkout */
		}

		/**
		 * One order with its products, shipping address, shipments and refunds.
		 *
		 * @param object $o   Order.
		 * @param array  $job Job.
		 * @return int|WP_Error The account it belongs to, or why the order's parts could not be read.
		 */
		private function bc_order( $o, &$job ) {
			$id    = (string) $o->id;
			$kind  = self::order_kind( isset( $o->status_id ) ? $o->status_id : 0 );
			$email = isset( $o->billing_address->email ) ? (string) $o->billing_address->email : '';
			$name  = isset( $o->billing_address ) ? trim( ( isset( $o->billing_address->first_name ) ? $o->billing_address->first_name : '' ) . ' ' . ( isset( $o->billing_address->last_name ) ? $o->billing_address->last_name : '' ) ) : '';
			/* translators: 1: order number, 2: customer name or email, 3: total. */
			$label = sprintf( __( 'Order %1$s · %2$s · %3$s', 'wp-easycart' ), '#' . $id, '' !== $name ? $name : $email, number_format_i18n( isset( $o->total_inc_tax ) ? (float) $o->total_inc_tax : 0, 2 ) );
			if ( null === $kind ) {
				$this->record(
					$job,
					'order',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'An incomplete checkout: left out.', 'wp-easycart' ),
					)
				);
				return 0;
			}
			if ( wp_easycart_import::map_target( $this->id(), $job['site'], 'order', $id ) ) {
				$this->record( $job, 'order', $id, 'skipped', array( 'label' => $label ) );
				return 0;
			}
			$products = $this->api( 'v2/orders/' . rawurlencode( $id ) . '/products', array( 'limit' => 250 ) );
			if ( is_wp_error( $products ) ) {
				return $products;
			}
			$ship_to = $this->api( 'v2/orders/' . rawurlencode( $id ) . '/shipping_addresses' );
			if ( is_wp_error( $ship_to ) ) {
				return $ship_to;
			}
			$ship_to  = is_array( $ship_to ) && $ship_to ? $ship_to[0] : null;
			$tracking = array();
			if ( ! empty( $o->date_shipped ) ) {
				$shipments = $this->api( 'v2/orders/' . rawurlencode( $id ) . '/shipments' );
				foreach ( is_array( $shipments ) ? $shipments : array() as $shipment ) {
					if ( ! empty( $shipment->tracking_number ) ) {
						$tracking = array(
							'number'  => (string) $shipment->tracking_number,
							'company' => ! empty( $shipment->tracking_carrier ) ? (string) $shipment->tracking_carrier : ( isset( $shipment->shipping_provider ) ? (string) $shipment->shipping_provider : '' ),
						);
						break;
					}
				}
			}
			$refunds  = array();
			$refunded = isset( $o->refunded_amount ) ? (float) $o->refunded_amount : 0.0;
			if ( $refunded > 0 ) {
				$answer = $this->api( 'v3/orders/' . rawurlencode( $id ) . '/payment_actions/refunds' );
				foreach ( is_wp_error( $answer ) ? array() : self::rows( $answer ) as $refund ) {
					$refunds[] = array(
						'amount' => isset( $refund->total_amount ) ? (float) $refund->total_amount : 0,
						'date'   => isset( $refund->created ) ? (int) strtotime( (string) $refund->created ) : 0,
						'reason' => isset( $refund->reason ) ? (string) $refund->reason : '',
					);
				}
				if ( ! $refunds ) {
					$refunds[] = array(
						'amount' => $refunded,
						'date'   => isset( $o->date_modified ) ? (int) strtotime( (string) $o->date_modified ) : 0,
						'reason' => '',
					);
				}
			}
			$codes = array();
			if ( isset( $o->coupon_discount ) && (float) $o->coupon_discount > 0 ) {
				$coupons = $this->api( 'v2/orders/' . rawurlencode( $id ) . '/coupons' );
				foreach ( is_array( $coupons ) ? $coupons : array() as $coupon ) {
					if ( ! empty( $coupon->code ) ) {
						$codes[] = (string) $coupon->code;
					}
				}
			}
			$notes = array();
			$lines = array();
			foreach ( is_array( $products ) ? $products : array() as $item ) {
				$qty     = max( 1, (int) ( isset( $item->quantity ) ? $item->quantity : 1 ) );
				$pid     = isset( $item->product_id ) ? (string) $item->product_id : '';
				$ec_id   = ( '' !== $pid && '0' !== $pid ) ? wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $pid ) : 0;
				$options = array();
				foreach ( isset( $item->product_options ) ? (array) $item->product_options : array() as $chosen ) {
					if ( isset( $chosen->display_name ) && '' !== (string) $chosen->display_name ) {
						$options[ (string) $chosen->display_name ] = isset( $chosen->display_value ) ? (string) $chosen->display_value : '';
					}
				}
				$lines[] = array(
					'title'             => isset( $item->name ) ? (string) $item->name : '',
					'sku'               => isset( $item->sku ) ? (string) $item->sku : '',
					'product_id'        => $ec_id,
					'quantity'          => $qty,
					'unit_price'        => isset( $item->price_ex_tax ) ? (float) $item->price_ex_tax : 0,
					'total_price'       => isset( $item->total_ex_tax ) ? (float) $item->total_ex_tax : 0,
					'refunded_quantity' => isset( $item->quantity_refunded ) ? min( $qty, (int) $item->quantity_refunded ) : 0,
					'options'           => $options,
					'ships'             => ! isset( $item->type ) || 'digital' !== (string) $item->type,
				);
				if ( $pid && ! $ec_id && isset( $item->name ) ) {
					/* translators: %s: product name. */
					$notes[] = sprintf( __( '%s is not in your store: the line keeps its name, SKU and price.', 'wp-easycart' ), (string) $item->name );
				}
			}
			$placed          = isset( $o->date_created ) ? (int) strtotime( (string) $o->date_created ) : 0;
			$shipping_method = is_object( $ship_to ) && isset( $ship_to->shipping_method ) ? (string) $ship_to->shipping_method : '';
			return $this->import_order(
				$job,
				$id,
				$label,
				array(
					'number'           => $id,
					'date'             => $placed,
					'kind'             => $kind,
					'paid'             => $placed,
					'fulfilled'        => ! empty( $o->date_shipped ) ? (int) strtotime( (string) $o->date_shipped ) : 0,
					'user_id'          => $this->order_account( $job, ! empty( $o->customer_id ) ? (string) $o->customer_id : '', $email ),
					'email'            => $email,
					'billing'          => self::address( isset( $o->billing_address ) ? $o->billing_address : null ),
					'shipping'         => self::address( $ship_to ),
					'sub_total'        => isset( $o->subtotal_ex_tax ) ? (float) $o->subtotal_ex_tax : 0,
					'shipping_total'   => isset( $o->shipping_cost_ex_tax ) ? (float) $o->shipping_cost_ex_tax : 0,
					'tax_total'        => isset( $o->total_tax ) ? (float) $o->total_tax : 0,
					'discount_total'   => round( ( isset( $o->discount_amount ) ? (float) $o->discount_amount : 0 ) + ( isset( $o->coupon_discount ) ? (float) $o->coupon_discount : 0 ), 3 ),
					'grand_total'      => isset( $o->total_inc_tax ) ? (float) $o->total_inc_tax : 0,
					'refunds'          => $refunds,
					'payment_method'   => isset( $o->payment_method ) ? (string) $o->payment_method : '',
					'shipping_method'  => $shipping_method,
					'tracking_number'  => isset( $tracking['number'] ) ? $tracking['number'] : '',
					'shipping_carrier' => isset( $tracking['company'] ) ? $tracking['company'] : '',
					'customer_notes'   => isset( $o->customer_message ) ? (string) $o->customer_message : '',
					'promo_code'       => implode( ', ', $codes ),
					'lines'            => $lines,
				),
				$notes
			);
		}
	}

endif;
