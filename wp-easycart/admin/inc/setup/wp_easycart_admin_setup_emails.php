<?php
/**
 * WP EasyCart Admin — Store setup › Emails and documents ( 6.0.7, Part 3, D25 ).
 *
 * One page for what Settings › Email and Settings › Documents hold, in six steps, with the email or document drawn beside it:
 * who emails come from, whether they arrive ( ec_email::checks(): the sender's domain, the way mail leaves, SPF, DKIM, DMARC ), a
 * test receipt to any address, the logo and footer with the business details, which emails go out ( each with its last send from
 * the email log ), and the documents ( the packing slip; the invoice PDF, invoice email and pay links, gift receipts and credit
 * notes on Pro ). The full editors stay where they are, under All settings.
 *
 * 6.0.7 ( D13 of the remaining settings plan, as recommended: https://claude.ai/artifact/TZiracjvGp8mNgXcPKTQxe ): the page is drawn at
 * Settings › Email's own address ( page_slug() email-setup ), so Email is one page and setup-emails forwards there. Every row of Email is
 * on it: the steps' own controls, a box per section under the page ( the rows the steps draw left out ), and the 58 phrases of the
 * receipt, the confirmation page and the other emails in a drawer per email ( Change the words; none behind advanced; they stay in
 * Settings › Language too ).
 *
 * 6.0.7 ( Matt's review: "this section really needs to be dynamic" ): the page leads with what the store needs now ( mail_state() ).
 * A new store ( the placeholder sender, or nothing sent yet ) gets a short setup guide in order; a store whose emails are failing gets
 * troubleshooting first ( what failed and when, the likely cause, the fix, the retry queue, a test ); a store whose emails go out gets
 * its deliverability first ( the last 7 days and the pre-flight checks, each with its fix ). Every step, box and drawer stays.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_emails' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_emails extends wp_easycart_admin_setup_area {

		/** When the last test receipt went out from this page ( array: at, to ). */
		const TEST_OPTION = 'wp_easycart_setup_email_test';

		/**
		 * This request drew the setup page, whose lead has the Email health card when mail is going out ( see page_draws_health() ).
		 *
		 * @var bool
		 */
		private static $page_drawn = false;

		/**
		 * This request's ec_email::health( 7 ) ( false until read, null without the email log ).
		 *
		 * @var array|null|false
		 */
		private $health = false;

		/**
		 * This request's ec_email::checks().
		 *
		 * @var array|null
		 */
		private $checks = null;

		/**
		 * This request's mail_state().
		 *
		 * @var string|null
		 */
		private $state = null;

		/**
		 * What those readings were made for ( the senders, the streak, the last email out ).
		 *
		 * @var string
		 */
		private $read_for = '';

		public function slug() {
			return 'emails';
		}

		public function title() {
			return __( 'Emails and documents', 'wp-easycart' );
		}

		public function stage() {
			return 'how_buy';
		}

		public function order() {
			return 20;
		}

		public function icon() {
			return 'mail';
		}

		/** D13: no sidebar entry of its own; it is Settings › Email. */
		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( 'email-setup' );
		}

		public function page_slug() {
			return 'email-setup';
		}

		public function nav_title() {
			return __( 'Email', 'wp-easycart' );
		}

		public function description() {
			return __( 'Who your emails come from, whether they arrive, how they look, which go out, and your invoices and packing slips.', 'wp-easycart' );
		}

		public function url() {
			return $this->settings_url( 'email-setup' );
		}

		/** The settings of other pages the steps draw ( keys() ): the stock alerts, the cart reminder delay, business details … */
		public function borrowed_keys() {
			$out = array();
			foreach ( self::keys() as $key => $page ) {
				if ( '' !== $page && 'email-setup' !== $page ) {
					$out[ $key ] = $page;
				}
			}
			return $out;
		}

		/** Every row of Email is on this page: a step, a box under the page, or a phrase drawer. */
		public function draws_key( $key ) {
			return true;
		}

		/**
		 * The phrase drawers: id => title, what it covers, and the phrases ( language keys ) by their start.
		 *
		 * @return array
		 */
		public static function word_drawers() {
			return array(
				'receipt'      => array( __( 'Order receipt', 'wp-easycart' ), __( 'Every paid order, to the customer and your store', 'wp-easycart' ), array( 'cart_payment_receipt_', 'cart_payment_complete_', 'cart_payment_view_order' ), '' ),
				'confirmation' => array( __( 'Order confirmation page', 'wp-easycart' ), __( 'After checkout, on your site', 'wp-easycart' ), array( 'cart_success_' ), '' ),
				'downloads'    => array( __( 'Downloads and gift cards waiting', 'wp-easycart' ), __( 'In the receipt and on the confirmation page', 'wp-easycart' ), array( 'cart_downloads_', 'cart_giftcards_unavailable' ), '' ),
				'giftcard'     => array( __( 'Gift card email', 'wp-easycart' ), __( 'To the recipient, once the order is paid', 'wp-easycart' ), array( 'cart_giftcard_receipt_' ), '' ),
				'invoice'      => array( __( 'Invoice email', 'wp-easycart' ), __( 'When you send an invoice', 'wp-easycart' ), array( 'cart_invoice_' ), '' ),
				'refund'       => array( __( 'Refund email', 'wp-easycart' ), __( 'When you refund an order', 'wp-easycart' ), array( 'cart_refund_' ), '' ),
				'texts'        => array( __( 'Text updates', 'wp-easycart' ), __( 'The sign-up box on the confirmation page', 'wp-easycart' ), array( 'cart_text_notification_' ), 'pro' ),
				'subscription' => array( __( 'Subscriptions', 'wp-easycart' ), __( 'The confirmation page for a subscription', 'wp-easycart' ), array( 'subscription_success_' ), '' ),
			);
		}

		/**
		 * The phrase keys of each drawer, from the receipt wording section ( a phrase no drawer names goes with the receipt ).
		 *
		 * @return array id => keys.
		 */
		public static function word_keys() {
			$out = array_fill_keys( array_keys( self::word_drawers() ), array() );
			if ( ! class_exists( 'wp_easycart_admin_settings_registry' ) ) {
				return $out;
			}
			$page = wp_easycart_admin_settings_registry::page( 'email-setup' );
			if ( ! $page || ! isset( $page['sections']['receipt-wording'] ) ) {
				return $out;
			}
			foreach ( array_keys( $page['sections']['receipt-wording']['fields'] ) as $key ) {
				$to = 'receipt';
				foreach ( self::word_drawers() as $id => $drawer ) {
					foreach ( $drawer[2] as $start ) {
						if ( 0 === strpos( (string) $key, $start ) ) {
							$to = $id;
							break 2;
						}
					}
				}
				$out[ $to ][] = (string) $key;
			}
			return $out;
		}

		/* ---- What the store has ---- */

		/**
		 * The address receipts come from.
		 *
		 * @return string
		 */
		public function sender() {
			return self::address_of( (string) get_option( 'ec_option_order_from_email' ) );
		}

		/**
		 * The address in "Name <address>" or an address.
		 *
		 * @param string $from Sender.
		 * @return string '' when it holds none.
		 */
		private static function address_of( $from ) {
			$from = trim( stripslashes( $from ) );
			if ( preg_match( '/<([^>]+)>/', $from, $m ) ) {
				$from = trim( $m[1] );
			}
			return is_email( $from ) ? $from : '';
		}

		/**
		 * A typed sender, "Name <address>" or an address, each part sanitized ( as Settings › Email's own sanitizer does:
		 * sanitize_text_field() over the whole would strip <address> as a tag ).
		 *
		 * @param string $raw Typed.
		 * @return string
		 */
		public static function clean_from( $raw ) {
			$raw = trim( (string) $raw );
			if ( preg_match( '/^(.*)<(.*)>$/', $raw, $parts ) && 3 === count( $parts ) ) {
				$name = trim( sanitize_text_field( $parts[1] ) );
				return ( '' !== $name ? $name . ' ' : '' ) . '<' . sanitize_email( $parts[2] ) . '>';
			}
			return sanitize_text_field( $raw );
		}

		/** Whether the sender is the placeholder WP EasyCart starts with ( youremail@url.com ). */
		public function sender_is_placeholder() {
			$sender = $this->sender();
			return '' !== $sender && class_exists( 'ec_email' ) && method_exists( 'ec_email', 'is_placeholder' ) && ec_email::is_placeholder( $sender );
		}

		/**
		 * Whether the sender is a free mailbox ( Gmail, Outlook … ), which other mailboxes treat as forged when this site sends it.
		 *
		 * @return bool
		 */
		private function sender_is_free_mail() {
			$domain = strtolower( (string) substr( (string) strrchr( $this->sender(), '@' ), 1 ) );
			return in_array( $domain, array( 'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'hotmail.com', 'outlook.com', 'live.com', 'aol.com', 'icloud.com', 'me.com', 'msn.com', 'protonmail.com', 'proton.me' ), true );
		}

		/**
		 * The DNS answers cached for the sender's domain ( never a lookup: the overview must not wait on DNS ).
		 *
		 * @return array|null
		 */
		private function cached_dns() {
			$domain = strtolower( (string) substr( (string) strrchr( $this->sender(), '@' ), 1 ) );
			if ( '' === $domain ) {
				return null;
			}
			$dns = get_transient( 'ec_email_dns_' . md5( $domain ) );
			return is_array( $dns ) ? $dns : null;
		}

		/**
		 * The last test receipt sent from this page, or null.
		 *
		 * @return array|null at, to.
		 */
		private function last_test() {
			$test = get_option( self::TEST_OPTION );
			return ( is_array( $test ) && ! empty( $test['at'] ) ) ? $test : null;
		}

		/**
		 * Whether WP EasyCart PRO's documents are on.
		 *
		 * @return bool
		 */
		private function documents_pro() {
			return '' === $this->pro_lock( '6.0.2' );
		}

		/* ---- What the store needs now ---- */

		/**
		 * How the store's emails did in the last 7 days ( ec_email::health( 7 ) ), read once a request.
		 *
		 * @return array|null null without the email log.
		 */
		public function health() {
			$this->still_fresh();
			if ( false === $this->health ) {
				$this->health = ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'health' ) && ec_email::tables_exist() ) ? ec_email::health( 7 ) : null;
			}
			return $this->health;
		}

		/**
		 * The pre-flight checks ( ec_email::checks(): DNS answers from its cache unless Check again asked ), read once a request.
		 *
		 * @return array
		 */
		private function checks() {
			$this->still_fresh();
			if ( null === $this->checks ) {
				$this->checks = ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'checks' ) ) ? (array) ec_email::checks() : array();
			}
			return $this->checks;
		}

		/**
		 * One pre-flight check by its key ( from, path, spf, dkim, dmarc, port … ).
		 *
		 * @param string $key Check key.
		 * @return array|null
		 */
		private function check_row( $key ) {
			foreach ( $this->checks() as $check ) {
				if ( isset( $check['key'] ) && $key === $check['key'] ) {
					return $check;
				}
			}
			return null;
		}

		/** Forget this request's readings ( after a change, or in a test ). */
		public function forget() {
			$this->health   = false;
			$this->checks   = null;
			$this->state    = null;
			$this->read_for = '';
		}

		/** Forget the readings once a sender, the streak or the last email out changed since they were made. */
		private function still_fresh() {
			$for = md5( implode( '|', array( (string) get_option( 'ec_option_order_from_email', '' ), (string) get_option( 'ec_option_password_from_email', '' ), (string) get_option( 'ec_option_email_fail_streak', '' ), (string) get_option( 'ec_option_email_last_success', '' ) ) ) );
			if ( $for !== $this->read_for ) {
				$this->forget();
				$this->read_for = $for;
			}
		}

		/**
		 * Whether the store's emails are failing now: the alert's streak of failures in a row, or a failure in the last 7 days
		 * that is newer than the last email that went out.
		 *
		 * @param array $h ec_email::health().
		 * @return bool
		 */
		private static function is_failing( $h ) {
			if ( (int) $h['streak'] >= ( class_exists( 'ec_email' ) ? (int) ec_email::FAIL_STREAK_ALERT : 3 ) ) {
				return true;
			}
			if ( (int) $h['failed'] < 1 || empty( $h['last_error'] ) ) {
				return false;
			}
			$failed_at = strtotime( (string) $h['last_error']->created_at );
			$sent_at   = '' !== (string) $h['last_success'] ? strtotime( (string) $h['last_success'] ) : 0;
			return $failed_at > $sent_at;
		}

		/**
		 * What the page leads with: new ( the placeholder or no sender, or nothing sent yet: a setup guide ), failing ( troubleshooting
		 * first ) or working ( deliverability first ).
		 *
		 * @return string new | failing | working
		 */
		public function mail_state() {
			$this->still_fresh();
			if ( null === $this->state ) {
				$h = $this->health();
				if ( $h && self::is_failing( $h ) ) {
					$state = 'failing';
				} elseif ( '' === $this->sender() || $this->sender_is_placeholder() ) {
					$state = 'new';
				} elseif ( $h && '' === (string) $h['last_success'] && (int) $h['sent'] < 1 ) {
					$state = 'new';
				} else {
					$state = 'working';
				}
				/**
				 * What Settings › Email leads with.
				 *
				 * @since 6.0.7
				 * @param string     $state  new | failing | working.
				 * @param array|null $health ec_email::health( 7 ), null without the email log.
				 */
				$state       = (string) apply_filters( 'wp_easycart_setup_email_state', $state, $h );
				$this->state = in_array( $state, array( 'new', 'failing', 'working' ), true ) ? $state : 'working';
			}
			return $this->state;
		}

		/**
		 * Whether account emails still come from the placeholder ( order emails set, the account address left as it shipped ).
		 *
		 * @return bool
		 */
		private function account_is_placeholder() {
			$account = self::address_of( (string) get_option( 'ec_option_password_from_email', '' ) );
			return '' !== $account && class_exists( 'ec_email' ) && method_exists( 'ec_email', 'is_placeholder' ) && ec_email::is_placeholder( $account );
		}

		/**
		 * A time from the email log for people ( the store's date format ).
		 *
		 * @param string $mysql Local MySQL time.
		 * @return string
		 */
		private static function when( $mysql ) {
			$time = strtotime( (string) $mysql );
			if ( ! $time ) {
				return '';
			}
			return function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( $time, 'day_clock' ) : gmdate( 'M j, H:i', $time );
		}

		/**
		 * An email log type in words.
		 *
		 * @param string $type Email log type.
		 * @return string
		 */
		private static function type_words( $type ) {
			return class_exists( 'wp_easycart_admin_email_health' ) ? wp_easycart_admin_email_health::type_label( $type ) : ucfirst( str_replace( '_', ' ', (string) $type ) );
		}

		/**
		 * A button that opens one of the boxes under the page ( details#ecst_group_<id> ), or goes there.
		 *
		 * @param string $group Box id ( fine_tune() ).
		 * @param string $words Label.
		 * @param string $extra Extra classes.
		 * @return string
		 */
		private static function box_button( $group, $words, $extra = '' ) {
			return '<a class="ecv2-btn ecv2-btn-sm' . ( '' !== $extra ? ' ' . esc_attr( $extra ) : '' ) . '" href="#ecst_group_' . esc_attr( $group ) . '" data-ecsu-mail-box="' . esc_attr( $group ) . '">' . esc_html( $words ) . '</a>';
		}

		/* ---- Overview ---- */

		public function summary() {
			$sender = $this->sender();
			$h      = $this->health();
			if ( 'failing' === $this->mail_state() ) {
				$streak = $h ? (int) $h['streak'] : 0;
				return array(
					'status'   => 'attention',
					/* translators: %s: number of emails */
					'sentence' => $streak >= 2 ? sprintf( __( 'Emails are failing: the last %s did not send.', 'wp-easycart' ), number_format_i18n( $streak ) ) : __( 'Emails are failing: the last one did not send.', 'wp-easycart' ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'See what failed', 'wp-easycart' ),
						'url'   => $this->url() . '#ecsu_mail_lead',
					),
				);
			}
			if ( $this->sender_is_placeholder() ) {
				return array(
					'status'   => 'todo',
					/* translators: %s: email address */
					'sentence' => sprintf( __( 'Emails come from %s, a placeholder. Set your store’s own address.', 'wp-easycart' ), $sender ),
					'lines'    => array(),
					'action'   => array(
						'label' => __( 'Set the sender', 'wp-easycart' ),
						'url'   => $this->url() . '#ecsu_step_sender',
					),
				);
			}
			/* translators: %s: email address */
			$sentence = '' !== $sender ? sprintf( __( 'Receipts and other emails come from %s.', 'wp-easycart' ), $sender ) : __( 'Receipts and other emails come from your WordPress site’s address.', 'wp-easycart' );
			$lines    = array();
			if ( $h && null !== $h['rate'] ) {
				/* translators: 1: a percentage, 2: number of emails */
				$lines[] = sprintf( __( '%1$s%% delivered in the last 7 days ( %2$s sent ).', 'wp-easycart' ), number_format_i18n( (int) $h['rate'] ), number_format_i18n( (int) $h['sent'] ) );
			} elseif ( 'new' === $this->mail_state() ) {
				$lines[] = __( 'Nothing has been sent yet. Send yourself a test.', 'wp-easycart' );
			}
			$test = $this->last_test();
			if ( $test ) {
				/* translators: %s: a date */
				$lines[] = sprintf( __( 'A test receipt went out on %s.', 'wp-easycart' ), function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( (int) $test['at'], 'day' ) : gmdate( 'M j', (int) $test['at'] ) );
			}
			$warn = false;
			foreach ( $this->worth() as $item ) {
				if ( 'info' !== $item['tone'] ) {
					$warn = true;
				}
			}
			return array(
				'status'   => $warn ? 'attention' : ( '' !== $sender ? 'ready' : 'todo' ),
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		public function worth() {
			$items  = array();
			$here   = $this->url();
			$streak = (int) get_option( 'ec_option_email_fail_streak', 0 );
			if ( $streak >= 3 ) {
				$items[] = array(
					'id'        => 'emails_failing',
					'signature' => (string) min( $streak, 10 ),
					'tone'      => 'bad',
					/* translators: %s: number of emails */
					'title'     => sprintf( __( 'The last %s emails failed to send', 'wp-easycart' ), number_format_i18n( $streak ) ),
					'text'      => __( 'Customers may not be getting their receipts. The email log says why.', 'wp-easycart' ),
					'fix_label' => __( 'See what failed', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_mail_lead',
				);
			}
			if ( $this->sender_is_free_mail() ) {
				$items[] = array(
					'id'        => 'emails_free_mail',
					'signature' => md5( $this->sender() ),
					'tone'      => 'warn',
					/* translators: %s: email address */
					'title'     => sprintf( __( 'Receipts come from %s', 'wp-easycart' ), $this->sender() ),
					'text'      => __( 'Gmail, Outlook and Yahoo treat mail “from” their own domains as forged when your site sends it, so receipts land in spam. Use an address at your store’s own domain.', 'wp-easycart' ),
					'fix_label' => __( 'Change the sender', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_step_sender',
				);
			}
			/* 6.0.7: never a DMARC suggestion for the placeholder's domain. */
			$dns = $this->cached_dns();
			if ( $dns && '' === (string) $dns['dmarc'] && ! $this->sender_is_free_mail() && ! $this->sender_is_placeholder() ) {
				$items[] = array(
					'id'        => 'emails_dmarc',
					'signature' => md5( $this->sender() ),
					'tone'      => 'info',
					'title'     => __( 'Add a DMARC record for your sender’s domain', 'wp-easycart' ),
					'text'      => __( 'Gmail and Yahoo expect one from anyone sending them volume. A one-line record is enough to start, and it helps your receipts arrive.', 'wp-easycart' ),
					'fix_label' => __( 'See the record', 'wp-easycart' ),
					'fix_url'   => $here . '#ecsu_mail_checks',
				);
			}
			return $items;
		}

		/**
		 * While the page leads with troubleshooting, its "The last N emails failed to send" is not repeated in Worth a look ( Matt's
		 * review ); the Settings home still lists it.
		 *
		 * @return array Item ids.
		 */
		public function page_hides_worth() {
			return ( 'failing' === $this->mail_state() && $this->health() ) ? array( 'emails_failing' ) : array();
		}

		/* ---- The page ---- */

		public function render_page() {
			self::$page_drawn = true;

			$state = $this->mail_state();
			$steps = array();
			foreach ( $this->steps() as $step ) {
				$steps[ $step['key'] ] = $step;
			}
			if ( 'failing' === $state && $this->health() ) {
				$this->print_trouble();
			} elseif ( 'working' === $state ) {
				/* Email health, then the pre-flight checks lead the page, so the steps leave the checks out. */
				$this->print_deliverability();
				unset( $steps['delivery'] );
			} else {
				$this->print_guide();
			}
			$this->print_steps_card( 'ecsu_mail_steps', __( 'Your store’s emails', 'wp-easycart' ), array_values( $steps ) );
		}

		/**
		 * Whether this request drew the setup page ( its lead and steps run before the boxes under it ). The Delivery box then leaves
		 * the Email health card out: an established store's lead shows it, a new store has sent nothing, and a failing store's
		 * troubleshooting says what failed. Settings › Email as one list ( &view=all ) still draws the whole box.
		 *
		 * @return bool
		 */
		public static function page_draws_health() {
			return self::$page_drawn;
		}

		/**
		 * The card that leads the page, opened ( its id and state carry what the store needs now ).
		 *
		 * @param string $state new | failing | working.
		 * @param string $title Heading.
		 * @param string $text  The line under it.
		 * @param string $chip  A state chip ( '' none ).
		 * @param string $tone  ok | warn | bad | off.
		 */
		private function lead_open( $state, $title, $text, $chip = '', $tone = 'off' ) {
			echo '<section class="ecsu-card ecsu-mail-lead is-' . esc_attr( $state ) . '" id="ecsu_mail_lead" data-mail-state="' . esc_attr( $state ) . '" aria-labelledby="ecsu_mail_lead_title"><div class="ecsu-card-head">';
			echo '<h2 id="ecsu_mail_lead_title">' . esc_html( $title ) . ( '' !== $chip ? ' <span class="ecsu-mail-chip is-' . esc_attr( $tone ) . '">' . esc_html( $chip ) . '</span>' : '' ) . '</h2>';
			if ( '' !== $text ) {
				echo '<p>' . esc_html( $text ) . '</p>';
			}
			echo '</div>';
		}

		/**
		 * The retry queue in a line ( emails waiting to be tried again, ones that gave up, the orders they belong to ), with the box
		 * that holds the queue.
		 *
		 * @param array $h ec_email::health().
		 * @return string '' when nothing waits.
		 */
		private function queue_html( $h ) {
			if ( ! (int) $h['queued'] && ! (int) $h['parked'] ) {
				return '';
			}
			$bits = array();
			if ( (int) $h['queued'] ) {
				/* translators: %s: number of emails */
				$bits[] = sprintf( _n( '%s email waiting to be tried again', '%s emails waiting to be tried again', (int) $h['queued'], 'wp-easycart' ), number_format_i18n( (int) $h['queued'] ) );
			}
			if ( (int) $h['parked'] ) {
				/* translators: %s: number of emails */
				$bits[] = sprintf( _n( '%s gave up after every try', '%s gave up after every try', (int) $h['parked'], 'wp-easycart' ), number_format_i18n( (int) $h['parked'] ) );
			}
			$html = '<div class="ecsu-mail-queue" data-ecsu-mail-queue="' . (int) $h['queued'] . ':' . (int) $h['parked'] . '"><span>' . esc_html( implode( ' · ', $bits ) . '.' ) . '</span><span class="ecsu-actions">';
			if ( (int) $h['affected_orders'] && class_exists( 'wp_easycart_admin_email_health' ) ) {
				/* translators: %s: number of orders */
				$html .= '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( wp_easycart_admin_email_health::orders_url() ) . '">' . esc_html( sprintf( _n( '%s order affected', '%s orders affected', (int) $h['affected_orders'], 'wp-easycart' ), number_format_i18n( (int) $h['affected_orders'] ) ) ) . '</a>';
			}
			$html .= self::box_button( 'mail_log', __( 'Open the retry queue', 'wp-easycart' ) ) . '</span></div>';
			return $html;
		}

		/**
		 * Working ( an established store, Matt: "the email health is what we want to see first, then deliverability" ): the Email health
		 * card ( wp_easycart_admin_email_health: the delivery ring, the figures, the last 14 days, the last error ), the retry queue, then
		 * Deliverability: the pre-flight checks with their fixes.
		 */
		private function print_deliverability() {
			$h                  = $this->health();
			list( $list, $bad ) = $this->checks_html();
			if ( $bad ) {
				/* translators: %s: number of checks */
				$chip = sprintf( _n( '%s check to look at', '%s checks to look at', $bad, 'wp-easycart' ), number_format_i18n( $bad ) );
				$tone = 'warn';
			} else {
				$chip = __( 'All clear', 'wp-easycart' );
				$tone = 'ok';
			}
			$this->lead_open( 'working', __( 'Email health', 'wp-easycart' ), __( 'How your store’s emails did in the last 7 days: receipts, status updates, account mail and review requests.', 'wp-easycart' ) );
			echo '<div class="ecsu-mail-lead-body">';
			if ( class_exists( 'wp_easycart_admin_email_health' ) ) {
				wp_easycart_admin_email_health::health_card(
					false,
					array(
						'head'  => false,
						'queue' => false,
						'class' => 'is-lead',
					)
				);
			}
			if ( $h ) {
				echo $this->queue_html( $h ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with every value escaped.
			}
			echo '<h3 class="ecsu-mail-sub ecsu-mail-sub-main" id="ecsu_mail_deliverability">' . esc_html__( 'Deliverability', 'wp-easycart' ) . ' <span class="ecsu-mail-chip is-' . esc_attr( $tone ) . '">' . esc_html( $chip ) . '</span></h3>';
			echo '<p class="ecsu-mail-text">' . esc_html__( 'What helps your emails reach the inbox instead of spam. These checks never stop an email.', 'wp-easycart' ) . '</p>';
			echo $list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checks_html() escapes every value.
			echo '<div class="ecsu-actions"><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-mail="checks">' . esc_html__( 'Check again', 'wp-easycart' ) . '</button> <a class="ecv2-btn ecv2-btn-sm" href="#ecsu_step_test">' . esc_html__( 'Send a test', 'wp-easycart' ) . '</a> ' . self::box_button( 'mail_log', __( 'Open the email log', 'wp-easycart' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box_button() escapes.
			echo '<p class="ecsu-step-note">' . esc_html__( 'A failed email is tried again on its own, and the email log shows every send.', 'wp-easycart' ) . '</p>';
			echo '</div></section>';
		}

		/**
		 * New store: a short setup guide in order. Each item checks itself and leads to its step below.
		 */
		private function print_guide() {
			$items = $this->guide_items();
			$done  = 0;
			$next  = null;
			foreach ( $items as $item ) {
				if ( 'done' === $item['state'] || 'skip' === $item['state'] ) {
					++$done;
				} elseif ( null === $next ) {
					$next = $item;
				}
			}
			/* translators: 1: items done, 2: items */
			$this->lead_open( 'new', __( 'Get your emails ready', 'wp-easycart' ), sprintf( __( 'Before your first order, so receipts come from you and reach the inbox. %1$s of %2$s done.', 'wp-easycart' ), number_format_i18n( $done ), number_format_i18n( count( $items ) ) ) );
			echo '<ol class="ecsu-mail-guide">';
			foreach ( array_values( $items ) as $i => $item ) {
				$is_next = $next && $next['key'] === $item['key'];
				echo '<li class="ecsu-mail-guide-item is-' . esc_attr( $item['state'] ) . ( $is_next ? ' is-next' : '' ) . '" data-guide="' . esc_attr( $item['key'] ) . '">';
				echo '<span class="ecsu-step-mark" aria-hidden="true">' . ( 'done' === $item['state'] ? '✓' : esc_html( number_format_i18n( $i + 1 ) ) ) . '</span>';
				echo '<span class="ecsu-mail-guide-text"><b>' . esc_html( $item['title'] ) . '</b>' . ( '' !== $item['text'] ? '<span>' . esc_html( $item['text'] ) . '</span>' : '' ) . '</span>';
				/* translators: %s: a step, e.g. Send from your own address */
				echo '<a class="ecv2-btn ecv2-btn-sm' . ( $is_next ? ' ecv2-btn-primary' : '' ) . '" href="' . esc_attr( $item['href'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Go to: %s', 'wp-easycart' ), $item['title'] ) ) . '">' . esc_html( 'done' === $item['state'] ? __( 'Change', 'wp-easycart' ) : ( $is_next ? __( 'Start here', 'wp-easycart' ) : __( 'Go', 'wp-easycart' ) ) ) . '</a>';
				echo '</li>';
			}
			echo '</ol></section>';
		}

		/**
		 * The setup guide's items, in order: the sender ( order and account emails, copies to the store ), how mail leaves the site,
		 * a test, the sender's DNS records, the logo and business details.
		 *
		 * @return array key, state ( done | todo | skip ), title, text, href.
		 */
		private function guide_items() {
			$sender = $this->sender();
			$copies = trim( (string) get_option( 'ec_option_bcc_email_addresses', '' ) );
			if ( '' === $sender || $this->sender_is_placeholder() ) {
				/* translators: %s: email address */
				$sender_text  = '' !== $sender ? sprintf( __( 'Receipts come from %s, a placeholder you don’t own.', 'wp-easycart' ), $sender ) : __( 'Receipts have no sender address yet.', 'wp-easycart' );
				$sender_state = 'todo';
			} elseif ( $this->account_is_placeholder() ) {
				$sender_text  = __( 'Account emails ( new account, password reset ) still come from the placeholder.', 'wp-easycart' );
				$sender_state = 'todo';
			} elseif ( $this->sender_is_free_mail() ) {
				$sender_text  = __( 'Gmail, Outlook and Yahoo addresses land in spam when your site sends them. Use one at your store’s domain.', 'wp-easycart' );
				$sender_state = 'todo';
			} else {
				/* translators: %s: email address */
				$sender_text  = sprintf( __( 'Receipts come from %s.', 'wp-easycart' ), $sender );
				$sender_state = 'done';
			}
			if ( '' === $copies ) {
				$sender_text .= ' ' . __( 'No one at the store gets a copy of each order yet.', 'wp-easycart' );
			}
			$path    = $this->check_row( 'path' );
			$missing = array();
			$looked  = false;
			foreach ( array( 'spf', 'dkim', 'dmarc' ) as $key ) {
				$row = $this->check_row( $key );
				if ( $row ) {
					$looked = true;
					if ( 'ok' !== $row['status'] ) {
						$missing[] = strtoupper( $key );
					}
				}
			}
			/* The placeholder's domain is not the store's to fix. */
			$placeholder = '' === $sender || $this->sender_is_placeholder();
			if ( $placeholder ) {
				$looked = false;
			}
			if ( ! $looked ) {
				$no_dns    = ! $placeholder && (bool) $this->check_row( 'dns' );
				$dns_state = $no_dns ? 'skip' : 'todo';
				$dns_text  = $no_dns ? __( 'This server can’t look DNS records up, so check them with your mail service.', 'wp-easycart' ) : __( 'Once the sender is at your store’s domain, its records are checked here.', 'wp-easycart' );
			} elseif ( $missing ) {
				$dns_state = 'todo';
				/* translators: %s: record names, e.g. DKIM, DMARC */
				$dns_text = sprintf( __( 'Missing for your sender’s domain: %s. Your mail service gives you the records to add.', 'wp-easycart' ), implode( ', ', $missing ) );
			} else {
				$dns_state = 'done';
				$dns_text  = __( 'SPF, DKIM and DMARC are in place for your sender’s domain.', 'wp-easycart' );
			}
			$test   = $this->last_test();
			$logo   = '' !== (string) get_option( 'ec_option_email_logo', '' );
			$filled = class_exists( 'wp_easycart_business' ) && wp_easycart_business::filled();
			return array(
				array(
					'key'   => 'sender',
					'state' => $sender_state,
					'title' => __( 'Send from your own address', 'wp-easycart' ),
					'text'  => $sender_text,
					'href'  => '#ecsu_step_sender',
				),
				array(
					'key'   => 'path',
					'state' => ( $path && 'ok' === $path['status'] ) ? 'done' : 'todo',
					'title' => __( 'Choose how mail leaves your site', 'wp-easycart' ),
					'text'  => ( $path && 'ok' === $path['status'] ) ? (string) $path['title'] . '.' : __( 'A mail plugin ( WP Mail SMTP, FluentSMTP, Post SMTP … ) sends through a real mail service, so receipts don’t land in spam.', 'wp-easycart' ),
					'href'  => '#ecsu_step_delivery',
				),
				array(
					'key'   => 'test',
					'state' => $test ? 'done' : 'todo',
					'title' => __( 'Send yourself a test receipt', 'wp-easycart' ),
					/* translators: %s: email address */
					'text'  => $test ? sprintf( __( 'Sent to %s. Check the inbox and the spam folder.', 'wp-easycart' ), (string) $test['to'] ) : __( 'See it the way customers will, and that it arrives.', 'wp-easycart' ),
					'href'  => '#ecsu_step_test',
				),
				array(
					'key'   => 'dns',
					'state' => $dns_state,
					'title' => __( 'Check SPF, DKIM and DMARC', 'wp-easycart' ),
					'text'  => $dns_text,
					'href'  => '#ecsu_step_delivery',
				),
				array(
					'key'   => 'look',
					'state' => ( $logo && $filled ) ? 'done' : 'todo',
					'title' => __( 'Add your logo and business details', 'wp-easycart' ),
					'text'  => ( $logo && $filled ) ? '' : __( 'At the top and foot of every email, and on invoices.', 'wp-easycart' ),
					'href'  => '#ecsu_step_look',
				),
			);
		}

		/**
		 * Failing: troubleshooting first. What failed and when, the likely cause, the fix, the retry queue, and a test.
		 */
		private function print_trouble() {
			global $wpdb;
			$h      = $this->health();
			$streak = (int) $h['streak'];
			$err    = $h['last_error'];
			/* translators: %s: number of emails */
			$title = $streak >= 2 ? sprintf( __( 'The last %s emails failed to send', 'wp-easycart' ), number_format_i18n( $streak ) ) : __( 'Your last email failed to send', 'wp-easycart' );
			$since = '';
			if ( (int) $h['failed'] ) {
				$first = $wpdb->get_var( $wpdb->prepare( "SELECT MIN( created_at ) FROM ec_email_log WHERE status IN ( 'failed', 'retrying' ) AND email_type NOT IN ( %s, %s ) AND to_email <> '' AND created_at >= %s", ec_email::TEST_TYPE, ec_email::SIMULATE_TYPE, gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- the email log keeps local times.
				$since = $first ? self::when( $first ) : '';
			}
			$line = array();
			if ( '' !== $since ) {
				/* translators: %s: a date and time */
				$line[] = sprintf( __( 'Failing since %s.', 'wp-easycart' ), $since );
			}
			/* translators: %s: a date and time */
			$line[] = '' !== (string) $h['last_success'] ? sprintf( __( 'The last email that went out: %s.', 'wp-easycart' ), self::when( $h['last_success'] ) ) : __( 'No email has gone out yet.', 'wp-easycart' );
			$this->lead_open( 'failing', $title, implode( ' ', $line ), __( 'Failing', 'wp-easycart' ), 'bad' );
			echo '<div class="ecsu-mail-lead-body">';
			if ( empty( $h['streak_customer'] ) ) {
				echo '<p class="ecsu-mail-note">' . esc_html__( 'Only copies and alerts to the store failed; your customers’ emails went out.', 'wp-easycart' ) . '</p>';
			}
			if ( $err ) {
				$explain = ec_email::explain( $err->error_text );
				$order   = (int) $err->order_id;
				echo '<h3 class="ecsu-mail-sub">' . esc_html__( 'What failed', 'wp-easycart' ) . '</h3><dl class="ecsu-mail-facts">';
				echo '<div><dt>' . esc_html__( 'When', 'wp-easycart' ) . '</dt><dd>' . esc_html( self::when( $err->created_at ) ) . '</dd></div>';
				echo '<div><dt>' . esc_html__( 'Email', 'wp-easycart' ) . '</dt><dd>' . esc_html( self::type_words( $err->email_type ) );
				if ( $order ) {
					/* translators: %s: order number */
					echo ' · <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&ec_admin_form_action=edit&order_id=' . $order ) ) . '">' . esc_html( sprintf( __( 'Order #%s', 'wp-easycart' ), $order ) ) . '</a>';
				}
				echo '</dd></div>';
				echo '<div><dt>' . esc_html__( 'To', 'wp-easycart' ) . '</dt><dd>' . esc_html( (string) $err->to_email ) . '</dd></div>';
				echo '<div><dt>' . esc_html__( 'Sent through', 'wp-easycart' ) . '</dt><dd>' . esc_html( ec_email::transport_label( (string) $err->transport ) ) . '</dd></div>';
				echo '</dl>';
				if ( '' !== (string) $err->error_text ) {
					echo '<pre class="ecsu-mail-error">' . esc_html( (string) $err->error_text ) . '</pre>';
				}
				echo '<h3 class="ecsu-mail-sub">' . esc_html__( 'The likely cause', 'wp-easycart' ) . '</h3><p class="ecsu-mail-text">' . esc_html( $explain['meaning'] ) . '</p>';
				echo '<h3 class="ecsu-mail-sub">' . esc_html__( 'The fix', 'wp-easycart' ) . '</h3><p class="ecsu-mail-text">' . esc_html( $explain['fix'] ) . '.</p>';
				echo '<div class="ecsu-actions">' . $this->trouble_fix( (string) $err->error_text, (string) $err->transport, (string) $err->email_type ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trouble_fix() escapes.
			} else {
				echo '<p class="ecsu-mail-text">' . esc_html__( 'The email log says why each email failed.', 'wp-easycart' ) . '</p>';
			}
			$queue = $this->queue_html( $h );
			if ( '' !== $queue ) {
				echo '<h3 class="ecsu-mail-sub">' . esc_html__( 'Waiting to go out', 'wp-easycart' ) . '</h3>' . $queue; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- queue_html() escapes.
				echo '<p class="ecsu-step-note">' . esc_html__( 'A failed email is tried again on its own, a few times over the next hours. Once the fix is in, Send queue now in the retry queue sends them at once.', 'wp-easycart' ) . '</p>';
			}
			$test = $this->last_test();
			$to   = $test && ! empty( $test['to'] ) ? (string) $test['to'] : ( class_exists( 'wp_easycart_admin_email_tests' ) ? wp_easycart_admin_email_tests::recipient() : (string) get_option( 'admin_email' ) );
			echo '<h3 class="ecsu-mail-sub">' . esc_html__( 'Then send a test', 'wp-easycart' ) . '</h3>';
			echo '<div class="ecsu-actions"><input type="email" class="ecsu-in ecsu-mid" id="ecsu_mail_trouble_to" value="' . esc_attr( $to ) . '" aria-label="' . esc_attr__( 'Send the test to', 'wp-easycart' ) . '"> <button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-mail="test" data-to="#ecsu_mail_trouble_to">' . esc_html__( 'Send a test receipt', 'wp-easycart' ) . '</button> ' . self::box_button( 'mail_log', __( 'Open the email log', 'wp-easycart' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box_button() escapes.
			echo '<p class="ecsu-step-note">' . esc_html__( 'If the test fails too, the mail server’s words show here and in the email log.', 'wp-easycart' ) . '</p>';
			echo '</div></section>';
		}

		/**
		 * Where a failure is fixed, as buttons: the delivery checks for SPF / DKIM / DMARC ( before a 550: a DMARC refusal is one ), the sender for a refused "from" address,
		 * the built-in mailer's settings ( order or account emails ) when it sent, else the mail plugin; the step-by-step guide beside.
		 *
		 * @param string $error     The mail server's words.
		 * @param string $transport How it was sent ( ec_email::transport_label() keys ).
		 * @param string $type      The email log type.
		 * @return string Buttons, escaped.
		 */
		private function trouble_fix( $error, $transport, $type ) {
			$e     = strtolower( $error );
			$has   = function ( $needles ) use ( $e ) {
				foreach ( $needles as $needle ) {
					if ( false !== strpos( $e, $needle ) ) {
						return true;
					}
				}
				return false;
			};
			$guide = class_exists( 'ec_email' ) ? ec_email::DELIVERY_GUIDE_URL : 'https://docs.wpeasycart.com/docs/how-to-guides/how-to-fix-order-emails-going-to-spam-or-missing/';
			$link  = '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $guide ) . '" target="_blank" rel="noopener">' . esc_html__( 'Step-by-step guide', 'wp-easycart' ) . '</a>';
			if ( $has( array( 'dmarc', 'spf', 'dkim', 'unauthenticated', '5.7.26' ) ) ) {
				return '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="#ecsu_step_delivery">' . esc_html__( 'See the delivery checks', 'wp-easycart' ) . '</a> ' . $link;
			}
			if ( $has( array( '550', '553', 'sender address rejected', 'not allowed to send', 'from address' ) ) ) {
				return '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="#ecsu_step_sender">' . esc_html__( 'Change the sender', 'wp-easycart' ) . '</a> ' . $link;
			}
			if ( 'plugin_smtp' === $transport || 'plugin_mail' === $transport ) {
				$account = 'account' === $type;
				return self::box_button( $account ? 'mail_accounts' : 'mail_orders', $account ? __( 'Open the account email settings', 'wp-easycart' ) : __( 'Open the order email settings', 'wp-easycart' ), 'ecv2-btn-primary' ) . ' ' . self::box_button( 'mail_look', __( 'How mail leaves', 'wp-easycart' ) ) . ' ' . $link;
			}
			$path = $this->check_row( 'path' );
			if ( $path && 'ok' === $path['status'] && current_user_can( 'activate_plugins' ) ) {
				return '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Open your mail plugin', 'wp-easycart' ) . '</a> ' . $link;
			}
			return '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="#ecsu_step_delivery">' . esc_html__( 'See the delivery checks', 'wp-easycart' ) . '</a> ' . $link;
		}

		/**
		 * The six steps.
		 *
		 * @return array step()s.
		 */
		public function steps() {
			$steps = array(
				$this->sender_step(),
				$this->delivery_step(),
				$this->test_step(),
				$this->look_step(),
				$this->emails_step(),
				$this->words_step(),
				$this->documents_step(),
			);

			/**
			 * Store setup › Emails and documents' steps.
			 *
			 * @since 6.0.7
			 * @param array $steps step()s ( key, state, title, text, html ).
			 */
			return (array) apply_filters( 'wp_easycart_setup_email_steps', $steps );
		}

		/**
		 * A question row: words on the left, the control on the right.
		 *
		 * @param string $title   Question.
		 * @param string $control Control, escaped.
		 * @param string $small   A line under the question.
		 * @return string
		 */
		private function q( $title, $control, $small = '' ) {
			return '<div class="ecsu-q"><span class="ecsu-q-label"><b>' . esc_html( $title ) . '</b>' . ( '' !== $small ? '<small>' . esc_html( $small ) . '</small>' : '' ) . '</span><span class="ecsu-q-control">' . $control . '</span></div>';
		}

		/**
		 * A switch that writes one option.
		 *
		 * @param string $key   Option ( keys() ).
		 * @param string $label Its name, for screen readers.
		 * @return string
		 */
		private function switch_html( $key, $label ) {
			$on = (bool) get_option( $key );
			return '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" data-ecsu-mail="switch" data-key="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '"' . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
		}

		/**
		 * The Pro button ( the trial first on Free stores ).
		 *
		 * @param string $context Upsell context.
		 * @param string $feature Upsell feature.
		 * @return string
		 */
		private function pro_button( $context, $feature ) {
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( $context, $feature ) : '';
			return '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $this->pro_button_words() ) . '</button>';
		}

		/**
		 * 1 Who emails come from.
		 *
		 * @return array
		 */
		private function sender_step() {
			$order   = stripslashes( (string) get_option( 'ec_option_order_from_email', '' ) );
			$account = stripslashes( (string) get_option( 'ec_option_password_from_email', '' ) );
			$same    = self::address_of( $order ) === self::address_of( $account ) || '' === self::address_of( $account );
			$copies  = (string) get_option( 'ec_option_bcc_email_addresses', '' );
			$html    = '<div class="ecsu-form">';
			$html   .= '<label class="ecsu-field" data-ecsu-key="ec_option_order_from_email"><span>' . esc_html__( 'Order emails come from', 'wp-easycart' ) . '</span><input type="text" class="ecsu-in ecsu-wide" id="ecsu_mail_from" value="' . esc_attr( $this->sender_is_placeholder() ? '' : $order ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) . ' <orders@' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '>' ) . '"></label>';
			$html   .= '<label class="ecsu-check"><input type="checkbox" id="ecsu_mail_same"' . checked( $same, true, false ) . '> ' . esc_html__( 'Account emails ( new account, password reset ) come from the same address', 'wp-easycart' ) . '</label>';
			$html   .= '<label class="ecsu-field ecsu-mail-account" data-ecsu-key="ec_option_password_from_email"' . ( $same ? ' hidden' : '' ) . '><span>' . esc_html__( 'Account emails come from', 'wp-easycart' ) . '</span><input type="text" class="ecsu-in ecsu-wide" id="ecsu_mail_account" value="' . esc_attr( $same ? '' : $account ) . '"></label>';
			$html   .= '<label class="ecsu-field" data-ecsu-key="ec_option_bcc_email_addresses"><span>' . esc_html__( 'Copies of every order, refund and stock email go to', 'wp-easycart' ) . '</span><input type="text" class="ecsu-in ecsu-wide" id="ecsu_mail_copies" value="' . esc_attr( $copies ) . '" placeholder="orders@example.com, owner@example.com"></label>';
			$html   .= '<div class="ecsu-actions"><button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" data-ecsu-mail="sender">' . esc_html__( 'Save', 'wp-easycart' ) . '</button></div></div>';
			if ( '' === $this->sender() || $this->sender_is_placeholder() || $this->account_is_placeholder() ) {
				$state = 'todo';
			} elseif ( $this->sender_is_free_mail() ) {
				$state = 'warn';
			} else {
				$state = 'done';
			}
			return $this->step( 'sender', $state, __( 'Who emails come from', 'wp-easycart' ), __( 'The sender shoppers see on receipts, invoices and refunds. Use “Store Name <orders@yourdomain>” to show a name, at your store’s own domain.', 'wp-easycart' ), $html );
		}

		/**
		 * The pre-flight checks as rows, each with its fix ( and the DMARC record to add ); account emails still from the placeholder
		 * are a row of their own ( the doc: both senders ship with it ).
		 *
		 * @return array( html, number not ok )
		 */
		private function checks_html() {
			$rows = '';
			$bad  = 0;
			$list = $this->checks();
			if ( $this->account_is_placeholder() && ! $this->sender_is_placeholder() ) {
				$list[] = array(
					'key'       => 'account',
					'status'    => 'bad',
					/* translators: %s: email address */
					'title'     => sprintf( __( 'Account emails come from %s', 'wp-easycart' ), self::address_of( (string) get_option( 'ec_option_password_from_email', '' ) ) ),
					'detail'    => __( 'New account and password reset emails still come from the placeholder WP EasyCart starts with, an address you don’t own.', 'wp-easycart' ),
					'fix_label' => __( 'Change the sender', 'wp-easycart' ),
					'fix_url'   => '#ecsu_step_sender',
				);
			}
			foreach ( $list as $check ) {
				if ( empty( $check['key'] ) || 'skip' === $check['status'] ) {
					continue;
				}
				$ok = 'ok' === $check['status'];
				if ( ! $ok ) {
					++$bad;
				}
				$fix = '';
				if ( ! $ok && ! empty( $check['fix_label'] ) && ! empty( $check['fix_url'] ) ) {
					$external = 0 === strpos( (string) $check['fix_url'], 'http' ) && false === strpos( (string) $check['fix_url'], admin_url() );
					$fix      = '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( 'from' === $check['key'] ? '#ecsu_step_sender' : $check['fix_url'] ) . '"' . ( $external ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $check['fix_label'] ) . '</a>';
				}
				if ( 'dmarc' === $check['key'] && ! $ok && ! empty( $check['domain'] ) ) {
					$record = 'v=DMARC1; p=none;';
					/* translators: 1: DNS name, 2: record */
					$fix .= '<span class="ecsu-record">' . esc_html( sprintf( __( 'Add a TXT record named %1$s: %2$s', 'wp-easycart' ), '_dmarc.' . $check['domain'], $record ) ) . '</span>';
				}
				$rows .= '<li class="ecsu-policy is-' . esc_attr( $ok ? 'ok' : ( 'bad' === $check['status'] ? 'bad' : 'warn' ) ) . '" data-check="' . esc_attr( $check['key'] ) . '"><span class="ecsu-policy-dot" aria-hidden="true"></span><span class="ecsu-policy-text"><b>' . esc_html( $check['title'] ) . '</b>' . ( '' !== (string) $check['detail'] ? '<span>' . esc_html( wp_strip_all_tags( (string) $check['detail'] ) ) . '</span>' : '' ) . '</span>' . ( '' !== $fix ? '<span class="ecsu-actions">' . $fix . '</span>' : '' ) . '</li>';
			}
			return array( '<ul class="ecsu-policies ecsu-checks" id="ecsu_mail_checks">' . $rows . '</ul>', $bad );
		}

		/**
		 * 2 Will they arrive? ( ec_email::checks() ).
		 *
		 * @return array
		 */
		private function delivery_step() {
			if ( ! class_exists( 'ec_email' ) || ! method_exists( 'ec_email', 'checks' ) ) {
				return $this->step( 'delivery', 'optional', __( 'Will they arrive?', 'wp-easycart' ), __( 'Delivery checks need WP EasyCart’s email log.', 'wp-easycart' ) );
			}
			list( $html, $bad ) = $this->checks_html();
			$html              .= '<div class="ecsu-actions"><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-mail="checks">' . esc_html__( 'Check again', 'wp-easycart' ) . '</button></div>';
			$html              .= '<p class="ecsu-step-note">' . esc_html__( 'These checks never stop an email; they say what makes mail land in spam. A failed email is tried again on its own, and the email log shows every send.', 'wp-easycart' ) . '</p>';
			return $this->step( 'delivery', $bad ? 'warn' : 'done', __( 'Will they arrive?', 'wp-easycart' ), __( 'Gmail and Yahoo ask every sender for SPF or DKIM, and bulk senders for DMARC; Outlook asks the same.', 'wp-easycart' ), $html );
		}

		/**
		 * 3 Send yourself a test.
		 *
		 * @return array
		 */
		private function test_step() {
			$test = $this->last_test();
			$to   = $test && ! empty( $test['to'] ) ? (string) $test['to'] : ( class_exists( 'wp_easycart_admin_email_tests' ) ? wp_easycart_admin_email_tests::recipient() : (string) get_option( 'admin_email' ) );
			$html = '<div class="ecsu-actions"><input type="email" class="ecsu-in ecsu-mid" id="ecsu_mail_test_to" value="' . esc_attr( $to ) . '" aria-label="' . esc_attr__( 'Send the test to', 'wp-easycart' ) . '"> <button type="button" class="ecv2-btn ecv2-btn-sm' . ( $test ? '' : ' ecv2-btn-primary' ) . '" data-ecsu-mail="test">' . esc_html( $test ? __( 'Send another', 'wp-easycart' ) : __( 'Send a test receipt', 'wp-easycart' ) ) . '</button></div>';
			if ( $test ) {
				/* translators: 1: email address, 2: a date */
				$html .= '<p class="ecsu-step-note">' . esc_html( sprintf( __( 'Last sent to %1$s on %2$s. Check the inbox and the spam folder.', 'wp-easycart' ), (string) $test['to'], function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( (int) $test['at'], 'day_time' ) : gmdate( 'M j', (int) $test['at'] ) ) ) . '</p>';
			}
			$sample = class_exists( 'wp_easycart_documents' ) && wp_easycart_documents::preview_order_id() > 0;
			return $this->step( 'test', $test ? 'done' : 'todo', __( 'Send yourself a test', 'wp-easycart' ), $sample ? __( 'A receipt for your latest order, sent the way real ones are, to the address you choose.', 'wp-easycart' ) : __( 'A test email, sent the way receipts are. Once you have an order, the test is a real receipt.', 'wp-easycart' ), $html );
		}

		/**
		 * 4 Your logo and footer.
		 *
		 * @return array
		 */
		private function look_step() {
			$logo  = (string) get_option( 'ec_option_email_logo', '' );
			$align = (string) get_option( 'ec_option_email_logo_align', 'center' );
			$html  = '<div class="ecsu-qs">';
			$pick  = '<span class="ecsu-logo">' . ( '' !== $logo ? '<img src="' . esc_url( $logo ) . '" alt="">' : '' ) . '</span><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-mail="logo" data-ecsu-key="ec_option_email_logo">' . esc_html( '' !== $logo ? __( 'Change the logo', 'wp-easycart' ) : __( 'Choose a logo', 'wp-easycart' ) ) . '</button>';
			if ( '' !== $logo ) {
				$pick .= '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-mail="logo_clear">' . esc_html__( 'Remove', 'wp-easycart' ) . '</button>';
			}
			$html .= $this->q( __( 'Logo', 'wp-easycart' ), $pick, __( 'At the top of every email, and on documents.', 'wp-easycart' ) );
			$pills = '<div class="ecsu-pills" role="group" aria-label="' . esc_attr__( 'Logo position', 'wp-easycart' ) . '">';
			foreach ( array(
				'left'   => __( 'Left', 'wp-easycart' ),
				'center' => __( 'Center', 'wp-easycart' ),
				'right'  => __( 'Right', 'wp-easycart' ),
			) as $value => $words ) {
				$pills .= '<button type="button" class="ecsu-pill' . ( $value === $align ? ' is-on' : '' ) . '" data-ecsu-mail="set" data-key="ec_option_email_logo_align" data-value="' . esc_attr( $value ) . '" aria-pressed="' . ( $value === $align ? 'true' : 'false' ) . '">' . esc_html( $words ) . '</button>';
			}
			$html           .= $this->q( __( 'Logo position', 'wp-easycart' ), $pills . '</div>' );
			$html           .= '</div>';
			$tax             = class_exists( 'wp_easycart_business' ) ? wp_easycart_business::tax_label() : __( 'Tax ID', 'wp-easycart' );
			$html           .= '<div class="ecsu-form ecsu-biz">';
			$html           .= '<label class="ecsu-field"><span>' . esc_html__( 'Business name', 'wp-easycart' ) . '</span><input type="text" class="ecsu-in ecsu-wide" id="ecsu_biz_name" value="' . esc_attr( (string) get_option( 'ec_option_business_name', '' ) ) . '" placeholder="' . esc_attr( get_bloginfo( 'name' ) ) . '"></label>';
			$html           .= '<label class="ecsu-field"><span>' . esc_html__( 'Business address', 'wp-easycart' ) . '</span><textarea class="ecsu-in ecsu-wide" rows="3" id="ecsu_biz_address">' . esc_textarea( (string) get_option( 'ec_option_business_address', '' ) ) . '</textarea></label>';
			$html           .= '<label class="ecsu-field"><span>' . esc_html( $tax ) . '</span><input type="text" class="ecsu-in ecsu-mid" id="ecsu_biz_tax" value="' . esc_attr( (string) get_option( 'ec_option_business_tax_id', '' ) ) . '"></label>';
			$signature_field = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( 'email-setup', 'ec_option_email_signature_text' ) : false;
			if ( $signature_field && ! wp_easycart_admin_settings_registry::is_locked( $signature_field ) ) {
				$html .= '<label class="ecsu-field" data-ecsu-key="ec_option_email_signature_text"><span>' . esc_html__( 'Closing text', 'wp-easycart' ) . '</span><textarea class="ecsu-in ecsu-wide" rows="2" id="ecsu_mail_signature">' . esc_textarea( (string) get_option( 'ec_option_email_signature_text', '' ) ) . '</textarea></label>';
			}
			$html .= '<div class="ecsu-actions"><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecsu-mail="business">' . esc_html__( 'Save', 'wp-easycart' ) . '</button></div></div>';
			$note  = __( 'Business details print in the footer of receipts and shipped emails, and on invoices.', 'wp-easycart' );
			if ( 'AU' === ( class_exists( 'wp_easycart_carriers' ) ? strtoupper( (string) wp_easycart_carriers::store_country() ) : '' ) ) {
				$note .= ' ' . __( 'With an ABN, invoices are headed “Tax invoice”.', 'wp-easycart' );
			}
			if ( ! $signature_field || wp_easycart_admin_settings_registry::is_locked( $signature_field ) ) {
				$note .= ' ' . __( 'A closing text of your own on every email comes with Pro.', 'wp-easycart' );
			}
			$html .= '<p class="ecsu-step-note">' . esc_html( $note ) . '</p>';
			if ( ! $signature_field || wp_easycart_admin_settings_registry::is_locked( $signature_field ) ) {
				/* 6.0.7: the closing text's plan button, as Settings › Email drew it ( the trial first on Free stores ). */
				$lock  = $this->pro_lock();
				$html .= '<p class="ecsu-actions" data-ecsu-key="ec_option_email_signature_text">' . ( 'update' === $lock ? '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update WP EasyCart PRO', 'wp-easycart' ) . '</a>' : '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'default', '' ) : '' ) . '">' . esc_html( $this->pro_button_words() ) . '</button>' ) . '</p>';
			}
			$filled = '' !== $logo && class_exists( 'wp_easycart_business' ) && wp_easycart_business::filled();
			return $this->step( 'look', $filled ? 'done' : 'optional', __( 'Your logo and footer', 'wp-easycart' ), '', $html );
		}

		/**
		 * The emails the store sends, each with its switch ( where it has one ) and the email log types it is logged as.
		 *
		 * @return array key => array( label, when, types, control ( option | '' ), plan ( '' | pro ), url, copies )
		 */
		public function emails() {
			$subs = class_exists( 'wp_easycart_admin_setup_payments' ) && wp_easycart_admin_setup_payments::has_subscription_products();
			$rows = array(
				'receipt'  => array( __( 'Order receipt', 'wp-easycart' ), __( 'When an order is placed', 'wp-easycart' ), array( 'order_receipt', 'order' ), '', '', $this->settings_url( 'documents' ), true ),
				'shipped'  => array( __( 'Shipped', 'wp-easycart' ), __( 'When you mark an order shipped and choose to tell the customer', 'wp-easycart' ), array( 'order_shipped' ), '', '', $this->settings_url( 'documents' ), false ),
				'refund'   => array( __( 'Refund', 'wp-easycart' ), __( 'After a refund, also one made in Stripe’s dashboard', 'wp-easycart' ), array( 'order_refund' ), 'ec_option_auto_send_refund_email', 'pro', $this->settings_url( 'documents' ), true ), /* 6.0.8: a document of its own; its switch lent from Settings › Admin ( D7 ) */
				'account'  => array( __( 'Account emails', 'wp-easycart' ), __( 'New account, password reset', 'wp-easycart' ), array( 'account' ), '', '', '', false ),
				'signup'   => array( __( 'New account alert to you', 'wp-easycart' ), __( 'When a shopper creates an account', 'wp-easycart' ), array( 'store' ), 'ec_option_send_signup_email', '', '', true ),
				'lowstock' => array( __( 'Low stock alert to you', 'wp-easycart' ), __( 'When an item runs low', 'wp-easycart' ), array( 'store' ), 'ec_option_send_low_stock_emails', '', '', true ),
				'soldout'  => array( __( 'Sold out alert to you', 'wp-easycart' ), __( 'When an item sells out', 'wp-easycart' ), array( 'store' ), 'ec_option_send_out_of_stock_emails', '', '', true ),
				'pickup'   => array( __( 'Ready for pickup', 'wp-easycart' ), __( 'When an order is marked Ready for Pickup', 'wp-easycart' ), array( 'pickup_ready', 'pickup_accepted' ), 'ec_option_send_pickup_ready_email', '', $this->settings_url( 'documents' ), false ), /* 6.0.8 */
				'reviews'  => array( __( 'Review requests', 'wp-easycart' ), __( 'A few days after delivery', 'wp-easycart' ), array( 'review_request', 'review_reminder' ), '', 'pro', admin_url( 'admin.php?page=wp-easycart-products&subpage=reviews&tab=requests' ), false ),
				'carts'    => array( __( 'Cart reminders', 'wp-easycart' ), __( 'When a shopper leaves without buying', 'wp-easycart' ), array( 'abandoned_cart' ), '', 'pro', admin_url( 'admin.php?page=wp-easycart-rates&subpage=abandon-cart' ), false ),
			);
			if ( ! self::takes_pickups() ) {
				unset( $rows['pickup'] ); /* 6.0.8: only for a store whose customers collect orders */
			}
			if ( $subs ) {
				$rows['renewal'] = array( __( 'Renewal reminder', 'wp-easycart' ), __( 'Before a yearly subscription renews', 'wp-easycart' ), array( 'subscription_renewal_reminder' ), 'ec_option_subscription_renewal_reminder', '', '', false );
				$rows['trial']   = array( __( 'Trial reminder', 'wp-easycart' ), __( 'Before a free trial ends', 'wp-easycart' ), array( 'subscription_trial_reminder' ), 'ec_option_subscription_trial_reminder', '', '', false );
			}
			$out = array();
			foreach ( $rows as $key => $row ) {
				$out[ $key ] = array(
					'label'   => $row[0],
					'when'    => $row[1],
					'types'   => $row[2],
					'control' => $row[3],
					'plan'    => $row[4],
					'url'     => $row[5],
					'copies'  => $row[6],
				);
			}

			/**
			 * The emails listed on Store setup › Emails and documents.
			 *
			 * @since 6.0.7
			 * @param array $out key => array( label, when, types, control, plan, url, copies ).
			 */
			return (array) apply_filters( 'wp_easycart_setup_email_list', $out );
		}

		/**
		 * The last send of each email log type ( one query ).
		 *
		 * @return array type => datetime ( UTC, the log's own clock ).
		 */
		private function last_sends() {
			global $wpdb;
			if ( ! class_exists( 'ec_email' ) || ! method_exists( 'ec_email', 'tables_exist' ) || ! ec_email::tables_exist() ) {
				return array();
			}
			$out = array();
			foreach ( (array) $wpdb->get_results( "SELECT email_type, MAX(created_at) AS last_sent FROM ec_email_log WHERE status = 'sent' GROUP BY email_type" ) as $row ) {
				$out[ (string) $row->email_type ] = (string) $row->last_sent;
			}
			return $out;
		}

		/**
		 * 5 Which emails go out.
		 *
		 * @return array
		 */
		private function emails_step() {
			$sends = $this->last_sends();
			$pro   = '' === $this->pro_lock();
			$rows  = '';
			foreach ( $this->emails() as $key => $email ) {
				$last = '';
				foreach ( $email['types'] as $type ) {
					if ( isset( $sends[ $type ] ) && $sends[ $type ] > $last ) {
						$last = $sends[ $type ];
					}
				}
				$locked = ( 'pro' === $email['plan'] && ! $pro );
				/* 6.0.8: the refund email is Free ( Edit ); sending it after every refund is Pro ( refunding from the order screen is ). */
				$edit = ( 'refund' === $key && '' !== $email['url'] ) ? ' <a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $email['url'] ) . '">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a>' : '';
				if ( '' !== $email['control'] && ! $locked ) {
					$control = $this->switch_html( $email['control'], 'refund' === $key ? __( 'Email the customer after a refund', 'wp-easycart' ) : $email['label'] ) . $edit;
				} elseif ( 'refund' === $key ) {
					$control = '<span class="ecsu-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span> ' . $this->pro_button( 'default', '' ) . $edit;
				} elseif ( 'carts' === $key && $pro ) {
					$control = $this->cart_delay_html() . ' <a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $email['url'] ) . '">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a>';
				} elseif ( 'pro' === $email['plan'] && ! $pro ) {
					$control = '<span class="ecsu-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span> ' . $this->pro_button( 'carts' === $key ? 'abandoned_cart' : 'default', 'carts' === $key ? '' : 'marketing' );
				} elseif ( '' !== $email['url'] ) {
					$control = '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $email['url'] ) . '">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a>';
				} else {
					$control = '<span class="ecsu-mail-always">' . esc_html__( 'Always sent', 'wp-easycart' ) . '</span>';
				}
				/* translators: %s: a date */
				$sent  = '' !== $last ? sprintf( __( 'Last sent %s', 'wp-easycart' ), function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( strtotime( $last ), 'day' ) : $last ) : __( 'Not sent yet', 'wp-easycart' );
				$rows .= '<tr data-email="' . esc_attr( $key ) . '"' . ( '' !== $email['control'] ? ' data-ecsu-key="' . esc_attr( $email['control'] ) . '"' : '' ) . '><td><b>' . esc_html( $email['label'] ) . '</b><small>' . esc_html( $email['when'] ) . '</small></td><td class="ecsu-mail-sent">' . esc_html( $sent ) . ( $email['copies'] ? '<small>' . esc_html__( 'You get a copy', 'wp-easycart' ) . '</small>' : '' ) . '</td><td>' . $control . '</td></tr>';
			}
			$html  = '<div class="ecsu-scroll"><table class="ecsu-table ecsu-mail-list"><thead><tr><th>' . esc_html__( 'Email', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Last sent', 'wp-easycart' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'On or off', 'wp-easycart' ) . '</span></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
			$html .= '<p class="ecsu-step-note">' . esc_html__( '“You get a copy” goes to the addresses in step 1. Receipts and shipped emails follow their profiles under Settings › Documents.', 'wp-easycart' ) . '</p>';
			return $this->step( 'emails', 'done', __( 'Which emails go out', 'wp-easycart' ), '', $html );
		}

		/**
		 * The classic cart reminder's delay ( D3 of the Checkout plan: declared on Checkout, drawn on its email's row ).
		 *
		 * @return string
		 */
		private function cart_delay_html() {
			$days = max( 1, (int) get_option( 'ec_option_abandoned_cart_days', 3 ) );
			$opts = '';
			$list = array_unique( array( 1, 2, 3, 4, 5, 7, 10, 14, 21, 30, $days ) );
			sort( $list );
			foreach ( $list as $n ) {
				/* translators: %s: number of days */
				$opts .= '<option value="' . esc_attr( (string) $n ) . '"' . selected( $n, $days, false ) . '>' . esc_html( sprintf( _n( 'after %s day', 'after %s days', $n, 'wp-easycart' ), number_format_i18n( $n ) ) ) . '</option>';
			}
			return '<select class="ecsu-in ecsu-mail-days" id="ecsu_mail_cart_days" data-ecsu-mail="days" data-key="ec_option_abandoned_cart_days" data-ecsu-key="ec_option_abandoned_cart_days" aria-label="' . esc_attr__( 'Send the cart reminder', 'wp-easycart' ) . '">' . $opts . '</select>';
		}

		/**
		 * 6 Documents.
		 *
		 * @return array
		 */
		private function documents_step() {
			$docs     = $this->settings_url( 'documents' );
			$pro      = $this->documents_pro();
			$rows     = '<li class="ecsu-policy is-ok"><span class="ecsu-policy-dot" aria-hidden="true"></span><span class="ecsu-policy-text"><b>' . esc_html__( 'Packing slip', 'wp-easycart' ) . '</b><span>' . esc_html__( 'Print it from any order, with what you choose to show.', 'wp-easycart' ) . '</span></span><span class="ecsu-actions"><a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $docs ) . '">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a></span></li>';
			$pro_rows = array(
				'invoice' => array( __( 'Invoice PDF', 'wp-easycart' ), __( 'An invoice with your business details, attached to the receipt.', 'wp-easycart' ), 'ec_option_pdf_attach_customer', __( 'Attach to the receipt', 'wp-easycart' ) ),
				'numbers' => array( __( 'Invoice numbers and invoice emails', 'wp-easycart' ), __( 'Numbered invoices, sent with a Pay button for unpaid orders.', 'wp-easycart' ), '', '' ),
				'gift'    => array( __( 'Gift receipts and credit notes', 'wp-easycart' ), __( 'A gift slip without prices, and a credit note for every refund.', 'wp-easycart' ), '', '' ),
			);
			foreach ( $pro_rows as $key => $row ) {
				if ( $pro ) {
					$control = ( '' !== $row[2] ? $this->switch_html( $row[2], $row[3] ) . ' ' : '' ) . '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $docs ) . '">' . esc_html__( 'Edit', 'wp-easycart' ) . '</a>';
					$tone    = ( '' === $row[2] || get_option( $row[2] ) ) ? 'ok' : 'off';
				} else {
					$control = '<span class="ecsu-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span> ' . $this->pro_button( 'documents', 'invoice' );
					$tone    = 'off';
				}
				$rows .= '<li class="ecsu-policy is-' . esc_attr( $tone ) . '" data-doc="' . esc_attr( $key ) . '"><span class="ecsu-policy-dot" aria-hidden="true"></span><span class="ecsu-policy-text"><b>' . esc_html( $row[0] ) . '</b><span>' . esc_html( $row[1] ) . '</span></span><span class="ecsu-actions">' . $control . '</span></li>';
			}
			$pay   = (bool) get_option( 'ec_option_order_pay_links', 1 );
			$html  = '<ul class="ecsu-policies">' . $rows . '</ul>';
			$html .= '<div class="ecsu-qs">' . $this->q( __( 'Customers can pay unpaid orders from a link', 'wp-easycart' ), $this->switch_html( 'ec_option_order_pay_links', __( 'Pay links', 'wp-easycart' ) ), $pay ? __( 'A Pay button on invoices and on the order in My Account.', 'wp-easycart' ) : __( 'Off: unpaid orders are paid the way you arrange.', 'wp-easycart' ) ) . '</div>';
			return $this->step( 'documents', 'done', __( 'Documents', 'wp-easycart' ), __( 'Invoices and packing slips are built in.', 'wp-easycart' ), $html );
		}

		/* ---- What the customer sees ---- */

		/**
		 * The documents the preview can draw.
		 *
		 * @return array type => words.
		 */
		private function preview_types() {
			$types = array(
				'receipt'      => __( 'Receipt', 'wp-easycart' ),
				'shipping'     => __( 'Shipped', 'wp-easycart' ),
				'refund'       => __( 'Refund', 'wp-easycart' ), /* 6.0.8 */
				'packing_slip' => __( 'Packing slip', 'wp-easycart' ),
			);
			if ( $this->documents_pro() ) {
				$types['invoice'] = __( 'Invoice', 'wp-easycart' );
			}
			return $types;
		}

		/**
		 * One document drawn for the store's latest order.
		 *
		 * @param string $type receipt | shipping | packing_slip | invoice.
		 * @return string HTML ( a whole email or document ), '' without an order.
		 */
		public static function preview_html( $type ) {
			if ( ! class_exists( 'wp_easycart_admin_documents' ) || ! class_exists( 'wp_easycart_documents' ) || ! wp_easycart_documents::is_type( $type ) ) {
				return '';
			}
			$order_id = ( 'refund' === $type && class_exists( 'wp_easycart_refund_email' ) ) ? wp_easycart_refund_email::preview_order_id() : ( ( 'pickup_ready' === $type && class_exists( 'wp_easycart_pickup_ready' ) ) ? wp_easycart_pickup_ready::preview_order_id() : wp_easycart_documents::preview_order_id() ); /* 6.0.8: a refunded order when there is one */
			if ( $order_id <= 0 ) {
				return '';
			}
			/* The shipped email is drawn by the orders controller, which only some admin requests load. */
			if ( 'shipping' === $type && ! function_exists( 'wp_easycart_admin_orders' ) && file_exists( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_orders.php' ) ) {
				require_once EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_orders.php';
			}
			return (string) wp_easycart_admin_documents::render_preview( $type, $order_id, wp_easycart_documents::resolve( $type, '' ) );
		}

		/**
		 * The preview column ( Matt: the receipt was far too narrow in the sidebar ): a tile for each email and document, each opening its
		 * preview in a wide dialog drawn for the latest order.
		 */
		public function render_preview() {
			$types = $this->preview_types();
			echo '<div class="ecsu-preview-head"><h2>' . esc_html__( 'What your customer gets', 'wp-easycart' ) . '</h2></div>';
			$order_id = class_exists( 'wp_easycart_documents' ) ? (int) wp_easycart_documents::preview_order_id() : 0;
			if ( $order_id <= 0 ) {
				echo '<p class="ecsu-preview-empty">' . esc_html__( 'Your receipt shows here once you have an order.', 'wp-easycart' ) . '</p>';
				return;
			}
			$when = array(
				'receipt'      => __( 'Sent when an order is placed', 'wp-easycart' ),
				'shipping'     => __( 'Sent when you mark an order shipped', 'wp-easycart' ),
				'refund'       => __( 'Sent when you refund an order', 'wp-easycart' ),
				'packing_slip' => __( 'Printed from the order screen', 'wp-easycart' ),
				'invoice'      => __( 'A PDF for the order', 'wp-easycart' ),
			);
			echo '<ul class="ecsu-tpl-list">';
			foreach ( $types as $type => $words ) {
				/* translators: %s: email or document, e.g. Receipt */
				echo '<li><button type="button" class="ecsu-tpl" data-ecsu-mail-open="' . esc_attr( $type ) . '" aria-haspopup="dialog" aria-label="' . esc_attr( sprintf( __( 'Preview: %s', 'wp-easycart' ), $words ) ) . '">';
				echo '<span class="ecsu-tpl-art" aria-hidden="true">' . self::template_art( $type ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
				echo '<span class="ecsu-tpl-text"><b>' . esc_html( $words ) . '</b><span>' . esc_html( isset( $when[ $type ] ) ? $when[ $type ] : '' ) . '</span></span>';
				echo '<span class="ecsu-tpl-go" aria-hidden="true">' . esc_html__( 'Preview', 'wp-easycart' ) . '</span></button></li>';
			}
			echo '</ul>';
			/* translators: %s: order number */
			echo '<p class="ecsu-preview-note">' . esc_html( sprintf( __( 'Drawn for your latest order, #%s.', 'wp-easycart' ), number_format_i18n( $order_id ) ) ) . '</p>';
			?>
			<dialog class="ecsu-dialog ecsu-mail-dialog" id="ecsu_mail_dialog" aria-labelledby="ecsu_mail_dialog_title">
				<div class="ecsu-dialog-head">
					<h2 id="ecsu_mail_dialog_title"><?php esc_html_e( 'Preview', 'wp-easycart' ); ?></h2>
					<div class="ecsu-pills ecsu-mail-tabs" role="group" aria-label="<?php esc_attr_e( 'Which email or document', 'wp-easycart' ); ?>">
						<?php foreach ( $types as $type => $words ) : ?>
							<button type="button" class="ecsu-pill" data-ecsu-mail-pv="<?php echo esc_attr( $type ); ?>" aria-pressed="false"><?php echo esc_html( $words ); ?></button>
						<?php endforeach; ?>
					</div>
					<div class="ecsu-pills ecsu-mail-width" role="group" aria-label="<?php esc_attr_e( 'Screen width', 'wp-easycart' ); ?>">
						<button type="button" class="ecsu-pill is-on" data-ecsu-mail-width="wide" aria-pressed="true"><?php esc_html_e( 'Desktop', 'wp-easycart' ); ?></button>
						<button type="button" class="ecsu-pill" data-ecsu-mail-width="phone" aria-pressed="false"><?php esc_html_e( 'Phone', 'wp-easycart' ); ?></button>
					</div>
					<button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">&times;</button>
				</div>
				<div class="ecsu-mail-stage">
					<iframe class="ecsu-mail-frame" id="ecsu_mail_frame" title="<?php esc_attr_e( 'Email preview', 'wp-easycart' ); ?>" sandbox=""></iframe>
				</div>
				<div class="ecsu-dialog-foot">
					<?php /* translators: %s: order number */ ?>
					<span class="ecsu-preview-note"><?php echo esc_html( sprintf( __( 'Drawn for your latest order, #%s, with your current settings.', 'wp-easycart' ), number_format_i18n( $order_id ) ) ); ?></span>
					<a class="ecsu-link" href="<?php echo esc_url( $this->settings_url( 'documents' ) ); ?>"><?php esc_html_e( 'Choose what each one shows', 'wp-easycart' ); ?></a>
				</div>
			</dialog>
			<?php
		}

		/**
		 * A small drawing of an email or document for its tile.
		 *
		 * @param string $type receipt | shipping | packing_slip | invoice.
		 * @return string SVG.
		 */
		private static function template_art( $type ) {
			$lines = '<rect x="8" y="22" width="30" height="3" rx="1.5"/><rect x="8" y="29" width="22" height="3" rx="1.5"/>';
			switch ( $type ) {
				case 'shipping':
					$body = '<rect x="8" y="8" width="12" height="6" rx="1.5" class="is-accent"/>' . $lines . '<path d="M10 40h14v-6h6l4 4v2h-24z" class="is-line"/><circle cx="15" cy="42" r="2" class="is-accent"/><circle cx="29" cy="42" r="2" class="is-accent"/>';
					break;
				case 'packing_slip':
					$body = '<rect x="8" y="8" width="18" height="4" rx="1.5" class="is-accent"/><rect x="8" y="18" width="5" height="5" rx="1" class="is-line"/><rect x="16" y="19" width="22" height="3" rx="1.5"/><rect x="8" y="27" width="5" height="5" rx="1" class="is-line"/><rect x="16" y="28" width="18" height="3" rx="1.5"/><rect x="8" y="36" width="5" height="5" rx="1" class="is-line"/><rect x="16" y="37" width="20" height="3" rx="1.5"/>';
					break;
				case 'refund':
					$body = '<rect x="8" y="8" width="12" height="6" rx="1.5" class="is-accent"/>' . $lines . '<path d="M30 40a7 7 0 1 0-7-7" class="is-line"/><path d="M21 31l2 3 3-2" class="is-line"/>';
					break;
				case 'invoice':
					$body = '<rect x="8" y="8" width="14" height="5" rx="1.5" class="is-accent"/><rect x="26" y="8" width="12" height="3" rx="1.5"/>' . $lines . '<rect x="8" y="36" width="30" height="1.5"/><rect x="26" y="40" width="12" height="3" rx="1.5" class="is-accent"/>';
					break;
				default:
					$body = '<rect x="8" y="8" width="12" height="6" rx="1.5" class="is-accent"/>' . $lines . '<rect x="8" y="36" width="18" height="3" rx="1.5"/><rect x="30" y="36" width="8" height="3" rx="1.5" class="is-accent"/><rect x="8" y="42" width="30" height="1.5"/>';
			}
			return '<svg viewBox="0 0 46 52" width="46" height="52" focusable="false"><rect x="1" y="1" width="44" height="50" rx="4" class="is-page"/>' . $body . '</svg>';
		}

		/* ---- Fine-tune, All settings, assets ---- */

		/**
		 * D13: the words of each email, a drawer apiece ( Change the words ).
		 *
		 * @return array step()
		 */
		private function words_step() {
			$keys = self::word_keys();
			$pro  = '' === $this->pro_lock();
			$rows = '';
			foreach ( self::word_drawers() as $id => $drawer ) {
				if ( empty( $keys[ $id ] ) ) {
					continue;
				}
				$plan    = ( 'pro' === $drawer[3] && ! $pro ) ? ' <span class="ecsu-plan">' . esc_html( $this->plan_words( 'pro' ) ) . '</span>' : '';
				/* translators: %d: number of phrases */
				$count   = sprintf( _n( '%d phrase', '%d phrases', count( $keys[ $id ] ), 'wp-easycart' ), count( $keys[ $id ] ) );
				$rows   .= '<tr data-words="' . esc_attr( $id ) . '"><td><b>' . esc_html( $drawer[0] ) . $plan . '</b><small>' . esc_html( $drawer[1] ) . '</small></td><td class="ecsu-mail-sent">' . esc_html( $count ) . '</td><td><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecsu-open="ecst_group_words_' . esc_attr( $id ) . '">' . esc_html__( 'Change the words', 'wp-easycart' ) . '</button></td></tr>';
			}
			$html  = '<div class="ecsu-scroll"><table class="ecsu-table ecsu-mail-list"><thead><tr><th>' . esc_html__( 'Where', 'wp-easycart' ) . '</th><th>' . esc_html__( 'Words', 'wp-easycart' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Change', 'wp-easycart' ) . '</span></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
			$html .= '<p class="ecsu-step-note">' . esc_html__( 'In the store’s language. The same words are in Settings › Language, with every other storefront phrase.', 'wp-easycart' ) . ' <a class="ecsu-link" href="' . esc_url( $this->settings_url( 'language-editor' ) ) . '">' . esc_html__( 'Open Language', 'wp-easycart' ) . '</a></p>';
			return $this->step( 'words', 'optional', __( 'The words each email uses', 'wp-easycart' ), '', $html );
		}

		/**
		 * Under the page, a box per Email section ( every row; the ones the steps draw left out ) and a drawer of phrases per email.
		 */
		public function fine_tune() {
			$subs   = class_exists( 'wp_easycart_admin_setup_payments' ) && wp_easycart_admin_setup_payments::has_subscription_products();
			$drawn  = array( 'ec_option_order_from_email', 'ec_option_password_from_email', 'ec_option_bcc_email_addresses', 'ec_option_email_logo', 'ec_option_email_logo_align', 'ec_option_email_signature_text', 'ec_option_send_signup_email' );
			$groups = array(
				array(
					'id'       => 'mail_log',
					'title'    => __( 'Delivery and the email log', 'wp-easycart' ),
					'text'     => __( 'Every email sent, held or retried, with the reason when one failed.', 'wp-easycart' ),
					'sections' => array( 'deliverability' ),
				),
				array(
					'id'       => 'mail_look',
					'title'    => __( 'How emails look', 'wp-easycart' ),
					'text'     => __( 'How mail leaves, the logo’s size, your address and the footer image.', 'wp-easycart' ),
					'sections' => array( 'sender' ),
					'skip'     => $drawn,
				),
				array(
					'id'       => 'mail_orders',
					'title'    => __( 'Order emails', 'wp-easycart' ),
					'text'     => __( 'SMTP for order emails, and what the receipt shows.', 'wp-easycart' ),
					'sections' => array( 'order-emails' ),
					'skip'     => $drawn,
				),
				array(
					'id'       => 'mail_accounts',
					'title'    => __( 'Account emails', 'wp-easycart' ),
					'text'     => __( 'SMTP for account emails, and a test send.', 'wp-easycart' ),
					'sections' => array( 'account-emails' ),
					'skip'     => $drawn,
				),
				array(
					'id'       => 'mail_reminders',
					'title'    => __( 'Subscription reminders', 'wp-easycart' ),
					'text'     => __( 'How many days ahead renewal and trial reminders go out, and a test send.', 'wp-easycart' ),
					'sections' => array( 'subscription-reminders' ),
					'skip'     => $subs ? array( 'ec_option_subscription_renewal_reminder', 'ec_option_subscription_trial_reminder' ) : array(),
				),
				array(
					'id'       => 'mail_subscriptions',
					'title'    => __( 'Subscription emails', 'wp-easycart' ),
					'text'     => __( 'Test sends of each subscription email.', 'wp-easycart' ),
					'state'    => '' === $this->pro_lock() ? '' : $this->plan_words( 'pro' ),
					'tone'     => '' === $this->pro_lock() ? 'off' : 'plan',
					'sections' => array( 'subscription-emails' ),
				),
			);
			foreach ( self::word_keys() as $id => $keys ) {
				if ( ! $keys ) {
					continue;
				}
				$drawer   = self::word_drawers()[ $id ];
				$groups[] = array(
					'id'     => 'words_' . $id,
					'title'  => $drawer[0],
					'text'   => $drawer[1],
					'keys'   => $keys,
					'drawer' => true,
				);
			}
			return array(
				'page'         => 'email-setup',
				'keys'         => array(),
				'empty'        => '',
				'groups'       => $groups,
				'groups_title' => __( 'Every setting', 'wp-easycart' ),
				'groups_text'  => __( 'Each part of Email, all of it shown.', 'wp-easycart' ),
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Email, as one list', 'wp-easycart' ),
					'url'   => add_query_arg( 'view', 'all', $this->settings_url( 'email-setup' ) ),
					'desc'  => __( 'Every Email setting in its section, as before.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Documents', 'wp-easycart' ),
					'url'   => $this->settings_url( 'documents' ),
					'desc'  => __( 'Receipts, packing slips, invoices and what each shows.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Notes for buyers', 'wp-easycart' ),
					'url'   => $this->settings_url( 'documents', 'ec_option_store_note_confirmation' ),
					'desc'  => __( 'One note for every order, on the confirmation page, the receipt and My Account.', 'wp-easycart' ),
				),
			);
		}

		public function history_pages() {
			return array( 'email-setup', 'initial-setup', 'documents', 'checkout' );
		}

		public function enqueue() {
			if ( function_exists( 'wp_enqueue_media' ) ) {
				wp_enqueue_media();
			}
			wp_enqueue_script( 'wp_easycart_admin_setup_emails_v2_js', plugins_url( '/admin/js/setup-emails-v2.js', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' ), array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_emails_v2_js',
				'ecsu_mail_vars',
				array(
					'i18n' => array(
						'saved'      => __( 'Saved.', 'wp-easycart' ),
						'logo_title' => __( 'Choose your logo', 'wp-easycart' ),
						'logo_use'   => __( 'Use this logo', 'wp-easycart' ),
						'sending'    => __( 'Sending…', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Writes ---- */

		/**
		 * The options this page writes, and the settings page that declares each ( '' = written as an option ).
		 *
		 * @return array key => page.
		 */
		/**
		 * Do the store's customers collect orders ( pickup locations, restaurant or preorder items, or an order Ready for Pickup )?
		 *
		 * @since 6.0.8
		 * @return bool
		 */
		public static function takes_pickups() {
			if ( class_exists( 'wp_easycart_admin_order_table' ) && method_exists( 'wp_easycart_admin_order_table', 'store_takes_pickups' ) ) {
				return wp_easycart_admin_order_table::store_takes_pickups();
			}
			global $wpdb;
			return (bool) get_option( 'ec_option_pickup_enable_locations' ) || (bool) $wpdb->get_var( 'SELECT product_id FROM ec_product WHERE is_restaurant_type = 1 OR is_preorder_type = 1 LIMIT 1' );
		}

		public static function keys() {
			return array(
				'ec_option_order_from_email'              => 'email-setup',
				'ec_option_password_from_email'           => 'email-setup',
				'ec_option_bcc_email_addresses'           => 'email-setup',
				'ec_option_email_logo'                    => 'email-setup',
				'ec_option_email_logo_align'              => 'email-setup',
				'ec_option_email_signature_text'          => 'email-setup',
				'ec_option_send_signup_email'             => 'email-setup',
				'ec_option_subscription_renewal_reminder' => 'email-setup',
				'ec_option_subscription_trial_reminder'   => 'email-setup',
				'ec_option_send_low_stock_emails'         => 'checkout',
				'ec_option_send_out_of_stock_emails'      => 'checkout',
				'ec_option_abandoned_cart_days'           => 'checkout',
				'ec_option_business_name'                 => 'initial-setup',
				'ec_option_business_address'              => 'initial-setup',
				'ec_option_business_tax_id'               => 'initial-setup',
				'ec_option_order_pay_links'               => 'documents',
				'ec_option_pdf_attach_customer'           => '',
				'ec_option_auto_send_refund_email'        => 'admin', /* 6.0.8 ( D7 ): the Refund row's switch */
				'ec_option_send_pickup_ready_email'       => 'documents', /* 6.0.8: the Ready for pickup row's switch */
			);
		}

		/**
		 * Write one setting ( keys() ), noted for Recent changes.
		 *
		 * @param string $key   Option.
		 * @param mixed  $value Value.
		 * @return true|WP_Error
		 */
		public static function set( $key, $value ) {
			$keys = self::keys();
			if ( ! array_key_exists( $key, $keys ) ) {
				return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
			}
			if ( '' !== $keys[ $key ] ) {
				return self::write_setting( $keys[ $key ], $key, $value );
			}
			/* The invoice PDF's attachment to the receipt: a Pro document's cell of Settings › Documents' attachments grid. */
			if ( 'ec_option_pdf_attach_customer' === $key && '' !== ( new self() )->pro_lock( '6.0.2' ) ) {
				return new WP_Error( 'wp_easycart_setup_locked', __( 'Your plan doesn’t include that yet.', 'wp-easycart' ) );
			}
			$before = get_option( $key, '' );
			update_option( $key, $value );
			wp_easycart_settings_history::note(
				array(
					'page'     => 'documents',
					'key'      => $key,
					'label'    => __( 'Attach the invoice PDF to the receipt', 'wp-easycart' ),
					'old'      => $before,
					'new'      => $value,
					'old_text' => $before ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
					'new_text' => $value ? __( 'On', 'wp-easycart' ) : __( 'Off', 'wp-easycart' ),
				)
			);
			return true;
		}

		/**
		 * Send a test receipt: the latest order's receipt, drawn as Settings › Documents draws it, sent as a test ( the email log
		 * marks it and leaves it out of the delivery figures ); a plain test email while the store has no order.
		 *
		 * @param string $to Address.
		 * @return string|WP_Error What happened.
		 */
		public static function send_test( $to ) {
			if ( ! is_email( $to ) ) {
				return new WP_Error( 'wp_easycart_setup_email', __( 'Enter the address to send the test to.', 'wp-easycart' ) );
			}
			if ( ! class_exists( 'ec_email' ) || ! method_exists( 'ec_email', 'send' ) ) {
				return new WP_Error( 'wp_easycart_setup_email', __( 'WP EasyCart’s mailer isn’t loaded, so the test couldn’t be sent.', 'wp-easycart' ) );
			}
			$html = self::preview_html( 'receipt' );
			/* translators: %s: site name */
			$subject = sprintf( __( '[Test] Your receipt from %s', 'wp-easycart' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
			if ( '' === $html ) {
				$text = __( 'This is a test from WP EasyCart. If you can read it, your store’s emails reach this inbox. Once you have an order, the test is a real receipt.', 'wp-easycart' );
				$html = class_exists( 'wp_easycart_email_design' ) ? wp_easycart_email_design::wrap(
					wp_easycart_email_design::get_paragraph( esc_html( $text ), array( 'margin' => '0' ) ),
					array(
						'title'   => $subject,
						'heading' => __( 'Test email', 'wp-easycart' ),
						'eyebrow' => __( 'Test email', 'wp-easycart' ),
					)
				) : '<p>' . esc_html( $text ) . '</p>';
			}
			global $wpdb;
			$logged = ec_email::tables_exist();
			$before = $logged ? (int) $wpdb->get_var( 'SELECT MAX( log_id ) FROM ec_email_log' ) : 0;
			$ok     = ec_email::send(
				$to,
				$subject,
				$html,
				array(
					'type'    => ec_email::TEST_TYPE,
					'channel' => 'order',
				)
			);
			/* 6.0.7: send() answers true for an email it queued to try again, so the test's own log row says whether it went ( one that did not is not tried again ). */
			$row = $logged ? $wpdb->get_row( $wpdb->prepare( 'SELECT status, error_text, queue_id FROM ec_email_log WHERE log_id > %d AND email_type = %s ORDER BY log_id DESC LIMIT 1', $before, ec_email::TEST_TYPE ) ) : null;
			if ( $row && 'sent' !== $row->status ) {
				if ( (int) $row->queue_id ) {
					ec_email::cancel( (int) $row->queue_id );
				}
				$ok = false;
			}
			if ( ! $ok ) {
				$said = $row ? trim( wp_strip_all_tags( (string) $row->error_text ) ) : '';
				if ( '' !== $said ) {
					/* translators: 1: email address, 2: the mail server's error */
					return new WP_Error( 'wp_easycart_setup_email', sprintf( __( 'The test to %1$s could not be sent. The mail server said: %2$s', 'wp-easycart' ), $to, $said ) );
				}
				/* translators: %s: email address */
				return new WP_Error( 'wp_easycart_setup_email', sprintf( __( 'The test to %s could not be sent. The email log under Settings › Email shows what the mail server said.', 'wp-easycart' ), $to ) );
			}
			update_option(
				self::TEST_OPTION,
				array(
					'at' => time(),
					'to' => $to,
				),
				false
			);
			/* translators: %s: email address */
			return sprintf( __( 'Test receipt sent to %s. Check the inbox and the spam folder.', 'wp-easycart' ), $to );
		}

		/** Register the AJAX handler. */
		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_emails', array( __CLASS__, 'ajax' ) );
		}

		/** AJAX ecv2_setup_emails. */
		public static function ajax() {
			ecv2_setup_guard();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$key     = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
			$value   = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			$message = __( 'Saved.', 'wp-easycart' );
			$extra   = array();
			$done    = true;
			switch ( $do ) {
				case 'set':
				case 'switch':
					if ( 'ec_option_abandoned_cart_days' === $key ) {
						$value = (string) max( 1, min( 30, absint( $value ) ) );
					} elseif ( 'ec_option_email_logo_align' === $key ) {
						$value = in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : 'center';
					} elseif ( in_array( $key, array( 'ec_option_order_from_email', 'ec_option_password_from_email', 'ec_option_bcc_email_addresses', 'ec_option_email_logo', 'ec_option_email_signature_text', 'ec_option_business_name', 'ec_option_business_address', 'ec_option_business_tax_id' ), true ) ) {
						$done = new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
						break;
					} else {
						$value = '1' === $value ? '1' : '0';
					}
					$done = self::set( $key, $value );
					break;
				case 'sender':
					$from    = isset( $_POST['from'] ) ? self::clean_from( wp_unslash( $_POST['from'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_from() sanitizes each part ( sanitize_text_field() would take <address> for a tag ).
					$account = isset( $_POST['account'] ) ? self::clean_from( wp_unslash( $_POST['account'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above.
					$copies  = isset( $_POST['copies'] ) ? sanitize_text_field( wp_unslash( $_POST['copies'] ) ) : '';
					$same    = ! empty( $_POST['same'] );
					if ( '' === self::address_of( $from ) ) {
						$done = new WP_Error( 'wp_easycart_setup_email', __( 'Enter the address your emails come from, such as Store Name <orders@yourdomain.com>.', 'wp-easycart' ) );
						break;
					}
					if ( ! $same && '' === self::address_of( $account ) ) {
						$done = new WP_Error( 'wp_easycart_setup_email', __( 'Enter the address account emails come from, or tick “the same address”.', 'wp-easycart' ) );
						break;
					}
					foreach ( array_filter( array_map( 'trim', explode( ',', $copies ) ) ) as $copy ) {
						if ( ! is_email( $copy ) ) {
							/* translators: %s: what was typed */
							$done = new WP_Error( 'wp_easycart_setup_email', sprintf( __( '%s isn’t an email address.', 'wp-easycart' ), $copy ) );
							break 2;
						}
					}
					$done = self::set( 'ec_option_order_from_email', $from );
					if ( true === $done ) {
						$done = self::set( 'ec_option_password_from_email', $same ? $from : $account );
					}
					if ( true === $done ) {
						$done = self::set( 'ec_option_bcc_email_addresses', implode( ', ', array_filter( array_map( 'trim', explode( ',', $copies ) ) ) ) );
					}
					break;
				case 'business':
					$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
					$address = isset( $_POST['address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['address'] ) ) : '';
					$tax     = isset( $_POST['tax'] ) ? sanitize_text_field( wp_unslash( $_POST['tax'] ) ) : '';
					$done    = self::set( 'ec_option_business_name', $name );
					if ( true === $done ) {
						$done = self::set( 'ec_option_business_address', $address );
					}
					if ( true === $done ) {
						$done = self::set( 'ec_option_business_tax_id', $tax );
					}
					if ( true === $done && isset( $_POST['signature'] ) ) {
						$done = self::set( 'ec_option_email_signature_text', sanitize_textarea_field( wp_unslash( $_POST['signature'] ) ) );
					}
					break;
				case 'logo':
					$id   = isset( $_POST['value'] ) ? absint( $_POST['value'] ) : 0;
					$url  = $id > 0 && wp_attachment_is_image( $id ) ? (string) wp_get_attachment_url( $id ) : '';
					$done = '' !== $url || 'logo_clear' === $key ? self::set( 'ec_option_email_logo', $url ) : new WP_Error( 'wp_easycart_setup_logo', __( 'Choose an image.', 'wp-easycart' ) );
					break;
				case 'test':
					$sent = self::send_test( sanitize_email( $value ) );
					if ( is_wp_error( $sent ) ) {
						$done = $sent;
						break;
					}
					$message = $sent;
					break;
				case 'checks':
					if ( class_exists( 'ec_email' ) && method_exists( 'ec_email', 'checks' ) ) {
						ec_email::checks( true );
					}
					$message = __( 'Checked again.', 'wp-easycart' );
					break;
				case 'preview':
					$html = self::preview_html( $key );
					if ( '' === $html ) {
						$done = new WP_Error( 'wp_easycart_setup_preview', __( 'That preview needs an order.', 'wp-easycart' ) );
						break;
					}
					wp_send_json_success( array( 'html' => $html ) );
					break;
				default:
					$done = new WP_Error( 'wp_easycart_setup_do', __( 'Unknown request.', 'wp-easycart' ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			wp_easycart_settings_history::commit( 'setup-emails' );
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			wp_send_json_success( array_merge( array( 'message' => $message ), $extra ) );
		}
	}

	wp_easycart_admin_setup_emails::init();

endif;
