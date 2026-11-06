<?php
/**
 * WP EasyCart — tax rates written with Undo ( 6.0.7, the Payments and Taxes plan's D14 ).
 *
 * Rates by state and by country ( ec_taxrate rows with tax_by_state / tax_by_country ) and the VAT rate per country ( ec_country
 * vat_rate_cnt, vat_b2b_enabled ), written as Settings › Taxes writes them, each change noted for Recent changes ( kinds tax_rate_row,
 * key taxrate:<id>; tax_vat_country, key vatcountry:<ISO2> ) and undone while nothing changed it since. The AI assistant's
 * update-tax-rates writes through here, and so does the WP EasyCart API. 6.0.7 ( the API's B11 ): the flat rate on every order
 * ( set_flat_rate(): Settings › Taxes' two options and their tax_by_all row kept in step; kind tax_flat_rate, key flatrate ).
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_tax_rates' ) ) :

	/**
	 * Tax rate rows and VAT country rates.
	 */
	class wp_easycart_tax_rates {

		/** Register the undo of rate rows and VAT country rates. */
		public static function init() {
			add_filter( 'wp_easycart_settings_history_undo_tax_rate_row', array( __CLASS__, 'undo_rate' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_tax_vat_country', array( __CLASS__, 'undo_vat_country' ), 10, 2 );
			add_filter( 'wp_easycart_settings_history_undo_tax_flat_rate', array( __CLASS__, 'undo_flat_rate' ), 10, 2 );
		}

		/* ---- Reading ---- */

		/**
		 * The rates by state or by country.
		 *
		 * @param string $kind state | country.
		 * @return array list of id, country, country_name, state ( code ), state_name, rate
		 */
		public static function rows( $kind ) {
			global $wpdb;
			$flag = 'state' === $kind ? 'tax_by_state' : 'tax_by_country';
			$col  = 'state' === $kind ? 'state_rate' : 'country_rate';
			$out  = array();
			foreach ( (array) $wpdb->get_results( "SELECT taxrate_id, country_code, state_code, {$col} AS rate FROM ec_taxrate WHERE {$flag} = 1 ORDER BY country_code ASC, state_code ASC, taxrate_id ASC" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- two literal column names chosen above.
				$country = strtoupper( (string) $row->country_code );
				$state   = 'state' === $kind ? strtoupper( (string) $row->state_code ) : '';
				$out[]   = array(
					'id'           => (int) $row->taxrate_id,
					'country'      => $country,
					'country_name' => self::country_name( $country ),
					'state'        => $state,
					'state_name'   => '' !== $state ? self::state_name( $country, $state ) : '',
					'rate'         => round( (float) $row->rate, 3 ),
				);
			}
			return $out;
		}

		/**
		 * One ec_taxrate row, or null.
		 *
		 * @param int $id Row id.
		 * @return array|null
		 */
		public static function row( $id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_taxrate WHERE taxrate_id = %d', (int) $id ), ARRAY_A );
			return is_array( $row ) ? $row : null;
		}

		/**
		 * The countries with a VAT rate of their own.
		 *
		 * @return array list of country, name, rate, apply_to_business
		 */
		public static function vat_countries() {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT iso2_cnt, vat_rate_cnt, vat_b2b_enabled FROM ec_country WHERE vat_rate_cnt > 0 ORDER BY iso2_cnt ASC' ) as $row ) {
				$cc    = strtoupper( (string) $row->iso2_cnt );
				$out[] = array(
					'country'           => $cc,
					'name'              => self::country_name( $cc ),
					'rate'              => round( (float) $row->vat_rate_cnt, 3 ),
					'apply_to_business' => (bool) (int) $row->vat_b2b_enabled,
				);
			}
			return $out;
		}

		/**
		 * One country's VAT rate and its Apply to business switch, or null for a country the store doesn't know.
		 *
		 * @param string $cc Country code.
		 * @return array|null rate, apply_to_business
		 */
		public static function vat_country( $cc ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT vat_rate_cnt, vat_b2b_enabled FROM ec_country WHERE iso2_cnt = %s', strtoupper( (string) $cc ) ) );
			if ( ! $row ) {
				return null;
			}
			return array(
				'rate'              => round( (float) $row->vat_rate_cnt, 3 ),
				'apply_to_business' => (bool) (int) $row->vat_b2b_enabled,
			);
		}

		/**
		 * A country the store knows, by its code or name.
		 *
		 * @param string $value Code or name.
		 * @return string The code, or ''.
		 */
		public static function find_country( $value ) {
			global $wpdb;
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return '';
			}
			if ( 'UK' === strtoupper( $value ) ) {
				$value = 'GB';
			}
			$code = $wpdb->get_var( $wpdb->prepare( 'SELECT iso2_cnt FROM ec_country WHERE iso2_cnt = %s OR LOWER( name_cnt ) = %s LIMIT 1', strtoupper( $value ), strtolower( $value ) ) );
			return null !== $code ? strtoupper( (string) $code ) : '';
		}

		/**
		 * A state or province the store knows, by its code or name.
		 *
		 * @param string $cc    Country code.
		 * @param string $value Code or name.
		 * @return string The code, or ''.
		 */
		public static function find_state( $cc, $value ) {
			global $wpdb;
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return '';
			}
			$code = $wpdb->get_var( $wpdb->prepare( 'SELECT s.code_sta FROM ec_state s JOIN ec_country c ON c.id_cnt = s.idcnt_sta WHERE c.iso2_cnt = %s AND ( s.code_sta = %s OR LOWER( s.name_sta ) = %s ) LIMIT 1', strtoupper( (string) $cc ), strtoupper( $value ), strtolower( $value ) ) );
			return null !== $code ? strtoupper( (string) $code ) : '';
		}

		/* ---- Writing ---- */

		/**
		 * Add a rate by state or by country.
		 *
		 * @param string $kind  state | country.
		 * @param string $cc    Country code.
		 * @param string $state State code ( state only ).
		 * @param float  $rate  Percent.
		 * @return int The row id, 0 when it could not be added.
		 */
		public static function add( $kind, $cc, $state, $rate ) {
			global $wpdb;
			$rate = self::clean_rate( $rate );
			if ( 'state' === $kind ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_taxrate( tax_by_state, state_code, country_code, state_rate ) VALUES( 1, %s, %s, %f )', strtoupper( (string) $state ), strtoupper( (string) $cc ), $rate ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_taxrate( tax_by_country, country_code, country_rate ) VALUES( 1, %s, %f )', strtoupper( (string) $cc ), $rate ) );
			}
			$id = (int) $wpdb->insert_id;
			if ( ! $id ) {
				return 0;
			}
			self::note_row( $id, null, self::row( $id ) );
			do_action( 'wpeasycart_taxrate_added', $id );
			self::changed();
			return $id;
		}

		/**
		 * Change a rate's percent.
		 *
		 * @param int   $id   Row id.
		 * @param float $rate Percent.
		 * @return bool Whether it changed.
		 */
		public static function update( $id, $rate ) {
			global $wpdb;
			$before = self::row( $id );
			if ( ! $before ) {
				return false;
			}
			$col  = self::rate_column( $before );
			$rate = self::clean_rate( $rate );
			if ( '' === $col || abs( (float) $before[ $col ] - $rate ) < 0.0005 ) {
				return false;
			}
			$wpdb->query( $wpdb->prepare( "UPDATE ec_taxrate SET {$col} = %f WHERE taxrate_id = %d", $rate, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a literal column name from rate_column().
			self::note_row( (int) $id, $before, self::row( $id ) );
			do_action( 'wpeasycart_taxrate_updated', (int) $id );
			self::changed();
			return true;
		}

		/**
		 * Remove a rate.
		 *
		 * @param int $id Row id.
		 * @return bool
		 */
		public static function remove( $id ) {
			global $wpdb;
			$before = self::row( $id );
			if ( ! $before ) {
				return false;
			}
			do_action( 'wpeasycart_taxrate_deleting', (int) $id );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_taxrate WHERE taxrate_id = %d', (int) $id ) );
			self::note_row( (int) $id, $before, null );
			do_action( 'wpeasycart_taxrate_deleted', (int) $id );
			self::changed();
			return true;
		}

		/**
		 * Set a country's VAT rate and its Apply to business switch ( a rate of 0 takes the country out, as the screen's delete does ).
		 *
		 * @param string    $cc       Country code.
		 * @param float     $rate     Percent.
		 * @param bool|null $business Apply to business ( null = as it is; off when the rate goes ).
		 * @return bool Whether it changed.
		 */
		public static function set_vat_country( $cc, $rate, $business = null ) {
			global $wpdb;
			$cc     = strtoupper( (string) $cc );
			$before = self::vat_country( $cc );
			if ( ! $before ) {
				return false;
			}
			$rate     = self::clean_rate( $rate );
			$business = $rate <= 0 ? false : ( null === $business ? $before['apply_to_business'] : (bool) $business );
			if ( abs( $before['rate'] - $rate ) < 0.0005 && $before['apply_to_business'] === $business ) {
				return false;
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_country SET vat_rate_cnt = %f, vat_b2b_enabled = %d WHERE iso2_cnt = %s', $rate, $business ? 1 : 0, $cc ) );
			$after = self::vat_country( $cc );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'tax_vat_country',
						'page'     => 'tax',
						'key'      => 'vatcountry:' . $cc,
						/* translators: 1: VAT or GST, 2: a country */
						'label'    => sprintf( __( '%1$s for %2$s', 'wp-easycart' ), self::vat_name(), self::country_name( $cc ) ),
						'old'      => wp_json_encode( $before ),
						'new'      => wp_json_encode( $after ),
						'old_text' => self::vat_words( $before ),
						'new_text' => self::vat_words( $after ),
					)
				);
			}
			self::changed();
			return true;
		}

		/**
		 * The flat rate on every order ( Settings › Taxes › Flat rate on every order ): its row is the first tax_by_all row.
		 *
		 * @since 6.0.7
		 * @return array on, rate ( percent ), id ( the row, 0 while off ).
		 */
		public static function flat_rate() {
			global $wpdb;
			$row = $wpdb->get_row( 'SELECT taxrate_id, all_rate FROM ec_taxrate WHERE tax_by_all = 1 ORDER BY taxrate_id ASC LIMIT 1' );
			return array(
				'on'   => (bool) $row,
				'rate' => $row ? round( (float) $row->all_rate, 3 ) : 0.0,
				'id'   => $row ? (int) $row->taxrate_id : 0,
			);
		}

		/**
		 * Turn the flat rate on every order on at a rate, change it, or turn it off ( null ), as Settings › Taxes does: its two options
		 * ( ec_option_use_global_tax, ec_global_tax_rate ) and the tax_by_all row kept in step, the taxrate hooks fired, the change
		 * noted for Recent changes ( kind tax_flat_rate ).
		 *
		 * @since 6.0.7
		 * @param float|null $rate Percent, or null to turn it off.
		 * @param bool       $note Note it for Recent changes ( an undo does not ).
		 * @return array|false flat_rate() after, or false when nothing changed.
		 */
		public static function set_flat_rate( $rate, $note = true ) {
			global $wpdb;
			$before = self::flat_rate();
			$on     = null !== $rate;
			$rate   = $on ? self::clean_rate( $rate ) : 0.0;
			if ( $before['on'] === $on && ( ! $on || abs( $before['rate'] - $rate ) < 0.0005 ) ) {
				return false;
			}
			update_option( 'ec_option_use_global_tax', $on ? 1 : 0 );
			if ( $on ) {
				update_option( 'ec_global_tax_rate', (string) $rate );
			}
			if ( ! $on ) {
				do_action( 'wpeasycart_taxrate_deleting', $before['id'] );
				$wpdb->query( 'DELETE FROM ec_taxrate WHERE tax_by_all = 1' );
				do_action( 'wpeasycart_taxrate_deleted', $before['id'] );
			} elseif ( $before['on'] ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_taxrate SET all_rate = %f WHERE tax_by_all = 1', $rate ) );
				do_action( 'wpeasycart_taxrate_updated', $before['id'] );
			} else {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_taxrate( tax_by_all, all_rate ) VALUES( 1, %f )', $rate ) );
				do_action( 'wpeasycart_taxrate_added', (int) $wpdb->insert_id );
			}
			$after = self::flat_rate();
			if ( $note && class_exists( 'wp_easycart_settings_history' ) ) {
				$words = function ( $flat ) {
					return $flat['on'] ? self::pct( $flat['rate'] ) : __( 'off', 'wp-easycart' );
				};
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'tax_flat_rate',
						'page'     => 'tax',
						'key'      => 'flatrate',
						'label'    => __( 'Flat rate on every order', 'wp-easycart' ),
						'old'      => wp_json_encode( array_intersect_key( $before, array_flip( array( 'on', 'rate' ) ) ) ),
						'new'      => wp_json_encode( array_intersect_key( $after, array_flip( array( 'on', 'rate' ) ) ) ),
						'old_text' => $words( $before ),
						'new_text' => $words( $after ),
					)
				);
			}
			self::changed();
			return $after;
		}

		/* ---- Undo ---- */

		/**
		 * Undo the flat rate on every order, unless it changed again since.
		 *
		 * @since 6.0.7
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_flat_rate( $result, $row ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the filter's contract.
			$before = self::stored( $row->old_value );
			$after  = self::stored( $row->new_value );
			if ( ! is_array( $before ) || ! is_array( $after ) ) {
				return new WP_Error( 'unknown', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			$now = self::flat_rate();
			if ( ! empty( $after['on'] ) !== (bool) $now['on'] || ( $now['on'] && abs( $now['rate'] - (float) $after['rate'] ) >= 0.0005 ) ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			self::set_flat_rate( ! empty( $before['on'] ) ? (float) $before['rate'] : null, false );
			return true;
		}

		/**
		 * Undo a rate added, changed or removed, unless it changed again since.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_rate( $result, $row ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the filter's contract.
			global $wpdb;
			$parts  = explode( ':', (string) $row->setting_key );
			$id     = isset( $parts[1] ) ? (int) $parts[1] : 0;
			$before = self::stored( $row->old_value );
			$after  = self::stored( $row->new_value );
			$now    = $id ? self::row( $id ) : null;
			if ( ! $id || ( null === $before && null === $after ) ) {
				return new WP_Error( 'unknown', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			if ( null === $after ) {
				if ( $now ) {
					return new WP_Error( 'changed', __( 'The rate is there again.', 'wp-easycart' ) );
				}
				$wpdb->insert( 'ec_taxrate', $before );
				do_action( 'wpeasycart_taxrate_added', $id );
				self::changed();
				return true;
			}
			if ( ! $now ) {
				return new WP_Error( 'gone', __( 'The rate was removed since.', 'wp-easycart' ) );
			}
			$col = self::rate_column( $now );
			foreach ( array( 'country_code', 'state_code', $col ) as $key ) {
				if ( '' !== $key && ( ! array_key_exists( $key, $after ) || ( 'state_code' === $key || 'country_code' === $key ? (string) $now[ $key ] !== (string) $after[ $key ] : abs( (float) $now[ $key ] - (float) $after[ $key ] ) >= 0.0005 ) ) ) {
					return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
				}
			}
			if ( null === $before ) {
				do_action( 'wpeasycart_taxrate_deleting', $id );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_taxrate WHERE taxrate_id = %d', $id ) );
				do_action( 'wpeasycart_taxrate_deleted', $id );
			} else {
				$wpdb->update( 'ec_taxrate', array( $col => $before[ $col ] ), array( 'taxrate_id' => $id ) );
				do_action( 'wpeasycart_taxrate_updated', $id );
			}
			self::changed();
			return true;
		}

		/**
		 * Undo a country's VAT rate, unless it changed again since.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_vat_country( $result, $row ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the filter's contract.
			global $wpdb;
			$parts  = explode( ':', (string) $row->setting_key );
			$cc     = isset( $parts[1] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', $parts[1] ) ) : '';
			$before = self::stored( $row->old_value );
			$after  = self::stored( $row->new_value );
			$now    = '' !== $cc ? self::vat_country( $cc ) : null;
			if ( ! $now || ! is_array( $before ) || ! is_array( $after ) ) {
				return new WP_Error( 'unknown', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			if ( abs( $now['rate'] - (float) $after['rate'] ) >= 0.0005 || $now['apply_to_business'] !== (bool) $after['apply_to_business'] ) {
				return new WP_Error( 'changed', __( 'It was changed again since.', 'wp-easycart' ) );
			}
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_country SET vat_rate_cnt = %f, vat_b2b_enabled = %d WHERE iso2_cnt = %s', (float) $before['rate'], ! empty( $before['apply_to_business'] ) ? 1 : 0, $cc ) );
			self::changed();
			return true;
		}

		/* ---- Helpers ---- */

		/**
		 * Note a rate row's change for Recent changes.
		 *
		 * @param int        $id     Row id.
		 * @param array|null $before The row before ( null = added ).
		 * @param array|null $after  The row after ( null = removed ).
		 */
		private static function note_row( $id, $before, $after ) {
			if ( ! class_exists( 'wp_easycart_settings_history' ) ) {
				return;
			}
			$row = $after ? $after : $before;
			wp_easycart_settings_history::note(
				array(
					'kind'     => 'tax_rate_row',
					'page'     => 'tax',
					'key'      => 'taxrate:' . (int) $id,
					'label'    => self::row_label( $row ),
					'old'      => $before ? wp_json_encode( $before ) : '',
					'new'      => $after ? wp_json_encode( $after ) : '',
					'old_text' => $before ? self::pct( $before[ self::rate_column( $before ) ] ) : __( 'none', 'wp-easycart' ),
					/* translators: %s: a rate */
					'new_text' => $after ? ( $before ? self::pct( $after[ self::rate_column( $after ) ] ) : sprintf( __( '%s, added', 'wp-easycart' ), self::pct( $after[ self::rate_column( $after ) ] ) ) ) : __( 'removed', 'wp-easycart' ),
				)
			);
		}

		/**
		 * A row in Recent changes: "Tax in Texas", "Tax in France".
		 *
		 * @param array $row ec_taxrate row.
		 * @return string
		 */
		public static function row_label( $row ) {
			$cc = strtoupper( (string) $row['country_code'] );
			if ( ! empty( $row['tax_by_state'] ) ) {
				/* translators: %s: a state or province */
				return sprintf( __( 'Tax in %s', 'wp-easycart' ), self::state_name( $cc, (string) $row['state_code'] ) );
			}
			/* translators: %s: a country */
			return sprintf( __( 'Tax in %s', 'wp-easycart' ), self::country_name( $cc ) );
		}

		/**
		 * The column a row's rate is in: state_rate | country_rate | ''.
		 *
		 * @param array $row ec_taxrate row.
		 * @return string
		 */
		private static function rate_column( $row ) {
			if ( ! empty( $row['tax_by_state'] ) ) {
				return 'state_rate';
			}
			return ! empty( $row['tax_by_country'] ) ? 'country_rate' : '';
		}

		/**
		 * A history value back as an array ( stored as JSON in {v} ), or null.
		 *
		 * @param string $value Stored value.
		 * @return array|null
		 */
		private static function stored( $value ) {
			$outer = json_decode( (string) $value, true );
			$inner = is_array( $outer ) && isset( $outer['v'] ) ? $outer['v'] : '';
			$data  = '' !== (string) $inner ? json_decode( (string) $inner, true ) : null;
			return is_array( $data ) ? $data : null;
		}

		/**
		 * A rate between 0 and 100, three decimals at most.
		 *
		 * @param mixed $rate Rate.
		 * @return float
		 */
		public static function clean_rate( $rate ) {
			return round( max( 0.0, min( 100.0, (float) $rate ) ), 3 );
		}

		/**
		 * A VAT country's rate in words.
		 *
		 * @param array $vat rate, apply_to_business.
		 * @return string
		 */
		private static function vat_words( $vat ) {
			if ( $vat['rate'] <= 0 ) {
				return __( 'none', 'wp-easycart' );
			}
			/* translators: %s: a rate */
			return $vat['apply_to_business'] ? sprintf( __( '%s, businesses too', 'wp-easycart' ), self::pct( $vat['rate'] ) ) : self::pct( $vat['rate'] );
		}

		/** VAT or GST. */
		private static function vat_name() {
			return class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::name() : __( 'VAT', 'wp-easycart' );
		}

		/**
		 * A percentage for people.
		 *
		 * @param float $rate Percent.
		 * @return string
		 */
		private static function pct( $rate ) {
			return class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::pct( (float) $rate ) : rtrim( rtrim( number_format( (float) $rate, 3, '.', '' ), '0' ), '.' ) . '%';
		}

		/**
		 * A country's name.
		 *
		 * @param string $cc Code.
		 * @return string
		 */
		private static function country_name( $cc ) {
			return class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::country_name( $cc ) : $cc;
		}

		/**
		 * A state's name.
		 *
		 * @param string $cc    Country code.
		 * @param string $state State code.
		 * @return string
		 */
		private static function state_name( $cc, $state ) {
			return class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::state_name( $cc, $state ) : $state;
		}

		/** Forget what checkout and the setup pages read: the rate caches, the country list, the Taxes page's own reading. */
		public static function changed() {
			wp_cache_delete( 'wpeasycart-tax-rates' );
			wp_cache_delete( 'wpeasycart-countries' );
			wp_cache_delete( 'wpeasycart-config-vat-included' );
			wp_cache_delete( 'wpeasycart-config-vat-added' );
			if ( class_exists( 'ec_countries' ) && isset( $GLOBALS['ec_countries'] ) ) {
				$GLOBALS['ec_countries'] = new ec_countries();
			}
			if ( class_exists( 'wp_easycart_admin_setup_tax' ) ) {
				wp_easycart_admin_setup_tax::forget();
			}
		}
	}

endif;
