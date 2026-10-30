<?php
/**
 * WP EasyCart — shipping receipts ( 6.0.6 ).
 *
 * What the store paid to send an order or one of its packages, kept for chargebacks and lost package claims: the
 * receipt's number, amount, date, a note and a photo of the paper receipt, and who captured it last and when ( by / at:
 * every save stamps them ). Order level on ec_order ( shipping_receipt_* ),
 * package level on ec_order_shipment ( receipt_* ); shipment 0 means the order itself. EC_UPGRADE_DB 135, step
 * wpeasycart_sql_6_0_6_shipping_receipts.
 *
 * Photos are private: JPEG or PNG only ( checked as a real image ), at most MAX_BYTES, stored under a random name in
 * dir() behind the customer uploads deny rules ( wp_easycart_customer_uploads::protect() ), and served to staff only
 * through admin-post.php?action=wp_easycart_shipping_receipt ( download_url() ). WP EasyCart PRO's app API
 * ( ec_admin_orders ) and the order screen read and write through this class.
 *
 * @package wp-easycart
 * @since   6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_shipping_receipts' ) ) :

	/**
	 * Shipping receipts on orders and packages.
	 */
	class wp_easycart_shipping_receipts {

		/** The database version that holds the receipt columns. */
		const DB = 135;

		/** Largest photo kept ( bytes, after the app shrinks it ). Filter wp_easycart_shipping_receipt_max_bytes. */
		const MAX_BYTES = 5242880;

		/** The admin-post action that serves a photo to staff. */
		const DOWNLOAD_ACTION = 'wp_easycart_shipping_receipt';

		/** Receipt key => order column. */
		const ORDER_COLUMNS = array(
			'number' => 'shipping_receipt_number',
			'amount' => 'shipping_receipt_amount',
			'date'   => 'shipping_receipt_date',
			'note'   => 'shipping_receipt_note',
			'file'   => 'shipping_receipt_file',
			'by'     => 'shipping_receipt_by',
			'at'     => 'shipping_receipt_at',
		);

		/** Receipt key => package column. */
		const PACKAGE_COLUMNS = array(
			'number' => 'receipt_number',
			'amount' => 'receipt_amount',
			'date'   => 'receipt_date',
			'note'   => 'receipt_note',
			'file'   => 'receipt_file',
			'by'     => 'receipt_by',
			'at'     => 'receipt_at',
		);

		/**
		 * Hooks ( from inc/ec_config.php ).
		 */
		public static function init() {
			add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( __CLASS__, 'handle_download' ) );
		}

		/**
		 * Whether the receipt columns exist.
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * Whether the person may see and change receipts ( the order screen's rule ).
		 *
		 * @return bool
		 */
		public static function can_manage() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) || current_user_can( 'wpec_orders' );
		}

		// Reading.

		/**
		 * The row a receipt lives on: the order, or one of its packages.
		 *
		 * @param int $order_id    Order id.
		 * @param int $shipment_id Package id, 0 = the order.
		 * @return array|null { table, key, id, columns, row } or null when the order or package is not there.
		 */
		private static function target( $order_id, $shipment_id ) {
			global $wpdb;
			$order_id    = (int) $order_id;
			$shipment_id = (int) $shipment_id;
			if ( $order_id <= 0 || $shipment_id < 0 || ! self::ready() ) {
				return null;
			}
			if ( 0 === $shipment_id ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, shipping_receipt_number, shipping_receipt_amount, shipping_receipt_date, shipping_receipt_note, shipping_receipt_file, shipping_receipt_by, shipping_receipt_at FROM ec_order WHERE order_id = %d', $order_id ) );
				return $row ? array(
					'table'   => 'ec_order',
					'key'     => 'order_id',
					'id'      => $order_id,
					'columns' => self::ORDER_COLUMNS,
					'row'     => $row,
				) : null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT shipment_id, order_id, receipt_number, receipt_amount, receipt_date, receipt_note, receipt_file, receipt_by, receipt_at FROM ec_order_shipment WHERE shipment_id = %d AND order_id = %d', $shipment_id, $order_id ) );
			return $row ? array(
				'table'   => 'ec_order_shipment',
				'key'     => 'shipment_id',
				'id'      => $shipment_id,
				'columns' => self::PACKAGE_COLUMNS,
				'row'     => $row,
			) : null;
		}

		/**
		 * A receipt as the API and the order screen read it.
		 *
		 * @param int $order_id    Order id.
		 * @param int $shipment_id Package id, 0 = the order.
		 * @return array|null { order_id, shipment_id, number, amount, date ( Y-m-d H:i:s or '' ), note, has_photo, photo_type,
		 *                    captured_by, captured_at ( Y-m-d H:i:s site time or '' ), empty }
		 */
		public static function get( $order_id, $shipment_id = 0 ) {
			$target = self::target( $order_id, $shipment_id );
			if ( ! $target ) {
				return null;
			}
			return self::shape( (int) $order_id, (int) $shipment_id, $target['row'], $target['columns'] );
		}

		/**
		 * A row's receipt.
		 *
		 * @param int    $order_id    Order id.
		 * @param int    $shipment_id Package id.
		 * @param object $row         Row.
		 * @param array  $columns     Receipt key => column.
		 * @return array
		 */
		private static function shape( $order_id, $shipment_id, $row, $columns ) {
			$date = isset( $row->{$columns['date']} ) ? (string) $row->{$columns['date']} : '';
			if ( '' === $date || 0 === strpos( $date, '0000-00-00' ) ) {
				$date = '';
			}
			$file             = isset( $row->{$columns['file']} ) ? (string) $row->{$columns['file']} : '';
			$receipt          = array(
				'order_id'    => $order_id,
				'shipment_id' => $shipment_id,
				'number'      => isset( $row->{$columns['number']} ) ? (string) $row->{$columns['number']} : '',
				'amount'      => isset( $row->{$columns['amount']} ) ? round( (float) $row->{$columns['amount']}, 2 ) : 0.0,
				'date'        => $date,
				'note'        => isset( $row->{$columns['note']} ) ? (string) $row->{$columns['note']} : '',
				'has_photo'   => '' !== $file && '' !== self::path( $file ),
				'photo_type'  => '' !== $file ? self::mime_for( $file ) : '',
				'captured_by' => isset( $row->{$columns['by']} ) ? (string) $row->{$columns['by']} : '',
				'captured_at' => isset( $row->{$columns['at']} ) && 0 !== strpos( (string) $row->{$columns['at']}, '0000-00-00' ) ? (string) $row->{$columns['at']} : '',
			);
			$receipt['empty'] = '' === $receipt['number'] && 0.0 === (float) $receipt['amount'] && '' === $receipt['date'] && '' === $receipt['note'] && ! $receipt['has_photo'];
			return $receipt;
		}

		/**
		 * Every receipt on an order: the order's own and one per outgoing package.
		 *
		 * @param int $order_id Order id.
		 * @return array|null { order: receipt, packages: [ receipt + label, carrier, tracking_number, status ] }
		 */
		public static function for_order( $order_id ) {
			global $wpdb;
			$order = self::get( $order_id, 0 );
			if ( ! $order ) {
				return null;
			}
			$packages = array();
			$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_order_shipment WHERE order_id = %d AND is_return = 0 ORDER BY sort_order ASC, shipment_id ASC', (int) $order_id ) );
			$number   = 0;
			foreach ( (array) $rows as $row ) {
				++$number;
				$receipt                    = self::shape( (int) $order_id, (int) $row->shipment_id, $row, self::PACKAGE_COLUMNS );
				$receipt['label']           = sprintf( /* translators: %d: package number on the order. */ __( 'Package %d', 'wp-easycart' ), $number );
				$receipt['carrier']         = (string) $row->carrier;
				$receipt['tracking_number'] = (string) $row->tracking_number;
				$receipt['status']          = (string) $row->status;
				$packages[]                 = $receipt;
			}
			return array(
				'order'    => $order,
				'packages' => $packages,
			);
		}

		/**
		 * Whether an order has any receipt to show.
		 *
		 * @param int $order_id Order id.
		 * @return bool
		 */
		public static function has_any( $order_id ) {
			$all = self::for_order( $order_id );
			if ( ! $all ) {
				return false;
			}
			if ( ! $all['order']['empty'] ) {
				return true;
			}
			foreach ( $all['packages'] as $receipt ) {
				if ( ! $receipt['empty'] ) {
					return true;
				}
			}
			return false;
		}

		// Writing.

		/**
		 * Save a receipt's fields. Only the keys given change; '' clears a field.
		 *
		 * @param int    $order_id    Order id.
		 * @param int    $shipment_id Package id, 0 = the order.
		 * @param array  $fields      number, amount, date ( Y-m-d or Y-m-d H:i:s ), note.
		 * @param string $by          Who captured it ( null = the signed-in WordPress user ).
		 * @return array|WP_Error The receipt as saved.
		 */
		public static function save( $order_id, $shipment_id, $fields, $by = null ) {
			global $wpdb;
			$target = self::target( $order_id, $shipment_id );
			if ( ! $target ) {
				return new WP_Error( 'not_found', __( 'That order or package was not found.', 'wp-easycart' ) );
			}
			$fields = is_array( $fields ) ? $fields : (array) $fields;
			$data   = array();
			if ( array_key_exists( 'number', $fields ) ) {
				$data[ $target['columns']['number'] ] = substr( sanitize_text_field( (string) $fields['number'] ), 0, 100 );
			}
			if ( array_key_exists( 'amount', $fields ) ) {
				$amount = str_replace( ',', '.', trim( (string) $fields['amount'] ) );
				if ( '' !== $amount && ( ! is_numeric( $amount ) || (float) $amount < 0 ) ) {
					return new WP_Error( 'amount', __( 'The receipt amount must be a number of 0 or more.', 'wp-easycart' ) );
				}
				$data[ $target['columns']['amount'] ] = round( (float) $amount, 3 );
			}
			if ( array_key_exists( 'date', $fields ) ) {
				$date = trim( (string) $fields['date'] );
				if ( '' === $date ) {
					$data[ $target['columns']['date'] ] = null;
				} elseif ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
					$data[ $target['columns']['date'] ] = sprintf( '%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], isset( $m[4] ) ? $m[4] : '00', isset( $m[5] ) ? $m[5] : '00', ! empty( $m[6] ) ? $m[6] : '00' );
				} else {
					return new WP_Error( 'date', __( 'The receipt date must look like 2026-10-27.', 'wp-easycart' ) );
				}
			}
			if ( array_key_exists( 'note', $fields ) ) {
				$data[ $target['columns']['note'] ] = substr( sanitize_textarea_field( (string) $fields['note'] ), 0, 2000 );
			}
			if ( $data ) {
				$data = array_merge( $data, self::stamp( $target, $by ) );
				if ( false === $wpdb->update( $target['table'], $data, array( $target['key'] => $target['id'] ) ) ) {
					return new WP_Error( 'database', __( 'The receipt could not be saved.', 'wp-easycart' ) );
				}
				self::changed( $order_id, $shipment_id, 'fields' );
			}
			return self::get( $order_id, $shipment_id );
		}

		/**
		 * Keep a photo of a receipt, replacing the one before.
		 *
		 * @param int    $order_id    Order id.
		 * @param int    $shipment_id Package id, 0 = the order.
		 * @param string $bytes       The image file's contents.
		 * @param string $by          Who captured it ( null = the signed-in WordPress user ).
		 * @return array|WP_Error The receipt as saved.
		 */
		public static function save_photo( $order_id, $shipment_id, $bytes, $by = null ) {
			global $wpdb;
			$target = self::target( $order_id, $shipment_id );
			if ( ! $target ) {
				return new WP_Error( 'not_found', __( 'That order or package was not found.', 'wp-easycart' ) );
			}
			$bytes = (string) $bytes;
			$max   = (int) apply_filters( 'wp_easycart_shipping_receipt_max_bytes', self::MAX_BYTES );
			if ( '' === $bytes ) {
				return new WP_Error( 'photo', __( 'No photo was sent.', 'wp-easycart' ) );
			}
			if ( strlen( $bytes ) > $max ) {
				return new WP_Error( 'photo_size', sprintf( /* translators: %s: largest size, e.g. 5 MB. */ __( 'The photo is larger than %s.', 'wp-easycart' ), size_format( $max ) ) );
			}
			$info = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that is not an image is an answer, not a warning.
			$ext  = '';
			if ( is_array( $info ) && isset( $info[2] ) ) {
				if ( IMAGETYPE_JPEG === $info[2] ) {
					$ext = 'jpg';
				} elseif ( IMAGETYPE_PNG === $info[2] ) {
					$ext = 'png';
				}
			}
			if ( '' === $ext ) {
				return new WP_Error( 'photo_type', __( 'The photo must be a JPEG or PNG image.', 'wp-easycart' ) );
			}
			$dir = self::dir( true );
			if ( '' === $dir ) {
				return new WP_Error( 'photo_folder', __( 'The receipts folder could not be made. Check that wp-content can be written to.', 'wp-easycart' ) );
			}
			$name = (int) $order_id . '-' . (int) $shipment_id . '-' . bin2hex( random_bytes( 16 ) ) . '.' . $ext;
			if ( false === file_put_contents( $dir . '/' . $name, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a private folder WP_Filesystem may not reach.
				return new WP_Error( 'photo_write', __( 'The photo could not be saved.', 'wp-easycart' ) );
			}
			$old = (string) $target['row']->{$target['columns']['file']};
			if ( false === $wpdb->update( $target['table'], array_merge( array( $target['columns']['file'] => $name ), self::stamp( $target, $by ) ), array( $target['key'] => $target['id'] ) ) ) {
				self::remove_file( $name );
				return new WP_Error( 'database', __( 'The receipt could not be saved.', 'wp-easycart' ) );
			}
			if ( '' !== $old && $old !== $name ) {
				self::remove_file( $old );
			}
			self::changed( $order_id, $shipment_id, 'photo' );
			return self::get( $order_id, $shipment_id );
		}

		/**
		 * Remove a receipt's photo.
		 *
		 * @param int    $order_id    Order id.
		 * @param int    $shipment_id Package id, 0 = the order.
		 * @param string $by          Who removed it ( null = the signed-in WordPress user ).
		 * @return array|WP_Error The receipt as saved.
		 */
		public static function delete_photo( $order_id, $shipment_id, $by = null ) {
			global $wpdb;
			$target = self::target( $order_id, $shipment_id );
			if ( ! $target ) {
				return new WP_Error( 'not_found', __( 'That order or package was not found.', 'wp-easycart' ) );
			}
			$old = (string) $target['row']->{$target['columns']['file']};
			if ( '' !== $old ) {
				if ( false === $wpdb->update( $target['table'], array_merge( array( $target['columns']['file'] => '' ), self::stamp( $target, $by ) ), array( $target['key'] => $target['id'] ) ) ) {
					return new WP_Error( 'database', __( 'The receipt could not be saved.', 'wp-easycart' ) );
				}
				self::remove_file( $old );
				self::changed( $order_id, $shipment_id, 'photo_deleted' );
			}
			return self::get( $order_id, $shipment_id );
		}

		/**
		 * A receipt's photo on disk.
		 *
		 * @param int $order_id    Order id.
		 * @param int $shipment_id Package id, 0 = the order.
		 * @return array|null { path, type, name, size }
		 */
		public static function photo( $order_id, $shipment_id ) {
			$target = self::target( $order_id, $shipment_id );
			if ( ! $target ) {
				return null;
			}
			$file = (string) $target['row']->{$target['columns']['file']};
			$path = '' !== $file ? self::path( $file ) : '';
			if ( '' === $path ) {
				return null;
			}
			$ext = 'image/png' === self::mime_for( $file ) ? 'png' : 'jpg';
			return array(
				'path' => $path,
				'type' => self::mime_for( $file ),
				'name' => 'order-' . (int) $order_id . ( (int) $shipment_id > 0 ? '-package-' . (int) $shipment_id : '' ) . '-shipping-receipt.' . $ext,
				'size' => (int) filesize( $path ),
			);
		}

		/**
		 * Who saved a receipt and when: the name given ( the app's signed-in store user ), else the WordPress user.
		 *
		 * @param array       $target target().
		 * @param string|null $by     Name.
		 * @return array Column => value.
		 */
		private static function stamp( $target, $by ) {
			if ( null === $by ) {
				$user = wp_get_current_user();
				$by   = ( $user && $user->exists() ) ? (string) $user->display_name : '';
			}
			return array(
				$target['columns']['by'] => substr( sanitize_text_field( (string) $by ), 0, 255 ),
				$target['columns']['at'] => current_time( 'mysql' ),
			);
		}

		/**
		 * After a change: action wp_easycart_shipping_receipt_saved( $order_id, $shipment_id, $what ) ( fields | photo | photo_deleted ).
		 *
		 * @param int    $order_id    Order id.
		 * @param int    $shipment_id Package id.
		 * @param string $what        What changed.
		 */
		private static function changed( $order_id, $shipment_id, $what ) {
			do_action( 'wp_easycart_shipping_receipt_saved', (int) $order_id, (int) $shipment_id, $what );
		}

		// Files.

		/**
		 * The private receipts folder: the data folder's receipts, else wp-content/uploads/wp-easycart-receipts.
		 *
		 * @param bool $create Make it ( with its deny rules ) when missing.
		 * @return string Absolute path without a trailing slash, '' when none can be used.
		 */
		public static function dir( $create = false ) {
			if ( is_dir( EC_PLUGIN_DATA_DIRECTORY ) ) {
				$dir = EC_PLUGIN_DATA_DIRECTORY . '/receipts';
			} else {
				$uploads = wp_upload_dir( null, false );
				if ( empty( $uploads['basedir'] ) ) {
					return '';
				}
				$dir = rtrim( $uploads['basedir'], '/\\' ) . '/wp-easycart-receipts';
			}
			$dir = (string) apply_filters( 'wp_easycart_shipping_receipts_dir', $dir );
			if ( ! is_dir( $dir ) ) {
				if ( ! $create || ! wp_mkdir_p( $dir ) ) {
					return '';
				}
			}
			if ( $create && class_exists( 'wp_easycart_customer_uploads' ) ) {
				wp_easycart_customer_uploads::ensure_protected( $dir, 'uploads' );
			}
			return $dir;
		}

		/**
		 * A stored file's path, or '' for a name that is not one of ours or a file that is gone.
		 *
		 * @param string $file Stored name.
		 * @return string
		 */
		private static function path( $file ) {
			if ( ! preg_match( '/^\d+-\d+-[a-f0-9]{32}\.(jpg|png)$/', (string) $file ) ) {
				return '';
			}
			$dir = self::dir();
			return ( '' !== $dir && is_file( $dir . '/' . $file ) ) ? $dir . '/' . $file : '';
		}

		/**
		 * The type of a stored file.
		 *
		 * @param string $file Stored name.
		 * @return string
		 */
		private static function mime_for( $file ) {
			return '.png' === substr( (string) $file, -4 ) ? 'image/png' : 'image/jpeg';
		}

		/**
		 * Delete a stored file.
		 *
		 * @param string $file Stored name.
		 */
		private static function remove_file( $file ) {
			$path = self::path( $file );
			if ( '' !== $path ) {
				wp_delete_file( $path );
			}
		}

		// Staff download.

		/**
		 * The address staff open a receipt photo at.
		 *
		 * @param int  $order_id    Order id.
		 * @param int  $shipment_id Package id, 0 = the order.
		 * @param bool $download    Save rather than show.
		 * @return string
		 */
		public static function download_url( $order_id, $shipment_id, $download = false ) {
			$args = array(
				'action'      => self::DOWNLOAD_ACTION,
				'order_id'    => (int) $order_id,
				'shipment_id' => (int) $shipment_id,
				'_wpnonce'    => wp_create_nonce( 'wp-easycart-shipping-receipt-' . (int) $order_id ),
			);
			if ( $download ) {
				$args['download'] = 1;
			}
			return add_query_arg( $args, admin_url( 'admin-post.php' ) );
		}

		/**
		 * admin-post: send a receipt photo to staff.
		 */
		public static function handle_download() {
			$order_id    = isset( $_GET['order_id'] ) ? (int) $_GET['order_id'] : 0;
			$shipment_id = isset( $_GET['shipment_id'] ) ? (int) $_GET['shipment_id'] : 0;
			if ( ! self::can_manage() ) {
				wp_die( esc_html__( 'You do not have permission to see shipping receipts.', 'wp-easycart' ), '', array( 'response' => 403 ) );
			}
			check_admin_referer( 'wp-easycart-shipping-receipt-' . $order_id );
			$photo = self::photo( $order_id, $shipment_id );
			if ( ! $photo ) {
				wp_die( esc_html__( 'That receipt photo was not found.', 'wp-easycart' ), '', array( 'response' => 404 ) );
			}
			nocache_headers();
			header( 'Content-Type: ' . $photo['type'] );
			header( 'Content-Length: ' . $photo['size'] );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: ' . ( empty( $_GET['download'] ) ? 'inline' : 'attachment' ) . '; filename="' . $photo['name'] . '"' );
			readfile( $photo['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- a private file served to staff.
			exit;
		}
	}

	wp_easycart_shipping_receipts::init();

endif;
