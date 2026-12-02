<?php
/**
 * WP EasyCart admin — the product editor's "Lowest price in the last 30 days" card ( 6.0.5 ).
 *
 * Under the Price card in Pricing, while the store shows the figure ( wp_easycart_price_history::enabled() ): what shoppers see under
 * the reduced price, and, for a reduction that began before WP EasyCart kept price history ( no earlier price on record ), a form to
 * enter the lowest price charged in the 30 days before it and the day it began ( wp_easycart_price_history::set_prior(), AJAX
 * ecv2_product_prior_price ). The card saves on its own: it records history, not a product field, so it never waits for Save.
 * 6.0.8 ( Matt: the warning looked as if it would never go away ): the form says what it filled in, shows the note shoppers will see
 * as the price is typed, saves with "Save and show the note", and Not now folds it to one line for this sale ( AJAX
 * ecv2_product_prior_price_aside, option ASIDE: product id => the price and compare-at price it was put aside at, so a new sale asks
 * again ).
 *
 * @package WP_EasyCart
 * @since   6.0.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_price_history' ) ) :

	/**
	 * The product editor's price history card.
	 */
	class wp_easycart_admin_price_history {

		/**
		 * Option: sales whose missing price was put aside ( Not now ), product id => signature().
		 *
		 * @since 6.0.8
		 */
		const ASIDE = 'wp_easycart_prior_price_aside';

		/**
		 * The most products ASIDE keeps ( the newest ).
		 *
		 * @since 6.0.8
		 */
		const ASIDE_MAX = 500;

		/**
		 * Hooks.
		 */
		public static function init() {
			add_action( 'wp_ajax_ecv2_product_prior_price', array( __CLASS__, 'ajax_save' ) );
			add_action( 'wp_ajax_ecv2_product_prior_price_aside', array( __CLASS__, 'ajax_aside' ) );
		}

		/**
		 * Whether the card shows: the store shows the figure and keeps a price history.
		 *
		 * @return bool
		 */
		public static function available() {
			return class_exists( 'wp_easycart_price_history' ) && method_exists( 'wp_easycart_price_history', 'set_prior' ) && wp_easycart_price_history::ready() && wp_easycart_price_history::enabled();
		}

		/**
		 * The product's figure as shoppers see it.
		 *
		 * @param int $product_id Product.
		 * @return array reduced, prior ( float|null ), text, start ( Y-m-d, site time: when the current price began ), price, list;
		 *               6.0.5: offer ( the price a running offer takes it to, or false ), offer_text ( the note while it runs: the lowest
		 *               price of the 30 days before today, as the product page counts an offer ).
		 */
		public static function state( $product_id ) {
			global $wpdb;
			$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, manufacturer_id, price, list_price FROM ec_product WHERE product_id = %d', (int) $product_id ) );
			$price   = $row ? (float) $row->price : 0;
			$list    = $row ? (float) $row->list_price : 0;
			$reduced = $row && $list > $price && $price > 0;
			$prior   = $reduced ? wp_easycart_price_history::prior_price( (int) $product_id ) : null;
			$latest  = wp_easycart_price_history::latest( (int) $product_id );
			$start   = $latest ? get_date_from_gmt( (string) $latest->recorded_at, 'Y-m-d' ) : current_time( 'Y-m-d' );
			$offer   = $row ? self::offer_price( $row ) : false;
			$now     = ( false !== $offer ) ? wp_easycart_price_history::prior_price( (int) $product_id, true ) : null;
			return array(
				'reduced'    => $reduced,
				'prior'      => $prior,
				'text'       => ( null === $prior ) ? '' : wp_easycart_price_history::note_text( $prior ),
				'start'      => $start,
				'price'      => $price,
				'list'       => $list,
				'offer'      => $offer,
				'offer_text' => ( null === $now ) ? '' : wp_easycart_price_history::note_text( $now ),
			);
		}

		/**
		 * The price a running offer takes the product to on its product page ( WP EasyCart PRO's Offers preview, as the page asks it:
		 * the price and the compare-at price ), or false. Offers for some customers only ( a role ) follow the person viewing.
		 *
		 * @since 6.0.5
		 * @param object $row ec_product row ( product_id, manufacturer_id, price, list_price ).
		 * @return float|false
		 */
		public static function offer_price( $row ) {
			$price = (float) $row->price;
			if ( $price <= 0 || ! function_exists( 'wp_easycart_offers_active' ) || ! wp_easycart_offers_active() || ! class_exists( 'ec_offer_display' ) || ! method_exists( 'ec_offer_display', 'get_product_price_preview' ) ) {
				return false;
			}
			$preview = ec_offer_display::get_product_price_preview( (int) $row->product_id, (int) $row->manufacturer_id, $price, (float) $row->list_price );
			return ( false !== $preview && is_numeric( $preview ) && (float) $preview < $price - 0.000001 ) ? (float) $preview : false;
		}

		/**
		 * The sale a Not now belongs to: the price and the compare-at price. Another sale asks again.
		 *
		 * @since 6.0.8
		 * @param array $state state().
		 * @return string
		 */
		public static function signature( $state ) {
			return number_format( (float) $state['price'], 3, '.', '' ) . '|' . number_format( (float) $state['list'], 3, '.', '' );
		}

		/**
		 * Was this sale's missing price put aside ( Not now )?
		 *
		 * @since 6.0.8
		 * @param int   $product_id Product.
		 * @param array $state      state().
		 * @return bool
		 */
		public static function is_aside( $product_id, $state ) {
			$aside = get_option( self::ASIDE, array() );
			return is_array( $aside ) && isset( $aside[ (int) $product_id ] ) && self::signature( $state ) === (string) $aside[ (int) $product_id ];
		}

		/**
		 * Put a sale's missing price aside ( only a product on sale ), or bring it back.
		 *
		 * @since 6.0.8
		 * @param int  $product_id Product.
		 * @param bool $aside      Put aside ( false brings it back ).
		 */
		public static function set_aside( $product_id, $aside ) {
			$product_id = (int) $product_id;
			$list       = get_option( self::ASIDE, array() );
			$list       = is_array( $list ) ? $list : array();
			$had        = isset( $list[ $product_id ] );
			unset( $list[ $product_id ] );
			if ( $aside ) {
				$state = self::state( $product_id );
				if ( $state['reduced'] ) {
					$list[ $product_id ] = self::signature( $state );
					if ( count( $list ) > self::ASIDE_MAX ) {
						$list = array_slice( $list, -self::ASIDE_MAX, null, true );
					}
				}
			} elseif ( ! $had ) {
				return;
			}
			if ( $list ) {
				update_option( self::ASIDE, $list, false );
			} else {
				delete_option( self::ASIDE );
			}
		}

		/**
		 * The note's words with [price] in place of the amount ( phrase product_details_prior_price, as note_text() reads it ).
		 *
		 * @since 6.0.8
		 * @return string Plain text.
		 */
		public static function note_words() {
			$words = function_exists( 'wp_easycart_language' ) ? (string) wp_easycart_language()->get_text( 'product_details', 'product_details_prior_price' ) : '';
			if ( '' === trim( wp_strip_all_tags( $words ) ) ) {
				$words = 'Lowest price in the last 30 days: [price]';
			}
			$words = html_entity_decode( wp_strip_all_tags( $words ), ENT_QUOTES, 'UTF-8' );
			return ( false !== strpos( $words, '[price]' ) ) ? $words : $words . ' [price]';
		}

		/**
		 * The card's body ( redrawn after a save ).
		 *
		 * @param int $product_id Product.
		 * @return string HTML.
		 */
		public static function body_html( $product_id ) {
			$state = self::state( $product_id );
			$html  = '';
			/* 6.0.5 ( Matt ): while an offer lowers the price, the product page strikes the price before the offer and counts the 30
			   days back from today ( wp_easycart_price_history::strike_before_offer() ), so the figure differs from the sale's own. */
			if ( false !== $state['offer'] ) {
				$money = isset( $GLOBALS['currency'] ) && is_object( $GLOBALS['currency'] ) ? $GLOBALS['currency']->get_currency_display( $state['offer'], false ) : number_format_i18n( $state['offer'], 2 );
				$html .= '<p class="ecdv2-prior-status ecdv2-prior-offer">';
				/* translators: %s: the price an offer takes the product to */
				$html .= esc_html( sprintf( __( 'An offer lowers this price to %s now. While it runs, shoppers see the price before the offer crossed out and, under it:', 'wp-easycart' ), html_entity_decode( wp_strip_all_tags( $money ), ENT_QUOTES, 'UTF-8' ) ) );
				$html .= ' <b>' . esc_html( $state['offer_text'] ) . '</b></p>';
				if ( ! $state['reduced'] ) {
					return $html;
				}
			}
			if ( ! $state['reduced'] ) {
				$html .= '<p class="ecdv2-field-desc ecdv2-prior-status">' . esc_html__( 'When the price is lower than the compare-at price, shoppers see the lowest price you charged in the 30 days before the reduction. This product is not reduced now.', 'wp-easycart' ) . '</p>';
				return $html;
			}
			$known = ( null !== $state['prior'] );
			if ( $known ) {
				$html .= '<p class="ecdv2-prior-status" id="ecdv2_prior_status" tabindex="-1">' . ( ( false !== $state['offer'] ) ? esc_html__( 'When the offer ends, shoppers see under the price:', 'wp-easycart' ) : esc_html__( 'Shoppers see under the price:', 'wp-easycart' ) ) . ' <b>' . esc_html( $state['text'] ) . '</b> <button type="button" class="button-link ecdv2-prior-toggle" aria-expanded="false" aria-controls="ecdv2_prior_form">' . esc_html__( 'Change it', 'wp-easycart' ) . '</button></p>';
			} elseif ( self::is_aside( $product_id, $state ) ) {
				/* 6.0.8: put aside ( Not now ) for this sale: one quiet line that brings the form back. */
				$html .= '<p class="ecdv2-prior-status ecdv2-prior-aside" id="ecdv2_prior_status" tabindex="-1"><span>' . esc_html__( 'Shoppers see no lowest-price note on this sale.', 'wp-easycart' ) . '</span> <button type="button" class="button-link ecdv2-prior-back">' . esc_html__( 'Add the price from before the sale', 'wp-easycart' ) . '</button></p>';
				return $html;
			} else {
				$html .= wp_easycart_admin::notice_html(
					'warning',
					__( 'Shoppers don’t see the lowest-price note on this sale yet.', 'wp-easycart' ),
					array(
						'detail'      => __( 'This sale began before WP EasyCart kept a price history. Check the price and the day below, then press Save and show the note.', 'wp-easycart' ),
						'dismissible' => false,
						'class'       => 'ecdv2-prior-missing',
					)
				);
			}
			$value = $known ? (float) $state['prior'] : (float) $state['list'];
			$html .= '<div class="ecdv2-grid ecdv2-prior-form" id="ecdv2_prior_form"' . ( $known ? ' hidden' : '' ) . '>';
			$html .= '<div class="ecdv2-field"><label class="ecdv2-label" for="ecdv2_prior_price_value">' . esc_html__( 'Lowest price in the 30 days before the sale', 'wp-easycart' ) . '</label><input type="number" id="ecdv2_prior_price_value" min="0" step="0.01" inputmode="decimal" value="' . esc_attr( $value > 0 ? (string) $value : '' ) . '"' . ( $known ? '' : ' aria-describedby="ecdv2_prior_price_value_from"' ) . ' />' . ( $known ? '' : '<span class="ecdv2-field-desc" id="ecdv2_prior_price_value_from">' . esc_html__( 'Filled in from the compare-at price.', 'wp-easycart' ) . '</span>' ) . '</div>';
			$html .= '<div class="ecdv2-field"><label class="ecdv2-label" for="ecdv2_prior_price_start">' . esc_html__( 'The sale began on', 'wp-easycart' ) . '</label><input type="date" id="ecdv2_prior_price_start" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '" value="' . esc_attr( $state['start'] ) . '"' . ( $known ? '' : ' aria-describedby="ecdv2_prior_price_start_from"' ) . ' />' . ( $known ? '' : '<span class="ecdv2-field-desc" id="ecdv2_prior_price_start_from">' . esc_html__( 'Filled in with the day WP EasyCart first recorded this price.', 'wp-easycart' ) . '</span>' ) . '</div>';
			/* 6.0.8: the note as shoppers will see it, redrawn as the price is typed ( products-details-v2.js ). */
			$html .= '<div class="ecdv2-field ecdv2-field-full"><p class="ecdv2-prior-preview' . ( $value > 0 ? '' : ' is-empty' ) . '" id="ecdv2_prior_preview" aria-live="off" data-words="' . esc_attr( self::note_words() ) . '" data-empty="' . esc_attr__( 'Enter the price to see the note.', 'wp-easycart' ) . '"><span class="ecdv2-prior-preview-label">' . esc_html__( 'After you save, shoppers see under the price:', 'wp-easycart' ) . '</span> <b class="ecdv2-prior-preview-note">' . esc_html( $value > 0 ? wp_easycart_price_history::note_text( $value ) : __( 'Enter the price to see the note.', 'wp-easycart' ) ) . '</b></p></div>';
			$html .= '<div class="ecdv2-field ecdv2-field-full ecdv2-prior-actions"><button type="button" class="ecv2-btn ecv2-btn-primary ecv2-btn-sm" id="ecdv2_prior_price_save">' . ( $known ? esc_html__( 'Save', 'wp-easycart' ) : esc_html__( 'Save and show the note', 'wp-easycart' ) ) . '</button>';
			if ( ! $known ) {
				$html .= '<button type="button" class="ecv2-btn ecv2-btn-ghost ecv2-btn-sm ecdv2-prior-aside-btn">' . esc_html__( 'Not now', 'wp-easycart' ) . '</button>';
			}
			$html .= '<span class="ecdv2-field-desc ecdv2-prior-msg" role="status" aria-live="polite"></span></div>';
			$html .= '</div>';
			return $html;
		}

		/**
		 * The card, under the Price card ( product-details-v2.php ).
		 *
		 * @param object $product The product.
		 */
		public static function print_card( $product ) {
			if ( ! self::available() || ! is_object( $product ) || empty( $product->product_id ) ) {
				return;
			}
			echo '<div class="ecdv2-card ecdv2-prior-card" id="ecdv2_prior_price_card" data-ecdv2-nodirty data-product-id="' . esc_attr( (int) $product->product_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp-easycart-ecv2-product-editor' ) ) . '" data-saving="' . esc_attr__( 'Saving…', 'wp-easycart' ) . '" data-failed="' . esc_attr__( 'Could not save. Try again.', 'wp-easycart' ) . '">';
			echo '<div class="ecdv2-card-header"><h3 class="ecdv2-card-title">' . esc_html__( 'Lowest price in the last 30 days', 'wp-easycart' ) . '</h3><span class="ecdv2-card-hint">' . esc_html__( 'Shown under a reduced price, as EU price rules ask', 'wp-easycart' ) . '</span></div>';
			echo '<div class="ecdv2-card-body" id="ecdv2_prior_price_body" aria-live="polite">' . self::body_html( (int) $product->product_id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- body_html() escapes every part.
			echo '</div>';
		}

		/**
		 * 6.0.9 ( the Pricing plan, D12 ): the same body under the Price card's preview, folded. The preview draws the note as a line
		 * where shoppers read it; this opens the form for the price before a sale ( open from the start while a sale's note is
		 * missing ). Same ids and attributes as print_card(), so the script and the AJAX are unchanged.
		 *
		 * @since 6.0.9
		 * @param object $product The product.
		 */
		public static function print_inline( $product ) {
			if ( ! self::available() || ! is_object( $product ) || empty( $product->product_id ) ) {
				return;
			}
			$state   = self::state( (int) $product->product_id );
			$missing = $state['reduced'] && null === $state['prior'] && ! self::is_aside( (int) $product->product_id, $state );
			if ( $missing ) {
				$said = __( 'Missing on this sale', 'wp-easycart' );
			} elseif ( ! $state['reduced'] ) {
				$said = __( 'Shown under a reduced price', 'wp-easycart' );
			} else {
				$said = ( null === $state['prior'] ) ? __( 'Not shown on this sale', 'wp-easycart' ) : __( 'Shown on this sale', 'wp-easycart' ); /* put aside ( Not now ), or shown */
			}
			echo '<details class="ecpp-prior" id="ecdv2_prior_price_card" data-ecdv2-nodirty data-product-id="' . esc_attr( (int) $product->product_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp-easycart-ecv2-product-editor' ) ) . '" data-saving="' . esc_attr__( 'Saving…', 'wp-easycart' ) . '" data-failed="' . esc_attr__( 'Could not save. Try again.', 'wp-easycart' ) . '"' . ( $missing ? ' open' : '' ) . '>';
			echo '<summary class="ecpp-prior-head"><span class="ecpp-prior-i" aria-hidden="true">i</span><span class="ecpp-prior-name">' . esc_html__( 'Lowest price in the last 30 days', 'wp-easycart' ) . '</span><span class="ecpp-prior-state' . ( $missing ? ' is-warn' : '' ) . '" id="ecpp_prior_state">' . esc_html( $said ) . '</span></summary>';
			echo '<div class="ecpp-prior-body" id="ecdv2_prior_price_body" aria-live="polite">' . self::body_html( (int) $product->product_id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- body_html() escapes every part.
			echo '</details>';
		}

		/**
		 * AJAX ecv2_product_prior_price: product_id, price, start ( Y-m-d, site time ). Answers the card's body.
		 */
		public static function ajax_save() {
			ecv2_product_editor_guard();
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked it.
			$price      = isset( $_POST['price'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['price'] ) ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked it.
			$day        = isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( $_POST['start'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked it.
			if ( $product_id <= 0 || ! self::available() ) {
				wp_send_json_error( array( 'message' => __( 'This product cannot keep a price history yet.', 'wp-easycart' ) ) );
			}
			if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
				wp_send_json_error( array( 'message' => __( 'Enter the day the sale began.', 'wp-easycart' ) ) );
			}
			$start = strtotime( get_gmt_from_date( $day . ' 00:00:00' ) . ' UTC' );
			if ( current_time( 'Y-m-d' ) === $day ) {
				$start = time();
			}
			$result = wp_easycart_price_history::set_prior( $product_id, $price, (int) $start );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}
			self::set_aside( $product_id, false );
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			wp_send_json_success(
				array(
					'html'    => self::body_html( $product_id ),
					'message' => __( 'Saved to the price history.', 'wp-easycart' ),
				)
			);
		}

		/**
		 * AJAX ecv2_product_prior_price_aside: product_id, aside 1 ( Not now ) | 0 ( bring the form back ). Answers the card's body.
		 *
		 * @since 6.0.8
		 */
		public static function ajax_aside() {
			ecv2_product_editor_guard();
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked it.
			$aside      = isset( $_POST['aside'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['aside'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ecv2_product_editor_guard() checked it.
			if ( $product_id <= 0 || ! self::available() ) {
				wp_send_json_error( array( 'message' => __( 'This product cannot keep a price history yet.', 'wp-easycart' ) ) );
			}
			self::set_aside( $product_id, $aside );
			wp_send_json_success( array( 'html' => self::body_html( $product_id ) ) );
		}
	}

	wp_easycart_admin_price_history::init();

endif;
