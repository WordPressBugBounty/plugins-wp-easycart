<?php
/**
 * WP EasyCart Admin — Store setup › Tax ( 6.0.7, guided setup Part 1; D10 ).
 *
 * The page leads with the 6.0.5 recommendation for the store's country ( wp_easycart_tax_setup ) and lists the tax services that
 * work there as equal choices: TaxCloud and TaxJar for US stores ( WP EasyCart PRO's automated services ), Avalara AvaTax ( a Premium
 * extension; US and Canada, its VAT side waits for AvaTax 2.3 ), and not charging tax, worded for the country's system. The way in use is
 * worked out from the settings each time: a tax service, no tax, the recommendation ( nothing left to change ), else "Your own rates",
 * which is described and only replaced if the owner applies the recommendation ( with Undo ). The preview prices a $100 order with
 * $10 shipping for three shoppers through checkout's own ec_tax ( a tax service is asked per order, so its way shows its checks ).
 *
 * Every write is in the settings history: Apply through the recommendation's snapshot, a service through the engine
 * ( ec_option_tax_provider ), "I don't charge tax" as a snapshot of the tax rows with its own undo. Extensions add or replace a way
 * through filter wp_easycart_setup_tax_ways.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_tax' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	/**
	 * Store setup › Tax.
	 */
	class wp_easycart_admin_setup_tax extends wp_easycart_admin_setup_area {

		/** The store's tax as checkout reads it ( forget() after a write ). */
		private static $now = false;

		/** Worth a look, worked out once ( forget() after a write ). */
		private static $items = null;

		public function slug() {
			return 'tax';
		}

		public function title() {
			return __( 'Taxes', 'wp-easycart' );
		}

		public function order() {
			return 30;
		}

		public function icon() {
			return 'percent';
		}

		/** The declared settings page this one is drawn in place of ( 6.0.7 Payments and Taxes plan, D1 ). */
		const PAGE = 'tax';

		/** The settings the page draws itself ( a search result for any other opens a drawer, else &view=all ). */
		const DRAWN = array( 'ec_option_collect_tax_on_shipping', 'ec_vat_pricing_method', 'ec_vat_by_country', 'ec_option_no_vat_on_shipping', 'ec_option_enable_easy_canada_tax', 'ec_option_tax_provider' );

		/** What the page's own controls may write ( do=set ): each is declared on Settings › Taxes. */
		const SET_KEYS = array( 'ec_option_collect_tax_on_shipping', 'ec_vat_pricing_method', 'ec_vat_by_country', 'ec_option_no_vat_on_shipping', 'ec_option_enable_easy_canada_tax' );

		/** No sidebar entry of its own: the settings list has Taxes ( D1 ). */
		public function group() {
			return '';
		}

		/** The page shows while Settings › Taxes is declared and the recommendations are there. */
		public function has_page() {
			return class_exists( 'wp_easycart_tax_setup' ) && class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE );
		}

		/** Drawn at Settings › Taxes' own address. */
		public function page_slug() {
			return self::PAGE;
		}

		/** Settings › Taxes. */
		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

		/** Its name in the sidebar and breadcrumb. */
		public function nav_title() {
			return $this->title();
		}

		/** The breadcrumb's middle link: the Payments & Taxes group on the Settings home. */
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

		/** The setup wizard, beside the title ( its first step asks the country and the tax choices ). */
		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-wizard&step=1' ) ) . '">' . esc_html__( 'Run the setup wizard', 'wp-easycart' ) . '</a>';
		}

		public function description() {
			return __( 'How your store charges tax, the rates it uses, and what a shopper pays.', 'wp-easycart' );
		}

		/**
		 * Whether the page draws a setting: its own controls and the drawers' rows ( fine_tune() groups ).
		 *
		 * @param string $key Setting key.
		 * @return bool
		 */
		public function draws_key( $key ) {
			if ( in_array( $key, self::DRAWN, true ) ) {
				return true;
			}
			$fine = $this->fine_tune();
			foreach ( (array) $fine['groups'] as $group ) {
				if ( in_array( $key, (array) $group['keys'], true ) ) {
					return true;
				}
			}
			return in_array( $key, (array) $fine['keys'], true );
		}

		/**
		 * The declared Settings › Taxes page ( its sections ), or null.
		 *
		 * @return array|null
		 */
		private static function declared() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
		}

		/**
		 * A declared section's field keys.
		 *
		 * @param string $section Section key.
		 * @param string $drawer  Only the fields of this section drawer ( '' = all ).
		 * @return array
		 */
		private static function section_keys( $section, $drawer = '' ) {
			$page = self::declared();
			if ( ! $page || empty( $page['sections'][ $section ]['fields'] ) ) {
				return array();
			}
			$keys = array();
			foreach ( (array) $page['sections'][ $section ]['fields'] as $key => $field ) {
				if ( '' === $drawer || ( isset( $field['drawer'] ) && $drawer === $field['drawer'] ) ) {
					$keys[] = $key;
				}
			}
			return $keys;
		}

		/**
		 * The sections the store uses ( a rate, a switch or a service set ): ecst_tax_sections_used().
		 *
		 * @return array section => bool
		 */
		private static function sections_used() {
			return function_exists( 'ecst_tax_sections_used' ) ? (array) ecst_tax_sections_used() : array();
		}

		/** Forget what was read ( after a write in the same request ). */
		public static function forget() {
			self::$now   = false;
			self::$items = null;
		}

		/** The store's country ( ISO ), or ''. */
		public function country() {
			return class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::store_country() : '';
		}

		/** The country's tax system: us | canada | vat | ''. */
		public function system() {
			return class_exists( 'wp_easycart_tax_setup' ) ? (string) wp_easycart_tax_setup::system( $this->country() ) : '';
		}

		/**
		 * The tax service that works out tax for each order: its id ( taxcloud, taxjar, avatax … ) or ''.
		 *
		 * @return string
		 */
		public function service_id() {
			return class_exists( 'wp_easycart_tax_providers' ) ? (string) wp_easycart_tax_providers::active_id() : '';
		}

		/**
		 * The tax service's name, or ''.
		 *
		 * @return string
		 */
		public function service_name() {
			$id = $this->service_id();
			if ( 'taxcloud' === $id ) {
				return 'TaxCloud';
			}
			if ( 'taxjar' === $id ) {
				return 'TaxJar';
			}
			if ( '' === $id || ! class_exists( 'wp_easycart_tax_providers' ) ) {
				return '';
			}
			$provider = wp_easycart_tax_providers::get( $id );
			return $provider ? wp_strip_all_tags( (string) $provider->label() ) : '';
		}

		/**
		 * The store's tax as checkout reads it ( wp_easycart_tax_setup::current() ).
		 *
		 * @return array|null
		 */
		public function current() {
			if ( false === self::$now ) {
				self::$now = class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::current() : null;
			}
			return self::$now;
		}

		/**
		 * A US store's own rate when it is above the state rate the recommendation would use ( an every-order rate, or the home
		 * state's row ), as words; null otherwise.
		 *
		 * @param array $rec Recommendation.
		 * @return array|null now, state_rate, state.
		 */
		public function own_rate_above_state( $rec ) {
			if ( empty( $rec['system'] ) || 'us' !== $rec['system'] || empty( $rec['state'] ) || ! isset( $rec['rate'] ) ) {
				return null;
			}
			$now  = wp_easycart_tax_setup::current();
			$rate = 0.0;
			if ( ! empty( $now['all_row'] ) ) {
				$rate = (float) $now['all_row']->all_rate;
			}
			foreach ( (array) $now['state_rows'] as $row ) {
				if ( strtoupper( (string) $row->state_code ) === strtoupper( (string) $rec['state'] ) ) {
					$rate = max( $rate, (float) $row->state_rate );
				}
			}
			if ( $rate <= (float) $rec['rate'] + 0.001 ) {
				return null;
			}
			return array(
				'now'        => wp_easycart_tax_setup::pct( $rate ),
				'state_rate' => wp_easycart_tax_setup::pct( $rec['rate'] ),
				'state'      => isset( $rec['state_name'] ) ? (string) $rec['state_name'] : (string) $rec['state'],
			);
		}

		/**
		 * The recommendation for the store's country and what applying it would change.
		 *
		 * @return array rec, changes ( wp_easycart_admin_tax_setup::state() )
		 */
		public function recommendation() {
			if ( ! class_exists( 'wp_easycart_admin_tax_setup' ) || ! wp_easycart_admin_tax_setup::ready() ) {
				return array(
					'rec'     => null,
					'changes' => array(),
				);
			}
			return wp_easycart_admin_tax_setup::state();
		}

		/**
		 * A percentage for people.
		 *
		 * @param float $rate Percent.
		 * @return string
		 */
		private function pct( $rate ) {
			return class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::pct( (float) $rate ) : rtrim( rtrim( number_format_i18n( (float) $rate, 3 ), '0' ), '.' ) . '%';
		}

		/* ---- Ways ---- */

		/**
		 * The ways to charge tax for this store's country: key => array( title, desc, plan ( '' | pro | premium ), extension, note,
		 * upsell ).
		 *
		 * @return array
		 */
		public function ways() {
			$cc     = $this->country();
			$system = $this->system();
			$state  = $this->recommendation();
			$rec    = $state['rec'];
			$name   = class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::own_tax_name( $cc ) : __( 'Tax', 'wp-easycart' );
			$ways   = array();
			if ( $rec && ! empty( $rec['supported'] ) ) {
				if ( 'us' === $system ) {
					/* translators: %s: a US state, or "your state" */
					$title = sprintf( __( 'Sales tax for %s, built in', 'wp-easycart' ), '' !== (string) $rec['state_name'] ? $rec['state_name'] : __( 'your state', 'wp-easycart' ) );
				} elseif ( 'canada' === $system ) {
					$title = __( 'GST / HST by province, built in', 'wp-easycart' );
				} else {
					/* translators: %s: VAT or GST */
					$title = sprintf( __( '%s, built in', 'wp-easycart' ), $name );
				}
				$ways['recommended'] = array(
					'title' => $title,
					'desc'  => $rec['summary'] ? implode( '. ', array_slice( (array) $rec['summary'], 0, 2 ) ) . '.' : __( 'The settings most stores in your country use, checked by WP EasyCart.', 'wp-easycart' ),
					'note'  => __( 'Recommended for your country', 'wp-easycart' ),
				);
			}
			if ( 'us' === $system ) {
				$ways['taxcloud'] = array(
					'title'  => 'TaxCloud',
					'desc'   => __( 'TaxCloud works out sales tax for each US address, with product tax codes.', 'wp-easycart' ),
					'plan'   => 'pro',
					'upsell' => 'default',
				);
				$ways['taxjar']   = array(
					'title'  => 'TaxJar',
					'desc'   => __( 'TaxJar works out tax for each order from the address and product categories, for the states you collect in.', 'wp-easycart' ),
					'plan'   => 'pro',
					'upsell' => 'default',
				);
			}
			if ( in_array( $system, array( 'us', 'canada' ), true ) ) {
				$ways['avatax'] = array(
					'title'     => 'Avalara AvaTax',
					'desc'      => __( 'Avalara works out tax at checkout and records every order for your returns, with exemption certificates.', 'wp-easycart' ),
					'plan'      => 'premium',
					'extension' => 'avatax',
				);
			} elseif ( 'vat' === $system ) {
				$ways['avatax'] = array(
					'title'     => 'Avalara AvaTax',
					/* translators: %s: VAT or GST */
					'desc'      => sprintf( __( 'Avalara for %s comes with AvaTax 2.3. Today AvaTax covers the US and Canada.', 'wp-easycart' ), $name ),
					'plan'      => 'premium',
					'extension' => 'avatax',
					'soon'      => true,
				);
			}
			if ( 'us' === $system ) {
				$none = array( __( 'I don’t charge sales tax', 'wp-easycart' ), __( 'Checkout adds no tax.', 'wp-easycart' ) );
			} elseif ( 'canada' === $system ) {
				$none = array( __( 'Small supplier, not registered', 'wp-easycart' ), __( 'Checkout adds no GST, HST or PST.', 'wp-easycart' ) );
			} elseif ( 'DE' === $cc ) {
				$none = array( __( 'Kleinunternehmer ( no VAT )', 'wp-easycart' ), __( 'Checkout adds no VAT, and invoices say so.', 'wp-easycart' ) );
			} elseif ( 'vat' === $system ) {
				/* translators: %s: VAT or GST */
				$none = array( sprintf( __( 'Not registered for %s', 'wp-easycart' ), $name ), __( 'Checkout adds no tax.', 'wp-easycart' ) );
			} else {
				$none = array( __( 'I don’t charge tax', 'wp-easycart' ), __( 'Checkout adds no tax.', 'wp-easycart' ) );
			}
			$ways['none'] = array(
				'title' => $none[0],
				'desc'  => $none[1],
			);
			if ( 'own' === $this->current_way() ) {
				$summary     = $this->summary();
				$ways['own'] = array(
					'title' => __( 'Your own rates', 'wp-easycart' ),
					'desc'  => $summary['sentence'],
				);
			}
			/**
			 * The ways to charge tax on Store setup › Tax. An extension adds its own or replaces a built-in one.
			 *
			 * @since 6.0.7
			 * @param array  $ways   Ways ( see ways() ).
			 * @param string $cc     The store's country.
			 * @param string $system us | canada | vat | ''.
			 */
			$ways = (array) apply_filters( 'wp_easycart_setup_tax_ways', $ways, $cc, $system );
			$out  = array();
			foreach ( $ways as $key => $way ) {
				$way         = wp_parse_args(
					(array) $way,
					array(
						'title'     => (string) $key,
						'desc'      => '',
						'plan'      => '',
						'extension' => '',
						'note'      => '',
						'upsell'    => 'default',
						'soon'      => false,
					)
				);
				$way['key']  = sanitize_key( $key );
				$out[ $key ] = $way;
			}
			return $out;
		}

		/**
		 * The way the store charges tax now, worked out from its settings ( D3 ): a service id, none, recommended or own.
		 *
		 * @return string
		 */
		public function current_way() {
			$service = $this->service_id();
			if ( '' !== $service ) {
				return $service;
			}
			$now = $this->current();
			if ( ! $now || ( ! $now['vat_row'] && ! $now['state_rows'] && ! $now['country_rows'] && ! $now['all_row'] && ! $now['canada'] ) ) {
				return 'none';
			}
			$state = $this->recommendation();
			if ( $state['rec'] && ! empty( $state['rec']['supported'] ) && ! $state['changes'] ) {
				return 'recommended';
			}
			return 'own';
		}

		/**
		 * The way the store charges tax now, for the check-in ( D16 ): current_way().
		 *
		 * @return string
		 */
		public function snapshot_way() {
			return $this->current_way();
		}

		/**
		 * What stops a way being chosen: '' | pro | update | get | activate | soon.
		 *
		 * @param array $way Way.
		 * @return string
		 */
		public function way_lock( $way ) {
			if ( $way['soon'] ) {
				return 'soon';
			}
			if ( '' !== $way['extension'] ) {
				return $this->extension_lock( $way['extension'] );
			}
			if ( 'pro' === $way['plan'] ) {
				return $this->pro_lock();
			}
			return '';
		}

		/* ---- Summary and worth a look ---- */

		public function summary() {
			$service = $this->service_name();
			if ( '' !== $service ) {
				return array(
					'status'   => 'ready',
					/* translators: %s: tax service, such as TaxJar */
					'sentence' => sprintf( __( '%s works out the tax for each order.', 'wp-easycart' ), $service ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Open', 'wp-easycart' ),
						'url'   => $this->url(),
					),
				);
			}
			$now   = $this->current();
			$parts = array();
			$lines = array();
			if ( $now ) {
				if ( $now['vat_row'] ) {
					$name = '' !== (string) $now['vat_name'] ? (string) $now['vat_name'] : __( 'VAT', 'wp-easycart' );
					$rate = $this->pct( $now['vat_row']->vat_rate );
					if ( (int) $now['vat_row']->tax_by_vat ) {
						$parts[] = (int) $now['vat_row']->vat_included
						/* translators: 1: VAT or GST, 2: the home rate */
						? sprintf( __( '%1$s is included in your prices, at each customer’s country rate ( %2$s at home ).', 'wp-easycart' ), $name, $rate )
						/* translators: 1: VAT or GST, 2: the home rate */
						: sprintf( __( '%1$s is added at checkout, at each customer’s country rate ( %2$s at home ).', 'wp-easycart' ), $name, $rate );
					} else {
						$parts[] = (int) $now['vat_row']->vat_included
						/* translators: 1: VAT or GST, 2: rate */
						? sprintf( __( '%1$s %2$s is included in your prices.', 'wp-easycart' ), $name, $rate )
						/* translators: 1: VAT or GST, 2: rate */
						: sprintf( __( '%1$s %2$s is added at checkout.', 'wp-easycart' ), $name, $rate );
					}
				}
				if ( $now['state_rows'] ) {
					$states = array();
					foreach ( $now['state_rows'] as $row ) {
						$cc   = '' !== (string) $row->country_code ? strtoupper( (string) $row->country_code ) : 'US';
						$name = class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::state_name( $cc, $row->state_code ) : (string) $row->state_code;
						/* translators: 1: rate, 2: state */
						$states[] = sprintf( __( '%1$s in %2$s', 'wp-easycart' ), $this->pct( $row->state_rate ), '' !== (string) $name ? $name : (string) $row->state_code );
					}
					$more = count( $states ) - 3;
					$list = array_slice( $states, 0, 3 );
					if ( $more > 0 ) {
						/* translators: %s: number of states */
						$list[] = sprintf( _n( '%s more state', '%s more states', $more, 'wp-easycart' ), number_format_i18n( $more ) );
					}
					/* translators: %s: rates by state, such as "6.25% in Texas" */
					$parts[] = sprintf( __( 'Sales tax: %s.', 'wp-easycart' ), $this->join( $list ) );
				}
				if ( $now['canada'] ) {
					$parts[] = __( 'GST / HST by province, and PST where you collect it.', 'wp-easycart' );
				}
				if ( $now['country_rows'] ) {
					$countries = array();
					foreach ( array_slice( $now['country_rows'], 0, 3 ) as $row ) {
						/* translators: 1: rate, 2: country */
						$countries[] = sprintf( __( '%1$s in %2$s', 'wp-easycart' ), $this->pct( $row->country_rate ), class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::country_name( $row->country_code ) : (string) $row->country_code );
					}
					/* translators: %s: rates by country */
					$parts[] = sprintf( __( 'Tax by country: %s.', 'wp-easycart' ), $this->join( $countries ) );
				}
				if ( $now['all_row'] ) {
					/* translators: %s: rate */
					$parts[] = sprintf( __( '%s tax on every order.', 'wp-easycart' ), $this->pct( $now['all_row']->all_rate ) );
				}
				if ( $parts && $now['tax_shipping'] && ! $now['vat_row'] ) {
					$lines[] = __( 'Shipping is taxed too.', 'wp-easycart' );
				}
			}
			if ( ! $parts ) {
				return array(
					'status'   => 'todo',
					'sentence' => __( 'No tax is charged at checkout.', 'wp-easycart' ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Set up tax', 'wp-easycart' ),
						'url'   => $this->url(),
					),
				);
			}
			$sentence = array_shift( $parts );
			$status   = 'ready';
			foreach ( $this->worth() as $item ) {
				if ( 'info' !== $item['tone'] ) {
					$status = 'attention'; // a recommendation alone is shown gently, not as a problem
				}
			}
			return array(
				'status'   => $status,
				'sentence' => $sentence,
				'lines'    => array_merge( $parts, $lines ),
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		public function worth() {
			if ( null !== self::$items ) {
				return self::$items;
			}
			$items = array();
			if ( class_exists( 'wp_easycart_admin_tax_v2' ) && method_exists( 'wp_easycart_admin_tax_v2', 'outdated_rates' ) ) {
				$cells = array_filter(
					(array) wp_easycart_admin_tax_v2::outdated_rates(),
					function ( $cell ) {
						return ! empty( $cell['collect'] );
					}
				);
				if ( $cells ) {
					$items[] = array(
						'id'        => 'tax_canada_rates',
						'signature' => md5( wp_json_encode( array_column( $cells, 'key' ) ) ),
						'tone'      => 'warn',
						'title'     => __( 'A Canadian rate has changed', 'wp-easycart' ),
						'text'      => __( 'A province you collect tax for still has its old rate.', 'wp-easycart' ),
						'fix_label' => __( 'Use today’s rates', 'wp-easycart' ),
						/* The Canada card has the button; a store whose card is another country's finds it in the full list. */
						'fix_url'   => 'canada' === $this->system_card( $this->current_way() ) ? $this->url() . '#ecsu_tax_system' : add_query_arg( 'view', 'all', $this->url() ) . '#ecst-sec-canada',
					);
				}
			}
			if ( '' === $this->service_id() && class_exists( 'wp_easycart_admin_tax_setup' ) && class_exists( 'wp_easycart_tax_setup' ) && wp_easycart_admin_tax_setup::ready() && ! wp_easycart_admin_tax_setup::recent_apply() ) {
				$cc = wp_easycart_tax_setup::store_country();
				if ( '' !== $cc && wp_easycart_tax_setup::supported( $cc ) && 'none' !== $this->current_way() ) {
					$state = $this->recommendation();
					if ( $state['changes'] && ! wp_easycart_tax_setup::is_kept( $state['rec'] ) ) {
						$item = array(
							'id'        => 'tax_recommendation',
							'signature' => wp_easycart_tax_setup::signature( $state['rec'] ),
							'tone'      => 'info',
							/* translators: %s: country name */
							'title'     => sprintf( __( 'Your tax settings differ from what we recommend for %s', 'wp-easycart' ), wp_easycart_tax_setup::country_name( $cc ) ),
							'text'      => __( 'See what would change, then apply it or keep yours.', 'wp-easycart' ),
							'fix_label' => __( 'Review', 'wp-easycart' ),
							'fix_url'   => $this->url() . '#ecsu_step_recommended',
						);
						/* 6.0.7 ( case study L7 ): a US store charging more than its state's rate most likely adds its city or county rate
						   ( Vancouver, Washington: 8.9% against the state's 6.5% ), which the state rate alone would undercharge. */
						$own = $this->own_rate_above_state( $state['rec'] );
						if ( $own ) {
							/* translators: 1: the store's rate, 2: the state's rate, 3: state */
							$item['title'] = sprintf( __( 'Your %1$s rate is above %3$s’s %2$s state rate', 'wp-easycart' ), $own['now'], $own['state_rate'], $own['state'] );
							$item['text']  = __( 'That’s usual when it includes your city or county’s tax, or when pickup orders are taxed at your shop. Keep it if it’s right for you.', 'wp-easycart' );
						}
						$items[] = $item;
					}
				}
			}
			self::$items = $items;
			return $items;
		}

		/* ---- The page ---- */

		/**
		 * The ways card's question, in the country's own words ( D9 ).
		 *
		 * @return string
		 */
		private function way_question() {
			$system = $this->system();
			if ( 'us' === $system ) {
				return __( 'How do you charge sales tax?', 'wp-easycart' );
			}
			if ( 'canada' === $system ) {
				return __( 'How do you charge GST, HST and PST?', 'wp-easycart' );
			}
			if ( 'vat' === $system ) {
				/* translators: %s: VAT or GST */
				return sprintf( __( 'How do you charge %s?', 'wp-easycart' ), class_exists( 'wp_easycart_tax_setup' ) ? wp_easycart_tax_setup::own_tax_name( $this->country() ) : __( 'VAT', 'wp-easycart' ) );
			}
			return __( 'How do you charge tax?', 'wp-easycart' );
		}

		public function render_page() {
			$ways    = $this->ways();
			$current = $this->current_way();
			?>
			<section class="ecsu-card" id="ecsu_tax_ways" aria-labelledby="ecsu_tax_ways_title" data-ecsu-key="ec_option_tax_provider">
				<div class="ecsu-card-head">
					<h2 id="ecsu_tax_ways_title"><?php echo esc_html( $this->way_question() ); ?></h2>
					<p><?php esc_html_e( 'One way for the whole store. Built-in rates are worked out by WP EasyCart; a tax service works them out by address at checkout.', 'wp-easycart' ); ?></p>
				</div>
				<div class="ecsu-ways" role="list">
					<?php foreach ( $ways as $key => $way ) : ?>
						<?php $this->print_way( $way, $key === $current ); ?>
					<?php endforeach; ?>
				</div>
			</section>
			<?php
			$steps = $this->steps( $current );
			$title = isset( $ways[ $current ] ) ? $ways[ $current ]['title'] : '';
			/* translators: %s: the way, such as Sales tax for Texas, built in */
			$this->print_steps_card( 'ecsu_tax_steps', sprintf( __( 'Steps for %s', 'wp-easycart' ), $title ), $steps );
			$this->print_rec_dialog( $current );
			$this->print_system( $current );
			$this->print_products( $current );
			$this->print_some();
		}

		/**
		 * Which built-in system the page's rates card edits: us | canada | vat | country, or '' ( a tax service, or no tax ).
		 *
		 * @param string $current The way in use ( current_way() ).
		 * @return string
		 */
		public function system_card( $current ) {
			if ( ! in_array( $current, array( 'recommended', 'own' ), true ) || ! function_exists( 'ecst_tax_render_rates_table' ) ) {
				return '';
			}
			$system = $this->system();
			if ( in_array( $system, array( 'us', 'canada', 'vat' ), true ) ) {
				return $system;
			}
			$now = $this->current();
			if ( $now && $now['vat_row'] ) {
				return 'vat';
			}
			return 'country';
		}

		/**
		 * A switch that saves through the page ( do=set ), showing the setting as Settings › Taxes reads it.
		 *
		 * @param string $key   Option ( SET_KEYS ).
		 * @param string $label Words.
		 * @param string $tip   What it does.
		 */
		private function tax_switch( $key, $label, $tip = '' ) {
			$field = wp_easycart_admin_settings_registry::field( self::PAGE, $key );
			$on    = $field ? (bool) wp_easycart_admin_settings_registry::value( array_merge( $field, array( 'key' => $key ) ) ) : (bool) get_option( $key );
			$id    = 'ectxsu_sw_' . $key;
			echo '<div class="ecpr-sw">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-ecsu-set="' . esc_attr( $key ) . '"' . ( '' !== $tip ? ' aria-describedby="' . esc_attr( $id . '_tip' ) . '"' : '' ) . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			if ( '' !== $tip ) {
				echo '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( $tip ) . '</span>';
			}
			echo '</span></div>';
		}

		/**
		 * The rates card of the store's own system ( D10 ): rates by state, Canada's provinces, or VAT with its rates and VAT numbers.
		 * The editors are Settings › Taxes' own ( settings-tax-v2.js starts any it finds after the page draws itself again ).
		 *
		 * @param string $current The way in use.
		 */
		private function print_system( $current ) {
			$kind = $this->system_card( $current );
			if ( '' === $kind ) {
				return;
			}
			$now  = $this->current();
			$name = class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::name() : __( 'VAT', 'wp-easycart' );
			if ( 'us' === $kind ) {
				$title = __( 'Sales tax by state', 'wp-easycart' );
				$lead  = __( 'Each state where you collect, with its rate. Orders shipped anywhere else pay no sales tax.', 'wp-easycart' );
			} elseif ( 'canada' === $kind ) {
				$title = __( 'GST, HST and PST by province', 'wp-easycart' );
				$lead  = __( 'Every province, with what checkout charges there. Tick the provinces where you collect PST.', 'wp-easycart' );
			} elseif ( 'vat' === $kind ) {
				$title = $name;
				$row   = $now ? $now['vat_row'] : null;
				if ( $row ) {
					/* translators: 1: VAT or GST, 2: rate */
					$lead = (int) $row->vat_included ? sprintf( __( '%1$s %2$s, included in your prices.', 'wp-easycart' ), $name, $this->pct( $row->vat_rate ) ) : sprintf( __( '%1$s %2$s, added to your prices at checkout.', 'wp-easycart' ), $name, $this->pct( $row->vat_rate ) );
				} else {
					/* translators: %s: VAT or GST */
					$lead = sprintf( __( 'No %s rate is set yet.', 'wp-easycart' ), $name );
				}
			} else {
				$title = __( 'Tax by country', 'wp-easycart' );
				$lead  = __( 'A rate for each country you collect in. A country with no row pays no tax.', 'wp-easycart' );
			}
			?>
			<section class="ecsu-card ecsu-tax-system" id="ecsu_tax_system" data-kind="<?php echo esc_attr( $kind ); ?>" aria-labelledby="ecsu_tax_system_title">
				<div class="ecsu-card-head ecsu-card-head-row">
					<div>
						<h2 id="ecsu_tax_system_title"><?php echo esc_html( $title ); ?></h2>
						<p><?php echo esc_html( $lead ); ?></p>
					</div>
					<?php if ( 'vat' === $kind ) : ?>
						<?php /* translators: %s: VAT or GST */ ?>
						<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-open="ecst_group_vat"><?php echo esc_html( sprintf( __( 'All %s settings', 'wp-easycart' ), $name ) ); ?></button>
					<?php endif; ?>
				</div>
				<div class="ecsu-tax-system-body">
					<?php
					if ( 'us' === $kind ) {
						ecst_tax_render_state_rates();
						$this->tax_switch( 'ec_option_collect_tax_on_shipping', __( 'Charge tax on shipping', 'wp-easycart' ), __( 'Adds the shipping charge to what your rates apply to. Many states tax shipping when the items are taxed.', 'wp-easycart' ) );
						echo '<p class="ecsu-tax-note">' . esc_html__( 'Selling past another state’s threshold, $100,000 a year in most? Add its rate here, or let a tax service track it.', 'wp-easycart' ) . '</p>';
					} elseif ( 'canada' === $kind ) {
						/* 6.0.7: the switch stays while the grid shows, so Canada's taxes can be turned off here as on Settings › Taxes. */
						$this->tax_switch( 'ec_option_enable_easy_canada_tax', __( 'Charge GST, HST and PST by province', 'wp-easycart' ), __( 'Turns on the province grid with today’s rates, collected in every province until you untick one.', 'wp-easycart' ) );
						if ( (int) get_option( 'ec_option_enable_easy_canada_tax' ) ) {
							ecst_tax_render_canada_grid();
						}
						$this->tax_switch( 'ec_option_collect_tax_on_shipping', __( 'Charge tax on shipping', 'wp-easycart' ), __( 'GST and HST apply to shipping in every province.', 'wp-easycart' ) );
					} elseif ( 'vat' === $kind ) {
						$this->print_vat_rates();
						$this->tax_switch( 'ec_vat_pricing_method', __( 'Prices include VAT', 'wp-easycart' ), __( 'Your prices are shown with VAT in them. Off adds VAT on top at checkout.', 'wp-easycart' ) );
						$this->tax_switch( 'ec_vat_by_country', __( 'Each country has its own rate', 'wp-easycart' ), __( 'A shopper pays the rate of the country they ship to, from the list below.', 'wp-easycart' ) );
						if ( (int) get_option( 'ec_vat_by_country' ) ) {
							ecst_tax_render_vat_country_rates();
						}
						$this->tax_switch( 'ec_option_no_vat_on_shipping', __( 'Exempt shipping from VAT', 'wp-easycart' ), __( 'Leaves shipping out of the VAT total. In the EU, shipping usually carries the VAT of the goods it carries.', 'wp-easycart' ) );
						$this->print_vat_check();
					} else {
						ecst_tax_render_country_rates();
						$this->tax_switch( 'ec_option_collect_tax_on_shipping', __( 'Charge tax on shipping', 'wp-easycart' ), __( 'Adds the shipping charge to what your rates apply to.', 'wp-easycart' ) );
					}
					?>
				</div>
			</section>
			<?php
		}

		/** A VAT store's rates: the standard rate and each tax class, with the products that use it ( D10, D12 ). */
		private function print_vat_rates() {
			$now      = $this->current();
			$standard = ( $now && $now['vat_row'] ) ? (float) $now['vat_row']->vat_rate : (float) get_option( 'ec_default_vat_rate', 0 );
			$counts   = $this->product_counts();
			$rows     = array(
				array(
					'label'  => __( 'Standard rate', 'wp-easycart' ),
					'rate'   => $this->pct( $standard ),
					'count'  => $counts['classes'][''],
					'filter' => 'vat_standard',
				),
			);
			foreach ( ( class_exists( 'wp_easycart_tax_classes' ) ? wp_easycart_tax_classes::classes() : array() ) as $class => $label ) {
				$rate   = class_exists( 'wp_easycart_tax_classes' ) ? wp_easycart_tax_classes::default_rate( $class ) : null;
				$rows[] = array(
					'label'  => $label,
					'rate'   => null === $rate ? __( 'Not set: the standard rate', 'wp-easycart' ) : $this->pct( $rate ),
					'count'  => isset( $counts['classes'][ $class ] ) ? $counts['classes'][ $class ] : 0,
					'filter' => 'vat_' . $class,
				);
			}
			?>
			<table class="ecsu-table ecsu-tax-classes">
				<thead><tr><th scope="col"><?php esc_html_e( 'Rate', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Percent', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Used by', 'wp-easycart' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
							<td><?php echo esc_html( $row['rate'] ); ?></td>
							<?php /* translators: %s: number of products */ ?>
							<td><a href="<?php echo esc_url( $this->products_url( $row['filter'] ) ); ?>"><?php echo esc_html( sprintf( _n( '%s product', '%s products', $row['count'], 'wp-easycart' ), number_format_i18n( $row['count'] ) ) ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		}

		/** Check a VAT number, as checkout checks it ( VIES, or HMRC for a UK number ). */
		private function print_vat_check() {
			if ( ! function_exists( 'ecst_tax_check_vat_number' ) ) {
				return;
			}
			$cc = $this->country();
			?>
			<div class="ecsu-tax-vatcheck">
				<label for="ecsu_tax_vat_number"><b><?php esc_html_e( 'Check a VAT number', 'wp-easycart' ); ?></b> <span><?php echo esc_html( 'GB' === $cc ? __( 'UK numbers are checked with HMRC, EU ones in VIES, as checkout does.', 'wp-easycart' ) : __( 'Checked in VIES ( HMRC for a UK number ), as checkout does.', 'wp-easycart' ) ); ?></span></label>
				<div class="ecsu-tax-vatcheck-row">
					<input type="text" class="ecv2-input" id="ecsu_tax_vat_number" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( 'GB' === $cc ? 'GB123456789' : ( '' !== $cc ? $cc . '123456789' : 'DE123456789' ) ); ?>">
					<button type="button" class="ecv2-btn" data-ecsu-tax="vat_check"><?php esc_html_e( 'Check', 'wp-easycart' ); ?></button>
				</div>
				<p class="ecsu-tax-vatcheck-out" id="ecsu_tax_vat_out" role="status" aria-live="polite" hidden></p>
			</div>
			<?php
		}

		/**
		 * The products list narrowed to how products are taxed ( D12: its health_filter tax_<value> ).
		 *
		 * @param string $value taxable | untaxed | vat | novat | vat_standard | vat_<class> | tic.
		 * @return string
		 */
		private function products_url( $value ) {
			return add_query_arg( 'health_filter', 'tax_' . sanitize_key( $value ), admin_url( 'admin.php?page=wp-easycart-products&subpage=products' ) );
		}

		/**
		 * The store's products by how they are taxed ( D12 ): taxable or not, VAT on or off and each VAT class, and a tax code for a
		 * service. Products in the store only, drafts left out.
		 *
		 * @return array total, taxable, untaxed, vat, novat, classes ( class => count, '' = standard ), tic
		 */
		public function product_counts() {
			global $wpdb;
			$where = 'WHERE 1 = 1' . ( function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( 'ec_product' ) ) : '' );
			$row   = $wpdb->get_row( "SELECT COUNT(*) AS total, SUM( is_taxable = 1 ) AS taxable, SUM( vat_rate <> 0 ) AS vat, SUM( TIC <> '' AND TIC <> '00000' ) AS tic FROM ec_product " . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL, no input.
			$out   = array(
				'total'   => $row ? (int) $row->total : 0,
				'taxable' => $row ? (int) $row->taxable : 0,
				'vat'     => $row ? (int) $row->vat : 0,
				'tic'     => $row ? (int) $row->tic : 0,
				'classes' => array( '' => 0 ),
			);

			$out['untaxed'] = $out['total'] - $out['taxable'];
			$out['novat']   = $out['total'] - $out['vat'];
			$known          = class_exists( 'wp_easycart_tax_classes' ) ? wp_easycart_tax_classes::classes() : array();
			foreach ( (array) $wpdb->get_results( 'SELECT tax_class, COUNT(*) AS n FROM ec_product ' . $where . ' AND vat_rate <> 0 GROUP BY tax_class' ) as $class ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL, no input.
				$key                    = isset( $known[ (string) $class->tax_class ] ) ? (string) $class->tax_class : '';
				$out['classes'][ $key ] = ( isset( $out['classes'][ $key ] ) ? $out['classes'][ $key ] : 0 ) + (int) $class->n;
			}
			return $out;
		}

		/**
		 * Which products are taxed, counted ( D12 ), each a link to the products list filtered.
		 *
		 * @param string $current The way in use.
		 */
		private function print_products( $current ) {
			if ( 'none' === $current ) {
				return;
			}
			$counts = $this->product_counts();
			if ( ! $counts['total'] ) {
				return;
			}
			$kind  = $this->system_card( $current );
			$name  = class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::name() : __( 'VAT', 'wp-easycart' );
			$tiles = array();
			if ( 'vat' === $kind ) {
				/* translators: %s: VAT or GST */
				$tiles[] = array( $counts['vat'], sprintf( __( 'Charge %s', 'wp-easycart' ), $name ), 'vat' );
				/* translators: %s: VAT or GST */
				$tiles[] = array( $counts['novat'], sprintf( __( 'No %s', 'wp-easycart' ), $name ), 'novat' );
			} else {
				$tiles[] = array( $counts['taxable'], __( 'Taxable', 'wp-easycart' ), 'taxable' );
				$tiles[] = array( $counts['untaxed'], __( 'Not taxable', 'wp-easycart' ), 'untaxed' );
			}
			if ( '' !== $this->service_id() || $counts['tic'] ) {
				$tiles[] = array( $counts['tic'], __( 'With a tax code', 'wp-easycart' ), 'tic' );
			}
			?>
			<section class="ecsu-card" id="ecsu_tax_products" aria-labelledby="ecsu_tax_products_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_tax_products_title"><?php esc_html_e( 'Which products are taxed', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Set in each product’s Tax section. Counted here so nothing surprises you.', 'wp-easycart' ); ?></p>
				</div>
				<ul class="ecsu-tax-counts">
					<?php foreach ( $tiles as $tile ) : ?>
						<li><a href="<?php echo esc_url( $this->products_url( $tile[2] ) ); ?>"><b><?php echo esc_html( number_format_i18n( $tile[0] ) ); ?></b><span><?php echo esc_html( $tile[1] ); ?></span></a></li>
					<?php endforeach; ?>
				</ul>
				<p class="ecsu-tax-note"><?php echo esc_html( 'vat' === $kind ? __( 'Gift cards carry no VAT when they are sold; it is charged when they are spent.', 'wp-easycart' ) : __( 'Gift cards and donations are never taxed.', 'wp-easycart' ) ); ?></p>
			</section>
			<?php
		}

		/**
		 * What only some stores use, folded until used ( D10 ): duty, a flat rate, and the tax systems of other countries. One in use is
		 * open and says so.
		 *
		 * @return array list of id, title, text, used, action ( escaped )
		 */
		public function some() {
			$system = $this->system();
			$used   = self::sections_used();
			$now    = $this->current();
			$all    = admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE . '&view=all' );
			$open   = __( 'Open its settings', 'wp-easycart' );
			$out    = array(
				array(
					'id'     => 'duty',
					'title'  => __( 'Duty on international orders', 'wp-easycart' ),
					'text'   => __( 'A percentage added to orders shipped abroad, for stores that collect import duty themselves. Most leave it to the carrier.', 'wp-easycart' ),
					'used'   => ! empty( $used['duty'] ),
					'action' => '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-open="ecst_group_duty">' . esc_html( $open ) . '</button>',
				),
				array(
					'id'     => 'flat',
					'title'  => __( 'A flat rate on every order', 'wp-easycart' ),
					'text'   => __( 'One rate on every order wherever it ships. It is charged on top of any other tax, so most stores leave it off.', 'wp-easycart' ),
					'used'   => $now && $now['all_row'],
					'action' => '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-open="ecst_group_flat">' . esc_html( $open ) . '</button>',
				),
			);
			if ( 'us' !== $system ) {
				$out[] = array(
					'id'     => 'state',
					'title'  => __( 'US sales tax by state', 'wp-easycart' ),
					'text'   => __( 'For stores outside the US that must collect in a US state.', 'wp-easycart' ),
					'used'   => ! empty( $used['state'] ),
					'action' => '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $all . '#ecst-sec-state' ) . '">' . esc_html( $open ) . '</a>',
				);
			}
			if ( '' !== $system ) {
				$out[] = array(
					'id'     => 'country',
					'title'  => __( 'Tax by country', 'wp-easycart' ),
					'text'   => __( 'A rate for each country you collect in, checked after any state rate.', 'wp-easycart' ),
					'used'   => ! empty( $used['country'] ),
					'action' => '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $all . '#ecst-sec-country' ) . '">' . esc_html( $open ) . '</a>',
				);
			}
			if ( 'canada' !== $system ) {
				$out[] = array(
					'id'     => 'canada',
					'title'  => __( 'Canada’s GST, HST and PST', 'wp-easycart' ),
					'text'   => __( 'For stores registered for GST/HST in Canada.', 'wp-easycart' ),
					'used'   => ! empty( $used['canada'] ),
					'action' => '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $all . '#ecst-sec-canada' ) . '">' . esc_html( $open ) . '</a>',
				);
			}
			if ( 'vat' !== $system && 'vat' !== $this->system_card( $this->current_way() ) ) {
				$out[] = array(
					'id'     => 'vat',
					'title'  => __( 'VAT or GST', 'wp-easycart' ),
					'text'   => __( 'For stores registered for VAT or GST in another country.', 'wp-easycart' ),
					'used'   => ! empty( $used['vat'] ),
					'action' => '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $all . '#ecst-sec-vat' ) . '">' . esc_html( $open ) . '</a>',
				);
			}
			return $out;
		}

		/** For some stores: what only some stores use, folded until used. */
		private function print_some() {
			$items = $this->some();
			?>
			<section class="ecsu-card" id="ecsu_tax_some" aria-labelledby="ecsu_tax_some_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_tax_some_title"><?php esc_html_e( 'For some stores', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Taxes your store doesn’t use, folded. One that’s in use is open.', 'wp-easycart' ); ?></p>
				</div>
				<?php foreach ( $items as $item ) : ?>
					<details class="ecsu-tax-some" id="ecsu_tax_some_<?php echo esc_attr( $item['id'] ); ?>"<?php echo $item['used'] ? ' open' : ''; ?>>
						<summary><b><?php echo esc_html( $item['title'] ); ?></b><span class="ecsu-chip <?php echo $item['used'] ? 'is-ready' : 'is-off'; ?>"><?php echo esc_html( $item['used'] ? __( 'In use', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ) ); ?></span></summary>
						<div class="ecsu-tax-some-body">
							<p><?php echo esc_html( $item['text'] ); ?></p>
							<?php echo $item['action']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in some(). ?>
						</div>
					</details>
				<?php endforeach; ?>
			</section>
			<?php
		}

		/**
		 * The recommendation in a dialog, for See what changes while the page holds no step for it: a tax service works out tax, or the
		 * store charges none ( Matt: with AvaTax in use the button went nowhere ).
		 *
		 * @param string $current The way in use ( current_way() ).
		 */
		private function print_rec_dialog( $current ) {
			if ( in_array( $current, array( 'recommended', 'own' ), true ) ) {
				return;
			}
			$state = $this->recommendation();
			$rec   = $state['rec'];
			if ( ! $rec || empty( $rec['supported'] ) ) {
				return;
			}
			$service = $this->service_name();
			if ( '' === $service && ! $state['changes'] ) {
				return; /* 6.0.8 ( #805 ): nothing to change ( an Oregon store charging none ): the card says so, no dialog */
			}
			$place   = $rec['country_name'] . ( '' !== (string) $rec['state_name'] ? ', ' . $rec['state_name'] : '' );
			if ( '' !== $service ) {
				/* translators: %s: tax service, e.g. Avalara AvaTax */
				$intro = sprintf( __( '%s works out your tax now. Using the built-in settings turns it off, and checkout charges the rates below. Undo from Recent changes puts back what you had.', 'wp-easycart' ), $service );
				/* translators: %s: tax service */
				$label = $state['changes'] ? wp_easycart_admin_tax_setup::apply_label( count( $state['changes'] ) ) : sprintf( __( 'Use the built-in tax instead of %s', 'wp-easycart' ), $service );
			} else {
				$intro = __( 'You charge no tax now. These are the settings most stores in your country use. Undo from Recent changes puts back what you had.', 'wp-easycart' );
				$label = wp_easycart_admin_tax_setup::apply_label( count( $state['changes'] ) );
			}
			?>
			<dialog class="ecsu-dialog ecsu-tax-dialog" id="ecsu_tax_rec_dialog" aria-labelledby="ecsu_tax_rec_dialog_title">
				<div class="ecsu-dialog-head">
					<?php /* translators: %s: country ( and state ) */ ?>
					<h2 id="ecsu_tax_rec_dialog_title"><?php echo esc_html( sprintf( __( 'Recommended tax settings for %s', 'wp-easycart' ), $place ) ); ?></h2>
					<button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">&times;</button>
				</div>
				<div class="ecsu-dialog-body">
					<p class="ecsu-dialog-intro"><?php echo esc_html( $intro ); ?></p>
					<div class="ectx-setup ecsu-tax-rec" id="ectx_setup" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp-easycart-ecv2-tax-setup' ) ); ?>">
						<?php echo wp_easycart_admin_tax_setup::choices_html( $rec ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wp_easycart_admin_tax_setup. ?>
						<div class="ectx-setup-changes" data-ectx-changes aria-live="polite"><?php echo $state['changes'] ? wp_easycart_admin_tax_setup::changes_html( $rec, $state['changes'] ) : '<p class="ecsu-step-text">' . esc_html__( 'Your rates already match. Only the tax service is turned off.', 'wp-easycart' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wp_easycart_admin_tax_setup. ?></div>
						<?php echo wp_easycart_admin_tax_setup::notes_html( $rec ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by wp_easycart_admin_tax_setup. ?>
						<div class="ecst-action ectx-setup-actions ecsu-dialog-foot"><input type="hidden" class="ecst-action-input" value="<?php echo esc_attr( wp_easycart_admin_tax_setup::choice_string( $rec ) ); ?>">
							<button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
							<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-tax="apply" data-ectx-apply data-service="<?php echo esc_attr( $service ); ?>"><?php echo esc_html( $label ); ?></button>
						</div>
					</div>
				</div>
			</dialog>
			<?php
		}

		/**
		 * One way's card.
		 *
		 * @param array $way    Way.
		 * @param bool  $in_use The store uses it now.
		 */
		private function print_way( $way, $in_use ) {
			$lock  = $in_use ? '' : $this->way_lock( $way );
			$class = 'ecsu-way' . ( $in_use ? ' is-current' : '' ) . ( '' !== $lock ? ' is-locked' : '' );
			echo '<div class="' . esc_attr( $class ) . '" role="listitem" data-way="' . esc_attr( $way['key'] ) . '"><div class="ecsu-way-head"><b class="ecsu-way-title">' . esc_html( $way['title'] ) . '</b>';
			echo '<span class="ecsu-plan' . ( '' === $way['plan'] ? ' is-free' : '' ) . '">' . esc_html( $this->plan_words( $way['plan'] ) ) . '</span></div>';
			if ( '' !== $way['note'] ) {
				echo '<span class="ecsu-way-note">' . esc_html( $way['note'] ) . '</span>';
			}
			echo '<p class="ecsu-way-desc">' . esc_html( $way['desc'] ) . '</p><div class="ecsu-way-foot">';
			if ( $in_use ) {
				echo '<span class="ecsu-chip is-ready">' . esc_html__( 'In use', 'wp-easycart' ) . '</span>';
				if ( '' !== $way['extension'] && class_exists( 'wp_easycart_admin_extensions' ) ) {
					/* translators: %s: extension name */
					echo '<a class="ecsu-link" href="' . esc_url( wp_easycart_admin_extensions::url( $way['extension'] ) ) . '">' . esc_html( sprintf( __( 'Open %s', 'wp-easycart' ), $way['title'] ) ) . '</a>';
				}
			} elseif ( 'soon' === $lock ) {
				echo '<span class="ecsu-chip is-off">' . esc_html__( 'Coming', 'wp-easycart' ) . '</span>';
			} elseif ( 'pro' === $lock ) {
				echo '<button type="button" class="ecv2-btn" onclick="' . esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( $way['upsell'], '' ) : '' ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
			} elseif ( 'update' === $lock ) {
				echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update WP EasyCart PRO', 'wp-easycart' ) . '</a>';
			} elseif ( 'get' === $lock || 'activate' === $lock ) {
				/* translators: %s: extension name */
				echo '<a class="ecv2-btn" href="' . esc_url( class_exists( 'wp_easycart_admin_extensions' ) ? wp_easycart_admin_extensions::url() . '#ecext-' . $way['extension'] : admin_url( 'admin.php?page=wp-easycart-extensions' ) ) . '">' . esc_html( 'get' === $lock ? sprintf( __( 'Get %s', 'wp-easycart' ), $way['title'] ) : sprintf( __( 'Turn on %s', 'wp-easycart' ), $way['title'] ) ) . '</a>';
			} elseif ( '' !== $way['extension'] ) {
				/* translators: %s: extension name */
				echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( wp_easycart_admin_extensions::url( $way['extension'] ) ) . '">' . esc_html( sprintf( __( 'Set up %s', 'wp-easycart' ), $way['title'] ) ) . '</a>';
			} elseif ( 'recommended' === $way['key'] ) {
				$rec_state = $this->recommendation();
				if ( '' === $this->service_name() && empty( $rec_state['changes'] ) ) {
					/* 6.0.8 ( #805 ): the recommendation changes nothing here ( a state with no sales tax and no rates ): no Apply 0 changes. */
					echo '<span class="ecsu-chip is-ready">' . esc_html__( 'Matches your settings', 'wp-easycart' ) . '</span>';
				} else {
					echo '<a class="ecv2-btn ecv2-btn-primary" href="#ecsu_step_recommended" data-ecsu-tax-open>' . esc_html__( 'See what changes', 'wp-easycart' ) . '</a>';
				}
			} elseif ( 'none' === $way['key'] ) {
				echo '<button type="button" class="ecv2-btn" data-ecsu-tax="none">' . esc_html__( 'Use this', 'wp-easycart' ) . '</button>';
			} elseif ( in_array( $way['key'], array( 'taxcloud', 'taxjar' ), true ) ) {
				$ready = class_exists( 'wp_easycart_tax_providers' ) && ( 'taxcloud' === $way['key'] ? wp_easycart_tax_providers::taxcloud_configured() : wp_easycart_tax_providers::taxjar_configured() );
				if ( $ready ) {
					echo '<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-tax="service" data-value="' . esc_attr( $way['key'] ) . '">' . esc_html__( 'Use this', 'wp-easycart' ) . '</button>';
				} else {
					/* translators: %s: TaxCloud or TaxJar */
					echo '<button type="button" class="ecv2-btn" data-ecsu-open="ecst_group_' . esc_attr( $way['key'] ) . '">' . esc_html( sprintf( __( 'Connect %s', 'wp-easycart' ), $way['title'] ) ) . '</button>';
				}
			}
			echo '</div></div>';
		}

		/**
		 * The steps of a way, each a live check.
		 *
		 * @param string $way Way key.
		 * @return array
		 */
		public function steps( $way ) {
			$steps = array();
			$state = $this->recommendation();
			$rec   = $state['rec'];
			if ( in_array( $way, array( 'recommended', 'own' ), true ) && $rec && ! empty( $rec['supported'] ) ) {
				$steps[] = $this->recommendation_step( $rec, $state['changes'] );
			}
			switch ( $way ) {
				case 'recommended':
				case 'own':
					if ( 'us' === $this->system() ) {
						$steps[] = $this->step( 'other_states', 'optional', __( 'Other states', 'wp-easycart' ), __( 'Add a state when your sales there pass its threshold. Most small stores start with their own state only.', 'wp-easycart' ), '<a class="ecv2-btn" href="#ecsu_tax_system">' . esc_html__( 'Your rates by state', 'wp-easycart' ) . '</a>' );
					}
					if ( 'vat' === $this->system() ) {
						$steps[] = $this->step( 'classes', 'optional', __( 'Reduced and zero rates', 'wp-easycart' ), __( 'Products such as books, food or children’s clothes may take a lower rate: set it in the product’s Tax section, and its rate below.', 'wp-easycart' ), '<a class="ecv2-btn" href="#ecsu_tax_system">' . esc_html__( 'VAT rates', 'wp-easycart' ) . '</a>' );
						$on      = (bool) get_option( 'ec_option_collect_vat_registration_number' );
						$steps[] = $this->step( 'vat_numbers', $on ? 'done' : 'optional', __( 'Business customers’ VAT numbers', 'wp-easycart' ), $on ? __( 'Checkout asks business customers for their VAT number.', 'wp-easycart' ) : __( 'Let business customers give their VAT number at checkout.', 'wp-easycart' ), '<a class="ecv2-btn" href="' . esc_url( $this->settings_url( 'checkout', 'ec_option_collect_vat_registration_number' ) ) . '">' . esc_html__( 'Checkout settings', 'wp-easycart' ) . '</a>' );
					}
					break;
				case 'taxcloud':
					$keys    = class_exists( 'wp_easycart_tax_providers' ) && wp_easycart_tax_providers::taxcloud_configured();
					$from    = '' !== trim( (string) get_option( 'ec_option_tax_cloud_zip' ) );
					$steps[] = $this->step( 'taxcloud_keys', $keys ? 'done' : 'todo', __( 'Your TaxCloud API ID and key', 'wp-easycart' ), '', '<button type="button" class="ecv2-btn" data-ecsu-open="ecst_group_taxcloud">' . esc_html__( 'Open TaxCloud settings', 'wp-easycart' ) . '</button>' );
					$steps[] = $this->step( 'taxcloud_from', $from ? 'done' : 'todo', __( 'Where you ship from', 'wp-easycart' ), __( 'TaxCloud needs your ship-from address to work out each order.', 'wp-easycart' ) );
					$steps[] = $this->step( 'tic', 'optional', __( 'Product tax codes', 'wp-easycart' ), __( 'Clothing, food or digital goods may be taxed differently: set the code in each product’s Tax section.', 'wp-easycart' ) );
					break;
				case 'taxjar':
					$on      = class_exists( 'wp_easycart_tax_providers' ) && wp_easycart_tax_providers::taxjar_configured();
					$steps[] = $this->step( 'taxjar_token', $on ? 'done' : 'todo', __( 'Your TaxJar token', 'wp-easycart' ), __( 'TaxJar reads the states you collect in from your TaxJar account.', 'wp-easycart' ), '<button type="button" class="ecv2-btn" data-ecsu-open="ecst_group_taxjar">' . esc_html__( 'Open TaxJar settings and test the connection', 'wp-easycart' ) . '</button>' );
					$steps[] = $this->step( 'tic', 'optional', __( 'Product categories', 'wp-easycart' ), __( 'Clothing, food or digital goods may be taxed differently: pick the TaxJar category in each product’s Tax section.', 'wp-easycart' ) );
					break;
				default:
					$ways = $this->ways();
					if ( isset( $ways[ $way ] ) && '' !== $ways[ $way ]['extension'] && class_exists( 'wp_easycart_admin_extensions' ) ) {
						/* translators: %s: extension name */
						$steps[] = $this->step( 'extension', 'done', sprintf( __( '%s is on and works out tax', 'wp-easycart' ), $ways[ $way ]['title'] ), '', '<a class="ecv2-btn" href="' . esc_url( wp_easycart_admin_extensions::url( $ways[ $way ]['extension'] ) ) . '">' . esc_html( sprintf( /* translators: %s: extension name */ __( 'Open %s', 'wp-easycart' ), $ways[ $way ]['title'] ) ) . '</a>' );
					}
			}
			/**
			 * The steps of a tax way on Store setup › Tax ( an extension answers its own way's ).
			 *
			 * @since 6.0.7
			 * @param array  $steps Steps: key, state ( done | todo | warn | optional ), title, text, html ( escaped ).
			 * @param string $way   Way key.
			 */
			return (array) apply_filters( 'wp_easycart_setup_tax_steps', $steps, $way );
		}

		/**
		 * The recommendation as a step: its choices, what would change ( redrawn by settings-tax-v2.js as a choice changes ), Apply and
		 * Keep mine; done when nothing is left to change.
		 *
		 * @param array $rec     Recommendation.
		 * @param array $changes Changes.
		 * @return array Step.
		 */
		private function recommendation_step( $rec, $changes ) {
			$place = $rec['country_name'] . ( '' !== (string) $rec['state_name'] ? ', ' . $rec['state_name'] : '' );
			if ( ! $changes ) {
				/* translators: %s: country ( and state ) */
				return $this->step( 'recommended', 'done', __( 'Recommended settings for your country', 'wp-easycart' ), sprintf( __( 'Your settings match what we recommend for %s.', 'wp-easycart' ), $place ), '' );
			}
			$kept  = wp_easycart_tax_setup::is_kept( $rec );
			$html  = '<div class="ectx-setup ecsu-tax-rec" id="ectx_setup" data-nonce="' . esc_attr( wp_create_nonce( 'wp-easycart-ecv2-tax-setup' ) ) . '">';
			$html .= wp_easycart_admin_tax_setup::choices_html( $rec );
			$html .= '<div class="ectx-setup-changes" data-ectx-changes aria-live="polite">' . wp_easycart_admin_tax_setup::changes_html( $rec, $changes ) . '</div>';
			$html .= '<div class="ecst-action ectx-setup-actions"><input type="hidden" class="ecst-action-input" value="' . esc_attr( wp_easycart_admin_tax_setup::choice_string( $rec ) ) . '">';
			$html .= '<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-tax="apply" data-ectx-apply>' . esc_html( wp_easycart_admin_tax_setup::apply_label( count( $changes ) ) ) . '</button>';
			if ( ! $kept ) {
				$html .= ' <button type="button" class="ecv2-btn" data-ecsu-tax="keep">' . esc_html__( 'Keep mine', 'wp-easycart' ) . '</button>';
			}
			$html .= '</div>' . wp_easycart_admin_tax_setup::notes_html( $rec ) . '</div>';
			/* translators: 1: number of changes, 2: country ( and state ) */
			$text = $kept ? __( 'You kept your own settings. Apply them any time, and undo it from Recent changes.', 'wp-easycart' ) : sprintf( _n( '%1$s change from what we recommend for %2$s. Apply it, or keep yours.', '%1$s changes from what we recommend for %2$s. Apply them, or keep yours.', count( $changes ), 'wp-easycart' ), number_format_i18n( count( $changes ) ), $place );
			return $this->step( 'recommended', $kept ? 'optional' : 'todo', __( 'Recommended settings for your country', 'wp-easycart' ), $text, $html );
		}

		/* ---- Preview ---- */

		/**
		 * What a shopper pays ( D11 ): the sample order at each test address ( wp_easycart_tax_test ), worked out as checkout does with
		 * the store's own rates, each tax line with its rate and why, a total that moved since it was last looked at marked. While a tax
		 * service works out tax, each address is asked of it only on request ( Ask, one request each ). setup-tax-v2.js shows one
		 * address at a time and saves the list.
		 */
		public function render_preview() {
			echo '<div class="ecsu-preview-head"><h2>' . esc_html__( 'What a shopper pays', 'wp-easycart' ) . '</h2></div>';
			if ( ! class_exists( 'wp_easycart_tax_test' ) ) {
				return;
			}
			$service = wp_easycart_tax_test::service();
			$rows    = $service ? wp_easycart_tax_test::addresses() : wp_easycart_tax_test::run_all();
			$vat     = 'vat' === $this->system() || ( $this->current() && $this->current()['vat_row'] );
			echo '<div class="ecsu-tax-test" id="ecsu_tax_test" data-service="' . esc_attr( $service ? $service['id'] : '' ) . '">';
			echo '<p class="ecsu-preview-note">' . esc_html( wp_easycart_tax_test::sample_text() ) . ' <button type="button" class="ecsu-link" data-ecsu-open="ecsu_tax_sample_dialog">' . esc_html__( 'Change it', 'wp-easycart' ) . '</button></p>';
			if ( $service ) {
				/* translators: %s: tax service */
				echo '<p class="ecsu-preview-note">' . esc_html( sprintf( __( '%s works out tax at checkout. Ask it for an address to see the answer; each ask is one request to it.', 'wp-easycart' ), $service['name'] ) ) . '</p>';
			}
			echo '<ul class="ecsu-tax-addrs">';
			foreach ( $rows as $row ) {
				$moved = ! empty( $row['moved'] );
				echo '<li><button type="button" class="ecsu-tax-addr' . ( $moved ? ' is-moved' : '' ) . '" data-addr="' . esc_attr( $row['id'] ) . '" aria-pressed="false" aria-controls="ecsu_tax_addr_' . esc_attr( $row['id'] ) . '">';
				echo '<span class="ecsu-tax-addr-name">' . esc_html( $row['label'] ) . '</span>';
				if ( $moved ) {
					echo '<span class="ecsu-chip is-attention">' . esc_html__( 'Moved', 'wp-easycart' ) . '</span>';
				}
				echo '<b class="ecsu-tax-addr-total">' . esc_html( isset( $row['total'] ) && ! $service ? wp_easycart_tax_test::money( $row['total'] ) : '—' ) . '</b></button></li>';
			}
			echo '</ul>';
			foreach ( $rows as $row ) {
				$this->print_test_detail( $row, $service );
			}
			$this->print_test_form( $vat );
			echo '<p class="ecsu-preview-foot">' . esc_html__( 'Test addresses run again after every tax change. A total that moved is marked until you look.', 'wp-easycart' ) . '</p>';
			echo '</div>';
			$this->print_sample_dialog();
		}

		/**
		 * One test address's lines, reasons and buttons.
		 *
		 * @param array      $row     Address ( with its price unless a service works out tax ).
		 * @param array|null $service The tax service in use.
		 */
		private function print_test_detail( $row, $service ) {
			echo '<section class="ecsu-tax-detail" id="ecsu_tax_addr_' . esc_attr( $row['id'] ) . '" data-addr="' . esc_attr( $row['id'] ) . '" aria-label="' . esc_attr( $row['label'] ) . '" hidden>';
			echo '<h3>' . esc_html( $row['label'] ) . '</h3>';
			echo '<div class="ecsu-tax-answer">';
			if ( $service ) {
				echo '<p class="ecsu-tax-asked">' . esc_html__( 'Tax is asked at checkout.', 'wp-easycart' ) . '</p>';
			} else {
				echo self::test_rows_html( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in test_rows_html().
			}
			echo '</div>';
			if ( ! empty( $row['moved'] ) && null !== $row['before'] ) {
				/* translators: %s: a total */
				echo '<p class="ecsu-tax-before">' . esc_html( sprintf( __( 'Before your change: %s.', 'wp-easycart' ), wp_easycart_tax_test::money( $row['before'] ) ) ) . '</p>';
			}
			echo '<div class="ecsu-tax-detail-actions">';
			if ( $service ) {
				/* translators: %s: tax service. Shown while it answers ( 6.0.7 ). */
				$asking = sprintf( __( 'Asking %s…', 'wp-easycart' ), $service['name'] );
				/* translators: %s: tax service */
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-tax-addr="ask" data-asking="' . esc_attr( $asking ) . '">' . esc_html( sprintf( __( 'Ask %s', 'wp-easycart' ), $service['name'] ) ) . '</button>';
			}
			echo '<button type="button" class="ecsu-link" data-ecsu-tax-addr="remove">' . esc_html__( 'Remove this address', 'wp-easycart' ) . '</button>';
			echo '</div></section>';
		}

		/**
		 * A priced test address's lines and reasons.
		 *
		 * @param array $row rows, why.
		 * @return string
		 */
		public static function test_rows_html( $row ) {
			$html = '<dl class="ecsu-tax-lines">';
			foreach ( (array) $row['rows'] as $line ) {
				$html .= '<div' . ( $line['strong'] ? ' class="is-total"' : '' ) . '><dt>' . esc_html( $line['label'] ) . '</dt><dd>' . esc_html( $line['amount'] ) . '</dd></div>';
			}
			$html .= '</dl>';
			if ( ! empty( $row['why'] ) ) {
				$html .= '<ul class="ecsu-tax-why">';
				foreach ( (array) $row['why'] as $why ) {
					$html .= '<li>' . esc_html( $why ) . '</li>';
				}
				$html .= '</ul>';
			}
			return $html;
		}

		/**
		 * Add a test address.
		 *
		 * @param bool $vat The store charges VAT ( a business with a VAT number is worth testing ).
		 */
		private function print_test_form( $vat ) {
			global $wpdb;
			if ( count( wp_easycart_tax_test::addresses() ) >= wp_easycart_tax_test::MAX ) {
				/* translators: %d: most test addresses */
				echo '<p class="ecsu-preview-note">' . esc_html( sprintf( __( 'You have %d test addresses, the most kept: remove one to add another.', 'wp-easycart' ), wp_easycart_tax_test::MAX ) ) . '</p>';
				return;
			}
			$countries = (array) $wpdb->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country ORDER BY name_cnt' );
			$store     = $this->country();
			?>
			<details class="ecsu-tax-addform" id="ecsu_tax_addform">
				<summary><?php esc_html_e( '+ Add a test address', 'wp-easycart' ); ?></summary>
				<div class="ecsu-tax-addform-body">
					<label for="ecsu_tax_new_country"><?php esc_html_e( 'Country', 'wp-easycart' ); ?></label>
					<select id="ecsu_tax_new_country" class="ecv2-select">
						<?php foreach ( $countries as $country ) : ?>
							<option value="<?php echo esc_attr( $country->iso2_cnt ); ?>"<?php selected( $country->iso2_cnt, $store ); ?>><?php echo esc_html( $country->name_cnt ); ?></option>
						<?php endforeach; ?>
					</select>
					<div class="ecsu-tax-addform-row">
						<span><label for="ecsu_tax_new_state"><?php esc_html_e( 'State or province code', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecsu_tax_new_state" maxlength="8" autocomplete="off" placeholder="<?php echo esc_attr( 'CA' === $store ? 'BC' : 'TX' ); ?>"></span>
						<span><label for="ecsu_tax_new_zip"><?php esc_html_e( 'ZIP or postcode', 'wp-easycart' ); ?></label><input type="text" class="ecv2-input" id="ecsu_tax_new_zip" maxlength="12" autocomplete="off"></span>
					</div>
					<label for="ecsu_tax_new_city"><?php esc_html_e( 'City', 'wp-easycart' ); ?></label>
					<input type="text" class="ecv2-input" id="ecsu_tax_new_city" autocomplete="off">
					<?php if ( $vat ) : ?>
						<label class="ecsu-tax-addform-check"><input type="checkbox" id="ecsu_tax_new_business"> <?php esc_html_e( 'A business with a VAT number ( taken as confirmed )', 'wp-easycart' ); ?></label>
					<?php endif; ?>
					<div class="ecsu-tax-addform-foot"><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-tax-addr="save"><?php esc_html_e( 'Add the address', 'wp-easycart' ); ?></button></div>
				</div>
			</details>
			<?php
		}

		/** The sample order's product, in a dialog ( the plain $100 order, or one of the store's products ). */
		private function print_sample_dialog() {
			global $wpdb;
			$sample   = wp_easycart_tax_test::sample();
			$products = (array) $wpdb->get_results( 'SELECT product_id, title, price FROM ec_product WHERE activate_in_store = 1' . ( function_exists( 'wp_easycart_product_draft_sql' ) ? str_replace( '%%', '%', wp_easycart_product_draft_sql( 'ec_product' ) ) : '' ) . ' ORDER BY title LIMIT 300' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL, no input.
			?>
			<dialog class="ecsu-dialog" id="ecsu_tax_sample_dialog" aria-labelledby="ecsu_tax_sample_title">
				<div class="ecsu-dialog-head">
					<h2 id="ecsu_tax_sample_title"><?php esc_html_e( 'The sample order', 'wp-easycart' ); ?></h2>
					<button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">&times;</button>
				</div>
				<div class="ecsu-dialog-body">
					<p class="ecsu-dialog-intro"><?php esc_html_e( 'Every test address prices this order. Use one of your products to see its own tax settings: taxable or not, its VAT rate and its tax code.', 'wp-easycart' ); ?></p>
					<label for="ecsu_tax_sample_product"><?php esc_html_e( 'Price', 'wp-easycart' ); ?></label>
					<select id="ecsu_tax_sample_product" class="ecv2-select" data-ecsu-combo="<?php esc_attr_e( 'Find a product', 'wp-easycart' ); ?>">
						<?php /* translators: 1: goods, 2: shipping */ ?>
						<option value="0"<?php selected( 0, $sample['product_id'] ); ?>><?php echo esc_html( sprintf( __( '%1$s in goods and %2$s shipping', 'wp-easycart' ), wp_easycart_tax_test::money( 100 ), wp_easycart_tax_test::money( 10 ) ) ); ?></option>
						<?php foreach ( $products as $product ) : ?>
							<option value="<?php echo esc_attr( $product->product_id ); ?>"<?php selected( (int) $product->product_id, $sample['product_id'] ); ?>><?php echo esc_html( wp_strip_all_tags( (string) $product->title ) . ' · ' . wp_easycart_tax_test::money( $product->price ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<div class="ecsu-dialog-foot">
						<button type="button" class="ecv2-btn" data-ecsu-dialog-close><?php esc_html_e( 'Cancel', 'wp-easycart' ); ?></button>
						<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-tax-addr="sample"><?php esc_html_e( 'Use this', 'wp-easycart' ); ?></button>
					</div>
				</div>
			</dialog>
			<?php
		}

		/* ---- Fine-tune, All settings, assets ---- */

		/**
		 * Fine-tune: the tax service in use while one works out tax, and the drawers the page's buttons open ( All VAT settings, TaxCloud,
		 * TaxJar, duty, a flat rate ), each the declared rows of Settings › Taxes. Settings the page draws itself stay out of them.
		 *
		 * @return array
		 */
		public function fine_tune() {
			$keys   = array();
			$groups = array();
			if ( '' !== $this->service_id() ) {
				$keys[] = 'ec_option_tax_provider';
			}
			$vat = array_values( array_diff( self::section_keys( 'vat' ), self::SET_KEYS ) );
			if ( $vat ) {
				$name     = class_exists( 'wp_easycart_vat' ) ? wp_easycart_vat::name() : __( 'VAT', 'wp-easycart' );
				$groups[] = array(
					'id'      => 'vat',
					/* translators: %s: VAT or GST */
					'title'   => sprintf( __( 'All %s settings', 'wp-easycart' ), $name ),
					'text'    => __( 'Rates, reduced rates by country, the rate for businesses, VAT numbers, rounding and the tax name.', 'wp-easycart' ),
					'keys'    => $vat,
					'actions' => 'vat',
					'drawer'  => true,
				);
			}
			if ( '' === $this->pro_lock() ) {
				foreach ( array(
					'taxcloud' => 'TaxCloud',
					'taxjar'   => 'TaxJar',
				) as $service => $label ) {
					$service_keys = self::section_keys( 'automated', $service );
					if ( $service_keys ) {
						$groups[] = array(
							'id'      => $service,
							'title'   => $label,
							/* translators: %s: TaxCloud or TaxJar */
							'text'    => sprintf( __( 'Your %s account and where you ship from.', 'wp-easycart' ), $label ),
							'keys'    => $service_keys,
							'actions' => 'taxjar' === $service ? 'automated' : '',
							'drawer'  => true,
						);
					}
				}
			}
			$duty = self::section_keys( 'duty' );
			if ( $duty ) {
				$groups[] = array(
					'id'     => 'duty',
					'title'  => __( 'Duty on international orders', 'wp-easycart' ),
					'text'   => __( 'Charged on orders shipped outside the country you choose.', 'wp-easycart' ),
					'keys'   => $duty,
					'drawer' => true,
				);
			}
			$flat = array_values( array_intersect( self::section_keys( 'collect' ), array( 'ec_option_use_global_tax', 'ec_global_tax_rate' ) ) );
			if ( $flat ) {
				$groups[] = array(
					'id'     => 'flat',
					'title'  => __( 'A flat rate on every order', 'wp-easycart' ),
					'text'   => __( 'Charged on every taxable order, on top of any other tax.', 'wp-easycart' ),
					'keys'   => $flat,
					'drawer' => true,
				);
			}
			return array(
				'page'   => self::PAGE,
				'keys'   => $keys,
				'empty'  => '',
				'groups' => $groups,
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Every tax setting, as a list', 'wp-easycart' ),
					'url'   => $this->url() . '&view=all',
					'desc'  => __( 'Settings › Taxes as before: rates by state and country, VAT, Canada, duty and tax services on one page.', 'wp-easycart' ),
				),
			);
		}

		public function history_pages() {
			return array( 'tax' );
		}

		public function enqueue() {
			$js  = plugins_url( '/admin/js/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			$css = plugins_url( '/admin/css/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $css . 'setup-products-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION ); // The switch rows.
			wp_enqueue_style( 'wp_easycart_admin_setup_tax_v2_css', $css . 'setup-tax-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_tax_v2_js', $js . 'setup-tax-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_tax_v2_js',
				'ecsu_tax_vars',
				array(
					'i18n' => array(
						'saved'       => __( 'Saved.', 'wp-easycart' ),
						'none_title'  => __( 'Stop charging tax?', 'wp-easycart' ),
						'none_text'   => __( 'Your tax rates are taken off, so checkout adds no tax. Undo from Recent changes puts them back.', 'wp-easycart' ),
						'none_ok'     => __( 'Stop charging tax', 'wp-easycart' ),
						'apply_title' => __( 'Apply the recommended tax settings?', 'wp-easycart' ),
						'apply_text'  => __( 'Checkout uses them from now on. Undo from Recent changes puts back what you had.', 'wp-easycart' ),
						'apply_ok'    => __( 'Apply', 'wp-easycart' ),
						/* translators: %s: tax service, e.g. Avalara AvaTax */
						'apply_service' => __( '%s stops working out your tax, and checkout charges the built-in rates. Undo from Recent changes puts back what you had.', 'wp-easycart' ),
						'canada_title'  => __( 'Use today’s rates?', 'wp-easycart' ),
						'canada_text'   => __( 'Checkout charges the new rates from now on, for every customer role. Rates you set yourself are kept.', 'wp-easycart' ),
						'canada_ok'     => __( 'Use today’s rates', 'wp-easycart' ),
						'checking'      => __( 'Checking…', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Saves ( AJAX ecv2_setup_tax ) ---- */

		/** Register the page's AJAX and its history undo. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_tax', array( __CLASS__, 'ajax' ) );
			add_filter( 'wp_easycart_settings_history_undo_tax_rows_removed', array( __CLASS__, 'undo_rows_removed' ), 10, 2 );
		}

		/**
		 * Set the tax service in use ( ec_option_tax_provider ) through the settings engine, noted for the history.
		 *
		 * @param string $value '' automatic | none | taxcloud | taxjar | a service id.
		 */
		private static function set_provider( $value ) {
			$field = wp_easycart_admin_settings_registry::field( 'tax', 'ec_option_tax_provider' );
			if ( ! $field ) {
				update_option( 'ec_option_tax_provider', $value );
				return;
			}
			$field  = array_merge( $field, array( 'key' => 'ec_option_tax_provider' ) );
			$before = wp_easycart_admin_settings_registry::value( $field );
			$text   = wp_easycart_admin_settings_registry::value_text( $field );
			wp_easycart_admin_settings_page_v2::apply_value( 'tax', 'ec_option_tax_provider', $value );
			wp_easycart_settings_history::note(
				array(
					'page'     => 'tax',
					'key'      => 'ec_option_tax_provider',
					'label'    => $field['label'],
					'old'      => $before,
					'new'      => $value,
					'old_text' => $text,
					'new_text' => wp_easycart_admin_settings_registry::value_text(
						array_merge(
							$field,
							array(
								'default' => $value,
								'current' => null,
							)
						)
					),
				)
			);
		}

		/** Every write on the page ( do = apply | keep | service | none ). */
		public static function ajax() {
			ecv2_setup_guard();
			if ( ! class_exists( 'wp_easycart_tax_setup' ) ) {
				wp_send_json_error( array( 'message' => __( 'This needs WP EasyCart 6.0.5 or later.', 'wp-easycart' ) ) );
			}
			$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$area = new self();
			$cc   = wp_easycart_tax_setup::store_country();
			global $wpdb;
			switch ( $do ) {
				case 'apply':
					$input   = isset( $_POST['input'] ) ? sanitize_text_field( wp_unslash( $_POST['input'] ) ) : '';
					$choices = wp_easycart_tax_setup::choices_with( $cc, $input );
					if ( '' !== $area->service_id() ) {
						self::set_provider( 'none' ); // the store's own rates work out tax again
					}
					wp_easycart_tax_setup::save_choices( $cc, $choices );
					wp_easycart_admin_setup::$tax_setup_source = 'setup-tax';
					$count                                     = wp_easycart_tax_setup::apply( $cc, $choices );
					wp_easycart_admin_setup::$tax_setup_source = 'tax_setup';
					if ( is_wp_error( $count ) ) {
						wp_send_json_error( array( 'message' => $count->get_error_message() ) );
					}
					break;
				case 'keep':
					$state = $area->recommendation();
					if ( $state['rec'] ) {
						wp_easycart_tax_setup::keep( $state['rec'] );
					}
					break;
				case 'service':
					$value = isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '';
					$ways  = $area->ways();
					if ( ! in_array( $value, array( 'taxcloud', 'taxjar' ), true ) || ! isset( $ways[ $value ] ) || '' !== $area->way_lock( $ways[ $value ] ) ) {
						wp_send_json_error( array( 'message' => __( 'That service can’t be chosen here.', 'wp-easycart' ) ) );
					}
					self::set_provider( $value );
					break;
				case 'none':
					self::forget();
					$rows   = (array) $wpdb->get_results( 'SELECT * FROM ec_taxrate', ARRAY_A );
					$canada = (int) get_option( 'ec_option_enable_easy_canada_tax' );
					if ( '' !== $area->service_id() ) {
						self::set_provider( 'none' );
					}
					if ( $rows || $canada ) {
						$summary = $area->summary(); // the words before the rates go
						$wpdb->query( 'DELETE FROM ec_taxrate' );
						update_option( 'ec_option_enable_easy_canada_tax', 0 );
						self::rates_changed();
						wp_easycart_settings_history::note(
							array(
								'kind'     => 'tax_rows_removed',
								'key'      => 'tax_rows',
								'label'    => __( 'Tax rates', 'wp-easycart' ),
								'old'      => wp_json_encode(
									array(
										'rows'   => $rows,
										'canada' => $canada,
									)
								),
								'new'      => '',
								'old_text' => $summary['sentence'],
								'new_text' => __( 'No tax is charged at checkout.', 'wp-easycart' ),
							)
						);
					}
					break;
				case 'set':
					/* 6.0.7 ( Payments and Taxes plan, D10 ): a switch on the rates card, through Settings › Taxes' declaration. */
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					if ( ! in_array( $key, self::SET_KEYS, true ) ) {
						wp_send_json_error( array( 'message' => __( 'That setting can’t be changed here.', 'wp-easycart' ) ) );
					}
					$done = self::save_field( self::PAGE, $key, isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
					if ( is_wp_error( $done ) ) {
						wp_send_json_error( array( 'message' => $done->get_error_message() ) );
					}
					self::rates_changed();
					break;
				case 'vat_check':
					self::declared(); // The declaration holds the check.
					if ( ! function_exists( 'ecst_tax_check_vat_number' ) ) {
						wp_send_json_error( array( 'message' => __( 'This check is not available.', 'wp-easycart' ) ) );
					}
					$said = ecst_tax_check_vat_number( array(), array(), isset( $_POST['input'] ) ? sanitize_text_field( wp_unslash( $_POST['input'] ) ) : '' );
					wp_send_json_success(
						array(
							'ok'      => ! is_wp_error( $said ),
							'message' => is_wp_error( $said ) ? $said->get_error_message() : (string) $said,
						)
					);
					break;
				case 'test_save':
				case 'test_remove':
				case 'test_seen':
				case 'test_sample':
				case 'test_ask':
					self::test_ajax( $do );
					break;
				case 'canada_rates':
					self::declared();
					if ( ! function_exists( 'ecst_tax_canada_current_rates' ) ) {
						wp_send_json_error( array( 'message' => __( 'This needs WP EasyCart 6.0.5 or later.', 'wp-easycart' ) ) );
					}
					$said = ecst_tax_canada_current_rates();
					self::rates_changed();
					self::forget();
					wp_send_json_success( array( 'message' => is_array( $said ) ? $said['message'] : (string) $said ) );
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
			}
			$batch = wp_easycart_settings_history::commit( 'setup-tax' );
			self::forget();
			wp_send_json_success(
				array(
					'message' => __( 'Saved.', 'wp-easycart' ),
					'history' => $batch,
				)
			);
		}

		/**
		 * The test addresses' writes ( D11 ): add, remove, looked at, the sample, and asking the tax service for one ( nothing saved ).
		 * The guard ran in ajax(); none of these are settings, so nothing goes to Recent changes.
		 *
		 * @param string $what test_save | test_remove | test_seen | test_sample | test_ask.
		 */
		private static function test_ajax( $what ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() ran in ajax().
			if ( ! class_exists( 'wp_easycart_tax_test' ) ) {
				wp_send_json_error( array( 'message' => __( 'This needs WP EasyCart 6.0.7 or later.', 'wp-easycart' ) ) );
			}
			$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			if ( 'test_save' === $what ) {
				$saved = wp_easycart_tax_test::save(
					array(
						'country'  => isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '',
						'state'    => isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '',
						'zip'      => isset( $_POST['zip'] ) ? sanitize_text_field( wp_unslash( $_POST['zip'] ) ) : '',
						'city'     => isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '',
						'business' => ! empty( $_POST['business'] ),
					)
				);
				if ( is_wp_error( $saved ) ) {
					wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
				}
				wp_send_json_success(
					array(
						'message' => __( 'Test address added.', 'wp-easycart' ),
						'id'      => $saved['id'],
					)
				);
			}
			if ( 'test_remove' === $what ) {
				wp_easycart_tax_test::remove( $id );
				wp_send_json_success( array( 'message' => __( 'Test address removed.', 'wp-easycart' ) ) );
			}
			if ( 'test_seen' === $what ) {
				wp_easycart_tax_test::seen( $id );
				wp_send_json_success( array() );
			}
			if ( 'test_sample' === $what ) {
				wp_easycart_tax_test::set_sample( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 );
				wp_send_json_success( array( 'message' => __( 'Every test address prices it now.', 'wp-easycart' ) ) );
			}
			$address = wp_easycart_tax_test::address( $id );
			if ( ! $address ) {
				wp_send_json_error( array( 'message' => __( 'That test address is gone. Reload the page.', 'wp-easycart' ) ) );
			}
			$answer = wp_easycart_tax_test::ask( $address );
			if ( is_wp_error( $answer ) ) {
				wp_send_json_error(
					array(
						'message' => $answer->get_error_message(),
						'code'    => $answer->get_error_code(),
					)
				);
			}
			wp_send_json_success(
				array(
					'html'  => self::test_rows_html( $answer ),
					'total' => wp_easycart_tax_test::money( $answer['total'] ),
				)
			);
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}

		/** Tax rates changed: checkout reads them again. */
		public static function rates_changed() {
			wp_cache_delete( 'wpeasycart-tax-rates' );
			wp_cache_delete( 'wpeasycart-countries' );
			wp_cache_delete( 'wpeasycart-config-vat-included' );
			wp_cache_delete( 'wpeasycart-config-vat-added' );
			do_action( 'wpeasycart_taxrate_updated', 0 );
		}

		/**
		 * Undo "I don't charge tax": the rates come back, while the store still has none of its own.
		 *
		 * @param mixed  $result Default.
		 * @param object $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_rows_removed( $result, $row ) {
			global $wpdb;
			if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_taxrate' ) > 0 ) {
				return new WP_Error( 'changed', __( 'Tax rates were added since, so they are left as they are.', 'wp-easycart' ) );
			}
			$old  = json_decode( (string) $row->old_value, true );
			$data = ( isset( $old['v'] ) && is_string( $old['v'] ) ) ? json_decode( $old['v'], true ) : null;
			if ( ! is_array( $data ) || ! isset( $data['rows'] ) ) {
				return new WP_Error( 'none', __( 'Nothing to put back.', 'wp-easycart' ) );
			}
			foreach ( (array) $data['rows'] as $rate ) {
				$wpdb->insert( 'ec_taxrate', (array) $rate );
			}
			update_option( 'ec_option_enable_easy_canada_tax', (int) $data['canada'] );
			self::rates_changed();
			return true;
		}
	}

	wp_easycart_admin_setup_tax::init();

endif;
