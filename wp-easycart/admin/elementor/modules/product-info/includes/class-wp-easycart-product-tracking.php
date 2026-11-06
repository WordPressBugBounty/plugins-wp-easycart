<?php
/**
 * The Product Tracking widget's helpers ( module product-info, 6.0.7 ).
 *
 * - Claims: a document that holds a Product Tracking widget ( wp_easycart_product_tracking ) decides its product's view events.
 *   claim_document() reads every document's elements as Elementor draws it ( filter elementor/frontend/builder_content_data ),
 *   claim_template() reads the product's assigned EasyCart template before the store page sends anything ( action
 *   wp_easycart_product_view_claims, fired by ec_storepage ). Both hand the product to wp_easycart_product_views::claim().
 * - payload(): what the widget's own script sends ( data layer, the other pixels on the page, the store's custom code ).
 * - statuses(): what the editor card lists ( ready, needs setting up, off ).
 * - script(): the widget's inline script ( once per product per page ).
 *
 * @package  Wp_Easycart_Elementor
 * @since    6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_EasyCart_Product_Tracking' ) ) :

	/**
	 * Product Tracking helpers.
	 */
	final class WP_EasyCart_Product_Tracking {

		/**
		 * The widget's name.
		 */
		const WIDGET = 'wp_easycart_product_tracking';

		/**
		 * The other pixels the widget can send to: setting suffix => array( label, global the pixel's code defines ).
		 *
		 * @return array
		 */
		public static function pixels() {
			return array(
				'pinterest' => array( __( 'Pinterest Tag: pagevisit', 'wp-easycart' ), 'pintrk' ),
				'tiktok'    => array( __( 'TikTok Pixel: ViewContent', 'wp-easycart' ), 'ttq' ),
				'snapchat'  => array( __( 'Snap Pixel: VIEW_CONTENT', 'wp-easycart' ), 'snaptr' ),
				'microsoft' => array( __( 'Microsoft Advertising ( UET ): product page', 'wp-easycart' ), 'uetq' ),
				'reddit'    => array( __( 'Reddit Pixel: ViewContent', 'wp-easycart' ), 'rdt' ),
			);
		}

		/**
		 * Hooks ( from the module ).
		 */
		public static function init() {
			add_filter( 'elementor/frontend/builder_content_data', array( __CLASS__, 'claim_document' ), 10, 2 );
			add_action( 'wp_easycart_product_view_claims', array( __CLASS__, 'claim_template' ), 10, 2 );
		}

		/**
		 * Filter elementor/frontend/builder_content_data: claim the products of the Product Tracking widgets in a document
		 * before any of its widgets draws.
		 *
		 * @param array $data    Elements.
		 * @param int   $post_id Document.
		 * @return array Unchanged.
		 */
		public static function claim_document( $data, $post_id = 0 ) {
			unset( $post_id );
			if ( is_array( $data ) && class_exists( 'wp_easycart_product_views' ) ) {
				foreach ( self::find( $data ) as $settings ) {
					self::claim( $settings );
				}
			}
			return $data;
		}

		/**
		 * Action wp_easycart_product_view_claims ( ec_storepage, before a product page's view events ): an assigned EasyCart
		 * product template that holds a Product Tracking widget decides them.
		 *
		 * @param object      $product ec_product.
		 * @param array|false $atts    The [ec_store] arguments.
		 */
		public static function claim_template( $product, $atts = false ) {
			if ( ! class_exists( 'WP_EasyCart_Elementor_Templates' ) || ! method_exists( 'WP_EasyCart_Elementor_Templates', 'product_template' ) || ! class_exists( 'wp_easycart_product_views' ) ) {
				return;
			}
			$template_id = (int) WP_EasyCart_Elementor_Templates::product_template( $product, $atts );
			if ( $template_id <= 0 ) {
				return;
			}
			foreach ( self::find( self::document_data( $template_id ) ) as $settings ) {
				self::claim( $settings );
			}
		}

		/**
		 * A document's elements ( Elementor's own reader, else its stored JSON ).
		 *
		 * @param int $post_id Document.
		 * @return array
		 */
		private static function document_data( $post_id ) {
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
				$document = \Elementor\Plugin::$instance->documents->get( (int) $post_id );
				if ( $document && method_exists( $document, 'get_elements_data' ) ) {
					$data = $document->get_elements_data();
					return is_array( $data ) ? $data : array();
				}
			}
			$raw  = get_post_meta( (int) $post_id, '_elementor_data', true );
			$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
			return is_array( $data ) ? $data : array();
		}

		/**
		 * The settings of every Product Tracking widget in a list of elements ( nested sections, columns and containers ).
		 *
		 * @param array $elements Elements.
		 * @return array
		 */
		public static function find( $elements ) {
			$found = array();
			foreach ( (array) $elements as $element ) {
				if ( ! is_array( $element ) ) {
					continue;
				}
				if ( isset( $element['widgetType'] ) && self::WIDGET === $element['widgetType'] ) {
					$found[] = ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) ? $element['settings'] : array();
				}
				if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
					$found = array_merge( $found, self::find( $element['elements'] ) );
				}
			}
			return $found;
		}

		/**
		 * Claim the product a widget's settings point at.
		 *
		 * @param array $settings Widget settings.
		 */
		public static function claim( $settings ) {
			if ( isset( $settings['ec_product_source'] ) && 'pick' === $settings['ec_product_source'] ) {
				$id = isset( $settings['ec_product_id'] ) ? $settings['ec_product_id'] : 0;
				if ( is_array( $id ) ) {
					$id = reset( $id );
				}
				if ( (int) $id > 0 ) {
					wp_easycart_product_views::claim( (int) $id );
				}
				return;
			}
			wp_easycart_product_views::claim( 0 );
		}

		/**
		 * Is a switch on ( a setting missing from the saved widget reads as its default )?
		 *
		 * @param array  $settings Settings.
		 * @param string $key      Control.
		 * @param bool   $fallback Default.
		 * @return bool
		 */
		public static function on( $settings, $key, $fallback ) {
			if ( ! isset( $settings[ $key ] ) ) {
				return $fallback;
			}
			return 'yes' === $settings[ $key ];
		}

		/**
		 * May the page print the widget's custom code? Only when the document's author and its last editor may post unfiltered
		 * HTML ( as WordPress itself decides for scripts they save ).
		 *
		 * @return bool
		 */
		public static function document_allows_code() {
			$doc_id = 0;
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
				$document = \Elementor\Plugin::$instance->documents->get_current();
				if ( $document && method_exists( $document, 'get_main_id' ) ) {
					$doc_id = (int) $document->get_main_id();
				}
			}
			if ( $doc_id <= 0 ) {
				return false;
			}
			$author = (int) get_post_field( 'post_author', $doc_id );
			if ( ! $author || ! user_can( $author, 'unfiltered_html' ) ) {
				return false;
			}
			$editor = (int) get_post_meta( $doc_id, '_edit_last', true );
			return ! $editor || user_can( $editor, 'unfiltered_html' );
		}

		/**
		 * What the widget's own script hands each pixel, the data layer and the custom code.
		 *
		 * @param object $product  ec_product.
		 * @param array  $settings Widget settings.
		 * @return array
		 */
		public static function payload( $product, $settings ) {
			$id         = (int) $product->product_id;
			$categories = class_exists( 'wp_easycart_product_views' ) ? wp_easycart_product_views::categories( $product ) : array();
			$value      = ! isset( $settings['value_source'] ) || 'none' !== $settings['value_source'];
			$item_id    = ( isset( $settings['pixel_item_id'] ) && 'product_id' === $settings['pixel_item_id'] ) ? (string) $id : (string) $product->model_number;
			$stock      = WP_EasyCart_Product_Info::stock_status( $product );
			$data       = array(
				'id'         => $item_id,
				'product_id' => $id,
				'sku'        => (string) $product->model_number,
				'content_id' => function_exists( 'wp_easycart_meta_content_id' ) ? wp_easycart_meta_content_id( $id ) : (string) $id,
				'name'       => wp_easycart_product_views::plain( $product->title ),
				'brand'      => isset( $product->manufacturer_name ) ? wp_easycart_product_views::plain( $product->manufacturer_name ) : '',
				'category'   => isset( $categories[0] ) ? $categories[0] : '',
				'categories' => $categories,
				'currency'   => function_exists( 'wp_easycart_base_currency_code' ) ? wp_easycart_base_currency_code() : 'USD',
				'url'        => method_exists( $product, 'get_product_link' ) ? (string) $product->get_product_link() : '',
				'image'      => method_exists( $product, 'get_first_image_url' ) ? (string) $product->get_first_image_url() : '',
				'in_stock'   => 'out' !== $stock['status'],
				'price'      => null,
			);
			if ( $value && self::price_visible( $product ) ) {
				$data['price'] = (float) number_format( (float) $product->price, 2, '.', '' );
			}
			/**
			 * What the Product Tracking widget's script sends ( data layer, other pixels, custom code ).
			 *
			 * @since 6.0.7
			 * @param array  $data     Payload.
			 * @param object $product  ec_product.
			 * @param array  $settings Widget settings.
			 */
			return (array) apply_filters( 'wp_easycart_product_tracking_payload', $data, $product, $settings );
		}

		/**
		 * May the price be sent ( the rule Meta's Pixel follows: hidden when the store hides it )?
		 *
		 * @param object $product ec_product.
		 * @return bool
		 */
		private static function price_visible( $product ) {
			if ( ! empty( $product->login_for_pricing ) && ( ! method_exists( $product, 'is_login_for_pricing_valid' ) || ! $product->is_login_for_pricing_valid() ) ) {
				return false;
			}
			if ( ! empty( $product->is_catalog_mode ) && get_option( 'ec_option_hide_price_seasonal' ) ) {
				return false;
			}
			if ( ! empty( $product->is_inquiry_mode ) && get_option( 'ec_option_hide_price_inquiry' ) ) {
				return false;
			}
			return true;
		}

		/**
		 * The parts send() should send for these settings.
		 *
		 * @param array $settings Widget settings.
		 * @return array
		 */
		public static function parts( $settings ) {
			$parts = array();
			foreach ( array(
				'hook'    => 'send_hook',
				'meta'    => 'send_meta',
				'reports' => 'send_reports',
				'ga4'     => 'send_ga4',
				'schema'  => 'send_schema',
			) as $part => $key ) {
				if ( self::on( $settings, $key, true ) ) {
					$parts[] = $part;
				}
			}
			return $parts;
		}

		/**
		 * The editor card's lines: label, state ( ready | setup | off ), note.
		 *
		 * @param array $settings Widget settings.
		 * @return array
		 */
		public static function statuses( $settings ) {
			$link  = __( 'Settings › Integrations', 'wp-easycart' );
			$lines = array();
			$pixel = function_exists( 'wp_easycart_meta_pixel_id' ) ? wp_easycart_meta_pixel_id() : '';
			$ga4   = (string) get_option( 'ec_option_google_ga4_property_id' );

			$lines[] = self::line( __( 'Meta Pixel ViewContent', 'wp-easycart' ), self::on( $settings, 'send_meta', true ), '' !== $pixel, sprintf( /* translators: %s: where the setting is. */ __( 'Add your Pixel ID in %s.', 'wp-easycart' ), $link ) );
			$lines[] = self::line( get_option( 'ec_option_google_ga4_tag_manager' ) ? __( 'Google Analytics view_item ( through Tag Manager )', 'wp-easycart' ) : __( 'Google Analytics view_item', 'wp-easycart' ), self::on( $settings, 'send_ga4', true ), '' !== $ga4, sprintf( /* translators: %s: where the setting is. */ __( 'Add your Measurement ID in %s.', 'wp-easycart' ), $link ) );
			$reports = ! class_exists( 'wp_easycart_store_activity' ) || ! method_exists( 'wp_easycart_store_activity', 'enabled' ) || wp_easycart_store_activity::enabled();
			$lines[] = self::line( __( 'Reports: product views', 'wp-easycart' ), self::on( $settings, 'send_reports', true ), $reports, sprintf( /* translators: %s: where the setting is. */ __( 'Store activity is off in %s.', 'wp-easycart' ), $link ) );
			$lines[] = self::line( __( 'Product data for search engines', 'wp-easycart' ), self::on( $settings, 'send_schema', true ), true, '' );
			$lines[] = self::line( __( 'Extensions and server events', 'wp-easycart' ), self::on( $settings, 'send_hook', true ), true, '' );
			if ( self::on( $settings, 'send_datalayer', false ) ) {
				$event = ( isset( $settings['datalayer_event'] ) && '' !== trim( (string) $settings['datalayer_event'] ) ) ? self::event_name( $settings['datalayer_event'] ) : 'wpec_product_view';
				/* translators: %s: the data layer event name. */
				$lines[] = self::line( sprintf( __( 'Data layer event %s', 'wp-easycart' ), $event ), true, true, '' );
			}
			if ( self::on( $settings, 'send_google_ads', false ) ) {
				$ads     = isset( $settings['google_ads_id'] ) ? self::ads_id( $settings['google_ads_id'] ) : '';
				$lines[] = self::line( __( 'Google Ads remarketing', 'wp-easycart' ), true, '' !== $ads, __( 'Add your Google Ads tag ID ( AW-… ) under Other tags.', 'wp-easycart' ) );
			}
			foreach ( self::pixels() as $key => $pixel_row ) {
				if ( self::on( $settings, 'send_' . $key, false ) ) {
					$lines[] = self::line( $pixel_row[0], true, true, __( 'Sent when its code is on the page.', 'wp-easycart' ) );
				}
			}
			if ( isset( $settings['custom_code'] ) && '' !== trim( (string) $settings['custom_code'] ) ) {
				$lines[] = self::line( __( 'Your custom code', 'wp-easycart' ), true, self::document_allows_code(), __( 'Only runs on pages saved by someone who may add scripts.', 'wp-easycart' ) );
			}
			return $lines;
		}

		/**
		 * One card line.
		 *
		 * @param string $label Label.
		 * @param bool   $on    Switched on.
		 * @param bool   $ready Set up.
		 * @param string $note  What is missing.
		 * @return array
		 */
		private static function line( $label, $on, $ready, $note ) {
			return array(
				'label' => $label,
				'state' => $on ? ( $ready ? 'ready' : 'setup' ) : 'off',
				'note'  => ( $on && ! $ready ) ? $note : '',
			);
		}

		/**
		 * A data layer event name: letters, digits, _ . - only ( 40 at most ).
		 *
		 * @param string $name Name.
		 * @return string
		 */
		public static function event_name( $name ) {
			$name = (string) preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $name );
			return substr( $name, 0, 40 );
		}

		/**
		 * A Google Ads tag ID ( AW-123456789 ), or ''.
		 *
		 * @param string $id Typed ID.
		 * @return string
		 */
		public static function ads_id( $id ) {
			$id = strtoupper( trim( (string) $id ) );
			return preg_match( '/^AW-[0-9]{6,15}$/', $id ) ? $id : '';
		}

		/**
		 * The widget's inline script: the data layer event, the other pixels ( each only when its code is on the page, after
		 * marketing consent when the store asks for it ) and the custom code. '' when nothing is switched on.
		 *
		 * @param object $product  ec_product.
		 * @param array  $settings Widget settings.
		 * @return string
		 */
		public static function script( $product, $settings ) {
			$send = array();
			foreach ( array_keys( self::pixels() ) as $key ) {
				if ( self::on( $settings, 'send_' . $key, false ) ) {
					$send[] = $key;
				}
			}
			$ads = self::on( $settings, 'send_google_ads', false ) && isset( $settings['google_ads_id'] ) ? self::ads_id( $settings['google_ads_id'] ) : '';
			if ( '' !== $ads ) {
				$send[] = 'google_ads';
			}
			$layer = self::on( $settings, 'send_datalayer', false );
			$code  = ( isset( $settings['custom_code'] ) && '' !== trim( (string) $settings['custom_code'] ) && self::document_allows_code() ) ? (string) $settings['custom_code'] : '';
			if ( ! $send && ! $layer && '' === $code ) {
				return '';
			}
			$event = self::event_name( isset( $settings['datalayer_event'] ) ? $settings['datalayer_event'] : '' );

			// The custom code goes as a URL-encoded string the script turns back into a function ( runs once, with the product,
			// after consent when asked ): no character of it can be rewritten by the page's filters. A <script> wrapper pasted
			// with it is taken off.
			$code    = trim( (string) preg_replace( '#^\s*<script\b[^>]*>|</script>\s*$#i', '', $code ) );
			$options = array(
				'send'  => $send,
				'ads'   => $ads,
				'layer' => $layer ? ( '' !== $event ? $event : 'wpec_product_view' ) : '',
				'code'  => '' !== $code ? rawurlencode( $code ) : '',
				'wait'  => self::on( $settings, 'custom_consent', true ),
			);
			$json    = wp_json_encode( self::payload( $product, $settings ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
			$opts    = wp_json_encode( $options, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
			$js      = '(function(p,o){var d=document,w=window,sent={};';

			// No less-than sign and no double ampersand in this script: a block theme runs wptexturize() over the whole page, and
			// a < read as a tag start turns every && after it into &#038;&#038;.
			$js .='function ok(){var c=w.wpeasycart_consent;if(!c){return true;}if("function"!==typeof c.has){return true;}return c.has("marketing");}';
			$js .= 'function later(fn){var c=w.wpeasycart_consent;if(!c){return;}if("function"===typeof c.on){c.on(function(){if(ok()){fn();}});}}';
			$js .= 'function priced(e,k){if(null!==p.price){e[k]=p.price;}return e;}';
			$js .= 'var P={';
			$js .= 'pinterest:function(){if("function"!==typeof w.pintrk){return false;}var li=priced({product_id:p.id,product_name:p.name,product_category:p.category,product_brand:p.brand},"product_price");w.pintrk("track","pagevisit",priced({line_items:[li],currency:p.currency},"value"));return true;},';
			$js .= 'tiktok:function(){if(!w.ttq){return false;}if("function"!==typeof w.ttq.track){return false;}var c=priced({content_id:p.id,content_type:"product",content_name:p.name,quantity:1},"price");w.ttq.track("ViewContent",priced({contents:[c],currency:p.currency},"value"));return true;},';
			$js .= 'snapchat:function(){if("function"!==typeof w.snaptr){return false;}w.snaptr("track","VIEW_CONTENT",priced({item_ids:[p.id],item_category:p.category,currency:p.currency},"price"));return true;},';
			$js .= 'microsoft:function(){if(!w.uetq){return false;}if("function"!==typeof w.uetq.push){return false;}var e={ecomm_prodid:[p.id],ecomm_pagetype:"product"};if(null!==p.price){e.revenue_value=p.price;e.currency=p.currency;}w.uetq.push("event","",e);return true;},';
			$js .= 'reddit:function(){if("function"!==typeof w.rdt){return false;}w.rdt("track","ViewContent",{products:[{id:p.id,name:p.name,category:p.category}]});return true;},';
			$js .= 'google_ads:function(){if("function"!==typeof w.gtag){return false;}var e={send_to:o.ads,items:[{id:p.id,google_business_vertical:"retail"}]};if(null!==p.price){e.value=p.price;e.currency=p.currency;}w.gtag("event","view_item",e);return true;}';
			$js .= '};';
			$js .= 'function pixels(){if(!ok()){return;}o.send.forEach(function(k){if(sent[k]){return;}if(!P[k]){return;}try{if(P[k]()){sent[k]=1;}}catch(e){sent[k]=1;}});}';
			$js .= 'function layer(){if(!o.layer){return;}w.dataLayer=w.dataLayer||[];w.dataLayer.push({event:o.layer,wpec_product:p});}';
			$js .= 'var coded=false;function code(){if(!o.code){return;}if(coded){return;}if(o.wait){if(!ok()){return;}}coded=true;try{(new Function("product",decodeURIComponent(o.code)))(p);}catch(e){if(w.console){w.console.error("WP EasyCart Product Tracking custom code:",e);}}}';
			$js .= 'function run(){layer();pixels();code();if(o.send.length){w.addEventListener("load",pixels);setTimeout(pixels,3000);}later(function(){pixels();code();});}';
			$js .= 'if("loading"===d.readyState){d.addEventListener("DOMContentLoaded",run);}else{run();}';
			$js .= '})(' . $json . ',' . $opts . ');';
			return '<script>' . $js . '</script>';
		}
	}

	WP_EasyCart_Product_Tracking::init();

endif;
