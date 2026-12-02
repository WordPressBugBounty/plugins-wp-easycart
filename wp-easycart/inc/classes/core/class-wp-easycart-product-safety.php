<?php
/**
 * EU product safety details on the product page ( GPSR, Regulation ( EU ) 2023/988, Article 19 ).
 *
 * An online offer to consumers in the EU must show, clearly and visibly: the manufacturer's name and its postal and electronic address;
 * when the manufacturer is not in the EU, the name, postal and electronic address of the responsible person in the EU; what identifies
 * the product ( its picture, type, any other identifier ); and its warnings or safety information. A store usually sells a handful of
 * makers, so the details are entered once on the manufacturer ( ec_manufacturer: contact_address, contact_country, contact_email,
 * website, eu_rep_name, eu_rep_address, eu_rep_email ); a product adds its warnings and may name another responsible person
 * ( ec_product.safety_warnings, safety_rep: JSON name / address / email ). EC_UPGRADE_DB 133, step wpeasycart_sql_6_0_6_product_safety.
 *
 * When it shows ( setting ec_option_product_safety: '' automatic | show | hide ): automatically for a store in the EU or the EEA, or one
 * that sells there ( it kept an EU country in a ship-to list it trimmed, or shipped an order to one in the last year ). Classic draws it
 * as a "Product safety" tab ( the add-on tab hooks, so WP EasyCart Tabs and the Elementor Product Tabs widget pick it up as well );
 * Modern draws the same details as a part ( 6.1 ).
 *
 * @package wp-easycart
 * @since 6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_safety' ) ) :

	/**
	 * The product safety details.
	 */
	class wp_easycart_product_safety {

		/** The database version that holds the columns. */
		const DB = 133;

		/** The setting. */
		const OPTION = 'ec_option_product_safety';

		/** The tab's id on the product page ( data-tab-id; its panel's class is ec_details_safety_tab ). */
		const TAB = 'safety';

		/** The manufacturer columns, field => column. */
		const MAKER_COLUMNS = array(
			'address'     => 'contact_address',
			'country'     => 'contact_country',
			'email'       => 'contact_email',
			'website'     => 'website',
			'rep_name'    => 'eu_rep_name',
			'rep_address' => 'eu_rep_address',
			'rep_email'   => 'eu_rep_email',
		);

		/**
		 * Manufacturer rows read this request, by id.
		 *
		 * @var array
		 */
		private static $makers = array();

		/**
		 * Product rows read this request ( safety columns ), by id.
		 *
		 * @var array
		 */
		private static $products = array();

		/**
		 * Whether the store applies, read once a request.
		 *
		 * @var bool|null
		 */
		private static $applies = null;

		/** Hooks. */
		public static function init() {
			add_action( 'wpeasycart_addon_product_details_tab', array( __CLASS__, 'tab' ), 30, 2 );
			add_action( 'wpeasycart_addon_product_details_tab_content', array( __CLASS__, 'panel' ), 30, 2 );
			add_action( 'wpeasycart_manufacturer_updated', array( __CLASS__, 'forget' ) );
			add_action( 'wpeasycart_product_updated', array( __CLASS__, 'forget' ) );
		}

		/**
		 * The columns exist ( the 6.0.6 update ran ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * The setting: '' ( automatic ), show or hide.
		 *
		 * @return string
		 */
		public static function setting() {
			$value = (string) get_option( self::OPTION, '' );
			return in_array( $value, array( 'show', 'hide' ), true ) ? $value : '';
		}

		/**
		 * The EU and EEA countries ( the withdrawal button's list ).
		 *
		 * @return array ISO 3166-1 alpha-2 codes.
		 */
		public static function eu_countries() {
			$list = class_exists( 'wp_easycart_withdrawals' ) ? wp_easycart_withdrawals::eu_countries() : array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'EL', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO' );
			return array_values( array_unique( array_map( 'strtoupper', $list ) ) );
		}

		/**
		 * The store is in the EU or the EEA.
		 *
		 * @return bool
		 */
		public static function store_in_eu() {
			if ( class_exists( 'wp_easycart_withdrawals' ) ) {
				return wp_easycart_withdrawals::store_in_eu();
			}
			$country = class_exists( 'wp_easycart_carriers' ) ? (string) wp_easycart_carriers::store_country() : '';
			return '' !== $country && in_array( $country, self::eu_countries(), true );
		}

		/**
		 * The store sells to consumers in the EU: it kept an EU country in a ship-to list it trimmed ( every country is on by default, which
		 * says nothing ), or it shipped an order to one in the last year. Kept a day ( transient wpec_product_safety_sells_eu ).
		 *
		 * @return bool
		 */
		public static function sells_to_eu() {
			$kept = get_transient( 'wpec_product_safety_sells_eu' );
			if ( false !== $kept ) {
				return '1' === (string) $kept;
			}
			global $wpdb;
			$eu     = self::eu_countries();
			$holes  = implode( ', ', array_fill( 0, count( $eu ), '%s' ) );
			$sells  = false;
			$counts = $wpdb->get_row( 'SELECT COUNT(*) AS total, SUM( ship_to_active = 1 ) AS active FROM ec_country' );
			if ( $counts && (int) $counts->active > 0 && (int) $counts->active < (int) $counts->total ) {
				$sells = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_country WHERE ship_to_active = 1 AND iso2_cnt IN ( $holes )", $eu ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $holes is the placeholders.
			}
			if ( ! $sells ) {
				$args  = array_merge( $eu, array( gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ) ) );
				$sells = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM ec_order WHERE shipping_country IN ( $holes ) AND order_date >= %s LIMIT 1", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
			}
			set_transient( 'wpec_product_safety_sells_eu', $sells ? '1' : '0', DAY_IN_SECONDS );
			return $sells;
		}

		/**
		 * Whether product pages show the details.
		 *
		 * @return bool
		 */
		public static function applies() {
			if ( null === self::$applies ) {
				$setting = self::setting();
				if ( ! self::ready() ) {
					$applies = false;
				} elseif ( 'show' === $setting ) {
					$applies = true;
				} elseif ( 'hide' === $setting ) {
					$applies = false;
				} else {
					$applies = self::store_in_eu() || self::sells_to_eu();
				}
				/**
				 * Whether product pages show the EU product safety details.
				 *
				 * @since 6.0.6
				 * @param bool   $applies Whether they show.
				 * @param string $setting The setting ( '' automatic, show, hide ).
				 */
				self::$applies = (bool) apply_filters( 'wp_easycart_product_safety_applies', $applies, $setting );
			}
			return self::$applies;
		}

		/**
		 * Forget what was read this request ( a manufacturer or a product saved ).
		 */
		public static function forget() {
			self::$makers   = array();
			self::$products = array();
			self::$applies  = null;
		}

		/**
		 * Save a manufacturer's details ( only the fields given ): MAKER_COLUMNS keys => values, each cleaned for its kind
		 * ( 6.0.7: shared by the manufacturer editor's card and wp_easycart_catalog_writer ).
		 *
		 * @param int   $manufacturer_id Manufacturer.
		 * @param array $fields          address, country, email, website, rep_name, rep_address, rep_email.
		 * @return bool Something was written.
		 */
		public static function save_maker( $manufacturer_id, $fields ) {
			if ( ! self::ready() || ! is_array( $fields ) ) {
				return false;
			}
			$update = array();
			foreach ( self::MAKER_COLUMNS as $field => $column ) {
				if ( ! array_key_exists( $field, $fields ) ) {
					continue;
				}
				$value = trim( (string) $fields[ $field ] );
				if ( in_array( $field, array( 'address', 'rep_address' ), true ) ) {
					$value = sanitize_textarea_field( $value );
				} elseif ( in_array( $field, array( 'email', 'rep_email' ), true ) ) {
					$value = sanitize_email( $value );
				} elseif ( 'website' === $field ) {
					$value = '' === $value ? '' : esc_url_raw( preg_match( '#^https?://#i', $value ) ? $value : 'https://' . $value );
				} elseif ( 'country' === $field ) {
					$value = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $value ), 0, 2 ) );
				} else {
					$value = sanitize_text_field( $value );
				}
				$update[ $column ] = $value;
			}
			if ( ! $update ) {
				return false;
			}
			global $wpdb;
			$wpdb->update( 'ec_manufacturer', $update, array( 'manufacturer_id' => (int) $manufacturer_id ) );
			self::forget();
			return true;
		}

		/**
		 * A manufacturer's details ( name and each MAKER_COLUMNS field ), or null.
		 *
		 * @param int $manufacturer_id Manufacturer.
		 * @return array|null
		 */
		public static function maker( $manufacturer_id ) {
			$manufacturer_id = (int) $manufacturer_id;
			if ( $manufacturer_id <= 0 || ! self::ready() ) {
				return null;
			}
			if ( ! array_key_exists( $manufacturer_id, self::$makers ) ) {
				global $wpdb;
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT name, ' . implode( ', ', self::MAKER_COLUMNS ) . ' FROM ec_manufacturer WHERE manufacturer_id = %d', $manufacturer_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed column names.
				$out = null;
				if ( $row ) {
					$out = array( 'name' => trim( wp_unslash( (string) $row->name ) ) );
					foreach ( self::MAKER_COLUMNS as $field => $column ) {
						$out[ $field ] = trim( wp_unslash( (string) $row->$column ) );
					}
					$out['country'] = strtoupper( $out['country'] );
				}
				self::$makers[ $manufacturer_id ] = $out;
			}
			return self::$makers[ $manufacturer_id ];
		}

		/**
		 * A product's own safety columns and what identifies it: manufacturer_id, title, model_number, warnings, rep ( name, address, email ).
		 *
		 * @param int $product_id Product.
		 * @return array|null
		 */
		public static function product_row( $product_id ) {
			$product_id = (int) $product_id;
			if ( $product_id <= 0 || ! self::ready() ) {
				return null;
			}
			if ( ! array_key_exists( $product_id, self::$products ) ) {
				global $wpdb;
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, manufacturer_id, title, model_number, safety_warnings, safety_rep FROM ec_product WHERE product_id = %d', $product_id ) );
				$out = null;
				if ( $row ) {
					$rep = json_decode( (string) $row->safety_rep, true );
					$out = array(
						'manufacturer_id' => (int) $row->manufacturer_id,
						'title'           => trim( wp_unslash( (string) $row->title ) ),
						'model_number'    => trim( wp_unslash( (string) $row->model_number ) ),
						'warnings'        => trim( wp_unslash( (string) $row->safety_warnings ) ),
						'rep'             => self::clean_rep( is_array( $rep ) ? $rep : array() ),
					);
				}
				self::$products[ $product_id ] = $out;
			}
			return self::$products[ $product_id ];
		}

		/**
		 * A responsible person override, cleaned ( name, address, email; all empty = none ).
		 *
		 * @param array $rep Posted or saved values.
		 * @return array
		 */
		public static function clean_rep( $rep ) {
			$rep = is_array( $rep ) ? $rep : array();
			return array(
				'name'    => isset( $rep['name'] ) ? sanitize_text_field( (string) $rep['name'] ) : '',
				'address' => isset( $rep['address'] ) ? sanitize_textarea_field( (string) $rep['address'] ) : '',
				'email'   => isset( $rep['email'] ) ? sanitize_email( (string) $rep['email'] ) : '',
			);
		}

		/**
		 * The product's GTIN, from its Google attributes ( the Search & AI card ), or ''.
		 *
		 * @param int $product_id Product.
		 * @return string
		 */
		public static function gtin( $product_id ) {
			global $wpdb;
			$json = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT attribute_value FROM ec_product_google_attributes WHERE product_id = %d LIMIT 1', (int) $product_id ) );
			$data = json_decode( $json, true );
			$gtin = is_array( $data ) && isset( $data['gtin'] ) ? preg_replace( '/[^0-9]/', '', (string) $data['gtin'] ) : '';
			return in_array( strlen( (string) $gtin ), array( 8, 12, 13, 14 ), true ) ? (string) $gtin : '';
		}

		/**
		 * What the block shows for a product: manufacturer ( name, address, email, website ), responsible person ( the product's own, else
		 * the manufacturer's; name, address, email ), product ( title, sku, gtin ), warnings. Empty parts left out; null with nothing to show.
		 *
		 * @param int $product_id Product.
		 * @return array|null
		 */
		public static function details( $product_id ) {
			$row = self::product_row( $product_id );
			if ( ! $row ) {
				return null;
			}
			$maker = self::maker( $row['manufacturer_id'] );
			$out   = array(
				'manufacturer' => array(),
				'responsible'  => array(),
				'product'      => array(
					'title' => $row['title'],
					'sku'   => $row['model_number'],
					'gtin'  => self::gtin( $product_id ),
				),
				'warnings'     => $row['warnings'],
			);
			if ( $maker ) {
				$out['manufacturer'] = array_filter(
					array(
						'name'    => $maker['name'],
						'address' => $maker['address'],
						'email'   => $maker['email'],
						'website' => $maker['website'],
					),
					'strlen'
				);
			}
			$rep = array_filter( $row['rep'], 'strlen' );
			if ( ! $rep && $maker ) {
				$rep = array_filter(
					array(
						'name'    => $maker['rep_name'],
						'address' => $maker['rep_address'],
						'email'   => $maker['rep_email'],
					),
					'strlen'
				);
			}
			$out['responsible'] = $rep;
			/**
			 * The EU product safety details a product page shows.
			 *
			 * @since 6.0.6
			 * @param array $out        manufacturer, responsible, product, warnings.
			 * @param int   $product_id The product.
			 */
			$out = (array) apply_filters( 'wp_easycart_product_safety_details', $out, (int) $product_id );
			return ( empty( $out['manufacturer'] ) && empty( $out['responsible'] ) && '' === (string) $out['warnings'] ) ? null : $out;
		}

		/**
		 * What a product's details still lack for Article 19: the manufacturer, its postal or electronic address, the responsible person
		 * ( for a manufacturer outside the EU, or one whose country is not given ), their addresses.
		 *
		 * 6.0.9: `$with` reads the product as the editor shows it before a save: manufacturer_id ( the one chosen ) and rep ( the
		 * product's own responsible person as typed, cleaned by clean_rep() ).
		 *
		 * @param int   $product_id Product.
		 * @param array $with       Optional. manufacturer_id, rep.
		 * @return array Keys: maker, maker_address, maker_email, rep, rep_address, rep_email.
		 */
		public static function missing( $product_id, $with = array() ) {
			$row = self::product_row( $product_id );
			if ( ! $row ) {
				return array();
			}
			if ( isset( $with['manufacturer_id'] ) ) {
				$row['manufacturer_id'] = (int) $with['manufacturer_id'];
			}
			if ( isset( $with['rep'] ) && is_array( $with['rep'] ) ) {
				$row['rep'] = self::clean_rep( $with['rep'] );
			}
			$maker   = self::maker( $row['manufacturer_id'] );
			$missing = array();
			if ( ! $maker || '' === $maker['name'] ) {
				return array( 'maker' );
			}
			if ( '' === $maker['address'] ) {
				$missing[] = 'maker_address';
			}
			if ( '' === $maker['email'] && '' === $maker['website'] ) {
				$missing[] = 'maker_email';
			}
			$in_eu = '' !== $maker['country'] && in_array( $maker['country'], self::eu_countries(), true );
			if ( ! $in_eu ) {
				$rep = array_filter( $row['rep'], 'strlen' ) ? $row['rep'] : array(
					'name'    => $maker['rep_name'],
					'address' => $maker['rep_address'],
					'email'   => $maker['rep_email'],
				);
				if ( '' === $rep['name'] ) {
					$missing[] = 'rep';
				} else {
					if ( '' === $rep['address'] ) {
						$missing[] = 'rep_address';
					}
					if ( '' === $rep['email'] ) {
						$missing[] = 'rep_email';
					}
				}
			}
			return $missing;
		}

		/**
		 * A phrase of the product_details section, else the English.
		 *
		 * @param string $key     Phrase key.
		 * @param string $english English fallback.
		 * @return string Plain text.
		 */
		public static function text( $key, $english ) {
			$text = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( 'product_details', $key ) : '';
			$text = trim( wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
			return '' === $text ? $english : $text;
		}

		/**
		 * The words: tab, manufacturer, responsible, product, warnings, sku, gtin.
		 *
		 * @return array
		 */
		public static function words() {
			return array(
				'tab'          => self::text( 'product_details_safety_tab', 'Product safety' ),
				'manufacturer' => self::text( 'product_details_safety_manufacturer', 'Manufacturer' ),
				'responsible'  => self::text( 'product_details_safety_responsible', 'Responsible person in the EU' ),
				'product'      => self::text( 'product_details_safety_product', 'Product' ),
				'warnings'     => self::text( 'product_details_safety_warnings', 'Warnings and safety information' ),
				'sku'          => self::text( 'product_details_safety_sku', 'SKU' ),
				'gtin'         => 'GTIN',
			);
		}

		/**
		 * The details as a definition list ( one block, the same in Classic's tab and anywhere else that prints them ).
		 *
		 * @param array $details details()' answer.
		 * @param array $args    class ( the list's class ).
		 * @return string HTML.
		 */
		public static function html( $details, $args = array() ) {
			if ( ! is_array( $details ) ) {
				return '';
			}
			$words = self::words();
			$class = isset( $args['class'] ) ? (string) $args['class'] : 'ec_details_safety';
			$out   = '';
			$party = function ( $who ) {
				$parts = array();
				if ( ! empty( $who['name'] ) ) {
					$parts[] = '<span class="ec_details_safety_name">' . esc_html( $who['name'] ) . '</span>';
				}
				if ( ! empty( $who['address'] ) ) {
					$parts[] = '<span class="ec_details_safety_address">' . nl2br( esc_html( $who['address'] ) ) . '</span>';
				}
				if ( ! empty( $who['email'] ) ) {
					$parts[] = '<a class="ec_details_safety_email" href="' . esc_url( 'mailto:' . $who['email'] ) . '">' . esc_html( $who['email'] ) . '</a>';
				}
				if ( ! empty( $who['website'] ) ) {
					$url     = preg_match( '#^https?://#i', $who['website'] ) ? $who['website'] : 'https://' . $who['website'];
					$parts[] = '<a class="ec_details_safety_website" href="' . esc_url( $url ) . '" rel="noopener noreferrer" target="_blank">' . esc_html( preg_replace( '#^https?://#i', '', untrailingslashit( $who['website'] ) ) ) . '</a>';
				}
				return implode( '', $parts );
			};
			if ( ! empty( $details['manufacturer'] ) ) {
				$out .= '<div class="' . esc_attr( $class ) . '_row"><dt>' . esc_html( $words['manufacturer'] ) . '</dt><dd>' . $party( $details['manufacturer'] ) . '</dd></div>';
			}
			if ( ! empty( $details['responsible'] ) ) {
				$out .= '<div class="' . esc_attr( $class ) . '_row"><dt>' . esc_html( $words['responsible'] ) . '</dt><dd>' . $party( $details['responsible'] ) . '</dd></div>';
			}
			$ids = array();
			if ( ! empty( $details['product']['title'] ) ) {
				$ids[] = esc_html( $details['product']['title'] );
			}
			if ( ! empty( $details['product']['sku'] ) ) {
				$ids[] = esc_html( $words['sku'] . ' ' . $details['product']['sku'] );
			}
			if ( ! empty( $details['product']['gtin'] ) ) {
				$ids[] = esc_html( $words['gtin'] . ' ' . $details['product']['gtin'] );
			}
			if ( $ids ) {
				$out .= '<div class="' . esc_attr( $class ) . '_row"><dt>' . esc_html( $words['product'] ) . '</dt><dd>' . implode( ' · ', $ids ) . '</dd></div>';
			}
			if ( '' !== (string) $details['warnings'] ) {
				$out .= '<div class="' . esc_attr( $class ) . '_row"><dt>' . esc_html( $words['warnings'] ) . '</dt><dd>' . nl2br( esc_html( $details['warnings'] ) ) . '</dd></div>';
			}
			return '<dl class="' . esc_attr( $class ) . '">' . $out . '</dl>';
		}

		/**
		 * The tab's id base on the page.
		 *
		 * @param int   $product_id Product.
		 * @param mixed $rand       The tab list's id.
		 * @return string
		 */
		private static function base( $product_id, $rand ) {
			return (int) $product_id . '_' . preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $rand ) . '_' . self::TAB;
		}

		/**
		 * Action wpeasycart_addon_product_details_tab: the Product safety tab ( Classic's product page ).
		 *
		 * @param int   $product_id Product.
		 * @param mixed $rand       The tab list's id on this page.
		 */
		public static function tab( $product_id, $rand = '' ) {
			if ( ! self::applies() || ! self::details( $product_id ) ) {
				return;
			}
			$base = self::base( $product_id, $rand );
			echo '<li class="ec_details_tab ec_details_tab_' . esc_attr( (int) $product_id . '_' . preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $rand ) ) . ' ec_details_safety_tab_link" data-tab-id="' . esc_attr( self::TAB ) . '" id="' . esc_attr( 'wpec_tab_' . $base ) . '" role="tab" aria-selected="false" aria-controls="' . esc_attr( 'wpec_tabpanel_' . $base ) . '" tabindex="-1">' . esc_html( self::words()['tab'] ) . '</li>';
		}

		/**
		 * Action wpeasycart_addon_product_details_tab_content: the Product safety panel.
		 *
		 * @param int   $product_id Product.
		 * @param mixed $rand       The tab list's id on this page.
		 */
		public static function panel( $product_id, $rand = '' ) {
			if ( ! self::applies() ) {
				return;
			}
			$details = self::details( $product_id );
			if ( ! $details ) {
				return;
			}
			$base = self::base( $product_id, $rand );
			echo '<div class="ec_details_' . esc_attr( self::TAB ) . '_tab" id="' . esc_attr( 'wpec_tabpanel_' . $base ) . '" role="tabpanel" aria-labelledby="' . esc_attr( 'wpec_tab_' . $base ) . '" tabindex="0" style="display:none;"><div class="ec_details_' . esc_attr( self::TAB ) . '_content">';
			echo self::html( $details ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes every value.
			echo '</div></div>';
		}
	}

	wp_easycart_product_safety::init();

endif;
