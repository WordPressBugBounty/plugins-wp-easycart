<?php
/**
 * WP EasyCart — customer roles from code ( WP EasyCart API ) ( 6.0.7 ).
 *
 * The static class wp_easycart_role_writer makes, renames and deletes customer roles ( ec_role ) the way Users › Customer roles
 * does. A customer's role is saved by its name ( ec_user.user_level ), so a rename moves the role's customers, role prices
 * ( ec_roleprice ) and admin panels ( ec_roleaccess ) to the new name and fires wpeasycart_user_role_renamed, on which Limit Access
 * rules, Flex-Fee rules and WP EasyCart PRO's offer conditions follow. A delete moves the role's customers to another role first.
 * The built-in roles ( admin, shopper ) are never renamed or deleted. The role screens' AJAX goes through it.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_role_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Customer roles from code.
	 */
	class wp_easycart_role_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/**
		 * The built-in roles: admin ( 1 ) and shopper ( 2 ).
		 */
		const BUILT_IN = array( 1, 2 );

		/**
		 * Where a deleted role's customers go when no other role is named ( shopper ).
		 */
		const DEFAULT_ROLE = 2;

		/**
		 * The longest role name ( the column's index length ).
		 */
		const MAX_LENGTH = 191;

		/**
		 * A role row, or null.
		 *
		 * @param int $role_id Role.
		 * @return object|null
		 */
		public static function row( $role_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_role WHERE role_id = %d', (int) $role_id ) );
			return $row ? $row : null;
		}

		/**
		 * The role with a name ( any letter case, as MySQL compares it ), or null.
		 *
		 * @param string $label  Role name.
		 * @param int    $except A role to leave out.
		 * @return object|null
		 */
		public static function by_label( $label, $except = 0 ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_role WHERE role_label = %s AND role_id != %d ORDER BY role_id LIMIT 1', (string) $label, (int) $except ) );
			return $row ? $row : null;
		}

		/**
		 * A built-in role.
		 *
		 * @param int $role_id Role.
		 * @return bool
		 */
		public static function is_built_in( $role_id ) {
			return in_array( (int) $role_id, self::BUILT_IN, true );
		}

		/**
		 * How many customers hold a role.
		 *
		 * @param string $label Role name.
		 * @return int
		 */
		public static function customers( $label ) {
			global $wpdb;
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_user WHERE user_level = %s', (string) $label ) );
		}

		/**
		 * A role's name, cleaned ( one line, at most MAX_LENGTH characters ).
		 *
		 * @param mixed $label Name.
		 * @return string
		 */
		public static function clean_label( $label ) {
			$label = is_scalar( $label ) ? trim( sanitize_text_field( (string) $label ) ) : '';
			return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, self::MAX_LENGTH ) : substr( $label, 0, self::MAX_LENGTH );
		}

		/**
		 * Make a role ( no admin access ). Fires wpeasycart_user_role_added.
		 *
		 * @param string $label Name.
		 * @return int|WP_Error Role id.
		 */
		public static function create( $label ) {
			global $wpdb;
			$label = self::clean_label( $label );
			if ( '' === $label ) {
				return new WP_Error( 'wp_easycart_role_name', __( 'A role name is required.', 'wp-easycart' ) );
			}
			if ( self::by_label( $label ) ) {
				return new WP_Error( 'wp_easycart_role_taken', __( 'A role with that name already exists.', 'wp-easycart' ) );
			}
			if ( false === $wpdb->insert(
				'ec_role',
				array(
					'role_label'   => $label,
					'admin_access' => 0,
				),
				array( '%s', '%d' )
			) ) {
				return new WP_Error( 'wp_easycart_role_db', __( 'The role could not be saved.', 'wp-easycart' ) );
			}
			$id = (int) $wpdb->insert_id;
			do_action( 'wpeasycart_user_role_added', $id );
			return $id;
		}

		/**
		 * Rename a role and / or change its admin access. Changes: label, admin_access. Args: panels ( an array of admin panel
		 * keys, already checked by the caller, saved as the role's panels while it has admin access; null leaves them ). Fires
		 * wpeasycart_user_role_renamed( $id, $label, $old ) after a rename, then wpeasycart_user_role_updated.
		 *
		 * @param int   $role_id Role.
		 * @param array $changes Changes.
		 * @param array $args    Args.
		 * @return array|WP_Error renamed_from ( '' when the name stayed ), label, admin_access.
		 */
		public static function update( $role_id, $changes, $args = array() ) {
			global $wpdb;
			$role = self::row( $role_id );
			if ( ! $role ) {
				return new WP_Error( 'wp_easycart_role_not_found', __( 'Role not found.', 'wp-easycart' ) );
			}
			$id      = (int) $role->role_id;
			$changes = is_array( $changes ) ? $changes : array();
			$args    = wp_parse_args( (array) $args, array( 'panels' => null ) );
			$old     = (string) $role->role_label;
			$label   = $old;
			if ( array_key_exists( 'label', $changes ) ) {
				$label = self::clean_label( $changes['label'] );
				if ( '' === $label ) {
					return new WP_Error( 'wp_easycart_role_name', __( 'A role name is required.', 'wp-easycart' ) );
				}
				if ( $label !== $old && self::is_built_in( $id ) ) {
					return new WP_Error( 'wp_easycart_role_built_in', __( 'Built-in roles cannot be renamed.', 'wp-easycart' ) );
				}
				if ( $label !== $old && self::by_label( $label, $id ) ) {
					return new WP_Error( 'wp_easycart_role_taken', __( 'A role with that name already exists.', 'wp-easycart' ) );
				}
			}
			$access = array_key_exists( 'admin_access', $changes ) ? ( empty( $changes['admin_access'] ) ? 0 : 1 ) : (int) $role->admin_access;

			$renamed_from = '';
			$moved        = array();
			if ( $label !== $old ) {
				$renamed_from = $old;
				$moved        = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM ec_user WHERE user_level = %s', $old ) ) );
				/* A customer's role is saved by its name: move them, the role prices and the admin panels to the new one. */
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET user_level = %s WHERE user_level = %s', $label, $old ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_roleprice SET role_label = %s WHERE role_label = %s', $label, $old ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ec_roleaccess SET role_label = %s WHERE role_label = %s', $label, $old ) );
			}
			$wpdb->update(
				'ec_role',
				array(
					'role_label'   => $label,
					'admin_access' => $access,
				),
				array( 'role_id' => $id ),
				array( '%s', '%d' ),
				array( '%d' )
			);
			if ( is_array( $args['panels'] ) ) {
				$wpdb->delete( 'ec_roleaccess', array( 'role_label' => $label ) );
				if ( $access ) {
					foreach ( array_unique( array_map( 'sanitize_key', $args['panels'] ) ) as $panel ) {
						if ( '' !== $panel ) {
							$wpdb->insert(
								'ec_roleaccess',
								array(
									'role_label'  => $label,
									'admin_panel' => $panel,
								),
								array( '%s', '%s' )
							);
						}
					}
				}
			}
			if ( '' !== $renamed_from ) {
				self::forget_users( $moved );
				/**
				 * A role was renamed, after its users, role prices and admin access moved to the new name. Anything else that
				 * saved the role's name follows it here ( WP EasyCart PRO's Customer role offer conditions; 6.0.6: Limit Access
				 * rules, wp_easycart_page_access::role_renamed(), and Flex-Fee rules, ec_tax::fee_role_renamed() ).
				 *
				 * @since 6.0.4
				 *
				 * @param int    $id           ec_role.role_id.
				 * @param string $label        The new name ( ec_role.role_label, ec_user.user_level ).
				 * @param string $renamed_from The old name.
				 */
				do_action( 'wpeasycart_user_role_renamed', $id, $label, $renamed_from );
			}
			do_action( 'wpeasycart_user_role_updated', $id );
			return array(
				'renamed_from' => $renamed_from,
				'label'        => $label,
				'admin_access' => $access,
			);
		}

		/**
		 * Delete a role: its customers move to another role ( default shopper ), its role prices and admin panels go. Fires
		 * wpeasycart_user_role_deleting before and wpeasycart_user_role_deleted after.
		 *
		 * @param int $role_id Role.
		 * @param int $move_to The role its customers move to.
		 * @return array|WP_Error What was deleted: role ( the row ), prices and access ( rows ), users ( ids ), moved_to ( name ),
		 *                        so the caller can offer to put it back.
		 */
		public static function delete( $role_id, $move_to = self::DEFAULT_ROLE ) {
			global $wpdb;
			$role = self::row( $role_id );
			if ( ! $role ) {
				return new WP_Error( 'wp_easycart_role_not_found', __( 'Role not found.', 'wp-easycart' ) );
			}
			$id = (int) $role->role_id;
			if ( self::is_built_in( $id ) ) {
				return new WP_Error( 'wp_easycart_role_built_in', __( 'Built-in roles cannot be deleted.', 'wp-easycart' ) );
			}
			$to = self::row( $move_to );
			if ( ! $to ) {
				$to = self::row( self::DEFAULT_ROLE );
			}
			if ( $to && (int) $to->role_id === $id ) {
				return new WP_Error( 'wp_easycart_role_move_to', __( 'Choose another role for its customers.', 'wp-easycart' ) );
			}
			$label    = (string) $role->role_label;
			$snapshot = array(
				'role'     => (array) $role,
				'prices'   => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_roleprice WHERE role_label = %s', $label ), ARRAY_A ),
				'access'   => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_roleaccess WHERE role_label = %s', $label ), ARRAY_A ),
				'users'    => array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM ec_user WHERE user_level = %s', $label ) ) ),
				'moved_to' => $to ? (string) $to->role_label : 'shopper',
			);
			do_action( 'wpeasycart_user_role_deleting', $id );
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_user SET user_level = %s WHERE user_level = %s', $snapshot['moved_to'], $label ) );
			$wpdb->delete( 'ec_roleprice', array( 'role_label' => $label ) );
			$wpdb->delete( 'ec_roleaccess', array( 'role_label' => $label ) );
			$wpdb->delete( 'ec_role', array( 'role_id' => $id ) );
			self::forget_users( $snapshot['users'] );
			do_action( 'wpeasycart_user_role_deleted', $id );
			return $snapshot;
		}

		/**
		 * Forget the cached accounts whose role moved.
		 *
		 * @param int[] $user_ids Store accounts.
		 */
		private static function forget_users( $user_ids ) {
			if ( ! class_exists( 'wp_easycart_cache' ) ) {
				return;
			}
			foreach ( (array) $user_ids as $user_id ) {
				wp_easycart_cache::forget_user( (int) $user_id );
			}
		}
	}

endif;
