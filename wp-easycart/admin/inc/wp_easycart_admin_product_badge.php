<?php
/**
 * WP EasyCart: the product editor's Design section ( 6.0.9, the product design plan PR 1, D1–D3, D5, D6, D8 ).
 *
 * The badge first: its words ( typing them switches it on, the store's own badges and a few ideas a click away ), its colours
 * ( the store's look, or its own with a readability check ) and a live card. Then, folded, the Classic card look: the badge's
 * shape, the picture's hover effect and its frame, drawn as tiles. Same fields, ids and save ( section tags ) as before, so the
 * Classic card, the Elementor widgets and store copies of the templates read what they always read.
 *
 * @package wp-easycart
 * @since 6.0.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_product_badge' ) ) :

	/**
	 * Draws the Design section and loads its script.
	 */
	class wp_easycart_admin_product_badge {

		/**
		 * The fields this section draws itself; an extension's own fields in the list still print after them.
		 */
		const KNOWN = array( 'image_hover_type', 'image_effect_type', 'tag_type', 'tag_text', 'tag_bg_color', 'tag_text_color' );

		/**
		 * The words a badge reads best within.
		 */
		const SHORT = 20;

		/**
		 * The Modern card's hover effects drawn with the live card's Classic classes ( PR 3: second photo = crossfade, zoom = grow ).
		 */
		const MODERN_HOVER = array(
			'photo' => 'crossfade',
			'zoom'  => 'grow',
			'lift'  => 'lift',
			'none'  => 'none',
		);

		/**
		 * The Modern card's frames drawn with the live card's Classic classes.
		 */
		const MODERN_FRAME = array(
			'plain'  => 'none',
			'border' => 'border',
			'raised' => 'shadow',
		);

		/**
		 * Hooks, once.
		 */
		public static function init() {
			static $done = false;
			if ( $done ) {
				return;
			}
			$done = true;
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
			/* PR 2 ( D7 ): Settings › Design's Use on all products, its Undo, the row drawn again when the store's choice is saved. */
			add_action( 'wp_ajax_ecv2_card_look', array( __CLASS__, 'ajax_store_look' ) );
			add_filter( 'wp_easycart_settings_save_reply', array( __CLASS__, 'save_reply' ), 10, 3 );
			add_filter( 'wp_easycart_settings_history_undo_product_look', array( __CLASS__, 'undo_look' ), 10, 2 );
		}

		/* ---------------------------------------------------------------- Settings › Design ( PR 2, D7 ) */

		/**
		 * The Use on all products row's script ( the section's enqueue ).
		 */
		public static function enqueue_settings() {
			wp_enqueue_style( 'wp-easycart-product-badge-v2', plugins_url( 'wp-easycart/admin/css/product-badge-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp-easycart-settings-card-look-v2', plugins_url( 'wp-easycart/admin/js/settings-card-look-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		}

		/**
		 * Who may give every product the store's look: those who change Settings › Design.
		 *
		 * @return bool
		 */
		public static function can_use_on_all() {
			return current_user_can( 'manage_options' ) || current_user_can( 'wpec_settings' );
		}

		/**
		 * A hover effect and frame in words ( "Lighten · No frame" ).
		 *
		 * @param int    $hover image_hover_type.
		 * @param string $frame image_effect_type.
		 * @return string
		 */
		public static function look_words( $hover, $frame ) {
			$hovers = self::hovers();
			$frames = self::frames();
			$t      = self::text();
			$hover  = wp_easycart_product_badge::clean_hover( $hover );
			$frame  = wp_easycart_product_badge::clean_frame( $frame );
			return $hovers[ $hover ] . ' · ' . ( 'none' === $frame ? $t['no_frame'] : sprintf( $t['frame_sum'], $frames[ $frame ] ) );
		}

		/**
		 * The row under the store's hover effect and frame ( html field ecst_card_look_all ).
		 */
		public static function render_store_look() {
			echo self::store_look_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- store_look_html() escapes its parts.
		}

		/**
		 * The row: how many products look otherwise, with Use on all products; after it, what was done with Undo.
		 *
		 * @param array $done state applied | undone, changed, batch, restored, kept.
		 * @return string HTML.
		 */
		public static function store_look_html( $done = array() ) {
			$counts = wp_easycart_product_badge::look_counts();
			$look   = self::look_words( $counts['hover'], $counts['frame'] );
			$state  = isset( $done['state'] ) ? (string) $done['state'] : '';
			$html   = '<div class="ecst-action eclk-all" id="eclk_all" data-nonce="' . esc_attr( wp_create_nonce( 'wp-easycart-ecv2-card-look' ) ) . '" aria-live="polite">';
			$html  .= '<div class="ecst-action-text">';
			$button = '';
			if ( 'applied' === $state ) {
				/* translators: 1: how many products, 2: a hover effect and frame such as "Lighten · No frame". */
				$html  .= '<b>' . esc_html( sprintf( _n( '%1$d product now uses %2$s.', '%1$d products now use %2$s.', (int) $done['changed'], 'wp-easycart' ), (int) $done['changed'], $look ) ) . '</b>';
				$html  .= '<span>' . esc_html__( 'Each product’s own hover effect and frame was replaced. Undo puts back the ones not changed since.', 'wp-easycart' ) . '</span>';
				$button = '<button type="button" class="ecv2-btn" data-eclk-all="undo" data-batch="' . esc_attr( $done['batch'] ) . '">' . esc_html__( 'Undo', 'wp-easycart' ) . '</button>';
			} elseif ( 'undone' === $state ) {
				/* translators: %d: how many products. */
				$html .= '<b>' . esc_html( sprintf( _n( '%d product has its own look again.', '%d products have their own look again.', (int) $done['restored'], 'wp-easycart' ), (int) $done['restored'] ) ) . '</b>';
				if ( ! empty( $done['kept'] ) ) {
					/* translators: %d: how many products. */
					$html .= '<span>' . esc_html( sprintf( _n( '%d was changed again since, so it was left as it is.', '%d were changed again since, so they were left as they are.', (int) $done['kept'], 'wp-easycart' ), (int) $done['kept'] ) ) . '</span>';
				}
			} elseif ( $counts['other'] > 0 ) {
				/* translators: 1: products looking otherwise, 2: all products. */
				$html .= '<b>' . esc_html( sprintf( _n( '%1$d of %2$d product has its own hover effect or frame.', '%1$d of %2$d products have their own hover effect or frame.', $counts['total'], 'wp-easycart' ), $counts['other'], $counts['total'] ) ) . '</b>';
				/* translators: %s: a hover effect and frame such as "Lighten · No frame". */
				$html .= '<span>' . esc_html( sprintf( __( 'New products start with %s. Use it on every product to make your store cards match.', 'wp-easycart' ), $look ) ) . '</span>';
				if ( self::can_use_on_all() ) {
					/* translators: %d: how many products. */
					$button = '<button type="button" class="ecv2-btn" data-eclk-all="ask" data-count="' . esc_attr( $counts['other'] ) . '">' . esc_html( sprintf( _n( 'Use on %d product', 'Use on %d products', $counts['other'], 'wp-easycart' ), $counts['other'] ) ) . '</button>';
				}
			} elseif ( $counts['total'] > 0 ) {
				/* translators: %s: a hover effect and frame such as "Lighten · No frame". */
				$html .= '<b>' . esc_html( sprintf( __( 'Every product uses %s.', 'wp-easycart' ), $look ) ) . '</b>';
				$html .= '<span>' . esc_html__( 'New products start with it too.', 'wp-easycart' ) . '</span>';
			} else {
				/* translators: %s: a hover effect and frame such as "Lighten · No frame". */
				$html .= '<b>' . esc_html( sprintf( __( 'Your products will start with %s.', 'wp-easycart' ), $look ) ) . '</b>';
			}
			$html .= '</div>';
			if ( '' !== $button ) {
				$html .= '<div class="eclk-all-actions">' . $button . '</div>';
			}
			/* Asked in the row before anything changes. */
			if ( '' === $state && $counts['other'] > 0 && self::can_use_on_all() ) {
				$html .= '<div class="eclk-all-ask" id="eclk_all_ask" role="group" aria-labelledby="eclk_all_ask_text" hidden>';
				/* translators: 1: how many products, 2: a hover effect and frame such as "Lighten · No frame". */
				$html .= '<p id="eclk_all_ask_text">' . esc_html( sprintf( _n( 'Give %1$d product %2$s in place of its own?', 'Give %1$d products %2$s in place of their own?', $counts['other'], 'wp-easycart' ), $counts['other'], $look ) ) . '</p>';
				/* translators: %d: how many products. */
				$html .= '<button type="button" class="ecv2-btn ecv2-btn-primary" data-eclk-all="apply">' . esc_html( sprintf( _n( 'Use on %d product', 'Use on %d products', $counts['other'], 'wp-easycart' ), $counts['other'] ) ) . '</button> ';
				$html .= '<button type="button" class="ecv2-btn" data-eclk-all="cancel">' . esc_html__( 'Cancel', 'wp-easycart' ) . '</button>';
				$html .= '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Filter wp_easycart_settings_save_reply: the row as it stands once the store's hover effect or frame is saved.
		 *
		 * @param array  $reply Save reply.
		 * @param string $slug  Page.
		 * @param array  $keys  Saved keys.
		 * @return array
		 */
		public static function save_reply( $reply, $slug, $keys ) {
			if ( 'design' === $slug && array_intersect( array( 'ec_option_default_product_image_hover_type', 'ec_option_default_product_image_effect_type' ), (array) $keys ) ) {
				$reply['card_look'] = self::store_look_html();
			}
			return $reply;
		}

		/**
		 * AJAX ecv2_card_look: do apply ( every product takes the store's look, kept in Recent changes ) | undo ( batch ).
		 */
		public static function ajax_store_look() {
			ecv2_card_look_guard();
			$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_card_look_guard() checks the nonce.
			if ( 'undo' === $do ) {
				global $wpdb;
				$batch = isset( $_POST['batch'] ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['batch'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_card_look_guard() checks the nonce.
				$kind  = '' !== $batch && class_exists( 'wp_easycart_settings_history' ) ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT kind FROM ec_settings_history WHERE batch_id = %s LIMIT 1', $batch ) ) : '';
				if ( 'product_look' !== $kind ) {
					wp_send_json_error( array( 'message' => __( 'There is nothing to undo.', 'wp-easycart' ) ) );
				}
				self::$last_restore = array(
					'restored' => 0,
					'kept'     => 0,
				);
				$result             = wp_easycart_settings_history::undo( $batch );
				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
				}
				if ( empty( $result['undone'] ) ) {
					$why = ! empty( $result['skipped'] ) ? reset( $result['skipped'] ) : __( 'Nothing could be put back.', 'wp-easycart' );
					wp_send_json_error( array( 'message' => $why ) );
				}
				wp_send_json_success(
					array(
						'message' => __( 'Put back.', 'wp-easycart' ),
						'html'    => self::store_look_html( array_merge( array( 'state' => 'undone' ), self::$last_restore ) ),
					)
				);
			}
			if ( 'apply' !== $do ) {
				wp_send_json_error( array( 'message' => __( 'Unknown request.', 'wp-easycart' ) ) );
			}
			$done  = wp_easycart_product_badge::use_store_look();
			$batch = '';
			if ( $done['changed'] > 0 && class_exists( 'wp_easycart_settings_history' ) ) {
				wp_easycart_settings_history::note(
					array(
						'kind'     => 'product_look',
						'page'     => 'design',
						'key'      => 'products:look',
						'label'    => __( 'Every product’s hover effect and frame', 'wp-easycart' ),
						'old'      => $done['before'],
						'new'      => array(
							'hover' => $done['hover'],
							'frame' => $done['frame'],
						),
						'old_text' => __( 'Each product’s own', 'wp-easycart' ),
						'new_text' => self::look_words( $done['hover'], $done['frame'] ),
					)
				);
				$batch = wp_easycart_settings_history::commit( 'settings' );
			}
			/* translators: %d: how many products. */
			$message = sprintf( _n( '%d product updated.', '%d products updated.', $done['changed'], 'wp-easycart' ), $done['changed'] );
			wp_send_json_success(
				array(
					'message' => $message,
					'html'    => self::store_look_html(
						'' !== $batch ? array(
							'state'   => 'applied',
							'changed' => $done['changed'],
							'batch'   => $batch,
						) : array()
					),
				)
			);
		}

		/**
		 * What the last undo put back ( for the row's words ).
		 *
		 * @var array
		 */
		private static $last_restore = array(
			'restored' => 0,
			'kept'     => 0,
		);

		/**
		 * Filter wp_easycart_settings_history_undo_product_look: every product still showing the look it was given gets its own back.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param object        $row    History row.
		 * @return true|WP_Error
		 */
		public static function undo_look( $result, $row ) {
			if ( 'products:look' !== (string) $row->setting_key ) {
				return $result;
			}
			$old    = json_decode( (string) $row->old_value, true );
			$new    = json_decode( (string) $row->new_value, true );
			$before = is_array( $old ) && isset( $old['v'] ) && is_array( $old['v'] ) ? $old['v'] : null;
			$given  = is_array( $new ) && isset( $new['v'] ) && is_array( $new['v'] ) ? $new['v'] : null;
			if ( null === $before || null === $given || ! isset( $given['hover'], $given['frame'] ) ) {
				return new WP_Error( 'kind', __( 'This change cannot be undone here.', 'wp-easycart' ) );
			}
			$done               = wp_easycart_product_badge::restore_look( $before, (int) $given['hover'], (string) $given['frame'] );
			self::$last_restore = $done;
			if ( 0 === $done['restored'] && $done['kept'] > 0 ) {
				return new WP_Error( 'changed', __( 'Every product was changed again since.', 'wp-easycart' ) );
			}
			return true;
		}

		/**
		 * The script and styles on the product editor.
		 */
		public static function enqueue() {
			if ( ! class_exists( 'wp_easycart_admin_product_photo_check' ) || 'edit' !== wp_easycart_admin_product_photo_check::screen() ) {
				return;
			}
			wp_enqueue_style( 'wp-easycart-product-badge-v2', plugins_url( 'wp-easycart/admin/css/product-badge-v2.css', EC_PLUGIN_DIRECTORY ), array(), EC_CURRENT_VERSION );
			wp_enqueue_script( 'wp-easycart-product-badge-v2', plugins_url( 'wp-easycart/admin/js/product-badge-v2.js', EC_PLUGIN_DIRECTORY ), array( 'jquery' ), EC_CURRENT_VERSION, true );
		}

		/**
		 * Whether shoppers see the Modern storefront ( WP EasyCart 6.1 answers; the product design plan PR 3 ): its cards draw the badge's
		 * words ( and the product's own colors ), and every card's hover effect and frame are the design's, so the Classic card look gives
		 * way to a note.
		 *
		 * @return bool
		 */
		public static function modern() {
			/**
			 * Whether the store shows the Modern storefront, for the product editor's Design section.
			 *
			 * @since 6.0.9
			 * @param bool $modern No.
			 */
			return (bool) apply_filters( 'wp_easycart_admin_product_badge_modern', false );
		}

		/**
		 * The Modern card the note and the live card follow: its hover effect and frame ( photo | zoom | lift | none, plain | border |
		 * raised ), their words, the badge's colors in the design ( the store's look ) and where the store changes them.
		 *
		 * @return array hover, frame, hover_name, frame_name, bg, fg, url.
		 */
		public static function modern_card() {
			$card = array(
				'hover'      => 'photo',
				'frame'      => 'plain',
				'hover_name' => '',
				'frame_name' => '',
				'bg'         => '#FFFFFF',
				'fg'         => '#1E2420',
				'url'        => '',
			);
			/**
			 * The Modern card the product editor's Design section describes and draws.
			 *
			 * @since 6.0.9
			 * @param array $card hover, frame, hover_name, frame_name, bg, fg ( #RRGGBB ), url.
			 */
			$card = array_merge( $card, (array) apply_filters( 'wp_easycart_admin_product_badge_modern_card', $card ) );
			foreach ( array( 'bg', 'fg' ) as $key ) {
				$clean        = wp_easycart_product_badge::clean_color( $card[ $key ] );
				$card[ $key ] = '' !== $clean ? $clean : ( 'bg' === $key ? '#FFFFFF' : '#1E2420' );
			}
			$card['hover'] = in_array( $card['hover'], array( 'photo', 'zoom', 'lift', 'none' ), true ) ? $card['hover'] : 'photo';
			$card['frame'] = in_array( $card['frame'], array( 'plain', 'border', 'raised' ), true ) ? $card['frame'] : 'plain';
			return $card;
		}

		/**
		 * The words the section and its script use.
		 *
		 * @return array
		 */
		public static function text() {
			return array(
				/* translators: %d: how many products use the badge. */
				'used'          => __( 'On %d products', 'wp-easycart' ),
				'used_one'      => __( 'On 1 product', 'wp-easycart' ),
				'count_none'    => __( 'Short reads best: up to about 20 characters', 'wp-easycart' ),
				/* translators: %d: characters typed. */
				'count'         => __( '%d of about 20 characters', 'wp-easycart' ),
				/* translators: %d: characters typed. */
				'count_long'    => __( '%d characters: a long badge covers the picture', 'wp-easycart' ),
				'store_look'    => __( 'Black with white words, as your store cards draw a badge.', 'wp-easycart' ),
				'store_modern'  => __( 'Your storefront design’s badge colors.', 'wp-easycart' ),
				'readable'      => __( 'Easy to read', 'wp-easycart' ),
				'hard'          => __( 'Hard to read', 'wp-easycart' ),
				'use_black'     => __( 'Use black words', 'wp-easycart' ),
				'use_white'     => __( 'Use white words', 'wp-easycart' ),
				'not_color'     => __( 'Use a color such as #B91C1C.', 'wp-easycart' ),
				'classy'        => __( 'Text only sits on the picture itself, in the words’ color: pick one that reads on the photo.', 'wp-easycart' ),
				/* translators: %s: the badge's words. */
				'summary_badge' => __( 'Badge: %s', 'wp-easycart' ),
				/* translators: %s: the badge's words. */
				'summary_off'   => __( 'Badge hidden: %s', 'wp-easycart' ),
				'summary_none'  => __( 'No badge', 'wp-easycart' ),
				/* translators: %s: a hover effect. */
				'as_store'      => __( '%s, as your store', 'wp-easycart' ),
				/* translators: %s: a badge shape. */
				'shape_sum'     => __( '%s badge', 'wp-easycart' ),
				'no_frame'      => __( 'No frame', 'wp-easycart' ),
				/* translators: %s: a frame. */
				'frame_sum'     => __( '%s frame', 'wp-easycart' ),
				/* translators: %s: a hover effect such as Flip. */
				'needs_photo'   => __( '%s shows the product’s second photo, and it has only one, so its card stays still.', 'wp-easycart' ),
				'pv_hint'       => __( 'Point at or focus the card to see its hover effect.', 'wp-easycart' ),
				'pv_still'      => __( 'This effect needs a second photo: the card stays still.', 'wp-easycart' ),
				'no_title'      => __( 'Product name', 'wp-easycart' ),
			);
		}

		/**
		 * The badge shapes ( tag_type ) with their words.
		 *
		 * @return array id => label.
		 */
		public static function shapes() {
			return array(
				1 => __( 'Round', 'wp-easycart' ),
				2 => __( 'Square', 'wp-easycart' ),
				3 => __( 'Diagonal', 'wp-easycart' ),
				4 => __( 'Text only', 'wp-easycart' ),
			);
		}

		/**
		 * The hover effects ( image_hover_type ) with their words, in the order they are offered.
		 *
		 * @return array id => label.
		 */
		public static function hovers() {
			$labels = array(
				'lighten'   => __( 'Lighten', 'wp-easycart' ),
				'brighten'  => __( 'Brighten', 'wp-easycart' ),
				'grey'      => __( 'Grey to color', 'wp-easycart' ),
				'grow'      => __( 'Grow', 'wp-easycart' ),
				'shrink'    => __( 'Shrink', 'wp-easycart' ),
				'crossfade' => __( 'Crossfade', 'wp-easycart' ),
				'flip'      => __( 'Flip', 'wp-easycart' ),
				'slide'     => __( 'Slide', 'wp-easycart' ),
				'flipbook'  => __( 'Flipbook', 'wp-easycart' ),
				'none'      => __( 'None', 'wp-easycart' ),
			);
			$out    = array();
			foreach ( wp_easycart_product_badge::HOVERS as $id => $key ) {
				$out[ $id ] = $labels[ $key ];
			}
			return $out;
		}

		/**
		 * The picture frames ( image_effect_type ) with their words.
		 *
		 * @return array key => label.
		 */
		public static function frames() {
			return array(
				'none'   => __( 'None', 'wp-easycart' ),
				'border' => __( 'Border', 'wp-easycart' ),
				'shadow' => __( 'Shadow', 'wp-easycart' ),
			);
		}

		/**
		 * Badge ideas, leaving out words the store already uses.
		 *
		 * @param array  $in_use The store's badges ( wp_easycart_product_badge::in_use() ).
		 * @param string $own    The product's own words.
		 * @return array Words.
		 */
		public static function ideas( $in_use, $own = '' ) {
			$taken = array( strtolower( trim( (string) $own ) ) );
			foreach ( $in_use as $row ) {
				$taken[] = strtolower( $row['text'] );
				$taken[] = strtolower( $row['label'] );
			}
			$ideas = array(
				__( 'New', 'wp-easycart' ),
				__( 'Best seller', 'wp-easycart' ),
				__( 'Limited edition', 'wp-easycart' ),
				__( 'Back soon', 'wp-easycart' ),
				__( 'Handmade', 'wp-easycart' ),
				__( 'Gift idea', 'wp-easycart' ),
			);
			/**
			 * The badge ideas the product editor offers.
			 *
			 * @since 6.0.9
			 * @param array $ideas Words.
			 */
			$ideas = (array) apply_filters( 'wp_easycart_admin_product_badge_ideas', $ideas );
			$out   = array();
			foreach ( $ideas as $idea ) {
				$idea = trim( (string) $idea );
				if ( '' !== $idea && ! in_array( strtolower( $idea ), $taken, true ) ) {
					$out[] = $idea;
				}
			}
			return array_slice( $out, 0, 6 );
		}

		/**
		 * What the script reads.
		 *
		 * @param object $product The product.
		 * @return array
		 */
		public static function config( $product ) {
			$main = wp_easycart_product_badge::clean_color( get_option( 'ec_option_details_main_color', '' ) );
			if ( '' === $main ) {
				$main = '#222222';
			}
			$shape  = wp_easycart_product_badge::clean_shape( isset( $product->tag_type ) ? $product->tag_type : 0 );
			$modern = self::modern() ? self::modern_card() : null;
			return array(
				/* the Modern card ( 6.1 ): its hover and frame drawn with the live card's own classes */
				'modern'       => $modern ? array(
					'hover' => self::MODERN_HOVER[ $modern['hover'] ],
					'frame' => self::MODERN_FRAME[ $modern['frame'] ],
					'bg'    => $modern['bg'],
					'fg'    => $modern['fg'],
				) : false,
				'shape'        => $shape > 0 ? $shape : wp_easycart_product_badge::default_shape(),
				'store_hover'  => wp_easycart_product_badge::store_hover(),
				'store_frame'  => wp_easycart_product_badge::store_frame(),
				'second_photo' => array_map( 'intval', wp_easycart_product_badge::SECOND_PHOTO ),
				'hovers'       => wp_easycart_product_badge::HOVERS,
				'hover_names'  => self::hovers(),
				'shape_names'  => self::shapes(),
				'frame_names'  => self::frames(),
				'main'         => $main,
				'main_fg'      => wp_easycart_product_badge::ratio( $main, '#000000' ) >= wp_easycart_product_badge::ratio( $main, '#FFFFFF' ) ? '#000000' : '#FFFFFF',
				'classic_bg'   => wp_easycart_product_badge::CLASSIC_BG,
				'classic_fg'   => wp_easycart_product_badge::CLASSIC_FG,
				'target'       => wp_easycart_product_badge::TARGET,
				'short'        => self::SHORT,
				'text'         => self::text(),
			);
		}

		/**
		 * A tile's drawing.
		 *
		 * @param string $kind shape | hover | frame.
		 * @param string $key  The tile.
		 * @return string SVG.
		 */
		public static function icon( $kind, $key ) {
			$draw = array(
				'shape' => array(
					'round'    => '<circle cx="20" cy="14" r="10" fill="currentColor"/>',
					'square'   => '<rect x="7" y="8" width="26" height="12" rx="1" fill="currentColor"/>',
					'diagonal' => '<rect x="3" y="3" width="34" height="22" rx="2" fill="none" stroke="currentColor" stroke-opacity=".35"/><path d="M15 3h9l13 13v9z" fill="currentColor"/>',
					'classy'   => '<text x="20" y="19" text-anchor="middle" font-family="Georgia, serif" font-style="italic" font-weight="700" font-size="13" fill="currentColor">Aa</text>',
				),
				'hover' => array(
					'lighten'   => '<rect x="8" y="4" width="24" height="20" rx="3" fill="currentColor" fill-opacity=".35"/>',
					'brighten'  => '<circle cx="20" cy="14" r="5" fill="currentColor"/><path d="M20 3v4M20 21v4M9 14h4M27 14h4" stroke="currentColor" stroke-width="2"/>',
					'grey'      => '<rect x="8" y="4" width="12" height="20" fill="currentColor" fill-opacity=".35"/><rect x="20" y="4" width="12" height="20" fill="currentColor"/>',
					'grow'      => '<rect x="13" y="9" width="14" height="10" fill="none" stroke="currentColor" stroke-dasharray="2 2"/><rect x="7" y="4" width="26" height="20" fill="none" stroke="currentColor" stroke-width="2"/>',
					'shrink'    => '<rect x="7" y="4" width="26" height="20" fill="none" stroke="currentColor" stroke-dasharray="2 2"/><rect x="13" y="9" width="14" height="10" fill="none" stroke="currentColor" stroke-width="2"/>',
					'crossfade' => '<rect x="6" y="4" width="20" height="17" fill="currentColor" fill-opacity=".35"/><rect x="14" y="7" width="20" height="17" fill="currentColor" fill-opacity=".85"/>',
					'flip'      => '<path d="M20 3v22" stroke="currentColor" stroke-dasharray="2 2"/><path d="M8 6l10 2v12L8 22z" fill="currentColor" fill-opacity=".45"/><path d="M32 6l-10 2v12l10 2z" fill="currentColor"/>',
					'slide'     => '<rect x="4" y="5" width="18" height="18" fill="currentColor" fill-opacity=".35"/><rect x="18" y="5" width="18" height="18" fill="currentColor"/>',
					'flipbook'  => '<rect x="10" y="3" width="20" height="22" fill="currentColor" fill-opacity=".35"/><rect x="10" y="12" width="20" height="13" fill="currentColor"/>',
					'none'      => '<rect x="8" y="4" width="24" height="20" rx="3" fill="none" stroke="currentColor" stroke-width="2"/>',
				),
				'frame' => array(
					'none'   => '<rect x="8" y="4" width="24" height="20" rx="2" fill="currentColor" fill-opacity=".12"/>',
					'border' => '<rect x="8" y="4" width="24" height="20" rx="2" fill="currentColor" fill-opacity=".12" stroke="currentColor" stroke-width="2"/>',
					'shadow' => '<rect x="11" y="8" width="24" height="18" rx="2" fill="currentColor" fill-opacity=".3"/><rect x="8" y="4" width="24" height="20" rx="2" fill="currentColor" fill-opacity=".12"/>',
				),
			);
			if ( ! isset( $draw[ $kind ][ $key ] ) ) {
				return '';
			}
			return '<svg class="eclk-tile-art" width="40" height="28" viewBox="0 0 40 28" aria-hidden="true" focusable="false">' . $draw[ $kind ][ $key ] . '</svg>';
		}

		/**
		 * A group of tiles ( a radio group ).
		 *
		 * @param string $kind     shape | hover | frame.
		 * @param string $label_id The group's label element.
		 * @param array  $choices  value => label.
		 * @param string $current  The value chosen.
		 * @param array  $marks    value => chip words ( the store's choice ).
		 * @return string HTML.
		 */
		private static function tiles( $kind, $label_id, $choices, $current, $marks = array() ) {
			$keys = array(
				'shape' => wp_easycart_product_badge::SHAPES,
				'hover' => wp_easycart_product_badge::HOVERS,
			);
			$html = '<div class="eclk-tiles" role="radiogroup" aria-labelledby="' . esc_attr( $label_id ) . '" data-eclk-tiles="' . esc_attr( $kind ) . '">';
			$any  = false;
			foreach ( $choices as $value => $label ) {
				if ( (string) $value === (string) $current ) {
					$any = true;
				}
			}
			$first = true;
			foreach ( $choices as $value => $label ) {
				$on    = (string) $value === (string) $current;
				$art   = isset( $keys[ $kind ][ $value ] ) ? $keys[ $kind ][ $value ] : (string) $value;
				$tab   = $on || ( ! $any && $first );
				$first = false;
				$need  = 'hover' === $kind && in_array( (int) $value, wp_easycart_product_badge::SECOND_PHOTO, true );
				$html .= '<button type="button" class="eclk-tile" role="radio" aria-checked="' . ( $on ? 'true' : 'false' ) . '" tabindex="' . ( $tab ? '0' : '-1' ) . '" data-eclk-tile="' . esc_attr( $kind ) . '" data-value="' . esc_attr( $value ) . '"' . ( $need ? ' data-eclk-needs-photo="1"' : '' ) . '>';
				if ( isset( $marks[ $value ] ) ) {
					$html .= '<span class="eclk-tile-mark">' . esc_html( $marks[ $value ] ) . '</span>';
				}
				$html .= self::icon( $kind, $art ) . '<span class="eclk-tile-label">' . esc_html( $label ) . '</span>';
				if ( $need ) {
					$html .= '<span class="eclk-tile-need" hidden>' . esc_html__( 'Needs a second photo', 'wp-easycart' ) . '</span>';
				}
				$html .= '</button>';
			}
			return $html . '</div>';
		}

		/**
		 * The section's body ( the editor has opened the tags card ).
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 */
		public static function print_body( $editor ) {
			$p      = $editor->product;
			$text   = isset( $p->tag_text ) ? wp_unslash( (string) $p->tag_text ) : '';
			$shape  = wp_easycart_product_badge::clean_shape( isset( $p->tag_type ) ? $p->tag_type : 0 );
			$bg     = wp_easycart_product_badge::clean_color( isset( $p->tag_bg_color ) ? $p->tag_bg_color : '' );
			$fg     = wp_easycart_product_badge::clean_color( isset( $p->tag_text_color ) ? $p->tag_text_color : '' );
			$hover  = wp_easycart_product_badge::clean_hover( isset( $p->image_hover_type ) ? $p->image_hover_type : 3 );
			$frame  = wp_easycart_product_badge::clean_frame( isset( $p->image_effect_type ) ? $p->image_effect_type : 'none' );
			$own    = ( '' !== $bg || '' !== $fg );
			$in_use = wp_easycart_product_badge::in_use( isset( $p->product_id ) ? (int) $p->product_id : 0 );
			$ideas  = self::ideas( $in_use, $text );
			$t      = self::text();
			$cfg    = self::config( $p );
			$shown  = '' !== trim( $text ) && $shape > 0;
			$hidden = '' !== trim( $text ) && 0 === $shape;
			$modern = self::modern() ? self::modern_card() : null;

			echo '<div class="eclk" id="eclk">';
			echo '<script type="application/json" id="eclk_data">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
			echo '<div class="eclk-cols"><div class="eclk-main">';

			/* The badge. */
			echo '<div class="eclk-group" id="eclk_badge">';
			echo '<div class="eclk-group-head"><h4 class="eclk-group-title" id="eclk_badge_title">' . esc_html__( 'Badge on its card', 'wp-easycart' ) . '</h4>';
			echo $editor->tip_v2( __( 'A word or two over the product’s picture on store cards, such as New or Best seller. Your store page, the Elementor widgets and the product page’s badges all show it.', 'wp-easycart' ), __( 'About the badge', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip_v2() escapes its parts.
			echo '</div>';
			echo '<label class="eclk-label" for="tag_text">' . esc_html__( 'Words', 'wp-easycart' ) . '</label>';
			echo '<input type="text" class="ecdv2-input eclk-words" id="tag_text" name="tag_text" maxlength="255" autocomplete="off" value="' . esc_attr( $text ) . '" placeholder="' . esc_attr__( 'e.g. New', 'wp-easycart' ) . '" aria-describedby="eclk_count" />';
			echo '<input type="hidden" data-ecdv2-sec="tags" id="tag_type" name="tag_type" value="' . esc_attr( $shape ) . '" />';
			$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
			if ( 0 === $len ) {
				$count = $t['count_none'];
			} else {
				$count = sprintf( $len > self::SHORT ? $t['count_long'] : $t['count'], $len );
			}
			echo '<div class="eclk-count-row"><span class="eclk-count' . ( $len > self::SHORT ? ' is-long' : '' ) . '" id="eclk_count">' . esc_html( $count ) . '</span>';
			echo '<button type="button" class="eclk-link" id="eclk_clear"' . ( '' === $text ? ' hidden' : '' ) . '>' . esc_html__( 'Remove the badge', 'wp-easycart' ) . '</button></div>';
			$hidden_words = $modern ? __( 'Hidden: this badge is switched off, so shoppers don’t see these words.', 'wp-easycart' ) : __( 'Hidden: no badge shape is chosen, so shoppers don’t see these words.', 'wp-easycart' );
			echo '<div class="eclk-hidden-note" id="eclk_hidden" role="status"' . ( $hidden ? '' : ' hidden' ) . '><span class="dashicons dashicons-hidden" aria-hidden="true"></span><span>' . esc_html( $hidden_words ) . '</span> <button type="button" class="ecv2-btn ecv2-btn-sm" id="eclk_show">' . esc_html__( 'Show it', 'wp-easycart' ) . '</button></div>';

			if ( ! empty( $in_use ) ) {
				echo '<div class="eclk-chips" role="group" aria-label="' . esc_attr__( 'Badges your store uses', 'wp-easycart' ) . '"><span class="eclk-chips-title">' . esc_html__( 'In your store', 'wp-easycart' ) . '</span>';
				foreach ( $in_use as $row ) {
					$used = 1 === (int) $row['count'] ? $t['used_one'] : sprintf( $t['used'], (int) $row['count'] );
					echo '<button type="button" class="eclk-chip" data-eclk-word="' . esc_attr( $row['text'] ) . '" aria-pressed="' . ( $row['text'] === $text ? 'true' : 'false' ) . '" title="' . esc_attr( $used ) . '">' . esc_html( $row['label'] ) . ' <span class="eclk-chip-count" aria-hidden="true">' . esc_html( (int) $row['count'] ) . '</span><span class="screen-reader-text">, ' . esc_html( $used ) . '</span></button>';
				}
				echo '</div>';
			}
			if ( ! empty( $ideas ) ) {
				echo '<div class="eclk-chips" role="group" aria-label="' . esc_attr__( 'Badge ideas', 'wp-easycart' ) . '"><span class="eclk-chips-title">' . esc_html__( 'Ideas', 'wp-easycart' ) . '</span>';
				foreach ( $ideas as $idea ) {
					echo '<button type="button" class="eclk-chip" data-eclk-word="' . esc_attr( $idea ) . '" aria-pressed="' . ( $idea === $text ? 'true' : 'false' ) . '">' . esc_html( $idea ) . '</button>';
				}
				echo '</div>';
			}

			/* Colours. */
			echo '<div class="eclk-colors-block">';
			echo '<span class="eclk-label" id="eclk_colors_label">' . esc_html__( 'Colors', 'wp-easycart' ) . '</span>';
			echo '<div class="eclk-seg" role="group" aria-labelledby="eclk_colors_label">';
			echo '<button type="button" class="eclk-seg-btn" id="eclk_col_store" data-eclk-colors="store" aria-pressed="' . ( $own ? 'false' : 'true' ) . '">' . esc_html__( 'Your store’s look', 'wp-easycart' ) . '</button>';
			echo '<button type="button" class="eclk-seg-btn" id="eclk_col_own" data-eclk-colors="own" aria-pressed="' . ( $own ? 'true' : 'false' ) . '">' . esc_html__( 'Its own colors', 'wp-easycart' ) . '</button>';
			echo '</div>';
			echo '<div class="eclk-colors" id="eclk_colors"' . ( $own ? '' : ' hidden' ) . '>';
			foreach ( array(
				'tag_bg_color'   => array( __( 'Badge', 'wp-easycart' ), $bg, $cfg['classic_bg'] ),
				'tag_text_color' => array( __( 'Words', 'wp-easycart' ), $fg, $cfg['classic_fg'] ),
			) as $id => $field ) {
				echo '<div class="eclk-color"><label class="eclk-label" for="' . esc_attr( $id ) . '">' . esc_html( $field[0] ) . '</label><div class="eclk-color-row">';
				echo '<input type="color" class="eclk-swatch" data-ecdv2-sec="" data-eclk-swatch="' . esc_attr( $id ) . '" value="' . esc_attr( strtolower( '' !== $field[1] ? $field[1] : $field[2] ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: Badge or Words. */ __( 'Pick a color: %s', 'wp-easycart' ), $field[0] ) ) . '" />';
				echo '<input type="text" class="ecdv2-input eclk-hex" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $field[1] ) . '" maxlength="7" spellcheck="false" autocomplete="off" placeholder="' . esc_attr( $field[2] ) . '" />';
				echo '</div></div>';
			}
			echo '</div>';
			echo '<p class="eclk-contrast" id="eclk_contrast" role="status"></p>';
			echo '</div>';
			echo '</div>'; /* the badge */

			/* On the Modern storefront ( 6.1 ) every card's hover effect and frame are the design's: a note in place of the Classic card look. */
			if ( $modern ) {
				self::print_modern_note( $modern, $hover, $frame );
			} else {
				self::print_classic_look( $editor, $cfg, $t, $shape, $hover, $frame );
			}

			/* An extension's own Design fields. */
			ob_start();
			$keep                 = array( $editor->print_only, $editor->print_except );
			$editor->print_only   = false;
			$editor->print_except = self::KNOWN;
			do_action( 'wp_easycart_admin_product_details_tags_fields' );
			list( $editor->print_only, $editor->print_except ) = $keep;
			$more = trim( (string) ob_get_clean() );
			if ( '' !== $more ) {
				echo '<div class="eclk-more">' . $more . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the editor's own field printers escape their parts.
			}
			echo '</div>'; /* main */

			/* The card, live. */
			$colors = wp_easycart_product_badge::colors( $bg, $fg );
			if ( $modern ) {
				$colors     = '' !== $bg ? $colors : array(
					'bg' => $modern['bg'],
					'fg' => $modern['fg'],
				);
				$card_class = 'eclk-card is-modern eclk-h-' . self::MODERN_HOVER[ $modern['hover'] ] . ' eclk-f-' . self::MODERN_FRAME[ $modern['frame'] ];
				$badge      = 'eclk-b eclk-bm';
			} else {
				$card_class = 'eclk-card eclk-h-' . wp_easycart_product_badge::HOVERS[ $hover ] . ' eclk-f-' . $frame;
				$badge      = 'eclk-b eclk-b' . ( $shape > 0 ? $shape : 1 );
			}
			echo '<div class="eclk-pv" id="eclk_pv"><div class="eclk-pv-title">' . esc_html__( 'On a store card', 'wp-easycart' ) . '</div>';
			echo '<div class="' . esc_attr( $card_class ) . '" id="eclk_card" tabindex="0" role="group" aria-label="' . esc_attr__( 'Preview of its store card: point at it or focus it to see the hover effect', 'wp-easycart' ) . '">';
			echo '<div class="eclk-card-img"><div class="eclk-ph eclk-ph1" id="eclk_ph1"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></div><div class="eclk-ph eclk-ph2" id="eclk_ph2"></div>';
			echo '<div class="eclk-card-badge" id="eclk_pv_badge"' . ( $shown ? '' : ' hidden' ) . '><span class="' . esc_attr( $badge ) . '" style="' . esc_attr( 'background:' . $colors['bg'] . ';color:' . $colors['fg'] ) . '">' . esc_html( wp_easycart_product_badge::display_text( $text ) ) . '</span></div>';
			echo '</div>';
			echo '<div class="eclk-card-text"><span class="eclk-card-name" id="eclk_pv_name">' . esc_html( isset( $p->title ) ? wp_unslash( $p->title ) : '' ) . '</span><span class="eclk-card-price" id="eclk_pv_price"></span></div>';
			echo '</div>';
			echo '<p class="eclk-pv-note" id="eclk_pv_note">' . esc_html( $t['pv_hint'] ) . '</p>';
			echo '</div>';

			echo '</div></div>'; /* .eclk-cols, .eclk */
		}

		/**
		 * On the Modern storefront: the hover effect and frame every card has, and where to change them. The product's own Classic choices
		 * stay as they were ( hidden fields: a store that goes back to Classic finds them ).
		 *
		 * @param array  $card  modern_card().
		 * @param int    $hover The product's Classic hover effect.
		 * @param string $frame Its Classic frame.
		 */
		private static function print_modern_note( $card, $hover, $frame ) {
			echo '<input type="hidden" data-ecdv2-sec="tags" id="image_hover_type" name="image_hover_type" value="' . esc_attr( $hover ) . '" />';
			echo '<input type="hidden" data-ecdv2-sec="tags" id="image_effect_type" name="image_effect_type" value="' . esc_attr( $frame ) . '" />';
			$now = array_filter( array( (string) $card['hover_name'], (string) $card['frame_name'] ) );
			echo '<div class="eclk-modern" id="eclk_modern" role="note">';
			echo '<span class="dashicons dashicons-art" aria-hidden="true"></span>';
			echo '<div class="eclk-modern-text"><b>' . esc_html__( 'Every card’s hover effect and frame are set once for the whole store', 'wp-easycart' ) . '</b>';
			echo '<span>' . esc_html__( 'Your store shows the Modern storefront: change them in the Store Designer, under Product card.', 'wp-easycart' ) . '</span>';
			if ( $now ) {
				/* translators: %s: the card's hover effect and frame, such as Zoom in · Border. */
				echo '<span class="eclk-modern-now">' . esc_html( sprintf( __( 'Now: %s', 'wp-easycart' ), implode( ' · ', $now ) ) ) . '</span>';
			}
			echo '</div>';
			if ( '' !== (string) $card['url'] ) {
				echo '<a class="ecv2-btn ecv2-btn-sm" href="' . esc_url( $card['url'] ) . '">' . esc_html__( 'Open the Store Designer', 'wp-easycart' ) . '</a>';
			}
			echo '</div>';
		}

		/**
		 * The Classic card look: the badge's shape, the hover effect and the frame, folded.
		 *
		 * @param wp_easycart_admin_details_products_v2 $editor The editor.
		 * @param array                                 $cfg    config().
		 * @param array                                 $t      text().
		 * @param int                                   $shape  The badge's shape.
		 * @param int                                   $hover  The hover effect.
		 * @param string                                $frame  The frame.
		 */
		private static function print_classic_look( $editor, $cfg, $t, $shape, $hover, $frame ) {
			$store_hover = wp_easycart_product_badge::store_hover();
			$store_frame = wp_easycart_product_badge::store_frame();
			$shape_names = self::shapes();
			$hover_names = self::hovers();
			$frame_names = self::frames();
			$sum         = array(
				sprintf( $t['shape_sum'], $shape_names[ $shape > 0 ? $shape : $cfg['shape'] ] ),
				$hover === $store_hover ? sprintf( $t['as_store'], $hover_names[ $hover ] ) : $hover_names[ $hover ],
				'none' === $frame ? $t['no_frame'] : sprintf( $t['frame_sum'], $frame_names[ $frame ] ),
			);
			echo '<details class="eclk-fold" id="eclk_classic">';
			echo '<summary class="eclk-fold-summary"><span class="eclk-fold-title">' . esc_html__( 'Classic card look', 'wp-easycart' ) . '</span><span class="eclk-fold-sum" id="eclk_classic_sum">' . esc_html( implode( ' · ', $sum ) ) . '</span></summary>';
			echo '<div class="eclk-fold-body">';
			echo '<p class="eclk-fold-hint">' . esc_html__( 'How its card looks on your store page. The Elementor shop widgets have settings of their own for these.', 'wp-easycart' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-settings&subpage=design&highlight=ec_option_default_product_image_hover_type' ) ) . '">' . esc_html__( 'Your store’s choice for new products', 'wp-easycart' ) . '</a></p>';
			echo '<input type="hidden" data-ecdv2-sec="tags" id="image_hover_type" name="image_hover_type" value="' . esc_attr( $hover ) . '" />';
			echo '<input type="hidden" data-ecdv2-sec="tags" id="image_effect_type" name="image_effect_type" value="' . esc_attr( $frame ) . '" />';

			echo '<div class="eclk-tiles-block"><span class="eclk-label" id="eclk_shape_label">' . esc_html__( 'Badge shape', 'wp-easycart' ) . '</span>';
			echo self::tiles( 'shape', 'eclk_shape_label', $shape_names, $shape > 0 ? $shape : $cfg['shape'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tiles() escapes its parts.
			echo '</div>';

			echo '<div class="eclk-tiles-block"><span class="eclk-label-row"><span class="eclk-label" id="eclk_hover_label">' . esc_html__( 'When the pointer is over its picture', 'wp-easycart' ) . '</span>';
			echo $editor->tip_v2( __( 'Shoppers on a phone or tablet don’t see it. Flip, Crossfade, Slide and Flipbook show the product’s second photo.', 'wp-easycart' ), __( 'About hover effects', 'wp-easycart' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tip_v2() escapes its parts.
			echo '</span>';
			echo self::tiles( 'hover', 'eclk_hover_label', $hover_names, $hover, array( $store_hover => __( 'Your store', 'wp-easycart' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tiles() escapes its parts.
			echo '<div class="eclk-photo-note" id="eclk_photo_note" role="status" hidden><span class="dashicons dashicons-format-gallery" aria-hidden="true"></span><span id="eclk_photo_note_text"></span> <button type="button" class="ecv2-btn ecv2-btn-sm" id="eclk_add_photo">' . esc_html__( 'Add a photo', 'wp-easycart' ) . '</button></div>';
			echo '</div>';

			echo '<div class="eclk-tiles-block"><span class="eclk-label" id="eclk_frame_label">' . esc_html__( 'Frame around its picture', 'wp-easycart' ) . '</span>';
			echo self::tiles( 'frame', 'eclk_frame_label', $frame_names, $frame, array( $store_frame => __( 'Your store', 'wp-easycart' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tiles() escapes its parts.
			echo '</div>';
			echo '</div></details>';
		}
	}

endif;

if ( ! function_exists( 'ecv2_card_look_guard' ) ) {
	/**
	 * Settings › Design's Use on all products ( AJAX ecv2_card_look ): who changes Settings › Design, with the row's nonce.
	 */
	function ecv2_card_look_guard() {
		if ( ! wp_easycart_admin_product_badge::can_use_on_all() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'wp-easycart' ) ), 403 );
		}
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wp-easycart-ecv2-card-look' ) ) {
			wp_send_json_error( array( 'message' => __( 'This page has expired. Reload it and try again.', 'wp-easycart' ) ), 403 );
		}
	}
}

wp_easycart_admin_product_badge::init();
