<?php
/**
 * The Ready for pickup email ( 6.0.8, the restaurant orders plan's 2c, D8 ): sent to the customer when their order is ready to
 * collect, whatever marked it ready ( the order board, the order screen, the orders list, the app moving it to 11 Ready for Pickup ),
 * once an order. It says where to pick it up ( the location's name, address and phone ), what is in the order and, for an order paid
 * at pickup, what is still to pay.
 *
 * A Free document ( type pickup_ready, template ec_pickup_ready_email.php, Settings › Documents › Ready for pickup ). The same
 * template draws the "We're making your order" email ( stage accepted ), which WP EasyCart PRO's order board sends when an order is
 * accepted and the store asks for it. Its words are phrases of the documents section ( pickup_* ).
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_pickup_ready' ) ) :

	/**
	 * The Ready for pickup email.
	 */
	final class wp_easycart_pickup_ready {

		/** The document type. */
		const TYPE = 'pickup_ready';

		/** Settings › Documents › Ready for pickup: send it ( '1', the default ) or not ( '0' ). */
		const OPTION = 'ec_option_send_pickup_ready_email';

		/** The order log entries, one a stage. */
		const LOG = array(
			'ready'    => 'order-pickup-ready-email',
			'accepted' => 'order-pickup-accepted-email',
		);

		/** Hook the send. */
		public static function init() {
			add_action( 'wpeasycart_order_status_update', array( __CLASS__, 'status_changed' ), 30, 2 );
		}

		/**
		 * The English of every phrase, for a language file without it.
		 *
		 * @return array key => text.
		 */
		public static function phrases() {
			return array(
				'pickup_ready_subject'          => 'Your order [order_id] is ready for pickup',
				'pickup_ready_heading'          => 'Your order is ready',
				'pickup_ready_intro'            => 'Hello [name], your order [order_id] is ready for pickup.',
				'pickup_ready_intro_no_name'    => 'Your order [order_id] is ready for pickup.',
				'pickup_accepted_subject'       => 'We’re making your order [order_id]',
				'pickup_accepted_heading'       => 'We’re making your order',
				'pickup_accepted_intro'         => 'Hello [name], we’ve started on your order [order_id].',
				'pickup_accepted_intro_no_name' => 'We’ve started on your order [order_id].',
				'pickup_ready_since_label'      => 'Ready since',
				'pickup_ready_about_label'      => 'Ready about',
				'pickup_where_title'            => 'Where to pick it up',
				'pickup_bring_number'           => 'Show this email or give your order number when you pick it up.',
				'pickup_to_pay'                 => 'To pay when you pick it up: [amount]',
				'pickup_items_title'            => 'Your order',
				'pickup_closing'                => 'See you soon!',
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
		 * The order Settings › Documents previews the email with: the newest order the customer collects, else the newest order.
		 *
		 * @return int
		 */
		public static function preview_order_id() {
			global $wpdb;
			$id = (int) $wpdb->get_var( 'SELECT order_id FROM ec_order WHERE includes_restaurant_type = 1 OR includes_preorder_items = 1 OR location_id > 0 OR orderstatus_id IN ( 11, 18 ) ORDER BY order_id DESC LIMIT 1' );
			return $id > 0 ? $id : ( class_exists( 'wp_easycart_documents' ) ? (int) wp_easycart_documents::preview_order_id() : 0 );
		}

		/** Does this WP EasyCart have the document? */
		public static function ready() {
			return class_exists( 'wp_easycart_documents' ) && wp_easycart_documents::is_type( self::TYPE );
		}

		/**
		 * Does the store send it?
		 *
		 * @return bool
		 */
		public static function enabled() {
			/**
			 * Send the Ready for pickup email.
			 *
			 * @since 6.0.8
			 * @param bool $on Settings › Documents › Ready for pickup.
			 */
			return (bool) apply_filters( 'wp_easycart_pickup_ready_email', '0' !== (string) get_option( self::OPTION, '1' ) );
		}

		/**
		 * Action wpeasycart_order_status_update: an order that reaches Ready for Pickup gets the email ( once ).
		 *
		 * @param int $order_id Order.
		 * @param int $status   New status.
		 */
		public static function status_changed( $order_id, $status = 0 ) {
			if ( class_exists( 'wp_easycart_order_kitchen' ) && wp_easycart_order_kitchen::STATUS_READY === (int) $status && self::enabled() ) {
				self::send( (int) $order_id, 'ready' );
			}
		}

		/**
		 * Has the stage's email gone out for the order?
		 *
		 * @param int    $order_id Order.
		 * @param string $stage    ready | accepted.
		 * @return bool
		 */
		public static function sent( $order_id, $stage = 'ready' ) {
			global $wpdb;
			$key = isset( self::LOG[ $stage ] ) ? self::LOG[ $stage ] : self::LOG['ready'];
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT order_log_id FROM ec_order_log WHERE order_id = %d AND order_log_key = %s LIMIT 1', (int) $order_id, $key ) );
		}

		/**
		 * The email's subject.
		 *
		 * @param int    $order_id Order.
		 * @param string $stage    ready | accepted.
		 * @return string
		 */
		public static function subject( $order_id, $stage = 'ready' ) {
			$subject = self::plain( 'accepted' === $stage ? 'pickup_accepted_subject' : 'pickup_ready_subject', array( 'order_id' => (string) (int) $order_id ) );
			/**
			 * The Ready for pickup ( or We're making your order ) email's subject.
			 *
			 * @since 6.0.8
			 * @param string $subject  Subject.
			 * @param int    $order_id Order.
			 * @param string $stage    ready | accepted.
			 */
			return (string) apply_filters( 'wp_easycart_pickup_ready_subject', $subject, (int) $order_id, $stage );
		}

		/**
		 * The email's HTML.
		 *
		 * @param int   $order_id Order.
		 * @param array $args     stage ( ready | accepted ), profile, overrides, output.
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
					'stage'     => ( isset( $args['stage'] ) && 'accepted' === $args['stage'] ) ? 'accepted' : 'ready',
					'output'    => isset( $args['output'] ) ? (string) $args['output'] : 'email',
				)
			);
		}

		/**
		 * Send it to the customer ( the order's email ), once a stage unless $args['again'].
		 *
		 * @param int    $order_id Order.
		 * @param string $stage    ready | accepted.
		 * @param array  $args     again ( send though it went out before ), and render()'s args.
		 * @return bool
		 */
		public static function send( $order_id, $stage = 'ready', $args = array() ) {
			global $wpdb;
			$stage    = ( 'accepted' === $stage ) ? 'accepted' : 'ready';
			$order_id = (int) $order_id;
			if ( $order_id <= 0 || ! self::ready() || ! class_exists( 'ec_orderdisplay' ) || ! method_exists( 'ec_orderdisplay', 'send_to_recipients' ) ) {
				return false;
			}
			if ( empty( $args['again'] ) && self::sent( $order_id, $stage ) ) {
				return false;
			}
			$email = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT user_email FROM ec_order WHERE order_id = %d', $order_id ) );
			if ( ! is_email( $email ) ) {
				return false;
			}
			$html = self::render( $order_id, array_merge( (array) $args, array( 'stage' => $stage ) ) );
			if ( '' === trim( $html ) ) {
				return false;
			}
			/**
			 * The Ready for pickup ( or We're making your order ) email's HTML.
			 *
			 * @since 6.0.8
			 * @param string $html     HTML.
			 * @param int    $order_id Order.
			 * @param string $stage    ready | accepted.
			 */
			$html    = (string) apply_filters( 'wp_easycart_pickup_ready_content', $html, $order_id, $stage );
			$from    = stripslashes( (string) get_option( 'ec_option_order_from_email' ) );
			$headers = array(
				'MIME-Version: 1.0',
				'Content-Type: text/html; charset=utf-8',
				'From: ' . $from,
				'Reply-To: ' . $from,
			);
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'context' ) ) {
				ec_email::context( 'accepted' === $stage ? 'pickup_accepted' : 'pickup_ready', $order_id );
			}
			$sent = ec_orderdisplay::send_to_recipients( array( 'to' => array( $email ) ), self::subject( $order_id, $stage ), $html, $headers, array() );
			if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'context' ) ) {
				ec_email::context( null );
			}
			if ( $sent ) {
				if ( function_exists( 'wp_easycart_order_log' ) ) {
					wp_easycart_order_log( $order_id, self::LOG[ $stage ], array( 'email' => $email ) );
				}
				/**
				 * The Ready for pickup ( or We're making your order ) email went out.
				 *
				 * @since 6.0.8
				 * @param int    $order_id Order.
				 * @param string $stage    ready | accepted.
				 * @param string $email    The customer's address.
				 */
				do_action( 'wp_easycart_pickup_ready_sent', $order_id, $stage, $email );
			}
			return (bool) $sent;
		}
	}

	wp_easycart_pickup_ready::init();

endif;
