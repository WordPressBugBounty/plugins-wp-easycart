<?php
/**
 * WP EasyCart Admin — Settings › Store details, as a Store setup page ( 6.0.7, Matt: the first settings page people reach read as a text
 * wall; plan and D1–D9 https://claude.ai/artifact/FPUzJ9LNU6TFMybEGxygMU ).
 *
 * Drawn by the setup frame in place of the declared page ( page_slug(): subpage=initial-setup, once the setup wizard is done ): a summary,
 * Worth a look, then cards that show the result of each setting before its controls. Money ( live prices, the currency, three formats for
 * it, every format control under Customize, past orders paid in another currency ), Location and units ( the country, with the country's
 * usual currency, format and units offered when it changes; weight and size with an example; saved weights to convert; the time zone ),
 * Your business ( how it heads a receipt: logo, registered name, address, tax number, the address receipts come from ), Store pages ( one
 * tile each with its health and a fix ), the monthly sales goal and sample products. Exchange rates stay engine rows ( Fine-tune ).
 * Every setting is still the declaration's ( admin/template/settings/initial-setup.php: search, sanitizing, side effects, history labels );
 * this page writes through it ( write_setting(), source setup-store ) and the frame draws it again in place.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_store' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_store extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'initial-setup';

		/** A country change offers that country's usual currency, format and units ( D3 ): user meta, the country it was changed to. */
		const SUGGEST_META = 'wp_easycart_store_suggest';

		/** The settings this page writes with do=set, and the values each takes ( null: the field's own sanitize ). */
		const SET_KEYS = array(
			'ec_option_currency'                     => null,
			'ec_option_currency_symbol_location'     => array( '0', '1' ),
			'ec_option_currency_symbol_space'        => array( '0', '1' ),
			'ec_option_show_currency_code'           => array( '0', '1' ),
			'ec_option_currency_decimal_symbol'      => array( '.', ',' ),
			'ec_option_currency_thousands_seperator' => array( ',', '.', "'", 'space', 'none' ),
			'ec_option_currency_decimal_places'      => array( '0', '1', '2', '3', '4' ),
			'ec_option_currency_negative_location'   => array( '0', '1' ),
			'ec_option_paypal_weight_unit'           => array( 'lbs', 'oz', 'kgs', 'g' ),
			'ec_option_enable_metric_unit_display'   => array( '0', '1' ),
			'ec_option_admin_display_sales_goal'     => array( '0', '1' ),
		);

		public function slug() {
			return 'store';
		}

		public function title() {
			return __( 'Store details', 'wp-easycart' );
		}

		public function stage() {
			return 'first_sale';
		}

		public function order() {
			return 5;
		}

		public function icon() {
			return 'store';
		}

		/** No sidebar entry of its own: the settings list already has Store details. */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE ) && (bool) get_option( 'ec_option_setup_wizard_done' );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function description() {
			return __( 'Who you are, where you sell from, and how your prices look.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		public function crumb() {
			$group = ( class_exists( 'wp_easycart_admin_settings_home' ) && method_exists( 'wp_easycart_admin_settings_home', 'group_of' ) ) ? wp_easycart_admin_settings_home::group_of( self::PAGE ) : array();
			if ( empty( $group['label'] ) ) {
				return null;
			}
			return array(
				'label' => $group['label'],
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) . '#ecst-group-' . $group['slug'],
			);
		}

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=1' ) ) . '">' . esc_html__( 'Run the setup wizard', 'wp-easycart' ) . '</a>';
		}

		public function history_pages() {
			return array( self::PAGE, 'email-setup' );
		}

		/** 6.0.7: the exchange rates moved into the Money card ( print_rates() ), so nothing is left for Fine-tune. */
		public function fine_tune() {
			return array(
				'page'  => self::PAGE,
				'keys'  => array(),
				'empty' => '',
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Countries & Regions', 'wp-easycart' ),
					'url'   => $this->settings_url( 'country' ),
					'desc'  => __( 'The countries you sell to and their regions.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Emails and documents', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-emails' ),
					'desc'  => __( 'Who your emails come from, and your logo on them.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			if ( function_exists( 'wp_enqueue_media' ) ) {
				wp_enqueue_media();
			}
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_store_v2_js', $base . 'js/setup-store-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_store_v2_js',
				'ecsd_store_vars',
				array(
					'i18n' => array(
						'saved'          => __( 'Saved.', 'wp-easycart' ),
						'logo_title'     => __( 'Choose your logo', 'wp-easycart' ),
						'logo_use'       => __( 'Use this logo', 'wp-easycart' ),
						'searching'      => __( 'Searching…', 'wp-easycart' ),
						'no_pages'       => __( 'No published page matches.', 'wp-easycart' ),
						'page_now'       => __( 'In use now', 'wp-easycart' ),
						'page_has'       => __( 'Shows it', 'wp-easycart' ),
						'page_lacks'     => __( 'Doesn’t show it yet', 'wp-easycart' ),
						'page_elementor' => __( 'Elementor page', 'wp-easycart' ),
						'rate_number'    => __( 'Enter a rate above zero, such as 0.92.', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- What the store is set to ---- */

		/** The declaration's helpers ( loaded with the declared page ). */
		private static function declaration() {
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				wp_easycart_admin_settings_registry::page( self::PAGE );
			}
		}

		/** The store's country code, or ''. */
		public static function country() {
			return class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
		}

		/** A country's name, from Countries & Regions. */
		public static function country_name( $code ) {
			global $wpdb;
			$code = strtoupper( (string) $code );
			if ( '' === $code ) {
				return '';
			}
			$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name_cnt FROM ec_country WHERE iso2_cnt = %s LIMIT 1', $code ) );
			return '' !== $name ? $name : $code;
		}

		/**
		 * 6.0.7 ( Matt: a US store had checkout's preselected country on Germany ): checkout's preselected country when it is set,
		 * isn't the store's own country and the store ships to its own country; null otherwise. None ( '0' ) is no mismatch.
		 *
		 * @return array|null now ( the preselected country ), store ( the store's country ).
		 */
		public static function preselect_mismatch() {
			global $wpdb;
			$store = self::country();
			$now   = strtoupper( trim( (string) get_option( 'ec_option_default_country', '0' ) ) );
			if ( ! preg_match( '/^[A-Z]{2}$/', $store ) || ! preg_match( '/^[A-Z]{2}$/', $now ) || $now === $store ) {
				return null;
			}
			$ships = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_country WHERE iso2_cnt = %s AND ship_to_active = 1', $store ) );
			return $ships ? array(
				'now'   => $now,
				'store' => $store,
			) : null;
		}

		/** Every country, code => name. */
		private static function countries() {
			self::declaration();
			$out = function_exists( 'ecv2_store_details_country_options' ) ? ecv2_store_details_country_options() : array();
			unset( $out[''] );
			return $out;
		}

		/** Currency names, code => name. */
		public static function currencies() {
			$names = class_exists( 'wp_easycart_admin_setup_wizard' ) ? wp_easycart_admin_setup_wizard::data( 'currency_names' ) : array();
			$names = array_map( 'strval', (array) $names );
			asort( $names );
			$code = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			if ( '' !== $code && ! isset( $names[ $code ] ) ) {
				$names[ $code ] = $code;
			}
			return $names;
		}

		/** A currency's usual symbol: the presets', else the wizard's table, else its code. */
		public static function currency_symbol( $code ) {
			$code = strtoupper( (string) $code );
			self::declaration();
			$presets = function_exists( 'ecv2_store_details_currency_presets' ) ? ecv2_store_details_currency_presets() : array();
			if ( isset( $presets[ $code ]['symbol'] ) ) {
				return (string) $presets[ $code ]['symbol'];
			}
			$symbols = class_exists( 'wp_easycart_admin_setup_wizard' ) ? wp_easycart_admin_setup_wizard::data( 'currency_symbols' ) : array();
			return isset( $symbols[ $code ] ) ? html_entity_decode( (string) $symbols[ $code ], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $code;
		}

		/** The format the store uses now. */
		public static function format_now() {
			$places = get_option( 'ec_option_currency_decimal_places', '2' );
			return array(
				'code'     => strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) ),
				'symbol'   => html_entity_decode( (string) get_option( 'ec_option_currency', '$' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'before'   => (bool) get_option( 'ec_option_currency_symbol_location', '1' ),
				'space'    => (bool) get_option( 'ec_option_currency_symbol_space', '0' ),
				'dec'      => (string) get_option( 'ec_option_currency_decimal_symbol', '.' ),
				'thou'     => (string) get_option( 'ec_option_currency_thousands_seperator', ',' ),
				'decimals' => ( is_numeric( $places ) && (int) $places >= 0 ) ? (int) $places : 2,
				'neg'      => (bool) get_option( 'ec_option_currency_negative_location', '1' ),
				'show'     => (bool) get_option( 'ec_option_show_currency_code', '0' ),
			);
		}

		/**
		 * An amount written in a format, as ec_currency writes prices ( symbol side, a non-breaking space, the minus sign's place, the code
		 * in front ).
		 */
		public static function write( $amount, $f ) {
			$number = number_format( abs( (float) $amount ), (int) $f['decimals'], '' === (string) $f['dec'] ? '.' : (string) $f['dec'], (string) $f['thou'] );
			$space  = $f['space'] ? "\xC2\xA0" : '';
			$minus  = ( (float) $amount < 0 ) ? '-' : '';
			if ( $f['before'] ) {
				$text = $f['neg'] ? $minus . $f['symbol'] . $space . $number : $f['symbol'] . $space . $minus . $number;
			} else {
				$text = $minus . $number . $space . $f['symbol'];
			}
			return $f['show'] ? $f['code'] . ' ' . $text : $text;
		}

		/** How the store's country usually writes this currency ( the setup wizard's facts ). */
		public static function usual( $code, $country = null ) {
			$country = null === $country ? self::country() : strtoupper( (string) $country );
			$now     = self::format_now();
			$facts   = ( '' !== $country && class_exists( 'wp_easycart_admin_setup_wizard' ) ) ? wp_easycart_admin_setup_wizard::facts( $country, $code ) : null;
			if ( ! $facts ) {
				self::declaration();
				$presets = function_exists( 'ecv2_store_details_currency_presets' ) ? ecv2_store_details_currency_presets() : array();
				$p       = isset( $presets[ $code ] ) ? $presets[ $code ] : array( 'before' => '1', 'space' => '0', 'decimal' => '.', 'thousands' => ',', 'places' => '2' );
				$facts   = array( 'before' => '1' === (string) $p['before'], 'space' => '1' === (string) $p['space'], 'dec' => $p['decimal'], 'thou' => $p['thousands'], 'decimals' => (int) $p['places'] );
			}
			return array(
				'code'     => $code,
				'symbol'   => $now['symbol'],
				'before'   => (bool) $facts['before'],
				'space'    => (bool) $facts['space'],
				'dec'      => (string) $facts['dec'],
				'thou'     => (string) $facts['thou'],
				'decimals' => (int) $facts['decimals'],
				'neg'      => true,
				'show'     => false,
			);
		}

		/**
		 * Three ways to write the store's currency ( D2 ): the usual one in the store's country, the same with the code ( for shoppers
		 * abroad ), and the symbol on the other side. Each: id, format, sample, words, in_use.
		 */
		public static function presets() {
			$now     = self::format_now();
			$usual   = self::usual( $now['code'] );
			$country = self::country_name( self::country() );
			$code    = $usual;
			$code['show'] = true;
			$flip    = $usual;
			$flip['before'] = ! $usual['before'];
			$list = array(
				'usual' => array(
					'format' => $usual,
					/* translators: %s: country name */
					'words'  => '' !== $country ? sprintf( __( 'Usual in %s', 'wp-easycart' ), $country ) : __( 'The usual way', 'wp-easycart' ),
				),
				'code'  => array(
					'format' => $code,
					'words'  => __( 'With the currency code, for shoppers abroad', 'wp-easycart' ),
				),
				'flip'  => array(
					'format' => $flip,
					'words'  => $flip['before'] ? __( 'The symbol before the amount', 'wp-easycart' ) : __( 'The symbol after the amount', 'wp-easycart' ),
				),
			);
			$out = array();
			foreach ( $list as $id => $item ) {
				$f          = $item['format'];
				$f['neg']   = $now['neg'];
				$out[ $id ] = array(
					'id'     => $id,
					'format' => $f,
					'sample' => self::write( 1234.56, $f ),
					'words'  => $item['words'],
					'in_use' => self::same_format( $f, $now ),
				);
			}
			return $out;
		}

		/** Do two formats write prices alike ( symbol, side, space, separators, decimals, code )? */
		private static function same_format( $a, $b ) {
			foreach ( array( 'before', 'space', 'dec', 'thou', 'decimals', 'show' ) as $k ) {
				if ( (string) $a[ $k ] !== (string) $b[ $k ] ) {
					return false;
				}
			}
			return true;
		}

		/** Store pages: key => spec + id, problem ( false when live ), url. */
		public static function pages() {
			$out = array();
			if ( ! class_exists( 'wp_easycart_admin_settings_page_v2' ) ) {
				return $out;
			}
			foreach ( wp_easycart_admin_settings_page_v2::store_pages() as $key => $spec ) {
				$id          = (int) get_option( $key );
				$out[ $key ] = array_merge(
					$spec,
					array(
						'key'     => $key,
						'id'      => $id,
						'problem' => wp_easycart_admin_settings_page_v2::store_page_problem( $key, $id ),
						'url'     => $id > 0 ? (string) get_permalink( $id ) : '',
						'title'   => $id > 0 ? (string) get_the_title( $id ) : '',
					)
				);
			}
			return $out;
		}

		/** Does the store have products of its own ( not sample products )? */
		private static function own_products() {
			global $wpdb;
			return (bool) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_demo_item = 0 LIMIT 1' );
		}

		/** EU, EEA and UK stores: invoices must show the registered name. */
		private static function invoice_rules_country( $country ) {
			$eu = class_exists( 'wp_easycart_withdrawals' ) ? (array) wp_easycart_withdrawals::eu_countries() : array();
			return '' !== $country && ( 'GB' === $country || in_array( $country, $eu, true ) );
		}

		/** What the country change offers: currency, format, units that differ from the store's now ( empty when none ). */
		public static function suggestion() {
			$user = get_current_user_id();
			$cc   = $user ? strtoupper( (string) get_user_meta( $user, self::SUGGEST_META, true ) ) : '';
			if ( '' === $cc || self::country() !== $cc || ! class_exists( 'wp_easycart_admin_setup_wizard' ) ) {
				return array();
			}
			$facts = wp_easycart_admin_setup_wizard::facts( $cc );
			$now   = self::format_now();
			$rows  = array();
			if ( $facts['currency'] !== $now['code'] ) {
				$names            = self::currencies();
				$rows['currency'] = array(
					'label' => __( 'Currency', 'wp-easycart' ),
					'now'   => isset( $names[ $now['code'] ] ) ? $names[ $now['code'] ] . ' ( ' . $now['code'] . ' )' : $now['code'],
					'to'    => ( isset( $names[ $facts['currency'] ] ) ? $names[ $facts['currency'] ] : $facts['currency'] ) . ' ( ' . $facts['currency'] . ' )',
				);
			}
			$usual           = self::usual( $facts['currency'], $cc );
			$usual['symbol'] = isset( $rows['currency'] ) ? self::currency_symbol( $facts['currency'] ) : $now['symbol'];
			$usual['neg']    = $now['neg'];
			if ( isset( $rows['currency'] ) || ! self::same_format( $usual, $now ) ) {
				$rows['format'] = array(
					'label' => __( 'Prices', 'wp-easycart' ),
					'now'   => self::write( 1234.56, $now ),
					'to'    => self::write( 1234.56, $usual ),
				);
			}
			$weight = (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' );
			$metric = (bool) get_option( 'ec_option_enable_metric_unit_display', '0' );
			$metric_now = in_array( $weight, array( 'kgs', 'g' ), true );
			if ( $metric_now !== (bool) $facts['metric'] || $metric !== (bool) $facts['metric'] ) {
				$rows['units'] = array(
					'label' => __( 'Units', 'wp-easycart' ),
					'now'   => self::units_words( $weight, $metric ),
					'to'    => $facts['metric'] ? self::units_words( 'kgs', true ) : self::units_words( 'lbs', false ),
				);
			}
			return $rows ? array(
				'country' => $cc,
				'rows'    => $rows,
			) : array();
		}

		/** "Pounds, inches". */
		private static function units_words( $weight, $metric ) {
			$w = class_exists( 'wp_easycart_packages' ) ? wp_easycart_packages::weight_unit_name( $weight ) : $weight;
			return ucfirst( $w ) . ', ' . ( $metric ? __( 'centimetres', 'wp-easycart' ) : __( 'inches', 'wp-easycart' ) );
		}

		/* ---- Searchable choices ( setup-v2.js turns these selects into a search box ) ---- */

		/** One option of a searchable select: its name, a code beside it, a tile ( a symbol or a code ) and more words to find it by. */
		private function combo_option( $value, $label, $current, $sub, $mark, $words = '' ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $value, (string) $current, false ) . ' data-label="' . esc_attr( $label ) . '" data-sub="' . esc_attr( $sub ) . '" data-mark="' . esc_attr( $mark ) . '"' . ( '' !== $words ? ' data-words="' . esc_attr( $words ) . '"' : '' ) . '>' . esc_html( '' !== $sub ? $label . ' ( ' . $sub . ' )' : $label ) . '</option>';
		}

		/**
		 * The currency, searchable by name, code, symbol or a country that uses it ( Matt ): the one in use, the store country's and the
		 * most used first.
		 *
		 * @param string $current Currency code.
		 */
		private function currency_select( $current ) {
			$names   = self::currencies();
			$of      = class_exists( 'wp_easycart_admin_setup_wizard' ) ? (array) wp_easycart_admin_setup_wizard::data( 'currency_of' ) : array();
			$cnames  = self::countries();
			$country = self::country();
			$words   = array();
			foreach ( $of as $cc => $code ) {
				if ( isset( $cnames[ $cc ] ) ) {
					$words[ strtoupper( (string) $code ) ][] = $cnames[ $cc ];
				}
			}
			$top = array();
			foreach ( array( $current, isset( $of[ $country ] ) ? strtoupper( (string) $of[ $country ] ) : '', 'USD', 'EUR', 'GBP', 'CAD', 'AUD' ) as $code ) {
				if ( '' !== $code && isset( $names[ $code ] ) && ! in_array( $code, $top, true ) ) {
					$top[] = $code;
				}
			}
			echo '<select class="ecsd2-select" id="sd_currency" data-sd-do="currency" aria-labelledby="sd_currency_label" data-ecsu-combo="' . esc_attr__( 'Search by currency, code, symbol or country', 'wp-easycart' ) . '">';
			echo '<optgroup label="' . esc_attr__( 'Suggested', 'wp-easycart' ) . '">';
			foreach ( $top as $code ) {
				$this->combo_option( $code, $names[ $code ], $current, $code, self::currency_symbol( $code ), isset( $words[ $code ] ) ? implode( ' ', $words[ $code ] ) : '' );
			}
			echo '</optgroup><optgroup label="' . esc_attr__( 'All currencies', 'wp-easycart' ) . '">';
			foreach ( $names as $code => $name ) {
				if ( ! in_array( $code, $top, true ) ) {
					$this->combo_option( $code, $name, $current, $code, self::currency_symbol( $code ), isset( $words[ $code ] ) ? implode( ' ', $words[ $code ] ) : '' );
				}
			}
			echo '</optgroup></select>';
		}

		/**
		 * The store's country, searchable by name or code: the one in use and the one WordPress's language names first.
		 *
		 * @param string $current Country code.
		 */
		private function country_select( $current ) {
			$names  = self::countries();
			$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';
			$region = preg_match( '/_([A-Z]{2})/', $locale, $m ) ? $m[1] : '';
			$top    = array();
			foreach ( array( $current, $region ) as $code ) {
				if ( '' !== $code && isset( $names[ $code ] ) && ! in_array( $code, $top, true ) ) {
					$top[] = $code;
				}
			}
			echo '<select class="ecsd2-select" id="sd_country" data-sd-do="country" aria-labelledby="sd_country_label" data-ecsu-combo="' . esc_attr__( 'Search countries', 'wp-easycart' ) . '">';
			if ( '' === $current ) {
				echo '<option value="" selected>' . esc_html__( 'Choose your country', 'wp-easycart' ) . '</option>';
			}
			if ( $top ) {
				echo '<optgroup label="' . esc_attr__( 'Suggested', 'wp-easycart' ) . '">';
				foreach ( $top as $code ) {
					$this->combo_option( $code, $names[ $code ], $current, '', $code );
				}
				echo '</optgroup>';
			}
			echo '<optgroup label="' . esc_attr__( 'All countries', 'wp-easycart' ) . '">';
			foreach ( $names as $code => $name ) {
				if ( ! in_array( $code, $top, true ) ) {
					$this->combo_option( $code, $name, $current, '', $code );
				}
			}
			echo '</optgroup></select>';
		}

		/* ---- Summary and Worth a look ---- */

		public function summary() {
			// 6.0.7: until the setup wizard is finished this page is the wizard ( has_page() ), and its settings are still the
			// defaults it pre-fills: never "Ready".
			if ( ! get_option( 'ec_option_setup_wizard_done' ) && function_exists( 'wp_easycart_admin_setup_wizard' ) ) {
				return array(
					'status'   => 'todo',
					'sentence' => __( 'Start with the setup wizard: it sets where you sell from, your currency, units and tax. Store details then adds your business details, logo, store pages and sales goal.', 'wp-easycart' ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Continue setup', 'wp-easycart' ),
						'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard' ),
					),
				);
			}
			$country = self::country();
			$weight  = (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' );
			$wword   = class_exists( 'wp_easycart_packages' ) ? wp_easycart_packages::weight_unit_name( $weight ) : $weight;
			$sword   = get_option( 'ec_option_enable_metric_unit_display', '0' ) ? __( 'centimetres', 'wp-easycart' ) : __( 'inches', 'wp-easycart' );
			$now     = self::format_now();
			$names   = self::currencies();
			$problem = array();
			foreach ( self::pages() as $page ) {
				if ( $page['problem'] ) {
					$problem[] = $page['label'];
				}
			}
			if ( '' === $country ) {
				return array(
					'status'   => 'todo',
					'sentence' => __( 'Choose the country your store is based in, so EasyCart can suggest your currency, units and taxes.', 'wp-easycart' ),
					'lines'    => array(),
					/* translators: 1: currency name, 2: a price in the store's format */
					'action'   => array( 'label' => __( 'Choose your country', 'wp-easycart' ), 'url' => $this->url() . '#sd_place' ),
				);
			}
			$sentence = sprintf(
				/* translators: 1: country, 2: currency name, 3: a price as the store writes it, 4: weight unit ( pounds ), 5: size unit ( inches ) */
				__( 'Selling from %1$s in %2$s ( %3$s ), weights in %4$s, sizes in %5$s.', 'wp-easycart' ),
				self::country_name( $country ),
				isset( $names[ $now['code'] ] ) ? $names[ $now['code'] ] : $now['code'],
				self::write( 1234.56, $now ),
				$wword,
				$sword
			);
			if ( $problem ) {
				return array(
					'status'   => 'attention',
					'sentence' => $sentence,
					/* translators: %s: the pages, such as Cart and checkout page */
					'lines'    => array( sprintf( _n( 'Your %s needs attention.', 'These store pages need attention: %s.', count( $problem ), 'wp-easycart' ), $this->join( $problem ) ) ),
					'action'   => array( 'label' => __( 'Fix store pages', 'wp-easycart' ), 'url' => $this->url() . '#sd_pages' ),
				);
			}
			return array(
				'status'   => 'ready',
				'sentence' => $sentence,
				'lines'    => array( __( 'Your store, cart and account pages are working.', 'wp-easycart' ) ),
				'action'   => array(),
			);
		}

		public function worth() {
			$out = array();
			/* 6.0.7 ( case study L13, L36 ): a US café on UTC opened for orders at 9pm its own time. */
			$clock = class_exists( 'wp_easycart_store_clock' ) ? wp_easycart_store_clock::problem() : null;
			if ( $clock ) {
				$out[] = array(
					'id'        => 'store-clock',
					'signature' => $clock['code'] . ':' . $clock['zone'],
					'tone'      => 'warn',
					/* translators: %s: the clock now, such as UTC */
					'title'     => sprintf( __( 'The store’s clock is %s', 'wp-easycart' ), $clock['now'] ),
					'text'      => $clock['text'],
					/* translators: %s: time zone, such as Los Angeles ( UTC−8 ) */
					'fix_label' => '' !== $clock['zone'] ? sprintf( __( 'Use %s time', 'wp-easycart' ), preg_replace( '/\s*\(.*$/', '', wp_easycart_store_clock::label( $clock['zone'] ) ) ) : __( 'Choose the time zone', 'wp-easycart' ),
					'fix_url'   => add_query_arg( 'highlight', 'timezone_string', $this->url() ),
				);
			}
			$mis = self::preselect_mismatch();
			if ( $mis ) {
				$out[] = array(
					'id'        => 'store-preselect',
					'signature' => $mis['now'] . '>' . $mis['store'],
					'tone'      => 'warn',
					/* translators: 1: the country checkout starts on, 2: the store's country */
					'title'     => sprintf( __( 'Checkout starts on %1$s, not %2$s', 'wp-easycart' ), self::country_name( $mis['now'] ), self::country_name( $mis['store'] ) ),
					/* translators: %s: the store's country */
					'text'      => sprintf( __( 'Most of your shoppers are likely in %s, your store’s country. Preselect it, unless most of them live elsewhere.', 'wp-easycart' ), self::country_name( $mis['store'] ) ),
					'fix_label' => __( 'Review', 'wp-easycart' ),
					'fix_url'   => '#sd_preselect',
				);
			}
			$words = array(
				'none'         => __( 'no page chosen', 'wp-easycart' ),
				'missing'      => __( 'the page is gone', 'wp-easycart' ),
				'unpublished'  => __( 'not published', 'wp-easycart' ),
				'no_shortcode' => __( 'missing its shortcode', 'wp-easycart' ),
			);
			foreach ( self::pages() as $key => $page ) {
				if ( ! $page['problem'] ) {
					continue;
				}
				$status = $page['problem']['status'];
				$out[]  = array(
					'id'        => 'store-page-' . $key,
					'signature' => $status . ':' . $page['id'],
					'tone'      => 'bad',
					/* translators: 1: page, such as Cart and checkout page, 2: what is wrong, such as not published */
					'title'     => sprintf( __( '%1$s: %2$s', 'wp-easycart' ), $page['label'], isset( $words[ $status ] ) ? $words[ $status ] : $status ),
					'text'      => $page['problem']['text'],
					'fix_label' => __( 'Fix it', 'wp-easycart' ),
					'fix_url'   => '#sd_page_' . $key,
				);
			}
			$pending = ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'pending_conversion' ) ) ? wp_easycart_packages::pending_conversion() : null;
			if ( $pending ) {
				$out[] = array(
					'id'        => 'store-weights',
					'signature' => $pending['from'] . '>' . $pending['to'],
					'tone'      => 'warn',
					/* translators: 1: old unit ( kilograms ), 2: new unit ( pounds ) */
					'title'     => sprintf( __( 'Saved weights are still in %1$s, not %2$s', 'wp-easycart' ), wp_easycart_packages::weight_unit_name( $pending['from'] ), wp_easycart_packages::weight_unit_name( $pending['to'] ) ),
					'text'      => __( 'Convert them, or say they were already entered in the new unit.', 'wp-easycart' ),
					'fix_label' => __( 'Review', 'wp-easycart' ),
					'fix_url'   => '#sd_weights',
				);
			}
			$country = self::country();
			if ( self::invoice_rules_country( $country ) && '' === trim( (string) get_option( 'ec_option_business_name', '' ) ) ) {
				$out[] = array(
					'id'        => 'store-business-name',
					'signature' => $country,
					'tone'      => 'warn',
					/* translators: %s: country */
					'title'     => sprintf( __( 'Invoices in %s must show your registered business name', 'wp-easycart' ), self::country_name( $country ) ),
					'text'      => __( 'Add it once and every receipt and invoice prints it.', 'wp-easycart' ),
					'fix_label' => __( 'Add it', 'wp-easycart' ),
					'fix_url'   => '#sd_biz',
				);
			}
			$others = class_exists( 'wp_easycart_order_currency' ) ? (array) wp_easycart_order_currency::other_currencies() : array();
			if ( $others ) {
				$out[] = array(
					'id'        => 'store-order-currency',
					'signature' => implode( ',', array_keys( $others ) ) . ':' . array_sum( $others ),
					'tone'      => 'info',
					/* translators: %s: currency codes */
					'title'     => sprintf( __( 'Some past orders show %s', 'wp-easycart' ), implode( ', ', array_keys( $others ) ) ),
					'text'      => __( 'Orders keep the currency they were placed in. If they were really paid in your store’s currency, show them in it.', 'wp-easycart' ),
					'fix_label' => __( 'Review', 'wp-easycart' ),
					'fix_url'   => '#sd_order_currency',
				);
			}
			if ( get_option( 'ec_option_demo_data_installed' ) ) {
				$out[] = array(
					'id'        => 'store-demo-data',
					'signature' => 'installed',
					'tone'      => 'info',
					'title'     => __( 'Sample products are in your store', 'wp-easycart' ),
					'text'      => __( 'Remove them before you open the store.', 'wp-easycart' ),
					'fix_label' => __( 'Review', 'wp-easycart' ),
					'fix_url'   => '#sd_demo',
				);
			}
			return $out;
		}

		/* ---- The page ---- */

		/** A card's heading: icon, title, one line. */
		private function card_head( $id, $icon, $title, $line, $actions = '' ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $actions . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; $actions is escaped by the caller.
		}

		/** A row of buttons for one setting ( segmented ). */
		private function seg( $key, $options, $current, $label ) {
			echo '<div class="ecsd2-seg" role="group" aria-label="' . esc_attr( $label ) . '" data-sd-key="' . esc_attr( $key ) . '">';
			$i = 0;
			foreach ( $options as $value => $text ) {
				$on = (string) $value === (string) $current;
				++$i;
				echo '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-sd-do="set" data-sd-set="' . esc_attr( $key ) . '" data-sd-value="' . esc_attr( (string) $value ) . '" id="sd_' . esc_attr( $key . '_' . $i ) . '">' . esc_html( $text ) . '</button>';
			}
			echo '</div>';
		}

		public function render_page() {
			self::declaration();
			echo '<div class="ecsd2">';
			echo '<div class="ecsd2-grid">';
			$this->print_money();
			echo '<div class="ecsd2-col">';
			$this->print_place();
			$this->print_business();
			echo '</div></div>';
			$this->print_pages();
			echo '<div class="ecsd2-grid ecsd2-grid-small">';
			$this->print_goal();
			$this->print_samples();
			echo '</div>';
			$this->print_confirm();
			echo '</div>';
		}

		private function print_money() {
			$now     = self::format_now();
			$presets = self::presets();
			$custom  = true;
			foreach ( $presets as $p ) {
				if ( $p['in_use'] ) {
					$custom = false;
				}
			}
			?>
			<section class="ecsd2-card" id="sd_money" aria-labelledby="sd_money_title">
				<?php $this->card_head( 'sd_money', 'coins', __( 'Money', 'wp-easycart' ), __( 'The currency you sell in and how prices are written', 'wp-easycart' ) ); ?>
				<div class="ecsd2-field" data-sd-key="ec_option_base_currency"><span class="ecsd2-label" id="sd_currency_label"><?php esc_html_e( 'Currency', 'wp-easycart' ); ?></span>
					<?php $this->currency_select( $now['code'] ); ?>
					<span class="ecsd2-help"><?php esc_html_e( 'The currency your prices are in. Changing it doesn’t convert the prices you entered.', 'wp-easycart' ); ?></span>
				</div>
				<div class="ecsd2-field">
					<span class="ecsd2-label"><?php esc_html_e( 'Your prices look like this', 'wp-easycart' ); ?></span>
					<?php /* translators: 1: a product price, 2: a cart total, 3: a refund */ ?>
					<div class="ecsd2-prices" role="img" aria-label="<?php echo esc_attr( sprintf( __( 'A product at %1$s, a cart total of %2$s, a refund of %3$s', 'wp-easycart' ), self::write( 19.99, $now ), self::write( 1234.56, $now ), self::write( -5, $now ) ) ); ?>">
						<div><span><?php esc_html_e( 'On a product', 'wp-easycart' ); ?></span><b><?php echo esc_html( self::write( 19.99, $now ) ); ?></b></div>
						<div><span><?php esc_html_e( 'Cart total', 'wp-easycart' ); ?></span><b><?php echo esc_html( self::write( 1234.56, $now ) ); ?></b></div>
						<div><span><?php esc_html_e( 'A refund', 'wp-easycart' ); ?></span><b class="is-neg"><?php echo esc_html( self::write( -5, $now ) ); ?></b></div>
					</div>
				</div>
				<fieldset class="ecsd2-format">
					<legend class="ecsd2-label" id="sd_format_legend"><?php esc_html_e( 'Choose a price format', 'wp-easycart' ); ?></legend>
					<p class="ecsd2-help"><?php esc_html_e( 'Pick one. Every shopper sees your prices in the format you choose, and you can change it any time.', 'wp-easycart' ); ?></p>
					<div class="ecsd2-presets" role="radiogroup" aria-labelledby="sd_format_legend">
						<?php foreach ( $presets as $p ) : ?>
							<button type="button" role="radio" class="ecsd2-preset<?php echo $p['in_use'] ? ' is-on' : ''; ?>" aria-checked="<?php echo $p['in_use'] ? 'true' : 'false'; ?>" tabindex="<?php echo $p['in_use'] ? '0' : '-1'; ?>" data-sd-do="format" data-sd-value="<?php echo esc_attr( $p['id'] ); ?>" id="sd_format_<?php echo esc_attr( $p['id'] ); ?>">
								<span class="ecsd2-radio" aria-hidden="true"></span><span class="ecsd2-preset-body"><b><?php echo esc_html( $p['sample'] ); ?></b><span><?php echo esc_html( $p['words'] ); ?></span></span>
								<?php if ( $p['in_use'] ) : ?><em class="ecsd2-preset-on"><?php esc_html_e( 'Selected', 'wp-easycart' ); ?></em><?php endif; ?>
							</button>
						<?php endforeach; ?>
						<button type="button" role="radio" class="ecsd2-preset is-custom<?php echo $custom ? ' is-on' : ''; ?>" aria-checked="<?php echo $custom ? 'true' : 'false'; ?>" tabindex="<?php echo $custom ? '0' : '-1'; ?>" id="sd_custom_toggle" aria-controls="sd_custom">
							<span class="ecsd2-radio" aria-hidden="true"></span><span class="ecsd2-preset-body"><b><?php echo $custom ? esc_html( self::write( 1234.56, $now ) ) : esc_html__( 'Your own format', 'wp-easycart' ); ?></b><span><?php esc_html_e( 'Set the symbol, separators, decimals and minus sign yourself', 'wp-easycart' ); ?></span></span>
							<?php if ( $custom ) : ?><em class="ecsd2-preset-on"><?php esc_html_e( 'Selected', 'wp-easycart' ); ?></em><?php endif; ?>
						</button>
					</div>
				</fieldset>
				<div class="ecsd2-custom" id="sd_custom" hidden>
					<p class="ecsd2-help"><?php esc_html_e( 'Each change saves at once and shows in the prices above.', 'wp-easycart' ); ?></p>
					<label class="ecsd2-field" data-sd-key="ec_option_currency"><span class="ecsd2-label"><?php esc_html_e( 'Symbol', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input" id="sd_symbol" maxlength="10" value="<?php echo esc_attr( $now['symbol'] ); ?>" data-sd-text="ec_option_currency" /></label>
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'The symbol goes', 'wp-easycart' ); ?></span><?php $this->seg( 'ec_option_currency_symbol_location', array( '1' => __( 'Before', 'wp-easycart' ), '0' => __( 'After', 'wp-easycart' ) ), $now['before'] ? '1' : '0', __( 'The symbol goes', 'wp-easycart' ) ); ?></div>
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Decimal mark', 'wp-easycart' ); ?></span><?php $this->seg( 'ec_option_currency_decimal_symbol', array( '.' => '1.99', ',' => '1,99' ), $now['dec'], __( 'Decimal mark', 'wp-easycart' ) ); ?></div>
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Thousands', 'wp-easycart' ); ?></span><?php $this->seg( 'ec_option_currency_thousands_seperator', array( ',' => '1,000', '.' => '1.000', "'" => "1'000", 'space' => '1 000', 'none' => '1000' ), "\xC2\xA0" === $now['thou'] ? 'space' : ( '' === $now['thou'] ? 'none' : $now['thou'] ), __( 'Thousands', 'wp-easycart' ) ); ?></div>
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Decimal places', 'wp-easycart' ); ?></span><?php $this->seg( 'ec_option_currency_decimal_places', array( '0' => '0', '1' => '1', '2' => '2', '3' => '3', '4' => '4' ), (string) $now['decimals'], __( 'Decimal places', 'wp-easycart' ) ); ?></div>
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'A minus price', 'wp-easycart' ); ?></span>
						<?php
						$neg_on  = $now;
						$neg_off = $now;
						$neg_on['neg']  = true;
						$neg_off['neg'] = false;
						$neg_on['show'] = false;
						$neg_off['show'] = false;
						$this->seg( 'ec_option_currency_negative_location', array( '1' => self::write( -5, $neg_on ), '0' => self::write( -5, $neg_off ) ), $now['neg'] ? '1' : '0', __( 'A minus price', 'wp-easycart' ) );
						?>
					</div>
					<label class="ecsd2-check" data-sd-key="ec_option_currency_symbol_space"><input type="checkbox" data-sd-do="set" data-sd-set="ec_option_currency_symbol_space" id="sd_space"<?php checked( $now['space'] ); ?> /><span><?php esc_html_e( 'A space between the symbol and the amount', 'wp-easycart' ); ?></span></label>
					<label class="ecsd2-check" data-sd-key="ec_option_show_currency_code"><input type="checkbox" data-sd-do="set" data-sd-set="ec_option_show_currency_code" id="sd_show_code"<?php checked( $now['show'] ); ?> />
						<?php /* translators: %s: currency code */ ?>
						<span><?php echo esc_html( sprintf( __( 'Show the currency code with prices ( %s )', 'wp-easycart' ), $now['code'] ) ); ?></span></label>
				</div>
				<?php $this->print_order_currency(); ?>
				<?php $this->print_rates( $now ); ?>
			</section>
			<?php
		}

		/**
		 * The saved exchange rates, code => rate as saved ( "EUR=0.73,GBP=.6" ).
		 *
		 * @since 6.0.7
		 * @return array
		 */
		public static function rates() {
			$out = array();
			foreach ( preg_split( '/[\s,]+/', trim( (string) get_option( 'ec_option_exchange_rates', '' ) ) ) as $entry ) {
				$parts = explode( '=', (string) $entry );
				if ( 2 === count( $parts ) && preg_match( '/^[A-Za-z]{3}$/', trim( $parts[0] ) ) && is_numeric( trim( $parts[1] ) ) ) {
					$out[ strtoupper( trim( $parts[0] ) ) ] = trim( $parts[1] );
				}
			}
			return $out;
		}

		/** Whether the currency switcher widget is in a widget area. */
		private static function switcher_on() {
			return function_exists( 'is_active_widget' ) && (bool) is_active_widget( false, false, 'ec_currencywidget', true );
		}

		/**
		 * A rate row's currency, searchable: every currency but the store's own.
		 *
		 * @param string $code  Currency code ( '' for a new row ).
		 * @param int    $index Row number.
		 */
		private function rate_currency_select( $code, $index ) {
			$names = self::currencies();
			$base  = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			unset( $names[ $base ] );
			if ( '' !== $code && ! isset( $names[ $code ] ) ) {
				$names[ $code ] = $code;
			}
			$top = array();
			foreach ( array( $code, 'EUR', 'GBP', 'CAD', 'AUD', 'USD', 'JPY' ) as $c ) {
				if ( '' !== $c && isset( $names[ $c ] ) && ! in_array( $c, $top, true ) ) {
					$top[] = $c;
				}
			}
			/* translators: %d: row number in the exchange rates list */
			echo '<select class="ecsd2-select ecsd2-rate-code" id="sd_rate_code_' . (int) $index . '" aria-label="' . esc_attr( sprintf( __( 'Currency %d', 'wp-easycart' ), $index + 1 ) ) . '" data-ecsu-combo="' . esc_attr__( 'Search by currency or code', 'wp-easycart' ) . '">';
			if ( '' === $code ) {
				echo '<option value="" selected data-label="' . esc_attr__( 'Choose a currency', 'wp-easycart' ) . '" data-sub="" data-mark="">' . esc_html__( 'Choose a currency', 'wp-easycart' ) . '</option>';
			}
			echo '<optgroup label="' . esc_attr__( 'Suggested', 'wp-easycart' ) . '">';
			foreach ( $top as $c ) {
				$this->combo_option( $c, $names[ $c ], $code, $c, self::currency_symbol( $c ) );
			}
			echo '</optgroup><optgroup label="' . esc_attr__( 'All currencies', 'wp-easycart' ) . '">';
			foreach ( $names as $c => $name ) {
				if ( ! in_array( $c, $top, true ) ) {
					$this->combo_option( $c, $name, $code, $c, self::currency_symbol( $c ) );
				}
			}
			echo '</optgroup></select>';
		}

		/**
		 * 6.0.7 ( Matt: the exchange rates box was the engine's plain pairs list in Fine-tune ): prices in other currencies, in the
		 * Money card. Each row is a searchable currency, "1 USD = [rate] EUR" and what a 19.99 product shows as; every change saves the
		 * whole list ( do=rates, the declaration's own sanitize ), and the page is drawn again.
		 *
		 * @param array $now format_now().
		 */
		private function print_rates( $now ) {
			$rates  = self::rates();
			$base   = $now['code'];
			$sample = 19.99;
			$on     = self::switcher_on();
			?>
			<div class="ecsd2-rates" id="sd_rates" data-sd-key="ec_option_exchange_rates">
				<div class="ecsd2-rates-head">
					<div>
						<b id="sd_rates_title"><?php esc_html_e( 'Prices in other currencies', 'wp-easycart' ); ?></b>
						<p><?php echo esc_html( $rates ? __( 'Shoppers who pick one of these with the currency switcher see your prices converted at your rate. They still pay in your currency.', 'wp-easycart' ) : __( 'Off: shoppers see every price in your currency. Add a currency to let them see prices converted with the currency switcher.', 'wp-easycart' ) ); ?></p>
					</div>
					<?php if ( $rates ) : ?>
						<span class="ecsu-chip<?php echo $on ? ' is-ready' : ' is-attention'; ?>"><?php echo esc_html( $on ? __( 'Switcher on your site', 'wp-easycart' ) : __( 'Switcher not on your site', 'wp-easycart' ) ); ?></span>
					<?php endif; ?>
				</div>
				<div class="ecsd2-rate-cols" aria-hidden="true"<?php echo $rates ? '' : ' hidden'; ?>>
					<span><?php esc_html_e( 'Currency', 'wp-easycart' ); ?></span>
					<span><?php esc_html_e( 'Rate', 'wp-easycart' ); ?></span>
					<?php /* translators: %s: a price in the store's currency, such as $19.99 */ ?>
					<span><?php echo esc_html( sprintf( __( 'A %s product shows as', 'wp-easycart' ), self::write( $sample, $now ) ) ); ?></span>
				</div>
				<ol class="ecsd2-rate-list" id="sd_rate_list" aria-labelledby="sd_rates_title">
					<?php
					$i = 0;
					foreach ( $rates as $code => $rate ) {
						$this->print_rate_row( $i, $code, $rate, $base, $sample, $now );
						++$i;
					}
					?>
				</ol>
				<template id="sd_rate_new"><?php $this->print_rate_row( $i, '', '', $base, $sample, $now ); ?></template>
				<p class="ecsd2-rate-error" id="sd_rate_error" role="alert" hidden></p>
				<div class="ecsd2-rates-foot">
					<button type="button" class="ecv2-btn ecv2-btn-sm" id="sd_rate_add"><?php esc_html_e( '+ Add a currency', 'wp-easycart' ); ?></button>
					<?php if ( $rates && ! $on ) : ?>
						<span class="ecsd2-help"><?php esc_html_e( 'Add the “WP EasyCart Currency Conversion” widget so shoppers can pick a currency.', 'wp-easycart' ); ?> <a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'widgets.php' ) ); ?>"><?php esc_html_e( 'Widgets', 'wp-easycart' ); ?></a></span>
					<?php elseif ( $rates ) : ?>
						<span class="ecsd2-help"><?php esc_html_e( 'Rates don’t update by themselves: check them now and then.', 'wp-easycart' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}

		/**
		 * One exchange rate row.
		 *
		 * @param int    $index  Row number.
		 * @param string $code   Currency code ( '' for a new row ).
		 * @param string $rate   Rate as saved.
		 * @param string $base   The store's currency code.
		 * @param float  $sample The example price.
		 * @param array  $now    format_now(): the example price in the store's own money, for the line's label.
		 */
		private function print_rate_row( $index, $code, $rate, $base, $sample, $now ) {
			$fmt = null;
			if ( '' !== $code ) {
				$fmt           = self::usual( $code );
				$fmt['symbol'] = self::currency_symbol( $code );
			}
			$shown = ( $fmt && is_numeric( $rate ) && (float) $rate > 0 ) ? self::write( $sample * (float) $rate, $fmt ) : '';
			$data  = $fmt ? wp_json_encode(
				array(
					'symbol'   => $fmt['symbol'],
					'before'   => $fmt['before'],
					'space'    => $fmt['space'],
					'dec'      => $fmt['dec'],
					'thou'     => $fmt['thou'],
					'decimals' => $fmt['decimals'],
				)
			) : '';
			?>
			<li class="ecsd2-rate" data-code="<?php echo esc_attr( $code ); ?>" data-fmt="<?php echo esc_attr( (string) $data ); ?>" data-sample="<?php echo esc_attr( (string) $sample ); ?>">
				<span class="ecsd2-rate-cur"><?php $this->rate_currency_select( $code, $index ); ?></span>
				<span class="ecsd2-rate-val">
					<?php /* translators: %s: the store's currency code */ ?>
					<span class="ecsd2-rate-one" aria-hidden="true"><?php echo esc_html( sprintf( __( '1 %s =', 'wp-easycart' ), $base ) ); ?></span>
					<?php /* translators: 1: the other currency, such as EUR, 2: the store's currency code */ ?>
					<input type="text" inputmode="decimal" class="ecsd2-input ecsd2-rate-in" value="<?php echo esc_attr( $rate ); ?>" placeholder="0.92" autocomplete="off" aria-label="<?php echo esc_attr( sprintf( __( 'How much %1$s one %2$s buys', 'wp-easycart' ), '' !== $code ? $code : __( 'of this currency', 'wp-easycart' ), $base ) ); ?>" />
					<span class="ecsd2-rate-to" aria-hidden="true"><?php echo esc_html( $code ); ?></span>
				</span>
				<?php /* translators: %s: a price in the store's currency, such as $19.99 ( shown beside each rate where the column headings don't show ) */ ?>
				<span class="ecsd2-rate-shown"><span class="ecsd2-rate-shown-k"><?php echo esc_html( sprintf( __( 'A %s product shows as', 'wp-easycart' ), self::write( $sample, $now ) ) ); ?></span> <b class="ecsd2-rate-shown-v" aria-live="polite"><?php echo esc_html( $shown ); ?></b></span>
				<?php /* translators: %s: currency code */ ?>
				<button type="button" class="ecsd2-rate-remove" aria-label="<?php echo esc_attr( '' !== $code ? sprintf( __( 'Remove %s', 'wp-easycart' ), $code ) : __( 'Remove this currency', 'wp-easycart' ) ); ?>">&times;</button>
			</li>
			<?php
		}

		/** Past orders recorded in another currency ( 6.0.5 order currency ): offer to show them in the store's. */
		private function print_order_currency() {
			$others = class_exists( 'wp_easycart_order_currency' ) ? (array) wp_easycart_order_currency::other_currencies() : array();
			if ( ! $others ) {
				return;
			}
			$store = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
			$parts = array();
			foreach ( $others as $code => $orders ) {
				/* translators: 1: number of orders, 2: currency code */
				$parts[] = sprintf( _n( '%1$s order in %2$s', '%1$s orders in %2$s', $orders, 'wp-easycart' ), number_format_i18n( $orders ), $code );
			}
			?>
			<div class="ecsd2-notice" id="sd_order_currency">
				<div><b><?php esc_html_e( 'Past orders in another currency', 'wp-easycart' ); ?></b>
					<?php /* translators: 1: "12 orders in USD", 2: the store's currency code */ ?>
					<p><?php echo esc_html( sprintf( __( '%1$s still show in that currency, although your store now uses %2$s.', 'wp-easycart' ), $this->join( $parts ), $store ) ); ?></p></div>
				<?php /* translators: %s: the store's currency code */ ?>
				<button type="button" class="ecv2-btn" data-sd-do="relabel" data-sd-confirm="<?php echo esc_attr( sprintf( __( 'Only when they were really paid in %s: the amounts stay the same numbers and show with your store’s currency from now on.', 'wp-easycart' ), $store ) ); ?>" data-sd-confirm-title="<?php /* translators: %s: currency code */ echo esc_attr( sprintf( __( 'Show every order in %s?', 'wp-easycart' ), $store ) ); ?>"><?php /* translators: %s: currency code */ echo esc_html( sprintf( __( 'They were paid in %s', 'wp-easycart' ), $store ) ); ?></button>
			</div>
			<?php
		}

		/**
		 * The store's clock ( 6.0.7, case study L13 ): WordPress's time zone as a choice of the country's zones, the one that fits the
		 * store's place first, and why a clock on UTC or a fixed offset is wrong. Saves WordPress's own setting ( the whole site ).
		 *
		 * @param string $country Store country.
		 */
		private function print_clock( $country ) {
			$now     = wp_easycart_store_clock::current();
			$problem = wp_easycart_store_clock::problem();
			$choices = wp_easycart_store_clock::choices( $country );
			$fits    = wp_easycart_store_clock::suggested( $country );
			$current = '' !== $now['zone'] ? $now['zone'] : '';
			?>
			<div class="ecsd2-field" data-sd-key="timezone_string"><span class="ecsd2-label" id="sd_timezone_label"><?php esc_html_e( 'Time zone', 'wp-easycart' ); ?></span>
				<?php if ( $choices ) : ?>
					<select class="ecsd2-select" id="sd_timezone" data-sd-do="timezone" aria-labelledby="sd_timezone_label" aria-describedby="sd_timezone_hint"<?php echo count( $choices ) > 12 ? ' data-ecsu-combo="' . esc_attr__( 'Search time zones', 'wp-easycart' ) . '"' : ''; ?>>
						<?php if ( '' === $current ) : ?>
							<option value="" selected><?php echo esc_html( wp_easycart_store_clock::label( '', $now['offset'] ) . ' — ' . __( 'WordPress’s setting now', 'wp-easycart' ) ); ?></option>
						<?php endif; ?>
						<?php foreach ( $choices as $zone => $words ) : ?>
							<?php $this->combo_option( $zone, $words, $current, $zone === $fits ? __( 'fits your store’s place', 'wp-easycart' ) : '', '' ); ?>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<b><?php echo esc_html( wp_easycart_store_clock::label( $now['zone'], $now['offset'] ) ); ?></b>
				<?php endif; ?>
				<p class="ecsd2-hint" id="sd_timezone_hint"><?php esc_html_e( 'Store hours, pickup times, order dates and reports read this clock. It is WordPress’s own time zone, so the whole site follows it.', 'wp-easycart' ); ?></p>
				<?php if ( $problem ) : ?>
					<p class="ecsd2-warn" role="note"><?php echo esc_html( $problem['text'] ); ?></p>
				<?php endif; ?>
			</div>
			<?php
		}

		private function print_place() {
			$country = self::country();
			$weight  = (string) get_option( 'ec_option_paypal_weight_unit', 'lbs' );
			$metric  = get_option( 'ec_option_enable_metric_unit_display', '0' ) ? '1' : '0';
			$samples = array( 'lbs' => '5 lb', 'oz' => '80 oz', 'kgs' => '2.27 kg', 'g' => '2,268 g' );
			$suggest = self::suggestion();
			$zone    = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '';
			$zone    = '' !== $zone ? str_replace( '_', ' ', preg_replace( '#^.*/#', '', $zone ) ) : '';
			$zone    = preg_match( '/^[+-][0-9]/', $zone ) ? 'UTC' . $zone : $zone;
			?>
			<section class="ecsd2-card" id="sd_place" aria-labelledby="sd_place_title">
				<?php $this->card_head( 'sd_place', 'map-pin', __( 'Location and units', 'wp-easycart' ), __( 'Decides which carriers, taxes and payments you see first', 'wp-easycart' ) ); ?>
				<div class="ecsd2-field" data-sd-key="ec_option_store_country"><span class="ecsd2-label" id="sd_country_label"><?php esc_html_e( 'Your store is based in', 'wp-easycart' ); ?></span>
					<?php $this->country_select( $country ); ?>
				</div>
				<?php $this->print_preselect(); ?>
				<?php if ( $suggest ) : ?>
					<div class="ecsd2-suggest" id="sd_suggest" role="group" aria-labelledby="sd_suggest_title">
						<?php /* translators: %s: country */ ?>
						<b id="sd_suggest_title"><?php echo esc_html( sprintf( __( 'Stores in %s usually use these. Switch to them too?', 'wp-easycart' ), self::country_name( $suggest['country'] ) ) ); ?></b>
						<table class="ecsd2-suggest-table">
							<thead><tr><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Switch', 'wp-easycart' ); ?></span></th><th scope="col"></th><th scope="col"><?php esc_html_e( 'Now', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Usual there', 'wp-easycart' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $suggest['rows'] as $id => $row ) : ?>
									<tr><td><input type="checkbox" checked value="<?php echo esc_attr( $id ); ?>" id="sd_suggest_<?php echo esc_attr( $id ); ?>" class="ecsd2-suggest-pick" /></td><th scope="row"><label for="sd_suggest_<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $row['label'] ); ?></label></th><td><?php echo esc_html( $row['now'] ); ?></td><td><b><?php echo esc_html( $row['to'] ); ?></b></td></tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p><?php esc_html_e( 'Product prices stay the same numbers; only how they’re written changes. Saved weights can be converted next.', 'wp-easycart' ); ?></p>
						<div class="ecsd2-actions"><button type="button" class="ecv2-btn ecv2-btn-primary" data-sd-do="suggest" id="sd_suggest_apply"><?php esc_html_e( 'Switch the ticked ones', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn" data-sd-do="suggest_keep" id="sd_suggest_keep"><?php esc_html_e( 'Keep mine', 'wp-easycart' ); ?></button></div>
					</div>
				<?php endif; ?>
				<div class="ecsd2-units">
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Weight', 'wp-easycart' ); ?></span><?php $this->seg( 'ec_option_paypal_weight_unit', array( 'lbs' => 'lb', 'oz' => 'oz', 'kgs' => 'kg', 'g' => 'g' ), $weight, __( 'Weight unit', 'wp-easycart' ) ); ?>
						<?php /* translators: %s: a weight, such as 5 lb */ ?>
						<span class="ecsd2-example"><?php echo esc_html( sprintf( __( 'A bag of flour: %s', 'wp-easycart' ), isset( $samples[ $weight ] ) ? $samples[ $weight ] : '' ) ); ?></span></div>
					<div class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Size', 'wp-easycart' ); ?></span><?php $this->seg( 'ec_option_enable_metric_unit_display', array( '0' => 'in', '1' => 'cm' ), $metric, __( 'Size unit', 'wp-easycart' ) ); ?>
						<?php /* translators: %s: a size, such as 12 × 8 × 4 in */ ?>
						<span class="ecsd2-example"><?php echo esc_html( sprintf( __( 'A shipping box: %s', 'wp-easycart' ), '1' === $metric ? '30 × 20 × 10 cm' : '12 × 8 × 4 in' ) ); ?></span></div>
				</div>
				<?php $this->print_weights(); ?>
				<?php if ( class_exists( 'wp_easycart_store_clock' ) ) : ?>
					<?php $this->print_clock( $country ); ?>
				<?php else : ?>
				<div class="ecsd2-row">
					<div><b><?php esc_html_e( 'Time zone', 'wp-easycart' ); ?></b>
						<?php /* translators: %s: time zone, such as Los Angeles */ ?>
						<p><?php echo esc_html( '' !== $zone ? sprintf( __( '%s, from your WordPress settings. Order dates and reports use it.', 'wp-easycart' ), $zone ) : __( 'From your WordPress settings. Order dates and reports use it.', 'wp-easycart' ) ); ?></p></div>
					<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>"><?php esc_html_e( 'Change', 'wp-easycart' ); ?></a>
				</div>
				<?php endif; ?>
			</section>
			<?php
		}

		/** 6.0.7: checkout starts on another country than the store's ( preselect_mismatch() ), with a one-click fix. */
		private function print_preselect() {
			$mis = self::preselect_mismatch();
			if ( ! $mis ) {
				return;
			}
			$now   = self::country_name( $mis['now'] );
			$store = self::country_name( $mis['store'] );
			?>
			<div class="ecsd2-warn ecsd2-preselect" id="sd_preselect" role="group" aria-labelledby="sd_preselect_text">
				<?php /* translators: 1: the country checkout starts on, 2: the store's country */ ?>
				<p id="sd_preselect_text"><?php echo esc_html( sprintf( __( 'Checkout starts on %1$s, not your store’s country ( %2$s ). Shoppers there have to change the country before they can check out.', 'wp-easycart' ), $now, $store ) ); ?></p>
				<div class="ecsd2-actions">
					<?php /* translators: %s: the store's country */ ?>
					<button type="button" class="ecv2-btn ecv2-btn-sm" data-sd-do="preselect" id="sd_preselect_fix"><?php echo esc_html( sprintf( __( 'Preselect %s', 'wp-easycart' ), $store ) ); ?></button>
					<a class="ecsd2-link" href="<?php echo esc_url( add_query_arg( 'highlight', 'ec_option_default_country', admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout' ) ) ); ?>"><?php esc_html_e( 'Choose another in Checkout', 'wp-easycart' ); ?></a>
				</div>
			</div>
			<?php
		}

		/** Saved weights to convert after the weight unit changed ( the declaration's offer ). */
		private function print_weights() {
			$pending = ( class_exists( 'wp_easycart_packages' ) && method_exists( 'wp_easycart_packages', 'pending_conversion' ) ) ? wp_easycart_packages::pending_conversion() : null;
			if ( ! $pending ) {
				return;
			}
			$to  = wp_easycart_packages::weight_unit_name( $pending['to'] );
			$fmt = function ( $n ) {
				return rtrim( rtrim( number_format( (float) $n, 3, '.', '' ), '0' ), '.' );
			};
			$amounts = array( 'lb' => 1.5, 'kg' => 1.5, 'oz' => 8, 'g' => 500 );
			$amount  = isset( $amounts[ $pending['from'] ] ) ? $amounts[ $pending['from'] ] : 1.5;
			?>
			<div class="ecsd2-notice" id="sd_weights">
				<div><b><?php /* translators: 1: old unit, 2: new unit */ echo esc_html( sprintf( __( 'Saved weights are in %1$s. Convert them to %2$s?', 'wp-easycart' ), wp_easycart_packages::weight_unit_name( $pending['from'] ), $to ) ); ?></b>
					<?php /* translators: 1: an amount, 2: old unit ( kg ), 3: the amount converted, 4: new unit ( g ) */ ?>
					<p><?php echo esc_html( sprintf( __( 'For example %1$s %2$s becomes %3$s %4$s.', 'wp-easycart' ), $fmt( $amount ), $pending['from'], $fmt( wp_easycart_packages::convert( $amount, $pending['from'], $pending['to'] ) ), $pending['to'] ) ); ?></p></div>
				<div class="ecsd2-actions">
					<?php /* translators: %s: new unit */ ?>
					<button type="button" class="ecv2-btn ecv2-btn-primary" data-sd-do="weights" data-sd-value="convert" data-sd-confirm-title="<?php echo esc_attr( sprintf( __( 'Convert saved weights to %s?', 'wp-easycart' ), $to ) ); ?>" data-sd-confirm="<?php esc_attr_e( 'Products, variations, option choices, boxes, weight-based shipping rates and the weights on orders are converted. You can convert back the same way.', 'wp-easycart' ); ?>"><?php /* translators: %s: new unit */ echo esc_html( sprintf( __( 'Convert to %s', 'wp-easycart' ), $to ) ); ?></button>
					<button type="button" class="ecv2-btn" data-sd-do="weights" data-sd-value="keep"><?php /* translators: %s: new unit */ echo esc_html( sprintf( __( 'They are already in %s', 'wp-easycart' ), $to ) ); ?></button>
				</div>
			</div>
			<?php
		}

		/**
		 * What the business details still lack ( Matt: the card didn't make missing info clear ): key => words. The tax number is left
		 * out ( only stores registered for tax have one ).
		 *
		 * @return array
		 */
		public static function business_missing() {
			$from    = stripslashes( (string) get_option( 'ec_option_order_from_email', '' ) );
			$from    = preg_match( '/<([^>]+)>/', $from, $m ) ? $m[1] : $from;
			$missing = array();
			if ( '' === trim( (string) get_option( 'ec_option_business_name', '' ) ) ) {
				$missing['name'] = __( 'your registered business name', 'wp-easycart' );
			}
			if ( '' === trim( (string) get_option( 'ec_option_business_address', '' ) ) ) {
				$missing['address'] = __( 'your business address', 'wp-easycart' );
			}
			if ( '' === trim( (string) get_option( 'ec_option_email_logo', '' ) ) ) {
				$missing['logo'] = __( 'your logo', 'wp-easycart' );
			}
			if ( '' === trim( $from ) || ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'is_placeholder' ) && ec_email::is_placeholder( $from ) ) ) {
				$missing['from'] = __( 'the address receipts come from', 'wp-easycart' );
			}
			return $missing;
		}

		private function print_business() {
			$name    = (string) get_option( 'ec_option_business_name', '' );
			$address = (string) get_option( 'ec_option_business_address', '' );
			$tax_id  = (string) get_option( 'ec_option_business_tax_id', '' );
			$label   = (string) get_option( 'ec_option_business_tax_label', '' );
			$auto    = class_exists( 'wp_easycart_business' ) ? wp_easycart_business::auto_label() : __( 'Tax ID', 'wp-easycart' );
			$shown   = '' !== trim( $label ) ? $label : $auto;
			$logo    = (string) get_option( 'ec_option_email_logo', '' );
			$from    = stripslashes( (string) get_option( 'ec_option_order_from_email', '' ) );
			$from    = preg_match( '/<([^>]+)>/', $from, $m ) ? $m[1] : $from;
			$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			$missing = self::business_missing();
			$country = self::country();
			$emails  = admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-emails' );
			/* translators: %s: number of details */
			$chip    = $missing ? '<span class="ecsu-chip is-attention">' . esc_html( sprintf( _n( '%s missing', '%s missing', count( $missing ), 'wp-easycart' ), number_format_i18n( count( $missing ) ) ) ) . '</span>' : '<span class="ecsu-chip is-ready">' . esc_html__( 'Complete', 'wp-easycart' ) . '</span>';
			$edit    = '<div class="ecsd2-head-side">' . $chip . '<button type="button" class="ecv2-btn ecsd2-head-btn" id="sd_biz_toggle" aria-expanded="false" aria-controls="sd_biz_form">' . esc_html__( 'Edit', 'wp-easycart' ) . '</button></div>';
			?>
			<section class="ecsd2-card" id="sd_biz" aria-labelledby="sd_biz_title">
				<?php $this->card_head( 'sd_biz', 'store', __( 'Your business', 'wp-easycart' ), __( 'How you appear at the top of receipts, invoices and emails', 'wp-easycart' ), $edit ); ?>
				<div class="ecsd2-biz" id="sd_biz_view">
					<div class="ecsd2-letterhead">
						<?php if ( '' !== $logo ) : ?>
							<span class="ecsd2-logo"><img src="<?php echo esc_url( $logo ); ?>" alt="<?php esc_attr_e( 'Your logo', 'wp-easycart' ); ?>" /></span>
						<?php else : ?>
							<button type="button" class="ecsd2-logo is-empty" data-sd-biz-add="logo"><span aria-hidden="true">+</span><?php esc_html_e( 'Logo', 'wp-easycart' ); ?><span class="screen-reader-text"> <?php esc_html_e( 'Add your logo', 'wp-easycart' ); ?></span></button>
						<?php endif; ?>
						<div class="ecsd2-letterhead-text">
							<?php if ( '' !== trim( $name ) ) : ?>
								<b><?php echo esc_html( $name ); ?></b>
							<?php else : ?>
								<b class="is-standin"><?php echo esc_html( $site ); ?></b>
								<button type="button" class="ecsd2-slot" data-sd-biz-add="sd_biz_name"><?php esc_html_e( 'Add your registered business name', 'wp-easycart' ); ?></button>
							<?php endif; ?>
							<?php $lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $address ) ) ); ?>
							<?php if ( $lines ) : ?>
								<?php foreach ( $lines as $line ) : ?><span><?php echo esc_html( $line ); ?></span><?php endforeach; ?>
							<?php else : ?>
								<button type="button" class="ecsd2-slot" data-sd-biz-add="sd_biz_address"><?php esc_html_e( 'Add your business address', 'wp-easycart' ); ?></button>
							<?php endif; ?>
							<?php if ( '' !== $tax_id ) : ?>
								<span><?php echo esc_html( $shown . ' ' . $tax_id ); ?></span>
							<?php else : ?>
								<?php /* translators: %s: what the tax number is called, such as VAT number */ ?>
								<button type="button" class="ecsd2-slot is-optional" data-sd-biz-add="sd_biz_tax"><?php echo esc_html( sprintf( __( 'Add your %s', 'wp-easycart' ), $shown ) ); ?> <em><?php esc_html_e( 'if you’re registered', 'wp-easycart' ); ?></em></button>
							<?php endif; ?>
						</div>
					</div>
					<div class="ecsd2-biz-from<?php echo isset( $missing['from'] ) ? ' is-missing' : ''; ?>">
						<?php if ( isset( $missing['from'] ) ) : ?>
							<span><?php esc_html_e( 'Receipts don’t have a from address yet, so shoppers may not get them.', 'wp-easycart' ); ?></span><a class="ecsd2-link" href="<?php echo esc_url( $emails ); ?>"><?php esc_html_e( 'Set it up', 'wp-easycart' ); ?></a>
						<?php else : ?>
							<?php /* translators: %s: email address */ ?>
							<span><?php echo esc_html( sprintf( __( 'Receipts come from %s', 'wp-easycart' ), $from ) ); ?></span><a class="ecsd2-link" href="<?php echo esc_url( $emails ); ?>"><?php esc_html_e( 'Change', 'wp-easycart' ); ?></a>
						<?php endif; ?>
					</div>
					<?php if ( $missing ) : ?>
						<?php /* translators: %s: the missing details, such as your logo and your business address */ ?>
						<p class="ecsd2-biz-tip"><?php echo esc_html( sprintf( __( 'Still to add: %s.', 'wp-easycart' ), $this->join( array_values( $missing ) ) ) ); ?> <?php echo esc_html( self::invoice_rules_country( $country ) ? sprintf( /* translators: %s: country */ __( 'Invoices in %s must show your registered name and address.', 'wp-easycart' ), self::country_name( $country ) ) : __( 'Shoppers see this at the top of every receipt and invoice.', 'wp-easycart' ) ); ?></p>
					<?php endif; ?>
				</div>
				<div class="ecsd2-form" id="sd_biz_form" hidden>
					<label class="ecsd2-field" data-sd-key="ec_option_business_name"><span class="ecsd2-label"><?php esc_html_e( 'Registered business name', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input" id="sd_biz_name" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $site ); ?>" /><span class="ecsd2-help"><?php esc_html_e( 'The legal name on invoices. Leave it empty to use your site title.', 'wp-easycart' ); ?></span></label>
					<label class="ecsd2-field" data-sd-key="ec_option_business_address"><span class="ecsd2-label"><?php esc_html_e( 'Business address', 'wp-easycart' ); ?></span><textarea class="ecsd2-input" id="sd_biz_address" rows="3"><?php echo esc_textarea( $address ); ?></textarea></label>
					<div class="ecsd2-two">
						<label class="ecsd2-field" data-sd-key="ec_option_business_tax_id"><span class="ecsd2-label"><?php echo esc_html( $shown ); ?> <em class="ecsd2-opt"><?php esc_html_e( 'Optional', 'wp-easycart' ); ?></em></span><input type="text" class="ecsd2-input" id="sd_biz_tax" value="<?php echo esc_attr( $tax_id ); ?>" /></label>
						<label class="ecsd2-field" data-sd-key="ec_option_business_tax_label"><span class="ecsd2-label"><?php esc_html_e( 'What the number is called', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input" id="sd_biz_label" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php echo esc_attr( $auto ); ?>" /></label>
					</div>
					<div class="ecsd2-field" data-sd-key="ec_option_email_logo"><span class="ecsd2-label"><?php esc_html_e( 'Logo', 'wp-easycart' ); ?></span>
						<div class="ecsd2-actions"><input type="hidden" id="sd_biz_logo" value="<?php echo esc_attr( $logo ); ?>" /><button type="button" class="ecv2-btn" id="sd_biz_logo_pick"><?php echo '' !== $logo ? esc_html__( 'Change logo', 'wp-easycart' ) : esc_html__( 'Choose a logo', 'wp-easycart' ); ?></button><?php if ( '' !== $logo ) : ?><button type="button" class="ecsu-link" id="sd_biz_logo_remove"><?php esc_html_e( 'Remove', 'wp-easycart' ); ?></button><?php endif; ?><span class="ecsd2-muted" id="sd_biz_logo_name"></span></div></div>
					<div class="ecsd2-actions"><button type="button" class="ecv2-btn ecv2-btn-primary" data-sd-do="business" id="sd_biz_save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn" id="sd_biz_cancel"><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button></div>
				</div>
			</section>
			<?php
		}

		/**
		 * The words of one store page ( Matt: people get confused about why they would change or create one ).
		 *
		 * @param string $key Option key.
		 * @return array title ( a new page's title ), change ( the dialog's heading ), how, shows, sees, address, widget, done
		 */
		private static function page_words( $key ) {
			$words = array(
				'ec_option_storepage'   => array(
					'title'   => __( 'Store', 'wp-easycart' ),
					'change'  => __( 'Change your store page', 'wp-easycart' ),
					'how'     => __( 'Your products show on whichever page holds [ec_store]. Links to your store, categories and products send shoppers to the page chosen here.', 'wp-easycart' ),
					'shows'   => __( 'Your products, categories and search', 'wp-easycart' ),
					'sees'    => array( __( 'Your products and categories', 'wp-easycart' ), __( 'Search and sorting', 'wp-easycart' ), __( 'Each product’s own page', 'wp-easycart' ) ),
					'address' => __( 'You want a different web address, such as /shop instead of /store.', 'wp-easycart' ),
					'widget'  => __( 'Add the WP EasyCart Shop widget to it in Elementor.', 'wp-easycart' ),
					/* translators: %s: page title */
					'done'    => __( '“%s” is now your store page.', 'wp-easycart' ),
				),
				'ec_option_cartpage'    => array(
					'title'   => __( 'Cart', 'wp-easycart' ),
					'change'  => __( 'Change your cart and checkout page', 'wp-easycart' ),
					'how'     => __( 'The cart and checkout show on whichever page holds [ec_cart]. Add to cart, View cart and Checkout send shoppers to the page chosen here.', 'wp-easycart' ),
					'shows'   => __( 'The cart, checkout and order confirmation', 'wp-easycart' ),
					'sees'    => array( __( 'The cart', 'wp-easycart' ), __( 'Checkout and payment', 'wp-easycart' ), __( 'The order confirmation', 'wp-easycart' ) ),
					'address' => __( 'You want a different web address, such as /checkout instead of /cart.', 'wp-easycart' ),
					'widget'  => __( 'Add the WP EasyCart Cart or Checkout widget to it in Elementor.', 'wp-easycart' ),
					/* translators: %s: page title */
					'done'    => __( '“%s” is now your cart and checkout page.', 'wp-easycart' ),
				),
				'ec_option_accountpage' => array(
					'title'   => __( 'Account', 'wp-easycart' ),
					'change'  => __( 'Change your account page', 'wp-easycart' ),
					'how'     => __( 'Customer accounts show on whichever page holds [ec_account]. My account links and your order emails send shoppers to the page chosen here.', 'wp-easycart' ),
					'shows'   => __( 'Sign in, orders, addresses and subscriptions', 'wp-easycart' ),
					'sees'    => array( __( 'Sign in and create an account', 'wp-easycart' ), __( 'Orders and downloads', 'wp-easycart' ), __( 'Addresses and subscriptions', 'wp-easycart' ) ),
					'address' => __( 'You want a different web address, such as /my-account instead of /account.', 'wp-easycart' ),
					'widget'  => __( 'Add the WP EasyCart My Account widget to it in Elementor.', 'wp-easycart' ),
					/* translators: %s: page title */
					'done'    => __( '“%s” is now your account page.', 'wp-easycart' ),
				),
			);
			return isset( $words[ $key ] ) ? $words[ $key ] : $words['ec_option_storepage'];
		}

		/** A page's address without the scheme. */
		private static function short_url( $url ) {
			return '' !== (string) $url ? preg_replace( '#^https?://#', '', untrailingslashit( (string) $url ) ) : '';
		}

		/** Is the page built with Elementor ( its own data, not post_content, draws it )? */
		private static function elementor_page( $id ) {
			return 'builder' === (string) get_post_meta( (int) $id, '_elementor_edit_mode', true );
		}

		/**
		 * Published pages for a store page's Change dialog, each with what it already does: shows the store ( has ), built with Elementor,
		 * used as another store page, the one in use now.
		 *
		 * @param string $key  Option key.
		 * @param string $term Typed search.
		 * @return array
		 */
		private static function page_rows( $key, $term ) {
			$specs = class_exists( 'wp_easycart_admin_settings_page_v2' ) ? wp_easycart_admin_settings_page_v2::store_pages() : array();
			if ( ! isset( $specs[ $key ] ) || ! function_exists( 'ecv2_store_details_search_pages' ) ) {
				return array();
			}
			$found   = (array) ecv2_store_details_search_pages( $term, wp_easycart_admin_settings_registry::field( self::PAGE, $key ), 20 );
			$current = (int) get_option( $key );
			$ids     = array();
			if ( '' === trim( (string) $term ) && $current > 0 && 'publish' === get_post_status( $current ) ) {
				$ids[] = $current;
			}
			foreach ( $found as $row ) {
				$ids[] = (int) $row['value'];
			}
			$used = array();
			foreach ( $specs as $other => $spec ) {
				$used[ (int) get_option( $other ) ] = $other;
			}
			$rows = array();
			foreach ( array_unique( $ids ) as $id ) {
				$post = get_post( $id );
				if ( ! $post ) {
					continue;
				}
				$elementor = self::elementor_page( $id );
				$edit      = current_user_can( 'edit_post', $id ) ? ( $elementor ? admin_url( 'post.php?post=' . $id . '&action=elementor' ) : admin_url( 'post.php?post=' . $id . '&action=edit' ) ) : '';
				$rows[]    = array(
					'value'     => (string) $id,
					'label'     => wp_specialchars_decode( '' !== trim( (string) get_the_title( $post ) ) ? get_the_title( $post ) : '#' . $id, ENT_QUOTES ),
					'hint'      => '' !== (string) $post->post_name ? '/' . $post->post_name : '',
					'has'       => wp_easycart_admin_settings_page_v2::page_has_store_content( $post, $key, $specs[ $key ]['shortcode'] ),
					'elementor' => $elementor,
					'current'   => $id === $current,
					'used_as'   => ( isset( $used[ $id ] ) && $used[ $id ] !== $key ) ? $specs[ $used[ $id ] ]['label'] : '',
					'edit'      => $edit,
				);
			}
			return $rows;
		}

		/**
		 * Puts the store page's shortcode at the end of a page that lacks it ( never on an Elementor page, whose content WordPress
		 * does not draw ).
		 *
		 * @param string $key Option key.
		 * @param int    $id  Page.
		 * @return true|WP_Error
		 */
		private static function add_store_content( $key, $id ) {
			$specs = wp_easycart_admin_settings_page_v2::store_pages();
			$post  = get_post( $id );
			if ( ! $post || ! isset( $specs[ $key ] ) || ! current_user_can( 'edit_post', $id ) ) {
				return new WP_Error( 'wp_easycart_setup_page', __( 'You can’t edit that page.', 'wp-easycart' ) );
			}
			if ( wp_easycart_admin_settings_page_v2::page_has_store_content( $post, $key, $specs[ $key ]['shortcode'] ) ) {
				return true;
			}
			if ( self::elementor_page( $id ) ) {
				$words = self::page_words( $key );
				return new WP_Error( 'wp_easycart_setup_page', $words['widget'] );
			}
			$code    = $specs[ $key ]['shortcode'];
			$content = rtrim( (string) $post->post_content );
			$content = ( '' === $content ? '' : $content . "\n\n" ) . ( ( function_exists( 'has_blocks' ) && ( '' === $content || has_blocks( $content ) ) ) ? '<!-- wp:shortcode -->' . "\n" . $code . "\n" . '<!-- /wp:shortcode -->' : $code );
			$done    = wp_update_post(
				array(
					'ID'           => (int) $id,
					'post_content' => wp_slash( $content ),
				),
				true
			);
			return is_wp_error( $done ) ? $done : true;
		}

		private function print_pages() {
			$marks = array( 'ec_option_storepage' => 'package', 'ec_option_cartpage' => 'cart', 'ec_option_accountpage' => 'users' );
			$words = array(
				'none'         => __( 'Not chosen', 'wp-easycart' ),
				'missing'      => __( 'Page gone', 'wp-easycart' ),
				'unpublished'  => __( 'Not published', 'wp-easycart' ),
				'no_shortcode' => __( 'Not showing', 'wp-easycart' ),
			);
			$pages = self::pages();
			?>
			<section class="ecsd2-card" id="sd_pages" aria-labelledby="sd_pages_title">
				<?php $this->card_head( 'sd_pages', 'file-text', __( 'Store pages', 'wp-easycart' ), __( 'The three WordPress pages your store runs on. EasyCart checks each one for you; most stores never change them.', 'wp-easycart' ) ); ?>
				<div class="ecsd2-tiles">
					<?php foreach ( $pages as $key => $page ) : ?>
						<?php
						$problem = $page['problem'];
						$status  = $problem ? $problem['status'] : 'live';
						$svg     = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( isset( $marks[ $key ] ) ? $marks[ $key ] : 'pages' ) : '';
						$pw      = self::page_words( $key );
						?>
						<div class="ecsd2-tile is-<?php echo esc_attr( $status ); ?>" id="sd_page_<?php echo esc_attr( $key ); ?>" data-sd-key="<?php echo esc_attr( $key ); ?>" data-sd-page="<?php echo esc_attr( $key ); ?>">
							<span class="ecsd2-tile-ic" aria-hidden="true"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
							<div class="ecsd2-tile-text">
								<div class="ecsd2-tile-name"><b><?php echo esc_html( $page['label'] ); ?></b>
									<?php if ( $problem ) : ?><span class="ecsu-chip is-attention"><?php echo esc_html( isset( $words[ $status ] ) ? $words[ $status ] : $status ); ?></span><?php else : ?><span class="ecsu-chip is-ready"><?php esc_html_e( 'Live', 'wp-easycart' ); ?></span><?php endif; ?>
								</div>
								<?php if ( in_array( $status, array( 'none', 'missing' ), true ) ) : ?>
									<span class="ecsd2-tile-where"><?php echo esc_html( $problem['text'] ); ?></span>
								<?php else : ?>
									<span class="ecsd2-tile-where"><b><?php echo esc_html( wp_specialchars_decode( $page['title'], ENT_QUOTES ) ); ?></b><?php if ( '' !== $page['url'] ) : ?> · <?php echo esc_html( self::short_url( $page['url'] ) ); ?><?php endif; ?></span>
									<?php if ( $problem ) : ?><span class="ecsd2-tile-warn"><?php echo esc_html( $problem['text'] ); ?></span><?php endif; ?>
									<?php if ( ! $problem && wp_easycart_admin_settings_page_v2::store_page_built_another_way( $key, $page['id'] ) ) : ?>
										<span class="ecsd2-muted"><?php esc_html_e( 'You said this page shows it another way, so EasyCart doesn’t check it for the shortcode.', 'wp-easycart' ); ?> <button type="button" class="ecsd2-link" data-sd-do="pagecheck" data-sd-value="<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Check it again', 'wp-easycart' ); ?></button></span>
									<?php endif; ?>
								<?php endif; ?>
								<?php /* translators: %s: what the page shows, such as the cart, checkout and order confirmation */ ?>
								<span class="ecsd2-muted"><?php echo esc_html( sprintf( __( 'Shows: %s', 'wp-easycart' ), $pw['shows'] ) ); ?></span>
							</div>
							<div class="ecsd2-tile-actions">
								<?php if ( 'unpublished' === $status && current_user_can( 'publish_pages' ) ) : ?>
									<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-sd-do="publish" data-sd-value="<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Publish', 'wp-easycart' ); ?></button>
								<?php elseif ( 'no_shortcode' === $status && ! empty( $problem['edit_url'] ) ) : ?>
									<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( $problem['edit_url'] ); ?>"><?php esc_html_e( 'Edit page', 'wp-easycart' ); ?></a>
								<?php endif; ?>
								<?php if ( 'no_shortcode' === $status ) : ?>
									<button type="button" class="ecv2-btn ecv2-btn-sm" data-sd-do="pagebuilt" data-sd-value="<?php echo esc_attr( $key ); ?>" data-sd-confirm-title="<?php esc_attr_e( 'Shows the store another way?', 'wp-easycart' ); ?>" data-sd-confirm="<?php esc_attr_e( 'For pages built with a page builder or a template file. EasyCart stops checking this page for its shortcode, here and in the admin notice, until you choose a different page. Open the page first to make sure shoppers see it.', 'wp-easycart' ); ?>"><?php esc_html_e( 'It shows another way', 'wp-easycart' ); ?></button>
								<?php endif; ?>
								<?php if ( 'live' === $status && '' !== $page['url'] ) : ?><a class="ecsd2-link" href="<?php echo esc_url( $page['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'wp-easycart' ); ?><span class="screen-reader-text"> <?php echo esc_html( $page['label'] ); ?> <?php esc_html_e( '(opens in a new tab)', 'wp-easycart' ); ?></span></a><?php endif; ?>
								<button type="button" class="<?php echo in_array( $status, array( 'none', 'missing' ), true ) ? 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' : 'ecv2-btn ecv2-btn-sm'; ?> ecsd2-change" aria-haspopup="dialog" data-sd-pick="<?php echo esc_attr( $key ); ?>"><?php echo in_array( $status, array( 'none', 'missing' ), true ) ? esc_html__( 'Choose a page', 'wp-easycart' ) : esc_html__( 'Change…', 'wp-easycart' ); ?><span class="screen-reader-text"> <?php echo esc_html( $page['label'] ); ?></span></button>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<?php
				foreach ( $pages as $key => $page ) {
					$this->print_page_dialog( $key, $page );
				}
				?>
			</section>
			<?php
		}

		/**
		 * A store page's Change dialog: what the page does ( a picture of the page holding its shortcode and what shoppers see there ),
		 * when you would change it, then either one of your pages ( each marked with whether it already works ) or a new page.
		 *
		 * @param string $key  Option key.
		 * @param array  $page pages() row.
		 */
		private function print_page_dialog( $key, $page ) {
			$pw     = self::page_words( $key );
			$id     = 'sd_pd_' . $key;
			$host   = self::short_url( home_url( '/' ) );
			$slug   = '' !== $page['url'] ? preg_replace( '#^[^/]+#', '', self::short_url( $page['url'] ) ) : '/' . sanitize_title( $pw['title'] );
			$status = $page['problem'] ? $page['problem']['status'] : 'live';
			$code   = $page['shortcode'];
			$attrs  = array(
				/* translators: %s: page title */
				'data-has'       => __( '“%s” already shows it. Shoppers will be sent here.', 'wp-easycart' ),
				/* translators: %s: page title */
				'data-lacks'     => __( '“%s” doesn’t show it yet.', 'wp-easycart' ),
				/* translators: 1: shortcode, 2: page title */
				'data-add'       => sprintf( __( 'Add %1$s to the end of “%2$s” for me', 'wp-easycart' ), $code, '%s' ),
				'data-noadd'     => __( 'Without it, shoppers see the page but not your store.', 'wp-easycart' ),
				'data-elementor' => __( 'This page is built with Elementor.', 'wp-easycart' ) . ' ' . $pw['widget'],
				'data-editor'    => __( 'Edit it in Elementor', 'wp-easycart' ),
				/* translators: %s: store page, such as Cart and checkout page */
				'data-used'      => __( 'It’s also your %s. One page usually shows one part of the store.', 'wp-easycart' ),
				'data-current'   => __( 'This is the page you use now.', 'wp-easycart' ),
				'data-none'      => __( 'No published page matches. Try another word, or create a new page.', 'wp-easycart' ),
				'data-home'      => $host,
			);
			?>
			<dialog class="ecsu-dialog ecsd2-pd" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>_title" data-sd-page="<?php echo esc_attr( $key ); ?>"<?php foreach ( $attrs as $name => $value ) { echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"'; } ?>>
				<div class="ecsu-dialog-head"><h2 id="<?php echo esc_attr( $id ); ?>_title"><?php echo esc_html( $pw['change'] ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">×</button></div>
				<div class="ecsu-dialog-body">
					<div class="ecsd2-pd-explain">
						<div class="ecsd2-pd-visual" aria-hidden="true">
							<div class="ecsd2-pd-browser">
								<div class="ecsd2-pd-bar"><i></i><i></i><i></i><em><?php echo esc_html( $host . $slug ); ?></em></div>
								<div class="ecsd2-pd-page"><b><?php echo esc_html( 'live' === $status || 'no_shortcode' === $status || 'unpublished' === $status ? wp_specialchars_decode( $page['title'], ENT_QUOTES ) : $pw['title'] ); ?></b><span class="ecsd2-pd-code"><?php echo esc_html( $code ); ?></span><s></s><s></s></div>
							</div>
							<span class="ecsd2-pd-arrow"></span>
							<div class="ecsd2-pd-sees"><span><?php esc_html_e( 'Shoppers see', 'wp-easycart' ); ?></span><ul><?php foreach ( $pw['sees'] as $thing ) : ?><li><?php echo esc_html( $thing ); ?></li><?php endforeach; ?></ul></div>
						</div>
						<p class="ecsu-dialog-intro"><?php echo esc_html( $pw['how'] ); ?></p>
					</div>
					<div class="ecsd2-pd-why">
						<b><?php esc_html_e( 'You only need to change it when', 'wp-easycart' ); ?></b>
						<ul>
							<li><?php esc_html_e( 'You built a new page with your theme or a page builder and want shoppers to land there.', 'wp-easycart' ); ?></li>
							<li><?php echo esc_html( $pw['address'] ); ?></li>
							<li><?php esc_html_e( 'The page was deleted, or moved to drafts or the bin.', 'wp-easycart' ); ?></li>
						</ul>
						<p><?php esc_html_e( 'Changing it never deletes or moves a page.', 'wp-easycart' ); ?></p>
						<?php if ( 'ec_option_storepage' === $key && class_exists( 'wp_easycart_store_links' ) ) : ?>
						<p><?php esc_html_e( 'Every product, category and brand address starts with your store page’s address. When it changes, WP EasyCart sends the old addresses on to the new ones; Diagnostics › Store links shows each one.', 'wp-easycart' ); ?></p>
						<?php endif; ?>
					</div>
					<div class="ecsd2-pd-tabs" role="tablist" aria-label="<?php echo esc_attr( $pw['change'] ); ?>">
						<button type="button" role="tab" class="ecsd2-pd-tab" id="<?php echo esc_attr( $id ); ?>_tab_pick" aria-selected="true" aria-controls="<?php echo esc_attr( $id ); ?>_pick" data-sd-tab="pick"><?php esc_html_e( 'Use a page I already have', 'wp-easycart' ); ?></button>
						<button type="button" role="tab" class="ecsd2-pd-tab" id="<?php echo esc_attr( $id ); ?>_tab_new" aria-selected="false" aria-controls="<?php echo esc_attr( $id ); ?>_new" data-sd-tab="new" tabindex="-1"><?php esc_html_e( 'Create a new page', 'wp-easycart' ); ?></button>
					</div>
					<div class="ecsd2-pd-panel" role="tabpanel" id="<?php echo esc_attr( $id ); ?>_pick" aria-labelledby="<?php echo esc_attr( $id ); ?>_tab_pick">
						<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>_q"><?php esc_html_e( 'Search your pages', 'wp-easycart' ); ?></label>
						<input type="search" class="ecsd2-input ecsd2-pd-q" id="<?php echo esc_attr( $id ); ?>_q" placeholder="<?php esc_attr_e( 'Search your pages by title…', 'wp-easycart' ); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						<ul class="ecsd2-pd-list" role="listbox" aria-label="<?php esc_attr_e( 'Your published pages', 'wp-easycart' ); ?>"></ul>
						<div class="ecsd2-pd-chosen" hidden aria-live="polite"></div>
						<div class="ecsu-dialog-foot"><button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn ecv2-btn-primary ecsd2-pd-use" disabled><?php esc_html_e( 'Use this page', 'wp-easycart' ); ?></button></div>
					</div>
					<div class="ecsd2-pd-panel" role="tabpanel" id="<?php echo esc_attr( $id ); ?>_new" aria-labelledby="<?php echo esc_attr( $id ); ?>_tab_new" hidden>
						<label class="ecsd2-field"><span class="ecsd2-label"><?php esc_html_e( 'Page title', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input ecsd2-pd-title" id="<?php echo esc_attr( $id ); ?>_title_in" value="<?php echo esc_attr( $pw['title'] ); ?>" /></label>
						<div class="ecsd2-pd-new">
							<span class="ecsd2-label"><?php esc_html_e( 'What you get', 'wp-easycart' ); ?></span>
							<?php /* translators: 1: web address, 2: shortcode */ ?>
							<p><?php echo wp_kses( sprintf( __( 'A published page at %1$s holding %2$s, chosen here at once.', 'wp-easycart' ), '<b class="ecsd2-pd-slug">' . esc_html( $host . '/' . sanitize_title( $pw['title'] ) ) . '</b>', '<code>' . esc_html( $code ) . '</code>' ), array( 'b' => array( 'class' => array() ), 'code' => array() ) ); ?></p>
							<?php if ( 'live' === $status ) : ?><p class="ecsd2-muted"><?php esc_html_e( 'The page you use now stays as it is.', 'wp-easycart' ); ?></p><?php endif; ?>
						</div>
						<div class="ecsu-dialog-foot"><button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn ecv2-btn-primary ecsd2-pd-create" data-sd-value="<?php echo esc_attr( $key ); ?>"<?php echo current_user_can( 'publish_pages' ) ? '' : ' disabled'; ?>><?php esc_html_e( 'Create and use this page', 'wp-easycart' ); ?></button></div>
					</div>
				</div>
			</dialog>
			<?php
		}

		private function print_goal() {
			$on     = (bool) get_option( 'ec_option_admin_display_sales_goal', '1' );
			$goal   = (float) get_option( 'ec_option_admin_sales_goal', '0' );
			$now    = self::format_now();
			$sales  = ( function_exists( 'wp_easycart_admin' ) && method_exists( wp_easycart_admin(), 'month_sales' ) ) ? (float) wp_easycart_admin()->month_sales() : null;
			$share  = ( null !== $sales && $goal > 1 ) ? max( 0, min( 100, (int) round( $sales / $goal * 100 ) ) ) : null;
			?>
			<section class="ecsd2-card ecsd2-card-small" id="sd_goal" aria-labelledby="sd_goal_title">
				<div class="ecsd2-head ecsd2-head-flat"><div class="ecsd2-head-text"><h2 id="sd_goal_title"><?php esc_html_e( 'Monthly sales goal', 'wp-easycart' ); ?></h2><p><?php esc_html_e( 'The meter under your sales in the EasyCart menu', 'wp-easycart' ); ?></p></div>
					<label class="ecsd2-check ecsd2-check-tight" data-sd-key="ec_option_admin_display_sales_goal"><input type="checkbox" data-sd-do="set" data-sd-set="ec_option_admin_display_sales_goal" id="sd_goal_on"<?php checked( $on ); ?> /><span><?php esc_html_e( 'Show it', 'wp-easycart' ); ?></span></label></div>
				<div class="ecsd2-goal" data-sd-key="ec_option_admin_sales_goal">
					<?php if ( null !== $share ) : ?>
						<div class="ecsd2-meter-wrap">
							<div class="ecsd2-meter" role="img" aria-label="<?php /* translators: %s: percent */ echo esc_attr( sprintf( __( '%s%% of this month’s goal', 'wp-easycart' ), $share ) ); ?>"><span style="width: <?php echo esc_attr( (string) $share ); ?>%"></span></div>
							<?php /* translators: 1: sales so far, 2: the goal */ ?>
							<span class="ecsd2-muted"><?php echo esc_html( sprintf( __( '%1$s of %2$s this month', 'wp-easycart' ), self::write( $sales, $now ), self::write( $goal, $now ) ) ); ?></span>
						</div>
					<?php endif; ?>
					<?php echo $this->money_field( 'sd_goal_amount', $goal > 1 ? $goal : '', __( 'Goal for each month', 'wp-easycart' ), '5,000' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- money_field() escapes. ?>
					<button type="button" class="ecv2-btn" data-sd-do="goal" id="sd_goal_save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button>
				</div>
			</section>
			<?php
		}

		private function print_samples() {
			$installed = (bool) get_option( 'ec_option_demo_data_installed' );
			$own       = self::own_products();
			?>
			<section class="ecsd2-card ecsd2-card-small<?php echo ( ! $installed && $own ) ? ' is-quiet' : ''; ?>" id="sd_demo" aria-labelledby="sd_demo_title">
				<div class="ecsd2-head ecsd2-head-flat"><div class="ecsd2-head-text">
					<?php if ( $installed ) : ?>
						<h2 id="sd_demo_title"><?php esc_html_e( 'Sample products are in your store', 'wp-easycart' ); ?></h2>
						<p><?php esc_html_e( 'Remove every sample product, category, customer, order and shipping rate. Your own are kept.', 'wp-easycart' ); ?></p>
					<?php else : ?>
						<h2 id="sd_demo_title"><?php esc_html_e( 'Try it with sample products', 'wp-easycart' ); ?></h2>
						<p><?php esc_html_e( 'Sample clothing, a customer, orders and three shipping rates. Remove them here any time.', 'wp-easycart' ); ?></p>
					<?php endif; ?>
				</div>
					<?php if ( $installed ) : ?>
						<button type="button" class="ecv2-btn ecsd2-danger" data-sd-do="demo" data-sd-value="remove" data-sd-confirm-title="<?php esc_attr_e( 'Remove the sample products?', 'wp-easycart' ); ?>" data-sd-confirm="<?php esc_attr_e( 'Every sample product, category, customer, order and shipping rate is deleted. Your own are not touched.', 'wp-easycart' ); ?>"><?php esc_html_e( 'Remove them', 'wp-easycart' ); ?></button>
					<?php else : ?>
						<button type="button" class="ecv2-btn<?php echo $own ? '' : ' ecv2-btn-primary'; ?>" data-sd-do="demo" data-sd-value="install" data-sd-confirm-title="<?php esc_attr_e( 'Add the sample products?', 'wp-easycart' ); ?>" data-sd-confirm="<?php esc_attr_e( 'Sample products, categories, a customer, orders and three shipping rates are added. You can remove them here.', 'wp-easycart' ); ?>"><?php esc_html_e( 'Add sample products', 'wp-easycart' ); ?></button>
					<?php endif; ?>
				</div>
			</section>
			<?php
		}

		/** The page's one confirm dialog ( filled from the button that asks ). */
		private function print_confirm() {
			?>
			<dialog class="ecsu-dialog ecsd2-confirm" id="sd_confirm" aria-labelledby="sd_confirm_title">
				<div class="ecsu-dialog-head"><h2 id="sd_confirm_title"></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">×</button></div>
				<div class="ecsu-dialog-body"><p class="ecsu-dialog-intro" id="sd_confirm_text"></p>
					<div class="ecsu-dialog-foot"><button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button><button type="button" class="ecv2-btn ecv2-btn-primary" id="sd_confirm_ok"><?php esc_html_e( 'Continue', 'wp-easycart' ); ?></button></div>
				</div>
			</dialog>
			<?php
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_store', array( __CLASS__, 'ajax' ) );
		}

		/** One setting of a settings page through its declaration: sanitized, saved, noted ( returns the save's warning, '' or WP_Error ). */
		private static function save( $page, $key, $raw ) {
			return self::save_field( $page, $key, $raw );
		}

		/** Writes a format ( the currency's symbol side, space, separators, decimals, code ). */
		private static function save_format( $f ) {
			$warn = array();
			$map  = array(
				'ec_option_currency_symbol_location'     => $f['before'] ? '1' : '0',
				'ec_option_currency_symbol_space'        => $f['space'] ? '1' : '0',
				'ec_option_currency_decimal_symbol'      => (string) $f['dec'],
				'ec_option_currency_thousands_seperator' => (string) $f['thou'],
				'ec_option_currency_decimal_places'      => (string) (int) $f['decimals'],
				'ec_option_show_currency_code'           => $f['show'] ? '1' : '0',
			);
			foreach ( $map as $key => $value ) {
				$done = self::save( self::PAGE, $key, $value );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				if ( '' !== $done ) {
					$warn[] = $done;
				}
			}
			return implode( ' ', array_unique( $warn ) );
		}

		/** Switches the currency: its code, its usual symbol, and how the store's country writes it. */
		private static function save_currency( $code ) {
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
			if ( 3 !== strlen( $code ) ) {
				return new WP_Error( 'wp_easycart_setup_currency', __( 'Choose a currency.', 'wp-easycart' ) );
			}
			$done = self::save( self::PAGE, 'ec_option_base_currency', $code );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			self::save( self::PAGE, 'ec_option_currency', self::currency_symbol( $code ) );
			$usual         = self::usual( $code );
			$usual['show'] = (bool) get_option( 'ec_option_show_currency_code', '0' );
			return self::save_format( $usual );
		}

		/** AJAX ecv2_setup_store. */
		public static function ajax() {
			ecv2_setup_guard();
			self::declaration();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$value   = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			$message = __( 'Saved.', 'wp-easycart' );
			$extra   = array();
			$done    = '';
			switch ( $do ) {
				case 'set':
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					if ( ! array_key_exists( $key, self::SET_KEYS ) ) {
						$done = new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
						break;
					}
					if ( 'ec_option_currency' === $key ) {
						$value = isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the symbol's own sanitize ( it decodes a typed HTML code first ).
					} elseif ( ! in_array( $value, self::SET_KEYS[ $key ], true ) ) {
						$done = new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
						break;
					}
					if ( 'ec_option_currency_thousands_seperator' === $key ) {
						$value = 'space' === $value ? "\xC2\xA0" : ( 'none' === $value ? '' : $value );
					}
					$done = self::save( self::PAGE, $key, $value );
					break;
				case 'currency':
					$done    = self::save_currency( $value );
					/* translators: %s: currency code */
					$message = sprintf( __( 'Prices are now in %s.', 'wp-easycart' ), strtoupper( $value ) );
					break;
				case 'format':
					$presets = self::presets();
					if ( ! isset( $presets[ $value ] ) ) {
						$done = new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
						break;
					}
					$done = self::save_format( $presets[ $value ]['format'] );
					break;
				case 'timezone':
					/* 6.0.7 ( case study L13 ): WordPress's own time zone, with a settings history row ( Undo ). */
					$done = class_exists( 'wp_easycart_store_clock' ) ? wp_easycart_store_clock::set( wp_easycart_store_clock::zone_of( $value ) ) : new WP_Error( 'wp_easycart_setup_value', __( 'That isn’t one of the choices.', 'wp-easycart' ) );
					if ( ! is_wp_error( $done ) ) {
						/* translators: %s: time zone, such as Los Angeles ( UTC−8 ) */
						$message = sprintf( __( 'The store’s clock is now %s.', 'wp-easycart' ), wp_easycart_store_clock::label( wp_easycart_store_clock::zone_of( $value ) ) );
					}
					break;
				case 'country':
					$before = self::country();
					$done   = self::save( self::PAGE, 'ec_option_store_country', $value );
					if ( ! is_wp_error( $done ) && strtoupper( $value ) !== $before ) {
						update_user_meta( get_current_user_id(), self::SUGGEST_META, strtoupper( $value ) );
					}
					break;
				case 'suggest':
					$which   = isset( $_POST['which'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['which'] ) ) ) ) : array();
					$suggest = self::suggestion();
					if ( ! $suggest ) {
						break;
					}
					$facts = wp_easycart_admin_setup_wizard::facts( $suggest['country'] );
					if ( in_array( 'currency', $which, true ) && isset( $suggest['rows']['currency'] ) ) {
						$done = self::save_currency( $facts['currency'] );
					} elseif ( in_array( 'format', $which, true ) && isset( $suggest['rows']['format'] ) ) {
						$usual         = self::usual( strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) ), $suggest['country'] );
						$usual['show'] = (bool) get_option( 'ec_option_show_currency_code', '0' );
						$done          = self::save_format( $usual );
					}
					if ( ! is_wp_error( $done ) && in_array( 'units', $which, true ) && isset( $suggest['rows']['units'] ) ) {
						self::save( self::PAGE, 'ec_option_paypal_weight_unit', $facts['metric'] ? 'kgs' : 'lbs' );
						self::save( self::PAGE, 'ec_option_enable_metric_unit_display', $facts['metric'] ? '1' : '0' );
					}
					delete_user_meta( get_current_user_id(), self::SUGGEST_META );
					break;
				case 'suggest_keep':
					delete_user_meta( get_current_user_id(), self::SUGGEST_META );
					$message = __( 'Kept as it is.', 'wp-easycart' );
					break;
				case 'weights':
					$result = 'convert' === $value ? ecv2_store_details_convert_weights() : ecv2_store_details_keep_weights();
					if ( is_wp_error( $result ) ) {
						$done = $result;
					} else {
						$message = is_array( $result ) && isset( $result['message'] ) ? $result['message'] : (string) $result;
					}
					break;
				case 'relabel':
					$result  = ecv2_store_details_relabel_order_currency();
					$message = is_array( $result ) && isset( $result['message'] ) ? $result['message'] : (string) $result;
					break;
				case 'business':
					$fields = array(
						'ec_option_business_name'      => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : null,
						'ec_option_business_address'   => isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : null,
						'ec_option_business_tax_id'    => isset( $_POST['tax_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tax_id'] ) ) : null,
						'ec_option_business_tax_label' => isset( $_POST['tax_label'] ) ? sanitize_text_field( wp_unslash( $_POST['tax_label'] ) ) : null,
					);
					foreach ( $fields as $key => $raw ) {
						if ( null === $raw ) {
							continue;
						}
						$done = self::save( self::PAGE, $key, $raw );
						if ( is_wp_error( $done ) ) {
							break 2;
						}
					}
					if ( isset( $_POST['logo'] ) ) {
						$done = self::save( 'email-setup', 'ec_option_email_logo', esc_url_raw( wp_unslash( $_POST['logo'] ) ) );
					}
					break;
				case 'page':
					$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$id    = absint( $value );
					$specs = wp_easycart_admin_settings_page_v2::store_pages();
					if ( ! isset( $specs[ $key ] ) || ! $id || 'page' !== get_post_type( $id ) ) {
						$done = new WP_Error( 'wp_easycart_setup_page', __( 'Choose one of your pages.', 'wp-easycart' ) );
						break;
					}
					if ( ! empty( $_POST['add'] ) ) {
						$added = self::add_store_content( $key, $id );
						if ( is_wp_error( $added ) ) {
							$done = $added;
							break;
						}
					}
					$done  = self::save( self::PAGE, $key, (string) $id );
					$words = self::page_words( $key );
					/* translators: %s: page title */
					$message = sprintf( $words['done'], wp_specialchars_decode( get_the_title( $id ), ENT_QUOTES ) );
					break;
				case 'pages':
					$key            = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$extra['pages'] = self::page_rows( $key, $value );
					$message        = '';
					break;
				case 'create':
					$specs = wp_easycart_admin_settings_page_v2::store_pages();
					if ( ! isset( $specs[ $value ] ) ) {
						$done = new WP_Error( 'wp_easycart_setup_page', __( 'That isn’t a store page.', 'wp-easycart' ) );
						break;
					}
					$words   = self::page_words( $value );
					$title   = isset( $_POST['title'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['title'] ) ) ) : '';
					$title   = '' !== $title ? $title : $words['title'];
					$post_id = current_user_can( 'publish_pages' ) ? wp_insert_post(
						array(
							'post_content' => '<!-- wp:shortcode -->' . "\n" . $specs[ $value ]['shortcode'] . "\n" . '<!-- /wp:shortcode -->',
							'post_title'   => $title,
							'post_type'    => 'page',
							'post_status'  => 'publish',
						),
						true
					) : new WP_Error( 'wp_easycart_setup_page', __( 'You can’t publish pages.', 'wp-easycart' ) );
					if ( is_wp_error( $post_id ) ) {
						$done = $post_id;
						break;
					}
					$done = self::save( self::PAGE, $value, (string) (int) $post_id );
					/* translators: 1: page title, 2: what the page shows, such as the customer account */
					$message = sprintf( __( 'Published “%1$s” and chose it. It shows %2$s.', 'wp-easycart' ), $title, $specs[ $value ]['what'] );
					break;
				case 'pagebuilt':
				case 'pagecheck':
					/* 6.0.7: a store page that shows the store another way ( a page builder, a template file ): stop or start checking it. */
					$id = (int) get_option( $value );
					if ( ! array_key_exists( $value, wp_easycart_admin_settings_page_v2::store_pages() ) || $id <= 0 ) {
						$done = new WP_Error( 'wp_easycart_setup_page', __( 'Choose a page first.', 'wp-easycart' ) );
						break;
					}
					wp_easycart_admin_settings_page_v2::set_store_page_quiet( $value, $id, 'no_shortcode', 'pagebuilt' === $do );
					$message = ( 'pagebuilt' === $do ) ? __( 'EasyCart won’t check this page for its shortcode again.', 'wp-easycart' ) : __( 'EasyCart checks this page again.', 'wp-easycart' );
					break;
				case 'publish':
					$id = (int) get_option( $value );
					if ( ! array_key_exists( $value, wp_easycart_admin_settings_page_v2::store_pages() ) || $id <= 0 || ! current_user_can( 'publish_pages' ) || ! current_user_can( 'edit_post', $id ) ) {
						$done = new WP_Error( 'wp_easycart_setup_page', __( 'You can’t publish that page.', 'wp-easycart' ) );
						break;
					}
					$updated = wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'publish',
						),
						true
					);
					$done    = is_wp_error( $updated ) ? $updated : '';
					$message = __( 'Published.', 'wp-easycart' );
					break;
				case 'preselect':
					/* 6.0.7: checkout starts on the store's own country ( Settings › Checkout's declared field ). */
					$store = self::country();
					if ( ! self::preselect_mismatch() ) {
						break;
					}
					$done = self::save( 'checkout', 'ec_option_default_country', $store );
					/* translators: %s: country */
					$message = sprintf( __( 'Checkout now starts on %s.', 'wp-easycart' ), self::country_name( $store ) );
					break;
				case 'rates':
					/* 6.0.7: the whole exchange rates list ( "EUR=0.92,GBP=0.79" ) through the declaration's sanitize ( codes, numbers, twice ). */
					$list  = array();
					$posts = isset( $_POST['rates'] ) && is_array( $_POST['rates'] ) ? wp_unslash( $_POST['rates'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part is sanitized below.
					foreach ( $posts as $row ) {
						$code = isset( $row['code'] ) ? strtoupper( sanitize_key( (string) $row['code'] ) ) : '';
						$rate = isset( $row['rate'] ) ? trim( sanitize_text_field( (string) $row['rate'] ) ) : '';
						if ( '' === $code && '' === $rate ) {
							continue;
						}
						if ( '' === $code ) {
							$done = new WP_Error( 'wp_easycart_setup_rates', __( 'Choose the currency for each rate.', 'wp-easycart' ) );
							break 2;
						}
						if ( false !== strpos( $rate, ',' ) && false === strpos( $rate, '.' ) ) {
							$rate = str_replace( ',', '.', $rate ); /* 0,92 is 0.92 */
						}
						$list[] = $code . '=' . $rate;
					}
					$done    = self::save( self::PAGE, 'ec_option_exchange_rates', implode( ',', $list ) );
					$message = $list ? __( 'Exchange rates saved.', 'wp-easycart' ) : __( 'Shoppers see every price in your currency.', 'wp-easycart' );
					break;
				case 'goal':
					$amount = self::parse_money( isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '' );
					if ( null === $amount || $amount < 0 ) {
						$done = new WP_Error( 'wp_easycart_setup_goal', __( 'Enter the amount you aim to sell each month.', 'wp-easycart' ) );
						break;
					}
					$done = self::save( self::PAGE, 'ec_option_admin_sales_goal', (string) $amount );
					break;
				case 'demo':
					$result = 'remove' === $value ? ecv2_store_details_uninstall_demo_data( array(), array() ) : ecv2_store_details_install_demo_data( array(), array() );
					if ( is_wp_error( $result ) ) {
						$done = $result;
					} else {
						$extra['reload'] = true;
						$message         = 'remove' === $value ? __( 'Sample products removed.', 'wp-easycart' ) : __( 'Sample products added.', 'wp-easycart' );
					}
					break;
				default:
					$done = new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-store' );
			}
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			if ( is_string( $done ) && '' !== $done ) {
				$extra['warning'] = $done;
			}
			wp_send_json_success( array_merge( array( 'message' => $message ), $extra ) );
		}
	}

	wp_easycart_admin_setup_store::init();

endif;
