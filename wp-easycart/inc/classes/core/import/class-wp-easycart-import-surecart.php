<?php
/**
 * WP EasyCart — import from SureCart ( 6.0.9 ).
 *
 * Reads a SureCart store through SureCart's REST API ( https://api.surecart.com/v1/, Authorization: Bearer ) with our own
 * wp_remote_get(), never SureCart's client ( which deletes the token it saved on any 401 ), and writes through
 * wp_easycart_product_writer and wp_easycart_catalog_writer, so every product hook fires. PR 4 of the importers plan
 * ( D1–D17 as recommended ).
 *
 * - The key ( D5, D16: the Ecwid import's step ): the API token SureCart saved on this site, once the merchant chose "Use this
 *   connection" ( site_token(): the SURECART_API_TOKEN constant, else SureCart's own \SureCart\Models\ApiToken::get() while
 *   SureCart runs, else the option sc_api_token read the way SureCart encrypts it, so it works with SureCart switched off; read
 *   each time, never copied ), or a token pasted on the Import page. A pasted token is kept only for the import it is pasted for
 *   ( option OPTION, autoload off ): a full run's end, a cancelled run or a day without a run deletes it.
 * - Collections become categories. Products: name, SKU, description, the price, the compare-at price ( scratch_amount ), stock
 *   ( and selling when out of stock ), weight and size in the store's units, ships, taxable, purchase limit, customs code and
 *   country, the gallery ( copied into the media library once ), up to three options as variation sets with SureCart's
 *   variations ( their own price, SKU, stock, weight and picture; combinations SureCart has none for are switched off ), the
 *   first download file. Prices ( D11 ): one one-time price is the product's price; several become a "Price" variation set;
 *   each recurring price is a subscription product ( its trial days, set-up fee and, for an installment price, its number of
 *   payments ); a price the customer names makes a donation. Bundles are left out and license keys named in the report;
 *   live subscriptions stay in SureCart ( D9 ).
 * - Old addresses ( D3: on by default for a plugin on this site ): each product and collection records SureCart's address
 *   ( /products/<slug>/, /collections/<slug>/, or the bases SureCart registers ), which the importer's 404 lookup answers once
 *   SureCart is switched off.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_surecart' ) ) :

	/**
	 * SureCart source.
	 */
	class wp_easycart_import_surecart extends wp_easycart_import_source {

		const API          = 'https://api.surecart.com/v1/';
		const OPTION       = 'wp_easycart_import_surecart';
		const PAGE         = 100;
		const BATCH        = 20;
		const PLUGIN       = 'surecart/surecart.php';
		const KEY_SECONDS  = 86400;
		const ZERO_DECIMAL = array( 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' );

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
			return 'surecart';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'SureCart';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products, prices, variations and collections from your SureCart store.', 'wp-easycart' );
		}

		// ---- The connection ----.

		/**
		 * What the Import page saved: via key | site, token ( a pasted token; '' for the site's ), account ( SureCart's account id,
		 * kept after the token goes so a rerun matches its products ), name, currency, checked, expires ( a pasted token ), live ( the
		 * live subscriptions the last run found, for its report ).
		 *
		 * @return array
		 */
		public static function saved() {
			$saved = get_option( self::OPTION );
			return wp_parse_args(
				is_array( $saved ) ? $saved : array(),
				array(
					'via'      => '',
					'token'    => '',
					'account'  => '',
					'name'     => '',
					'currency' => '',
					'checked'  => 0,
					'expires'  => 0,
					'live'     => 0,
				)
			);
		}

		/**
		 * SureCart's plugin is on this site ( installed ).
		 *
		 * @return bool
		 */
		public static function plugin_installed() {
			return defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN );
		}

		/**
		 * SureCart runs on this site.
		 *
		 * @return bool
		 */
		public static function plugin_active() {
			if ( class_exists( '\SureCart\Models\ApiToken' ) ) {
				return true;
			}
			$active = (array) get_option( 'active_plugins', array() );
			return in_array( self::PLUGIN, $active, true );
		}

		/**
		 * A string that looks like a SureCart secret token ( st_… ).
		 *
		 * @param mixed $token Token.
		 * @return bool
		 */
		public static function token_ok( $token ) {
			return is_string( $token ) && (bool) preg_match( '/^st_[A-Za-z0-9_\-]{8,300}$/', $token );
		}

		/**
		 * The API token SureCart saved on this site, read each time ( '' = none ).
		 *
		 * @return string
		 */
		public static function site_token() {
			$token = '';
			if ( defined( 'SURECART_API_TOKEN' ) && is_string( SURECART_API_TOKEN ) && self::token_ok( trim( SURECART_API_TOKEN ) ) ) {
				$token = trim( SURECART_API_TOKEN );
			}
			if ( '' === $token && class_exists( '\SureCart\Models\ApiToken' ) && is_callable( array( '\SureCart\Models\ApiToken', 'get' ) ) ) {
				try {
					$got = call_user_func( array( '\SureCart\Models\ApiToken', 'get' ) );
					if ( self::token_ok( is_string( $got ) ? trim( $got ) : '' ) ) {
						$token = trim( $got );
					}
				} catch ( \Throwable $e ) {
					$token = '';
				}
			}
			if ( '' === $token ) {
				$token = self::decrypt( get_option( 'sc_api_token', '' ) );
			}
			/**
			 * The SureCart API token saved on this site ( tests, a token kept elsewhere ).
			 *
			 * @since 6.0.9
			 * @param string $token Token ( '' = none ).
			 */
			$token = (string) apply_filters( 'wp_easycart_import_surecart_site_token', $token );
			return self::token_ok( $token ) ? $token : '';
		}

		/**
		 * The option sc_api_token as SureCart writes it: base64( IV . openssl_encrypt( token . salt, aes-256-ctr, key ) ), the key
		 * SURECART_ENCRYPTION_KEY else LOGGED_IN_KEY, the salt LOGGED_IN_SALT. A token saved as it is reads as it is.
		 *
		 * @param mixed $stored The option.
		 * @return string The token, '' when it can't be read.
		 */
		private static function decrypt( $stored ) {
			if ( ! is_string( $stored ) || '' === $stored ) {
				return '';
			}
			if ( self::token_ok( $stored ) ) {
				return $stored;
			}
			if ( ! function_exists( 'openssl_decrypt' ) || ! function_exists( 'openssl_cipher_iv_length' ) ) {
				return '';
			}
			$raw    = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- SureCart's stored format.
			$method = 'aes-256-ctr';
			$length = (int) openssl_cipher_iv_length( $method );
			if ( false === $raw || strlen( $raw ) <= $length ) {
				return '';
			}
			$iv     = substr( $raw, 0, $length );
			$cipher = substr( $raw, $length );
			foreach ( self::key_pairs() as $pair ) {
				$value = openssl_decrypt( $cipher, $method, $pair[0], 0, $iv );
				if ( ! is_string( $value ) || '' === $value ) {
					continue;
				}
				if ( '' !== $pair[1] ) {
					if ( substr( $value, -strlen( $pair[1] ) ) !== $pair[1] ) {
						continue;
					}
					$value = substr( $value, 0, -strlen( $pair[1] ) );
				}
				if ( self::token_ok( $value ) ) {
					return $value;
				}
			}
			return '';
		}

		/**
		 * The keys SureCart may have encrypted with ( its own constant first, then WordPress's ).
		 *
		 * @return array list of array( key, salt ).
		 */
		private static function key_pairs() {
			$salt  = defined( 'LOGGED_IN_SALT' ) ? (string) LOGGED_IN_SALT : '';
			$pairs = array();
			if ( defined( 'SURECART_ENCRYPTION_KEY' ) && '' !== (string) SURECART_ENCRYPTION_KEY ) {
				$pairs[] = array( (string) SURECART_ENCRYPTION_KEY, $salt );
			}
			if ( defined( 'LOGGED_IN_KEY' ) && '' !== (string) LOGGED_IN_KEY ) {
				$pairs[] = array( (string) LOGGED_IN_KEY, $salt );
			}
			$pairs[] = array( 'das-ist-kein-geheimer-schluessel', '' !== $salt ? $salt : 'das-ist-kein-geheimes-salz' );
			return $pairs;
		}

		/**
		 * A pasted token is still wanted ( D5 ): while its run is open, after a trial kept for the full run, and for a day after
		 * it was pasted without a run; a full run that ended or a cancelled run since deletes it.
		 *
		 * @param array $saved saved().
		 * @return bool
		 */
		private static function key_live( $saved ) {
			$job = wp_easycart_import::job();
			if ( $job && isset( $job['source'] ) && 'surecart' === $job['source'] ) {
				if ( wp_easycart_import::is_open( $job ) ) {
					return true;
				}
				$ended = ! empty( $job['finished'] ) && (int) $job['finished'] >= (int) $saved['checked'];
				if ( $ended && ( empty( $job['trial'] ) || 'done' !== $job['status'] ) ) {
					return false;
				}
			}
			return time() < (int) $saved['expires'];
		}

		/**
		 * Delete a pasted token, keeping which SureCart account it was.
		 */
		private static function drop_key() {
			$saved = self::saved();
			if ( 'key' !== $saved['via'] && '' === $saved['token'] ) {
				return;
			}
			$saved['token']   = '';
			$saved['via']     = '';
			$saved['expires'] = 0;
			update_option( self::OPTION, $saved, false );
		}

		/**
		 * The connection in use: token, via key | site ( null = none ).
		 *
		 * @return array|null
		 */
		public static function connection() {
			$saved = self::saved();
			if ( 'key' === $saved['via'] && '' !== (string) $saved['token'] ) {
				if ( self::key_live( $saved ) ) {
					return array(
						'token' => (string) $saved['token'],
						'via'   => 'key',
					);
				}
				self::drop_key();
				return null;
			}
			if ( 'site' === $saved['via'] ) {
				$token = self::site_token();
				if ( '' !== $token ) {
					return array(
						'token' => $token,
						'via'   => 'site',
					);
				}
			}
			return null;
		}

		/**
		 * Which SureCart account the map rows belong to.
		 *
		 * @return string
		 */
		public function site() {
			$account = (string) self::saved()['account'];
			return 'account:' . ( '' !== $account ? substr( sanitize_key( $account ), 0, 60 ) : 'none' );
		}

		/**
		 * What the Import page asks before it can read SureCart.
		 *
		 * @param array $detect From detect().
		 * @return array|null
		 */
		public function connect_form( $detect ) {
			if ( ! empty( $detect['available'] ) || ( ! empty( $detect['connected'] ) && empty( $detect['refused'] ) ) ) {
				return null;
			}
			$form = array(
				'title'  => __( 'Connect your SureCart store', 'wp-easycart' ),
				'intro'  => __( 'WP EasyCart reads your catalog through SureCart’s API. It only reads: nothing changes in SureCart.', 'wp-easycart' ),
				'site'   => null,
				'fields' => array(
					array(
						'key'         => 'token',
						'type'        => 'secret',
						'label'       => __( 'API token', 'wp-easycart' ),
						'help'        => __( 'In your SureCart dashboard ( app.surecart.com ), open API and copy the Secret Token. It starts with st_.', 'wp-easycart' ),
						'placeholder' => 'st_…',
						'value'       => '',
					),
				),
				'button' => __( 'Connect', 'wp-easycart' ),
				'note'   => __( 'A token you paste is kept only for this import and deleted when it ends.', 'wp-easycart' ),
				'help'   => array(
					'label' => __( 'Open my SureCart dashboard', 'wp-easycart' ),
					'url'   => 'https://app.surecart.com/',
				),
			);
			if ( '' !== self::site_token() ) {
				$form['site'] = array(
					'title'  => __( 'SureCart is connected to a store on this site', 'wp-easycart' ),
					'text'   => __( 'WP EasyCart can read your catalog with the API token SureCart saved here. It only reads: nothing changes in SureCart.', 'wp-easycart' ),
					'button' => __( 'Use this connection', 'wp-easycart' ),
					'other'  => __( 'Use a different token', 'wp-easycart' ),
				);
			}
			if ( ! empty( $detect['refused'] ) && ! empty( $detect['status'] ) ) {
				$form['error'] = (string) $detect['status'];
			}
			return $form;
		}

		/**
		 * Connect: the token SureCart saved on this site ( use_site ), or a pasted token. Checked with SureCart first.
		 *
		 * @param array $values use_site, token.
		 * @return array|WP_Error message.
		 */
		public function connect( $values ) {
			$values = (array) $values;
			if ( ! empty( $values['use_site'] ) ) {
				$token = self::site_token();
				if ( '' === $token ) {
					return new WP_Error( 'wp_easycart_surecart_site', __( 'SureCart no longer has an API token saved on this site. Paste a token instead.', 'wp-easycart' ) );
				}
				$connection = array(
					'token' => $token,
					'via'   => 'site',
				);
			} else {
				$token = isset( $values['token'] ) ? trim( preg_replace( '/\s+/', '', (string) $values['token'] ) ) : '';
				if ( '' === $token ) {
					return new WP_Error( 'wp_easycart_surecart_token', __( 'Paste your SureCart API token.', 'wp-easycart' ), array( 'field' => 'token' ) );
				}
				if ( ! self::token_ok( $token ) ) {
					return new WP_Error( 'wp_easycart_surecart_token', __( 'That doesn’t look like a SureCart API token. Copy the Secret Token again from your SureCart dashboard: it starts with st_.', 'wp-easycart' ), array( 'field' => 'token' ) );
				}
				$connection = array(
					'token' => $token,
					'via'   => 'key',
				);
			}
			$account = $this->request( 'account', array(), $connection );
			if ( is_wp_error( $account ) ) {
				$data = $account->get_error_data();
				if ( ! is_array( $data ) || 404 !== (int) $data['status'] ) {
					return $account;
				}
				/* No account endpoint answered: the products list checks the token. */
				$check = $this->request( 'products', array( 'limit' => 1 ), $connection );
				if ( is_wp_error( $check ) ) {
					return $check;
				}
				$account = null;
			}
			$before = self::saved();
			$id     = ( is_object( $account ) && isset( $account->id ) ) ? (string) $account->id : (string) $before['account'];
			update_option(
				self::OPTION,
				array(
					'via'      => $connection['via'],
					'token'    => 'key' === $connection['via'] ? $connection['token'] : '',
					'account'  => '' !== $id ? $id : md5( $connection['token'] ),
					'name'     => ( is_object( $account ) && isset( $account->name ) ) ? sanitize_text_field( (string) $account->name ) : (string) $before['name'],
					'currency' => ( is_object( $account ) && isset( $account->currency ) ) ? strtoupper( sanitize_key( (string) $account->currency ) ) : (string) $before['currency'],
					'checked'  => time(),
					'expires'  => 'key' === $connection['via'] ? time() + self::KEY_SECONDS : 0,
				),
				false
			);
			$this->forget();
			return array(
				'message' => 'site' === $connection['via'] ? __( 'Connected with the API token SureCart saved on this site.', 'wp-easycart' ) : __( 'Connected to your SureCart store.', 'wp-easycart' ),
			);
		}

		/**
		 * Forget the connection ( the token SureCart saved on this site is never touched ).
		 *
		 * @return array message.
		 */
		public function disconnect() {
			$connection = self::connection();
			if ( $connection ) {
				delete_transient( self::counts_key( $connection ) );
			}
			$saved = self::saved();
			update_option(
				self::OPTION,
				array(
					'account' => (string) $saved['account'],
					'name'    => (string) $saved['name'],
				),
				false
			);
			$this->forget();
			return array( 'message' => __( 'Disconnected from SureCart. Your imported products stay.', 'wp-easycart' ) );
		}

		/**
		 * Forget what this request read.
		 */
		public function forget() {
			$this->detected = null;
		}

		// ---- SureCart's API ----.

		/**
		 * A query string as SureCart reads it ( a list as key[]=a&key[]=b ).
		 *
		 * @param array $query Query arguments.
		 * @return string
		 */
		private static function query_string( $query ) {
			$parts = array();
			foreach ( (array) $query as $key => $value ) {
				foreach ( is_array( $value ) ? array_values( $value ) : array( $value ) as $one ) {
					$parts[] = rawurlencode( (string) $key ) . ( is_array( $value ) ? '%5B%5D' : '' ) . '=' . rawurlencode( is_bool( $one ) ? ( $one ? 'true' : 'false' ) : (string) $one );
				}
			}
			return implode( '&', $parts );
		}

		/**
		 * One request to SureCart's API ( sent only to api.surecart.com, D5 ).
		 *
		 * @param string     $path       Path below /v1/ ( products, product_collections, account … ).
		 * @param array      $query      Query arguments.
		 * @param array|null $connection token, via ( null = the one in use ).
		 * @return object|WP_Error SureCart's answer; WP_Error with plain words ( data: status, wait ).
		 */
		public function request( $path, $query = array(), $connection = null ) {
			$connection = ( null === $connection ) ? self::connection() : $connection;
			if ( ! $connection ) {
				return new WP_Error( 'wp_easycart_surecart_connect', __( 'Connect your SureCart store first.', 'wp-easycart' ), array( 'status' => 0 ) );
			}
			$query    = self::query_string( $query );
			$url      = self::API . ltrim( (string) $path, '/' ) . ( '' !== $query ? '?' . $query : '' );
			$response = wp_remote_get(
				$url,
				array(
					'headers' => array(
						'Accept'        => 'application/json',
						'Authorization' => 'Bearer ' . (string) $connection['token'],
					),
					'timeout' => 25,
				)
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: the network error. */
				return new WP_Error( 'wp_easycart_surecart_http', sprintf( __( 'SureCart did not answer ( %s ). Press Resume to try again.', 'wp-easycart' ), wp_strip_all_tags( $response->get_error_message() ) ), array( 'status' => 0 ) );
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$data   = json_decode( (string) wp_remote_retrieve_body( $response ) );
			if ( $status >= 200 && $status < 300 ) {
				if ( ! is_object( $data ) ) {
					return new WP_Error( 'wp_easycart_surecart_http', __( 'SureCart sent an answer that could not be read. Press Resume to try again.', 'wp-easycart' ), array( 'status' => $status ) );
				}
				return $data;
			}
			return self::surecart_error( $status, isset( $connection['via'] ) ? (string) $connection['via'] : 'key', $response );
		}

		/**
		 * SureCart's refusal in words the merchant can act on.
		 *
		 * @param int    $status   HTTP status.
		 * @param string $via      key | site.
		 * @param array  $response The response ( Retry-After ).
		 * @return WP_Error
		 */
		private static function surecart_error( $status, $via, $response ) {
			$data = array( 'status' => (int) $status );
			if ( 429 === $status ) {
				$wait         = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				$data['wait'] = max( 1, min( 120, $wait > 0 ? $wait : 10 ) );
				return new WP_Error( 'wp_easycart_surecart_rate', __( 'SureCart asked for a short break. The import carries on in a moment.', 'wp-easycart' ), $data );
			}
			if ( 401 === $status ) {
				$text = ( 'site' === $via )
					? __( 'SureCart refused the API token saved on this site. Connect SureCart again in SureCart › Settings › Connection, or paste a token.', 'wp-easycart' )
					: __( 'SureCart refused the API token. Copy the Secret Token again from your SureCart dashboard, then connect.', 'wp-easycart' );
				return new WP_Error( 'wp_easycart_surecart_auth', $text, $data );
			}
			if ( 403 === $status ) {
				return new WP_Error( 'wp_easycart_surecart_scope', __( 'SureCart says this API token can’t read your catalog. Use your store’s Secret Token.', 'wp-easycart' ), $data );
			}
			if ( 404 === $status ) {
				return new WP_Error( 'wp_easycart_surecart_missing', __( 'SureCart could not find what was asked for.', 'wp-easycart' ), $data );
			}
			/* translators: %d: HTTP status. */
			return new WP_Error( 'wp_easycart_surecart_http', sprintf( __( 'SureCart did not answer ( %d ). Press Resume to try again.', 'wp-easycart' ), (int) $status ), $data );
		}

		/**
		 * The objects of a list answer or of an expanded list ( { object: list, data: [] } or a plain list; ids are left out ).
		 *
		 * @param mixed $value Value.
		 * @return object[]
		 */
		private static function items( $value ) {
			if ( is_object( $value ) && isset( $value->data ) && is_array( $value->data ) ) {
				$value = $value->data;
			}
			$out = array();
			foreach ( is_array( $value ) ? $value : array() as $item ) {
				if ( is_object( $item ) ) {
					$out[] = $item;
				}
			}
			return $out;
		}

		/**
		 * How many items a list answer says there are.
		 *
		 * @param object $page List answer.
		 * @return int
		 */
		private static function total( $page ) {
			if ( is_object( $page ) && isset( $page->pagination->count ) ) {
				return (int) $page->pagination->count;
			}
			return count( self::items( $page ) );
		}

		/**
		 * An amount in SureCart's smallest unit as money ( cents, or whole yen for a zero-decimal currency ).
		 *
		 * @param mixed  $amount   Amount.
		 * @param string $currency Currency code.
		 * @return float
		 */
		private static function money( $amount, $currency = '' ) {
			if ( null === $amount || '' === $amount || ! is_numeric( $amount ) ) {
				return 0.0;
			}
			if ( in_array( strtolower( (string) $currency ), self::ZERO_DECIMAL, true ) ) {
				return (float) $amount;
			}
			return round( (float) $amount / 100, 2 );
		}

		/**
		 * Where the counts are kept.
		 *
		 * @param array $connection Connection.
		 * @return string
		 */
		private static function counts_key( $connection ) {
			return 'wpec_import_surecart_counts_' . md5( (string) $connection['token'] );
		}

		/**
		 * The products list's query expansions ( what each product brings with it ).
		 *
		 * @return string[]
		 */
		private static function expand() {
			/**
			 * What each SureCart product is read with ( SureCart's expand[] ).
			 *
			 * @since 6.0.9
			 * @param string[] $expand Expansions.
			 */
			return (array) apply_filters( 'wp_easycart_import_surecart_expand', array( 'prices', 'variants', 'variant_options', 'product_medias', 'product_media.media', 'product_collections', 'downloads', 'download.media', 'variant.image' ) );
		}

		/**
		 * What the store holds: totals by count requests, and a read of up to 2,000 products for variations and the kinds of
		 * prices ( kept ten minutes ).
		 *
		 * @param bool $fresh Ask again.
		 * @return array|WP_Error
		 */
		private function counts( $fresh ) {
			$connection = self::connection();
			$key        = self::counts_key( $connection );
			if ( ! $fresh ) {
				$kept = get_transient( $key );
				if ( is_array( $kept ) ) {
					return $kept;
				}
			}
			$out   = array(
				'products'      => 0,
				'drafts'        => 0,
				'archived'      => 0,
				'categories'    => 0,
				'variations'    => 0,
				'recurring'     => 0,
				'installments'  => 0,
				'donations'     => 0,
				'price_sets'    => 0,
				'bundles'       => 0,
				'licenses'      => 0,
				'subscriptions' => 0,
				'currency'      => strtoupper( (string) self::saved()['currency'] ),
				'more'          => false,
				'existing'      => 0,
				'name'          => (string) self::saved()['name'],
			);
			$total = $this->request(
				'products',
				array(
					'limit'    => 1,
					'archived' => 'false',
				)
			);
			if ( is_wp_error( $total ) ) {
				return $total;
			}
			$out['products'] = self::total( $total );
			foreach ( array(
				'drafts'   => array(
					'status'   => array( 'draft' ),
					'archived' => 'false',
				),
				'archived' => array( 'archived' => 'true' ),
				'bundles'  => array(
					'bundle'   => 'true',
					'archived' => 'false',
				),
			) as $count => $query ) {
				$answer        = $this->request( 'products', array_merge( array( 'limit' => 1 ), $query ) );
				$out[ $count ] = is_wp_error( $answer ) ? 0 : self::total( $answer );
			}
			$collections = $this->request( 'product_collections', array( 'limit' => 1 ) );
			if ( is_wp_error( $collections ) ) {
				return $collections;
			}
			$out['categories']    = self::total( $collections );
			$live                 = $this->request(
				'subscriptions',
				array(
					'limit'  => 1,
					'status' => array( 'active', 'trialing', 'past_due' ),
				)
			);
			$out['subscriptions'] = is_wp_error( $live ) ? 0 : self::total( $live );
			$page_no              = 1;
			$read                 = 0;
			while ( $read < $out['products'] && $page_no <= 20 ) {
				$page = $this->request(
					'products',
					array(
						'limit'    => self::PAGE,
						'page'     => $page_no,
						'archived' => 'false',
						'sort'     => 'created_at:asc',
						'expand'   => array( 'prices', 'variants' ),
					)
				);
				if ( is_wp_error( $page ) ) {
					break;
				}
				$items = self::items( $page );
				foreach ( $items as $item ) {
					$out['variations'] += count( self::items( isset( $item->variants ) ? $item->variants : null ) );
					if ( ! empty( $item->licensing_enabled ) ) {
						++$out['licenses'];
					}
					$plan = self::price_plan( $item );
					if ( $plan['recurring'] ) {
						++$out['recurring'];
						foreach ( $plan['recurring'] as $price ) {
							if ( ! empty( $price->recurring_period_count ) ) {
								++$out['installments'];
								break;
							}
						}
					}
					if ( ! $plan['fixed'] && $plan['adhoc'] ) {
						++$out['donations'];
					}
					if ( count( $plan['fixed'] ) > 1 && ! self::items( isset( $item->variants ) ? $item->variants : null ) ) {
						++$out['price_sets'];
					}
					foreach ( array_merge( $plan['fixed'], $plan['adhoc'], $plan['recurring'] ) as $price ) {
						if ( '' === $out['currency'] && ! empty( $price->currency ) ) {
							$out['currency'] = strtoupper( (string) $price->currency );
						}
					}
				}
				if ( ! $items ) {
					break;
				}
				$read += count( $items );
				++$page_no;
			}
			$out['more'] = $read < $out['products'];
			if ( wp_easycart_import::ready() ) {
				global $wpdb;
				$out['existing'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = 'surecart' AND source_site = %s AND entity = 'product' AND target_id > 0", $this->site() ) );
			}
			set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
			return $out;
		}

		// ---- What is there ----.

		/**
		 * How many products SureCart keeps on this site ( its sc_product posts ), without asking SureCart.
		 *
		 * @return int
		 */
		private static function local_products() {
			global $wpdb;
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'sc_product' AND post_status IN ( 'publish', 'draft', 'private' )" );
		}

		/**
		 * The products list's start screen: this site's own data ( SureCart's saved token, its product posts ), never a request
		 * to SureCart.
		 *
		 * @return array
		 */
		public function glance() {
			$local = self::local_products();
			$count = $local > 0 ? $local : null;
			if ( self::connection() ) {
				return array(
					'state'  => 'found',
					/* translators: %s: number of products. */
					'status' => $count ? sprintf( _n( 'Connected · %s product', 'Connected · %s products', $count, 'wp-easycart' ), number_format_i18n( $count ) ) : __( 'Connected', 'wp-easycart' ),
					'note'   => (string) self::saved()['name'],
					'count'  => $count,
					'url'    => '',
					'action' => '',
				);
			}
			if ( '' !== self::site_token() ) {
				return array(
					'state'  => 'found',
					/* translators: %s: number of products. */
					'status' => $count ? sprintf( _n( 'Found on this site · %s product', 'Found on this site · %s products', $count, 'wp-easycart' ), number_format_i18n( $count ) ) : __( 'Found on this site', 'wp-easycart' ),
					'note'   => __( 'Uses the API token SureCart saved here', 'wp-easycart' ),
					'count'  => $count,
					'url'    => '',
					'action' => '',
				);
			}
			if ( self::plugin_installed() || $local > 0 ) {
				return array(
					'state'  => 'connect',
					'status' => __( 'SureCart is on this site, not connected to a store', 'wp-easycart' ),
					'note'   => __( 'Connect it with your store’s API token', 'wp-easycart' ),
					'count'  => $count,
					'url'    => '',
					'action' => '',
				);
			}
			return array(
				'state'  => 'ready',
				'status' => __( 'Bring your products over from SureCart', 'wp-easycart' ),
				'note'   => __( 'Needs your store’s API token from your SureCart dashboard', 'wp-easycart' ),
				'count'  => null,
				'url'    => '',
				'action' => '',
			);
		}

		/**
		 * What the SureCart store holds.
		 *
		 * @param bool $fresh Ask SureCart again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$connection = self::connection();
			if ( ! $connection ) {
				$status = '' !== self::site_token() ? __( 'Found on this site: SureCart has an API token saved here.', 'wp-easycart' ) : __( 'Connect your SureCart store to bring its products in.', 'wp-easycart' );
				if ( 'site' === self::saved()['via'] ) {
					$status = __( 'SureCart no longer has an API token saved on this site. Paste a token instead.', 'wp-easycart' );
				}
				$this->detected            = array(
					'available' => false,
					'connected' => false,
					'status'    => $status,
					'counts'    => array(),
					'checks'    => array(),
				);
				$this->detected['connect'] = $this->connect_form( $this->detected );
				return $this->detected;
			}
			$counts = $this->counts( $fresh );
			if ( is_wp_error( $counts ) ) {
				$data                      = $counts->get_error_data();
				$refused                   = is_array( $data ) && isset( $data['status'] ) && in_array( (int) $data['status'], array( 401, 403 ), true );
				$this->detected            = array(
					'available'  => false,
					'connected'  => true,
					'refused'    => $refused,
					'status'     => $counts->get_error_message(),
					'counts'     => array(),
					'checks'     => array(),
					'disconnect' => true,
				);
				$this->detected['connect'] = $this->connect_form( $this->detected );
				return $this->detected;
			}
			$checks = array();
			if ( 'site' === $connection['via'] ) {
				$checks[] = array( 'info', __( 'Uses the API token SureCart saved here', 'wp-easycart' ), __( 'WP EasyCart only reads your catalog: nothing changes in SureCart.', 'wp-easycart' ) );
			} else {
				$checks[] = array( 'info', __( 'Your token is kept only for this import', 'wp-easycart' ), __( 'It is deleted when the import ends. To import again later, paste it again.', 'wp-easycart' ) );
			}
			$store_currency = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( '' !== $counts['currency'] && $counts['currency'] !== $store_currency ) {
				/* translators: 1: SureCart's currency code, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'SureCart prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $counts['currency'], $store_currency ) );
			} elseif ( '' !== $counts['currency'] ) {
				/* translators: %s: currency code. */
				$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $counts['currency'] ) );
			}
			if ( $counts['recurring'] ) {
				$ready = ! function_exists( 'wp_easycart_subscriptions_ready' ) || wp_easycart_subscriptions_ready();
				/* translators: %d: number of products. */
				$text     = sprintf( _n( '%d product has a recurring price: each recurring price becomes a subscription product, with its trial and set-up fee.', '%d products have recurring prices: each recurring price becomes a subscription product, with its trial and set-up fee.', $counts['recurring'], 'wp-easycart' ), $counts['recurring'] );
				$checks[] = array( $ready ? 'info' : 'warn', __( 'Subscriptions', 'wp-easycart' ), $text . ( $ready ? '' : ' ' . __( 'Subscriptions sell through Stripe, so they come in switched off until Stripe is connected.', 'wp-easycart' ) ) );
			}
			if ( $counts['subscriptions'] ) {
				/* translators: %s: number of subscriptions. */
				$checks[] = array( 'warn', __( 'Live subscriptions stay in SureCart', 'wp-easycart' ), sprintf( _n( '%s customer subscription keeps billing in SureCart. Ask the subscriber to sign up again here before you close SureCart.', '%s customer subscriptions keep billing in SureCart. Ask subscribers to sign up again here before you close SureCart.', $counts['subscriptions'], 'wp-easycart' ), number_format_i18n( $counts['subscriptions'] ) ) );
			}
			if ( $counts['donations'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Prices the customer names', 'wp-easycart' ), sprintf( _n( '%d product lets the customer name the price: it becomes a donation product with the same smallest amount.', '%d products let the customer name the price: they become donation products with the same smallest amount.', $counts['donations'], 'wp-easycart' ), $counts['donations'] ) );
			}
			if ( $counts['bundles'] ) {
				/* translators: %d: number of bundles. */
				$checks[] = array( 'warn', __( 'Bundles', 'wp-easycart' ), sprintf( _n( '%d bundle is left out: WP EasyCart sells the products in it on their own.', '%d bundles are left out: WP EasyCart sells the products in them on their own.', $counts['bundles'], 'wp-easycart' ), $counts['bundles'] ) );
			}
			if ( $counts['licenses'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'License keys', 'wp-easycart' ), sprintf( _n( '%d product hands out license keys in SureCart. It comes across without them.', '%d products hand out license keys in SureCart. They come across without them.', $counts['licenses'], 'wp-easycart' ), $counts['licenses'] ) );
			}
			if ( $counts['existing'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product was imported before. Choose below whether to skip it or update it.', '%d products were imported before. Choose below whether to skip them or update them.', $counts['existing'], 'wp-easycart' ), $counts['existing'] ) );
			}
			$name           = '' !== (string) $counts['name'] ? (string) $counts['name'] : __( 'your SureCart store', 'wp-easycart' );
			$this->detected = array(
				'available'  => ( $counts['products'] > 0 ),
				'connected'  => true,
				/* translators: %s: store name. */
				'status'     => $counts['products'] > 0 ? sprintf( __( 'Connected · %s', 'wp-easycart' ), $name ) : __( 'Connected, but this SureCart store has no products yet.', 'wp-easycart' ),
				'counts'     => $counts,
				'checks'     => $checks,
				'via'        => $connection['via'],
				'disconnect' => true,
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
			$c    = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n    = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			$next = __( 'Coming in the next update', 'wp-easycart' );
			return array(
				'products'  => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: 1: number of products, 2: number of variations, 3: number of collections. */
					'desc'      => sprintf( __( '%1$s products and %2$s variations, with %3$s collections, pictures and stock', 'wp-easycart' ), number_format_i18n( $n( 'products' ) ), number_format_i18n( $n( 'variations' ) ) . ( ! empty( $c['more'] ) ? '+' : '' ), number_format_i18n( $n( 'categories' ) ) ),
					'count'     => $n( 'products' ),
					'available' => $n( 'products' ) > 0,
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Accounts with their addresses', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => $next,
				),
				'orders'    => array(
					'label'     => __( 'Orders', 'wp-easycart' ),
					'desc'      => __( 'Order history and the downloads customers bought', 'wp-easycart' ),
					'count'     => 0,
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
			$c = isset( $detect['counts'] ) ? $detect['counts'] : array();
			return array(
				'existing'  => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'A product imported before, or one with the same SKU.', 'wp-easycart' ),
					'options' => array(
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
						'update' => __( 'Update them from SureCart', 'wp-easycart' ),
					),
					'default' => 'skip',
				),
				'hidden'    => array(
					'type'    => 'select',
					'label'   => __( 'Draft products in SureCart', 'wp-easycart' ),
					/* translators: %s: number of products. */
					'desc'    => ! empty( $c['drafts'] ) ? sprintf( _n( '%s product is a draft in SureCart.', '%s products are drafts in SureCart.', (int) $c['drafts'], 'wp-easycart' ), number_format_i18n( (int) $c['drafts'] ) ) : __( 'Published products come across switched on.', 'wp-easycart' ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				),
				'redirects' => array(
					'type'    => 'toggle',
					'label'   => __( 'Send old SureCart addresses to the new pages', 'wp-easycart' ),
					'desc'    => __( 'Links and search results that point at your SureCart products and collections keep working once SureCart is switched off ( a permanent redirect ).', 'wp-easycart' ),
					'default' => '1',
				),
			);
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
			return array( 'categories', 'products' );
		}

		/**
		 * A phase's name.
		 *
		 * @param string $phase Phase.
		 * @return string
		 */
		public function phase_label( $phase ) {
			$labels = array(
				'categories' => __( 'Collections', 'wp-easycart' ),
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
			$detect = $this->detect();
			$c      = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n      = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			if ( 'categories' === $phase ) {
				return $n( 'categories' );
			}
			if ( 'products' === $phase ) {
				$total = ( 'skip' === $this->field( $settings, 'hidden', 'inactive' ) ) ? max( 0, $n( 'products' ) - $n( 'drafts' ) ) : $n( 'products' );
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
			if ( 'categories' === $phase ) {
				return $this->run_collections( $cursor, $job, $deadline );
			}
			if ( 'products' === $phase ) {
				return $this->run_products( $cursor, $job, $deadline );
			}
			return array(
				'cursor' => null,
				'done'   => true,
				'count'  => 0,
			);
		}

		/**
		 * Every phase is done: the old address bases, the redirects choice; a full run deletes a pasted token ( D5 ).
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			$detect        = $this->detect();
			$saved         = self::saved();
			$saved['live'] = isset( $detect['counts']['subscriptions'] ) ? (int) $detect['counts']['subscriptions'] : 0;
			update_option( self::OPTION, $saved, false );
			$bases = self::bases();
			wp_easycart_import::redirect_bases( array( strtok( $bases['product'], '/' ), strtok( $bases['collection'], '/' ) ) );
			update_option( wp_easycart_import::REDIRECTS_OPTION, '0' === $this->field( $job['settings'], 'redirects', '1' ) ? '0' : '1', false );
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_surecart_imported', time(), false );
				self::drop_key();
			}
		}

		/**
		 * A run's next steps.
		 *
		 * @param array|null $job The job ( null = the last run ).
		 * @return array
		 */
		public function next_steps( $job ) {
			if ( ! $job || ! empty( $job['trial'] ) || 'done' !== ( isset( $job['status'] ) ? $job['status'] : '' ) ) {
				return array();
			}
			$steps = array();
			if ( self::plugin_active() ) {
				$steps[] = array(
					'key'     => 'surecart',
					'state'   => 'todo',
					'title'   => __( 'Switch SureCart off once you have checked your products', 'wp-easycart' ),
					'text'    => __( 'While SureCart runs, its own pages answer its old addresses. Once it is switched off they go to the new pages. Point your menus at your WP EasyCart store page first.', 'wp-easycart' ),
					'actions' => current_user_can( 'activate_plugins' ) ? array(
						array(
							'label'   => __( 'Open the Plugins screen', 'wp-easycart' ),
							'do'      => '',
							'primary' => false,
							'url'     => admin_url( 'plugins.php' ),
						),
					) : array(),
				);
			}
			$live = (int) self::saved()['live'];
			if ( $live ) {
				$steps[] = array(
					'key'     => 'subscribers',
					'state'   => 'warn',
					'title'   => __( 'Subscribers keep billing in SureCart', 'wp-easycart' ),
					/* translators: %s: number of subscriptions. */
					'text'    => sprintf( _n( '%s subscription is still live in SureCart. Ask the subscriber to sign up again here before you cancel it there.', '%s subscriptions are still live in SureCart. Ask subscribers to sign up again here before you cancel them there.', $live, 'wp-easycart' ), number_format_i18n( $live ) ),
					'actions' => array(),
				);
			}
			return $steps;
		}

		// ---- Addresses ----.

		/**
		 * The bases SureCart's addresses use on this site: product ( products ), collection ( collections ).
		 *
		 * @return array
		 */
		public static function bases() {
			$product    = 'products';
			$collection = 'collections';
			$type       = function_exists( 'get_post_type_object' ) ? get_post_type_object( 'sc_product' ) : null;
			if ( $type && ! empty( $type->rewrite['slug'] ) ) {
				$product = trim( (string) $type->rewrite['slug'], '/' );
			}
			$tax = function_exists( 'get_taxonomy' ) ? get_taxonomy( 'sc_collection' ) : null;
			if ( $tax && ! empty( $tax->rewrite['slug'] ) ) {
				$collection = trim( (string) $tax->rewrite['slug'], '/' );
			}
			/**
			 * The bases of SureCart's old addresses ( product, collection ).
			 *
			 * @since 6.0.9
			 * @param array $bases Bases.
			 */
			$bases = (array) apply_filters(
				'wp_easycart_import_surecart_bases',
				array(
					'product'    => $product,
					'collection' => $collection,
				)
			);
			return array(
				'product'    => isset( $bases['product'] ) && '' !== trim( (string) $bases['product'], '/' ) ? trim( (string) $bases['product'], '/' ) : 'products',
				'collection' => isset( $bases['collection'] ) && '' !== trim( (string) $bases['collection'], '/' ) ? trim( (string) $bases['collection'], '/' ) : 'collections',
			);
		}

		/**
		 * An item's old address ( a path, '' when it has no slug ).
		 *
		 * @param string $kind product | collection.
		 * @param object $item SureCart object.
		 * @return string
		 */
		private static function old_path( $kind, $item ) {
			$slug = isset( $item->slug ) ? trim( (string) $item->slug, '/' ) : '';
			if ( '' === $slug ) {
				return '';
			}
			$bases = self::bases();
			return $bases[ $kind ] . '/' . $slug;
		}

		// ---- Collections ----.

		/**
		 * Collections as categories, a page at a time.
		 *
		 * @param mixed $cursor   array( page, index ).
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_collections( $cursor, &$job, $deadline ) {
			global $wpdb;
			$page_no = is_array( $cursor ) && isset( $cursor['page'] ) ? max( 1, (int) $cursor['page'] ) : 1;
			$count   = 0;
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				$page = $this->request(
					'product_collections',
					array(
						'limit'  => self::PAGE,
						'page'   => $page_no,
						'expand' => array( 'image' ),
					)
				);
				if ( is_wp_error( $page ) ) {
					$slice          = $this->failed_slice( $page, array( 'page' => $page_no ) );
					$slice['count'] = $count;
					return $slice;
				}
				$items = self::items( $page );
				foreach ( $items as $collection ) {
					++$count;
					$id       = isset( $collection->id ) ? (string) $collection->id : '';
					$name     = trim( wp_specialchars_decode( isset( $collection->name ) ? (string) $collection->name : '', ENT_QUOTES ) );
					$path     = self::old_path( 'collection', $collection );
					$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $id );
					if ( '' === $id ) {
						continue;
					}
					if ( $existing && $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE category_id = %d', $existing ) ) ) {
						$this->record(
							$job,
							'category',
							$id,
							'skipped',
							array(
								'target_id' => $existing,
								'label'     => $name,
							)
						);
						continue;
					}
					if ( '' === $name ) {
						$this->record( $job, 'category', $id, 'skipped', array( 'message' => __( 'A collection without a name: left out.', 'wp-easycart' ) ) );
						continue;
					}
					$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s AND parent_id = 0 ORDER BY category_id ASC LIMIT 1', strtolower( $name ) ) );
					if ( $found ) {
						$this->record(
							$job,
							'category',
							$id,
							'skipped',
							array(
								'target_id' => $found,
								'label'     => $name,
								'created'   => false,
								'path'      => $path,
								'message'   => __( 'Matched a category your store already has.', 'wp-easycart' ),
							)
						);
						continue;
					}
					$data  = array(
						'name'      => $name,
						'parent_id' => 0,
						'is_active' => true,
						'priority'  => max( 0, 100000 - ( isset( $collection->position ) ? (int) $collection->position : 0 ) ),
					);
					$notes = array();
					if ( ! empty( $collection->description ) ) {
						$data['description'] = self::description_html( (string) $collection->description );
					}
					if ( ! empty( $collection->slug ) ) {
						$data['slug'] = sanitize_title( (string) $collection->slug );
					}
					$image = self::media_url( isset( $collection->image ) ? $collection->image : null );
					if ( '' !== $image ) {
						$attachment = wp_easycart_product_writer::attachment( $image, 0, $name );
						if ( ! is_wp_error( $attachment ) && $attachment ) {
							$data['image'] = (string) wp_get_attachment_url( (int) $attachment );
						} else {
							$notes[] = __( 'Its picture could not be copied.', 'wp-easycart' );
						}
					}
					$category_id = wp_easycart_catalog_writer::save_category( $data );
					if ( is_wp_error( $category_id ) ) {
						$this->record(
							$job,
							'category',
							$id,
							'failed',
							array(
								'label'   => $name,
								'message' => $category_id->get_error_message(),
							)
						);
						continue;
					}
					$this->record(
						$job,
						'category',
						$id,
						'imported',
						array(
							'target_id' => (int) $category_id,
							'label'     => $name,
							'path'      => $path,
							'message'   => implode( ' ', $notes ),
						)
					);
				}
				$total = self::total( $page );
				if ( ! $items || count( $items ) < self::PAGE || $page_no * self::PAGE >= $total ) {
					return array(
						'cursor' => array( 'page' => $page_no + 1 ),
						'done'   => true,
						'count'  => $count,
						'total'  => $total,
					);
				}
				++$page_no;
			}
			return array(
				'cursor' => array( 'page' => $page_no ),
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * A slice that met SureCart's refusal: a short break ( 429 ) waits, anything else pauses the job with SureCart's words.
		 *
		 * @param WP_Error $error  Error.
		 * @param mixed    $cursor Cursor to keep.
		 * @return array
		 */
		private function failed_slice( $error, $cursor ) {
			$data = $error->get_error_data();
			if ( is_array( $data ) && ! empty( $data['wait'] ) ) {
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => 0,
					'wait'   => (int) $data['wait'],
				);
			}
			return array(
				'cursor' => $cursor,
				'done'   => false,
				'count'  => 0,
				'error'  => $error->get_error_message(),
			);
		}

		/**
		 * A media object's address ( an expanded media, a product media with its own url or its media ); a media given only by
		 * its id is asked for once.
		 *
		 * @param mixed $media Media object, product media, or id.
		 * @return string
		 */
		private function media_lookup( $media ) {
			$url = self::media_url( $media );
			if ( '' !== $url || ! is_string( $media ) || '' === $media ) {
				return $url;
			}
			$answer = $this->request( 'medias/' . rawurlencode( $media ), array( 'expose_for' => 3600 ) );
			return is_wp_error( $answer ) ? '' : self::media_url( $answer );
		}

		/**
		 * The address in a media or product media object ( '' when it has none ).
		 *
		 * @param mixed $media Media object, product media, or id.
		 * @return string
		 */
		private static function media_url( $media ) {
			if ( ! is_object( $media ) ) {
				return '';
			}
			if ( ! empty( $media->url ) && is_string( $media->url ) ) {
				return esc_url_raw( (string) $media->url );
			}
			if ( isset( $media->media ) && is_object( $media->media ) && ! empty( $media->media->url ) ) {
				return esc_url_raw( (string) $media->media->url );
			}
			return '';
		}

		/**
		 * A description as the editor keeps it: SureCart's HTML as it is, plain text in paragraphs.
		 *
		 * @param string $text Text.
		 * @return string
		 */
		private static function description_html( $text ) {
			$text = trim( (string) $text );
			if ( '' === $text ) {
				return '';
			}
			if ( wp_strip_all_tags( $text ) !== $text ) {
				return $text;
			}
			return trim( wpautop( esc_html( $text ) ) );
		}

		// ---- Products ----.

		/**
		 * Products, a page at a time ( oldest first, so a product added meanwhile goes to the end ).
		 *
		 * @param mixed $cursor   array( page, index ): the page and how many of its products were done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_products( $cursor, &$job, $deadline ) {
			$page_no = is_array( $cursor ) && isset( $cursor['page'] ) ? max( 1, (int) $cursor['page'] ) : 1;
			$index   = is_array( $cursor ) && isset( $cursor['index'] ) ? max( 0, (int) $cursor['index'] ) : 0;
			$count   = 0;
			$trial   = ! empty( $job['trial'] );
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					return array(
						'cursor' => array(
							'page'  => $page_no,
							'index' => $index,
						),
						'done'   => true,
						'count'  => $count,
					);
				}
				$query = array(
					'limit'    => self::BATCH,
					'page'     => $page_no,
					'archived' => 'false',
					'sort'     => 'created_at:asc',
					'expand'   => self::expand(),
				);
				if ( 'skip' === $this->field( $job['settings'], 'hidden', 'inactive' ) ) {
					$query['status'] = array( 'published' );
				}
				$page = $this->request( 'products', $query );
				if ( is_wp_error( $page ) ) {
					$slice          = $this->failed_slice(
						$page,
						array(
							'page'  => $page_no,
							'index' => $index,
						)
					);
					$slice['count'] = $count;
					return $slice;
				}
				$items = self::items( $page );
				$total = self::total( $page );
				$many  = count( $items );
				for ( $i = $index; $i < $many; $i++ ) {
					if ( ( $count > 0 && ! $this->time_left( $deadline ) ) || ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) ) {
						return array(
							'cursor' => array(
								'page'  => $page_no,
								'index' => $i,
							),
							'done'   => $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL,
							'count'  => $count,
						);
					}
					$item = $items[ $i ];
					try {
						$this->import_product( $item, $job );
					} catch ( \Throwable $e ) {
						$this->record(
							$job,
							'product',
							isset( $item->id ) ? (string) $item->id : 'unknown-' . $page_no . '-' . $i,
							'failed',
							array(
								'label'   => isset( $item->name ) ? (string) $item->name : '',
								'message' => $e->getMessage(),
							)
						);
					}
					++$count;
				}
				$index = 0;
				if ( ! $items || count( $items ) < self::BATCH || $page_no * self::BATCH >= $total ) {
					return array(
						'cursor' => array(
							'page'  => $page_no + 1,
							'index' => 0,
						),
						'done'   => true,
						'count'  => $count,
						'total'  => $trial ? min( wp_easycart_import::TRIAL, $total ) : $total,
					);
				}
				++$page_no;
			}
			return array(
				'cursor' => array(
					'page'  => $page_no,
					'index' => $index,
				),
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * A product's prices by kind, in SureCart's order: fixed ( one-time ), adhoc ( the customer names it ), recurring.
		 * Archived prices are left out.
		 *
		 * @param object $p SureCart product.
		 * @return array
		 */
		private static function price_plan( $p ) {
			$prices = array();
			foreach ( self::items( isset( $p->prices ) ? $p->prices : null ) as $price ) {
				if ( empty( $price->archived ) ) {
					$prices[] = $price;
				}
			}
			usort(
				$prices,
				function ( $a, $b ) {
					$pa = isset( $a->position ) && null !== $a->position ? (int) $a->position : PHP_INT_MAX;
					$pb = isset( $b->position ) && null !== $b->position ? (int) $b->position : PHP_INT_MAX;
					if ( $pa !== $pb ) {
						return $pa < $pb ? -1 : 1;
					}
					return strcmp( isset( $a->created_at ) ? (string) $a->created_at : '', isset( $b->created_at ) ? (string) $b->created_at : '' );
				}
			);
			$plan = array(
				'fixed'     => array(),
				'adhoc'     => array(),
				'recurring' => array(),
			);
			foreach ( $prices as $price ) {
				if ( ! empty( $price->recurring_interval ) ) {
					$plan['recurring'][] = $price;
				} elseif ( ! empty( $price->ad_hoc ) ) {
					$plan['adhoc'][] = $price;
				} else {
					$plan['fixed'][] = $price;
				}
			}
			return $plan;
		}

		/**
		 * A recurring price in words ( Monthly, Every 3 months, 6 payments … ).
		 *
		 * @param object $price SureCart price.
		 * @return string
		 */
		private static function interval_words( $price ) {
			$every = max( 1, (int) ( isset( $price->recurring_interval_count ) ? $price->recurring_interval_count : 1 ) );
			$unit  = isset( $price->recurring_interval ) ? strtolower( (string) $price->recurring_interval ) : 'month';
			$one   = array(
				'day'   => __( 'Daily', 'wp-easycart' ),
				'week'  => __( 'Weekly', 'wp-easycart' ),
				'month' => __( 'Monthly', 'wp-easycart' ),
				'year'  => __( 'Yearly', 'wp-easycart' ),
			);
			if ( 1 === $every && isset( $one[ $unit ] ) ) {
				$words = $one[ $unit ];
			} elseif ( 'day' === $unit ) {
				/* translators: %d: number of days. */
				$words = sprintf( __( 'Every %d days', 'wp-easycart' ), $every );
			} elseif ( 'week' === $unit ) {
				/* translators: %d: number of weeks. */
				$words = sprintf( __( 'Every %d weeks', 'wp-easycart' ), $every );
			} elseif ( 'year' === $unit ) {
				/* translators: %d: number of years. */
				$words = sprintf( __( 'Every %d years', 'wp-easycart' ), $every );
			} else {
				/* translators: %d: number of months. */
				$words = sprintf( __( 'Every %d months', 'wp-easycart' ), $every );
			}
			if ( ! empty( $price->recurring_period_count ) ) {
				/* translators: 1: how often ( Monthly ), 2: number of payments. */
				$words = sprintf( __( '%1$s, %2$d payments', 'wp-easycart' ), $words, (int) $price->recurring_period_count );
			}
			return $words;
		}

		/**
		 * The subscription columns of a recurring price.
		 *
		 * @param object $price SureCart price.
		 * @return array extra columns.
		 */
		private static function subscription_columns( $price ) {
			$periods  = array(
				'day'   => 'D',
				'week'  => 'W',
				'month' => 'M',
				'year'  => 'Y',
			);
			$unit     = isset( $price->recurring_interval ) ? strtolower( (string) $price->recurring_interval ) : 'month';
			$currency = isset( $price->currency ) ? (string) $price->currency : '';
			return array(
				'is_subscription_item'       => 1,
				'is_donation'                => 0,
				'subscription_bill_length'   => max( 1, (int) ( isset( $price->recurring_interval_count ) ? $price->recurring_interval_count : 1 ) ),
				'subscription_bill_period'   => isset( $periods[ $unit ] ) ? $periods[ $unit ] : 'M',
				'subscription_bill_duration' => max( 0, (int) ( isset( $price->recurring_period_count ) ? $price->recurring_period_count : 0 ) ),
				'trial_period_days'          => max( 0, (int) ( isset( $price->trial_duration_days ) ? $price->trial_duration_days : 0 ) ),
				'subscription_signup_fee'    => ! empty( $price->setup_fee_enabled ) ? self::money( isset( $price->setup_fee_amount ) ? $price->setup_fee_amount : 0, $currency ) : 0,
			);
		}

		/**
		 * A weight in the store's unit ( SureCart names each product's unit: lb, oz, kg, g ).
		 *
		 * @param mixed  $value Weight.
		 * @param string $unit  SureCart's unit.
		 * @return float|null
		 */
		private function weight( $value, $unit ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) || (float) $value < 0 ) {
				return null;
			}
			$kg    = array(
				'kg'  => 1,
				'g'   => 0.001,
				'lb'  => 0.45359237,
				'lbs' => 0.45359237,
				'oz'  => 0.028349523125,
			);
			$unit  = strtolower( (string) $unit );
			$store = $this->store_weight_unit();
			if ( ! isset( $kg[ $unit ] ) ) {
				return (float) $value;
			}
			return round( (float) $value * $kg[ $unit ] / $kg[ $store ], 4 );
		}

		/**
		 * The store's weight unit: kg, g, lbs or oz.
		 *
		 * @return string
		 */
		private function store_weight_unit() {
			$unit = class_exists( 'wp_easycart_packages' ) ? wp_easycart_packages::units()['weight'] : strtolower( (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' ) );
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
		 * A size in the store's unit ( inches or centimetres ).
		 *
		 * @param mixed  $value Size.
		 * @param string $unit  SureCart's unit.
		 * @return float|null
		 */
		private function dimension( $value, $unit ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) || (float) $value <= 0 ) {
				return null;
			}
			$cm   = array(
				'mm' => 0.1,
				'cm' => 1,
				'm'  => 100,
				'in' => 2.54,
				'ft' => 30.48,
				'yd' => 91.44,
			);
			$unit = strtolower( (string) $unit );
			$from = isset( $cm[ $unit ] ) ? $cm[ $unit ] : 2.54;
			return round( (float) $value * $from / ( get_option( 'ec_option_enable_metric_unit_display' ) ? 1 : 2.54 ), 4 );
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
		 * The product a SureCart id became before ( 0 = none, or deleted since ).
		 *
		 * @param array  $job       Job.
		 * @param string $source_id Source id.
		 * @return int
		 */
		private function mapped_product( $job, $source_id ) {
			global $wpdb;
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $source_id );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				return 0;
			}
			return (int) $existing;
		}

		/**
		 * Save a product, finding a free SKU when its own is taken.
		 *
		 * @param array  $data  Writer data.
		 * @param array  $notes Notes.
		 * @param string $sku   SureCart's SKU.
		 * @return int|WP_Error
		 */
		private function save_product( $data, &$notes, $sku ) {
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
				$notes['sku'] = sprintf( __( 'SureCart’s SKU %s uses characters WP EasyCart’s SKUs don’t, so it was not copied.', 'wp-easycart' ), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			return $product_id;
		}

		/**
		 * Import one product, and a subscription product for each recurring price it has besides its own ( D11 ).
		 *
		 * @param object $p   SureCart product.
		 * @param array  $job Job.
		 */
		private function import_product( $p, &$job ) {
			global $wpdb;
			$id       = (string) $p->id;
			$settings = $job['settings'];
			$label    = trim( wp_specialchars_decode( isset( $p->name ) ? (string) $p->name : '', ENT_QUOTES ) );
			$path     = self::old_path( 'product', $p );
			$notes    = array();

			if ( ! empty( $p->bundle ) || self::items( isset( $p->bundle_items ) ? $p->bundle_items : null ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'A bundle in SureCart: left out. WP EasyCart sells the products in it on their own.', 'wp-easycart' ),
					)
				);
				return;
			}

			/* Already in the store: imported before ( the map ), or a product with the same SKU. */
			$existing = $this->mapped_product( $job, $id );
			$sku      = isset( $p->sku ) ? trim( (string) $p->sku ) : '';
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
				$this->import_price_products( $p, $job, null, null );
				return;
			}
			if ( '' === $label ) {
				$this->record( $job, 'product', $id, 'failed', array( 'message' => __( 'A product without a name: left out.', 'wp-easycart' ) ) );
				return;
			}

			$plan     = self::price_plan( $p );
			$variants = self::items( isset( $p->variants ) ? $p->variants : null );
			$data     = $this->product_data( $p, $job, $notes );
			$extra    = $plan['recurring'];
			if ( $plan['fixed'] ) {
				$this->one_time_price( $data, $plan['fixed'], $variants, $notes );
				$data['extra'] = array_merge( $data['extra'], self::plain_columns() );
				if ( $plan['adhoc'] ) {
					$notes['adhoc'] = __( 'Its price the customer names was left out: WP EasyCart sells it at its set price.', 'wp-easycart' );
				}
			} elseif ( $plan['adhoc'] ) {
				$price             = $plan['adhoc'][0];
				$currency          = isset( $price->currency ) ? (string) $price->currency : '';
				$min               = isset( $price->ad_hoc_min_amount ) && null !== $price->ad_hoc_min_amount ? $price->ad_hoc_min_amount : ( isset( $price->amount ) ? $price->amount : 0 );
				$data['price']     = self::money( $min, $currency );
				$data['extra']     = array_merge(
					$data['extra'],
					self::plain_columns(),
					array( 'is_donation' => 1 )
				);
				$notes['donation'] = __( 'The customer names the price in SureCart: it is a donation product here, with the same smallest amount.', 'wp-easycart' );
			} elseif ( $plan['recurring'] ) {
				$price         = array_shift( $extra );
				$data['price'] = self::money( isset( $price->amount ) ? $price->amount : 0, isset( $price->currency ) ? (string) $price->currency : '' );
				$data['extra'] = array_merge( $data['extra'], self::subscription_columns( $price ) );
				if ( ! empty( $price->scratch_amount ) && (float) self::money( $price->scratch_amount, isset( $price->currency ) ? (string) $price->currency : '' ) > $data['price'] ) {
					$data['list_price'] = self::money( $price->scratch_amount, isset( $price->currency ) ? (string) $price->currency : '' );
				}
				$this->subscription_gate( $data, $notes );
			} else {
				$data['price']             = 0;
				$data['activate_in_store'] = false;
				unset( $notes['draft'] );
				$notes['price'] = __( 'It has no price in SureCart: it came in switched off. Give it a price before switching it on.', 'wp-easycart' );
			}

			$download = $this->download_file( $p, $notes );
			if ( '' !== $download ) {
				$data['extra']['is_download']        = 1;
				$data['extra']['download_file_name'] = $download;
			}
			if ( $existing ) {
				$data['product_id'] = $existing;
				unset( $data['post_slug'] ); /* an update never moves the product's page to another address */
			}
			$product_id = $this->save_product( $data, $notes, $sku );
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

			$this->save_options( $product_id, $p, $plan, $variants, $job, $notes );
			$images     = $this->save_images( $product_id, $p, $label, $notes );
			$categories = $this->save_categories( $product_id, $p, (bool) $existing, $job );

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
					'hash'      => md5( isset( $p->updated_at ) ? (string) $p->updated_at : '' ),
				)
			);
			$this->import_price_products(
				$p,
				$job,
				array(
					'data'       => $data,
					'images'     => $images,
					'categories' => $categories,
					'variants'   => count( $variants ),
				),
				$extra
			);
		}

		/**
		 * The columns that say a product is sold once ( an update of a product that was a subscription or a donation ).
		 *
		 * @return array
		 */
		private static function plain_columns() {
			return array(
				'is_subscription_item' => 0,
				'is_donation'          => 0,
			);
		}

		/**
		 * The one-time price: the product's own, or several as a Price variation set ( done in save_options() ); a variation's
		 * own price wins over them ( D11 ).
		 *
		 * @param array $data     Writer data.
		 * @param array $fixed    One-time prices.
		 * @param array $variants SureCart variations.
		 * @param array $notes    Notes.
		 */
		private function one_time_price( &$data, $fixed, $variants, &$notes ) {
			$currency = isset( $fixed[0]->currency ) ? (string) $fixed[0]->currency : '';
			$lowest   = null;
			foreach ( $fixed as $price ) {
				$amount = self::money( isset( $price->amount ) ? $price->amount : 0, $currency );
				if ( null === $lowest || $amount < $lowest ) {
					$lowest = $amount;
				}
			}
			$main          = $variants || count( $fixed ) < 2 ? $fixed[0] : null;
			$data['price'] = $main ? self::money( isset( $main->amount ) ? $main->amount : 0, $currency ) : (float) $lowest;
			$scratch       = $main && ! empty( $main->scratch_amount ) ? self::money( $main->scratch_amount, $currency ) : 0;
			if ( $scratch > $data['price'] ) {
				$data['list_price'] = $scratch;
			}
			if ( $variants && count( $fixed ) > 1 ) {
				/* translators: %d: number of prices. */
				$notes['prices'] = sprintf( _n( '%d more price was left out: its variations set their own prices.', '%d more prices were left out: its variations set their own prices.', count( $fixed ) - 1, 'wp-easycart' ), count( $fixed ) - 1 );
			}
		}

		/**
		 * A subscription sells through Stripe: without it the product comes in switched off.
		 *
		 * @param array $data  Writer data.
		 * @param array $notes Notes.
		 */
		private function subscription_gate( &$data, &$notes ) {
			if ( function_exists( 'wp_easycart_subscriptions_ready' ) && ! wp_easycart_subscriptions_ready() ) {
				$data['activate_in_store'] = false;
				unset( $notes['draft'] );
				$notes['stripe'] = __( 'A subscription: it came in switched off, since subscriptions sell through Stripe. Connect Stripe in Settings › Payments, then switch it on.', 'wp-easycart' );
			}
		}

		/**
		 * A subscription product for each recurring price besides the product's own ( D11 ): its name with the price's
		 * name or how often it bills, the product's pictures and categories.
		 *
		 * @param object     $p     SureCart product.
		 * @param array      $job   Job.
		 * @param array|null $main  The product as saved: data, images, categories, variants ( null = it was skipped ).
		 * @param array|null $extra Recurring prices ( null = work them out ).
		 */
		private function import_price_products( $p, &$job, $main, $extra ) {
			if ( null === $extra ) {
				$plan  = self::price_plan( $p );
				$extra = $plan['recurring'];
				if ( ! $plan['fixed'] && ! $plan['adhoc'] ) {
					array_shift( $extra );
				}
			}
			$label = trim( wp_specialchars_decode( isset( $p->name ) ? (string) $p->name : '', ENT_QUOTES ) );
			foreach ( (array) $extra as $price ) {
				$source_id = 'price:' . (string) $price->id;
				$title     = $label . ' – ' . ( ! empty( $price->name ) ? trim( wp_specialchars_decode( (string) $price->name, ENT_QUOTES ) ) : self::interval_words( $price ) );
				$existing  = $this->mapped_product( $job, $source_id );
				if ( null === $main || ( $existing && 'update' !== $this->field( $job['settings'], 'existing', 'skip' ) ) ) {
					$this->record(
						$job,
						'product',
						$source_id,
						'skipped',
						array(
							'target_id' => $existing,
							'label'     => $title,
							'created'   => false,
						)
					);
					continue;
				}
				$notes    = array();
				$currency = isset( $price->currency ) ? (string) $price->currency : '';
				$data     = $main['data'];
				unset( $data['product_id'], $data['post_slug'], $data['list_price'] );
				$data['title']             = $title;
				$data['price']             = self::money( isset( $price->amount ) ? $price->amount : 0, $currency );
				$data['activate_in_store'] = isset( $main['data']['activate_in_store'] ) ? (bool) $main['data']['activate_in_store'] : true;
				$data['extra']             = array_merge( $data['extra'], self::subscription_columns( $price ) );
				if ( ! empty( $price->scratch_amount ) && self::money( $price->scratch_amount, $currency ) > $data['price'] ) {
					$data['list_price'] = self::money( $price->scratch_amount, $currency );
				}
				$sku = isset( $data['model_number'] ) ? (string) $data['model_number'] : '';
				if ( '' !== $sku ) {
					$data['model_number'] = substr( $sku . '-' . sanitize_title( self::interval_words( $price ) ), 0, 255 );
				}
				$this->subscription_gate( $data, $notes );
				if ( $main['variants'] ) {
					$notes['variants'] = __( 'Its variations came across on the product sold once only.', 'wp-easycart' );
				}
				if ( $existing ) {
					$data['product_id'] = $existing;
				}
				$product_id = $this->save_product( $data, $notes, $sku );
				if ( is_wp_error( $product_id ) ) {
					$this->record(
						$job,
						'product',
						$source_id,
						'failed',
						array(
							'label'   => $title,
							'message' => $product_id->get_error_message(),
						)
					);
					continue;
				}
				if ( $main['images'] ) {
					wp_easycart_product_writer::set_images( (int) $product_id, $main['images'] );
				}
				if ( $main['categories'] ) {
					wp_easycart_product_writer::set_categories( (int) $product_id, $main['categories'] );
				}
				$notes['from'] = __( 'A recurring price of a SureCart product: a subscription product of its own.', 'wp-easycart' );
				$this->record(
					$job,
					'product',
					$source_id,
					$existing ? 'updated' : 'imported',
					array(
						'target_id' => (int) $product_id,
						'label'     => $title,
						'message'   => implode( ' ', array_filter( $notes ) ),
					)
				);
			}
		}

		/**
		 * The product's columns for the writer ( its price comes from its prices ).
		 *
		 * @param object $p     SureCart product.
		 * @param array  $job   Job.
		 * @param array  $notes Notes.
		 * @return array
		 */
		private function product_data( $p, &$job, &$notes ) {
			$stock   = ! empty( $p->stock_enabled );
			$enabled = ! isset( $p->status ) || 'draft' !== (string) $p->status;
			$amount  = isset( $p->available_stock ) && null !== $p->available_stock ? $p->available_stock : ( isset( $p->stock ) ? $p->stock : 0 );
			$data    = array(
				'title'               => trim( wp_specialchars_decode( (string) $p->name, ENT_QUOTES ) ),
				'description'         => self::description_html( isset( $p->description ) ? (string) $p->description : '' ),
				'model_number'        => isset( $p->sku ) ? trim( (string) $p->sku ) : '',
				'price'               => 0,
				'list_price'          => 0,
				'is_shippable'        => ! empty( $p->shipping_enabled ),
				'is_taxable'          => ! isset( $p->tax_enabled ) || ! empty( $p->tax_enabled ),
				'activate_in_store'   => $enabled,
				'show_stock_quantity' => $stock,
				'stock_quantity'      => $stock ? max( 0, (int) $amount ) : 0,
				'extra'               => array(
					'use_customer_reviews' => 1,
					'allow_backorders'     => ( $stock && ! empty( $p->allow_out_of_stock_purchases ) ) ? 1 : 0,
				),
			);
			if ( ! $enabled ) {
				$notes['draft'] = __( 'A draft in SureCart: switched off here.', 'wp-easycart' );
			}
			$weight = $this->weight( isset( $p->weight ) ? $p->weight : null, isset( $p->weight_unit ) ? (string) $p->weight_unit : '' );
			if ( null !== $weight && $weight > 0 ) {
				$data['weight'] = $weight;
			}
			if ( isset( $p->dimensions ) && is_object( $p->dimensions ) ) {
				foreach ( array( 'length', 'width', 'height' ) as $key ) {
					$value = $this->dimension( isset( $p->dimensions->$key ) ? $p->dimensions->$key : null, isset( $p->dimensions->unit ) ? (string) $p->dimensions->unit : 'in' );
					if ( null !== $value ) {
						$data[ $key ] = $value;
					}
				}
			}
			if ( ! empty( $p->slug ) ) {
				$data['post_slug'] = sanitize_title( (string) $p->slug );
			}
			if ( isset( $p->purchase_limit ) && (int) $p->purchase_limit > 0 ) {
				$data['extra']['max_purchase_quantity'] = (int) $p->purchase_limit;
			}
			if ( ! empty( $p->hs_code ) ) {
				$data['extra']['hs_code'] = substr( preg_replace( '/[^0-9.]/', '', (string) $p->hs_code ), 0, 20 );
			}
			if ( ! empty( $p->country_of_origin ) && preg_match( '/^[A-Za-z]{2}$/', (string) $p->country_of_origin ) ) {
				$data['extra']['country_of_origin'] = strtoupper( (string) $p->country_of_origin );
			}
			$data['manufacturer_id'] = $this->default_manufacturer( $job );
			if ( ! empty( $p->licensing_enabled ) ) {
				$notes['licenses'] = __( 'SureCart hands out license keys for it: WP EasyCart has none, so they did not come across.', 'wp-easycart' );
			}
			return $data;
		}

		/**
		 * The manufacturer for a product: the store's first one, else one named after the SureCart store.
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
				$name = (string) self::saved()['name'];
				if ( '' === trim( $name ) ) {
					$name = function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : '';
				}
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
		 * The product's first download, copied into the store's downloads folder. Its address is SureCart's file address
		 * ( a public one, or one SureCart hands out for an hour ); the token is never sent with it.
		 *
		 * @param object $p     SureCart product.
		 * @param array  $notes Notes.
		 * @return string The stored file name, '' when there is none or it could not be copied.
		 */
		private function download_file( $p, &$notes ) {
			$downloads = array();
			foreach ( self::items( isset( $p->downloads ) ? $p->downloads : null ) as $download ) {
				if ( empty( $download->archived ) ) {
					$downloads[] = $download;
				}
			}
			if ( ! $downloads ) {
				return '';
			}
			$first = $downloads[0];
			$url   = ! empty( $first->url ) ? esc_url_raw( (string) $first->url ) : '';
			$name  = ! empty( $first->name ) ? (string) $first->name : '';
			if ( '' === $url && isset( $first->media ) ) {
				$url = $this->media_lookup( $first->media );
				if ( '' === $name && is_object( $first->media ) && ! empty( $first->media->filename ) ) {
					$name = (string) $first->media->filename;
				}
			}
			if ( count( $downloads ) > 1 ) {
				/* translators: %d: number of files. */
				$notes['files'] = sprintf( __( 'Only the first of %d download files came across.', 'wp-easycart' ), count( $downloads ) );
			}
			if ( '' === $url ) {
				$notes['download'] = __( 'Its download file could not be read from SureCart: add it to the product again.', 'wp-easycart' );
				return '';
			}
			$stored = wp_easycart_product_writer::store_download( $url, $name );
			if ( is_wp_error( $stored ) ) {
				/* translators: %s: why. */
				$notes['download'] = sprintf( __( 'The download file did not come across ( %s ): add it to the product again.', 'wp-easycart' ), $stored->get_error_message() );
				return '';
			}
			return (string) $stored;
		}

		/**
		 * The product's variation sets and variations: SureCart's options with their variations, or several one-time prices as
		 * a Price set.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          SureCart product.
		 * @param array  $plan       price_plan().
		 * @param array  $variants   SureCart variations.
		 * @param array  $job        Job.
		 * @param array  $notes      Notes.
		 */
		private function save_options( $product_id, $p, $plan, $variants, &$job, &$notes ) {
			$sets  = array();
			$slots = array();
			$names = array();
			foreach ( self::items( isset( $p->variant_options ) ? $p->variant_options : null ) as $option ) {
				$names[] = $option;
			}
			if ( ! $names && $variants && ! empty( $variants[0]->option_names ) ) {
				/* No option list came with the product: the names its variations carry. */
				foreach ( array_values( (array) $variants[0]->option_names ) as $position => $option_name ) {
					$names[] = (object) array(
						'name'     => (string) $option_name,
						'position' => $position,
						'values'   => array(),
					);
				}
			}
			usort(
				$names,
				function ( $a, $b ) {
					return (int) ( isset( $a->position ) ? $a->position : 0 ) - (int) ( isset( $b->position ) ? $b->position : 0 );
				}
			);
			if ( $variants ) {
				foreach ( $names as $n => $option ) {
					if ( $n >= 3 ) {
						break;
					}
					$name   = isset( $option->name ) ? trim( wp_specialchars_decode( (string) $option->name, ENT_QUOTES ) ) : '';
					$values = array();
					foreach ( isset( $option->values ) ? (array) $option->values : array() as $value ) {
						$value = trim( wp_specialchars_decode( (string) $value, ENT_QUOTES ) );
						if ( '' !== $value && ! in_array( $value, $values, true ) ) {
							$values[] = $value;
						}
					}
					/* Values the option list leaves out, read from the variations. */
					foreach ( $variants as $variant ) {
						$key   = 'option_' . ( $n + 1 );
						$value = isset( $variant->$key ) ? trim( wp_specialchars_decode( (string) $variant->$key, ENT_QUOTES ) ) : '';
						if ( '' !== $value && ! in_array( $value, $values, true ) ) {
							$values[] = $value;
						}
					}
					if ( '' === $name || ! $values ) {
						continue;
					}
					$items = array();
					foreach ( $values as $value ) {
						$items[] = array(
							'key'   => $value,
							'name'  => $value,
							'price' => 0,
						);
					}
					$sets[]      = array(
						'name'  => $name,
						'label' => $name,
						'type'  => 'basic-combo',
						'items' => $items,
					);
					$slots[ $n ] = count( $sets );
				}
			} elseif ( count( $plan['fixed'] ) > 1 ) {
				$currency = isset( $plan['fixed'][0]->currency ) ? (string) $plan['fixed'][0]->currency : '';
				$lowest   = null;
				foreach ( $plan['fixed'] as $price ) {
					$amount = self::money( isset( $price->amount ) ? $price->amount : 0, $currency );
					$lowest = ( null === $lowest || $amount < $lowest ) ? $amount : $lowest;
				}
				$items = array();
				foreach ( $plan['fixed'] as $price ) {
					$amount  = self::money( isset( $price->amount ) ? $price->amount : 0, $currency );
					$name    = ! empty( $price->name ) ? trim( wp_specialchars_decode( (string) $price->name, ENT_QUOTES ) ) : number_format( $amount, 2 );
					$items[] = array(
						'key'   => isset( $price->id ) ? (string) $price->id : $name,
						'name'  => $name,
						'price' => round( $amount - (float) $lowest, 2 ),
					);
				}
				$sets[]             = array(
					'name'  => __( 'Price', 'wp-easycart' ),
					'label' => __( 'Price', 'wp-easycart' ),
					'type'  => 'basic-combo',
					'items' => $items,
				);
				$notes['price_set'] = __( 'Its prices came across as a Price choice.', 'wp-easycart' );
			}
			$saved = wp_easycart_product_writer::save_options( $product_id, $sets );
			if ( is_wp_error( $saved ) ) {
				$notes['variations'] = $saved->get_error_message();
				return;
			}
			if ( $sets && $slots && $variants ) {
				$this->save_variations( $product_id, $p, $variants, $slots, $saved, $job, $notes );
			}
		}

		/**
		 * SureCart's variations as the product's variations: SKU, price, stock, weight, picture; combinations SureCart has
		 * none for are switched off.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          SureCart product.
		 * @param array  $variants   SureCart variations.
		 * @param array  $slots      Option index ( 0–2 ) => EasyCart slot ( 1–3 ).
		 * @param array  $saved      wp_easycart_product_writer::save_options() answer.
		 * @param array  $job        Job.
		 * @param array  $notes      Notes.
		 */
		private function save_variations( $product_id, $p, $variants, $slots, $saved, &$job, &$notes ) {
			global $wpdb;
			$tracked   = ! empty( $p->stock_enabled );
			$rows      = array();
			$unmatched = 0;
			$per       = false;
			$images    = array();
			foreach ( self::items( isset( $p->product_medias ) ? $p->product_medias : null ) as $media ) {
				if ( isset( $media->variant ) ) {
					$variant_id = is_object( $media->variant ) ? ( isset( $media->variant->id ) ? (string) $media->variant->id : '' ) : (string) $media->variant;
					$url        = self::media_url( $media );
					if ( '' !== $variant_id && '' !== $url && ! isset( $images[ $variant_id ] ) ) {
						$images[ $variant_id ] = $url;
					}
				}
			}
			foreach ( $variants as $variant ) {
				$items = array();
				foreach ( $slots as $n => $slot ) {
					$key   = 'option_' . ( $n + 1 );
					$value = isset( $variant->$key ) ? trim( wp_specialchars_decode( (string) $variant->$key, ENT_QUOTES ) ) : '';
					$map   = isset( $saved['items'][ $slot ] ) ? (array) $saved['items'][ $slot ] : array();
					$found = isset( $map[ $value ] ) ? (int) $map[ $value ] : 0;
					if ( ! $found ) {
						foreach ( $map as $item_key => $item_id ) {
							if ( 0 === strcasecmp( (string) $item_key, $value ) ) {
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
				$own_stock = $tracked && ( ! isset( $variant->stock_enabled ) || null === $variant->stock_enabled || ! empty( $variant->stock_enabled ) );
				$amount    = isset( $variant->available_stock ) && null !== $variant->available_stock ? $variant->available_stock : ( isset( $variant->stock ) ? $variant->stock : 0 );
				if ( $own_stock ) {
					$per = true;
				}
				$row = array(
					'items'    => $items,
					'sku'      => isset( $variant->sku ) ? (string) $variant->sku : '',
					'enabled'  => true,
					'tracking' => $own_stock,
					'quantity' => $own_stock ? max( 0, (int) $amount ) : 0,
				);
				if ( isset( $variant->amount ) && null !== $variant->amount && is_numeric( $variant->amount ) ) {
					$row['price'] = self::money( $variant->amount, isset( $variant->currency ) ? (string) $variant->currency : '' );
				}
				if ( isset( $variant->weight ) && is_numeric( $variant->weight ) ) {
					$weight = $this->weight( $variant->weight, ! empty( $variant->weight_unit ) ? (string) $variant->weight_unit : ( isset( $p->weight_unit ) ? (string) $p->weight_unit : '' ) );
					if ( null !== $weight && $weight > 0 ) {
						$row['weight'] = $weight;
					}
				}
				$image = isset( $variant->image ) ? $this->media_lookup( $variant->image ) : '';
				if ( '' === $image && isset( $variant->id ) && isset( $images[ (string) $variant->id ] ) ) {
					$image = $images[ (string) $variant->id ];
				}
				if ( '' !== $image ) {
					$row['image'] = $image;
				}
				$rows[] = $row;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_optionitem_quantity_tracking = %d WHERE product_id = %d', $per ? 1 : 0, $product_id ) );
			$saved_rows = wp_easycart_product_writer::save_variants( $product_id, $rows, array( 'rollup' => $per ) );
			$keep       = array_map( 'intval', array_values( $saved_rows ) );
			if ( $keep ) {
				$off = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemquantity WHERE product_id = %d AND is_enabled = 1 AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemquantity SET is_enabled = 0 WHERE product_id = %d AND optionitemquantity_id NOT IN ( ' . implode( ',', $keep ) . ' )', $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- (int) ids.
				if ( $off ) {
					/* translators: %d: number of combinations. */
					$notes['combinations'] = sprintf( _n( '%d choice combination SureCart has no variation for was switched off: switch it on in Options & variants if you sell it.', '%d choice combinations SureCart has no variation for were switched off: switch them on in Options & variants if you sell them.', $off, 'wp-easycart' ), $off );
				}
			}
			if ( $unmatched ) {
				/* translators: %d: number of variations. */
				$notes['unmatched'] = sprintf( _n( '%d variation uses a choice the product no longer has and was left out.', '%d variations use a choice the product no longer has and were left out.', $unmatched, 'wp-easycart' ), $unmatched );
			}
			if ( $per ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_stock_quantity = 0 WHERE product_id = %d', $product_id ) );
				wp_easycart_product_writer::rollup_stock( $product_id );
			}
		}

		/**
		 * The product's gallery ( its featured picture first, then SureCart's order ), copied into the media library once, with
		 * its alt text.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          SureCart product.
		 * @param string $label      Its name.
		 * @param array  $notes      Notes.
		 * @return int[] Attachment ids.
		 */
		private function save_images( $product_id, $p, $label, &$notes ) {
			$medias   = self::items( isset( $p->product_medias ) ? $p->product_medias : null );
			$featured = isset( $p->featured_product_media ) ? ( is_object( $p->featured_product_media ) ? ( isset( $p->featured_product_media->id ) ? (string) $p->featured_product_media->id : '' ) : (string) $p->featured_product_media ) : '';
			usort(
				$medias,
				function ( $a, $b ) use ( $featured ) {
					$fa = ( '' !== $featured && isset( $a->id ) && (string) $a->id === $featured ) ? 0 : 1;
					$fb = ( '' !== $featured && isset( $b->id ) && (string) $b->id === $featured ) ? 0 : 1;
					if ( $fa !== $fb ) {
						return $fa - $fb;
					}
					return (int) ( isset( $a->position ) ? $a->position : 0 ) - (int) ( isset( $b->position ) ? $b->position : 0 );
				}
			);
			$ids    = array();
			$failed = 0;
			foreach ( $medias as $media ) {
				$url = self::media_url( $media );
				if ( '' === $url && isset( $media->media ) ) {
					$url = $this->media_lookup( $media->media );
				}
				if ( '' === $url ) {
					++$failed;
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
				$alt   = isset( $media->alt ) && is_string( $media->alt ) ? trim( wp_strip_all_tags( $media->alt ) ) : '';
				if ( '' === $alt && isset( $media->media->alt ) && is_string( $media->media->alt ) ) {
					$alt = trim( wp_strip_all_tags( $media->media->alt ) );
				}
				if ( '' !== $alt && '' === (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) {
					update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
				}
			}
			if ( $ids ) {
				wp_easycart_product_writer::set_images( $product_id, $ids );
			}
			if ( $failed ) {
				/* translators: %d: number of pictures. */
				$notes['images'] = sprintf( _n( '%d picture could not be copied from SureCart.', '%d pictures could not be copied from SureCart.', $failed, 'wp-easycart' ), $failed );
			}
			return $ids;
		}

		/**
		 * The product's categories from its collections ( an update keeps the categories the store added itself ).
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          SureCart product.
		 * @param bool   $existing   An update.
		 * @param array  $job        Job.
		 * @return int[] The categories it has now.
		 */
		private function save_categories( $product_id, $p, $existing, &$job ) {
			global $wpdb;
			$category_ids = array();
			$collections  = isset( $p->product_collections ) ? $p->product_collections : null;
			$list         = self::items( $collections );
			if ( ! $list && is_array( $collections ) ) {
				$list = $collections; /* ids only */
			}
			foreach ( $list as $collection ) {
				$id             = is_object( $collection ) ? ( isset( $collection->id ) ? (string) $collection->id : '' ) : (string) $collection;
				$category_ids[] = '' !== $id ? wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $id ) : 0;
			}
			$category_ids = array_values( array_unique( array_filter( array_map( 'intval', $category_ids ) ) ) );
			if ( ! $category_ids && ! $existing ) {
				return array();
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
			$all = array_values( array_unique( array_merge( $category_ids, $keep ) ) );
			wp_easycart_product_writer::set_categories( $product_id, $all );
			return $all;
		}
	}

endif;
