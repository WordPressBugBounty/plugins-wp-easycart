<?php
/**
 * WP EasyCart — import from Stripe ( 6.0.9, PR 3 of the importers plan, D1–D17 as recommended ).
 *
 * Reads the store's own Stripe catalog through the Stripe connection it already has ( Settings › Payments: Stripe Connect's
 * token and account, or WP EasyCart PRO's own secret key; wp_easycart_stripe_mode::keys() ), in the mode the store runs in: live
 * and test catalogs are separate, so their map rows are too ( site() ). Nothing is pasted and nothing changes in Stripe.
 *
 * - Requests are GETs to https://api.stripe.com/v1/ with Stripe-Version 2022-11-15 ( the version WP EasyCart's Stripe code is
 *   pinned to ) and, for Stripe Connect, Stripe-Account. Reads through Connect count against WP EasyCart's platform read
 *   allowance, so the import pages politely: every price is read 100 a request before the products ( never a request a
 *   product ), products 25 a request, what detect() counts is kept ten minutes, and a 429 waits and goes on.
 * - Prices ( D11 ): one one-time price is the product's price; several become a "Price" variation set named by their
 *   nicknames, each choice adding to the lowest; each recurring price becomes a subscription product of its own with its
 *   interval and trial days ( D9: live subscriptions keep billing in Stripe ); a pay-what-you-want price becomes a donation
 *   with its minimum; tiered, metered and package prices are left out with a note. Prices in the store's currency are read
 *   first; a product with none keeps its own currency, said in the report.
 * - Products: name, description, up to 8 pictures ( copied into the media library once ), weight and size from
 *   package_dimensions ( ounces and inches, converted to the store's units ), shippable, a SKU from metadata sku; archived
 *   products only when the merchant asks, switched off. Products WP EasyCart itself made in Stripe ( ec_product's
 *   stripe_product_id columns, a subscription product's ) are skipped.
 * - Map rows: a product's one-time prices are the product ( source id prod_… ); a subscription product is its price
 *   ( price_… ), so adding a price in Stripe never turns one into the other. Customers come with the customers and orders
 *   import ( PR 6 ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_stripe' ) ) :

	/**
	 * Stripe source.
	 */
	class wp_easycart_import_stripe extends wp_easycart_import_source {

		const API             = 'https://api.stripe.com/v1/';
		const VERSION         = '2022-11-15';
		const PRICES_OPTION   = 'wp_easycart_import_stripe_prices';
		const ACCOUNTS_OPTION = 'wp_easycart_import_stripe_accounts';
		const PAGE            = 100;
		const BATCH           = 25;
		const COUNT_PAGES     = 10;
		const MAX_IMAGES      = 8;
		const ZERO_DECIMAL    = array( 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' );
		const THREE_DECIMAL   = array( 'bhd', 'jod', 'kwd', 'omr', 'tnd' );
		const PERIODS         = array(
			'day'   => 'D',
			'week'  => 'W',
			'month' => 'M',
			'year'  => 'Y',
		);

		/**
		 * The answer of detect() for this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * The Stripe ids of products WP EasyCart made itself, for this request.
		 *
		 * @var array|null
		 */
		private $made = null;

		/**
		 * Source id.
		 *
		 * @return string
		 */
		public function id() {
			return 'stripe';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Stripe';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products and prices from your Stripe account, subscriptions included.', 'wp-easycart' );
		}

		// ---- The connection ----.

		/**
		 * The Stripe connection the store has: the gateway it takes cards with when that is Stripe, else Stripe Connect's or
		 * the API keys' saved details; in the mode that gateway runs in.
		 *
		 * @return array|null gateway ( stripe_connect | stripe ), mode ( live | test ), secret, account, publishable, in_use.
		 */
		public static function connection() {
			if ( ! class_exists( 'wp_easycart_stripe_mode' ) ) {
				return null;
			}
			$current  = wp_easycart_stripe_mode::gateway();
			$gateways = array_unique( array_filter( array( $current, 'stripe_connect', 'stripe' ) ) );
			foreach ( $gateways as $gateway ) {
				$mode = wp_easycart_stripe_mode::store_mode( $gateway );
				if ( ! wp_easycart_stripe_mode::ready( $mode, $gateway ) ) {
					continue;
				}
				$keys = wp_easycart_stripe_mode::keys( $mode, $gateway );
				return array(
					'gateway'     => $gateway,
					'mode'        => $mode,
					'secret'      => (string) $keys['secret'],
					'account'     => 'stripe_connect' === $gateway ? (string) $keys['account'] : '',
					'publishable' => (string) $keys['publishable'],
					'in_use'      => ( $gateway === $current ),
				);
			}
			return null;
		}

		/**
		 * The Stripe account and mode the map rows belong to ( a key's account id once Stripe said it ).
		 *
		 * @return string
		 */
		public function site() {
			$connection = self::connection();
			if ( ! $connection ) {
				return 'stripe:none';
			}
			$account = $connection['account'];
			if ( '' === $account ) {
				$known   = get_option( self::ACCOUNTS_OPTION, array() );
				$hash    = md5( $connection['secret'] );
				$account = ( is_array( $known ) && isset( $known[ $hash ] ) ) ? (string) $known[ $hash ] : 'key-' . substr( md5( '' !== $connection['publishable'] ? $connection['publishable'] : $connection['secret'] ), 0, 12 );
			}
			return substr( 'stripe:' . $connection['mode'] . ':' . $account, 0, 40 );
		}

		/**
		 * Settings › Payments, where Stripe is connected.
		 *
		 * @return string
		 */
		private static function payments_url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' );
		}

		// ---- Stripe's API ----.

		/**
		 * One request to Stripe's API.
		 *
		 * @param string     $path       Path below /v1/ ( products, prices, account ).
		 * @param array      $query      Query arguments ( a list value is sent as key[]= ).
		 * @param array|null $connection connection() ( null = the store's ).
		 * @return object|WP_Error Stripe's answer; WP_Error with plain words ( data: status, wait ).
		 */
		public function request( $path, $query = array(), $connection = null ) {
			$connection = ( null === $connection ) ? self::connection() : $connection;
			if ( ! $connection ) {
				return new WP_Error( 'wp_easycart_stripe_connect', __( 'Connect Stripe in Settings › Payments first.', 'wp-easycart' ) );
			}
			$parts = array();
			foreach ( (array) $query as $key => $value ) {
				foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
					$parts[] = rawurlencode( (string) $key ) . ( is_array( $value ) ? '[]' : '' ) . '=' . rawurlencode( (string) $one );
				}
			}
			$headers = array(
				'Authorization'  => 'Bearer ' . $connection['secret'],
				'Stripe-Version' => self::VERSION,
				'Accept'         => 'application/json',
			);
			if ( '' !== $connection['account'] ) {
				$headers['Stripe-Account'] = $connection['account'];
			}
			$response = wp_remote_get(
				self::API . ltrim( (string) $path, '/' ) . ( $parts ? '?' . implode( '&', $parts ) : '' ),
				array(
					'headers' => $headers,
					'timeout' => 30,
				)
			);
			if ( is_wp_error( $response ) ) {
				/* translators: %s: the network error. */
				return new WP_Error( 'wp_easycart_stripe_http', sprintf( __( 'Stripe did not answer ( %s ). Press Resume to try again.', 'wp-easycart' ), wp_strip_all_tags( $response->get_error_message() ) ), array( 'status' => 0 ) );
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$data   = json_decode( (string) wp_remote_retrieve_body( $response ) );
			if ( $status >= 200 && $status < 300 && is_object( $data ) ) {
				return $data;
			}
			$message = ( is_object( $data ) && isset( $data->error->message ) ) ? wp_strip_all_tags( (string) $data->error->message ) : '';
			$info    = array( 'status' => $status );
			if ( 429 === $status ) {
				$wait         = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				$info['wait'] = max( 2, min( 60, $wait > 0 ? $wait : 5 ) );
				return new WP_Error( 'wp_easycart_stripe_rate', __( 'Stripe asked for a short break. The import carries on in a moment.', 'wp-easycart' ), $info );
			}
			if ( 401 === $status ) {
				return new WP_Error( 'wp_easycart_stripe_auth', __( 'Stripe refused the connection. Connect Stripe again in Settings › Payments, then press Resume.', 'wp-easycart' ), $info );
			}
			if ( 403 === $status ) {
				return new WP_Error( 'wp_easycart_stripe_scope', __( 'Your Stripe key can’t read products and prices. Use a key that can, in Settings › Payments.', 'wp-easycart' ), $info );
			}
			if ( '' !== $message ) {
				/* translators: %s: Stripe's own words. */
				return new WP_Error( 'wp_easycart_stripe_refused', sprintf( __( 'Stripe said: %s', 'wp-easycart' ), $message ), $info );
			}
			/* translators: %d: HTTP status. */
			return new WP_Error( 'wp_easycart_stripe_http', sprintf( __( 'Stripe did not answer ( %d ). Press Resume to try again.', 'wp-easycart' ), $status ), $info );
		}

		/**
		 * A slice that met Stripe's refusal: a short break ( 429 ) waits, anything else pauses the job with Stripe's words.
		 *
		 * @param WP_Error $error  Error.
		 * @param mixed    $cursor Cursor to keep.
		 * @param int      $count  Done in this slice.
		 * @return array
		 */
		private static function failed_slice( $error, $cursor, $count ) {
			$data = $error->get_error_data();
			if ( is_array( $data ) && ! empty( $data['wait'] ) ) {
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => $count,
					'wait'   => (int) $data['wait'],
				);
			}
			return array(
				'cursor' => $cursor,
				'done'   => false,
				'count'  => $count,
				'error'  => $error->get_error_message(),
			);
		}

		// ---- Money ----.

		/**
		 * A Stripe amount ( the currency's smallest unit ) as the store writes prices.
		 *
		 * @param mixed  $amount   unit_amount, or unit_amount_decimal ( text ).
		 * @param string $currency Currency.
		 * @return float
		 */
		public static function money( $amount, $currency ) {
			$currency = strtolower( (string) $currency );
			$divide   = in_array( $currency, self::ZERO_DECIMAL, true ) ? 1 : ( in_array( $currency, self::THREE_DECIMAL, true ) ? 1000 : 100 );
			return round( (float) $amount / $divide, 1 === $divide ? 0 : ( 1000 === $divide ? 3 : 2 ) );
		}

		/**
		 * A price as the import keeps it ( a compact copy of Stripe's price ).
		 *
		 * @param object $p Stripe price.
		 * @return array
		 */
		private static function compact_price( $p ) {
			$amount = null;
			if ( isset( $p->unit_amount_decimal ) && is_numeric( $p->unit_amount_decimal ) ) {
				$amount = (string) $p->unit_amount_decimal;
			} elseif ( isset( $p->unit_amount ) && is_numeric( $p->unit_amount ) ) {
				$amount = (string) $p->unit_amount;
			}
			$custom = null;
			if ( isset( $p->custom_unit_amount ) && is_object( $p->custom_unit_amount ) ) {
				$custom = array(
					'min'    => isset( $p->custom_unit_amount->minimum ) && is_numeric( $p->custom_unit_amount->minimum ) ? (string) $p->custom_unit_amount->minimum : '',
					'max'    => isset( $p->custom_unit_amount->maximum ) && is_numeric( $p->custom_unit_amount->maximum ) ? (string) $p->custom_unit_amount->maximum : '',
					'preset' => isset( $p->custom_unit_amount->preset ) && is_numeric( $p->custom_unit_amount->preset ) ? (string) $p->custom_unit_amount->preset : '',
				);
			}
			$recurring = ( isset( $p->recurring ) && is_object( $p->recurring ) ) ? $p->recurring : null;
			return array(
				'id'        => (string) $p->id,
				'product'   => is_object( $p->product ) ? (string) $p->product->id : (string) $p->product,
				'active'    => ! isset( $p->active ) || ! empty( $p->active ),
				'nickname'  => isset( $p->nickname ) ? trim( (string) $p->nickname ) : '',
				'lookup'    => isset( $p->lookup_key ) ? trim( (string) $p->lookup_key ) : '',
				'currency'  => strtolower( isset( $p->currency ) ? (string) $p->currency : '' ),
				'amount'    => $amount,
				'type'      => ( isset( $p->type ) && 'recurring' === $p->type ) || $recurring ? 'recurring' : 'one_time',
				'scheme'    => isset( $p->billing_scheme ) ? (string) $p->billing_scheme : 'per_unit',
				'tiers'     => isset( $p->tiers ) && is_array( $p->tiers ) ? count( $p->tiers ) : 0,
				'interval'  => $recurring && isset( $recurring->interval ) ? (string) $recurring->interval : '',
				'count'     => $recurring && isset( $recurring->interval_count ) ? max( 1, (int) $recurring->interval_count ) : 1,
				'usage'     => $recurring && isset( $recurring->usage_type ) ? (string) $recurring->usage_type : 'licensed',
				'trial'     => $recurring && isset( $recurring->trial_period_days ) ? max( 0, (int) $recurring->trial_period_days ) : 0,
				'custom'    => $custom,
				'transform' => ( isset( $p->transform_quantity ) && is_object( $p->transform_quantity ) && ! empty( $p->transform_quantity->divide_by ) ) ? (int) $p->transform_quantity->divide_by : 0,
				'tax'       => isset( $p->tax_behavior ) ? (string) $p->tax_behavior : '',
			);
		}

		/**
		 * What a price is to the import.
		 *
		 * @param array $price compact_price().
		 * @return string fixed | custom | recurring | tiered | metered | package | none.
		 */
		private static function kind( $price ) {
			if ( 'tiered' === $price['scheme'] ) {
				return 'tiered';
			}
			if ( $price['transform'] > 1 ) {
				return 'package';
			}
			if ( 'recurring' === $price['type'] ) {
				if ( 'metered' === $price['usage'] ) {
					return 'metered';
				}
				$periods = self::PERIODS;
				return ( null !== $price['amount'] && isset( $periods[ $price['interval'] ] ) ) ? 'recurring' : 'none';
			}
			if ( null !== $price['custom'] ) {
				return 'custom';
			}
			return null !== $price['amount'] ? 'fixed' : 'none';
		}

		// ---- What is there ----.

		/**
		 * The Stripe ids of products and prices WP EasyCart made itself ( its subscription products ), both modes.
		 *
		 * @return array id => true.
		 */
		private function easycart_made() {
			global $wpdb;
			if ( null === $this->made ) {
				$this->made = array();
				foreach ( (array) $wpdb->get_results( "SELECT stripe_product_id, stripe_product_id_sandbox, stripe_default_price_id, stripe_default_price_id_sandbox FROM ec_product WHERE stripe_product_id != '' OR stripe_product_id_sandbox != '' OR stripe_default_price_id != '' OR stripe_default_price_id_sandbox != ''" ) as $row ) {
					foreach ( (array) $row as $id ) {
						if ( '' !== (string) $id ) {
							$this->made[ (string) $id ] = true;
						}
					}
				}
				/* Products this import made never carry those ids, so an imported product is never taken for one. */
			}
			return $this->made;
		}

		/**
		 * Where the counts are kept.
		 *
		 * @return string
		 */
		private function counts_key() {
			return 'wpec_import_stripe_counts_' . md5( $this->site() );
		}

		/**
		 * What the Stripe account holds ( a read of up to COUNT_PAGES pages of each list, kept ten minutes ).
		 *
		 * @param bool $fresh Ask again.
		 * @return array|WP_Error
		 */
		private function counts( $fresh ) {
			global $wpdb;
			$connection = self::connection();
			if ( ! $fresh ) {
				$kept = get_transient( $this->counts_key() );
				if ( is_array( $kept ) ) {
					return $kept;
				}
			}
			$account = $this->request( 'account', array(), $connection );
			if ( is_wp_error( $account ) ) {
				$data = $account->get_error_data();
				if ( ! is_array( $data ) || ! isset( $data['status'] ) || 403 !== (int) $data['status'] ) {
					return $account; /* a restricted key may not read the account: that alone is no reason to stop */
				}
				$account = null;
			}
			$name = '';
			if ( is_object( $account ) ) {
				if ( '' === $connection['account'] && ! empty( $account->id ) ) {
					$known                                 = get_option( self::ACCOUNTS_OPTION, array() );
					$known                                 = is_array( $known ) ? $known : array();
					$known[ md5( $connection['secret'] ) ] = sanitize_key( (string) $account->id );
					update_option( self::ACCOUNTS_OPTION, array_slice( $known, -10, null, true ), false );
				}
				if ( ! empty( $account->business_profile->name ) ) {
					$name = sanitize_text_field( (string) $account->business_profile->name );
				} elseif ( ! empty( $account->settings->dashboard->display_name ) ) {
					$name = sanitize_text_field( (string) $account->settings->dashboard->display_name );
				}
			}
			$out  = array(
				'items'      => 0,
				'archived'   => 0,
				'prices'     => 0,
				'fixed'      => 0,
				'several'    => 0,
				'recurring'  => 0,
				'custom'     => 0,
				'left'       => 0,
				'other'      => 0,
				'inclusive'  => 0,
				'made'       => 0,
				'more'       => false,
				'currencies' => array(),
				'name'       => $name,
				'existing'   => 0,
			);
			$made = $this->easycart_made();
			foreach ( array( 'true', 'false' ) as $active ) {
				$after = '';
				for ( $page = 0; $page < self::COUNT_PAGES; $page++ ) {
					$query = array(
						'active' => $active,
						'limit'  => self::PAGE,
					);
					if ( '' !== $after ) {
						$query['starting_after'] = $after;
					}
					$list = $this->request( 'products', $query, $connection );
					if ( is_wp_error( $list ) ) {
						return $list;
					}
					foreach ( isset( $list->data ) ? (array) $list->data : array() as $product ) {
						$after = (string) $product->id;
						if ( isset( $made[ (string) $product->id ] ) ) {
							++$out['made'];
							continue;
						}
						if ( 'true' === $active ) {
							++$out['items'];
						} else {
							++$out['archived'];
						}
					}
					if ( empty( $list->has_more ) ) {
						break;
					}
					if ( self::COUNT_PAGES - 1 === $page ) {
						$out['more'] = true;
					}
				}
			}
			$store = strtolower( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			$after = '';
			$each  = array();
			for ( $page = 0; $page < self::COUNT_PAGES * 2; $page++ ) {
				$query = array(
					'active' => 'true',
					'limit'  => self::PAGE,
				);
				if ( '' !== $after ) {
					$query['starting_after'] = $after;
				}
				$list = $this->request( 'prices', $query, $connection );
				if ( is_wp_error( $list ) ) {
					return $list;
				}
				foreach ( isset( $list->data ) ? (array) $list->data : array() as $raw ) {
					$price = self::compact_price( $raw );
					$after = $price['id'];
					if ( isset( $made[ $price['id'] ] ) || isset( $made[ $price['product'] ] ) ) {
						continue;
					}
					++$out['prices'];
					$out['currencies'][ $price['currency'] ] = true;
					if ( $price['currency'] !== $store ) {
						++$out['other'];
					}
					if ( 'inclusive' === $price['tax'] ) {
						++$out['inclusive'];
					}
					$kind = self::kind( $price );
					if ( 'fixed' === $kind ) {
						++$out['fixed'];
						$one          = $price['product'] . '|' . $price['currency']; /* a product priced in two currencies has one price in each */
						$each[ $one ] = isset( $each[ $one ] ) ? $each[ $one ] + 1 : 1;
					} elseif ( 'recurring' === $kind ) {
						++$out['recurring'];
					} elseif ( 'custom' === $kind ) {
						++$out['custom'];
					} else {
						++$out['left'];
					}
				}
				if ( empty( $list->has_more ) ) {
					break;
				}
				if ( self::COUNT_PAGES * 2 - 1 === $page ) {
					$out['more'] = true;
				}
			}
			foreach ( $each as $n ) {
				$out['several'] += ( $n > 1 ) ? 1 : 0;
			}
			$out['currencies'] = array_map( 'strtoupper', array_keys( $out['currencies'] ) );
			if ( wp_easycart_import::ready() ) {
				$out['existing'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = 'stripe' AND source_site = %s AND entity = 'product' AND target_id > 0", $this->site() ) );
			}
			set_transient( $this->counts_key(), $out, 10 * MINUTE_IN_SECONDS );
			return $out;
		}

		/**
		 * The products list's start screen: worked out from the saved Stripe connection and the counts kept from an earlier look,
		 * never a request to Stripe; left out on a store with no Stripe connection.
		 *
		 * @return array
		 */
		public function glance() {
			$connection = self::connection();
			if ( ! $connection ) {
				return array(
					'state'  => 'off',
					'status' => __( 'Not connected', 'wp-easycart' ),
					'note'   => '',
					'count'  => 0,
					'url'    => '',
					'action' => '',
				);
			}
			$kept  = get_transient( $this->counts_key() );
			$count = ( is_array( $kept ) && isset( $kept['items'] ) ) ? (int) $kept['items'] : null;
			$test  = ( 'test' === $connection['mode'] ) ? ' · ' . __( 'test mode', 'wp-easycart' ) : '';
			return array(
				'state'  => ( null !== $count && $count > 0 ) ? 'found' : 'ready',
				/* translators: %s: number of products. */
				'status' => ( ( null !== $count && $count > 0 ) ? sprintf( _n( 'Connected · %s product', 'Connected · %s products', $count, 'wp-easycart' ), number_format_i18n( $count ) ) : __( 'Connected', 'wp-easycart' ) ) . $test,
				'note'   => __( 'Reads your Stripe products through your Stripe connection.', 'wp-easycart' ),
				'count'  => $count,
				'url'    => '',
				'action' => '',
			);
		}

		/**
		 * What the Stripe account holds.
		 *
		 * @param bool $fresh Ask Stripe again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$connection = self::connection();
			if ( ! $connection ) {
				$this->detected = array(
					'available' => false,
					'connected' => false,
					'status'    => __( 'Connect Stripe in Settings › Payments to bring your Stripe products in.', 'wp-easycart' ),
					'counts'    => array(),
					'checks'    => array(),
					'action'    => array(
						'label' => __( 'Open Settings › Payments', 'wp-easycart' ),
						'url'   => self::payments_url(),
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
						'label' => __( 'Open Settings › Payments', 'wp-easycart' ),
						'url'   => self::payments_url(),
					),
				);
				return $this->detected;
			}
			$checks = array();
			if ( 'test' === $connection['mode'] ) {
				$checks[] = array( 'warn', __( 'Stripe test mode', 'wp-easycart' ), __( 'Your store runs Stripe in test mode, so this reads your test catalog. To bring your live products, switch Stripe to live mode in Settings › Payments.', 'wp-easycart' ) );
			} else {
				$checks[] = array( 'ok', __( 'Your live Stripe catalog', 'wp-easycart' ), __( 'Read through the Stripe connection in Settings › Payments. Nothing changes in Stripe.', 'wp-easycart' ) );
			}
			if ( ! $connection['in_use'] ) {
				$checks[] = array( 'info', __( 'Stripe is not your card gateway', 'wp-easycart' ), __( 'The import reads the Stripe account saved in Settings › Payments. How your store takes payments stays as it is.', 'wp-easycart' ) );
			}
			$store = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( $counts['other'] ) {
				/* translators: 1: currency codes, 2: the store's currency code. */
				$checks[] = array( 'warn', __( 'Other currencies', 'wp-easycart' ), sprintf( __( 'Stripe has prices in %1$s and your store sells in %2$s. Prices in %2$s are used; a product with none keeps its own, copied as it is, and the report says which.', 'wp-easycart' ), implode( ', ', array_diff( (array) $counts['currencies'], array( $store ) ) ), $store ) );
			}
			if ( $counts['several'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Several prices', 'wp-easycart' ), sprintf( _n( '%d product has more than one one-time price: they become a Price choice, named as in Stripe.', '%d products have more than one one-time price: each gets a Price choice, named as in Stripe.', $counts['several'], 'wp-easycart' ), $counts['several'] ) );
			}
			if ( $counts['recurring'] ) {
				/* translators: %d: number of prices. */
				$checks[] = array( 'info', __( 'Subscriptions', 'wp-easycart' ), sprintf( _n( '%d price bills again and again: it becomes a subscription product with its interval and free trial. Your Stripe subscriptions keep billing in Stripe as they are.', '%d prices bill again and again: each becomes a subscription product with its interval and free trial. Your Stripe subscriptions keep billing in Stripe as they are.', $counts['recurring'], 'wp-easycart' ), $counts['recurring'] ) );
			}
			if ( $counts['custom'] ) {
				/* translators: %d: number of prices. */
				$checks[] = array( 'info', __( 'Customers choose what to pay', 'wp-easycart' ), sprintf( _n( '%d price lets customers choose what to pay: it becomes a donation product with its minimum.', '%d prices let customers choose what to pay: each becomes a donation product with its minimum.', $counts['custom'], 'wp-easycart' ), $counts['custom'] ) );
			}
			if ( $counts['left'] ) {
				/* translators: %d: number of prices. */
				$checks[] = array( 'warn', __( 'Tiered, metered and package prices', 'wp-easycart' ), sprintf( _n( '%d price is tiered, metered or sold per package: WP EasyCart prices each item, so it is left out and the report names it.', '%d prices are tiered, metered or sold per package: WP EasyCart prices each item, so they are left out and the report names them.', $counts['left'], 'wp-easycart' ), $counts['left'] ) );
			}
			if ( $counts['inclusive'] ) {
				$checks[] = array( 'warn', __( 'Prices include tax', 'wp-easycart' ), __( 'Some Stripe prices include tax. They are copied as they are, so check how your store adds tax ( Settings › Taxes ).', 'wp-easycart' ) );
			}
			if ( $counts['made'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Made by WP EasyCart', 'wp-easycart' ), sprintf( _n( '%d Stripe product was made by WP EasyCart for one of your subscription products: it is left out.', '%d Stripe products were made by WP EasyCart for your subscription products: they are left out.', $counts['made'], 'wp-easycart' ), $counts['made'] ) );
			}
			if ( ! empty( $counts['more'] ) ) {
				$checks[] = array( 'info', __( 'A large catalog', 'wp-easycart' ), __( 'The counts above are of the first part of your catalog. The import reads all of it.', 'wp-easycart' ) );
			}
			if ( $counts['existing'] ) {
				/* translators: %d: number of products. */
				$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product was imported before. Choose below whether to skip it or update it.', '%d products were imported before. Choose below whether to skip them or update them.', $counts['existing'], 'wp-easycart' ), $counts['existing'] ) );
			}
			$mode   = ( 'test' === $connection['mode'] ) ? __( 'test mode', 'wp-easycart' ) : __( 'live mode', 'wp-easycart' );
			$status = '' !== $counts['name']
				/* translators: 1: Stripe account name, 2: live mode | test mode. */
				? sprintf( __( 'Connected · %1$s · %2$s', 'wp-easycart' ), $counts['name'], $mode )
				/* translators: %s: live mode | test mode. */
				: sprintf( __( 'Connected · %s', 'wp-easycart' ), $mode );
			$this->detected = array(
				'available' => ( $counts['items'] + $counts['archived'] ) > 0,
				'connected' => true,
				'status'    => ( $counts['items'] + $counts['archived'] ) > 0 ? $status : __( 'Connected, but this Stripe account has no products yet.', 'wp-easycart' ),
				'counts'    => $counts,
				'checks'    => $checks,
				'mode'      => $connection['mode'],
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
			$c = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			return array(
				'products'  => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: 1: number of products, 2: number of prices. */
					'desc'      => sprintf( __( '%1$s products and %2$s prices, with their pictures, subscriptions included', 'wp-easycart' ), number_format_i18n( $n( 'items' ) ) . ( ! empty( $c['more'] ) ? '+' : '' ), number_format_i18n( $n( 'prices' ) ) . ( ! empty( $c['more'] ) ? '+' : '' ) ),
					'count'     => $n( 'items' ),
					'available' => ( $n( 'items' ) + $n( 'archived' ) ) > 0,
					'default'   => true,
				),
				'customers' => array(
					'label'     => __( 'Customers', 'wp-easycart' ),
					'desc'      => __( 'Stripe customers with their email, name and address', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => __( 'Coming in the next update', 'wp-easycart' ),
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
						'update' => __( 'Update them from Stripe', 'wp-easycart' ),
					),
					'default' => 'skip',
				),
			);
			if ( ! empty( $c['archived'] ) ) {
				$fields['archived'] = array(
					'type'    => 'select',
					'label'   => __( 'Archived products', 'wp-easycart' ),
					/* translators: %s: number of products. */
					'desc'    => sprintf( _n( '%s product is archived in Stripe.', '%s products are archived in Stripe.', (int) $c['archived'], 'wp-easycart' ), number_format_i18n( (int) $c['archived'] ) . ( ! empty( $c['more'] ) ? '+' : '' ) ),
					'options' => array(
						'skip'     => __( 'Leave them out', 'wp-easycart' ),
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
					),
					'default' => 'skip',
				);
			}
			return $fields;
		}

		// ---- Phases ----.

		/**
		 * The phases: every price first ( a few requests ), then the products.
		 *
		 * @param array $settings Settings.
		 * @param bool  $trial    Trial.
		 * @return string[]
		 */
		public function phases( $settings, $trial ) {
			return array( 'prices', 'products' );
		}

		/**
		 * A phase's name.
		 *
		 * @param string $phase Phase.
		 * @return string
		 */
		public function phase_label( $phase ) {
			$labels = array(
				'prices'   => __( 'Prices', 'wp-easycart' ),
				'products' => __( 'Products', 'wp-easycart' ),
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
			if ( 'prices' === $phase ) {
				return isset( $c['prices'] ) ? (int) $c['prices'] : 0;
			}
			if ( 'products' === $phase ) {
				$total = ( isset( $c['items'] ) ? (int) $c['items'] : 0 ) + ( 'inactive' === $this->field( $settings, 'archived', 'skip' ) && isset( $c['archived'] ) ? (int) $c['archived'] : 0 );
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
			if ( 'prices' === $phase ) {
				return $this->run_prices( $cursor, $job, $deadline );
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
		 * Every phase is done: the prices read for the run go.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			delete_option( self::PRICES_OPTION );
			delete_transient( $this->counts_key() );
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_stripe_imported', time(), false );
			}
		}

		/**
		 * Every active price, 100 a request, kept for the products phase ( option PRICES_OPTION: run, products => list ).
		 *
		 * @param mixed $cursor   The last price read ( null = the start ).
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_prices( $cursor, &$job, $deadline ) {
			$kept = get_option( self::PRICES_OPTION );
			if ( null === $cursor || ! is_array( $kept ) || (int) $kept['run'] !== (int) $job['id'] ) {
				$kept   = array(
					'run'      => (int) $job['id'],
					'products' => array(),
				);
				$cursor = '';
			}
			$after = (string) $cursor;
			$count = 0;
			do {
				$query = array(
					'active' => 'true',
					'limit'  => self::PAGE,
					'expand' => array( 'data.tiers' ),
				);
				if ( '' !== $after ) {
					$query['starting_after'] = $after;
				}
				$list = $this->request( 'prices', $query );
				if ( is_wp_error( $list ) ) {
					update_option( self::PRICES_OPTION, $kept, false );
					return self::failed_slice( $list, $after, $count );
				}
				foreach ( isset( $list->data ) ? (array) $list->data : array() as $raw ) {
					$price                                   = self::compact_price( $raw );
					$kept['products'][ $price['product'] ][] = $price;
					$after                                   = $price['id'];
					++$count;
				}
				$more = ! empty( $list->has_more ) && isset( $list->data ) && $list->data;
			} while ( $more && $this->time_left( $deadline ) );
			update_option( self::PRICES_OPTION, $kept, false );
			return array(
				'cursor' => $after,
				'done'   => ! $more,
				'count'  => $count,
			);
		}

		/**
		 * Products, BATCH a request, newest first as Stripe lists them; the cursor is the last product done.
		 *
		 * @param mixed $cursor   The last product done ( null = the start ).
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_products( $cursor, &$job, $deadline ) {
			$kept = get_option( self::PRICES_OPTION );
			if ( ! is_array( $kept ) || (int) $kept['run'] !== (int) $job['id'] ) {
				return array(
					'cursor' => $cursor,
					'done'   => false,
					'count'  => 0,
					'error'  => __( 'The prices were not read yet. Start the import again.', 'wp-easycart' ),
				);
			}
			$after = (string) $cursor;
			$count = 0;
			$trial = ! empty( $job['trial'] );
			while ( 0 === $count || $this->time_left( $deadline ) ) {
				if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					return array(
						'cursor' => $after,
						'done'   => true,
						'count'  => $count,
					);
				}
				$query = array(
					'limit'  => $trial ? min( self::BATCH, max( 1, wp_easycart_import::TRIAL - $this->trial_count( $job ) ) ) : self::BATCH,
					'expand' => array( 'data.default_price' ),
				);
				if ( 'inactive' !== $this->field( $job['settings'], 'archived', 'skip' ) ) {
					$query['active'] = 'true';
				}
				if ( '' !== $after ) {
					$query['starting_after'] = $after;
				}
				$list = $this->request( 'products', $query );
				if ( is_wp_error( $list ) ) {
					return self::failed_slice( $list, $after, $count );
				}
				$items = isset( $list->data ) ? (array) $list->data : array();
				foreach ( $items as $product ) {
					if ( $count > 0 && ! $this->time_left( $deadline ) ) {
						return array(
							'cursor' => $after,
							'done'   => false,
							'count'  => $count,
						);
					}
					try {
						$this->import_product( $product, isset( $kept['products'][ (string) $product->id ] ) ? (array) $kept['products'][ (string) $product->id ] : array(), $job );
					} catch ( \Throwable $e ) {
						$this->record(
							$job,
							'product',
							(string) $product->id,
							'failed',
							array(
								'label'   => isset( $product->name ) ? (string) $product->name : '',
								'message' => $e->getMessage(),
							)
						);
					}
					$after = (string) $product->id;
					++$count;
					if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
						break;
					}
				}
				if ( ! $items || empty( $list->has_more ) ) {
					return array(
						'cursor' => $after,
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

		// ---- One product ----.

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
		 * The columns every WP EasyCart product made from a Stripe product shares.
		 *
		 * @param object $p     Stripe product.
		 * @param array  $notes Notes.
		 * @return array
		 */
		private function shared_data( $p, &$notes ) {
			$ships = ! empty( $p->shippable );
			$data  = array(
				'description'       => ( isset( $p->description ) && '' !== trim( (string) $p->description ) ) ? wpautop( esc_html( (string) $p->description ) ) : '',
				'is_shippable'      => $ships,
				'activate_in_store' => ! isset( $p->active ) || ! empty( $p->active ),
				'extra'             => array(),
			);
			if ( isset( $p->active ) && empty( $p->active ) ) {
				$notes['archived'] = __( 'Archived in Stripe: it came in switched off.', 'wp-easycart' );
			}
			if ( isset( $p->package_dimensions ) && is_object( $p->package_dimensions ) ) {
				$d  = $p->package_dimensions;
				$kg = array(
					'kg'  => 1,
					'g'   => 0.001,
					'lbs' => 0.45359237,
					'oz'  => 0.028349523125,
				);
				if ( isset( $d->weight ) && is_numeric( $d->weight ) && (float) $d->weight > 0 ) {
					$data['weight'] = round( (float) $d->weight * $kg['oz'] / $kg[ $this->store_weight_unit() ], 4 ); /* Stripe weighs in ounces */
				}
				$cm = get_option( 'ec_option_enable_metric_unit_display' ) ? 2.54 : 1; /* Stripe measures in inches */
				foreach ( array( 'length', 'width', 'height' ) as $key ) {
					if ( isset( $d->$key ) && is_numeric( $d->$key ) && (float) $d->$key > 0 ) {
						$data[ $key ] = round( (float) $d->$key * $cm, 4 );
					}
				}
			}
			return $data;
		}

		/**
		 * The product's pictures ( up to MAX_IMAGES, copied into the media library once ).
		 *
		 * @param object $p Stripe product.
		 * @return string[]
		 */
		private static function images_of( $p ) {
			$out = array();
			foreach ( isset( $p->images ) ? (array) $p->images : array() as $url ) {
				$url = esc_url_raw( (string) $url );
				if ( '' !== $url && ! in_array( $url, $out, true ) ) {
					$out[] = $url;
				}
				if ( count( $out ) >= self::MAX_IMAGES ) {
					break;
				}
			}
			return $out;
		}

		/**
		 * A choice's or a product's words for a price: its nickname, else its lookup key, else what it bills.
		 *
		 * @param array $price compact_price().
		 * @return string
		 */
		private static function price_words( $price ) {
			if ( '' !== $price['nickname'] ) {
				return $price['nickname'];
			}
			if ( '' !== $price['lookup'] ) {
				return $price['lookup'];
			}
			if ( 'recurring' === $price['type'] ) {
				return self::period_words( $price );
			}
			return number_format_i18n( self::money( $price['amount'], $price['currency'] ), in_array( $price['currency'], self::ZERO_DECIMAL, true ) ? 0 : 2 ) . ' ' . strtoupper( $price['currency'] );
		}

		/**
		 * How often a recurring price bills, in words.
		 *
		 * @param array $price compact_price().
		 * @return string
		 */
		private static function period_words( $price ) {
			$n = (int) $price['count'];
			switch ( $price['interval'] ) {
				case 'day':
					/* translators: %d: number of days. */
					return 1 === $n ? __( 'Daily', 'wp-easycart' ) : sprintf( __( 'Every %d days', 'wp-easycart' ), $n );
				case 'week':
					/* translators: %d: number of weeks. */
					return 1 === $n ? __( 'Weekly', 'wp-easycart' ) : sprintf( __( 'Every %d weeks', 'wp-easycart' ), $n );
				case 'year':
					/* translators: %d: number of years. */
					return 1 === $n ? __( 'Yearly', 'wp-easycart' ) : sprintf( __( 'Every %d years', 'wp-easycart' ), $n );
			}
			/* translators: %d: number of months. */
			return 1 === $n ? __( 'Monthly', 'wp-easycart' ) : sprintf( __( 'Every %d months', 'wp-easycart' ), $n );
		}

		/**
		 * Import one Stripe product: the product ( its one-time prices ) and a subscription product for each recurring price.
		 *
		 * @param object $p      Stripe product.
		 * @param array  $prices Its active prices ( compact_price() ).
		 * @param array  $job    Job.
		 */
		private function import_product( $p, $prices, &$job ) {
			$id    = (string) $p->id;
			$label = wp_specialchars_decode( isset( $p->name ) ? trim( (string) $p->name ) : '', ENT_QUOTES );
			$made  = $this->easycart_made();
			if ( isset( $made[ $id ] ) ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'created' => false,
						'message' => __( 'Made in Stripe by WP EasyCart for one of your subscription products: it is in your store already.', 'wp-easycart' ),
					)
				);
				return;
			}
			if ( '' === $label ) {
				$this->record(
					$job,
					'product',
					$id,
					'failed',
					array( 'message' => __( 'A product without a name: left out.', 'wp-easycart' ) )
				);
				return;
			}
			/* An archived product's prices are often archived too: its default price stands in. */
			if ( ! $prices && isset( $p->default_price ) && is_object( $p->default_price ) ) {
				$prices = array( self::compact_price( $p->default_price ) );
			}
			$notes = array();
			$store = strtolower( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			$by    = array();
			foreach ( $prices as $price ) {
				if ( isset( $made[ $price['id'] ] ) ) {
					continue;
				}
				$by[ $price['currency'] ][] = $price;
			}
			$currency = '';
			if ( isset( $by[ $store ] ) ) {
				$currency = $store;
			} elseif ( $by ) {
				$default  = ( isset( $p->default_price ) && is_object( $p->default_price ) && isset( $p->default_price->currency ) ) ? strtolower( (string) $p->default_price->currency ) : '';
				$currency = isset( $by[ $default ] ) ? $default : (string) key( $by );
				/* translators: 1: Stripe's currency code, 2: the store's currency code. */
				$notes['currency'] = sprintf( __( 'Its prices are in %1$s and your store sells in %2$s: copied as they are.', 'wp-easycart' ), strtoupper( $currency ), strtoupper( $store ) );
			}
			if ( count( $by ) > 1 ) {
				/* translators: %s: currency codes. */
				$notes['currencies'] = sprintf( __( 'Its prices in %s were left out.', 'wp-easycart' ), implode( ', ', array_map( 'strtoupper', array_diff( array_keys( $by ), array( $currency ) ) ) ) );
			}
			$fixed     = array();
			$custom    = array();
			$recurring = array();
			$left      = array();
			foreach ( '' !== $currency ? $by[ $currency ] : array() as $price ) {
				$kind = self::kind( $price );
				if ( 'fixed' === $kind ) {
					$fixed[] = $price;
				} elseif ( 'custom' === $kind ) {
					$custom[] = $price;
				} elseif ( 'recurring' === $kind ) {
					$recurring[] = $price;
				} elseif ( 'none' !== $kind ) {
					$left[ $kind ][] = self::price_words( $price );
				}
				if ( 'inclusive' === $price['tax'] ) {
					$notes['tax'] = __( 'Stripe says its price includes tax.', 'wp-easycart' );
				}
			}
			$words = array(
				/* translators: %s: price names. */
				'tiered'  => __( 'Tiered prices left out: %s.', 'wp-easycart' ),
				/* translators: %s: price names. */
				'metered' => __( 'Metered prices left out: %s.', 'wp-easycart' ),
				/* translators: %s: price names. */
				'package' => __( 'Prices sold per package left out: %s.', 'wp-easycart' ),
			);
			foreach ( $left as $kind => $names ) {
				$notes[ 'left-' . $kind ] = sprintf( $words[ $kind ], implode( ', ', $names ) );
			}
			if ( ! $fixed && ! $custom && ! $recurring ) {
				$this->record(
					$job,
					'product',
					$id,
					'skipped',
					array(
						'label'   => $label,
						'created' => false,
						'message' => trim( ( $left ? implode( ' ', array_filter( $notes ) ) . ' ' : '' ) . __( 'No price WP EasyCart can sell it at: left out.', 'wp-easycart' ) ),
					)
				);
				return;
			}
			$images = self::images_of( $p );
			$sku    = '';
			foreach ( array( 'sku', 'SKU', 'model_number' ) as $key ) {
				if ( isset( $p->metadata->$key ) && '' !== trim( (string) $p->metadata->$key ) ) {
					$sku = trim( (string) $p->metadata->$key );
					break;
				}
			}
			$suffix = ( ( $fixed || $custom ) && $recurring ) || count( $recurring ) > 1;

			/* The product itself: its one-time prices ( or what the customer chooses to pay ). */
			if ( $fixed || $custom ) {
				$own  = array();
				$data = $this->shared_data( $p, $own );
				$sets = array();
				if ( $fixed ) {
					usort(
						$fixed,
						function ( $a, $b ) use ( $currency ) {
							return self::money( $a['amount'], $currency ) < self::money( $b['amount'], $currency ) ? -1 : ( self::money( $a['amount'], $currency ) > self::money( $b['amount'], $currency ) ? 1 : 0 );
						}
					);
					$base          = self::money( $fixed[0]['amount'], $currency );
					$data['price'] = $base;
					if ( count( $fixed ) > 1 ) {
						$items = array();
						$seen  = array();
						foreach ( $fixed as $price ) {
							$name = self::price_words( $price );
							if ( isset( $seen[ strtolower( $name ) ] ) ) {
								$name .= ' ( ' . number_format_i18n( self::money( $price['amount'], $currency ), 2 ) . ' )';
							}
							$seen[ strtolower( $name ) ] = true;
							$items[]                     = array(
								'key'   => $price['id'],
								'name'  => $name,
								'price' => round( self::money( $price['amount'], $currency ) - $base, 2 ),
							);
						}
						$sets[] = array(
							'name'  => __( 'Price', 'wp-easycart' ),
							'label' => __( 'Price', 'wp-easycart' ),
							'type'  => 'basic-combo',
							'items' => $items,
						);
					}
					if ( $custom ) {
						/* translators: %s: price names. */
						$own['custom'] = sprintf( __( 'Its pay what you want price ( %s ) was left out: add a donation product for it.', 'wp-easycart' ), implode( ', ', array_map( array( __CLASS__, 'price_words' ), $custom ) ) );
					}
				} else {
					$choose        = $custom[0]['custom'];
					$data['price'] = ( '' !== $choose['min'] ) ? self::money( $choose['min'], $currency ) : 0;
					$data['extra'] = array( 'is_donation' => 1 );
					$own['custom'] = ( '' !== $choose['min'] )
						/* translators: %s: an amount. */
						? sprintf( __( 'Customers choose what to pay in Stripe: it is a donation product with its minimum of %s.', 'wp-easycart' ), number_format_i18n( $data['price'], 2 ) )
						: __( 'Customers choose what to pay in Stripe: it is a donation product.', 'wp-easycart' );
					if ( '' !== $choose['max'] ) {
						$own['custom_max'] = __( 'Stripe’s most a customer may pay did not come across.', 'wp-easycart' );
					}
				}
				$data['title']        = $label;
				$data['model_number'] = $sku;
				$this->save_one( $job, $id, $label, $data, $sets, $images, array_merge( $notes, $own ), true );
			}

			/* Each recurring price: a subscription product of its own ( D9, D11 ). */
			foreach ( $recurring as $price ) {
				$own           = array();
				$data          = $this->shared_data( $p, $own );
				$title         = $suffix ? $label . ' – ' . self::price_words( $price ) : $label;
				$data          = array_merge(
					$data,
					array(
						'title' => $title,
						'price' => self::money( $price['amount'], $currency ),
					)
				);
				$data['extra'] = array(
					'is_subscription_item'            => 1,
					'subscription_bill_period'        => self::PERIODS[ $price['interval'] ],
					'subscription_bill_length'        => max( 1, (int) $price['count'] ),
					'subscription_bill_duration'      => 0,
					'trial_period_days'               => min( 730, (int) $price['trial'] ),
					'subscription_shipping_recurring' => ! empty( $data['is_shippable'] ) ? 1 : 0,
				);
				/* translators: %s: how often it bills. */
				$own['subscription'] = sprintf( __( 'A subscription billed %s. Customers subscribed in Stripe keep billing there.', 'wp-easycart' ), strtolower( self::period_words( $price ) ) );
				$this->save_one( $job, $price['id'], $title, $data, array(), $images, array_merge( $notes, $own ), false );
			}
		}

		/**
		 * Save one WP EasyCart product: matched by the map ( and for the product itself its SKU ), skipped or updated as the
		 * merchant chose, then its Price choice and its pictures.
		 *
		 * @param array  $job       Job.
		 * @param string $key       Map source id ( prod_… or price_… ).
		 * @param string $label     Its name.
		 * @param array  $data      Columns for the writer.
		 * @param array  $sets      Variation sets.
		 * @param array  $images    Picture addresses.
		 * @param array  $notes     Notes.
		 * @param bool   $match_sku Match a product with the same SKU.
		 */
		private function save_one( &$job, $key, $label, $data, $sets, $images, $notes, $match_sku ) {
			global $wpdb;
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $key );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				$existing = 0;
			}
			$sku = isset( $data['model_number'] ) ? (string) $data['model_number'] : '';
			if ( ! $existing && $match_sku && '' !== $sku ) {
				$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				if ( $existing && $wpdb->get_var( $wpdb->prepare( "SELECT map_id FROM ec_import_map WHERE entity = 'product' AND target_id = %d AND NOT ( source = %s AND source_site = %s AND source_id = %s ) LIMIT 1", $existing, $this->id(), $job['site'], $key ) ) ) {
					$existing = 0;
				}
				if ( $existing ) {
					$notes['linked'] = __( 'Matched a product your store already has with the same SKU.', 'wp-easycart' );
				}
			}
			if ( $existing && 'update' !== $this->field( $job['settings'], 'existing', 'skip' ) ) {
				$this->record(
					$job,
					'product',
					$key,
					'skipped',
					array(
						'target_id' => $existing,
						'label'     => $label,
						'created'   => false,
						'message'   => isset( $notes['linked'] ) ? $notes['linked'] : '',
					)
				);
				return;
			}
			if ( $existing ) {
				$data['product_id'] = $existing;
			} else {
				$data['manufacturer_id']     = $this->default_manufacturer( $job );
				$data['show_stock_quantity'] = false;
				$data['stock_quantity']      = 0;
				$data['is_taxable']          = true;
			}
			if ( isset( $data['description'] ) && '' === $data['description'] ) {
				unset( $data['description'] );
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
				unset( $data['model_number'] );
				/* translators: %s: SKU. */
				$notes['sku'] = sprintf( __( 'The SKU %s uses characters WP EasyCart’s SKUs don’t, so it was made from the name.', 'wp-easycart' ), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) ) {
				$this->record(
					$job,
					'product',
					$key,
					'failed',
					array(
						'label'   => $label,
						'message' => $product_id->get_error_message(),
					)
				);
				return;
			}
			$product_id = (int) $product_id;
			if ( $sets || $existing ) {
				$saved = wp_easycart_product_writer::save_options( $product_id, $sets );
				if ( is_wp_error( $saved ) ) {
					$notes['variations'] = $saved->get_error_message();
				}
			}
			if ( $images ) {
				$ids    = array();
				$failed = 0;
				foreach ( $images as $url ) {
					$attachment = wp_easycart_product_writer::attachment( $url, $product_id, $label );
					if ( is_wp_error( $attachment ) || ! $attachment ) {
						++$failed;
						continue;
					}
					if ( ! in_array( (int) $attachment, $ids, true ) ) {
						$ids[] = (int) $attachment;
					}
				}
				if ( $ids ) {
					wp_easycart_product_writer::set_images( $product_id, $ids );
				}
				if ( $failed ) {
					/* translators: %d: number of pictures. */
					$notes['images'] = sprintf( _n( '%d picture could not be copied from Stripe.', '%d pictures could not be copied from Stripe.', $failed, 'wp-easycart' ), $failed );
				}
			}
			$this->record(
				$job,
				'product',
				$key,
				$existing ? 'updated' : 'imported',
				array(
					'target_id' => $product_id,
					'label'     => $label,
					'message'   => implode( ' ', array_filter( $notes ) ),
				)
			);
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
		 * The manufacturer for imported products: the store's first one, else one named after the Stripe account or the store.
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
				$detect = $this->detect();
				$name   = ! empty( $detect['counts']['name'] ) ? (string) $detect['counts']['name'] : ( function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : '' );
				$name   = '' !== trim( $name ) ? $name : __( 'My store', 'wp-easycart' );
				$made   = wp_easycart_product_writer::manufacturer( $name );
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
	}

endif;
