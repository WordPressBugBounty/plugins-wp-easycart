<?php
/**
 * A fresh Pro trial for a store that tried Pro long ago ( 6.0.9, the trial again plan ).
 *
 * The licensing rule ( the website trial form's, licensing trial/start/web.php ): a site may start a trial when it has no paid key
 * still in date and no trial made since 6.0 that ended less than 6 months ago; trials made before 6.0 do not count. WP EasyCart
 * never decides it: Connect does ( trial_signup/api.php?action=again, reading the licensing database ), and licensing's start.php
 * has the final word when it makes the key. This class only keeps Connect's answer, so the admin can offer the trial again:
 *
 *   needed()   a store with a saved key ( an old trial's ) on the free edition, or whose Pro trial ended ( WP EasyCart PRO's
 *              window ). A store with no key is offered the trial as before and is never asked about; a paid or running license
 *              never is either.
 *   offered()  needed(), and the kept answer says again with the saved key a trial of this site ( or not on record ); filter
 *              wp_easycart_trial_again_offered. A stale answer schedules a check ( WP-Cron CRON, never during a page ).
 *   refresh()  asks Connect ( POST site, key; 6 seconds ) and keeps the answer in OPTION for the site and key it was asked for:
 *              a yes a day, a no a week, no answer RETRY ( the answer before it is kept meanwhile; none = no offer ).
 *   refused()  the licensing server refused the trial after all ( start.php's key_exists ): no offer for a week.
 *
 * Shown by wp_easycart_admin_edition::offers_trial() ( the trial-first offers come back ), the ended trial's window
 * ( admin/template/registration/trial-ended-v2.php, card_html() ) and the free edition's Registration page ( notice_html() );
 * both use the deferred check 'trial_again' while no answer is kept.
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_trial_again' ) ) :

	/**
	 * Connect's answer to "may this store try Pro again?".
	 */
	class wp_easycart_trial_again {

		/** The kept answer: stamp ( site + key ), again, saved ( trial | other | paid | none ), checked, until. */
		const OPTION = 'wp_easycart_trial_again';

		/** WP-Cron single event that asks Connect. */
		const CRON = 'wp_easycart_trial_again_check';

		/** Connect's trial sign-up service ( filter wp_easycart_trial_signup_url, as the trial itself ). */
		const ENDPOINT = 'https://connect.wpeasycart.com/trial_signup/';

		/** A yes is asked again after a day. */
		const YES_FOR = DAY_IN_SECONDS;

		/** A no is asked again after a week ( a store becomes eligible on its own day; the offer follows within a week ). */
		const NO_FOR = WEEK_IN_SECONDS;

		/** No answer: asked again after six hours. */
		const RETRY = 21600;

		/** Hooks. */
		public static function init() {
			add_action( self::CRON, array( __CLASS__, 'refresh' ) );
			add_action( 'add_option_wp_easycart_license_info', array( __CLASS__, 'forget' ) );
			add_action( 'update_option_wp_easycart_license_info', array( __CLASS__, 'forget' ) );
			add_action( 'delete_option_wp_easycart_license_info', array( __CLASS__, 'forget' ) );
			add_filter( 'wp_easycart_admin_deferred_checks', array( __CLASS__, 'deferred_check' ) );
		}

		/** This site, as the trial and the license send it ( no scheme, no "www." ). */
		public static function site() {
			return str_replace( array( 'http://', 'https://', 'www.' ), '', site_url() );
		}

		/** The key saved on this site ( an old trial's, WP EasyCart PRO keeps it while switched off ), or ''. */
		public static function key() {
			$info = get_option( 'wp_easycart_license_info' );
			return ( is_array( $info ) && ! empty( $info['transaction_key'] ) && is_scalar( $info['transaction_key'] ) ) ? trim( (string) $info['transaction_key'] ) : '';
		}

		/** What an answer is kept for: this site and this key. */
		private static function stamp() {
			return md5( strtolower( self::site() ) . '|' . self::key() );
		}

		/**
		 * The answer kept for this site and key, or null.
		 *
		 * @return array|null again ( bool ), saved, checked, until.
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
		 * Whether this store's offer depends on Connect's answer: a saved key, and the free edition or an ended Pro trial.
		 *
		 * @return bool
		 */
		public static function needed() {
			if ( '' === self::key() || ! class_exists( 'wp_easycart_admin_edition' ) ) {
				return false;
			}
			$tier = wp_easycart_admin_edition::tier();
			if ( 'free' === $tier ) {
				return true;
			}
			return 'trial' === $tier && class_exists( 'wp_easycart_admin_trial_ended' ) && wp_easycart_admin_trial_ended::active();
		}

		/**
		 * The store may start a Pro trial again ( needed(), and Connect said so ). Schedules a check when the answer is stale.
		 *
		 * @return bool
		 */
		public static function offered() {
			$offer = false;
			if ( self::needed() ) {
				if ( ! self::fresh() ) {
					self::schedule();
				}
				$kept  = self::kept();
				$offer = null !== $kept && ! empty( $kept['again'] ) && isset( $kept['saved'] ) && in_array( $kept['saved'], array( 'trial', 'none' ), true );
			}
			/**
			 * Whether a store that had a Pro trial is offered another.
			 *
			 * @since 6.0.9
			 * @param bool $offer Offered.
			 */
			return (bool) apply_filters( 'wp_easycart_trial_again_offered', $offer );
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
		 * Ask Connect and keep the answer ( WP-Cron, and the deferred check ).
		 *
		 * @return array|null The kept answer.
		 */
		public static function refresh() {
			if ( '' === self::key() ) {
				return null;
			}
			$endpoint = self::endpoint();
			$answer   = array();
			if ( '' !== $endpoint ) {
				$response = wp_remote_post(
					$endpoint . 'api.php?action=again',
					array(
						'timeout' => 6,
						'body'    => array(
							'site' => self::site(),
							'key'  => self::key(),
						),
					)
				);
				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
					$answer = ( is_array( $body ) && isset( $body['api'], $body['again'], $body['saved'] ) && 1 === (int) $body['api'] && is_bool( $body['again'] ) && in_array( $body['saved'], array( 'trial', 'other', 'paid', 'none' ), true ) ) ? $body : array();
				}
			}
			$now  = time();
			$kept = self::kept();
			if ( empty( $answer ) ) {
				/* No answer ( unreachable, refused, an answer that is not Connect's ): what was kept stays, asked again later. */
				$kept = null !== $kept ? array_merge( $kept, array( 'until' => $now + self::RETRY ) ) : array(
					'stamp'   => self::stamp(),
					'again'   => false,
					'saved'   => 'none',
					'checked' => 0,
					'until'   => $now + self::RETRY,
				);
			} else {
				$kept = array(
					'stamp'   => self::stamp(),
					'again'   => (bool) $answer['again'],
					'saved'   => (string) $answer['saved'],
					'checked' => $now,
					'until'   => $now + ( $answer['again'] ? self::YES_FOR : self::NO_FOR ),
				);
			}
			update_option( self::OPTION, $kept, false );
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON ); // Asked now ( the deferred check ): the check WP-Cron was to run is not needed.
			}
			return $kept;
		}

		/** The licensing server refused the trial after all ( start.php answered key_exists ): no offer for a week. */
		public static function refused() {
			if ( '' === self::key() ) {
				return;
			}
			$now = time();
			update_option(
				self::OPTION,
				array(
					'stamp'   => self::stamp(),
					'again'   => false,
					'saved'   => 'trial',
					'checked' => $now,
					'until'   => $now + self::NO_FOR,
				),
				false
			);
		}

		/** A new key ( a trial started, a license entered ) or none: the answer was for another key. */
		public static function forget() {
			delete_option( self::OPTION );
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON );
			}
		}

		/**
		 * Who may start the trial ( it installs and activates WP EasyCart PRO, as Start free trial ).
		 *
		 * @return bool
		 */
		public static function can_start() {
			return current_user_can( 'activate_plugins' );
		}

		/**
		 * The deferred check: the offer drawn after the page shows while no answer is kept ( wp_easycart_admin_deferred_checks ).
		 *
		 * @param array $checks key => caps, ready, render.
		 * @return array
		 */
		public static function deferred_check( $checks ) {
			$checks['trial_again']        = array(
				'caps'   => array( 'activate_plugins' ),
				'ready'  => array( __CLASS__, 'fresh' ),
				'render' => function () {
					self::ensure_fresh();
					echo self::card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html().
				},
			);
			$checks['trial_again_notice'] = array(
				'caps'   => array( 'activate_plugins' ),
				'ready'  => array( __CLASS__, 'fresh' ),
				'render' => function () {
					self::ensure_fresh();
					echo self::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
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

		/** Start a new free trial: the one-click trial, as Start free trial everywhere else. */
		private static function start_url() {
			return function_exists( 'wp_easycart_admin' ) ? wp_easycart_admin()->pro_install_url( 'trial' ) : admin_url( 'admin.php?page=wp-easycart-registration' );
		}

		/**
		 * The ended trial's window: Try Pro free again, first, while offered ( '' otherwise ).
		 *
		 * @return string
		 */
		public static function card_html() {
			if ( ! self::can_start() || ! self::offered() ) {
				return '';
			}
			$html  = '<div class="ectw-opt is-main is-again" id="ectw_again">';
			$html .= '<span class="ectw-again-tag">' . esc_html__( 'Welcome back', 'wp-easycart' ) . '</span>';
			$html .= '<h2>' . esc_html__( 'Try Pro free again', 'wp-easycart' ) . '</h2>';
			$html .= '<p>' . esc_html__( 'It\'s been a while since this site\'s last trial, so it can have another 14 days of every Pro feature, free. No card needed, and nothing is lost when it ends.', 'wp-easycart' ) . '</p>';
			$html .= '<div class="ectw-row"><a class="ecv2-btn ecv2-btn-primary" href="' . esc_url( self::start_url() ) . '">' . esc_html__( 'Start a new free trial', 'wp-easycart' ) . '</a></div>';
			$html .= '</div>';
			return $html;
		}

		/**
		 * The free edition's Registration page: a welcome back line above the ways to get Pro, while offered ( '' otherwise ).
		 *
		 * @return string
		 */
		public static function notice_html() {
			if ( ! self::can_start() || ! self::offered() ) {
				return '';
			}
			$html  = '<div class="ecreg-notice is-again" id="ecreg_again">';
			$html .= '<span class="dashicons dashicons-clock" aria-hidden="true"></span>';
			$html .= '<span><strong>' . esc_html__( 'Welcome back.', 'wp-easycart' ) . '</strong> ' . esc_html__( 'It\'s been a while since this site\'s last Pro trial, so you can try Pro free again for 14 days.', 'wp-easycart' ) . '</span>';
			$html .= '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="' . esc_url( self::start_url() ) . '">' . esc_html__( 'Start a new free trial', 'wp-easycart' ) . '</a>';
			$html .= '</div>';
			return $html;
		}

		/**
		 * Print the window's card, or its deferred check while no answer is kept.
		 */
		public static function print_card() {
			self::print_part( 'trial_again', 'card_html' );
		}

		/**
		 * Print the Registration page's line, or its deferred check while no answer is kept.
		 */
		public static function print_notice() {
			self::print_part( 'trial_again_notice', 'notice_html' );
		}

		/**
		 * One of the two parts: at once from a kept answer, else a quiet placeholder the deferred check fills ( nothing shows when
		 * the store is not offered the trial, or Connect does not answer ).
		 *
		 * @param string $check  Deferred check key.
		 * @param string $method card_html | notice_html.
		 */
		private static function print_part( $check, $method ) {
			if ( ! self::can_start() || ! self::needed() ) {
				return;
			}
			if ( self::fresh() || ! class_exists( 'wp_easycart_admin_deferred_checks' ) ) {
				echo self::$method(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html() / notice_html().
				return;
			}
			wp_easycart_admin_deferred_checks::placeholder( $check, __( 'Checking whether this site can try Pro again', 'wp-easycart' ), 'ectw-again-wait' );
		}
	}

	wp_easycart_trial_again::init();

endif;
