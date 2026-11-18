<?php
/**
 * Staff per location in wp-admin ( 6.0.8, the restaurant orders plan's 2d, D10 ): the "Works at" field on a person's WordPress
 * profile ( and Users › Add New ), the Kitchen staff role, the one gate that keeps a person to their locations' orders, and the Reports
 * tabs a limited person sees.
 *
 * The rule itself is wp_easycart_staff_locations ( core ).
 *
 * @package wp-easycart
 * @since 6.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_staff_locations' ) ) :

	/**
	 * Staff per location in wp-admin.
	 */
	class wp_easycart_admin_staff_locations {

		/** The profile field's nonce. */
		const NONCE = 'wp-easycart-works-at';

		/** The option recording that the Kitchen staff role was made ( its version ). */
		const ROLE_OPTION = 'wp_easycart_kitchen_role';

		/** The role's version: raise it to give the role new capabilities. */
		const ROLE_VERSION = 1;

		/** Reports tabs whose figures cannot follow a location ( carts, searches, subscriptions ). */
		const UNLOCATED_TABS = array( 'carts', 'searches', 'subscriptions' );

		/** Hook everything. */
		public static function init() {
			add_action( 'admin_init', array( __CLASS__, 'gate' ), 1 );
			add_action( 'admin_init', array( __CLASS__, 'make_role' ), 20 );
			add_action( 'show_user_profile', array( __CLASS__, 'profile_field' ), 30 );
			add_action( 'edit_user_profile', array( __CLASS__, 'profile_field' ), 30 );
			add_action( 'user_new_form', array( __CLASS__, 'new_user_field' ), 30 );
			add_action( 'personal_options_update', array( __CLASS__, 'save_profile' ) );
			add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile' ) );
			add_action( 'user_register', array( __CLASS__, 'save_new_user' ) );
			add_action( 'user_profile_update_errors', array( __CLASS__, 'check_posted' ), 10, 1 );
			add_filter( 'wp_easycart_reports_tabs', array( __CLASS__, 'reports_tabs' ), 50 );
		}

		/**
		 * May the signed-in person choose where others work ( an administrator, or a store manager who sees every location, with WP
		 * EasyCart PRO's board )?
		 *
		 * @return bool
		 */
		public static function can_manage() {
			return ( current_user_can( 'manage_options' ) || ( current_user_can( 'wpec_manager' ) && ! wp_easycart_staff_locations::limited() ) ) && self::pro_ready(); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own capability.
		}

		/**
		 * Is the Pro part here ( WP EasyCart PRO's order board, licensed )?
		 *
		 * @return bool
		 */
		public static function pro_ready() {
			return class_exists( 'wp_easycart_admin_order_board' ) && wp_easycart_admin_order_board::pro_ready();
		}

		/**
		 * The store's locations for the field ( id => name ), only while store locations are on.
		 *
		 * @return array
		 */
		public static function locations() {
			if ( ! get_option( 'ec_option_pickup_enable_locations' ) ) {
				return array();
			}
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT location_id, location_label FROM ec_location ORDER BY location_label ASC, location_id ASC' ) as $row ) {
				$out[ (int) $row->location_id ] = (string) $row->location_label;
			}
			return $out;
		}

		/* ------------------------------------------------------------------ */
		/* The Kitchen staff role                                              */
		/* ------------------------------------------------------------------ */

		/**
		 * Make the Kitchen staff role once WP EasyCart PRO's board is here and the kitchen display is switched on ( an administrator's
		 * visit ), and give administrators and store managers the board capability for role editors.
		 */
		public static function make_role() {
			if ( ! current_user_can( 'manage_options' ) || ! self::pro_ready() || ! wp_easycart_admin_order_board::enabled() || (int) get_option( self::ROLE_OPTION, 0 ) >= self::ROLE_VERSION ) {
				return;
			}
			$caps = array(
				'read'                                 => true,
				wp_easycart_staff_locations::BOARD_CAP => true,
			);
			$role = get_role( wp_easycart_staff_locations::KITCHEN_ROLE );
			if ( ! $role ) {
				add_role( wp_easycart_staff_locations::KITCHEN_ROLE, __( 'WP EasyCart Kitchen Staff', 'wp-easycart' ), $caps );
			} else {
				foreach ( $caps as $cap => $grant ) {
					$role->add_cap( $cap, $grant );
				}
			}
			foreach ( array( 'administrator', 'wpec_store_manager' ) as $name ) {
				$other = get_role( $name );
				if ( $other ) {
					$other->add_cap( wp_easycart_staff_locations::BOARD_CAP );
				}
			}
			update_option( self::ROLE_OPTION, self::ROLE_VERSION );
		}

		/* ------------------------------------------------------------------ */
		/* The gate                                                            */
		/* ------------------------------------------------------------------ */

		/**
		 * Keep a person who works at some locations to those locations' orders: any EasyCart screen, form, export or AJAX request
		 * that names an order ( order_id, orderid, order_ids, or the orders list's bulk choice ) at another location is refused.
		 */
		public static function gate() {
			if ( ! wp_easycart_staff_locations::limited() || ! self::is_easycart_request() ) {
				return;
			}
			foreach ( self::requested_orders() as $order_id ) {
				if ( ! wp_easycart_staff_locations::can_see_order( $order_id ) ) {
					self::refuse();
				}
			}
		}

		/**
		 * Is this an EasyCart admin screen, admin-post or AJAX request ( never a storefront one )?
		 *
		 * @return bool
		 */
		private static function is_easycart_request() {
			// phpcs:disable WordPress.Security.NonceVerification -- reads which request this is, to refuse it; nothing is changed.
			if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
				$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
				foreach ( array( 'ec_admin_', 'ecv2_', 'ecodv2_', 'ecudv2_', 'wp_easycart_admin', 'wp_easycart_ecv2', 'ec_admin_ajax' ) as $prefix ) {
					if ( 0 === strpos( $action, $prefix ) ) {
						return true;
					}
				}
				return false;
			}
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( 0 === strpos( $page, 'wp-easycart' ) ) {
				return true;
			}
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification
			return '' !== $action && false !== strpos( (string) ( isset( $_SERVER['SCRIPT_NAME'] ) ? wp_unslash( $_SERVER['SCRIPT_NAME'] ) : '' ), 'admin-post.php' ) && ( 0 === strpos( $action, 'wp_easycart' ) || 0 === strpos( $action, 'wpec_' ) || 0 === strpos( $action, 'ecv2_' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, never printed.
		}

		/**
		 * The orders a request names.
		 *
		 * @return int[]
		 */
		private static function requested_orders() {
			// phpcs:disable WordPress.Security.NonceVerification -- read to refuse the request; nothing is changed.
			$ids = array();
			foreach ( array( 'order_id', 'orderid', 'order_ids' ) as $key ) {
				if ( ! isset( $_REQUEST[ $key ] ) ) {
					continue;
				}
				$value = wp_unslash( $_REQUEST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every part is cast to an integer below.
				foreach ( is_array( $value ) ? $value : explode( ',', (string) $value ) as $part ) {
					if ( is_scalar( $part ) && (int) $part > 0 ) {
						$ids[] = (int) $part;
					}
				}
			}
			$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			$subpage = isset( $_GET['subpage'] ) ? sanitize_key( wp_unslash( $_GET['subpage'] ) ) : '';
			if ( 'wp-easycart-orders' === $page && in_array( $subpage, array( '', 'orders' ), true ) && isset( $_GET['bulk'] ) ) {
				foreach ( (array) wp_unslash( $_GET['bulk'] ) as $part ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast below.
					if ( is_scalar( $part ) && (int) $part > 0 ) {
						$ids[] = (int) $part;
					}
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification
			return array_values( array_unique( $ids ) );
		}

		/** Refuse the request: JSON for AJAX, a page for everything else. */
		private static function refuse() {
			$message = __( 'This order is at a location you do not work at.', 'wp-easycart' );
			if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => $message, 'code' => 'location' ), 403 );
			}
			wp_die(
				'<p>' . esc_html( $message ) . '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-orders&subpage=orders' ) ) . '">' . esc_html__( 'Back to your orders', 'wp-easycart' ) . '</a></p>',
				esc_html__( 'Not your location', 'wp-easycart' ),
				array( 'response' => 403 )
			);
		}

		/* ------------------------------------------------------------------ */
		/* Reports                                                             */
		/* ------------------------------------------------------------------ */

		/**
		 * A person kept to some locations sees only the Reports tabs whose figures follow the location.
		 *
		 * @param array $tabs Tabs.
		 * @return array
		 */
		public static function reports_tabs( $tabs ) {
			if ( ! is_array( $tabs ) || ! wp_easycart_staff_locations::limited() ) {
				return $tabs;
			}
			foreach ( self::UNLOCATED_TABS as $key ) {
				unset( $tabs[ $key ] );
			}
			return $tabs;
		}

		/* ------------------------------------------------------------------ */
		/* The Works at field                                                  */
		/* ------------------------------------------------------------------ */

		/**
		 * The field on a WordPress profile.
		 *
		 * @param WP_User $user The person being edited.
		 */
		public static function profile_field( $user ) {
			if ( ! ( $user instanceof WP_User ) || ! ( current_user_can( 'manage_options' ) || ( current_user_can( 'wpec_manager' ) && ! wp_easycart_staff_locations::limited() ) ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own capability.
				return;
			}
			$locations = self::locations();
			if ( ! $locations ) {
				return;
			}
			$saved = wp_easycart_staff_locations::saved( (int) $user->ID );
			echo '<h2 id="wpec_works_at">' . esc_html__( 'WP EasyCart', 'wp-easycart' ) . '</h2>';
			echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Works at', 'wp-easycart' ) . '</th><td>';
			if ( wp_easycart_staff_locations::exempt( (int) $user->ID ) ) {
				echo '<p class="description">' . esc_html__( 'Sees every location: administrators always do.', 'wp-easycart' ) . '</p>';
				echo '</td></tr></table>';
				return;
			}
			self::print_choices( $locations, $saved, self::pro_ready() && (int) get_current_user_id() !== (int) $user->ID );
			echo '</td></tr></table>';
		}

		/**
		 * The field on Users › Add New.
		 *
		 * @param string $context add-new-user or add-existing-user.
		 */
		public static function new_user_field( $context ) {
			if ( 'add-new-user' !== $context || ! self::can_manage() ) {
				return;
			}
			$locations = self::locations();
			if ( ! $locations ) {
				return;
			}
			echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Works at ( WP EasyCart )', 'wp-easycart' ) . '</th><td>';
			self::print_choices( $locations, array(), true );
			echo '</td></tr></table>';
		}

		/**
		 * The choices: every location, or only the ones ticked.
		 *
		 * @param array $locations id => name.
		 * @param int[] $saved     The person's locations.
		 * @param bool  $editable  The signed-in person may change them.
		 */
		private static function print_choices( $locations, $saved, $editable ) {
			$only     = ! empty( $saved );
			$disabled = $editable ? '' : ' disabled="disabled"';
			echo '<fieldset class="wpec-works-at"><legend class="screen-reader-text">' . esc_html__( 'Works at', 'wp-easycart' ) . '</legend>';
			if ( $editable ) {
				wp_nonce_field( self::NONCE, 'wpec_works_at_nonce' );
				echo '<input type="hidden" name="wpec_works_at_sent" value="1" />';
			}
			echo '<p><label><input type="radio" name="wpec_works_at_scope" value="all"' . checked( ! $only, true, false ) . $disabled . ' /> ' . esc_html__( 'Every location', 'wp-easycart' ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $disabled is a fixed attribute.
			echo '<p><label><input type="radio" name="wpec_works_at_scope" value="some"' . checked( $only, true, false ) . $disabled . ' /> ' . esc_html__( 'Only these locations', 'wp-easycart' ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- as above.
			echo '<ul style="margin:6px 0 0 24px">';
			foreach ( $locations as $id => $name ) {
				echo '<li><label><input type="checkbox" name="wpec_works_at[]" value="' . (int) $id . '"' . checked( in_array( (int) $id, $saved, true ), true, false ) . $disabled . ' /> ' . esc_html( $name ) . '</label></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- as above.
			}
			echo '</ul>';
			echo '<p class="description">' . esc_html__( 'Someone who works at some locations sees only those locations\' orders: the orders list, the order screen, the kitchen display, Reports, search and AI assistants. Orders with no location are left out.', 'wp-easycart' ) . '</p>';
			if ( ! $editable ) {
				echo '<p class="description">' . ( self::pro_ready() ? esc_html__( 'You can\'t change your own locations.', 'wp-easycart' ) : esc_html__( 'Changing where someone works needs an active Pro or Premium license.', 'wp-easycart' ) ) . '</p>';
			}
			echo '</fieldset>';
		}

		/**
		 * Save the field from a profile.
		 *
		 * @param int $user_id The person edited.
		 */
		public static function save_profile( $user_id ) {
			if ( ! self::posted_ok() || self::posted_none() || (int) get_current_user_id() === (int) $user_id || ! current_user_can( 'edit_user', $user_id ) || wp_easycart_staff_locations::exempt( (int) $user_id ) ) {
				return;
			}
			wp_easycart_staff_locations::set( (int) $user_id, self::posted_ids() );
		}

		/**
		 * Save the field from Users › Add New.
		 *
		 * @param int $user_id The new person.
		 */
		public static function save_new_user( $user_id ) {
			if ( ! is_admin() || ! self::posted_ok() || self::posted_none() || ! current_user_can( 'create_users' ) || wp_easycart_staff_locations::exempt( (int) $user_id ) ) {
				return;
			}
			wp_easycart_staff_locations::set( (int) $user_id, self::posted_ids() );
		}

		/**
		 * "Only these locations" with none ticked is refused ( it would mean every location ).
		 *
		 * @param WP_Error $errors Profile errors.
		 */
		public static function check_posted( $errors ) {
			if ( ! self::posted_ok() ) {
				return;
			}
			if ( self::posted_none() ) {
				$errors->add( 'wpec_works_at', __( 'Tick at least one location this person works at, or choose Every location.', 'wp-easycart' ) );
			}
		}

		/**
		 * The field was posted with its nonce, by someone who may change it?
		 *
		 * @return bool
		 */
		private static function posted_ok() {
			return isset( $_POST['wpec_works_at_sent'], $_POST['wpec_works_at_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpec_works_at_nonce'] ) ), self::NONCE ) && self::can_manage();
		}

		/**
		 * "Only these locations" was posted with none ticked ( refused: it is never saved, so the profile keeps what it had ).
		 *
		 * @return bool
		 */
		private static function posted_none() {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers checked posted_ok() first.
			return isset( $_POST['wpec_works_at_scope'] ) && 'some' === sanitize_key( wp_unslash( $_POST['wpec_works_at_scope'] ) ) && ! self::posted_ids();
		}

		/**
		 * The posted locations ( none for Every location ).
		 *
		 * @return int[]
		 */
		private static function posted_ids() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- posted_ok() checked the nonce.
			$scope = isset( $_POST['wpec_works_at_scope'] ) ? sanitize_key( wp_unslash( $_POST['wpec_works_at_scope'] ) ) : 'all';
			if ( 'some' !== $scope || empty( $_POST['wpec_works_at'] ) ) {
				return array();
			}
			return array_map( 'intval', (array) wp_unslash( $_POST['wpec_works_at'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to integers.
			// phpcs:enable WordPress.Security.NonceVerification.Missing
		}
	}

	wp_easycart_admin_staff_locations::init();

endif;
