<?php
/**
 * WP EasyCart — the one writer for shipping rate rows and places ( 6.0.7, the shipping setup redesign ).
 *
 * Rates and the AI assistant's shipping tools change ec_shippingrate rows and shipping zones ( places ) only through here, so every change
 * is in the settings history with Undo, checkout's cached rows and zone lookups are forgotten, and the live services list reads one
 * catalog ( WP EasyCart PRO's live rate codes ).
 *
 * History kinds: shipping_rates_added ( rows added, undone by removing them while they are there ), shipping_rate_row ( rate:<id> with the
 * fields before and after, or a removed row; zone:<id> for a place made, undone while it has no rates ) and shipping_zone ( zone:<id>
 * with its name and places before and after, a deleted place put back with its id ).
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_shipping_rates' ) ) :

	/**
	 * Shipping rate rows and places.
	 */
	class wp_easycart_shipping_rates {

		/** The store's own tables and their flags. */
		const TABLES = array(
			'method'     => 'is_method_based',
			'price'      => 'is_price_based',
			'weight'     => 'is_weight_based',
			'quantity'   => 'is_quantity_based',
			'percentage' => 'is_percentage_based',
		);

		/** Live carrier flags and the carrier key each names. */
		const LIVE = array(
			'is_usps_based'       => 'usps',
			'is_ups_based'        => 'ups',
			'is_fedex_based'      => 'fedex',
			'is_dhl_based'        => 'dhl',
			'is_canadapost_based' => 'canadapost',
			'is_auspost_based'    => 'auspost',
		);

		/** Fields a row change may set. */
		const FIELDS = array( 'shipping_label', 'shipping_rate', 'trigger_rate', 'free_shipping_at', 'shipping_override_rate', 'shipping_order' );

		/** Register the undo of rows and places. */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_shipping_rate_row', array( __CLASS__, 'undo_row' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_shipping_zone', array( __CLASS__, 'undo_zone' ), 10, 2 );
		}

		/* ---- Reading ---- */

		/**
		 * A table's rows, all places or one.
		 *
		 * @param string   $table A TABLES key, or live.
		 * @param int|null $zone  A zone id ( 0 = everywhere else ), or null for every place.
		 * @return array
		 */
		public static function rows( $table, $zone = null ) {
			global $wpdb;
			if ( 'live' === $table ) {
				$where = '( ' . implode( ' = 1 OR ', array_keys( self::LIVE ) ) . ' = 1 )';
			} elseif ( isset( self::TABLES[ $table ] ) ) {
				$where = self::TABLES[ $table ] . ' = 1';
			} else {
				return array();
			}
			if ( null !== $zone ) {
				$where .= $wpdb->prepare( ' AND zone_id = %d', (int) $zone );
			}
			$order = in_array( $table, array( 'method', 'live' ), true ) ? 'shipping_order ASC, shippingrate_id ASC' : 'trigger_rate ASC, shippingrate_id ASC';
			return (array) $wpdb->get_results( 'SELECT * FROM ec_shippingrate WHERE ' . $where . ' ORDER BY ' . $order ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed columns; the zone is prepared.
		}

		/**
		 * One row.
		 *
		 * @param int $id Row id.
		 * @return array|null
		 */
		public static function row( $id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_shippingrate WHERE shippingrate_id = %d', (int) $id ), ARRAY_A );
			return $row ? $row : null;
		}

		/**
		 * A place: its name and the countries and regions it covers.
		 *
		 * @param int $id Zone id.
		 * @return array|null name, locations ( list of array( country, region ) )
		 */
		public static function zone( $id ) {
			global $wpdb;
			$name = $wpdb->get_var( $wpdb->prepare( 'SELECT zone_name FROM ec_zone WHERE zone_id = %d', (int) $id ) );
			if ( null === $name ) {
				return null;
			}
			$locs = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT iso2_cnt, code_sta FROM ec_zone_to_location WHERE zone_id = %d ORDER BY iso2_cnt ASC, code_sta ASC', (int) $id ) ) as $loc ) {
				$locs[] = array( (string) $loc->iso2_cnt, ( '-1' === (string) $loc->code_sta ) ? '' : (string) $loc->code_sta );
			}
			return array(
				'name'      => (string) $name,
				'locations' => $locs,
			);
		}

		/**
		 * The live services a carrier offers ( WP EasyCart PRO's list ).
		 *
		 * @return array flag => array( label, rates ( code => label ) )
		 */
		public static function live_catalog() {
			static $out = null;
			if ( null !== $out ) {
				return $out;
			}
			$out             = array();
			$live_rate_codes = array();
			$dir             = defined( 'WP_EASYCART_ADMIN_PRO_PLUGIN_DIR' ) ? WP_EASYCART_ADMIN_PRO_PLUGIN_DIR : ( defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/wp-easycart-pro/' : '' );
			if ( '' !== $dir && file_exists( $dir . 'admin/inc/wp_easycart_live_rate_codes.php' ) ) {
				include $dir . 'admin/inc/wp_easycart_live_rate_codes.php';
			}
			foreach ( (array) $live_rate_codes as $carrier ) {
				if ( empty( $carrier['type'] ) || ! isset( self::LIVE[ $carrier['type'] ] ) ) {
					continue;
				}
				$rates = array();
				foreach ( isset( $carrier['rates'] ) ? (array) $carrier['rates'] : array() as $rate ) {
					if ( isset( $rate['code'] ) ) {
						$rates[ (string) $rate['code'] ] = isset( $rate['label'] ) ? (string) $rate['label'] : (string) $rate['code'];
					}
				}
				$out[ (string) $carrier['type'] ] = array(
					'label' => isset( $carrier['label'] ) ? (string) $carrier['label'] : (string) $carrier['type'],
					'rates' => $rates,
				);
			}
			return $out;
		}

		/* ---- Writing ---- */

		/**
		 * Add a row to a table at a place.
		 *
		 * @param string $table  A TABLES key, or a LIVE flag.
		 * @param int    $zone   Zone id ( 0 = everywhere else ).
		 * @param array  $fields shipping_label, shipping_rate, trigger_rate, free_shipping_at, shipping_override_rate, shipping_code.
		 * @param string $label  Its name in Recent changes.
		 * @return int The new row's id.
		 */
		public static function add( $table, $zone, $fields, $label = '' ) {
			global $wpdb;
			$flag = isset( self::TABLES[ $table ] ) ? self::TABLES[ $table ] : ( isset( self::LIVE[ $table ] ) ? $table : '' );
			if ( '' === $flag ) {
				return 0;
			}
			$order = (int) $wpdb->get_var( 'SELECT MAX( shipping_order ) FROM ec_shippingrate' );
			$row   = array_merge(
				array(
					'zone_id'          => (int) $zone,
					$flag              => 1,
					'shipping_rate'    => 0,
					'trigger_rate'     => 0,
					'shipping_label'   => '',
					'free_shipping_at' => 0,
					'shipping_order'   => $order + 1,
				),
				array_intersect_key( (array) $fields, array_flip( array_merge( self::FIELDS, array( 'shipping_code' ) ) ) )
			);
			$wpdb->insert( 'ec_shippingrate', $row );
			$id = (int) $wpdb->insert_id;
			if ( $id && class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'shipping_rates_added',
						'page'     => 'shipping-rates', /* 6.0.7: shown in Settings › Rates' Recent changes whoever made it ( the WP EasyCart API, an AI assistant ) */
						'key'      => 'rates:' . $id,
						'label'    => '' !== $label ? $label : self::row_label( $row ),
						'old'      => '',
						'new'      => (string) $id,
						'old_text' => __( 'none', 'wp-easycart' ),
						/* translators: %s: a price */
						'new_text' => isset( self::LIVE[ $flag ] ) ? __( 'offered', 'wp-easycart' ) : sprintf( __( '%s, added', 'wp-easycart' ), self::row_words( array( 'shipping_rate' => $row['shipping_rate'] ) ) ),
					)
				);
			}
			self::changed();
			return $id;
		}

		/**
		 * Change a row's fields ( only those that differ ).
		 *
		 * @param int    $id    Row id.
		 * @param array  $set   FIELDS key => value ( null for shipping_override_rate = the carrier's price ).
		 * @param string $label Its name in Recent changes.
		 * @return bool Whether something changed.
		 */
		public static function update( $id, $set, $label = '' ) {
			global $wpdb;
			$before = self::row( $id );
			if ( ! $before ) {
				return false;
			}
			$set  = array_intersect_key( (array) $set, array_flip( self::FIELDS ) );
			$diff = array();
			foreach ( $set as $key => $value ) {
				$now = $before[ $key ];
				if ( null === $value ? ( null !== $now && '' !== (string) $now ) : ( null === $now || ! self::same( $now, $value ) ) ) {
					$diff[ $key ] = $value;
				}
			}
			if ( ! $diff ) {
				return false;
			}
			$wpdb->update( 'ec_shippingrate', $diff, array( 'shippingrate_id' => (int) $id ) );
			$after = self::row( $id );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'shipping_rate_row',
						'page'     => 'shipping-rates', /* 6.0.7: shown in Settings › Rates' Recent changes whoever made it ( the WP EasyCart API, an AI assistant ) */
						'key'      => 'rate:' . (int) $id,
						'label'    => '' !== $label ? $label : self::row_label( $before ),
						'old'      => wp_json_encode( array_intersect_key( $before, $diff ) ),
						'new'      => wp_json_encode( array_intersect_key( $after, $diff ) ),
						'old_text' => self::row_words( array_intersect_key( $before, $diff ) ),
						'new_text' => self::row_words( array_intersect_key( $after, $diff ) ),
					)
				);
			}
			self::changed();
			return true;
		}

		/**
		 * Remove a row.
		 *
		 * @param int    $id    Row id.
		 * @param string $label Its name in Recent changes.
		 * @return bool
		 */
		public static function remove( $id, $label = '' ) {
			global $wpdb;
			$before = self::row( $id );
			if ( ! $before ) {
				return false;
			}
			$wpdb->delete( 'ec_shippingrate', array( 'shippingrate_id' => (int) $id ), array( '%d' ) );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'shipping_rate_row',
						'page'     => 'shipping-rates', /* 6.0.7: shown in Settings › Rates' Recent changes whoever made it ( the WP EasyCart API, an AI assistant ) */
						'key'      => 'rate:' . (int) $id,
						'label'    => '' !== $label ? $label : self::row_label( $before ),
						'old'      => wp_json_encode( $before ),
						'new'      => '',
						'old_text' => self::kind_of( $before ) ? self::row_words( array( 'shipping_rate' => $before['shipping_rate'] ) ) : __( 'offered', 'wp-easycart' ),
						'new_text' => __( 'removed', 'wp-easycart' ),
					)
				);
			}
			self::changed();
			return true;
		}

		/**
		 * Make a place.
		 *
		 * @param string $name      Name.
		 * @param array  $locations list of array( country, region ).
		 * @return int Zone id.
		 */
		public static function add_zone( $name, $locations ) {
			global $wpdb;
			$wpdb->insert( 'ec_zone', array( 'zone_name' => (string) $name ), array( '%s' ) );
			$id = (int) $wpdb->insert_id;
			if ( ! $id ) {
				return 0;
			}
			self::write_locations( $id, $locations );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'shipping_rate_row',
						'page'     => 'shipping-rates', /* 6.0.7: shown in Settings › Rates' Recent changes whoever made it ( the WP EasyCart API, an AI assistant ) */
						'key'      => 'zone:' . $id,
						/* translators: %s: a place */
						'label'    => sprintf( __( 'Place %s', 'wp-easycart' ), $name ),
						'old'      => '',
						'new'      => (string) $id,
						'old_text' => __( 'none', 'wp-easycart' ),
						'new_text' => self::locations_words( $locations ),
					)
				);
			}
			self::changed( wp_list_pluck( $locations, 0 ) );
			return $id;
		}

		/**
		 * Rename a place or change what it covers.
		 *
		 * @param int    $id        Zone id.
		 * @param string $name      Name.
		 * @param array  $locations list of array( country, region ).
		 * @return bool Whether something changed.
		 */
		public static function set_zone( $id, $name, $locations ) {
			global $wpdb;
			$before = self::zone( $id );
			if ( ! $before ) {
				return false;
			}
			$after = array(
				'name'      => (string) $name,
				'locations' => self::clean_locations( $locations ),
			);
			if ( $before['name'] === $after['name'] && self::locations_key( $before['locations'] ) === self::locations_key( $after['locations'] ) ) {
				return false;
			}
			$wpdb->update( 'ec_zone', array( 'zone_name' => $after['name'] ), array( 'zone_id' => (int) $id ) );
			self::write_locations( $id, $after['locations'] );
			self::note_zone( $id, $before, $after );
			self::changed( array_merge( wp_list_pluck( $before['locations'], 0 ), wp_list_pluck( $after['locations'], 0 ) ) );
			return true;
		}

		/**
		 * Delete a place and its rates ( each in Recent changes; Undo puts them back ).
		 *
		 * @param int $id Zone id.
		 * @return bool
		 */
		public static function delete_zone( $id ) {
			global $wpdb;
			$before = self::zone( $id );
			if ( ! $before ) {
				return false;
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT shippingrate_id FROM ec_shippingrate WHERE zone_id = %d', (int) $id ) ) as $rate ) {
				self::remove( (int) $rate );
			}
			$wpdb->delete( 'ec_zone_to_location', array( 'zone_id' => (int) $id ), array( '%d' ) );
			$wpdb->delete( 'ec_zone', array( 'zone_id' => (int) $id ), array( '%d' ) );
			self::note_zone( $id, $before, null );
			self::changed( wp_list_pluck( $before['locations'], 0 ) );
			return true;
		}

		/**
		 * Offer a live service at a place, or stop offering it.
		 *
		 * @param string $flag  A LIVE flag.
		 * @param string $code  Service code.
		 * @param int    $zone  Zone id.
		 * @param bool   $on    Offer it.
		 * @return int The row's id ( 0 once removed ).
		 */
		public static function live_service( $flag, $code, $zone, $on ) {
			global $wpdb;
			if ( ! isset( self::LIVE[ $flag ] ) ) {
				return 0;
			}
			$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT shippingrate_id FROM ec_shippingrate WHERE ' . $flag . ' = 1 AND shipping_code = %s AND zone_id = %d', (string) $code, (int) $zone ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- a LIVE flag ( a fixed column name ).
			if ( ! $on ) {
				if ( $id ) {
					self::remove( $id );
				}
				return 0;
			}
			if ( $id ) {
				return $id;
			}
			$catalog = self::live_catalog();
			$label   = isset( $catalog[ $flag ]['rates'][ $code ] ) ? $catalog[ $flag ]['rates'][ $code ] : (string) $code;
			return self::add(
				$flag,
				$zone,
				array(
					'shipping_code'          => (string) $code,
					'shipping_label'         => $label,
					'shipping_override_rate' => null,
				),
				/* translators: %s: a carrier service */
				sprintf( __( 'Live service %s', 'wp-easycart' ), $label )
			);
		}

		/* ---- Helpers ---- */

		/**
		 * Write a place's locations.
		 *
		 * @param int   $id        Zone id.
		 * @param array $locations list of array( country, region ).
		 */
		private static function write_locations( $id, $locations ) {
			global $wpdb;
			$wpdb->delete( 'ec_zone_to_location', array( 'zone_id' => (int) $id ), array( '%d' ) );
			foreach ( self::clean_locations( $locations ) as $loc ) {
				$wpdb->insert(
					'ec_zone_to_location',
					array(
						'zone_id'  => (int) $id,
						'iso2_cnt' => $loc[0],
						'code_sta' => $loc[1],
					),
					array( '%d', '%s', '%s' )
				);
			}
		}

		/**
		 * Locations, cleaned and unique.
		 *
		 * @param array $locations list of array( country, region ) or "CA" / "US-AK" strings.
		 * @return array
		 */
		public static function clean_locations( $locations ) {
			$out = array();
			foreach ( (array) $locations as $loc ) {
				if ( is_string( $loc ) ) {
					$loc = explode( '-', $loc, 2 );
				}
				$loc = array_values( (array) $loc );
				$cc  = strtoupper( preg_replace( '/[^A-Za-z]/', '', isset( $loc[0] ) ? (string) $loc[0] : '' ) );
				$st  = isset( $loc[1] ) ? substr( preg_replace( '/[^A-Za-z0-9 \-]/', '', (string) $loc[1] ), 0, 40 ) : '';
				if ( 2 === strlen( $cc ) ) {
					$out[ $cc . '|' . $st ] = array( $cc, $st );
				}
			}
			return array_values( $out );
		}

		/**
		 * Two stored values the same ( numbers by value: 8 = 8.000 ).
		 *
		 * @param mixed $a Value.
		 * @param mixed $b Value.
		 * @return bool
		 */
		private static function same( $a, $b ) {
			if ( is_numeric( $a ) && is_numeric( $b ) ) {
				return abs( (float) $a - (float) $b ) < 0.0000001;
			}
			return (string) $a === (string) $b;
		}

		/** Locations compared without order. */
		private static function locations_key( $locations ) {
			$keys = array();
			foreach ( $locations as $loc ) {
				$keys[] = $loc[0] . '|' . $loc[1];
			}
			sort( $keys );
			return implode( ',', $keys );
		}

		/** A place's change in the history. */
		private static function note_zone( $id, $before, $after ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) ) {
				return;
			}
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'shipping_zone',
					'page'     => 'shipping-rates', /* 6.0.7: shown in Settings › Rates' Recent changes whoever made it ( the WP EasyCart API, an AI assistant ) */
					'key'      => 'zone:' . (int) $id,
					/* translators: %s: a place */
					'label'    => sprintf( __( 'Place %s', 'wp-easycart' ), $before['name'] ),
					'old'      => wp_json_encode( $before ),
					'new'      => null === $after ? '' : wp_json_encode( $after ),
					'old_text' => $before['name'] . ': ' . self::locations_words( $before['locations'] ),
					'new_text' => null === $after ? __( 'deleted', 'wp-easycart' ) : $after['name'] . ': ' . self::locations_words( $after['locations'] ),
				)
			);
		}

		/** Locations in words ( CA, US-AK ). */
		public static function locations_words( $locations ) {
			$words = array();
			foreach ( self::clean_locations( $locations ) as $loc ) {
				$words[] = '' !== $loc[1] ? $loc[0] . '-' . $loc[1] : $loc[0];
			}
			return implode( ', ', $words );
		}

		/**
		 * Whether a row is one of the store's own tables ( not a live service ).
		 *
		 * @param array $row Row.
		 * @return bool
		 */
		private static function kind_of( $row ) {
			foreach ( self::TABLES as $flag ) {
				if ( ! empty( $row[ $flag ] ) ) {
					return true;
				}
			}
			return false;
		}

		/** A row's name. */
		private static function row_label( $row ) {
			$row = (array) $row;
			if ( '' !== trim( (string) $row['shipping_label'] ) ) {
				return wp_strip_all_tags( (string) $row['shipping_label'] );
			}
			/* translators: %s: where a band starts */
			return sprintf( __( 'The band from %s', 'wp-easycart' ), number_format_i18n( (float) $row['trigger_rate'], 2 ) );
		}

		/** Row fields in words. */
		private static function row_words( $fields ) {
			$words = array();
			foreach ( (array) $fields as $key => $value ) {
				if ( 'shipping_label' === $key ) {
					$words[] = (string) $value;
				} elseif ( 'shipping_override_rate' === $key ) {
					$words[] = ( null === $value || '' === (string) $value ) ? __( 'the carrier’s price', 'wp-easycart' ) : self::money_text( $value );
				} elseif ( 'free_shipping_at' === $key ) {
					/* translators: %s: an order total */
					$words[] = (float) $value > 0 ? sprintf( __( 'free over %s', 'wp-easycart' ), self::money_text( $value ) ) : __( 'never free', 'wp-easycart' );
				} elseif ( 'trigger_rate' === $key ) {
					/* translators: %s: where a band starts */
					$words[] = sprintf( __( 'from %s', 'wp-easycart' ), number_format_i18n( (float) $value, 2 ) );
				} elseif ( 'shipping_rate' === $key ) {
					$words[] = self::money_text( $value );
				}
			}
			return implode( ', ', $words );
		}

		/** Money as text. */
		private static function money_text( $amount ) {
			return class_exists( 'wp_easycart_shipping_test' ) ? wp_easycart_shipping_test::money( (float) $amount ) : number_format_i18n( (float) $amount, 2 );
		}

		/**
		 * Rows or places changed: checkout reads them again ( the cached rows, the zones found for these countries ).
		 *
		 * @param array $countries ISO codes whose zone lookups change.
		 */
		public static function changed( $countries = array() ) {
			global $wpdb;
			wp_cache_delete( 'wpeasycart-shipping-data', 'wpeasycart-shipping' );
			foreach ( array_unique( array_map( 'strval', (array) $countries ) ) as $cc ) {
				wp_cache_delete( 'wpeasycart-zone-ids-' . $cc . '-' );
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ec_state.code_sta FROM ec_state LEFT JOIN ec_country ON ec_country.id_cnt = ec_state.idcnt_sta WHERE ec_country.iso2_cnt = %s', $cc ) ) as $code ) {
					wp_cache_delete( 'wpeasycart-zone-ids-' . $cc . '-' . $code );
				}
			}
			if ( function_exists( 'ecv2_shipping_flush_cache' ) ) {
				ecv2_shipping_flush_cache();
			}
			if ( class_exists( 'wp_easycart_admin_setup_shipping' ) ) {
				wp_easycart_admin_setup_shipping::forget();
			}
		}

		/* ---- Undo ---- */

		/**
		 * Undo a row change, a removed row or a place made, unless it changed since.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_row( $result, $row ) {
			global $wpdb;
			$parts = explode( ':', (string) $row->setting_key );
			$id    = isset( $parts[1] ) ? (int) $parts[1] : 0;
			$old   = json_decode( (string) $row->old_value, true );
			$new   = json_decode( (string) $row->new_value, true );
			$old   = isset( $old['v'] ) ? $old['v'] : '';
			$new   = isset( $new['v'] ) ? $new['v'] : '';
			if ( 'zone' === $parts[0] ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT( shippingrate_id ) FROM ec_shippingrate WHERE zone_id = %d', $id ) ) ) {
					return new WP_Error( 'in_use', __( 'The place has rates now.', 'wp-easycart' ) );
				}
				$zone = self::zone( $id );
				$wpdb->delete( 'ec_zone_to_location', array( 'zone_id' => $id ), array( '%d' ) );
				$wpdb->delete( 'ec_zone', array( 'zone_id' => $id ), array( '%d' ) );
				self::changed( $zone ? wp_list_pluck( $zone['locations'], 0 ) : array() );
				return true;
			}
			$before = json_decode( (string) $old, true );
			if ( ! is_array( $before ) || ! $id ) {
				return new WP_Error( 'unknown', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			$now = self::row( $id );
			if ( '' === (string) $new ) {
				if ( $now ) {
					return new WP_Error( 'changed', __( 'The rate is there again.', 'wp-easycart' ) );
				}
				$wpdb->insert( 'ec_shippingrate', $before );
			} else {
				$after = json_decode( (string) $new, true );
				if ( ! $now || ! is_array( $after ) ) {
					return new WP_Error( 'gone', __( 'The rate was removed since.', 'wp-easycart' ) );
				}
				foreach ( $after as $key => $value ) {
					if ( ! array_key_exists( $key, $now ) || (string) $now[ $key ] !== (string) $value ) {
						return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
					}
				}
				$wpdb->update( 'ec_shippingrate', $before, array( 'shippingrate_id' => $id ) );
			}
			self::changed();
			return true;
		}

		/**
		 * Undo a place's rename, its locations or its deletion, unless it changed since.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_zone( $result, $row ) {
			global $wpdb;
			$parts  = explode( ':', (string) $row->setting_key );
			$id     = isset( $parts[1] ) ? (int) $parts[1] : 0;
			$old    = json_decode( (string) $row->old_value, true );
			$new    = json_decode( (string) $row->new_value, true );
			$before = json_decode( (string) ( isset( $old['v'] ) ? $old['v'] : '' ), true );
			$after  = json_decode( (string) ( isset( $new['v'] ) ? $new['v'] : '' ), true );
			if ( ! is_array( $before ) || ! $id ) {
				return new WP_Error( 'unknown', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			$now = self::zone( $id );
			if ( null === $after || ! is_array( $after ) ) {
				if ( $now ) {
					return new WP_Error( 'changed', __( 'The place is there again.', 'wp-easycart' ) );
				}
				$wpdb->insert(
					'ec_zone',
					array(
						'zone_id'   => $id,
						'zone_name' => (string) $before['name'],
					),
					array( '%d', '%s' )
				);
			} else {
				if ( ! $now || $now['name'] !== $after['name'] || self::locations_key( $now['locations'] ) !== self::locations_key( $after['locations'] ) ) {
					return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
				}
				$wpdb->update( 'ec_zone', array( 'zone_name' => (string) $before['name'] ), array( 'zone_id' => $id ) );
			}
			self::write_locations( $id, (array) $before['locations'] );
			self::changed( array_merge( wp_list_pluck( (array) $before['locations'], 0 ), is_array( $after ) ? wp_list_pluck( (array) $after['locations'], 0 ) : array() ) );
			return true;
		}
	}

	wp_easycart_shipping_rates::init();

endif;
