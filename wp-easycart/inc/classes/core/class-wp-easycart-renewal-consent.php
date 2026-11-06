<?php
/**
 * WP EasyCart — a separate yes to a subscription's renewals ( 6.0.7, D23 ).
 *
 * California's auto-renewal law ( as amended by AB 2863, from 1 July 2025 ) asks for the customer's consent to the renewal terms on
 * their own, not folded into general terms, and a record of it. With ec_option_subscription_renewal_consent on, the subscription page
 * shows a box under the terms box ( "I agree that my plan renews automatically at $29.00/mo until I cancel …" ), Sign Up needs it, and
 * the first order keeps the words the customer agreed to in its log ( subscription-renewal-consent ).
 *
 * The setting: '1' on, '0' off ( never saved = off: a store that exists keeps its checkout ), 'auto' ( what a new store starts with )
 * = on for a store in the United States.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_renewal_consent' ) ) :

	class wp_easycart_renewal_consent {

		/** The setting. */
		const OPTION = 'ec_option_subscription_renewal_consent';

		/** The order log key. */
		const LOG_KEY = 'subscription-renewal-consent';

		/** Hook it up. */
		public static function init() {
			add_filter( 'wpeasycart_subscription_checkout_errors', array( __CLASS__, 'checkout_errors' ), 10, 2 );
			add_filter( 'wpeasycart_cart_errors', array( __CLASS__, 'error_notes' ) );
			add_filter( 'wpeasycart_valid_cart_errors', array( __CLASS__, 'valid_errors' ) );
			add_action( 'wpeasycart_subscription_first_order_inserted', array( __CLASS__, 'record' ), 5 );
			add_filter( 'wp_easycart_admin_order_history_entry', array( __CLASS__, 'history_entry' ), 5, 3 );
			add_filter( 'wp_easycart_admin_order_timeline_labels', array( __CLASS__, 'timeline_labels' ), 5, 1 );
		}

		/**
		 * Filter wp_easycart_admin_order_history_entry: the order's activity shows the words the customer agreed to.
		 *
		 * @param array|null $entry Entry.
		 * @param string     $key   Log key.
		 * @param array      $meta  Log meta.
		 * @return array|null
		 */
		public static function history_entry( $entry, $key = '', $meta = array() ) {
			if ( null !== $entry || self::LOG_KEY !== (string) $key ) {
				return $entry;
			}
			$meta = is_array( $meta ) ? $meta : array();
			return array(
				'title'    => __( 'Agreed to the subscription’s renewals', 'wp-easycart' ),
				'subtitle' => isset( $meta['text'] ) ? esc_html( (string) $meta['text'] ) : '',
				'icon'     => 'dashicons-update',
				'category' => 'notes',
			);
		}

		/**
		 * Filter wp_easycart_admin_order_timeline_labels.
		 *
		 * @param array $labels key => label.
		 * @return array
		 */
		public static function timeline_labels( $labels ) {
			$labels                  = is_array( $labels ) ? $labels : array();
			$labels[ self::LOG_KEY ] = __( 'Agreed to renewals', 'wp-easycart' );
			return $labels;
		}

		/**
		 * The saved choice: 1 | 0 | auto.
		 *
		 * @return string
		 */
		public static function setting() {
			$value = (string) get_option( self::OPTION, '0' );
			return in_array( $value, array( '1', '0', 'auto' ), true ) ? $value : '0';
		}

		/**
		 * Whether the subscription page asks for the separate yes.
		 *
		 * @return bool
		 */
		public static function enabled() {
			$value = self::setting();
			$on    = '1' === $value;
			if ( 'auto' === $value ) {
				$country = class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '';
				$on      = ( 'US' === $country );
			}
			/**
			 * Whether subscription checkouts ask for a separate yes to the renewals.
			 *
			 * @since 6.0.7
			 * @param bool   $on    The setting's answer.
			 * @param string $value 1 | 0 | auto.
			 */
			return (bool) apply_filters( 'wp_easycart_subscription_renewal_consent', $on, $value );
		}

		/**
		 * Whether a product's checkout asks: on, a subscription, and one that renews ( not a single payment ).
		 *
		 * @param object $product ec_product.
		 * @return bool
		 */
		public static function applies( $product ) {
			if ( ! is_object( $product ) || empty( $product->is_subscription_item ) || ! self::enabled() ) {
				return false;
			}
			return ! ( isset( $product->subscription_bill_duration ) && 1 === (int) $product->subscription_bill_duration );
		}

		/**
		 * The words of the box, with the price it renews at.
		 *
		 * @param object $product ec_product.
		 * @param array  $plan    The page's wp_easycart_subscription_coupon_schedule() arguments ( quantity, option_total, shipping_total ).
		 * @return string Plain text.
		 */
		public static function text( $product, $plan = array() ) {
			if ( ! is_object( $product ) ) {
				return '';
			}
			$amount = (float) $product->price * max( 1, (int) ( isset( $plan['quantity'] ) ? $plan['quantity'] : 1 ) );
			if ( function_exists( 'wp_easycart_subscription_coupon_schedule' ) ) {
				$schedule = wp_easycart_subscription_coupon_schedule( $product, array_merge( (array) $plan, array( 'code' => '' ) ) );
				$amount   = (float) $schedule['amount'];
			}
			$price = method_exists( $product, 'get_option_price_formatted' ) ? $product->get_option_price_formatted( $amount, 1 ) : number_format_i18n( $amount, 2 );
			$price = html_entity_decode( wp_strip_all_tags( (string) $price ), ENT_QUOTES, 'UTF-8' );
			$fixed = isset( $product->subscription_bill_duration ) && (int) $product->subscription_bill_duration > 1;
			$text  = $fixed
				? self::phrase( 'subscription_renewal_consent_fixed', 'I agree that my plan renews automatically at [price]. I can cancel any time in my account.' )
				: self::phrase( 'subscription_renewal_consent', 'I agree that my plan renews automatically at [price] until I cancel. I can cancel any time in my account.' );
			$text  = str_replace( '[price]', $price, $text );

			/**
			 * The words of the subscription page's renewal box ( plain text ).
			 *
			 * @since 6.0.7
			 * @param string $text    The words.
			 * @param object $product ec_product.
			 * @param array  $plan    The page's figures.
			 */
			return (string) apply_filters( 'wp_easycart_subscription_renewal_consent_text', $text, $product, $plan );
		}

		/**
		 * The box, under the terms box on the subscription page.
		 *
		 * @param object $product ec_product.
		 * @param array  $plan    The page's figures.
		 */
		public static function print_box( $product, $plan = array() ) {
			if ( ! self::applies( $product ) ) {
				return;
			}
			$text = self::text( $product, $plan );
			?>
			<div class="ec_cart_input_row ec_agreement_section ec_renewal_consent_row">
				<input type="hidden" name="wpec_renewal_consent_shown" id="ec_renewal_consent_shown" value="1" />
				<input type="hidden" name="wpec_renewal_consent_text" id="ec_renewal_consent_words" value="<?php echo esc_attr( $text ); ?>" />
				<label class="ec_subscription_choice ec_cart_check_label ec_agree_box" for="ec_renewal_consent"><input type="checkbox" name="wpec_renewal_consent" id="ec_renewal_consent" value="1" aria-describedby="ec_renewal_consent_error" /> <span class="ec_cart_check_text ec_renewal_consent_text"><?php echo esc_html( $text ); ?></span></label>
			</div>
			<div class="ec_cart_error_row" id="ec_renewal_consent_error">
				<?php echo esc_html( self::phrase( 'subscription_renewal_consent_error', 'Please agree to the renewal terms to continue.' ) ); ?>
			</div>
			<?php
		}

		/**
		 * Filter wpeasycart_subscription_checkout_errors: Sign Up waits for the box when the page showed it ( a store's copy of the
		 * subscription page without the box is never refused ), and a yes is kept for the first order.
		 *
		 * @param string[] $codes   Codes.
		 * @param object   $product ec_product.
		 * @return string[]
		 */
		public static function checkout_errors( $codes, $product = null ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- read inside the subscription checkout, after its own nonce check.
			if ( ! self::applies( $product ) || empty( $_POST['wpec_renewal_consent_shown'] ) ) {
				return $codes;
			}
			if ( empty( $_POST['wpec_renewal_consent'] ) || '1' !== sanitize_key( wp_unslash( $_POST['wpec_renewal_consent'] ) ) ) {
				$codes[] = 'renewal_consent';
				return $codes;
			}
			$text = isset( $_POST['wpec_renewal_consent_text'] ) ? sanitize_text_field( wp_unslash( $_POST['wpec_renewal_consent_text'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( '' === $text ) {
				$text = self::text( $product );
			}
			$key = self::session_key();
			if ( '' !== $key ) {
				set_transient(
					$key,
					array(
						'text'       => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 500 ) : substr( $text, 0, 500 ),
						'agreed_at'  => gmdate( 'Y-m-d H:i:s' ),
						'product_id' => (int) $product->product_id,
					),
					DAY_IN_SECONDS
				);
			}
			return $codes;
		}

		/**
		 * The transient that carries a yes from the subscription call to its first order ( the Stripe completion is another request ).
		 *
		 * @return string '' without a checkout session.
		 */
		private static function session_key() {
			if ( empty( $GLOBALS['ec_cart_data'] ) || empty( $GLOBALS['ec_cart_data']->ec_cart_id ) ) {
				return '';
			}
			return 'wpec_renew_yes_' . md5( wp_salt( 'auth' ) . '|' . $GLOBALS['ec_cart_data']->ec_cart_id );
		}

		/**
		 * Action wpeasycart_subscription_first_order_inserted: the order keeps what the customer agreed to.
		 *
		 * @param int $order_id Order.
		 */
		public static function record( $order_id ) {
			$key = self::session_key();
			if ( '' === $key || (int) $order_id <= 0 ) {
				return;
			}
			$yes = get_transient( $key );
			if ( ! is_array( $yes ) || empty( $yes['text'] ) ) {
				return;
			}
			delete_transient( $key );
			if ( function_exists( 'wp_easycart_order_log' ) ) {
				wp_easycart_order_log(
					(int) $order_id,
					self::LOG_KEY,
					array(
						'text'      => (string) $yes['text'],
						'agreed_at' => (string) $yes['agreed_at'],
					)
				);
			}
			/**
			 * A subscription's first order kept the customer's yes to its renewals.
			 *
			 * @since 6.0.7
			 * @param int   $order_id Order.
			 * @param array $yes      text, agreed_at ( UTC ), product_id.
			 */
			do_action( 'wp_easycart_subscription_renewal_consent_recorded', (int) $order_id, $yes );
		}

		/**
		 * The yes an order kept, or null.
		 *
		 * @param int $order_id Order.
		 * @return array|null text, agreed_at.
		 */
		public static function for_order( $order_id ) {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT m.order_log_meta_key AS k, m.order_log_meta_value AS v FROM ec_order_log l JOIN ec_order_log_meta m ON m.order_log_id = l.order_log_id WHERE l.order_id = %d AND l.order_log_key = %s ORDER BY l.order_log_id DESC LIMIT 2', (int) $order_id, self::LOG_KEY ) );
			if ( ! $rows ) {
				return null;
			}
			$out = array();
			foreach ( $rows as $row ) {
				$out[ $row->k ] = $row->v;
			}
			return isset( $out['text'] ) ? $out : null;
		}

		/**
		 * Filter wpeasycart_cart_errors: the renewal_consent notice.
		 *
		 * @param array $notes code => text.
		 * @return array
		 */
		public static function error_notes( $notes ) {
			$notes['renewal_consent'] = self::phrase( 'subscription_renewal_consent_error', 'Please agree to the renewal terms to continue.' );
			return $notes;
		}

		/**
		 * Filter wpeasycart_valid_cart_errors.
		 *
		 * @param string[] $codes Codes.
		 * @return string[]
		 */
		public static function valid_errors( $codes ) {
			$codes[] = 'renewal_consent';
			return $codes;
		}

		/**
		 * New stores start with 'auto' ( on for a store in the United States ).
		 */
		public static function seed_new_store() {
			add_option( self::OPTION, 'auto' );
		}

		/**
		 * A cart_login phrase, or its English.
		 *
		 * @param string $key      Phrase key.
		 * @param string $fallback English.
		 * @return string Plain text.
		 */
		public static function phrase( $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->get_text( 'cart_login', $key ) : '';
			$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
			return '' !== trim( $text ) ? $text : $fallback;
		}
	}

	wp_easycart_renewal_consent::init();

endif;
