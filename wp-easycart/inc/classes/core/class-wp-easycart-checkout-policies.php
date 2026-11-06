<?php
/**
 * WP EasyCart — the store's policy pages at checkout ( 6.0.7, D22 ).
 *
 * The three pages a store needs, terms, privacy and returns, read the way checkout reads them: the terms and privacy links of
 * Settings › Checkout ( ec_option_terms_link, ec_option_privacy_link; WordPress's own privacy page when the store has none ) and the
 * returns page of Search & AI › Returns ( ec_option_returns_page ). The foot of every checkout page links the published ones when
 * ec_option_checkout_policy_links is on ( never saved = off, so a store that exists sees nothing new; new stores start with it on ).
 *
 * @since 6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_checkout_policies' ) ) :

	class wp_easycart_checkout_policies {

		/** The foot-of-checkout switch. */
		const OPTION = 'ec_option_checkout_policy_links';

		/**
		 * The links of this request ( key => array ), once read.
		 *
		 * @var array|null
		 */
		private static $links = null;

		/**
		 * Whether a policy link points somewhere: not empty and not the placeholder the setting starts with ( yoursite.com ).
		 *
		 * @param string $url Link.
		 * @return bool
		 */
		public static function link_set( $url ) {
			$url = trim( (string) $url );
			return '' !== $url && false === stripos( $url, 'yoursite.com' );
		}

		/**
		 * The post a link on this site points to, or 0.
		 *
		 * @param string $url Link.
		 * @return int
		 */
		public static function post_id( $url ) {
			if ( ! self::link_set( $url ) || ! function_exists( 'url_to_postid' ) ) {
				return 0;
			}
			return (int) url_to_postid( $url );
		}

		/**
		 * Each policy page as the store has it: terms, privacy and returns.
		 *
		 * @param bool $fresh Read again ( after a change in the same request ).
		 * @return array key => array( label, url ( '' none ), post_id ( 0 = another site or none ), status ( publish, draft …, '' ),
		 *               source ( setting | wp_privacy, WordPress's own privacy page | '' ) ).
		 */
		public static function pages( $fresh = false ) {
			if ( null !== self::$links && ! $fresh ) {
				return self::$links;
			}
			$out = array();

			$terms        = (string) get_option( 'ec_option_terms_link', '' );
			$out['terms'] = self::entry( self::text( 'checkout_policy_terms', 'Terms' ), self::link_set( $terms ) ? $terms : '', 'setting' );

			$privacy = (string) get_option( 'ec_option_privacy_link', '' );
			if ( self::link_set( $privacy ) ) {
				$out['privacy'] = self::entry( self::text( 'checkout_policy_privacy', 'Privacy' ), $privacy, 'setting' );
			} else {
				$wp_page        = (int) get_option( 'wp_page_for_privacy_policy', 0 );
				$out['privacy'] = self::entry( self::text( 'checkout_policy_privacy', 'Privacy' ), $wp_page > 0 && get_post( $wp_page ) ? (string) get_permalink( $wp_page ) : '', $wp_page > 0 ? 'wp_privacy' : '', $wp_page );
			}

			$returns        = (int) get_option( 'ec_option_returns_page', 0 );
			$out['returns'] = self::entry( self::text( 'checkout_policy_returns', 'Returns' ), $returns > 0 && get_post( $returns ) ? (string) get_permalink( $returns ) : '', 'setting', $returns );

			/**
			 * The store's policy pages ( terms, privacy, returns ).
			 *
			 * @since 6.0.7
			 * @param array $out key => array( label, url, post_id, status, source ).
			 */
			self::$links = (array) apply_filters( 'wp_easycart_checkout_policy_pages', $out );
			return self::$links;
		}

		/**
		 * One policy page.
		 *
		 * @param string $label   Words.
		 * @param string $url     Link.
		 * @param string $source  setting | wp_privacy | ''.
		 * @param int    $post_id Its post, when known.
		 * @return array
		 */
		private static function entry( $label, $url, $source, $post_id = 0 ) {
			$post_id = $post_id > 0 ? (int) $post_id : self::post_id( $url );
			$post    = $post_id > 0 ? get_post( $post_id ) : null;
			return array(
				'label'   => $label,
				'url'     => (string) $url,
				'post_id' => $post ? (int) $post->ID : 0,
				'status'  => $post ? (string) $post->post_status : ( '' !== $url ? 'publish' : '' ),
				'source'  => '' !== $url ? $source : '',
			);
		}

		/** Forget what this request read ( after a setting changes ). */
		public static function forget() {
			self::$links = null;
		}

		/**
		 * Whether the foot of checkout links the policy pages.
		 *
		 * @return bool
		 */
		public static function footer_enabled() {
			/**
			 * Whether the foot of checkout links the store's terms, privacy and returns pages.
			 *
			 * @since 6.0.7
			 * @param bool $on ec_option_checkout_policy_links.
			 */
			return (bool) apply_filters( 'wp_easycart_checkout_policy_links', (bool) get_option( self::OPTION, 0 ) );
		}

		/**
		 * The links shoppers can open ( published pages, or a link to another site ).
		 *
		 * @return array key => array( label, url ).
		 */
		public static function public_links() {
			$out = array();
			foreach ( self::pages() as $key => $page ) {
				if ( '' !== $page['url'] && 'publish' === $page['status'] ) {
					$out[ $key ] = array(
						'label' => $page['label'],
						'url'   => $page['url'],
					);
				}
			}
			return $out;
		}

		/**
		 * The foot-of-checkout links, or ''.
		 *
		 * @return string
		 */
		public static function footer_html() {
			if ( ! self::footer_enabled() ) {
				return '';
			}
			$links = self::public_links();
			if ( ! $links ) {
				return '';
			}
			$items = array();
			foreach ( $links as $key => $link ) {
				$items[] = '<a class="ec_cart_policy_link ec_cart_policy_link_' . esc_attr( $key ) . '" href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $link['label'] ) . '</a>';
			}
			return '<nav class="ec_cart_policy_links" aria-label="' . esc_attr( self::text( 'checkout_policy_label', 'Store policies' ) ) . '">' . implode( '<span class="ec_cart_policy_sep" aria-hidden="true"> · </span>', $items ) . '</nav>';
		}

		/**
		 * New stores start with the links on ( D22 ); a store that exists keeps its checkout as it was. Called by
		 * ec_db_manager::seed_new_store_options().
		 */
		public static function seed_new_store() {
			add_option( self::OPTION, '1' );
			if ( class_exists( 'wp_easycart_renewal_consent' ) ) {
				wp_easycart_renewal_consent::seed_new_store();
			}
		}

		/**
		 * A phrase of the cart_payment_information section, or its English.
		 *
		 * @param string $key      Phrase key.
		 * @param string $fallback English.
		 * @return string Plain text.
		 */
		public static function text( $key, $fallback ) {
			$text = function_exists( 'wp_easycart_language' ) ? wp_easycart_language()->get_text( 'cart_payment_information', $key ) : '';
			$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
			return '' !== trim( $text ) ? $text : $fallback;
		}
	}

endif;

if ( ! function_exists( 'wp_easycart_checkout_policy_links' ) ) {
	/**
	 * Print the store's policy links at the foot of a checkout page ( nothing while ec_option_checkout_policy_links is off ).
	 *
	 * @since 6.0.7
	 */
	function wp_easycart_checkout_policy_links() {
		echo wp_easycart_checkout_policies::footer_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- footer_html() escapes every part.
	}
}
