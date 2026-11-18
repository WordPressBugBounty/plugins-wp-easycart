<?php
/**
 * WP EasyCart Admin — one area of Store setup ( 6.0.7, guided setup ).
 *
 * An area ( products, shipping, tax, payments, checkout and accounts, emails and documents, the storefront ) says in one sentence
 * what the store does now, worked out from its settings each time ( never stored: D3 ), and lists the real problems worth a look.
 * An area with a setup page ( has_page() ) also draws the page's own body ( questions, steps, preview ), names the settings its
 * Fine-tune shows and links the settings pages that hold the rest.
 *
 * Areas are registered through filter wp_easycart_setup_areas ( slug => instance ); an extension may add one or replace a built-in.
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_setup_area' ) ) :

	abstract class wp_easycart_admin_setup_area {

		/** The area's slug ( setup-<slug> is its page ). */
		abstract public function slug();

		/** Its name, as the overview and the page heading say it. */
		abstract public function title();

		/**
		 * What the store does now.
		 *
		 * @return array status ( ready | attention | todo | off | own ), sentence, lines ( more sentences ), action ( label, url )
		 */
		abstract public function summary();

		/** Where the overview lists it: first_sale | how_buy | storefront. */
		public function stage() {
			return 'first_sale';
		}

		/** Its place in its stage, lowest first. */
		public function order() {
			return 50;
		}

		/** An icon from wp_easycart_admin_settings_icons. */
		public function icon() {
			return 'sliders';
		}

		/** The settings group whose sidebar list the setup page leads ( '' = none ). */
		public function group() {
			return '';
		}

		/** Its place in its sidebar group, lowest first ( 6.0.7: a setup page leads its group, so 1 ). */
		public function nav_order() {
			return 1;
		}

		/**
		 * The area this one is a part of ( 6.0.7: Rates and Carriers & labels are Shipping's ), '' for none: a part has its own page, and
		 * the overview, Store Status and the assistant's overview list only the area it belongs to.
		 *
		 * @return string Area slug.
		 */
		public function parent() {
			return '';
		}

		/** Whether the area has a setup page of its own. */
		public function has_page() {
			return false;
		}

		/** Its name in the sidebar's settings list. */
		public function nav_title() {
			/* translators: %s: area name, such as Shipping */
			return sprintf( __( '%s setup', 'wp-easycart' ), $this->title() );
		}

		/** One sentence under the page heading. */
		public function description() {
			return '';
		}

		/** Where the overview's Open button goes: the setup page, else the settings that hold the area. */
		public function url() {
			return $this->has_page() ? admin_url( 'admin.php?page=wp-easycart-settings&subpage=setup-' . $this->slug() ) : admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' );
		}

		/**
		 * Real problems worth a look ( each may be put aside with Not now and brought back ).
		 *
		 * @return array list of array( id, signature ( changes when the problem changes ), tone ( warn | bad | info ), title, text,
		 *               fix_label, fix_url )
		 */
		public function worth() {
			return array();
		}

		/**
		 * Worth a look items this area's own page leaves out, because the page already leads with them ( 6.0.7: Email's troubleshooting
		 * card ). They still show on the Settings home and wherever every area is listed.
		 *
		 * @return array Item ids.
		 */
		public function page_hides_worth() {
			return array();
		}

		/** The page's own body: questions, steps ( has_page() only ). */
		public function render_page() {}

		/** The customer preview beside the body ( has_page() only; nothing printed = no preview column ). */
		public function render_preview() {}

		/**
		 * A declared settings page this area's page is drawn in place of, at that page's own address ( 6.0.7: Store details ), '' for
		 * none.
		 *
		 * @return string Settings page slug.
		 */
		public function page_slug() {
			return '';
		}

		/**
		 * The breadcrumb's second link ( null = Store setup on the Settings home ). 6.0.8 ( #805 ): a page drawn in place of a
		 * settings page ( page_slug() ) names that page's Settings group, as the sidebar does ( Email read Store setup ).
		 *
		 * @return array|null label, url
		 */
		public function crumb() {
			$page = $this->page_slug();
			if ( '' === $page || ! class_exists( 'wp_easycart_admin_settings_home' ) || ! method_exists( 'wp_easycart_admin_settings_home', 'group_of' ) ) {
				return null;
			}
			$group = wp_easycart_admin_settings_home::group_of( $page );
			if ( empty( $group['label'] ) || empty( $group['slug'] ) ) {
				return null;
			}
			return array(
				'label' => $group['label'],
				'url'   => admin_url( 'admin.php?page=wp-easycart-settings&subpage=home' ) . '#ecst-group-' . $group['slug'],
			);
		}

		/**
		 * Whether the page draws a setting of its declared page ( page_slug() ): a search result for one it doesn't draw opens the
		 * declared page itself ( wp_easycart_admin_setup::wants_all_settings() ).
		 *
		 * @since 6.0.7
		 * @param string $key Setting key.
		 * @return bool
		 */
		public function draws_key( $key ) {
			return true;
		}

		/**
		 * Settings of the page's declared page ( page_slug() ) that another setup page draws ( Checkout's guest checkout is on Accounts ):
		 * a link to one ( the admin search ) opens the page that borrows it ( wp_easycart_admin_setup::drawn_on() ).
		 *
		 * @since 6.0.7
		 * @return array Setting keys.
		 */
		public function lent_keys() {
			return array();
		}

		/**
		 * Settings another page declares that this page draws: key => the declaring page's slug.
		 *
		 * @since 6.0.7
		 * @return array
		 */
		public function borrowed_keys() {
			return array();
		}

		/** Buttons beside the page heading ( has_page() only ). */
		public function print_header_actions() {}

		/** What follows the page heading, above the summary ( 6.0.7: the shipping pages' tabs ). */
		public function print_header_after() {}

		/**
		 * The settings the page's Fine-tune draws, from one declared settings page.
		 *
		 * @return array page ( settings page slug ), keys ( setting keys ), empty ( text when none apply )
		 */
		public function fine_tune() {
			return array(
				'page'  => '',
				'keys'  => array(),
				'empty' => '',
			);
		}

		/**
		 * The way the area works now, in one word, for the check-in ( D16 ): '' when the area has no ways.
		 *
		 * @return string
		 */
		public function snapshot_way() {
			return '';
		}

		/**
		 * The settings pages that hold the rest ( All settings ).
		 *
		 * @return array list of array( label, url, desc )
		 */
		public function all_settings() {
			return array();
		}

		/**
		 * Settings pages whose changes show in the page's Recent changes ( besides its own setup saves ).
		 *
		 * @return array Page slugs.
		 */
		public function history_pages() {
			$fine = $this->fine_tune();
			return '' !== $fine['page'] ? array( $fine['page'] ) : array();
		}

		/** Its own scripts and styles ( admin_enqueue_scripts, on its page only ). */
		public function enqueue() {}

		/**
		 * A one-line description for support ( Store Status ): the summary sentence by default.
		 *
		 * @return string
		 */
		public function support_line() {
			$summary = $this->summary();
			return isset( $summary['sentence'] ) ? (string) $summary['sentence'] : '';
		}

		/* ---- Helpers for areas ---- */

		/**
		 * One step of a setup page.
		 *
		 * @param string $key   Key ( the step's id is ecsu_step_<key> ).
		 * @param string $state done | todo | warn | optional.
		 * @param string $title Title.
		 * @param string $text  One sentence.
		 * @param string $html  The fix in place, escaped.
		 * @return array
		 */
		protected function step( $key, $state, $title, $text = '', $html = '' ) {
			return array(
				'key'   => $key,
				'state' => $state,
				'title' => $title,
				'text'  => $text,
				'html'  => $html,
			);
		}

		/**
		 * A card of steps, each a live check with its fix in place ( 6.0.7, Matt's review: the card reads at a glance ). The head shows
		 * how many are done in words and as a bar; a step to do ( todo ) or one that needs attention ( warn ) is a tinted panel, the
		 * first of them marked ecsu-step-next; done and optional steps are quiet rows. Each step keeps class "ecsu-step … is-<state>"
		 * ( its state the only is- class, last, right before the id ), id ecsu_step_<key> and b.ecsu-step-title ( setup-v2.js puts
		 * the focus back on it after a redraw ).
		 *
		 * @param string $id    The card's id.
		 * @param string $title Heading.
		 * @param array  $steps Steps ( step() ).
		 */
		protected function print_steps_card( $id, $title, $steps ) {
			if ( ! $steps ) {
				return;
			}
			$steps  = array_values( $steps );
			$total  = count( $steps );
			$done   = 0;
			$next   = -1;
			$states = array(
				'done'     => __( 'Done', 'wp-easycart' ),
				'todo'     => __( 'To do', 'wp-easycart' ),
				'warn'     => __( 'Needs attention', 'wp-easycart' ),
				'optional' => __( 'Optional', 'wp-easycart' ),
			);
			foreach ( $steps as $i => $step ) {
				if ( in_array( $step['state'], array( 'done', 'optional' ), true ) ) {
					++$done;
				} elseif ( $next < 0 ) {
					$next = $i;
				}
			}
			if ( 1 === $total ) {
				/* 6.0.7 ( Matt: a tax service's one step left a tall, mostly empty card ): one step is one row, without a count. */
				$step  = $steps[0];
				$state = isset( $states[ $step['state'] ] ) ? $step['state'] : 'todo';
				echo '<section class="ecsu-card ecsu-steps-card ecsu-steps-one' . ( 'todo' !== $state && 'warn' !== $state ? ' ecsu-steps-complete' : '' ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '_title' ) . '">';
				echo '<div class="ecsu-step is-' . esc_attr( $state ) . '" id="ecsu_step_' . esc_attr( $step['key'] ) . '">';
				echo '<span class="ecsu-step-mark" aria-hidden="true">' . ( 'done' === $state ? '<svg viewBox="0 0 16 16" width="14" height="14" focusable="false"><path d="M3.5 8.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>' : '1' ) . '</span>';
				echo '<div class="ecsu-step-body"><div class="ecsu-step-head"><h2 class="ecsu-step-title" id="' . esc_attr( $id . '_title' ) . '"><span class="screen-reader-text">' . esc_html( $title ) . ': </span>' . esc_html( $step['title'] ) . '</h2>';
				if ( 'done' !== $state ) {
					echo '<span class="ecsu-step-state is-' . esc_attr( $state ) . '">' . esc_html( $states[ $state ] ) . '</span>';
				}
				echo '</div>';
				if ( '' !== (string) $step['text'] ) {
					echo '<p class="ecsu-step-text">' . esc_html( $step['text'] ) . '</p>';
				}
				echo '</div>';
				if ( '' !== (string) $step['html'] ) {
					echo '<div class="ecsu-step-fix">' . $step['html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each area builds its steps' html with every value escaped.
				}
				echo '</div></section>';
				return;
			}
			echo '<section class="ecsu-card ecsu-steps-card' . ( $done === $total ? ' ecsu-steps-complete' : '' ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '_title' ) . '">';
			echo '<div class="ecsu-card-head ecsu-steps-head"><div class="ecsu-steps-head-t"><h2 id="' . esc_attr( $id . '_title' ) . '">' . esc_html( $title ) . '</h2>';
			echo '<p>' . esc_html( $done === $total ? __( 'All set. Each step checks itself, so anything that changes shows up here.', 'wp-easycart' ) : __( 'Each step checks itself as you go.', 'wp-easycart' ) ) . '</p></div>';
			/* translators: 1: steps done, 2: steps */
			echo '<div class="ecsu-steps-progress"><span class="ecsu-steps-count">' . wp_kses( sprintf( __( '<b>%1$s</b> of %2$s done', 'wp-easycart' ), number_format_i18n( $done ), number_format_i18n( $total ) ), array( 'b' => array() ) ) . '</span>';
			echo '<span class="ecsu-steps-bar" aria-hidden="true"><span style="width:' . esc_attr( (string) round( 100 * $done / $total ) ) . '%"></span></span></div></div><ol class="ecsu-steps">';
			foreach ( $steps as $i => $step ) {
				$state = isset( $states[ $step['state'] ] ) ? $step['state'] : 'todo';
				echo '<li class="ecsu-step' . ( $i === $next ? ' ecsu-step-next' : '' ) . ' is-' . esc_attr( $step['state'] ) . '" id="ecsu_step_' . esc_attr( $step['key'] ) . '">';
				echo '<span class="ecsu-step-mark" aria-hidden="true">' . ( 'done' === $state ? '<svg viewBox="0 0 16 16" width="14" height="14" focusable="false"><path d="M3.5 8.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>' : esc_html( number_format_i18n( $i + 1 ) ) ) . '</span>';
				echo '<div class="ecsu-step-body"><div class="ecsu-step-head"><b class="ecsu-step-title">' . esc_html( $step['title'] ) . '</b>';
				if ( 'done' === $state ) {
					echo '<span class="screen-reader-text">' . esc_html( $states['done'] ) . '</span>';
				} else {
					echo '<span class="ecsu-step-state is-' . esc_attr( $state ) . ( 'optional' === $state ? ' ecsu-step-opt' : '' ) . '">' . esc_html( $states[ $state ] ) . '</span>';
				}
				echo '</div>';
				if ( '' !== (string) $step['text'] ) {
					echo '<p class="ecsu-step-text">' . esc_html( $step['text'] ) . '</p>';
				}
				if ( '' !== (string) $step['html'] ) {
					echo '<div class="ecsu-step-fix">' . $step['html'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each area builds its steps' html with every value escaped.
				}
				echo '</div></li>';
			}
			echo '</ol></section>';
		}

		/**
		 * The plan chip's words for a way ( '' = Free ).
		 *
		 * @param string $plan '' | pro | premium.
		 * @return string
		 */
		protected function plan_words( $plan ) {
			if ( '' === $plan ) {
				return __( 'Free', 'wp-easycart' );
			}
			return class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'premium' === $plan ? 'premium' : 'pro' ) : ucfirst( $plan );
		}

		/**
		 * The words on a Pro way's button: the trial first on Free stores.
		 *
		 * @return string
		 */
		protected function pro_button_words() {
			if ( class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'offers_trial' ) && wp_easycart_admin_edition::offers_trial() ) {
				return __( 'Try Pro free', 'wp-easycart' );
			}
			return __( 'See plans', 'wp-easycart' );
		}

		/**
		 * What stops a plan's way being chosen: '' ( nothing ), pro ( a plan ), update ( a newer WP EasyCart PRO ).
		 *
		 * @param string $min_version The WP EasyCart PRO it needs ( '' = any ).
		 * @return string
		 */
		protected function pro_lock( $min_version = '' ) {
			$gate = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate( '' !== $min_version ? array( 'min_version' => $min_version ) : array() ) : array( 'state' => 'upsell' );
			if ( 'enabled' === $gate['state'] ) {
				return '';
			}
			return ( 'update' === $gate['state'] ) ? 'update' : 'pro';
		}

		/**
		 * What stops a Premium extension's way: '' ( on ), activate ( installed, off ), get ( not installed ).
		 *
		 * @param string $slug Extensions catalog slug.
		 * @return string
		 */
		protected function extension_lock( $slug ) {
			if ( ! class_exists( 'wp_easycart_admin_extensions' ) ) {
				return 'get';
			}
			if ( wp_easycart_admin_extensions::is_active( $slug ) ) {
				return '';
			}
			return '' !== wp_easycart_admin_extensions::installed( $slug ) ? 'activate' : 'get';
		}


		/**
		 * Money in the store's format.
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		protected function money( $amount ) {
			return function_exists( 'wp_easycart_admin_money_text' ) ? wp_strip_all_tags( wp_easycart_admin_money_text( (float) $amount ) ) : number_format_i18n( (float) $amount, 2 );
		}

		/**
		 * The store's money format ( wp_easycart_admin_money_format() ): symbol, before, decimals, dec, group.
		 *
		 * @return array
		 */
		public static function money_format() {
			$format = function_exists( 'wp_easycart_admin_money_format' ) ? (array) wp_easycart_admin_money_format() : array();
			return wp_parse_args(
				$format,
				array(
					'symbol'   => '$',
					'before'   => 1,
					'decimals' => 2,
					'dec'      => '.',
					'group'    => ',',
				)
			);
		}

		/**
		 * An amount box in the store's money ( 6.0.7, Matt: "clear entry of a currency amount" ): the symbol on the side the store writes
		 * it, the amount with the store's decimal mark.
		 *
		 * @param string $id          The input's id.
		 * @param float  $amount      The amount saved ( 0 = none ).
		 * @param string $label       What it is, for screen readers.
		 * @param string $placeholder Shown while empty.
		 * @param string $name        The input's name ( forms ).
		 * @return string HTML.
		 */
		protected function money_field( $id, $amount, $label, $placeholder = '', $name = '' ) {
			$f      = self::money_format();
			$value  = (float) $amount > 0 ? number_format( (float) $amount, max( 0, (int) $f['decimals'] ), (string) $f['dec'], '' ) : '';
			$symbol = '<span class="ecsu-money-sym" aria-hidden="true">' . esc_html( (string) $f['symbol'] ) . '</span>';
			$input  = '<input type="text" inputmode="decimal" autocomplete="off" class="ecsu-in ecsu-money-in" id="' . esc_attr( $id ) . '"' . ( '' !== $name ? ' name="' . esc_attr( $name ) . '"' : '' ) . ' value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" aria-label="' . esc_attr( $label . ' ( ' . wp_strip_all_tags( (string) $f['symbol'] ) . ' )' ) . '">';
			return '<span class="ecsu-money' . ( $f['before'] ? '' : ' is-after' ) . '">' . ( $f['before'] ? $symbol . $input : $input . $symbol ) . '</span>';
		}

		/** What a saved secret's box holds: dots in a password box, never the secret ( secret_field() ). */
		const SECRET_MASK = '••••••••••••••••';

		/**
		 * A secret key's box ( 6.0.7, Matt: a saved secret should show as a password does ): a saved one shows as dots; a click empties
		 * the box to type a new one and leaving it empty puts the dots back ( setup-v2.js, input[data-ecsu-secret] ). The secret itself is
		 * never printed; what the box sends is read through secret_posted() or window.ecsu.secret().
		 *
		 * @param string $id    The input's id.
		 * @param bool   $saved Whether a secret is saved.
		 * @param string $label The words above it.
		 * @param string $attrs More attributes for the label ( escaped by the caller ).
		 * @return string HTML.
		 */
		protected static function secret_field( $id, $saved, $label, $attrs = '' ) {
			$mask = $saved ? self::SECRET_MASK : '';
			$help = $id . '_help';
			$out  = '<label class="ecsd2-field"' . $attrs . '><span class="ecsd2-label">' . esc_html( $label ) . '</span>';
			$out .= '<input type="password" class="ecsd2-input ecsu-secret" id="' . esc_attr( $id ) . '" value="' . esc_attr( $mask ) . '" data-ecsu-secret="' . esc_attr( $mask ) . '"' . ( $saved ? ' aria-describedby="' . esc_attr( $help ) . '"' : '' ) . ' autocomplete="new-password" spellcheck="false" data-lpignore="true" data-1p-ignore="true" data-bwignore="true" data-form-type="other" />';
			if ( $saved ) {
				$out .= '<span class="ecsd2-help ecsu-secret-help" id="' . esc_attr( $help ) . '">' . esc_html__( 'Saved. Click the box to type a new one.', 'wp-easycart' ) . '</span>';
			}
			return $out . '</label>';
		}

		/**
		 * A secret posted from a secret_field(): '' for none, and for the box's own dots ( the page sent them without its script ).
		 *
		 * @param string $key The POST key.
		 * @return string
		 */
		protected static function secret_posted( $key ) {
			$value = isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read inside the caller's own checked request ( ecv2_setup_guard() ).
			return self::SECRET_MASK === $value ? '' : $value;
		}

		/**
		 * An amount typed in the store's money read as a number: the symbol, spaces and the thousands mark taken out, either decimal mark
		 * read when it ends the amount with one or two digits ( 25,50 on a store that writes 25.50 ).
		 *
		 * @param string $raw Typed.
		 * @return float|null 0 for nothing typed, null for something that is not an amount.
		 */
		public static function parse_money( $raw ) {
			$f   = self::money_format();
			$raw = trim( str_replace( array( (string) $f['symbol'], "\xc2\xa0", ' ', "'" ), '', (string) $raw ) );
			if ( '' === $raw ) {
				return 0.0;
			}
			$dec   = ',' === (string) $f['dec'] ? ',' : '.';
			$other = ',' === $dec ? '.' : ',';
			if ( false === strpos( $raw, $dec ) && preg_match( '/' . preg_quote( $other, '/' ) . '\d{1,2}$/', $raw ) && 1 === substr_count( $raw, $other ) ) {
				$raw = str_replace( $other, '.', $raw );
			} else {
				$raw = str_replace( array( $other, $dec ), array( '', '.' ), $raw );
			}
			return is_numeric( $raw ) && (float) $raw >= 0 ? (float) $raw : null;
		}

		/**
		 * Items joined as a sentence: "A", "A and B", "A, B and C".
		 *
		 * @param array $items Words.
		 * @return string
		 */
		protected function join( $items ) {
			$items = array_values( array_filter( array_map( 'strval', (array) $items ), 'strlen' ) );
			$count = count( $items );
			if ( 0 === $count ) {
				return '';
			}
			if ( 1 === $count ) {
				return $items[0];
			}
			$last = array_pop( $items );
			/* translators: 1: a list such as "USPS, UPS", 2: the last item */
			return sprintf( __( '%1$s and %2$s', 'wp-easycart' ), implode( _x( ', ', 'list separator', 'wp-easycart' ), $items ), $last );
		}

		/**
		 * Whether the page or the section that declares a setting is locked by the store's plan ( the settings engine's save checks all
		 * three; a field in a Pro section has no lock of its own ).
		 *
		 * @since 6.0.7
		 * @param string $page Settings page slug.
		 * @param string $key  Option.
		 * @return bool
		 */
		protected static function container_locked( $page, $key ) {
			$decl = wp_easycart_admin_settings_registry::page( $page );
			if ( ! $decl ) {
				return false;
			}
			if ( wp_easycart_admin_settings_registry::is_locked( $decl ) ) {
				return true;
			}
			foreach ( (array) $decl['sections'] as $section ) {
				if ( isset( $section['fields'][ $key ] ) ) {
					return wp_easycart_admin_settings_registry::is_locked( $section );
				}
			}
			return false;
		}

		/**
		 * Write one declared setting through the settings engine, noted for Recent changes ( the caller commits the batch with its
		 * own source ). A setting the store's plan locks ( its field, section or page ) is refused: apply_value() does not check locks.
		 *
		 * @since 6.0.7
		 * @param string $page  Settings page slug that declares it.
		 * @param string $key   Option.
		 * @param mixed  $value Value.
		 * @return true|WP_Error
		 */
		public static function write_setting( $page, $key, $value ) {
			if ( ! class_exists( 'wp_easycart_admin_settings_registry' ) || ! class_exists( 'wp_easycart_admin_settings_page_v2' ) ) {
				return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
			}
			$field = wp_easycart_admin_settings_registry::field( $page, $key );
			if ( ! $field ) {
				return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
			}
			if ( wp_easycart_admin_settings_registry::is_locked( $field ) || self::container_locked( $page, $key ) ) {
				return new WP_Error( 'wp_easycart_setup_locked', __( 'Your plan doesn’t include that yet.', 'wp-easycart' ) );
			}
			$field  = array_merge( $field, array( 'key' => $key ) );
			$before = wp_easycart_admin_settings_registry::value( $field );
			$text   = wp_easycart_admin_settings_registry::value_text( $field );
			$done   = wp_easycart_admin_settings_page_v2::apply_value( $page, $key, $value );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			if ( class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'page'     => $page,
						'key'      => $key,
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
			return true;
		}

		/**
		 * One declared setting from a raw value ( Store details, Products ): sanitized by its declaration, written through write_setting()
		 * only when it changed, noted for Recent changes.
		 *
		 * @since 6.0.7
		 * @param string $page Settings page slug that declares it.
		 * @param string $key  Option.
		 * @param mixed  $raw  Value as posted.
		 * @return string|WP_Error The field's save warning ( '' for none ), or why it was refused.
		 */
		public static function save_field( $page, $key, $raw ) {
			$field = class_exists( 'wp_easycart_admin_settings_registry' ) ? wp_easycart_admin_settings_registry::field( $page, $key ) : null;
			if ( ! $field || 'html' === $field['type'] ) {
				return new WP_Error( 'wp_easycart_setup_key', __( 'That setting can’t be changed here.', 'wp-easycart' ) );
			}
			$field = array_merge( $field, array( 'key' => $key ) );
			$clean = wp_easycart_admin_settings_registry::sanitize( $field, $raw );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			if ( (string) wp_easycart_admin_settings_registry::value( $field ) === (string) $clean ) {
				return '';
			}
			$done = self::write_setting( $page, $key, $clean );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			return is_callable( $field['validate'] ) ? (string) call_user_func( $field['validate'], $clean, $field ) : '';
		}

		/**
		 * A settings page's address, deep-linked to a field when given.
		 *
		 * @param string $slug Settings page slug.
		 * @param string $key  Field key.
		 * @return string
		 */
		protected function settings_url( $slug, $key = '' ) {
			if ( class_exists( 'wp_easycart_admin_settings_registry' ) && wp_easycart_admin_settings_registry::has( $slug ) ) {
				return wp_easycart_admin_settings_registry::page_url( $slug, $key );
			}
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=' . rawurlencode( $slug ) );
		}
	}

endif;
