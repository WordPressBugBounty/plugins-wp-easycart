<?php
/**
 * WP EasyCart — URL redirects
 *
 * A small registry of path -> URL redirects, stored in one option and applied
 * on template_redirect with a 301. Used when a category / menu / manufacturer
 * slug changes or the record is deleted, so old links in search results, emails
 * and menus keep landing somewhere sensible. EasyCart had no redirect handling
 * before this.
 *
 * 6.0.8 ( Store links ): a redirect can point at a store item ( 'item' => 'product:12', 'category:3', 'manufacturer:4' or
 * 'post:55' ) instead of a fixed address: wp_easycart_store_links answers filter wp_easycart_url_redirect_target with the item's
 * address now, so a later rename can't break it ( 'to' keeps the address it had, for older code and when the item is gone ).
 *
 * Registered from inc/ec_config.php alongside the other core classes:
 *   require_once( EC_PLUGIN_DIRECTORY . '/inc/classes/core/ec_url_redirects.php' );
 * The file calls ec_url_redirects::init() itself, so the require is sufficient.
 *
 * @since 5.x.x
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'ec_url_redirects' ) ) :

	final class ec_url_redirects {

		const OPTION = 'ec_option_url_redirects';

		public static function init() {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		}

		/** Normalise a URL or path to a comparable path key: no scheme/host, leading slash, no trailing slash, no query. */
		public static function key( $url ) {
			$path = wp_parse_url( $url, PHP_URL_PATH );
			if ( null === $path || '' === $path ) {
				$path = '/';
			}
			$home_path = wp_parse_url( home_url(), PHP_URL_PATH );
			if ( $home_path && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
				$path = substr( $path, strlen( $home_path ) );
			}
			$path = '/' . trim( $path, '/' );
			return strtolower( $path );
		}

		public static function all() {
			$r = get_option( self::OPTION, array() );
			return is_array( $r ) ? $r : array();
		}

		/**
		 * @param string $from  Old URL or path.
		 * @param string $to    New absolute URL.
		 * @param string $note  Where it came from ( 'category-slug:12', 'category-delete:12' ).
		 */
		public static function add( $from, $to, $note = '' ) {
			$from_key = self::key( $from );
			$to_key   = self::key( $to );
			if ( $from_key === $to_key || '/' === $from_key ) {
				return false;
			}
			$all = self::all();
			/* Collapse chains: anything that pointed at $from now points at $to */
			foreach ( $all as $k => $entry ) {
				if ( empty( $entry['item'] ) && self::key( $entry['to'] ) === $from_key ) {
					$all[ $k ]['to'] = $to;
				}
			}
			$all[ $from_key ] = array( 'to' => $to, 'note' => $note, 'time' => time(), 'hits' => 0 );
			update_option( self::OPTION, $all, 'no' );
			return true;
		}

		/**
		 * A redirect to a store item ( 6.0.8 ): it follows the item when its address changes.
		 *
		 * @since 6.0.8
		 * @param string $from Old URL or path.
		 * @param string $item 'product:12', 'category:3', 'manufacturer:4' or 'post:55'.
		 * @param string $note Where it came from.
		 * @return bool
		 */
		public static function add_item( $from, $item, $note = '' ) {
			$item = strtolower( trim( (string) $item ) );
			if ( ! preg_match( '/^(product|category|manufacturer|post):\d+$/', $item ) ) {
				return false;
			}
			$entry = array(
				'to'   => '',
				'item' => $item,
			);
			$to    = self::target( $entry );
			if ( '' === $to || ! self::add( $from, $to, $note ) ) {
				return false;
			}
			$all = self::all();
			$key = self::key( $from );
			if ( isset( $all[ $key ] ) ) {
				$all[ $key ]['item'] = $item;
				update_option( self::OPTION, $all, 'no' );
			}
			return true;
		}

		/**
		 * Where a redirect goes now: an item's address now, else the address it was saved with ( '' = nowhere: the item is gone ).
		 *
		 * @since 6.0.8
		 * @param array $entry A saved redirect.
		 * @return string
		 */
		public static function target( $entry ) {
			$to = isset( $entry['to'] ) ? (string) $entry['to'] : '';
			/**
			 * Where a saved redirect goes now ( wp_easycart_store_links answers an item's address ).
			 *
			 * @since 6.0.8
			 * @param string $to    The address it was saved with.
			 * @param array  $entry The redirect: to, item, note, time, hits.
			 */
			return (string) apply_filters( 'wp_easycart_url_redirect_target', $to, (array) $entry );
		}

		/**
		 * Remove the redirects one action added ( a product put back after its delete sent its address on ).
		 *
		 * @since 6.0.8
		 * @param string $note The note they were saved with.
		 * @return int Removed.
		 */
		public static function remove_note( $note ) {
			$all  = self::all();
			$gone = 0;
			foreach ( $all as $key => $entry ) {
				if ( isset( $entry['note'] ) && (string) $note === (string) $entry['note'] ) {
					unset( $all[ $key ] );
					$gone++;
				}
			}
			if ( $gone ) {
				update_option( self::OPTION, $all, 'no' );
			}
			return $gone;
		}

		public static function remove( $from ) {
			$all = self::all();
			$k   = self::key( $from );
			if ( isset( $all[ $k ] ) ) {
				unset( $all[ $k ] );
				update_option( self::OPTION, $all, 'no' );
				return true;
			}
			return false;
		}

		public static function maybe_redirect() {
			if ( is_admin() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
				return;
			}
			$all = self::all();
			if ( empty( $all ) ) {
				return;
			}
			/* Only 404s ( or a hit on a private/draft page ) should redirect; a live page always wins. */
			if ( ! is_404() ) {
				return;
			}
			$request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$k = self::key( $request );
			if ( ! isset( $all[ $k ] ) ) {
				return;
			}
			$to = self::target( $all[ $k ] );
			if ( '' === $to ) {
				return; /* 6.0.8: the item it pointed at is gone */
			}
			$all[ $k ]['hits'] = isset( $all[ $k ]['hits'] ) ? (int) $all[ $k ]['hits'] + 1 : 1;
			update_option( self::OPTION, $all, 'no' );
			wp_safe_redirect( $to, 301 );
			exit;
		}
	}

	ec_url_redirects::init();

endif;
