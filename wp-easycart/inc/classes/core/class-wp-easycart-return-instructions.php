<?php
/**
 * Return instructions ( 6.0.8, PR 3 of the refund and return emails plan ): the email that tells a customer how to send items
 * back, built from the store's return policy ( Settings › Search & AI › Returns ): by when, how ( by mail, in store ), where to,
 * who pays the return shipping and what they get back, with the items picked and a note from the store.
 *
 * A Pro document ( type return_instructions, template ec_return_instructions_email.php ): WP EasyCart PRO sends it from an order's
 * Send Email dialog. Its words are phrases of the documents section ( return_* ), so stores change them under Edit wording.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_return_instructions' ) ) :

	/**
	 * Return instructions.
	 */
	final class wp_easycart_return_instructions {

		/** The document type. */
		const TYPE = 'return_instructions';

		/** Settings › Documents › Return instructions › Return address ( empty = the business address ). */
		const ADDRESS_OPTION = 'ec_option_returns_address';

		/**
		 * The English of every phrase, for a language file without it.
		 *
		 * @return array key => text.
		 */
		public static function phrases() {
			return array(
				'return_email_subject'    => 'How to return items from order [order_id]',
				'return_heading'          => 'How to return your items',
				'return_intro'            => 'Hello [name], here is how to send items from order [order_id] back to us.',
				'return_intro_no_name'    => 'Here is how to send items from order [order_id] back to us.',
				'return_by_label'         => 'Send it back by',
				'return_window_days'      => 'Within [days] days of delivery',
				'return_window_any'       => 'Any time',
				'return_items_title'      => 'Items to send back',
				'return_how_title'        => 'How to send it back',
				'return_how_mail'         => 'Pack the items securely, put a note with your order number inside, and post them to the address below.',
				'return_how_store'        => 'Bring the items and your order number to our store.',
				'return_address_title'    => 'Return address',
				'return_fees_free'        => 'Return shipping is free.',
				'return_fees_customer'    => 'You pay for the return shipping.',
				'return_fees_flat'        => 'A return fee of [amount] comes off your refund.',
				'return_outcome_title'    => 'What you get back',
				'return_outcome_full'     => 'A refund to the way you paid, once the items arrive.',
				'return_outcome_exchange' => 'An exchange for another size or item.',
				'return_outcome_credit'   => 'Store credit to spend with us.',
				'return_closing'          => 'Questions about your return? Reply to this email and we’ll help.',
				/* Shared with the refund email. */
				'refund_note_title'       => 'A note from [store]',
				'refund_returns_link'     => 'Our return policy',
			);
		}

		/**
		 * A phrase as HTML ( the store's words, else English ), tokens filled in ( escaped ).
		 *
		 * @param string $key     Phrase key.
		 * @param array  $replace token => plain text, or array( 'html' => already escaped ).
		 * @return string
		 */
		public static function text( $key, $replace = array() ) {
			$english = self::phrases();
			$text    = class_exists( 'wp_easycart_documents' ) ? wp_easycart_documents::text( $key, isset( $english[ $key ] ) ? $english[ $key ] : $key ) : esc_html( isset( $english[ $key ] ) ? $english[ $key ] : $key );
			foreach ( (array) $replace as $token => $value ) {
				$text = str_replace( '[' . $token . ']', is_array( $value ) && isset( $value['html'] ) ? (string) $value['html'] : esc_html( (string) $value ), $text );
			}
			return $text;
		}

		/**
		 * A phrase as plain text ( the subject ).
		 *
		 * @param string $key     Phrase key.
		 * @param array  $replace token => plain text.
		 * @return string
		 */
		public static function plain( $key, $replace = array() ) {
			return trim( html_entity_decode( wp_strip_all_tags( self::text( $key, $replace ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * Does this WP EasyCart have the document?
		 *
		 * @return bool
		 */
		public static function ready() {
			return class_exists( 'wp_easycart_documents' ) && wp_easycart_documents::is_type( self::TYPE );
		}

		/**
		 * The store's return policy, as the email reads it.
		 *
		 * @return array policy ( '' | finite | unlimited | none ), days, methods ( mail, store ), fees ( free | customer | flat ),
		 *               fee_amount, outcomes ( full, exchange, credit ), url ( the published returns page, '' none ).
		 */
		public static function policy() {
			$list = function ( $value, $allowed, $default ) {
				$value = is_array( $value ) ? $value : array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
				$value = array_values( array_intersect( array_map( 'sanitize_key', $value ), $allowed ) );
				return $value ? $value : $default;
			};
			$fees = (string) get_option( 'ec_option_returns_fees', 'free' );
			$url  = '';
			if ( class_exists( 'wp_easycart_checkout_policies' ) ) {
				$pages = wp_easycart_checkout_policies::pages();
				if ( isset( $pages['returns'] ) && ! empty( $pages['returns']['url'] ) && ( ! isset( $pages['returns']['status'] ) || 'publish' === $pages['returns']['status'] ) ) {
					$url = (string) $pages['returns']['url'];
				}
			}
			$policy = array(
				'policy'     => (string) get_option( 'ec_option_returns_policy', '' ),
				'days'       => max( 1, (int) get_option( 'ec_option_returns_days', 30 ) ),
				'methods'    => $list( get_option( 'ec_option_returns_methods', 'mail' ), array( 'mail', 'store' ), array( 'mail' ) ),
				'fees'       => in_array( $fees, array( 'free', 'customer', 'flat' ), true ) ? $fees : 'free',
				'fee_amount' => max( 0, (float) get_option( 'ec_option_returns_fee_amount', 0 ) ),
				'outcomes'   => $list( get_option( 'ec_option_returns_refund', 'full' ), array( 'full', 'exchange', 'credit' ), array( 'full' ) ),
				'url'        => $url,
			);
			/**
			 * The return policy the return instructions email reads.
			 *
			 * @since 6.0.8
			 * @param array $policy policy, days, methods, fees, fee_amount, outcomes, url.
			 */
			return (array) apply_filters( 'wp_easycart_return_instructions_policy', $policy );
		}

		/**
		 * The last day to send items back: the return window counted from delivery ( else from when the order shipped ), in the
		 * store's time zone. 0 when the window is not a set number of days or the order has not shipped.
		 *
		 * @param object $order Order row.
		 * @return int Unix time at the start of that day ( for wp_date() ).
		 */
		public static function deadline( $order ) {
			$policy = self::policy();
			if ( 'finite' !== $policy['policy'] || ! is_object( $order ) || ! class_exists( 'wp_easycart_withdrawals' ) || ! method_exists( 'wp_easycart_withdrawals', 'order_dates' ) ) {
				return 0;
			}
			$dates = wp_easycart_withdrawals::order_dates( $order );
			$from  = ! empty( $dates['delivered'] ) ? (int) $dates['delivered'] : ( ! empty( $dates['shipped'] ) ? (int) $dates['shipped'] : 0 );
			if ( $from <= 0 ) {
				return 0;
			}
			$day = wp_date( 'Y-m-d', $from + DAY_IN_SECONDS * (int) $policy['days'] );
			$at  = date_create_immutable( $day . ' 12:00:00', wp_timezone() );
			return $at ? (int) $at->getTimestamp() : 0;
		}

		/**
		 * Where customers post returns: Settings › Documents › Return instructions › Return address, else the business address
		 * ( Settings › Store details ), each with the business name over it when it has none.
		 *
		 * @return string[] Lines.
		 */
		public static function address_lines() {
			$raw = trim( (string) get_option( self::ADDRESS_OPTION, '' ) );
			if ( '' === $raw && class_exists( 'wp_easycart_business' ) ) {
				$raw = trim( (string) wp_easycart_business::address() );
				if ( '' !== $raw ) {
					$name = trim( (string) wp_easycart_business::name() );
					$raw  = ( '' !== $name && false === stripos( $raw, $name ) ) ? $name . "\n" . $raw : $raw;
				}
			}
			$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ), 'strlen' ) );
			/**
			 * The return address lines.
			 *
			 * @since 6.0.8
			 * @param string[] $lines Lines.
			 */
			return (array) apply_filters( 'wp_easycart_return_instructions_address', $lines );
		}

		/**
		 * The email's subject.
		 *
		 * @param int $order_id Order.
		 * @return string
		 */
		public static function subject( $order_id ) {
			$subject = self::plain( 'return_email_subject', array( 'order_id' => (string) (int) $order_id ) );
			/**
			 * The return instructions email's subject.
			 *
			 * @since 6.0.8
			 * @param string $subject  Subject.
			 * @param int    $order_id Order.
			 */
			return (string) apply_filters( 'wp_easycart_return_instructions_subject', $subject, (int) $order_id );
		}

		/**
		 * The email's HTML.
		 *
		 * @param int   $order_id Order.
		 * @param array $args     profile, overrides, items ( orderdetail ids; empty = the whole order ), note, output.
		 * @return string '' when the order does not exist.
		 */
		public static function render( $order_id, $args = array() ) {
			if ( ! self::ready() ) {
				return '';
			}
			$args = is_array( $args ) ? $args : array();
			return wp_easycart_documents::render(
				self::TYPE,
				(int) $order_id,
				array(
					'profile'   => isset( $args['profile'] ) ? (string) $args['profile'] : '',
					'overrides' => isset( $args['overrides'] ) ? (array) $args['overrides'] : array(),
					'items'     => isset( $args['items'] ) ? (array) $args['items'] : array(),
					'note'      => isset( $args['note'] ) ? (string) $args['note'] : '',
					'output'    => isset( $args['output'] ) ? (string) $args['output'] : 'email',
				)
			);
		}

		/**
		 * Send it to the addresses chosen ( the send dialog's To / Cc / Bcc ).
		 *
		 * @param int   $order_id   Order.
		 * @param array $recipients to, cc, bcc.
		 * @param array $args       As render().
		 * @return bool
		 */
		public static function send( $order_id, $recipients, $args = array() ) {
			if ( ! self::ready() || ! class_exists( 'ec_orderdisplay' ) || ! method_exists( 'ec_orderdisplay', 'send_to_recipients' ) ) {
				return false;
			}
			$html = self::render( $order_id, $args );
			if ( '' === trim( $html ) ) {
				return false;
			}
			/**
			 * The return instructions email's HTML.
			 *
			 * @since 6.0.8
			 * @param string $html     HTML.
			 * @param int    $order_id Order.
			 * @param array  $args     The send's choices.
			 */
			$html    = (string) apply_filters( 'wp_easycart_return_instructions_content', $html, (int) $order_id, $args );
			$from    = stripslashes( (string) get_option( 'ec_option_order_from_email' ) );
			$headers = array(
				'MIME-Version: 1.0',
				'Content-Type: text/html; charset=utf-8',
				'From: ' . $from,
				'Reply-To: ' . $from,
			);
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'context' ) ) {
				ec_email::context( 'return_instructions', (int) $order_id );
			}
			$sent = ec_orderdisplay::send_to_recipients( $recipients, self::subject( $order_id ), $html, $headers, array() );
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'context' ) ) {
				ec_email::context( null );
			}
			if ( $sent ) {
				/**
				 * The return instructions email went out.
				 *
				 * @since 6.0.8
				 * @param int   $order_id   Order.
				 * @param array $recipients to, cc, bcc.
				 * @param array $args       The send's choices.
				 */
				do_action( 'wp_easycart_return_instructions_sent', (int) $order_id, $recipients, $args );
			}
			return (bool) $sent;
		}
	}

endif;
