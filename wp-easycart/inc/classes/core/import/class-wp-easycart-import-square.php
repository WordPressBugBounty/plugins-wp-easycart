<?php
/**
 * WP EasyCart — import from Square ( 6.0.3 ).
 *
 * Square items come across through ec_square's own mapper ( insert_option(), insert_category(), insert_product() ), the
 * same code WP EasyCart PRO's hourly sync and "Sync from Square" use, so an import and a later sync never disagree about a
 * product. This adapter adds the Import page's flow on top: what the account holds, the choices, a trial, progress, the
 * report, the map rows ( undo, reruns ) and the product hooks the mapper does not fire.
 *
 * - Connecting Square only to import keeps the store's payment gateway ( the return handler's goto=import ).
 * - Catalog pages are read with this class's own request ( search() ): an error answer pauses the run with Square's reason
 *   instead of reading as "done", and nothing sleeps between retries.
 * - Kitchen categories are left out; category parents follow Square's tree. Services, events and donations come across only
 *   when asked.
 *
 * @package WP_EasyCart
 * @since   6.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_square' ) ) :

	/**
	 * Square source.
	 */
	class wp_easycart_import_square extends wp_easycart_import_source {

		const PAGE    = 20;
		const VERSION = '2024-02-22';

		/**
		 * The ec_square client.
		 *
		 * @var object|null
		 */
		private $client = null;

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
			return 'square';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Square';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Items, variations, modifiers, categories and stock from your Square account.', 'wp-easycart' );
		}

		/**
		 * Square's test account is in use.
		 *
		 * @return bool
		 */
		private function sandbox() {
			return (bool) get_option( 'ec_option_square_is_sandbox' );
		}

		/**
		 * The access token for the mode.
		 *
		 * @return string
		 */
		private function token() {
			return (string) get_option( $this->sandbox() ? 'ec_option_square_sandbox_access_token' : 'ec_option_square_access_token' );
		}

		/**
		 * The location whose stock and items are read.
		 *
		 * @return string
		 */
		private function location() {
			if ( class_exists( 'ec_square' ) ) {
				return ec_square::saved_location_id( $this->sandbox() ); /* 6.0.4: '0' is none ( the Square panel's default location ) */
			}
			return (string) get_option( $this->sandbox() ? 'ec_option_square_sandbox_location_id' : 'ec_option_square_location_id' );
		}

		/**
		 * The Square account and mode the map rows belong to.
		 *
		 * @return string
		 */
		public function site() {
			$merchant = (string) get_option( $this->sandbox() ? 'ec_option_square_sandbox_merchant_id' : 'ec_option_square_merchant_id' );
			return substr( ( $this->sandbox() ? 'sandbox:' : 'live:' ) . ( '' !== $merchant ? $merchant : 'account' ), 0, 40 );
		}

		/**
		 * The ec_square client ( set_client() for tests ).
		 *
		 * @return object|null
		 */
		public function client() {
			if ( null === $this->client && class_exists( 'ec_square' ) ) {
				$this->client = new ec_square();
			}
			return $this->client;
		}

		/**
		 * Use another client.
		 *
		 * @param object $client ec_square or a stand-in.
		 */
		public function set_client( $client ) {
			$this->client = $client;
		}

		/**
		 * The address that connects Square for an import: the store's gateway stays as it is.
		 *
		 * @param bool|null $sandbox Square's test account ( null = the mode in use ).
		 * @return string
		 */
		public static function connect_url( $sandbox = null ) {
			$sandbox = ( null === $sandbox ) ? (bool) get_option( 'ec_option_square_is_sandbox' ) : (bool) $sandbox;
			if ( class_exists( 'wp_easycart_square_relay' ) ) { /* 6.0.4: through admin-post to WP EasyCart Connect's /square-v3/ */
				return wp_easycart_square_relay::connect_url( $sandbox, 'import' );
			}
			$state   = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp-easycart-square' ) : '';
			return 'https://connect.wpeasycart.com/' . ( $sandbox ? 'square-sandbox' : 'square-v2' ) . '/?url=' . rawurlencode( esc_url_raw( admin_url() ) . '?ec_admin_form_action=handle-square&goto=import' ) . '&state=' . $state;
		}

		// ---- Square ----.

		/**
		 * One page of catalog objects.
		 *
		 * @param string[]    $types  Object types.
		 * @param string|null $cursor Square's cursor.
		 * @param int         $limit  Page size.
		 * @return object|WP_Error
		 */
		public function search( $types, $cursor = null, $limit = self::PAGE ) {
			$body = array(
				'object_types' => array_values( (array) $types ),
				'limit'        => max( 1, min( 1000, (int) $limit ) ),
			);
			if ( $cursor ) {
				$body['cursor'] = (string) $cursor;
			}
			$request  = new WP_Http();
			$response = $request->request(
				( $this->sandbox() ? 'https://connect.squareupsandbox.com' : 'https://connect.squareup.com' ) . '/v2/catalog/search',
				array(
					'method'  => 'POST',
					'headers' => array(
						'Accept'         => 'application/json',
						'Content-Type'   => 'application/json',
						'Authorization'  => 'Bearer ' . $this->token(),
						'Square-Version' => self::VERSION,
					),
					'body'    => wp_json_encode( $body ),
					'timeout' => 20,
				)
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: the network error. */
				return new WP_Error( 'wp_easycart_square_http', sprintf( __( 'Square did not answer ( %s ). Press Resume to try again.', 'wp-easycart' ), $response->get_error_message() ) );
			}
			$data = json_decode( (string) ( is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '' ) );
			if ( ! is_object( $data ) ) {
				return new WP_Error( 'wp_easycart_square_http', __( 'Square sent an answer that could not be read. Press Resume to try again.', 'wp-easycart' ) );
			}
			if ( ! empty( $data->errors ) && is_array( $data->errors ) ) {
				return self::square_error( $data->errors[0] );
			}
			return $data;
		}

		/**
		 * Square's error in words the merchant can act on.
		 *
		 * @param object $error Square error.
		 * @return WP_Error
		 */
		private static function square_error( $error ) {
			$code = isset( $error->code ) ? (string) $error->code : '';
			if ( in_array( $code, array( 'UNAUTHORIZED', 'ACCESS_TOKEN_EXPIRED', 'ACCESS_TOKEN_REVOKED', 'FORBIDDEN' ), true ) ) {
				return new WP_Error( 'wp_easycart_square_auth', __( 'Square refused the connection. Connect Square again, then press Resume.', 'wp-easycart' ) );
			}
			if ( 'INSUFFICIENT_SCOPES' === $code ) {
				return new WP_Error( 'wp_easycart_square_scope', __( 'Square needs one more permission. Connect Square again, then press Resume.', 'wp-easycart' ) );
			}
			if ( 'RATE_LIMITED' === $code ) {
				return new WP_Error( 'wp_easycart_square_rate', __( 'Square asked for a short break. Press Resume in a minute or two.', 'wp-easycart' ) );
			}
			$detail = isset( $error->detail ) ? sanitize_text_field( (string) $error->detail ) : $code;
			/* translators: %s: Square's error. */
			return new WP_Error( 'wp_easycart_square', sprintf( __( 'Square answered: %s', 'wp-easycart' ), $detail ) );
		}

		/**
		 * Square counts stock for this connection ( the permission was granted ), kept for an hour.
		 *
		 * @return bool
		 */
		private function stock_permission() {
			$key  = 'wpec_import_square_scope_' . md5( $this->site() . $this->token() );
			$kept = get_transient( $key );
			if ( 'yes' === $kept || 'no' === $kept ) {
				return 'yes' === $kept;
			}
			$client = $this->client();
			$ok     = ( $client && method_exists( $client, 'has_inventory_scope' ) ) ? (bool) $client->has_inventory_scope() : true;
			set_transient( $key, $ok ? 'yes' : 'no', HOUR_IN_SECONDS );
			return $ok;
		}

		/**
		 * The store's products a Square item could be linked to by SKU ( 6.0.8, #907 ), read once for the preview: lower-cased SKU =>
		 * the products linked to no Square item that have it, the products with variation rows, and the Square items already linked.
		 *
		 * @since 6.0.8
		 * @return array free, rows, linked.
		 */
		private function sku_map() {
			global $wpdb;
			$map = array(
				'free'   => array(),
				'rows'   => array(),
				'linked' => array(),
			);
			foreach ( (array) $wpdb->get_results( "SELECT product_id, model_number FROM ec_product WHERE ( square_id = '' OR square_id IS NULL ) AND model_number != ''" ) as $row ) {
				$map['free'][ strtolower( trim( (string) $row->model_number ) ) ][] = (int) $row->product_id;
			}
			foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT product_id FROM ec_optionitemquantity' ) as $product_id ) {
				$map['rows'][ (int) $product_id ] = true;
			}
			foreach ( (array) $wpdb->get_col( "SELECT square_id FROM ec_product WHERE square_id != ''" ) as $square_id ) {
				$map['linked'][ (string) $square_id ] = true;
			}
			return $map;
		}

		/**
		 * One item counted for the preview as ec_square::sku_match() decides it: linked ( sku_link ), or matching a SKU and still coming
		 * in as a new product ( sku_skip; a SKU on two or more products is listed in sku_shared ).
		 *
		 * @since 6.0.8
		 * @param object $client ec_square.
		 * @param object $object Square ITEM.
		 * @param array  $map    sku_map().
		 * @param array  $out    The counts.
		 */
		private function count_sku( $client, $object, $map, &$out ) {
			if ( ! isset( $object->id ) || isset( $map['linked'][ (string) $object->id ] ) ) {
				return;
			}
			$item = $client->item_skus( $object );
			$hits = array();
			foreach ( $item['skus'] as $sku ) {
				$key = strtolower( $sku );
				if ( ! empty( $map['free'][ $key ] ) ) {
					$hits[ $sku ] = $map['free'][ $key ];
				}
			}
			if ( ! $hits ) {
				return;
			}
			$sku = (string) key( $hits );
			$ids = reset( $hits );
			if ( $item['variations'] > 1 || isset( $map['rows'][ $ids[0] ] ) ) {
				++$out['sku_skip'];
			} elseif ( count( $ids ) > 1 ) {
				$out['sku_shared'][] = $sku;
				++$out['sku_skip'];
			} else {
				++$out['sku_link'];
			}
		}

		/**
		 * How many items, categories and modifier lists the account has ( kept ten minutes ).
		 *
		 * @param bool $fresh Ask again.
		 * @return array|WP_Error
		 */
		private function counts( $fresh ) {
			$key = 'wpec_import_square_counts_' . md5( $this->site() . $this->location() );
			if ( ! $fresh ) {
				$kept = get_transient( $key );
				if ( is_array( $kept ) ) {
					return $kept;
				}
			}
			$client = $this->client();
			$out    = array(
				'items'      => 0,
				'variations' => 0,
				'categories' => 0,
				'modifiers'  => 0,
				'more'       => false,
				'location'   => '',
				'existing'   => 0,
				'sku_link'   => 0,
				'sku_shared' => array(),
				'sku_skip'   => 0,
			);
			$sku_map = $this->sku_map();
			foreach ( array(
				'ITEM'          => 'items',
				'CATEGORY'      => 'categories',
				'MODIFIER_LIST' => 'modifiers',
			) as $type => $count_key ) {
				$cursor = null;
				$pages  = 0;
				do {
					$page = $this->search( array( $type ), $cursor, 1000 );
					if ( is_wp_error( $page ) ) {
						return $page;
					}
					foreach ( isset( $page->objects ) ? (array) $page->objects : array() as $object ) {
						if ( ! empty( $object->is_deleted ) || ( $client && ! $client->allowed_at_location( $object ) ) ) {
							continue;
						}
						if ( 'CATEGORY' === $type && isset( $object->category_data->category_type ) && 'KITCHEN_CATEGORY' === $object->category_data->category_type ) {
							continue;
						}
						++$out[ $count_key ];
						if ( 'ITEM' === $type && isset( $object->item_data->variations ) ) {
							$out['variations'] += count( (array) $object->item_data->variations );
						}
						if ( 'ITEM' === $type && $client && method_exists( $client, 'item_skus' ) ) {
							$this->count_sku( $client, $object, $sku_map, $out );
						}
					}
					$cursor = ! empty( $page->cursor ) ? (string) $page->cursor : null;
				} while ( $cursor && ++$pages < 20 );
				if ( $cursor ) {
					$out['more'] = true;
				}
			}
			if ( $client && method_exists( $client, 'get_locations' ) ) {
				foreach ( (array) $client->get_locations() as $location ) {
					if ( isset( $location->id ) && $location->id === $this->location() ) {
						$out['location'] = isset( $location->name ) ? sanitize_text_field( (string) $location->name ) : '';
					}
				}
			}
			global $wpdb;
			$out['existing']   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product WHERE square_id != ''" );
			$out['sku_shared'] = array_slice( array_values( array_unique( $out['sku_shared'] ) ), 0, 10 );
			set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
			return $out;
		}

		/**
		 * The products list's start screen ( 6.0.7 ): connected or not from the saved options, and the item count only when one
		 * is kept from an earlier look. Never asks Square.
		 *
		 * @since 6.0.7
		 * @return array
		 */
		public function glance() {
			$test = $this->sandbox() ? ' · ' . __( 'test account', 'wp-easycart' ) : '';
			if ( class_exists( 'ec_square' ) && ec_square::is_ready() ) {
				$kept  = get_transient( 'wpec_import_square_counts_' . md5( $this->site() . $this->location() ) );
				$items = ( is_array( $kept ) && isset( $kept['items'] ) ) ? (int) $kept['items'] : null;
				return array(
					'state'  => ( null !== $items && $items > 0 ) ? 'found' : 'ready',
					/* translators: %s: number of items. */
					'status' => ( null !== $items && $items > 0 ? sprintf( _n( 'Connected · %s item', 'Connected · %s items', $items, 'wp-easycart' ), number_format_i18n( $items ) ) : __( 'Connected', 'wp-easycart' ) ) . $test,
					'note'   => '',
					'count'  => $items,
					'url'    => '',
					'action' => '',
				);
			}
			if ( '' !== $this->token() ) { /* connected, no location chosen: the Import page says where to choose one */
				return array(
					'state'  => 'ready',
					'status' => __( 'Connected, no location chosen yet', 'wp-easycart' ) . $test,
					'note'   => '',
					'count'  => null,
					'url'    => '',
					'action' => '',
				);
			}
			return array(
				'state'  => 'connect',
				'status' => __( 'Not connected', 'wp-easycart' ),
				'note'   => __( 'Connect your Square account to bring in your items. How your store takes payments stays as it is.', 'wp-easycart' ),
				'count'  => null,
				'url'    => self::connect_url(),
				'action' => __( 'Connect Square', 'wp-easycart' ),
			);
		}

		/**
		 * What the Square account holds.
		 *
		 * @param bool $fresh Ask Square again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$connected = class_exists( 'ec_square' ) && ec_square::is_ready();
			if ( ! $connected ) {
				$this->detected = array(
					'available' => false,
					'connected' => false,
					'status'    => ( '' !== $this->token() ) ? __( 'Square is connected but has no location yet. Choose one under Settings › Payments › Square.', 'wp-easycart' ) : __( 'Connect your Square account to bring your items in. Your payment settings stay as they are.', 'wp-easycart' ),
					'counts'    => array(),
					'checks'    => array(),
					'action'    => array(
						'label' => __( 'Connect Square', 'wp-easycart' ),
						'url'   => self::connect_url(),
					),
				);
				return $this->detected;
			}
			$counts = $this->counts( $fresh );
			if ( is_wp_error( $counts ) ) {
				$this->detected = array(
					'available' => false,
					'connected' => true,
					'status'    => $counts->get_error_message(),
					'counts'    => array(),
					'checks'    => array(),
					'action'    => array(
						'label' => __( 'Connect Square again', 'wp-easycart' ),
						'url'   => self::connect_url(),
					),
				);
				return $this->detected;
			}
			$checks = array();
			if ( 'square' === get_option( 'ec_option_payment_process_method' ) ) {
				$checks[] = array( 'ok', __( 'Square takes your card payments', 'wp-easycart' ), __( 'Web sales are sent to Square, so its stock counts stay right.', 'wp-easycart' ) );
			} else {
				$checks[] = array( 'info', __( 'Your payment gateway stays as it is', 'wp-easycart' ), __( 'Importing from Square does not change how your store takes payments.', 'wp-easycart' ) );
			}
			$stock = $this->stock_permission();
			if ( ! $stock ) {
				$checks[] = array( 'warn', __( 'Stock needs one more permission', 'wp-easycart' ), __( 'Connect Square again to let your store read stock counts. Items still come across without them.', 'wp-easycart' ) );
			}
			$square_currency = strtoupper( (string) get_option( 'ec_option_square_currency', '' ) );
			$store_currency  = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( '' !== $square_currency && $square_currency !== $store_currency ) {
				/* translators: 1: Square's currency code, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'Square prices are in %1$s and your store sells in %2$s. Prices are copied as they are.', 'wp-easycart' ), $square_currency, $store_currency ) );
			}
			if ( $counts['existing'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product in your store came from Square. Choose below whether to update it.', '%d products in your store came from Square. Choose below whether to update them.', $counts['existing'], 'wp-easycart' ), $counts['existing'] ) );
			}
			if ( class_exists( 'ec_square' ) && ec_square::link_by_sku_on() && ( ! empty( $counts['sku_link'] ) || ! empty( $counts['sku_skip'] ) ) ) {
				$sku_link = isset( $counts['sku_link'] ) ? (int) $counts['sku_link'] : 0;
				$sku_skip = isset( $counts['sku_skip'] ) ? (int) $counts['sku_skip'] : 0;
				$sku_text = $sku_link ? sprintf(
					/* translators: %d: number of Square items. */
					_n( '%d item has the SKU of one of your products: it will be linked to that product, not added again.', '%d items have the SKU of one of your products: they will be linked to those products, not added again.', $sku_link, 'wp-easycart' ),
					$sku_link
				) : '';
				if ( ! empty( $counts['sku_shared'] ) ) {
					/* translators: %s: a list of SKUs. */
					$sku_text .= ( '' !== $sku_text ? ' ' : '' ) . sprintf( __( 'On more than one of your products, so not linked: %s.', 'wp-easycart' ), implode( ', ', (array) $counts['sku_shared'] ) );
				}
				if ( $sku_skip ) {
					$sku_text .= ( '' !== $sku_text ? ' ' : '' ) . sprintf(
						/* translators: %d: number of Square items. */
						_n( '%d item that matches a SKU comes in as a new product ( the SKU is on several products, or one side has variations ); the report says which.', '%d items that match a SKU come in as new products ( the SKU is on several products, or one side has variations ); the report says which.', $sku_skip, 'wp-easycart' ),
						$sku_skip
					);
				}
				$checks[] = array( 'info', __( 'Your products with the same SKU', 'wp-easycart' ), $sku_text );
			}
			if ( get_option( 'ec_option_square_auto_product_sync' ) ) {
				$checks[] = array( 'info', __( 'Hourly sync is on', 'wp-easycart' ), __( 'WP EasyCart PRO keeps these products in step with Square every hour after the import.', 'wp-easycart' ) );
			}
			$status = '' !== $counts['location']
				/* translators: %s: Square location name. */
				? sprintf( __( 'Connected · %s', 'wp-easycart' ), $counts['location'] )
				: __( 'Connected', 'wp-easycart' );
			$this->detected = array(
				'available' => ( $counts['items'] > 0 ),
				'connected' => true,
				'status'    => $counts['items'] > 0 ? $status : __( 'Connected, but Square has no items for this location.', 'wp-easycart' ),
				'counts'    => $counts,
				'checks'    => $checks,
				'stock'     => $stock,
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
			$items = isset( $c['items'] ) ? (int) $c['items'] : 0;
			$next  = __( 'Coming in the next update', 'wp-easycart' );
			return array(
				'products'  => array(
					'label'     => __( 'Items', 'wp-easycart' ),
					/* translators: 1: number of items, 2: number of variations. */
					'desc'      => sprintf( __( '%1$s items and %2$s variations, with their modifiers, categories, images and stock', 'wp-easycart' ), number_format_i18n( $items ) . ( ! empty( $c['more'] ) ? '+' : '' ), number_format_i18n( isset( $c['variations'] ) ? (int) $c['variations'] : 0 ) ),
					'count'     => $items,
					'available' => $items > 0,
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Your Square customer directory', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => $next,
				),
				'orders'    => array(
					'label'     => __( 'Orders', 'wp-easycart' ),
					'desc'      => __( 'Sales history', 'wp-easycart' ),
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
			$stock = ! empty( $detect['stock'] );
			return array(
				'existing' => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'Items imported from Square before.', 'wp-easycart' ),
					'options' => array(
						'update' => __( 'Update them from Square', 'wp-easycart' ),
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
					),
					'default' => 'update',
				),
				/* 6.0.8 ( #907 ): a store that had its products before Square links them by SKU instead of getting copies. */
				'link'     => array(
					'type'    => 'select',
					'label'   => __( 'Your products with the same SKU', 'wp-easycart' ),
					'desc'    => __( 'A Square item whose SKU one of your products already has, and that product is not linked to Square yet. Also what the hourly sync does.', 'wp-easycart' ),
					'options' => array(
						'sku' => __( 'Link them to the Square item', 'wp-easycart' ),
						'off' => __( 'Add the item as a new product', 'wp-easycart' ),
					),
					'default' => ( ! class_exists( 'ec_square' ) || ec_square::link_by_sku_on() ) ? 'sku' : 'off',
				),
				'takes'    => array(
					'type'    => 'select',
					'label'   => __( 'A linked product takes from Square', 'wp-easycart' ),
					'desc'    => __( 'Stock only keeps your titles, descriptions, prices, pictures and categories.', 'wp-easycart' ),
					'options' => array(
						'stock' => __( 'Stock only', 'wp-easycart' ),
						'all'   => __( 'Everything, as an imported item', 'wp-easycart' ),
					),
					'default' => ( class_exists( 'ec_square' ) && 'all' === ec_square::link_takes() ) ? 'all' : 'stock',
				),
				'stock'    => array(
					'type'    => 'select',
					'label'   => __( 'Stock', 'wp-easycart' ),
					'desc'    => $stock ? __( 'The counts at your Square location.', 'wp-easycart' ) : __( 'Connect Square again to read stock counts.', 'wp-easycart' ),
					'options' => array(
						'import' => __( 'Copy Square\'s stock counts', 'wp-easycart' ),
						'skip'   => __( 'Leave stock as it is', 'wp-easycart' ),
					),
					'default' => $stock ? 'import' : 'skip',
				),
				'types'    => array(
					'type'    => 'select',
					'label'   => __( 'Services, events and donations', 'wp-easycart' ),
					'desc'    => __( 'Square items that are not goods or food.', 'wp-easycart' ),
					'options' => array(
						'goods' => __( 'Leave them out', 'wp-easycart' ),
						'all'   => __( 'Bring them in too', 'wp-easycart' ),
					),
					'default' => 'goods',
				),
			);
		}

		/**
		 * The phases.
		 *
		 * @param array $settings Settings.
		 * @param bool  $trial    Trial.
		 * @return string[]
		 */
		public function phases( $settings, $trial ) {
			return $trial ? array( 'categories', 'items' ) : array( 'modifiers', 'categories', 'items' );
		}

		/**
		 * A phase's name.
		 *
		 * @param string $phase Phase.
		 * @return string
		 */
		public function phase_label( $phase ) {
			$labels = array(
				'modifiers'  => __( 'Modifiers', 'wp-easycart' ),
				'categories' => __( 'Categories', 'wp-easycart' ),
				'items'      => __( 'Items', 'wp-easycart' ),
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
			$keys   = array(
				'modifiers'  => 'modifiers',
				'categories' => 'categories',
				'items'      => 'items',
			);
			$total  = isset( $keys[ $phase ], $c[ $keys[ $phase ] ] ) ? (int) $c[ $keys[ $phase ] ] : 0;
			return ( $trial && 'items' === $phase ) ? min( wp_easycart_import::TRIAL, $total ) : $total;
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
			$types = array(
				'modifiers'  => 'MODIFIER_LIST',
				'categories' => 'CATEGORY',
				'items'      => 'ITEM',
			);
			if ( ! isset( $types[ $phase ] ) || ! $this->client() ) {
				return array(
					'cursor' => null,
					'done'   => true,
					'count'  => 0,
				);
			}
			$cursor = is_array( $cursor ) ? $cursor : array(
				'cursor' => null,
				'offset' => 0,
			);
			$count  = 0;
			$trial  = ! empty( $job['trial'] );
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				if ( $trial && 'items' === $phase && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					return array(
						'cursor' => null,
						'done'   => true,
						'count'  => $count,
					);
				}
				$page = $this->search( array( $types[ $phase ] ), $cursor['cursor'], 'items' === $phase ? self::PAGE : 200 );
				if ( is_wp_error( $page ) ) {
					return array(
						'cursor' => $cursor,
						'done'   => false,
						'count'  => $count,
						'error'  => $page->get_error_message(),
					);
				}
				$objects = isset( $page->objects ) ? array_values( (array) $page->objects ) : array();
				$total   = count( $objects );
				for ( $i = (int) $cursor['offset']; $i < $total; $i++ ) {
					if ( $count > 0 && ! $this->time_left( $deadline ) ) {
						$cursor['offset'] = $i;
						return array(
							'cursor' => $cursor,
							'done'   => false,
							'count'  => $count,
						);
					}
					if ( $trial && 'items' === $phase && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
						break;
					}
					try {
						if ( 'modifiers' === $phase ) {
							$this->import_modifier_list( $objects[ $i ], $job );
						} elseif ( 'categories' === $phase ) {
							$this->import_category( $objects[ $i ], $job );
						} else {
							$this->import_item( $objects[ $i ], $job );
						}
					} catch ( \Throwable $e ) {
						$this->record( $job, 'categories' === $phase ? 'category' : ( 'modifiers' === $phase ? 'option' : 'product' ), isset( $objects[ $i ]->id ) ? $objects[ $i ]->id : 'unknown', 'failed', array( 'message' => $e->getMessage() ) );
					}
					++$count;
				}
				if ( empty( $page->cursor ) ) {
					if ( 'categories' === $phase ) {
						$this->link_category_parents( $job );
					}
					return array(
						'cursor' => null,
						'done'   => true,
						'count'  => $count,
					);
				}
				$cursor = array(
					'cursor' => (string) $page->cursor,
					'offset' => 0,
				);
				if ( 0 === count( $objects ) ) {
					++$count; /* an empty page with a cursor: move on */
				}
			}
			return array(
				'cursor' => $cursor,
				'done'   => false,
				'count'  => $count,
			);
		}

		/**
		 * Update items already imported.
		 *
		 * @param array $job Job.
		 * @return bool
		 */
		private function updating( $job ) {
			return 'skip' !== $this->field( $job['settings'], 'existing', 'update' );
		}

		/**
		 * A modifier list as a shared option set of modifiers.
		 *
		 * @param object $object MODIFIER_LIST.
		 * @param array  $job    Job.
		 */
		private function import_modifier_list( $object, &$job ) {
			global $wpdb;
			$id    = isset( $object->id ) ? (string) $object->id : '';
			$label = isset( $object->modifier_list_data->name ) ? (string) $object->modifier_list_data->name : $id;
			if ( '' === $id || ! empty( $object->is_deleted ) || ! $this->client()->allowed_at_location( $object ) ) {
				$this->record( $job, 'option', $id, 'skipped', array( 'label' => $label ) );
				return;
			}
			$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE square_id = %s', $id ) );
			$update = $this->updating( $job );
			$this->client()->insert_option( $object, $update, ! $update );
			$after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_id FROM ec_option WHERE square_id = %s', $id ) );
			if ( ! $after ) {
				$this->record(
					$job,
					'option',
					$id,
					'failed',
					array(
						'label'   => $label,
						'message' => __( 'The modifier list could not be saved.', 'wp-easycart' ),
					)
				);
				return;
			}
			$this->record(
				$job,
				'option',
				$id,
				$before ? ( $update ? 'updated' : 'skipped' ) : 'imported',
				array(
					'target_id' => $after,
					'label'     => $label,
				)
			);
		}

		/**
		 * A category ( kitchen categories are left out ).
		 *
		 * @param object $object CATEGORY.
		 * @param array  $job    Job.
		 */
		private function import_category( $object, &$job ) {
			global $wpdb;
			$id    = isset( $object->id ) ? (string) $object->id : '';
			$label = isset( $object->category_data->name ) ? (string) $object->category_data->name : $id;
			if ( '' === $id || ! empty( $object->is_deleted ) || ! $this->client()->allowed_at_location( $object ) ) {
				$this->record( $job, 'category', $id, 'skipped', array( 'label' => $label ) );
				return;
			}
			if ( isset( $object->category_data->category_type ) && 'KITCHEN_CATEGORY' === $object->category_data->category_type ) {
				$this->record(
					$job,
					'category',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'A kitchen category: left out.', 'wp-easycart' ),
					)
				);
				return;
			}
			$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE square_id = %s', $id ) );
			$update = $this->updating( $job );
			$this->client()->insert_category( $object, $update, ! $update );
			$after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE square_id = %s', $id ) );
			if ( ! $after ) {
				$this->record(
					$job,
					'category',
					$id,
					'failed',
					array(
						'label'   => $label,
						'message' => __( 'The category could not be saved.', 'wp-easycart' ),
					)
				);
				return;
			}
			if ( isset( $object->category_data->parent_category->id ) && '' !== (string) $object->category_data->parent_category->id ) {
				$job['state']['parents'][ $id ] = (string) $object->category_data->parent_category->id;
			}
			$this->record(
				$job,
				'category',
				$id,
				$before ? ( $update ? 'updated' : 'skipped' ) : 'imported',
				array(
					'target_id' => $after,
					'label'     => $label,
				)
			);
		}

		/**
		 * Categories sit under their Square parent ( every category arrived at the top before 6.0.3 ).
		 *
		 * @param array $job Job.
		 */
		private function link_category_parents( &$job ) {
			global $wpdb;
			foreach ( isset( $job['state']['parents'] ) ? (array) $job['state']['parents'] : array() as $child => $parent ) {
				$parent_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE square_id = %s', $parent ) );
				$child_id  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT category_id FROM ec_category WHERE square_id = %s', $child ) );
				if ( $parent_id && $child_id && $parent_id !== $child_id ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_category SET parent_id = %d WHERE category_id = %d', $parent_id, $child_id ) );
				}
			}
			unset( $job['state']['parents'] );
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::categories_changed(); /* 6.0.4: every cached category lookup ( keys carry a generation now ) */
			}
		}

		/**
		 * An item as a product, through ec_square's mapper.
		 *
		 * @param object $object ITEM.
		 * @param array  $job    Job.
		 */
		private function import_item( $object, &$job ) {
			global $wpdb;
			$id    = isset( $object->id ) ? (string) $object->id : '';
			$label = isset( $object->item_data->name ) ? (string) $object->item_data->name : $id;
			if ( '' === $id || ! empty( $object->is_deleted ) ) {
				return;
			}
			if ( ! $this->client()->allowed_at_location( $object ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'message' => __( 'Not sold at your Square location: left out.', 'wp-easycart' ),
					)
				);
				return;
			}
			$type = isset( $object->item_data->product_type ) ? (string) $object->item_data->product_type : ( isset( $object->product_type ) ? (string) $object->product_type : 'REGULAR' );
			if ( 'goods' === $this->field( $job['settings'], 'types', 'goods' ) && ! in_array( $type, array( 'REGULAR', 'FOOD_AND_BEV', 'GIFT_CARD', '' ), true ) ) {
				/* translators: %s: Square's item type. */
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						/* translators: %s: Square's item type ( appointments service, event, donation … ). */
						'message' => sprintf( __( 'A %s item: left out.', 'wp-easycart' ), strtolower( str_replace( '_', ' ', $type ) ) ),
					)
				);
				return;
			}
			$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE square_id = %s LIMIT 1', $id ) );
			$update = $this->updating( $job );
			if ( $before && ! $update ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'target_id' => $before,
						'label'     => $label,
						'created'   => false,
					)
				);
				return;
			}
			$detect = $this->detect();
			$stock  = ( 'import' === $this->field( $job['settings'], 'stock', 'skip' ) ) && ! empty( $detect['stock'] );
			$link_sku   = ( 'off' !== $this->field( $job['settings'], 'link', 'sku' ) );
			$link_takes = ( 'all' === $this->field( $job['settings'], 'takes', 'stock' ) ) ? 'all' : 'stock';
			if ( empty( $job['state']['sku_link_saved'] ) ) {
				/* 6.0.8: the store's choice from now on, so WP EasyCart PRO's hourly product sync links the same way. */
				update_option( 'ec_option_square_link_by_sku', $link_sku ? '1' : '0' );
				update_option( 'ec_option_square_link_takes', $link_takes );
				$job['state']['sku_link_saved'] = 1;
			}
			$answer = $this->client()->insert_product(
				$object,
				true,
				$stock,
				false,
				array(
					'link_sku'   => $link_sku,
					'link_takes' => $link_takes,
				)
			);
			$after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE square_id = %s LIMIT 1', $id ) );
			if ( ! $after ) {
				$this->record(
					$job,
					'product',
					$id,
					'failed',
					array(
						'label'   => $label,
						'message' => __( 'The item could not be saved.', 'wp-easycart' ),
					)
				);
				return;
			}
			$notes = array();
			if ( 'GIFT_CARD' === $type && ! ( function_exists( 'wp_easycart_square_sells_gift_cards' ) && wp_easycart_square_sells_gift_cards() ) ) {
				/* 6.0.4: it came in as a WP EasyCart gift card product, whose codes the Square register cannot take, until the store
				   sells Square gift cards ( WP EasyCart PRO's switch, Settings › Payments › Square ). */
				$notes['giftcard'] = __( 'A Square gift card item: it sells WP EasyCart gift cards, which your Square register cannot take. Turn on "Gift cards you sell are Square gift cards" in Settings › Payments › Square to sell Square gift cards instead.', 'wp-easycart' );
			}
			foreach ( isset( $object->item_data->variations ) ? (array) $object->item_data->variations : array() as $variation ) {
				if ( isset( $variation->item_variation_data->pricing_type ) && 'VARIABLE_PRICING' === $variation->item_variation_data->pricing_type ) {
					$notes['price'] = __( 'A variation has a price set at the register: it came in at 0, so set its price.', 'wp-easycart' );
				}
				if ( isset( $variation->item_variation_data->item_option_values ) && count( (array) $variation->item_variation_data->item_option_values ) > 5 ) {
					$notes['options'] = __( 'A product has at most five choices: the sixth item option was left out.', 'wp-easycart' );
				}
			}
			$linked = ( ! $before && is_array( $answer ) && isset( $answer['success'] ) && 'product-linked' === $answer['success'] );
			if ( $linked ) {
				$linked_title = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ec_product WHERE product_id = %d', $after ) );
				$notes['sku'] = ( 'all' === $answer['takes'] )
					/* translators: 1: a SKU, 2: the store's product name. */
					? sprintf( __( 'Linked by SKU %1$s to your product “%2$s”, which now takes everything from Square.', 'wp-easycart' ), $answer['sku'], $linked_title )
					/* translators: 1: a SKU, 2: the store's product name. */
					: sprintf( __( 'Linked by SKU %1$s to your product “%2$s”: it takes its stock from Square and keeps its own title, description, price and pictures.', 'wp-easycart' ), $answer['sku'], $linked_title );
			} elseif ( is_array( $answer ) && ! empty( $answer['note'] ) ) {
				if ( 'conflict' === $answer['note'] ) {
					/* translators: 1: a SKU, 2: how many products have it. */
					$notes['sku'] = sprintf( __( 'SKU %1$s is on %2$d of your products, so none was linked: added as a new product.', 'wp-easycart' ), $answer['sku'], (int) $answer['count'] );
				} elseif ( 'variations' === $answer['note'] ) {
					/* translators: %s: a SKU. */
					$notes['sku'] = sprintf( __( 'Your product with SKU %s has variations, so it was not linked: added as a new product.', 'wp-easycart' ), $answer['sku'] );
				} else {
					/* translators: %s: a SKU. */
					$notes['sku'] = sprintf( __( 'Your product with SKU %s was not linked, since this item has several variations: added as a new product.', 'wp-easycart' ), $answer['sku'] );
				}
			}
			$model = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT model_number FROM ec_product WHERE product_id = %d', $after ) );
			if ( $before || $linked ) {
				wp_easycart_product_writer::updated( $after, $model );
			} else {
				/* ec_square writes the product itself: tell listeners as the product writer does ( Google feed, Zapier ). */
				do_action( 'wpeasycart_product_added', $after, $model );
			}
			$this->record(
				$job,
				'product',
				$id,
				( $before || $linked ) ? 'updated' : 'imported',
				array(
					'target_id' => $after,
					'label'     => $label,
					'message'   => implode( ' ', $notes ),
					'created'   => ! ( $before || $linked ), /* 6.0.8: undoing the run never deletes a product of the store's that was linked */
				)
			);
		}
	}

endif;
