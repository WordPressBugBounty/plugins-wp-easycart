<?php
/**
 * WP EasyCart — a product page's view events, in one place ( 6.0.7 ).
 *
 * When a shopper opens a product page the store tells its analytics: the extensions hook wp_easycart_product_details_before
 * ( WP EasyCart PRO's server events, Email Marketing's Klaviyo Viewed Product ), Meta Pixel ViewContent, Reports' product view
 * marker, Google Analytics view_item and the product's structured data. The store page, the Elementor product templates and
 * every Elementor product widget send them through send(), so each part goes out once per product per request whoever asks
 * first.
 *
 * The Elementor Product Tracking widget ( wp_easycart_product_tracking ) decides for the page it is on: a document holding one
 * claims its product ( claim() ) before anything else draws, and the other senders then skip that product ( claimed() ). Its own
 * send() passes 'owner' and only the parts its switches leave on.
 *
 * Parts: hook | meta | reports | ga4 | schema. Never in the Elementor editor ( structured data excepted ).
 *
 * @package wp-easycart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_product_views' ) ) :

	/**
	 * A product page's view events.
	 */
	final class wp_easycart_product_views {

		/**
		 * Every part, in the order they go out.
		 */
		const PARTS = array( 'hook', 'meta', 'reports', 'ga4', 'schema' );

		/**
		 * Claims: 'page' ( the page's own product ) and product ids a tracking widget picked.
		 *
		 * @var array
		 */
		private static $claims = array(
			'page' => false,
			'ids'  => array(),
		);

		/**
		 * Parts sent this request: part => product id => true.
		 *
		 * @var array
		 */
		private static $sent = array();

		/**
		 * Category names by product ( this request ).
		 *
		 * @var array
		 */
		private static $categories = array();

		/**
		 * A Product Tracking widget decides this product's view events.
		 *
		 * @param int $product_id Product, or 0 for the page's own product.
		 */
		public static function claim( $product_id = 0 ) {
			$product_id = (int) $product_id;
			if ( $product_id > 0 ) {
				self::$claims['ids'][ $product_id ] = true;
			} else {
				self::$claims['page'] = true;
			}
		}

		/**
		 * Does a Product Tracking widget decide this product's view events?
		 *
		 * @param object|int $product ec_product or a product id.
		 * @param string     $scope   page ( the caller sends for the page's product ) | pick ( for a product it was given ).
		 * @return bool
		 */
		public static function claimed( $product, $scope = 'page' ) {
			$id = is_object( $product ) ? ( isset( $product->product_id ) ? (int) $product->product_id : 0 ) : (int) $product;
			if ( $id > 0 && isset( self::$claims['ids'][ $id ] ) ) {
				return true;
			}
			return 'pick' !== $scope && self::$claims['page'];
		}

		/**
		 * Forget the claims and what was sent ( tests, a second page drawn in one request ).
		 */
		public static function reset() {
			self::$claims     = array(
				'page' => false,
				'ids'  => array(),
			);
			self::$sent       = array();
			self::$categories = array();
		}

		/**
		 * Was this part already sent for the product?
		 *
		 * @param string $part Part.
		 * @param int    $id   Product.
		 * @return bool
		 */
		public static function was_sent( $part, $id ) {
			return isset( self::$sent[ $part ][ (int) $id ] );
		}

		/**
		 * Send a product's view events.
		 *
		 * @param object     $product ec_product.
		 * @param array|null $parts   Parts to send ( null: every part ).
		 * @param array      $args    scope page | pick; owner ( bool, the Product Tracking widget: claims never stop it );
		 *                            ga4 ( see ga4() ); meta ( see wp_easycart_meta::view_content() ).
		 * @return array The parts sent now.
		 */
		public static function send( $product, $parts = null, $args = array() ) {
			if ( ! is_object( $product ) || empty( $product->product_id ) ) {
				return array();
			}
			$args  = wp_parse_args(
				$args,
				array(
					'scope' => 'page',
					'owner' => false,
					'ga4'   => array(),
					'meta'  => array(),
				)
			);
			$parts = is_array( $parts ) ? array_values( array_intersect( self::PARTS, $parts ) ) : self::PARTS;
			if ( ! $args['owner'] && self::claimed( $product, $args['scope'] ) ) {
				return array();
			}
			$editor = function_exists( 'wp_easycart_elementor_is_editor' ) && wp_easycart_elementor_is_editor();
			$id     = (int) $product->product_id;
			$done   = array();
			foreach ( $parts as $part ) {
				if ( ( $editor && 'schema' !== $part ) || self::was_sent( $part, $id ) ) {
					continue;
				}
				self::$sent[ $part ][ $id ] = true;
				switch ( $part ) {
					case 'hook':
						do_action( 'wp_easycart_product_details_before', $product );
						break;
					case 'meta':
						if ( class_exists( 'wp_easycart_meta' ) ) {
							wp_easycart_meta::view_content( $product, $args['meta'] );
						}
						break;
					case 'reports':
						if ( class_exists( 'wp_easycart_store_activity' ) ) {
							wp_easycart_store_activity::product_viewed( $product );
						}
						break;
					case 'ga4':
						self::ga4( $product, $args['ga4'] );
						break;
					case 'schema':
						if ( class_exists( 'wp_easycart_product_schema' ) ) {
							wp_easycart_product_schema::print_for( $product );
						}
						break;
				}
				$done[] = $part;
			}
			/**
			 * A product's view events went out.
			 *
			 * @since 6.0.7
			 * @param array  $done    Parts sent now.
			 * @param object $product ec_product.
			 * @param array  $args    send() arguments.
			 */
			do_action( 'wp_easycart_product_views_sent', $done, $product, $args );
			return $done;
		}

		/**
		 * The product's active category names, store order first ( at most five, for GA4's item_category … item_category5 ).
		 *
		 * @param object $product ec_product.
		 * @return array
		 */
		public static function categories( $product ) {
			global $wpdb;
			$id = is_object( $product ) ? (int) $product->product_id : (int) $product;
			if ( $id <= 0 ) {
				return array();
			}
			if ( ! isset( self::$categories[ $id ] ) ) {
				$names = $wpdb->get_col( $wpdb->prepare( 'SELECT c.category_name FROM ec_categoryitem ci INNER JOIN ec_category c ON c.category_id = ci.category_id WHERE ci.product_id = %d AND c.is_active = 1 ORDER BY c.priority DESC, c.category_name ASC LIMIT 5', $id ) );
				$clean = array();
				foreach ( (array) $names as $name ) {
					$name = self::plain( $name );
					if ( '' !== $name ) {
						$clean[] = $name;
					}
				}
				self::$categories[ $id ] = $clean;
			}
			return self::$categories[ $id ];
		}

		/**
		 * Plain text for analytics ( store words decoded, tags out ).
		 *
		 * @param string $text Text.
		 * @return string
		 */
		public static function plain( $text ) {
			$text = (string) $text;
			if ( function_exists( 'wp_easycart_language' ) ) {
				$text = wp_easycart_language()->convert_text( $text );
			}
			return trim( html_entity_decode( wp_strip_all_tags( wp_unslash( $text ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * GA4's item for a product ( view_item ).
		 *
		 * @param object $product ec_product.
		 * @param array  $args    categories ( bool: item_category … item_category5 ), value ( bool: price and value ).
		 * @return array
		 */
		public static function ga4_item( $product, $args = array() ) {
			$args = wp_parse_args(
				$args,
				array(
					'categories' => false,
					'value'      => true,
				)
			);
			$item = array(
				'item_id'    => (string) $product->model_number,
				'item_name'  => self::plain( $product->title ),
				'index'      => 0,
				'item_brand' => isset( $product->manufacturer_name ) ? self::plain( $product->manufacturer_name ) : '',
				'quantity'   => 1,
			);
			if ( $args['value'] ) {
				$item['price'] = (float) number_format( (float) $product->price, 2, '.', '' );
			}
			if ( $args['categories'] ) {
				foreach ( self::categories( $product ) as $i => $name ) {
					$item[ 0 === $i ? 'item_category' : 'item_category' . ( $i + 1 ) ] = $name;
				}
			}
			return $item;
		}

		/**
		 * Print GA4's view_item ( gtag, or the Tag Manager data layer when Settings › Integrations says so ), once per product per
		 * page ( $GLOBALS['wpeasycart_ga4_view_item_printed'], which the older Product Meta template shares ). Nothing without a
		 * Measurement ID.
		 *
		 * @param object $product ec_product.
		 * @param array  $args    See ga4_item().
		 */
		public static function ga4( $product, $args = array() ) {
			$id = (int) $product->product_id;
			if ( ! isset( $GLOBALS['wpeasycart_ga4_view_item_printed'] ) || ! is_array( $GLOBALS['wpeasycart_ga4_view_item_printed'] ) ) {
				$GLOBALS['wpeasycart_ga4_view_item_printed'] = array();
			}
			if ( isset( $GLOBALS['wpeasycart_ga4_view_item_printed'][ $id ] ) || '' === (string) get_option( 'ec_option_google_ga4_property_id' ) || ! function_exists( 'wp_easycart_base_currency_code' ) ) {
				return;
			}
			$GLOBALS['wpeasycart_ga4_view_item_printed'][ $id ] = true;
			$item  = self::ga4_item( $product, $args );
			$event = array(
				'currency' => wp_easycart_base_currency_code(),
				'items'    => array( $item ),
			);
			if ( isset( $item['price'] ) ) {
				$event = array_merge(
					array(
						'currency' => $event['currency'],
						'value'    => $item['price'],
					),
					array( 'items' => $event['items'] )
				);
			}
			$json = wp_json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
			if ( get_option( 'ec_option_google_ga4_tag_manager' ) ) {
				$js = 'window.dataLayer = window.dataLayer || []; dataLayer.push( { ecommerce: null } ); dataLayer.push( { event: "view_item", ecommerce: ' . $json . ' } );';
			} else {
				$js = 'if ( "function" === typeof gtag ) { gtag( "event", "view_item", ' . $json . ' ); }';
			}
			echo '<script>document.addEventListener( "DOMContentLoaded", function() { ' . $js . ' } );</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script around JSON encoded with JSON_HEX_TAG.
		}
	}

endif;
