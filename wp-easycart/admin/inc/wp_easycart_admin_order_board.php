<?php
/**
 * Orders › Kitchen display in WP EasyCart ( 6.0.8, the restaurant orders plan's Phase 2 ): the menu link, the page's styles and, without
 * WP EasyCart PRO's board, the locked preview ( wp_easycart_admin::show_order_board_locked_page(), upsell context order_board ).
 *
 * The board itself ( lanes, the chime, Accept, Ready, Picked up ) is WP EasyCart PRO's: it answers wp_easycart_admin_order_board_ready
 * and draws the page on wp_easycart_admin_order_board. Its styles ( admin/css/order-board-v2.css ) live here, so the locked preview
 * and the real board look the same.
 *
 * Off until the store switches it on ( wp_easycart_order_kitchen::display_on(), Settings › Checkout › Pickup scheduling › Use a kitchen
 * display; Matt: most stores never need it ): no menu link, and its address says it is off ( Switch it on, for people who change
 * settings ). Shown as "Kitchen display" since 6.0.8 ( the industry's word, kept apart from Orders ); code names stay order_board.
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_order_board' ) ) :

	/**
	 * The order board's page.
	 */
	class wp_easycart_admin_order_board {

		/** The styles' handle. */
		const STYLE = 'wp_easycart_order_board_v2';

		/** The admin-post action and nonce that switch the kitchen display on from its page. */
		const TURN_ON = 'wp_easycart_kitchen_display_on';

		/** Hook the styles. */
		public static function init() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
			add_action( 'admin_post_' . self::TURN_ON, array( __CLASS__, 'turn_on' ) );
		}

		/**
		 * Is the kitchen display switched on?
		 *
		 * @return bool
		 */
		public static function enabled() {
			return class_exists( 'wp_easycart_order_kitchen' ) && method_exists( 'wp_easycart_order_kitchen', 'display_on' ) && wp_easycart_order_kitchen::display_on();
		}

		/**
		 * May the signed-in person switch it on ( someone who changes settings )?
		 *
		 * @return bool
		 */
		public static function can_switch() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_settings' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own capability.
		}

		/** Where the switch is: Settings › Checkout, pointed out. */
		public static function settings_url() {
			return admin_url( 'admin.php?page=wp-easycart-settings&subpage=checkout&highlight=' . wp_easycart_order_kitchen::DISPLAY_OPTION );
		}

		/**
		 * Draw Orders › Kitchen display: WP EasyCart PRO's board ( or the Free plan's locked preview ) while it is on, else the page that says
		 * it is off. The locked preview shows whatever the switch says: a Free store cannot switch it on.
		 */
		public static function draw() {
			if ( self::pro_ready() && ! self::enabled() ) {
				self::print_off();
				return;
			}
			do_action( 'wp_easycart_admin_order_board' );
		}

		/** The page while the kitchen display is off. */
		public static function print_off() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kept for the address after switching on.
			$kitchen = isset( $_GET['kitchen'] ) && '1' === $_GET['kitchen'];
			?>
			<div class="ecv2-wrap ecob-page">
				<div class="ecv2-page-header">
					<div class="ecv2-page-header-left"><span class="dashicons dashicons-food ecv2-page-header-icon" aria-hidden="true"></span><h2 class="ecv2-page-title"><?php esc_html_e( 'Kitchen display', 'wp-easycart' ); ?></h2></div>
				</div>
				<div class="ecob-off" role="status">
					<span class="dashicons dashicons-food ecob-off-icon" aria-hidden="true"></span>
					<h3 class="ecob-off-title"><?php esc_html_e( 'The kitchen display is off', 'wp-easycart' ); ?></h3>
					<p class="ecob-off-text"><?php esc_html_e( 'Switched on, a tablet or screen in your kitchen shows new pickup orders, chimes until someone accepts them, and follows each order to ready and picked up. Most stores work from the orders list and never need it.', 'wp-easycart' ); ?></p>
					<?php if ( self::can_switch() ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ecob-off-actions">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::TURN_ON ); ?>" />
							<?php if ( $kitchen ) : ?>
								<input type="hidden" name="kitchen" value="1" />
							<?php endif; ?>
							<?php wp_nonce_field( self::TURN_ON ); ?>
							<button type="submit" class="ecv2-btn ecv2-btn-primary"><?php esc_html_e( 'Switch it on', 'wp-easycart' ); ?></button>
							<a class="ecv2-btn" href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'See the setting', 'wp-easycart' ); ?></a>
						</form>
					<?php else : ?>
						<p class="ecob-off-text"><?php esc_html_e( 'Ask your store’s manager to switch it on under Settings › Checkout › Pickup scheduling.', 'wp-easycart' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}

		/** The admin-post handler for Switch it on ( written through the settings engine, so Recent changes can undo it ), then the display. */
		public static function turn_on() {
			if ( ! self::can_switch() ) {
				wp_die( esc_html__( 'Permission denied.', 'wp-easycart' ), '', array( 'response' => 403 ) );
			}
			check_admin_referer( self::TURN_ON );
			$done = false;
			if ( class_exists( 'wp_easycart_admin_setup_area' ) && method_exists( 'wp_easycart_admin_setup_area', 'write_setting' ) ) {
				$done = wp_easycart_admin_setup_area::write_setting( 'checkout', wp_easycart_order_kitchen::DISPLAY_OPTION, '1' );
				if ( class_exists( 'wp_easycart_settings_history' ) ) {
					wp_easycart_settings_history::commit( 'settings' );
				}
			}
			if ( is_wp_error( $done ) && 'wp_easycart_setup_locked' === $done->get_error_code() ) {
				wp_die( esc_html( $done->get_error_message() ), '', array( 'response' => 403 ) );
			}
			if ( true !== $done ) {
				update_option( wp_easycart_order_kitchen::DISPLAY_OPTION, '1' );
			}
			$url = admin_url( 'admin.php?page=wp-easycart-orders&subpage=board' );
			if ( isset( $_POST['kitchen'] ) && '1' === $_POST['kitchen'] ) {
				$url = add_query_arg( 'kitchen', '1', $url );
			}
			wp_safe_redirect( $url );
			exit;
		}

		/**
		 * Is this the order board?
		 *
		 * @return bool
		 */
		public static function is_page() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed.
			return is_admin() && isset( $_GET['page'], $_GET['subpage'] ) && 'wp-easycart-orders' === $_GET['page'] && 'board' === $_GET['subpage'];
		}

		/**
		 * Does the Orders menu list the kitchen display: switched on, for someone who works with orders? Off ( every store until it is
		 * switched on ), the menu has no link; the setting is the way in.
		 *
		 * @return bool
		 */
		public static function shown() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_orders' ) && ! current_user_can( 'wpec_order_board' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own capabilities.
				return false;
			}
			/**
			 * List Orders › Kitchen display in the menu.
			 *
			 * @since 6.0.8
			 * @param bool $shown The kitchen display is switched on.
			 */
			return (bool) apply_filters( 'wp_easycart_admin_order_board_shown', self::enabled() );
		}

		/**
		 * Is WP EasyCart PRO's board here ( licensed, and new enough )?
		 *
		 * @return bool
		 */
		public static function pro_ready() {
			/**
			 * WP EasyCart PRO's order board is ready to draw.
			 *
			 * @since 6.0.8
			 * @param bool $ready False until WP EasyCart PRO answers.
			 */
			return (bool) apply_filters( 'wp_easycart_admin_order_board_ready', false );
		}

		/**
		 * Store Status ( D9 ): pickup orders nobody accepted in time on the kitchen display in the last 7 days, and those that arrived
		 * while no display was open for their location. Only while it is on and the store uses it.
		 */
		public static function store_status_rows() {
			$seen = get_option( 'wp_easycart_order_board_seen', array() );
			if ( empty( $seen ) || ! self::pro_ready() || ! self::enabled() ) {
				return;
			}
			$since  = time() - 7 * DAY_IN_SECONDS;
			$missed = array_filter(
				(array) get_option( 'wp_easycart_order_board_missed', array() ),
				function ( $entry ) use ( $since ) {
					return is_array( $entry ) && isset( $entry['at'] ) && (int) $entry['at'] >= $since;
				}
			);
			$closed = count(
				array_filter(
					$missed,
					function ( $entry ) {
						return empty( $entry['board_open'] );
					}
				)
			);
			$minutes = max( 0, (int) get_option( 'ec_option_order_board_alert_minutes', 3 ) );
			$url     = admin_url( 'admin.php?page=wp-easycart-orders&subpage=board' );
			if ( ! $missed ) {
				$state = 'success';
				$text  = 0 === $minutes ? __( 'Kitchen display: in use. Emails when nobody accepts an order are switched off ( Settings › Checkout › Pickup scheduling ).', 'wp-easycart' ) : __( 'Kitchen display: every pickup order in the last 7 days was accepted in time.', 'wp-easycart' );
			} else {
				$state = 'warning';
				/* translators: 1: number of orders, 2: minutes. */
				$text = sprintf( _n( 'Kitchen display: %1$d pickup order in the last 7 days waited more than %2$d minutes to be accepted.', 'Kitchen display: %1$d pickup orders in the last 7 days waited more than %2$d minutes to be accepted.', count( $missed ), 'wp-easycart' ), count( $missed ), $minutes );
				if ( $closed > 0 ) {
					/* translators: %d: number of orders. */
					$text .= ' ' . sprintf( _n( '%d arrived while no kitchen display was open for its location.', '%d arrived while no kitchen display was open for their location.', $closed, 'wp-easycart' ), $closed );
				}
			}
			echo '<div class="ec_status_' . esc_attr( $state ) . '"><div class="dashicons-before ' . esc_attr( 'success' === $state ? 'dashicons-yes' : 'dashicons-warning' ) . '"></div><span class="ec_status_label">' . esc_html( $text ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Open the kitchen display', 'wp-easycart' ) . '</a></span></div>';
		}

		/** The board's styles, on its page. */
		public static function enqueue() {
			if ( ! self::is_page() ) {
				return;
			}
			wp_enqueue_style( self::STYLE, plugins_url( 'wp-easycart/admin/css/order-board-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
		}

		/**
		 * Kitchen mode ( &kitchen=1 ): wp-admin's menus and bars hidden, so a tablet shows the board alone.
		 *
		 * @param string $classes Body classes.
		 * @return string
		 */
		public static function body_class( $classes ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display choice.
			if ( self::is_page() && isset( $_GET['kitchen'] ) && '1' === $_GET['kitchen'] && self::pro_ready() && self::enabled() ) {
				$classes .= ' wpec-kitchen';
			}
			return $classes;
		}
	}

	wp_easycart_admin_order_board::init();

endif;
