<?php
/**
 * WP EasyCart Admin — Store setup › Payments ( 6.0.7, Part 2, D11 / D12 / D18 ).
 *
 * One question, "Who takes your card payments?", answered with three equal cards: Stripe, Square ( where Square takes payments )
 * and Another gateway ( Pro, the store country's usual gateways named first: local_favorites() ). Never a recommendation between
 * Stripe and Square. The chosen card's steps follow, each a live check: Stripe's are connect, live or test, wallets and local ways
 * to pay ( subscriptions are ready, nothing is asked ); Square's and another gateway's start with "Will you sell subscriptions?"
 * ( pre-answered once a subscription product exists ), since subscriptions bill through Stripe and checkout takes cards through
 * one processor. Then every way shoppers can pay in one list ( cards, Apple Pay, Google Pay, Link, PayPal with Venmo and Pay
 * Later where PayPal offers them, Amazon Pay ( Pro, not in every country ), bank transfer ) with what carries each, and a preview
 * of the payment step.
 *
 * Nothing is stored twice: the page reads wp_easycart_admin_payment_v2's catalog and status, connects through the same Connect
 * links ( which come back here: back = setup ), opens the same gateway drawers ( settings-payment-v2.js binds to this page too ) and
 * writes the same options through set_enabled() / set_mode(). Its own writes ( AJAX ecv2_setup_payments ) are noted for Recent
 * changes with Undo; a drawer's save is the gateway's own form, as on Settings › Payment.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_payments' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_payments extends wp_easycart_admin_setup_area {

		/** The answer to "Will you sell subscriptions?" ( yes | no ); a setup answer, not a setting. */
		const SUBS_OPTION = 'wp_easycart_setup_subscriptions';

		/** Request cache: whether a subscription product exists. */
		private static $has_subs = null;

		public function slug() {
			return 'payments';
		}

		public function title() {
			return __( 'Payments', 'wp-easycart' );
		}

		public function order() {
			return 40;
		}

		public function icon() {
			return 'credit-card';
		}

		/** The declared settings page this one is drawn in place of ( 6.0.7 Payments and Taxes plan, D1 ). */
		const PAGE = 'payment';

		/** No sidebar entry of its own: the settings list has Payments ( D1 ). */
		public function group() {
			return '';
		}

		/** The page shows while Settings › Payments is declared. */
		public function has_page() {
			return class_exists( 'wp_easycart_admin_payment_v2' ) && class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE );
		}

		/** Drawn at Settings › Payments' own address. */
		public function page_slug() {
			return self::PAGE;
		}

		/** Settings › Payments. */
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

		/** Flex-Fees and View your checkout, beside the title. */
		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=fee' ) ) . '">' . esc_html__( 'Flex-Fees', 'wp-easycart' ) . ( wp_easycart_admin_payment_v2::pro_active() ? '' : ' ' . $this->pro_chip() ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_chip() escapes.
			$cart = function_exists( 'wpeasycart_links' ) ? (string) wpeasycart_links()->get_cart_page() : '';
			if ( '' !== $cart ) {
				echo '<a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( $cart ) . '" target="_blank" rel="noopener">' . esc_html__( 'View your checkout', 'wp-easycart' ) . '</a>';
			}
		}

		public function description() {
			return __( 'Who takes your card payments, every other way shoppers can pay, and whether payments are live.', 'wp-easycart' );
		}

		/* ---- What the store uses ---- */

		/**
		 * A gateway's name.
		 *
		 * @param string $key Gateway key.
		 * @return string
		 */
		private function label( $key ) {
			$gw = class_exists( 'wp_easycart_admin_payment_v2' ) ? wp_easycart_admin_payment_v2::gateway( $key ) : false;
			return ( $gw && ! empty( $gw['label'] ) ) ? wp_strip_all_tags( (string) $gw['label'] ) : (string) $key;
		}

		/**
		 * The card processor chosen now: stripe | square | other ( any other live gateway ) | '' ( none ).
		 *
		 * @return string
		 */
		public function current_way() {
			if ( ! class_exists( 'wp_easycart_admin_payment_v2' ) ) {
				return '';
			}
			$live = wp_easycart_admin_payment_v2::active( 'live' );
			if ( 'stripe_connect' === $live ) {
				return 'stripe';
			}
			if ( 'square' === $live ) {
				return 'square';
			}
			return '' === $live ? '' : 'other';
		}

		public function snapshot_way() {
			$way = $this->current_way();
			if ( '' !== $way ) {
				return $way;
			}
			if ( class_exists( 'wp_easycart_admin_payment_v2' ) && '' !== wp_easycart_admin_payment_v2::active( 'third_party' ) ) {
				return 'buttons';
			}
			return get_option( 'ec_option_use_direct_deposit' ) ? 'bank' : 'none';
		}

		/**
		 * Whether the store has a subscription product.
		 *
		 * @return bool
		 */
		public static function has_subscription_products() {
			if ( null === self::$has_subs ) {
				global $wpdb;
				self::$has_subs = (bool) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_subscription_item = 1 LIMIT 1' );
			}
			return self::$has_subs;
		}

		/**
		 * The answer to "Will you sell subscriptions?": yes | no | '' ( not asked ); a subscription product answers yes until the store
		 * says otherwise.
		 *
		 * @return string
		 */
		public function subscriptions_answer() {
			$saved = (string) get_option( self::SUBS_OPTION, '' );
			if ( in_array( $saved, array( 'yes', 'no' ), true ) ) {
				return $saved;
			}
			return self::has_subscription_products() ? 'yes' : '';
		}

		/**
		 * The three cards ( D12 ). Square shows where it takes payments, or while the store uses it.
		 *
		 * @return array key => title, desc, plan ( '' | pro ), gateway ( catalog key, '' for another gateway )
		 */
		public function ways() {
			$pro  = wp_easycart_admin_payment_v2::pro_active();
			$ways = array(
				'stripe' => array(
					'title'   => 'Stripe',
					'desc'    => $pro ? __( 'Cards, Apple Pay, Google Pay, Link and the ways to pay shoppers in your country use. Bills subscriptions too.', 'wp-easycart' ) : __( 'Cards on your checkout page. Bills subscriptions too. Apple Pay, Google Pay, Link and local ways to pay come with Pro.', 'wp-easycart' ),
					'plan'    => '',
					'gateway' => 'stripe_connect',
				),
			);
			if ( wp_easycart_admin_payment_v2::available_in( 'square' ) || 'square' === $this->current_way() ) {
				$ways['square'] = array(
					'title'   => 'Square',
					'desc'    => $pro ? __( 'Cards, Apple Pay and Google Pay. Your Square items, stock and gift cards can stay in step with this store.', 'wp-easycart' ) : __( 'Cards on your checkout page, with your Square items brought into your store. Apple Pay, Google Pay and keeping stock in step come with Pro.', 'wp-easycart' ),
					'plan'    => '',
					'gateway' => 'square',
				);
			}
			$names         = wp_easycart_admin_payment_v2::pro_examples( 3 );
			$ways['other'] = array(
				'title'   => __( 'Another gateway', 'wp-easycart' ),
				/* translators: %s: gateway names, such as "Moneris Canada, Bambora and Authorize.net" */
				'desc'    => $names ? sprintf( __( '%s, or any of the others we support. Cards on your checkout page.', 'wp-easycart' ), $this->join( $names ) ) : __( 'Any of the other gateways we support. Cards on your checkout page.', 'wp-easycart' ),
				'plan'    => 'pro',
				'gateway' => '',
			);
			/**
			 * The card processor choices on Store setup › Payments.
			 *
			 * @since 6.0.7
			 * @param array $ways key => title, desc, plan, gateway.
			 */
			return (array) apply_filters( 'wp_easycart_setup_payment_ways', $ways );
		}

		/**
		 * The live gateways another gateway can be: the store country's usual ones first, then the rest by name; never Stripe or
		 * Square ( their own cards ), a retired one, or one that does not take payments where the store is.
		 *
		 * @return array key => label
		 */
		public function other_gateways() {
			$first = array();
			$rest  = array();
			$local = wp_easycart_admin_payment_v2::local_favorites();
			$live  = wp_easycart_admin_payment_v2::active( 'live' );
			foreach ( wp_easycart_admin_payment_v2::catalog() as $key => $gw ) {
				if ( 'live' !== $gw['role'] || in_array( $key, array( 'stripe_connect', 'square', 'custom' ), true ) || ! empty( $gw['retired'] ) ) {
					continue;
				}
				if ( $key !== $live && ! wp_easycart_admin_payment_v2::available_in( $gw ) ) {
					continue;
				}
				$label = wp_strip_all_tags( (string) $gw['label'] );
				if ( in_array( $key, $local, true ) ) {
					$first[ $key ] = $label;
				} else {
					$rest[ $key ] = $label;
				}
			}
			$ordered = array();
			foreach ( $local as $key ) {
				if ( isset( $first[ $key ] ) ) {
					$ordered[ $key ] = $first[ $key ];
				}
			}
			asort( $rest, SORT_NATURAL | SORT_FLAG_CASE );
			return $ordered + $rest;
		}

		/**
		 * The plan lock on another gateway: '' | pro.
		 *
		 * @return string
		 */
		private function other_lock() {
			return wp_easycart_admin_payment_v2::pro_active() ? '' : 'pro';
		}

		/**
		 * The Pro button ( the trial first on Free stores ).
		 *
		 * @param string $feature Upsell feature.
		 * @param string $class   Button classes.
		 * @return string
		 */
		private function pro_button( $feature, $class = 'ecv2-btn' ) {
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'payments', $feature ) : '';
			return '<button type="button" class="' . esc_attr( $class ) . '" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
		}

		/**
		 * The plan chip ( Pro / Premium in the store's words ).
		 *
		 * @return string
		 */
		private function pro_chip() {
			return '<span class="ecsu-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>';
		}

		/**
		 * A Connect link ( Stripe, Square, PayPal ) that comes back to this page; inert while the EasyCart Connect terms wait
		 * ( settings-payment-v2.js asks them first, as on Settings › Payment ).
		 *
		 * @param string $key   Gateway key.
		 * @param string $label Words.
		 * @param bool   $test  The sandbox account.
		 * @param string $class Classes.
		 * @return string
		 */
		private function connect_link( $key, $label, $test = false, $class = 'ecv2-btn ecv2-btn-primary' ) {
			$urls = wp_easycart_admin_payment_v2::connect_urls( $key, 'setup' );
			$url  = $test ? ( isset( $urls['test'] ) ? $urls['test'] : '' ) : ( isset( $urls['live'] ) ? $urls['live'] : '' );
			if ( '' === $url ) {
				return '';
			}
			$gate = wp_easycart_admin_payment_v2::terms_gate();
			return '<a class="' . esc_attr( $class . ' ecpay-connect' ) . '" href="' . ( $gate ? '#' : esc_url( $url ) ) . '" data-href="' . esc_url( $url ) . '"' . ( $gate ? ' aria-disabled="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}

		/**
		 * A button that opens a gateway's settings in the drawer Settings › Payment uses.
		 *
		 * @param string $key   Gateway key ( manual = Bill later's wording and bank details ).
		 * @param string $label Words.
		 * @param string $class Classes.
		 * @return string
		 */
		private function drawer_button( $key, $label, $class = 'ecv2-btn' ) {
			if ( 'manual' === $key ) {
				return '<button type="button" class="' . esc_attr( $class ) . '" data-ecpay-manual="1">' . esc_html( $label ) . '</button>';
			}
			return '<button type="button" class="' . esc_attr( $class ) . '" data-ecpay-open="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>';
		}

		/**
		 * A button that writes through this page ( AJAX ecv2_setup_payments ).
		 *
		 * @param string $do    use | off | mode | subs.
		 * @param array  $data  Data attributes ( gateway, value ).
		 * @param string $label Words.
		 * @param string $class Classes.
		 * @return string
		 */
		private function write_button( $do, $data, $label, $class = 'ecv2-btn' ) {
			$attrs = ' data-ecsu-pay="' . esc_attr( $do ) . '"';
			foreach ( (array) $data as $name => $value ) {
				$attrs .= ' data-' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
			}
			return '<button type="button" class="' . esc_attr( $class ) . '"' . $attrs . '>' . esc_html( $label ) . '</button>';
		}

		/**
		 * A switch that writes one option through this page.
		 *
		 * @param string $key   Option ( switch_options() ).
		 * @param bool   $on    On.
		 * @param string $label Its name, for screen readers.
		 * @param string $text  Words shown beside it ( 6.0.7, a step's switch ): the whole line is then its label.
		 * @return string
		 */
		private function switch_html( $key, $on, $label, $text = '' ) {
			if ( '' !== $text ) {
				return '<label class="ecsu-switch"><span class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" data-ecsu-pay="switch" data-key="' . esc_attr( $key ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></span><span class="ecsu-switch-text">' . esc_html( $text ) . '</span></label>';
			}
			return '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" data-ecsu-pay="switch" data-key="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
		}

		/**
		 * 6.0.7: a switch that turns a gateway on or off through this page ( do use | off, as write_button() ), drawn like switch_html().
		 *
		 * @param string $gateway Gateway key ( manual = bank transfer ).
		 * @param bool   $on      On.
		 * @param string $label   Its name, for screen readers.
		 * @return string
		 */
		private function gateway_switch_html( $gateway, $on, $label ) {
			return '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" data-ecsu-pay="gateway" data-gateway="' . esc_attr( $gateway ) . '" aria-label="' . esc_attr( $label ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
		}

		/* ---- Summary and worth a look ---- */

		public function summary() {
			if ( ! class_exists( 'wp_easycart_admin_payment_v2' ) ) {
				return array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => array(),
				);
			}
			$live   = wp_easycart_admin_payment_v2::active( 'live' );
			$third  = wp_easycart_admin_payment_v2::active( 'third_party' );
			$manual = (bool) get_option( 'ec_option_use_direct_deposit' );
			$status = 'ready';
			$lines  = array();
			$others = array();
			if ( '' !== $third ) {
				$others[] = $this->label( $third );
			}
			if ( $manual ) {
				/* translators: %s: what shoppers see the pay-later choice called, such as Pay by bank transfer */
				$others[] = sprintf( __( 'Bill later ( “%s” )', 'wp-easycart' ), wp_strip_all_tags( wp_easycart_admin_payment_v2::manual_title() ) );
			}
			if ( '' !== $live ) {
				$state = wp_easycart_admin_payment_v2::status( $live );
				$name  = $this->label( $live );
				/* translators: %s: card processor, such as Stripe */
				$sentence = sprintf( __( 'Cards through %s.', 'wp-easycart' ), $name );
				if ( $others ) {
					/* translators: 1: card processor, 2: other ways to pay, such as "PayPal and bank transfer" */
					$sentence = sprintf( __( 'Cards through %1$s, plus %2$s.', 'wp-easycart' ), $name, $this->join( $others ) );
				}
				if ( $state && empty( $state['connected'] ) && empty( $state['locked'] ) ) {
					$status = 'todo';
					/* translators: %s: card processor */
					$lines[] = sprintf( __( '%s is chosen but not connected, so cards can’t be taken yet.', 'wp-easycart' ), $name );
				} elseif ( $state && ! empty( $state['test'] ) ) {
					$status = 'attention';
					/* translators: %s: card processor */
					$lines[] = sprintf( __( '%s is in test mode, so no real payments are taken.', 'wp-easycart' ), $name );
				}
			} elseif ( $others ) {
				/* translators: %s: ways to pay, such as "PayPal and bank transfer" */
				$sentence = sprintf( __( 'Shoppers pay with %s.', 'wp-easycart' ), $this->join( $others ) );
			} else {
				return array(
					'status'   => 'todo',
					'sentence' => __( 'No way to pay is set up, so shoppers can’t check out.', 'wp-easycart' ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Set up payments', 'wp-easycart' ),
						'url'   => $this->url(),
					),
				);
			}
			if ( 'ready' === $status && $this->worth() ) {
				$status = 'attention';
			}
			return array(
				'status'   => $status,
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => 'todo' === $status ? __( 'Set up payments', 'wp-easycart' ) : __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		public function worth() {
			$items = array();
			if ( ! class_exists( 'wp_easycart_admin_payment_v2' ) ) {
				return $items;
			}
			foreach ( wp_easycart_admin_payment_v2::retired_notes() as $key => $note ) {
				$items[] = array(
					'id'        => 'payments_retired_' . sanitize_key( $key ),
					'signature' => md5( (string) $note['title'] ),
					'tone'      => 'error' === $note['tone'] ? 'bad' : 'warn',
					'title'     => (string) $note['title'],
					'text'      => (string) $note['text'],
					'fix_label' => ! empty( $note['link'] ) ? (string) $note['link'] : __( 'Open Payments', 'wp-easycart' ),
					'fix_url'   => ! empty( $note['url'] ) ? (string) $note['url'] : $this->url(),
				);
			}
			/* Subscriptions bill through Stripe: subscription products for sale on a store that can't bill them ( wp_easycart_subscription_gateway ). */
			if ( class_exists( 'wp_easycart_subscription_gateway' ) && wp_easycart_subscription_gateway::stranded_products() > 0 ) {
				$live    = wp_easycart_admin_payment_v2::active( 'live' );
				$state   = wp_easycart_subscription_gateway::status();
				$text    = __( 'Subscriptions bill through Stripe, and this store takes no cards yet. Shoppers see that subscriptions aren’t available.', 'wp-easycart' );
				$anchor  = '#ecsu_pay_ways';
				if ( 'connect' === $state['reason'] ) {
					$text   = __( 'Stripe is chosen but not connected, so subscriptions can’t be billed.', 'wp-easycart' );
					$anchor = '#ecsu_step_connect';
				} elseif ( '' !== $live ) {
					/* translators: %s: card processor, such as Square */
					$text   = sprintf( __( 'Subscriptions bill through Stripe, and your cards go through %s. Shoppers see that subscriptions aren’t available.', 'wp-easycart' ), $this->label( $live ) );
					$anchor = '#ecsu_step_subscriptions';
				}
				$items[] = array(
					'id'        => 'payments_subscriptions_stripe',
					'signature' => md5( 'subs|' . $live . '|' . $state['reason'] ),
					'tone'      => 'bad',
					'title'     => __( 'Your subscription products can’t be bought', 'wp-easycart' ),
					'text'      => $text,
					'fix_label' => __( 'Take cards with Stripe', 'wp-easycart' ),
					'fix_url'   => $this->url() . $anchor,
				);
			}
			return $items;
		}

		/* ---- The page ---- */

		public function render_page() {
			$ways    = $this->ways();
			$current = $this->current_way();
			$this->print_flash();
			?>
			<section class="ecsu-card" id="ecsu_pay_ways" aria-labelledby="ecsu_pay_ways_title" data-live="<?php echo esc_attr( wp_easycart_admin_payment_v2::active( 'live' ) ); ?>">
				<div class="ecsu-card-head">
					<h2 id="ecsu_pay_ways_title"><?php esc_html_e( 'How do you take payments?', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Connect Stripe or Square for cards, and PayPal on its own or beside them. Each connects in a minute, and a test account lets you try your checkout first.', 'wp-easycart' ); ?></p>
				</div>
				<?php
				/* 6.0.7 ( Matt's review ): with no card processor yet, Stripe, Square and PayPal side by side and Another gateway across the row.
				   With one in use ( Stripe, Square or another gateway ), only its card, across the row, with Change payment gateway opening the
				   others under it ( print_change_panel() ); PayPal works on its own or beside any of them, so it stays in view after them. */
				$in_use = '' !== $current && isset( $ways[ $current ] );
				?>
				<div class="ecsu-ways ecsu-pay-ways" role="list">
					<?php
					if ( $in_use ) {
						$this->print_way( $current, $ways[ $current ], true, true );
					} else {
						foreach ( $ways as $key => $way ) {
							if ( 'other' !== $key ) {
								$this->print_way( $key, $way, false, false );
							}
						}
						$this->print_paypal_way();
						if ( isset( $ways['other'] ) ) {
							$this->print_way( 'other', $ways['other'], false, true );
						}
					}
					?>
				</div>
				<?php if ( $in_use ) : ?>
					<?php $this->print_change_panel( $ways, $current ); ?>
					<div class="ecsu-ways ecsu-pay-ways" role="list">
						<?php $this->print_paypal_way(); ?>
					</div>
				<?php endif; ?>
				<?php if ( wp_easycart_admin_payment_v2::show_fee_note() ) : /* D7: the Free plan's fee, said plainly, with the trial first */ ?>
					<div class="ecsu-pay-fee" id="ecsu_pay_fee">
						<p><b><?php esc_html_e( 'WP EasyCart fee: 2% of each sale on the Free plan', 'wp-easycart' ); ?></b> <?php esc_html_e( 'Stripe, Square and PayPal payments, on top of their own fees. Pro and Premium have no WP EasyCart fee.', 'wp-easycart' ); ?></p>
						<?php echo $this->pro_button( 'gateways', 'ecv2-btn ecv2-btn-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pro_button(). ?>
					</div>
				<?php endif; ?>
				<p class="ecsu-more">
					<?php
					if ( ! isset( $ways['square'] ) ) {
						/* translators: %s: country name */
						echo esc_html( sprintf( __( 'Square isn’t offered to stores in %s.', 'wp-easycart' ), wp_easycart_admin_payment_v2::country_name( wp_easycart_admin_payment_v2::store_country() ) ) ) . ' ';
					}
					if ( ! $in_use ) {
						esc_html_e( 'Not taking cards yet? PayPal on its own, or bank transfer below, is enough to start.', 'wp-easycart' );
					}
					?>
					<button type="button" class="ecsu-link" data-ecsu-open="ecsu_pay_catalog"><?php echo esc_html( sprintf( /* translators: %d: number of gateways. */ __( 'See every gateway ( %d )', 'wp-easycart' ), $this->catalog_count() ) ); ?></button>
				</p>
			</section>
			<?php
			if ( '' !== $current && isset( $ways[ $current ] ) ) {
				$title = 'other' === $current ? $this->label( wp_easycart_admin_payment_v2::active( 'live' ) ) : $ways[ $current ]['title'];
				/* translators: %s: card processor, such as Stripe */
				$this->print_steps_card( 'ecsu_pay_steps', sprintf( __( 'Steps for %s', 'wp-easycart' ), $title ), $this->steps( $current ) );
			}
			$this->print_methods();
			$this->print_modes();
			$this->print_fees();
			$this->print_some();
			$this->print_catalog();
		}

		/* ---- Live or test ( D6 ), fees ( D7 ), for some stores, every gateway ( D5 ) ---- */

		/** How many gateways the store can choose from ( every gateway's drawer ). */
		private function catalog_count() {
			$count = 0;
			foreach ( wp_easycart_admin_payment_v2::catalog() as $gw ) {
				if ( in_array( $gw['role'], array( 'live', 'third_party', 'wallet' ), true ) && empty( $gw['retired'] ) ) {
					++$count;
				}
			}
			return $count;
		}

		/**
		 * The ways to pay in use, each live or in test mode: the card processor, the checkout button ( PayPal or a hosted page ) and
		 * the store's own Amazon Pay account.
		 *
		 * @return array list of key, name, test, can ( the other mode can be switched to here ), text
		 */
		public function modes() {
			$out = array();
			foreach ( array( 'live', 'third_party', 'wallet' ) as $role ) {
				$key = wp_easycart_admin_payment_v2::active( $role );
				if ( '' === $key ) {
					continue;
				}
				$s  = wp_easycart_admin_payment_v2::status( $key );
				$gw = wp_easycart_admin_payment_v2::gateway( $key );
				if ( ! $s || empty( $s['enabled'] ) || empty( $s['connected'] ) || ! empty( $s['locked'] ) || ! $gw ) {
					continue;
				}
				$test = ! empty( $s['test'] );
				if ( $test ) {
					$can  = ! empty( $s['live_ready'] );
					$text = 'square' === $key ? __( 'Sandbox: a separate Square account, no real money.', 'wp-easycart' ) : __( 'Test cards and test accounts only: no real money moves.', 'wp-easycart' );
					if ( ! $can ) {
						$text .= ' ' . __( 'Connect your live account to take real payments.', 'wp-easycart' );
					}
				} else {
					$can  = ! empty( $s['test_ready'] );
					$text = __( 'Real payments are taken.', 'wp-easycart' );
					if ( ! $can ) {
						$text .= ' ' . ( wp_easycart_admin_payment_v2::connect_urls( $key ) ? __( 'Connect a test account to try your checkout without real money.', 'wp-easycart' ) : __( 'Add test keys in its settings to try your checkout without real money.', 'wp-easycart' ) );
					}
				}
				$out[] = array(
					'key'  => $key,
					'name' => $this->label( $key ),
					'test' => $test,
					'can'  => $can,
					'text' => $text,
				);
			}
			return $out;
		}

		/**
		 * Customers who pay in Stripe test mode while the store is live ( Users › Customers, each customer's switch ).
		 *
		 * @return int
		 */
		private function test_customers() {
			global $wpdb;
			if ( ! in_array( wp_easycart_admin_payment_v2::active( 'live' ), array( 'stripe', 'stripe_connect' ), true ) ) {
				return 0;
			}
			return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_user WHERE is_stripe_test_user = 1' );
		}

		/**
		 * Live or test, for the other ways to pay in use ( D6: PayPal, a hosted payment page, Amazon Pay ); going live asks first
		 * ( setup-payments-v2.js ). 6.0.7 ( Matt's review ): the card processor's mode is on its own card at the top, so it is left out
		 * here, and with nothing else in use the card isn't drawn. modes() still lists every one ( the AI assistants' get-payment-setup ).
		 */
		private function print_modes() {
			$live  = wp_easycart_admin_payment_v2::active( 'live' );
			$modes = array_values(
				array_filter(
					$this->modes(),
					function ( $mode ) use ( $live ) {
						return $mode['key'] !== $live;
					}
				)
			);
			if ( ! $modes ) {
				return;
			}
			?>
			<section class="ecsu-card" id="ecsu_pay_modes" aria-labelledby="ecsu_pay_modes_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_pay_modes_title"><?php esc_html_e( 'Live or test', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Your other ways to pay with a test mode. In test mode no real money moves; going live asks first. Your card processor’s is on its card above.', 'wp-easycart' ); ?></p>
				</div>
				<ul class="ecsu-pay-modes">
					<?php foreach ( $modes as $mode ) : ?>
						<li class="ecsu-pay-mode<?php echo $mode['test'] ? ' is-test' : ''; ?>" data-gateway="<?php echo esc_attr( $mode['key'] ); ?>">
							<span class="ecsu-pay-mode-main"><b><?php echo esc_html( $mode['name'] ); ?></b><span><?php echo esc_html( $mode['text'] ); ?></span></span>
							<span class="ecsu-chip <?php echo $mode['test'] ? 'is-attention' : 'is-ready'; ?>"><?php echo esc_html( $mode['test'] ? ( 'square' === $mode['key'] || 'paypal' === $mode['key'] ? __( 'Sandbox', 'wp-easycart' ) : __( 'Test mode', 'wp-easycart' ) ) : __( 'Live', 'wp-easycart' ) ); ?></span>
							<?php
							if ( $mode['can'] ) {
								$action = $this->write_button(
									'mode',
									array(
										'gateway' => $mode['key'],
										'value'   => $mode['test'] ? 'live' : 'test',
									),
									$mode['test'] ? __( 'Take live payments', 'wp-easycart' ) : __( 'Switch to test mode', 'wp-easycart' ),
									$mode['test'] ? 'ecv2-btn ecv2-btn-primary ecv2-btn-sm' : 'ecv2-btn ecv2-btn-sm'
								);
							} elseif ( $mode['test'] ) {
								$action = $this->connect_link( $mode['key'], __( 'Connect your live account', 'wp-easycart' ), false, 'ecv2-btn ecv2-btn-primary ecv2-btn-sm' );
							} elseif ( wp_easycart_admin_payment_v2::connect_urls( $mode['key'] ) ) {
								$action = $this->connect_link( $mode['key'], __( 'Connect a test account', 'wp-easycart' ), true, 'ecv2-btn ecv2-btn-sm' );
							} else {
								$action = $this->drawer_button( $mode['key'], __( 'Add test keys', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm' );
							}
							echo $action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- write_button(), connect_link() and drawer_button() escape.
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
			<?php
		}

		/**
		 * The Flex-Fee rules, in words ( D7 ): label, amount, the ways to pay they're for.
		 *
		 * @param int $limit How many.
		 * @return array list of label, amount, for; and the count under 'total'
		 */
		public function fee_rules( $limit = 3 ) {
			global $wpdb;
			$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_fee' );
			$types = array(
				'card'        => __( 'card payments', 'wp-easycart' ),
				'credit_card' => __( 'card payments', 'wp-easycart' ),
				'third_party' => 'PayPal',
				'manual_bill' => __( 'bank transfer', 'wp-easycart' ),
				'amazonpay'   => 'Amazon Pay',
				'affirm'      => 'Affirm',
			);
			$rules = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_fee ORDER BY fee_id ASC LIMIT %d', (int) $limit ) ) as $row ) {
				$for = array();
				foreach ( array_filter( array_map( 'trim', explode( ',', isset( $row->fee_payment_type ) ? (string) $row->fee_payment_type : '' ) ) ) as $type ) {
					$for[] = isset( $types[ $type ] ) ? $types[ $type ] : $type;
				}
				$rules[] = array(
					'label'  => '' !== trim( (string) $row->fee_label ) ? (string) $row->fee_label : __( 'Fee', 'wp-easycart' ),
					/* translators: %s: an amount of money, the subtotal a small order fee tops the cart up to ( 6.0.8 ). */
					'amount' => 1 === (int) $row->fee_type ? rtrim( rtrim( number_format( (float) $row->fee_rate, 3, '.', '' ), '0' ), '.' ) . '%' : ( 3 === (int) $row->fee_type ? sprintf( __( 'Up to %s', 'wp-easycart' ), self::money_text( isset( $row->fee_top_up ) ? (float) $row->fee_top_up : 0 ) ) : self::money_text( (float) $row->fee_price ) ),
					'for'    => array_values( array_unique( $for ) ),
				);
			}
			return array(
				'total' => $total,
				'rules' => $rules,
			);
		}

		/**
		 * An amount in the store's money, as text.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		private static function money_text( $amount ) {
			if ( isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) && method_exists( $GLOBALS['currency'], 'get_currency_display' ) ) {
				return wp_strip_all_tags( html_entity_decode( (string) $GLOBALS['currency']->get_currency_display( $amount, false ), ENT_QUOTES, 'UTF-8' ) );
			}
			return number_format( $amount, 2 );
		}

		/** Fees and discounts by way to pay: the Flex-Fee rules in one line each ( Pro ), or what they do with the trial ( D7 ). */
		private function print_fees() {
			$pro = wp_easycart_admin_payment_v2::pro_active();
			$fee = $pro ? $this->fee_rules() : array(
				'total' => 0,
				'rules' => array(),
			);
			$url = admin_url( 'admin.php?page=wp-easycart-settings&subpage=fee' );
			?>
			<section class="ecsu-card" id="ecsu_pay_fees" aria-labelledby="ecsu_pay_fees_title">
				<div class="ecsu-card-head ecsu-card-head-row">
					<div>
						<h2 id="ecsu_pay_fees_title"><?php esc_html_e( 'Fees and discounts by way to pay', 'wp-easycart' ); ?> <?php echo $pro ? '' : $this->pro_chip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_chip() escapes. ?></h2>
						<p><?php esc_html_e( 'Flex-Fees add or take off an amount by way to pay, place or customer role: a card fee, a discount for bank transfer.', 'wp-easycart' ); ?></p>
					</div>
					<?php if ( $pro ) : ?>
						<a class="ecv2-btn ecv2-btn-sm" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $fee['total'] ? __( 'Manage Flex-Fees', 'wp-easycart' ) : __( 'Add a Flex-Fee', 'wp-easycart' ) ); ?></a>
					<?php else : ?>
						<?php echo $this->pro_button( 'fees', 'ecv2-btn ecv2-btn-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pro_button(). ?>
					<?php endif; ?>
				</div>
				<?php if ( $pro && $fee['rules'] ) : ?>
					<ul class="ecsu-pay-fees">
						<?php foreach ( $fee['rules'] as $rule ) : ?>
							<li>
								<b><?php echo esc_html( $rule['label'] ); ?></b>
								<span class="ecsu-pay-fee-amount"><?php echo esc_html( $rule['amount'] ); ?></span>
								<?php /* translators: %s: ways to pay, such as "card payments". */ ?>
								<span class="ecsu-more"><?php echo esc_html( $rule['for'] ? sprintf( __( 'for %s', 'wp-easycart' ), $this->join( $rule['for'] ) ) : __( 'for every way to pay', 'wp-easycart' ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( $fee['total'] > count( $fee['rules'] ) ) : ?>
						<?php /* translators: %d: number of rules. */ ?>
						<p class="ecsu-more"><?php echo esc_html( sprintf( _n( '%d more rule', '%d more rules', $fee['total'] - count( $fee['rules'] ), 'wp-easycart' ), $fee['total'] - count( $fee['rules'] ) ) ); ?></p>
					<?php endif; ?>
					<p class="ecsu-more"><?php esc_html_e( 'Apple Pay and Google Pay count as card payments.', 'wp-easycart' ); ?></p>
				<?php elseif ( $pro ) : ?>
					<p class="ecsu-more"><?php esc_html_e( 'None yet: every way to pay costs the shopper the same.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
			</section>
			<?php
		}

		/**
		 * What only some stores use, folded until used: a hosted payment page in PayPal's place, Stripe with API keys, gateways that
		 * no longer take payments.
		 *
		 * @return array list of id, title, text, state, tone ( ok | off | plan | warn ), action ( escaped )
		 */
		public function some() {
			$pro     = wp_easycart_admin_payment_v2::pro_active();
			$third   = wp_easycart_admin_payment_v2::active( 'third_party' );
			$hosted  = '' !== $third && 'paypal' !== $third;
			$out     = array();
			$out[]   = array(
				'id'     => 'hosted',
				'title'  => __( 'A hosted payment page instead of PayPal', 'wp-easycart' ),
				'text'   => __( 'Redsys, PayFast, Skrill, 2Checkout and others send shoppers to the provider’s own page to pay. Checkout shows one of these or PayPal, never both.', 'wp-easycart' ),
				/* translators: %s: gateway name */
				'state'  => $hosted ? sprintf( __( '%s in use', 'wp-easycart' ), $this->label( $third ) ) : ( $pro ? __( 'Off', 'wp-easycart' ) : $this->plan_words( 'pro' ) ),
				'tone'   => $hosted ? 'ok' : ( $pro ? 'off' : 'plan' ),
				'action' => $hosted ? $this->drawer_button( $third, __( 'Open its settings', 'wp-easycart' ) ) : '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-open="ecsu_pay_catalog">' . esc_html__( 'See every gateway', 'wp-easycart' ) . '</button>',
			);
			$v1      = 'stripe' === wp_easycart_admin_payment_v2::active( 'live' );
			$out[]   = array(
				'id'     => 'stripe_keys',
				'title'  => __( 'Stripe with your own API keys', 'wp-easycart' ),
				'text'   => __( 'For stores set up before Stripe Connect: your live and test keys, no WP EasyCart fee. New stores connect Stripe instead.', 'wp-easycart' ),
				'state'  => $v1 ? __( 'In use', 'wp-easycart' ) : ( $pro ? __( 'Off', 'wp-easycart' ) : $this->plan_words( 'pro' ) ),
				'tone'   => $v1 ? 'ok' : ( $pro ? 'off' : 'plan' ),
				'action' => ( $v1 || $pro ) ? $this->drawer_button( 'stripe', $v1 ? __( 'Open its settings', 'wp-easycart' ) : __( 'Use API keys', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm' ) : $this->pro_button( 'gateways', 'ecv2-btn ecv2-btn-sm' ),
			);
			$retired = wp_easycart_admin_payment_v2::retired_notes();
			$out[]   = array(
				'id'     => 'retired',
				'title'  => __( 'Gateways that no longer take payments', 'wp-easycart' ),
				'text'   => __( 'Moneris USA, Dwolla and PayPal Advanced show only for a store still set to them, with a way to turn them off.', 'wp-easycart' ),
				/* translators: %d: number of gateways. */
				'state'  => $retired ? sprintf( _n( '%d to turn off', '%d to turn off', count( $retired ), 'wp-easycart' ), count( $retired ) ) : __( 'None', 'wp-easycart' ),
				'tone'   => $retired ? 'warn' : 'off',
				'action' => '',
			);
			return $out;
		}

		/** For some stores: what only some stores use, folded until used. */
		private function print_some() {
			?>
			<section class="ecsu-card" id="ecsu_pay_some" aria-labelledby="ecsu_pay_some_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_pay_some_title"><?php esc_html_e( 'For some stores', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Folded until a store uses them.', 'wp-easycart' ); ?></p>
				</div>
				<?php foreach ( $this->some() as $item ) : ?>
					<details class="ecsu-pay-some is-<?php echo esc_attr( $item['tone'] ); ?>" id="ecsu_pay_some_<?php echo esc_attr( $item['id'] ); ?>"<?php echo ( 'ok' === $item['tone'] || 'warn' === $item['tone'] ) ? ' open' : ''; ?>>
						<summary><b><?php echo esc_html( $item['title'] ); ?></b><span class="ecsu-chip <?php echo esc_attr( 'ok' === $item['tone'] ? 'is-ready' : ( 'warn' === $item['tone'] ? 'is-attention' : ( 'plan' === $item['tone'] ? 'is-plan' : 'is-off' ) ) ); ?>"><?php echo esc_html( $item['state'] ); ?></span></summary>
						<div class="ecsu-pay-some-body">
							<p><?php echo esc_html( $item['text'] ); ?></p>
							<?php echo $item['action']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in some(). ?>
						</div>
					</details>
				<?php endforeach; ?>
			</section>
			<?php
		}

		/**
		 * Every gateway ( D5 ): Settings › Payment's list of gateways, in a drawer. Choosing one opens its own drawer, as there.
		 */
		private function print_catalog() {
			$page = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
			$more = ( $page && isset( $page['sections']['more'] ) ) ? $page['sections']['more'] : array();
			?>
			<dialog class="ecsu-dialog ecsu-pay-catalog" id="ecsu_pay_catalog" aria-labelledby="ecsu_pay_catalog_title">
				<div class="ecsu-dialog-head"><h2 id="ecsu_pay_catalog_title"><?php esc_html_e( 'Every gateway', 'wp-easycart' ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">×</button></div>
				<div class="ecsu-dialog-body">
					<p class="ecsu-dialog-intro"><?php esc_html_e( 'Your country’s first. Choose one to open its settings; it takes over that part of checkout once it’s saved and turned on.', 'wp-easycart' ); ?></p>
					<?php wp_easycart_admin_payment_v2::render_more( $page, $more ); ?>
				</div>
			</dialog>
			<?php
		}

		/** What a Connect link that came back here did ( the same codes Settings › Payment reads ). */
		private function print_flash() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only codes set by the connection redirects.
			$success = isset( $_GET['success'] ) ? sanitize_key( wp_unslash( $_GET['success'] ) ) : '';
			$error   = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$texts = array(
				'stripe-live-connected'    => array( 'success', __( 'Stripe is connected and takes your card payments.', 'wp-easycart' ) ),
				'stripe-sandbox-connected' => array( 'success', __( 'Your Stripe test account is connected. No real payments are taken until you connect your live account.', 'wp-easycart' ) ),
				'square-connected'         => array( 'success', __( 'Square is connected and takes your card payments.', 'wp-easycart' ) ),
				'paypal-connected'         => array( 'success', __( 'PayPal is connected: its buttons show at checkout.', 'wp-easycart' ) ),
				'stripe-onboarding-error'  => array( 'warning', __( 'Stripe did not finish connecting. Try again, and finish the sign-up on Stripe’s side.', 'wp-easycart' ) ),
				'square-failed-to-connect' => array( 'warning', __( 'Square did not finish connecting. Try again, and make sure you finish the authorisation on Square’s side.', 'wp-easycart' ) ),
			);
			$code  = '' !== $error ? $error : $success;
			if ( '' !== $code && ! isset( $texts[ $code ] ) && is_callable( array( 'wp_easycart_admin_payment_v2', 'render_flash' ) ) ) {
				wp_easycart_admin_payment_v2::render_flash(); /* 6.0.7: every other code Settings › Payment answered ( Intuit, failures ) */
				return;
			}
			if ( ! isset( $texts[ $code ] ) || ! class_exists( 'wp_easycart_admin' ) || ! method_exists( 'wp_easycart_admin', 'notice_html' ) ) {
				return;
			}
			$actions = array();
			if ( 'square-connected' === $code ) {
				$actions[] = array(
					'label' => __( 'Bring your Square items into your store', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=import&source=square' ),
					'link'  => true,
				);
			}
			echo wp_easycart_admin::notice_html( $texts[ $code ][0], $texts[ $code ][1], array( 'actions' => $actions ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- notice_html() escapes every part.
		}

		/**
		 * One card processor's card. The card in use says plainly whether payments are live or in test mode, switches between them where
		 * both have an account, and opens its own settings ( 6.0.7, Matt's review ); Another gateway is a button that shows the list.
		 *
		 * @param string $key    stripe | square | other.
		 * @param array  $way    Way.
		 * @param bool   $in_use The store uses it now.
		 * @param bool   $wide   Across the row ( 6.0.7: the card in use, or the last of an odd number ).
		 */
		private function print_way( $key, $way, $in_use, $wide = false ) {
			$live    = wp_easycart_admin_payment_v2::active( 'live' );
			$gateway = 'other' === $key ? ( $in_use ? $live : '' ) : (string) $way['gateway'];
			$lock    = ( 'other' === $key && ! $in_use ) ? $this->other_lock() : '';
			$s       = '' !== $gateway ? wp_easycart_admin_payment_v2::status( $gateway ) : false;
			$mode    = $in_use ? $this->way_mode( $s ) : '';
			$title   = ( 'other' === $key && $in_use ) ? $this->label( $live ) : $way['title'];
			$desc    = $way['desc'];
			if ( 'other' === $key && $in_use ) {
				$gw   = wp_easycart_admin_payment_v2::gateway( $live );
				$desc = ( $gw && '' !== trim( wp_strip_all_tags( (string) $gw['desc'] ) ) ) ? wp_strip_all_tags( (string) $gw['desc'] ) : __( 'Another gateway, taking cards on your checkout page.', 'wp-easycart' );
			}
			$class = 'ecsu-way' . ( $in_use ? ' is-current' : '' ) . ( '' !== $lock ? ' is-locked' : '' ) . ( $wide ? ' is-wide' : '' ) . ( '' !== $mode ? ' is-' . $mode : '' );
			echo '<div class="' . esc_attr( $class ) . '" role="listitem" data-way="' . esc_attr( $key ) . '"><div class="ecsu-way-head"><span class="ecsu-way-name"><b class="ecsu-way-title">' . esc_html( $title ) . '</b>';
			if ( $in_use ) {
				echo '<span class="ecsu-chip is-ready">' . esc_html__( 'In use', 'wp-easycart' ) . '</span>';
			}
			echo '</span><span class="ecsu-plan' . ( '' === $way['plan'] ? ' is-free' : '' ) . '">' . esc_html( $this->plan_words( $way['plan'] ) ) . '</span></div>';
			echo '<p class="ecsu-way-desc">' . esc_html( $desc ) . '</p>';
			$picker = 'other' === $key && ! $in_use && '' === $this->other_lock();
			if ( $in_use ) {
				$this->print_way_status( $gateway, $s, true );
			} else {
				echo '<div class="ecsu-way-foot">';
				if ( 'pro' === $lock ) {
					echo $this->pro_button( 'gateways' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in pro_button().
				} elseif ( 'other' === $key ) {
					echo $this->reveal_button( __( 'Use another gateway', 'wp-easycart' ), 'ecv2-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in reveal_button().
				} elseif ( $s && ! empty( $s['ready'] ) ) {
					/* translators: %s: Stripe or Square */
					echo $this->write_button( 'use', array( 'gateway' => $way['gateway'] ), sprintf( __( 'Use %s', 'wp-easycart' ), $way['title'] ), 'ecv2-btn ecv2-btn-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in write_button().
				} else {
					/* translators: %s: Stripe or Square */
					echo $this->connect_link( $way['gateway'], sprintf( __( 'Connect %s', 'wp-easycart' ), $way['title'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in connect_link().
					/* 6.0.7 ( Matt ): a test account is one text link away ( Square calls it a sandbox ). */
					echo $this->connect_link( $way['gateway'], 'square' === $way['gateway'] ? __( 'or connect a sandbox account', 'wp-easycart' ) : __( 'or connect a test account', 'wp-easycart' ), true, 'ecsu-link ecsu-way-sandbox' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in connect_link().
				}
				echo '</div>';
			}
			if ( $picker ) {
				$this->print_gateway_picker( 'other' === $this->current_way() ? $live : '', '' !== $live ? $this->label( $live ) : '' );
			}
			echo '</div>';
		}

		/**
		 * 6.0.7 ( Matt: "PayPal should be something you can connect right at the top with Stripe or Square" ): PayPal's card beside them.
		 * PayPal works on its own or beside a card processor, so it never changes which one is in use. Not connected: Connect PayPal and a
		 * sandbox link; connected but off: Turn on PayPal; on: live or sandbox, Settings, and the other account's Connect.
		 */
		private function print_paypal_way() {
			$s = wp_easycart_admin_payment_v2::status( 'paypal' );
			if ( ! $s ) {
				return;
			}
			$on    = ! empty( $s['enabled'] ) && ! empty( $s['connected'] );
			$set   = $on || ! empty( $s['ready'] );
			$test  = ! empty( $s['test'] );
			$class = 'ecsu-way ecsu-way-paypal' . ( $on ? ' is-current is-' . ( $test ? 'test' : 'live' ) : '' );
			echo '<div class="' . esc_attr( $class ) . '" role="listitem" data-way="paypal"><div class="ecsu-way-head"><span class="ecsu-way-name"><b class="ecsu-way-title">PayPal</b>';
			if ( $on ) {
				echo '<span class="ecsu-chip is-ready">' . esc_html__( 'On', 'wp-easycart' ) . '</span>';
			}
			echo '</span><span class="ecsu-plan is-free">' . esc_html( $this->plan_words( '' ) ) . '</span></div>';
			echo '<p class="ecsu-way-desc">' . esc_html__( 'PayPal, Venmo and Pay Later buttons at checkout, on its own or beside Stripe or Square.', 'wp-easycart' ) . '</p>';
			$foot = array();
			if ( $on ) {
				/* Both accounts connected: the Live / Test switch the card processor has ( do=mode ), both lines printed for it to show. */
				$both  = ! empty( $s['live_ready'] ) && ! empty( $s['test_ready'] );
				$lines = array();
				if ( $both || ! $test ) {
					$lines['live'] = array( __( 'Live', 'wp-easycart' ), __( 'Real PayPal payments are taken.', 'wp-easycart' ) );
				}
				if ( $both || $test ) {
					$lines['test'] = array( __( 'Sandbox', 'wp-easycart' ), __( 'PayPal’s sandbox: test accounts only, no real money moves.', 'wp-easycart' ) );
				}
				$this->print_mode_banner( $test ? 'test' : 'live', $lines, $both ? $this->mode_switch( 'paypal', 'PayPal', $test ) : '' );
				$foot[] = $this->drawer_button( 'paypal', __( 'Settings', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm ecsu-way-settings' );
				if ( $test && empty( $s['live_ready'] ) ) {
					$foot[] = $this->connect_link( 'paypal', __( 'Connect your live account', 'wp-easycart' ), false, 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' );
				} elseif ( ! $test && empty( $s['test_ready'] ) ) {
					$foot[] = $this->connect_link( 'paypal', __( 'Connect a sandbox account', 'wp-easycart' ), true, 'ecsu-link ecsu-way-sandbox' );
				}
				$foot[] = $this->write_button( 'off', array( 'gateway' => 'paypal' ), __( 'Turn off', 'wp-easycart' ), 'ecsu-link' );
			} elseif ( $set ) {
				$foot[] = $this->write_button( 'use', array( 'gateway' => 'paypal' ), __( 'Turn on PayPal', 'wp-easycart' ), 'ecv2-btn ecv2-btn-primary' );
				$foot[] = $this->drawer_button( 'paypal', __( 'Settings', 'wp-easycart' ), 'ecsu-link' );
			} else {
				$foot[] = $this->connect_link( 'paypal', __( 'Connect PayPal', 'wp-easycart' ) );
				$foot[] = $this->connect_link( 'paypal', __( 'or connect a sandbox account', 'wp-easycart' ), true, 'ecsu-link ecsu-way-sandbox' );
			}
			$this->print_way_foot( $foot );
			echo '</div>';
		}

		/**
		 * Where the gateway in use stands: live | test ( connected ) | todo ( not connected ) | warn ( retired, needs a plan or an update ).
		 *
		 * @param array|false $s Status.
		 * @return string
		 */
		private function way_mode( $s ) {
			if ( ! $s ) {
				return 'todo';
			}
			if ( in_array( (string) $s['state'], array( 'retired', 'locked', 'update' ), true ) ) {
				return 'warn';
			}
			if ( empty( $s['connected'] ) ) {
				return 'todo';
			}
			return ! empty( $s['test'] ) ? 'test' : 'live';
		}

		/**
		 * The card in use: a banner saying live or test mode ( amber for test ), the Live / Test switch where both have an account
		 * ( a mode without one offers its Connect or keys instead ), and Settings ( 6.0.7, Matt's review ).
		 *
		 * @param string      $gateway Gateway key.
		 * @param array|false $s       Status.
		 * @param bool        $change  Change payment gateway, which opens the other card processors ( print_change_panel() ).
		 */
		private function print_way_status( $gateway, $s, $change ) {
			$name     = $this->label( $gateway );
			$state    = $s ? (string) $s['state'] : '';
			$connect  = (bool) wp_easycart_admin_payment_v2::connect_urls( $gateway );
			$settings = $this->drawer_button( $gateway, __( 'Settings', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm ecsu-way-settings' );
			$change   = $change ? $this->change_button() : '';
			$foot     = array();
			if ( in_array( $state, array( 'retired', 'locked', 'update' ), true ) ) {
				$words = array(
					'retired' => array( __( 'No longer takes payments', 'wp-easycart' ), __( 'Shoppers can’t pay by card until you choose another gateway.', 'wp-easycart' ) ),
					/* translators: %s: gateway name */
					'locked'  => array( __( 'Needs a plan', 'wp-easycart' ), sprintf( __( '%s stays selected, but takes no payments without an active license.', 'wp-easycart' ), $name ) ),
					'update'  => array( __( 'Update WP EasyCart PRO', 'wp-easycart' ), __( 'A newer WP EasyCart PRO runs this gateway.', 'wp-easycart' ) ),
				);
				$this->print_mode_banner( 'warn', array( 'warn' => $words[ $state ] ) );
				if ( 'locked' === $state ) {
					$foot[] = $this->pro_button( 'gateways', 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' );
				} elseif ( 'update' === $state ) {
					$foot[] = '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'wp-easycart' ) . '</a>';
				}
				if ( 'retired' !== $state ) {
					$foot[] = $settings;
				}
				$foot[] = $change;
				$this->print_way_foot( $foot );
				return;
			}
			$test = $s && ! empty( $s['test'] );
			if ( ! $s || empty( $s['connected'] ) ) {
				$other = $s && ( $test ? ! empty( $s['live_ready'] ) : ! empty( $s['test_ready'] ) );
				$this->print_mode_banner(
					'todo',
					array(
						/* translators: %s: gateway name */
						'todo' => array( $test ? __( 'No test account connected', 'wp-easycart' ) : __( 'Not connected yet', 'wp-easycart' ), $connect ? sprintf( __( 'Cards can’t be taken until %s is connected.', 'wp-easycart' ), $name ) : __( 'Cards can’t be taken until its details are saved.', 'wp-easycart' ) ),
					)
				);
				if ( $connect ) {
					/* translators: %s: gateway name */
					$foot[] = $test ? $this->connect_link( $gateway, __( 'Connect a test account', 'wp-easycart' ), true, 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' ) : $this->connect_link( $gateway, sprintf( __( 'Connect %s', 'wp-easycart' ), $name ), false, 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' );
					$foot[] = $settings;
				} else {
					$foot[] = $this->drawer_button( $gateway, __( 'Enter its details', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' );
				}
				if ( $other ) {
					$foot[] = $this->write_button(
						'mode',
						array(
							'gateway' => $gateway,
							'value'   => $test ? 'live' : 'test',
						),
						$test ? __( 'Use the live account', 'wp-easycart' ) : __( 'Use the test account', 'wp-easycart' ),
						'ecsu-link'
					);
				}
				$foot[] = $change;
				$this->print_way_foot( $foot );
				return;
			}
			$both  = ! empty( $s['live_ready'] ) && ! empty( $s['test_ready'] );
			$lines = array();
			if ( $both || ! $test ) {
				$merchant = 'square' === $gateway ? trim( (string) get_option( 'ec_option_square_merchant_name' ) ) : '';
				/* translators: %s: business name on the Square account */
				$lines['live'] = array( __( 'Live', 'wp-easycart' ), '' !== $merchant ? sprintf( __( 'Real cards are charged, to %s.', 'wp-easycart' ), $merchant ) : __( 'Real cards are charged.', 'wp-easycart' ) );
			}
			if ( $both || $test ) {
				$lines['test'] = array( __( 'Test mode', 'wp-easycart' ), 'square' === $gateway ? __( 'Square’s sandbox: test cards only, no real money moves.', 'wp-easycart' ) : __( 'Test cards only, no real payments are taken.', 'wp-easycart' ) );
			}
			$this->print_mode_banner( $test ? 'test' : 'live', $lines, $both ? $this->mode_switch( $gateway, $name, $test ) : '' );
			$foot[] = $settings;
			if ( $test && empty( $s['live_ready'] ) ) {
				$foot[] = $connect ? $this->connect_link( $gateway, __( 'Connect your live account', 'wp-easycart' ), false, 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' ) : $this->drawer_button( $gateway, __( 'Add live keys', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm ecv2-btn-primary' );
			} elseif ( ! $test && empty( $s['test_ready'] ) ) {
				if ( $connect ) {
					$foot[] = $this->connect_link( $gateway, __( 'Connect a test account', 'wp-easycart' ), true, 'ecsu-link' );
				} elseif ( 'stripe' === $gateway ) {
					$foot[] = $this->drawer_button( 'stripe', __( 'Add test keys', 'wp-easycart' ), 'ecsu-link' );
				}
			}
			$foot[]  = $change;
			$testers = ( ! $test && in_array( $gateway, array( 'stripe', 'stripe_connect' ), true ) ) ? $this->test_customers() : 0;
			$this->print_way_foot( $foot );
			if ( $testers > 0 ) {
				echo '<p class="ecsu-pay-testers">';
				/* translators: %d: number of customers. */
				echo '<b>' . esc_html( sprintf( _n( '%d customer pays in Stripe test mode', '%d customers pay in Stripe test mode', $testers, 'wp-easycart' ), $testers ) ) . '</b> ';
				echo esc_html__( 'while everyone else pays live. Set on each customer.', 'wp-easycart' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-users&subpage=accounts' ) ) . '">' . esc_html__( 'Customers', 'wp-easycart' ) . '</a></p>';
			}
		}

		/**
		 * The banner of the card in use. With both a live and a test line, the card's is-live / is-test class shows one of them, so the
		 * switch can show the new mode at once ( setup-payments-v2.js ) before the page is drawn again.
		 *
		 * @param string $tone    live | test | todo | warn.
		 * @param array  $lines   mode => array( title, words ).
		 * @param string $control The Live / Test switch, escaped.
		 */
		private function print_mode_banner( $tone, $lines, $control = '' ) {
			echo '<div class="ecsu-way-mode is-' . esc_attr( $tone ) . '"><span class="ecsu-way-mode-text">';
			foreach ( $lines as $mode => $line ) {
				echo '<span class="ecsu-way-mode-line" data-mode="' . esc_attr( $mode ) . '"><b>' . esc_html( $line[0] ) . '</b> <span>' . esc_html( $line[1] ) . '</span></span>';
			}
			echo '</span>' . $control . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- mode_switch() escapes.
		}

		/**
		 * Live / Test for the gateway in use ( do=mode ): two buttons in a group, the mode in use pressed; going live asks first.
		 *
		 * @param string $gateway Gateway key.
		 * @param string $name    Its name.
		 * @param bool   $test    In test mode now.
		 * @return string
		 */
		private function mode_switch( $gateway, $name, $test ) {
			/* translators: %s: gateway name, such as Stripe */
			$html = '<div class="ecsu-way-seg" role="group" aria-label="' . esc_attr( sprintf( __( '%s payments: live or test mode', 'wp-easycart' ), $name ) ) . '">';
			foreach ( array(
				'live' => __( 'Live', 'wp-easycart' ),
				'test' => __( 'Test', 'wp-easycart' ),
			) as $value => $words ) {
				$on    = ( 'test' === $value ) === $test;
				$html .= '<button type="button" class="ecsu-way-seg-btn' . ( $on ? ' is-on' : '' ) . '" data-ecsu-pay="mode" data-gateway="' . esc_attr( $gateway ) . '" data-value="' . esc_attr( $value ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $words ) . '</button>';
			}
			return $html . '</div>';
		}

		/**
		 * The card's buttons, in one row.
		 *
		 * @param array $parts Escaped buttons and links ( '' skipped ).
		 */
		private function print_way_foot( $parts ) {
			$parts = array_filter( (array) $parts, 'strlen' );
			if ( $parts ) {
				echo '<div class="ecsu-way-foot">' . implode( '', $parts ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
			}
		}

		/**
		 * The button that shows Another gateway's list.
		 *
		 * @param string $label   Words.
		 * @param string $classes Classes.
		 * @return string
		 */
		private function reveal_button( $label, $classes ) {
			return '<button type="button" class="' . esc_attr( $classes . ' ecsu-gw-reveal' ) . '" aria-expanded="false" aria-controls="ecsu_gw_pick">' . esc_html( $label ) . '</button>';
		}

		/**
		 * Change payment gateway, on the card in use ( 6.0.7, Matt's review ): opens the other card processors under it.
		 *
		 * @return string
		 */
		private function change_button() {
			return '<button type="button" class="ecv2-btn ecv2-btn-sm ecsu-pay-change-btn" aria-expanded="' . ( $this->change_open() ? 'true' : 'false' ) . '" aria-controls="ecsu_pay_change">' . esc_html__( 'Change payment gateway', 'wp-easycart' ) . '</button>';
		}

		/**
		 * The change panel starts open while the card processor in use no longer takes payments ( retired ): there is nothing to keep.
		 *
		 * @return bool
		 */
		private function change_open() {
			$live = wp_easycart_admin_payment_v2::active( 'live' );
			$s    = '' !== $live ? wp_easycart_admin_payment_v2::status( $live ) : false;
			return $s && 'retired' === (string) $s['state'];
		}

		/**
		 * The other card processors, hidden under the card in use until Change payment gateway is pressed ( 6.0.7, Matt: "if you have
		 * Stripe or Square ( or another gateway ) enabled, that becomes the card shown with a method to change payment gateway that opens
		 * to allow Square or another gateway ( or Stripe, depending on the setup )" ): Stripe and Square side by side as they stand ( Use,
		 * or Connect and a test account ), then Another gateway with its list ( the plans on Free ). Nothing changes until one is chosen.
		 *
		 * @param array  $ways    ways().
		 * @param string $current current_way().
		 */
		private function print_change_panel( $ways, $current ) {
			$name = 'other' === $current ? $this->label( wp_easycart_admin_payment_v2::active( 'live' ) ) : $ways[ $current ]['title'];
			echo '<div class="ecsu-pay-change" id="ecsu_pay_change"' . ( $this->change_open() ? '' : ' hidden' ) . '>';
			echo '<div class="ecsu-pay-change-head"><b id="ecsu_pay_change_title" tabindex="-1">' . esc_html__( 'Change payment gateway', 'wp-easycart' ) . '</b>';
			/* translators: %s: the card processor in use, such as Stripe */
			echo '<span>' . esc_html( sprintf( __( '%s keeps taking your card payments until you choose another one here.', 'wp-easycart' ), $name ) ) . '</span>';
			echo '<button type="button" class="ecsu-link ecsu-pay-change-close">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button></div>';
			echo '<div class="ecsu-ways ecsu-pay-ways" role="list" aria-labelledby="ecsu_pay_change_title">';
			foreach ( $ways as $key => $way ) {
				if ( $key !== $current && 'other' !== $key ) {
					$this->print_way( $key, $way, false, false );
				}
			}
			if ( isset( $ways['other'] ) ) {
				$this->print_way( 'other', $ways['other'], false, true );
			}
			echo '</div></div>';
		}

		/**
		 * Another gateway's list, hidden until Use / Change to another gateway is pressed: nothing chosen at first ( Matt ), the store
		 * country's usual gateways first, a search over them, and Set it up opening the chosen one's settings, whose "Save and turn on"
		 * makes it the card processor.
		 *
		 * @param string $exclude The gateway in use ( not offered again ).
		 * @param string $in_use  The name of the card processor in use, '' for none.
		 */
		private function print_gateway_picker( $exclude, $in_use ) {
			$list = $this->other_gateways();
			unset( $list[ $exclude ] );
			if ( ! $list ) {
				return;
			}
			$local   = wp_easycart_admin_payment_v2::local_favorites();
			$country = wp_easycart_admin_payment_v2::store_country();
			/* translators: %s: country name */
			$usual = '' !== $country ? sprintf( __( 'Usual in %s', 'wp-easycart' ), wp_easycart_admin_payment_v2::country_name( $country ) ) : __( 'Suggested', 'wp-easycart' );
			echo '<div class="ecsu-gw-pick" id="ecsu_gw_pick" hidden>';
			echo '<label class="ecsu-gw-pick-label" id="ecsu_pay_gateway_label" for="ecsu_pay_gateway">' . esc_html__( 'Which gateway?', 'wp-easycart' ) . '</label>';
			echo '<div class="ecsu-inline"><select class="ecsu-in" id="ecsu_pay_gateway" data-ecsu-pay-pick="1" aria-labelledby="ecsu_pay_gateway_label" data-ecsu-combo="' . esc_attr__( 'Search gateways…', 'wp-easycart' ) . '">';
			echo '<option value="" selected>' . esc_html__( 'Choose a gateway…', 'wp-easycart' ) . '</option>';
			$group = '';
			foreach ( $list as $key => $label ) {
				$now = in_array( $key, $local, true ) ? 'local' : 'rest';
				if ( $now !== $group ) {
					echo ( '' !== $group ? '</optgroup>' : '' ) . '<optgroup label="' . esc_attr( 'local' === $now ? $usual : __( 'Every other gateway', 'wp-easycart' ) ) . '">';
					$group = $now;
				}
				echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</optgroup></select>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary ecsu-gw-open" data-ecpay-open="" disabled>' . esc_html__( 'Set it up', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecsu-link ecsu-gw-cancel">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button></div>';
			/* translators: %s: card processor in use, such as Stripe */
			echo '<p class="ecsu-gw-pick-note">' . esc_html( '' !== $in_use ? sprintf( __( 'Its settings open here. Save and turn it on, and it takes your card payments in place of %s.', 'wp-easycart' ), $in_use ) : __( 'Its settings open here. Save and turn it on, and it takes your card payments.', 'wp-easycart' ) ) . '</p>';
			echo '</div>';
		}

		/**
		 * The steps of the card processor in use, each a live check.
		 *
		 * @param string $way stripe | square | other.
		 * @return array
		 */
		public function steps( $way ) {
			$steps = array();
			$pro   = wp_easycart_admin_payment_v2::pro_active();
			switch ( $way ) {
				case 'stripe':
					$s       = wp_easycart_admin_payment_v2::status( 'stripe_connect' );
					$steps[] = $this->connection_step( 'stripe_connect', 'Stripe', $s );
					$steps[] = $this->wallet_step( 'stripe', $s );
					/* Stripe's local ways to pay are switched in What shoppers can pay with ( 6.0.7, Matt ), not a step of their own. */
					$steps[] = ! empty( $s['connected'] ) ? $this->step( 'subscriptions', 'done', __( 'Subscriptions', 'wp-easycart' ), __( 'Ready: subscription products bill through this Stripe account.', 'wp-easycart' ) ) : $this->step( 'subscriptions', 'optional', __( 'Subscriptions', 'wp-easycart' ), __( 'Subscription products bill through Stripe once it is connected.', 'wp-easycart' ) );
					break;

				case 'square':
					$s        = wp_easycart_admin_payment_v2::status( 'square' );
					$steps[]  = $this->subscriptions_step( 'Square' );
					$steps[]  = $this->connection_step( 'square', 'Square', $s );
					$location = class_exists( 'ec_square' ) && method_exists( 'ec_square', 'saved_location_id' ) ? ec_square::saved_location_id( ! empty( $s['test'] ) ) : '';
					$steps[]  = $this->step( 'location', '' !== (string) $location ? 'done' : ( ! empty( $s['connected'] ) ? 'todo' : 'optional' ), __( 'Your Square location', 'wp-easycart' ), '' !== (string) $location ? __( 'Payments are recorded against the location you chose.', 'wp-easycart' ) : __( 'Payments and stock are recorded against it. Your first location is used until you choose.', 'wp-easycart' ), ! empty( $s['connected'] ) ? $this->drawer_button( 'square', __( 'Choose the location', 'wp-easycart' ) ) : '' );
					$import   = admin_url( 'admin.php?page=wp-easycart-products&subpage=import&source=square' );
					$sync     = (bool) get_option( 'ec_option_square_auto_product_sync' );
					$stock    = (bool) get_option( 'ec_option_square_auto_sync' );
					if ( $pro ) {
						$text = $sync ? __( 'Kept in sync: items you add or change in Square appear here.', 'wp-easycart' ) : __( 'Bring them in once and edit them here, or keep them in sync with Square.', 'wp-easycart' );
						$html = '<div class="ecsu-actions"><a class="ecv2-btn" href="' . esc_url( $import ) . '">' . esc_html__( 'Import from Square', 'wp-easycart' ) . '</a>' . $this->drawer_button( 'square', __( 'Sync settings', 'wp-easycart' ), 'ecsu-link' ) . '</div>';
					} else {
						$text = __( 'Bring them into your store once, then edit them here. Keeping them in sync with Square is part of Pro.', 'wp-easycart' );
						$html = '<div class="ecsu-actions"><a class="ecv2-btn" href="' . esc_url( $import ) . '">' . esc_html__( 'Import from Square', 'wp-easycart' ) . '</a>' . $this->pro_chip() . '</div>';
					}
					$steps[] = $this->step( 'items', $sync ? 'done' : 'optional', __( 'Do you keep your items in Square?', 'wp-easycart' ), $text, ! empty( $s['connected'] ) ? $html : '' );
					if ( $pro ) {
						$steps[] = $this->step( 'stock', $stock ? 'done' : 'optional', __( 'Stock follows Square', 'wp-easycart' ), $stock ? __( 'On: stock counts come from Square every hour.', 'wp-easycart' ) : __( 'Stock counts come from Square every hour.', 'wp-easycart' ), ! empty( $s['connected'] ) ? $this->drawer_button( 'square', __( 'Sync settings', 'wp-easycart' ) ) : '' );
						$steps[] = $this->giftcard_step( $s );
					} else {
						$steps[] = $this->step( 'giftcards', 'optional', __( 'Stock and Square gift cards', 'wp-easycart' ), __( 'Stock that follows Square, and paying with the gift cards you sell at your register. Part of Pro.', 'wp-easycart' ), $this->pro_button( 'square' ) );
					}
					$steps[] = $this->wallet_step( 'square', $s );
					break;

				case 'other':
					$live    = wp_easycart_admin_payment_v2::active( 'live' );
					$name    = $this->label( $live );
					$s       = wp_easycart_admin_payment_v2::status( $live );
					$steps[] = $this->subscriptions_step( $name );
					if ( $s && 'retired' === $s['state'] ) {
						$steps[] = $this->step( 'details', 'warn', __( 'It no longer takes payments', 'wp-easycart' ), __( 'Choose another one with Change payment gateway above.', 'wp-easycart' ) );
						break;
					}
					if ( $s && 'locked' === $s['state'] ) {
						/* translators: %s: gateway name */
						$steps[] = $this->step( 'details', 'warn', sprintf( __( '%s needs a plan', 'wp-easycart' ), $name ), __( 'It stays selected, but takes no payments without an active license.', 'wp-easycart' ), $this->pro_button( 'gateways' ) );
						break;
					}
					if ( $s && 'update' === $s['state'] ) {
						$steps[] = $this->step( 'details', 'warn', __( 'Update WP EasyCart PRO', 'wp-easycart' ), __( 'A newer WP EasyCart PRO runs this gateway.', 'wp-easycart' ), '<a class="ecv2-btn" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'wp-easycart' ) . '</a>' );
						break;
					}
					$connected = $s && ! empty( $s['connected'] );
					/* translators: %s: gateway name */
					$steps[] = $this->step( 'details', $connected ? 'done' : 'todo', sprintf( __( 'Your %s details', 'wp-easycart' ), $name ), $connected ? __( 'Saved. Change them any time.', 'wp-easycart' ) : __( 'From your gateway account. Save them and the gateway takes your card payments.', 'wp-easycart' ), $this->drawer_button( $live, $connected ? __( 'Open its settings', 'wp-easycart' ) : __( 'Enter them', 'wp-easycart' ), $connected ? 'ecv2-btn' : 'ecv2-btn ecv2-btn-primary' ) );
					$gw      = wp_easycart_admin_payment_v2::gateway( $live );
					if ( $connected && $gw && ! empty( $gw['test'] ) ) {
						$steps[] = $this->mode_step( $live, $name, $s );
					}
					if ( 'nmi' === $live ) {
						$wallets = get_option( 'ec_option_nmi_google_pay' ) || get_option( 'ec_option_nmi_apple_pay' );
						$steps[] = $this->step( 'wallets', $wallets ? 'done' : 'optional', __( 'Apple Pay and Google Pay', 'wp-easycart' ), __( 'Through NMI’s secure card fields, beside the card form.', 'wp-easycart' ), $this->drawer_button( 'nmi', __( 'Wallet settings', 'wp-easycart' ) ) );
					} else {
						/* translators: %s: gateway name */
						$steps[] = $this->step( 'wallets', 'optional', __( 'Apple Pay and Google Pay', 'wp-easycart' ), sprintf( __( 'Not offered with %s. They come with Stripe, Square or NMI; PayPal and Amazon Pay below add express buttons.', 'wp-easycart' ), $name ) );
					}
					break;
			}
			/**
			 * The steps of the card processor in use on Store setup › Payments.
			 *
			 * @since 6.0.7
			 * @param array  $steps Steps: key, state ( done | todo | warn | optional ), title, text, html ( escaped ).
			 * @param string $way   stripe | square | other.
			 */
			return (array) apply_filters( 'wp_easycart_setup_payment_steps', $steps, $way );
		}

		/**
		 * Connect Stripe or Square, then live or test.
		 *
		 * @param string $key  Gateway key.
		 * @param string $name Its name.
		 * @param array  $s    Status.
		 * @return array Step.
		 */
		private function connection_step( $key, $name, $s ) {
			$merchant = 'square' === $key ? trim( (string) get_option( 'ec_option_square_merchant_name' ) ) : '';
			if ( empty( $s['connected'] ) ) {
				/* translators: %s: Stripe or Square */
				$html = '<div class="ecsu-actions">' . $this->connect_link( $key, sprintf( __( 'Connect %s', 'wp-easycart' ), $name ) ) . $this->connect_link( $key, __( 'Connect a test account', 'wp-easycart' ), true, 'ecsu-link' ) . '</div>';
				/* translators: %s: Stripe or Square */
				return $this->step( 'connect', 'todo', sprintf( __( 'Connect %s', 'wp-easycart' ), $name ), sprintf( __( 'Opens %s to sign in or sign up, then comes back here.', 'wp-easycart' ), $name ), $html );
			}
			if ( ! empty( $s['test'] ) ) {
				$html = ! empty( $s['live_ready'] ) ? $this->write_button(
					'mode',
					array(
						'gateway' => $key,
						'value'   => 'live',
					),
					__( 'Take live payments', 'wp-easycart' ),
					'ecv2-btn ecv2-btn-primary'
				) : $this->connect_link( $key, __( 'Connect your live account', 'wp-easycart' ) );
				/* translators: %s: Stripe or Square */
				return $this->step( 'connect', 'warn', sprintf( __( '%s is in test mode', 'wp-easycart' ), $name ), __( 'Test cards work; no real payments are taken.', 'wp-easycart' ), '<div class="ecsu-actions">' . $html . $this->drawer_button( $key, __( 'Manage', 'wp-easycart' ), 'ecsu-link' ) . '</div>' );
			}
			$text = '' !== $merchant ? sprintf( /* translators: %s: business name */ __( 'Live, as %s.', 'wp-easycart' ), $merchant ) : __( 'Live: real cards are charged.', 'wp-easycart' );
			$more = ! empty( $s['test_ready'] ) ? $this->write_button(
				'mode',
				array(
					'gateway' => $key,
					'value'   => 'test',
				),
				__( 'Switch to test mode', 'wp-easycart' ),
				'ecsu-link'
			) : '';
			/* translators: %s: Stripe or Square */
			return $this->step( 'connect', 'done', sprintf( __( '%s is connected', 'wp-easycart' ), $name ), $text, '<div class="ecsu-actions">' . $this->drawer_button( $key, __( 'Manage', 'wp-easycart' ) ) . $more . '</div>' );
		}

		/**
		 * Another gateway's test mode.
		 *
		 * @param string $key  Gateway key.
		 * @param string $name Its name.
		 * @param array  $s    Status.
		 * @return array Step.
		 */
		private function mode_step( $key, $name, $s ) {
			if ( ! empty( $s['test'] ) ) {
				return $this->step(
					'mode',
					'warn',
					/* translators: %s: gateway name */
					sprintf( __( '%s is in test mode', 'wp-easycart' ), $name ),
					__( 'Test cards work; no real payments are taken.', 'wp-easycart' ),
					$this->write_button(
						'mode',
						array(
							'gateway' => $key,
							'value'   => 'live',
						),
						__( 'Take live payments', 'wp-easycart' ),
						'ecv2-btn ecv2-btn-primary'
					)
				);
			}
			return $this->step(
				'mode',
				'done',
				__( 'Live', 'wp-easycart' ),
				__( 'Real cards are charged.', 'wp-easycart' ),
				$this->write_button(
					'mode',
					array(
						'gateway' => $key,
						'value'   => 'test',
					),
					__( 'Switch to test mode', 'wp-easycart' ),
					'ecsu-link'
				)
			);
		}

		/**
		 * Whether Square gift cards really work now ( 6.0.8, #852 ). The two switches say what the store chose; WP EasyCart PRO stands
		 * them down while the Square connection may not read and make gift cards ( a store connected before 6.0.4 ), while Square is
		 * not connected, or without an active license ( wp_easycart_square_giftcards_pro::redeem_on() / sell_on(), 6.0.4 on ). Asks
		 * those checks, so it answers with any WP EasyCart PRO that sells Square gift cards; filter wp_easycart_square_giftcards_status
		 * lets WP EasyCart PRO answer for itself. Kept for the request ( the Square checks ask Square at most every 12 hours ).
		 *
		 * @param bool $fresh Ask again.
		 * @return array redeem, sell ( the switches ), redeem_on, sell_on ( what WP EasyCart PRO does ), state off ( both switches off )
		 *               | active | connect ( Square not connected ) | reconnect ( Square has not allowed gift cards ) | update ( no WP EasyCart
		 *               PRO that sells them ) | paused ( on, but WP EasyCart PRO is not using them for another reason ).
		 */
		public static function square_giftcards( $fresh = false ) {
			static $kept = null;
			if ( null !== $kept && ! $fresh ) {
				return $kept;
			}
			$redeem = '1' === (string) get_option( 'ec_option_square_giftcards_redeem' );
			$sell   = '1' === (string) get_option( 'ec_option_square_giftcards_sell' );
			$out    = array(
				'redeem'    => $redeem,
				'sell'      => $sell,
				'redeem_on' => false,
				'sell_on'   => false,
				'state'     => 'off',
			);
			if ( $redeem || $sell ) {
				$pro = 'wp_easycart_square_giftcards_pro';
				if ( ! class_exists( $pro ) || ! method_exists( $pro, 'redeem_on' ) || ! method_exists( $pro, 'sell_on' ) ) {
					$out['state'] = 'update';
				} else {
					$out['redeem_on'] = $redeem && call_user_func( array( $pro, 'redeem_on' ) );
					$out['sell_on']   = $sell && call_user_func( array( $pro, 'sell_on' ) );
					if ( $redeem === $out['redeem_on'] && $sell === $out['sell_on'] ) {
						$out['state'] = 'active';
					} elseif ( method_exists( $pro, 'connected' ) && ! call_user_func( array( $pro, 'connected' ) ) ) {
						$out['state'] = 'connect';
					} elseif ( method_exists( $pro, 'has_scopes' ) && false === call_user_func( array( $pro, 'has_scopes' ) ) ) {
						$out['state'] = 'reconnect';
					} else {
						$out['state'] = 'paused';
					}
				}
			}
			$answer = apply_filters( 'wp_easycart_square_giftcards_status', $out );
			$kept   = is_array( $answer ) ? array_merge( $out, array_intersect_key( $answer, $out ) ) : $out;
			return $kept;
		}

		/**
		 * Square gift cards ( Pro ): done only while WP EasyCart PRO really uses them, else what stops them and its fix ( 6.0.8, #852:
		 * the step said On from the switches alone while WP EasyCart PRO had them off ).
		 *
		 * @param array $s Square's status.
		 * @return array Step.
		 */
		private function giftcard_step( $s ) {
			$title = __( 'Do you sell Square gift cards?', 'wp-easycart' );
			$gc    = self::square_giftcards();
			$open  = ! empty( $s['connected'] ) ? $this->drawer_button( 'square', __( 'Gift card settings', 'wp-easycart' ) ) : '';
			if ( 'off' === $gc['state'] ) {
				return $this->step( 'giftcards', 'optional', $title, __( 'Customers can pay with the gift cards you sell at your register, and the cards you sell online can be Square gift cards.', 'wp-easycart' ), $open );
			}
			$cards = array();
			if ( $gc['redeem'] ) {
				$cards[] = __( 'customers pay with them', 'wp-easycart' );
			}
			if ( $gc['sell'] ) {
				$cards[] = __( 'the cards you sell are Square cards', 'wp-easycart' );
			}
			if ( 'active' === $gc['state'] ) {
				/* translators: %s: what is on, such as "customers pay with them" */
				return $this->step( 'giftcards', 'done', $title, sprintf( __( 'On: %s.', 'wp-easycart' ), $this->join( $cards ) ), $open );
			}
			if ( 'connect' === $gc['state'] ) {
				/* translators: %s: what is on, such as "customers pay with them" */
				return $this->step( 'giftcards', 'optional', $title, sprintf( __( 'On once Square is connected: %s.', 'wp-easycart' ), $this->join( $cards ) ) );
			}
			if ( 'update' === $gc['state'] ) {
				return $this->step( 'giftcards', 'warn', __( 'Update WP EasyCart PRO', 'wp-easycart' ), __( 'Square gift cards need a newer WP EasyCart PRO. Until then, checkout doesn’t take them and the gift cards you sell are WP EasyCart gift cards.', 'wp-easycart' ), '<a class="ecv2-btn" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'wp-easycart' ) . '</a>' );
			}
			$meanwhile = array();
			if ( $gc['sell'] && ! $gc['sell_on'] ) {
				$meanwhile[] = __( 'the gift cards you sell are WP EasyCart gift cards', 'wp-easycart' );
			}
			if ( $gc['redeem'] && ! $gc['redeem_on'] ) {
				$meanwhile[] = __( 'checkout doesn’t take Square gift card numbers', 'wp-easycart' );
			}
			/* translators: %s: what happens meanwhile, such as "checkout doesn't take Square gift card numbers" */
			$until = $meanwhile ? ' ' . sprintf( __( 'Until then, %s.', 'wp-easycart' ), $this->join( $meanwhile ) ) : '';
			if ( 'reconnect' === $gc['state'] ) {
				$again = $this->connect_link( 'square', __( 'Connect Square again', 'wp-easycart' ), ! empty( $s['test'] ) );
				return $this->step( 'giftcards', 'warn', __( 'Connect Square again for gift cards', 'wp-easycart' ), __( 'Your Square connection was made before your store could use gift cards. Connect Square again and allow gift cards when Square asks.', 'wp-easycart' ) . $until, '<div class="ecsu-actions">' . $again . $this->drawer_button( 'square', __( 'Gift card settings', 'wp-easycart' ), 'ecsu-link' ) . '</div>' );
			}
			return $this->step( 'giftcards', 'warn', __( 'Square gift cards aren’t working', 'wp-easycart' ), __( 'Their switches are on, but WP EasyCart PRO isn’t using them right now. Check that Square takes your card payments and your license is active.', 'wp-easycart' ) . $until, $open );
		}

		/**
		 * Apple Pay and Google Pay with Stripe or Square ( Pro ); Square's line says whether Apple Pay is set up on the domain.
		 *
		 * @param string $way stripe | square.
		 * @param array  $s   Status.
		 * @return array Step.
		 */
		private function wallet_step( $way, $s ) {
			$title = __( 'Apple Pay and Google Pay', 'wp-easycart' );
			if ( ! wp_easycart_admin_payment_v2::pro_active() ) {
				return $this->step( 'wallets', 'optional', $title, __( 'Shoppers pay with the wallet on their phone or in their browser. Part of Pro.', 'wp-easycart' ), $this->pro_button( 'wallets' ) );
			}
			$option = 'stripe' === $way ? 'ec_option_stripe_enable_apple_pay' : 'ec_option_square_digital_wallet';
			$on     = (bool) get_option( $option );
			$html   = $this->switch_html( $option, $on, $title, __( 'Offer Apple Pay and Google Pay at checkout', 'wp-easycart' ) );
			$text   = $on ? __( 'Apple Pay shows in Safari on Apple devices, Google Pay in Chrome and on Android.', 'wp-easycart' ) : __( 'Shoppers pay with the wallet on their phone or in their browser.', 'wp-easycart' );
			$state  = $on ? 'done' : 'optional';
			if ( 'square' === $way && $on && class_exists( 'wp_easycart_square_apple_pay' ) && ! empty( $s['connected'] ) && empty( $s['test'] ) ) {
				$apple = wp_easycart_square_apple_pay::status();
				if ( isset( $apple['tone'] ) && in_array( $apple['tone'], array( 'warn', 'bad' ), true ) ) {
					$state = 'warn';
					$text  = isset( $apple['title'] ) ? (string) $apple['title'] : $text;
					$html .= wp_easycart_square_apple_pay::status_html( 'drawer' );
				}
			}
			return $this->step( 'wallets', $state, $title, $text, $html );
		}

		/**
		 * "Will you sell subscriptions?", the first step for Square and another gateway ( D12 ).
		 *
		 * @param string $name The processor's name.
		 * @return array Step.
		 */
		private function subscriptions_step( $name ) {
			if ( class_exists( 'wp_easycart_subscription_gateway' ) && wp_easycart_subscription_gateway::ready() ) {
				/* Stripe with API keys ( Pro ), or an extension that bills subscriptions itself. */
				return $this->step( 'subscriptions', 'done', __( 'Subscriptions', 'wp-easycart' ), __( 'Ready: subscription products bill through this gateway.', 'wp-easycart' ) );
			}
			$answer = $this->subscriptions_answer();
			$saved  = (string) get_option( self::SUBS_OPTION, '' );
			$title  = __( 'Will you sell subscriptions?', 'wp-easycart' );
			$pills  = '<div class="ecsu-pills" role="group" aria-label="' . esc_attr( $title ) . '">';
			foreach ( array(
				'yes' => __( 'Yes', 'wp-easycart' ),
				'no'  => __( 'No', 'wp-easycart' ),
			) as $value => $words ) {
				$pills .= '<button type="button" class="ecsu-pill' . ( $value === $answer ? ' is-on' : '' ) . '" data-ecsu-pay="subs" data-value="' . esc_attr( $value ) . '" aria-pressed="' . ( $value === $answer ? 'true' : 'false' ) . '">' . esc_html( $words ) . '</button>';
			}
			$pills .= '</div>';
			if ( 'yes' === $answer ) {
				$stripe = wp_easycart_admin_payment_v2::status( 'stripe_connect' );
				$switch = ( $stripe && ! empty( $stripe['ready'] ) ) ? $this->write_button( 'use', array( 'gateway' => 'stripe_connect' ), __( 'Take cards with Stripe instead', 'wp-easycart' ), 'ecv2-btn ecv2-btn-primary' ) : $this->connect_link( 'stripe_connect', __( 'Take cards with Stripe instead', 'wp-easycart' ) );
				/* translators: %s: card processor */
				$text = ( '' === $saved && self::has_subscription_products() ? __( 'You’ve added a subscription product.', 'wp-easycart' ) . ' ' : '' ) . sprintf( __( 'Subscriptions bill through Stripe, and checkout takes cards through one processor, so they can’t be sold with %s.', 'wp-easycart' ), $name );
				/* translators: %s: card processor */
				return $this->step( 'subscriptions', 'warn', $title, $text, $pills . '<div class="ecsu-actions">' . $switch . '<span class="ecsu-more">' . esc_html( sprintf( __( 'or carry on with %s and sell them later', 'wp-easycart' ), $name ) ) . '</span></div>' );
			}
			if ( 'no' === $answer ) {
				return $this->step( 'subscriptions', 'done', $title, __( 'No. If you start later, moving card payments to Stripe is one step.', 'wp-easycart' ), $pills );
			}
			return $this->step( 'subscriptions', 'todo', $title, __( 'Asked first, because subscriptions bill through Stripe and checkout takes cards through one processor.', 'wp-easycart' ), $pills );
		}

		/* ---- Every way to pay ---- */

		/**
		 * The options this page switches ( Pro wallets and buttons only on a licensed store ).
		 *
		 * @return array option => label
		 */
		public static function switch_options() {
			if ( ! class_exists( 'wp_easycart_admin_payment_v2' ) || ! wp_easycart_admin_payment_v2::pro_active() ) {
				return array();
			}
			$options = array(
				'ec_option_stripe_enable_apple_pay' => __( 'Apple Pay and Google Pay with Stripe', 'wp-easycart' ),
				'ec_option_stripe_link'             => __( 'Link with Stripe', 'wp-easycart' ),
				'ec_option_square_digital_wallet'   => __( 'Apple Pay and Google Pay with Square', 'wp-easycart' ),
				'ec_option_paypal_use_venmo'        => __( 'Venmo button', 'wp-easycart' ),
				'ec_option_paypal_use_paylater'     => __( 'Pay Later', 'wp-easycart' ),
			);
			/* 6.0.7: Amazon Pay through Stripe, where Stripe offers it and WP EasyCart PRO asks Stripe for it. */
			if ( method_exists( 'wp_easycart_admin_payment_v2', 'stripe_amazon_pay_lock' ) && '' === wp_easycart_admin_payment_v2::stripe_amazon_pay_lock() ) {
				$options['ec_option_stripe_amazon_pay'] = __( 'Amazon Pay with Stripe', 'wp-easycart' );
			}
			/* Stripe's local ways to pay ( Klarna, iDEAL, SEPA … ), switched in What shoppers can pay with. */
			if ( method_exists( 'wp_easycart_admin_payment_v2', 'stripe_method_info' ) ) {
				foreach ( self::stripe_method_ids() as $row_id ) {
					$info = wp_easycart_admin_payment_v2::stripe_method_info( $row_id );
					/* translators: %s: payment method, e.g. Klarna */
					$options[ $info['option'] ] = sprintf( __( '%s with Stripe', 'wp-easycart' ), wp_easycart_admin_payment_v2::stripe_method_label( $row_id ) );
				}
			}
			return $options;
		}

		/**
		 * Whether a way to pay can be switched on with nothing new to set up ( the AI assistant's switch-payment-method, D14 of the
		 * Payments and Taxes plan ): what carries it takes payments here, and for Stripe's local ways the currency fits.
		 *
		 * @since 6.0.7
		 * @param string $key An option of switch_options().
		 * @return array|null key, label, on, can, why ( '' when it can )
		 */
		public static function switch_state( $key ) {
			$options = self::switch_options();
			if ( ! isset( $options[ $key ] ) ) {
				return null;
			}
			$live      = wp_easycart_admin_payment_v2::active( 'live' );
			$status    = '' !== $live ? wp_easycart_admin_payment_v2::status( $live ) : false;
			$connected = $status && ! empty( $status['connected'] ) && ! in_array( $status['state'], array( 'retired', 'locked', 'update' ), true );
			$stripe    = in_array( $live, array( 'stripe_connect', 'stripe' ), true ) && $connected;
			$why       = '';
			if ( 'ec_option_square_digital_wallet' === $key ) {
				$why = ( 'square' === $live && $connected ) ? '' : __( 'Square doesn’t take your card payments: the store owner connects it on Settings › Payments first.', 'wp-easycart' );
			} elseif ( in_array( $key, array( 'ec_option_paypal_use_venmo', 'ec_option_paypal_use_paylater' ), true ) ) {
				$paypal = wp_easycart_admin_payment_v2::status( 'paypal' );
				$why    = ( $paypal && ! empty( $paypal['enabled'] ) && ! empty( $paypal['connected'] ) ) ? '' : __( 'PayPal isn’t set up: the store owner connects it on Settings › Payments first.', 'wp-easycart' );
			} elseif ( ! $stripe ) {
				$why = __( 'Stripe doesn’t take your card payments: the store owner connects it on Settings › Payments first.', 'wp-easycart' );
			} else {
				foreach ( self::stripe_method_ids() as $row_id ) {
					$info = wp_easycart_admin_payment_v2::stripe_method_info( $row_id );
					if ( $info['option'] === $key && $info['currencies'] && ! in_array( strtoupper( (string) get_option( 'ec_option_stripe_currency', 'USD' ) ), $info['currencies'], true ) ) {
						/* translators: %s: currency codes, e.g. EUR */
						$why = sprintf( __( 'Stripe takes it in %s only.', 'wp-easycart' ), implode( ', ', $info['currencies'] ) );
					}
				}
			}
			return array(
				'key'   => $key,
				'label' => $options[ $key ],
				'on'    => (bool) get_option( $key ),
				'can'   => '' === $why,
				'why'   => $why,
			);
		}

		/**
		 * Switch a way to pay on or off as the page's switch does, noted for Recent changes ( the caller commits ). Off is always
		 * allowed; on only with nothing new to set up ( switch_state() ).
		 *
		 * @since 6.0.7
		 * @param string $key An option of switch_options().
		 * @param bool   $on  On.
		 * @return true|WP_Error
		 */
		public static function switch_method( $key, $on ) {
			$state = self::switch_state( $key );
			if ( ! $state ) {
				return new WP_Error( 'wp_easycart_payment_switch', __( 'That way to pay can’t be switched here.', 'wp-easycart' ) );
			}
			if ( $on && ! $state['can'] ) {
				return new WP_Error( 'wp_easycart_payment_switch', $state['why'] );
			}
			self::noted(
				'',
				function () use ( $key, $on ) {
					update_option( $key, $on ? 1 : 0 );
					if ( 'ec_option_square_digital_wallet' === $key && $on && class_exists( 'wp_easycart_square_apple_pay' ) && method_exists( 'wp_easycart_square_apple_pay', 'recheck_soon' ) ) {
						wp_easycart_square_apple_pay::recheck_soon(); // Apple Pay needs the domain registered with Square.
					}
				}
			);
			return true;
		}

		/**
		 * Every Stripe method row WP EasyCart can switch here ( row ids ).
		 *
		 * @return array
		 */
		private static function stripe_method_ids() {
			$ids = array( 'stripe_use_affirm', 'stripe_use_afterpay', 'stripe_use_klarna', 'stripe_use_bacs', 'stripe_use_becs', 'stripe_use_sepa', 'stripe_use_ideal', 'stripe_use_bancontact', 'stripe_use_eps', 'stripe_use_blik', 'stripe_use_p24', 'stripe_use_fpx', 'stripe_use_grabpay', 'stripe_use_paynow', 'stripe_use_promptpay', 'stripe_use_pix', 'stripe_use_alipay', 'stripe_use_wechatpay' );
			return array_values( array_filter( $ids, array( 'wp_easycart_admin_payment_v2', 'stripe_method_info' ) ) );
		}

		/**
		 * Stripe's local ways to pay as rows of What shoppers can pay with: the ones shoppers in the store's country use most, then any
		 * other already on. On the Free plan one row names them with the Pro button.
		 *
		 * @param bool $pro WP EasyCart PRO is licensed.
		 * @return array methods() rows.
		 */
		private function stripe_local_rows( $pro ) {
			if ( ! method_exists( 'wp_easycart_admin_payment_v2', 'stripe_method_info' ) ) {
				return array();
			}
			$ids = array();
			foreach ( wp_easycart_admin_payment_v2::stripe_local_methods() as $row_id ) {
				if ( wp_easycart_admin_payment_v2::stripe_method_info( $row_id ) ) {
					$ids[ $row_id ] = true;
				}
			}
			foreach ( self::stripe_method_ids() as $row_id ) {
				$info = wp_easycart_admin_payment_v2::stripe_method_info( $row_id );
				if ( $pro && get_option( $info['option'] ) ) {
					$ids[ $row_id ] = true;
				}
			}
			$kinds = array(
				'later'  => __( 'Buy now, pay later', 'wp-easycart' ),
				'bank'   => __( 'Bank payment', 'wp-easycart' ),
				'wallet' => __( 'Wallet', 'wp-easycart' ),
			);
			if ( ! $pro ) {
				$names = array();
				foreach ( array_keys( $ids ) as $row_id ) {
					$names[] = wp_easycart_admin_payment_v2::stripe_method_label( $row_id );
				}
				return array(
					array(
						'key'     => 'stripe_local',
						'label'   => $names ? $this->join( $names ) : __( 'Local ways to pay', 'wp-easycart' ),
						'note'    => $names ? __( 'Local ways to pay, where the shopper qualifies', 'wp-easycart' ) : __( 'Buy now, pay later and bank payments', 'wp-easycart' ),
						'via'     => 'Stripe',
						'state'   => 'pro',
						'control' => $this->pro_button( 'methods', 'ecv2-btn ecv2-btn-sm' ),
					),
				);
			}
			$currency = strtoupper( (string) get_option( 'ec_option_stripe_currency', 'USD' ) );
			$rows     = array();
			foreach ( array_keys( $ids ) as $row_id ) {
				$info  = wp_easycart_admin_payment_v2::stripe_method_info( $row_id );
				$label = wp_easycart_admin_payment_v2::stripe_method_label( $row_id );
				$on    = (bool) get_option( $info['option'] );
				$fits  = ! $info['currencies'] || in_array( $currency, $info['currencies'], true );
				$note  = isset( $kinds[ $info['kind'] ] ) ? $kinds[ $info['kind'] ] : '';
				if ( ! $fits ) {
					/* translators: %s: currency codes, e.g. EUR */
					$note = sprintf( __( 'Stripe takes it in %s only', 'wp-easycart' ), $this->join( $info['currencies'] ) );
				}
				$rows[] = array(
					'key'     => 'stripe_' . substr( $row_id, 11 ),
					'label'   => $label,
					'note'    => $note,
					'via'     => 'Stripe',
					'state'   => $on ? 'on' : ( $fits ? 'off' : 'na' ),
					'control' => ( $fits || $on ) ? $this->switch_html( $info['option'], $on, $label ) : '<span class="ecsu-chip is-off">' . esc_html__( 'Not in your currency', 'wp-easycart' ) . '</span>',
				);
			}
			$rows[] = array(
				'key'     => 'stripe_more',
				'label'   => __( 'More through Stripe', 'wp-easycart' ),
				'note'    => __( 'Every payment method Stripe offers your account', 'wp-easycart' ),
				'via'     => 'Stripe',
				'state'   => 'setup',
				'control' => $this->drawer_button( 'stripe_connect', __( 'Choose', 'wp-easycart' ), 'ecsu-link' ),
			);
			return $rows;
		}

		/**
		 * Every way shoppers can pay, with what carries it: label, via, state ( on | off | need | na | pro | setup ), control ( escaped ).
		 *
		 * @return array
		 */
		public function methods() {
			$rows    = array();
			$pro     = wp_easycart_admin_payment_v2::pro_active();
			$live    = wp_easycart_admin_payment_v2::active( 'live' );
			$ls      = '' !== $live ? wp_easycart_admin_payment_v2::status( $live ) : false;
			$proc    = '' !== $live ? $this->label( $live ) : '';
			$cards   = $ls && ! empty( $ls['connected'] ) && ! in_array( $ls['state'], array( 'retired', 'locked', 'update' ), true );
			$country = wp_easycart_admin_payment_v2::store_country();
			$rows[]  = array(
				'key'     => 'cards',
				'label'   => __( 'Cards', 'wp-easycart' ),
				'via'     => $proc,
				'state'   => $cards ? 'on' : 'need',
				'control' => $cards ? '<span class="ecsu-chip is-ready">' . esc_html__( 'On', 'wp-easycart' ) . '</span>' : '<span class="ecsu-chip is-off">' . esc_html__( 'Needs a card processor', 'wp-easycart' ) . '</span>',
			);
			/* Apple Pay, Google Pay and Link come with the card processor. */
			$wallet_option = '';
			if ( 'stripe_connect' === $live ) {
				$wallet_option = 'ec_option_stripe_enable_apple_pay';
			} elseif ( 'square' === $live ) {
				$wallet_option = 'ec_option_square_digital_wallet';
			}
			$wallet_label = __( 'Apple Pay and Google Pay', 'wp-easycart' );
			if ( ! $cards ) {
				$rows[] = array(
					'key'     => 'wallets',
					'label'   => $wallet_label,
					'via'     => '',
					'state'   => 'need',
					'control' => '<span class="ecsu-chip is-off">' . esc_html__( 'Needs a card processor', 'wp-easycart' ) . '</span>',
				);
			} elseif ( '' === $wallet_option && 'nmi' !== $live ) {
				$rows[] = array(
					'key'     => 'wallets',
					'label'   => $wallet_label,
					'via'     => '',
					'state'   => 'na',
					/* translators: %s: card processor */
					'control' => '<span class="ecsu-chip is-off">' . esc_html( sprintf( __( 'Not with %s', 'wp-easycart' ), $proc ) ) . '</span>',
				);
			} elseif ( 'nmi' === $live ) {
				$on     = get_option( 'ec_option_nmi_google_pay' ) || get_option( 'ec_option_nmi_apple_pay' );
				$rows[] = array(
					'key'     => 'wallets',
					'label'   => $wallet_label,
					'via'     => $proc,
					'state'   => $on ? 'on' : 'off',
					'control' => $this->drawer_button( 'nmi', $on ? __( 'On · settings', 'wp-easycart' ) : __( 'Turn on', 'wp-easycart' ), 'ecsu-link' ),
				);
			} elseif ( ! $pro ) {
				$rows[] = array(
					'key'     => 'wallets',
					'label'   => $wallet_label,
					'via'     => $proc,
					'state'   => 'pro',
					'control' => $this->pro_button( 'wallets', 'ecv2-btn ecv2-btn-sm' ),
				);
			} else {
				$on     = (bool) get_option( $wallet_option );
				$rows[] = array(
					'key'     => 'wallets',
					'label'   => $wallet_label,
					'via'     => $proc,
					'state'   => $on ? 'on' : 'off',
					'control' => $this->switch_html( $wallet_option, $on, $wallet_label ),
				);
			}
			if ( 'stripe_connect' === $live && $cards ) {
				$on     = $pro && (bool) get_option( 'ec_option_stripe_link' );
				$rows[] = array(
					'key'     => 'link',
					'label'   => 'Link',
					'via'     => 'Stripe',
					'state'   => $pro ? ( $on ? 'on' : 'off' ) : 'pro',
					'control' => $pro ? $this->switch_html( 'ec_option_stripe_link', $on, 'Link' ) : $this->pro_button( 'wallets', 'ecv2-btn ecv2-btn-sm' ),
				);
				foreach ( $this->stripe_local_rows( $pro ) as $local ) {
					$rows[] = $local;
				}
			}
			/* PayPal, with Venmo ( US ) and Pay Later where PayPal offers it. */
			$pp      = wp_easycart_admin_payment_v2::status( 'paypal' );
			$pp_on   = $pp && ! empty( $pp['enabled'] ) && ! empty( $pp['connected'] );
			$express = (bool) get_option( 'ec_option_paypal_enable_pay_now' );
			/* 6.0.7 ( #788 ): once PayPal is set up, a switch and Manage, as every other way to pay ( it was On, Manage and a Turn off link ). */
			$pp_set = $pp_on || ( $pp && ! empty( $pp['ready'] ) );
			if ( $pp_set ) {
				$control = '<div class="ecsu-actions">' . $this->gateway_switch_html( 'paypal', $pp_on, 'PayPal' ) . $this->drawer_button( 'paypal', __( 'Manage', 'wp-easycart' ), 'ecsu-link' ) . '</div>';
			} else {
				$control = $this->connect_link( 'paypal', __( 'Add PayPal', 'wp-easycart' ), false, 'ecv2-btn ecv2-btn-sm' );
			}
			$rows[] = array(
				'key'     => 'paypal',
				'label'   => 'PayPal',
				'via'     => $pp_set ? 'PayPal' : '',
				'state'   => $pp_on ? 'on' : ( $pp_set ? 'off' : 'setup' ),
				'control' => $control,
			);
			$extras = array();
			if ( '' === $country || 'US' === $country ) {
				$extras['ec_option_paypal_use_venmo'] = array( __( 'Venmo ( shoppers in the US )', 'wp-easycart' ), 'venmo' );
			}
			if ( in_array( $country, array( '', 'US', 'GB', 'DE', 'FR', 'IT', 'ES', 'AU' ), true ) ) {
				$extras['ec_option_paypal_use_paylater'] = array( __( 'Pay Later', 'wp-easycart' ), 'paylater' );
			}
			foreach ( $extras as $option => $extra ) {
				if ( ! $pp_on || ! $express ) {
					$rows[] = array(
						'key'     => $extra[1],
						'label'   => $extra[0],
						'via'     => '',
						'state'   => 'need',
						'control' => '<span class="ecsu-chip is-off">' . esc_html( $pp_on ? __( 'With PayPal Checkout buttons', 'wp-easycart' ) : __( 'With PayPal', 'wp-easycart' ) ) . '</span>',
					);
					continue;
				}
				if ( ! $pro ) {
					$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'paypal_express', $extra[1] ) : '';
					$rows[]  = array(
						'key'     => $extra[1],
						'label'   => $extra[0],
						'via'     => 'PayPal',
						'state'   => 'pro',
						'control' => '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>',
					);
					continue;
				}
				$on     = (bool) get_option( $option );
				$rows[] = array(
					'key'     => $extra[1],
					'label'   => $extra[0],
					'via'     => 'PayPal',
					'state'   => $on ? 'on' : 'off',
					'control' => $this->switch_html( $option, $on, $extra[0] ),
				);
			}
			/* Amazon Pay ( D18 ): on a Stripe store, either through Stripe ( one switch, no Amazon Pay keys: 6.0.7 ) or with the store's own
			   Amazon Pay account; on any other store, the store's own account ( the setup it always had ). */
			$az_stripe = method_exists( 'wp_easycart_admin_payment_v2', 'stripe_amazon_pay_lock' ) ? wp_easycart_admin_payment_v2::stripe_amazon_pay_lock() : 'stripe';
			if ( 'stripe' !== $az_stripe && 'pro' !== $az_stripe ) {
				$rows[] = $this->stripe_amazon_pay_row( $az_stripe );
			} elseif ( wp_easycart_admin_payment_v2::available_in( 'amazonpay' ) ) {
				$az = wp_easycart_admin_payment_v2::status( 'amazonpay' );
				if ( ! $az || ! empty( $az['locked'] ) ) {
					$rows[] = array(
						'key'     => 'amazonpay',
						'label'   => 'Amazon Pay',
						'via'     => '',
						'state'   => 'pro',
						'control' => $this->pro_button( 'amazonpay', 'ecv2-btn ecv2-btn-sm' ),
					);
				} elseif ( ! empty( $az['ready'] ) || ( ! empty( $az['enabled'] ) && ! empty( $az['connected'] ) ) ) {
					/* 6.0.7 ( #788 ): the store's own Amazon Pay account, set up: a switch and Manage, as every other way to pay. */
					$az_on  = ! empty( $az['enabled'] ) && ! empty( $az['connected'] );
					$rows[] = array(
						'key'     => 'amazonpay',
						'label'   => 'Amazon Pay',
						'via'     => __( 'Your Amazon Pay account', 'wp-easycart' ),
						'state'   => $az_on ? 'on' : 'off',
						'control' => '<div class="ecsu-actions">' . $this->gateway_switch_html( 'amazonpay', $az_on, 'Amazon Pay' ) . $this->drawer_button( 'amazonpay', __( 'Manage', 'wp-easycart' ), 'ecsu-link' ) . '</div>',
					);
				} else {
					$rows[] = array(
						'key'     => 'amazonpay',
						'label'   => 'Amazon Pay',
						'via'     => '',
						'state'   => 'setup',
						'control' => $this->drawer_button( 'amazonpay', __( 'Add Amazon Pay', 'wp-easycart' ), 'ecv2-btn ecv2-btn-sm' ),
					);
				}
			}
			/* Bank transfer ( Bill later ), always Free. 6.0.7 ( Josh, #788 ): a switch like every other way to pay, its wording and bank
			   details a link beside it ( a Turn off link read as a second action, so a store owner could miss that it was on ). */
			$bank   = (bool) get_option( 'ec_option_use_direct_deposit' );
			$title  = wp_strip_all_tags( wp_easycart_admin_payment_v2::manual_title() );
			$rows[] = array(
				'key'     => 'bank',
				'label'   => $title,
				'via'     => $bank ? __( 'You, offline', 'wp-easycart' ) : '',
				'state'   => $bank ? 'on' : 'off',
				'control' => '<div class="ecsu-actions">' . $this->gateway_switch_html( 'manual', $bank, $title ) . $this->drawer_button( 'manual', __( 'Wording and bank details', 'wp-easycart' ), 'ecsu-link' ) . '</div>',
			);
			/**
			 * Every way to pay on Store setup › Payments ( one row each ).
			 *
			 * @since 6.0.7
			 * @param array $rows key, label, via, state ( on | off | need | na | pro | setup ), control ( escaped ).
			 */
			return (array) apply_filters( 'wp_easycart_setup_payment_methods', $rows );
		}

		/**
		 * Amazon Pay on a Stripe store ( 6.0.7 ): one switch turns it on through Stripe, with no Amazon Pay keys; the store's own Amazon
		 * Pay account ( its drawer, the setup it always had ) stays the other way.
		 *
		 * @param string $lock wp_easycart_admin_payment_v2::stripe_amazon_pay_lock(): '' | update | country.
		 * @return array A methods() row.
		 */
		private function stripe_amazon_pay_row( $lock ) {
			$az      = wp_easycart_admin_payment_v2::status( 'amazonpay' );
			$usable  = $az && empty( $az['locked'] );
			$own     = $usable && ! empty( $az['enabled'] ) && ! empty( $az['connected'] );
			$offered = $own || wp_easycart_admin_payment_v2::available_in( 'amazonpay' );
			$stripe  = '' === $lock && (bool) get_option( 'ec_option_stripe_amazon_pay' );
			$parts   = array();
			if ( '' === $lock ) {
				$parts[] = $this->switch_html( 'ec_option_stripe_amazon_pay', $stripe, __( 'Amazon Pay through Stripe', 'wp-easycart' ) ) . '<span class="ecsu-more">' . esc_html__( 'Through Stripe', 'wp-easycart' ) . '</span>';
			} elseif ( 'update' === $lock ) {
				$parts[] = '<a class="ecsu-link" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update WP EasyCart PRO to turn it on through Stripe', 'wp-easycart' ) . '</a>';
			}
			if ( $own ) {
				$parts[] = $this->drawer_button( 'amazonpay', __( 'Your Amazon Pay account', 'wp-easycart' ), 'ecsu-link' ) . $this->write_button( 'off', array( 'gateway' => 'amazonpay' ), __( 'Turn it off', 'wp-easycart' ), 'ecsu-link' );
			} elseif ( $usable && $offered && ! empty( $az['ready'] ) ) {
				$parts[] = $this->write_button( 'use', array( 'gateway' => 'amazonpay' ), __( 'Use your Amazon Pay account', 'wp-easycart' ), 'ecsu-link' );
			} elseif ( $usable && $offered ) {
				$parts[] = $this->drawer_button( 'amazonpay', '' === $lock ? __( 'or your own Amazon Pay account', 'wp-easycart' ) : __( 'Add your Amazon Pay account', 'wp-easycart' ), '' === $lock ? 'ecsu-link' : 'ecv2-btn ecv2-btn-sm' );
			}
			if ( $stripe && $own ) {
				$via = __( 'Stripe and your Amazon Pay account', 'wp-easycart' );
			} elseif ( $stripe ) {
				$via = 'Stripe';
			} elseif ( $own ) {
				$via = __( 'Your Amazon Pay account', 'wp-easycart' );
			} else {
				$via = '';
			}
			$note = '';
			if ( 'country' === $lock ) {
				$note = sprintf(
					/* translators: 1: a country code, 2: a currency code, both from the Stripe settings. */
					__( 'Stripe offers Amazon Pay to accounts in the US ( USD ), the UK ( GBP ) and 11 euro countries ( EUR ). Your Stripe settings say %1$s, charging %2$s.', 'wp-easycart' ),
					'' !== (string) get_option( 'ec_option_stripe_company_country', '' ) ? strtoupper( (string) get_option( 'ec_option_stripe_company_country', '' ) ) : '—',
					'' !== (string) get_option( 'ec_option_stripe_currency', '' ) ? strtoupper( (string) get_option( 'ec_option_stripe_currency', '' ) ) : '—'
				);
			}
			return array(
				'key'     => 'amazonpay',
				'label'   => 'Amazon Pay',
				'note'    => $note,
				'via'     => $via,
				'state'   => ( $stripe || $own ) ? 'on' : ( $parts ? 'off' : 'na' ),
				'control' => '<div class="ecsu-actions">' . implode( '', $parts ) . '</div>',
				'both'    => $stripe && $own,
				'lock'    => $lock,
			);
		}

		/** The list of every way to pay. */
		private function print_methods() {
			$rows    = $this->methods();
			$country = wp_easycart_admin_payment_v2::store_country();
			?>
			<section class="ecsu-card" id="ecsu_pay_methods" aria-labelledby="ecsu_pay_methods_title">
				<div class="ecsu-card-head">
					<h2 id="ecsu_pay_methods_title"><?php esc_html_e( 'What shoppers can pay with', 'wp-easycart' ); ?></h2>
					<p><?php esc_html_e( 'Every way to pay in one list, with what carries it. One card processor at a time; PayPal, Amazon Pay and bank transfer sit beside it.', 'wp-easycart' ); ?></p>
				</div>
				<div class="ecsu-scroll">
					<table class="ecsu-table ecsu-methods">
						<thead><tr><th scope="col"><?php esc_html_e( 'Way to pay', 'wp-easycart' ); ?></th><th scope="col"><?php esc_html_e( 'Through', 'wp-easycart' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'State', 'wp-easycart' ); ?></span></th></tr></thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr class="is-<?php echo esc_attr( (string) $row['state'] ); ?>" data-method="<?php echo esc_attr( (string) $row['key'] ); ?>">
									<td><?php echo esc_html( (string) $row['label'] ); ?><?php echo ! empty( $row['note'] ) ? '<small class="ecsu-methods-note">' . esc_html( (string) $row['note'] ) . '</small>' : ''; ?></td>
									<td class="ecsu-methods-via"><?php echo '' !== (string) $row['via'] ? esc_html( (string) $row['via'] ) : '—'; ?></td>
									<td><?php echo $row['control']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in methods(). ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php
				$az_row = array();
				foreach ( $rows as $row ) {
					if ( 'amazonpay' === $row['key'] ) {
						$az_row = $row;
					}
				}
				?>
				<?php if ( ! empty( $az_row['both'] ) ) : ?>
					<p class="ecsu-more ecsu-more-warn"><?php esc_html_e( 'Amazon Pay is on through Stripe and with your own Amazon Pay account, so shoppers see it twice. Turn one of them off.', 'wp-easycart' ); ?></p>
				<?php elseif ( isset( $az_row['lock'] ) && 'country' === $az_row['lock'] ) : ?>
					<p class="ecsu-more"><?php esc_html_e( 'Stripe offers Amazon Pay to businesses in the US, the UK and the euro countries, charging in their own currency.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
				<?php if ( empty( $az_row ) && ! wp_easycart_admin_payment_v2::available_in( 'amazonpay' ) ) : ?>
					<?php /* translators: %s: country name */ ?>
					<p class="ecsu-more"><?php echo esc_html( sprintf( __( 'Amazon Pay isn’t offered to stores in %s.', 'wp-easycart' ), wp_easycart_admin_payment_v2::country_name( $country ) ) ); ?></p>
				<?php endif; ?>
				<?php if ( get_option( 'ec_option_use_direct_deposit' ) ) : ?>
					<p class="ecsu-more"><?php esc_html_e( 'Bank transfer orders wait as Awaiting bank transfer until you mark them paid, and your bank details print on the order confirmation and invoice.', 'wp-easycart' ); ?></p>
				<?php endif; ?>
			</section>
			<?php
		}

		/* ---- Preview ---- */

		public function render_preview() {
			$rows = array();
			foreach ( $this->methods() as $row ) {
				$rows[ $row['key'] ] = $row;
			}
			$on      = function ( $key ) use ( $rows ) {
				return isset( $rows[ $key ] ) && 'on' === $rows[ $key ]['state'];
			};
			$live    = wp_easycart_admin_payment_v2::active( 'live' );
			$express = array();
			if ( $on( 'wallets' ) ) {
				$express[] = array( 'ap', 'Apple Pay' );
				$express[] = array( 'gp', 'Google Pay' );
			}
			if ( $on( 'link' ) ) {
				$express[] = array( 'lk', 'Link' );
			}
			if ( $on( 'paypal' ) ) {
				$express[] = array( 'pp', 'PayPal' );
				if ( $on( 'venmo' ) ) {
					$express[] = array( 'vm', 'Venmo' );
				}
				if ( $on( 'paylater' ) ) {
					$express[] = array( 'pl', 'Pay Later' );
				}
			}
			/* The store's own Amazon Pay account is a button; Amazon Pay through Stripe shows inside Stripe's form ( Other ways ). */
			$az_own = wp_easycart_admin_payment_v2::status( 'amazonpay' );
			if ( $on( 'amazonpay' ) && $az_own && empty( $az_own['locked'] ) && ! empty( $az_own['enabled'] ) && ! empty( $az_own['connected'] ) ) {
				$express[] = array( 'az', 'Amazon Pay' );
			}
			echo '<div class="ecsu-preview-head"><h2>' . esc_html__( 'What your customer sees', 'wp-easycart' ) . '</h2></div>';
			echo '<div class="ecsu-paypv" aria-hidden="true">';
			echo '<p class="ecsu-paypv-step">' . esc_html__( 'Payment step', 'wp-easycart' ) . '</p>';
			if ( $express ) {
				echo '<p class="ecsu-paypv-lab">' . esc_html__( 'Express checkout', 'wp-easycart' ) . '</p><div class="ecsu-paypv-xp">';
				foreach ( $express as $button ) {
					echo '<span class="ecsu-paypv-btn is-' . esc_attr( $button[0] ) . '">' . esc_html( $button[1] ) . '</span>';
				}
				echo '</div>';
			}
			if ( $on( 'cards' ) ) {
				echo '<p class="ecsu-paypv-lab">' . esc_html( $express ? __( 'Or pay with card', 'wp-easycart' ) : __( 'Card', 'wp-easycart' ) ) . '</p>';
				echo '<div class="ecsu-paypv-card"><span>' . esc_html__( 'Card number', 'wp-easycart' ) . '</span><span>' . esc_html__( 'MM / YY', 'wp-easycart' ) . '</span><span>' . esc_html__( 'CVC', 'wp-easycart' ) . '</span></div>';
				if ( 'stripe_connect' === $live && wp_easycart_admin_payment_v2::pro_active() ) {
					$local = array();
					foreach ( wp_easycart_admin_payment_v2::stripe_methods() as $option => $name ) {
						if ( ! in_array( $option, array( 'ec_option_stripe_enable_apple_pay', 'ec_option_stripe_link' ), true ) && get_option( $option ) ) {
							if ( 'ec_option_stripe_amazon_pay' === $option && '' !== wp_easycart_admin_payment_v2::stripe_amazon_pay_lock() ) {
								continue;
							}
							$local[] = $name;
						}
					}
					if ( $local ) {
						echo '<p class="ecsu-paypv-lab">' . esc_html__( 'Other ways', 'wp-easycart' ) . '</p><div class="ecsu-paypv-opt">' . esc_html( $this->join( array_slice( $local, 0, 3 ) ) ) . '<small>' . esc_html__( 'Shown where the shopper qualifies', 'wp-easycart' ) . '</small></div>';
					}
				}
				if ( 'square' === $live && wp_easycart_admin_payment_v2::pro_active() && self::square_giftcards()['redeem_on'] ) {
					echo '<p class="ecsu-paypv-lab">' . esc_html__( 'Gift card', 'wp-easycart' ) . '</p><div class="ecsu-paypv-card is-one"><span>' . esc_html__( 'Square gift card number', 'wp-easycart' ) . '</span></div>';
				}
			}
			if ( $on( 'bank' ) ) {
				echo '<div class="ecsu-paypv-opt">' . esc_html( $rows['bank']['label'] ) . '<small>' . esc_html__( 'Your order is placed now and paid by transfer.', 'wp-easycart' ) . '</small></div>';
			}
			if ( ! $express && ! $on( 'cards' ) && ! $on( 'bank' ) ) {
				echo '<p class="ecsu-preview-empty">' . esc_html__( 'No way to pay yet. Shoppers can’t place an order.', 'wp-easycart' ) . '</p>';
			}
			echo '</div>';
			if ( $on( 'wallets' ) ) {
				echo '<p class="ecsu-preview-note">' . esc_html__( 'Apple Pay shows in Safari on Apple devices, Google Pay in Chrome and on Android.', 'wp-easycart' ) . '</p>';
			} elseif ( $on( 'cards' ) && '' !== $live && ! in_array( $live, array( 'stripe_connect', 'square', 'nmi' ), true ) ) {
				/* translators: %s: gateway name */
				echo '<p class="ecsu-preview-note">' . esc_html( sprintf( __( '%s takes cards in its own fields on your checkout page; it has no Apple Pay or Google Pay here.', 'wp-easycart' ), $this->label( $live ) ) ) . '</p>';
			}
			$this->print_go_live();
		}

		/**
		 * Before you go live ( D8 ): what a store checks before real shoppers pay.
		 *
		 * @return array list of array( ok, text )
		 */
		public function go_live() {
			global $wpdb;
			$live  = wp_easycart_admin_payment_v2::active( 'live' );
			$s     = '' !== $live ? wp_easycart_admin_payment_v2::status( $live ) : false;
			$modes = $this->modes();
			$test  = array();
			foreach ( $modes as $mode ) {
				if ( $mode['test'] ) {
					$test[] = $mode['name'];
				}
			}
			$out = array();
			if ( '' === $live ) {
				$out[] = array( false, __( 'Choose who takes your card payments, or turn on PayPal or bank transfer', 'wp-easycart' ) );
			} elseif ( $s && ! empty( $s['connected'] ) ) {
				/* translators: %s: card processor */
				$out[] = array( true, sprintf( __( '%s is connected', 'wp-easycart' ), $this->label( $live ) ) );
			} else {
				/* translators: %s: card processor */
				$out[] = array( false, sprintf( __( 'Connect %s', 'wp-easycart' ), $this->label( $live ) ) );
			}
			if ( $modes ) {
				/* translators: %s: ways to pay, such as "Stripe and PayPal" ( 6.0.7: named, since the card processor's mode is on its card ) */
				$out[] = $test ? array( false, sprintf( __( 'Still in test mode: %s', 'wp-easycart' ), $this->join( $test ) ) ) : array( true, __( 'Every way to pay takes live payments', 'wp-easycart' ) );
			}
			$orders = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ec_order INNER JOIN ec_orderstatus ON ec_orderstatus.status_id = ec_order.orderstatus_id WHERE ec_orderstatus.is_approved = 1' );
			$out[]  = $orders > 0 ? array( true, __( 'An order has gone through your checkout', 'wp-easycart' ) ) : array( false, __( 'Place a test order to see checkout from end to end', 'wp-easycart' ) );
			if ( class_exists( 'wp_easycart_checkout_policies' ) && method_exists( 'wp_easycart_checkout_policies', 'pages' ) ) {
				$missing = array();
				foreach ( (array) wp_easycart_checkout_policies::pages() as $key => $policy ) {
					if ( empty( $policy['url'] ) || ( isset( $policy['status'] ) && 'publish' !== $policy['status'] ) ) {
						$missing[] = isset( $policy['label'] ) ? strtolower( (string) $policy['label'] ) : $key;
					}
				}
				/* translators: %s: pages, such as "returns policy" */
				$out[] = $missing ? array( false, sprintf( __( 'Publish your %s ( Settings › Checkout )', 'wp-easycart' ), $this->join( $missing ) ) ) : array( true, __( 'Your terms, privacy and returns pages are published', 'wp-easycart' ) );
			}
			return $out;
		}

		/** Before you go live, under the preview. */
		private function print_go_live() {
			echo '<div class="ecsu-pay-golive"><h3>' . esc_html__( 'Before you go live', 'wp-easycart' ) . '</h3><ul>';
			foreach ( $this->go_live() as $check ) {
				echo '<li class="' . ( $check[0] ? 'is-ok' : 'is-todo' ) . '"><span class="ecsu-pay-golive-mark" aria-hidden="true">' . ( $check[0] ? '✓' : '•' ) . '</span>' . esc_html( $check[1] ) . '</li>';
			}
			echo '</ul></div>';
		}

		/* ---- All settings, assets ---- */

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Every payment setting, as a list', 'wp-easycart' ),
					'url'   => $this->url() . '&view=all',
					'desc'  => __( 'Every gateway, card processor, PayPal, bank transfer and test mode.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Flex-Fees', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=fee' ),
					'desc'  => __( 'Fees or discounts by location, role or way to pay.', 'wp-easycart' ),
				),
			);
		}

		public function history_pages() {
			return array( 'payment' );
		}

		public function enqueue() {
			wp_easycart_admin_payment_v2::enqueue();
			$js = plugins_url( '/admin/js/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_payments_v2_css', plugins_url( '/admin/css/setup-payments-v2.css', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' ), array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_payments_v2_js', $js . 'setup-payments-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js', 'wp_easycart_admin_settings_payment_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_payments_v2_js',
				'ecsu_pay_vars',
				array(
					'i18n' => array(
						'saved'     => __( 'Saved.', 'wp-easycart' ),
						'use_title' => __( 'Change who takes your card payments?', 'wp-easycart' ),
						'use_text'  => __( 'Checkout takes cards through the new one from now on. Undo from Recent changes puts it back.', 'wp-easycart' ),
						'use_ok'    => __( 'Change it', 'wp-easycart' ),
						'live_ok'   => __( 'Take live payments', 'wp-easycart' ),
						'live'      => __( 'Take live payments? Real cards are charged from now on.', 'wp-easycart' ),
						'off'       => __( 'Turn this off? Shoppers will no longer see it at checkout.', 'wp-easycart' ),
						'off_ok'    => __( 'Turn off', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Saves ( AJAX ecv2_setup_payments ) ---- */

		/** Register the page's AJAX. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_payments', array( __CLASS__, 'ajax' ) );
		}

		/**
		 * The options a payment change can move, with their names in Recent changes.
		 *
		 * @param string $gateway The gateway being changed ( its own test option joins the list ).
		 * @return array option => label
		 */
		private static function tracked( $gateway = '' ) {
			$keys = array(
				'ec_option_payment_process_method'     => __( 'Card payments', 'wp-easycart' ),
				'ec_option_stripe_connect_use_sandbox' => __( 'Stripe test mode', 'wp-easycart' ),
				'ec_option_square_is_sandbox'          => __( 'Square sandbox', 'wp-easycart' ),
				'ec_option_payment_third_party'        => __( 'Checkout buttons', 'wp-easycart' ),
				'ec_option_paypal_enable_pay_now'      => __( 'PayPal Checkout buttons', 'wp-easycart' ),
				'ec_option_paypal_use_sandbox'         => __( 'PayPal sandbox', 'wp-easycart' ),
				'ec_option_use_direct_deposit'         => __( 'Bill later', 'wp-easycart' ),
				'ec_option_amazonpay_enable'           => 'Amazon Pay',
			);
			$gw   = '' !== $gateway ? wp_easycart_admin_payment_v2::gateway( $gateway ) : false;
			if ( $gw && ! empty( $gw['test'] ) && ! isset( $keys[ $gw['test']['key'] ] ) ) {
				/* translators: %s: gateway name */
				$keys[ $gw['test']['key'] ] = sprintf( __( '%s test mode', 'wp-easycart' ), wp_strip_all_tags( (string) $gw['label'] ) );
			}
			return $keys + self::switch_options();
		}

		/**
		 * A stored value in words, for Recent changes.
		 *
		 * @param string $key   Option.
		 * @param mixed  $value Value.
		 * @return string
		 */
		private static function words( $key, $value ) {
			if ( in_array( $key, array( 'ec_option_payment_process_method', 'ec_option_payment_third_party' ), true ) ) {
				$value = (string) $value;
				if ( '' === $value || '0' === $value ) {
					return __( 'None', 'wp-easycart' );
				}
				$gw = wp_easycart_admin_payment_v2::gateway( $value );
				return $gw ? wp_strip_all_tags( (string) $gw['label'] ) : $value;
			}
			return ( null !== $value && '' !== (string) $value && '0' !== (string) $value ) ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' );
		}

		/**
		 * Run a change and note every tracked option it moved.
		 *
		 * @param string   $gateway Gateway changed.
		 * @param callable $change  The change; its answer is passed back.
		 * @return mixed
		 */
		private static function noted( $gateway, $change ) {
			$keys   = self::tracked( $gateway );
			$before = array();
			foreach ( $keys as $key => $label ) {
				$before[ $key ] = get_option( $key, null );
			}
			$result = call_user_func( $change );
			foreach ( $keys as $key => $label ) {
				$after = get_option( $key, null );
				wp_easycart_settings_history::note(
					array(
						'page'     => 'payment',
						'key'      => $key,
						'label'    => $label,
						'old'      => $before[ $key ],
						'new'      => $after,
						'old_text' => self::words( $key, $before[ $key ] ),
						'new_text' => self::words( $key, $after ),
					)
				);
			}
			return $result;
		}

		/** Every write on the page ( do = use | off | mode | switch | subs ). */
		public static function ajax() {
			ecv2_setup_guard();
			if ( ! class_exists( 'wp_easycart_admin_payment_v2' ) ) {
				wp_send_json_error( array( 'message' => __( 'Payments are not available here.', 'wp-easycart' ) ) );
			}
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$gateway = isset( $_POST['gateway'] ) ? sanitize_key( wp_unslash( $_POST['gateway'] ) ) : '';
			$value   = isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '';
			$message = __( 'Saved.', 'wp-easycart' );
			switch ( $do ) {
				case 'use':
				case 'off':
					if ( ! wp_easycart_admin_payment_v2::gateway( $gateway ) ) {
						wp_send_json_error( array( 'message' => __( 'Unknown gateway.', 'wp-easycart' ) ) );
					}
					$result = self::noted(
						$gateway,
						function () use ( $gateway, $do ) {
							return wp_easycart_admin_payment_v2::set_enabled( $gateway, 'use' === $do );
						}
					);
					if ( is_wp_error( $result ) ) {
						wp_easycart_settings_history::commit( 'setup-payments' );
						wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					}
					$message = (string) $result;
					break;
				case 'mode':
					if ( ! wp_easycart_admin_payment_v2::gateway( $gateway ) || ! in_array( $value, array( 'live', 'test' ), true ) ) {
						wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
					}
					$result = self::noted(
						$gateway,
						function () use ( $gateway, $value ) {
							return wp_easycart_admin_payment_v2::set_mode( $gateway, 'test' === $value );
						}
					);
					if ( is_wp_error( $result ) ) {
						wp_easycart_settings_history::commit( 'setup-payments' );
						wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					}
					$message = (string) $result;
					break;
				case 'switch':
					$key     = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					$options = self::switch_options();
					if ( ! isset( $options[ $key ] ) ) {
						wp_send_json_error( array( 'message' => __( 'That can’t be changed here.', 'wp-easycart' ) ) );
					}
					$on = ( '1' === $value || 'on' === $value );
					self::noted(
						'',
						function () use ( $key, $on ) {
							update_option( $key, $on ? 1 : 0 );
							if ( 'ec_option_square_digital_wallet' === $key && $on && class_exists( 'wp_easycart_square_apple_pay' ) && method_exists( 'wp_easycart_square_apple_pay', 'recheck_soon' ) ) {
								wp_easycart_square_apple_pay::recheck_soon(); // Apple Pay needs the domain registered with Square
							}
						}
					);
					break;
				case 'subs':
					if ( ! in_array( $value, array( 'yes', 'no' ), true ) ) {
						wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
					}
					update_option( self::SUBS_OPTION, $value, false );
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
			}
			$batch = wp_easycart_settings_history::commit( 'setup-payments' );
			wp_send_json_success(
				array(
					'message' => $message,
					'history' => $batch,
				)
			);
		}
	}

	wp_easycart_admin_setup_payments::init();

endif;
