<?php
/**
 * WP EasyCart — import from Ecwid ( 6.0.9 ).
 *
 * Reads an Ecwid store through Ecwid's REST API ( https://app.ecwid.com/api/v3/{storeId}/, Authorization: Bearer ) and writes
 * through wp_easycart_product_writer, wp_easycart_catalog_writer and wp_easycart_review_writer, so every product hook fires.
 * Plan and decisions D1–D13 ( Matt, 2026-11-22: as recommended ).
 *
 * - The key ( D2, D3 ): the connection Ecwid's own WordPress plugin saved on this site ( site_connection(): option
 *   ecwid_oauth_token, encrypted by Ecwid 7.x with this site's SECURE_AUTH_KEY, read each time and never copied ), once the
 *   merchant chose "Use this connection"; or a Store ID and Secret token pasted on the Import page ( option OPTION, autoload
 *   off, kept until Disconnect so a rerun can update prices and stock ). Keys work on Ecwid's Venture, Business and Unlimited
 *   plans. Ecwid's plugin connection cannot read reviews.
 * - Categories keep their tree ( hidden ones come in switched off ). Products: title, SKU, descriptions, prices, cost, stock
 *   ( unlimited = not counted, preorders = backorders ), weight and size in the store's units, ships, taxable, purchase
 *   limits, the gallery ( copied into the media library once ), brand ( a manufacturer ), UPC ( Search & AI's GTIN ), the other
 *   attributes shown as specifications, the first digital file, volume prices ( Pro, else noted ). Dropdown, radio and swatch
 *   options become variation sets ( D4: their choices add their price; a percent becomes an amount ), Ecwid's variations
 *   become variations ( combinations Ecwid has none for are switched off ); checkbox, text, date and file options become the
 *   product's own modifiers and questions ( D5 ). Gift cards, subscriptions and name-your-price products come in switched off
 *   with a note ( D12 ). Related products and reviews ( D6 ) after every product.
 * - Old addresses ( D8 ): every product and category records its clean address ( asked with the store page as baseUrl ), and
 *   find_redirect() answers the importer's 404 lookup for /store/Name-p123 and -c123 whatever the name. Hash links
 *   ( #!/Name/p/123 ) never reach the server: wp_easycart_import_ecwid_site prints a few lines of script on the old store page
 *   that hand the fragment over as ?wpec_ecwid=, and old crawler links ( ?_escaped_fragment_= ) are read on the server.
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_ecwid' ) ) :

	/**
	 * Ecwid source.
	 */
	class wp_easycart_import_ecwid extends wp_easycart_import_source {

		const API          = 'https://app.ecwid.com/api/v3/';
		const OPTION       = 'wp_easycart_import_ecwid';
		const BASES_OPTION = 'wp_easycart_import_ecwid_bases';
		const PAGE         = 100;
		const BATCH        = 20;
		const PLUGIN       = 'ecwid-shopping-cart/ecwid-shopping-cart.php';
		const DEMO_STORES  = array( 1003, 13433173 );

		/**
		 * The answer of detect() for this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * The store profile for this request.
		 *
		 * @var object|null
		 */
		private $profile = null;

		/**
		 * Hooks: the old addresses ( any request ).
		 */
		public static function init() {
			add_filter( 'wp_easycart_import_redirect', array( __CLASS__, 'find_redirect' ), 10, 3 );
			add_action( 'template_redirect', array( __CLASS__, 'hash_redirect' ), 0 );
		}

		/**
		 * Source id.
		 *
		 * @return string
		 */
		public function id() {
			return 'ecwid';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Ecwid';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products, variations, categories and reviews from your Ecwid store.', 'wp-easycart' );
		}

		// ---- The connection ----.

		/**
		 * What the Import page saved: store_id, token ( a pasted key; '' when the site's Ecwid plugin connection is used ), via
		 * key | site, name ( the store's name ), checked.
		 *
		 * @return array
		 */
		public static function saved() {
			$saved = get_option( self::OPTION );
			return wp_parse_args(
				is_array( $saved ) ? $saved : array(),
				array(
					'store_id' => 0,
					'token'    => '',
					'via'      => '',
					'name'     => '',
					'checked'  => 0,
				)
			);
		}

		/**
		 * Ecwid's plugin is on this site ( installed ).
		 *
		 * @return bool
		 */
		public static function plugin_installed() {
			return defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN );
		}

		/**
		 * Ecwid's plugin is switched on.
		 *
		 * @return bool
		 */
		public static function plugin_active() {
			if ( defined( 'ECWID_PLUGIN_DIR' ) ) {
				return true;
			}
			$active = (array) get_option( 'active_plugins', array() );
			return in_array( self::PLUGIN, $active, true );
		}

		/**
		 * The store id Ecwid's plugin is connected to ( 0 = none, or one of Ecwid's demo stores ).
		 *
		 * @return int
		 */
		public static function site_store_id() {
			$id = (int) trim( (string) get_option( 'ecwid_store_id', '' ) );
			return ( $id > 0 && ! in_array( $id, self::DEMO_STORES, true ) ) ? $id : 0;
		}

		/**
		 * The connection Ecwid's plugin made on this site, read the way Ecwid 7.x reads it ( lib/ecwid_api_v3.php _load_token() ):
		 * a 64-character value is AES-CBC with this site's SECURE_AUTH_KEY, the IV the first 16 characters of
		 * md5( SECURE_AUTH_SALT . ecwid_store_id ); any other value is the token as it is.
		 *
		 * @return array|null store_id, token.
		 */
		public static function site_connection() {
			$store_id = self::site_store_id();
			$stored   = (string) get_option( 'ecwid_oauth_token', '' );
			if ( ! $store_id || '' === $stored ) {
				return null;
			}
			$token = $stored;
			if ( 64 === strlen( $stored ) ) {
				$token = self::decrypt( $stored );
				if ( '' === $token || $token === $stored ) {
					return null;
				}
			}
			$token = trim( $token );
			if ( '' === $token || ! preg_match( '/^[A-Za-z0-9_\-]+$/', $token ) ) {
				return null;
			}
			return array(
				'store_id' => $store_id,
				'token'    => $token,
			);
		}

		/**
		 * Ecwid's stored token, decrypted ( '' when it can't be ).
		 *
		 * @param string $stored The option's value.
		 * @return string
		 */
		private static function decrypt( $stored ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				return '';
			}
			$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Ecwid's own storage format.
			if ( false === $raw || '' === $raw ) {
				return '';
			}
			/* Ecwid falls back to these words when wp-config.php has no keys. */
			$key  = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : 'SECURE_AUTH_KEY';
			$salt = defined( 'SECURE_AUTH_SALT' ) ? (string) SECURE_AUTH_SALT : 'SECURE_AUTH_SALT';
			/* phpseclib's AES: the key's length picks AES-128, -192 or -256; a short key is padded with nulls, a long one cut. */
			$length = strlen( $key ) <= 16 ? 16 : ( strlen( $key ) <= 24 ? 24 : 32 );
			$key    = str_pad( substr( $key, 0, $length ), $length, "\0" );
			$iv     = substr( md5( $salt . get_option( 'ecwid_store_id' ) ), 0, 16 );
			$plain  = openssl_decrypt( $raw, 'aes-' . ( $length * 8 ) . '-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return is_string( $plain ) ? $plain : '';
		}

		/**
		 * The key in use: store_id, token, via ( key | site ); null when there is none.
		 *
		 * @return array|null
		 */
		public static function connection() {
			$saved = self::saved();
			if ( 'key' === $saved['via'] && (int) $saved['store_id'] > 0 && '' !== (string) $saved['token'] ) {
				return array(
					'store_id' => (int) $saved['store_id'],
					'token'    => (string) $saved['token'],
					'via'      => 'key',
				);
			}
			if ( 'site' === $saved['via'] ) {
				$site = self::site_connection();
				if ( $site && (int) $site['store_id'] === (int) $saved['store_id'] ) {
					$site['via'] = 'site';
					return $site;
				}
			}
			return null;
		}

		/**
		 * The Ecwid store the map rows belong to.
		 *
		 * @return string
		 */
		public function site() {
			$connection = self::connection();
			$store_id   = $connection ? (int) $connection['store_id'] : (int) self::saved()['store_id'];
			return 'store:' . ( $store_id > 0 ? $store_id : 'none' );
		}

		/**
		 * A store number as Ecwid's control panel prints it ( 13 482 917 ).
		 *
		 * @param int $store_id Store.
		 * @return string
		 */
		private static function store_number( $store_id ) {
			return trim( strrev( chunk_split( strrev( (string) (int) $store_id ), 3, ' ' ) ) );
		}

		/**
		 * What the Import page asks before it can read Ecwid ( wp_easycart_import_source::connect_form() ).
		 *
		 * @param array $detect From detect().
		 * @return array|null
		 */
		public function connect_form( $detect ) {
			if ( ! empty( $detect['available'] ) || ( ! empty( $detect['connected'] ) && empty( $detect['refused'] ) ) ) {
				return null;
			}
			$site = self::site_connection();
			$form = array(
				'title'  => __( 'Connect your Ecwid store', 'wp-easycart' ),
				'intro'  => __( 'WP EasyCart reads your catalog through Ecwid’s API. It only reads: nothing changes in Ecwid.', 'wp-easycart' ),
				'site'   => null,
				'fields' => array(
					array(
						'key'         => 'store_id',
						'type'        => 'text',
						'label'       => __( 'Store ID', 'wp-easycart' ),
						'help'        => __( 'The number at the foot of any page of your Ecwid control panel.', 'wp-easycart' ),
						'placeholder' => '13482917',
						'value'       => (int) self::saved()['store_id'] > 0 ? (string) (int) self::saved()['store_id'] : ( $site ? (string) $site['store_id'] : '' ),
						'inputmode'   => 'numeric',
					),
					array(
						'key'         => 'token',
						'type'        => 'secret',
						'label'       => __( 'Secret token', 'wp-easycart' ),
						'help'        => __( 'In Ecwid, open my.ecwid.com/#develop-apps, open your custom app’s Details and copy the Secret token. Add “Read reviews” to its permissions to bring your reviews too.', 'wp-easycart' ),
						'placeholder' => 'secret_…',
						'value'       => '',
					),
				),
				'button' => __( 'Connect', 'wp-easycart' ),
				'note'   => __( 'Keys work on Ecwid’s Venture, Business and Unlimited plans.', 'wp-easycart' ),
				'help'   => array(
					'label' => __( 'Open my Ecwid apps', 'wp-easycart' ),
					'url'   => 'https://my.ecwid.com/#develop-apps',
				),
			);
			if ( $site ) {
				$form['site'] = array(
					/* translators: %s: Ecwid store number. */
					'title'  => sprintf( __( 'Your Ecwid store %s is connected to this site', 'wp-easycart' ), self::store_number( $site['store_id'] ) ),
					'text'   => __( 'WP EasyCart can read your catalog with the connection your Ecwid plugin made. It only reads: nothing changes in Ecwid. Reviews need a key of your own.', 'wp-easycart' ),
					'button' => __( 'Use this connection', 'wp-easycart' ),
					'other'  => __( 'Use a different key', 'wp-easycart' ),
				);
			}
			if ( ! empty( $detect['refused'] ) && ! empty( $detect['status'] ) ) {
				$form['error'] = (string) $detect['status'];
			}
			return $form;
		}

		/**
		 * Connect: the site's Ecwid plugin connection ( use_site ), or a Store ID and Secret token. Checked with Ecwid first.
		 *
		 * @param array $values use_site, store_id, token.
		 * @return array|WP_Error message.
		 */
		public function connect( $values ) {
			$values = (array) $values;
			if ( ! empty( $values['use_site'] ) ) {
				$site = self::site_connection();
				if ( ! $site ) {
					return new WP_Error( 'wp_easycart_ecwid_site', __( 'Ecwid’s plugin is no longer connected to a store on this site. Connect with a key instead.', 'wp-easycart' ) );
				}
				$profile = $this->request( 'profile', array( 'responseFields' => 'generalInfo(storeId),settings(storeName),account(accountName)' ), $site );
				if ( is_wp_error( $profile ) ) {
					return $profile;
				}
				update_option(
					self::OPTION,
					array(
						'store_id' => (int) $site['store_id'],
						'token'    => '',
						'via'      => 'site',
						'name'     => self::store_name( $profile ),
						'checked'  => time(),
					),
					false
				);
				$this->forget();
				return array( 'message' => __( 'Connected with your Ecwid plugin’s connection.', 'wp-easycart' ) );
			}
			$store_id = isset( $values['store_id'] ) ? (int) preg_replace( '/\D+/', '', (string) $values['store_id'] ) : 0;
			$token    = isset( $values['token'] ) ? trim( preg_replace( '/\s+/', '', (string) $values['token'] ) ) : '';
			if ( $store_id <= 0 ) {
				return new WP_Error( 'wp_easycart_ecwid_store_id', __( 'Enter your Ecwid Store ID: the number at the foot of any page of your Ecwid control panel.', 'wp-easycart' ), array( 'field' => 'store_id' ) );
			}
			if ( '' === $token ) {
				return new WP_Error( 'wp_easycart_ecwid_token', __( 'Paste your custom app’s Secret token.', 'wp-easycart' ), array( 'field' => 'token' ) );
			}
			if ( 0 === strpos( $token, 'public_' ) ) {
				return new WP_Error( 'wp_easycart_ecwid_public', __( 'That is the Public token. Copy the Secret token from the same page ( it starts with secret_ ).', 'wp-easycart' ), array( 'field' => 'token' ) );
			}
			if ( ! preg_match( '/^[A-Za-z0-9_\-]{8,200}$/', $token ) ) {
				return new WP_Error( 'wp_easycart_ecwid_token', __( 'That doesn’t look like a Secret token. Copy it again from your custom app’s Details.', 'wp-easycart' ), array( 'field' => 'token' ) );
			}
			$connection = array(
				'store_id' => $store_id,
				'token'    => $token,
			);
			$profile    = $this->request( 'profile', array( 'responseFields' => 'generalInfo(storeId),settings(storeName),account(accountName)' ), $connection );
			if ( is_wp_error( $profile ) ) {
				return $profile;
			}
			update_option(
				self::OPTION,
				array(
					'store_id' => $store_id,
					'token'    => $token,
					'via'      => 'key',
					'name'     => self::store_name( $profile ),
					'checked'  => time(),
				),
				false
			);
			$this->forget();
			return array( 'message' => __( 'Connected to your Ecwid store.', 'wp-easycart' ) );
		}

		/**
		 * Forget the saved key ( the site's Ecwid plugin connection is never touched ).
		 *
		 * @return array message.
		 */
		public function disconnect() {
			$connection = self::connection();
			delete_option( self::OPTION );
			if ( $connection ) {
				delete_transient( self::counts_key( $connection ) );
			}
			$this->forget();
			return array( 'message' => __( 'Disconnected from Ecwid. Your imported products stay.', 'wp-easycart' ) );
		}

		/**
		 * Forget what this request read.
		 */
		public function forget() {
			$this->detected = null;
			$this->profile  = null;
		}

		/**
		 * The store's name from its profile.
		 *
		 * @param object $profile Profile.
		 * @return string
		 */
		private static function store_name( $profile ) {
			if ( isset( $profile->settings->storeName ) && '' !== trim( (string) $profile->settings->storeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				return sanitize_text_field( (string) $profile->settings->storeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			}
			if ( isset( $profile->account->accountName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				return sanitize_text_field( (string) $profile->account->accountName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			}
			return '';
		}

		// ---- Ecwid's API ----.

		/**
		 * One request to Ecwid's API.
		 *
		 * @param string     $path       Path below the store ( products, categories, profile … ).
		 * @param array      $query      Query arguments.
		 * @param array|null $connection store_id, token ( null = the one in use ).
		 * @return object|WP_Error Ecwid's answer; WP_Error with plain words ( data: status, wait ).
		 */
		public function request( $path, $query = array(), $connection = null ) {
			$connection = ( null === $connection ) ? self::connection() : $connection;
			if ( ! $connection ) {
				return new WP_Error( 'wp_easycart_ecwid_connect', __( 'Connect your Ecwid store first.', 'wp-easycart' ) );
			}
			$url      = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', (array) $query ) ), self::API . (int) $connection['store_id'] . '/' . ltrim( (string) $path, '/' ) );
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
				return new WP_Error( 'wp_easycart_ecwid_http', sprintf( __( 'Ecwid did not answer ( %s ). Press Resume to try again.', 'wp-easycart' ), wp_strip_all_tags( $response->get_error_message() ) ), array( 'status' => 0 ) );
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = (string) wp_remote_retrieve_body( $response );
			$data   = json_decode( $body );
			if ( $status >= 200 && $status < 300 ) {
				if ( ! is_object( $data ) ) {
					return new WP_Error( 'wp_easycart_ecwid_http', __( 'Ecwid sent an answer that could not be read. Press Resume to try again.', 'wp-easycart' ), array( 'status' => $status ) );
				}
				return $data;
			}
			$code = ( is_object( $data ) && isset( $data->errorCode ) ) ? (string) $data->errorCode : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			return self::ecwid_error( $status, $code, isset( $connection['via'] ) ? (string) $connection['via'] : 'key', $response );
		}

		/**
		 * Ecwid's refusal in words the merchant can act on.
		 *
		 * @param int    $status   HTTP status.
		 * @param string $code     Ecwid's errorCode.
		 * @param string $via      key | site.
		 * @param array  $response The response ( Retry-After ).
		 * @return WP_Error
		 */
		private static function ecwid_error( $status, $code, $via, $response ) {
			$data = array(
				'status' => (int) $status,
				'code'   => (string) $code,
			);
			if ( 429 === $status ) {
				$wait         = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				$data['wait'] = max( 1, min( 120, $wait > 0 ? $wait : 30 ) );
				return new WP_Error( 'wp_easycart_ecwid_rate', __( 'Ecwid asked for a short break. The import carries on in a moment.', 'wp-easycart' ), $data );
			}
			if ( 402 === $status && 'STORE_IS_SUSPENDED' === $code ) {
				return new WP_Error( 'wp_easycart_ecwid_closed', __( 'Ecwid says this store is closed or suspended. Open it again in your Ecwid control panel, then connect.', 'wp-easycart' ), $data );
			}
			if ( 402 === $status ) {
				return new WP_Error( 'wp_easycart_ecwid_plan', __( 'Your Ecwid plan doesn’t include API access. Keys work on Ecwid’s Venture, Business and Unlimited plans.', 'wp-easycart' ), $data );
			}
			if ( 403 === $status && 'INSUFFICIENT_APP_SCOPE' === $code ) {
				return new WP_Error( 'wp_easycart_ecwid_scope', __( 'Your Ecwid key doesn’t have permission to read this. Add the permission to your custom app in Ecwid, then press Resume.', 'wp-easycart' ), $data );
			}
			if ( 401 === $status || 403 === $status ) {
				$text = ( 'site' === $via )
					? __( 'Ecwid refused the connection your Ecwid plugin made. Connect your Ecwid plugin to its store again, or use a key from your Ecwid control panel.', 'wp-easycart' )
					: __( 'Ecwid refused the key. Check the Store ID and the Secret token, then connect again.', 'wp-easycart' );
				return new WP_Error( 'wp_easycart_ecwid_auth', $text, $data );
			}
			if ( 404 === $status ) {
				return new WP_Error( 'wp_easycart_ecwid_store', __( 'Ecwid has no store with that Store ID.', 'wp-easycart' ), $data );
			}
			/* translators: %d: HTTP status. */
			return new WP_Error( 'wp_easycart_ecwid_http', sprintf( __( 'Ecwid did not answer ( %d ). Press Resume to try again.', 'wp-easycart' ), (int) $status ), $data );
		}

		/**
		 * The store profile ( kept for the request ).
		 *
		 * @return object|WP_Error
		 */
		private function profile() {
			if ( null === $this->profile ) {
				$profile = $this->request( 'profile' );
				if ( is_wp_error( $profile ) ) {
					return $profile;
				}
				$this->profile = $profile;
			}
			return $this->profile;
		}

		/**
		 * Where the counts are kept.
		 *
		 * @param array $connection Connection.
		 * @return string
		 */
		private static function counts_key( $connection ) {
			return 'wpec_import_ecwid_counts_' . md5( (int) $connection['store_id'] . '|' . (string) $connection['token'] );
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
		 * Ecwid's weight unit, as the store writes units.
		 *
		 * @param object|null $profile Profile.
		 * @return string kg | g | lbs | oz | ct.
		 */
		private static function ecwid_weight_unit( $profile ) {
			$unit = ( is_object( $profile ) && isset( $profile->formatsAndUnits->weightUnit ) ) ? strtoupper( (string) $profile->formatsAndUnits->weightUnit ) : 'KILOGRAM'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's fields.
			$map  = array(
				'KILOGRAM' => 'kg',
				'GRAM'     => 'g',
				'POUND'    => 'lbs',
				'OUNCE'    => 'oz',
				'CARAT'    => 'ct',
			);
			return isset( $map[ $unit ] ) ? $map[ $unit ] : 'kg';
		}

		/**
		 * Ecwid's size unit: mm, cm, in or yd.
		 *
		 * @param object|null $profile Profile.
		 * @return string
		 */
		private static function ecwid_dimension_unit( $profile ) {
			$unit = ( is_object( $profile ) && isset( $profile->formatsAndUnits->dimensionsUnit ) ) ? strtoupper( (string) $profile->formatsAndUnits->dimensionsUnit ) : 'CM'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's fields.
			return in_array( $unit, array( 'MM', 'CM', 'IN', 'YD' ), true ) ? strtolower( $unit ) : 'cm';
		}

		/**
		 * What the store holds: totals, and a read of up to 2,000 products for variations and the kinds of products ( kept ten
		 * minutes ).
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
			$profile = $this->profile();
			if ( is_wp_error( $profile ) ) {
				return $profile;
			}
			$out   = array(
				'products'      => 0,
				'disabled'      => 0,
				'variations'    => 0,
				'categories'    => 0,
				'reviews'       => 0,
				'reviews_ok'    => false,
				'gift_cards'    => 0,
				'subscriptions' => 0,
				'name_price'    => 0,
				'percent'       => 0,
				'more'          => false,
				'name'          => self::store_name( $profile ),
				'currency'      => isset( $profile->formatsAndUnits->currency ) ? strtoupper( (string) $profile->formatsAndUnits->currency ) : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's fields.
				'tax_included'  => self::prices_include_tax( $profile ),
				'weight_unit'   => self::ecwid_weight_unit( $profile ),
				'existing'      => 0,
			);
			$total = $this->request(
				'products',
				array(
					'limit'          => 1,
					'responseFields' => 'total',
				)
			);
			if ( is_wp_error( $total ) ) {
				return $total;
			}
			$out['products'] = isset( $total->total ) ? (int) $total->total : 0;
			$disabled        = $this->request(
				'products',
				array(
					'enabled'        => 'false',
					'limit'          => 1,
					'responseFields' => 'total',
				)
			);
			$out['disabled'] = ( ! is_wp_error( $disabled ) && isset( $disabled->total ) ) ? (int) $disabled->total : 0;
			$categories      = $this->request(
				'categories',
				array(
					'hidden_categories' => 'true',
					'limit'             => 1,
					'responseFields'    => 'total',
				)
			);
			if ( is_wp_error( $categories ) ) {
				return $categories;
			}
			$out['categories'] = isset( $categories->total ) ? (int) $categories->total : 0;
			$reviews           = $this->request(
				'reviews',
				array(
					'limit'          => 1,
					'responseFields' => 'total',
				)
			);
			if ( ! is_wp_error( $reviews ) ) {
				$out['reviews_ok'] = true;
				$out['reviews']    = isset( $reviews->total ) ? (int) $reviews->total : 0;
			}
			$offset = 0;
			$pages  = 0;
			while ( $offset < $out['products'] && $pages < 20 ) {
				$page = $this->request(
					'products',
					array(
						'offset'         => $offset,
						'limit'          => self::PAGE,
						'responseFields' => 'count,items(id,isGiftCard,nameYourPriceEnabled,subscriptionSettings(subscriptionAllowed),combinations(id),options(choices(priceModifierType)))',
					)
				);
				if ( is_wp_error( $page ) ) {
					break;
				}
				$items = isset( $page->items ) ? (array) $page->items : array();
				foreach ( $items as $item ) {
					$out['variations'] += isset( $item->combinations ) ? count( (array) $item->combinations ) : 0;
					if ( ! empty( $item->isGiftCard ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
						++$out['gift_cards'];
					}
					if ( ! empty( $item->subscriptionSettings->subscriptionAllowed ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
						++$out['subscriptions'];
					}
					if ( ! empty( $item->nameYourPriceEnabled ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
						++$out['name_price'];
					}
					foreach ( isset( $item->options ) ? (array) $item->options : array() as $option ) {
						foreach ( isset( $option->choices ) ? (array) $option->choices : array() as $choice ) {
							if ( isset( $choice->priceModifierType ) && 'PERCENT' === strtoupper( (string) $choice->priceModifierType ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
								++$out['percent'];
								break 2;
							}
						}
					}
				}
				if ( ! $items ) {
					break;
				}
				$offset += count( $items );
				++$pages;
			}
			$out['more'] = $offset < $out['products'];
			if ( wp_easycart_import::ready() ) {
				global $wpdb;
				$out['existing'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = 'ecwid' AND source_site = %s AND entity = 'product' AND target_id > 0", $this->site() ) );
			}
			set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
			return $out;
		}

		/**
		 * The store's prices include tax ( a tax set to be included in the price ).
		 *
		 * @param object $profile Profile.
		 * @return bool
		 */
		private static function prices_include_tax( $profile ) {
			if ( ! isset( $profile->taxSettings ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				return false;
			}
			$tax = $profile->taxSettings; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			if ( ! empty( $tax->pricesIncludeTax ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				return true;
			}
			foreach ( isset( $tax->taxes ) ? (array) $tax->taxes : array() as $one ) {
				if ( ! empty( $one->enabled ) && ! empty( $one->includeInPrice ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
					return true;
				}
			}
			return false;
		}

		// ---- What is there ----.

		/**
		 * The products list's start screen: worked out from this site's own options ( Ecwid's plugin, the saved key ) and the
		 * counts kept from an earlier look, never a request to Ecwid ( D11: offered on every store ).
		 *
		 * @return array
		 */
		public function glance() {
			$saved      = self::saved();
			$connection = self::connection();
			if ( $connection ) {
				$kept     = get_transient( self::counts_key( $connection ) );
				$products = ( is_array( $kept ) && isset( $kept['products'] ) ) ? (int) $kept['products'] : null;
				return array(
					'state'  => ( null !== $products && $products > 0 ) ? 'found' : 'ready',
					/* translators: %s: number of products. */
					'status' => ( null !== $products && $products > 0 ) ? sprintf( _n( 'Connected · %s product', 'Connected · %s products', $products, 'wp-easycart' ), number_format_i18n( $products ) ) : __( 'Connected', 'wp-easycart' ),
					/* translators: %s: Ecwid store number. */
					'note'   => '' !== (string) $saved['name'] ? (string) $saved['name'] : sprintf( __( 'Ecwid store %s', 'wp-easycart' ), self::store_number( $connection['store_id'] ) ),
					'count'  => $products,
					'url'    => '',
					'action' => '',
				);
			}
			$site = self::site_connection();
			if ( $site ) {
				return array(
					'state'  => 'found',
					/* translators: %s: Ecwid store number. */
					'status' => sprintf( __( 'Found on this site · Ecwid store %s', 'wp-easycart' ), self::store_number( $site['store_id'] ) ),
					'note'   => __( 'Uses the connection your Ecwid plugin made', 'wp-easycart' ),
					'count'  => null,
					'url'    => '',
					'action' => '',
				);
			}
			if ( self::plugin_installed() ) {
				return array(
					'state'  => 'connect',
					'status' => __( 'Ecwid is on this site, not connected to a store', 'wp-easycart' ),
					'note'   => __( 'Connect it with a key from your Ecwid control panel', 'wp-easycart' ),
					'count'  => null,
					'url'    => '',
					'action' => '',
				);
			}
			return array(
				'state'  => 'ready',
				'status' => __( 'Bring your products over from Ecwid', 'wp-easycart' ),
				'note'   => __( 'Needs your Store ID and a key from your Ecwid control panel', 'wp-easycart' ),
				'count'  => null,
				'url'    => '',
				'action' => '',
			);
		}

		/**
		 * What the Ecwid store holds.
		 *
		 * @param bool $fresh Ask Ecwid again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$connection = self::connection();
			if ( ! $connection ) {
				$saved  = self::saved();
				$status = __( 'Connect your Ecwid store to bring its products in.', 'wp-easycart' );
				if ( 'site' === $saved['via'] ) {
					$status = __( 'Ecwid’s plugin is no longer connected on this site. Connect with a key instead.', 'wp-easycart' );
				} else {
					$site = self::site_connection();
					if ( $site ) {
						/* translators: %s: Ecwid store number. */
						$status = sprintf( __( 'Found on this site · Ecwid store %s', 'wp-easycart' ), self::store_number( $site['store_id'] ) );
					}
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
				$refused                   = is_array( $data ) && isset( $data['status'] ) && in_array( (int) $data['status'], array( 401, 402, 403, 404 ), true );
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
				$checks[] = array( 'info', __( 'Uses your Ecwid plugin’s connection', 'wp-easycart' ), __( 'WP EasyCart only reads your catalog: nothing changes in Ecwid.', 'wp-easycart' ) );
			}
			$store_currency = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( '' !== $counts['currency'] && $counts['currency'] !== $store_currency ) {
				/* translators: 1: Ecwid's currency code, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'Ecwid prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $counts['currency'], $store_currency ) );
			} elseif ( '' !== $counts['currency'] ) {
				/* translators: %s: currency code. */
				$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $counts['currency'] ) );
			}
			if ( ! empty( $counts['tax_included'] ) ) {
				$checks[] = array( 'warn', __( 'Prices include tax', 'wp-easycart' ), __( 'Ecwid prices include tax. They are copied as they are, so check how your store adds tax ( Settings › Taxes ).', 'wp-easycart' ) );
			}
			if ( 'ct' !== $counts['weight_unit'] && $counts['weight_unit'] !== $this->store_weight_unit() ) {
				/* translators: 1: Ecwid's weight unit, 2: the store's weight unit. */
				$checks[] = array( 'info', __( 'Weight units', 'wp-easycart' ), sprintf( __( 'Ecwid weighs in %1$s and your store in %2$s. Choose below whether to convert the weights.', 'wp-easycart' ), $counts['weight_unit'], $this->store_weight_unit() ) );
			}
			$special = (int) $counts['gift_cards'] + (int) $counts['subscriptions'] + (int) $counts['name_price'];
			if ( $special ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'warn', __( 'Gift cards, subscriptions and name your price', 'wp-easycart' ), sprintf( _n( '%d product sells as a gift card, a subscription or at a price the customer names. It comes in switched off: set it up again as WP EasyCart’s own kind.', '%d products sell as gift cards, subscriptions or at a price the customer names. They come in switched off: set them up again as WP EasyCart’s own kinds.', $special, 'wp-easycart' ), $special ) );
			}
			if ( ! empty( $counts['percent'] ) ) {
				$checks[] = array( 'info', __( 'Choices priced in percent', 'wp-easycart' ), __( 'A choice that adds a percent of the price becomes the same amount at the product’s price.', 'wp-easycart' ) );
			}
			if ( empty( $counts['reviews_ok'] ) ) {
				$checks[] = array( 'info', __( 'Reviews need one more permission', 'wp-easycart' ), 'site' === $connection['via'] ? __( 'Your Ecwid plugin’s connection can’t read reviews. To bring them, connect with your custom app’s Secret token and add “Read reviews” to its permissions.', 'wp-easycart' ) : __( 'Add “Read reviews” to your custom app’s permissions in Ecwid, then check again.', 'wp-easycart' ) );
			}
			if ( $counts['existing'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product was imported before. Choose below whether to skip it or update it.', '%d products were imported before. Choose below whether to skip them or update them.', $counts['existing'], 'wp-easycart' ), $counts['existing'] ) );
			}
			$name = '' !== (string) $counts['name'] ? (string) $counts['name'] : self::store_number( $connection['store_id'] );
			/* translators: 1: store name, 2: Ecwid store number. */
			$status         = sprintf( __( 'Connected · %1$s · Ecwid store %2$s', 'wp-easycart' ), $name, self::store_number( $connection['store_id'] ) );
			$this->detected = array(
				'available'  => ( $counts['products'] > 0 ),
				'connected'  => true,
				'status'     => $counts['products'] > 0 ? $status : __( 'Connected, but this Ecwid store has no products yet.', 'wp-easycart' ),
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
					/* translators: 1: number of products, 2: number of variations. */
					'desc'      => sprintf( __( '%1$s products and %2$s variations, with their categories, pictures and stock', 'wp-easycart' ), number_format_i18n( $n( 'products' ) ), number_format_i18n( $n( 'variations' ) ) . ( ! empty( $c['more'] ) ? '+' : '' ) ),
					'count'     => $n( 'products' ),
					'available' => $n( 'products' ) > 0,
					'default'   => true,
				),
				'reviews'   => array(
					'label'     => __( 'Reviews', 'wp-easycart' ),
					'desc'      => __( 'Published reviews are shown; reviews waiting in Ecwid come in held', 'wp-easycart' ),
					'count'     => $n( 'reviews' ),
					'available' => ! empty( $c['reviews_ok'] ) && $n( 'reviews' ) > 0,
					'default'   => true,
					'requires'  => array( 'products' ),
					'note'      => empty( $c['reviews_ok'] ) ? __( 'Needs “Read reviews”', 'wp-easycart' ) : '',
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
					'desc'      => __( 'Order history', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => $next,
				),
				'coupons'   => array(
					'label'     => __( 'Coupons', 'wp-easycart' ),
					'desc'      => __( 'Discount coupons', 'wp-easycart' ),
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
			$c      = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$fields = array(
				'existing' => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'A product imported before, or one with the same SKU.', 'wp-easycart' ),
					'options' => array(
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
						'update' => __( 'Update them from Ecwid', 'wp-easycart' ),
					),
					'default' => 'skip',
				),
				'hidden'   => array(
					'type'    => 'select',
					'label'   => __( 'Products switched off in Ecwid', 'wp-easycart' ),
					/* translators: %s: number of products. */
					'desc'    => ! empty( $c['disabled'] ) ? sprintf( _n( '%s product is switched off in Ecwid.', '%s products are switched off in Ecwid.', (int) $c['disabled'], 'wp-easycart' ), number_format_i18n( (int) $c['disabled'] ) ) : __( 'Products that are switched on in Ecwid come across switched on.', 'wp-easycart' ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				),
			);
			$unit   = isset( $c['weight_unit'] ) ? (string) $c['weight_unit'] : '';
			if ( '' !== $unit && 'ct' !== $unit && $unit !== $this->store_weight_unit() ) {
				$fields['weight'] = array(
					'type'    => 'select',
					'label'   => __( 'Weights', 'wp-easycart' ),
					/* translators: 1: Ecwid's weight unit, 2: the store's weight unit. */
					'desc'    => sprintf( __( 'Ecwid: %1$s. Your store: %2$s.', 'wp-easycart' ), $unit, $this->store_weight_unit() ),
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
				'label'   => __( 'Send old Ecwid store addresses to the new pages', 'wp-easycart' ),
				'desc'    => __( 'Links and search results that point at your Ecwid products and categories keep working once Ecwid is switched off ( a permanent redirect ).', 'wp-easycart' ),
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
			$phases = array( 'categories', 'products' );
			if ( ! $trial ) {
				$phases[] = 'links';
				if ( $this->wants( $settings, 'reviews' ) ) {
					$phases[] = 'reviews';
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
				'products'   => __( 'Products', 'wp-easycart' ),
				'links'      => __( 'Related products', 'wp-easycart' ),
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
			$detect = $this->detect();
			$c      = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n      = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			switch ( $phase ) {
				case 'categories':
					return $n( 'categories' );
				case 'products':
				case 'links':
					$total = ( 'skip' === $this->field( $settings, 'hidden', 'inactive' ) ) ? max( 0, $n( 'products' ) - $n( 'disabled' ) ) : $n( 'products' );
					return $trial ? min( wp_easycart_import::TRIAL, $total ) : $total;
				case 'reviews':
					return $n( 'reviews' );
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
					return $this->run_categories( $cursor, $job, $deadline );
				case 'products':
					return $this->run_products( $cursor, $job, $deadline );
				case 'links':
					return $this->run_links( $cursor, $job, $deadline );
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
		 * Every phase is done: the old address bases, the redirects choice, the launch checklist.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			$base = self::store_base();
			if ( null !== $base ) {
				self::add_base( $base );
				if ( '' !== $base ) {
					wp_easycart_import::redirect_bases( array( strtok( $base, '/' ) ) );
				}
			}
			update_option( wp_easycart_import::REDIRECTS_OPTION, '0' === $this->field( $job['settings'], 'redirects', '1' ) ? '0' : '1', false );
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_ecwid_imported', time(), false );
			}
		}

		/**
		 * A run's next steps ( the report's "Switch your store over" ).
		 *
		 * @param array|null $job The job ( null = the last run ).
		 * @return array
		 */
		public function next_steps( $job ) {
			return class_exists( 'wp_easycart_import_ecwid_site' ) ? wp_easycart_import_ecwid_site::next_steps( $this, $job ) : array();
		}

		/**
		 * Do a next step.
		 *
		 * @param string $action switch | unswitch | disconnect.
		 * @return array|WP_Error message.
		 */
		public function next_action( $action ) {
			if ( 'disconnect' === $action ) {
				return $this->disconnect();
			}
			if ( ! class_exists( 'wp_easycart_import_ecwid_site' ) ) {
				return new WP_Error( 'wp_easycart_ecwid_site', __( 'That step is not available.', 'wp-easycart' ) );
			}
			if ( 'switch' === $action ) {
				return wp_easycart_import_ecwid_site::switch_over();
			}
			if ( 'unswitch' === $action ) {
				return wp_easycart_import_ecwid_site::undo_switch();
			}
			return new WP_Error( 'wp_easycart_ecwid_step', __( 'That step is not available.', 'wp-easycart' ) );
		}

		// ---- Addresses ----.

		/**
		 * The path of Ecwid's store page on this site ( '' for the home page; null when Ecwid has no store page here ).
		 *
		 * @return string|null
		 */
		public static function store_base() {
			$page_id = self::store_page_id();
			if ( ! $page_id ) {
				return null;
			}
			if ( (int) get_option( 'page_on_front' ) === $page_id && 'page' === get_option( 'show_on_front' ) ) {
				return '';
			}
			$post = get_post( $page_id );
			if ( ! $post ) {
				return null;
			}
			$path = function_exists( 'get_page_uri' ) ? (string) get_page_uri( $post ) : (string) $post->post_name;
			if ( '' === $path ) {
				$path = (string) $post->post_name;
			}
			return strtolower( rawurldecode( trim( $path, '/' ) ) );
		}

		/**
		 * Ecwid's store page on this site.
		 *
		 * @return int
		 */
		public static function store_page_id() {
			foreach ( array( 'ecwid_store_page_id', 'ecwid_last_store_page_id', 'ecwid_store_page_id_auto' ) as $option ) {
				$id = (int) get_option( $option );
				if ( $id > 0 && get_post( $id ) ) {
					return $id;
				}
			}
			return 0;
		}

		/**
		 * Remember a store page path old Ecwid links use.
		 *
		 * @param string $base Path ( '' = the home page ).
		 */
		private static function add_base( $base ) {
			$bases = self::bases();
			if ( ! in_array( $base, $bases, true ) ) {
				$bases[] = $base;
				update_option( self::BASES_OPTION, array_slice( $bases, -10 ), false );
			}
		}

		/**
		 * The store page paths old Ecwid links use.
		 *
		 * @return string[]
		 */
		public static function bases() {
			$bases = get_option( self::BASES_OPTION, array() );
			return is_array( $bases ) ? array_values( array_map( 'strval', $bases ) ) : array();
		}

		/**
		 * Ecwid's plugin writes product addresses without their ids ( /store/shoes ): Ecwid 7.0's default, else its setting.
		 *
		 * @return bool
		 */
		private static function slugs_without_ids() {
			$setting = (string) get_option( 'ecwid_slugs_without_ids', '' );
			if ( 'Y' === $setting ) {
				return true;
			}
			if ( 'N' === $setting ) {
				return false;
			}
			$since = (string) get_option( 'ecwid_plugin_migration_since_version', '' );
			return '' !== $since && version_compare( $since, '7.0', '>=' );
		}

		/**
		 * The query arguments that make Ecwid answer the addresses this site's store page used.
		 *
		 * @return array
		 */
		private static function url_args() {
			$page_id = self::store_page_id();
			$args    = array();
			if ( $page_id && function_exists( 'get_permalink' ) ) {
				$link = get_permalink( $page_id );
				if ( $link ) {
					$args['baseUrl']   = (string) $link;
					$args['cleanUrls'] = 'true';
					if ( self::slugs_without_ids() ) {
						$args['slugsWithoutIds'] = 'true';
					}
				}
			}
			return $args;
		}

		/**
		 * The path below this site's home of an Ecwid address on this site ( '' for another site or a hash link ).
		 *
		 * @param string $url Ecwid's url.
		 * @return string
		 */
		private static function local_path( $url ) {
			$url = (string) $url;
			if ( '' === $url || false !== strpos( $url, '#' ) ) {
				return '';
			}
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$home = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			if ( '' === $host || $host !== $home ) {
				return '';
			}
			$path      = trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' );
			$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			if ( '' !== $home_path && 0 === strpos( $path . '/', $home_path . '/' ) ) {
				$path = trim( substr( $path, strlen( $home_path ) ), '/' );
			}
			return strtolower( $path );
		}

		/**
		 * The page slug an Ecwid address names ( Lavender-Candle-p68211934 or lavender-candle → lavender-candle ).
		 *
		 * @param string $url Ecwid's url.
		 * @return string
		 */
		private static function slug_of( $url ) {
			$path = trim( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), '/' );
			if ( '' === $path ) {
				return '';
			}
			$parts = explode( '/', $path );
			$last  = rawurldecode( (string) end( $parts ) );
			$last  = preg_replace( '/-[pc][0-9]+$/i', '', $last );
			return sanitize_title( $last );
		}

		/**
		 * Filter wp_easycart_import_redirect: a 404 at an old Ecwid address ( /store/Name-p123, -c45 ) goes to its new page.
		 *
		 * @param string $url   A page another source found ( kept ).
		 * @param string $path  Path below the home, lower case.
		 * @param array  $query The request's query.
		 * @return string
		 */
		public static function find_redirect( $url, $path, $query = array() ) {
			if ( '' !== (string) $url ) {
				return (string) $url;
			}
			$bases = self::bases();
			if ( ! $bases ) {
				return '';
			}
			$path  = strtolower( trim( (string) $path, '/' ) );
			$parts = explode( '/', $path );
			$last  = (string) end( $parts );
			if ( ! preg_match( '/-(p|c)([0-9]{2,20})$/', $last, $m ) ) {
				return '';
			}
			$under = false;
			foreach ( $bases as $base ) {
				if ( ( '' === $base && 1 === count( $parts ) ) || ( '' !== $base && 0 === strpos( $path . '/', $base . '/' ) ) ) {
					$under = true;
					break;
				}
			}
			if ( ! $under ) {
				return '';
			}
			return self::item_url( 'p' === $m[1] ? 'product' : 'category', $m[2] );
		}

		/**
		 * The new page of an Ecwid product or category ( '' = not imported ).
		 *
		 * @param string $entity product | category.
		 * @param string $id     Ecwid id.
		 * @return string
		 */
		public static function item_url( $entity, $id ) {
			global $wpdb;
			if ( ! wp_easycart_import::ready() ) {
				return '';
			}
			$target = (int) $wpdb->get_var( $wpdb->prepare( "SELECT target_id FROM ec_import_map WHERE source = 'ecwid' AND entity = %s AND source_id = %s AND target_id > 0 ORDER BY map_id DESC LIMIT 1", (string) $entity, (string) $id ) );
			return $target ? wp_easycart_import::target_url( $entity, $target ) : '';
		}

		/**
		 * What an Ecwid hash link or escaped fragment points at ( /Name/p/123, /p/123, /~/product/category=0&id=123,
		 * /Name/c/45, /~/category/id=45, and the clean forms Name-p123 ).
		 *
		 * @param string $fragment The part after #! ( or _escaped_fragment_ ).
		 * @return array|null entity, id.
		 */
		public static function parse_fragment( $fragment ) {
			$fragment = rawurldecode( (string) $fragment );
			if ( preg_match( '#/~/product/[^\s]*?\bid=([0-9]+)#i', $fragment, $m ) || preg_match( '#(?:^|/)p/([0-9]+)#i', $fragment, $m ) || preg_match( '#-p([0-9]{2,20})(?:[/?&]|$)#', $fragment, $m ) ) {
				return array(
					'entity' => 'product',
					'id'     => $m[1],
				);
			}
			if ( preg_match( '#/~/category/[^\s]*?\bid=([0-9]+)#i', $fragment, $m ) || preg_match( '#(?:^|/)c/([0-9]+)#i', $fragment, $m ) || preg_match( '#-c([0-9]{2,20})(?:[/?&]|$)#', $fragment, $m ) ) {
				return array(
					'entity' => 'category',
					'id'     => $m[1],
				);
			}
			return null;
		}

		/**
		 * Action template_redirect ( 0 ): a hash link handed over by the old store page's script ( ?wpec_ecwid= ) or an old crawler
		 * link ( ?_escaped_fragment_= ) goes to its new page ( 301 ), once Ecwid's plugin is off and the redirects are on.
		 */
		public static function hash_redirect() {
			$url = self::hash_redirect_url();
			if ( '' !== $url ) {
				wp_safe_redirect( $url, 301, 'WP EasyCart' );
				exit;
			}
		}

		/**
		 * The page hash_redirect() sends this request to ( '' = none ).
		 *
		 * @return string
		 */
		public static function hash_redirect_url() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public address lookup; the value is only matched against stored ids.
			$fragment = '';
			if ( isset( $_GET['wpec_ecwid'] ) ) {
				$fragment = sanitize_text_field( wp_unslash( $_GET['wpec_ecwid'] ) );
			} elseif ( isset( $_GET['_escaped_fragment_'] ) ) {
				$fragment = sanitize_text_field( wp_unslash( $_GET['_escaped_fragment_'] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( '' === $fragment || ! self::bases() || ! wp_easycart_import::redirects_on() || self::plugin_active() ) {
				return '';
			}
			$item = self::parse_fragment( $fragment );
			if ( ! $item ) {
				return '';
			}
			return self::item_url( $item['entity'], $item['id'] );
		}

		// ---- Categories ----.

		/**
		 * Every Ecwid category, parents before their children ( read once a run: transient by job ).
		 *
		 * @param array $job Job.
		 * @return array|WP_Error list of objects with path.
		 */
		private function ordered_categories( $job ) {
			$key  = 'wpec_import_ecwid_cats_' . (int) $job['id'];
			$kept = get_transient( $key );
			if ( is_array( $kept ) ) {
				return $kept;
			}
			$all    = array();
			$offset = 0;
			do {
				$page = $this->request(
					'categories',
					array_merge(
						array(
							'hidden_categories' => 'true',
							'offset'            => $offset,
							'limit'             => self::PAGE,
						),
						self::url_args()
					)
				);
				if ( is_wp_error( $page ) ) {
					return $page;
				}
				$items = isset( $page->items ) ? (array) $page->items : array();
				foreach ( $items as $item ) {
					$all[ (string) $item->id ] = $item;
				}
				$offset += count( $items );
				$total   = isset( $page->total ) ? (int) $page->total : 0;
			} while ( $items && $offset < $total && $offset < 10000 );
			$kids = array();
			foreach ( $all as $id => $item ) {
				$parent            = ( isset( $item->parentId ) && isset( $all[ (string) $item->parentId ] ) ) ? (string) $item->parentId : '0'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$kids[ $parent ][] = $id;
			}
			foreach ( $kids as $parent => $list ) {
				usort(
					$list,
					function ( $a, $b ) use ( $all ) {
						$oa = isset( $all[ $a ]->orderBy ) ? (int) $all[ $a ]->orderBy : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
						$ob = isset( $all[ $b ]->orderBy ) ? (int) $all[ $b ]->orderBy : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
						return $oa - $ob;
					}
				);
				$kids[ $parent ] = $list;
			}
			$out   = array();
			$queue = isset( $kids['0'] ) ? $kids['0'] : array();
			while ( $queue ) {
				$id    = array_shift( $queue );
				$out[] = $all[ $id ];
				if ( isset( $kids[ $id ] ) ) {
					$queue = array_merge( $kids[ $id ], $queue );
				}
			}
			set_transient( $key, $out, HOUR_IN_SECONDS );
			return $out;
		}

		/**
		 * Categories, parents first.
		 *
		 * @param mixed $cursor   Index in the ordered list.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_categories( $cursor, &$job, $deadline ) {
			global $wpdb;
			$categories = $this->ordered_categories( $job );
			if ( is_wp_error( $categories ) ) {
				return $this->failed_slice( $categories, $cursor );
			}
			$index = max( 0, (int) $cursor );
			$count = 0;
			$total = count( $categories );
			while ( $index < $total && ( 0 === $count || $this->time_left( $deadline ) ) ) {
				$category = $categories[ $index++ ];
				++$count;
				$id       = (string) $category->id;
				$name     = wp_specialchars_decode( isset( $category->name ) ? (string) $category->name : '', ENT_QUOTES );
				$path     = self::local_path( isset( $category->url ) ? (string) $category->url : '' );
				$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', $id );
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
				if ( '' === trim( $name ) ) {
					$this->record(
						$job,
						'category',
						$id,
						'skipped',
						array( 'message' => __( 'A category without a name: left out.', 'wp-easycart' ) )
					);
					continue;
				}
				$parent = isset( $category->parentId ) ? wp_easycart_import::map_target( $this->id(), $job['site'], 'category', (string) $category->parentId ) : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$found  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE LOWER( category_name ) = %s AND parent_id = %d ORDER BY category_id ASC LIMIT 1', strtolower( $name ), $parent ) );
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
					'parent_id' => $parent,
					'is_active' => ! isset( $category->enabled ) || ! empty( $category->enabled ),
					'priority'  => max( 0, 100000 - ( isset( $category->orderBy ) ? (int) $category->orderBy : 0 ) ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				);
				$notes = array();
				if ( ! empty( $category->description ) ) {
					$data['description'] = (string) $category->description;
				}
				$slug = self::slug_of( isset( $category->url ) ? (string) $category->url : '' );
				if ( '' !== $slug ) {
					$data['slug'] = $slug;
				}
				$image = self::image_address( $category );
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
				if ( empty( $data['is_active'] ) ) {
					$notes[] = __( 'Hidden in Ecwid: switched off.', 'wp-easycart' );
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
			return array(
				'cursor' => $index,
				'done'   => $index >= $total,
				'count'  => $count,
				'total'  => $total,
			);
		}

		/**
		 * A slice that met Ecwid's refusal: a short break ( 429 ) waits, anything else pauses the job with Ecwid's words.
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
		 * The largest picture of a product, a category or a variation.
		 *
		 * @param object $item Ecwid object.
		 * @return string
		 */
		private static function image_address( $item ) {
			foreach ( array( 'originalImageUrl', 'imageUrl', 'hdThumbnailUrl' ) as $key ) {
				if ( ! empty( $item->$key ) ) {
					return esc_url_raw( (string) $item->$key );
				}
			}
			return '';
		}

		// ---- Products ----.

		/**
		 * Products, a page at a time ( oldest first, so a product added meanwhile goes to the end ).
		 *
		 * @param mixed $cursor   How many products were done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_products( $cursor, &$job, $deadline ) {
			$offset = max( 0, (int) $cursor );
			$count  = 0;
			$trial  = ! empty( $job['trial'] );
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
					);
				}
				$limit = $trial ? min( self::BATCH, wp_easycart_import::TRIAL - $this->trial_count( $job ) ) : self::BATCH;
				$query = array_merge(
					array(
						'offset' => $offset,
						'limit'  => $limit,
						'sortBy' => 'ADDED_TIME_ASC',
					),
					self::url_args()
				);
				if ( 'skip' === $this->field( $job['settings'], 'hidden', 'inactive' ) ) {
					$query['enabled'] = 'true';
				}
				$page = $this->request( 'products', $query );
				if ( is_wp_error( $page ) ) {
					$slice          = $this->failed_slice( $page, $offset );
					$slice['count'] = $count;
					return $slice;
				}
				$items = isset( $page->items ) ? (array) $page->items : array();
				if ( ! $items ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
					);
				}
				foreach ( $items as $item ) {
					if ( $count > 0 && ! $this->time_left( $deadline ) ) {
						return array(
							'cursor' => $offset,
							'done'   => false,
							'count'  => $count,
						);
					}
					try {
						$this->import_product( $item, $job );
					} catch ( \Throwable $e ) {
						$this->record(
							$job,
							'product',
							isset( $item->id ) ? (string) $item->id : 'unknown-' . $offset,
							'failed',
							array(
								'label'   => isset( $item->name ) ? (string) $item->name : '',
								'message' => $e->getMessage(),
							)
						);
					}
					++$offset;
					++$count;
				}
				$total = isset( $page->total ) ? (int) $page->total : 0;
				if ( $offset >= $total ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
						'total'  => $trial ? min( wp_easycart_import::TRIAL, $total ) : $total,
					);
				}
			}
			return array(
				'cursor' => $offset,
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * A weight in the store's unit.
		 *
		 * @param mixed $value    Ecwid's value.
		 * @param array $settings Settings.
		 * @return float|null
		 */
		private function weight( $value, $settings ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
				return null;
			}
			$value = (float) $value;
			$unit  = self::ecwid_weight_unit( $this->profile_or_null() );
			if ( 'keep' === $this->field( $settings, 'weight', 'convert' ) || 'ct' === $unit ) {
				return $value;
			}
			$kg = array(
				'kg'  => 1,
				'g'   => 0.001,
				'lbs' => 0.45359237,
				'oz'  => 0.028349523125,
			);
			return round( $value * $kg[ $unit ] / $kg[ $this->store_weight_unit() ], 4 );
		}

		/**
		 * A size in the store's unit ( inches or centimetres ).
		 *
		 * @param mixed $value Ecwid's value.
		 * @return float|null
		 */
		private function dimension( $value ) {
			if ( null === $value || '' === $value || ! is_numeric( $value ) || (float) $value <= 0 ) {
				return null;
			}
			$cm = array(
				'mm' => 0.1,
				'cm' => 1,
				'in' => 2.54,
				'yd' => 91.44,
			);
			return round( (float) $value * $cm[ self::ecwid_dimension_unit( $this->profile_or_null() ) ] / ( get_option( 'ec_option_enable_metric_unit_display' ) ? 1 : 2.54 ), 4 );
		}

		/**
		 * The profile, or null when Ecwid did not answer.
		 *
		 * @return object|null
		 */
		private function profile_or_null() {
			$profile = $this->profile();
			return is_wp_error( $profile ) ? null : $profile;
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
		 * Import one product.
		 *
		 * @param object $p   Ecwid product.
		 * @param array  $job Job.
		 */
		private function import_product( $p, &$job ) {
			global $wpdb;
			$id       = (string) $p->id;
			$settings = $job['settings'];
			$label    = wp_specialchars_decode( isset( $p->name ) ? (string) $p->name : '', ENT_QUOTES );
			$path     = self::local_path( isset( $p->url ) ? (string) $p->url : '' );
			$notes    = array();

			/* Already in the store: imported before ( the map ), or a product with the same SKU. */
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $id );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				$existing = 0; /* deleted since */
			}
			$sku = isset( $p->sku ) ? trim( (string) $p->sku ) : '';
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
				return;
			}
			if ( '' === trim( $label ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'failed',
					array( 'message' => __( 'A product without a name: left out.', 'wp-easycart' ) )
				);
				return;
			}

			$data = $this->product_data( $p, $job, $notes );
			if ( $existing ) {
				$data['product_id'] = $existing;
				unset( $data['post_slug'] ); /* an update never moves the product's page to another address */
			}
			$product_id = wp_easycart_product_writer::save( $data );
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number_taken' === $product_id->get_error_code() ) {
				$taken                = $data['model_number'];
				$data['model_number'] = $this->free_model_number( $taken );
				/* translators: 1: SKU, 2: the SKU used instead. */
				$notes['sku'] = sprintf( __( 'Another product already uses the SKU %1$s, so this one is %2$s.', 'wp-easycart' ), $taken, $data['model_number'] );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number' === $product_id->get_error_code() ) {
				/* A new product gets one made from its name; an update keeps its own. */
				unset( $data['model_number'] );
				/* translators: %s: SKU. */
				$notes['sku'] = sprintf( __( 'Ecwid’s SKU %s uses characters WP EasyCart’s SKUs don’t, so it was not copied.', 'wp-easycart' ), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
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

			$this->save_options( $product_id, $p, (bool) $existing, $job, $notes );
			$this->save_images( $product_id, $p, $label, $notes );
			$this->save_categories( $product_id, $p, (bool) $existing, $job );
			$this->save_identifiers( $product_id, $p );
			$this->save_price_rules( $product_id, $p, $notes );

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
					'hash'      => md5( isset( $p->updated ) ? (string) $p->updated : '' ),
				)
			);
		}

		/**
		 * The product's columns for the writer.
		 *
		 * @param object $p     Ecwid product.
		 * @param array  $job   Job.
		 * @param array  $notes Notes.
		 * @return array
		 */
		private function product_data( $p, &$job, &$notes ) {
			$settings  = $job['settings'];
			$price     = isset( $p->price ) && is_numeric( $p->price ) ? (float) $p->price : 0.0;
			$compare   = isset( $p->compareToPrice ) && is_numeric( $p->compareToPrice ) ? (float) $p->compareToPrice : 0.0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			$unlimited = ! isset( $p->unlimited ) || ! empty( $p->unlimited );
			$enabled   = ! isset( $p->enabled ) || ! empty( $p->enabled );
			$data      = array(
				'title'               => wp_specialchars_decode( (string) $p->name, ENT_QUOTES ),
				'description'         => isset( $p->description ) ? (string) $p->description : '',
				'short_description'   => isset( $p->subtitle ) ? esc_html( (string) $p->subtitle ) : '',
				'model_number'        => isset( $p->sku ) ? trim( (string) $p->sku ) : '',
				'price'               => $price,
				'list_price'          => $compare > $price ? $compare : 0,
				'is_shippable'        => ! isset( $p->isShippingRequired ) || ! empty( $p->isShippingRequired ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				'is_taxable'          => ! isset( $p->tax->taxable ) || ! empty( $p->tax->taxable ),
				'activate_in_store'   => $enabled,
				'show_stock_quantity' => ! $unlimited,
				'stock_quantity'      => $unlimited ? 0 : max( 0, (int) ( isset( $p->quantity ) ? $p->quantity : 0 ) ),
				'extra'               => array(
					'use_customer_reviews' => 1,
					'allow_backorders'     => ( isset( $p->outOfStockVisibilityBehaviour ) && 'ALLOW_PREORDER' === (string) $p->outOfStockVisibilityBehaviour ) ? 1 : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				),
			);
			if ( ! $enabled ) {
				$notes['enabled'] = __( 'Switched off in Ecwid: switched off here too.', 'wp-easycart' );
			}
			if ( isset( $p->costPrice ) && is_numeric( $p->costPrice ) && (float) $p->costPrice > 0 ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$data['product_cost'] = (float) $p->costPrice; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			}
			$weight = $this->weight( isset( $p->weight ) ? $p->weight : null, $settings );
			if ( null !== $weight ) {
				$data['weight'] = $weight;
			}
			foreach ( array( 'length', 'width', 'height' ) as $key ) {
				$value = $this->dimension( isset( $p->dimensions->$key ) ? $p->dimensions->$key : null );
				if ( null !== $value ) {
					$data[ $key ] = $value;
				}
			}
			$slug = self::slug_of( isset( $p->url ) ? (string) $p->url : '' );
			if ( '' !== $slug ) {
				$data['post_slug'] = $slug;
			}
			if ( isset( $p->seoDescription ) && '' !== trim( (string) $p->seoDescription ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$data['seo_description'] = wp_strip_all_tags( (string) $p->seoDescription ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			}
			foreach ( array(
				'minPurchaseQuantity' => 'min_purchase_quantity',
				'maxPurchaseQuantity' => 'max_purchase_quantity',
			) as $from => $column ) {
				if ( isset( $p->$from ) && (int) $p->$from > 0 ) {
					$data['extra'][ $column ] = (int) $p->$from;
				}
			}

			/* Brand, the specifications. */
			$brand = '';
			$specs = array();
			foreach ( isset( $p->attributes ) ? (array) $p->attributes : array() as $attribute ) {
				$type  = isset( $attribute->type ) ? strtoupper( (string) $attribute->type ) : 'CUSTOM';
				$value = isset( $attribute->value ) ? trim( (string) $attribute->value ) : '';
				if ( '' === $value ) {
					continue;
				}
				if ( 'BRAND' === $type ) {
					$brand = $value;
					continue;
				}
				if ( 'UPC' === $type ) {
					continue;
				}
				$show = isset( $attribute->show ) ? strtoupper( (string) $attribute->show ) : 'DESCR';
				if ( 'NOTSHOW' !== $show && isset( $attribute->name ) && '' !== trim( (string) $attribute->name ) ) {
					$specs[] = '<strong>' . esc_html( (string) $attribute->name ) . ':</strong> ' . esc_html( $value );
				}
			}
			if ( $specs ) {
				$data['extra']['specifications']     = implode( '<br />', $specs );
				$data['extra']['use_specifications'] = 1;
			}
			$data['manufacturer_id'] = '' !== $brand ? $this->brand( $brand, $job ) : 0;
			if ( ! $data['manufacturer_id'] ) {
				$data['manufacturer_id'] = $this->default_manufacturer( $job );
			}

			/* Kinds WP EasyCart sells its own way ( D12 ). */
			$kinds = array();
			if ( ! empty( $p->isGiftCard ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$kinds[] = __( 'a gift card', 'wp-easycart' );
			}
			if ( ! empty( $p->subscriptionSettings->subscriptionAllowed ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$kinds[] = __( 'a subscription', 'wp-easycart' );
			}
			if ( ! empty( $p->nameYourPriceEnabled ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$kinds[] = __( 'a price the customer names', 'wp-easycart' );
			}
			if ( $kinds ) {
				$data['activate_in_store'] = false;
				unset( $notes['enabled'] );
				/* translators: %s: what the product sells as ( a gift card, a subscription … ). */
				$notes['kind'] = sprintf( __( 'Sold as %s in Ecwid: it came in switched off. Set it up again as WP EasyCart’s own kind before switching it on.', 'wp-easycart' ), implode( ', ', $kinds ) );
			}

			/* The first digital file ( D7 ). */
			$files = isset( $p->files ) ? array_values( (array) $p->files ) : array();
			if ( $files ) {
				$file = $this->download_file( (string) $p->id, $files[0], $notes );
				if ( '' !== $file ) {
					$data['extra']['is_download']        = 1;
					$data['extra']['download_file_name'] = $file;
				}
				if ( count( $files ) > 1 ) {
					/* translators: %d: number of files. */
					$notes['files'] = sprintf( __( 'Only the first of %d download files came across.', 'wp-easycart' ), count( $files ) );
				}
			}
			if ( isset( $p->media->videos ) && (array) $p->media->videos ) {
				$notes['videos'] = __( 'Its videos did not come across: add them in the product’s Media.', 'wp-easycart' );
			}
			if ( isset( $p->nameTranslated ) && count( array_filter( array_map( 'strval', (array) $p->nameTranslated ) ) ) > 1 ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$notes['languages'] = __( 'Only the store’s main language came across.', 'wp-easycart' );
			}
			return $data;
		}

		/**
		 * A manufacturer for an Ecwid brand ( recorded once, so undo removes it when this import made it ).
		 *
		 * @param string $name Brand.
		 * @param array  $job  Job.
		 * @return int
		 */
		private function brand( $name, &$job ) {
			global $wpdb;
			$lower  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
			$key    = 'brand:' . md5( $lower );
			$mapped = wp_easycart_import::map_target( $this->id(), $job['site'], 'brand', $key );
			if ( $mapped && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', $mapped ) ) ) {
				return $mapped;
			}
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE LOWER( `name` ) = %s ORDER BY manufacturer_id ASC LIMIT 1', $lower ) );
			$id    = wp_easycart_product_writer::manufacturer( $name );
			if ( is_wp_error( $id ) || ! $id ) {
				return 0;
			}
			$this->record(
				$job,
				'brand',
				$key,
				$found ? 'skipped' : 'imported',
				array(
					'target_id' => (int) $id,
					'label'     => $name,
					'created'   => ! $found,
				)
			);
			return (int) $id;
		}

		/**
		 * The manufacturer for a product without a brand: the store's first one, else one named after the store.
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
		 * Copy a product's file into the store's downloads folder through Ecwid's API.
		 *
		 * @param string $product_id Ecwid product.
		 * @param object $file       Ecwid file.
		 * @param array  $notes      Notes.
		 * @return string The stored file name, '' when it could not be copied.
		 */
		private function download_file( $product_id, $file, &$notes ) {
			$connection = self::connection();
			if ( ! $connection || empty( $file->id ) ) {
				return '';
			}
			$url    = self::API . (int) $connection['store_id'] . '/products/' . rawurlencode( $product_id ) . '/files/' . rawurlencode( (string) $file->id );
			$token  = (string) $connection['token'];
			$header = function ( $args, $address ) use ( $url, $token ) {
				if ( 0 === strpos( (string) $address, $url ) ) {
					$args['headers']                  = isset( $args['headers'] ) ? (array) $args['headers'] : array();
					$args['headers']['Authorization'] = 'Bearer ' . $token;
				}
				return $args;
			};
			add_filter( 'http_request_args', $header, 10, 2 );
			$name = wp_easycart_product_writer::store_download( $url, isset( $file->name ) ? (string) $file->name : '' );
			remove_filter( 'http_request_args', $header, 10 );
			if ( is_wp_error( $name ) ) {
				/* translators: %s: why. */
				$notes['download'] = sprintf( __( 'The download file did not come across ( %s ): add it to the product again.', 'wp-easycart' ), $name->get_error_message() );
				return '';
			}
			return (string) $name;
		}

		/**
		 * The product's variation sets, variations and modifiers.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          Ecwid product.
		 * @param bool   $existing   An update.
		 * @param array  $job        Job.
		 * @param array  $notes      Notes.
		 */
		private function save_options( $product_id, $p, $existing, &$job, &$notes ) {
			global $wpdb;
			$options = isset( $p->options ) ? array_values( (array) $p->options ) : array();
			$price   = isset( $p->price ) && is_numeric( $p->price ) ? (float) $p->price : 0.0;
			if ( $existing ) {
				/* An update draws the product's own modifiers again from Ecwid. */
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM ec_option WHERE owner_product_id = %d AND option_type NOT IN ( 'basic-combo', 'basic-swatch' )", $product_id ) ) as $option_id ) {
					wp_easycart_product_writer::detach_modifier( $product_id, (int) $option_id );
				}
			}
			$sets      = array();
			$slots     = array();
			$extra     = array();
			$percent   = false;
			$negative  = false;
			$modifiers = array();
			foreach ( $options as $option ) {
				$type    = isset( $option->type ) ? strtoupper( (string) $option->type ) : 'SELECT';
				$name    = isset( $option->name ) ? trim( wp_specialchars_decode( (string) $option->name, ENT_QUOTES ) ) : '';
				$choices = isset( $option->choices ) ? array_values( (array) $option->choices ) : array();
				if ( '' === $name ) {
					continue;
				}
				if ( in_array( $type, array( 'SELECT', 'RADIO', 'SWATCHES', 'SIZE' ), true ) && $choices ) {
					if ( count( $sets ) >= 5 ) {
						$extra[] = $name;
						continue;
					}
					$items  = array();
					$swatch = false;
					foreach ( $choices as $choice ) {
						$text = isset( $choice->text ) ? trim( wp_specialchars_decode( (string) $choice->text, ENT_QUOTES ) ) : '';
						if ( '' === $text ) {
							continue;
						}
						$add  = self::choice_price( $choice, $price, $percent );
						$item = array(
							'key'   => $text,
							'name'  => $text,
							'price' => $add,
						);
						if ( ! empty( $choice->hexCodes ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
							$hex = (string) array_values( (array) $choice->hexCodes )[0]; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
							if ( preg_match( '/^#?[0-9a-f]{6}$/i', $hex ) ) {
								$item['swatch'] = '#' . ltrim( strtolower( $hex ), '#' );
								$swatch         = true;
							}
						}
						$items[] = $item;
					}
					if ( ! $items ) {
						continue;
					}
					$sets[]  = array(
						'name'  => $name,
						'label' => $name,
						'type'  => ( 'SWATCHES' === $type || $swatch ) ? 'basic-swatch' : 'basic-combo',
						'items' => $items,
					);
					$slots[] = $name;
					continue;
				}
				$modifiers[] = array( $type, $name, $choices, ! empty( $option->required ) );
			}
			if ( $extra ) {
				/* translators: %s: option names. */
				$notes['options'] = sprintf( __( 'A product has at most five variation sets: %s left out.', 'wp-easycart' ), implode( ', ', $extra ) );
			}
			$saved = wp_easycart_product_writer::save_options( $product_id, $sets );
			if ( is_wp_error( $saved ) ) {
				$notes['variations'] = $saved->get_error_message();
				$saved               = null;
			}
			if ( $saved && $sets ) {
				$this->save_variations( $product_id, $p, $slots, $saved, $job, $notes );
			}

			/* Checkbox, text, date and file options: the product's own modifiers and questions ( D5 ). */
			foreach ( $modifiers as $modifier ) {
				list( $type, $name, $choices, $required ) = $modifier;
				if ( 'CHECKBOX' === $type ) {
					$items = array();
					foreach ( $choices as $choice ) {
						$text = isset( $choice->text ) ? trim( wp_specialchars_decode( (string) $choice->text, ENT_QUOTES ) ) : '';
						if ( '' === $text ) {
							continue;
						}
						$add = self::choice_price( $choice, $price, $percent );
						if ( $add < 0 ) {
							$negative = true;
						}
						$items[] = array(
							'name'  => $text,
							'price' => max( 0, $add ),
						);
					}
					if ( $items ) {
						$made = wp_easycart_product_writer::add_owned_modifier(
							$product_id,
							array(
								'name'     => $name,
								'type'     => 'checkbox',
								'required' => $required,
								'items'    => $items,
							)
						);
						if ( is_wp_error( $made ) ) {
							$notes[ 'modifier-' . md5( $name ) ] = $made->get_error_message();
						}
					}
					continue;
				}
				$inputs = array(
					'TEXTFIELD' => 'text',
					'TEXTAREA'  => 'textarea',
					'DATE'      => 'date',
					'FILES'     => 'file',
				);
				if ( isset( $inputs[ $type ] ) ) {
					$made = wp_easycart_product_writer::add_owned_input(
						$product_id,
						array(
							'type'     => $inputs[ $type ],
							'label'    => $name,
							'required' => $required,
						)
					);
					if ( is_wp_error( $made ) ) {
						$notes[ 'modifier-' . md5( $name ) ] = $made->get_error_message();
					}
					continue;
				}
				/* translators: %s: option name. */
				$notes[ 'modifier-' . md5( $name ) ] = sprintf( __( 'The option %s is a kind WP EasyCart doesn’t have: left out.', 'wp-easycart' ), $name );
			}
			if ( $percent ) {
				$notes['percent'] = __( 'Choices that add a percent of the price now add that amount at the product’s price.', 'wp-easycart' );
			}
			if ( $negative ) {
				$notes['negative'] = __( 'A tick box choice that took money off now adds nothing: set its price again.', 'wp-easycart' );
			}
		}

		/**
		 * What a choice adds to the price ( a percent becomes that amount at the product's price, D4 ).
		 *
		 * @param object $choice  Ecwid choice.
		 * @param float  $price   The product's price.
		 * @param bool   $percent Set when a percent was turned into an amount.
		 * @return float
		 */
		private static function choice_price( $choice, $price, &$percent ) {
			$modifier = isset( $choice->priceModifier ) && is_numeric( $choice->priceModifier ) ? (float) $choice->priceModifier : 0.0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			if ( 0.0 === $modifier ) {
				return 0.0;
			}
			if ( isset( $choice->priceModifierType ) && 'PERCENT' === strtoupper( (string) $choice->priceModifierType ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$percent = true;
				return round( $price * $modifier / 100, 2 );
			}
			return round( $modifier, 2 );
		}

		/**
		 * Ecwid's variations as the product's variations: SKU, price, stock, weight, picture; combinations Ecwid has none for are
		 * switched off.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          Ecwid product.
		 * @param array  $slots      Slot index => option name.
		 * @param array  $saved      wp_easycart_product_writer::save_options() answer.
		 * @param array  $job        Job.
		 * @param array  $notes      Notes.
		 */
		private function save_variations( $product_id, $p, $slots, $saved, &$job, &$notes ) {
			global $wpdb;
			$combinations = isset( $p->combinations ) ? array_values( (array) $p->combinations ) : array();
			if ( ! $combinations ) {
				return; /* D4: options without variations, each choice adding its price; the product's stock counts */
			}
			$variants    = array();
			$per_variant = false;
			$unmatched   = 0;
			foreach ( $combinations as $combination ) {
				$items = array();
				foreach ( isset( $combination->options ) ? (array) $combination->options : array() as $chosen ) {
					$slot = array_search( trim( wp_specialchars_decode( isset( $chosen->name ) ? (string) $chosen->name : '', ENT_QUOTES ) ), $slots, true );
					if ( false === $slot ) {
						continue;
					}
					$value = trim( wp_specialchars_decode( isset( $chosen->value ) ? (string) $chosen->value : '', ENT_QUOTES ) );
					$map   = isset( $saved['items'][ $slot + 1 ] ) ? (array) $saved['items'][ $slot + 1 ] : array();
					$found = isset( $map[ $value ] ) ? (int) $map[ $value ] : 0;
					if ( ! $found ) {
						foreach ( $map as $key => $item_id ) {
							if ( 0 === strcasecmp( (string) $key, $value ) ) {
								$found = (int) $item_id;
								break;
							}
						}
					}
					if ( $found ) {
						$items[ $slot + 1 ] = $found;
					}
				}
				if ( count( $items ) !== count( $slots ) ) {
					++$unmatched;
					continue;
				}
				$unlimited = ! isset( $combination->unlimited ) || ! empty( $combination->unlimited );
				if ( ! $unlimited ) {
					$per_variant = true;
				}
				$variant = array(
					'items'    => $items,
					'sku'      => isset( $combination->sku ) ? (string) $combination->sku : '',
					'enabled'  => true,
					'tracking' => ! $unlimited,
					'quantity' => $unlimited ? 0 : max( 0, (int) ( isset( $combination->quantity ) ? $combination->quantity : 0 ) ),
				);
				if ( isset( $combination->price ) && is_numeric( $combination->price ) ) {
					$variant['price'] = (float) $combination->price;
				}
				if ( isset( $combination->weight ) && is_numeric( $combination->weight ) ) {
					$variant['weight'] = $this->weight( $combination->weight, $job['settings'] );
				}
				if ( isset( $combination->costPrice ) && is_numeric( $combination->costPrice ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
					$variant['cost'] = (float) $combination->costPrice; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				}
				$image = self::image_address( $combination );
				if ( '' !== $image ) {
					$variant['image'] = $image;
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
					$notes['combinations'] = sprintf( _n( '%d choice combination Ecwid has no variation for was switched off: switch it on in Options & variants if you sell it.', '%d choice combinations Ecwid has no variation for were switched off: switch them on in Options & variants if you sell them.', $off, 'wp-easycart' ), $off );
				}
			}
			if ( $unmatched ) {
				/* translators: %d: number of variations. */
				$notes['unmatched'] = sprintf( _n( '%d variation uses a choice the product no longer has and was left out.', '%d variations use a choice the product no longer has and were left out.', $unmatched, 'wp-easycart' ), $unmatched );
			}
			if ( $per_variant ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET show_stock_quantity = 0 WHERE product_id = %d', $product_id ) );
				wp_easycart_product_writer::rollup_stock( $product_id );
			}
		}

		/**
		 * The product's gallery, copied into the media library once, with its alt text.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          Ecwid product.
		 * @param string $label      Its name.
		 * @param array  $notes      Notes.
		 */
		private function save_images( $product_id, $p, $label, &$notes ) {
			$images = array();
			if ( isset( $p->media->images ) ) {
				$list = array_values( (array) $p->media->images );
				usort(
					$list,
					function ( $a, $b ) {
						$main = (int) ! empty( $b->isMain ) - (int) ! empty( $a->isMain ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
						if ( 0 !== $main ) {
							return $main;
						}
						return (int) ( isset( $a->orderBy ) ? $a->orderBy : 0 ) - (int) ( isset( $b->orderBy ) ? $b->orderBy : 0 ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
					}
				);
				foreach ( $list as $image ) {
					$url = '';
					foreach ( array( 'imageOriginalUrl', 'image1500pxUrl', 'image800pxUrl', 'image400pxUrl' ) as $key ) {
						if ( ! empty( $image->$key ) ) {
							$url = esc_url_raw( (string) $image->$key );
							break;
						}
					}
					if ( '' !== $url ) {
						$images[] = array(
							'url' => $url,
							'alt' => isset( $image->alt->main ) ? (string) $image->alt->main : '',
						);
					}
				}
			}
			if ( ! $images ) {
				$main = self::image_address( $p );
				if ( '' !== $main ) {
					$images[] = array(
						'url' => $main,
						'alt' => '',
					);
				}
				foreach ( isset( $p->galleryImages ) ? (array) $p->galleryImages : array() as $image ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
					$url = ! empty( $image->originalImageUrl ) ? (string) $image->originalImageUrl : ( ! empty( $image->url ) ? (string) $image->url : '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
					if ( '' !== $url ) {
						$images[] = array(
							'url' => esc_url_raw( $url ),
							'alt' => isset( $image->alt ) && is_string( $image->alt ) ? $image->alt : '',
						);
					}
				}
			}
			if ( ! $images ) {
				return;
			}
			$ids    = array();
			$failed = 0;
			foreach ( $images as $image ) {
				$attachment = wp_easycart_product_writer::attachment( $image['url'], $product_id, $label );
				if ( is_wp_error( $attachment ) || ! $attachment ) {
					++$failed;
					continue;
				}
				$attachment = (int) $attachment;
				if ( in_array( $attachment, $ids, true ) ) {
					continue;
				}
				$ids[] = $attachment;
				$alt   = trim( wp_strip_all_tags( $image['alt'] ) );
				if ( '' !== $alt && '' === (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) {
					update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
				}
			}
			if ( $ids ) {
				wp_easycart_product_writer::set_images( $product_id, $ids );
			}
			if ( $failed ) {
				/* translators: %d: number of pictures. */
				$notes['images'] = sprintf( _n( '%d picture could not be copied from Ecwid.', '%d pictures could not be copied from Ecwid.', $failed, 'wp-easycart' ), $failed );
			}
		}

		/**
		 * The product's categories ( an update keeps the categories the store added itself ).
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          Ecwid product.
		 * @param bool   $existing   An update.
		 * @param array  $job        Job.
		 */
		private function save_categories( $product_id, $p, $existing, &$job ) {
			global $wpdb;
			$category_ids = array();
			foreach ( isset( $p->categoryIds ) ? (array) $p->categoryIds : array() as $category ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				$category_ids[] = wp_easycart_import::map_target( $this->id(), $job['site'], 'category', (string) $category );
			}
			$category_ids = array_values( array_filter( $category_ids ) );
			if ( ! $category_ids && ! $existing ) {
				return;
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
			wp_easycart_product_writer::set_categories( $product_id, array_merge( $category_ids, $keep ) );
		}

		/**
		 * The UPC as the product's GTIN ( Search & AI ).
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          Ecwid product.
		 */
		private function save_identifiers( $product_id, $p ) {
			global $wpdb;
			$gtin = '';
			foreach ( isset( $p->attributes ) ? (array) $p->attributes : array() as $attribute ) {
				if ( isset( $attribute->type ) && 'UPC' === strtoupper( (string) $attribute->type ) && isset( $attribute->value ) ) {
					$gtin = preg_replace( '/\D+/', '', (string) $attribute->value );
				}
			}
			if ( ! in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
				return;
			}
			$raw        = $wpdb->get_var( $wpdb->prepare( 'SELECT attribute_value FROM ec_product_google_attributes WHERE product_id = %d', $product_id ) );
			$attributes = json_decode( (string) $raw, true );
			$attributes = is_array( $attributes ) ? $attributes : array();
			if ( ! empty( $attributes['gtin'] ) ) {
				return; /* the store's own stays */
			}
			$attributes['gtin']              = $gtin;
			$attributes['identifier_exists'] = 'yes';
			$json                            = (string) wp_json_encode( $attributes );
			if ( null !== $raw ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_product_google_attributes SET attribute_value = %s WHERE product_id = %d', $json, $product_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_product_google_attributes( product_id, attribute_value ) VALUES( %d, %s )', $product_id, $json ) );
			}
		}

		/**
		 * Ecwid's wholesale prices as volume prices, under the store's rule ( Pro for new writes, else noted ).
		 *
		 * @param int    $product_id EasyCart product.
		 * @param object $p          Ecwid product.
		 * @param array  $notes      Notes.
		 */
		private function save_price_rules( $product_id, $p, &$notes ) {
			$tiers = array();
			foreach ( isset( $p->wholesalePrices ) ? (array) $p->wholesalePrices : array() as $tier ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
				if ( isset( $tier->quantity, $tier->price ) && (int) $tier->quantity > 1 && is_numeric( $tier->price ) ) {
					$tiers[] = array(
						'quantity' => (int) $tier->quantity,
						'price'    => (float) $tier->price,
					);
				}
			}
			if ( ! $tiers ) {
				return;
			}
			/* The product editor's rule ( wp_easycart_admin_pro_gate::price_rules() ); outside wp-admin ( WP-Cron ) the gate is not loaded, so noted. */
			$allowed = function () {
				if ( class_exists( 'wp_easycart_admin_pro_gate' ) && method_exists( 'wp_easycart_admin_pro_gate', 'price_rules' ) ) {
					$gate = wp_easycart_admin_pro_gate::price_rules();
					if ( isset( $gate['state'] ) && 'enabled' === $gate['state'] ) {
						return true;
					}
				}
				return new WP_Error( 'wp_easycart_price_rules', __( 'Volume pricing is a Pro feature.', 'wp-easycart' ) );
			};
			$result  = wp_easycart_product_writer::set_price_rules( $product_id, $tiers, null, $allowed );
			if ( is_wp_error( $result ) ) {
				/* translators: %d: number of prices. */
				$notes['wholesale'] = sprintf( _n( 'Ecwid had %d wholesale price: volume prices need Pro, so add it in the product’s Pricing after upgrading.', 'Ecwid had %d wholesale prices: volume prices need Pro, so add them in the product’s Pricing after upgrading.', count( $tiers ), 'wp-easycart' ), count( $tiers ) );
			}
		}

		// ---- After every product: related products ----.

		/**
		 * Ecwid's related products become the product's related products.
		 *
		 * @param mixed $cursor   How many products were done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_links( $cursor, &$job, $deadline ) {
			global $wpdb;
			$offset = max( 0, (int) $cursor );
			$count  = 0;
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				$query = array(
					'offset'         => $offset,
					'limit'          => self::PAGE,
					'sortBy'         => 'ADDED_TIME_ASC',
					'responseFields' => 'total,count,items(id,relatedProducts(productIds))',
				);
				if ( 'skip' === $this->field( $job['settings'], 'hidden', 'inactive' ) ) {
					$query['enabled'] = 'true';
				}
				$page = $this->request( 'products', $query );
				if ( is_wp_error( $page ) ) {
					$slice          = $this->failed_slice( $page, $offset );
					$slice['count'] = $count;
					return $slice;
				}
				$items = isset( $page->items ) ? (array) $page->items : array();
				if ( ! $items ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
					);
				}
				foreach ( $items as $item ) {
					++$offset;
					++$count;
					$product_id = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', (string) $item->id );
					if ( ! $product_id ) {
						continue;
					}
					$related = array();
					foreach ( isset( $item->relatedProducts->productIds ) ? (array) $item->relatedProducts->productIds : array() as $other ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's fields.
						$target = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', (string) $other );
						if ( $target && $target !== $product_id && ! in_array( $target, $related, true ) ) {
							$related[] = $target;
						}
					}
					if ( $related ) {
						$related = array_pad( array_slice( $related, 0, 4 ), 4, 0 );
						$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET featured_product_id_1 = %d, featured_product_id_2 = %d, featured_product_id_3 = %d, featured_product_id_4 = %d WHERE product_id = %d', $related[0], $related[1], $related[2], $related[3], $product_id ) );
					}
				}
				$total = isset( $page->total ) ? (int) $page->total : 0;
				if ( $offset >= $total ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
					);
				}
			}
			return array(
				'cursor' => $offset,
				'done'   => false,
				'count'  => $count,
			);
		}

		// ---- Reviews ----.

		/**
		 * Reviews of imported products ( D6 ): published ones shown, moderated ones held.
		 *
		 * @param mixed $cursor   How many reviews were done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_reviews( $cursor, &$job, $deadline ) {
			$offset = max( 0, (int) $cursor );
			$count  = 0;
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				$page = $this->request(
					'reviews',
					array(
						'offset' => $offset,
						'limit'  => self::PAGE,
					)
				);
				if ( is_wp_error( $page ) ) {
					$slice          = $this->failed_slice( $page, $offset );
					$slice['count'] = $count;
					return $slice;
				}
				$items = isset( $page->items ) ? (array) $page->items : array();
				if ( ! $items ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
					);
				}
				foreach ( $items as $review ) {
					++$offset;
					++$count;
					$this->import_review( $review, $job );
				}
				$total = isset( $page->total ) ? (int) $page->total : 0;
				if ( $offset >= $total ) {
					return array(
						'cursor' => $offset,
						'done'   => true,
						'count'  => $count,
					);
				}
			}
			return array(
				'cursor' => $offset,
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * One review.
		 *
		 * @param object $review Ecwid review.
		 * @param array  $job    Job.
		 */
		private function import_review( $review, &$job ) {
			$review_id = isset( $review->id ) ? (string) $review->id : '';
			$name      = isset( $review->reviewerInfo->name ) ? (string) $review->reviewerInfo->name : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			$text      = isset( $review->review ) ? (string) $review->review : '';
			$label     = wp_html_excerpt( wp_strip_all_tags( ( '' !== $name ? $name . ': ' : '' ) . $text ), 80, '…' );
			if ( '' === $review_id ) {
				return;
			}
			$product = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', isset( $review->productId ) ? (string) $review->productId : '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			if ( ! $product || wp_easycart_import::map_target( $this->id(), $job['site'], 'review', $review_id ) ) {
				$this->record( $job, 'review', $review_id, 'skipped', array( 'label' => $label ) );
				return;
			}
			$rating = isset( $review->rating ) ? (int) $review->rating : 0;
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
				return;
			}
			$status  = isset( $review->status ) ? strtolower( (string) $review->status ) : 'published';
			$email   = isset( $review->reviewerInfo->email ) ? (string) $review->reviewerInfo->email : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid's field.
			$created = 0;
			foreach ( array( 'createTimestamp', 'createDate' ) as $key ) {
				if ( ! empty( $review->$key ) ) {
					$created = is_numeric( $review->$key ) ? (int) $review->$key : (int) strtotime( (string) $review->$key );
					break;
				}
			}
			$made = wp_easycart_review_writer::create(
				array(
					'product_id' => $product,
					'rating'     => $rating,
					'text'       => $text,
					'name'       => $name,
					'email'      => is_email( $email ) ? $email : '',
					'date'       => $created > 0 ? $created : time(),
					'approved'   => 'published' === $status,
				),
				'import'
			);
			if ( is_wp_error( $made ) ) {
				$this->record(
					$job,
					'review',
					$review_id,
					'failed',
					array(
						'label'   => $label,
						'message' => $made->get_error_message(),
					)
				);
				return;
			}
			$this->record(
				$job,
				'review',
				$review_id,
				'imported',
				array(
					'target_id' => (int) $made,
					'label'     => $label,
					'message'   => 'published' === $status ? '' : __( 'Waiting for approval in Ecwid: held here too.', 'wp-easycart' ),
				)
			);
		}
	}

	wp_easycart_import_ecwid::init();

endif;
