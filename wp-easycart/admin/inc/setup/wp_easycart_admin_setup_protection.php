<?php
/**
 * WP EasyCart Admin — Settings › Checkout protection as a Store setup page ( 6.0.7, Matt: "repeat this process for the checkout
 * settings and checkout protection settings"; mockup and D1–D10 as recommended https://claude.ai/artifact/7Xoh2t7MqR4P32mPStj7Zd ).
 *
 * Drawn in place of the declared page ( admin/template/settings/checkout-protection.php keeps every setting, its sanitizing and its
 * on_save ): the status ( the last 7 days' numbers and a daily chart, an attack under way with End it now, D9 ), how strict ( the six
 * levels with what each does in plain rules from wp_easycart_checkout_guard::limits(), the custom numbers only for Custom, D7 ), the human
 * check ( when to ask, the provider, Cloudflare Turnstile's keys in three steps with the test, D8 ), what happens when an attack starts
 * ( four steps, each with its control ), what shoppers see, trusted and blocked ( the pauses right now ), the latest activity ( five rows,
 * See all in a drawer, D10 ), the payment processor's own layer and Start again. The human check is chosen only here ( D6 ). Fine-tune
 * holds how visitors reach the site, payments from the checkout page and how long activity is kept.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_protection' ) && class_exists( 'wp_easycart_admin_setup_area' ) ) :

	class wp_easycart_admin_setup_protection extends wp_easycart_admin_setup_area {

		/** The declared page this page is drawn in place of. */
		const PAGE = 'checkout-protection';

		/** Option prefix of every protection setting. */
		const P = 'ec_option_checkout_protection_';

		/** Every setting a card draws ( the rest go under Fine-tune ). */
		const DRAWN = array(
			'ec_option_checkout_protection_level',
			'ec_option_checkout_protection_custom_fails',
			'ec_option_checkout_protection_custom_window',
			'ec_option_checkout_protection_custom_pause',
			'ec_option_checkout_protection_custom_card',
			'ec_option_checkout_protection_custom_attack_count',
			'ec_option_checkout_protection_custom_attack_ratio',
			'ec_option_checkout_protection_code_limits',
			'ec_option_checkout_protection_human',
			'ec_option_checkout_protection_provider',
			'ec_option_checkout_protection_turnstile_site_key',
			'ec_option_checkout_protection_turnstile_secret_key',
			'ec_option_checkout_protection_attack_limit',
			'ec_option_checkout_protection_attack_minutes',
			'ec_option_checkout_protection_alerts',
			'ec_option_checkout_protection_alert_emails',
			'ec_option_checkout_protection_flag_orders',
			'ec_option_checkout_protection_declines',
			'ec_option_checkout_protection_trust_customers',
			'ec_option_checkout_protection_allow_list',
			'ec_option_checkout_protection_block_list',
		);

		public function slug() {
			return 'protection';
		}

		public function title() {
			return __( 'Checkout protection', 'wp-easycart' );
		}

		public function stage() {
			return 'how_buy';
		}

		public function order() {
			return 12;
		}

		public function icon() {
			return 'shield';
		}

		public function group() {
			return '';
		}

		public function has_page() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( self::PAGE ) && class_exists( 'wp_easycart_checkout_guard' );
		}

		public function page_slug() {
			return self::PAGE;
		}

		public function description() {
			return __( 'Stops bots testing stolen cards at your checkout, without getting in real shoppers’ way.', 'wp-easycart' );
		}

		public function url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE );
		}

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

		public function print_header_actions() {
			echo '<a class="ecv2-btn" href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout' ) ) . '">' . esc_html__( 'Checkout settings', 'wp-easycart' ) . '</a>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" data-ecsu-open="pr_activity_drawer">' . esc_html__( 'See activity', 'wp-easycart' ) . '</button>';
		}

		public function history_pages() {
			return array( self::PAGE );
		}

		/* ---- What the store is set to ---- */

		/** The declaration ( loads its helper functions ). */
		private static function declaration() {
			return class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::page( self::PAGE ) : null;
		}

		/** A declared field with its key, or null. */
		private static function field( $key ) {
			static $fields = array();
			if ( ! array_key_exists( $key, $fields ) ) {
				$field          = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( self::PAGE, $key ) : null;
				$fields[ $key ] = $field ? array_merge( $field, array( 'key' => $key ) ) : null;
			}
			return $fields[ $key ];
		}

		/** A setting's value as protection reads it ( short key: level, human … ). */
		private static function val( $short ) {
			$field = self::field( self::P . $short );
			return $field ? wp_easycart_admin_settings_registry::value( $field ) : get_option( self::P . $short );
		}

		/** Whether a switch is on ( short key ). */
		private static function on( $short ) {
			return (bool) (int) self::val( $short );
		}

		/** A select's or pills' choices from the declaration ( value => words ). */
		private static function choices( $short ) {
			$field = self::field( self::P . $short );
			$out   = array();
			foreach ( $field ? (array) wp_easycart_admin_settings_registry::options( $field ) : array() as $value => $words ) {
				$out[ (string) $value ] = is_array( $words ) ? ( isset( $words['label'] ) ? (string) $words['label'] : '' ) : (string) $words;
			}
			return $out;
		}

		/** Minutes in words ( 60 = 1 hour ). */
		private static function minutes_text( $minutes ) {
			$minutes = (int) $minutes;
			if ( $minutes >= 60 && 0 === $minutes % 60 ) {
				/* translators: %s: number of hours */
				return sprintf( _n( '%s hour', '%s hours', (int) ( $minutes / 60 ), 'wp-easycart' ), number_format_i18n( $minutes / 60 ) );
			}
			/* translators: %s: number of minutes */
			return sprintf( _n( '%s minute', '%s minutes', $minutes, 'wp-easycart' ), number_format_i18n( $minutes ) );
		}

		/** Whether a human check can be drawn ( keys saved for the provider ). */
		private static function keys_ready() {
			return '' !== (string) wp_easycart_checkout_guard::site_key();
		}

		/** Whether the saved Turnstile or reCAPTCHA keys passed the test. */
		private static function keys_tested() {
			$tested = (array) get_option( 'wp_easycart_checkout_protection_keys_ok', array() );
			return isset( $tested['site'], $tested['time'] ) && wp_easycart_checkout_guard::site_key() === $tested['site'] && 0 < (int) $tested['time'] ? (int) $tested['time'] : 0;
		}

		/* ---- Overview, Worth a look ---- */

		public function summary() {
			if ( ! $this->has_page() ) {
				return array(
					'status'   => 'own',
					'sentence' => '',
					'lines'    => array(),
					'action'   => null,
				);
			}
			self::declaration();
			$level   = (string) self::val( 'level' );
			$numbers = wp_easycart_checkout_guard::status_numbers();
			$names   = self::choices( 'level' );
			$human   = (string) self::val( 'human' );
			$checks  = array(
				'never'  => __( 'no human check', 'wp-easycart' ),
				'smart'  => __( 'a human check when something looks wrong', 'wp-easycart' ),
				'always' => __( 'a human check on every payment', 'wp-easycart' ),
			);
			if ( wp_easycart_checkout_guard::attack_active() ) {
				$status   = 'attention';
				$sentence = __( 'Holding off an attack: every shopper gets the extra checks until it calms down.', 'wp-easycart' );
			} elseif ( 'off' === $level ) {
				$status   = 'off';
				$sentence = __( 'Off: nothing limits payment attempts.', 'wp-easycart' );
			} elseif ( 'watch' === $level ) {
				$status   = 'attention';
				$sentence = __( 'Watching only: nothing is stopped.', 'wp-easycart' );
			} else {
				$status = 'ready';
				/* translators: 1: level name, 2: when the human check is asked */
				$sentence = sprintf( __( '%1$s · %2$s', 'wp-easycart' ), isset( $names[ $level ] ) ? $names[ $level ] : $level, isset( $checks[ $human ] ) ? $checks[ $human ] : '' );
			}
			$lines = array();
			if ( (int) $numbers['stopped'] > 0 || (int) $numbers['declined'] > 0 ) {
				/* translators: 1: payments stopped, 2: payments declined */
				$lines[] = sprintf( __( 'Last 7 days: %1$s card tests stopped, %2$s payments declined by the bank.', 'wp-easycart' ), number_format_i18n( (int) $numbers['stopped'] ), number_format_i18n( (int) $numbers['declined'] ) );
			}
			if ( 'ready' === $status ) {
				foreach ( $this->worth() as $item ) {
					if ( 'info' !== $item['tone'] ) {
						$status = 'attention';
					}
				}
			}
			return array(
				'status'   => $status,
				'sentence' => $sentence,
				'lines'    => $lines,
				'action'   => array(
					'label' => __( 'Open', 'wp-easycart' ),
					'url'   => $this->url(),
				),
			);
		}

		/** A link that fixes one thing at once ( admin-post with a nonce ), then back on this page. */
		private static function fix_url( $fix ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=wp_easycart_setup_protection_fix&fix=' . rawurlencode( $fix ) ), 'wp-easycart-setup-protection-fix-' . $fix );
		}

		public function worth() {
			if ( ! $this->has_page() ) {
				return array();
			}
			self::declaration();
			$items = array();
			$level = (string) self::val( 'level' );
			if ( wp_easycart_checkout_guard::attack_active() ) {
				$attack  = wp_easycart_checkout_guard::attack();
				$items[] = array(
					'id'        => 'protection_attack',
					'signature' => isset( $attack['started'] ) ? (string) $attack['started'] : '1',
					'tone'      => 'bad',
					'title'     => __( 'Your checkout is under attack, and it’s being held off', 'wp-easycart' ),
					/* translators: %s: a time */
					'text'      => sprintf( __( 'Every shopper gets the human check and fewer tries until %s.', 'wp-easycart' ), wp_easycart_checkout_guard::local_time( isset( $attack['until'] ) ? (int) $attack['until'] : time() ) ),
					'fix_label' => __( 'See activity', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#pr_activity',
				);
			}
			if ( 'off' === $level || 'watch' === $level ) {
				$items[] = array(
					'id'        => 'protection_level_' . $level,
					'signature' => $level,
					'tone'      => 'off' === $level ? 'bad' : 'warn',
					'title'     => 'off' === $level ? __( 'Nothing stops card testing', 'wp-easycart' ) : __( 'Protection is only watching', 'wp-easycart' ),
					'text'      => __( 'A bot can run stolen cards through your checkout, and your payment processor may hold your payouts because of it.', 'wp-easycart' ),
					'fix_label' => __( 'Use Standard', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'standard' ),
				);
			}
			$human = (string) self::val( 'human' );
			if ( 'never' !== $human && ! self::keys_ready() ) {
				$items[] = array(
					'id'        => 'protection_keys',
					'signature' => (string) self::val( 'provider' ),
					'tone'      => 'warn',
					'title'     => __( 'The human check has no keys yet', 'wp-easycart' ),
					'text'      => __( 'Protection still works without them, but during an attack payments that didn’t come from your checkout page are refused instead of checked.', 'wp-easycart' ),
					'fix_label' => __( 'Add your keys', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#pr_human',
				);
			}
			$problem = (string) wp_easycart_checkout_guard::provider_problem();
			if ( '' !== $problem && self::keys_ready() ) {
				$items[] = array(
					'id'        => 'protection_provider',
					'signature' => md5( $problem ),
					'tone'      => 'bad',
					'title'     => __( 'The check provider isn’t answering', 'wp-easycart' ),
					/* translators: %s: the provider's error */
					'text'      => sprintf( __( 'Payments carry on under stricter limits until it does ( %s ). Check the secret key.', 'wp-easycart' ), $problem ),
					'fix_label' => __( 'Test the keys', 'wp-easycart' ),
					'fix_url'   => $this->url() . '#pr_human',
				);
			}
			if ( ! self::on( 'alerts' ) ) {
				$items[] = array(
					'id'        => 'protection_alerts',
					'signature' => '0',
					'tone'      => 'info',
					'title'     => __( 'You won’t hear about an attack', 'wp-easycart' ),
					'text'      => __( 'Attack emails are off. You’d find out from your payment processor’s fees.', 'wp-easycart' ),
					'fix_label' => __( 'Email me', 'wp-easycart' ),
					'fix_url'   => self::fix_url( 'alerts' ),
				);
			}
			return $items;
		}

		/* ---- Building blocks ---- */

		/** A card's heading: icon, title, one line, and an action beside it. */
		private function card_head( $id, $icon, $title, $line, $action = '' ) {
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( $icon ) : '';
			echo '<div class="ecsd2-head' . ( '' !== $action ? ' ecsd2-head-flat' : '' ) . '"><span class="ecsd2-ic" aria-hidden="true">' . $svg . '</span><div class="ecsd2-head-text"><h2 id="' . esc_attr( $id ) . '_title">' . esc_html( $title ) . '</h2><p>' . esc_html( $line ) . '</p></div>' . $action . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG; the action is escaped by its caller.
		}

		/** A labelled switch that saves one setting ( setup-v2.js data-ecsu-set ). */
		private function switch_row( $short, $label, $tip = '' ) {
			$key = self::P . $short;
			$on  = self::on( $short );
			$id  = 'pr_sw_' . $short;
			echo '<div class="ecpr-sw" data-pr-key="' . esc_attr( $key ) . '">';
			echo '<label class="ecst-toggle' . ( $on ? ' is-on' : '' ) . '"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" data-ecsu-set="' . esc_attr( $key ) . '"' . ( '' !== $tip ? ' aria-describedby="' . esc_attr( $id . '_tip' ) . '"' : '' ) . checked( $on, true, false ) . '><span class="ecst-toggle-track"></span><span class="ecst-toggle-knob"></span></label>';
			echo '<span class="ecpr-sw-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' . ( '' !== $tip ? '<span class="ecpr-tip" id="' . esc_attr( $id . '_tip' ) . '">' . esc_html( $tip ) . '</span>' : '' ) . '</span></div>';
		}

		/**
		 * Choice buttons for one setting ( short key ).
		 *
		 * @param string $short   Short key.
		 * @param array  $options value => words.
		 * @param string $label   Id of the words naming the group.
		 */
		private function seg( $short, $options, $label ) {
			$key     = self::P . $short;
			$current = (string) self::val( $short );
			echo '<div class="ecsd2-seg" role="group" aria-labelledby="' . esc_attr( $label ) . '">';
			foreach ( $options as $value => $text ) {
				$on = (string) $value === $current;
				echo '<button type="button" class="ecsd2-seg-btn' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-ecsu-set="' . esc_attr( $key ) . '" data-ecsu-value="' . esc_attr( (string) $value ) . '" id="pr_' . esc_attr( $short . '_' . sanitize_key( (string) $value ) ) . '">' . esc_html( $text ) . '</button>';
			}
			echo '</div>';
		}

		/**
		 * Choice cards for one setting ( short key ): each a name and a line.
		 *
		 * @param string $short   Short key.
		 * @param array  $options value => array( name, line ).
		 * @param string $label   Id of the words naming the group.
		 * @param string $class   Extra class for the grid.
		 */
		private function tiles( $short, $options, $label, $class = '' ) {
			$key     = self::P . $short;
			$current = (string) self::val( $short );
			echo '<div class="ecpr-tiles ecpt2-tiles ' . esc_attr( $class ) . '" role="group" aria-labelledby="' . esc_attr( $label ) . '">';
			foreach ( $options as $value => $words ) {
				$on = (string) $value === $current;
				echo '<button type="button" class="ecpr-tile' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" data-ecsu-set="' . esc_attr( $key ) . '" data-ecsu-value="' . esc_attr( (string) $value ) . '" id="pr_' . esc_attr( $short . '_' . sanitize_key( (string) $value ) ) . '"><span class="ecsd2-radio" aria-hidden="true"></span><span class="ecpr-tile-body"><b>' . esc_html( $words[0] ) . '</b><span>' . esc_html( $words[1] ) . '</span></span></button>';
			}
			echo '</div>';
		}

		/** A small state chip ( on | off | warn | bad ). */
		private static function pill( $tone, $words ) {
			return '<span class="ecac-pill is-' . esc_attr( $tone ) . '">' . esc_html( $words ) . '</span>';
		}

		/* ---- The page ---- */

		public function render_page() {
			self::declaration();
			echo '<div class="ecsd2 ecpr ecac ecpt2">';
			$this->print_status();
			$this->print_level();
			$this->print_human();
			$this->print_attack();
			echo '<div class="ecsd2-grid">';
			$this->print_sees();
			$this->print_trust();
			echo '</div>';
			$this->print_activity();
			echo '<div class="ecsd2-grid">';
			$this->print_gateway();
			$this->print_again();
			echo '</div></div>';
			$this->print_activity_drawer();
		}

		/** 1 Status ( D9 ): the last 7 days, an attack under way, extra checks by hand. */
		private function print_status() {
			$level   = (string) self::val( 'level' );
			$numbers = wp_easycart_checkout_guard::status_numbers();
			$active  = wp_easycart_checkout_guard::attack_active();
			$attack  = wp_easycart_checkout_guard::attack();
			$names   = self::choices( 'level' );
			if ( $active ) {
				$state = array( 'bad', __( 'Holding off an attack', 'wp-easycart' ) );
			} elseif ( 'off' === $level ) {
				$state = array( 'off', __( 'Not protected', 'wp-easycart' ) );
			} elseif ( 'watch' === $level ) {
				$state = array( 'warn', __( 'Watching only', 'wp-easycart' ) );
			} else {
				$state = array( 'ok', __( 'Protected', 'wp-easycart' ) );
			}
			$series = array_slice( (array) $numbers['series'], -7, 7, true );
			$max    = 0;
			foreach ( $series as $pair ) {
				$max = max( $max, (int) $pair[0] + (int) $pair[1] );
			}
			$quiet = 0 === $max;
			$max   = max( 1, $max );
			$svg = class_exists( 'wp_easycart_admin_settings_icons' ) ? wp_easycart_admin_settings_icons::svg( 'shield' ) : '';
			?>
			<?php if ( $active ) : ?>
				<div class="ecpt2-attack" role="alert">
					<span class="ecpt2-attack-mark" aria-hidden="true">!</span>
					<span class="ecac-list-text"><b><?php esc_html_e( 'Your checkout is under attack, and it’s being held off', 'wp-easycart' ); ?></b>
						<?php /* translators: %s: a time */ ?>
						<span><?php echo esc_html( sprintf( __( 'Every shopper gets the human check and fewer tries until %s.', 'wp-easycart' ), wp_easycart_checkout_guard::local_time( isset( $attack['until'] ) ? (int) $attack['until'] : time() ) ) ); ?></span></span>
					<button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-extra="off"><?php esc_html_e( 'End it now', 'wp-easycart' ); ?></button>
					<button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-extra="hold"><?php esc_html_e( 'Keep extra checks on for 24 hours', 'wp-easycart' ); ?></button>
				</div>
			<?php endif; ?>
			<section class="ecsd2-card ecpt2-status" id="pr_status" aria-labelledby="pr_status_title">
				<div class="ecpt2-status-side">
					<span class="ecpt2-shield is-<?php echo esc_attr( $state[0] ); ?>" aria-hidden="true"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
					<div><h2 id="pr_status_title"><?php echo esc_html( $state[1] ); ?></h2>
						<?php /* translators: %s: level name */ ?>
						<p><?php echo esc_html( sprintf( __( '%s level', 'wp-easycart' ), isset( $names[ $level ] ) ? $names[ $level ] : $level ) ); ?></p></div>
					<?php if ( ! $active && ! in_array( $level, array( 'off', 'watch' ), true ) ) : ?>
						<button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-extra="on"><?php esc_html_e( 'Turn on extra checks now', 'wp-easycart' ); ?></button>
					<?php endif; ?>
					<?php if ( wp_easycart_checkout_guard::has_flagged_orders() ) : ?>
						<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders&health_filter=card_tests' ) ); ?>"><?php esc_html_e( 'Orders flagged as possible card tests', 'wp-easycart' ); ?></a>
					<?php endif; ?>
				</div>
				<div class="ecpt2-status-main">
					<div class="ecpt2-kpis">
						<span><b><?php echo esc_html( number_format_i18n( (int) $numbers['stopped'] ) ); ?></b><?php esc_html_e( 'card tests stopped', 'wp-easycart' ); ?></span>
						<span><b><?php echo esc_html( number_format_i18n( (int) $numbers['declined'] ) ); ?></b><?php esc_html_e( 'payments declined by the bank', 'wp-easycart' ); ?></span>
						<span><b><?php echo esc_html( number_format_i18n( (int) $numbers['attacks'] ) ); ?></b><?php esc_html_e( 'attacks held off', 'wp-easycart' ); ?></span>
						<span class="<?php echo (int) $numbers['caught'] > 0 ? 'is-warn' : ''; ?>"><b><?php echo esc_html( number_format_i18n( (int) $numbers['caught'] ) ); ?></b><?php esc_html_e( 'paused shoppers who later paid', 'wp-easycart' ); ?></span>
					</div>
					<figure class="ecpt2-chart">
						<figcaption><span><?php esc_html_e( 'Last 7 days', 'wp-easycart' ); ?></span><span class="ecpt2-legend"><i class="is-stop"></i><?php esc_html_e( 'Stopped', 'wp-easycart' ); ?> <i class="is-dec"></i><?php esc_html_e( 'Declined by the bank', 'wp-easycart' ); ?></span></figcaption>
						<?php if ( $quiet ) : ?>
							<p class="ecpt2-quiet"><?php esc_html_e( 'No stopped or declined payments this week.', 'wp-easycart' ); ?></p>
						<?php endif; ?>
						<div class="ecpt2-bars<?php echo $quiet ? ' is-quiet' : ''; ?>" role="img" aria-label="<?php esc_attr_e( 'Stopped and declined payments for each of the last 7 days', 'wp-easycart' ); ?>">
							<?php foreach ( $series as $day => $pair ) : ?>
								<?php /* translators: 1: date, 2: stopped, 3: declined */ ?>
								<span title="<?php echo esc_attr( sprintf( __( '%1$s: %2$d stopped, %3$d declined', 'wp-easycart' ), $day, (int) $pair[0], (int) $pair[1] ) ); ?>"><i class="is-dec" style="height:<?php echo esc_attr( (string) round( (int) $pair[1] / $max * 100, 1 ) ); ?>%"></i><i class="is-stop" style="height:<?php echo esc_attr( (string) round( (int) $pair[0] / $max * 100, 1 ) ); ?>%"></i></span>
							<?php endforeach; ?>
						</div>
						<div class="ecpt2-days" aria-hidden="true">
							<?php foreach ( array_keys( $series ) as $day ) : ?>
								<span><?php echo esc_html( function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( strtotime( $day ), 'weekday' ) : $day ); ?></span>
							<?php endforeach; ?>
						</div>
					</figure>
				</div>
			</section>
			<?php
		}

		/** 2 How strict ( D7 ): six levels, what each does in plain rules from its real limits; custom numbers for Custom. */
		private function print_level() {
			$level  = (string) self::val( 'level' );
			$levels = array(
				'off'      => array( __( 'Off', 'wp-easycart' ), __( 'Nothing checked', 'wp-easycart' ) ),
				'watch'    => array( __( 'Watch only', 'wp-easycart' ), __( 'Records, stops nothing', 'wp-easycart' ) ),
				'relaxed'  => array( __( 'Relaxed', 'wp-easycart' ), __( 'Many shoppers on one network', 'wp-easycart' ) ),
				'standard' => array( __( 'Standard', 'wp-easycart' ), __( 'Recommended', 'wp-easycart' ) ),
				'strict'   => array( __( 'Strict', 'wp-easycart' ), __( 'Attacked before', 'wp-easycart' ) ),
				'custom'   => array( __( 'Custom', 'wp-easycart' ), __( 'Your own numbers', 'wp-easycart' ) ),
			);
			$custom = array(
				'custom_fails'        => __( 'Failed payments per shopper', 'wp-easycart' ),
				'custom_window'       => __( 'Counted over ( minutes )', 'wp-easycart' ),
				'custom_card'         => __( 'Failed payments per card, per day', 'wp-easycart' ),
				'custom_attack_count' => __( 'An attack starts at ( declines in 15 minutes )', 'wp-easycart' ),
				'custom_attack_ratio' => __( 'And at least ( times the usual )', 'wp-easycart' ),
			);
			?>
			<section class="ecsd2-card" id="pr_level" aria-labelledby="pr_level_title" data-pr-key="ec_option_checkout_protection_level">
				<?php $this->card_head( 'pr_level', 'sliders', __( 'How strict', 'wp-easycart' ), __( 'How many failed payments a shopper gets, and how fast the store reacts to an attack. Standard suits almost every store.', 'wp-easycart' ) ); ?>
				<span class="screen-reader-text" id="pr_level_q"><?php esc_html_e( 'Protection level', 'wp-easycart' ); ?></span>
				<?php $this->tiles( 'level', $levels, 'pr_level_q', 'is-six' ); ?>
				<?php foreach ( array_keys( $levels ) as $key ) : ?>
					<?php $rules = $this->rules( $key ); ?>
					<ol class="ecpt2-rules" data-ecsu-when="ec_option_checkout_protection_level=<?php echo esc_attr( $key ); ?>"<?php echo $key === $level ? '' : ' hidden'; ?>>
						<?php foreach ( $rules as $i => $rule ) : ?>
							<li><span class="ecpt2-rule-n" aria-hidden="true"><?php echo esc_html( count( $rules ) > 1 ? (string) ( $i + 1 ) : '–' ); ?></span><span class="ecac-list-text"><b><?php echo esc_html( $rule[0] ); ?></b><span><?php echo esc_html( $rule[1] ); ?></span></span></li>
						<?php endforeach; ?>
					</ol>
				<?php endforeach; ?>
				<div class="ecpt2-custom" data-ecsu-when="ec_option_checkout_protection_level=custom"<?php echo 'custom' === $level ? '' : ' hidden'; ?>>
					<?php foreach ( $custom as $short => $label ) : ?>
						<label class="ecsd2-field" data-pr-key="<?php echo esc_attr( self::P . $short ); ?>"><span class="ecsd2-label"><?php echo esc_html( $label ); ?></span><input type="number" class="ecsd2-input" min="1" step="1" data-ecsu-set="<?php echo esc_attr( self::P . $short ); ?>" value="<?php echo esc_attr( (string) self::val( $short ) ); ?>" /></label>
					<?php endforeach; ?>
					<label class="ecsd2-field" data-pr-key="ec_option_checkout_protection_custom_pause"><span class="ecsd2-label"><?php esc_html_e( 'Then pause that shopper for', 'wp-easycart' ); ?></span>
						<select class="ecsd2-select" data-ecsu-set="ec_option_checkout_protection_custom_pause">
							<?php foreach ( self::choices( 'custom_pause' ) as $value => $words ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $value, (string) self::val( 'custom_pause' ) ); ?>><?php echo esc_html( $words ); ?></option>
							<?php endforeach; ?>
						</select></label>
				</div>
				<?php $this->switch_row( 'code_limits', __( 'Limit gift card and coupon guessing', 'wp-easycart' ), __( '10 wrong codes in 10 minutes pauses code entry for that shopper for an hour.', 'wp-easycart' ) ); ?>
			</section>
			<?php
		}

		/**
		 * What a level does, as rules ( title, line ).
		 *
		 * @param string $level Level.
		 * @return array
		 */
		private function rules( $level ) {
			if ( 'off' === $level ) {
				return array( array( __( 'Nothing is checked or recorded', 'wp-easycart' ), __( 'A bot can run stolen cards through your checkout; your payment processor may charge for each try and hold your payouts.', 'wp-easycart' ) ) );
			}
			if ( 'watch' === $level ) {
				return array( array( __( 'Nothing is stopped', 'wp-easycart' ), __( 'Everything Standard would stop is listed under Activity as “Would stop”, so you see what it would do first.', 'wp-easycart' ) ) );
			}
			$limits = wp_easycart_checkout_guard::limits( $level );
			$window = (int) round( $limits['window'] / 60 );
			$pause  = self::minutes_text( (int) round( $limits['pause'] / 60 ) );
			$ratio  = rtrim( rtrim( number_format( (float) $limits['attack_ratio'], 1, '.', '' ), '0' ), '.' );
			$rules  = array(
				/* translators: 1: failed payments, 2: minutes, 3: a pause, such as 1 hour, 4: failed payments a day */
				array( sprintf( __( 'A shopper can fail %1$d payments in %2$d minutes, then waits %3$s', 'wp-easycart' ), (int) $limits['fails'], $window, $pause ), sprintf( __( 'And %d in a day. Most people get it right within two tries; every try counts across their device, network and email.', 'wp-easycart' ), (int) $limits['daily'] ) ),
				/* translators: %d: failed payments */
				array( sprintf( __( 'A card that fails %d times in a day is refused until tomorrow', 'wp-easycart' ), (int) $limits['card'] ), __( 'Another card still works, so a real shopper is never stuck.', 'wp-easycart' ) ),
				/* translators: 1: declines, 2: times the usual */
				array( sprintf( __( 'An attack starts at %1$d declines in 15 minutes, %2$s times the usual', 'wp-easycart' ), (int) $limits['attack_count'], $ratio ), __( 'Then everyone gets the stricter rules under When an attack starts, until it calms down.', 'wp-easycart' ) ),
			);
			if ( ! empty( $limits['strict_page'] ) ) {
				$rules[] = array( __( 'A payment that never opened your checkout page gets a human check', 'wp-easycart' ), __( 'Bots often post straight to the payment address.', 'wp-easycart' ) );
			}
			return $rules;
		}

		/** 3 Human check ( D6, D8 ): when to ask, the provider, Turnstile's keys in three steps with the test; the payment step beside. */
		private function print_human() {
			$human    = (string) self::val( 'human' );
			$provider = (string) self::val( 'provider' );
			$site     = (string) get_option( self::P . 'turnstile_site_key', '' );
			$secret   = '' !== trim( (string) get_option( self::P . 'turnstile_secret_key', '' ) );
			$tested   = self::keys_tested();
			$ready    = self::keys_ready();
			$when     = array(
				'never'  => array( __( 'Never', 'wp-easycart' ), __( 'The limits only', 'wp-easycart' ) ),
				'smart'  => array( __( 'When something looks wrong', 'wp-easycart' ), __( 'After a decline, during an attack', 'wp-easycart' ) ),
				'always' => array( __( 'Every payment', 'wp-easycart' ), __( 'Each shopper, once', 'wp-easycart' ) ),
			);
			$captcha  = class_exists( 'wp_easycart_admin_recaptcha' ) ? wp_easycart_admin_recaptcha::status() : array(
				'state' => 'missing',
				'text'  => '',
			);
			$problem  = (string) wp_easycart_checkout_guard::provider_problem();
			if ( 'recaptcha' === $provider ) {
				$status = $ready ? ( '' !== $problem ? array( 'bad', __( 'Not answering', 'wp-easycart' ) ) : array( 'on', __( 'Keys from Accounts', 'wp-easycart' ) ) ) : array( 'warn', __( 'No keys yet', 'wp-easycart' ) );
			} elseif ( ! $ready ) {
				$status = array( 'warn', __( 'No keys yet', 'wp-easycart' ) );
			} elseif ( '' !== $problem ) {
				$status = array( 'bad', __( 'Not answering', 'wp-easycart' ) );
			} elseif ( $tested ) {
				$status = array( 'on', __( 'Keys work', 'wp-easycart' ) );
			} else {
				$status = array( 'warn', __( 'Not tested yet', 'wp-easycart' ) );
			}
			?>
			<section class="ecsd2-card" id="pr_human" aria-labelledby="pr_human_title" data-pr-key="ec_option_checkout_protection_human">
				<?php $this->card_head( 'pr_human', 'user', __( 'Human check', 'wp-easycart' ), __( 'A quick “are you human?” check that bots can’t pass. Most shoppers never tick anything: it passes by itself.', 'wp-easycart' ) ); ?>
				<div class="ecac-split">
					<div class="ecac-col">
						<div class="ecpr-group">
							<span class="ecsd2-label" id="pr_when_q"><?php esc_html_e( 'When to ask', 'wp-easycart' ); ?></span>
							<?php $this->tiles( 'human', $when, 'pr_when_q', 'is-three' ); ?>
						</div>
						<div class="ecpr-group" data-ecsu-when-not="ec_option_checkout_protection_human=never"<?php echo 'never' === $human ? ' hidden' : ''; ?> data-pr-key="ec_option_checkout_protection_provider">
							<span class="ecsu-row ecco-row"><span class="ecsd2-label" id="pr_provider_q"><?php esc_html_e( 'The check comes from', 'wp-easycart' ); ?></span><?php echo self::pill( $status[0], $status[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes. ?></span>
							<?php
							$this->seg(
								'provider',
								array(
									'turnstile' => __( 'Cloudflare Turnstile ( free )', 'wp-easycart' ),
									'recaptcha' => __( 'Google reCAPTCHA', 'wp-easycart' ),
								),
								'pr_provider_q'
							);
							?>
							<ol class="ecac-steps" data-ecsu-when="ec_option_checkout_protection_provider=turnstile"<?php echo 'turnstile' === $provider ? '' : ' hidden'; ?>>
								<li class="<?php echo $ready ? 'is-done' : 'is-now'; ?>">
									<b><?php esc_html_e( 'Get your keys', 'wp-easycart' ); ?></b>
									<span class="ecpr-note"><?php esc_html_e( 'Free from Cloudflare, with no monthly limit: Turnstile › Add widget, this site’s domain, Managed mode.', 'wp-easycart' ); ?></span>
									<span><a class="ecsd2-link" href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Cloudflare Turnstile', 'wp-easycart' ); ?> ↗</a></span>
								</li>
								<li class="<?php echo $ready ? 'is-done' : ''; ?>">
									<b><?php esc_html_e( 'Paste them here', 'wp-easycart' ); ?></b>
									<span class="ecsd2-two">
										<label class="ecsd2-field" data-pr-key="ec_option_checkout_protection_turnstile_site_key"><span class="ecsd2-label"><?php esc_html_e( 'Site key', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input" id="pr_ts_site" value="<?php echo esc_attr( $site ); ?>" placeholder="0x4AAAAAAA…" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" /></label>
										<?php echo self::secret_field( 'pr_ts_secret', $secret, __( 'Secret key', 'wp-easycart' ), ' data-pr-key="ec_option_checkout_protection_turnstile_secret_key"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- secret_field() escapes. ?>
									</span>
									<span><button type="button" class="ecv2-btn ecv2-btn-sm<?php echo $ready ? '' : ' ecv2-btn-primary'; ?>" id="pr_keys_save" data-pr-keys><?php esc_html_e( 'Save keys', 'wp-easycart' ); ?></button></span>
								</li>
								<li class="<?php echo $tested ? 'is-done' : ( $ready ? 'is-now' : '' ); ?>">
									<b><?php esc_html_e( 'Test them', 'wp-easycart' ); ?></b>
									<?php /* translators: %s: a date */ ?>
									<span class="ecpr-note"><?php echo esc_html( $tested ? sprintf( __( 'They passed a test on %s.', 'wp-easycart' ), function_exists( 'wp_easycart_admin_date' ) ? wp_easycart_admin_date( $tested, 'date' ) : gmdate( 'Y-m-d', $tested ) ) : __( 'The check is drawn with your site key and Cloudflare confirms it with your secret key.', 'wp-easycart' ) ); ?></span>
									<span class="ecpt2-test" id="pr_test" data-site-key="<?php echo esc_attr( (string) wp_easycart_checkout_guard::site_key() ); ?>" data-provider="<?php echo esc_attr( $provider ); ?>">
										<button type="button" class="ecv2-btn ecv2-btn-sm<?php echo $ready && ! $tested ? ' ecv2-btn-primary' : ''; ?>" id="pr_test_run"<?php disabled( ! $ready ); ?>><?php echo $tested ? esc_html__( 'Test again', 'wp-easycart' ) : esc_html__( 'Test the keys', 'wp-easycart' ); ?></button>
										<span class="ecpt2-widget" id="pr_test_widget"></span>
										<span class="ecpr-note" id="pr_test_result" role="status" aria-live="polite" hidden></span>
									</span>
								</li>
							</ol>
							<div class="ecac-need ecco-line" data-ecsu-when="ec_option_checkout_protection_provider=recaptcha"<?php echo 'recaptcha' === $provider ? '' : ' hidden'; ?>>
								<span><strong><?php esc_html_e( 'Uses your reCAPTCHA keys from Accounts', 'wp-easycart' ); ?></strong> · <?php echo esc_html( (string) $captcha['text'] ); ?></span>
								<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=account&highlight=ec_option_enable_recaptcha' ) ); ?>"><?php esc_html_e( 'Accounts › Sign-in protection', 'wp-easycart' ); ?></a>
							</div>
						</div>
					</div>
					<?php $this->print_human_preview( $provider ); ?>
				</div>
			</section>
			<?php
		}

		/**
		 * What a shopper sees at payment, one moment at a time ( Matt: see the states to get a feel for it ): the first try, after a
		 * decline, during an attack, paused. The shopper's own words ( wp_easycart_checkout_guard::text() ), the limits of the level
		 * chosen; which parts show follows When to ask and the declined message at once ( data-ecsu-when ), the tabs are
		 * setup-protection-v2.js.
		 *
		 * @param string $provider turnstile | recaptcha.
		 */
		private function print_human_preview( $provider ) {
			$level    = (string) self::val( 'level' );
			$limits   = wp_easycart_checkout_guard::limits( in_array( $level, array( 'off', 'watch' ), true ) ? 'standard' : $level );
			$window   = (int) round( $limits['window'] / 60 );
			$pause    = self::minutes_text( (int) round( $limits['pause'] / 60 ) );
			$attack   = max( 1, (int) self::val( 'attack_limit' ) );
			$human    = self::P . 'human';
			$declines = self::P . 'declines';
			$words    = function ( $key ) {
				return trim( wp_strip_all_tags( (string) wp_easycart_checkout_guard::text( $key ) ) );
			};
			$tabs     = array(
				'first'    => __( 'First try', 'wp-easycart' ),
				'declined' => __( 'After a decline', 'wp-easycart' ),
				'attack'   => __( 'During an attack', 'wp-easycart' ),
				'paused'   => __( 'Paused', 'wp-easycart' ),
			);
			$check    = function ( $when ) use ( $provider, $words ) {
				echo '<span class="ecpt2-check-box" ' . $when . '><b>' . esc_html( $words( 'check_title' ) ) . '</b><span class="ecpt2-check"><span class="ecpt2-tick">✓</span>' . esc_html__( 'Success!', 'wp-easycart' ) . '<i>' . esc_html( 'recaptcha' === $provider ? 'reCAPTCHA' : 'Cloudflare' ) . '</i></span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $when is built below from escaped parts.
			};
			$form     = function ( $off = false ) {
				echo '<span class="ecpt2-pv-form' . ( $off ? ' is-off' : '' ) . '">';
				echo '<span class="ecac-field"><i>' . esc_html__( 'Card number', 'wp-easycart' ) . '</i><span></span></span>';
				echo '<span class="ecac-two"><span class="ecac-field"><i>' . esc_html__( 'Expiry', 'wp-easycart' ) . '</i><span></span></span><span class="ecac-field"><i>' . esc_html__( 'Security code', 'wp-easycart' ) . '</i><span></span></span></span>';
				echo '</span>';
			};
			$button   = function ( $off = false ) {
				echo '<span class="ecac-demo-btn ecco-wide' . ( $off ? ' is-off' : '' ) . '">' . esc_html__( 'Place order and pay', 'wp-easycart' ) . '</span>';
			};
			$when     = function ( $key, $value, $not = false ) {
				$now = (string) self::val( substr( $key, strlen( self::P ) ) );
				$on  = $not ? $now !== $value : $now === $value;
				return 'data-ecsu-when' . ( $not ? '-not' : '' ) . '="' . esc_attr( $key . '=' . $value ) . '"' . ( $on ? '' : ' hidden' );
			};
			$note     = function ( $text, $attrs = '' ) {
				echo '<span class="ecpr-note"' . ( '' !== $attrs ? ' ' . $attrs : '' ) . '>' . esc_html( $text ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is built from escaped parts.
			};
			?>
			<div class="ecac-col ecac-show ecpt2-pv" id="pr_pv">
				<span class="ecac-form-title" id="pr_pv_title"><?php esc_html_e( 'What a shopper sees at payment', 'wp-easycart' ); ?></span>
				<div class="ecpt2-pv-tabs" role="tablist" aria-labelledby="pr_pv_title">
					<?php $i = 0; ?>
					<?php foreach ( $tabs as $key => $label ) : ?>
						<button type="button" role="tab" class="ecpt2-pv-tab<?php echo 0 === $i ? ' is-on' : ''; ?>" id="pr_pv_tab_<?php echo esc_attr( $key ); ?>" aria-controls="pr_pv_<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo 0 === $i ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $i ? '0' : '-1'; ?>" data-pr-pv="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></button>
						<?php ++$i; ?>
					<?php endforeach; ?>
				</div>
				<?php if ( in_array( $level, array( 'off', 'watch' ), true ) ) : ?>
					<span class="ecpt2-msg"><?php echo esc_html( 'off' === $level ? __( 'How strict is Off, so shoppers see none of this yet.', 'wp-easycart' ) : __( 'Watch only: nothing is stopped yet. Activity lists what these would do.', 'wp-easycart' ) ); ?></span>
				<?php endif; ?>

				<div class="ecpt2-pv-pane" role="tabpanel" id="pr_pv_first" aria-labelledby="pr_pv_tab_first">
					<span class="ecpt2-pv-shop" aria-hidden="true">
						<?php
						$form();
						$check( $when( $human, 'always' ) );
						$button();
						?>
					</span>
					<?php
					$note( __( 'No check for most shoppers: it shows after a decline or during an attack.', 'wp-easycart' ), $when( $human, 'smart' ) );
					$note( __( 'Each shopper passes the check once. It usually ticks itself.', 'wp-easycart' ), $when( $human, 'always' ) );
					$note( __( 'No check. The limits under How strict protect your checkout.', 'wp-easycart' ), $when( $human, 'never' ) );
					?>
				</div>

				<div class="ecpt2-pv-pane" role="tabpanel" id="pr_pv_declined" aria-labelledby="pr_pv_tab_declined" hidden>
					<span class="ecpt2-pv-shop" aria-hidden="true">
						<span class="ecpt2-msg is-bad" <?php echo $when( $declines, 'simple' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $when. ?>><?php echo esc_html( $words( 'declined' ) ); ?></span>
						<span class="ecpt2-msg is-bad" <?php echo $when( $declines, 'bank' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $when. ?>><?php esc_html_e( 'Your card has insufficient funds.', 'wp-easycart' ); ?></span>
						<?php
						$form();
						$check( $when( $human, 'never', true ) );
						$button();
						?>
					</span>
					<?php
					$note( __( 'From the first decline, this shopper gets the check before every try.', 'wp-easycart' ), $when( $human, 'never', true ) );
					$note( __( 'No check: only the limits slow this shopper down.', 'wp-easycart' ), $when( $human, 'never' ) );
					/* translators: 1: failed payments, 2: minutes, 3: a pause, such as 1 hour */
					$note( sprintf( __( 'After %1$d failed payments in %2$d minutes, the shopper waits %3$s.', 'wp-easycart' ), (int) $limits['fails'], $window, $pause ) );
					?>
				</div>

				<div class="ecpt2-pv-pane" role="tabpanel" id="pr_pv_attack" aria-labelledby="pr_pv_tab_attack" hidden>
					<span class="ecpt2-pv-shop" aria-hidden="true">
						<?php
						$form();
						$check( $when( $human, 'never', true ) );
						$button();
						?>
					</span>
					<?php
					/* translators: %d: failed payments */
					$note( sprintf( _n( 'Every shopper gets the check, and %d failed payment before a pause.', 'Every shopper gets the check, and %d failed payments before a pause.', $attack, 'wp-easycart' ), $attack ), $when( $human, 'never', true ) );
					/* translators: %d: failed payments */
					$note( sprintf( _n( 'Every shopper gets %d failed payment before a pause.', 'Every shopper gets %d failed payments before a pause.', $attack, 'wp-easycart' ), $attack ), $when( $human, 'never' ) );
					$note( __( 'Shoppers see no warning; it ends by itself after a calm spell.', 'wp-easycart' ) );
					?>
				</div>

				<div class="ecpt2-pv-pane" role="tabpanel" id="pr_pv_paused" aria-labelledby="pr_pv_tab_paused" hidden>
					<span class="ecpt2-pv-shop" aria-hidden="true">
						<span class="ecpt2-msg is-warn"><b><?php echo esc_html( $words( 'paused_title' ) ); ?></b> <?php echo esc_html( wp_strip_all_tags( wp_easycart_checkout_guard::paused_message( time() + (int) $limits['pause'] ) ) ); ?></span>
						<?php
						$form( true );
						$button( true );
						?>
					</span>
					<?php
					/* translators: %s: a pause, such as 1 hour */
					$note( sprintf( __( 'Payments from this device, network, email and card wait %s. Another shopper is not affected.', 'wp-easycart' ), $pause ) );
					$note( __( 'Know them? Unpause them under Trusted and blocked.', 'wp-easycart' ) );
					?>
				</div>
				<span class="ecpr-note" <?php echo $when( $human, 'never', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $when. ?>><?php esc_html_e( 'If the check service is down, payments carry on under stricter limits: half the tries before a pause, and a pause of at least an hour.', 'wp-easycart' ); ?></span>
			</div>
			<?php
		}

		/** 4 When an attack starts: four steps in order, each with its control. */
		private function print_attack() {
			$level  = (string) self::val( 'level' );
			$limits = in_array( $level, array( 'off', 'watch' ), true ) ? wp_easycart_checkout_guard::limits( 'standard' ) : wp_easycart_checkout_guard::limits( $level );
			$ratio  = rtrim( rtrim( number_format( (float) $limits['attack_ratio'], 1, '.', '' ), '0' ), '.' );
			$to     = wp_easycart_checkout_guard::recipients();
			?>
			<section class="ecsd2-card" id="pr_attack" aria-labelledby="pr_attack_title">
				<?php $this->card_head( 'pr_attack', 'activity', __( 'When an attack starts', 'wp-easycart' ), __( 'What the store does by itself when declines spike, in order.', 'wp-easycart' ) ); ?>
				<ol class="ecpt2-timeline">
					<li>
						<span class="ecpt2-step-label"><?php esc_html_e( '1 · It starts', 'wp-easycart' ); ?></span>
						<?php /* translators: 1: declines, 2: times the usual */ ?>
						<b><?php echo esc_html( sprintf( __( '%1$d declines in 15 minutes, %2$s× the usual', 'wp-easycart' ), (int) $limits['attack_count'], $ratio ) ); ?></b>
						<span class="ecpr-note"><?php esc_html_e( 'Set by How strict.', 'wp-easycart' ); ?></span>
					</li>
					<li data-pr-key="ec_option_checkout_protection_attack_limit">
						<span class="ecpt2-step-label"><?php esc_html_e( '2 · Every shopper', 'wp-easycart' ); ?></span>
						<b><?php esc_html_e( 'Gets the human check and', 'wp-easycart' ); ?></b>
						<label class="ecco-inline"><input type="number" class="ecsd2-input ecpt2-num" min="1" step="1" data-ecsu-set="ec_option_checkout_protection_attack_limit" value="<?php echo esc_attr( (string) self::val( 'attack_limit' ) ); ?>" aria-label="<?php esc_attr_e( 'Failed payments allowed during an attack', 'wp-easycart' ); ?>" /><?php esc_html_e( 'failed payments', 'wp-easycart' ); ?></label>
					</li>
					<li data-pr-key="ec_option_checkout_protection_alerts">
						<span class="ecpt2-step-label"><?php esc_html_e( '3 · You hear', 'wp-easycart' ); ?></span>
						<?php $this->switch_row( 'alerts', __( 'Email me', 'wp-easycart' ) ); ?>
						<span data-ecsu-part="ec_option_checkout_protection_alerts"<?php echo self::on( 'alerts' ) ? '' : ' hidden'; ?> class="ecpt2-alerts">
							<label class="ecsd2-field" data-pr-key="ec_option_checkout_protection_alert_emails"><span class="ecsd2-label"><?php esc_html_e( 'Send to', 'wp-easycart' ); ?></span><input type="text" class="ecsd2-input" data-ecsu-set="ec_option_checkout_protection_alert_emails" value="<?php echo esc_attr( (string) self::val( 'alert_emails' ) ); ?>" placeholder="<?php echo esc_attr( implode( ', ', array_slice( (array) $to, 0, 2 ) ) ); ?>" /></label>
							<button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-action="test_alert"><?php esc_html_e( 'Send a test alert', 'wp-easycart' ); ?></button>
						</span>
					</li>
					<li data-pr-key="ec_option_checkout_protection_attack_minutes">
						<span class="ecpt2-step-label"><?php esc_html_e( '4 · Back to normal', 'wp-easycart' ); ?></span>
						<b id="pr_calm_q"><?php esc_html_e( 'After a calm spell of', 'wp-easycart' ); ?></b>
						<?php $this->seg( 'attack_minutes', self::choices( 'attack_minutes' ), 'pr_calm_q' ); ?>
					</li>
				</ol>
				<div class="ecpt2-flag">
					<?php $this->switch_row( 'flag_orders', __( 'Flag orders that might be card tests', 'wp-easycart' ), __( 'A paid order during an attack, from a shopper with declines, gets a flag on the orders list and on the order.', 'wp-easycart' ) ); ?>
					<span class="ecac-pill is-bad"><?php esc_html_e( 'Possible card test', 'wp-easycart' ); ?></span>
				</div>
			</section>
			<?php
		}

		/** 5 What shoppers see: the declined message, the paused message. */
		private function print_sees() {
			$simple = (string) wp_easycart_checkout_guard::text( 'declined' );
			$paused = wp_easycart_checkout_guard::paused_message( time() + HOUR_IN_SECONDS );
			?>
			<section class="ecsd2-card" id="pr_sees" aria-labelledby="pr_sees_title" data-pr-key="ec_option_checkout_protection_declines">
				<?php $this->card_head( 'pr_sees', 'message', __( 'What shoppers see', 'wp-easycart' ), __( 'When a payment is declined or a shopper is paused.', 'wp-easycart' ) ); ?>
				<span class="ecsd2-label" id="pr_decline_q"><?php esc_html_e( 'Declined payment message', 'wp-easycart' ); ?></span>
				<?php $this->seg( 'declines', self::choices( 'declines' ), 'pr_decline_q' ); ?>
				<span class="ecpt2-msg is-bad" data-ecsu-when="ec_option_checkout_protection_declines=simple"<?php echo 'simple' === (string) self::val( 'declines' ) ? '' : ' hidden'; ?>><?php echo esc_html( wp_strip_all_tags( $simple ) ); ?></span>
				<span class="ecpt2-msg is-bad" data-ecsu-when="ec_option_checkout_protection_declines=bank"<?php echo 'bank' === (string) self::val( 'declines' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'Your card has insufficient funds.', 'wp-easycart' ); ?></span>
				<p class="ecpr-note" data-ecsu-when="ec_option_checkout_protection_declines=simple"<?php echo 'simple' === (string) self::val( 'declines' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'Card testers learn nothing about which cards are real. Recommended.', 'wp-easycart' ); ?></p>
				<p class="ecpr-note" data-ecsu-when="ec_option_checkout_protection_declines=bank"<?php echo 'bank' === (string) self::val( 'declines' ) ? '' : ' hidden'; ?>><?php esc_html_e( 'Clearer for shoppers, but it tells card testers which cards are real. “Stolen card” reasons are never shown.', 'wp-easycart' ); ?></p>
				<span class="ecsd2-label"><?php esc_html_e( 'When a shopper is paused', 'wp-easycart' ); ?></span>
				<span class="ecpt2-msg"><?php echo esc_html( wp_strip_all_tags( $paused ) ); ?></span>
				<a class="ecsd2-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=language-editor' ) ); ?>"><?php esc_html_e( 'Change the wording in every language', 'wp-easycart' ); ?></a>
			</section>
			<?php
		}

		/** 6 Trusted and blocked: returning customers, who is paused now, the lists. */
		private function print_trust() {
			$paused = wp_easycart_checkout_guard::paused_now();
			$ip     = (string) wp_easycart_checkout_guard::client_ip();
			$kinds  = array(
				'session_key' => __( 'Browser session', 'wp-easycart' ),
				'ip_key'      => __( 'Network address', 'wp-easycart' ),
				'email_key'   => __( 'Email', 'wp-easycart' ),
				'card_key'    => __( 'Card', 'wp-easycart' ),
			);
			$allow  = (string) self::val( 'allow_list' );
			$block  = (string) self::val( 'block_list' );
			?>
			<section class="ecsd2-card" id="pr_trust" aria-labelledby="pr_trust_title">
				<?php $this->card_head( 'pr_trust', 'users', __( 'Trusted and blocked', 'wp-easycart' ), __( 'People and places that skip the limits, or never get through.', 'wp-easycart' ) ); ?>
				<?php $this->switch_row( 'trust_customers', __( 'Trust returning customers', 'wp-easycart' ), __( 'Signed-in customers who paid before get double the limits and no human check unless there’s an attack.', 'wp-easycart' ) ); ?>
				<div class="ecpr-group">
					<?php /* translators: %s: number of pauses */ ?>
					<span class="ecsd2-label"><?php echo esc_html( sprintf( __( 'Paused right now: %s', 'wp-easycart' ), number_format_i18n( count( $paused ) ) ) ); ?></span>
					<?php if ( $paused ) : ?>
						<ul class="ecac-list">
							<?php foreach ( array_slice( $paused, 0, 5 ) as $row ) : ?>
								<?php /* translators: 1: kind, 2: a time */ ?>
								<li><span class="ecac-list-text"><b class="ecpt2-mono"><?php echo esc_html( (string) $row['display'] ); ?></b><span><?php echo esc_html( sprintf( __( '%1$s · until %2$s', 'wp-easycart' ), isset( $kinds[ $row['column'] ] ) ? $kinds[ $row['column'] ] : '', wp_easycart_checkout_guard::local_time( (int) $row['until'] ) ) ); ?></span></span><button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-unpause="<?php echo esc_attr( $row['column'] . ':' . $row['key'] ); ?>"><?php esc_html_e( 'Unpause', 'wp-easycart' ); ?></button></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="ecpr-note"><?php esc_html_e( 'Nobody is paused. Pauses end by themselves; unpause someone who contacts you.', 'wp-easycart' ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $ip ) : ?>
					<p class="ecpr-note ecco-row">
						<?php /* translators: %s: a network address */ ?>
						<span><?php echo esc_html( sprintf( __( 'Your address now: %s', 'wp-easycart' ), $ip ) ); ?></span>
						<?php if ( false === strpos( $allow, $ip ) ) : ?>
							<button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-add-ip="<?php echo esc_attr( $ip ); ?>"><?php esc_html_e( 'Never limit it', 'wp-easycart' ); ?></button>
						<?php else : ?>
							<span><?php esc_html_e( 'Never limited.', 'wp-easycart' ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<details class="ecpt2-lists"<?php echo ( '' !== trim( $allow ) || '' !== trim( $block ) ) ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Never limit, always block', 'wp-easycart' ); ?></summary>
					<span class="ecsd2-two">
						<label class="ecsd2-field" data-pr-key="ec_option_checkout_protection_allow_list"><span class="ecsd2-label"><?php esc_html_e( 'Never limit', 'wp-easycart' ); ?></span><textarea class="ecsd2-input" rows="4" id="pr_allow" data-ecsu-set="ec_option_checkout_protection_allow_list" placeholder="203.0.113.0/24"><?php echo esc_textarea( $allow ); ?></textarea><span class="ecsd2-help"><?php esc_html_e( 'Network addresses or ranges, one a line.', 'wp-easycart' ); ?></span></label>
						<label class="ecsd2-field" data-pr-key="ec_option_checkout_protection_block_list"><span class="ecsd2-label"><?php esc_html_e( 'Always block', 'wp-easycart' ); ?></span><textarea class="ecsd2-input" rows="4" id="pr_block" data-ecsu-set="ec_option_checkout_protection_block_list" placeholder="@example.com"><?php echo esc_textarea( $block ); ?></textarea><span class="ecsd2-help"><?php esc_html_e( 'Addresses, emails or whole email domains. They only ever see the declined message.', 'wp-easycart' ); ?></span></label>
					</span>
				</details>
			</section>
			<?php
		}

		/** 7 Activity ( D10 ): the latest five, See all in a drawer. */
		private function print_activity() {
			$page = wp_easycart_checkout_guard::activity( 'all', 5, 0 );
			?>
			<section class="ecsd2-card" id="pr_activity" aria-labelledby="pr_activity_title">
				<?php
				/* translators: %s: number of records */
				$this->card_head( 'pr_activity', 'list', __( 'Activity', 'wp-easycart' ), __( 'Every stop, decline, check and attack, with the reason.', 'wp-easycart' ), (int) $page['total'] > 0 ? '<button type="button" class="ecv2-btn ecv2-btn-sm ecsd2-head-btn" data-ecsu-open="pr_activity_drawer">' . esc_html( sprintf( __( 'See all %s', 'wp-easycart' ), number_format_i18n( (int) $page['total'] ) ) ) . '</button>' : '' );
				?>
				<div class="ecpt-tablewrap"><table class="ecpt-table"><thead><tr><th><?php esc_html_e( 'When', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'What happened', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'Where', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'Shopper', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'Card', 'wp-easycart' ); ?></th><th></th></tr></thead><tbody>
					<?php echo wp_easycart_admin_checkout_protection::activity_rows( $page['rows'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- activity_rows() escapes every value. ?>
				</tbody></table></div>
				<?php /* translators: %d: days */ ?>
				<p class="ecpr-note"><?php echo esc_html( sprintf( __( 'Kept %d days. Network addresses and emails are stored hashed; only a shortened form is shown.', 'wp-easycart' ), (int) wp_easycart_checkout_guard::settings()['retention'] ) ); ?></p>
			</section>
			<?php
		}

		/** The whole activity list, filtered and paged, in a drawer. */
		private function print_activity_drawer() {
			if ( ! class_exists( 'wp_easycart_admin_checkout_protection' ) ) {
				return;
			}
			$filters = array(
				'all'  => __( 'All', 'wp-easycart' ),
				'stop' => __( 'Stopped', 'wp-easycart' ),
				'dec'  => __( 'Declined', 'wp-easycart' ),
				'pass' => __( 'Human checks', 'wp-easycart' ),
				'att'  => __( 'Attacks', 'wp-easycart' ),
			);
			$page    = wp_easycart_checkout_guard::activity( 'all', 25, 0 );
			?>
			<dialog class="ecsu-dialog ecco-drawer" id="pr_activity_drawer" aria-labelledby="pr_activity_drawer_title">
				<div class="ecsu-dialog-head"><h2 id="pr_activity_drawer_title"><?php esc_html_e( 'Activity', 'wp-easycart' ); ?></h2><button type="button" class="ecsu-dialog-x" data-ecsu-dialog-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">×</button></div>
				<div class="ecsu-dialog-body">
					<div class="ecpr-chips" role="group" aria-label="<?php esc_attr_e( 'Show', 'wp-easycart' ); ?>">
						<?php foreach ( $filters as $key => $label ) : ?>
							<button type="button" class="ecpr-chip<?php echo 'all' === $key ? ' is-on' : ''; ?>" data-pr-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'all' === $key ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
						<?php endforeach; ?>
					</div>
					<div class="ecpt-tablewrap"><table class="ecpt-table" id="pr_activity_all"><thead><tr><th><?php esc_html_e( 'When', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'What happened', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'Where', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'Shopper', 'wp-easycart' ); ?></th><th><?php esc_html_e( 'Card', 'wp-easycart' ); ?></th><th></th></tr></thead><tbody>
						<?php echo wp_easycart_admin_checkout_protection::activity_rows( $page['rows'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- activity_rows() escapes every value. ?>
					</tbody></table></div>
					<?php /* translators: 1: rows shown, 2: total rows */ ?>
					<p class="ecco-row ecpr-note"><span id="pr_activity_count"><?php echo esc_html( sprintf( __( 'Showing %1$d of %2$d', 'wp-easycart' ), count( $page['rows'] ), (int) $page['total'] ) ); ?></span><button type="button" class="ecv2-btn ecv2-btn-sm" id="pr_activity_more"<?php echo count( $page['rows'] ) >= (int) $page['total'] ? ' hidden' : ''; ?>><?php esc_html_e( 'Show more', 'wp-easycart' ); ?></button></p>
				</div>
			</dialog>
			<?php
		}

		/** 8 The payment processor's own layer. */
		private function print_gateway() {
			?>
			<section class="ecsd2-card" id="pr_gateway" aria-labelledby="pr_gateway_title">
				<?php $this->card_head( 'pr_gateway', 'credit-card', __( 'Your payment processor adds its own layer', 'wp-easycart' ), __( 'Free settings in its dashboard that stop card tests before they reach you.', 'wp-easycart' ) ); ?>
				<?php wp_easycart_admin_checkout_protection::render_gateway_tips(); ?>
			</section>
			<?php
		}

		/** 9 Start again: the recommended settings, every pause cleared. */
		private function print_again() {
			?>
			<section class="ecsd2-card" id="pr_again" aria-labelledby="pr_again_title">
				<?php $this->card_head( 'pr_again', 'refresh', __( 'Start again', 'wp-easycart' ), __( 'Back to Standard with the recommended choices ( your keys and lists stay ), or let every paused shopper try again now.', 'wp-easycart' ) ); ?>
				<span class="ecsu-actions">
					<button type="button" class="ecv2-btn ecv2-btn-sm" data-pr-action="reset" data-pr-confirm="<?php esc_attr_e( 'Go back to the recommended settings? Your keys and lists stay.', 'wp-easycart' ); ?>"><?php esc_html_e( 'Reset to recommended', 'wp-easycart' ); ?></button>
					<button type="button" class="ecv2-btn ecv2-btn-sm ecpt2-danger" data-pr-action="clear_pauses" data-pr-confirm="<?php esc_attr_e( 'Let every paused shopper, address and card try again now?', 'wp-easycart' ); ?>"><?php esc_html_e( 'Clear all pauses', 'wp-easycart' ); ?></button>
				</span>
			</section>
			<?php
		}

		/* ---- Fine-tune, All settings, assets ---- */

		public function fine_tune() {
			$keys = array();
			$page = self::declaration();
			if ( $page ) {
				foreach ( (array) $page['sections'] as $section ) {
					foreach ( (array) $section['fields'] as $key => $field ) {
						if ( ! in_array( $key, self::DRAWN, true ) && ( 'html' !== $field['type'] || 'ecst_protection_detected_ip' === $key ) ) {
							$keys[] = $key;
						}
					}
				}
			}
			return array(
				'page'  => self::PAGE,
				'keys'  => $keys,
				'empty' => '',
			);
		}

		public function all_settings() {
			return array(
				array(
					'label' => __( 'Checkout', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout' ),
					'desc'  => __( 'The checkout’s steps, fields and policies.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Accounts', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=account' ),
					'desc'  => __( 'reCAPTCHA on sign-in and Create account.', 'wp-easycart' ),
				),
				array(
					'label' => __( 'Shopper wording', 'wp-easycart' ),
					'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=language-editor' ),
					'desc'  => __( 'The declined, paused and human-check messages, in every language.', 'wp-easycart' ),
				),
			);
		}

		public function enqueue() {
			$base = plugins_url( '/admin/', EC_PLUGIN_DIRECTORY . '/wpeasycart.php' );
			wp_enqueue_style( 'wp_easycart_admin_setup_store_v2_css', $base . 'css/setup-store-v2.css', array( 'wp_easycart_admin_setup_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_products_v2_css', $base . 'css/setup-products-v2.css', array( 'wp_easycart_admin_setup_store_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_accounts_v2_css', $base . 'css/setup-accounts-v2.css', array( 'wp_easycart_admin_setup_products_v2_css' ), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_checkout_v2_css', $base . 'css/setup-checkout-v2.css', array( 'wp_easycart_admin_setup_accounts_v2_css' ), EC_CURRENT_VERSION );
			/* The activity table and the gateway tips keep the settings page's own look. */
			wp_enqueue_style( 'wp_easycart_admin_checkout_protection', $base . 'css/checkout-protection-v2.css', array(), EC_CURRENT_VERSION );
			wp_enqueue_style( 'wp_easycart_admin_setup_protection_v2_css', $base . 'css/setup-protection-v2.css', array( 'wp_easycart_admin_setup_checkout_v2_css', 'wp_easycart_admin_checkout_protection' ), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_setup_protection_v2_js', $base . 'js/setup-protection-v2.js', array( 'jquery', 'wp_easycart_admin_setup_v2_js' ), EC_CURRENT_VERSION, true );
			wp_localize_script(
				'wp_easycart_admin_setup_protection_v2_js',
				'ecpt2_vars',
				array(
					'done' => self::done_message(),
					'i18n' => array(
						'saved'     => __( 'Saved.', 'wp-easycart' ),
						'unsaved'   => __( 'Save your keys first: the test uses the saved keys.', 'wp-easycart' ),
						'testing'   => __( 'Checking with the provider…', 'wp-easycart' ),
						'test_ok'   => __( 'The keys work. Your shoppers will be able to pass the check.', 'wp-easycart' ),
						'no_load'   => __( 'The check could not load. Check your connection or any script blocker, then try again.', 'wp-easycart' ),
						'error'     => __( 'Something went wrong. Reload the page and try again.', 'wp-easycart' ),
						'loading'   => __( 'Loading…', 'wp-easycart' ),
						'ok'        => __( 'OK', 'wp-easycart' ),
						'cancel'    => __( 'Cancel', 'wp-easycart' ),
						'unpaused'  => __( 'Unpaused.', 'wp-easycart' ),
						'blocked'   => __( 'Added to the block list.', 'wp-easycart' ),
						'block_ask' => __( 'Block this shopper? They will only ever see the declined message.', 'wp-easycart' ),
						/* translators: 1: rows shown, 2: total rows */
						'showing'   => __( 'Showing %1$d of %2$d', 'wp-easycart' ),
					),
				)
			);
		}

		/* ---- Saving ---- */

		public static function init() {
			add_action( 'wp_ajax_ecv2_setup_protection', array( __CLASS__, 'ajax' ) );
			add_action( 'admin_post_wp_easycart_setup_protection_fix', array( __CLASS__, 'fix' ) );
		}

		/**
		 * One change from a card.
		 *
		 * @param string $do      What to do.
		 * @param string $value   Its value.
		 * @param string $message What the answer says ( changed in place ).
		 * @param array  $extra   More for the answer ( changed in place ).
		 * @return string|WP_Error
		 */
		private static function apply( $do, $value, &$message, &$extra ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() ( AJAX ) or check_admin_referer() ( fix ) runs first.
			switch ( $do ) {
				case 'set':
					$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
					if ( ! in_array( $key, self::DRAWN, true ) || in_array( $key, array( self::P . 'turnstile_site_key', self::P . 'turnstile_secret_key' ), true ) ) {
						return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
					}
					if ( in_array( $key, array( self::P . 'allow_list', self::P . 'block_list' ), true ) ) {
						$value = isset( $_POST['value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['value'] ) ) : '';
					}
					return self::save_field( self::PAGE, $key, $value );
				case 'keys':
					$site   = isset( $_POST['site'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['site'] ) ) ) : '';
					$secret = self::secret_posted( 'secret' );
					if ( '' === $site ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'Enter the site key.', 'wp-easycart' ) );
					}
					if ( '' === $secret && '' === trim( (string) get_option( self::P . 'turnstile_secret_key' ) ) ) {
						return new WP_Error( 'wp_easycart_setup_value', __( 'Enter the secret key.', 'wp-easycart' ) );
					}
					$done = self::save_field( self::PAGE, self::P . 'turnstile_site_key', $site );
					if ( ! is_wp_error( $done ) && '' !== $secret ) {
						$done = self::save_field( self::PAGE, self::P . 'turnstile_secret_key', $secret );
					}
					if ( is_wp_error( $done ) ) {
						return $done;
					}
					$extra['site_key'] = (string) wp_easycart_checkout_guard::site_key();
					$message           = __( 'Keys saved. Now test them.', 'wp-easycart' );
					return '';
				case 'extra':
					if ( 'on' === $value ) {
						wp_easycart_checkout_guard::start_attack( true );
						$message = __( 'Extra checks are on for every shopper.', 'wp-easycart' );
					} elseif ( 'off' === $value ) {
						wp_easycart_checkout_guard::end_attack( true );
						$message = __( 'Extra checks are off.', 'wp-easycart' );
					} elseif ( 'hold' === $value ) {
						wp_easycart_checkout_guard::hold_attack();
						$message = __( 'Extra checks stay on for 24 hours.', 'wp-easycart' );
					} else {
						return new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
					}
					return '';
				case 'action':
					$out = null;
					if ( 'test_alert' === $value ) {
						$out = wp_easycart_admin_checkout_protection::action_test_alert();
					} elseif ( 'reset' === $value ) {
						$out = wp_easycart_admin_checkout_protection::action_reset();
					} elseif ( 'clear_pauses' === $value ) {
						$out = wp_easycart_admin_checkout_protection::action_clear_pauses();
					}
					if ( null === $out ) {
						return new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
					}
					if ( is_wp_error( $out ) ) {
						return $out;
					}
					$message = is_array( $out ) ? (string) $out['message'] : (string) $out;
					return '';
				case 'block':
					$display = isset( $_POST['display'] ) ? sanitize_text_field( wp_unslash( $_POST['display'] ) ) : '';
					if ( ! wp_easycart_checkout_guard::block_key( $value, $display ) ) {
						return new WP_Error( 'wp_easycart_setup_do', __( 'That shopper could not be blocked.', 'wp-easycart' ) );
					}
					$message = __( 'Added to the block list.', 'wp-easycart' );
					return '';
				case 'unpause':
					$parts = explode( ':', $value, 2 );
					if ( 2 !== count( $parts ) || ! wp_easycart_checkout_guard::clear_key( $parts[0], $parts[1] ) ) {
						return new WP_Error( 'wp_easycart_setup_do', __( 'That pause could not be cleared.', 'wp-easycart' ) );
					}
					$message = __( 'Unpaused.', 'wp-easycart' );
					return '';
				case 'test':
					delete_transient( 'wpec_cp_provider_down' );
					$result = wp_easycart_checkout_guard::verify_token( $value );
					if ( 'pass' !== $result ) {
						return new WP_Error( 'wp_easycart_setup_test', 'unavailable' === $result ? __( 'The provider refused the secret key, or could not be reached. Check the secret key belongs to this site key, then save and test again.', 'wp-easycart' ) : __( 'The check did not pass. Try the test again.', 'wp-easycart' ) );
					}
					update_option(
						'wp_easycart_checkout_protection_keys_ok',
						array(
							'site' => wp_easycart_checkout_guard::site_key(),
							'time' => time(),
						),
						false
					);
					$message = __( 'The keys work. Your shoppers will be able to pass the check.', 'wp-easycart' );
					return '';
				case 'activity':
					$filter  = isset( $_POST['filter'] ) ? sanitize_key( wp_unslash( $_POST['filter'] ) ) : 'all';
					$offset  = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
					$page    = wp_easycart_checkout_guard::activity( $filter, 25, $offset );
					$extra   = array(
						'html'  => wp_easycart_admin_checkout_protection::activity_rows( $page['rows'] ),
						'shown' => $offset + count( $page['rows'] ),
						'total' => (int) $page['total'],
					);
					$message = '';
					return '';
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
		}

		/** AJAX ecv2_setup_protection. */
		public static function ajax() {
			ecv2_setup_guard();
			self::declaration();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- ecv2_setup_guard() checks the nonce and capability above.
			$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$message = __( 'Saved.', 'wp-easycart' );
			$extra   = array();
			$done    = self::apply( $do, $value, $message, $extra );
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-protection' );
			}
			if ( class_exists( 'wp_easycart_checkout_guard' ) ) {
				wp_easycart_checkout_guard::flush_settings();
			}
			if ( is_wp_error( $done ) ) {
				wp_send_json_error( array( 'message' => $done->get_error_message() ) );
			}
			$out = array_merge( array( 'message' => $message ), $extra );
			if ( is_string( $done ) && '' !== $done ) {
				$out['warning'] = $done;
			}
			wp_send_json_success( $out );
		}

		/** A Worth a look fix ( admin-post with a nonce ): does it, then back to this page. */
		public static function fix() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_settings' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own roles register this capability.
				wp_die( esc_html__( 'Permission denied.', 'wp-easycart' ) );
			}
			$fix = isset( $_GET['fix'] ) ? sanitize_key( wp_unslash( $_GET['fix'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is named for the fix and checked on the next line.
			check_admin_referer( 'wp-easycart-setup-protection-fix-' . $fix );
			self::declaration();
			$done    = new WP_Error( 'wp_easycart_setup_do', __( 'Nothing to do.', 'wp-easycart' ) );
			$message = '';
			if ( 'standard' === $fix ) {
				$done    = self::save_field( self::PAGE, self::P . 'level', 'standard' );
				$message = __( 'Protection is on at Standard.', 'wp-easycart' );
			} elseif ( 'alerts' === $fix ) {
				$done    = self::save_field( self::PAGE, self::P . 'alerts', '1' );
				$message = __( 'You’ll get an email when an attack starts and ends.', 'wp-easycart' );
			}
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::commit( 'setup-protection' );
			}
			if ( class_exists( 'wp_easycart_checkout_guard' ) ) {
				wp_easycart_checkout_guard::flush_settings();
			}
			if ( ! is_wp_error( $done ) && '' !== $message ) {
				set_transient( 'wpec_setup_protection_done_' . get_current_user_id(), $message, 120 );
			}
			wp_safe_redirect( add_query_arg( 'pr_done', is_wp_error( $done ) ? 'failed' : $fix, admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . self::PAGE ) ) );
			exit;
		}

		/** What a fix said, once ( the page's script shows it ). */
		public static function done_message() {
			$key     = 'wpec_setup_protection_done_' . get_current_user_id();
			$message = (string) get_transient( $key );
			if ( '' !== $message ) {
				delete_transient( $key );
			}
			return $message;
		}
	}

	wp_easycart_admin_setup_protection::init();

endif;
