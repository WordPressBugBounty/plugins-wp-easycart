<?php
/**
 * WP EasyCart — import from Simple Shopping Cart on this site ( 6.0.9, PR 3 of the importers plan, D1–D17 as recommended ).
 *
 * Simple Shopping Cart ( wordpress-simple-paypal-shopping-cart, Tips and Tricks HQ; read from 5.3.4 ) keeps no product records:
 * a product is an Add to Cart button written into a page. The import reads them where the plugin draws them from, so the plugin
 * may already be off:
 *
 * - [wp_cart_button] / [wpsc_add_to_cart_button] and [wp_cart_display_product] / [wpsc_display_product] shortcodes, the blocks
 *   wp-shopping-cart/add-to-cart-btn and wp-shopping-cart/product-box, and the older [wp_cart:Name:price:9.95:…:end], in the
 *   content of every published post, page and reusable block, in Elementor's page data, and in text and block widgets;
 * - the plugin's own list ( option wpsc_dynamic_products: every button a published page drew, with its name, price, shipping,
 *   variations and file ), which also holds buttons a theme or page builder printed.
 *
 * One product per name and price, the plugin's own key ( md5 of "name|price" as WPSC_Dynamic_Products::generate_product_key()
 * makes it ), which is the map row's source id, so a rerun updates instead of copying. var1 to var3 ( "Size|Small|Medium::5" )
 * become variation sets whose choices add their price, item_number the SKU, thumbnail the picture ( the media library's own when
 * it is on this site ), description the description, shipping the per-item handling fee ( said in the report ), file_url the
 * download ( digital: nothing ships ). Categories, stock and weight are not in the plugin ( said before the import ).
 *
 * D10: when the merchant ticks it, a full run swaps each button on a page for WP EasyCart's [ec_addtocart] ( a product box for
 * [ec_product] ), page by page: the page's old version is kept in its revisions and in meta SWAP_META, and removing the import
 * ( wp_easycart_import::undo(), map entity page ) puts the old buttons back. The report offers the same swap for pages a run
 * left as they were ( next_steps() ). Orders ( wpsc_cart_orders ) and coupons come with the customers and orders import ( PR 6 ).
 *
 * @package WP_EasyCart
 * @since   6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_import_sscart' ) ) :

	/**
	 * Simple Shopping Cart source.
	 */
	class wp_easycart_import_sscart extends wp_easycart_import_source {

		const PLUGIN       = 'wordpress-simple-paypal-shopping-cart/wp_shopping_cart.php';
		const FOUND_OPTION = 'wp_easycart_import_sscart_found';
		const SCAN_KEPT    = 'wpec_import_sscart_scan';
		const SWAP_META    = '_wp_easycart_import_sscart_swaps';
		const SCAN_BATCH   = 50;
		const MAX_DETECT   = 6;
		const BUTTONS      = array( 'wp_cart_button', 'wpsc_add_to_cart_button' );
		const BOXES        = array( 'wp_cart_display_product', 'wpsc_display_product' );
		const BLOCKS       = array(
			'wp-shopping-cart/add-to-cart-btn' => 'button',
			'wp-shopping-cart/product-box'     => 'box',
		);

		/**
		 * The answer of detect() for this request.
		 *
		 * @var array|null
		 */
		private $detected = null;

		/**
		 * Hooks: putting a page's old buttons back when an import is removed ( any request ).
		 */
		public static function init() {
			add_action( 'wp_easycart_import_delete_target', array( __CLASS__, 'undo_target' ), 10, 2 );
		}

		/**
		 * Source id.
		 *
		 * @return string
		 */
		public function id() {
			return 'sscart';
		}

		/**
		 * Name.
		 *
		 * @return string
		 */
		public function label() {
			return 'Simple Shopping Cart';
		}

		/**
		 * One line under the name.
		 *
		 * @return string
		 */
		public function description() {
			return __( 'Products from the Add to Cart buttons on this site’s pages.', 'wp-easycart' );
		}

		// ---- The plugin ----.

		/**
		 * Simple Shopping Cart is installed on this site.
		 *
		 * @return bool
		 */
		public static function plugin_installed() {
			return defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN );
		}

		/**
		 * Simple Shopping Cart is switched on.
		 *
		 * @return bool
		 */
		public static function plugin_active() {
			if ( defined( 'WP_CART_VERSION' ) ) {
				return true;
			}
			return in_array( self::PLUGIN, (array) get_option( 'active_plugins', array() ), true );
		}

		/**
		 * The plugin's own list of the buttons published pages drew ( product key => name, price, shipping, var1..3, file_url ).
		 *
		 * @return array
		 */
		private static function dynamic_products() {
			$list = get_option( 'wpsc_dynamic_products', array() );
			return is_array( $list ) ? $list : array();
		}

		/**
		 * The plugin's key for a product: md5 of "name|price", as WPSC_Dynamic_Products::generate_product_key() makes it.
		 *
		 * @param string $name  Name ( entities decoded ).
		 * @param string $price Price ( as the plugin cleans it ).
		 * @return string
		 */
		public static function product_key( $name, $price ) {
			return md5( stripslashes( sanitize_text_field( $name . '|' . $price ) ) );
		}

		/**
		 * A price as the plugin cleans it ( wpsc_strip_char_from_price_amount(): anything but digits and the dot taken out ).
		 *
		 * @param mixed $value Price.
		 * @return string
		 */
		private static function clean_amount( $value ) {
			$value = trim( (string) $value );
			return is_numeric( $value ) ? $value : (string) preg_replace( '/[^0-9.]/', '', $value );
		}

		/**
		 * The separator between a choice and its added price ( the plugin's own filter, :: by default ).
		 *
		 * @return string
		 */
		private static function price_separator() {
			$separator = (string) apply_filters( 'wpsc_variation_price_separator', '::' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Simple Shopping Cart's own filter, read as it reads it.
			return '' !== $separator ? $separator : '::';
		}

		// ---- Finding the buttons ----.

		/**
		 * The posts whose content may hold a button: published, of any type that shows on the site.
		 *
		 * @return string SQL ( for $wpdb->posts ).
		 */
		private static function content_where() {
			global $wpdb;
			$likes = array();
			foreach ( array( '[wp_cart', '[wpsc_add_to_cart_button', '[wpsc_display_product', 'wp:wp-shopping-cart/' ) as $needle ) {
				$likes[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $needle ) . '%' );
			}
			return "post_status = 'publish' AND post_type NOT IN ( 'revision', 'attachment', 'nav_menu_item', 'ec_store', 'wpsc_cart_orders', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles' ) AND ( " . implode( ' OR ', $likes ) . ' )';
		}

		/**
		 * Published posts with Elementor data that may hold a button.
		 *
		 * @return string SQL ( for $wpdb->postmeta joined to $wpdb->posts as p ).
		 */
		private static function elementor_where() {
			global $wpdb;
			return $wpdb->prepare( "pm.meta_key = '_elementor_data' AND p.post_status = 'publish' AND p.post_type NOT IN ( 'revision', 'ec_store' ) AND ( pm.meta_value LIKE %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s )", '%' . $wpdb->esc_like( '[wp_cart' ) . '%', '%' . $wpdb->esc_like( '[wpsc_add_to_cart_button' ) . '%', '%' . $wpdb->esc_like( '[wpsc_display_product' ) . '%' );
		}

		/**
		 * Every button in a text, in the order they appear.
		 *
		 * @param string $content Content.
		 * @param bool   $blocks  Read blocks too ( post content ).
		 * @return array list of array( kind button | box, via shortcode | block | legacy, text ( the button as written ), at
		 *               ( its position ), atts ).
		 */
		public static function buttons_in( $content, $blocks = true ) {
			$content = (string) $content;
			$found   = array();
			if ( '' === $content ) {
				return $found;
			}
			if ( $blocks && false !== strpos( $content, 'wp:wp-shopping-cart/' ) ) {
				$pattern = '#<!--\s+wp:(wp-shopping-cart/(?:add-to-cart-btn|product-box))(?:\s+(\{.*?\}))?\s+(/)?-->(?:(.*?)<!--\s+/wp:\1\s+-->)?#s';
				if ( preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
					foreach ( $matches as $m ) {
						$attrs   = ( isset( $m[2][0] ) && '' !== $m[2][0] ) ? json_decode( $m[2][0], true ) : array();
						$found[] = array(
							'kind' => self::BLOCKS[ $m[1][0] ],
							'via'  => 'block',
							'text' => $m[0][0],
							'at'   => (int) $m[0][1],
							'atts' => is_array( $attrs ) ? $attrs : array(),
						);
					}
				}
			}
			$tags = array_merge( self::BUTTONS, self::BOXES );
			if ( function_exists( 'get_shortcode_regex' ) && preg_match_all( '/' . get_shortcode_regex( $tags ) . '/s', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches as $m ) {
					if ( '[' === $m[1][0] && ']' === $m[6][0] ) {
						continue; /* [[wp_cart_button …]] is shown as text */
					}
					$atts    = shortcode_parse_atts( $m[3][0] );
					$found[] = array(
						'kind' => in_array( $m[2][0], self::BOXES, true ) ? 'box' : 'button',
						'via'  => 'shortcode',
						'text' => $m[0][0],
						'at'   => (int) $m[0][1],
						'atts' => is_array( $atts ) ? $atts : array(),
					);
				}
			}
			if ( false !== strpos( $content, '[wp_cart:' ) && preg_match_all( '#\[wp_cart:.+?:price:.+?:end\]#', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches as $m ) {
					$found[] = array(
						'kind' => 'button',
						'via'  => 'legacy',
						'text' => $m[0][0],
						'at'   => (int) $m[0][1],
						'atts' => self::legacy_atts( $m[0][0] ),
					);
				}
			}
			usort(
				$found,
				function ( $a, $b ) {
					return $a['at'] - $b['at'];
				}
			);
			return $found;
		}

		/**
		 * The older [wp_cart:Name:price:9.95:shipping:2:var1[Size|S|M]:end] as shortcode attributes ( print_wp_cart_button_deprecated() ).
		 *
		 * @param string $text The button as written.
		 * @return array
		 */
		private static function legacy_atts( $text ) {
			$atts = array();
			foreach ( array( 'var2', 'var1' ) as $var ) {
				if ( preg_match( '#' . $var . '\[(.*?)\]:#', $text, $m ) ) {
					$atts[ $var ] = $m[1];
					$text         = str_replace( $m[0], '', $text );
				}
			}
			$text          = str_replace( array( '[wp_cart:', 'price:', 'shipping:', ':end]' ), '', $text );
			$pieces        = explode( ':', $text );
			$atts['name']  = isset( $pieces[0] ) ? $pieces[0] : '';
			$atts['price'] = isset( $pieces[1] ) ? $pieces[1] : '';
			if ( isset( $pieces[2] ) && is_numeric( $pieces[2] ) ) {
				$atts['shipping'] = $pieces[2];
			}
			return $atts;
		}

		/**
		 * A button's attributes as one product, the way the plugin reads them; null with why when the plugin itself refuses it.
		 *
		 * @param array $atts Attributes.
		 * @return array|string Product, or the reason it never sold ( bad_name | no_price ).
		 */
		public static function product_of( $atts ) {
			$atts = (array) $atts;
			$get  = function ( $key ) use ( $atts ) {
				return isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : '';
			};
			$name = trim( html_entity_decode( $get( 'name' ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $name ) {
				return 'no_name';
			}
			if ( false !== strpbrk( $name, '[]<>' ) ) {
				return 'bad_name';
			}
			$price = self::clean_amount( $get( 'price' ) );
			if ( '' === $get( 'price' ) || '0' === $get( 'price' ) || '' === $price || ! is_numeric( $price ) ) {
				return 'no_price'; /* the plugin refuses an empty price */
			}
			$vars = array();
			foreach ( array( 'var1', 'var2', 'var3' ) as $var ) {
				$parsed = self::parse_var( $get( $var ) );
				if ( $parsed ) {
					$vars[] = $parsed;
				}
			}
			$digital = isset( $atts['digital'] ) ? $atts['digital'] : '';
			return array(
				'key'         => self::product_key( $name, $price ),
				'name'        => $name,
				'price'       => $price,
				'shipping'    => self::clean_amount( $get( 'shipping' ) ),
				'vars'        => $vars,
				'item_number' => $get( 'item_number' ),
				'thumbnail'   => esc_url_raw( $get( 'thumbnail' ) ),
				'thumb_alt'   => sanitize_text_field( $get( 'thumb_alt' ) ),
				'description' => sanitize_text_field( $get( 'description' ) ),
				'file_url'    => esc_url_raw( $get( 'file_url' ) ),
				'digital'     => is_bool( $digital ) ? $digital : ( is_scalar( $digital ) && ! empty( trim( (string) $digital ) ) ), /* as the plugin's set_digital_flag() reads it */
				'stamp_pdf'   => '' !== $get( 'stamp_pdf' ),
				'places'      => array(),
				'listed'      => false,
			);
		}

		/**
		 * One variation attribute ( "Size|Small|Medium::5|Large::10" ) as a name and its choices.
		 *
		 * @param string $value The attribute.
		 * @return array|null name, options ( as written, "Medium::5" ).
		 */
		private static function parse_var( $value ) {
			$value = sanitize_text_field( (string) $value );
			if ( '' === $value ) {
				return null;
			}
			$pieces  = explode( '|', $value );
			$name    = trim( (string) array_shift( $pieces ) );
			$options = array();
			foreach ( $pieces as $piece ) {
				if ( '' !== trim( $piece ) ) {
					$options[] = $piece;
				}
			}
			return ( '' !== $name && $options ) ? array(
				'name'    => $name,
				'options' => $options,
			) : null;
		}

		/**
		 * A choice as its words and what it adds to the price ( wpsc_get_variation_string_parts() ).
		 *
		 * @param string $option "Medium::5".
		 * @return array label, price.
		 */
		private static function choice( $option ) {
			$parts = array_map( 'trim', explode( self::price_separator(), trim( (string) $option ), 2 ) );
			return array(
				'label' => $parts[0],
				'price' => ( 2 === count( $parts ) && is_numeric( $parts[1] ) ) ? round( (float) $parts[1], 2 ) : 0.0,
			);
		}

		/**
		 * Add a product to what a scan found ( the first button of a product sets each field; later ones fill what it lacked ).
		 *
		 * @param array $state Scan state.
		 * @param array $item  product_of() answer.
		 * @param array $place Where: post, title, kind, via ( shortcode | block | legacy | elementor | widget | list ).
		 */
		private static function add_found( &$state, $item, $place ) {
			$key = $item['key'];
			if ( ! isset( $state['found'][ $key ] ) ) {
				$state['found'][ $key ] = $item;
			} else {
				foreach ( array( 'shipping', 'item_number', 'thumbnail', 'thumb_alt', 'description', 'file_url' ) as $field ) {
					if ( '' === (string) $state['found'][ $key ][ $field ] && '' !== (string) $item[ $field ] ) {
						$state['found'][ $key ][ $field ] = $item[ $field ];
					}
				}
				if ( ! $state['found'][ $key ]['vars'] && $item['vars'] ) {
					$state['found'][ $key ]['vars'] = $item['vars'];
				}
				$state['found'][ $key ]['digital']   = $state['found'][ $key ]['digital'] || $item['digital'];
				$state['found'][ $key ]['stamp_pdf'] = $state['found'][ $key ]['stamp_pdf'] || $item['stamp_pdf'];
			}
			if ( 'list' !== $place['via'] ) {
				$state['found'][ $key ]['listed'] = true;
				if ( count( $state['found'][ $key ]['places'] ) < 20 ) {
					$state['found'][ $key ]['places'][] = $place;
				}
			}
		}

		/**
		 * Read the buttons of one text into the scan.
		 *
		 * @param array  $state   Scan state.
		 * @param string $content Content.
		 * @param array  $where   post, title, via ( for buttons that are not blocks or shortcodes in a post: elementor | widget ).
		 * @param bool   $blocks  Read blocks.
		 * @return int Buttons found.
		 */
		private static function read_text( &$state, $content, $where, $blocks ) {
			$count = 0;
			foreach ( self::buttons_in( $content, $blocks ) as $button ) {
				$item = self::product_of( $button['atts'] );
				++$count;
				if ( ! is_array( $item ) ) {
					if ( 'no_name' !== $item && count( $state['refused'] ) < 50 ) {
						$name               = isset( $button['atts']['name'] ) && is_scalar( $button['atts']['name'] ) ? sanitize_text_field( (string) $button['atts']['name'] ) : '';
						$state['refused'][] = array(
							'why'   => $item,
							'name'  => $name,
							'title' => $where['title'],
						);
					}
					continue;
				}
				self::add_found(
					$state,
					$item,
					array(
						'post'  => (int) $where['post'],
						'title' => (string) $where['title'],
						'kind'  => $button['kind'],
						'via'   => isset( $where['via'] ) ? $where['via'] : $button['via'],
					)
				);
				if ( empty( $where['via'] ) && (int) $where['post'] > 0 ) {
					$state['pages'][ (int) $where['post'] ] = (string) $where['title'];
				}
			}
			return $count;
		}

		/**
		 * A new scan.
		 *
		 * @return array stage ( posts | elementor | rest | done ), after, found ( key => product ), pages ( post id => title: posts
		 *               whose content holds a button ), refused ( buttons the plugin itself refuses ), posts, buttons, builders.
		 */
		private static function scan_start() {
			return array(
				'stage'    => 'posts',
				'after'    => 0,
				'found'    => array(),
				'pages'    => array(),
				'refused'  => array(),
				'posts'    => 0,
				'buttons'  => 0,
				'builders' => array(),
			);
		}

		/**
		 * Go on with a scan until it is done or the deadline passes.
		 *
		 * @param array $state    Scan state.
		 * @param float $deadline microtime( true ) to stop at.
		 * @return int Posts read in this call.
		 */
		private static function scan_continue( &$state, $deadline ) {
			global $wpdb;
			$read  = 0;
			$first = true;
			while ( 'done' !== $state['stage'] && ( $first || microtime( true ) < $deadline ) ) {
				$first = false;
				if ( 'posts' === $state['stage'] ) {
					$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE " . self::content_where() . ' AND ID > %d ORDER BY ID ASC LIMIT %d', (int) $state['after'], self::SCAN_BATCH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- content_where() is built from prepared parts.
					foreach ( $rows as $row ) {
						$state['buttons'] += self::read_text(
							$state,
							$row->post_content,
							array(
								'post'  => (int) $row->ID,
								'title' => wp_specialchars_decode( (string) $row->post_title, ENT_QUOTES ),
							),
							true
						);
						$state['after']    = (int) $row->ID;
						++$state['posts'];
						++$read;
					}
					if ( count( $rows ) < self::SCAN_BATCH ) {
						$state['stage'] = 'elementor';
						$state['after'] = 0;
					}
					continue;
				}
				if ( 'elementor' === $state['stage'] ) {
					$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_id, pm.post_id, pm.meta_value, p.post_title FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE " . self::elementor_where() . ' AND pm.meta_id > %d ORDER BY pm.meta_id ASC LIMIT %d', (int) $state['after'], self::SCAN_BATCH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- elementor_where() is prepared.
					foreach ( $rows as $row ) {
						$data  = json_decode( (string) $row->meta_value, true );
						$texts = array();
						if ( is_array( $data ) ) {
							array_walk_recursive(
								$data,
								function ( $value ) use ( &$texts ) {
									if ( is_string( $value ) && ( false !== strpos( $value, '[wp_cart' ) || false !== strpos( $value, '[wpsc_' ) ) ) {
										$texts[] = $value;
									}
								}
							);
						}
						$title = wp_specialchars_decode( (string) $row->post_title, ENT_QUOTES );
						$found = 0;
						foreach ( $texts as $text ) {
							$found += self::read_text(
								$state,
								$text,
								array(
									'post'  => (int) $row->post_id,
									'title' => $title,
									'via'   => 'elementor',
								),
								false
							);
						}
						if ( $found ) {
							$state['buttons']                                  += $found;
							$state['builders'][ 'post-' . (int) $row->post_id ] = $title;
						}
						$state['after'] = (int) $row->meta_id;
						++$read;
					}
					if ( count( $rows ) < self::SCAN_BATCH ) {
						$state['stage'] = 'rest';
					}
					continue;
				}
				/* Widgets, then the plugin's own list. */
				foreach ( array(
					'widget_text'        => 'text',
					'widget_block'       => 'content',
					'widget_custom_html' => 'content',
				) as $option => $field ) {
					$widgets = get_option( $option, array() );
					foreach ( is_array( $widgets ) ? $widgets : array() as $widget ) {
						if ( is_array( $widget ) && isset( $widget[ $field ] ) && is_string( $widget[ $field ] ) ) {
							$found = self::read_text(
								$state,
								$widget[ $field ],
								array(
									'post'  => 0,
									'title' => __( 'A widget', 'wp-easycart' ),
									'via'   => 'widget',
								),
								'widget_block' === $option
							);
							if ( $found ) {
								$state['buttons']            += $found;
								$state['builders']['widgets'] = __( 'Widgets', 'wp-easycart' );
							}
						}
					}
				}
				foreach ( self::dynamic_products() as $key => $saved ) {
					if ( ! is_array( $saved ) ) {
						continue;
					}
					$atts = array(
						'name'     => isset( $saved['name'] ) ? $saved['name'] : '',
						'price'    => isset( $saved['price'] ) ? $saved['price'] : '',
						'shipping' => isset( $saved['shipping'] ) ? $saved['shipping'] : '',
						'file_url' => isset( $saved['file_url'] ) ? $saved['file_url'] : '',
					);
					foreach ( array( 'var1', 'var2', 'var3' ) as $var ) {
						if ( isset( $saved[ $var ]['name'], $saved[ $var ]['options'] ) && is_array( $saved[ $var ]['options'] ) ) {
							$atts[ $var ] = $saved[ $var ]['name'] . '|' . implode( '|', array_map( 'strval', $saved[ $var ]['options'] ) );
						}
					}
					$item = self::product_of( $atts );
					if ( is_array( $item ) ) {
						self::add_found(
							$state,
							$item,
							array(
								'post'  => 0,
								'title' => '',
								'kind'  => 'button',
								'via'   => 'list',
							)
						);
					}
				}
				$state['stage'] = 'done';
			}
			return $read;
		}

		/**
		 * Everything the site holds, scanned whole ( kept ten minutes ).
		 *
		 * @param bool $fresh Scan again.
		 * @return array Scan state ( stage done, or posts | elementor when MAX_DETECT seconds were not enough: more ).
		 */
		private function scan_kept( $fresh ) {
			if ( ! $fresh ) {
				$kept = get_transient( self::SCAN_KEPT );
				if ( is_array( $kept ) && isset( $kept['found'] ) ) {
					return $kept;
				}
			}
			$state = self::scan_start();
			self::scan_continue( $state, microtime( true ) + self::MAX_DETECT );
			$state['more'] = ( 'done' !== $state['stage'] );
			set_transient( self::SCAN_KEPT, $state, 10 * MINUTE_IN_SECONDS );
			return $state;
		}

		/**
		 * Forget the kept scan ( a run read the site again ).
		 */
		public function forget() {
			$this->detected = null;
			delete_transient( self::SCAN_KEPT );
		}

		// ---- What is here ----.

		/**
		 * The products list's start screen: worked out from the plugin's files and its own list, never a scan of the site's
		 * pages; left out on a site that never had Simple Shopping Cart.
		 *
		 * @return array
		 */
		public function glance() {
			$kept  = get_transient( self::SCAN_KEPT );
			$count = ( is_array( $kept ) && isset( $kept['found'] ) ) ? count( $kept['found'] ) : count( self::dynamic_products() );
			if ( $count > 0 ) {
				return array(
					'state'  => 'found',
					/* translators: %s: number of products. */
					'status' => sprintf( _n( 'Found on this site · %s product', 'Found on this site · %s products', $count, 'wp-easycart' ), number_format_i18n( $count ) ),
					'note'   => self::plugin_active() ? '' : __( 'Simple Shopping Cart is switched off, but its buttons are still on your pages.', 'wp-easycart' ),
					'count'  => $count,
					'url'    => '',
					'action' => '',
				);
			}
			if ( self::plugin_installed() ) {
				return array(
					'state'  => 'ready',
					'status' => __( 'On this site', 'wp-easycart' ),
					'note'   => __( 'Reads the Add to Cart buttons on your pages.', 'wp-easycart' ),
					'count'  => null,
					'url'    => '',
					'action' => '',
				);
			}
			return array(
				'state'  => 'off',
				'status' => __( 'Not found on this site', 'wp-easycart' ),
				'note'   => '',
				'count'  => 0,
				'url'    => '',
				'action' => '',
			);
		}

		/**
		 * What Simple Shopping Cart left on this site.
		 *
		 * @param bool $fresh Scan again.
		 * @return array
		 */
		public function detect( $fresh = false ) {
			global $wpdb;
			if ( null !== $this->detected && ! $fresh ) {
				return $this->detected;
			}
			$scan     = $this->scan_kept( $fresh );
			$found    = (array) $scan['found'];
			$listed   = 0;
			$sets     = 0;
			$files    = 0;
			$shipping = 0;
			foreach ( $found as $item ) {
				$listed   += $item['listed'] ? 1 : 0;
				$sets     += $item['vars'] ? 1 : 0;
				$files    += '' !== $item['file_url'] ? 1 : 0;
				$shipping += ( '' !== $item['shipping'] && (float) $item['shipping'] > 0 ) ? 1 : 0;
			}
			$orders = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'wpsc_cart_orders' AND post_status NOT IN ( 'trash', 'auto-draft' )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			$counts = array(
				'items'      => count( $found ),
				'listed'     => $listed,
				'unlisted'   => count( $found ) - $listed,
				'variations' => $sets,
				'downloads'  => $files,
				'shipping'   => $shipping,
				'pages'      => count( (array) $scan['pages'] ),
				'builders'   => count( (array) $scan['builders'] ),
				'refused'    => count( (array) $scan['refused'] ),
				'orders'     => $orders,
				'more'       => ! empty( $scan['more'] ),
				'existing'   => 0,
			);
			if ( wp_easycart_import::ready() ) {
				$counts['existing'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ec_import_map WHERE source = 'sscart' AND source_site = %s AND entity = 'product' AND target_id > 0", $this->site() ) );
			}
			$checks = array();
			if ( $counts['items'] ) {
				$checks[] = array( 'info', __( 'Categories, stock and weights', 'wp-easycart' ), __( 'Simple Shopping Cart keeps none of these: products come in with no category, with stock not counted and no weight. Set them in each product after the import.', 'wp-easycart' ) );
				$theirs   = strtoupper( (string) get_option( 'cart_payment_currency', '' ) );
				$ours     = strtoupper( (string) get_option( 'ec_option_base_currency', 'USD' ) );
				if ( '' !== $theirs && $theirs !== $ours ) {
					/* translators: 1: Simple Shopping Cart's currency code, 2: the store's currency code. */
					$checks[] = array( 'warn', __( 'Different currency', 'wp-easycart' ), sprintf( __( 'Simple Shopping Cart sells in %1$s and your store in %2$s. Prices are copied as they are.', 'wp-easycart' ), $theirs, $ours ) );
				} elseif ( '' !== $theirs ) {
					/* translators: %s: currency code. */
					$checks[] = array( 'ok', __( 'Same currency', 'wp-easycart' ), sprintf( __( 'Both stores sell in %s.', 'wp-easycart' ), $theirs ) );
				}
				$base = self::clean_amount( get_option( 'cart_base_shipping_cost', '' ) );
				$free = self::clean_amount( get_option( 'cart_free_shipping_threshold', '' ) );
				if ( ( '' !== $base && (float) $base > 0 ) || ( '' !== $free && (float) $free > 0 ) || $counts['shipping'] ) {
					$parts = array();
					if ( '' !== $base && (float) $base > 0 ) {
						/* translators: %s: an amount. */
						$parts[] = sprintf( __( 'a base shipping cost of %s an order', 'wp-easycart' ), $base );
					}
					if ( '' !== $free && (float) $free > 0 ) {
						/* translators: %s: an amount. */
						$parts[] = sprintf( __( 'free shipping over %s', 'wp-easycart' ), $free );
					}
					$text = $parts ? sprintf( /* translators: %s: Simple Shopping Cart's shipping settings. */ __( 'Simple Shopping Cart charges %s. Set your rates in WP EasyCart’s Settings › Shipping.', 'wp-easycart' ), implode( ' and ', $parts ) ) : __( 'Set your rates in WP EasyCart’s Settings › Shipping.', 'wp-easycart' );
					if ( $counts['shipping'] ) {
						/* translators: %d: number of products. */
						$text .= ' ' . sprintf( _n( '%d product has its own shipping cost: it becomes the product’s handling fee for each item.', '%d products have their own shipping cost: each becomes the product’s handling fee for each item.', $counts['shipping'], 'wp-easycart' ), $counts['shipping'] );
					}
					$checks[] = array( 'info', __( 'Shipping', 'wp-easycart' ), $text );
				}
				$tax = (float) get_option( 'wpsc_tax_percentage', 0 );
				if ( $tax > 0 || get_option( 'wpsc_enable_tax_by_region' ) ) {
					/* translators: %s: a percentage. */
					$checks[] = array( 'info', __( 'Tax', 'wp-easycart' ), $tax > 0 ? sprintf( __( 'Simple Shopping Cart adds %s%% tax. Set your tax in WP EasyCart’s Settings › Taxes.', 'wp-easycart' ), number_format_i18n( $tax, 2 ) ) : __( 'Simple Shopping Cart adds tax by region. Set your tax in WP EasyCart’s Settings › Taxes.', 'wp-easycart' ) );
				}
				if ( $counts['unlisted'] ) {
					/* translators: %d: number of products. */
					$checks[] = array( 'info', __( 'Buttons shown somewhere else', 'wp-easycart' ), sprintf( _n( '%d product is in Simple Shopping Cart’s list but on no page’s content: a theme or page builder shows it, or the page is gone. Choose below whether to bring it in switched off.', '%d products are in Simple Shopping Cart’s list but on no page’s content: a theme or page builder shows them, or their pages are gone. Choose below whether to bring them in switched off.', $counts['unlisted'], 'wp-easycart' ), $counts['unlisted'] ) );
				}
				if ( $counts['refused'] ) {
					/* translators: %d: number of buttons. */
					$checks[] = array( 'warn', __( 'Buttons that never worked', 'wp-easycart' ), sprintf( _n( '%d button has no price, or a name with [ ] < or >, so Simple Shopping Cart never showed it: it is left out.', '%d buttons have no price, or names with [ ] < or >, so Simple Shopping Cart never showed them: they are left out.', $counts['refused'], 'wp-easycart' ), $counts['refused'] ) );
				}
				if ( $counts['existing'] ) {
					/* translators: %d: number of products. */
					$checks[] = array( 'info', __( 'Imported before', 'wp-easycart' ), sprintf( _n( '%d product was imported before. Choose below whether to skip it or update it.', '%d products were imported before. Choose below whether to skip them or update them.', $counts['existing'], 'wp-easycart' ), $counts['existing'] ) );
				}
				if ( $orders ) {
					/* translators: %d: number of orders. */
					$checks[] = array( 'info', __( 'Orders', 'wp-easycart' ), sprintf( _n( '%d Simple Shopping Cart order stays where it is: orders come with the next update.', '%d Simple Shopping Cart orders stay where they are: orders come with the next update.', $orders, 'wp-easycart' ), $orders ) );
				}
			}
			if ( $counts['items'] ) {
				/* translators: 1: number of products, 2: number of pages. */
				$status = sprintf( _n( 'Found on this site · %1$s product on %2$s', 'Found on this site · %1$s products on %2$s', $counts['items'], 'wp-easycart' ), number_format_i18n( $counts['items'] ), sprintf( _n( '%s page', '%s pages', max( 1, $counts['pages'] ), 'wp-easycart' ), number_format_i18n( max( 1, $counts['pages'] ) ) ) );
				if ( ! self::plugin_active() ) {
					$status = __( 'Simple Shopping Cart is switched off, but its buttons are still on your pages.', 'wp-easycart' );
				}
			} else {
				$status = __( 'No Simple Shopping Cart buttons on this site.', 'wp-easycart' );
			}
			$this->detected = array(
				'available' => $counts['items'] > 0,
				'connected' => $counts['items'] > 0,
				'active'    => self::plugin_active(),
				'status'    => $status,
				'counts'    => $counts,
				'checks'    => $checks,
			);
			return $this->detected;
		}

		/**
		 * What can come across.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function entities( $detect ) {
			$c    = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$n    = function ( $key ) use ( $c ) {
				return isset( $c[ $key ] ) ? (int) $c[ $key ] : 0;
			};
			$next = __( 'Coming in the next update', 'wp-easycart' );
			return array(
				'products' => array(
					'label'     => __( 'Products', 'wp-easycart' ),
					/* translators: 1: number of products, 2: number of products with choices. */
					'desc'      => sprintf( __( '%1$s products, %2$s of them with choices, with their pictures and download files', 'wp-easycart' ), number_format_i18n( $n( 'items' ) ), number_format_i18n( $n( 'variations' ) ) ),
					'count'     => $n( 'items' ),
					'available' => $n( 'items' ) > 0,
					'default'   => true,
				),
				'orders'   => array(
					'label'     => __( 'Orders', 'wp-easycart' ),
					'desc'      => __( 'Paid and pending orders', 'wp-easycart' ),
					'count'     => $n( 'orders' ),
					'available' => false,
					'note'      => $next,
				),
				'coupons'  => array(
					'label'     => __( 'Coupons', 'wp-easycart' ),
					'desc'      => __( 'Percent off coupons', 'wp-easycart' ),
					'count'     => 0,
					'available' => false,
					'note'      => $next,
				),
			);
		}

		/**
		 * The merchant's choices.
		 *
		 * @param array $detect From detect().
		 * @return array
		 */
		public function fields( $detect ) {
			$c      = isset( $detect['counts'] ) ? $detect['counts'] : array();
			$fields = array(
				'existing' => array(
					'type'    => 'select',
					'label'   => __( 'Products already in your store', 'wp-easycart' ),
					'desc'    => __( 'A product imported before, or one with the same SKU ( item number ).', 'wp-easycart' ),
					'options' => array(
						'skip'   => __( 'Leave them as they are', 'wp-easycart' ),
						'update' => __( 'Update them from Simple Shopping Cart', 'wp-easycart' ),
					),
					'default' => 'skip',
				),
			);
			if ( ! empty( $c['unlisted'] ) ) {
				$fields['unlisted'] = array(
					'type'    => 'select',
					'label'   => __( 'Products on no page’s content', 'wp-easycart' ),
					/* translators: %s: number of products. */
					'desc'    => sprintf( _n( '%s product a theme, a page builder or a page that is gone showed.', '%s products a theme, a page builder or pages that are gone showed.', (int) $c['unlisted'], 'wp-easycart' ), number_format_i18n( (int) $c['unlisted'] ) ),
					'options' => array(
						'inactive' => __( 'Bring them in switched off', 'wp-easycart' ),
						'skip'     => __( 'Leave them out', 'wp-easycart' ),
					),
					'default' => 'inactive',
				);
			}
			if ( ! empty( $c['pages'] ) ) {
				$fields['swap'] = array(
					'type'    => 'toggle',
					'label'   => __( 'Swap the buttons on my pages for WP EasyCart’s', 'wp-easycart' ),
					/* translators: %s: number of pages. */
					'desc'    => sprintf( _n( 'On %s page, once everything is imported. The page keeps its old version in its revisions, and removing the import puts the old buttons back.', 'On %s pages, once everything is imported. Each page keeps its old version in its revisions, and removing the import puts the old buttons back.', (int) $c['pages'], 'wp-easycart' ), number_format_i18n( (int) $c['pages'] ) ),
					'default' => '0',
				);
			}
			return $fields;
		}

		// ---- Phases ----.

		/**
		 * The phases.
		 *
		 * @param array $settings Settings.
		 * @param bool  $trial    Trial.
		 * @return string[]
		 */
		public function phases( $settings, $trial ) {
			$phases = array( 'scan', 'products' );
			if ( ! $trial && '1' === $this->field( $settings, 'swap', '0' ) ) {
				$phases[] = 'buttons';
			}
			return $phases;
		}

		/**
		 * A phase's name.
		 *
		 * @param string $phase Phase.
		 * @return string
		 */
		public function phase_label( $phase ) {
			$labels = array(
				'scan'     => __( 'Reading your pages', 'wp-easycart' ),
				'products' => __( 'Products', 'wp-easycart' ),
				'buttons'  => __( 'Swapping the buttons', 'wp-easycart' ),
			);
			return isset( $labels[ $phase ] ) ? $labels[ $phase ] : parent::phase_label( $phase );
		}

		/**
		 * How many items a phase has.
		 *
		 * @param string $phase    Phase.
		 * @param array  $settings Settings.
		 * @param bool   $trial    Trial.
		 * @return int
		 */
		public function phase_total( $phase, $settings, $trial ) {
			global $wpdb;
			$detect = $this->detect();
			$c      = $detect['counts'];
			switch ( $phase ) {
				case 'scan':
					return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE " . self::content_where() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- content_where() is built from prepared parts.
				case 'products':
					$total = ( 'skip' === $this->field( $settings, 'unlisted', 'inactive' ) ) ? (int) $c['listed'] : (int) $c['items'];
					return $trial ? min( wp_easycart_import::TRIAL, $total ) : $total;
				case 'buttons':
					return (int) $c['pages'];
			}
			return 0;
		}

		/**
		 * Work on a phase.
		 *
		 * @param string $phase    Phase.
		 * @param mixed  $cursor   Cursor.
		 * @param array  $job      Job.
		 * @param float  $deadline Stop time.
		 * @return array
		 */
		public function run( $phase, $cursor, &$job, $deadline ) {
			switch ( $phase ) {
				case 'scan':
					return $this->run_scan( $cursor, $job, $deadline );
				case 'products':
					return $this->run_products( $cursor, $job, $deadline );
				case 'buttons':
					return $this->run_buttons( $cursor, $job, $deadline );
			}
			return array(
				'cursor' => null,
				'done'   => true,
				'count'  => 0,
			);
		}

		/**
		 * Every phase is done.
		 *
		 * @param array $job Job.
		 */
		public function finish( &$job ) {
			$this->forget();
			if ( empty( $job['trial'] ) ) {
				update_option( 'ec_option_cart_importer_sscart_imported', time(), false );
			}
		}

		/**
		 * Read the site's buttons ( the run's own scan, kept in FOUND_OPTION for the products and buttons phases ).
		 *
		 * @param mixed $cursor   null at the start, then true while the scan goes on.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_scan( $cursor, &$job, $deadline ) {
			$kept  = get_option( self::FOUND_OPTION );
			$state = ( null !== $cursor && is_array( $kept ) && isset( $kept['run'], $kept['scan'] ) && (int) $kept['run'] === (int) $job['id'] ) ? $kept['scan'] : self::scan_start();
			$read  = self::scan_continue( $state, $deadline );
			$done  = ( 'done' === $state['stage'] );
			$save  = array(
				'run'  => (int) $job['id'],
				'scan' => $state,
				'keys' => $done ? array_keys( $state['found'] ) : array(),
			);
			update_option( self::FOUND_OPTION, $save, false );
			if ( $done ) {
				delete_transient( self::SCAN_KEPT );
				set_transient( self::SCAN_KEPT, $state, 10 * MINUTE_IN_SECONDS );
			}
			return array(
				'cursor' => true,
				'done'   => $done,
				'count'  => $read,
			);
		}

		/**
		 * What the run's scan found.
		 *
		 * @param array $job Job.
		 * @return array|null run, scan, keys.
		 */
		private static function found_for( $job ) {
			$kept = get_option( self::FOUND_OPTION );
			return ( is_array( $kept ) && isset( $kept['run'], $kept['scan'] ) && (int) $kept['run'] === (int) $job['id'] ) ? $kept : null;
		}

		/**
		 * Products, in the order the scan found them.
		 *
		 * @param mixed $cursor   How many were done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_products( $cursor, &$job, $deadline ) {
			$kept = self::found_for( $job );
			if ( ! $kept ) {
				return array(
					'cursor' => null,
					'done'   => false,
					'count'  => 0,
					'error'  => __( 'The pages were not read yet. Start the import again.', 'wp-easycart' ),
				);
			}
			$index = max( 0, (int) $cursor );
			$keys  = (array) $kept['keys'];
			$count = 0;
			$trial = ! empty( $job['trial'] );
			$total = count( $keys );
			while ( $index < $total && ( 0 === $count || $this->time_left( $deadline ) ) ) {
				if ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL ) {
					break;
				}
				$key  = $keys[ $index ];
				$item = $kept['scan']['found'][ $key ];
				++$index;
				if ( ! $item['listed'] && 'skip' === $this->field( $job['settings'], 'unlisted', 'inactive' ) ) {
					continue;
				}
				try {
					$this->import_product( $item, $job );
				} catch ( \Throwable $e ) {
					$this->record(
						$job,
						'product',
						$key,
						'failed',
						array(
							'label'   => $item['name'],
							'message' => $e->getMessage(),
						)
					);
				}
				++$count;
			}
			$done = $index >= count( $keys ) || ( $trial && $this->trial_count( $job ) >= wp_easycart_import::TRIAL );
			return array(
				'cursor' => $index,
				'done'   => $done,
				'count'  => $count,
			);
		}

		/**
		 * A SKU no product uses, made from one that is taken.
		 *
		 * @param string $sku SKU.
		 * @return string
		 */
		private function free_model_number( $sku ) {
			global $wpdb;
			for ( $i = 2; $i < 1000; $i++ ) {
				$try = substr( $sku, 0, 240 ) . '-' . $i;
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s', $try ) ) ) {
					return $try;
				}
			}
			return substr( $sku, 0, 230 ) . '-' . wp_rand( 100000, 999999 );
		}

		/**
		 * The manufacturer for imported products: the store's first one, else one named after the store.
		 *
		 * @param array $job Job.
		 * @return int
		 */
		private function default_manufacturer( &$job ) {
			global $wpdb;
			if ( ! empty( $job['state']['manufacturer'] ) && $wpdb->get_var( $wpdb->prepare( 'SELECT manufacturer_id FROM ec_manufacturer WHERE manufacturer_id = %d', (int) $job['state']['manufacturer'] ) ) ) {
				return (int) $job['state']['manufacturer'];
			}
			$id = (int) $wpdb->get_var( 'SELECT manufacturer_id FROM ec_manufacturer ORDER BY manufacturer_id ASC LIMIT 1' );
			if ( ! $id ) {
				$name = function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : '';
				$name = '' !== trim( $name ) ? $name : __( 'My store', 'wp-easycart' );
				$made = wp_easycart_product_writer::manufacturer( $name );
				if ( ! is_wp_error( $made ) && $made ) {
					$id = (int) $made;
					$this->record(
						$job,
						'brand',
						'store-default',
						'imported',
						array(
							'target_id' => $id,
							'label'     => $name,
						)
					);
				}
			}
			$job['state']['manufacturer'] = $id;
			return $id;
		}

		/**
		 * Import one product.
		 *
		 * @param array $item Product the scan found.
		 * @param array $job  Job.
		 */
		private function import_product( $item, &$job ) {
			global $wpdb;
			$key      = (string) $item['key'];
			$settings = $job['settings'];
			$label    = (string) $item['name'];
			$notes    = array();

			/* Already in the store: imported before ( the map ), or a product with the same SKU. */
			$existing = wp_easycart_import::map_target( $this->id(), $job['site'], 'product', $key );
			if ( $existing && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $existing ) ) ) {
				$existing = 0; /* deleted since */
			}
			$sku = trim( (string) $item['item_number'] );
			if ( ! $existing && '' !== $sku ) {
				$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE model_number = %s LIMIT 1', $sku ) );
				if ( $existing && $wpdb->get_var( $wpdb->prepare( "SELECT map_id FROM ec_import_map WHERE entity = 'product' AND target_id = %d AND NOT ( source = %s AND source_site = %s AND source_id = %s ) LIMIT 1", $existing, $this->id(), $job['site'], $key ) ) ) {
					$existing = 0; /* that SKU belongs to another imported product */
				}
				if ( $existing ) {
					$notes['linked'] = __( 'Matched a product your store already has with the same SKU.', 'wp-easycart' );
				}
			}
			if ( $existing && 'update' !== $this->field( $settings, 'existing', 'skip' ) ) {
				$this->record(
					$job,
					'product',
					$key,
					'skipped',
					array(
						'target_id' => $existing,
						'label'     => $label,
						'created'   => false,
						'message'   => isset( $notes['linked'] ) ? $notes['linked'] : '',
					)
				);
				return;
			}

			$shipping = ( '' !== $item['shipping'] && is_numeric( $item['shipping'] ) ) ? (float) $item['shipping'] : 0.0;
			$data     = array(
				'title'             => $label,
				'model_number'      => $sku,
				'price'             => (float) $item['price'],
				'is_shippable'      => empty( $item['digital'] ),
				'activate_in_store' => ! empty( $item['listed'] ),
				'extra'             => array(
					'handling_price_each' => max( 0, $shipping ),
				),
			);
			if ( '' !== $item['description'] ) {
				$data['description'] = '<p>' . esc_html( $item['description'] ) . '</p>';
			}
			if ( ! $existing ) {
				/* The plugin counts no stock and sets no tax: an update keeps what the store set since. */
				$data['manufacturer_id']     = $this->default_manufacturer( $job );
				$data['show_stock_quantity'] = false;
				$data['stock_quantity']      = 0;
				$data['is_taxable']          = true;
			}
			if ( $shipping > 0 ) {
				/* translators: %s: an amount. */
				$notes['shipping'] = sprintf( __( 'Its shipping cost in Simple Shopping Cart ( %s an item ) is now its handling fee for each item.', 'wp-easycart' ), self::clean_amount( $item['shipping'] ) );
			}
			if ( empty( $item['listed'] ) ) {
				$notes['listed'] = __( 'On no page’s content ( a theme, a page builder or a page that is gone showed it ): it came in switched off.', 'wp-easycart' );
			}
			if ( ! empty( $item['stamp_pdf'] ) ) {
				$notes['stamp'] = __( 'Its PDF stamping ( a Simple Shopping Cart add-on ) did not come across.', 'wp-easycart' );
			}

			/* The download file ( D: one a product ). */
			if ( '' !== $item['file_url'] ) {
				$file = $this->download_file( $item, $existing, $notes );
				if ( '' !== $file ) {
					$data['extra']['is_download']        = 1;
					$data['extra']['download_file_name'] = $file;
				}
			}

			if ( $existing ) {
				$data['product_id'] = $existing;
			}
			$product_id = wp_easycart_product_writer::save( $data );
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number_taken' === $product_id->get_error_code() ) {
				$taken                = $data['model_number'];
				$data['model_number'] = $this->free_model_number( $taken );
				/* translators: 1: SKU, 2: the SKU used instead. */
				$notes['sku'] = sprintf( __( 'Another product already uses the SKU %1$s, so this one is %2$s.', 'wp-easycart' ), $taken, $data['model_number'] );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) && 'wp_easycart_model_number' === $product_id->get_error_code() ) {
				unset( $data['model_number'] );
				/* translators: %s: item number. */
				$notes['sku'] = sprintf( __( 'The item number %s uses characters WP EasyCart’s SKUs don’t, so the SKU was made from the name.', 'wp-easycart' ), $sku );
				$product_id   = wp_easycart_product_writer::save( $data );
			}
			if ( is_wp_error( $product_id ) ) {
				$this->record(
					$job,
					'product',
					$key,
					'failed',
					array(
						'label'   => $label,
						'message' => $product_id->get_error_message(),
					)
				);
				return;
			}
			$product_id = (int) $product_id;

			/* Variations: each choice adds its price ( D11's "options without variations" ). */
			$sets = array();
			foreach ( (array) $item['vars'] as $var ) {
				$items = array();
				$seen  = array();
				foreach ( (array) $var['options'] as $option ) {
					$choice = self::choice( $option );
					$lower  = strtolower( $choice['label'] );
					if ( '' === $choice['label'] || isset( $seen[ $lower ] ) ) {
						continue;
					}
					$seen[ $lower ] = true;
					$items[]        = array(
						'key'   => $choice['label'],
						'name'  => $choice['label'],
						'price' => $choice['price'],
					);
				}
				if ( $items ) {
					$sets[] = array(
						'name'  => (string) $var['name'],
						'label' => (string) $var['name'],
						'type'  => 'basic-combo',
						'items' => $items,
					);
				}
			}
			if ( $sets || $existing ) {
				$saved = wp_easycart_product_writer::save_options( $product_id, $sets );
				if ( is_wp_error( $saved ) ) {
					$notes['variations'] = $saved->get_error_message();
				}
			}

			$pictured = $existing ? $wpdb->get_row( $wpdb->prepare( 'SELECT product_images, image1 FROM ec_product WHERE product_id = %d', $product_id ) ) : null;
			if ( ! $pictured || ( '' === trim( (string) $pictured->product_images ) && '' === trim( (string) $pictured->image1 ) ) ) {
				$this->save_picture( $product_id, $item, $label, $notes ); /* an update keeps the photos the store has */
			}

			$this->record(
				$job,
				'product',
				$key,
				$existing ? 'updated' : 'imported',
				array(
					'target_id' => $product_id,
					'label'     => $label,
					'message'   => implode( ' ', array_filter( $notes ) ),
					'hash'      => md5( wp_json_encode( array( $item['shipping'], $item['vars'], $item['thumbnail'], $item['description'], $item['file_url'], $item['digital'] ) ) ),
				)
			);
		}

		/**
		 * The product's picture: the media library's own when the address is this site's, else copied into it once.
		 *
		 * @param int    $product_id EasyCart product.
		 * @param array  $item       Product the scan found.
		 * @param string $label      Its name.
		 * @param array  $notes      Notes.
		 */
		private function save_picture( $product_id, $item, $label, &$notes ) {
			$url = (string) $item['thumbnail'];
			if ( '' === $url ) {
				return;
			}
			$attachment = 0;
			if ( class_exists( 'wp_easycart_product_photos' ) && method_exists( 'wp_easycart_product_photos', 'attachment_id' ) ) {
				$attachment = (int) wp_easycart_product_photos::attachment_id( $url );
			}
			if ( ! $attachment && function_exists( 'attachment_url_to_postid' ) ) {
				$attachment = (int) attachment_url_to_postid( $url );
			}
			if ( $attachment && 'attachment' !== get_post_type( $attachment ) ) {
				$attachment = 0;
			}
			if ( ! $attachment ) {
				$made = wp_easycart_product_writer::attachment( $url, $product_id, $label );
				if ( is_wp_error( $made ) || ! $made ) {
					/* translators: %s: why. */
					$notes['image'] = sprintf( __( 'Its picture could not be copied ( %s ): add it in the product’s Media.', 'wp-easycart' ), is_wp_error( $made ) ? $made->get_error_message() : __( 'no answer', 'wp-easycart' ) );
					return;
				}
				$attachment = (int) $made;
			}
			$alt = trim( (string) $item['thumb_alt'] );
			if ( '' !== $alt && '' === (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) {
				update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
			}
			$set = wp_easycart_product_writer::set_images( $product_id, array( $attachment ) );
			if ( is_wp_error( $set ) ) {
				$notes['image'] = $set->get_error_message();
			}
		}

		/**
		 * The file on this server behind a download address ( this site's uploads ).
		 *
		 * @param string $url Address.
		 * @return string '' when it is not a readable file in the uploads folder.
		 */
		private function local_path( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url || ! function_exists( 'wp_upload_dir' ) ) {
				return '';
			}
			$uploads = wp_upload_dir( null, false );
			foreach ( array( (string) $uploads['baseurl'], set_url_scheme( (string) $uploads['baseurl'], 'https' ), set_url_scheme( (string) $uploads['baseurl'], 'http' ) ) as $base ) {
				if ( '' !== $base && 0 === strpos( $url, $base . '/' ) ) {
					$path = $uploads['basedir'] . '/' . ltrim( rawurldecode( (string) wp_parse_url( substr( $url, strlen( $base ) ), PHP_URL_PATH ) ), '/' );
					return ( false === strpos( $path, '..' ) && is_file( $path ) && is_readable( $path ) ) ? $path : '';
				}
			}
			return '';
		}

		/**
		 * Copy a product's file into the store's downloads folder: from this site's uploads, else from its address. An update
		 * keeps the file it copied before.
		 *
		 * @param array $item     Product the scan found.
		 * @param int   $existing EasyCart product being updated ( 0 = new ).
		 * @param array $notes    Notes.
		 * @return string The stored file name, '' when it could not be copied.
		 */
		private function download_file( $item, $existing, &$notes ) {
			global $wpdb;
			if ( $existing ) {
				$current = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT download_file_name FROM ec_product WHERE product_id = %d AND is_download = 1', (int) $existing ) );
				if ( '' !== $current && wp_easycart_product_writer::download_file_exists( $current ) ) {
					return $current;
				}
			}
			$url  = (string) $item['file_url'];
			$path = $this->local_path( $url );
			if ( '' !== $path ) {
				$folder = wp_easycart_product_writer::download_folder();
				$name   = wp_easycart_product_writer::download_file_name( 'sscart-' . substr( (string) $item['key'], 0, 8 ) . '-' . wp_basename( $path ) );
				if ( '' === $folder || '' === $name ) {
					$notes['download'] = __( 'That file type cannot be a download: add the file to the product again.', 'wp-easycart' );
					return '';
				}
				if ( ! is_dir( $folder ) ) {
					wp_mkdir_p( $folder );
				}
				if ( class_exists( 'wp_easycart_customer_uploads' ) ) {
					wp_easycart_customer_uploads::ensure_protected( $folder, 'downloads' );
				}
				if ( ! file_exists( $folder . '/' . $name ) && ! @copy( $path, $folder . '/' . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed copy is reported in the note.
					$notes['download'] = __( 'The download file could not be copied: add it to the product again.', 'wp-easycart' );
					return '';
				}
				$notes['download_open'] = __( 'Its file was copied into WP EasyCart’s protected downloads folder; the old address still works until you delete it from your media.', 'wp-easycart' );
				return $name;
			}
			$name = wp_easycart_product_writer::store_download( $url );
			if ( is_wp_error( $name ) ) {
				/* translators: %s: why. */
				$notes['download'] = sprintf( __( 'The download file did not come across ( %s ): add it to the product again.', 'wp-easycart' ), $name->get_error_message() );
				return '';
			}
			return (string) $name;
		}

		// ---- Swapping the buttons ( D10 ) ----.

		/**
		 * The WP EasyCart shortcode for a button ( a product box shows the product's card ).
		 *
		 * @param array $button     buttons_in() item.
		 * @param int   $product_id EasyCart product.
		 * @return string
		 */
		private static function replacement( $button, $product_id ) {
			$shortcode = ( 'box' === $button['kind'] ) ? '[ec_product productid="' . (int) $product_id . '"]' : '[ec_addtocart productid="' . (int) $product_id . '"]';
			if ( 'block' === $button['via'] ) {
				return "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->";
			}
			return $shortcode;
		}

		/**
		 * Swap a page's buttons for WP EasyCart's ( only buttons whose products an import made or matched and still has ).
		 *
		 * @param int $post_id Page.
		 * @param int $run_id  The run the swap belongs to ( removing it puts the old buttons back ).
		 * @return int Buttons swapped ( 0 = nothing to swap ).
		 */
		public static function swap_page( $post_id, $run_id ) {
			global $wpdb;
			$post = get_post( (int) $post_id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				return 0;
			}
			$old     = (string) $post->post_content;
			$buttons = self::buttons_in( $old, true );
			$swaps   = array();
			$new     = '';
			$from    = 0;
			$targets = array();
			foreach ( $buttons as $button ) {
				$item = self::product_of( $button['atts'] );
				if ( ! is_array( $item ) || $button['at'] < $from ) {
					continue;
				}
				if ( ! isset( $targets[ $item['key'] ] ) ) {
					$target = wp_easycart_import::map_target( 'sscart', 'local', 'product', $item['key'] );
					if ( $target && ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $target ) ) ) {
						$target = 0;
					}
					$targets[ $item['key'] ] = (int) $target;
				}
				if ( ! $targets[ $item['key'] ] ) {
					continue;
				}
				$text    = self::replacement( $button, $targets[ $item['key'] ] );
				$new    .= substr( $old, $from, $button['at'] - $from ) . $text;
				$from    = $button['at'] + strlen( $button['text'] );
				$swaps[] = array( $text, $button['text'] );
			}
			if ( ! $swaps ) {
				return 0;
			}
			$new .= substr( $old, $from );
			$keep = get_post_meta( $post->ID, self::SWAP_META, true );
			if ( is_array( $keep ) && isset( $keep['old'] ) ) {
				/* Swapped before and changed since: the first version kept stays the one Undo puts back. */
				$keep['swaps'] = array_merge( (array) $keep['swaps'], $swaps );
				$keep['hash']  = md5( $new );
				$keep['run']   = (int) $run_id;
			} else {
				$keep = array(
					'run'   => (int) $run_id,
					'old'   => $old,
					'hash'  => md5( $new ),
					'swaps' => $swaps,
				);
			}
			self::write_content( $post->ID, $new );
			update_post_meta( $post->ID, self::SWAP_META, wp_slash( $keep ) );
			delete_transient( self::SCAN_KEPT ); /* what a page shows changed: the kept scan is out of date */
			wp_easycart_import::map_set(
				'sscart',
				'local',
				'page',
				'post-' . (int) $post->ID,
				array(
					'target_id' => (int) $post->ID,
					'run_id'    => (int) $run_id,
					'created'   => true,
					'status'    => 'updated',
					'label'     => wp_specialchars_decode( (string) $post->post_title, ENT_QUOTES ),
					/* translators: %d: number of buttons. */
					'message'   => sprintf( _n( '%d button swapped for WP EasyCart’s. Removing the import puts it back.', '%d buttons swapped for WP EasyCart’s. Removing the import puts them back.', count( $swaps ), 'wp-easycart' ), count( $swaps ) ),
				)
			);
			return count( $swaps );
		}

		/**
		 * Write a page's content as it is ( no content filters, so nothing the page holds is changed on the way ), with a
		 * revision before and after, as WordPress keeps them.
		 *
		 * @param int    $post_id Page.
		 * @param string $content New content.
		 */
		private static function write_content( $post_id, $content ) {
			global $wpdb;
			$post_id  = (int) $post_id;
			$versions = function_exists( 'wp_revisions_enabled' ) && wp_revisions_enabled( get_post( $post_id ) );
			if ( $versions && function_exists( 'wp_get_post_revisions' ) && ! wp_get_post_revisions( $post_id, array( 'posts_per_page' => 1 ) ) ) {
				wp_save_post_revision( $post_id ); /* the page as it was, when it had no revision yet */
			}
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_content'      => $content,
					'post_modified'     => current_time( 'mysql' ),
					'post_modified_gmt' => current_time( 'mysql', true ),
				),
				array( 'ID' => $post_id )
			);
			clean_post_cache( $post_id );
			if ( $versions ) {
				wp_save_post_revision( $post_id );
			}
		}

		/**
		 * Put a page's old buttons back: the page as it was while nothing changed since the swap, else each WP EasyCart
		 * shortcode the swap wrote back to its old button, in order.
		 *
		 * @param int $post_id Page.
		 * @return bool Something was put back.
		 */
		public static function restore_page( $post_id ) {
			$post_id = (int) $post_id;
			$keep    = get_post_meta( $post_id, self::SWAP_META, true );
			$post    = get_post( $post_id );
			if ( ! is_array( $keep ) || ! $post ) {
				return false;
			}
			$now = (string) $post->post_content;
			if ( isset( $keep['hash'], $keep['old'] ) && md5( $now ) === $keep['hash'] ) {
				$back = (string) $keep['old'];
			} else {
				$back = $now;
				$from = 0;
				foreach ( (array) $keep['swaps'] as $swap ) {
					$at = strpos( $back, (string) $swap[0], $from );
					if ( false === $at ) {
						continue;
					}
					$back = substr( $back, 0, $at ) . (string) $swap[1] . substr( $back, $at + strlen( (string) $swap[0] ) );
					$from = $at + strlen( (string) $swap[1] );
				}
			}
			if ( $back !== $now ) {
				self::write_content( $post_id, $back );
			}
			delete_post_meta( $post_id, self::SWAP_META );
			delete_transient( self::SCAN_KEPT ); /* the page shows the old buttons again: read it again */
			return true;
		}

		/**
		 * Action wp_easycart_import_delete_target: removing an import puts the old buttons back on the pages it swapped.
		 *
		 * @param string $entity    Entity.
		 * @param int    $target_id Post id.
		 */
		public static function undo_target( $entity, $target_id ) {
			if ( 'page' === $entity ) {
				$keep = get_post_meta( (int) $target_id, self::SWAP_META, true );
				if ( is_array( $keep ) ) {
					self::restore_page( (int) $target_id );
				}
			}
		}

		/**
		 * Swap the buttons, a page at a time.
		 *
		 * @param mixed $cursor   The last page done.
		 * @param array $job      Job.
		 * @param float $deadline Stop time.
		 * @return array
		 */
		private function run_buttons( $cursor, &$job, $deadline ) {
			$kept  = self::found_for( $job );
			$pages = $kept ? array_map( 'intval', array_keys( (array) $kept['scan']['pages'] ) ) : array();
			sort( $pages );
			$after = (int) $cursor;
			$count = 0;
			foreach ( $pages as $post_id ) {
				if ( $post_id <= $after ) {
					continue;
				}
				if ( $count > 0 && ! $this->time_left( $deadline ) ) {
					return array(
						'cursor' => $after,
						'done'   => false,
						'count'  => $count,
					);
				}
				$swapped = self::swap_page( $post_id, (int) $job['id'] );
				if ( $swapped ) {
					if ( ! isset( $job['counts']['page'] ) ) {
						$job['counts']['page'] = array(
							'imported' => 0,
							'updated'  => 0,
							'skipped'  => 0,
							'failed'   => 0,
							'notes'    => 0,
						);
					}
					++$job['counts']['page']['updated'];
					++$job['counts']['page']['notes'];
				}
				$after = $post_id;
				++$count;
			}
			return array(
				'cursor' => $after,
				'done'   => true,
				'count'  => $count,
			);
		}

		// ---- After a run ----.

		/**
		 * The last finished full run of this source ( 0 = none ).
		 *
		 * @return int
		 */
		private static function last_run() {
			foreach ( wp_easycart_import::runs() as $run ) {
				if ( 'sscart' === $run['source'] && empty( $run['trial'] ) && 'done' === $run['status'] ) {
					return (int) $run['id'];
				}
			}
			return 0;
		}

		/**
		 * The pages that still show Simple Shopping Cart buttons for imported products, and the pages swapped.
		 *
		 * @return array waiting ( post id => title ), swapped ( post id => title ), builders.
		 */
		private function page_state() {
			global $wpdb;
			$out  = array(
				'waiting'  => array(),
				'swapped'  => array(),
				'builders' => array(),
			);
			$scan = $this->scan_kept( false );
			foreach ( (array) $scan['pages'] as $post_id => $title ) {
				foreach ( self::buttons_in( (string) get_post_field( 'post_content', (int) $post_id ), true ) as $button ) {
					$item = self::product_of( $button['atts'] );
					if ( is_array( $item ) && wp_easycart_import::map_target( 'sscart', 'local', 'product', $item['key'] ) ) {
						$out['waiting'][ (int) $post_id ] = (string) $title;
						break;
					}
				}
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s ORDER BY p.ID ASC LIMIT 200", self::SWAP_META ) ) as $row ) {
				$out['swapped'][ (int) $row->ID ] = wp_specialchars_decode( (string) $row->post_title, ENT_QUOTES );
			}
			$out['builders'] = (array) $scan['builders'];
			return $out;
		}

		/**
		 * A list of pages as the report shows them.
		 *
		 * @param array $pages post id => title.
		 * @return array
		 */
		private static function page_links( $pages ) {
			$out = array();
			foreach ( array_slice( $pages, 0, 20, true ) as $post_id => $title ) {
				$out[] = array(
					'title' => '' !== (string) $title ? (string) $title : '#' . (int) $post_id,
					'view'  => (int) $post_id ? (string) get_permalink( (int) $post_id ) : '',
					'edit'  => (int) $post_id ? (string) get_edit_post_link( (int) $post_id, 'raw' ) : '',
				);
			}
			return $out;
		}

		/**
		 * A run's next steps: the pages that still show the old buttons ( Swap them ), the pages swapped ( Put them back ),
		 * buttons a page builder or a widget shows, and switching Simple Shopping Cart off.
		 *
		 * @param array|null $job The run.
		 * @return array
		 */
		public function next_steps( $job ) {
			if ( ! self::last_run() ) {
				return array();
			}
			$state = $this->page_state();
			$steps = array();
			if ( $state['waiting'] ) {
				$count   = count( $state['waiting'] );
				$steps[] = array(
					'key'     => 'swap',
					'state'   => 'todo',
					/* translators: %s: number of pages. */
					'title'   => sprintf( _n( '%s page still shows Simple Shopping Cart’s buttons', '%s pages still show Simple Shopping Cart’s buttons', $count, 'wp-easycart' ), number_format_i18n( $count ) ),
					'text'    => __( 'Swap them for WP EasyCart’s Add to Cart. Each page keeps its old version in its revisions, and Put the old buttons back undoes it.', 'wp-easycart' ),
					'actions' => array(
						array(
							'label'   => __( 'Swap the buttons', 'wp-easycart' ),
							'do'      => 'swap',
							'primary' => true,
							'confirm' => __( 'Swap the old Add to Cart buttons on these pages for WP EasyCart’s?', 'wp-easycart' ),
						),
					),
					'pages'   => self::page_links( $state['waiting'] ),
				);
			}
			if ( $state['swapped'] ) {
				$count   = count( $state['swapped'] );
				$steps[] = array(
					'key'     => 'swapped',
					'state'   => 'ok',
					/* translators: %s: number of pages. */
					'title'   => sprintf( _n( '%s page shows WP EasyCart’s buttons', '%s pages show WP EasyCart’s buttons', $count, 'wp-easycart' ), number_format_i18n( $count ) ),
					'text'    => __( 'Open them to check. Put the old buttons back if anything looks wrong.', 'wp-easycart' ),
					'actions' => array(
						array(
							'label'   => __( 'Put the old buttons back', 'wp-easycart' ),
							'do'      => 'unswap',
							'confirm' => __( 'Put Simple Shopping Cart’s old buttons back on these pages?', 'wp-easycart' ),
						),
					),
					'pages'   => self::page_links( $state['swapped'] ),
				);
			}
			if ( $state['builders'] ) {
				$pages = array();
				foreach ( $state['builders'] as $where => $title ) {
					$post_id           = ( 0 === strpos( (string) $where, 'post-' ) ) ? (int) substr( (string) $where, 5 ) : 0;
					$pages[ $post_id ] = (string) $title;
				}
				$steps[] = array(
					'key'   => 'builders',
					'state' => 'info',
					'title' => __( 'Buttons in a page builder or a widget', 'wp-easycart' ),
					'text'  => __( 'Change these by hand: put in WP EasyCart’s Add to Cart widget or the [ec_addtocart productid="…"] shortcode.', 'wp-easycart' ),
					'pages' => self::page_links( $pages ),
				);
			}
			if ( self::plugin_active() ) {
				$steps[] = array(
					'key'     => 'plugin',
					'state'   => $state['waiting'] ? 'info' : 'todo',
					'title'   => __( 'Switch Simple Shopping Cart off', 'wp-easycart' ),
					'text'    => __( 'Once your pages show WP EasyCart’s buttons, switch Simple Shopping Cart off on the Plugins screen. Its orders stay in your database.', 'wp-easycart' ),
					'actions' => array(
						array(
							'label' => __( 'Open the Plugins screen', 'wp-easycart' ),
							'url'   => admin_url( 'plugins.php' ),
						),
					),
				);
			}
			return $steps;
		}

		/**
		 * Do a next step.
		 *
		 * @param string $action swap | unswap.
		 * @return array|WP_Error message.
		 */
		public function next_action( $action ) {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_pages' ) ) {
				return new WP_Error( 'wp_easycart_sscart_swap', __( 'Changing your pages needs permission to edit pages.', 'wp-easycart' ) );
			}
			if ( 'swap' === $action ) {
				$run = self::last_run();
				if ( ! $run ) {
					return new WP_Error( 'wp_easycart_sscart_swap', __( 'Import your products first.', 'wp-easycart' ) );
				}
				$state    = $this->page_state();
				$pages    = 0;
				$buttons  = 0;
				$deadline = microtime( true ) + 20;
				foreach ( array_keys( $state['waiting'] ) as $post_id ) {
					if ( microtime( true ) > $deadline ) {
						break;
					}
					$swapped = self::swap_page( (int) $post_id, $run );
					if ( $swapped ) {
						++$pages;
						$buttons += $swapped;
					}
				}
				/* translators: 1: number of buttons, 2: number of pages. */
				return array( 'message' => sprintf( _n( 'Swapped %1$s button on %2$s.', 'Swapped %1$s buttons on %2$s.', $buttons, 'wp-easycart' ), number_format_i18n( $buttons ), sprintf( _n( '%s page', '%s pages', max( 1, $pages ), 'wp-easycart' ), number_format_i18n( max( 1, $pages ) ) ) ) );
			}
			if ( 'unswap' === $action ) {
				global $wpdb;
				$state = $this->page_state();
				$pages = 0;
				foreach ( array_keys( $state['swapped'] ) as $post_id ) {
					if ( self::restore_page( (int) $post_id ) ) {
						++$pages;
						$wpdb->query( $wpdb->prepare( "DELETE FROM ec_import_map WHERE source = 'sscart' AND source_site = 'local' AND entity = 'page' AND source_id = %s", 'post-' . (int) $post_id ) );
					}
				}
				/* translators: %s: number of pages. */
				return array( 'message' => sprintf( _n( 'The old buttons are back on %s page.', 'The old buttons are back on %s pages.', $pages, 'wp-easycart' ), number_format_i18n( $pages ) ) );
			}
			return new WP_Error( 'wp_easycart_sscart_step', __( 'That step is not available.', 'wp-easycart' ) );
		}
	}

	wp_easycart_import_sscart::init();

endif;
