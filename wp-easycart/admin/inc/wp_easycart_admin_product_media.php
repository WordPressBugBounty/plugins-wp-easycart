<?php
/**
 * The product editor's Media section ( 6.0.9, the product media plan, D1–D14 as
 * recommended, bulk select in the first PR ).
 *
 * One gallery for every plan, drawn by WP EasyCart ( D1 ): photos and videos in one list, the first the main photo ( a larger tile and
 * Make main, D3 ). The Add tile opens the Media Library ( its Upload files tab too ); files are also dropped on the section or uploaded
 * with progress, or added from a link that
 * says what it is ( an image copied into the Media Library; any YouTube or Vimeo link turned into its embed with its picture fetched;
 * an MP4 ). Each tile has Details ( alt text with Write with AI, the focus point, Replace, Edit image, the photo check ), Make main and
 * Remove with Undo; tiles move by dragging or Alt + arrow keys and several can be selected. Changes wait for the editor's Save ( D2 ).
 *
 * Storage is as it was: ec_product.product_images tokens ( attachment ids, image:URL, video:URL:::POSTER, youtube:EMBED:::POSTER,
 * vimeo:EMBED:::POSTER, image1 to image5 ) on Pro; image1 and image2 on Free ( D11 ), which keeps photos only.
 *
 * Photos per option ( the plan's PR 2, D9 / D10, Pro ): one gallery for the choices of the option the photos follow ( today's rule,
 * per_option(): the first variation set, or the first dropdown, swatch or radio modifier while use_advanced_optionset; a product
 * that shows both kinds may switch between them ). Each photo shows for one or more choices ( Default = before a choice is picked,
 * and for a choice with none of its own ); tabs show each choice's photos in its own order. Saved to the same ec_optionitemimage
 * rows as before ( one per choice ), a set that did not change left as it was, sets of other options' choices never touched.
 *
 * @package WP EasyCart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_product_media' ) ) :

	/**
	 * The Media section.
	 */
	class wp_easycart_admin_product_media {

		const NONCE = 'wp-easycart-ecv2-product-media';

		/** Video files the gallery takes ( an upload or a link ). */
		const VIDEO_EXT = array( 'mp4', 'webm', 'mov', 'm4v' );

		/** Hooks, once. */
		public static function init() {
			static $done = false;
			if ( $done ) {
				return;
			}
			$done = true;
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
			add_action( 'wp_ajax_ecv2_product_media', array( __CLASS__, 'ajax' ) );
			add_action( 'wp_ajax_ec_admin_ajax_save_product_details_media', array( __CLASS__, 'ajax_save' ) );
			add_action( 'wp_easycart_admin_ecv2_render_modals', array( __CLASS__, 'print_list_dialog' ) );
		}

		/**
		 * The products list's Photos window opens a product's gallery ( PR 3 ): for whoever edits products.
		 *
		 * @return bool
		 */
		public static function list_dialog() {
			return self::can_use();
		}

		/**
		 * The product the builder's gallery belongs to before it is made: nothing in its picture columns, no options ( PR 3 ).
		 *
		 * @param string $title The name typed so far.
		 * @return object
		 */
		public static function new_product( $title = '' ) {
			return (object) array(
				'product_id'            => 0,
				'post_id'               => 0,
				'title'                 => (string) $title,
				'model_number'          => '',
				'image1'                => '',
				'image2'                => '',
				'image3'                => '',
				'image4'                => '',
				'image5'                => '',
				'product_images'        => '',
				'use_optionitem_images' => 0,
				'use_advanced_optionset' => 0,
				'use_both_option_types' => 0,
				'option_id_1'           => 0,
				'square_id'             => '',
			);
		}

		/** Whoever edits products. */
		public static function can_use() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_products' ) || current_user_can( 'wpec_manager' );
		}

		/**
		 * Whether this section draws the product's media: every product since photos per option came to the gallery ( PR 2 ). On Free
		 * a product with Pro media shows its photos and says saving keeps the first ones, as the Free panel did.
		 *
		 * @param object $product Product row.
		 * @return bool
		 */
		public static function draws( $product ) {
			if ( ! is_object( $product ) ) {
				return false;
			}
			$draw = true;
			/**
			 * Whether the product editor's Media section is WP EasyCart's gallery ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param bool   $draw    The gallery draws it.
			 * @param object $product Product row.
			 */
			return (bool) apply_filters( 'wp_easycart_admin_product_media_draws', $draw, $product );
		}

		/**
		 * The store's plan for the gallery: Pro ( any number, video ) or Free ( a few photos ).
		 *
		 * @return array pro, state ( enabled | upsell | update | license … ), limit ( 0 = none ), words ( the button ), plan ( chip ).
		 */
		public static function plan() {
			static $plan = null;
			if ( null !== $plan ) {
				return $plan;
			}
			$gate  = class_exists( 'wp_easycart_admin_pro_gate' ) ? wp_easycart_admin_pro_gate::evaluate() : array( 'state' => 'upsell' );
			$pro   = 'enabled' === $gate['state'];
			$trial = class_exists( 'wp_easycart_admin_edition' ) && method_exists( 'wp_easycart_admin_edition', 'offers_trial' ) && wp_easycart_admin_edition::offers_trial();
			$plan  = array(
				'pro'   => $pro,
				'state' => (string) $gate['state'],
				'limit' => $pro ? 0 : max( 1, min( 5, (int) apply_filters( 'wp_easycart_admin_free_image_slot_limit', 2 ) ) ),
				'words' => 'update' === $gate['state'] ? __( 'Update WP EasyCart PRO', 'wp-easycart' ) : ( $trial ? __( 'Try Pro free', 'wp-easycart' ) : __( 'See plans', 'wp-easycart' ) ),
				'plan'  => class_exists( 'wp_easycart_admin_edition' ) ? wp_easycart_admin_edition::badge( 'pro' ) : 'Pro',
				'url'   => admin_url( 'plugins.php' ),
			);
			return $plan;
		}

		/* ------------------------------------------------------------------ Reading */

		/**
		 * The product's media in order, as the gallery shows it.
		 *
		 * @param object $product Product row.
		 * @return array[] item()s.
		 */
		public static function items( $product ) {
			$out = array();
			foreach ( self::tokens( $product ) as $token ) {
				$item = self::item( $token, $product );
				if ( $item ) {
					$out[] = $item;
				}
			}
			return $out;
		}

		/**
		 * The gallery's tokens: product_images, else the picture columns that hold something ( image1 to image5 ).
		 *
		 * @param object $product Product row.
		 * @return string[]
		 */
		public static function tokens( $product ) {
			$tokens = class_exists( 'wp_easycart_product_image' ) ? wp_easycart_product_image::tokens( $product ) : array();
			if ( $tokens ) {
				return $tokens;
			}
			$slots = array();
			for ( $i = 1; $i <= 5; $i++ ) {
				if ( isset( $product->{ 'image' . $i } ) && '' !== trim( (string) $product->{ 'image' . $i } ) ) {
					$slots[] = 'image' . $i;
				}
			}
			return $slots;
		}

		/* ------------------------------------------------------------------ Photos per option ( PR 2 ) */

		/**
		 * Photos per option: the options the photos can follow, the one they follow and the sets saved for its choices. The rule is
		 * today's ( wp_easycart_product_image::shown_choices(), D10 ): the first variation set, or, while use_advanced_optionset, the
		 * first modifier that is a dropdown, swatches or radio buttons. Only an option the product page shows is offered; a product
		 * that shows both kinds ( use_both_option_types ) may follow either ( switch ).
		 *
		 * @param object $product Product row.
		 * @return array on ( bool ), follow ( basic | modifier ), switch ( bool ), options ( kind => id, name, type, choices [ id, name,
		 *               swatch ] ), sets ( choice id as a string => item()s; '0' the Default set ).
		 */
		public static function per_option( $product ) {
			global $wpdb;
			$product_id = (int) $product->product_id;
			$both       = ! empty( $product->use_both_option_types );
			$advanced   = ! empty( $product->use_advanced_optionset );
			$options    = array();
			if ( ( ! $advanced || $both ) && ! empty( $product->option_id_1 ) ) {
				$basic = self::follow_option( (int) $product->option_id_1 );
				if ( $basic ) {
					$options['basic'] = $basic;
				}
			}
			if ( $advanced || $both ) {
				$modifier_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ec_option.option_id FROM ec_option_to_product INNER JOIN ec_option ON ec_option.option_id = ec_option_to_product.option_id WHERE ec_option_to_product.product_id = %d AND ec_option.option_type IN ( 'combo', 'swatch', 'radio' ) ORDER BY ec_option_to_product.option_order ASC, ec_option_to_product.option_to_product_id ASC LIMIT 1", $product_id ) );
				$modifier    = $modifier_id ? self::follow_option( $modifier_id ) : null;
				if ( $modifier ) {
					$options['modifier'] = $modifier;
				}
			}
			$follow = $advanced ? 'modifier' : 'basic';
			$keys   = self::set_keys( $options, $follow );
			$sets   = array();
			/* the sets of every option offered, so switching which one the photos follow shows its saved sets too */
			$offered = array( 0 );
			foreach ( $options as $option ) {
				foreach ( $option['choices'] as $choice ) {
					$offered[] = (int) $choice['id'];
				}
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemimage WHERE product_id = %d ORDER BY optionitemimage_id ASC', $product_id ) ) as $row ) {
				$key = (string) (int) $row->optionitem_id;
				if ( ! in_array( (int) $key, $offered, true ) || isset( $sets[ $key ] ) ) {
					continue; /* another option's choice ( the product's options changed since ), or a second row for one choice */
				}
				$list = array();
				foreach ( self::tokens( $row ) as $token ) {
					$item = self::item( $token, $row, $key );
					if ( $item ) {
						$list[] = $item;
					}
				}
				$sets[ $key ] = $list;
			}
			return array(
				'on'      => ! empty( $product->use_optionitem_images ),
				'follow'  => $follow,
				'switch'  => $both && $options && ( 2 === count( $options ) || ! isset( $options[ $follow ] ) ),
				'options' => $options,
				'sets'    => $sets,
				'keys'    => $keys,
			);
		}

		/**
		 * An option the photos may follow, with its choices in the order shoppers see them.
		 *
		 * @param int $option_id Option.
		 * @return array|null id, name, type, choices ( id, name, swatch: a picture or colour for swatches ).
		 */
		private static function follow_option( $option_id ) {
			global $wpdb;
			$option = $wpdb->get_row( $wpdb->prepare( 'SELECT option_id, option_name, option_label, option_type FROM ec_option WHERE option_id = %d', (int) $option_id ) );
			if ( ! $option ) {
				return null;
			}
			$swatches = in_array( (string) $option->option_type, array( 'swatch', 'basic-swatch' ), true ) && class_exists( 'ec_optionitem' ) && method_exists( 'ec_optionitem', 'swatch_src' );
			$choices  = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_name, optionitem_icon FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', (int) $option_id ) ) as $row ) {
				$icon      = trim( (string) $row->optionitem_icon );
				$choices[] = array(
					'id'     => (int) $row->optionitem_id,
					'name'   => wp_strip_all_tags( wp_unslash( (string) $row->optionitem_name ) ),
					'swatch' => ( $swatches && '' !== $icon ) ? (string) ec_optionitem::swatch_src( $icon, 40 ) : '',
				);
			}
			$name = trim( wp_strip_all_tags( wp_unslash( (string) $option->option_name ) ) );
			return array(
				'id'      => (int) $option->option_id,
				'name'    => '' !== $name ? $name : trim( wp_strip_all_tags( wp_unslash( (string) $option->option_label ) ) ),
				'type'    => (string) $option->option_type,
				'choices' => $choices,
			);
		}

		/**
		 * The sets the product page shows for an option: Default ( 0 ) and its choices.
		 *
		 * @param array  $options per_option()'s options.
		 * @param string $follow  basic | modifier.
		 * @return int[]
		 */
		private static function set_keys( $options, $follow ) {
			$keys = array( 0 );
			if ( isset( $options[ $follow ] ) ) {
				foreach ( $options[ $follow ]['choices'] as $choice ) {
					$keys[] = (int) $choice['id'];
				}
			}
			return $keys;
		}

		/**
		 * Writes the posted sets to ec_optionitemimage: a set as it was is left alone ( its row byte for byte ); an emptied set's rows
		 * go; a changed set keeps its first row ( and its image1 to image5, which its entries may name ) and loses any second row for
		 * the same choice. Sets of choices the photos don't follow are never written.
		 *
		 * @param int   $product_id Product.
		 * @param int[] $keys       The choices the photos follow, and 0.
		 * @param array $posted     Choice id => entries in order.
		 * @return bool Whether anything changed.
		 */
		private static function save_sets( $product_id, $keys, $posted ) {
			global $wpdb;
			$changed = false;
			foreach ( $posted as $key => $tokens ) {
				$key = (int) $key;
				if ( $key < 0 || ! in_array( $key, $keys, true ) ) {
					continue;
				}
				$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id = %d ORDER BY optionitemimage_id ASC', $product_id, $key ) );
				$row   = $rows ? $rows[0] : null;
				$known = $row ? self::tokens( $row ) : array();
				$clean = array();
				foreach ( (array) $tokens as $token ) {
					$token = self::clean_token( $token, $known );
					if ( '' !== $token && ! in_array( $token, $clean, true ) ) {
						$clean[] = $token;
					}
				}
				if ( $clean === $known && count( $rows ) <= 1 ) {
					continue;
				}
				// A changed set names its own image1 to image5 by their addresses: the product page draws a set's first photo from
				// image1 to image5 of the product's first set row ( ec_product::get_first_image_url() ), not of this one.
				$named = array();
				foreach ( $clean as $token ) {
					if ( $row && preg_match( '/^image[1-5]$/', $token ) ) {
						$item = self::item( $token, $row, (string) $key );
						$url  = $item && ! empty( $item['full'] ) ? (string) $item['full'] : '';
						if ( 0 === strpos( $url, '//' ) ) {
							$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
						}
						if ( ! preg_match( '#^https?://#i', $url ) ) {
							continue;
						}
						$token = 'image:' . esc_url_raw( $url );
					}
					if ( ! in_array( $token, $named, true ) ) {
						$named[] = $token;
					}
				}
				$clean   = $named;
				$changed = true;
				if ( ! $clean ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id = %d', $product_id, $key ) );
				} elseif ( $row ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitemimage SET product_images = %s WHERE optionitemimage_id = %d', implode( ',', $clean ), (int) $row->optionitemimage_id ) );
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d AND optionitem_id = %d AND optionitemimage_id <> %d', $product_id, $key, (int) $row->optionitemimage_id ) );
				} else {
					$wpdb->insert(
						'ec_optionitemimage',
						array(
							'optionitem_id'  => $key,
							'product_id'     => $product_id,
							'product_images' => implode( ',', $clean ),
							'image1'         => '',
							'image2'         => '',
							'image3'         => '',
							'image4'         => '',
							'image5'         => '',
						)
					);
				}
				wp_cache_delete( 'wpeasycart-optionitem-image1-' . $product_id . '-' . $key, 'wpeasycart-optionitems' );
			}
			if ( $changed ) {
				wp_cache_delete( 'wpeascyart-optionitem-images-' . $product_id, 'wpeasycart-optionitems' ); /* ec_options::get_optionitem_images()'s key, spelt as it is */
			}
			return $changed;
		}

		/**
		 * One entry as the gallery reads it.
		 *
		 * @param string $token   The stored entry.
		 * @param object $product Product row, or an ec_optionitemimage row ( for image1 to image5 ).
		 * @param string $origin  Whose image1 to image5 the entry names: 'main' ( the product ) or a set's choice id ( '0' Default ).
		 * @return array|null token, kind ( photo | video | youtube | vimeo ), id, src, thumb, full, link, poster, alt, name, w, h, edit,
		 *                    missing, origin.
		 */
		public static function item( $token, $product, $origin = 'main' ) {
			$token = trim( (string) $token );
			if ( '' === $token ) {
				return null;
			}
			$item = array(
				'origin'  => (string) $origin,
				'token'   => $token,
				'kind'    => 'photo',
				'id'      => 0,
				'src'     => '',
				'thumb'   => '',
				'full'    => '',
				'link'    => '',
				'poster'  => '',
				'alt'     => '',
				'name'    => '',
				'w'       => 0,
				'h'       => 0,
				'edit'    => '',
				'missing' => false,
			);
			$url  = '';
			if ( preg_match( '/^image([1-5])$/', $token, $m ) ) {
				$url = class_exists( 'wp_easycart_product_image' ) ? wp_easycart_product_image::slot_url( isset( $product->{ 'image' . $m[1] } ) ? $product->{ 'image' . $m[1] } : '', (int) $m[1] ) : '';
			} elseif ( 0 === strpos( $token, 'image:' ) ) {
				$url = trim( substr( $token, 6 ) );
			} elseif ( preg_match( '/^(video|youtube|vimeo):(.*)$/s', $token, $m ) ) {
				$parts          = explode( ':::', $m[2] );
				$item['kind']   = $m[1];
				$item['link']   = trim( $parts[0] );
				$item['poster'] = isset( $parts[1] ) ? trim( $parts[1] ) : '';
				$url            = $item['poster'];
			} elseif ( ctype_digit( $token ) ) {
				$item['id'] = (int) $token;
			} else {
				$url = $token;
			}
			if ( ! $item['id'] && '' !== $url && class_exists( 'wp_easycart_product_photos' ) ) {
				$item['id'] = (int) wp_easycart_product_photos::attachment_id( $url );
			}
			if ( $item['id'] ) {
				$post = get_post( $item['id'] );
				if ( ! $post || 'attachment' !== $post->post_type ) {
					if ( ctype_digit( $token ) ) {
						$item['missing'] = true;
						$item['name']    = __( 'Removed from the Media Library', 'wp-easycart' );
						return $item;
					}
					$item['id'] = 0;
				}
			}
			if ( $item['id'] ) {
				$large = wp_get_attachment_image_src( $item['id'], 'large' );
				$thumb = wp_get_attachment_image_src( $item['id'], 'medium' );
				$meta  = wp_get_attachment_metadata( $item['id'] );
				$mime  = (string) get_post_mime_type( $item['id'] );
				if ( 'photo' === $item['kind'] && 0 === strpos( $mime, 'video/' ) ) {
					$item['kind'] = 'video';
					$item['link'] = (string) wp_get_attachment_url( $item['id'] );
				}
				$item['src']   = $large ? (string) $large[0] : (string) wp_get_attachment_url( $item['id'] );
				$item['thumb'] = $thumb ? (string) $thumb[0] : $item['src'];
				$item['full']  = (string) wp_get_attachment_url( $item['id'] );
				$item['alt']   = (string) get_post_meta( $item['id'], '_wp_attachment_image_alt', true );
				$item['name']  = (string) wp_basename( (string) get_attached_file( $item['id'] ) );
				$item['w']     = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0;
				$item['h']     = is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0;
				/* the Edit Media screen with WordPress's image editor already open ( crop, rotate, scale ) */
				$edit         = (string) get_edit_post_link( $item['id'], 'raw' );
				$item['edit'] = '' !== $edit && 0 === strpos( $mime, 'image/' ) ? add_query_arg( 'image-editor', '1', $edit ) : $edit;
			} else {
				$item['src']   = $url;
				$item['thumb'] = $url;
				$item['full']  = $url;
				$item['name']  = '' !== $url ? (string) wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) : '';
			}
			if ( 'photo' !== $item['kind'] && '' === $item['name'] ) {
				$item['name'] = 'youtube' === $item['kind'] ? 'YouTube' : ( 'vimeo' === $item['kind'] ? 'Vimeo' : __( 'Video', 'wp-easycart' ) );
			}
			return $item;
		}

		/* ------------------------------------------------------------------ Links */

		/**
		 * What a pasted link is: a YouTube or Vimeo video ( any of their link forms ), a video file, or something else ( an image, if
		 * anything ).
		 *
		 * @param string $url The link.
		 * @return array kind ( youtube | vimeo | video | image | '' ), id, embed.
		 */
		public static function classify( $url ) {
			$url  = trim( (string) $url );
			$out  = array(
				'kind'  => '',
				'id'    => '',
				'embed' => '',
			);
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( '' === $host || ! preg_match( '#^https?://#i', $url ) ) {
				return $out;
			}
			$host = preg_replace( '/^(www|m|music)\./', '', $host );
			if ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com', 'youtu.be' ), true ) ) {
				$id = '';
				if ( 'youtu.be' === $host ) {
					$id = trim( $path, '/' );
				} elseif ( preg_match( '#^/(embed|shorts|live|v)/([^/?]+)#', $path, $m ) ) {
					$id = $m[2];
				} else {
					parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
					$id = isset( $query['v'] ) ? (string) $query['v'] : '';
				}
				if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
					return array(
						'kind'  => 'youtube',
						'id'    => $id,
						'embed' => 'https://www.youtube.com/embed/' . $id,
					);
				}
				return $out;
			}
			if ( in_array( $host, array( 'vimeo.com', 'player.vimeo.com' ), true ) ) {
				if ( preg_match( '#/(\d{4,})(?:/([0-9a-f]{6,}))?#i', $path, $m ) ) {
					parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
					$hash = ! empty( $m[2] ) ? $m[2] : ( isset( $query['h'] ) && preg_match( '/^[0-9a-f]{6,}$/i', (string) $query['h'] ) ? (string) $query['h'] : '' );
					return array(
						'kind'  => 'vimeo',
						'id'    => $m[1],
						'embed' => 'https://player.vimeo.com/video/' . $m[1] . ( '' !== $hash ? '?h=' . $hash : '' ),
					);
				}
				return $out;
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( in_array( $ext, self::VIDEO_EXT, true ) ) {
				$out['kind'] = 'video';
				return $out;
			}
			$out['kind'] = 'image';
			return $out;
		}

		/**
		 * A video's picture, copied into the Media Library once ( a YouTube video's largest thumbnail, a Vimeo video's oEmbed thumbnail ).
		 *
		 * @param array  $link       classify()'s answer.
		 * @param int    $product_id Product.
		 * @param string $title      The picture's title.
		 * @return int Attachment, 0 when none could be fetched.
		 */
		public static function poster( $link, $product_id, $title ) {
			$urls = array();
			if ( 'youtube' === $link['kind'] ) {
				$urls = array( 'https://i.ytimg.com/vi/' . $link['id'] . '/maxresdefault.jpg', 'https://i.ytimg.com/vi/' . $link['id'] . '/hqdefault.jpg' );
			} elseif ( 'vimeo' === $link['kind'] ) {
				$answer = wp_remote_get( 'https://vimeo.com/api/oembed.json?width=1280&url=' . rawurlencode( 'https://vimeo.com/' . $link['id'] ), array( 'timeout' => 10 ) );
				$json   = is_wp_error( $answer ) ? null : json_decode( (string) wp_remote_retrieve_body( $answer ), true );
				if ( is_array( $json ) && ! empty( $json['thumbnail_url'] ) ) {
					$urls[] = (string) $json['thumbnail_url'];
				}
			}
			/**
			 * The addresses a video's picture is fetched from, in order ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param string[] $urls Addresses.
			 * @param array    $link kind, id, embed.
			 */
			$urls = (array) apply_filters( 'wp_easycart_product_media_poster_urls', $urls, $link );
			foreach ( $urls as $url ) {
				$id = class_exists( 'wp_easycart_product_writer' ) ? wp_easycart_product_writer::attachment( (string) $url, $product_id, $title ) : 0;
				if ( ! is_wp_error( $id ) && (int) $id > 0 ) {
					return (int) $id;
				}
			}
			return 0;
		}

		/* ------------------------------------------------------------------ Saving */

		/**
		 * One posted entry cleaned: kept as it is when the product already had it, else only the forms the gallery makes.
		 *
		 * @param string   $token Posted entry.
		 * @param string[] $known The product's entries before the save.
		 * @return string '' when refused.
		 */
		public static function clean_token( $token, $known ) {
			$token = trim( (string) $token );
			if ( '' === $token || false !== strpos( $token, ',' ) ) {
				return '';
			}
			if ( in_array( $token, $known, true ) ) {
				return $token;
			}
			if ( ctype_digit( $token ) ) {
				return ( (int) $token > 0 && 'attachment' === get_post_type( (int) $token ) ) ? (string) (int) $token : '';
			}
			if ( preg_match( '/^image[1-5]$/', $token ) ) {
				return $token;
			}
			if ( 0 === strpos( $token, 'image:' ) ) {
				$url = esc_url_raw( trim( substr( $token, 6 ) ), array( 'http', 'https' ) );
				return ( '' !== $url && false === strpos( $url, ',' ) ) ? 'image:' . $url : '';
			}
			if ( preg_match( '/^(video|youtube|vimeo):(.*)$/s', $token, $m ) ) {
				$parts = explode( ':::', $m[2] );
				if ( count( $parts ) > 2 || ! preg_match( '#^https?://#i', trim( $parts[0] ) ) || ( isset( $parts[1] ) && '' !== trim( $parts[1] ) && ! preg_match( '#^https?://#i', trim( $parts[1] ) ) ) ) {
					return '';
				}
				$link   = esc_url_raw( trim( $parts[0] ), array( 'http', 'https' ) );
				$poster = isset( $parts[1] ) && '' !== trim( $parts[1] ) ? esc_url_raw( trim( $parts[1] ), array( 'http', 'https' ) ) : '';
				if ( '' === $link || false !== strpos( $link . $poster, ',' ) ) {
					return '';
				}
				/* the product page puts a YouTube or Vimeo entry in an iframe: only their own players */
				if ( 'youtube' === $m[1] && ! preg_match( '#^https://www\.youtube(-nocookie)?\.com/embed/[A-Za-z0-9_-]{11}#', $link ) ) {
					return '';
				}
				if ( 'vimeo' === $m[1] && ! preg_match( '#^https://player\.vimeo\.com/video/\d+#', $link ) ) {
					return '';
				}
				return $m[1] . ':' . $link . ':::' . $poster;
			}
			return '';
		}

		/**
		 * Saves the gallery: Pro writes the entries, Free the first photos as image1 and on ( photos only, as the Free panel saved
		 * them ). Alt text and focus points are the Media Library's, as WordPress keeps them.
		 *
		 * @param int   $product_id Product.
		 * @param array $media      tokens ( in order ), alts ( attachment => text ), focus ( attachment => "x,y" ).
		 * @return array|WP_Error The gallery's items after the save.
		 */
		public static function save( $product_id, $media ) {
			global $wpdb;
			$product_id = (int) $product_id;
			$product    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
			if ( ! $product ) {
				return new WP_Error( 'wp_easycart_product_media', __( 'That product is not there any more.', 'wp-easycart' ) );
			}
			$known  = self::tokens( $product );
			$tokens = array();
			foreach ( isset( $media['tokens'] ) ? (array) $media['tokens'] : array() as $token ) {
				$clean = self::clean_token( $token, $known );
				if ( '' !== $clean && ! in_array( $clean, $tokens, true ) ) {
					$tokens[] = $clean;
				}
			}
			$plan   = self::plan();
			$per    = isset( $media['per'] ) && is_array( $media['per'] ) ? $media['per'] : null;
			$per_on = false;
			if ( $plan['pro'] && null !== $per ) {
				/* photos per option ( PR 2 ): the switch, which option they follow, each choice's set */
				$per_on = ! empty( $per['on'] );
				$info   = self::per_option( $product );
				$fields = array();
				if ( (bool) $info['on'] !== $per_on ) {
					$fields['use_optionitem_images'] = $per_on ? 1 : 0;
				}
				$follow = isset( $per['follow'] ) ? sanitize_key( (string) $per['follow'] ) : $info['follow'];
				if ( $follow !== $info['follow'] && $info['switch'] && isset( $info['options'][ $follow ] ) ) {
					/* a product that shows both kinds: only which one leads its photos changes ( use_both_option_types shows both ) */
					$fields['use_advanced_optionset'] = 'modifier' === $follow ? 1 : 0;
					$info['follow']                   = $follow;
				}
				if ( $fields ) {
					$wpdb->update( 'ec_product', $fields, array( 'product_id' => $product_id ) );
				}
				if ( $per_on ) {
					self::save_sets( $product_id, self::set_keys( $info['options'], $info['follow'] ), isset( $per['sets'] ) && is_array( $per['sets'] ) ? $per['sets'] : array() );
				}
			}
			if ( $plan['pro'] && $per_on ) {
				/* the product's one gallery waits, as it was, until photos per option is switched off again */
				$tokens = $known;
			} elseif ( $plan['pro'] ) {
				if ( $tokens ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET product_images = %s WHERE product_id = %d', implode( ',', $tokens ), $product_id ) );
				} else {
					/* nothing left: the picture columns go too, or the product page would fall back to them */
					$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET product_images = '', image1 = '', image2 = '', image3 = '', image4 = '', image5 = '' WHERE product_id = %d", $product_id ) );
				}
				$first = $tokens && ctype_digit( $tokens[0] ) ? (int) $tokens[0] : 0;
				if ( $first && (int) $product->post_id && 'ec_store' === get_post_type( (int) $product->post_id ) && ! has_post_thumbnail( (int) $product->post_id ) ) {
					set_post_thumbnail( (int) $product->post_id, $first );
				}
			} else {
				$values = array();
				foreach ( $tokens as $token ) {
					if ( count( $values ) >= $plan['limit'] ) {
						break;
					}
					if ( preg_match( '/^image([1-5])$/', $token, $m ) ) {
						$values[] = (string) $product->{ 'image' . $m[1] };
					} elseif ( ctype_digit( $token ) && 0 === strpos( (string) get_post_mime_type( (int) $token ), 'image/' ) ) {
						$values[] = (string) wp_get_attachment_url( (int) $token );
					} elseif ( 0 === strpos( $token, 'image:' ) ) {
						$values[] = substr( $token, 6 );
					}
				}
				$values = array_pad( $values, 5, '' );
				$wpdb->query( $wpdb->prepare( "UPDATE ec_product SET image1 = %s, image2 = %s, image3 = %s, image4 = %s, image5 = %s, product_images = '', use_optionitem_images = 0 WHERE product_id = %d", $values[0], $values[1], $values[2], $values[3], $values[4], $product_id ) );
				if ( ! empty( $product->use_optionitem_images ) || (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitemimage WHERE product_id = %d', $product_id ) ) ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemimage WHERE product_id = %d', $product_id ) );
				}
			}
			foreach ( isset( $media['alts'] ) ? (array) $media['alts'] : array() as $id => $alt ) {
				$id  = (int) $id;
				$alt = sanitize_text_field( (string) $alt );
				if ( $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) && (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $alt ) {
					update_post_meta( $id, '_wp_attachment_image_alt', $alt );
				}
			}
			foreach ( isset( $media['focus'] ) ? (array) $media['focus'] : array() as $id => $point ) {
				$id = (int) $id;
				if ( $id > 0 && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) && preg_match( '/^(\d{1,3}(?:\.\d+)?),(\d{1,3}(?:\.\d+)?)$/', (string) $point, $m ) && class_exists( 'wp_easycart_product_photo_display' ) ) {
					$now = wp_easycart_product_photo_display::focus( $id );
					if ( ! $now || abs( $now['x'] - (float) $m[1] ) > 0.05 || abs( $now['y'] - (float) $m[2] ) > 0.05 ) {
						wp_easycart_product_photo_display::set_focus( $id, (float) $m[1], (float) $m[2] );
					}
				}
			}
			if ( class_exists( 'wp_easycart_product_writer' ) ) {
				wp_easycart_product_writer::flush_cache( $product_id );
				wp_easycart_product_writer::updated( $product_id );
			} elseif ( method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			/**
			 * The product editor's Media section was saved ( 6.0.9 ).
			 *
			 * @since 6.0.9
			 * @param int      $product_id Product.
			 * @param string[] $tokens     What the product shows now ( Pro ), or the photos posted ( Free ).
			 */
			do_action( 'wp_easycart_product_media_saved', $product_id, $tokens );
			$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
			return self::items( $fresh );
		}

		/* ------------------------------------------------------------------ AJAX */

		/** The editor's Save: action ec_admin_ajax_save_product_details_media, the editor's nonce. */
		public static function ajax_save() {
			if ( ! ecv2_product_media_save_guard() ) {
				wp_send_json_error( array( 'message' => __( 'Your session timed out. Reload the page and try again.', 'wp-easycart' ) ), 403 );
			}
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_media_save_guard().
			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$raw        = isset( $_POST['media'] ) ? json_decode( (string) wp_unslash( $_POST['media'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each part cleaned by save().
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( ! is_array( $raw ) ) {
				wp_send_json_error( array( 'message' => __( 'The photos could not be read. Reload the page and try again.', 'wp-easycart' ) ) );
			}
			if ( class_exists( 'wp_easycart_product_lock' ) ) {
				wp_easycart_product_lock::refuse( $product_id, array( 'images' ) );
			}
			$items = self::save( $product_id, $raw );
			if ( is_wp_error( $items ) ) {
				wp_send_json_error( array( 'message' => $items->get_error_message() ) );
			}
			wp_send_json_success( array( 'items' => $items ) );
		}

		/**
		 * The gallery's requests: do=items ( Media Library items ) | link ( a pasted link ), and the products list's Photos window's
		 * panel ( the gallery for one product ) | save. items and link take product 0, the builder's product not made yet ( its name in
		 * title ).
		 */
		public static function ajax() {
			if ( ! ecv2_product_media_guard() ) {
				wp_send_json_error( array( 'message' => __( 'Your session timed out. Reload the page and try again.', 'wp-easycart' ) ), 403 );
			}
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by ecv2_product_media_guard().
			$do         = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			global $wpdb;
			$product = $product_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) ) : null;
			if ( ! $product && ! $product_id && in_array( $do, array( 'items', 'link' ), true ) ) {
				$product = self::new_product( isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '' );
			}
			if ( ! $product ) {
				wp_send_json_error( array( 'message' => __( 'That product is not there any more.', 'wp-easycart' ) ) );
			}
			if ( 'panel' === $do ) {
				ob_start();
				self::print_panel( $product, array( 'host' => 'dialog' ) );
				wp_send_json_success(
					array(
						'html'  => (string) ob_get_clean(),
						'title' => html_entity_decode( wp_strip_all_tags( stripslashes( (string) $product->title ) ), ENT_QUOTES, 'UTF-8' ),
						'sku'   => (string) $product->model_number,
					)
				);
			}
			if ( 'save' === $do ) {
				$raw = isset( $_POST['media'] ) ? json_decode( (string) wp_unslash( $_POST['media'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each part cleaned by save().
				if ( ! is_array( $raw ) ) {
					wp_send_json_error( array( 'message' => __( 'The photos could not be read. Reload the page and try again.', 'wp-easycart' ) ) );
				}
				if ( class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::is_locked( $product, array( 'images' ) ) ) {
					wp_send_json_error( array( 'message' => wp_easycart_product_lock::message( $product_id ) ) );
				}
				$items = self::save( $product_id, $raw );
				if ( is_wp_error( $items ) ) {
					wp_send_json_error( array( 'message' => $items->get_error_message() ) );
				}
				/* the list's dot: the photos checked now, not at the end of the request */
				if ( class_exists( 'wp_easycart_product_photo_scan' ) && method_exists( 'wp_easycart_product_photo_scan', 'scan_product' ) ) {
					wp_easycart_product_photo_scan::scan_product( $product_id, true );
				}
				$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_product WHERE product_id = %d', $product_id ) );
				wp_send_json_success(
					array(
						'message' => __( 'Photos saved.', 'wp-easycart' ),
						'items'   => $items,
						'thumb'   => $fresh && class_exists( 'wp_easycart_admin_product_table' ) ? (string) wp_easycart_admin_product_table::resolve_thumbnail_url( $fresh ) : '',
						'needs'   => class_exists( 'wp_easycart_admin_product_photo_check' ) ? wp_easycart_admin_product_photo_check::needs( $product_id ) : false,
					)
				);
			}
			if ( 'items' === $do ) {
				$ids   = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
				$items = array();
				foreach ( array_slice( array_filter( $ids ), 0, 100 ) as $id ) {
					if ( 'attachment' !== get_post_type( $id ) ) {
						continue;
					}
					$item = self::item( (string) $id, $product );
					if ( $item ) {
						$items[] = $item;
					}
				}
				wp_send_json_success( array( 'items' => $items ) );
			}
			if ( 'link' === $do ) {
				if ( ! current_user_can( 'upload_files' ) ) {
					wp_send_json_error( array( 'message' => __( 'You can’t add files to the Media Library.', 'wp-easycart' ) ) );
				}
				$url  = isset( $_POST['url'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ) ), array( 'http', 'https' ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- an address: esc_url_raw() is its sanitizer ( sanitize_text_field() would drop its %xx codes ).
				$link = self::classify( $url );
				$plan = self::plan();
				if ( '' === $link['kind'] ) {
					wp_send_json_error( array( 'message' => __( 'Paste a link to an image, a YouTube or Vimeo video, or an MP4 file.', 'wp-easycart' ) ) );
				}
				if ( 'image' !== $link['kind'] && ! $plan['pro'] ) {
					wp_send_json_error(
						array(
							'message' => __( 'Video in the gallery comes with Pro.', 'wp-easycart' ),
							'upsell'  => 1,
						)
					);
				}
				$title = trim( wp_strip_all_tags( stripslashes( (string) $product->title ) ) );
				if ( 'image' === $link['kind'] ) {
					$id = class_exists( 'wp_easycart_product_writer' ) ? wp_easycart_product_writer::attachment( $url, $product_id, $title ) : 0;
					if ( is_wp_error( $id ) || ! $id ) {
						$out = array( 'message' => is_wp_error( $id ) ? $id->get_error_message() : __( 'That image could not be copied into the Media Library.', 'wp-easycart' ) );
						/* a web page: the picture it shares ( og:image ), which the gallery offers in one click */
						$data = is_wp_error( $id ) ? $id->get_error_data() : null;
						if ( is_array( $data ) && ! empty( $data['page_image'] ) ) {
							$out['page_image'] = esc_url_raw( (string) $data['page_image'], array( 'http', 'https' ) );
						}
						wp_send_json_error( $out );
					}
					wp_send_json_success( array( 'items' => array( self::item( (string) (int) $id, $product ) ) ) );
				}
				if ( 'video' === $link['kind'] ) {
					wp_send_json_success( array( 'items' => array( self::item( 'video:' . $url . ':::', $product ) ) ) );
				}
				/* translators: %s: a product's name */
				$poster = self::poster( $link, $product_id, sprintf( __( '%s video', 'wp-easycart' ), $title ) );
				$src    = $poster ? (string) wp_get_attachment_url( $poster ) : '';
				$item   = self::item( $link['kind'] . ':' . $link['embed'] . ':::' . $src, $product );
				wp_send_json_success(
					array(
						'items' => array( $item ),
						'note'  => $poster ? '' : __( 'Its picture couldn’t be fetched: choose one in its details.', 'wp-easycart' ),
					)
				);
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
		}

		/* ------------------------------------------------------------------ The page */

		/** The script and styles on the product editor, the products list ( its Photos window ) and the product builder. */
		public static function enqueue() {
			if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) || ! in_array( wp_easycart_admin_product_photo_check::screen(), array( 'edit', 'list', 'add' ), true ) || ! self::can_use() ) {
				return;
			}
			wp_enqueue_media();
			wp_enqueue_style( 'wp-easycart-product-media-v2', plugins_url( 'wp-easycart/admin/css/product-media-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp-easycart-product-media-v2', plugins_url( 'wp-easycart/admin/js/product-media-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		}

		/**
		 * The section: the product editor's Media section, the products list's Photos window ( host dialog ) or the product builder's
		 * photos ( host builder, a product not made yet: new_product() ) all draw this one gallery ( PR 3 ).
		 *
		 * @param object $product Product row.
		 * @param array  $args    host ( editor | dialog | builder ).
		 */
		public static function print_panel( $product, $args = array() ) {
			$host    = isset( $args['host'] ) && in_array( $args['host'], array( 'editor', 'dialog', 'builder' ), true ) ? $args['host'] : 'editor';
			$plan    = self::plan();
			$items   = self::items( $product );
			$locked  = class_exists( 'wp_easycart_product_lock' ) && (int) $product->product_id && wp_easycart_product_lock::is_locked( $product, array( 'images' ) );
			$legacy  = ! $plan['pro'] && ( ! empty( $product->use_optionitem_images ) || count( $items ) > $plan['limit'] || self::has_video( $items ) );
			$upload  = current_user_can( 'upload_files' );
			$max     = (int) wp_max_upload_size();
			$ai      = class_exists( 'wp_easycart_admin_ai' ) ? wp_easycart_admin_ai::state() : array( 'ready' => false );
			$onclick = class_exists( 'wp_easycart_admin_upsell' ) ? wp_easycart_admin_upsell::onclick( 'products', 'images' ) : '';
			/* the builder sets photos for each choice itself: its choices aren't saved yet */
			$per = 'builder' === $host ? array(
				'on'      => false,
				'follow'  => 'basic',
				'switch'  => false,
				'options' => array(),
				'sets'    => array(),
				'keys'    => array( '0' ),
			) : self::per_option( $product );
			/* the image sets CSV ( WP EasyCart PRO's export and import, run from the products screen by store managers ): the editor's */
			$csv  = 'editor' === $host && $plan['pro'] && ( current_user_can( 'manage_options' ) || current_user_can( 'wpec_manager' ) ) && ! $locked;
			$base = admin_url( 'admin.php?page=wp-easycart-products&subpage=products&product_id=' . (int) $product->product_id );
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only: the import's answer in the address it sends back to.
			$imported = isset( $_GET['success'] ) && 'option-item-images-imported' === sanitize_key( wp_unslash( $_GET['success'] ) );
			$refused  = isset( $_GET['error'] ) && 'option-item-images-not-imported' === sanitize_key( wp_unslash( $_GET['error'] ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$config = array(
				'host'      => $host,
				'product'   => (int) $product->product_id,
				'title'     => wp_strip_all_tags( stripslashes( (string) $product->title ) ),
				'items'     => $items,
				'pro'       => $plan['pro'] ? 1 : 0,
				'limit'     => (int) $plan['limit'],
				'locked'    => $locked ? 1 : 0,
				'upload'    => $upload ? 1 : 0,
				'maxBytes'  => $max,
				'ai'        => ! empty( $ai['ready'] ) ? 1 : 0,
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'rest'      => esc_url_raw( rest_url( 'wp/v2/media' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'per'       => array(
					'can'     => $plan['pro'] && 'builder' !== $host ? 1 : 0,
					'on'      => $per['on'] ? 1 : 0,
					'follow'  => $per['follow'],
					'switch'  => $per['switch'] ? 1 : 0,
					'options' => (object) $per['options'],
					'sets'    => (object) $per['sets'],
					'csv'     => $csv ? 1 : 0,
					'note'    => $imported ? 'imported' : ( $refused ? 'refused' : '' ),
				),
				'text'      => self::text( $plan, $max ),
			);
			if ( 'editor' === $host ) {
				echo '<div class="ecdv2-card ecmg-card' . ( $locked ? ' is-locked' : '' ) . '" data-ecdv2-section="media" id="ecmg">';
			} else {
				echo '<div class="ecmg-card ecmg-in-' . esc_attr( $host ) . ( $locked ? ' is-locked' : '' ) . '" id="ecmg">';
			}
			echo '<script type="application/json" id="ecmg_data">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>';
			echo '<div class="ecdv2-card-body ecmg-body">';
			if ( $locked && class_exists( 'wp_easycart_product_lock' ) ) {
				echo '<p class="ecmg-locked-note">' . esc_html( wp_easycart_product_lock::message( (int) $product->product_id ) ) . '</p>';
			}
			if ( $legacy ) {
				echo '<div class="ecmg-legacy" id="ecmg_legacy" role="note"><strong>' . esc_html( sprintf( /* translators: %s: plan name, such as Pro */ __( 'This product has %s media.', 'wp-easycart' ), wp_easycart_admin_edition::plan_name() ) ) . '</strong> ';
				if ( 1 === (int) $plan['limit'] ) {
					echo esc_html__( 'Your store still shows it. Saving these photos keeps the first photo and removes the rest, video and photos per option.', 'wp-easycart' );
				} else {
					/* translators: %d: how many photos the Free plan keeps ( 2 to 5 ) */
					echo esc_html( sprintf( __( 'Your store still shows it. Saving these photos keeps the first %d photos and removes the rest, video and photos per option.', 'wp-easycart' ), (int) $plan['limit'] ) );
				}
				echo '</div>';
			}
			self::print_per( $per, $plan, $locked, $csv, $onclick, $base );
			echo '<div class="ecmg-bulk" id="ecmg_bulk" hidden><span class="ecmg-bulk-count" id="ecmg_bulk_count" aria-live="polite"></span><button type="button" class="ecv2-btn ecv2-btn-sm" data-ecmg-bulk="first">' . esc_html__( 'Move to the front', 'wp-easycart' ) . '</button>';
			if ( $plan['pro'] ) {
				echo '<span class="ecmg-bulk-for" id="ecmg_bulk_for_wrap" hidden><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_bulk_for" aria-haspopup="menu" aria-expanded="false" aria-controls="ecmg_bulk_for_menu">' . esc_html__( 'Shows for…', 'wp-easycart' ) . '</button><span class="ecmg-menu" id="ecmg_bulk_for_menu" role="menu" aria-labelledby="ecmg_bulk_for" hidden></span></span>';
			}
			echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecmg-danger" data-ecmg-bulk="remove">' . esc_html__( 'Remove', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-sm ecmg-quiet" data-ecmg-bulk="clear">' . esc_html__( 'Clear selection', 'wp-easycart' ) . '</button></div>';
			echo '<div class="ecmg-grid" id="ecmg_grid" role="list" aria-label="' . esc_attr__( 'Photos and videos', 'wp-easycart' ) . '" aria-describedby="ecmg_help"></div>';
			echo '<p class="screen-reader-text" id="ecmg_help">' . esc_html__( 'Each photo is a button: Enter opens its details, Space selects it, Alt and an arrow key move it, Delete removes it.', 'wp-easycart' ) . '</p>';
			if ( ! $locked ) {
				echo '<div class="ecmg-drop" id="ecmg_drop">';
				echo '<div class="ecmg-drop-say"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 16V4m0 0-4 4m4-4 4 4"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg><span id="ecmg_drop_say"></span></div>';
				echo '<div class="ecmg-drop-btns">';
				if ( $upload ) {
					echo '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" id="ecmg_upload">' . esc_html__( 'Upload files', 'wp-easycart' ) . '</button>';
					echo '<input type="file" id="ecmg_file" accept="image/*' . ( $plan['pro'] ? ',video/mp4,video/webm,video/quicktime' : '' ) . '" multiple hidden>';
				}
				echo '<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_library">' . esc_html__( 'Media Library', 'wp-easycart' ) . '</button>';
				if ( $upload ) {
					echo '<button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_link_btn" aria-expanded="false" aria-controls="ecmg_link_row">' . esc_html__( 'Add from a link', 'wp-easycart' ) . '</button>';
				}
				echo '</div>';
				if ( $upload ) {
					echo '<div class="ecmg-link" id="ecmg_link_row" hidden><label class="screen-reader-text" for="ecmg_link">' . esc_html__( 'Image, YouTube, Vimeo or MP4 link', 'wp-easycart' ) . '</label><input type="url" id="ecmg_link" autocomplete="off" placeholder="' . esc_attr( $plan['pro'] ? __( 'Paste an image, YouTube, Vimeo or MP4 link', 'wp-easycart' ) : __( 'Paste a link to an image', 'wp-easycart' ) ) . '"><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" id="ecmg_link_add">' . esc_html__( 'Add', 'wp-easycart' ) . '</button><span class="ecmg-link-say" id="ecmg_link_say" aria-live="polite"></span></div>';
				}
				echo '</div>';
			}
			if ( ! $plan['pro'] ) {
				echo '<div class="ecmg-upsell" id="ecmg_upsell"><span class="ecv2-chip ecv2-chip-plan">' . esc_html( $plan['plan'] ) . '</span><span>' . esc_html__( 'More photos, video and photos for each option.', 'wp-easycart' ) . '</span>';
				if ( 'update' === $plan['state'] ) {
					echo '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $plan['url'] ) . '">' . esc_html( $plan['words'] ) . '</a>';
				} else {
					echo '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $plan['words'] ) . '</button>';
				}
				echo '</div>';
			}
			echo '<p class="screen-reader-text" id="ecmg_live" aria-live="assertive"></p>';
			echo '</div></div>';
			self::print_details();
			if ( $csv ) {
				self::print_import( $base, (int) $product->product_id );
			}
		}

		/**
		 * The products list's Photos window ( PR 3 ): printed once on the list ( action wp_easycart_admin_ecv2_render_modals ); the
		 * gallery of the product opened is asked for ( do=panel ) and saved by Save photos ( do=save ). product-media-v2.js reads its
		 * words from the data attributes.
		 */
		public static function print_list_dialog() {
			if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) || 'list' !== wp_easycart_admin_product_photo_check::screen() || ! self::list_dialog() ) {
				return;
			}
			$data = array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE ),
				'edit'     => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&section=media&product_id=' ),
				'title'    => __( 'Photos', 'wp-easycart' ),
				/* translators: %s: a product's name */
				'titled'   => __( 'Photos · %s', 'wp-easycart' ),
				'loading'  => __( 'Loading the photos…', 'wp-easycart' ),
				'failed'   => __( 'That didn’t work. Try again, or open the product in the editor.', 'wp-easycart' ),
				'unsaved'  => __( 'Unsaved changes', 'wp-easycart' ),
				'saving'   => __( 'Saving…', 'wp-easycart' ),
				'saved'    => __( 'Photos saved.', 'wp-easycart' ),
				'leave'    => __( 'Close without saving these photos?', 'wp-easycart' ),
				'discard'  => __( 'Close without saving', 'wp-easycart' ),
				'keep'     => __( 'Keep editing', 'wp-easycart' ),
			);
			$attrs = '';
			foreach ( $data as $key => $value ) {
				$attrs .= ' data-' . $key . '="' . esc_attr( $value ) . '"';
			}
			echo '<dialog class="ecmg-dialog" id="ecmg_dialog" aria-labelledby="ecmg_dialog_title" data-ecv2-layer' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is built from esc_attr().
			echo '<div class="ecmg-dlg-box">';
			echo '<div class="ecmg-dlg-head"><div class="ecmg-dlg-titles"><h2 class="ecmg-dlg-title" id="ecmg_dialog_title">' . esc_html__( 'Photos', 'wp-easycart' ) . '</h2><span class="ecmg-dlg-sub" id="ecmg_dialog_sub"></span></div>';
			echo '<a class="ecv2-btn ecv2-btn-sm ecmg-dlg-edit" id="ecmg_dialog_edit" href="#">' . esc_html__( 'Open in the editor', 'wp-easycart' ) . '</a>';
			echo '<button type="button" class="ecmg-dlg-x" data-ecmg-dlg="close" aria-label="' . esc_attr__( 'Close', 'wp-easycart' ) . '"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>';
			echo '<div class="ecmg-dlg-body" id="ecmg_dialog_body"></div>';
			echo '<div class="ecmg-dlg-ask" id="ecmg_dialog_ask" role="alertdialog" aria-labelledby="ecmg_dialog_ask_text" hidden><span class="ecmg-dlg-ask-text" id="ecmg_dialog_ask_text"></span><span class="ecmg-dlg-ask-btns"><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_dialog_ask_no"></button><button type="button" class="ecv2-btn ecv2-btn-sm ecmg-danger" id="ecmg_dialog_ask_yes"></button></span></div>';
			echo '<div class="ecmg-dlg-foot"><span class="ecmg-dlg-state" id="ecmg_dialog_state" aria-live="polite"></span>';
			echo '<button type="button" class="ecv2-btn" data-ecmg-dlg="close">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="ecv2-btn ecv2-btn-primary" id="ecmg_dialog_save" disabled>' . esc_html__( 'Save photos', 'wp-easycart' ) . '</button></div>';
			echo '</div></dialog>';
		}

		/**
		 * The product builder's photos ( PR 3 ): the gallery for the product about to be made, printed where the builder keeps it
		 * until its step draws ( #ecpb_media_home ). Create sends what it holds ( payload() ) and save() writes it once the product exists.
		 */
		public static function print_builder() {
			if ( ! self::can_use() ) {
				return;
			}
			echo '<div id="ecpb_media_home" hidden>';
			self::print_panel( self::new_product(), array( 'host' => 'builder' ) );
			echo '</div>';
		}

		/**
		 * Photos per option's row ( PR 2 ): the switch, which option the photos follow, the choices as tabs, what the tab means, the
		 * image sets CSV. On Free, a locked row while the product has an option to follow. The script fills it ( paintPer() ).
		 *
		 * @param array  $per     per_option().
		 * @param array  $plan    plan().
		 * @param bool   $locked  A service manages the product's photos.
		 * @param bool   $csv     The image sets CSV is offered.
		 * @param string $onclick The plan button's onclick.
		 * @param string $base    The product's address on the products screen.
		 */
		private static function print_per( $per, $plan, $locked, $csv, $onclick, $base ) {
			if ( ! $per['options'] && ! $per['on'] ) {
				return;
			}
			$option = isset( $per['options'][ $per['follow'] ] ) ? $per['options'][ $per['follow'] ] : reset( $per['options'] );
			$name   = $option ? $option['name'] : __( 'option', 'wp-easycart' );
			$icon   = '<svg class="ecmg-per-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><path d="M13 17h8M17 13v8"/></svg>';
			if ( ! $plan['pro'] ) {
				if ( $per['on'] || ! $option ) {
					return; /* the Free note above the gallery says what saving does to a product that has them */
				}
				echo '<div class="ecmg-per is-locked" id="ecmg_per">' . $icon . '<span class="ecmg-per-locked-words">' . esc_html( sprintf( /* translators: %s: an option's name, such as Color */ __( 'Different photos for each %s', 'wp-easycart' ), $name ) ) . '</span><span class="ecv2-chip ecv2-chip-plan">' . esc_html( $plan['plan'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $icon is fixed markup.
				if ( 'update' === $plan['state'] ) {
					echo '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $plan['url'] ) . '">' . esc_html( $plan['words'] ) . '</a>';
				} else {
					echo '<button type="button" class="ecv2-btn ecv2-btn-sm" onclick="' . esc_attr( $onclick ) . '">' . esc_html( $plan['words'] ) . '</button>';
				}
				echo '</div>';
				return;
			}
			echo '<div class="ecmg-per" id="ecmg_per">';
			echo '<div class="ecmg-per-head">';
			echo '<button type="button" class="ecmg-per-switch" id="ecmg_per_switch" role="switch" aria-checked="' . ( $per['on'] ? 'true' : 'false' ) . '"' . ( $locked ? ' disabled' : '' ) . '>' . $icon . '<span class="ecmg-per-words" id="ecmg_per_words"></span><span class="ecmg-per-track" aria-hidden="true"></span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $icon is fixed markup.
			echo '<span class="ecmg-per-follow" id="ecmg_per_follow_wrap" hidden><label for="ecmg_per_follow">' . esc_html__( 'Photos follow', 'wp-easycart' ) . '</label><select id="ecmg_per_follow" data-ecdv2-nodirty' . ( $locked ? ' disabled' : '' ) . '></select></span>';
			if ( $csv ) {
				echo '<span class="ecmg-menu-wrap" id="ecmg_menu_wrap" hidden><button type="button" class="ecv2-btn ecv2-btn-sm ecmg-quiet ecmg-menu-btn" id="ecmg_menu_btn" aria-haspopup="menu" aria-expanded="false" aria-controls="ecmg_menu" aria-label="' . esc_attr__( 'More photo tools', 'wp-easycart' ) . '" title="' . esc_attr__( 'More photo tools', 'wp-easycart' ) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></button>';
				echo '<span class="ecmg-menu" id="ecmg_menu" role="menu" aria-labelledby="ecmg_menu_btn" hidden>';
				echo '<a role="menuitem" href="' . esc_url( add_query_arg( 'ec_admin_form_action', 'export-option-item-images', $base ) ) . '" target="_blank" rel="noopener" id="ecmg_csv_export">' . esc_html__( 'Export photo sets ( CSV )', 'wp-easycart' ) . '</a>';
				echo '<button type="button" role="menuitem" id="ecmg_csv_import">' . esc_html__( 'Import photo sets…', 'wp-easycart' ) . '</button>';
				echo '</span></span>';
			}
			echo '</div>';
			echo '<div class="ecmg-tabs" id="ecmg_tabs" role="tablist" aria-label="' . esc_attr__( 'Show the photos for', 'wp-easycart' ) . '" hidden></div>';
			echo '<p class="ecmg-per-say" id="ecmg_per_say" hidden></p>';
			echo '</div>';
		}

		/**
		 * The image sets CSV import window ( WP EasyCart PRO's import, which reloads the product ).
		 *
		 * @param string $base       The product's address on the products screen.
		 * @param int    $product_id Product.
		 */
		private static function print_import( $base, $product_id ) {
			echo '<dialog class="ecmg-import" id="ecmg_import" aria-labelledby="ecmg_import_title">';
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( add_query_arg( 'ec_admin_form_action', 'edit', $base ) ) . '">';
			echo '<div class="ecmg-d-head"><h3 id="ecmg_import_title">' . esc_html__( 'Import photo sets', 'wp-easycart' ) . '</h3></div>';
			echo '<div class="ecmg-d-body">';
			echo '<p class="ecmg-import-say">' . esc_html__( 'Export the photo sets, change them in a spreadsheet and import the file here. Each row is one choice ( Default is choice 0 ); Product Images lists its photos in order: media ids, image: addresses or videos, separated by commas.', 'wp-easycart' ) . '</p>';
			echo '<input type="hidden" name="ec_admin_form_action" value="import-option-item-images">';
			echo '<input type="hidden" name="product_id" value="' . esc_attr( (int) $product_id ) . '">';
			wp_nonce_field( 'wp-easycart-image-sets-import', 'wpec_image_sets_nonce' );
			echo '<label class="ecmg-import-label" for="ecmg_import_file">' . esc_html__( 'CSV file', 'wp-easycart' ) . '</label><input type="file" id="ecmg_import_file" name="import_file" accept=".csv,text/csv" required>';
			echo '<p class="ecmg-d-help ecmg-import-unsaved" id="ecmg_import_unsaved" hidden>' . esc_html__( 'This page has changes you haven’t saved: importing reloads the product without them.', 'wp-easycart' ) . '</p>';
			echo '</div>';
			echo '<div class="ecmg-d-foot"><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_import_cancel">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button><button type="submit" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary">' . esc_html__( 'Import', 'wp-easycart' ) . '</button></div>';
			echo '</form></dialog>';
		}

		/**
		 * Whether any item is a video.
		 *
		 * @param array[] $items item()s.
		 * @return bool
		 */
		private static function has_video( $items ) {
			foreach ( $items as $item ) {
				if ( 'photo' !== $item['kind'] ) {
					return true;
				}
			}
			return false;
		}

		/** The details window ( one, filled per photo ). */
		private static function print_details() {
			echo '<dialog class="ecmg-details" id="ecmg_details" aria-labelledby="ecmg_d_title">';
			echo '<div class="ecmg-d-head"><h3 id="ecmg_d_title"></h3><button type="button" class="ecv2-btn ecv2-btn-sm ecmg-quiet" id="ecmg_d_close" aria-label="' . esc_attr__( 'Close', 'wp-easycart' ) . '">✕</button></div>';
			echo '<div class="ecmg-d-body">';
			echo '<div class="ecmg-d-prev" id="ecmg_d_prev" role="button" tabindex="0" aria-describedby="ecmg_d_prev_help"></div>';
			echo '<p class="ecmg-d-help" id="ecmg_d_prev_help">' . esc_html__( 'Click the picture to set its focus point: store cards that crop it keep that spot in view. Arrow keys move it.', 'wp-easycart' ) . '</p>';
			echo '<div class="ecmg-d-video" id="ecmg_d_video" hidden><span id="ecmg_d_video_say"></span> <button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_poster">' . esc_html__( 'Choose its picture', 'wp-easycart' ) . '</button></div>';
			echo '<div class="ecmg-d-field" id="ecmg_d_alt_field"><label for="ecmg_d_alt">' . esc_html__( 'Alt text', 'wp-easycart' ) . '</label><textarea id="ecmg_d_alt" rows="2" maxlength="250"></textarea>';
			echo '<div class="ecmg-d-help">' . esc_html__( 'What the photo shows, for screen readers and search engines. It belongs to the photo in your Media Library, so every product using it shares it.', 'wp-easycart' ) . '</div>';
			echo '<div class="ecmg-d-alt-btns"><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_alt_name">' . esc_html__( 'Use the product name', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_alt_ai" hidden>' . esc_html__( 'Write with AI', 'wp-easycart' ) . '</button></div><p class="ecmg-d-say" id="ecmg_d_alt_say" role="status" hidden></p></div>';
			echo '<fieldset class="ecmg-d-for" id="ecmg_d_for" hidden><legend id="ecmg_d_for_legend">' . esc_html__( 'Shows for', 'wp-easycart' ) . '</legend><div class="ecmg-d-for-list" id="ecmg_d_for_list"></div><p class="ecmg-d-help" id="ecmg_d_for_help"></p></fieldset>';
			echo '<dl class="ecmg-d-facts" id="ecmg_d_facts"></dl>';
			echo '<div class="ecmg-d-move"><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_earlier">' . esc_html__( 'Move earlier', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_later">' . esc_html__( 'Move later', 'wp-easycart' ) . '</button></div>';
			echo '</div>';
			echo '<div class="ecmg-d-foot"><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_main">' . esc_html__( 'Make main', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-sm" id="ecmg_d_replace">' . esc_html__( 'Replace…', 'wp-easycart' ) . '</button><a class="ecv2-btn ecv2-btn-sm" id="ecmg_d_edit" href="#" target="_blank" rel="noopener">' . esc_html__( 'Edit image', 'wp-easycart' ) . '</a><button type="button" class="ecv2-btn ecv2-btn-sm ecmg-danger" id="ecmg_d_remove">' . esc_html__( 'Remove', 'wp-easycart' ) . '</button><button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" id="ecmg_d_done">' . esc_html__( 'Done', 'wp-easycart' ) . '</button></div>';
			echo '</dialog>';
			echo '<div class="ecmg-toast" id="ecmg_toast" role="status" hidden><span id="ecmg_toast_text"></span><button type="button" id="ecmg_toast_undo">' . esc_html__( 'Undo', 'wp-easycart' ) . '</button></div>';
		}

		/**
		 * The script's words.
		 *
		 * @param array $plan plan().
		 * @param int   $max  Largest upload in bytes.
		 * @return array
		 */
		private static function text( $plan, $max ) {
			return array(
				'main'            => __( 'Main', 'wp-easycart' ),
				'add'             => __( 'Add', 'wp-easycart' ),
				'add_photo'       => __( 'Add photo', 'wp-easycart' ),
				'add_hint'        => $plan['pro'] ? __( 'Photos or video', 'wp-easycart' ) : __( 'Photos', 'wp-easycart' ),
				/* translators: %1$d: photos left, %2$d: the plan's photos */
				'left'            => __( '%1$d of %2$d left', 'wp-easycart' ),
				/* translators: %s: plan name, such as Pro */
				'more_locked'     => sprintf( __( 'More photos and video with %s', 'wp-easycart' ), $plan['plan'] ),
				'drop'            => $plan['pro'] ? __( 'Drop photos or videos here', 'wp-easycart' ) : __( 'Drop photos here', 'wp-easycart' ),
				/* translators: %s: the largest file, such as 64 MB */
				'drop_types'      => sprintf( $plan['pro'] ? __( 'JPG, PNG, WebP, MP4 · up to %s · best 2,000 px or larger', 'wp-easycart' ) : __( 'JPG, PNG or WebP · up to %s · best 2,000 px or larger', 'wp-easycart' ), size_format( $max ) ),
				'drop_full'       => __( 'Every photo your plan holds is used: drop a photo on one to replace it.', 'wp-easycart' ),
				'details'         => __( 'Details', 'wp-easycart' ),
				'photo_d'         => __( 'Photo details', 'wp-easycart' ),
				'video_d'         => __( 'Video details', 'wp-easycart' ),
				'make_main'       => __( 'Make main', 'wp-easycart' ),
				'remove'          => __( 'Remove', 'wp-easycart' ),
				'select'          => __( 'Select', 'wp-easycart' ),
				'no_alt'          => __( 'No alt text', 'wp-easycart' ),
				'not_kept'        => __( 'Not kept when you save', 'wp-easycart' ),
				/* translators: 1: kind ( Photo, Video ), 2: its place, 3: how many */
				'tile'            => __( '%1$s %2$d of %3$d', 'wp-easycart' ),
				'photo'           => __( 'Photo', 'wp-easycart' ),
				'video'           => __( 'Video', 'wp-easycart' ),
				'is_main'         => __( 'main photo', 'wp-easycart' ),
				'selected'        => __( 'selected', 'wp-easycart' ),
				/* translators: %d: how many */
				'n_selected'      => __( '%d selected', 'wp-easycart' ),
				/* translators: 1: the new place, 2: how many */
				'moved'           => __( 'Moved to %1$d of %2$d.', 'wp-easycart' ),
				'now_main'        => __( 'Now the main photo.', 'wp-easycart' ),
				'removed'         => __( 'Removed. It stays in your Media Library.', 'wp-easycart' ),
				/* translators: %d: how many */
				'removed_n'       => __( '%d removed. They stay in your Media Library.', 'wp-easycart' ),
				'put_back'        => __( 'Put back.', 'wp-easycart' ),
				'added'           => __( 'Added.', 'wp-easycart' ),
				/* translators: %d: how many */
				'added_n'         => __( '%d added.', 'wp-easycart' ),
				'uploading'       => __( 'Uploading…', 'wp-easycart' ),
				'failed'          => __( 'That didn’t work. Reload the page and try again.', 'wp-easycart' ),
				/* translators: %s: a file's name */
				'too_big'         => __( '%s is larger than your site takes.', 'wp-easycart' ),
				/* translators: %s: a file's name */
				'not_media'       => __( '%s isn’t a photo or a video.', 'wp-easycart' ),
				/* translators: %s: a file's name */
				'no_video'        => __( '%s is a video: video in the gallery comes with Pro.', 'wp-easycart' ),
				/* translators: %d: the plan's photos */
				'full'            => __( 'Your plan holds %d photos per product.', 'wp-easycart' ),
				'checking'        => __( 'Checking the link…', 'wp-easycart' ),
				'link_yt'         => __( 'YouTube video: its picture is fetched and kept in your Media Library.', 'wp-easycart' ),
				'link_vimeo'      => __( 'Vimeo video: its picture is fetched and kept in your Media Library.', 'wp-easycart' ),
				'link_video'      => __( 'Video file: choose a picture for it after adding.', 'wp-easycart' ),
				'link_image'      => __( 'Image: copied into your Media Library, so it never breaks if the other site changes.', 'wp-easycart' ),
				'link_hint'       => $plan['pro'] ? __( 'Any YouTube or Vimeo link works ( watch, share, Shorts ).', 'wp-easycart' ) : __( 'The image is copied into your Media Library.', 'wp-easycart' ),
				'library'         => $plan['pro'] ? __( 'Add photos or video', 'wp-easycart' ) : __( 'Add photos', 'wp-easycart' ),
				'library_btn'     => __( 'Add to the product', 'wp-easycart' ),
				'replace'         => __( 'Choose a photo to use instead', 'wp-easycart' ),
				'replace_btn'     => __( 'Use this photo', 'wp-easycart' ),
				'poster'          => __( 'Choose the video’s picture', 'wp-easycart' ),
				'size'            => __( 'Size', 'wp-easycart' ),
				'file'            => __( 'File', 'wp-easycart' ),
				'source'          => __( 'Plays from', 'wp-easycart' ),
				'missing'         => __( 'This photo was removed from the Media Library. Remove it or replace it.', 'wp-easycart' ),
				'no_poster'       => __( 'No picture yet: shoppers see a plain box until it plays.', 'wp-easycart' ),
				'has_poster'      => __( 'Shoppers see its picture until it plays.', 'wp-easycart' ),
				'writing'         => __( 'Writing…', 'wp-easycart' ),
				'ai_writing'      => __( 'Writing alt text for this photo. This can take a few seconds.', 'wp-easycart' ),
				'ai_saw'          => __( 'Written from the photo. Check it reads right before you save.', 'wp-easycart' ),
				'ai_unseen'       => __( 'Written from the product’s details: the AI service set up on this site can’t look at photos. Check it describes this photo.', 'wp-easycart' ),
				'ai_failed'       => __( 'The AI service didn’t answer. Try again in a moment.', 'wp-easycart' ),
				'ai_slow'         => __( 'The AI service took too long to answer. Try again in a moment.', 'wp-easycart' ),
				'link_page'       => __( 'That link opens a web page, not a photo.', 'wp-easycart' ),
				'link_page_pic'   => __( 'This is the picture the page shares:', 'wp-easycart' ),
				'link_page_use'   => __( 'Use this picture', 'wp-easycart' ),
				'link_page_none'  => __( 'That link opens a web page, not a photo. On that page, right-click the photo and choose Copy image address, then paste that link here.', 'wp-easycart' ),
				'edited'          => __( 'Updated with your edits.', 'wp-easycart' ),
				'edited_save'     => __( 'Updated with your edits. Save the product to keep the edited photo.', 'wp-easycart' ),
				'leave'           => __( 'Uploads are still running. Leave anyway?', 'wp-easycart' ),
				'lossy_title'     => __( 'Save these photos?', 'wp-easycart' ),
				/* translators: %d: how many photos the Free plan keeps */
				'lossy'           => sprintf( __( 'This product still shows media your plan doesn’t keep. Saving keeps the first %d photos and removes the rest, its video and its photos per option.', 'wp-easycart' ), (int) $plan['limit'] ),
				'lossy_save'      => __( 'Save', 'wp-easycart' ),
				'cancel'          => __( 'Cancel', 'wp-easycart' ),
				// Photos per option ( PR 2 ).
				/* translators: %s: an option's name, such as Color */
				'per_switch'      => __( 'Different photos for each %s', 'wp-easycart' ),
				/* translators: %s: an option's name, such as Color */
				'per_on_seeded'   => __( 'Photos for each %s are on. Your photos show for every choice until you give one photos of its own.', 'wp-easycart' ),
				/* translators: %s: an option's name, such as Color */
				'per_on'          => __( 'Photos for each %s are on.', 'wp-easycart' ),
				'per_off'         => __( 'One gallery for every choice again. Each choice’s photos are kept for when you switch this back on.', 'wp-easycart' ),
				'all_photos'      => __( 'All photos', 'wp-easycart' ),
				'default_set'     => __( 'Default', 'wp-easycart' ),
				/* translators: %s: an option's name, such as Color */
				'say_all'         => __( 'Every photo, with the %s choices it shows for. Open a choice to put its photos in order.', 'wp-easycart' ),
				/* translators: %s: an option's name, such as Color */
				'say_default'     => __( 'Shoppers see these before they pick a %s, and for any choice without photos of its own.', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'say_choice'      => __( 'Shoppers see these when they pick %s.', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'say_empty'       => __( '%s has no photos of its own, so shoppers who pick it see Default’s. Add photos here, or tick it under Shows for in a photo’s details.', 'wp-easycart' ),
				'no_option'       => __( 'The option these photos follow is no longer on the product, so only Default shows. Add a variation set, or a dropdown, swatch or radio modifier, to give each choice photos of its own.', 'wp-easycart' ),
				/* translators: %s: an option's name, such as Size */
				'follow_basic'    => __( '%s ( variation set )', 'wp-easycart' ),
				/* translators: %s: an option's name, such as Color */
				'follow_modifier' => __( '%s ( modifier )', 'wp-easycart' ),
				'first'           => __( 'First', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'make_first'      => __( 'Show first for %s', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'is_first'        => __( 'shown first for %s', 'wp-easycart' ),
				'remove_all'      => __( 'Remove from every choice', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'remove_from'     => __( 'Take off %s', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'taken_off'       => __( 'Taken off %s. It stays in your Media Library.', 'wp-easycart' ),
				/* translators: 1: how many, 2: a choice, such as Red */
				'taken_off_n'     => __( '%1$d taken off %2$s. They stay in your Media Library.', 'wp-easycart' ),
				/* translators: %s: choices, such as Red, Blue */
				'shows_for'       => __( 'Shows for %s', 'wp-easycart' ),
				/* translators: 1: a choice, such as Red, 2: its place, 3: how many */
				'set_photo'       => __( '%1$s · photo %2$d of %3$d', 'wp-easycart' ),
				'order_in_tab'    => __( 'Open a choice to put its photos in order.', 'wp-easycart' ),
				/* translators: %s: a choice, such as Red */
				'added_to'        => __( 'Added to %s.', 'wp-easycart' ),
				/* translators: 1: how many, 2: a choice, such as Red */
				'bulk_added'      => __( '%1$d now show for %2$s.', 'wp-easycart' ),
				/* translators: 1: how many, 2: a choice, such as Red */
				'bulk_taken'      => __( '%1$d no longer show for %2$s.', 'wp-easycart' ),
				'for_help'        => __( 'Default shows before a shopper picks, and for any choice without photos of its own. Untick every choice to show a photo only then.', 'wp-easycart' ),
				'kept_default'    => __( 'Every photo shows at least before a choice is picked, so Default stays ticked.', 'wp-easycart' ),
				/* translators: %d: how many photos */
				'tab_count'       => __( '%d photos', 'wp-easycart' ),
				'imported'        => __( 'Photo sets imported from your CSV file.', 'wp-easycart' ),
				'import_refused'  => __( 'The photo sets weren’t imported: the page had expired or the file couldn’t be read. Try again.', 'wp-easycart' ),
			);
		}
	}

endif;

if ( ! function_exists( 'ecv2_product_media_guard' ) ) {
	/**
	 * The gallery's requests: its nonce and who may edit products.
	 *
	 * @return bool
	 */
	function ecv2_product_media_guard() {
		return wp_easycart_admin_product_media::can_use() && isset( $_POST['nonce'] ) && false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), wp_easycart_admin_product_media::NONCE );
	}
}

if ( ! function_exists( 'ecv2_product_media_save_guard' ) ) {
	/**
	 * The editor's Save of the Media section: the editor's own nonce ( wp-easycart-product-details ) and who may edit products.
	 *
	 * @return bool
	 */
	function ecv2_product_media_save_guard() {
		return wp_easycart_admin_product_media::can_use() && isset( $_POST['wp_easycart_nonce'] ) && false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-product-details' );
	}
}

wp_easycart_admin_product_media::init();
