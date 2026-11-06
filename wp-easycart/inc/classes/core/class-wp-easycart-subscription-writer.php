<?php
/**
 * WP EasyCart — cancelling a subscription from code ( WP EasyCart API ) ( 6.0.7 ).
 *
 * The static class wp_easycart_subscription_writer cancels a Stripe subscription now or at the end of its period, and takes a
 * cancellation at the period's end back, the way WP EasyCart PRO's subscription screen does: a plan change waiting for renewal is
 * released first ( wp_easycart_subscription_changes::before_cancel(): Stripe refuses to cancel a subscription a schedule manages ),
 * Stripe is asked, then the store keeps the status Stripe answers ( wp_easycart_stripe_subscription_local_status() ) and fires
 * wpeasycart_subscription_canceled or wpeasycart_subscription_updated, which the order ledger ( cancelled_at ), the caches and the
 * extensions listen to. It needs no admin files. Subscriptions are billed through Stripe only ( 6.0.2 ); any other is refused.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_subscription_writer' ) ) :

	// phpcs:disable PEAR.NamingConventions.ValidClassName -- WP EasyCart class names are lower case.
	/**
	 * Cancel and resume subscriptions from code.
	 */
	class wp_easycart_subscription_writer {
		// phpcs:enable PEAR.NamingConventions.ValidClassName

		/**
		 * Store statuses of a subscription that has ended ( compared without case ).
		 */
		const ENDED = array( 'canceled', 'cancelled', 'ended', 'expired' );

		/**
		 * The subscription row, or null.
		 *
		 * @param int $subscription_id Subscription.
		 * @return object|null
		 */
		public static function row( $subscription_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_subscription WHERE subscription_id = %d', (int) $subscription_id ) );
			return $row ? $row : null;
		}

		/**
		 * The subscription has ended ( canceled, ended, expired ).
		 *
		 * @param object $row Subscription row.
		 * @return bool
		 */
		public static function has_ended( $row ) {
			return in_array( strtolower( trim( (string) $row->subscription_status ) ), self::ENDED, true );
		}

		/**
		 * Cancel a subscription.
		 *
		 * Stripe's answer decides the status kept: now = Canceled ( Stripe ends it at once, sends no more invoices; the
		 * customer.subscription.deleted webhook that follows sends the customer the subscription ended email, as for a cancel on
		 * WP EasyCart PRO's screen ), period_end = canceling ( billed no more, it runs until its paid period ends, then Stripe
		 * ends it ). A subscription Stripe no longer has is kept as Canceled. Cancelling at the period's end a subscription already
		 * set to is answered unchanged.
		 *
		 * One request at a time per subscription ( `lock()` ): a second cancel waiting on the first then finds it ended. The status
		 * is written only while it is still the one read, and the hooks fire after the lock is released ( a listener taking a
		 * MySQL named lock of its own would release this one on MySQL before 5.7 ).
		 *
		 * @param int   $subscription_id Subscription.
		 * @param array $args            when ( now | period_end ), source ( who asked: api, admin … ).
		 * @return array|WP_Error { status ( the store's status now ), changed ( bool ), when, missing ( Stripe no longer had it ) },
		 *                        or WP_Error wp_easycart_subscription_not_found | _ended | _gateway | _stripe | _when | _busy.
		 */
		public static function cancel( $subscription_id, $args = array() ) {
			$args = array_merge(
				array(
					'when'   => 'now',
					'source' => '',
				),
				(array) $args
			);
			if ( ! in_array( $args['when'], array( 'now', 'period_end' ), true ) ) {
				return new WP_Error( 'wp_easycart_subscription_when', __( 'A subscription is cancelled now or at the end of its period.', 'wp-easycart' ) );
			}
			if ( ! self::lock( $subscription_id ) ) {
				return self::busy();
			}
			$out = self::cancel_locked( (int) $subscription_id, $args );
			self::unlock( $subscription_id );
			return self::finish( $out, $args );
		}

		/**
		 * Take back a cancellation at the period's end: the subscription renews again.
		 *
		 * @param int   $subscription_id Subscription.
		 * @param array $args            source.
		 * @return array|WP_Error { status, changed, when ( resume ), missing }, or WP_Error wp_easycart_subscription_not_found |
		 *                        _ended | _not_canceling | _gateway | _stripe | _busy.
		 */
		public static function resume( $subscription_id, $args = array() ) {
			$args = array_merge( array( 'source' => '' ), (array) $args, array( 'when' => 'resume' ) );
			if ( ! self::lock( $subscription_id ) ) {
				return self::busy();
			}
			$out = self::resume_locked( (int) $subscription_id, $args );
			self::unlock( $subscription_id );
			return self::finish( $out, $args );
		}

		/**
		 * Hold a subscription for one change ( a cancel, a resume, WP EasyCart API's plan change ). Never hold it while taking
		 * another MySQL named lock.
		 *
		 * @param int $subscription_id Subscription.
		 * @param int $wait            Seconds to wait for another request holding it.
		 * @return bool Held.
		 */
		public static function lock( $subscription_id, $wait = 10 ) {
			global $wpdb;
			return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::lock_name( $subscription_id ), max( 0, (int) $wait ) ) );
		}

		/**
		 * Let the subscription go.
		 *
		 * @param int $subscription_id Subscription.
		 */
		public static function unlock( $subscription_id ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name( $subscription_id ) ) );
		}

		/**
		 * The lock's name.
		 *
		 * @param int $subscription_id Subscription.
		 * @return string
		 */
		private static function lock_name( $subscription_id ) {
			return 'wpec_sub_' . (int) $subscription_id;
		}

		/**
		 * Another request is changing the subscription.
		 *
		 * @return WP_Error
		 */
		private static function busy() {
			return new WP_Error( 'wp_easycart_subscription_busy', __( 'This subscription is being changed by another request. Try again in a moment.', 'wp-easycart' ) );
		}

		/**
		 * The cancel, under the lock.
		 *
		 * @param int   $id   Subscription.
		 * @param array $args Args.
		 * @return array|WP_Error The answer, with `_wrote` ( the status written ) for finish().
		 */
		private static function cancel_locked( $id, $args ) {
			$row = self::row( $id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_subscription_not_found', __( 'There is no subscription with that ID.', 'wp-easycart' ) );
			}
			if ( self::has_ended( $row ) ) {
				return new WP_Error( 'wp_easycart_subscription_ended', __( 'This subscription has already ended.', 'wp-easycart' ) );
			}
			if ( 'period_end' === $args['when'] && 'canceling' === (string) $row->subscription_status ) {
				return self::answer( $row->subscription_status, false, $args['when'], false );
			}
			$stripe = self::gateway( $row );
			if ( is_wp_error( $stripe ) ) {
				return $stripe;
			}
			/* As My Account and WP EasyCart PRO's screen: Stripe refuses to cancel a subscription a schedule manages, so a plan change waiting for renewal goes first ( and stays gone if Stripe then refuses the cancel ). */
			if ( class_exists( 'wp_easycart_subscription_changes' ) ) {
				wp_easycart_subscription_changes::before_cancel( (int) $row->subscription_id );
			}
			$path   = 'subscriptions/' . rawurlencode( (string) $row->stripe_subscription_id );
			$live   = ( 'now' === $args['when'] ) ? $stripe->api( 'DELETE', $path ) : $stripe->api( 'POST', $path, array( 'cancel_at_period_end' => 'true' ) );
			$status = self::status_from( $live, 'now' === $args['when'] ? 'Canceled' : 'canceling' );
			if ( is_wp_error( $status ) ) {
				return $status;
			}
			$wrote = self::write( $row, $status );
			return array_merge( self::answer( $status, $wrote, $args['when'], is_wp_error( $live ) ), array( '_wrote' => $wrote ? $id : 0 ) );
		}

		/**
		 * The resume, under the lock.
		 *
		 * @param int   $id   Subscription.
		 * @param array $args Args.
		 * @return array|WP_Error The answer, with `_wrote` ( and `_error` when the answer is an error after a write ) for finish().
		 */
		private static function resume_locked( $id, $args ) {
			$row = self::row( $id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_subscription_not_found', __( 'There is no subscription with that ID.', 'wp-easycart' ) );
			}
			if ( self::has_ended( $row ) ) {
				return new WP_Error( 'wp_easycart_subscription_ended', __( 'This subscription has already ended.', 'wp-easycart' ) );
			}
			if ( 'canceling' !== (string) $row->subscription_status ) {
				return new WP_Error( 'wp_easycart_subscription_not_canceling', __( 'This subscription is not set to cancel at the end of its period.', 'wp-easycart' ) );
			}
			$stripe = self::gateway( $row );
			if ( is_wp_error( $stripe ) ) {
				return $stripe;
			}
			$live = $stripe->api( 'POST', 'subscriptions/' . rawurlencode( (string) $row->stripe_subscription_id ), array( 'cancel_at_period_end' => 'false' ) );
			if ( is_wp_error( $live ) ) {
				/* A subscription Stripe no longer has cannot renew: it is kept as Canceled. */
				if ( self::is_missing( $live ) ) {
					$wrote = self::write( $row, 'Canceled' );
					return array(
						'status' => 'Canceled',
						'_wrote' => $wrote ? $id : 0,
						'_error' => new WP_Error( 'wp_easycart_subscription_ended', __( 'Stripe no longer has this subscription, so it was kept as cancelled.', 'wp-easycart' ) ),
					);
				}
				return self::stripe_error( $live );
			}
			$status = self::status_from( $live, 'Active' );
			$wrote  = self::write( $row, $status );
			return array_merge( self::answer( $status, $wrote, 'resume', false ), array( '_wrote' => $wrote ? $id : 0 ) );
		}

		/**
		 * After the lock: tell the store about a status written, and answer.
		 *
		 * @param array|WP_Error $out  cancel_locked() / resume_locked().
		 * @param array          $args Args.
		 * @return array|WP_Error
		 */
		private static function finish( $out, $args ) {
			if ( is_wp_error( $out ) ) {
				return $out;
			}
			if ( ! empty( $out['_wrote'] ) ) {
				self::announce( (int) $out['_wrote'], (string) $out['status'], $args );
			}
			if ( isset( $out['_error'] ) ) {
				return $out['_error'];
			}
			unset( $out['_wrote'] );
			return $out;
		}

		/**
		 * The Stripe gateway for a subscription, or why there is none.
		 *
		 * @param object $row Subscription row.
		 * @return object|WP_Error
		 */
		private static function gateway( $row ) {
			if ( 'stripe' !== (string) $row->subscription_type || '' === (string) $row->stripe_subscription_id ) {
				return new WP_Error( 'wp_easycart_subscription_gateway', __( 'Only subscriptions billed through Stripe can be cancelled here.', 'wp-easycart' ) );
			}
			$stripe = class_exists( 'wp_easycart_subscription_changes' ) ? wp_easycart_subscription_changes::stripe() : false;
			if ( ! $stripe ) {
				return new WP_Error( 'wp_easycart_subscription_gateway', __( 'The store does not take payments through Stripe.', 'wp-easycart' ) );
			}
			return $stripe;
		}

		/**
		 * The status the store keeps from Stripe's answer.
		 *
		 * @param object|WP_Error $live     Stripe's answer.
		 * @param string          $fallback The status asked for, when the answer names none the store keeps.
		 * @return string|WP_Error
		 */
		private static function status_from( $live, $fallback ) {
			if ( is_wp_error( $live ) ) {
				return self::is_missing( $live ) ? 'Canceled' : self::stripe_error( $live );
			}
			$status = function_exists( 'wp_easycart_stripe_subscription_local_status' ) ? wp_easycart_stripe_subscription_local_status( $live ) : null;
			return ( null === $status || '' === (string) $status ) ? $fallback : (string) $status;
		}

		/**
		 * Stripe no longer has the subscription.
		 *
		 * @param WP_Error $error Stripe's error.
		 * @return bool
		 */
		private static function is_missing( $error ) {
			return 'resource_missing' === $error->get_error_code() || (bool) preg_match( '/no such subscription/i', $error->get_error_message() );
		}

		/**
		 * Stripe's refusal as the writer's error.
		 *
		 * @param WP_Error $error Stripe's error.
		 * @return WP_Error
		 */
		private static function stripe_error( $error ) {
			return new WP_Error(
				'wp_easycart_subscription_stripe',
				/* translators: %s: Stripe's message. */
				sprintf( __( 'Stripe refused: %s', 'wp-easycart' ), $error->get_error_message() ),
				array( 'stripe_code' => $error->get_error_code() )
			);
		}

		/**
		 * Keep the status, while it is still the one read ( Stripe's webhook may have moved it meanwhile ).
		 *
		 * @param object $row    Subscription row ( as it was read ).
		 * @param string $status The status now.
		 * @return bool Written.
		 */
		private static function write( $row, $status ) {
			global $wpdb;
			$id = (int) $row->subscription_id;
			if ( (string) $row->subscription_status === $status ) {
				return false;
			}
			$written = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ec_subscription SET subscription_status = %s WHERE subscription_id = %d AND subscription_status = %s', $status, $id, (string) $row->subscription_status ) );
			if ( $written > 0 && class_exists( 'wp_easycart_cache' ) && method_exists( 'wp_easycart_cache', 'forget_subscription' ) ) {
				wp_easycart_cache::forget_subscription( $id );
			}
			return $written > 0;
		}

		/**
		 * Tell the store about a status written.
		 *
		 * @param int    $id     Subscription.
		 * @param string $status The status now.
		 * @param array  $args   Args.
		 */
		private static function announce( $id, $status, $args ) {
			if ( 'Canceled' === $status ) {
				if ( class_exists( 'wp_easycart_subscription_changes' ) ) {
					wp_easycart_subscription_changes::closed( $id );
				}
				/** This action is documented in WP EasyCart PRO's subscription screen. */
				do_action( 'wpeasycart_subscription_canceled', $id );
			} else {
				/** This action is documented in WP EasyCart PRO's subscription screen. */
				do_action( 'wpeasycart_subscription_updated', $id );
			}
			/**
			 * A subscription was cancelled, or its cancellation taken back, from code.
			 *
			 * @since 6.0.7
			 * @param int    $id     Subscription.
			 * @param string $when   now | period_end | resume.
			 * @param string $status The status now.
			 * @param string $source Who asked ( api, admin … ).
			 */
			do_action( 'wp_easycart_subscription_cancel_changed', $id, (string) $args['when'], $status, sanitize_key( (string) $args['source'] ) );
		}

		/**
		 * The writer's answer.
		 *
		 * @param string $status  Status now.
		 * @param bool   $changed The status changed.
		 * @param string $when    now | period_end | resume.
		 * @param bool   $missing Stripe no longer had it.
		 * @return array
		 */
		private static function answer( $status, $changed, $when, $missing ) {
			return array(
				'status'  => (string) $status,
				'changed' => (bool) $changed,
				'when'    => (string) $when,
				'missing' => (bool) $missing,
			);
		}
	}

endif;
