<?php
/**
 * WP EasyCart Admin — Shipping › Carriers & labels ( 6.0.7, the shipping setup redesign's Carriers board, D9–D11 ).
 *
 * A setup page of its own ( subpage setup-carriers, the third entry of the sidebar's Shipping group ): where parcels leave from, entered
 * once for every carrier ( wp_easycart_admin_shipping_carriers::save_ship_from() ); the carrier accounts for the store's country, each
 * with its state, a test and its details in a side drawer ( the carrier's own rows of Shipping settings, drawn by the settings engine in
 * the page's Fine-tune as drawer groups, so WP EasyCart PRO's carrier fields and every on_save work as on Shipping settings ); carriers for
 * stores in other countries folded away; how you buy labels; boxes and packing ( the box library ); tracking and delivery. Beside them
 * each carrier's connection check, and Check every carrier now.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_carriers' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	/**
	 * Shipping › Carriers & labels.
	 */
	class wp_easycart_admin_setup_carriers extends wp_easycart_admin_setup_area {

		/** The declared settings page the carriers' rows belong to. */
		const PAGE = 'shipping-settings';

		/** Settings the page's switches and lists save ( do=set ). */
		const SET_KEYS = array( 'ec_option_pack_new_orders', 'ec_option_live_rates_use_boxes', 'ec_option_mark_delivered_auto', 'ec_option_orderstatus_delivered' );

		/** 6.0.8: live rates quote the box library ( WP EasyCart PRO's wp_easycart_live_parcels ). */
		const LIVE_BOXES = 'ec_option_live_rates_use_boxes';

		/** The WP EasyCart PRO that quotes the box library. */
		const LIVE_BOXES_PRO = '6.0.8';

		/** The live carriers that quote the box library. */
		const LIVE_BOX_CARRIERS = array( 'ups', 'fedex', 'dhl', 'usps' );

		/** fedex_web_services(), read once an instance. @var array|null */
		private $fedex_web_services = null;

		/** The carriers' last connection checks: carrier => status, label, note, at. */
		const CHECKS = 'wp_easycart_carrier_checks';

		/** Carrier marks, as Shipping settings draws them. */
		const MARKS = array(
			'usps'       => 'US',
			'ups'        => 'UPS',
			'fedex'      => 'FX',
			'dhl'        => 'DHL',
			'canadapost' => 'CP',
			'auspost'    => 'AP',
			'royalmail'  => 'RM',
			'fraktjakt'  => 'FJ',
		);

		public function slug() {
			return 'carriers';
		}

		public function title() {
			return __( 'Carriers & labels', 'wp-easycart' );
		}

		public function order() {
			return 22;
		}

		public function icon() {
			return 'truck';
		}

		/** A part of Shipping: the overview and Store Status list Shipping only. */
		public function parent() {
			return 'shipping';
		}

		/** The third entry of the sidebar's Shipping group, after Shipping and Rates. */
		public function group() {
			return 'shipping';
		}

		public function nav_order() {
			return 30;
		}

		public function has_page() {
			return true;
		}

		public function url() {
			return self::page_url();
		}

		/**
		 * The settings of Shipping settings' carrier sections, which this page's drawers hold: key => shipping-settings.
		 *
		 * @return array
		 */
		public static function declared_keys() {
			$out  = array();
			$page = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( 'shipping-settings' ) : false;
			foreach ( array( 'carriers', 'royal-mail', 'fraktjakt', 'ship-from', 'boxes', 'delivery' ) as $section ) {
				if ( $page && isset( $page['sections'][ $section ]['fields'] ) ) {
					foreach ( (array) $page['sections'][ $section ]['fields'] as $key => $field ) {
						if ( ! in_array( $key, wp_easycart_admin_setup_shipping::DRAWN, true ) && ! in_array( $key, wp_easycart_admin_setup_shipping::FINE, true ) ) {
							$out[ $key ] = 'shipping-settings';
						}
					}
				}
			}
			return $out;
		}

		public function borrowed_keys() {
			return self::declared_keys();
		}

		/** The page's address. */
		public static function page_url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-carriers' );
		}

		public function nav_title() {
			return $this->title();
		}

		public function crumb() {
			return ( new wp_easycart_admin_setup_shipping() )->crumb();
		}

		public function print_header_after() {
			echo wp_easycart_admin_setup_shipping::tabs_html( 'carriers' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tabs_html().
		}

		public function description() {
			return __( 'The accounts and services you ship with: where parcels leave from, which carriers can quote, how you buy labels, the boxes you pack and what tracking does.', 'wp-easycart' );
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/* ---- Reading ---- */

		/** Load the Shipping settings declaration, which defines the carrier helpers ( ecv2_shipping_* ). */
		private static function declared() {
			static $page = null;
			if ( null === $page && class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				$page = (array) wp_easycart_admin_settings_registry::page( self::PAGE );
			}
			return (array) $page;
		}

		/**
		 * The carriers the page lists: the store's country's first, then the others.
		 *
		 * @return array home ( key => name ), other ( key => name )
		 */
		public function carriers() {
			$ship = new wp_easycart_admin_setup_shipping();
			$cc   = $ship->store_country();
			$home = $ship->carriers_for( $cc );
			$all  = wp_easycart_admin_setup_shipping::CARRIERS;
			if ( 'GB' === $cc || get_option( 'ec_option_royalmail_enable' ) ) {
				$home['royalmail'] = __( 'Royal Mail', 'wp-easycart' );
			} else {
				$all['royalmail'] = __( 'Royal Mail', 'wp-easycart' );
			}
			if ( 'SE' === $cc || wp_easycart_admin_shipping_carriers::in_use( 'fraktjakt' ) ) {
				$home['fraktjakt'] = 'Fraktjakt';
			} else {
				$all['fraktjakt'] = 'Fraktjakt';
			}
			$other = array_diff_key( $all, $home );
			foreach ( array_keys( $other ) as $key ) {
				if ( ! in_array( $key, array( 'royalmail', 'fraktjakt' ), true ) && wp_easycart_admin_shipping_carriers::in_use( $key ) ) {
					$home[ $key ] = $other[ $key ];
					unset( $other[ $key ] );
				}
			}
			return array(
				'home'  => $home,
				'other' => $other,
			);
		}

		/**
		 * A carrier's state now: connected | error | incomplete | off, with its words.
		 *
		 * @param string $key Carrier.
		 * @return array state, label, note, tone ( ready | attention | todo | off )
		 */
		public function carrier_state( $key ) {
			self::declared();
			if ( 'royalmail' === $key ) {
				$on = (bool) get_option( 'ec_option_royalmail_enable' );
				return array(
					'state' => $on ? 'connected' : 'off',
					'label' => $on ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
					'note'  => $on ? __( 'Royal Mail’s published prices for each parcel. No account needed.', 'wp-easycart' ) : __( 'Switch it on to quote Royal Mail’s published prices. No account needed.', 'wp-easycart' ),
					'tone'  => $on ? 'ready' : 'off',
				);
			}
			if ( 'fraktjakt' === $key ) {
				$in = wp_easycart_admin_shipping_carriers::in_use( 'fraktjakt' );
				return array(
					'state' => $in ? 'connected' : 'off',
					'label' => $in ? __( 'Set up', 'wp-easycart' ) : __( 'Not set up', 'wp-easycart' ),
					'note'  => __( 'Prices and books each shipment with Fraktjakt, from Sweden.', 'wp-easycart' ),
					'tone'  => $in ? 'ready' : 'off',
				);
			}
			$detail = function_exists( 'ecv2_shipping_carrier_status_detail' ) ? (array) ecv2_shipping_carrier_status_detail( $key ) : array( 'status' => '' );
			$status = isset( $detail['status'] ) ? (string) $detail['status'] : '';
			$name   = isset( wp_easycart_admin_setup_shipping::CARRIERS[ $key ] ) ? wp_easycart_admin_setup_shipping::CARRIERS[ $key ] : $key;
			switch ( $status ) {
				case 'connected':
					$zip = isset( wp_easycart_admin_shipping_carriers::ORIGIN[ $key ]['zip'] ) ? wp_easycart_admin_shipping_carriers::value( wp_easycart_admin_shipping_carriers::ORIGIN[ $key ]['zip'] ) : '';
					/* translators: %s: a postcode */
					$note = '' !== $zip ? sprintf( __( 'Quotes from %s.', 'wp-easycart' ), $zip ) : __( 'Connected.', 'wp-easycart' );
					$tone = 'ready';
					break;
				case 'error':
					$note = ! empty( $detail['note'] ) ? (string) $detail['note'] : __( 'It didn’t answer the last time it was asked.', 'wp-easycart' );
					$tone = 'attention';
					break;
				case 'incomplete':
					$note = ! empty( $detail['note'] ) ? (string) $detail['note'] : __( 'Some of its details are missing.', 'wp-easycart' );
					$tone = 'todo';
					break;
				default:
					/* translators: %s: a carrier */
					$note   = sprintf( __( 'Connect %s to offer its services at checkout.', 'wp-easycart' ), $name );
					$tone   = 'off';
					$status = 'off';
					/* 6.0.8: details saved for FedEx's older Web Services, which no longer quote FedEx ( WP EasyCart PRO 6.0.8 ). */
					if ( 'fedex' === $key ) {
						$old = $this->fedex_web_services();
						if ( $old['saved'] && ! $old['api'] ) {
							$note = $old['quoting'] ? __( 'FedEx still quotes with the account details saved for its older Web Services, although it isn’t connected. Update WP EasyCart PRO, then connect the FedEx API.', 'wp-easycart' ) : __( 'Your FedEx account details are for FedEx’s older Web Services, which FedEx is retiring, so FedEx isn’t quoted. Connect the FedEx API with an API key and secret from the FedEx Developer Portal.', 'wp-easycart' );
							$tone = $old['rows'] > 0 ? 'todo' : 'off';
						}
					}
			}
			$labels = function_exists( 'ecv2_shipping_carrier_status_labels' ) ? ecv2_shipping_carrier_status_labels() : array();
			return array(
				'state' => $status,
				'label' => 'off' === $status ? __( 'Not connected', 'wp-easycart' ) : ( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ),
				'note'  => $note,
				'tone'  => $tone,
			);
		}

		/**
		 * FedEx's older Web Services details ( 6.0.8 ). WP EasyCart PRO quoted FedEx with the key, password, account and meter number saved
		 * for them while "Enable FedEx" ( the FedEx API ) was off, so FedEx showed Not connected yet its rates showed at checkout, and over
		 * 150 lb FedEx refused the cart. WP EasyCart PRO 6.0.8 quotes FedEx only through the FedEx API.
		 *
		 * @return array saved ( all four saved ), api ( Enable FedEx on ), rows ( FedEx rate rows ), quoting ( a WP EasyCart PRO older than
		 *               6.0.8 still quotes with them ).
		 */
		public function fedex_web_services() {
			global $wpdb;
			if ( null === $this->fedex_web_services ) {
				$row   = $wpdb->get_row( 'SELECT fedex_key, fedex_password, fedex_account_number, fedex_meter_number FROM ec_setting LIMIT 1' );
				$saved = (bool) $row;
				foreach ( array( 'fedex_key', 'fedex_password', 'fedex_account_number', 'fedex_meter_number' ) as $column ) {
					$saved = $saved && isset( $row->{$column} ) && '' !== trim( (string) $row->{$column} );
				}
				$api = (bool) get_option( 'ec_option_fedex_use_oauth' );
				$this->fedex_web_services = array(
					'saved'   => $saved,
					'api'     => $api,
					'rows'    => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_shippingrate WHERE is_fedex_based = 1' ),
					'quoting' => $saved && ! $api && defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) && version_compare( WP_EASYCART_ADMIN_PRO_VERSION, '6.0.8', '<' ),
				);
			}
			return $this->fedex_web_services;
		}

		/**
		 * The Worth a look item for those details ( the Shipping page and the Settings home ): live rates in use, FedEx services on Rates, the
		 * older details saved and the FedEx API not connected; null otherwise.
		 *
		 * @return array|null id, signature, tone, title, text, fix_label, fix_url.
		 */
		public function fedex_web_services_advice() {
			$old = $this->fedex_web_services();
			if ( ! $old['saved'] || $old['api'] || $old['rows'] <= 0 || ! $this->live_used() ) {
				return null;
			}
			if ( $old['quoting'] ) {
				return array(
					'id'        => 'fedex_web_services',
					'signature' => 'quoting',
					'tone'      => 'warn',
					'title'     => __( 'FedEx quotes although it isn’t connected', 'wp-easycart' ),
					'text'      => __( 'WP EasyCart PRO still quotes FedEx with the account details saved for FedEx’s older Web Services, which FedEx is retiring. Update WP EasyCart PRO, then connect the FedEx API on Carriers & labels, or remove the FedEx services on Rates.', 'wp-easycart' ),
					'fix_label' => __( 'Update WP EasyCart PRO', 'wp-easycart' ),
					'fix_url'   => admin_url( 'plugins.php' ),
				);
			}
			return array(
				'id'        => 'fedex_web_services',
				'signature' => 'off',
				'tone'      => 'warn',
				'title'     => __( 'FedEx rates are off until you connect the FedEx API', 'wp-easycart' ),
				/* translators: %s: number of FedEx services */
				'text'      => sprintf( _n( 'Your store has account details for FedEx’s older Web Services, which FedEx is retiring. FedEx is quoted only through the FedEx API now, so your %s FedEx service doesn’t show at checkout. Connect the FedEx API, or remove the FedEx service on Rates.', 'Your store has account details for FedEx’s older Web Services, which FedEx is retiring. FedEx is quoted only through the FedEx API now, so your %s FedEx services don’t show at checkout. Connect the FedEx API, or remove the FedEx services on Rates.', $old['rows'], 'wp-easycart' ), number_format_i18n( $old['rows'] ) ),
				'fix_label' => __( 'Connect FedEx', 'wp-easycart' ),
				'fix_url'   => self::page_url() . '#ecsc_carrier_fedex',
			);
		}

		/** The carriers' last connection checks. */
		public static function checks() {
			$saved = get_option( self::CHECKS, array() );
			return is_array( $saved ) ? $saved : array();
		}

		/**
		 * Ask a carrier again ( its connection check ) and keep the answer.
		 *
		 * @param string $key Carrier.
		 * @return array status, label, note, at
		 */
		public static function test( $key ) {
			self::declared();
			$name   = isset( wp_easycart_admin_shipping_carriers::NAMES[ $key ] ) ? wp_easycart_admin_shipping_carriers::NAMES[ $key ] : $key;
			$detail = function_exists( 'ecv2_shipping_carrier_status_detail' ) ? (array) ecv2_shipping_carrier_status_detail( $key, true ) : array();
			$status = isset( $detail['status'] ) ? (string) $detail['status'] : '';
			$note   = isset( $detail['note'] ) ? (string) $detail['note'] : '';
			if ( '' === $status ) {
				$note = __( 'WP EasyCart PRO checks the connection once its details are filled in.', 'wp-easycart' );
			} elseif ( 'connected' === $status && '' === $note ) {
				/* translators: %s: carrier */
				$note = sprintf( __( '%s answered. It can quote at checkout.', 'wp-easycart' ), $name );
			}
			$out            = array(
				'status' => $status,
				'label'  => isset( $detail['label'] ) ? (string) $detail['label'] : '',
				'note'   => $note,
				'at'     => time(),
			);
			$checks         = self::checks();
			$checks[ $key ] = $out;
			update_option( self::CHECKS, $checks, false );
			return $out;
		}

		/** Whether live rates are the way shoppers pay. */
		private function live_used() {
			$state = wp_easycart_shipping_test::state();
			return $state['on'] && 'live' === $state['method'];
		}

		/** The label service in use: an active extension's name, or '' for the carrier's website. */
		private function label_service() {
			foreach ( array(
				'shippo'      => 'Shippo',
				'shipstation' => 'ShipStation',
				'stamps'      => 'Stamps.com',
			) as $slug => $name ) {
				if ( class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( $slug ) ) {
					return $name;
				}
			}
			return '';
		}

		/* ---- Summary and Worth a look ---- */

		public function summary() {
			$from      = wp_easycart_admin_shipping_carriers::ship_from();
			$carriers  = $this->carriers();
			$connected = array();
			$waiting   = array();
			$broken    = array();
			foreach ( $carriers['home'] as $key => $name ) {
				$state = $this->carrier_state( $key );
				if ( 'connected' === $state['state'] ) {
					$connected[] = $name;
				} elseif ( 'error' === $state['state'] ) {
					$broken[] = $name;
				} elseif ( ! in_array( $key, array( 'royalmail', 'fraktjakt' ), true ) ) {
					$waiting[] = $name;
				}
			}
			$place = array_filter( array( $from['city'], $from['state'] ) );
			if ( '' === $from['zip'] ) {
				$sentence = __( 'Where parcels leave from isn’t set yet.', 'wp-easycart' );
			} else {
				/* translators: %s: a place, such as Columbus, OH */
				$sentence = sprintf( __( 'Parcels leave from %s.', 'wp-easycart' ), $place ? implode( ', ', $place ) : $from['zip'] );
			}
			if ( $connected ) {
				/* translators: %s: carriers */
				$sentence .= ' ' . sprintf( _n( '%s is connected', '%s are connected', count( $connected ), 'wp-easycart' ), $this->join( $connected ) );
				/* translators: %s: carriers */
				$sentence .= $waiting ? '; ' . sprintf( __( '%s can quote once you connect them.', 'wp-easycart' ), $this->join( $waiting ) ) : '.';
			} elseif ( $waiting ) {
				/* translators: %s: carriers */
				$sentence .= ' ' . sprintf( __( 'No carrier is connected; %s can quote once you connect them.', 'wp-easycart' ), $this->join( $waiting ) );
			}
			$service = $this->label_service();
			/* translators: %s: a label service, such as Shippo */
			$line   = '' !== $service ? sprintf( __( 'You buy labels with %s.', 'wp-easycart' ), $service ) : __( 'You buy labels on the carrier’s website and add tracking numbers on the order screen.', 'wp-easycart' );
			$status = 'ready';
			if ( $broken ) {
				$status = 'attention';
			} elseif ( $this->live_used() && ! $connected ) {
				$status = '' === $from['zip'] ? 'todo' : 'attention';
			}
			return array(
				'status'   => $status,
				'sentence' => $sentence,
				'lines'    => array( $line ),
				'action'   => array(),
			);
		}

		public function worth() {
			$out = array();
			foreach ( $this->carriers()['home'] as $key => $name ) {
				$state = $this->carrier_state( $key );
				if ( 'error' === $state['state'] ) {
					$out[] = array(
						'id'        => 'carrier_error_' . $key,
						'signature' => md5( $state['note'] ),
						'tone'      => 'bad',
						/* translators: %s: a carrier */
						'title'     => sprintf( __( '%s isn’t connecting', 'wp-easycart' ), $name ),
						'text'      => $state['note'],
						'fix_label' => __( 'Check its details', 'wp-easycart' ),
						'fix_url'   => self::page_url() . '#ecsc_carrier_' . $key,
					);
				}
			}
			if ( $this->live_used() && '' === wp_easycart_admin_shipping_carriers::ship_from()['zip'] ) {
				$out[] = array(
					'id'        => 'carrier_ship_from',
					'signature' => 'none',
					'tone'      => 'warn',
					'title'     => __( 'Where parcels leave from isn’t set', 'wp-easycart' ),
					'text'      => __( 'Live rates are quoted from it.', 'wp-easycart' ),
					'fix_label' => __( 'Enter it', 'wp-easycart' ),
					'fix_url'   => self::page_url() . '#ecsc_origin',
				);
			}
			return $out;
		}

		/* ---- The page ---- */

		public function render_page() {
			$this->print_origin();
			$this->print_accounts();
			$this->print_labels();
			$this->print_boxes();
			$this->print_delivery();
		}

		/** Where do parcels leave from? */
		private function print_origin() {
			$from  = wp_easycart_admin_shipping_carriers::ship_from();
			$users = wp_easycart_admin_shipping_carriers::users();
			$names = wp_easycart_admin_shipping_carriers::countries();
			?>
			<section class="ecsu-card" id="ecsc_origin_card" aria-labelledby="ecsc_origin_title">
				<div class="ecsu-card-head">
					<h2 id="ecsc_origin_title"><?php esc_html_e( 'Where do parcels leave from?', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Entered once for every carrier. A carrier can keep a different address in its own details.', 'wp-easycart' ); ?></p>
				</div>
				<form class="ecsc-origin" id="ecsc_origin" novalidate>
					<label class="ecsc-wide" for="ecsc_origin_street"><span><?php esc_html_e( 'Street address', 'wp-easycart' ); ?></span><input type="text" class="ecv2-input" id="ecsc_origin_street" name="street" value="<?php echo esc_attr( $from['street'] ); ?>" autocomplete="street-address"></label>
					<label for="ecsc_origin_city"><span><?php esc_html_e( 'City', 'wp-easycart' ); ?></span><input type="text" class="ecv2-input" id="ecsc_origin_city" name="city" value="<?php echo esc_attr( $from['city'] ); ?>" autocomplete="address-level2"></label>
					<label for="ecsc_origin_state"><span><?php esc_html_e( 'State or region', 'wp-easycart' ); ?></span><input type="text" class="ecv2-input" id="ecsc_origin_state" name="state" value="<?php echo esc_attr( $from['state'] ); ?>" autocomplete="address-level1"></label>
					<label for="ecsc_origin_zip"><span><?php esc_html_e( 'Postcode', 'wp-easycart' ); ?></span><input type="text" class="ecv2-input" id="ecsc_origin_zip" name="zip" value="<?php echo esc_attr( $from['zip'] ); ?>" autocomplete="postal-code" required></label>
					<label for="ecsc_origin_country"><span><?php esc_html_e( 'Country', 'wp-easycart' ); ?></span>
						<select class="ecv2-input" id="ecsc_origin_country" name="country">
							<?php foreach ( $names as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"<?php selected( $code, $from['country'] ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<div class="ecsc-wide ecsc-origin-go">
						<span class="ecsc-users" id="ecsc_users">
							<?php
							if ( $users['uses'] ) {
								/* translators: %s: carriers */
								echo esc_html( sprintf( __( 'Used by %s.', 'wp-easycart' ), wp_easycart_shipping_test::join( $users['uses'] ) ) ) . ' ';
							}
							foreach ( $users['own'] as $name => $zip ) {
								/* translators: 1: carrier, 2: a postcode */
								echo esc_html( sprintf( __( '%1$s keeps its own ( %2$s ).', 'wp-easycart' ), $name, $zip ) ) . ' ';
							}
							if ( ! $users['uses'] && ! $users['own'] ) {
								esc_html_e( 'No carrier is set up yet. Each carrier you connect starts from this address.', 'wp-easycart' );
							}
							?>
						</span>
						<button type="submit" class="ecv2-btn ecv2-btn-primary" id="ecsc_origin_save"><?php esc_html_e( 'Save', 'wp-easycart' ); ?></button>
					</div>
				</form>
			</section>
			<?php
		}

		/** Carrier accounts: the store's country's carriers, then the rest folded away. */
		private function print_accounts() {
			$carriers = $this->carriers();
			?>
			<section class="ecsu-card" id="ecsc_accounts" aria-labelledby="ecsc_accounts_title">
				<div class="ecsu-card-head">
					<h2 id="ecsc_accounts_title"><?php esc_html_e( 'Carrier accounts', 'wp-easycart' ); ?></h2>
					<p>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: a link to Rates */
								__( 'Connect the carriers you ship with, then pick their services on %s. With Shippo or ShipStation you need none of these.', 'wp-easycart' ),
								'<a href="' . esc_url( wp_easycart_admin_setup_shipping::rates_url() ) . '">' . esc_html__( 'Rates', 'wp-easycart' ) . '</a>'
							),
							array( 'a' => array( 'href' => array() ) )
						);
						?>
					</p>
				</div>
				<ul class="ecsc-carriers">
					<?php foreach ( $carriers['home'] as $key => $name ) : ?>
						<?php $this->print_carrier( $key, $name ); ?>
					<?php endforeach; ?>
				</ul>
				<?php if ( $carriers['other'] ) : ?>
					<details class="ecsc-others">
						<summary><?php esc_html_e( 'Carriers for stores in other countries', 'wp-easycart' ); ?> <span><?php echo esc_html( implode( ', ', $carriers['other'] ) ); ?></span></summary>
						<p class="ecsu-note"><?php esc_html_e( 'They quote parcels that leave from their own country.', 'wp-easycart' ); ?></p>
						<ul class="ecsc-carriers">
							<?php foreach ( $carriers['other'] as $key => $name ) : ?>
								<?php $this->print_carrier( $key, $name ); ?>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
			</section>
			<?php
		}

		/**
		 * One carrier's row: its mark, state, note, Details or Connect, and Test.
		 *
		 * @param string $key  Carrier.
		 * @param string $name Name.
		 */
		private function print_carrier( $key, $name ) {
			$state  = $this->carrier_state( $key );
			$lock   = 'royalmail' === $key ? $this->pro_lock( function_exists( 'ecv2_shipping_royalmail_min_version' ) ? ecv2_shipping_royalmail_min_version() : '' ) : $this->pro_lock();
			$checks = self::checks();
			$check  = isset( $checks[ $key ] ) ? $checks[ $key ] : null;
			$open   = 'connected' === $state['state'] ? __( 'Details', 'wp-easycart' ) : __( 'Connect', 'wp-easycart' );
			if ( 'royalmail' === $key || 'fraktjakt' === $key ) {
				$open = 'connected' === $state['state'] ? __( 'Details', 'wp-easycart' ) : __( 'Set up', 'wp-easycart' );
			}
			?>
			<li class="ecsc-carrier is-<?php echo esc_attr( $state['tone'] ); ?>" id="ecsc_carrier_<?php echo esc_attr( $key ); ?>" data-carrier="<?php echo esc_attr( $key ); ?>">
				<span class="ecsh-mark ecsh-mark-<?php echo esc_attr( $key ); ?>" aria-hidden="true"><?php echo esc_html( self::MARKS[ $key ] ); ?></span>
				<span class="ecsc-carrier-text">
					<span class="ecsc-carrier-name"><b><?php echo esc_html( $name ); ?></b>
						<?php if ( '' !== $lock ) : ?>
							<span class="ecsu-plan"><?php echo esc_html( $this->plan_words( 'pro' ) ); ?></span>
						<?php else : ?>
							<span class="ecsu-chip is-<?php echo esc_attr( $state['tone'] ); ?>"><?php echo esc_html( $state['label'] ); ?></span>
						<?php endif; ?>
					</span>
					<span class="ecsc-carrier-note"><?php echo esc_html( $state['note'] ); ?></span>
					<?php if ( $check && '' === $lock ) : ?>
						<?php /* translators: 1: what the carrier answered, 2: when */ ?>
						<span class="ecsc-carrier-check is-<?php echo esc_attr( '' !== $check['status'] ? $check['status'] : 'none' ); ?>" role="status"><?php echo esc_html( sprintf( __( '%1$s Checked %2$s ago.', 'wp-easycart' ), $check['note'] === $state['note'] ? '' : $check['note'], human_time_diff( (int) $check['at'] ) ) ); ?></span>
					<?php endif; ?>
				</span>
				<span class="ecsc-carrier-act">
					<?php if ( 'pro' === $lock ) : ?>
						<button type="button" class="ecv2-btn" onclick="<?php echo esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'default', 'live' ) : '' ); ?>"><?php echo esc_html( $this->pro_button_words() ); ?></button>
					<?php elseif ( 'update' === $lock ) : ?>
						<a class="ecv2-btn" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update WP EasyCart PRO', 'wp-easycart' ); ?></a>
					<?php else : ?>
						<?php if ( in_array( $state['state'], array( 'connected', 'error', 'incomplete' ), true ) && ! in_array( $key, array( 'royalmail', 'fraktjakt' ), true ) ) : ?>
							<?php /* translators: %s: a carrier */ ?>
							<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecsc_test_<?php echo esc_attr( $key ); ?>" data-ecsc-test="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Test the connection to %s', 'wp-easycart' ), $name ) ); ?>"><?php esc_html_e( 'Test', 'wp-easycart' ); ?></button>
						<?php endif; ?>
						<?php /* translators: %s: a carrier */ ?>
						<button type="button" class="ecv2-btn ecv2-btn-sm<?php echo 'connected' === $state['state'] ? '' : ' ecv2-btn-primary'; ?>" id="ecsc_open_<?php echo esc_attr( $key ); ?>" data-ecsu-open="ecst_group_<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( sprintf( '%s: %s', $open, $name ) ); ?>"><?php echo esc_html( $open ); ?></button>
					<?php endif; ?>
				</span>
			</li>
			<?php
		}

		/** How do you buy labels? */
		private function print_labels() {
			?>
			<section class="ecsu-card" id="ecsc_labels" aria-labelledby="ecsc_labels_title">
				<div class="ecsu-card-head">
					<h2 id="ecsc_labels_title"><?php esc_html_e( 'How do you buy labels?', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Separate from what checkout charges. Some services do both.', 'wp-easycart' ); ?></p>
				</div>
				<?php ( new wp_easycart_admin_setup_shipping() )->print_labels_list(); ?>
			</section>
			<?php
		}

		/** Boxes and packing: the switches, the box library and the products without a size. */
		private function print_boxes() {
			global $wpdb;
			$sizes = (int) $wpdb->get_var( 'SELECT COUNT( product_id ) FROM ec_product WHERE activate_in_store = 1 AND is_shippable = 1 AND width <= 1 AND height <= 1 AND length <= 1' );
			?>
			<section class="ecsu-card" id="ecsc_boxes" aria-labelledby="ecsc_boxes_title">
				<div class="ecsc-card-row">
					<div class="ecsu-card-head">
						<h2 id="ecsc_boxes_title"><?php esc_html_e( 'Boxes and packing', 'wp-easycart' ); ?></h2>
						<p><?php esc_html_e( 'Orders are split into packages from your boxes, and a label is bought for each package. Live rates can quote the same boxes.', 'wp-easycart' ); ?></p>
					</div>
				</div>
				<?php wp_easycart_admin_setup_shipping::switch_row( 'ec_option_pack_new_orders', __( 'Pack new orders into boxes', 'wp-easycart' ), __( 'Each new order is split into packages when it is placed; older orders are packed the first time you open them.', 'wp-easycart' ), '', true ); ?>
				<?php $this->print_live_boxes(); ?>
				<?php
				if ( class_exists( 'wp_easycart_admin_packages' ) ) {
					wp_easycart_admin_packages::render_boxes();
				}
				?>
				<?php if ( $sizes > 0 ) : ?>
					<?php /* translators: %s: number of products */ ?>
					<p class="ecsu-note"><?php echo esc_html( sprintf( _n( '%s product has no size, so it’s packed by weight alone.', '%s products have no size, so they’re packed by weight alone.', $sizes, 'wp-easycart' ), number_format_i18n( $sizes ) ) ); ?> <a class="ecsu-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ) ); ?>"><?php esc_html_e( 'Add sizes', 'wp-easycart' ); ?></a></p>
				<?php endif; ?>
			</section>
			<?php
		}

		/**
		 * Live rates and the box library now ( 6.0.8 ).
		 *
		 * @return array lock ( '' | pro | update ), on ( the switch ), boxes ( active boxes ), live ( live rates are how shoppers pay and
		 *               UPS, FedEx, DHL or USPS is set up ), carriers ( their names ), separate ( Quote each item as its own parcel ).
		 */
		public function live_boxes() {
			$carriers = array();
			if ( $this->live_used() ) {
				foreach ( self::LIVE_BOX_CARRIERS as $key ) {
					$state = $this->carrier_state( $key );
					if ( 'off' !== $state['state'] && isset( wp_easycart_admin_setup_shipping::CARRIERS[ $key ] ) ) {
						$carriers[] = wp_easycart_admin_setup_shipping::CARRIERS[ $key ];
					}
				}
			}
			$boxes = ( class_exists( 'wp_easycart_packages' ) && wp_easycart_packages::ready() ) ? count( wp_easycart_packages::boxes() ) : 0;
			return array(
				'lock'     => $this->pro_lock( self::LIVE_BOXES_PRO ),
				'on'       => (bool) get_option( self::LIVE_BOXES ),
				'boxes'    => $boxes,
				'live'     => (bool) $carriers,
				'carriers' => $carriers,
				'separate' => (bool) get_option( 'ec_option_ship_items_seperately' ),
			);
		}

		/**
		 * What the store should know about live rates and its boxes, as a Worth a look item ( the Shipping page and the Settings home
		 * show it ): null while there is nothing to say ( live rates not in use, or already quoting the boxes ).
		 *
		 * @return array|null id, signature, tone, title, text, fix_label, fix_url.
		 */
		public function live_boxes_advice() {
			$live = $this->live_boxes();
			if ( ! $live['live'] || 'pro' === $live['lock'] ) {
				return null;
			}
			$base = array(
				'id'        => 'live_rates_boxes',
				'signature' => ( '' !== $live['lock'] ? $live['lock'] : ( $live['on'] ? 'on' : 'off' ) ) . ':' . ( $live['boxes'] > 0 ? 'boxes' : 'none' ),
				'fix_url'   => self::page_url() . '#ecsc_boxes',
			);
			if ( 'update' === $live['lock'] ) {
				return array_merge(
					$base,
					array(
						'tone'      => 'warn',
						'title'     => __( 'Update WP EasyCart PRO for big orders', 'wp-easycart' ),
						'text'      => __( 'The update keeps every live rate parcel within the carrier’s weight and size limits, so heavy carts get rates, and lets live rates quote your boxes.', 'wp-easycart' ),
						'fix_label' => __( 'Update WP EasyCart PRO', 'wp-easycart' ),
						'fix_url'   => admin_url( 'plugins.php' ),
					)
				);
			}
			if ( $live['on'] && $live['boxes'] > 0 ) {
				return null;
			}
			if ( $live['on'] ) {
				return array_merge(
					$base,
					array(
						'tone'      => 'warn',
						'title'     => __( 'Live rates have no boxes to quote', 'wp-easycart' ),
						'text'      => __( 'Use your boxes for live rates is on, but your box library is empty, so carriers still get parcels stacked from every item. Add the boxes you ship in.', 'wp-easycart' ),
						'fix_label' => __( 'Add your boxes', 'wp-easycart' ),
					)
				);
			}
			if ( $live['boxes'] > 0 ) {
				return array_merge(
					$base,
					array(
						'tone'      => 'info',
						'title'     => __( 'Quote live rates with your boxes', 'wp-easycart' ),
						/* translators: %s: carriers, such as UPS and FedEx */
						'text'      => sprintf( _n( '%s quotes one parcel stacked from every item in the cart. Turn on Use your boxes for live rates so it quotes the boxes you pack, for prices closer to what your labels cost.', '%s quote one parcel stacked from every item in the cart. Turn on Use your boxes for live rates so they quote the boxes you pack, for prices closer to what your labels cost.', count( $live['carriers'] ), 'wp-easycart' ), wp_easycart_shipping_test::join( $live['carriers'] ) ),
						'fix_label' => __( 'Turn it on', 'wp-easycart' ),
						'fix_url'   => self::page_url() . '&highlight=' . self::LIVE_BOXES,
					)
				);
			}
			return array_merge(
				$base,
				array(
					'tone'      => 'info',
					'title'     => __( 'Better live rates for big orders', 'wp-easycart' ),
					/* translators: %s: carriers, such as UPS and FedEx */
					'text'      => sprintf( _n( '%s quotes one parcel stacked from every item in the cart. Add the boxes you ship in and turn on Use your boxes for live rates, so each box is quoted at its real size and weight.', '%s quote one parcel stacked from every item in the cart. Add the boxes you ship in and turn on Use your boxes for live rates, so each box is quoted at its real size and weight.', count( $live['carriers'] ), 'wp-easycart' ), wp_easycart_shipping_test::join( $live['carriers'] ) ),
					'fix_label' => __( 'Add your boxes', 'wp-easycart' ),
				)
			);
		}

		/** Use your boxes for live rates: the switch ( or its plan ), and what it does for this store now. */
		private function print_live_boxes() {
			$live  = $this->live_boxes();
			$label = __( 'Use your boxes for live rates', 'wp-easycart' );
			$tip   = __( 'UPS, FedEx, DHL and USPS quote each box the cart packs into, at the box’s size and weight, instead of one parcel stacked from every item.', 'wp-easycart' );
			echo '<div class="ecsc-livebox" id="ecsc_livebox" data-ecsu-key="' . esc_attr( self::LIVE_BOXES ) . '">';
			if ( '' === $live['lock'] ) {
				wp_easycart_admin_setup_shipping::switch_row( self::LIVE_BOXES, $label, $tip );
			} else {
				echo '<div class="ecpr-sw is-locked"><span class="ecst-toggle is-disabled" aria-hidden="true"></span><span class="ecpr-sw-text"><b>' . esc_html( $label ) . ' <span class="ecpr-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span></b><span class="ecpr-tip">' . esc_html( $tip ) . '</span></span>';
				if ( 'update' === $live['lock'] ) {
					echo '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update WP EasyCart PRO', 'wp-easycart' ) . '</a>';
				} else {
					echo '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'default', 'live' ) : '' ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
				}
				echo '</div>';
			}
			$note = $this->live_boxes_note( $live );
			if ( $note ) {
				$mark = array(
					'on'   => '✓',
					'warn' => '!',
					'tip'  => 'i',
				);
				echo '<div class="ecsc-livebox-note is-' . esc_attr( $note['tone'] ) . '" id="ecsc_livebox_note" role="note">';
				echo '<p class="ecsc-livebox-title"><span class="ecsc-livebox-mark" aria-hidden="true">' . esc_html( $mark[ $note['tone'] ] ) . '</span><b>' . esc_html( $note['title'] ) . '</b></p>';
				foreach ( $note['lines'] as $line ) {
					echo '<p class="ecsc-livebox-text">' . esc_html( $line ) . '</p>';
				}
				echo '</div>';
			}
			echo '</div>';
		}

		/**
		 * The note under Use your boxes for live rates.
		 *
		 * @param array $live live_boxes().
		 * @return array|null tone ( on | tip | warn ), title, lines.
		 */
		private function live_boxes_note( $live ) {
			$carriers = $live['carriers'] ? wp_easycart_shipping_test::join( $live['carriers'] ) : __( 'Live carriers', 'wp-easycart' );
			$many     = $live['carriers'] ? count( $live['carriers'] ) : 2;
			if ( 'update' === $live['lock'] ) {
				if ( ! $live['live'] ) {
					return null;
				}
				return array(
					'tone'  => 'warn',
					'title' => __( 'Update WP EasyCart PRO', 'wp-easycart' ),
					'lines' => array( __( 'The update keeps every live rate parcel within the carrier’s weight and size limits, so heavy carts get rates, and lets live rates quote your boxes.', 'wp-easycart' ) ),
				);
			}
			if ( '' !== $live['lock'] ) {
				return null;
			}
			if ( $live['on'] && $live['boxes'] > 0 ) {
				if ( ! $live['live'] ) {
					return null;
				}
				/* translators: %s: carriers, such as UPS and FedEx */
				$lines = array( sprintf( _n( '%s quotes each cart packed the way orders are: a product’s own box, items that ship separately, then the smallest boxes that hold the rest. Items no box takes are quoted as parcels within the carrier’s limits.', '%s quote each cart packed the way orders are: a product’s own box, items that ship separately, then the smallest boxes that hold the rest. Items no box takes are quoted as parcels within the carrier’s limits.', $many, 'wp-easycart' ), $carriers ) );
				if ( $live['separate'] ) {
					$lines[] = __( 'Quote each item as its own parcel is on in Shipping; while your boxes are used, live rates quote them instead.', 'wp-easycart' );
				}
				return array(
					'tone'  => 'on',
					'title' => __( 'Live rates quote your boxes', 'wp-easycart' ),
					'lines' => $lines,
				);
			}
			if ( $live['on'] ) {
				return array(
					'tone'  => 'warn',
					'title' => __( 'Add your boxes', 'wp-easycart' ),
					'lines' => array( __( 'Your box library is empty, so live rates still get parcels stacked from every item, each within the carrier’s weight and size limits. Add the boxes you ship in below.', 'wp-easycart' ) ),
				);
			}
			if ( ! $live['live'] ) {
				return null;
			}
			if ( $live['boxes'] > 0 ) {
				return array(
					'tone'  => 'tip',
					'title' => __( 'Quote the boxes you ship', 'wp-easycart' ),
					/* translators: %s: carriers, such as UPS and FedEx */
					'lines' => array( sprintf( _n( 'Your boxes are set up. Turn this on and %s quotes the boxes an order packs into, so heavy and bulky carts get prices closer to what their labels cost.', 'Your boxes are set up. Turn this on and %s quote the boxes an order packs into, so heavy and bulky carts get prices closer to what their labels cost.', $many, 'wp-easycart' ), $carriers ) ),
				);
			}
			return array(
				'tone'  => 'tip',
				'title' => __( 'Better rates for big orders', 'wp-easycart' ),
				/* translators: %s: carriers, such as UPS and FedEx */
				'lines' => array( sprintf( _n( '%s quotes one parcel stacked from every item, split only to stay within its limits. Add the boxes you ship in below, then turn this on so it quotes real boxes.', '%s quote one parcel stacked from every item, split only to stay within each carrier’s limits. Add the boxes you ship in below, then turn this on so carriers quote real boxes.', $many, 'wp-easycart' ), $carriers ) ),
			);
		}

		/**
		 * The label services whose tracking marks orders delivered ( they call wp_easycart_shipments::track() ): Shippo, ShipStation and
		 * Stamps.com, each active | installed ( switched off ) | missing. Stamps.com is listed for a store outside the US only once it
		 * is installed, as How do you buy labels? lists it.
		 *
		 * @return array slug => name, state, url ( its card on Extensions, or its own page when active )
		 */
		public static function delivery_trackers() {
			$cc  = class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
			$ext = class_exists( 'wp_easycart_admin_extensions' );
			$out = array();
			foreach ( array(
				'shippo'      => 'Shippo',
				'shipstation' => 'ShipStation',
				'stamps'      => 'Stamps.com',
			) as $slug => $name ) {
				$installed = $ext && '' !== wp_easycart_admin_extensions::installed( $slug );
				$state     = ! $installed ? 'missing' : ( wp_easycart_admin_extensions::is_active( $slug ) ? 'active' : 'installed' );
				if ( 'stamps' === $slug && 'missing' === $state && '' !== $cc && 'US' !== $cc ) {
					continue;
				}
				$out[ $slug ] = array(
					'name'  => $name,
					'state' => $state,
					'url'   => ! $ext ? admin_url( 'admin.php?page=wp-easycart-extensions' ) : ( 'active' === $state ? wp_easycart_admin_extensions::url( $slug ) : wp_easycart_admin_extensions::url() . '#ecext-' . $slug ),
				);
			}
			return $out;
		}

		/**
		 * A list in words with "or" ( Shippo, ShipStation or Stamps.com ).
		 *
		 * @param array $items Words.
		 * @return string
		 */
		private static function or_list( $items ) {
			$items = array_values( array_filter( array_map( 'strval', (array) $items ), 'strlen' ) );
			if ( count( $items ) < 2 ) {
				return implode( '', $items );
			}
			$last = array_pop( $items );
			/* translators: 1: a list, 2: its last item */
			return sprintf( __( '%1$s or %2$s', 'wp-easycart' ), implode( __( ', ', 'wp-easycart' ), $items ), $last );
		}

		/**
		 * Tracking and delivery ( 6.0.7 review, Matt: it needs Shippo, ShipStation or Stamps.com, and that was only in the fine print ): which
		 * of them is active comes first; with none, the switch is drawn off and disabled ( its saved value kept ) and says it does nothing,
		 * how orders are marked delivered instead, and links to Extensions. The Delivered status is shown either way: Mark delivered on the
		 * order screen uses it too.
		 */
		private function print_delivery() {
			self::declared();
			$current  = (string) get_option( 'ec_option_orderstatus_delivered', '' );
			$options  = function_exists( 'ecv2_shipping_status_options' ) ? (array) ecv2_shipping_status_options() : array();
			$trackers = self::delivery_trackers();
			$names    = array();
			$active   = array();
			foreach ( $trackers as $tracker ) {
				$names[] = $tracker['name'];
				if ( 'active' === $tracker['state'] ) {
					$active[] = $tracker['name'];
				}
			}
			$either = self::or_list( $names );
			$words  = array(
				'active'    => __( 'Active, reports deliveries', 'wp-easycart' ),
				'installed' => __( 'Installed, but switched off', 'wp-easycart' ),
				'missing'   => __( 'Not installed', 'wp-easycart' ),
			);
			$links  = array(
				'active'    => __( 'Open', 'wp-easycart' ),
				'installed' => __( 'Turn it on', 'wp-easycart' ),
				'missing'   => __( 'Learn more', 'wp-easycart' ),
			);
			?>
			<section class="ecsu-card" id="ecsc_delivery" aria-labelledby="ecsc_delivery_title" data-ecsu-key="ec_option_mark_delivered_auto ec_option_orderstatus_delivered">
				<div class="ecsu-card-head">
					<h2 id="ecsc_delivery_title"><?php esc_html_e( 'Tracking and delivery', 'wp-easycart' ); ?></h2>
					<?php /* translators: %s: label services, such as Shippo, ShipStation and Stamps.com */ ?>
					<p><?php echo esc_html( sprintf( __( 'Orders are marked delivered on their own only when %s tracks the packages. Orders you ship any other way are marked delivered on their order screen.', 'wp-easycart' ), $either ) ); ?></p>
				</div>
				<div class="ecsc-trackers <?php echo $active ? 'is-on' : 'is-none'; ?>" id="ecsc_trackers" data-active="<?php echo esc_attr( count( $active ) ); ?>"<?php echo $active ? '' : ' role="note"'; ?>>
					<?php if ( $active ) : ?>
						<?php /* translators: %s: active label services, such as Shippo */ ?>
						<p class="ecsc-trackers-title"><span class="ecsc-trackers-mark" aria-hidden="true">✓</span><b><?php echo esc_html( sprintf( _n( '%s reports deliveries for you', '%s report deliveries for you', count( $active ), 'wp-easycart' ), wp_easycart_shipping_test::join( $active ) ) ); ?></b></p>
						<p class="ecsc-trackers-text"><?php esc_html_e( 'When its tracking says every package on a paid order arrived, the order moves to the status below.', 'wp-easycart' ); ?></p>
					<?php else : ?>
						<?php /* translators: %s: label services, such as Shippo, ShipStation or Stamps.com */ ?>
						<p class="ecsc-trackers-title"><span class="ecsc-trackers-mark" aria-hidden="true">!</span><b><?php echo esc_html( sprintf( __( 'This needs %s', 'wp-easycart' ), $either ) ); ?></b></p>
						<p class="ecsc-trackers-text"><?php esc_html_e( 'None of them is active on this store, so marking orders delivered from tracking does nothing. Mark an order delivered yourself: open it once it has shipped and use Mark delivered.', 'wp-easycart' ); ?></p>
					<?php endif; ?>
					<ul class="ecsc-tracker-list" aria-label="<?php esc_attr_e( 'Label services that report deliveries', 'wp-easycart' ); ?>">
						<?php foreach ( $trackers as $slug => $tracker ) : ?>
							<li class="ecsc-tracker is-<?php echo esc_attr( $tracker['state'] ); ?>" data-ext="<?php echo esc_attr( $slug ); ?>">
								<span class="ecsc-tracker-name"><b><?php echo esc_html( $tracker['name'] ); ?></b><span class="ecsc-tracker-state"><?php echo esc_html( $words[ $tracker['state'] ] ); ?></span></span>
								<a class="ecsu-link" href="<?php echo esc_url( $tracker['url'] ); ?>" aria-label="<?php echo esc_attr( $links[ $tracker['state'] ] . ': ' . $tracker['name'] ); ?>"><?php echo esc_html( $links[ $tracker['state'] ] ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( ! $active ) : ?>
						<p class="ecsc-trackers-go"><a class="ecv2-btn" id="ecsc_trackers_go" href="<?php echo esc_url( class_exists( 'wp_easycart_admin_extensions' ) ? wp_easycart_admin_extensions::url() : admin_url( 'admin.php?page=wp-easycart-extensions' ) ); ?>"><?php esc_html_e( 'See shipping extensions', 'wp-easycart' ); ?></a></p>
					<?php endif; ?>
				</div>
				<?php
				wp_easycart_admin_setup_shipping::switch_row(
					'ec_option_mark_delivered_auto',
					__( 'Mark orders delivered when tracking says they arrived', 'wp-easycart' ),
					/* translators: %s: active label services, such as Shippo */
					$active ? sprintf( __( 'With %s’s tracking.', 'wp-easycart' ), wp_easycart_shipping_test::join( $active ) ) : '',
					/* translators: %s: label services, such as Shippo, ShipStation or Stamps.com */
					$active ? '' : sprintf( __( 'Does nothing until %s is active.', 'wp-easycart' ), $either ),
					true,
					// Matt: with none active it is drawn off; the saved value is kept and shows again once one is active.
					$active ? null : false
				);
				?>
				<?php if ( $options ) : ?>
					<div class="ecsc-status-row">
						<label class="ecsc-status" for="ecsc_delivered_status">
							<span><?php esc_html_e( 'Delivered orders move to', 'wp-easycart' ); ?></span>
							<select class="ecv2-input" id="ecsc_delivered_status" data-ecsu-set="ec_option_orderstatus_delivered" aria-describedby="ecsc_delivered_status_tip">
								<?php foreach ( $options as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"<?php selected( (string) $value, $current ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<p class="ecpr-tip" id="ecsc_delivered_status_tip"><?php echo esc_html( $active ? __( 'Used when tracking says an order arrived, and when you mark an order delivered on its order screen.', 'wp-easycart' ) : __( 'Used when you mark an order delivered on its order screen.', 'wp-easycart' ) ); ?></p>
					</div>
				<?php endif; ?>
			</section>
			<?php
		}

		/* ---- Beside the page: connection checks ---- */

		public function render_preview() {
			$checks = self::checks();
			$rows   = array();
			foreach ( $this->carriers()['home'] as $key => $name ) {
				if ( in_array( $key, array( 'royalmail', 'fraktjakt' ), true ) ) {
					continue;
				}
				$state = $this->carrier_state( $key );
				if ( 'off' === $state['state'] ) {
					$rows[] = array( $key, $name, 'off', __( 'Not connected, so it isn’t asked.', 'wp-easycart' ) );
					continue;
				}
				$check = isset( $checks[ $key ] ) ? $checks[ $key ] : null;
				if ( $check ) {
					/* translators: 1: what the carrier answered, 2: when */
					$rows[] = array( $key, $name, '' !== $check['status'] ? $check['status'] : 'off', sprintf( __( '%1$s %2$s ago.', 'wp-easycart' ), $check['note'], human_time_diff( (int) $check['at'] ) ) );
				} else {
					$rows[] = array( $key, $name, $state['state'], __( 'Not checked from here yet.', 'wp-easycart' ) );
				}
			}
			$any = false;
			foreach ( $rows as $row ) {
				if ( 'off' !== $row[2] ) {
					$any = true;
				}
			}
			?>
			<section class="ecsc-checks" aria-labelledby="ecsc_checks_title">
				<h2 id="ecsc_checks_title"><?php esc_html_e( 'Connection checks', 'wp-easycart' ); ?></h2>
				<p><?php esc_html_e( 'Each carrier asked again, the way checkout asks.', 'wp-easycart' ); ?></p>
				<ul class="ecsc-check-list">
					<?php foreach ( $rows as $row ) : ?>
						<li class="is-<?php echo esc_attr( $row[2] ); ?>"><span class="ecsc-check-mark" aria-hidden="true"><?php echo 'connected' === $row[2] ? '✓' : ( 'off' === $row[2] ? '–' : '!' ); ?></span><span><b><?php echo esc_html( $row[1] ); ?></b><span><?php echo esc_html( $row[3] ); ?></span></span></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $any && '' === $this->pro_lock() ) : ?>
					<button type="button" class="ecv2-btn" id="ecsc_check_all"><?php esc_html_e( 'Check every carrier now', 'wp-easycart' ); ?></button>
				<?php endif; ?>
			</section>
			<?php
		}

		/* ---- Fine-tune: each carrier's details, in a drawer ---- */

		public function fine_tune() {
			$page   = self::declared();
			$groups = array();
			if ( ! empty( $page['sections'] ) ) {
				/* A fixed order: a carrier that moves between the two lists never changes Fine-tune, so an open drawer stays open. */
				$names = array_merge(
					wp_easycart_admin_setup_shipping::CARRIERS,
					array(
						'royalmail' => __( 'Royal Mail', 'wp-easycart' ),
						'fraktjakt' => 'Fraktjakt',
					)
				);
				foreach ( $names as $key => $name ) {
					$keys    = array();
					$actions = '';
					if ( 'royalmail' === $key ) {
						$keys    = isset( $page['sections']['royal-mail']['fields'] ) ? array_keys( (array) $page['sections']['royal-mail']['fields'] ) : array();
						$actions = 'royal-mail';
					} elseif ( 'fraktjakt' === $key ) {
						foreach ( array( 'fraktjakt', 'ship-from' ) as $section ) {
							$keys = array_merge( $keys, isset( $page['sections'][ $section ]['fields'] ) ? array_keys( (array) $page['sections'][ $section ]['fields'] ) : array() );
						}
					} elseif ( isset( $page['sections']['carriers']['fields'] ) ) {
						foreach ( (array) $page['sections']['carriers']['fields'] as $field_key => $field ) {
							if ( isset( $field['carrier'] ) && $key === $field['carrier'] && 0 !== strpos( $field_key, 'ecv2_shipping_head_' ) ) {
								$keys[] = $field_key;
							}
						}
					}
					if ( ! $keys ) {
						continue;
					}
					$groups[] = array(
						'id'      => $key,
						/* translators: %s: a carrier */
						'title'   => sprintf( __( '%s details', 'wp-easycart' ), $name ),
						'text'    => 'royalmail' === $key ? __( 'Royal Mail’s published prices, with the services and formats checkout offers.', 'wp-easycart' ) : ( 'fraktjakt' === $key ? __( 'Your Fraktjakt account and where parcels leave from.', 'wp-easycart' ) : __( 'The carrier’s own settings: the account, where it quotes from and how its prices are adjusted.', 'wp-easycart' ) ),
						'keys'    => $keys,
						'actions' => $actions,
						'drawer'  => true,
					);
				}
			}
			return array(
				'page'   => self::PAGE,
				'keys'   => array(),
				'empty'  => '',
				'groups' => $groups,
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Every shipping setting', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE . '&view=all' ),
					'desc'  => __( 'Shipping settings as before: carriers, Royal Mail, Fraktjakt, boxes, delivery and more on one page.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Order statuses', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout' ),
					'desc'  => __( 'Rename the Delivered status or change its colour.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_shipping_v2_css', $base . 'css/setup-shipping-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			if ( class_exists( 'wp_easycart_admin_packages' ) ) {
				wp_easycart_admin_packages::enqueue_settings();
			}
			wp_enqueue_script( 'wp_easycart_admin_setup_carriers_v2_js', $base . 'js/setup-carriers-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_carriers_v2_js',
				'ecsc_vars',
				array(
					'i18n' => array(
						'testing'  => __( 'Asking…', 'wp-easycart' ),
						'checking' => __( 'Checking every carrier…', 'wp-easycart' ),
						'need_zip' => __( 'Enter the postcode and country parcels leave from.', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Saves ( AJAX ecv2_setup_carriers ) ---- */

		/** Register the page's AJAX, and send the older address ( Shipping settings &view=carriers ) here. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_carriers', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_init', array( __CLASS__, 'old_address' ), 1 );
		}

		/** Shipping settings &view=carriers ( 6.0.7's first Carriers & labels ) is this page now. */
		public static function old_address() {
			if ( wp_doing_ajax() || ! isset( $_GET['page'], $_GET['subpage'], $_GET['view'] ) || 'wp-easycart-settings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				return;
			}
			if ( self::PAGE === sanitize_key( wp_unslash( $_GET['subpage'] ) ) && 'carriers' === sanitize_key( wp_unslash( $_GET['view'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
				wp_safe_redirect( self::page_url() );
				exit;
			}
		}

		/** Every change on the page. */
		public static function ajax() {
			ecv2_setup_guard();
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$message = __( 'Saved.', 'wp-easycart' );
			switch ( $do ) {
				case 'set':
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					if ( ! in_array( $key, self::SET_KEYS, true ) ) {
						wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
					}
					self::declared();
					$done = self::save_field( self::PAGE, $key, isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					break;
				case 'origin':
					self::declared();
					$raw = array();
					foreach ( array( 'street', 'city', 'state', 'zip', 'country' ) as $part ) {
						$raw[ $part ] = isset( $_POST[ $part ] ) ? sanitize_text_field( wp_unslash( $_POST[ $part ] ) ) : '';
					}
					$done = wp_easycart_admin_shipping_carriers::save_ship_from( $raw );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					$words = array();
					/* translators: %s: carriers */
					$words[] = $done['written'] ? sprintf( __( 'Saved for %s.', 'wp-easycart' ), wp_easycart_shipping_test::join( $done['written'] ) ) : __( 'Saved. Each carrier you connect starts from it.', 'wp-easycart' );
					foreach ( $done['kept'] as $name => $zip ) {
						/* translators: 1: carrier, 2: a postcode */
						$words[] = sprintf( __( '%1$s keeps its own ( %2$s ).', 'wp-easycart' ), $name, $zip );
					}
					if ( $done['locked'] ) {
						/* translators: %s: carriers */
						$words[] = sprintf( __( '%s need Pro to be changed.', 'wp-easycart' ), wp_easycart_shipping_test::join( $done['locked'] ) );
					}
					$message = implode( ' ', $words );
					break;
				case 'test':
					$key = isset( $_POST['carrier'] ) ? sanitize_key( wp_unslash( $_POST['carrier'] ) ) : '';
					if ( ! isset( wp_easycart_admin_setup_shipping::CARRIERS[ $key ] ) ) {
						wp_send_json_error( array( 'message' => __( 'Unknown carrier.', 'wp-easycart' ) ) );
					}
					$check   = self::test( $key );
					$message = $check['note'];
					break;
				case 'test_all':
					$area = new self();
					$seen = 0;
					foreach ( $area->carriers()['home'] as $key => $name ) {
						if ( isset( wp_easycart_admin_setup_shipping::CARRIERS[ $key ] ) && 'off' !== $area->carrier_state( $key )['state'] ) {
							self::test( $key );
							++$seen;
						}
					}
					/* translators: %s: number of carriers */
					$message = sprintf( _n( '%s carrier checked.', '%s carriers checked.', $seen, 'wp-easycart' ), number_format_i18n( $seen ) );
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
			}
			$batch = wp_easycart_settings_history::commit( 'setup-carriers' );
			wp_send_json_success(
				array(
					'message' => $message,
					'history' => $batch,
				)
			);
		}
	}

	wp_easycart_admin_setup_carriers::init();

endif;
