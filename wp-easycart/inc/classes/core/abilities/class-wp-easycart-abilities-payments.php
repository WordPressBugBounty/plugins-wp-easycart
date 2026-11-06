<?php
/**
 * WP EasyCart — payments for AI assistants ( 6.0.7, D14 of the Payments and Taxes plan ).
 *
 * The owner's view of Settings › Payments in one answer ( get-payment-setup: who takes card payments and whether it is live or in test,
 * every way shoppers can pay and what carries it, fees, what only some stores use, what to check before going live, the page's
 * warnings ), and switching a way to pay that needs nothing new set up ( switch-payment-method: Apple Pay and Google Pay, Link, Venmo,
 * Pay Later, Stripe's local ways where Stripe takes cards; through the page's own switch, in Recent changes with Undo ). Never a
 * connection, a key, live or test, or who takes the cards: those stay with the store owner on Settings › Payments.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_abilities_payments' ) ) :

	/**
	 * The payments abilities.
	 */
	class wp_easycart_abilities_payments {

		/** Register the definitions with the others ( before WP EasyCart PRO's ). */
		public static function init() {
			add_filter( 'wp_easycart_abilities', array( __CLASS__, 'add' ), 5 );
		}

		/**
		 * Filter wp_easycart_abilities.
		 *
		 * @param array $defs Definitions.
		 * @return array
		 */
		public static function add( $defs ) {
			return array_merge( (array) $defs, self::definitions() );
		}

		/**
		 * The definitions ( see wp_easycart_abilities::definitions() ).
		 *
		 * @return array
		 */
		public static function definitions() {
			$caps = array( 'wpec_settings' );
			return array(
				'get-payment-setup'     => array(
					'label'       => __( 'Get the payments setup', 'wp-easycart' ),
					'description' => 'How shoppers pay, as facts: who takes card payments ( Stripe, Square or another gateway ) and whether each way to pay is live or in test mode, every way shoppers can pay with what carries it and its state ( on, off, needs a card processor, not offered, a Pro feature ), the switches switch-payment-method can change and why one cannot, the Free plan\'s fee and Flex-Fees by way to pay, what only some stores use, the checks before going live and the page\'s warnings. Connections, keys, live or test and who takes the cards are the store owner\'s, on Settings › Payments; this tool never changes them.',
					'category'    => 'wp-easycart-setup',
					'caps'        => $caps,
					'callback'    => array( __CLASS__, 'setup' ),
				),
				'switch-payment-method' => array(
					'label'       => __( 'Switch a way to pay', 'wp-easycart' ),
					'description' => 'Turn on or off a way to pay that needs nothing new set up, as the switch on Settings › Payments does: key is one of get-payment-setup\'s switches ( Apple Pay and Google Pay, Link, Venmo, Pay Later, Amazon Pay or a local way to pay through Stripe ). On is refused while what carries it does not take payments here, or Stripe does not take it in the store\'s currency; off always works. Answers the batch id for undo-change.',
					'category'    => 'wp-easycart-setup',
					'kind'        => 'change',
					'ask'         => true,
					'caps'        => $caps,
					'input'       => array(
						'key' => array( 'type' => 'string' ),
						'on'  => array( 'type' => 'boolean' ),
					),
					'required'    => array( 'key', 'on' ),
					'callback'    => array( __CLASS__, 'switch_method' ),
				),
			);
		}

		/** The Payments page's area. */
		private static function area() {
			return ( class_exists( 'wp_easycart_admin_setup_payments' ) && class_exists( 'wp_easycart_admin_payment_v2' ) ) ? new wp_easycart_admin_setup_payments() : null;
		}

		/** Settings › Payments. */
		private static function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=payment' );
		}

		/**
		 * The get-payment-setup tool.
		 *
		 * @param array $in Input.
		 * @return array|WP_Error
		 */
		public static function setup( $in ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- the ability's contract.
			$area = self::area();
			if ( ! $area ) {
				return new WP_Error( 'wp_easycart_payments', __( 'Payments setup is not available on this install.', 'wp-easycart' ) );
			}
			$summary = $area->summary();
			$live    = wp_easycart_admin_payment_v2::active( 'live' );
			$status  = '' !== $live ? wp_easycart_admin_payment_v2::status( $live ) : false;
			$ways    = array();
			foreach ( $area->ways() as $key => $way ) {
				$ways[] = array(
					'key'    => $key,
					'title'  => isset( $way['title'] ) ? wp_strip_all_tags( (string) $way['title'] ) : $key,
					'in_use' => $key === $area->current_way(),
				);
			}
			$methods = array();
			foreach ( $area->methods() as $row ) {
				$methods[] = array(
					'key'     => isset( $row['key'] ) ? (string) $row['key'] : '',
					'way'     => wp_strip_all_tags( (string) $row['label'] ),
					'through' => isset( $row['via'] ) ? wp_strip_all_tags( (string) $row['via'] ) : '',
					'state'   => isset( $row['state'] ) ? (string) $row['state'] : '',
				);
			}
			$switches = array();
			foreach ( array_keys( wp_easycart_admin_setup_payments::switch_options() ) as $key ) {
				$switches[] = wp_easycart_admin_setup_payments::switch_state( $key );
			}
			$modes = array();
			foreach ( $area->modes() as $mode ) {
				$modes[] = array(
					'gateway' => $mode['name'],
					'mode'    => $mode['test'] ? 'test' : 'live',
					'note'    => wp_strip_all_tags( (string) $mode['text'] ),
				);
			}
			$go_live = array();
			foreach ( $area->go_live() as $check ) {
				$go_live[] = array(
					'done' => (bool) $check[0],
					'text' => wp_strip_all_tags( (string) $check[1] ),
				);
			}
			$some = array();
			foreach ( $area->some() as $item ) {
				$some[] = array(
					'what'  => $item['title'],
					'state' => wp_strip_all_tags( (string) $item['state'] ),
					'about' => $item['text'],
				);
			}
			$worth = array();
			foreach ( $area->worth() as $item ) {
				$worth[] = array(
					'title' => wp_strip_all_tags( (string) $item['title'] ),
					'text'  => wp_strip_all_tags( (string) $item['text'] ),
				);
			}
			$pro = wp_easycart_admin_payment_v2::pro_active();
			$gw  = '' !== $live ? wp_easycart_admin_payment_v2::gateway( $live ) : false;
			return wp_easycart_abilities::answer(
				$summary['sentence'],
				array(
					'card_payments'   => array(
						'gateway'   => $live,
						'name'      => ( $gw && ! empty( $gw['label'] ) ) ? wp_strip_all_tags( (string) $gw['label'] ) : $live,
						'connected' => $status && ! empty( $status['connected'] ),
						'mode'      => $status ? ( ! empty( $status['test'] ) ? 'test' : 'live' ) : '',
						'state'     => ( $status && isset( $status['state'] ) ) ? (string) $status['state'] : '',
					),
					'ways'            => $ways,
					'ways_to_pay'     => $methods,
					'switches'        => $switches,
					'live_or_test'    => $modes,
					'wp_easycart_fee' => $pro ? __( 'None: Pro and Premium have no WP EasyCart fee.', 'wp-easycart' ) : __( '2% of each sale on the Free plan, on Stripe, Square and PayPal payments, on top of their own fees.', 'wp-easycart' ),
					'flex_fees'       => $pro ? $area->fee_rules( 20 ) : __( 'Fees and discounts by way to pay ( Flex-Fees ) come with Pro.', 'wp-easycart' ),
					'for_some_stores' => $some,
					'before_go_live'  => $go_live,
					'worth_a_look'    => $worth,
					'how_to_change'   => array(
						'who_takes_cards_connections_keys_live_or_test' => __( 'The store owner, on Settings › Payments. No tool changes them.', 'wp-easycart' ),
						'a_way_to_pay' => 'switch-payment-method',
						'flex_fees'    => __( 'The store owner, on Settings › Flex-Fees.', 'wp-easycart' ),
					),
				),
				array( __( 'Payments', 'wp-easycart' ) => self::url() )
			);
		}

		/**
		 * The switch-payment-method tool.
		 *
		 * @param array $in key, on.
		 * @return array|WP_Error
		 */
		public static function switch_method( $in ) {
			if ( ! self::area() ) {
				return new WP_Error( 'wp_easycart_payments', __( 'Payments setup is not available on this install.', 'wp-easycart' ) );
			}
			$key  = isset( $in['key'] ) ? sanitize_key( (string) $in['key'] ) : '';
			$on   = ! empty( $in['on'] );
			$done = wp_easycart_admin_setup_payments::switch_method( $key, $on );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			$batch = wp_easycart_abilities::commit();
			$state = wp_easycart_admin_setup_payments::switch_state( $key );
			return wp_easycart_abilities::answer(
				/* translators: 1: a way to pay, 2: on or off */
				sprintf( __( '%1$s is %2$s. It is listed in Recent changes; undo-change with this batch puts it back.', 'wp-easycart' ), $state['label'], $on ? __( 'on', 'wp-easycart' ) : __( 'off', 'wp-easycart' ) ),
				array(
					'switch' => $state,
					'batch'  => $batch,
				),
				array( __( 'Payments', 'wp-easycart' ) => self::url() )
			);
		}
	}

endif;
