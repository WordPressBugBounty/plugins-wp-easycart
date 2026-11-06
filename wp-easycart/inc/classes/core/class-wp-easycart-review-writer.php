<?php
/**
 * WP EasyCart — showing or hiding a customer review, from code ( WP EasyCart API ) ( 6.0.7 ).
 *
 * The static class wp_easycart_review_writer approves a review ( shown on the product page ) or takes it back ( hidden ), the
 * one way: a conditional UPDATE of ec_review.approved, then the hooks every admin path fired ( wpeasycart_review_approved /
 * wpeasycart_review_unapproved, wpeasycart_review_status_updated, wpeasycart_review_updated ) and what the storefront read
 * forgotten ( the rating summary, the review lists, the product rows: wp_easycart_cache::review_added() ). Products › Reviews,
 * its bulk actions and editor, the product editor's review switch and the older review screen go through it. A rule's held
 * reason ( ec_review.held_reason ) is kept: it shows again if the review is hidden later, as on Products › Reviews.
 *
 * Replies are ec_reviews::set_reply() ( Pro ).
 *
 * 6.0.7 ( the API's B11 ): create() adds a review from code ( an import from another platform: its date, name, email or customer,
 * shown or not; verified only when that person bought the product ) and delete() removes one, as Products › Reviews does
 * ( wpeasycart_review_deleting, then wpeasycart_review_deleted ); the admin's deletes go through it.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_review_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Reviews from code.
	 */
	class wp_easycart_review_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/**
		 * A review row, or null.
		 *
		 * @param int $review_id ec_review.review_id.
		 * @return object|null
		 */
		public static function row( $review_id ) {
			global $wpdb;
			if ( (int) $review_id <= 0 ) {
				return null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_review WHERE review_id = %d', (int) $review_id ) );
			return $row ? $row : null;
		}

		/**
		 * Show a review on the store ( approved ) or hide it.
		 *
		 * @param int    $review_id Review.
		 * @param bool   $approved  true = shown on the product page.
		 * @param string $source    Who asked ( admin, product_editor, api … ), passed to wp_easycart_review_approval_changed.
		 * @return bool|WP_Error true = changed, false = it already was, WP_Error wp_easycart_review_not_found.
		 */
		public static function set_approved( $review_id, $approved, $source = 'admin' ) {
			global $wpdb;
			$review_id = (int) $review_id;
			$approved  = $approved ? 1 : 0;
			if ( ! self::row( $review_id ) ) {
				return new WP_Error( 'wp_easycart_review_not_found', __( 'Review not found.', 'wp-easycart' ) );
			}
			/* Only a review that is not already so: two requests at once fire the hooks once. */
			$changed = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ec_review SET approved = %d WHERE review_id = %d AND approved <> %d', $approved, $review_id, $approved ) );
			if ( $changed <= 0 ) {
				return false;
			}
			self::changed( $review_id );
			if ( $approved ) {
				do_action( 'wpeasycart_review_approved', $review_id );
			} else {
				do_action( 'wpeasycart_review_unapproved', $review_id );
			}
			do_action( 'wpeasycart_review_status_updated', $review_id, $approved );
			do_action( 'wpeasycart_review_updated', $review_id );
			/**
			 * A review was shown on the store or hidden ( after the older hooks ).
			 *
			 * @since 6.0.7
			 *
			 * @param int    $review_id Review.
			 * @param bool   $approved  Shown now.
			 * @param string $source    Who asked.
			 */
			do_action( 'wp_easycart_review_approval_changed', $review_id, (bool) $approved, (string) $source );
			return true;
		}

		/**
		 * Add a review ( an import, or a review another system took ). Never the storefront's form: no request link is claimed and no
		 * moderation rule runs, the caller says whether it shows.
		 *
		 * @since 6.0.7
		 * @param array  $data   product_id ( required ), rating ( 1–5, required ), title, text, name, email, customer_id ( an ec_user ),
		 *                       date ( Unix time; default now, never later ), approved ( default false ).
		 * @param string $source Who asked ( api, import … ), passed to wp_easycart_review_created.
		 * @return int|WP_Error The review's ID; WP_Error wp_easycart_review_product | _rating | _customer | _email | _insert.
		 */
		public static function create( $data, $source = 'admin' ) {
			global $wpdb;
			$data       = is_array( $data ) ? $data : array();
			$product_id = isset( $data['product_id'] ) ? (int) $data['product_id'] : 0;
			if ( $product_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				return new WP_Error( 'wp_easycart_review_product', __( 'There is no such product.', 'wp-easycart' ) );
			}
			$rating = isset( $data['rating'] ) ? (int) $data['rating'] : 0;
			if ( $rating < 1 || $rating > 5 ) {
				return new WP_Error( 'wp_easycart_review_rating', __( 'A rating is 1 to 5 stars.', 'wp-easycart' ) );
			}
			$user_id = isset( $data['customer_id'] ) ? (int) $data['customer_id'] : 0;
			$account = null;
			if ( $user_id > 0 ) {
				$account = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, first_name, last_name, email FROM ec_user WHERE user_id = %d', $user_id ) );
				if ( ! $account ) {
					return new WP_Error( 'wp_easycart_review_customer', __( 'There is no such customer.', 'wp-easycart' ) );
				}
			}
			$email = isset( $data['email'] ) ? trim( (string) $data['email'] ) : '';
			if ( '' !== $email && ! is_email( $email ) ) {
				return new WP_Error( 'wp_easycart_review_email', __( 'That is not an email address.', 'wp-easycart' ) );
			}
			$email = '' !== $email ? sanitize_email( $email ) : ( $account && is_email( (string) $account->email ) ? (string) $account->email : '' );
			$name  = isset( $data['name'] ) ? trim( sanitize_text_field( (string) $data['name'] ) ) : '';
			if ( '' === $name && $account ) {
				$name = trim( (string) $account->first_name . ' ' . (string) $account->last_name );
			}
			$time = isset( $data['date'] ) && (int) $data['date'] > 0 ? min( (int) $data['date'], time() ) : time();
			/* date_submitted is a TIMESTAMP on the database's clock, as the storefront's insert writes it ( CURRENT_TIMESTAMP ). */
			$offset   = class_exists( 'wp_easycart_records' ) && method_exists( 'wp_easycart_records', 'db_offset' ) ? (int) wp_easycart_records::db_offset() : 0;
			$row      = array(
				'product_id'     => $product_id,
				'user_id'        => $user_id,
				'approved'       => ! empty( $data['approved'] ) ? 1 : 0,
				'rating'         => $rating,
				'title'          => function_exists( 'mb_substr' ) ? mb_substr( sanitize_text_field( isset( $data['title'] ) ? (string) $data['title'] : '' ), 0, 255 ) : substr( sanitize_text_field( isset( $data['title'] ) ? (string) $data['title'] : '' ), 0, 255 ),
				'description'    => sanitize_textarea_field( isset( $data['text'] ) ? (string) $data['text'] : '' ),
				'date_submitted' => gmdate( 'Y-m-d H:i:s', $time + $offset ),
				'reviewer_name'  => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 255 ) : substr( $name, 0, 255 ),
			);
			$extended = class_exists( 'ec_reviews' ) && ec_reviews::columns_exist();
			if ( $extended ) {
				$row['reviewer_email'] = $email;
				$row['verified']       = ec_reviews::is_verified_buyer( $product_id, $user_id, $email ) ? 1 : 0;
				$row['held_reason']    = '';
			}
			if ( ! $wpdb->insert( 'ec_review', $row ) ) {
				return new WP_Error( 'wp_easycart_review_insert', __( 'The review could not be saved.', 'wp-easycart' ) );
			}
			$review_id = (int) $wpdb->insert_id;
			self::changed( $review_id );
			do_action( 'wpeasycart_review_added', $review_id );
			/**
			 * A review was added from code ( after wpeasycart_review_added ).
			 *
			 * @since 6.0.7
			 *
			 * @param int    $review_id Review.
			 * @param string $source    Who asked.
			 */
			do_action( 'wp_easycart_review_created', $review_id, (string) $source );
			return $review_id;
		}

		/**
		 * Delete a review, as Products › Reviews does ( a reply goes with it ).
		 *
		 * @since 6.0.7
		 * @param int    $review_id Review.
		 * @param string $source    Who asked ( admin, api … ), passed to wpeasycart_review_deleted.
		 * @return array|WP_Error The row as it was ( for an undo ); WP_Error wp_easycart_review_not_found.
		 */
		public static function delete( $review_id, $source = 'admin' ) {
			global $wpdb;
			$review_id = (int) $review_id;
			$row       = $review_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_review WHERE review_id = %d', $review_id ), ARRAY_A ) : null;
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_review_not_found', __( 'Review not found.', 'wp-easycart' ) );
			}
			do_action( 'wpeasycart_review_deleting', $review_id );
			if ( ! $wpdb->delete( 'ec_review', array( 'review_id' => $review_id ) ) ) {
				return new WP_Error( 'wp_easycart_review_not_found', __( 'Review not found.', 'wp-easycart' ) ); /* another request deleted it first */
			}
			/* The row is gone, so its product's rating summary is forgotten by its id. */
			wp_cache_delete( 'ec-review-summary-' . (int) $row['product_id'], 'wpeasycart-reviews' );
			self::changed( 0 );
			/**
			 * A review was deleted ( after the row went ).
			 *
			 * @since 6.0.7
			 *
			 * @param int    $review_id Review.
			 * @param array  $row       The row as it was.
			 * @param string $source    Who asked.
			 */
			do_action( 'wpeasycart_review_deleted', $review_id, $row, (string) $source );
			return $row;
		}

		/**
		 * Forget what the storefront read about a review: the product's rating summary, the review lists and the product rows
		 * ( ratings show on product pages and store cards ).
		 *
		 * @param int $review_id Review.
		 */
		public static function changed( $review_id ) {
			if ( class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'review_added' ) ) {
				wp_easycart_cache::review_added( (int) $review_id );
			} elseif ( class_exists( 'ec_reviews' ) ) {
				ec_reviews::flush( (int) $review_id );
			}
		}
	}

endif;
