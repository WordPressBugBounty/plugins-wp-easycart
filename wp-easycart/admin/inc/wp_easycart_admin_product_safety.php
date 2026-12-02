<?php
/**
 * EU product safety details in the admin ( 6.0.6, wp_easycart_product_safety ): the manufacturer editor's "Product safety ( EU )" card,
 * the product editor's card in the Storefront section, and the manufacturer's health line. Free.
 *
 * The manufacturer editor posts its card's fields with the rest of the page ( catalog-editor-lite-v2.js collects every [data-field] ),
 * so ecv2_manufacturer_save() hands them to save_manufacturer(). The product editor's card is section product_safety: its inputs carry
 * data-ecdv2-sec, products-details-v2.js's payload posts them to ec_admin_ajax_save_product_details_product_safety ( ajax_save_product() ).
 *
 * @package wp-easycart
 * @since 6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_product_safety' ) ) :

	/**
	 * The product safety admin.
	 */
	class wp_easycart_admin_product_safety {

		/** The manufacturer editor's fields ( data-field => wp_easycart_product_safety::MAKER_COLUMNS field ). */
		const MAKER_FIELDS = array(
			'safety_address'     => 'address',
			'safety_country'     => 'country',
			'safety_email'       => 'email',
			'safety_website'     => 'website',
			'safety_rep_name'    => 'rep_name',
			'safety_rep_address' => 'rep_address',
			'safety_rep_email'   => 'rep_email',
		);

		/** Hooks. */
		public static function init() {
			add_action( 'wp_ajax_ec_admin_ajax_save_product_details_product_safety', array( __CLASS__, 'ajax_save_product' ) );
			add_action( 'wp_ajax_ecv2_product_safety_state', array( __CLASS__, 'ajax_state' ) );
		}

		/**
		 * The countries, ISO code => name, in the store's own order ( Settings › Countries & Regions, as checkout lists them;
		 * 6.0.9: they were A to Z ).
		 *
		 * @return array
		 */
		public static function countries() {
			global $wpdb;
			$out = array();
			foreach ( (array) $wpdb->get_results( 'SELECT iso2_cnt, name_cnt FROM ec_country ORDER BY sort_order ASC, name_cnt ASC' ) as $row ) {
				$code = strtoupper( (string) $row->iso2_cnt );
				if ( 2 === strlen( $code ) ) {
					$out[ $code ] = wp_easycart_language()->convert_text( (string) $row->name_cnt );
				}
			}
			return $out;
		}

		/**
		 * Where the details show, in a sentence ( the setting and what automatic decided ).
		 *
		 * @return string
		 */
		public static function where_text() {
			$setting = wp_easycart_product_safety::setting();
			if ( 'hide' === $setting ) {
				return __( 'Product pages do not show them: Settings › Products has them switched off.', 'wp-easycart' );
			}
			if ( 'show' === $setting ) {
				return __( 'Product pages show them in a Product safety tab ( Settings › Products ).', 'wp-easycart' );
			}
			return wp_easycart_product_safety::applies()
				? __( 'Product pages show them in a Product safety tab, because your store sells in the EU.', 'wp-easycart' )
				: __( 'Product pages show them once your store sells in the EU ( or turn them on in Settings › Products ).', 'wp-easycart' );
		}

		/**
		 * A textarea in the manufacturer editor's look.
		 *
		 * @param string $id    Element id.
		 * @param string $field data-field.
		 * @param string $value Value.
		 * @return string
		 */
		private static function lite_textarea( $id, $field, $value ) {
			return '<textarea class="ecv2-input" id="' . esc_attr( $id ) . '" data-field="' . esc_attr( $field ) . '" rows="3" data-track>' . esc_textarea( $value ) . '</textarea>';
		}

		/**
		 * The manufacturer editor's card.
		 *
		 * @param object $m The ec_manufacturer row.
		 */
		public static function print_manufacturer_card( $m ) {
			if ( ! wp_easycart_product_safety::ready() || ! is_object( $m ) ) {
				return;
			}
			$val     = function ( $column ) use ( $m ) {
				return isset( $m->$column ) ? wp_unslash( (string) $m->$column ) : '';
			};
			$country = strtoupper( $val( 'contact_country' ) );
			/* 6.0.9: searchable ( catalog-editor-lite-v2.js turns [data-eclite-search] into a select2 box ). */
			$select = '<select class="ecv2-input" id="eclite_safety_country" data-field="safety_country" data-track data-eclite-search="1"><option value="">' . esc_html__( 'Choose a country', 'wp-easycart' ) . '</option>';
			foreach ( self::countries() as $code => $name ) {
				$select .= '<option value="' . esc_attr( $code ) . '"' . selected( $country, $code, false ) . '>' . esc_html( $name ) . '</option>';
			}
			$select .= '</select>';
			ecv2_lite_card_open( 'mfv2-safety', __( 'Product safety ( EU )', 'wp-easycart' ), __( 'Shoppers in the EU see who made a product and how to reach them ( GPSR ). Enter it once here for every product of this manufacturer.', 'wp-easycart' ) );
			echo '<p class="ecdv2-field-desc">' . esc_html( self::where_text() ) . '</p>';
			echo '<div class="ecdv2-grid">';
			ecv2_lite_field( 'eclite_safety_address', __( 'Postal address', 'wp-easycart' ), self::lite_textarea( 'eclite_safety_address', 'safety_address', $val( 'contact_address' ) ), '', __( 'The registered or trading address, as on the product or its packaging.', 'wp-easycart' ), true );
			ecv2_lite_field( 'eclite_safety_country', __( 'Country', 'wp-easycart' ), $select, '', __( 'A manufacturer outside the EU needs a responsible person in the EU.', 'wp-easycart' ) );
			ecv2_lite_field( 'eclite_safety_email', __( 'Email', 'wp-easycart' ), ecv2_lite_text( 'eclite_safety_email', 'safety_email', $val( 'contact_email' ), 'safety@example.com', 'type="email"' ) );
			ecv2_lite_field( 'eclite_safety_website', __( 'Website', 'wp-easycart' ), ecv2_lite_text( 'eclite_safety_website', 'safety_website', $val( 'website' ), 'https://' ), __( 'Optional', 'wp-easycart' ) );
			echo '</div>';
			echo '<h3 class="ecdv2-subgroup-title">' . esc_html__( 'Responsible person in the EU', 'wp-easycart' ) . '</h3>';
			echo '<p class="ecdv2-field-desc">' . esc_html__( 'Needed when the manufacturer is not in the EU: the importer or the person it named. A product can name a different one in its own editor.', 'wp-easycart' ) . '</p>';
			echo '<div class="ecdv2-grid">';
			ecv2_lite_field( 'eclite_safety_rep_name', __( 'Name', 'wp-easycart' ), ecv2_lite_text( 'eclite_safety_rep_name', 'safety_rep_name', $val( 'eu_rep_name' ) ) );
			ecv2_lite_field( 'eclite_safety_rep_email', __( 'Email', 'wp-easycart' ), ecv2_lite_text( 'eclite_safety_rep_email', 'safety_rep_email', $val( 'eu_rep_email' ), '', 'type="email"' ) );
			ecv2_lite_field( 'eclite_safety_rep_address', __( 'Postal address', 'wp-easycart' ), self::lite_textarea( 'eclite_safety_rep_address', 'safety_rep_address', $val( 'eu_rep_address' ) ), '', '', true );
			echo '</div>';
			ecv2_lite_card_close();
		}

		/**
		 * Save the manufacturer editor's card ( only the fields it posted ).
		 *
		 * @param int   $id   Manufacturer.
		 * @param array $data The editor's fields.
		 */
		public static function save_manufacturer( $id, $data ) {
			if ( ! is_array( $data ) ) {
				return;
			}
			$fields = array();
			foreach ( self::MAKER_FIELDS as $posted => $field ) {
				if ( array_key_exists( $posted, $data ) ) {
					$fields[ $field ] = $data[ $posted ];
				}
			}
			wp_easycart_product_safety::save_maker( $id, $fields ); /* 6.0.7: the cleaning lives in core ( wp_easycart_catalog_writer uses it too ) */
		}

		/**
		 * The manufacturer's health line, while product pages show the details.
		 *
		 * @param object $m The ec_manufacturer row.
		 * @return array|null ok, label.
		 */
		public static function manufacturer_health( $m ) {
			if ( ! wp_easycart_product_safety::ready() || ! wp_easycart_product_safety::applies() || ! is_object( $m ) ) {
				return null;
			}
			$maker   = wp_easycart_product_safety::maker( (int) $m->manufacturer_id );
			$missing = array();
			if ( $maker ) {
				if ( '' === $maker['address'] ) {
					$missing[] = __( 'postal address', 'wp-easycart' );
				}
				if ( '' === $maker['email'] && '' === $maker['website'] ) {
					$missing[] = __( 'email', 'wp-easycart' );
				}
				$in_eu = '' !== $maker['country'] && in_array( $maker['country'], wp_easycart_product_safety::eu_countries(), true );
				if ( ! $in_eu && '' === $maker['rep_name'] ) {
					$missing[] = __( 'responsible person in the EU', 'wp-easycart' );
				}
			}
			return array(
				'ok'    => ! $missing,
				/* translators: %s: what is missing, e.g. "postal address, email". */
				'label' => $missing ? sprintf( __( 'Product safety: add the %s', 'wp-easycart' ), implode( ', ', $missing ) ) : __( 'Product safety details complete', 'wp-easycart' ),
			);
		}

		/**
		 * Words for what a product's details still lack ( wp_easycart_product_safety::missing() keys ).
		 *
		 * @param array $missing Keys.
		 * @return array Plain text.
		 */
		public static function missing_words( $missing ) {
			$words = array(
				'maker'         => __( 'a manufacturer ( Organization, in the summary column )', 'wp-easycart' ),
				'maker_address' => __( 'the manufacturer\'s postal address', 'wp-easycart' ),
				'maker_email'   => __( 'the manufacturer\'s email or website', 'wp-easycart' ),
				'rep'           => __( 'a responsible person in the EU ( the manufacturer is not in the EU, or its country is not given )', 'wp-easycart' ),
				'rep_address'   => __( 'the responsible person\'s postal address', 'wp-easycart' ),
				'rep_email'     => __( 'the responsible person\'s email', 'wp-easycart' ),
			);
			$out   = array();
			foreach ( (array) $missing as $key ) {
				if ( isset( $words[ $key ] ) ) {
					$out[] = $words[ $key ];
				}
			}
			return $out;
		}

		/**
		 * 6.0.9: the product card's state, as the editor shows it ( `$with`: the manufacturer chosen, this product's responsible
		 * person as typed; nothing = as saved ). Missing: what is missing, each fix as a button beside it ( Choose a manufacturer goes
		 * to the summary column's field, Edit <manufacturer> opens its Product safety card in a new tab, Name one for this product opens
		 * this card's own responsible person ). Complete: a check with where the manufacturer's details come from.
		 *
		 * @since 6.0.9
		 * @param int   $product_id Product.
		 * @param array $with       Optional. manufacturer_id, rep ( name, address, email ).
		 * @return string HTML.
		 */
		public static function state_html( $product_id, $with = array() ) {
			$row = wp_easycart_product_safety::product_row( $product_id );
			if ( ! $row ) {
				return '';
			}
			$maker_id = isset( $with['manufacturer_id'] ) ? (int) $with['manufacturer_id'] : (int) $row['manufacturer_id'];
			$rep      = isset( $with['rep'] ) ? wp_easycart_product_safety::clean_rep( $with['rep'] ) : $row['rep'];
			$own_rep  = (bool) array_filter( $rep, 'strlen' );
			$maker    = wp_easycart_product_safety::maker( $maker_id );
			$missing  = wp_easycart_product_safety::missing(
				$product_id,
				array(
					'manufacturer_id' => $maker_id,
					'rep'             => $rep,
				)
			);
			$edit_url = $maker ? admin_url( 'admin.php?page=wp-easycart-products&subpage=manufacturers&ec_admin_form_action=edit&manufacturer_id=' . $maker_id . '#mfv2-safety' ) : '';
			$new_tab  = '<span class="screen-reader-text"> ' . esc_html__( '( opens in a new tab )', 'wp-easycart' ) . '</span>';
			if ( ! $missing ) {
				if ( ! $maker ) {
					return '';
				}
				$out  = '<div class="ecdv2-safety-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><p>';
				$out .= '<strong>' . esc_html__( 'Complete.', 'wp-easycart' ) . '</strong> ';
				/* translators: %s: the manufacturer's name. */
				$out .= esc_html( sprintf( __( 'The manufacturer\'s address and contact come from %s.', 'wp-easycart' ), $maker['name'] ) );
				$out .= ' <a href="' . esc_url( $edit_url ) . '" target="_blank" rel="noopener" data-ecdv2-safety-key="maker">' . esc_html__( 'Edit the manufacturer', 'wp-easycart' ) . $new_tab . '</a></p></div>';
				return $out;
			}
			$items     = array();
			$maker_fix = false;
			$rep_fix   = '';
			foreach ( $missing as $key ) {
				switch ( $key ) {
					case 'maker':
						$items[] = __( 'A manufacturer, so shoppers see who made the product', 'wp-easycart' );
						break;
					case 'maker_address':
						$items[]   = __( 'The manufacturer\'s postal address', 'wp-easycart' );
						$maker_fix = true;
						break;
					case 'maker_email':
						$items[]   = __( 'The manufacturer\'s email or website', 'wp-easycart' );
						$maker_fix = true;
						break;
					case 'rep':
						$countries = '' !== $maker['country'] ? self::countries() : array();
						$items[]   = '' === $maker['country']
							? __( 'The manufacturer\'s country, or a responsible person in the EU', 'wp-easycart' )
							/* translators: %s: the manufacturer's country. */
							: sprintf( __( 'A responsible person in the EU, since the manufacturer is in %s', 'wp-easycart' ), isset( $countries[ $maker['country'] ] ) ? $countries[ $maker['country'] ] : $maker['country'] );
						/* The product's own responsible person, once any of it is typed, replaces the manufacturer's ( missing() ). */
						$maker_fix = $maker_fix || ! $own_rep || '' === $maker['country'];
						$rep_fix   = $own_rep ? 'finish' : 'name';
						break;
					case 'rep_address':
					case 'rep_email':
						$items[] = 'rep_address' === $key ? __( 'The responsible person\'s postal address', 'wp-easycart' ) : __( 'The responsible person\'s email', 'wp-easycart' );
						if ( $own_rep ) {
							$rep_fix = 'finish';
						} else {
							$maker_fix = true;
						}
						break;
				}
			}
			$out  = '<div class="ecdv2-safety-missing" role="note">';
			$out .= '<p class="ecdv2-safety-missing-head"><span class="dashicons dashicons-warning" aria-hidden="true"></span><strong>' . esc_html__( 'Still missing', 'wp-easycart' ) . '</strong></p>';
			$out .= '<ul class="ecdv2-safety-missing-list">';
			foreach ( $items as $item ) {
				$out .= '<li>' . esc_html( $item ) . '</li>';
			}
			$out .= '</ul><div class="ecdv2-safety-fixes">';
			if ( in_array( 'maker', $missing, true ) ) {
				$out .= '<button type="button" class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" data-ecdv2-go="side" data-ecdv2-field="manufacturer_id" data-ecdv2-safety-key="choose">' . esc_html__( 'Choose a manufacturer', 'wp-easycart' ) . '</button>';
			}
			if ( $maker_fix && $maker ) {
				/* translators: %s: the manufacturer's name. */
				$out .= '<a class="ecv2-btn ecv2-btn-sm ecv2-btn-primary" href="' . esc_url( $edit_url ) . '" target="_blank" rel="noopener" data-ecdv2-safety-key="maker">' . esc_html( sprintf( __( 'Edit %s', 'wp-easycart' ), $maker['name'] ) ) . ' <span class="dashicons dashicons-external" aria-hidden="true"></span>' . $new_tab . '</a>';
			}
			if ( 'name' === $rep_fix ) {
				$out .= '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecdv2-safety-rep="1" data-ecdv2-safety-key="rep">' . esc_html__( 'Or name one for this product only', 'wp-easycart' ) . '</button>';
			} elseif ( 'finish' === $rep_fix ) {
				$out .= '<button type="button" class="ecv2-btn ecv2-btn-sm" data-ecdv2-safety-rep="1" data-ecdv2-safety-key="rep">' . esc_html__( 'Finish this product\'s responsible person', 'wp-easycart' ) . '</button>';
			}
			if ( $maker_fix && $maker ) {
				$out .= '<span class="ecdv2-safety-hint">' . esc_html__( 'This updates when you come back to this tab.', 'wp-easycart' ) . '</span>';
			}
			$out .= '</div></div>';
			return $out;
		}

		/**
		 * AJAX ecv2_product_safety_state ( the product editor's nonce ): the card's state for the manufacturer chosen and this product's
		 * responsible person as typed, before a save.
		 *
		 * @since 6.0.9
		 */
		public static function ajax_state() {
			ecv2_product_editor_guard();
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
			if ( ! $product_id || ! wp_easycart_product_safety::ready() ) {
				wp_send_json_error( array( 'message' => __( 'Save the product first.', 'wp-easycart' ) ) );
			}
			wp_easycart_product_safety::forget();
			$with = array(
				'rep' => array(
					'name'    => isset( $_POST['rep_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rep_name'] ) ) : '',
					'address' => isset( $_POST['rep_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rep_address'] ) ) : '',
					'email'   => isset( $_POST['rep_email'] ) ? sanitize_email( wp_unslash( $_POST['rep_email'] ) ) : '',
				),
			);
			if ( isset( $_POST['manufacturer_id'] ) ) {
				$with['manufacturer_id'] = (int) $_POST['manufacturer_id'];
			}
			wp_send_json_success( array( 'html' => self::state_html( $product_id, $with ) ) );
		}

		/**
		 * The product editor's card ( Storefront section, products already saved ).
		 *
		 * @param object $editor The product editor ( wp_easycart_admin_details_products_v2 ).
		 */
		public static function print_product_card( $editor ) {
			$product = isset( $editor->product ) ? $editor->product : null;
			if ( ! wp_easycart_product_safety::ready() || ! $product || empty( $product->product_id ) ) {
				return;
			}
			$product_id = (int) $product->product_id;
			wp_easycart_product_safety::forget();
			$row = wp_easycart_product_safety::product_row( $product_id );
			$rep = $row ? $row['rep'] : wp_easycart_product_safety::clean_rep( array() );
			$own = '' !== $rep['name'] || '' !== $rep['address'] || '' !== $rep['email'];
			$sec = ' data-ecdv2-sec="product_safety"';
			$editor->section_open( 'product_safety', __( 'Product safety ( EU )', 'wp-easycart' ), __( 'Warnings and who answers for this product in the EU ( GPSR )', 'wp-easycart' ) );
			echo '<div class="ecdv2-safety" id="ecdv2_safety" data-product="' . (int) $product_id . '">';
			echo '<p class="ecdv2-field-desc">' . esc_html( self::where_text() ) . '</p>';
			/* 6.0.9: drawn again as the manufacturer or this product's responsible person changes ( products-details-v2.js bind_safety() ). */
			echo '<div id="ecdv2_safety_state" aria-live="polite">' . self::state_html( $product_id ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- state_html() escapes as it builds.
			echo '<div class="ecdv2-field ecdv2-field-full"><label class="ecdv2-label" for="ecdv2_safety_warnings">' . esc_html__( 'Warnings and safety information', 'wp-easycart' ) . '</label>';
			echo '<textarea id="ecdv2_safety_warnings" name="ecdv2_safety_warnings" rows="4"' . $sec . '>' . esc_textarea( $row ? $row['warnings'] : '' ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sec is a static attribute literal.
			echo '<span class="ecdv2-field-desc">' . esc_html__( 'As on the product or its label, in your shoppers\' language: age limits, how to use it safely, what to keep it away from.', 'wp-easycart' ) . '</span></div>';
			echo '<details class="ecdv2-safety-rep"' . ( $own ? ' open' : '' ) . '><summary>' . esc_html__( 'A different responsible person in the EU for this product', 'wp-easycart' ) . '</summary>';
			echo '<p class="ecdv2-field-desc">' . esc_html__( 'Leave these empty to show the manufacturer\'s.', 'wp-easycart' ) . '</p>';
			echo '<div class="ecdv2-grid">';
			echo '<div class="ecdv2-field"><label class="ecdv2-label" for="ecdv2_safety_rep_name">' . esc_html__( 'Name', 'wp-easycart' ) . '</label><input type="text" id="ecdv2_safety_rep_name" name="ecdv2_safety_rep_name" value="' . esc_attr( $rep['name'] ) . '"' . $sec . ' /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sec is a static attribute literal.
			echo '<div class="ecdv2-field"><label class="ecdv2-label" for="ecdv2_safety_rep_email">' . esc_html__( 'Email', 'wp-easycart' ) . '</label><input type="email" id="ecdv2_safety_rep_email" name="ecdv2_safety_rep_email" value="' . esc_attr( $rep['email'] ) . '"' . $sec . ' /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sec is a static attribute literal.
			echo '<div class="ecdv2-field ecdv2-field-full"><label class="ecdv2-label" for="ecdv2_safety_rep_address">' . esc_html__( 'Postal address', 'wp-easycart' ) . '</label><textarea id="ecdv2_safety_rep_address" name="ecdv2_safety_rep_address" rows="3"' . $sec . '>' . esc_textarea( $rep['address'] ) . '</textarea></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sec is a static attribute literal.
			echo '</div></details>';
			echo '</div>';
			$editor->section_close();
		}

		/**
		 * AJAX ec_admin_ajax_save_product_details_product_safety: the product editor's card.
		 */
		public static function ajax_save_product() {
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- EasyCart's own roles register this capability.
				wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ), 403 );
			}
			if ( ! isset( $_POST['wp_easycart_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_easycart_nonce'] ) ), 'wp-easycart-product-details' ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wp-easycart' ) ), 403 );
			}
			global $wpdb;
			$product_id = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
			if ( ! $product_id || ! wp_easycart_product_safety::ready() || ! $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ec_product WHERE product_id = %d', $product_id ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Save the product first.', 'wp-easycart' ) ), 400 );
			}
			$update = array();
			if ( isset( $_POST['warnings'] ) ) {
				$update['safety_warnings'] = sanitize_textarea_field( wp_unslash( $_POST['warnings'] ) );
			}
			if ( isset( $_POST['rep_name'] ) || isset( $_POST['rep_address'] ) || isset( $_POST['rep_email'] ) ) {
				$rep                  = wp_easycart_product_safety::clean_rep(
					array(
						'name'    => isset( $_POST['rep_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rep_name'] ) ) : '',
						'address' => isset( $_POST['rep_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rep_address'] ) ) : '',
						'email'   => isset( $_POST['rep_email'] ) ? sanitize_email( wp_unslash( $_POST['rep_email'] ) ) : '',
					)
				);
				$update['safety_rep'] = array_filter( $rep, 'strlen' ) ? (string) wp_json_encode( $rep ) : '';
			}
			if ( $update ) {
				$wpdb->update( 'ec_product', $update, array( 'product_id' => $product_id ) );
			}
			wp_easycart_product_safety::forget();
			if ( class_exists( 'wp_easycart_product_writer' ) ) {
				wp_easycart_product_writer::updated( $product_id );
			}
			if ( class_exists( 'ec_db' ) && method_exists( 'ec_db', 'product_cache_changed' ) ) {
				ec_db::product_cache_changed();
			}
			wp_send_json_success(
				array(
					'message' => __( 'Saved', 'wp-easycart' ),
					'missing' => self::missing_words( wp_easycart_product_safety::missing( $product_id ) ),
				)
			);
		}
	}

	wp_easycart_admin_product_safety::init();

endif;
