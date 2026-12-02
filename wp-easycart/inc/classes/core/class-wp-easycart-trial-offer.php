<?php
/**
 * A Pro trial's first-year offer ( 6.0.9, the trial offer plan, D1–D11 as recommended ).
 *
 * When Pro turns on in WordPress, the store asks WP EasyCart Connect for its offer ( trial_signup/api.php?action=offer: the site, the
 * saved key and its email ). Connect decides everything: the key must be a running trial of this site, no paid key for the site or the
 * email, one offer per email and per store, and the code is made on wpeasycart.com with its end time ( 72 hours from Connect's own
 * clock, never this site's ). This class only keeps Connect's answer and shows it while it runs:
 *
 *   needed()   a Pro trial that has not ended, with a saved key ( filter wp_easycart_trial_offer_enabled ).
 *   offer()    the kept offer while its end is still ahead ( code, email, ends_at, percent, plans, help_url ), else null.
 *   refresh()  asks Connect and keeps the answer in OPTION for this site and key: an offer until its end, a no until Connect's retry
 *              ( 0 = never again for this key ), no answer RETRY. The 6.0.8 trial strip shows meanwhile.
 *   bar_html() / card_html() / strip_html()   what WordPress shows: the bar on EasyCart screens ( each person can close it ), the
 *              Registration page's card, the sidebar strip's line; also the ended-trial window's card while the code still runs.
 *
 * Every price and the percentage come from Connect's answer: the plugin names no prices ( copies live for years ).
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_trial_offer' ) ) :

	/**
	 * Connect's answer to "what is this trial's offer?", and where WordPress shows it.
	 */
	class wp_easycart_trial_offer {

		/** The kept answer: stamp ( site + key ), offer, code, email, ends_at, skew, percent, plans, help_url, reason, checked, until. */
		const OPTION = 'wp_easycart_trial_offer';

		/** WP-Cron single event that asks Connect. */
		const CRON = 'wp_easycart_trial_offer_check';

		/** Connect's trial sign-up service ( filter wp_easycart_trial_signup_url, as the trial itself and trial again ). */
		const ENDPOINT = 'https://connect.wpeasycart.com/trial_signup/';

		/** No answer: asked again after an hour ( the offer's clock has not started; Connect starts it ). */
		const RETRY = HOUR_IN_SECONDS;

		/** A no that Connect gives no retry for is kept this long ( never again for this key, in effect ). */
		const NEVER = YEAR_IN_SECONDS;

		/** User meta: the code whose bar this person closed. */
		const HIDDEN_META = 'wp_easycart_trial_offer_hidden';

		/** AJAX nonce. */
		const NONCE = 'wp-easycart-trial-offer';

		/** Hosts the answer's links may go to. */
		const LINK_HOSTS = array( 'wpeasycart.com', 'www.wpeasycart.com' );

		/** Hooks. */
		public static function init() {
			add_action( self::CRON, array( __CLASS__, 'refresh' ) );
			add_action( 'add_option_wp_easycart_license_info', array( __CLASS__, 'forget' ) );
			add_action( 'update_option_wp_easycart_license_info', array( __CLASS__, 'key_changed' ), 10, 2 );
			add_action( 'delete_option_wp_easycart_license_info', array( __CLASS__, 'forget' ) );
			add_filter( 'wp_easycart_admin_deferred_checks', array( __CLASS__, 'deferred_check' ) );
			add_action( 'wp_easycart_admin_messages', array( __CLASS__, 'print_bar' ), 1 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'wp_ajax_wp_easycart_trial_offer_hide', array( __CLASS__, 'ajax_hide' ) );
		}

		/** This site, as the trial, the license and trial again send it ( no scheme, no "www." ). */
		public static function site() {
			return str_replace( array( 'http://', 'https://', 'www.' ), '', site_url() );
		}

		/** The saved license key, or ''. */
		public static function key() {
			$info = get_option( 'wp_easycart_license_info' );
			return ( is_array( $info ) && ! empty( $info['transaction_key'] ) && is_scalar( $info['transaction_key'] ) ) ? trim( (string) $info['transaction_key'] ) : '';
		}

		/** The email the key was activated with, or ''. */
		public static function license_email() {
			$info = get_option( 'wp_easycart_license_info' );
			$mail = ( is_array( $info ) && ! empty( $info['customer_email'] ) && is_scalar( $info['customer_email'] ) ) ? sanitize_email( (string) $info['customer_email'] ) : '';
			return is_email( $mail ) ? $mail : '';
		}

		/** What an answer is kept for: this site and this key. */
		private static function stamp() {
			return md5( strtolower( self::site() ) . '|' . self::key() );
		}

		/**
		 * A Pro trial that is still running, with a saved key: the only stores that have an offer.
		 *
		 * @return bool
		 */
		public static function needed() {
			$needed = false;
			if ( '' !== self::key() && class_exists( 'wp_easycart_admin_edition' ) && 'trial' === wp_easycart_admin_edition::tier() ) {
				$view   = wp_easycart_admin_edition::license_view();
				$needed = is_array( $view ) && empty( $view['lapsed'] );
			}
			/**
			 * Whether this store asks for, and shows, a Pro trial's first-year offer.
			 *
			 * @since 6.0.9
			 * @param bool $needed A running Pro trial with a saved key.
			 */
			return (bool) apply_filters( 'wp_easycart_trial_offer_enabled', $needed );
		}

		/**
		 * The answer kept for this site and key, or null.
		 *
		 * @return array|null
		 */
		public static function kept() {
			$kept = get_option( self::OPTION );
			if ( ! is_array( $kept ) || ! isset( $kept['stamp'], $kept['until'] ) || self::stamp() !== $kept['stamp'] ) {
				return null;
			}
			return $kept;
		}

		/** A kept answer that is not due to be asked again. */
		public static function fresh() {
			$kept = self::kept();
			return null !== $kept && time() < (int) $kept['until'];
		}

		/**
		 * Seconds left on a kept offer, by Connect's clock ( the answer's now and this site's clock then ), or 0.
		 *
		 * @param array|null $kept Kept answer.
		 * @return int
		 */
		public static function seconds_left( $kept = null ) {
			$kept = ( null === $kept ) ? self::kept() : $kept;
			if ( ! is_array( $kept ) || empty( $kept['offer'] ) || empty( $kept['ends_at'] ) ) {
				return 0;
			}
			return max( 0, (int) $kept['ends_at'] - ( time() + (int) ( isset( $kept['skew'] ) ? $kept['skew'] : 0 ) ) );
		}

		/**
		 * The offer while it runs, else null. Schedules a check when the kept answer is stale.
		 *
		 * @return array|null code, email, ends_at, skew, percent, plans, help_url.
		 */
		public static function offer() {
			if ( ! self::needed() ) {
				return null;
			}
			if ( ! self::fresh() ) {
				self::schedule();
			}
			$kept = self::kept();
			return ( null !== $kept && self::seconds_left( $kept ) > 0 ) ? $kept : null;
		}

		/** Ask Connect soon ( WP-Cron ), once. */
		public static function schedule() {
			if ( ! function_exists( 'wp_next_scheduled' ) || wp_next_scheduled( self::CRON ) ) {
				return;
			}
			wp_schedule_single_event( time() + 30, self::CRON );
		}

		/**
		 * Connect's trial sign-up address with a trailing slash, or '' ( switched off ).
		 *
		 * @return string
		 */
		private static function endpoint() {
			$endpoint = apply_filters( 'wp_easycart_trial_signup_url', self::ENDPOINT );
			return ( is_string( $endpoint ) && 0 === strpos( $endpoint, 'https://' ) ) ? trailingslashit( $endpoint ) : '';
		}

		/**
		 * Connect's answer, checked: an offer with every part it needs, a no with its reason and retry, or null.
		 *
		 * @param mixed $body Decoded JSON.
		 * @return array|null
		 */
		public static function read_answer( $body ) {
			if ( ! is_array( $body ) || ! isset( $body['api'], $body['offer'] ) || 1 !== (int) $body['api'] || ! is_bool( $body['offer'] ) ) {
				return null;
			}
			if ( ! $body['offer'] ) {
				return array(
					'offer'  => false,
					'reason' => isset( $body['reason'] ) ? sanitize_key( (string) $body['reason'] ) : '',
					'retry'  => isset( $body['retry'] ) ? max( 0, (int) $body['retry'] ) : 0,
				);
			}
			$code = isset( $body['code'] ) ? strtoupper( (string) $body['code'] ) : '';
			$now  = isset( $body['now'] ) ? (int) $body['now'] : 0;
			$ends = isset( $body['ends_at'] ) ? (int) $body['ends_at'] : 0;
			if ( ! preg_match( '/^[A-Z0-9][A-Z0-9_\-]{3,39}$/', $code ) || $now <= 0 || $ends <= $now ) {
				return null;
			}
			$plans = array();
			foreach ( ( isset( $body['plans'] ) && is_array( $body['plans'] ) ) ? $body['plans'] : array() as $plan ) {
				if ( ! is_array( $plan ) || empty( $plan['url'] ) || ! self::link_ok( (string) $plan['url'] ) ) {
					continue;
				}
				$plans[] = array(
					'plan'    => isset( $plan['plan'] ) ? sanitize_key( (string) $plan['plan'] ) : '',
					'name'    => isset( $plan['name'] ) ? self::short( $plan['name'], 30 ) : '',
					'price'   => isset( $plan['price'] ) ? self::short( $plan['price'], 20 ) : '',
					'regular' => isset( $plan['regular'] ) ? self::short( $plan['regular'], 20 ) : '',
					'period'  => isset( $plan['period'] ) ? sanitize_key( (string) $plan['period'] ) : 'year',
					'url'     => esc_url_raw( (string) $plan['url'] ),
				);
				if ( count( $plans ) >= 3 ) {
					break;
				}
			}
			if ( ! $plans ) {
				return null;
			}
			$email = isset( $body['email'] ) ? sanitize_email( (string) $body['email'] ) : '';
			$help  = ( isset( $body['help_url'] ) && self::link_ok( (string) $body['help_url'] ) ) ? esc_url_raw( (string) $body['help_url'] ) : '';
			return array(
				'offer'    => true,
				'code'     => $code,
				'email'    => is_email( $email ) ? $email : '',
				'now'      => $now,
				'ends_at'  => $ends,
				'percent'  => isset( $body['percent'] ) ? max( 1, min( 100, (int) $body['percent'] ) ) : 0,
				'plans'    => $plans,
				'help_url' => $help,
			);
		}

		/**
		 * Text from the answer, plain and short.
		 *
		 * @param mixed $value Value.
		 * @param int   $max   Longest.
		 * @return string
		 */
		private static function short( $value, $max ) {
			return is_scalar( $value ) ? substr( sanitize_text_field( (string) $value ), 0, (int) $max ) : '';
		}

		/**
		 * A link from the answer goes to wpeasycart.com over https.
		 *
		 * @param string $url Link.
		 * @return bool
		 */
		private static function link_ok( $url ) {
			$parts = wp_parse_url( $url );
			return is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) && 'https' === strtolower( $parts['scheme'] ) && in_array( strtolower( $parts['host'] ), self::LINK_HOSTS, true );
		}

		/**
		 * Ask Connect and keep the answer ( WP-Cron, and the deferred check ).
		 *
		 * @return array|null The kept answer.
		 */
		public static function refresh() {
			if ( ! self::needed() ) {
				return null;
			}
			$endpoint = self::endpoint();
			$answer   = null;
			if ( '' !== $endpoint ) {
				$response = wp_remote_post(
					$endpoint . 'api.php?action=offer',
					array(
						'timeout' => 8,
						'body'    => array(
							'site'  => self::site(),
							'key'   => self::key(),
							'email' => self::license_email(),
							'free'  => defined( 'EC_CURRENT_VERSION' ) ? str_replace( '_', '.', EC_CURRENT_VERSION ) : '',
							'pro'   => defined( 'WP_EASYCART_ADMIN_PRO_VERSION' ) ? WP_EASYCART_ADMIN_PRO_VERSION : '',
						),
					)
				);
				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$answer = self::read_answer( json_decode( (string) wp_remote_retrieve_body( $response ), true ) );
				}
			}
			$kept = self::keep( $answer, time() );
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON ); // Asked now: the check WP-Cron was to run is not needed.
			}
			return $kept;
		}

		/**
		 * Keep an answer ( read_answer()'s, or null for none ) as of $now.
		 *
		 * @param array|null $answer Answer.
		 * @param int        $now    This site's time.
		 * @return array The kept answer.
		 */
		public static function keep( $answer, $now ) {
			$kept = self::kept();
			if ( null === $answer ) {
				/* No answer ( unreachable, refused, not Connect's ): what was kept stays, asked again later; an offer kept runs to its end. */
				if ( null !== $kept ) {
					$left          = self::seconds_left( $kept );
					$kept['until'] = ( ! empty( $kept['offer'] ) && $left > 0 ) ? $now + $left : $now + self::RETRY;
				} else {
					$kept = array(
						'stamp'   => self::stamp(),
						'offer'   => false,
						'reason'  => 'unreachable',
						'checked' => 0,
						'until'   => $now + self::RETRY,
					);
				}
			} elseif ( $answer['offer'] ) {
				$skew = (int) $answer['now'] - (int) $now;
				$kept = array_merge(
					$answer,
					array(
						'stamp'   => self::stamp(),
						'skew'    => $skew,
						'checked' => $now,
						'until'   => (int) $answer['ends_at'] - $skew,
					)
				);
				unset( $kept['now'] );
			} else {
				$kept = array(
					'stamp'   => self::stamp(),
					'offer'   => false,
					'reason'  => $answer['reason'],
					'checked' => $now,
					'until'   => $now + ( $answer['retry'] > 0 ? $answer['retry'] : self::NEVER ),
				);
			}
			update_option( self::OPTION, $kept, false );
			return $kept;
		}

		/**
		 * Another key was saved: the answer was for the old one.
		 *
		 * @param mixed $before License info before.
		 * @param mixed $after  License info after.
		 */
		public static function key_changed( $before, $after ) {
			$old_key = ( is_array( $before ) && isset( $before['transaction_key'] ) ) ? (string) $before['transaction_key'] : '';
			$new_key = ( is_array( $after ) && isset( $after['transaction_key'] ) ) ? (string) $after['transaction_key'] : '';
			if ( $old_key !== $new_key ) {
				self::forget();
			}
		}

		/** Forget the kept answer ( a new key, a trial just started ). */
		public static function forget() {
			delete_option( self::OPTION );
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON );
			}
		}

		/** Who sees the offer: the people who can choose a plan for the store. */
		public static function can_see() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_registration' );
		}

		/**
		 * The deferred checks: the bar and the Registration card, drawn after the page shows while no answer is kept.
		 *
		 * @param array $checks key => caps, ready, render.
		 * @return array
		 */
		public static function deferred_check( $checks ) {
			$checks['trial_offer_bar']  = array(
				'caps'   => array( 'manage_options', 'wpec_registration' ),
				'ready'  => array( __CLASS__, 'fresh' ),
				'render' => function () {
					self::ensure_fresh();
					echo self::bar_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bar_html().
				},
			);
			$checks['trial_offer_card'] = array(
				'caps'   => array( 'manage_options', 'wpec_registration' ),
				'ready'  => array( __CLASS__, 'fresh' ),
				'render' => function () {
					self::ensure_fresh();
					echo self::card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html().
				},
			);
			return $checks;
		}

		/** The kept answer, asked for first when it is stale ( the deferred check's request ). */
		private static function ensure_fresh() {
			if ( self::needed() && ! self::fresh() ) {
				self::refresh();
			}
		}

		/**
		 * "2 days 23 hours left", "5 h 12 min left", "42 min left" ( D8; the admin script keeps it current each minute ).
		 *
		 * @param int $seconds Seconds left.
		 * @return string
		 */
		public static function left_text( $seconds ) {
			$seconds = max( 0, (int) $seconds );
			$days    = (int) floor( $seconds / DAY_IN_SECONDS );
			$hours   = (int) floor( ( $seconds % DAY_IN_SECONDS ) / HOUR_IN_SECONDS );
			$minutes = (int) floor( ( $seconds % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );
			if ( $days > 0 ) {
				/* translators: %d: days. */
				$day = sprintf( _n( '%d day', '%d days', $days, 'wp-easycart' ), $days );
				if ( 0 === $hours ) {
					/* translators: %s: "3 days". */
					return sprintf( __( '%s left', 'wp-easycart' ), $day );
				}
				/* translators: %d: hours. */
				$hour = sprintf( _n( '%d hour', '%d hours', $hours, 'wp-easycart' ), $hours );
				/* translators: 1: "2 days", 2: "23 hours". */
				return sprintf( __( '%1$s %2$s left', 'wp-easycart' ), $day, $hour );
			}
			if ( $hours > 0 ) {
				/* translators: 1: hours, 2: minutes. */
				return sprintf( __( '%1$d h %2$d min left', 'wp-easycart' ), $hours, $minutes );
			}
			if ( $minutes > 0 ) {
				/* translators: %d: minutes. */
				return sprintf( __( '%d min left', 'wp-easycart' ), $minutes );
			}
			return __( 'Less than a minute left', 'wp-easycart' );
		}

		/**
		 * "ends Fri, Nov 28, 3:15 pm" in the site's time.
		 *
		 * @param array $offer Kept offer.
		 * @return string
		 */
		public static function end_text( $offer ) {
			$format = _x( 'D, M j, g:i a', 'when a trial offer ends', 'wp-easycart' );
			/* translators: %s: date and time. */
			return sprintf( __( 'ends %s', 'wp-easycart' ), wp_date( $format, (int) $offer['ends_at'] ) );
		}

		/**
		 * "25% off your first year: Pro $89.25, Premium $134.25" from the answer.
		 *
		 * @param array $offer Kept offer.
		 * @return string Plain text.
		 */
		public static function headline( $offer ) {
			$prices = array();
			foreach ( $offer['plans'] as $plan ) {
				$prices[] = trim( $plan['name'] . ' ' . $plan['price'] );
			}
			$percent = (int) $offer['percent'];
			/* translators: 1: percent, 2: "Pro $89.25, Premium $134.25". */
			return $percent > 0 ? sprintf( __( '%1$d%% off your first year: %2$s', 'wp-easycart' ), $percent, implode( ', ', $prices ) ) : sprintf( __( 'Your first year: %s', 'wp-easycart' ), implode( ', ', $prices ) );
		}

		/**
		 * "Then $119 or $179 a year" from the answer ( the renewal price beside every first-year price ).
		 *
		 * @param array $offer Kept offer.
		 * @return string Plain text, or ''.
		 */
		public static function renews( $offer ) {
			$regular = array();
			foreach ( $offer['plans'] as $plan ) {
				if ( '' !== $plan['regular'] ) {
					$regular[] = $plan['regular'];
				}
			}
			if ( ! $regular ) {
				return '';
			}
			$list = ( 2 === count( $regular ) ) ? sprintf( /* translators: 1: one price, 2: another price. */ __( '%1$s or %2$s', 'wp-easycart' ), $regular[0], $regular[1] ) : implode( ', ', $regular );
			/* translators: %s: "$119 or $179". */
			return 'month' === $offer['plans'][0]['period'] ? sprintf( __( 'Then %s a month', 'wp-easycart' ), $list ) : sprintf( __( 'Then %s a year', 'wp-easycart' ), $list );
		}

		/**
		 * The parts every surface shares: the clock, the code with Copy, the email line.
		 *
		 * @param array $offer Kept offer.
		 * @return string
		 */
		private static function parts_html( $offer ) {
			$left  = self::seconds_left( $offer );
			$html  = '<span class="ecto-when"><span class="ecto-left" data-wpec-toffer-left aria-hidden="true">' . esc_html( self::left_text( $left ) ) . '</span>';
			$html .= ' <span class="ecto-sep" aria-hidden="true">·</span> <span class="ecto-end">' . esc_html( self::end_text( $offer ) ) . '</span></span>';
			$html .= '<span class="ecto-codeline">' . esc_html__( 'Code', 'wp-easycart' ) . ' <span class="ecto-code" data-wpec-toffer-code>' . esc_html( $offer['code'] ) . '</span>';
			$html .= ' <button type="button" class="ecto-copy" data-wpec-toffer-copy="' . esc_attr( $offer['code'] ) . '">' . esc_html__( 'Copy', 'wp-easycart' ) . '<span class="screen-reader-text"> ' . esc_html__( 'the code', 'wp-easycart' ) . '</span></button>';
			if ( '' !== $offer['email'] ) {
				/* translators: %s: email address. */
				$html .= ' <span class="ecto-for">' . esc_html( sprintf( __( 'for %s at checkout', 'wp-easycart' ), $offer['email'] ) ) . '</span>';
			}
			$html .= '</span>';
			return $html;
		}

		/**
		 * The plan buttons and Get setup help.
		 *
		 * @param array $offer Kept offer.
		 * @return string
		 */
		private static function buttons_html( $offer ) {
			$html  = '<span class="ecto-btns">';
			$first = true;
			foreach ( $offer['plans'] as $plan ) {
				/* translators: %s: plan name. */
				$html .= '<a class="ecv2-btn ' . ( $first ? 'ecv2-btn-primary' : '' ) . ' ecto-plan" href="' . esc_url( $plan['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( sprintf( __( 'Choose %s', 'wp-easycart' ), $plan['name'] ) ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>';
				$first = false;
			}
			if ( '' !== $offer['help_url'] ) {
				$html .= '<a class="ecto-help" href="' . esc_url( $offer['help_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get setup help', 'wp-easycart' ) . '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span></a>';
			}
			$html .= '</span>';
			return $html;
		}

		/**
		 * The clock's data: Connect's end time and Connect's now, as this page was drawn.
		 *
		 * @param array $offer Kept offer.
		 * @return string
		 */
		private static function clock_attrs( $offer ) {
			return ' data-wpec-toffer-ends="' . esc_attr( (int) $offer['ends_at'] ) . '" data-wpec-toffer-now="' . esc_attr( time() + (int) ( isset( $offer['skew'] ) ? $offer['skew'] : 0 ) ) . '"';
		}

		/**
		 * The offer the bar shows this person ( a kept offer that runs, and they have not closed it ), else null. WP EasyCart PRO 6.0.9
		 * leaves out its "Your Pro trial is active" banner while there is one: the bar is the trial's banner then.
		 *
		 * @return array|null
		 */
		public static function bar_offer() {
			$offer = self::can_see() ? self::offer() : null;
			return ( $offer && (string) get_user_meta( get_current_user_id(), self::HIDDEN_META, true ) !== $offer['code'] ) ? $offer : null;
		}

		/**
		 * The bar on EasyCart screens while the offer runs ( '' otherwise, and for a person who closed it ).
		 *
		 * @return string
		 */
		public static function bar_html() {
			$offer = self::bar_offer();
			if ( ! $offer ) {
				return '';
			}
			$renews = self::renews( $offer );
			$html   = '<div class="ecto-bar" id="wpec_trial_offer_bar" data-ecsh-keep="1" role="region" aria-label="' . esc_attr__( 'Your Pro trial offer', 'wp-easycart' ) . '"' . self::clock_attrs( $offer ) . '>';
			$html  .= '<span class="ecto-pct" aria-hidden="true">' . esc_html( (int) $offer['percent'] ) . '%<small>' . esc_html__( 'OFF', 'wp-easycart' ) . '</small></span>';
			$html  .= '<span class="ecto-body"><strong class="ecto-head">' . esc_html( self::headline( $offer ) ) . '</strong>';
			$html  .= '<span class="ecto-meta">' . ( '' !== $renews ? esc_html( $renews ) . '. ' : '' ) . self::parts_html( $offer ) . '</span>';
			$html  .= self::buttons_html( $offer ) . '</span>';
			$html  .= '<button type="button" class="ecto-close" data-wpec-toffer-hide="' . esc_attr( $offer['code'] ) . '" aria-label="' . esc_attr__( 'Hide this offer', 'wp-easycart' ) . '">&times;</button>';
			$html  .= '</div>';
			return $html;
		}

		/**
		 * The Registration page's card ( and the ended-trial window's ) while the offer runs, '' otherwise.
		 *
		 * @return string
		 */
		public static function card_html() {
			$offer = self::can_see() ? self::offer() : null;
			return $offer ? self::card_markup( $offer ) : '';
		}

		/**
		 * A kept offer still running on a Pro trial that has ended ( Pro turned on less than 72 hours before the end ), else null. Never asks.
		 *
		 * @return array|null
		 */
		public static function still_running() {
			if ( '' === self::key() || ! class_exists( 'wp_easycart_admin_edition' ) || 'trial' !== wp_easycart_admin_edition::tier() ) {
				return null;
			}
			$kept = self::kept();
			return ( null !== $kept && self::seconds_left( $kept ) > 0 ) ? $kept : null;
		}

		/**
		 * The ended-trial window's card while the offer still runs, '' otherwise.
		 *
		 * @return string
		 */
		public static function ended_card_html() {
			$offer = self::can_see() ? self::still_running() : null;
			return $offer ? self::card_markup( $offer ) : '';
		}

		/**
		 * The card.
		 *
		 * @param array $offer Kept offer.
		 * @return string
		 */
		private static function card_markup( $offer ) {
			$renews = self::renews( $offer );
			$html   = '<div class="ecto-card" id="wpec_trial_offer"' . self::clock_attrs( $offer ) . '>';
			$html  .= '<span class="ecto-tag">' . esc_html__( 'Your trial offer', 'wp-easycart' ) . '</span>';
			$html  .= '<h3 class="ecto-head">' . esc_html( self::headline( $offer ) ) . '</h3>';
			if ( '' !== $renews ) {
				$html .= '<p class="ecto-renews">' . esc_html( $renews ) . '.</p>';
			}
			$html .= '<p class="ecto-meta">' . self::parts_html( $offer ) . '</p>';
			$html .= self::buttons_html( $offer );
			$html .= '</div>';
			return $html;
		}

		/**
		 * The sidebar strip's line ( "25% off · 2 days 23 hours left" ) while the offer runs, '' otherwise.
		 *
		 * @return string
		 */
		public static function strip_html() {
			$offer = self::can_see() ? self::offer() : null;
			if ( ! $offer ) {
				return '';
			}
			/* translators: %d: percent. */
			$off = (int) $offer['percent'] > 0 ? sprintf( __( '%d%% off', 'wp-easycart' ), (int) $offer['percent'] ) : __( 'Trial offer', 'wp-easycart' );
			return '<span class="ecto-strip"' . self::clock_attrs( $offer ) . '>' . esc_html( $off ) . ' <span aria-hidden="true">·</span> <span data-wpec-toffer-left>' . esc_html( self::left_text( self::seconds_left( $offer ) ) ) . '</span></span>';
		}

		/** Print the bar ( wp_easycart_admin_messages ), or its quiet deferred check while no answer is kept. */
		public static function print_bar() {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
			if ( 'wp-easycart-registration' === $page ) {
				return; // The page's own card shows it.
			}
			self::print_part( 'trial_offer_bar', 'bar_html' );
		}

		/** Print the Registration page's card, or its deferred check while no answer is kept. */
		public static function print_card() {
			self::print_part( 'trial_offer_card', 'card_html' );
		}

		/**
		 * One part: at once from a kept answer, else a quiet placeholder the deferred check fills ( nothing shows when there is no offer ).
		 *
		 * @param string $check  Deferred check key.
		 * @param string $method bar_html | card_html.
		 */
		private static function print_part( $check, $method ) {
			if ( ! self::can_see() || ! self::needed() ) {
				return;
			}
			if ( self::fresh() || ! class_exists( 'wp_easycart_admin_deferred_checks' ) ) {
				echo self::$method(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bar_html() / card_html().
				return;
			}
			/* In a wrapper the one-banner rule never counts or folds ( data-ecsh-keep ): the bar takes its place there. */
			echo '<div class="ecto-slot" data-ecsh-keep="1">';
			wp_easycart_admin_deferred_checks::placeholder( $check, __( 'Checking your trial offer', 'wp-easycart' ), 'ecto-wait screen-reader-text' );
			echo '</div>';
		}

		/** The bar's styles and script, on EasyCart screens during a Pro trial. */
		public static function enqueue() {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
			if ( 0 !== strpos( $page, 'wp-easycart' ) || ! self::can_see() || ! ( self::needed() || self::still_running() ) ) {
				return;
			}
			wp_enqueue_style( 'wp_easycart_trial_offer_css', plugins_url( '/admin/css/trial-offer-v2.css', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_trial_offer_js', plugins_url( '/admin/js/trial-offer-v2.js', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' ), array(), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_trial_offer_js',
				'wpecTrialOffer',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( self::NONCE ),
				)
			);
			if ( class_exists( 'wp_easycart_admin_js_text' ) ) {
				wp_easycart_admin_js_text::attach( 'wp_easycart_trial_offer_js', 'trial_offer' );
			}
		}

		/** AJAX: this person closes the bar for this code ( the sidebar strip keeps the countdown ). */
		public static function ajax_hide() {
			if ( ! ecv2_trial_offer_guard() ) {
				wp_send_json_error( array( 'message' => __( 'That request had expired. Reload the page.', 'wp-easycart' ) ), 403 );
			}
			$code = isset( $_POST['code'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
			$kept = self::kept();
			if ( '' === $code || ! $kept || empty( $kept['code'] ) || $kept['code'] !== $code ) {
				wp_send_json_error( array( 'message' => __( 'That offer is no longer here.', 'wp-easycart' ) ), 400 );
			}
			update_user_meta( get_current_user_id(), self::HIDDEN_META, $code );
			wp_send_json_success();
		}
	}

	if ( ! function_exists( 'ecv2_trial_offer_guard' ) ) {
		/**
		 * The trial offer's AJAX guard: its nonce and a person who sees the offer.
		 *
		 * @since 6.0.9
		 * @return bool
		 */
		function ecv2_trial_offer_guard() {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			return (bool) wp_verify_nonce( $nonce, wp_easycart_trial_offer::NONCE ) && wp_easycart_trial_offer::can_see();
		}
	}

	wp_easycart_trial_offer::init();

endif;
