<?php
/**
 * WP EasyCart import: Shopify through its Admin API ( 6.0.9, PR 7 of the importers plan ).
 *
 * Since January 1, 2026 no new custom app can be made in the Shopify admin: the merchant makes one in Shopify's Dev Dashboard with read
 * scopes, installs it on the store and pastes the shop address, Client ID and Client secret ( D17 ); the import asks for a 24-hour token
 * itself ( the client credentials grant ). An older app's shpat_ token works too. Everything is read in GraphQL bulk operations: a JSONL
 * file Shopify prepares, downloaded into a private folder and worked through in slices. Collections become categories; products bring
 * their variations with stock and cost, pictures and vendor; customers and every order ( read_all_orders ) go through
 * wp_easycart_import_history. Nothing is ever written to Shopify.
 *
 * @package WP EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_shopify' ) ) :

	/**
	 * Shopify.
	 */
	class wp_easycart_import_shopify extends wp_easycart_import_api_source {

		/** The connection. */
		const OPTION = 'wp_easycart_import_shopify';

		/** The Admin API version. */
		const VERSION = '2026-10';

		/** The scopes the import reads with. */
		const SCOPES = array( 'read_products', 'read_inventory', 'read_customers', 'read_orders', 'read_all_orders' );

		/**
		 * What detect() found this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * The last token Shopify gave this request: token, expires.
		 *
		 * @var array
		 */
		private $issued = array(
			'token'   => '',
			'expires' => 0,
		);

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
			return 'shopify';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Shopify';
		}

		/**
		 * In a line.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products, collections, customers and every past order, read through Shopify’s API with an app you make in Shopify.', 'wp-easycart' );
		}

		/**
		 * The store this connection reads ( one map per Shopify store ).
		 *
		 * @return string
		 */
		public function site() {
			$shop = (string) $this->saved()['shop'];
			return '' !== $shop ? substr( 'shop:' . $shop, 0, 40 ) : 'shopify';
		}

		/**
		 * The saved connection with Shopify's keys.
		 *
		 * @return array
		 */
		public function saved() {
			return array_merge(
				array(
					'shop'          => '',
					'client_id'     => '',
					'secret'        => '',
					'token_expires' => 0,
					'domain'        => '',
					'weight_unit'   => '',
					'scopes'        => array(),
				),
				parent::saved()
			);
		}

		/**
		 * A shop address as Shopify's own ( store.myshopify.com ), from what a merchant pastes.
		 *
		 * @param string $value Shop address, an admin address or a handle.
		 * @return string '' when it is not one.
		 */
		public static function clean_shop( $value ) {
			$value = strtolower( trim( (string) $value ) );
			if ( preg_match( '#admin\.shopify\.com/store/([a-z0-9][a-z0-9\-]*)#', $value, $m ) ) {
				return $m[1] . '.myshopify.com';
			}
			$value = preg_replace( '#^https?://#', '', $value );
			$value = preg_replace( '#[/?\#].*$#', '', $value );
			if ( preg_match( '/^[a-z0-9][a-z0-9\-]*$/', $value ) ) {
				return $value . '.myshopify.com';
			}
			return preg_match( '/^[a-z0-9][a-z0-9\-]*\.myshopify\.com$/', $value ) ? $value : '';
		}

		/**
		 * A connection the import may use.
		 *
		 * @return array|null
		 */
		public function connection() {
			$saved = $this->saved();
			return ( '' !== $saved['shop'] && ( '' !== $saved['token'] || '' !== $saved['secret'] ) && $this->key_live() ) ? $saved : null;
		}

		/**
		 * An access token: the pasted shpat_ token, else the 24-hour token, asked for again an hour before it ends.
		 *
		 * @param array $connection Connection.
		 * @param bool  $fresh      Ask Shopify again.
		 * @return string|WP_Error
		 */
		private function token( $connection, $fresh = false ) {
			if ( 0 === strpos( (string) $connection['secret'], 'shpat_' ) ) {
				return (string) $connection['secret'];
			}
			if ( ! $fresh && '' !== (string) $connection['token'] && (int) $connection['token_expires'] > time() + HOUR_IN_SECONDS ) {
				return (string) $connection['token'];
			}
			$answer = $this->http(
				'POST',
				'https://' . $connection['shop'] . '/admin/oauth/access_token',
				array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				http_build_query(
					array(
						'grant_type'    => 'client_credentials',
						'client_id'     => (string) $connection['client_id'],
						'client_secret' => (string) $connection['secret'],
					)
				)
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			if ( 200 !== $answer['status'] || ! is_object( $answer['data'] ) || empty( $answer['data']->access_token ) ) {
				$code = is_object( $answer['data'] ) && isset( $answer['data']->error ) ? (string) $answer['data']->error : '';
				if ( 404 === $answer['status'] ) {
					$text = __( 'Shopify has no store at that address. Use the store’s myshopify.com address.', 'wp-easycart' );
				} elseif ( 'shop_not_permitted' === $code ) {
					$text = __( 'Shopify only lets an app made in the store’s own organization connect this way. Make the app while signed in as the store’s owner or staff, or export a products file and choose Another store’s spreadsheet.', 'wp-easycart' );
				} else {
					$text = __( 'Shopify refused the Client ID and secret. Check that the app is released and installed on this store, and that both come from its Settings page.', 'wp-easycart' );
				}
				return new WP_Error( 'wp_easycart_shopify_auth', $text, array( 'status' => $answer['status'] ) );
			}
			$this->issued = array(
				'token'   => (string) $answer['data']->access_token,
				'expires' => time() + ( isset( $answer['data']->expires_in ) ? (int) $answer['data']->expires_in : DAY_IN_SECONDS ),
			);
			$saved        = $this->saved();
			if ( $saved['shop'] === $connection['shop'] && $saved['secret'] === $connection['secret'] ) {
				$saved['token']         = $this->issued['token'];
				$saved['token_expires'] = $this->issued['expires'];
				update_option( self::OPTION, $saved, false );
			}
			return $this->issued['token'];
		}

		/**
		 * A GraphQL request.
		 *
		 * @param string     $query      Query.
		 * @param array      $variables  Variables.
		 * @param array|null $connection Connection ( null = the saved one ).
		 * @param bool       $retried    Asked again with a new token.
		 * @return object|WP_Error The answer's data.
		 */
		public function graphql( $query, $variables = array(), $connection = null, $retried = false ) {
			$connection = ( null === $connection ) ? $this->connection() : $connection;
			if ( ! $connection ) {
				return new WP_Error( 'wp_easycart_shopify_connect', __( 'Connect your Shopify store first.', 'wp-easycart' ) );
			}
			$token = $this->token( $connection, $retried );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$body = array( 'query' => $query );
			if ( $variables ) {
				$body['variables'] = $variables;
			}
			$answer = $this->http( 'POST', 'https://' . $connection['shop'] . '/admin/api/' . self::VERSION . '/graphql.json', array( 'X-Shopify-Access-Token' => $token ), $body );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$status = $answer['status'];
			if ( 401 === $status && ! $retried && 0 !== strpos( (string) $connection['secret'], 'shpat_' ) ) {
				return $this->graphql( $query, $variables, $connection, true );
			}
			if ( 429 === $status ) {
				return new WP_Error( 'wp_easycart_shopify_rate', __( 'Shopify asked for a short break. The import carries on in a moment.', 'wp-easycart' ), array( 'wait' => 2 ) );
			}
			if ( 401 === $status ) {
				return new WP_Error( 'wp_easycart_shopify_auth', __( 'Shopify refused the token. Connect again with your app’s Client ID and secret.', 'wp-easycart' ), array( 'status' => 401 ) );
			}
			if ( 402 === $status || 423 === $status ) {
				return new WP_Error( 'wp_easycart_shopify_closed', __( 'Shopify says this store is closed, frozen or locked. Open it again in Shopify, then connect.', 'wp-easycart' ), array( 'status' => $status ) );
			}
			if ( 403 === $status ) {
				return new WP_Error( 'wp_easycart_shopify_scope', __( 'Your Shopify app doesn’t have permission to read this. Add the read scopes listed here to the app, release a new version, then connect again.', 'wp-easycart' ), array( 'status' => 403 ) );
			}
			if ( $status < 200 || $status >= 300 || ! is_object( $answer['data'] ) ) {
				/* translators: %d: HTTP status. */
				return new WP_Error( 'wp_easycart_shopify_http', sprintf( __( 'Shopify did not answer ( %d ). Press Resume to try again.', 'wp-easycart' ), $status ), array( 'status' => $status ) );
			}
			if ( ! empty( $answer['data']->errors ) ) {
				$first = is_array( $answer['data']->errors ) ? $answer['data']->errors[0] : $answer['data']->errors;
				$code  = isset( $first->extensions->code ) ? (string) $first->extensions->code : '';
				if ( 'THROTTLED' === $code ) {
					return new WP_Error( 'wp_easycart_shopify_rate', __( 'Shopify asked for a short break. The import carries on in a moment.', 'wp-easycart' ), array( 'wait' => 2 ) );
				}
				if ( 'ACCESS_DENIED' === $code ) {
					return new WP_Error( 'wp_easycart_shopify_scope', __( 'Your Shopify app doesn’t have permission to read this. Add the read scopes listed here to the app, release a new version, then connect again.', 'wp-easycart' ) );
				}
				/* translators: %s: Shopify's words. */
				return new WP_Error( 'wp_easycart_shopify_query', sprintf( __( 'Shopify could not answer: %s', 'wp-easycart' ), isset( $first->message ) ? wp_strip_all_tags( (string) $first->message ) : '' ) );
			}
			return isset( $answer['data']->data ) ? $answer['data']->data : new stdClass();
		}

		// ---- Connecting ----.

		/**
		 * The connect step ( D17: Shopify's Dev Dashboard steps with the exact scopes ).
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
				'title'  => __( 'Connect your Shopify store', 'wp-easycart' ),
				'intro'  => __( 'WP EasyCart reads your store through Shopify’s API with an app of your own. It only reads: nothing changes in Shopify.', 'wp-easycart' ),
				'site'   => null,
				'steps'  => array(
					__( 'In Shopify, open Settings › Apps › Develop apps and choose Build apps in Dev Dashboard. Choose Create app › Start from Dev Dashboard and name it.', 'wp-easycart' ),
					array(
						'text'  => __( 'On the app’s Versions page, add these Admin API scopes, then press Release:', 'wp-easycart' ),
						'codes' => self::SCOPES,
					),
					__( 'In the app’s Settings › Access requests, turn on bulk queries.', 'wp-easycart' ),
					__( 'Press Install app and choose this store.', 'wp-easycart' ),
					__( 'Copy the Client ID and the Client secret from the app’s Settings.', 'wp-easycart' ),
				),
				'fields' => array(
					array(
						'key'         => 'shop',
						'type'        => 'text',
						'label'       => __( 'Store address', 'wp-easycart' ),
						'help'        => __( 'Your store’s myshopify.com address, as in your Shopify admin.', 'wp-easycart' ),
						'placeholder' => 'my-store.myshopify.com',
						'value'       => (string) $saved['shop'],
					),
					array(
						'key'         => 'client_id',
						'type'        => 'text',
						'label'       => __( 'Client ID', 'wp-easycart' ),
						'help'        => __( 'Leave this empty when you paste an Admin API access token below ( an app made before 2026 ).', 'wp-easycart' ),
						'placeholder' => '',
						'value'       => (string) $saved['client_id'],
					),
					array(
						'key'         => 'secret',
						'type'        => 'secret',
						'label'       => __( 'Client secret', 'wp-easycart' ),
						'help'        => __( 'Or an older app’s Admin API access token ( it starts with shpat_ ). Kept only for this import.', 'wp-easycart' ),
						'placeholder' => '',
						'value'       => '',
					),
				),
				'button' => __( 'Connect', 'wp-easycart' ),
				'note'   => __( 'The app must be made in the same Shopify organization as the store. A collaborator account can’t: export a products file from Shopify and choose Another store’s spreadsheet instead.', 'wp-easycart' ),
				'help'   => array(
					'label' => __( 'How to get API access', 'wp-easycart' ),
					'url'   => 'https://shopify.dev/docs/apps/build/dev-dashboard/get-api-access-tokens',
				),
			);
			if ( ! empty( $detect['refused'] ) && ! empty( $detect['status'] ) ) {
				$form['error'] = (string) $detect['status'];
			}
			return $form;
		}

		/**
		 * Connect: checked with Shopify first; the key is kept only for this import ( D5 ).
		 *
		 * @param array $values shop, client_id, secret.
		 * @return array|WP_Error message.
		 */
		public function connect( $values ) {
			$values = (array) $values;
			$shop   = self::clean_shop( isset( $values['shop'] ) ? $values['shop'] : '' );
			$client = isset( $values['client_id'] ) ? trim( (string) $values['client_id'] ) : '';
			$secret = isset( $values['secret'] ) ? trim( preg_replace( '/\s+/', '', (string) $values['secret'] ) ) : '';
			if ( '' === $shop ) {
				return new WP_Error( 'wp_easycart_shopify_shop', __( 'Enter your store’s myshopify.com address.', 'wp-easycart' ), array( 'field' => 'shop' ) );
			}
			if ( '' === $secret ) {
				return new WP_Error( 'wp_easycart_shopify_secret', __( 'Paste the app’s Client secret.', 'wp-easycart' ), array( 'field' => 'secret' ) );
			}
			if ( 0 !== strpos( $secret, 'shpat_' ) ) {
				if ( 0 === strpos( $secret, 'shpss_' ) && '' === $client ) {
					return new WP_Error( 'wp_easycart_shopify_client', __( 'Paste the Client ID too: it is on the same Settings page.', 'wp-easycart' ), array( 'field' => 'client_id' ) );
				}
				if ( '' === $client ) {
					return new WP_Error( 'wp_easycart_shopify_client', __( 'Paste the app’s Client ID, or an Admin API access token that starts with shpat_.', 'wp-easycart' ), array( 'field' => 'client_id' ) );
				}
				if ( ! preg_match( '/^[A-Za-z0-9_\-]{8,200}$/', $secret ) || ! preg_match( '/^[A-Za-z0-9_\-]{8,200}$/', $client ) ) {
					return new WP_Error( 'wp_easycart_shopify_secret', __( 'That doesn’t look like a Client ID and secret. Copy them again from the app’s Settings.', 'wp-easycart' ), array( 'field' => 'secret' ) );
				}
			}
			$connection = array_merge(
				$this->saved(),
				array(
					'shop'          => $shop,
					'client_id'     => $client,
					'secret'        => $secret,
					'token'         => '',
					'token_expires' => 0,
				)
			);
			$info       = $this->graphql( '{ shop { name currencyCode weightUnit myshopifyDomain primaryDomain { url host } } currentAppInstallation { accessScopes { handle } } }', array(), $connection );
			if ( is_wp_error( $info ) ) {
				return $info;
			}
			$scopes = array();
			foreach ( isset( $info->currentAppInstallation->accessScopes ) ? (array) $info->currentAppInstallation->accessScopes : array() as $scope ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				$scopes[] = (string) $scope->handle;
			}
			if ( ! in_array( 'read_products', $scopes, true ) ) {
				return new WP_Error( 'wp_easycart_shopify_scope', __( 'Your Shopify app can’t read products. Give it the read scopes listed above, release a new version and install it again, then connect.', 'wp-easycart' ), array( 'field' => 'secret' ) );
			}
			$saved = array_merge(
				$connection,
				array(
					'token'         => 0 === strpos( $secret, 'shpat_' ) ? '' : $this->issued['token'],
					'token_expires' => 0 === strpos( $secret, 'shpat_' ) ? 0 : (int) $this->issued['expires'],
					'name'          => isset( $info->shop->name ) ? (string) $info->shop->name : '',
					'currency'      => isset( $info->shop->currencyCode ) ? strtoupper( (string) $info->shop->currencyCode ) : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'weight_unit'   => isset( $info->shop->weightUnit ) ? (string) $info->shop->weightUnit : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'domain'        => isset( $info->shop->primaryDomain->host ) ? (string) $info->shop->primaryDomain->host : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'scopes'        => $scopes,
				)
			);
			$this->save_key( $saved );
			$this->detected = null;
			delete_transient( $this->counts_key() );
			/* translators: %s: store name. */
			return array( 'message' => sprintf( __( 'Connected to %s.', 'wp-easycart' ), '' !== $saved['name'] ? $saved['name'] : $shop ) );
		}

		/**
		 * What stays once the key goes.
		 *
		 * @return string[]
		 */
		protected function kept_after_key() {
			return array( 'shop', 'name', 'domain' );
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
			return 'wpec_import_shopify_counts_' . md5( (string) $this->saved()['shop'] );
		}

		// ---- What is there ----.

		/**
		 * The products list's start screen: never a request to Shopify.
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
				'status' => $connected ? ( is_array( $counts ) ? sprintf( __( 'Connected to %1$s · %2$s products', 'wp-easycart' ), $name, number_format_i18n( (int) $counts['products'] ) ) : sprintf( __( 'Connected to %s', 'wp-easycart' ), $name ) ) : __( 'Products, collections, customers and orders, with an app you make in Shopify', 'wp-easycart' ),
				'note'   => '',
				'count'  => is_array( $counts ) ? (int) $counts['products'] : null,
				'url'    => '',
				'action' => $connected ? '' : __( 'Connect Shopify', 'wp-easycart' ),
			);
		}

		/**
		 * The store's counts ( kept 10 minutes ).
		 *
		 * @param bool $fresh Ask again.
		 * @return array|WP_Error
		 */
		private function counts( $fresh ) {
			$kept = $fresh ? false : get_transient( $this->counts_key() );
			if ( is_array( $kept ) ) {
				return $kept;
			}
			$data = $this->graphql( '{ productsCount { count } collectionsCount { count } customersCount { count } ordersCount { count } }' );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$n      = function ( $key ) use ( $data ) {
				return isset( $data->$key->count ) ? (int) $data->$key->count : 0;
			};
			$counts = array(
				'products'    => $n( 'productsCount' ),
				'collections' => $n( 'collectionsCount' ),
				'customers'   => $n( 'customersCount' ),
				'orders'      => $n( 'ordersCount' ),
			);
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
					'status'    => __( 'Connect your Shopify store to see what can come across.', 'wp-easycart' ),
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
			$missing = array_values( array_diff( self::SCOPES, (array) $saved['scopes'] ) );
			if ( $missing ) {
				/* translators: %s: scope names. */
				$checks[] = array( 'warn', __( 'Missing scopes', 'wp-easycart' ), sprintf( __( 'Your app can’t read %s. What they cover is left out: add them to the app, release a new version, then connect again.', 'wp-easycart' ), implode( ', ', $missing ) ) );
			}
			if ( in_array( 'read_orders', (array) $saved['scopes'], true ) && ! in_array( 'read_all_orders', (array) $saved['scopes'], true ) ) {
				$checks[] = array( 'warn', __( 'Only recent orders', 'wp-easycart' ), __( 'Without read_all_orders Shopify hands over only the last 60 days of orders.', 'wp-easycart' ) );
			}
			$ec_currency = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( '' !== $saved['currency'] && $saved['currency'] !== $ec_currency ) {
				/* translators: 1: Shopify's currency code, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'Shopify prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $saved['currency'], $ec_currency ) );
			} elseif ( '' !== $saved['currency'] ) {
				/* translators: %s: currency code. */
				$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $saved['currency'] ) );
			}
			if ( $counts['customers'] ) {
				$checks[] = array( 'info', __( 'Customer names and emails', 'wp-easycart' ), __( 'Shopify may hold back customers’ names and emails from a custom app on its Basic plan. The report names any customer it held back.', 'wp-easycart' ) );
			}
			$checks[]       = array( 'info', __( 'Subscriptions and gift cards', 'wp-easycart' ), __( 'Subscriptions, saved cards and gift card balances stay with Shopify. Gift card products come across switched off.', 'wp-easycart' ) );
			$this->detected = array(
				'available'  => $counts['products'] > 0 || $counts['customers'] > 0 || $counts['orders'] > 0,
				'connected'  => true,
				'disconnect' => true,
				/* translators: 1: store name, 2: shop address. */
				'status'     => sprintf( __( 'Connected to %1$s ( %2$s )', 'wp-easycart' ), $saved['name'], $saved['shop'] ),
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
			$c      = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n      = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			$scopes = (array) $this->saved()['scopes'];
			$ready  = wp_easycart_import_history::ready();
			return array(
				'products'  => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: %s: number of collections. */
					'desc'      => sprintf( __( 'With their variations, stock and cost, pictures, vendors as brands and %s collections as categories', 'wp-easycart' ), number_format_i18n( $n( 'collections' ) ) ),
					'count'     => $n( 'products' ),
					'available' => $n( 'products' ) > 0,
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Accounts with their addresses and newsletter choice. Passwords never come across: the report emails each customer a link to choose one.', 'wp-easycart' ),
					'count'     => $n( 'customers' ),
					'available' => $ready && $n( 'customers' ) > 0 && in_array( 'read_customers', $scopes, true ),
					'default'   => true,
					'note'      => in_array( 'read_customers', $scopes, true ) ? '' : __( 'Needs read_customers', 'wp-easycart' ),
				),
				'orders'    => array(
					'label'     => __( 'Past orders', 'wp-easycart' ),
					'desc'      => __( 'Every order with its refunds and tracking, kept as it was. No emails go out and no stock is taken.', 'wp-easycart' ),
					'count'     => $n( 'orders' ),
					'available' => $ready && $n( 'orders' ) > 0 && in_array( 'read_orders', $scopes, true ),
					'default'   => true,
					'note'      => in_array( 'read_orders', $scopes, true ) ? '' : __( 'Needs read_orders', 'wp-easycart' ),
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
			$saved = $this->saved();
			return $this->hosted_fields( '' !== (string) $saved['domain'] ? (string) $saved['domain'] : (string) $saved['shop'] );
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
				$phases[] = 'collections';
				$phases[] = 'products';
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
				'collections' => __( 'Collections', 'wp-easycart' ),
				'products'    => __( 'Products', 'wp-easycart' ),
				'customers'   => __( 'Customers', 'wp-easycart' ),
				'orders'      => __( 'Past orders', 'wp-easycart' ),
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
			$c   = $this->detect()['counts'];
			$key = 'collections' === $phase ? 'collections' : $phase;
			$n   = isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			return ( $trial && 'collections' !== $phase ) ? min( wp_easycart_import::TRIAL, $n ) : $n;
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
			if ( 'collections' === $phase ) {
				return $this->run_collections( $cursor, $job, $deadline );
			}
			if ( in_array( $phase, array( 'products', 'customers', 'orders' ), true ) ) {
				return $this->run_bulk( $phase, $cursor, $job, $deadline );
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
			$this->finish_hosted( $job, array( 'products', 'collections' ) );
		}

		/**
		 * The report's next steps: uninstall the app once the import is done.
		 *
		 * @param array $job Job.
		 * @return array
		 */
		public function next_steps( $job ) {
			$shop = (string) $this->saved()['shop'];
			return array(
				$this->key_step(
					__( 'Uninstall the app in Shopify', 'wp-easycart' ),
					__( 'Once you are done importing, uninstall the app you made for WP EasyCart in Settings › Apps, so its Client secret no longer opens your store.', 'wp-easycart' ),
					'' !== $shop ? 'https://admin.shopify.com/store/' . rawurlencode( str_replace( '.myshopify.com', '', $shop ) ) . '/settings/apps' : '',
					__( 'Open Shopify’s apps', 'wp-easycart' )
				),
			);
		}

		// ---- Collections ----.

		/**
		 * The collections phase: each collection a category ( 100 a request ).
		 *
		 * @param mixed $cursor   Shopify's page cursor.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_collections( $cursor, &$job, $deadline ) {
			$after = is_string( $cursor ) && '' !== $cursor ? $cursor : null;
			$count = 0;
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				$data = $this->graphql(
					'query( $after: String ) { collections( first: 100, after: $after ) { pageInfo { hasNextPage endCursor } nodes { id handle title descriptionHtml image { url } } } }',
					array( 'after' => $after )
				);
				if ( is_wp_error( $data ) ) {
					return $this->failed_slice( $data, $after, $count );
				}
				foreach ( isset( $data->collections->nodes ) ? (array) $data->collections->nodes : array() as $collection ) {
					++$count;
					$this->import_category(
						$job,
						self::numeric( $collection->id ),
						array(
							'name'        => isset( $collection->title ) ? (string) $collection->title : '',
							'description' => isset( $collection->descriptionHtml ) ? (string) $collection->descriptionHtml : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
							'image'       => isset( $collection->image->url ) ? (string) $collection->image->url : '',
							'path'        => isset( $collection->handle ) ? 'collections/' . (string) $collection->handle : null,
						)
					);
				}
				$more  = ! empty( $data->collections->pageInfo->hasNextPage ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				$after = $more ? (string) $data->collections->pageInfo->endCursor : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				if ( ! $more ) {
					return array(
						'cursor' => null,
						'done'   => true,
						'count'  => $count,
					);
				}
			}
			return array(
				'cursor' => $after,
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * The number at the end of a Shopify id ( gid://shopify/Product/123 → 123 ).
		 *
		 * @param string $gid Id.
		 * @return string
		 */
		public static function numeric( $gid ) {
			return preg_match( '#/(\d+)(\?.*)?$#', (string) $gid, $m ) ? $m[1] : (string) $gid;
		}

		/**
		 * What kind of thing a Shopify id names ( Product, ProductVariant, MediaImage, Collection … ).
		 *
		 * @param string $gid Id.
		 * @return string
		 */
		private static function kind( $gid ) {
			return preg_match( '#^gid://shopify/([A-Za-z]+)/#', (string) $gid, $m ) ? $m[1] : '';
		}

		// ---- Bulk operations ----.

		/**
		 * The bulk query of a phase.
		 *
		 * @param string $phase products | customers | orders.
		 * @return string
		 */
		private static function bulk_query( $phase ) {
			$money   = '{ shopMoney { amount } }';
			$address = '{ firstName lastName company address1 address2 city provinceCode zip countryCodeV2 phone }';
			if ( 'products' === $phase ) {
				return '{ products { edges { node { id handle title descriptionHtml status vendor productType isGiftCard updatedAt seo { description } options { name position optionValues { name swatch { color } } } '
					. 'media { edges { node { ... on MediaImage { id alt image { url altText } } } } } '
					. 'collections { edges { node { id } } } '
					. 'variants { edges { node { id sku price compareAtPrice barcode inventoryQuantity position selectedOptions { name value } image { url } inventoryItem { tracked requiresShipping unitCost { amount } measurement { weight { unit value } } } } } } } } } }';
			}
			if ( 'customers' === $phase ) {
				return '{ customers { edges { node { id firstName lastName createdAt note defaultEmailAddress { emailAddress marketingState } defaultAddress ' . $address . ' } } } }';
			}
			return '{ orders { edges { node { id name createdAt processedAt cancelledAt displayFinancialStatus displayFulfillmentStatus email note discountCodes paymentGatewayNames '
				. 'customer { id } subtotalPriceSet ' . $money . ' totalShippingPriceSet ' . $money . ' totalTaxSet ' . $money . ' totalDiscountsSet ' . $money . ' totalPriceSet ' . $money . ' '
				. 'shippingLine { title } billingAddress ' . $address . ' shippingAddress ' . $address . ' '
				. 'refunds { createdAt note totalRefundedSet ' . $money . ' } fulfillments { createdAt trackingInfo { company number } } '
				. 'lineItems { edges { node { id name sku quantity currentQuantity variantTitle requiresShipping originalUnitPriceSet ' . $money . ' product { id } } } } } } } }';
		}

		/**
		 * A bulk phase: start the operation, wait for Shopify to prepare the file, download it, then work through it.
		 *
		 * @param string $phase    products | customers | orders.
		 * @param mixed  $cursor   op, file, offset.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		private function run_bulk( $phase, $cursor, &$job, $deadline ) {
			$cursor = is_array( $cursor ) ? $cursor : array();
			if ( empty( $cursor['op'] ) && empty( $cursor['file'] ) ) {
				$start = $this->graphql(
					'mutation( $q: String! ) { bulkOperationRunQuery( query: $q ) { bulkOperation { id status } userErrors { field message } } }',
					array( 'q' => self::bulk_query( $phase ) )
				);
				if ( is_wp_error( $start ) ) {
					return $this->failed_slice( $start, $cursor );
				}
				$errors = isset( $start->bulkOperationRunQuery->userErrors ) ? (array) $start->bulkOperationRunQuery->userErrors : array(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				if ( $errors ) {
					$words = isset( $errors[0]->message ) ? (string) $errors[0]->message : '';
					if ( false !== stripos( $words, 'already in progress' ) ) {
						return array(
							'cursor' => $cursor,
							'done'   => false,
							'count'  => 0,
							'wait'   => 10,
						);
					}
					return array(
						'cursor' => $cursor,
						'done'   => false,
						'count'  => 0,
						'error'  => preg_match( '/access|permission|not allowed|denied/i', $words )
							? __( 'Shopify did not let your app start an export. In the app’s Settings › Access requests, turn on bulk queries, then press Resume.', 'wp-easycart' )
							/* translators: %s: Shopify's words. */
							: sprintf( __( 'Shopify could not start the export: %s', 'wp-easycart' ), wp_strip_all_tags( $words ) ),
					);
				}
				$cursor = array(
					'op'     => (string) $start->bulkOperationRunQuery->bulkOperation->id, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'file'   => '',
					'offset' => 0,
				);
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => 0,
					'wait'   => 2,
				);
			}
			if ( empty( $cursor['file'] ) ) {
				$poll = $this->graphql( 'query( $id: ID! ) { node( id: $id ) { ... on BulkOperation { id status errorCode objectCount url } } }', array( 'id' => (string) $cursor['op'] ) );
				if ( is_wp_error( $poll ) ) {
					return $this->failed_slice( $poll, $cursor );
				}
				$status = isset( $poll->node->status ) ? (string) $poll->node->status : '';
				if ( in_array( $status, array( 'CREATED', 'RUNNING' ), true ) ) {
					return array(
						'cursor' => $cursor,
						'done'   => false,
						'count'  => 0,
						'wait'   => 3,
					);
				}
				if ( 'COMPLETED' !== $status ) {
					$code = isset( $poll->node->errorCode ) ? (string) $poll->node->errorCode : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					return array(
						'cursor' => array(),
						'done'   => false,
						'count'  => 0,
						'error'  => 'ACCESS_DENIED' === $code ? __( 'Your Shopify app doesn’t have permission to read this. Add the read scopes listed here to the app, release a new version, then connect again.', 'wp-easycart' ) : __( 'Shopify could not finish the export. Press Resume to ask again.', 'wp-easycart' ),
					);
				}
				if ( empty( $poll->node->url ) ) {
					return array(
						'cursor' => null,
						'done'   => true,
						'count'  => 0,
					);
				}
				$file = $this->download_bulk( (string) $poll->node->url, $phase );
				if ( is_wp_error( $file ) ) {
					return $this->failed_slice( $file, $cursor );
				}
				$cursor['file']   = $file;
				$cursor['offset'] = 0;
			}
			return $this->read_bulk( $phase, $cursor, $job, $deadline );
		}

		/**
		 * Download a bulk file into the private folder.
		 *
		 * @param string $url   Shopify's address for the file.
		 * @param string $phase Phase.
		 * @return string|WP_Error The file's path.
		 */
		private function download_bulk( $url, $phase ) {
			$dir = $this->work_dir();
			if ( '' === $dir ) {
				return new WP_Error( 'wp_easycart_shopify_folder', __( 'WP EasyCart could not make a private folder for Shopify’s export. Check that the uploads folder can be written to.', 'wp-easycart' ) );
			}
			$file     = $dir . '/shopify-' . $phase . '-' . wp_generate_password( 12, false ) . '.jsonl';
			$response = wp_remote_get(
				$url,
				array(
					'timeout'  => 120,
					'stream'   => true,
					'filename' => $file,
				)
			);
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_file( $file ) ) {
				wp_delete_file( $file );
				return new WP_Error( 'wp_easycart_shopify_download', __( 'Shopify’s export could not be downloaded. Press Resume to try again.', 'wp-easycart' ), array( 'wait' => 5 ) );
			}
			return $file;
		}

		/**
		 * Work through a bulk file: each top-level object with the lines that follow it ( Shopify writes an object's children after it ).
		 *
		 * @param string $phase    Phase.
		 * @param array  $cursor   op, file, offset.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		private function read_bulk( $phase, $cursor, &$job, $deadline ) {
			$entity = array(
				'products'  => 'product',
				'customers' => 'customer',
				'orders'    => 'order',
			)[ $phase ];
			$handle = is_file( $cursor['file'] ) ? fopen( $cursor['file'], 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a file the import downloaded.
			if ( ! $handle ) {
				return array(
					'cursor' => array(),
					'done'   => false,
					'count'  => 0,
					'error'  => __( 'Shopify’s export file went missing. Press Resume to ask for it again.', 'wp-easycart' ),
				);
			}
			fseek( $handle, (int) $cursor['offset'] );
			$count = 0;
			$group = null;
			$users = array();
			$done  = false;
			while ( true ) {
				$at   = ftell( $handle );
				$line = fgets( $handle );
				$obj  = ( false !== $line && '' !== trim( $line ) ) ? json_decode( $line ) : null;
				if ( false !== $line && ! is_object( $obj ) ) {
					continue;
				}
				if ( false === $line || empty( $obj->__parentId ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					if ( $group ) {
						$user = $this->bulk_item( $phase, $group, $job );
						if ( $user ) {
							$users[] = $user;
						}
						++$count;
						$cursor['offset'] = $at;
					}
					if ( false === $line ) {
						$done = true;
						break;
					}
					$room = $this->trial_room( $job, $entity );
					if ( ( null !== $room && $room <= 0 ) || ( $count > 0 && ! $this->time_left( $deadline ) ) ) {
						$done = ( null !== $room && $room <= 0 );
						break;
					}
					$group = array(
						'item'     => $obj,
						'children' => array(),
					);
					continue;
				}
				if ( $group ) {
					$group['children'][] = $obj;
				}
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a file the import downloaded.
			if ( $users ) {
				wp_easycart_import_history::customers_changed( $users );
			}
			if ( $done ) {
				wp_delete_file( $cursor['file'] );
				return array(
					'cursor' => null,
					'done'   => true,
					'count'  => $count,
				);
			}
			return array(
				'cursor' => $cursor,
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * One object of a bulk file.
		 *
		 * @param string $phase Phase.
		 * @param array  $group item, children.
		 * @param array  $job   Job.
		 * @return int An account whose totals changed.
		 */
		private function bulk_item( $phase, $group, &$job ) {
			if ( 'products' === $phase ) {
				$this->import_product( $group['item'], $group['children'], $job );
				return 0;
			}
			if ( 'customers' === $phase ) {
				$this->bulk_customer( $group['item'], $job );
				return 0;
			}
			return $this->bulk_order( $group['item'], $group['children'], $job );
		}

		// ---- Products ----.

		/**
		 * Shopify's weight unit as WP EasyCart's.
		 *
		 * @param string $unit GRAMS | KILOGRAMS | OUNCES | POUNDS.
		 * @return string
		 */
		private static function weight_unit( $unit ) {
			$map = array(
				'GRAMS'     => 'g',
				'KILOGRAMS' => 'kg',
				'OUNCES'    => 'oz',
				'POUNDS'    => 'lb',
			);
			return isset( $map[ strtoupper( (string) $unit ) ] ) ? $map[ strtoupper( (string) $unit ) ] : 'lb';
		}

		/**
		 * A variation's weight in the store's unit.
		 *
		 * @param object $variant Variant.
		 * @return float|null
		 */
		private function variant_weight( $variant ) {
			$weight = isset( $variant->inventoryItem->measurement->weight ) ? $variant->inventoryItem->measurement->weight : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			if ( ! $weight || ! isset( $weight->value ) ) {
				return null;
			}
			return $this->weight_in_store( $weight->value, self::weight_unit( isset( $weight->unit ) ? $weight->unit : '' ) );
		}

		/**
		 * One product with its variations, pictures and collections.
		 *
		 * @param object $p        Product.
		 * @param array  $children The lines that followed it.
		 * @param array  $job      Job.
		 */
		private function import_product( $p, $children, &$job ) {
			$id       = self::numeric( $p->id );
			$label    = isset( $p->title ) ? wp_specialchars_decode( (string) $p->title, ENT_QUOTES ) : '';
			$path     = isset( $p->handle ) ? 'products/' . (string) $p->handle : '';
			$settings = $job['settings'];
			$notes    = array();
			$variants = array();
			$media    = array();
			$cats     = array();
			foreach ( $children as $child ) {
				$kind = self::kind( isset( $child->id ) ? $child->id : '' );
				if ( 'ProductVariant' === $kind ) {
					$variants[] = $child;
				} elseif ( 'MediaImage' === $kind ) {
					$media[] = $child;
				} elseif ( 'Collection' === $kind ) {
					$cats[] = self::numeric( $child->id );
				}
			}
			usort(
				$variants,
				function ( $a, $b ) {
					return (int) ( isset( $a->position ) ? $a->position : 0 ) - (int) ( isset( $b->position ) ? $b->position : 0 );
				}
			);
			$status = isset( $p->status ) ? strtoupper( (string) $p->status ) : 'ACTIVE';
			if ( 'ACTIVE' !== $status && 'skip' === $this->field( $settings, 'drafts', 'inactive' ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'A draft or archived product: left out.', 'wp-easycart' ),
					)
				);
				return;
			}
			$first    = $variants ? $variants[0] : null;
			$sku      = $first && isset( $first->sku ) ? trim( (string) $first->sku ) : '';
			$single   = count( $variants ) <= 1 && $this->is_default_option( $p );
			$existing = $this->existing_product( $id, $single ? $sku : '', $job, $notes );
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
			$prices  = array_map(
				function ( $v ) {
					return isset( $v->price ) ? (float) $v->price : 0.0;
				},
				$variants
			);
			$price   = $prices ? min( $prices ) : 0.0;
			$compare = $first && isset( $first->compareAtPrice ) && is_numeric( $first->compareAtPrice ) ? (float) $first->compareAtPrice : 0.0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$tracked = $first && ! empty( $first->inventoryItem->tracked ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$ships   = ! $first || ! isset( $first->inventoryItem->requiresShipping ) || ! empty( $first->inventoryItem->requiresShipping ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$data    = array(
				'title'               => $label,
				'description'         => isset( $p->descriptionHtml ) ? (string) $p->descriptionHtml : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				'model_number'        => $single ? $sku : ( isset( $p->handle ) ? substr( (string) $p->handle, 0, 50 ) : '' ),
				'price'               => $price,
				'list_price'          => ( $single && $compare > $price ) ? $compare : 0,
				'is_shippable'        => $ships,
				'activate_in_store'   => 'ACTIVE' === $status,
				'show_stock_quantity' => $single && $tracked,
				'stock_quantity'      => ( $single && $tracked && $first ) ? max( 0, (int) $first->inventoryQuantity ) : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				'manufacturer_id'     => $this->brand( isset( $p->vendor ) ? (string) $p->vendor : '', $job ),
				'extra'               => array( 'use_customer_reviews' => 1 ),
			);
			if ( ! $single && '' === $data['model_number'] ) {
				unset( $data['model_number'] );
			}
			if ( 'ACTIVE' !== $status ) {
				$notes['status'] = __( 'A draft or archived product in Shopify: switched off here.', 'wp-easycart' );
			}
			if ( $first && isset( $first->inventoryItem->unitCost->amount ) && (float) $first->inventoryItem->unitCost->amount > 0 ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				$data['product_cost'] = (float) $first->inventoryItem->unitCost->amount; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			}
			$weight = $first ? $this->variant_weight( $first ) : null;
			if ( null !== $weight ) {
				$data['weight'] = $weight;
			}
			if ( isset( $p->handle ) && '' !== (string) $p->handle ) {
				$data['post_slug'] = (string) $p->handle;
			}
			if ( isset( $p->seo->description ) && '' !== trim( (string) $p->seo->description ) ) {
				$data['seo_description'] = wp_strip_all_tags( (string) $p->seo->description );
			}
			if ( ! empty( $p->isGiftCard ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				$data['activate_in_store'] = false;
				unset( $notes['status'] );
				$notes['kind'] = __( 'A gift card in Shopify: it came in switched off. Set it up as a WP EasyCart gift card before switching it on.', 'wp-easycart' );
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
				$this->product_variations( $product_id, $p, $variants, $price, $notes );
			}
			$images = array();
			foreach ( $media as $item ) {
				if ( isset( $item->image->url ) ) {
					$images[] = array(
						'url' => (string) $item->image->url,
						'alt' => isset( $item->image->altText ) ? (string) $item->image->altText : ( isset( $item->alt ) ? (string) $item->alt : '' ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					);
				}
			}
			$this->save_images( $product_id, $images, $label, $notes );
			$this->save_categories( $product_id, $cats, (bool) $existing, $job );
			if ( $single && $first && isset( $first->barcode ) ) {
				$this->save_gtin( $product_id, (string) $first->barcode );
			}
			$this->record_product( $job, $id, $label, $product_id, $existing, $notes, $path, isset( $p->updatedAt ) ? (string) $p->updatedAt : '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
		}

		/**
		 * A product with only Shopify's Default Title option is one product, not a variation set.
		 *
		 * @param object $p Product.
		 * @return bool
		 */
		private function is_default_option( $p ) {
			$options = isset( $p->options ) ? (array) $p->options : array();
			if ( ! $options ) {
				return true;
			}
			if ( count( $options ) > 1 ) {
				return false;
			}
			$values = isset( $options[0]->optionValues ) ? (array) $options[0]->optionValues : array(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			return count( $values ) <= 1 && isset( $values[0]->name ) && 'Default Title' === (string) $values[0]->name;
		}

		/**
		 * A product's options as variation sets, its variants as variations.
		 *
		 * @param int    $product_id Product.
		 * @param object $p          Product.
		 * @param array  $variants   Variants.
		 * @param float  $price      The product's price.
		 * @param array  $notes      Notes.
		 */
		private function product_variations( $product_id, $p, $variants, $price, &$notes ) {
			$sets = array();
			foreach ( isset( $p->options ) ? (array) $p->options : array() as $option ) {
				$items  = array();
				$swatch = false;
				foreach ( isset( $option->optionValues ) ? (array) $option->optionValues : array() as $value ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					$item = array( 'name' => (string) $value->name );
					if ( isset( $value->swatch->color ) && preg_match( '/^#?[0-9a-f]{6}$/i', (string) $value->swatch->color ) ) {
						$item['swatch'] = '#' . ltrim( strtolower( (string) $value->swatch->color ), '#' );
						$swatch         = true;
					}
					$items[] = $item;
				}
				$sets[] = array(
					'name'  => (string) $option->name,
					'type'  => $swatch ? 'basic-swatch' : 'basic-combo',
					'items' => $items,
				);
			}
			$rows = array();
			foreach ( $variants as $variant ) {
				$choices = array();
				foreach ( isset( $variant->selectedOptions ) ? (array) $variant->selectedOptions : array() as $chosen ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					$choices[ (string) $chosen->name ] = (string) $chosen->value;
				}
				$tracked = ! empty( $variant->inventoryItem->tracked ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				$row     = array(
					'choices'  => $choices,
					'sku'      => isset( $variant->sku ) ? (string) $variant->sku : '',
					'tracking' => $tracked,
					'quantity' => $tracked ? max( 0, (int) $variant->inventoryQuantity ) : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'weight'   => $this->variant_weight( $variant ),
					'image'    => isset( $variant->image->url ) ? esc_url_raw( (string) $variant->image->url ) : '',
				);
				if ( isset( $variant->price ) && abs( (float) $variant->price - $price ) >= 0.005 ) {
					$row['price'] = (float) $variant->price;
				}
				if ( isset( $variant->inventoryItem->unitCost->amount ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					$row['cost'] = (float) $variant->inventoryItem->unitCost->amount; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				}
				$rows[] = $row;
			}
			$this->save_variation_sets( $product_id, $sets, $rows, $notes );
		}

		// ---- Customers ----.

		/**
		 * An address as the history writer takes it.
		 *
		 * @param object|null $a Shopify's address.
		 * @return array
		 */
		private static function address( $a ) {
			if ( ! is_object( $a ) ) {
				return array();
			}
			return array(
				'first_name'     => isset( $a->firstName ) ? (string) $a->firstName : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				'last_name'      => isset( $a->lastName ) ? (string) $a->lastName : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				'company_name'   => isset( $a->company ) ? (string) $a->company : '',
				'address_line_1' => isset( $a->address1 ) ? (string) $a->address1 : '',
				'address_line_2' => isset( $a->address2 ) ? (string) $a->address2 : '',
				'city'           => isset( $a->city ) ? (string) $a->city : '',
				'state'          => isset( $a->provinceCode ) ? (string) $a->provinceCode : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				'zip'            => isset( $a->zip ) ? (string) $a->zip : '',
				'country'        => isset( $a->countryCodeV2 ) ? (string) $a->countryCodeV2 : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				'phone'          => isset( $a->phone ) ? (string) $a->phone : '',
			);
		}

		/**
		 * One customer.
		 *
		 * @param object $c   Customer.
		 * @param array  $job Job.
		 */
		private function bulk_customer( $c, &$job ) {
			$first = isset( $c->firstName ) ? (string) $c->firstName : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$last  = isset( $c->lastName ) ? (string) $c->lastName : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$email = isset( $c->defaultEmailAddress->emailAddress ) ? (string) $c->defaultEmailAddress->emailAddress : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$label = trim( trim( $first . ' ' . $last ) . ' · ' . $email, ' ·' );
			$this->import_customer(
				$job,
				self::numeric( $c->id ),
				'' !== $label ? $label : '#' . self::numeric( $c->id ),
				array(
					'email'      => $email,
					'first_name' => $first,
					'last_name'  => $last,
					'billing'    => self::address( isset( $c->defaultAddress ) ? $c->defaultAddress : null ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'subscribed' => isset( $c->defaultEmailAddress->marketingState ) && 'SUBSCRIBED' === (string) $c->defaultEmailAddress->marketingState, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'registered' => isset( $c->createdAt ) ? (int) strtotime( (string) $c->createdAt ) : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'notes'      => isset( $c->note ) ? (string) $c->note : '',
				),
				__( 'Shopify held back this customer’s email, so no account was made. Shopify shares names and emails with custom apps on its Grow plan and higher.', 'wp-easycart' )
			);
		}

		// ---- Orders ----.

		/**
		 * A money amount from a Shopify price set.
		 *
		 * @param object $order Order.
		 * @param string $key   Field.
		 * @return float
		 */
		private static function money( $order, $key ) {
			return isset( $order->$key->shopMoney->amount ) ? round( (float) $order->$key->shopMoney->amount, 3 ) : 0.0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
		}

		/**
		 * What an order's financial and fulfillment status mean here.
		 *
		 * @param object $o Order.
		 * @return string A wp_easycart_import_history kind.
		 */
		private static function order_kind( $o ) {
			if ( ! empty( $o->cancelledAt ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				return 'cancelled';
			}
			$paid = isset( $o->displayFinancialStatus ) ? strtoupper( (string) $o->displayFinancialStatus ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$sent = isset( $o->displayFulfillmentStatus ) ? strtoupper( (string) $o->displayFulfillmentStatus ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			if ( in_array( $paid, array( 'PAID', 'PARTIALLY_REFUNDED', 'REFUNDED' ), true ) ) {
				return 'FULFILLED' === $sent ? 'fulfilled' : 'paid';
			}
			if ( 'VOIDED' === $paid ) {
				return 'cancelled';
			}
			if ( 'EXPIRED' === $paid ) {
				return 'failed';
			}
			return 'unpaid';
		}

		/**
		 * One order.
		 *
		 * @param object $o        Order.
		 * @param array  $children Its line items.
		 * @param array  $job      Job.
		 * @return int The account it belongs to.
		 */
		private function bulk_order( $o, $children, &$job ) {
			$id    = self::numeric( $o->id );
			$email = isset( $o->email ) ? (string) $o->email : '';
			$name  = isset( $o->billingAddress ) ? trim( ( isset( $o->billingAddress->firstName ) ? $o->billingAddress->firstName : '' ) . ' ' . ( isset( $o->billingAddress->lastName ) ? $o->billingAddress->lastName : '' ) ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			/* translators: 1: order number, 2: customer name or email, 3: total. */
			$label = sprintf( __( 'Order %1$s · %2$s · %3$s', 'wp-easycart' ), isset( $o->name ) ? (string) $o->name : '#' . $id, '' !== $name ? $name : $email, number_format_i18n( self::money( $o, 'totalPriceSet' ), 2 ) );
			$notes = array();
			$lines = array();
			foreach ( $children as $item ) {
				if ( 'LineItem' !== self::kind( isset( $item->id ) ? $item->id : '' ) ) {
					continue;
				}
				$qty     = max( 1, (int) ( isset( $item->quantity ) ? $item->quantity : 1 ) );
				$unit    = isset( $item->originalUnitPriceSet->shopMoney->amount ) ? (float) $item->originalUnitPriceSet->shopMoney->amount : 0.0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				$pid     = isset( $item->product->id ) ? self::numeric( $item->product->id ) : '';
				$ec_id   = '' !== $pid ? wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $pid ) : 0;
				$options = array();
				if ( isset( $item->variantTitle ) && '' !== trim( (string) $item->variantTitle ) && 'Default Title' !== (string) $item->variantTitle ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					$options[ __( 'Variation', 'wp-easycart' ) ] = (string) $item->variantTitle; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				}
				$lines[] = array(
					'title'             => isset( $item->name ) ? (string) $item->name : '',
					'sku'               => isset( $item->sku ) ? (string) $item->sku : '',
					'product_id'        => $ec_id,
					'quantity'          => $qty,
					'unit_price'        => $unit,
					'total_price'       => round( $unit * $qty, 3 ),
					'refunded_quantity' => isset( $item->currentQuantity ) ? max( 0, $qty - (int) $item->currentQuantity ) : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'options'           => $options,
					'ships'             => ! isset( $item->requiresShipping ) || ! empty( $item->requiresShipping ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				);
				if ( '' !== $pid && ! $ec_id && isset( $item->name ) ) {
					/* translators: %s: product name. */
					$notes[] = sprintf( __( '%s is not in your store: the line keeps its name, SKU and price.', 'wp-easycart' ), (string) $item->name );
				}
			}
			$refunds = array();
			foreach ( isset( $o->refunds ) ? (array) $o->refunds : array() as $refund ) {
				$refunds[] = array(
					'amount' => isset( $refund->totalRefundedSet->shopMoney->amount ) ? (float) $refund->totalRefundedSet->shopMoney->amount : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'date'   => isset( $refund->createdAt ) ? (int) strtotime( (string) $refund->createdAt ) : 0, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'reason' => isset( $refund->note ) ? (string) $refund->note : '',
				);
			}
			$tracking  = array();
			$fulfilled = 0;
			foreach ( isset( $o->fulfillments ) ? (array) $o->fulfillments : array() as $fulfillment ) {
				if ( ! $fulfilled && isset( $fulfillment->createdAt ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					$fulfilled = (int) strtotime( (string) $fulfillment->createdAt ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
				}
				foreach ( isset( $fulfillment->trackingInfo ) ? (array) $fulfillment->trackingInfo : array() as $info ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					if ( ! $tracking && ! empty( $info->number ) ) {
						$tracking = array(
							'number'  => (string) $info->number,
							'company' => isset( $info->company ) ? (string) $info->company : '',
						);
					}
				}
			}
			$placed  = isset( $o->processedAt ) ? (int) strtotime( (string) $o->processedAt ) : ( isset( $o->createdAt ) ? (int) strtotime( (string) $o->createdAt ) : 0 ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
			$user_id = $this->order_account( $job, isset( $o->customer->id ) ? self::numeric( $o->customer->id ) : '', $email );
			return $this->import_order(
				$job,
				$id,
				$label,
				array(
					'number'           => isset( $o->name ) ? (string) $o->name : $id,
					'date'             => $placed,
					'kind'             => self::order_kind( $o ),
					'paid'             => $placed,
					'fulfilled'        => $fulfilled,
					'user_id'          => $user_id,
					'email'            => $email,
					'billing'          => self::address( isset( $o->billingAddress ) ? $o->billingAddress : null ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'shipping'         => self::address( isset( $o->shippingAddress ) ? $o->shippingAddress : null ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'sub_total'        => self::money( $o, 'subtotalPriceSet' ),
					'shipping_total'   => self::money( $o, 'totalShippingPriceSet' ),
					'tax_total'        => self::money( $o, 'totalTaxSet' ),
					'discount_total'   => self::money( $o, 'totalDiscountsSet' ),
					'grand_total'      => self::money( $o, 'totalPriceSet' ),
					'refunds'          => $refunds,
					'payment_method'   => isset( $o->paymentGatewayNames ) ? implode( ', ', array_map( 'strval', (array) $o->paymentGatewayNames ) ) : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'shipping_method'  => isset( $o->shippingLine->title ) ? (string) $o->shippingLine->title : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'tracking_number'  => isset( $tracking['number'] ) ? $tracking['number'] : '',
					'shipping_carrier' => isset( $tracking['company'] ) ? $tracking['company'] : '',
					'customer_notes'   => isset( $o->note ) ? (string) $o->note : '',
					'promo_code'       => isset( $o->discountCodes ) ? implode( ', ', array_map( 'strval', (array) $o->discountCodes ) ) : '', // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Shopify's field.
					'lines'            => $lines,
				),
				$notes
			);
		}
	}

endif;
