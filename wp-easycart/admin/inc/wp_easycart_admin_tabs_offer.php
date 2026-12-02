<?php
/**
 * The WP EasyCart Tabs window ( 6.0.9 ): what the Tabs extension adds to the product sections every store has, opened from
 * Settings › Products › Product details and from the product editor's Product page line.
 *
 * Product details ( wp_easycart_product_sections ) are one set of sections for the whole store. WP EasyCart Tabs ( Premium )
 * gives each product tabs of its own, from blocks and industry templates, in ten styles. The window says so with a drawing and
 * a comparison, and ends with the store's next step ( wp_easycart_admin_extensions::next_step() ): Get or Upgrade to Premium
 * ( Free, a trial, Pro ), Renew ( a lapsed Premium license ), the install steps ( a Premium license without Tabs ), Activate,
 * Update, or Open Tabs settings.
 *
 * button() prints a button that opens it ( [data-ectb-open] ) and remembers the page needs it; print_dialog() prints the one
 * <dialog> at the foot of the page ( outside the parts a setup page draws again ). admin/js/tabs-offer-v2.js opens and closes it
 * and, on a store that shares usage data, counts an open as the upsell context ext_tabs.
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_tabs_offer' ) ) :

	/**
	 * The WP EasyCart Tabs window.
	 */
	class wp_easycart_admin_tabs_offer {

		/** The extension's catalog slug. */
		const SLUG = 'tabs';

		/**
		 * A button was printed: the page needs the window.
		 *
		 * @var bool
		 */
		private static $used = false;

		/** Hooks. */
		public static function init() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'admin_footer', array( __CLASS__, 'print_dialog' ) );
		}

		/** The screens that show the window: the product editor and Settings › Products. */
		private static function screen() {
			$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
			$subpage = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
			if ( 'wp-easycart-products' === $page && ( '' === $subpage || 'products' === $subpage ) && isset( $_GET['ec_admin_form_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is.
				return 'editor';
			}
			if ( 'wp-easycart-settings' === $page && 'products' === $subpage ) {
				return 'settings';
			}
			return '';
		}

		/** Whether the catalog offers Tabs on this site ( not while it is only coming ). */
		public static function available() {
			if ( ! class_exists( 'wp_easycart_admin_extensions' ) ) {
				return false;
			}
			$ext = wp_easycart_admin_extensions::get( self::SLUG );
			return $ext && 'coming' !== wp_easycart_admin_extensions::status( $ext );
		}

		/** Styles and script on the screens that show it. */
		public static function enqueue() {
			if ( '' === self::screen() || ! self::available() ) {
				return;
			}
			wp_enqueue_style( 'wp_easycart_admin_tabs_offer_css', plugins_url( 'wp-easycart/admin/css/tabs-offer-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp_easycart_admin_tabs_offer_js', plugins_url( 'wp-easycart/admin/js/tabs-offer-v2.js', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION, true );
		}

		/**
		 * A button that opens the window.
		 *
		 * @param string $where editor | settings ( counted with an open ).
		 * @param string $label The button's words ( '' = "See what Tabs adds" ).
		 * @param string $classes Classes.
		 * @return string HTML ( '' when the catalog does not offer Tabs ).
		 */
		public static function button( $where, $label = '', $classes = '' ) {
			if ( ! self::available() ) {
				return '';
			}
			self::$used = true;
			$label      = '' !== $label ? $label : __( 'See what Tabs adds', 'wp-easycart' );
			return '<button type="button" class="' . esc_attr( trim( 'ectb-open ' . $classes ) ) . '" data-ectb-open="' . esc_attr( sanitize_key( $where ) ) . '" aria-haspopup="dialog" aria-controls="ectb_dialog">' . esc_html( $label ) . '</button>';
		}

		/** The plan chip ( one look for every chip that names a plan ). */
		public static function chip() {
			$word = class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'premium' ) : __( 'Premium', 'wp-easycart' );
			return '<span class="ecv2-chip ecv2-chip-plan ectb-chip">' . esc_html( $word ) . '</span>';
		}

		/**
		 * Whether WP EasyCart Tabs draws the product page's area itself ( a style other than classic ), so the store's product details
		 * settings do not show there.
		 *
		 * @return bool
		 */
		public static function takes_over() {
			return class_exists( 'wp_easycart_admin_extensions' ) && wp_easycart_admin_extensions::is_active( self::SLUG ) && class_exists( 'wp_easycart_tabs' ) && method_exists( 'wp_easycart_tabs', 'is_takeover' ) && wp_easycart_tabs::is_takeover();
		}

		/** The window, once, at the foot of a page that printed a button. */
		public static function print_dialog() {
			if ( ! self::$used || ! self::available() ) {
				return;
			}
			$ext   = wp_easycart_admin_extensions::get( self::SLUG );
			$step  = wp_easycart_admin_extensions::next_step( self::SLUG );
			$state = $step ? $step['state'] : 'upgrade';
			$track = ( '1' === (string) get_option( 'ec_option_allow_tracking' ) ) ? wp_create_nonce( 'wp-easycart-ecv2-tracking' ) : '';
			$yes   = '<span class="ectb-yes"><svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false"><path d="M5 10.5l3.2 3.2L15 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="screen-reader-text">' . esc_html__( 'Yes', 'wp-easycart' ) . '</span></span>';
			$no    = '<span class="ectb-no" aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html__( 'No', 'wp-easycart' ) . '</span>';
			$icons = array(
				'designer'  => 'dashicons-layout',
				'templates' => 'dashicons-portfolio',
				'styles'    => 'dashicons-admin-appearance',
				'shared'    => 'dashicons-share-alt2',
			);
			?>
			<dialog class="ectb-dialog is-<?php echo esc_attr( $state ); ?>" id="ectb_dialog" aria-labelledby="ectb_title" aria-describedby="ectb_lede" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-track="<?php echo esc_attr( $track ); ?>">
				<div class="ectb-box">
					<button type="button" class="ectb-x" data-ectb-close aria-label="<?php esc_attr_e( 'Close', 'wp-easycart' ); ?>">&times;</button>
					<div class="ectb-hero">
						<div class="ectb-hero-text">
							<p class="ectb-kicker"><?php echo wp_easycart_admin_extensions::logo_html( $ext, 'ectb-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_html(). ?><span>WP EasyCart Tabs</span><?php echo self::chip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chip(). ?></p>
							<h2 class="ectb-title" id="ectb_title"><?php esc_html_e( 'Different tabs on each product', 'wp-easycart' ); ?></h2>
							<p class="ectb-lede" id="ectb_lede"><?php esc_html_e( 'Product details show the same sections on every product. WP EasyCart Tabs gives each product tabs of its own: a size chart on a shirt, a nutrition label on a coffee, a video tour of a cabin.', 'wp-easycart' ); ?></p>
						</div>
						<div class="ectb-art" aria-hidden="true">
							<div class="ectb-card">
								<b class="ectb-card-name"><?php esc_html_e( 'Linen shirt', 'wp-easycart' ); ?></b>
								<span class="ectb-card-tabs"><span><?php esc_html_e( 'Description', 'wp-easycart' ); ?></span><span class="is-on"><?php esc_html_e( 'Size chart', 'wp-easycart' ); ?></span><span><?php esc_html_e( 'Care', 'wp-easycart' ); ?></span></span>
								<span class="ectb-size">
									<span></span><b>S</b><b>M</b><b>L</b>
									<b><?php esc_html_e( 'Chest', 'wp-easycart' ); ?></b><span>36</span><span>40</span><span>44</span>
									<b><?php esc_html_e( 'Length', 'wp-easycart' ); ?></b><span>27</span><span>28</span><span>29</span>
								</span>
							</div>
							<div class="ectb-card is-second">
								<b class="ectb-card-name"><?php esc_html_e( 'House coffee', 'wp-easycart' ); ?></b>
								<span class="ectb-card-tabs is-pills"><span><?php esc_html_e( 'Description', 'wp-easycart' ); ?></span><span class="is-on"><?php esc_html_e( 'Nutrition', 'wp-easycart' ); ?></span><span><?php esc_html_e( 'Brewing', 'wp-easycart' ); ?></span></span>
								<span class="ectb-facts">
									<span><b><?php esc_html_e( 'Calories', 'wp-easycart' ); ?></b><span>5</span></span>
									<span><b><?php esc_html_e( 'Caffeine', 'wp-easycart' ); ?></b><span>95 mg</span></span>
									<span><b><?php esc_html_e( 'Sugar', 'wp-easycart' ); ?></b><span>0 g</span></span>
								</span>
							</div>
						</div>
					</div>

					<?php if ( ! empty( $ext['features'] ) ) : ?>
						<ul class="ectb-features">
							<?php foreach ( $ext['features'] as $key => $feature ) : ?>
								<?php
								if ( ! is_array( $feature ) || ! isset( $feature[0], $feature[1] ) ) {
									continue;
								}
								?>
								<li><span class="dashicons <?php echo esc_attr( isset( $icons[ $key ] ) ? $icons[ $key ] : 'dashicons-yes-alt' ); ?>" aria-hidden="true"></span><span><b><?php echo esc_html( $feature[0] ); ?></b> <?php echo esc_html( $feature[1] ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>

					<div class="ectb-compare-wrap">
						<table class="ectb-compare">
							<caption><?php esc_html_e( 'What you have and what Tabs adds', 'wp-easycart' ); ?></caption>
							<thead>
								<tr>
									<td></td>
									<th scope="col"><?php esc_html_e( 'Product details', 'wp-easycart' ); ?><small><?php esc_html_e( 'Included, the same on every product', 'wp-easycart' ); ?></small></th>
									<th scope="col" class="is-tabs">WP EasyCart Tabs<small><?php echo self::chip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in chip(). ?></small></th>
								</tr>
							</thead>
							<tbody>
								<tr><th scope="row"><?php esc_html_e( 'Description, specifications and reviews', 'wp-easycart' ); ?></th><td><?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td><td class="is-tabs"><?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td></tr>
								<tr><th scope="row"><?php esc_html_e( 'Tabs written for one product', 'wp-easycart' ); ?></th><td><?php echo $no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td><td class="is-tabs"><?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td></tr>
								<tr><th scope="row"><?php esc_html_e( 'Size charts, nutrition labels, FAQs, video and 30 more blocks', 'wp-easycart' ); ?></th><td><?php echo $no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td><td class="is-tabs"><?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td></tr>
								<tr><th scope="row"><?php esc_html_e( 'Ready-made tabs for 14 kinds of store', 'wp-easycart' ); ?></th><td><?php echo $no; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td><td class="is-tabs"><?php echo $yes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></td></tr>
								<tr><th scope="row"><?php esc_html_e( 'Looks to choose from', 'wp-easycart' ); ?></th><td><?php esc_html_e( '3', 'wp-easycart' ); ?></td><td class="is-tabs"><?php esc_html_e( '10, beside the photos too', 'wp-easycart' ); ?></td></tr>
								<tr><th scope="row"><?php esc_html_e( 'A section shared by a category', 'wp-easycart' ); ?></th><td><?php esc_html_e( 'With Pro', 'wp-easycart' ); ?></td><td class="is-tabs"><?php esc_html_e( 'By category or manufacturer', 'wp-easycart' ); ?></td></tr>
							</tbody>
						</table>
					</div>

					<div class="ectb-foot">
						<?php self::print_step( $ext, $step ); ?>
					</div>
				</div>
			</dialog>
			<?php
		}

		/**
		 * The window's foot: the store's next step.
		 *
		 * @param array      $ext  Catalog entry.
		 * @param array|null $step wp_easycart_admin_extensions::next_step().
		 */
		private static function print_step( $ext, $step ) {
			$state   = $step ? $step['state'] : 'upgrade';
			$action  = $step ? $step['action'] : array();
			$offer   = $step ? $step['offer'] : array( 'desc' => '' );
			$buttons = array();
			$docs    = array(
				'label'  => __( 'How Tabs works', 'wp-easycart' ),
				'url'    => $ext['docs'],
				'target' => '_blank',
			);
			if ( 'active' === $state ) {
				$lead = __( 'WP EasyCart Tabs is active.', 'wp-easycart' );
				$text = self::takes_over() ? __( 'It draws the product page\'s tabs in its own style. Add tabs in each product\'s editor.', 'wp-easycart' ) : __( 'Its classic style adds its tabs to your product details. Choose another style to draw them all its way.', 'wp-easycart' );
			} elseif ( 'update' === $state ) {
				$lead = __( 'Update WP EasyCart Tabs.', 'wp-easycart' );
				$text = (string) $ext['update_note'];
			} elseif ( 'activate' === $state ) {
				$lead = __( 'Tabs is installed but not active.', 'wp-easycart' );
				$text = __( 'Activate it, then choose a style and add tabs in each product\'s editor.', 'wp-easycart' );
			} elseif ( 'install' === $state ) {
				$lead = __( 'Tabs is included with your Premium license.', 'wp-easycart' );
				$text = '';
			} elseif ( 'renew' === $state ) {
				$lead = __( 'Tabs comes with Premium.', 'wp-easycart' );
				$text = (string) $offer['desc'];
			} else {
				$lead = __( 'Tabs comes with Premium.', 'wp-easycart' );
				$text = (string) $offer['desc'];
			}
			echo '<div class="ectb-step"><p class="ectb-step-lead"><b>' . esc_html( $lead ) . '</b>' . ( '' !== $text ? ' ' . esc_html( $text ) : '' ) . '</p>';
			if ( 'install' === $state ) {
				$route = $step['route'];
				echo '<ol class="ectb-steps">';
				if ( $route ) {
					echo '<li>' . esc_html( $route['label'] ) . '. <span>' . esc_html( $route['why'] ) . '</span></li>';
				}
				/* translators: %s: extension name. */
				echo '<li>' . esc_html( sprintf( __( 'Install %s.', 'wp-easycart' ), 'WP EasyCart Tabs' ) ) . '</li>';
				echo '<li>' . esc_html__( 'Choose a tab style, then add tabs in each product\'s editor.', 'wp-easycart' ) . '</li>';
				echo '</ol>';
				if ( $route ) {
					$action = array(
						'label'   => $route['label'],
						'url'     => $route['url'],
						'primary' => true,
					);
				}
			}
			if ( $step && ! $step['can'] && in_array( $state, array( 'install', 'activate', 'update' ), true ) ) {
				echo '<p class="ectb-step-note">' . esc_html__( 'Ask a site administrator to do this: your account can\'t add or change plugins.', 'wp-easycart' ) . '</p>';
				$action = array();
			}
			echo '</div>';
			if ( ! empty( $action['label'] ) ) {
				$buttons[] = $action;
			}
			if ( in_array( $state, array( 'upgrade', 'renew' ), true ) && class_exists( 'wp_easycart_admin_edition' ) && ( empty( $action['url'] ) || wp_easycart_admin_edition::PRICING_URL !== $action['url'] ) ) {
				$buttons[] = array(
					'label'  => __( 'Compare plans', 'wp-easycart' ),
					'url'    => wp_easycart_admin_edition::PRICING_URL,
					'target' => '_blank',
				);
			}
			if ( 'active' !== $state ) {
				$buttons[] = $docs;
			}
			echo '<div class="ectb-actions">';
			foreach ( $buttons as $i => $button ) {
				$blank = isset( $button['target'] ) && '_blank' === $button['target'];
				$class = ( 0 === $i && ! empty( $button['primary'] ) ) ? 'ectb-btn is-primary' : 'ectb-btn';
				echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $button['url'] ) . '"' . ( $blank ? ' target="_blank" rel="noopener noreferrer"' : '' ) . ( 0 === $i ? ' data-ectb-go="' . esc_attr( $state ) . '"' : '' ) . '>' . esc_html( $button['label'] ) . ( $blank ? '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span>' : '' ) . '</a>';
			}
			echo '<button type="button" class="ectb-btn is-quiet" data-ectb-close>' . esc_html__( 'Close', 'wp-easycart' ) . '</button>';
			echo '</div>';
		}
	}

	wp_easycart_admin_tabs_offer::init();

endif;
