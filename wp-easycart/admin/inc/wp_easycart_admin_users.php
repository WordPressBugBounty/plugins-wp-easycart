<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_users' ) ) :

	final class wp_easycart_admin_users {

		protected static $_instance = null;

		public $users_list_file;
		public $export_accounts_csv;

		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
			}
			return self::$_instance;
		}

		public function __construct() {
			$this->users_list_file = EC_PLUGIN_DIRECTORY . '/admin/template/users/users/user-list.php';
			$this->export_accounts_csv = EC_PLUGIN_DIRECTORY . '/admin/template/exporters/export-accounts-csv.php';

			/* 6.0.1: deleting a customer runs through safe-delete so their orders can be reassigned or made guest. */
			if ( ! class_exists( 'wp_easycart_admin_safe_delete' ) ) {
				include_once( EC_PLUGIN_DIRECTORY . '/admin/inc/wp_easycart_admin_safe_delete.php' );
			}

			/* Process Admin Messages */
			add_filter( 'wp_easycart_admin_success_messages', array( $this, 'add_success_messages' ) );
			add_filter( 'wp_easycart_admin_error_messages', array( $this, 'add_failure_messages' ) );

			/* Process Form Actions */
			add_action( 'wp_easycart_process_post_form_action', array( $this, 'process_add_new_user' ) );
			add_action( 'wp_easycart_process_post_form_action', array( $this, 'process_update_user' ) );

			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_login_as_user' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_delete_user' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_delete_user' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_export_users' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_force_password_reset' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_resend_activation' ) );
			add_action( 'wp_easycart_process_get_form_action', array( $this, 'process_bulk_resend_activation' ) );
		}

		public function process_add_new_user() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_POST['ec_admin_form_action'] ) && 'add-new-user' == $_POST['ec_admin_form_action'] ) {
				$result = $this->insert_user();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_update_user() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_POST['ec_admin_form_action'] ) && 'update-user' == $_POST['ec_admin_form_action'] ) {
				$result = $this->update_user();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_login_as_user() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && 'user-login-override' == $_GET['ec_admin_form_action'] && isset( $_GET['user_id'] ) && ! isset( $_GET['bulk'] ) ) {
				$result = $this->login_as_user();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_delete_user() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && isset( $_GET['user_id'] ) && ! isset( $_GET['bulk'] ) && 'delete-account' == $_GET['ec_admin_form_action'] ) {
				$result = $this->delete_user();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_bulk_delete_user() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && ! isset( $_GET['user_id'] ) && isset( $_GET['bulk'] ) && 'delete-account' == $_GET['ec_admin_form_action'] ) {
				$result = $this->bulk_delete_user();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_export_users() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && ( 'export-accounts-csv' == $_GET['ec_admin_form_action'] || 'export-accounts-csv-all' == $_GET['ec_admin_form_action'] ) ) {
				/* 6.0.0: the export routes now require the list's bulk nonce, like the order and product exporters. */
				if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-accounts' ) ) {
					return false;
				}
				include( $this->export_accounts_csv );
				die();
			}
		}

		public function process_force_password_reset() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && ! isset( $_GET['user_id'] ) && isset( $_GET['bulk'] ) && 'accounts-force-password-reset' == $_GET['ec_admin_form_action'] ) {
				$result = $this->bulk_force_password_reset();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_resend_activation() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && isset( $_GET['user_id'] ) && ! isset( $_GET['bulk'] ) && 'user-resend-activation' == $_GET['ec_admin_form_action'] ) {
				$result = $this->resend_activation();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function process_bulk_resend_activation() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_users' ) ) {
				return false;
			}
			if ( isset( $_GET['ec_admin_form_action'] ) && ! isset( $_GET['user_id'] ) && isset( $_GET['bulk'] ) && 'accounts-resend-activation' == $_GET['ec_admin_form_action'] ) {
				$result = $this->bulk_resend_activation();
				wp_easycart_admin()->redirect( 'wp-easycart-users', 'accounts', $result );
			}
		}

		public function resend_activation() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-resend-activation' ) ) {
				return false;
			}
			if ( ! isset( $_GET['user_id'] ) ) {
				return false;
			}

			global $wpdb;
			$user = $wpdb->get_row( $wpdb->prepare( 'SELECT email, user_level FROM ec_user WHERE user_id = %d', (int) $_GET['user_id'] ) );
			if ( $user && 'pending' == $user->user_level ) {
				wp_easycart_send_activation_email( $user->email );
				do_action( 'wpeasycart_activation_email_resent', $user->email );
			}

			return array( 'success' => 'user-activation-resent' );
		}

		public function bulk_resend_activation() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-accounts' ) ) {
				return false;
			}
			if ( ! isset( $_GET['bulk'] ) ) {
				return false;
			}

			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item cast to int below.

			foreach ( $bulk_ids as $bulk_id ) {
				$user = $wpdb->get_row( $wpdb->prepare( 'SELECT email, user_level FROM ec_user WHERE user_id = %d', (int) $bulk_id ) );
				if ( $user && 'pending' == $user->user_level ) {
					wp_easycart_send_activation_email( $user->email );
					do_action( 'wpeasycart_activation_email_resent', $user->email );
				}
			}

			return array( 'success' => 'user-activation-resent' );
		}

		public function add_success_messages( $messages ) {
			if ( isset( $_GET['success'] ) && 'user-inserted' == $_GET['success'] ) {
				$messages[] = __( 'User successfully inserted', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'user-updated' == $_GET['success'] ) {
				$messages[] = __( 'User successfully updated', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'user-deleted' == $_GET['success'] ) {
				$messages[] = __( 'Users(s) successfully deleted', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'user-logged-in' == $_GET['success'] ) {
				$store_page = (int) get_option( 'ec_option_storepage' );
				$account_page = (int) get_option( 'ec_option_accountpage' );
				$messages[] = array(
					'text'    => __( 'You are now signed in to the store as this customer.', 'wp-easycart' ),
					'detail'  => __( 'Anything you do on the storefront, including orders, is done on their account. Sign out from the account page when you are finished.', 'wp-easycart' ),
					'tone'    => 'warning',
					'actions' => array(
						array( 'label' => __( 'Open the store', 'wp-easycart' ), 'url' => $store_page ? get_permalink( $store_page ) : home_url( '/' ), 'target' => '_blank', 'primary' => true ),
						array( 'label' => __( 'Their account page', 'wp-easycart' ), 'url' => $account_page ? get_permalink( $account_page ) : '', 'target' => '_blank' ),
					),
				);
			} else if ( isset( $_GET['success'] ) && 'user-password-reset' == $_GET['success'] ) {
				$messages[] = __( 'User(s) passwords were successfully reset and emailed with information to update their password.', 'wp-easycart' );
			} else if ( isset( $_GET['success'] ) && 'user-activation-resent' == $_GET['success'] ) {
				$messages[] = __( 'Activation email(s) were resent to any selected accounts still pending activation.', 'wp-easycart' );
			}
			return $messages;
		}

		public function add_failure_messages( $messages ) {
			if ( isset( $_GET['error'] ) && 'user-duplicate' == $_GET['error'] ) {
				$messages[] = __( 'User email already exists', 'wp-easycart' );
			}
			return $messages;
		}

		public function load_users_list() {
			if ( isset( $_GET['ec_admin_form_action'] ) && ( ( isset( $_GET['user_id'] ) && 'edit' == $_GET['ec_admin_form_action'] ) || 'add-new' == $_GET['ec_admin_form_action'] ) ) {
				$details = new wp_easycart_admin_details_user_v2();
				$valid = $details->output( sanitize_key( $_GET['ec_admin_form_action'] ) );
				if ( ! $valid ) {
					$user_not_found = true;
					include( $this->users_list_file );
				}
			} else {
				include( $this->users_list_file );
			}
		}

		public function insert_user() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-user-details' ) ) {
				return false;
			}

			if ( ! isset( $_POST['email'] ) ) {
				return false;
			}

			if ( ! isset( $_POST['password'] ) ) {
				return false;
			}

			if ( ! isset( $_POST['first_name'] ) ) {
				return false;
			}

			if ( ! isset( $_POST['last_name'] ) ) {
				return false;
			}

			global $wpdb;

			$email = sanitize_email( wp_unslash( $_POST['email'] ) );
			$email_other = ( isset( $_POST['email_other'] ) ) ? sanitize_email( wp_unslash( $_POST['email_other'] ) ) : '';
			$raw_password = wp_unslash( $_POST['password'] ); // XSS OK, Do not sanitize passwords.
			$password = wp_easycart_hash_password( $raw_password );
			$password = apply_filters( 'wpeasycart_password_hash', $password, $raw_password );
			$first_name = sanitize_text_field( wp_unslash( $_POST['first_name'] ) );
			$last_name = sanitize_text_field( wp_unslash( $_POST['last_name'] ) );

			$user_level = ( isset( $_POST['user_level'] ) ) ? sanitize_text_field( wp_unslash( $_POST['user_level'] ) ) : 'shopper';
			if ( '' === $user_level ) {
				$user_level = 'shopper';
			}
			$user_notes = ( isset( $_POST['user_notes'] ) ) ? sanitize_textarea_field( wp_unslash( $_POST['user_notes'] ) ) : '';
			$vat_registration_number = ( isset( $_POST['vat_registration_number'] ) ) ? sanitize_text_field( wp_unslash( $_POST['vat_registration_number'] ) ) : '';

			$is_subscriber = ( isset( $_POST['is_subscriber'] ) ) ? 1 : 0;
			$exclude_tax = ( isset( $_POST['exclude_tax'] ) ) ? 1 : 0;
			$exclude_shipping = ( isset( $_POST['exclude_shipping'] ) ) ? 1 : 0;
			$allow_shipping_bypass = ( isset( $_POST['allow_shipping_bypass'] ) ) ? 1 : 0;
			$is_stripe_test_user = ( isset( $_POST['is_stripe_test_user'] ) ) ? 1 : 0;

			$billing_first_name = ( isset( $_POST['billing_first_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) ) : '';
			$billing_last_name = ( isset( $_POST['billing_last_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_last_name'] ) ) : '';
			$billing_company_name = ( isset( $_POST['billing_company_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_company_name'] ) ) : '';
			$billing_address_line_1 = ( isset( $_POST['billing_address_line_1'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_address_line_1'] ) ) : '';
			$billing_address_line_2 = ( isset( $_POST['billing_address_line_2'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_address_line_2'] ) ) : '';
			$billing_city = ( isset( $_POST['billing_city'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) ) : '';
			$billing_state = ( isset( $_POST['billing_state'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_state'] ) ) : '';
			$billing_zip = ( isset( $_POST['billing_zip'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_zip'] ) ) : '';
			$billing_country = ( isset( $_POST['billing_country'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '';
			$billing_phone = ( isset( $_POST['billing_phone'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';

			$shipping_first_name = ( isset( $_POST['shipping_first_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_first_name'] ) ) : '';
			$shipping_last_name = ( isset( $_POST['shipping_last_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_last_name'] ) ) : '';
			$shipping_company_name = ( isset( $_POST['shipping_company_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_company_name'] ) ) : '';
			$shipping_address_line_1 = ( isset( $_POST['shipping_address_line_1'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_address_line_1'] ) ) : '';
			$shipping_address_line_2 = ( isset( $_POST['shipping_address_line_2'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_address_line_2'] ) ) : '';
			$shipping_city = ( isset( $_POST['shipping_city'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_city'] ) ) : '';
			$shipping_state = ( isset( $_POST['shipping_state'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_state'] ) ) : '';
			$shipping_zip = ( isset( $_POST['shipping_zip'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_zip'] ) ) : '';
			$shipping_country = ( isset( $_POST['shipping_country'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) : '';
			$shipping_phone = ( isset( $_POST['shipping_phone'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_phone'] ) ) : '';

			/* 6.0.6: the country and region as checkout keeps them ( their codes ), whatever was posted: the customer editor's country box
			   took the country's name, so checkout never preselected the account's country or region. */
			if ( class_exists( 'wp_easycart_address' ) && method_exists( 'wp_easycart_address', 'country_code' ) ) {
				$billing_country  = wp_easycart_address::country_code( $billing_country );
				$billing_state    = wp_easycart_address::region_code( $billing_country, $billing_state );
				$shipping_country = wp_easycart_address::country_code( $shipping_country );
				$shipping_state   = wp_easycart_address::region_code( $shipping_country, $shipping_state );
			}

			$duplicate = $wpdb->query( $wpdb->prepare( 'SELECT * FROM ec_user WHERE ec_user.email = %s', $email ) );

			if ( ! $duplicate ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_user( email, password, first_name, last_name, user_level, is_subscriber, exclude_tax, exclude_shipping, allow_shipping_bypass, is_stripe_test_user, user_notes, vat_registration_number, email_other ) VALUES( %s, %s, %s, %s, %s, %d, %d, %d, %d, %d, %s, %s, %s )', $email, $password, $first_name, $last_name, $user_level, $is_subscriber, $exclude_tax, $exclude_shipping, $allow_shipping_bypass, $is_stripe_test_user, $user_notes, $vat_registration_number, $email_other ) );
				$user_id = $wpdb->insert_id;
				if ( function_exists( 'wp_easycart_maintain_admin_password_backup' ) ) {
					wp_easycart_maintain_admin_password_backup( $user_id, $raw_password );
				}
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_address( user_id, first_name, last_name, company_name, address_line_1, address_line_2, city, state, zip, country, phone ) VALUES( %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s )', $user_id, $billing_first_name, $billing_last_name, $billing_company_name, $billing_address_line_1, $billing_address_line_2, $billing_city, $billing_state, $billing_zip, $billing_country, $billing_phone ) );
				$billing_id = $wpdb->insert_id;
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_address( user_id, first_name, last_name, company_name, address_line_1, address_line_2, city, state, zip, country, phone ) VALUES( %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s )', $user_id, $shipping_first_name, $shipping_last_name, $shipping_company_name, $shipping_address_line_1, $shipping_address_line_2, $shipping_city, $shipping_state, $shipping_zip, $shipping_country, $shipping_phone ) );
				$shipping_id = $wpdb->insert_id;
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET default_billing_address_id = %d, default_shipping_address_id = %d WHERE user_id = %d', $billing_id, $shipping_id, $user_id ) );

				/* 6.0.2: through ec_db ( wp_easycart_subscribers ), so the newsletter hooks fire and an existing sign-up keeps its
				   consent record; a new account saved unticked leaves an existing newsletter sign-up alone. */
				wp_easycart_subscribers::sync_account( $email, $is_subscriber, $first_name, $last_name, null );

				if ( function_exists( 'mymail' ) ) {
					mymail( 'subscribers' )->add(
						array(
							'firstname' => $first_name,
							'lastname' => $last_name,
							'email' => $email,
							'status' => 1,
						),
						false
					);
				}

				do_action( 'wpeasycart_account_added', $user_id, $email, ( isset( $_POST['password'] ) ? $_POST['password'] : '' ), 'admin' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords are used as typed, never sanitized ( 6.0.2 ).

				return array( 'success' => 'user-inserted' );

			} else {
				return array( 'error' => 'user-duplicate' );
			}
		}

		public function update_user() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-user-details' ) ) {
				return false;
			}

			global $wpdb;

			$user_id = ( isset( $_POST['user_id'] ) ) ? (int) $_POST['user_id'] : 0;
			$first_name = ( isset( $_POST['first_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
			$last_name = ( isset( $_POST['last_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
			$email = ( isset( $_POST['email'] ) ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			$email_other = ( isset( $_POST['email_other'] ) ) ? sanitize_email( wp_unslash( $_POST['email_other'] ) ) : '';
			$user_level = ( isset( $_POST['user_level'] ) ) ? sanitize_text_field( wp_unslash( $_POST['user_level'] ) ) : 'shopper';
			$password = ( isset( $_POST['password'] ) ) ? wp_unslash( $_POST['password'] ) : ''; // XSS OK. Do not sanitize passwords.

			$user_notes = ( isset( $_POST['user_notes'] ) ) ? sanitize_textarea_field( wp_unslash( $_POST['user_notes'] ) ) : '';
			$vat_registration_number = ( isset( $_POST['vat_registration_number'] ) ) ? sanitize_text_field( wp_unslash( $_POST['vat_registration_number'] ) ) : '';
			$is_subscriber = ( isset( $_POST['is_subscriber'] ) ) ? 1 : 0;
			$exclude_tax = ( isset( $_POST['exclude_tax'] ) ) ? 1 : 0;
			$exclude_shipping = ( isset( $_POST['exclude_shipping'] ) ) ? 1 : 0;
			$allow_shipping_bypass = ( isset( $_POST['allow_shipping_bypass'] ) ) ? 1 : 0;
			$is_stripe_test_user = ( isset( $_POST['is_stripe_test_user'] ) ) ? 1 : 0;

			$default_billing_address_id = ( isset( $_POST['default_billing_address_id'] ) ) ? (int) $_POST['default_billing_address_id'] : 0;
			$billing_first_name = ( isset( $_POST['billing_first_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) ) : '';
			$billing_last_name = ( isset( $_POST['billing_last_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_last_name'] ) ) : '';
			$billing_company_name = ( isset( $_POST['billing_company_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_company_name'] ) ) : '';
			$billing_address_line_1 = ( isset( $_POST['billing_address_line_1'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_address_line_1'] ) ) : '';
			$billing_address_line_2 = ( isset( $_POST['billing_address_line_2'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_address_line_2'] ) ) : '';
			$billing_city = ( isset( $_POST['billing_city'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) ) : '';
			$billing_state = ( isset( $_POST['billing_state'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_state'] ) ) : '';
			$billing_zip = ( isset( $_POST['billing_zip'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_zip'] ) ) : '';
			$billing_country = ( isset( $_POST['billing_country'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '';
			$billing_phone = ( isset( $_POST['billing_phone'] ) ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';

			$default_shipping_address_id = ( isset( $_POST['default_shipping_address_id'] ) ) ? (int) $_POST['default_shipping_address_id'] : 0;
			$shipping_first_name = ( isset( $_POST['shipping_first_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_first_name'] ) ) : '';
			$shipping_last_name = ( isset( $_POST['shipping_last_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_last_name'] ) ) : '';
			$shipping_company_name = ( isset( $_POST['shipping_company_name'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_company_name'] ) ) : '';
			$shipping_address_line_1 = ( isset( $_POST['shipping_address_line_1'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_address_line_1'] ) ) : '';
			$shipping_address_line_2 = ( isset( $_POST['shipping_address_line_2'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_address_line_2'] ) ) : '';
			$shipping_city = ( isset( $_POST['shipping_city'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_city'] ) ) : '';
			$shipping_state = ( isset( $_POST['shipping_state'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_state'] ) ) : '';
			$shipping_zip = ( isset( $_POST['shipping_zip'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_zip'] ) ) : '';
			$shipping_country = ( isset( $_POST['shipping_country'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) : '';
			$shipping_phone = ( isset( $_POST['shipping_phone'] ) ) ? sanitize_text_field( wp_unslash( $_POST['shipping_phone'] ) ) : '';

			/* 6.0.6: the country and region as checkout keeps them ( their codes ), whatever was posted: the customer editor's country box
			   took the country's name, so checkout never preselected the account's country or region. */
			if ( class_exists( 'wp_easycart_address' ) && method_exists( 'wp_easycart_address', 'country_code' ) ) {
				$billing_country  = wp_easycart_address::country_code( $billing_country );
				$billing_state    = wp_easycart_address::region_code( $billing_country, $billing_state );
				$shipping_country = wp_easycart_address::country_code( $shipping_country );
				$shipping_state   = wp_easycart_address::region_code( $shipping_country, $shipping_state );
			}

			$old_email = $wpdb->get_var( $wpdb->prepare( 'SELECT email FROM ec_user WHERE user_id = %d', $user_id ) );
			$was_subscriber = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT is_subscriber FROM ec_user WHERE user_id = %d', $user_id ) ); /* 6.0.2: see the newsletter sync below */

			if ( strtolower( $old_email ) != strtolower( $email ) ) {
				$duplicate = $wpdb->query( $wpdb->prepare( 'SELECT * FROM ec_user WHERE ec_user.email = %s', $email ) );
				if ( $duplicate ) {
					return array( 'error' => 'user-duplicate' );
				}
			}

			if ( 0 == $default_billing_address_id ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_address( user_id, first_name, last_name,  company_name, address_line_1, address_line_2, city, state, zip, country, phone ) VALUES( %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s )', $user_id, $billing_first_name, $billing_last_name, $billing_company_name, $billing_address_line_1, $billing_address_line_2, $billing_city, $billing_state, $billing_zip, $billing_country, $billing_phone ) );
				$billing_id = $wpdb->insert_id;
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET default_billing_address_id = %d WHERE user_id = %d', $billing_id, $user_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_address SET first_name = %s, last_name = %s, company_name = %s, address_line_1 = %s, address_line_2 = %s, city = %s, state = %s, zip = %s, country = %s, phone = %s WHERE address_id = %d', $billing_first_name, $billing_last_name, $billing_company_name, $billing_address_line_1, $billing_address_line_2, $billing_city, $billing_state, $billing_zip, $billing_country, $billing_phone, $default_billing_address_id ) );
			}

			if ( 0 == $default_shipping_address_id ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ec_address( user_id, first_name, last_name,  company_name, address_line_1, address_line_2, city, state, zip, country, phone ) VALUES( %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s )', $user_id, $shipping_first_name, $shipping_last_name, $shipping_company_name, $shipping_address_line_1, $shipping_address_line_2, $shipping_city, $shipping_state, $shipping_zip, $shipping_country, $shipping_phone ) );
				$shipping_id = $wpdb->insert_id;
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET default_shipping_address_id = %d WHERE user_id = %d', $shipping_id, $user_id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_address SET first_name = %s, last_name = %s, company_name = %s, address_line_1 = %s, address_line_2 = %s, city = %s, state = %s, zip = %s, country = %s, phone = %s WHERE address_id = %d', $shipping_first_name, $shipping_last_name, $shipping_company_name, $shipping_address_line_1, $shipping_address_line_2, $shipping_city, $shipping_state, $shipping_zip, $shipping_country, $shipping_phone, $default_shipping_address_id ) );
			}

			/* 6.0.2: through ec_db ( wp_easycart_subscribers ), acting on what changed: the subscription follows a changed email,
			   keeps its consent record ( it used to be deleted and inserted again on every save ) and the newsletter hooks fire. */
			wp_easycart_subscribers::sync_account( $email, $is_subscriber, $first_name, $last_name, (bool) $was_subscriber, (string) $old_email );

			if ( '' == $password ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET email = %s, first_name = %s, last_name = %s, user_level = %s, is_subscriber = %d, exclude_tax = %d, exclude_shipping = %d, allow_shipping_bypass = %d, is_stripe_test_user = %d, user_notes = %s, vat_registration_number = %s, email_other = %s WHERE ec_user.user_id = %d', $email, $first_name, $last_name, $user_level, $is_subscriber, $exclude_tax, $exclude_shipping, $allow_shipping_bypass, $is_stripe_test_user, $user_notes, $vat_registration_number, $email_other, $user_id ) );

			} else {
				$password_hash = wp_easycart_hash_password( $password );
				$password_hash = apply_filters( 'wpeasycart_password_hash', $password_hash, $password );
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET email = %s, password = %s, first_name = %s, last_name = %s, user_level = %s, is_subscriber = %d, exclude_tax = %d, exclude_shipping = %d, allow_shipping_bypass = %d, is_stripe_test_user = %d, user_notes = %s, vat_registration_number = %s, email_other = %s WHERE user_id = %d', $email, $password_hash, $first_name, $last_name, $user_level, $is_subscriber, $exclude_tax, $exclude_shipping, $allow_shipping_bypass, $is_stripe_test_user, $user_notes, $vat_registration_number, $email_other, $user_id ) );
				if ( function_exists( 'wp_easycart_maintain_admin_password_backup' ) ) {
					wp_easycart_maintain_admin_password_backup( $user_id, $password );
				}
				wp_easycart_wordpress_users::password_set( $user_id, wp_slash( $password ), 'admin' ); /* 6.0.2: WordPress User Sync */
			}

			do_action( 'wpeasycart_account_updated', $user_id );
			wp_cache_delete( 'wpeasycart-user-'.$user_id, 'wpeasycart-user' );

			return array( 'success' => 'user-updated' );
		}

		public function login_as_user() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-login-as-user' ) ) {
				return false;
			}

			if ( ! isset( $_GET['user_id'] ) ) {
				return;
			}

			global $wpdb;
			wpeasycart_session()->handle_session();

			$user_id = (int) $_GET['user_id'];
			$user = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_user WHERE user_id = %d', $user_id ) );
			
			if ( ! is_object( $user ) ) {
				return false; // Stale/removed account — avoid a fatal on ->user_id.
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				$admin_access = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT admin_access FROM ec_role WHERE role_label = %s', $user->user_level ) );
				if ( $admin_access ) {
					return false; // Managers may not impersonate admin-level accounts.
				}
			}
			do_action( 'wpeasycart_admin_login_as_user', (int) $user->user_id, get_current_user_id() ); // Audit hook.
			wp_easycart_wordpress_users::impersonate( (int) $user->user_id ); /* 6.0.2: while the WordPress login leads, the storefront shows this customer until the admin signs out of the store */
			
			$GLOBALS['ec_cart_data']->cart_data->user_id = (int) $user->user_id;
			$GLOBALS['ec_cart_data']->cart_data->email = sanitize_email( $user->email );
			$GLOBALS['ec_cart_data']->cart_data->email_other = sanitize_email( $user->email_other );
			$GLOBALS['ec_cart_data']->cart_data->username = sanitize_text_field( wp_unslash( $user->first_name ) ) . ' ' . sanitize_text_field( wp_unslash( $user->last_name ) );
			$GLOBALS['ec_cart_data']->cart_data->first_name = sanitize_text_field( wp_unslash( $user->first_name ) );
			$GLOBALS['ec_cart_data']->cart_data->last_name = sanitize_text_field( wp_unslash( $user->last_name ) );
			$GLOBALS['ec_cart_data']->cart_data->is_guest = '';
			$GLOBALS['ec_cart_data']->cart_data->guest_key = '';
			$GLOBALS['ec_cart_data']->save_session_to_db();

			wp_cache_flush();
			do_action( 'wpeasycart_login_success', sanitize_email( $user->email ) );

			return array(
				'ec_admin_form_action' => 'edit',
				'user_id' => $user_id,
				'success' => 'user-logged-in',
			);
		}

		/**
		 * The customer rows and their addresses, ready to be written back.
		 *
		 * Orders are untouched by a customer delete, so nothing there needs snapshotting. @since 6.0.1
		 *
		 * @param array $user_ids Customer ids.
		 * @return array
		 */
		public static function account_snapshot( $user_ids ) {
			global $wpdb;
			$snapshot = array( 'users' => array(), 'addresses' => array() );
			foreach ( (array) $user_ids as $user_id ) {
				$user_id = (int) $user_id;
				if ( ! $user_id ) {
					continue;
				}
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_user WHERE user_id = %d', $user_id ), ARRAY_A );
				if ( ! $row ) {
					continue;
				}
				$snapshot['users'][]     = $row;
				$snapshot['addresses']   = array_merge( $snapshot['addresses'], (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_address WHERE user_id = %d', $user_id ), ARRAY_A ) );
			}
			return $snapshot;
		}

		/**
		 * Filter: wp_easycart_admin_undo_restore_account. Writes the customers and their addresses back with
		 * their original ids, so any order that names one lines up again.
		 *
		 * @since 6.0.1
		 * @param mixed $result   Null until something handles it.
		 * @param array $snapshot From account_snapshot().
		 * @return string|WP_Error
		 */
		public static function restore_accounts( $result, $snapshot ) {
			global $wpdb;
			if ( empty( $snapshot['users'] ) ) {
				return new WP_Error( 'empty', __( 'There is nothing to put back.', 'wp-easycart' ) );
			}
			$restored = 0;
			$back     = array();
			foreach ( $snapshot['users'] as $row ) {
				$user_id = (int) $row['user_id'];
				if ( ! $user_id || $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ec_user WHERE user_id = %d', $user_id ) ) ) {
					continue; /* already back */
				}
				if ( false === $wpdb->insert( 'ec_user', $row ) ) {
					continue; /* email taken again by a new registration ( ec_user.email is unique ): leave that account alone */
				}
				$back[ $user_id ] = true;
				$restored++;
				do_action( 'wpeasycart_account_restored', $user_id );
			}
			foreach ( (array) $snapshot['addresses'] as $row ) {
				if ( isset( $row['user_id'] ) && isset( $back[ (int) $row['user_id'] ] ) ) {
					$wpdb->insert( 'ec_address', $row );
				}
			}
			/* translators: %d: number of customers put back. */
			return sprintf( _n( '%d customer restored.', '%d customers restored.', $restored, 'wp-easycart' ), $restored );
		}

		public function delete_user() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-action-delete-account' ) ) {
				return false;
			}

			if ( ! isset( $_GET['user_id'] ) ) {
				return;
			}

			global $wpdb;
			$user_id = (int) $_GET['user_id'];
			$snapshot = self::account_snapshot( array( $user_id ) ); /* 6.0.1: kept for 15 minutes so the list can offer an Undo. */
			do_action( 'wpeasycart_account_deleting', $user_id );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_address WHERE user_id = %d', $user_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_user WHERE user_id = %d', $user_id ) );
			do_action( 'wpeasycart_account_deleted', $user_id );
			$result = array( 'success' => 'user-deleted' );
			if ( $snapshot['users'] && class_exists( 'wp_easycart_admin_undo' ) ) {
				$result['undo'] = wp_easycart_admin_undo::store( 'account', $snapshot );
			}
			return $result;
		}

		public function bulk_delete_user() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-accounts' ) ) {
				return false;
			}

			if ( ! isset( $_GET['bulk'] ) ) {
				return false;
			}

			global $wpdb;

			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.
			$snapshot = self::account_snapshot( $bulk_ids ); /* 6.0.1: one Undo for the whole batch. */

			foreach ( $bulk_ids as $bulk_id ) {
				do_action( 'wpeasycart_account_deleting', (int) $bulk_id );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_address WHERE user_id = %d', (int) $bulk_id ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_user WHERE user_id = %d', (int) $bulk_id ) );
				do_action( 'wpeasycart_account_deleted', (int) $bulk_id );
			}

			$result = array( 'success' => 'user-deleted' );
			if ( $snapshot['users'] && class_exists( 'wp_easycart_admin_undo' ) ) {
				$result['undo'] = wp_easycart_admin_undo::store( 'account', $snapshot );
			}
			return $result;
		}

		public function bulk_force_password_reset() {
			if ( ! wp_easycart_admin_verification()->verify_access( 'wp-easycart-bulk-accounts' ) ) {
				return false;
			}

			if ( ! isset( $_GET['bulk'] ) ) {
				return false;
			}

			global $wpdb;
			$bulk_ids = (array) $_GET['bulk']; // XSS OK. Forced array and each item sanitized.

			foreach ( $bulk_ids as $bulk_id ) {
				$user = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, email, password, first_name, last_name FROM ec_user WHERE user_id = %d', (int) $bulk_id ) );
				if ( $user ) {
					$scrambled = wp_easycart_hash_password( bin2hex( random_bytes( 32 ) ) );
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET password = %s WHERE user_id = %d', $scrambled, (int) $bulk_id ) );
					wp_easycart_wordpress_users::password_reset_forced( (int) $bulk_id ); /* 6.0.2: the linked WordPress password stops working too */
					$user->password = $scrambled;

					$token = wp_easycart_generate_password_reset_token( $user );
					$reset_url = wpeasycart_links()->get_account_page( 'reset_password', array( 'ec_reset_key' => $token ) );
					$this->send_password_reset_email( $user, $reset_url );
				}
			}

			return array( 'success' => 'user-password-reset' );
		}

		private function send_password_reset_email( $user, $reset_url ) {
			$email = $user->email;
			$email_logo_url = get_option( 'ec_option_email_logo' );

			$storepageid = get_option( 'ec_option_storepage' );
			if ( function_exists( 'icl_object_id' ) ) {
				$storepageid = icl_object_id( $storepageid, 'page', true, ICL_LANGUAGE_CODE );
			}
			$store_page = get_permalink( $storepageid );
			if ( class_exists( 'WordPressHTTPS' ) && isset( $_SERVER['HTTPS'] ) ) {
				$https_class = new WordPressHTTPS();
				$store_page = $https_class->makeUrlHttps( $store_page );
			}

			if ( substr_count( $store_page, '?' ) ) {
				$permalink_divider = '&';
			} else {
				$permalink_divider = '?';
			}

			// Get receipt
			ob_start();
			if ( file_exists( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_retrieve_password_email.php' ) ) {
				include( EC_PLUGIN_DATA_DIRECTORY . '/design/layout/' . get_option( 'ec_option_base_layout' ) . '/ec_account_retrieve_password_email.php' );
			} else {
				include( EC_PLUGIN_DIRECTORY . '/design/layout/' . get_option( 'ec_option_latest_layout' ) . '/ec_account_retrieve_password_email.php' );
			}
			$message = ob_get_contents();
			ob_end_clean();

			$headers = array();
			$headers[] = 'MIME-Version: 1.0';
			$headers[] = 'Content-Type: text/html; charset=utf-8';
			$headers[] = 'From: ' . stripslashes( get_option( 'ec_option_password_from_email' ) );
			$headers[] = 'Reply-To: ' . stripslashes( get_option( 'ec_option_password_from_email' ) );
			$headers[] = 'X-Mailer: PHP/' . phpversion();

			$email_send_method = get_option( 'ec_option_use_wp_mail' );
			$email_send_method = apply_filters( 'wpeasycart_email_method', $email_send_method );

			if ( '1' == $email_send_method ) {
				wp_mail( $email, wp_easycart_language()->get_text( 'account_forgot_password_email', 'account_forgot_password_email_title' ), $message, implode( "\r\n", $headers ) );

			} else if ( '0' == $email_send_method ) {
				$to = $email;
				$subject = wp_easycart_language()->get_text( 'account_forgot_password_email', 'account_forgot_password_email_title' );
				$mailer = new wpeasycart_mailer();
				$mailer->send_customer_email( $to, $subject, $message );

			} else {
				do_action( 'wpeasycart_custom_forgot_password_email', stripslashes( get_option( 'ec_option_password_from_email' ) ), $email, '', wp_easycart_language()->get_text( 'account_forgot_password_email', 'account_forgot_password_email_title' ), $message );

			}

		}
	}
endif;

function wp_easycart_admin_users() {
	return wp_easycart_admin_users::instance();
}
wp_easycart_admin_users();

/* 6.0.1: 15-minute undo for a deleted customer ( wp_easycart_admin_undo ). */
add_filter( 'wp_easycart_admin_undo_restore_account', array( 'wp_easycart_admin_users', 'restore_accounts' ), 10, 2 );
