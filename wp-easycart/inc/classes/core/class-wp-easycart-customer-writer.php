<?php
/**
 * WP EasyCart — customer accounts from code ( WP EasyCart API ) ( 6.0.7 ).
 *
 * The static class wp_easycart_customer_writer makes and changes store accounts ( ec_user ) the way Users › Customers does:
 * the account, its default billing and shipping addresses ( countries and regions saved as their codes, as checkout keeps
 * them ), the newsletter sign-up through wp_easycart_subscribers, the password hashed as the store hashes it, then the store's
 * own hooks ( wpeasycart_account_added on a new account, wpeasycart_account_updated on a change ) and the account's cache.
 * The customer editor's save ( wp_easycart_admin_users::insert_user() / update_user() ) goes through it.
 *
 * Callers pass plain values ( already unslashed ); every value is cleaned here. On an update only the keys given are written,
 * and an address given in part keeps the rest of the saved address. Accounts are never deleted here.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_customer_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Customer accounts from code.
	 */
	class wp_easycart_customer_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/**
		 * The role a new account gets when none is given ( ec_role 2 ).
		 */
		const DEFAULT_ROLE = 'shopper';

		/**
		 * The built-in admin role ( ec_role 1; wp_easycart_role_writer::BUILT_IN ).
		 */
		const ADMIN_ROLE_ID = 1;

		/**
		 * An address's fields ( ec_address columns ).
		 */
		const ADDRESS_KEYS = array( 'first_name', 'last_name', 'company_name', 'address_line_1', 'address_line_2', 'city', 'state', 'zip', 'country', 'phone' );

		/**
		 * The account's yes / no columns.
		 */
		const FLAGS = array( 'is_subscriber', 'exclude_tax', 'exclude_shipping', 'allow_shipping_bypass', 'is_stripe_test_user' );

		/**
		 * An account row, or null.
		 *
		 * @param int $user_id Store account.
		 * @return object|null
		 */
		public static function row( $user_id ) {
			global $wpdb;
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_user WHERE user_id = %d', $user_id ) );
			return $row ? $row : null;
		}

		/**
		 * The account using an email ( any letter case, as MySQL compares it ), or 0.
		 *
		 * @param string $email  Email.
		 * @param int    $except An account to leave out.
		 * @return int
		 */
		public static function email_owner( $email, $except = 0 ) {
			global $wpdb;
			$email = trim( (string) $email );
			if ( '' === $email ) {
				return 0;
			}
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ec_user WHERE email = %s AND user_id != %d ORDER BY user_id LIMIT 1', $email, (int) $except ) );
		}

		/**
		 * A role the store has ( ec_role ).
		 *
		 * @param string $label Role name.
		 * @return bool
		 */
		public static function role_exists( $label ) {
			global $wpdb;
			$label = trim( (string) $label );
			return '' !== $label && (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT role_id FROM ec_role WHERE role_label = %s LIMIT 1', $label ) );
		}

		/**
		 * The role opens the store's admin ( ec_role.admin_access, WP EasyCart PRO's remote admin access; the built-in admin role ).
		 *
		 * The built-in admin role ( role 1 ) counts whatever its switch says: the store's own checks and the desktop app's sign-in
		 * read user_level 'admin' itself. Every role the name matches is asked ( the column compares without case or accents ).
		 *
		 * @param string $label Role name.
		 * @return bool
		 */
		public static function role_grants_admin( $label ) {
			global $wpdb;
			$label = trim( (string) $label );
			if ( '' === $label ) {
				return false;
			}
			if ( 'admin' === strtolower( $label ) ) {
				return true;
			}
			return 0 < (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_role WHERE role_label = %s AND ( admin_access = 1 OR role_id = %d )', $label, self::ADMIN_ROLE_ID ) );
		}

		/**
		 * The account holds a role that opens the store's admin.
		 *
		 * @param int $user_id Store account.
		 * @return bool
		 */
		public static function holds_admin_role( $user_id ) {
			$row = self::row( $user_id );
			return $row && self::role_grants_admin( $row->user_level );
		}

		/**
		 * Make or change an account.
		 *
		 * Keys ( all optional on an update; a new account needs an email ): email, email_other ( a second address copied on
		 * receipts ), first_name, last_name, user_level ( the role's name; '' = shopper ), is_subscriber, exclude_tax,
		 * exclude_shipping, allow_shipping_bypass, is_stripe_test_user, user_notes ( staff notes ), vat_registration_number,
		 * password ( as typed; a new account without one gets a random password nobody is told ), billing and shipping ( arrays
		 * of ADDRESS_KEYS ). Args: context ( wpeasycart_account_added's: admin ), check_role ( refuse a role the store does
		 * not have ), source ( where a newsletter sign-up made by this save comes from, e.g. api: kept in the consent record
		 * with no visitor address; '' = the request's own, wp_easycart_subscribers::source() ).
		 *
		 * @param array $data    Account data.
		 * @param int   $user_id 0 = a new account.
		 * @param array $args    Args.
		 * @return int|WP_Error Store account.
		 */
		public static function save( $data, $user_id = 0, $args = array() ) {
			$args    = wp_parse_args(
				(array) $args,
				array(
					'context'    => 'admin',
					'check_role' => false,
					'source'     => '',
				)
			);
			$data    = is_array( $data ) ? $data : array();
			$user_id = (int) $user_id;
			$row     = null;
			if ( $user_id > 0 ) {
				$row = self::row( $user_id );
				if ( ! $row ) {
					return new WP_Error( 'wp_easycart_customer_not_found', __( 'Customer not found.', 'wp-easycart' ) );
				}
			}
			$is_new = ! $row;
			$clean  = self::clean( $data );

			if ( $is_new || array_key_exists( 'email', $clean ) ) {
				$email = isset( $clean['email'] ) ? $clean['email'] : '';
				if ( '' === $email || ! is_email( $email ) ) {
					return new WP_Error( 'wp_easycart_customer_email', __( 'Please enter a valid email address.', 'wp-easycart' ) );
				}
				/* An update checks only a changed email: two older accounts that already share one can still be edited. */
				if ( ( $is_new || strtolower( trim( (string) $row->email ) ) !== strtolower( $email ) ) && self::email_owner( $email, $user_id ) ) {
					return new WP_Error( 'wp_easycart_customer_email_taken', __( 'Another account already uses this email address.', 'wp-easycart' ) );
				}
			}
			if ( array_key_exists( 'user_level', $clean ) || $is_new ) {
				$clean['user_level'] = ( isset( $clean['user_level'] ) && '' !== $clean['user_level'] ) ? $clean['user_level'] : self::DEFAULT_ROLE;
				$unchanged           = ! $is_new && $clean['user_level'] === (string) $row->user_level;
				if ( $args['check_role'] && ! $unchanged && ! self::role_exists( $clean['user_level'] ) ) {
					return new WP_Error( 'wp_easycart_customer_role', __( 'That role does not exist.', 'wp-easycart' ) );
				}
			}

			$password = isset( $data['password'] ) && is_scalar( $data['password'] ) ? (string) $data['password'] : ''; // Passwords are used as typed, never sanitized.
			if ( $is_new && '' === $password ) {
				$password = wp_generate_password( 24, true, false ); /* no slashes or quotes, as the customer editor makes one */
			}

			if ( $is_new ) {
				return self::insert( $clean, $password, $args );
			}
			return self::update( $row, $clean, $password, $args );
		}

		/**
		 * The newsletter list follows the account, with the sign-up's source when the caller names one ( set for the call
		 * only: wp_easycart_subscribers otherwise guesses it from the request, and a request's posted fields could pass for a
		 * storefront sign-up and keep the caller's address ).
		 *
		 * @param string $source        Source slug ( '' = the request's own ).
		 * @param string $email         Address.
		 * @param int    $subscribed    1 = on the list.
		 * @param string $first         First name.
		 * @param string $last          Last name.
		 * @param bool   $was           Was on the list ( null = not known ).
		 * @param string $old_email     The address before a change.
		 */
		private static function sync_list( $source, $email, $subscribed, $first, $last, $was, $old_email = '' ) {
			$source = sanitize_key( (string) $source );
			if ( '' !== $source ) {
				wp_easycart_subscribers::set_source( $source );
			}
			wp_easycart_subscribers::sync_account( $email, $subscribed, $first, $last, $was, $old_email );
			if ( '' !== $source ) {
				wp_easycart_subscribers::set_source( '' );
			}
		}

		/**
		 * A new account.
		 *
		 * @param array  $clean    Cleaned data.
		 * @param string $password Password as typed.
		 * @param array  $args     Args.
		 * @return int|WP_Error
		 */
		private static function insert( $clean, $password, $args ) {
			global $wpdb;
			$columns = array(
				'email'                   => $clean['email'],
				'password'                => self::hash( $password ),
				'first_name'              => isset( $clean['first_name'] ) ? $clean['first_name'] : '',
				'last_name'               => isset( $clean['last_name'] ) ? $clean['last_name'] : '',
				'user_level'              => $clean['user_level'],
				'user_notes'              => isset( $clean['user_notes'] ) ? $clean['user_notes'] : '',
				'vat_registration_number' => isset( $clean['vat_registration_number'] ) ? $clean['vat_registration_number'] : '',
				'email_other'             => isset( $clean['email_other'] ) ? $clean['email_other'] : '',
			);
			foreach ( self::FLAGS as $flag ) {
				$columns[ $flag ] = isset( $clean[ $flag ] ) ? $clean[ $flag ] : 0;
			}
			if ( false === $wpdb->insert( 'ec_user', $columns, self::formats( $columns ) ) ) {
				return new WP_Error( 'wp_easycart_customer_db', __( 'The customer could not be saved.', 'wp-easycart' ) );
			}
			$user_id = (int) $wpdb->insert_id;
			if ( function_exists( 'wp_easycart_maintain_admin_password_backup' ) ) {
				wp_easycart_maintain_admin_password_backup( $user_id, $password );
			}
			$billing_id  = self::write_address( $user_id, 0, isset( $clean['billing'] ) ? $clean['billing'] : array() );
			$shipping_id = self::write_address( $user_id, 0, isset( $clean['shipping'] ) ? $clean['shipping'] : array() );
			$wpdb->update(
				'ec_user',
				array(
					'default_billing_address_id'  => $billing_id,
					'default_shipping_address_id' => $shipping_id,
				),
				array( 'user_id' => $user_id ),
				array( '%d', '%d' ),
				array( '%d' )
			);

			// Through ec_db ( wp_easycart_subscribers ), so the newsletter hooks fire and an existing sign-up keeps its consent
			// record; a new account saved unticked leaves an existing newsletter sign-up alone.
			self::sync_list( $args['source'], $columns['email'], (int) $columns['is_subscriber'], $columns['first_name'], $columns['last_name'], null );
			if ( function_exists( 'mymail' ) ) {
				mymail( 'subscribers' )->add(
					array(
						'firstname' => $columns['first_name'],
						'lastname'  => $columns['last_name'],
						'email'     => $columns['email'],
						'status'    => 1,
					),
					false
				);
			}
			/* The password slashed, as WordPress's own forms post it ( WordPress User Sync reads it that way ). */
			do_action( 'wpeasycart_account_added', $user_id, $columns['email'], wp_slash( $password ), (string) $args['context'] );
			return $user_id;
		}

		/**
		 * A change to an account: only what was given.
		 *
		 * @param object $row      The account as it is.
		 * @param array  $clean    Cleaned data.
		 * @param string $password Password as typed ( '' = keep ).
		 * @param array  $args     save()'s args.
		 * @return int
		 */
		private static function update( $row, $clean, $password, $args ) {
			global $wpdb;
			$user_id = (int) $row->user_id;
			foreach (
				array(
					'billing'  => 'default_billing_address_id',
					'shipping' => 'default_shipping_address_id',
				) as $side => $column
			) {
				if ( ! isset( $clean[ $side ] ) ) {
					continue;
				}
				$address_id = self::write_address( $user_id, (int) $row->{$column}, $clean[ $side ] );
				if ( $address_id !== (int) $row->{$column} ) {
					$wpdb->update( 'ec_user', array( $column => $address_id ), array( 'user_id' => $user_id ), array( '%d' ), array( '%d' ) );
				}
			}

			$touches_list = false;
			foreach ( array( 'email', 'is_subscriber', 'first_name', 'last_name' ) as $key ) {
				$touches_list = $touches_list || array_key_exists( $key, $clean );
			}
			if ( $touches_list ) {
				// Acting on what changed: the subscription follows a changed email, keeps its consent record and the newsletter
				// hooks fire.
				self::sync_list(
					$args['source'],
					isset( $clean['email'] ) ? $clean['email'] : (string) $row->email,
					isset( $clean['is_subscriber'] ) ? $clean['is_subscriber'] : (int) $row->is_subscriber,
					isset( $clean['first_name'] ) ? $clean['first_name'] : (string) $row->first_name,
					isset( $clean['last_name'] ) ? $clean['last_name'] : (string) $row->last_name,
					1 === (int) $row->is_subscriber,
					(string) $row->email
				);
			}

			$columns = array_diff_key( $clean, array_flip( array( 'billing', 'shipping' ) ) );
			if ( '' !== $password ) {
				$columns['password'] = self::hash( $password );
			}
			if ( $columns ) {
				$wpdb->update( 'ec_user', $columns, array( 'user_id' => $user_id ), self::formats( $columns ), array( '%d' ) );
			}
			if ( '' !== $password ) {
				if ( function_exists( 'wp_easycart_maintain_admin_password_backup' ) ) {
					wp_easycart_maintain_admin_password_backup( $user_id, $password );
				}
				wp_easycart_wordpress_users::password_set( $user_id, wp_slash( $password ), 'admin' ); /* WordPress User Sync */
			}

			do_action( 'wpeasycart_account_updated', $user_id );
			if ( class_exists( 'wp_easycart_cache' ) ) {
				wp_easycart_cache::forget_user( $user_id );
			} else {
				wp_cache_delete( 'wpeasycart-user-' . $user_id, 'wpeasycart-user' );
			}
			return $user_id;
		}

		/**
		 * Save an address: the saved row changed in the fields given, or a new row when there is none. A default address row
		 * that belongs to another account ( never written that way, but older data may share one ) is never rewritten: the
		 * account gets a new row with its fields and the ones given.
		 *
		 * @param int   $user_id    Store account.
		 * @param int   $address_id The account's default address of that kind ( 0 = none ).
		 * @param array $fields     Cleaned address fields.
		 * @return int Address id.
		 */
		private static function write_address( $user_id, $address_id, $fields ) {
			global $wpdb;
			$saved   = $address_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_address WHERE address_id = %d', $address_id ) ) : null;
			$current = ( $saved && in_array( (int) $saved->user_id, array( 0, (int) $user_id ), true ) ) ? $saved : null;
			$merged  = array();
			foreach ( self::ADDRESS_KEYS as $key ) {
				$merged[ $key ] = array_key_exists( $key, $fields ) ? $fields[ $key ] : ( $saved && isset( $saved->{$key} ) ? (string) $saved->{$key} : '' );
			}
			/* The country and region as checkout keeps them ( their codes ), whatever was given. */
			if ( class_exists( 'wp_easycart_address' ) && method_exists( 'wp_easycart_address', 'country_code' ) ) {
				$merged['country'] = wp_easycart_address::country_code( $merged['country'] );
				$merged['state']   = wp_easycart_address::region_code( $merged['country'], $merged['state'] );
			}
			if ( $current ) {
				$changed = array();
				foreach ( $merged as $key => $value ) {
					$saved = isset( $current->{$key} ) ? (string) $current->{$key} : '';
					if ( $saved !== (string) $value ) {
						$changed[ $key ] = $value;
					}
				}
				if ( $changed ) {
					$wpdb->update( 'ec_address', $changed, array( 'address_id' => (int) $current->address_id ), array_fill( 0, count( $changed ), '%s' ), array( '%d' ) );
				}
				return (int) $current->address_id;
			}
			$wpdb->insert( 'ec_address', array_merge( array( 'user_id' => (int) $user_id ), $merged ), array_merge( array( '%d' ), array_fill( 0, count( $merged ), '%s' ) ) );
			return (int) $wpdb->insert_id;
		}

		/**
		 * The keys given, cleaned ( names and addresses as text, the role as text, flags 1 or 0, emails as emails ).
		 *
		 * @param array $data Raw data.
		 * @return array
		 */
		private static function clean( $data ) {
			$clean = array();
			foreach ( array( 'first_name', 'last_name', 'user_level', 'vat_registration_number' ) as $key ) {
				if ( array_key_exists( $key, $data ) && ( is_scalar( $data[ $key ] ) || null === $data[ $key ] ) ) {
					$clean[ $key ] = self::text( $data[ $key ] );
				}
			}
			foreach ( array( 'email', 'email_other' ) as $key ) {
				if ( array_key_exists( $key, $data ) && ( is_scalar( $data[ $key ] ) || null === $data[ $key ] ) ) {
					$clean[ $key ] = sanitize_email( trim( (string) $data[ $key ] ) );
				}
			}
			if ( array_key_exists( 'user_notes', $data ) && ( is_scalar( $data['user_notes'] ) || null === $data['user_notes'] ) ) {
				$clean['user_notes'] = sanitize_textarea_field( (string) $data['user_notes'] );
			}
			foreach ( self::FLAGS as $flag ) {
				if ( array_key_exists( $flag, $data ) ) {
					$clean[ $flag ] = ! empty( $data[ $flag ] ) && 'false' !== $data[ $flag ] ? 1 : 0;
				}
			}
			foreach ( array( 'billing', 'shipping' ) as $side ) {
				if ( isset( $data[ $side ] ) && is_array( $data[ $side ] ) ) {
					$address = array();
					foreach ( self::ADDRESS_KEYS as $key ) {
						if ( array_key_exists( $key, $data[ $side ] ) && ( is_scalar( $data[ $side ][ $key ] ) || null === $data[ $side ][ $key ] ) ) {
							$address[ $key ] = self::text( $data[ $side ][ $key ] );
						}
					}
					$clean[ $side ] = $address;
				}
			}
			return $clean;
		}

		/**
		 * One line of text, at most 255 characters ( the columns' size ).
		 *
		 * @param mixed $value Value.
		 * @return string
		 */
		private static function text( $value ) {
			$value = sanitize_text_field( (string) $value );
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 255 ) : substr( $value, 0, 255 );
		}

		/**
		 * A password hashed as the store hashes it ( filter wpeasycart_password_hash ).
		 *
		 * @param string $password As typed.
		 * @return string
		 */
		private static function hash( $password ) {
			return apply_filters( 'wpeasycart_password_hash', wp_easycart_hash_password( $password ), $password );
		}

		/**
		 * $wpdb formats for account columns.
		 *
		 * @param array $columns Column => value.
		 * @return string[]
		 */
		private static function formats( $columns ) {
			$formats = array();
			foreach ( array_keys( $columns ) as $column ) {
				$formats[] = in_array( $column, self::FLAGS, true ) ? '%d' : '%s';
			}
			return $formats;
		}
	}

endif;
