<?php
/**
 * WP EasyCart Admin — Option Set editor ( V2 ).
 *
 * Replaces the three legacy pages ( set details → item list → item details )
 * with one screen: details, a choices table editor with live preview, type-aware
 * rules, products using the set, and a safe-delete danger zone.
 *
 * Save is a single AJAX request ( ecv2_option_save ) carrying the set fields and
 * the full choice list; the server diffs against the DB, so removed choices can
 * be reported ( and their stock rows handled ) before anything is written.
 *
 * AJAX: ecv2_option_save, ecv2_option_choice_impact, ecv2_option_usage,
 *       ecv2_option_assign_search, ecv2_option_assign.
 *
 * @since 5.x.x
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_admin_option_editor_v2' ) ) :

	class wp_easycart_admin_option_editor_v2 {

		const NONCE = 'wp-easycart-osv2';

		public $option;
		public $items = array();
		public $meta = array();
		public $usage = array();
		public $usage_total = 0;
		public $stock_rows = 0;
		public $is_pro = false;
		public $locked = false;
		public $docs_link = '';

		public static function is_pro() {
			return ( '' === apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );
		}

		public static function basic_types() {
			return array( 'basic-combo', 'basic-swatch' );
		}

		/**
		 * Variation sets ( Dropdown / Swatch ) are free. Every other type is a modifier ( advanced option
		 * set ), which is a PRO feature: without a licensed PRO a modifier set is shown read-only and can't
		 * be saved, duplicated or assigned to products. Unknown types count as modifiers.
		 *
		 * @since 6.0.0
		 */
		public static function is_modifier_type( $type ) {
			return ! in_array( (string) $type, self::basic_types(), true );
		}

		/** @since 6.0.0 */
		public static function is_locked_type( $type ) {
			return self::is_modifier_type( $type ) && ! self::is_pro();
		}

		/** @since 6.0.0 */
		public static function is_locked_option( $option_id ) {
			if ( self::is_pro() ) {
				return false;
			}
			global $wpdb;
			$type = $wpdb->get_var( $wpdb->prepare( 'SELECT option_type FROM ec_option WHERE option_id = %d', (int) $option_id ) );
			return null !== $type && self::is_modifier_type( $type );
		}

		/**
		 * Merchant-facing reason a modifier set is locked ( no PRO, PRO inactive, license lapsed … ).
		 *
		 * @since 6.0.0
		 */
		public static function lock_message() {
			$label = __( 'Editing modifier option sets and assigning them to products', 'wp-easycart' );
			if ( class_exists( 'wp_easycart_admin_pro_gate' ) ) {
				$gate = wp_easycart_admin_pro_gate::evaluate( array( 'enabled' => self::is_pro() ) );
				$msg  = wp_easycart_admin_pro_gate::message( $gate, $label );
				if ( '' !== $msg ) {
					return $msg;
				}
			}
			return wp_easycart_admin_edition::requires_text( $label, 'pro' );
		}

		public function __construct() {
			$this->is_pro = self::is_pro();
			$this->docs_link = wp_easycart_admin()->helpsystem->print_docs_url( 'products', 'option-sets', 'option-sets' );
		}

		/* ------------------------------------------------------------------ */
		/* Load                                                                */
		/* ------------------------------------------------------------------ */

		public function load( $option_id ) {
			global $wpdb;
			$this->option = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', $option_id ) );
			if ( ! $this->option ) {
				return false;
			}
			$this->locked = ! $this->is_pro && self::is_modifier_type( $this->option->option_type );
			$this->meta = maybe_unserialize( $this->option->option_meta );
			if ( ! is_array( $this->meta ) ) { $this->meta = array(); }
			$this->items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order ASC, optionitem_id ASC', $option_id ) );
			$this->load_usage( $option_id );
			return true;
		}

		private function load_usage( $option_id ) {
			global $wpdb;
			$this->usage_total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_product WHERE option_id_1 = %d OR option_id_2 = %d OR option_id_3 = %d OR option_id_4 = %d OR option_id_5 = %d', $option_id, $option_id, $option_id, $option_id, $option_id ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_option_to_product WHERE option_id = %d', $option_id ) );
			$this->usage = self::usage_rows( $option_id, 8 );
			$ids = array_map( 'intval', wp_list_pluck( $this->items, 'optionitem_id' ) );
			$in  = $ids ? implode( ',', $ids ) : '0';
			$this->stock_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_optionitemquantity WHERE optionitem_id_1 IN ($in) OR optionitem_id_2 IN ($in) OR optionitem_id_3 IN ($in) OR optionitem_id_4 IN ($in) OR optionitem_id_5 IN ($in)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of intval-cast ids built above.
		}

		public static function usage_rows( $option_id, $limit = 8, $offset = 0 ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- wp_easycart_admin_catalog_v2_thumb_select() returns a static column list; all values go through prepare().
			$rows = $wpdb->get_results( $wpdb->prepare(
				'SELECT p.product_id, p.title, p.activate_in_store, p.option_id_1, p.option_id_2, p.option_id_3, p.option_id_4, p.option_id_5,
				 ' . wp_easycart_admin_catalog_v2_thumb_select( 'p' ) . ',
				 ( SELECT COUNT(*) FROM ec_optionitemquantity q WHERE q.product_id = p.product_id ) AS variant_rows,
				 ( SELECT COUNT(*) FROM ec_optionitemquantity q2 WHERE q2.product_id = p.product_id AND q2.quantity <= 0 ) AS variant_oos,
				 CASE WHEN p.option_id_1 = %d OR p.option_id_2 = %d OR p.option_id_3 = %d OR p.option_id_4 = %d OR p.option_id_5 = %d THEN 0 ELSE 1 END AS advanced
				 FROM ec_product p
				 WHERE p.option_id_1 = %d OR p.option_id_2 = %d OR p.option_id_3 = %d OR p.option_id_4 = %d OR p.option_id_5 = %d
				    OR EXISTS ( SELECT 1 FROM ec_option_to_product otp WHERE otp.product_id = p.product_id AND otp.option_id = %d )
				 ORDER BY p.title ASC LIMIT %d OFFSET %d',
				$option_id, $option_id, $option_id, $option_id, $option_id,
				$option_id, $option_id, $option_id, $option_id, $option_id,
				$option_id, $limit, $offset
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			$out = array();
			foreach ( $rows as $r ) {
				$slot = 0; $others = array();
				for ( $n = 1; $n <= 5; $n++ ) {
					$v = (int) $r->{ 'option_id_' . $n };
					if ( $v === (int) $option_id ) { $slot = $n; } else if ( $v ) { $others[] = $v; }
				}
				$other_names = $others ? $wpdb->get_col( 'SELECT option_name FROM ec_option WHERE option_id IN ( ' . implode( ',', $others ) . ' )' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $others only holds (int)-cast option ids from the loop above.
				$out[] = array(
					'id'           => (int) $r->product_id,
					'title'        => wp_unslash( $r->title ),
					'image'        => wp_easycart_admin_catalog_v2_product_thumb( $r ),
					'active'       => (bool) $r->activate_in_store,
					'slot'         => $slot,
					'advanced'     => (bool) $r->advanced,
					'other_sets'   => $other_names,
					'variant_rows' => (int) $r->variant_rows,
					'variant_oos'  => (int) $r->variant_oos,
					'edit_url'     => admin_url( 'admin.php?page=wp-easycart-products&subpage=products&ec_admin_form_action=edit&product_id=' . (int) $r->product_id ),
				);
			}
			return $out;
		}

		/* ------------------------------------------------------------------ */
		/* Normalised choice model                                             */
		/* ------------------------------------------------------------------ */

		/** DB row -> editor model ( derives a single price/weight "type" from the five legacy columns ). */
		public static function item_to_model( $it ) {
			return wp_easycart_option_set_writer::model( $it ); /* 6.0.7: the choice model lives in the core writer */
		}

		/** Editor model -> DB columns ( resets every adjustment column, then sets the chosen one ). */
		/**
		 * Swatch icon: a color ( "#rrggbb" or "#rrggbb,#rrggbb" ) is free for every store and every
		 * swatch type. Image swatches are PRO; free stores keep any image that is already stored
		 * ( never wiped on save ) but can't set a new one.
		 */
		/**
		 * The legacy editor stores these two columns as JSON objects
		 * ( {"is_override_file":1,"is_override_amazon":0,"override_amazon_key":"","override_file_name":"x.zip"} ).
		 * The V2 editor shows one text field: a file name, a URL, or "s3:key" for an Amazon object.
		 */
		public static function download_field_to_text( $raw, $kind ) {
			return wp_easycart_option_set_writer::download_field_to_text( $raw, $kind );
		}
		public static function download_text_to_field( $text, $kind ) {
			return wp_easycart_option_set_writer::download_text_to_field( $text, $kind );
		}

		/**
		 * A swatch size as the storefront can draw it: whole pixels in steps of 5, 5 to 200 ( ec-store.css has a width for each:
		 * .ec_details_swatches_5 … _200 ). 6.0.5: the editor offered only 20 / 30 / 40 / 60, so a set saved larger before ( a store
		 * used 140 ) went back to the first choice the next time it was saved.
		 *
		 * @since 6.0.5
		 * @param mixed $size Saved or posted size.
		 * @return int
		 */
		public static function swatch_size( $size ) {
			return wp_easycart_option_set_writer::swatch_size( $size );
		}

		/**
		 * The sizes the editor offers ( px => label ), the saved one always among them.
		 *
		 * @since 6.0.5
		 * @param int $current The set's size.
		 * @return array
		 */
		public static function swatch_sizes( $current = 30 ) {
			$sizes = array(
				20 => __( 'Small (20px)', 'wp-easycart' ),
				30 => __( 'Medium (30px)', 'wp-easycart' ),
				40 => __( 'Large (40px)', 'wp-easycart' ),
				60 => __( 'Extra large (60px)', 'wp-easycart' ),
			);
			foreach ( array( 80, 100, 120, 140, 160, 180, 200 ) as $px ) {
				/* translators: %d: swatch size in pixels. */
				$sizes[ $px ] = sprintf( __( '%dpx', 'wp-easycart' ), $px );
			}
			$current = self::swatch_size( $current );
			if ( ! isset( $sizes[ $current ] ) ) {
				/* translators: %d: swatch size in pixels. */
				$sizes[ $current ] = sprintf( __( '%dpx', 'wp-easycart' ), $current );
				ksort( $sizes );
			}
			return $sizes;
		}

		public static function sanitize_icon( $icon, $is_pro, $optionitem_id = 0 ) {
			return wp_easycart_option_set_writer::sanitize_icon( $icon, $is_pro, $optionitem_id ); /* 6.0.7: an image swatch the choice already has is kept as stored */
		}

		/** Same rules as ec_optionitem::swatch_colors(), for admin contexts where core isn't loaded. */
		public static function swatch_colors_fallback( $icon ) {
			return wp_easycart_option_set_writer::swatch_colors( $icon );
		}

		/**
		 * 6.0.5: a choice's price or weight adjustment, cleaned like filter_float(), with a leading minus kept when $signed.
		 * Override and Multiply stay positive ( -1 is Override's "not set" ).
		 *
		 * @param mixed $value  What the editor sent.
		 * @param bool  $signed The adjustment may be negative ( Add, One-time ).
		 * @return string
		 */
		public static function adjustment( $value, $signed ) {
			return wp_easycart_option_set_writer::adjustment( $value, $signed );
		}

		public static function model_to_columns( $m, $option_id, $order, $is_pro, $is_basic ) {
			return wp_easycart_option_set_writer::columns( $m, $option_id, $order, $is_pro, $is_basic );
		}

		/* ------------------------------------------------------------------ */
		/* Health                                                              */
		/* ------------------------------------------------------------------ */

		public function health() {
			$meta = wp_easycart_admin_option_table::type_meta( $this->option->option_type );
			$out = array();
			$out[] = array( 'ok' => '' !== trim( (string) $this->option->option_label ), 'label' => __( 'Shopper label set', 'wp-easycart' ) );
			if ( $meta['list'] ) {
				$out[] = array( 'ok' => count( $this->items ) >= 2, 'label' => count( $this->items ) >= 2 ? __( 'Has at least two choices', 'wp-easycart' ) : __( 'Fewer than two choices', 'wp-easycart' ) );
				$has_default = false; $no_sku = 0; $names = array(); $dupes = 0; $no_icon = 0;
				foreach ( $this->items as $it ) {
					if ( $it->optionitem_initially_selected ) { $has_default = true; }
					if ( '' === trim( (string) $it->optionitem_model_number ) ) { $no_sku++; }
					$k = strtolower( trim( (string) $it->optionitem_name ) );
					if ( isset( $names[ $k ] ) ) { $dupes++; } $names[ $k ] = 1;
					if ( '' === trim( (string) $it->optionitem_icon ) ) { $no_icon++; }
				}
				$out[] = array( 'ok' => $has_default, 'label' => $has_default ? __( 'Has a default choice', 'wp-easycart' ) : __( 'No default choice ( first one is used )', 'wp-easycart' ) );
				$out[] = array( 'ok' => 0 === $no_sku, 'label' => $no_sku ? sprintf( _n( '%d choice missing SKU suffix', '%d choices missing SKU suffix', $no_sku, 'wp-easycart' ), $no_sku ) : __( 'Every choice has a SKU suffix', 'wp-easycart' ) );
				$out[] = array( 'ok' => 0 === $dupes, 'label' => $dupes ? __( 'Duplicate choice names', 'wp-easycart' ) : __( 'No duplicate names', 'wp-easycart' ) );
				if ( in_array( $this->option->option_type, array( 'basic-swatch', 'swatch' ), true ) ) {
					$out[] = array( 'ok' => 0 === $no_icon, 'label' => $no_icon ? sprintf( _n( '%d swatch has no color or image', '%d swatches have no color or image', $no_icon, 'wp-easycart' ), $no_icon ) : __( 'All swatches have images', 'wp-easycart' ) );
				}
			}
			$out[] = array( 'ok' => $this->usage_total > 0, 'label' => $this->usage_total ? sprintf( _n( 'Used by %d product', 'Used by %d products', $this->usage_total, 'wp-easycart' ), $this->usage_total ) : __( 'Not assigned to any product yet', 'wp-easycart' ) );
			return $out;
		}

		/* ------------------------------------------------------------------ */
		/* Render                                                              */
		/* ------------------------------------------------------------------ */

		public function output() {
			$option_id = isset( $_GET['option_id'] ) ? (int) $_GET['option_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing; the id is int-cast.
			if ( ! $this->load( $option_id ) ) {
				echo '<div class="ecv2-wrap"><div class="ecv2-empty-state">' . esc_html__( 'That option set no longer exists.', 'wp-easycart' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wp-easycart-products&subpage=option' ) ) . '">' . esc_html__( 'Back to option sets', 'wp-easycart' ) . '</a></div></div>';
				return;
			}
			include( EC_PLUGIN_DIRECTORY . '/admin/template/products/options/option-editor-v2.php' );
		}

		public function js_data() {
			$models = array();
			foreach ( $this->items as $it ) { $models[] = self::item_to_model( $it ); }
			return array(
				'option_id'  => (int) $this->option->option_id,
				'type'       => $this->option->option_type,
				'name_prompts' => class_exists( 'wp_easycart_option_names' ) ? array_values( wp_easycart_option_names::prompts() ) : array(),
				'is_pro'     => $this->is_pro,
				'locked'     => $this->locked,
				'choices'    => $models,
				'usage'      => $this->usage_total,
				'stock_rows' => $this->stock_rows,
				'currency'   => html_entity_decode( get_option( 'ec_option_currency' ) ? get_option( 'ec_option_currency' ) : '$' ),
				'decimals'   => (int) get_option( 'ec_option_currency_decimal_places', 2 ),
				/* 6.0.5: the store's own format for the price previews ( symbol before or after, separators ). */
				'money'      => function_exists( 'wp_easycart_admin_money_format' ) ? wp_easycart_admin_money_format() : array(),
				'weight_unit'=> function_exists( 'wp_easycart_admin_weight_unit' ) ? wp_easycart_admin_weight_unit() : ( get_option( 'ec_option_paypal_weight_unit' ) ? get_option( 'ec_option_paypal_weight_unit' ) : 'lbs' ),
				'types'      => wp_easycart_admin_option_table::types(),
				/* 6.0.7: the header's kind in the option builder's words, per type ( option-editor-v2.js apply_type() ). */
				'kinds'      => method_exists( 'wp_easycart_admin_option_table', 'kind_text' ) ? array_combine( array_keys( wp_easycart_admin_option_table::types() ), array_map( array( 'wp_easycart_admin_option_table', 'kind_text' ), array_keys( wp_easycart_admin_option_table::types() ) ) ) : array(),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'delete_nonce' => wp_create_nonce( wp_easycart_admin_safe_delete::NONCE ),
				'list_url'   => admin_url( 'admin.php?page=wp-easycart-products&subpage=option' ),
				/* 6.0.0 file upload types: the store default list shown when no type is ticked. */
				'file_default' => class_exists( 'wp_easycart_customer_uploads' ) ? wp_easycart_customer_uploads::display_extensions() : '',
				'i18n'       => array(
					'saved'         => __( 'Saved', 'wp-easycart' ),
					'saving'        => __( 'Saving…', 'wp-easycart' ),
					/* translators: %d: number of products. */
					'rebuild_left'  => __( '%d more products get their new variations when each is next opened or saved.', 'wp-easycart' ),
					'unsaved'       => __( 'Unsaved changes', 'wp-easycart' ),
					'error'         => __( 'Something went wrong. Please try again.', 'wp-easycart' ),
					'name_required' => __( 'Give the option set a name.', 'wp-easycart' ),
					'choice_name'   => __( 'Choice name', 'wp-easycart' ),
					'remove_title'  => __( 'Remove choice?', 'wp-easycart' ),
					/* translators: 1: choice name, 2: stock rows, 3: products */
					'remove_impact' => __( 'Removing “%1$s” deletes %2$d variations across %3$d products. Continue and save to apply.', 'wp-easycart' ),
					'remove_simple' => __( 'Remove “%s”? It has no stock rows yet.', 'wp-easycart' ),
					'paste_title'   => __( 'Paste choices', 'wp-easycart' ),
					'paste_hint'    => __( 'One per line. Optional: name, price, SKU suffix — e.g. “XL, 2.00, -XL”.', 'wp-easycart' ),
					'undo'          => __( 'Undo', 'wp-easycart' ),
					'leave'         => __( 'You have unsaved changes.', 'wp-easycart' ),
					'pick_photo'    => __( 'Choose a swatch image', 'wp-easycart' ),
					'use_photo'     => __( 'Use this image', 'wp-easycart' ),
					'pro_swatch'    => wp_easycart_admin_edition::requires_text( __( 'Swatch image support', 'wp-easycart' ), 'pro' ),
					'type_warn'     => __( 'Switching to a modifier removes the variations, and their stock, on %d products.', 'wp-easycart' ),
					'type_safe'     => __( 'Changing between Dropdown and Swatch is safe for the %d products using this set.', 'wp-easycart' ),
					'type_input'    => __( 'This type has no list of choices; the shopper types or picks a value.', 'wp-easycart' ),
					'min_choices'   => __( 'Add at least one choice, or switch to an input type.', 'wp-easycart' ),
					'assigned'      => __( 'Assigned to %d products.', 'wp-easycart' ),
					'locked'        => self::lock_message(),
					/* translators: %s: list of file types, e.g. JPG, PNG, PDF. */
					'ft_default'    => __( 'Default types: %s', 'wp-easycart' ),
					/* translators: %s: list of file types, e.g. JPG, PNG, PDF. */
					'ft_custom'     => __( 'Shoppers can upload: %s', 'wp-easycart' ),
					/* translators: %s: list of file types, e.g. JPG, PNG, PDF. */
					'ft_accepted'   => __( 'Accepted file types: %s', 'wp-easycart' ),
					'ft_select_all' => __( 'Select all', 'wp-easycart' ),
					'ft_clear_all'  => __( 'Clear', 'wp-easycart' ),
				),
			);
		}
	}

endif;

/* ---------------------------------------------------------------------- */
/* AJAX                                                                    */
/* ---------------------------------------------------------------------- */

function ecv2_osv2_guard() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wpec_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-easycart' ) ) );
	}
	check_ajax_referer( wp_easycart_admin_option_editor_v2::NONCE, 'nonce' );
}

/**
 * Save the whole set: the editor's Save and, 6.0.7, the option builder window's Edit ( every product, or a product's own copy:
 * wp_easycart_admin_option_builder::save_for_product() ). Choices with an id are updated, the rest added; choices left out are removed
 * with their variations.
 *
 * @since 6.0.7 ( the body of ecv2_option_save() )
 * @param int   $option_id Option set.
 * @param array $set       type, name, label, required, error_text, meta, cart_label.
 * @param array $choices   Editor models ( wp_easycart_admin_option_editor_v2::item_to_model() ).
 * @return array|WP_Error What ecv2_option_save() answers.
 */
function ecv2_option_save_set( $option_id, $set, $choices ) {
	/* 6.0.7: the save itself is wp_easycart_option_set_writer::save(), which the WP EasyCart API's option sets share. */
	$result = wp_easycart_option_set_writer::save( $option_id, $set, $choices, array( 'pro' => wp_easycart_admin_option_editor_v2::is_pro() ) );
	if ( is_wp_error( $result ) ) {
		return 'pro_required' === $result->get_error_code() ? $result : new WP_Error( 'wp_easycart_option', $result->get_error_message() );
	}

	$editor = new wp_easycart_admin_option_editor_v2();
	$editor->load( (int) $option_id );
	$models = array();
	foreach ( $editor->items as $it ) {
		$models[] = wp_easycart_admin_option_editor_v2::item_to_model( $it );
	}
	return array(
		'choices'       => $models,
		'id_map'        => $result['id_map'],
		'stock_deleted' => $result['stock_deleted'],
		'rebuild_left'  => $result['rebuild_left'],
		'health'        => $editor->health(),
		'usage'         => $editor->usage_total,
		'stock_rows'    => $editor->stock_rows,
		'message'       => __( 'Saved', 'wp-easycart' ),
	);
}

/**
 * Save the whole set. POST: option_id, set ( JSON ), choices ( JSON array ), removed ( JSON array of ids; a choice left out is removed ).
 */
add_action( 'wp_ajax_ecv2_option_save', 'ecv2_option_save' );
function ecv2_option_save() {
	ecv2_osv2_guard();
	$option_id = isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0;
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payloads; every field is sanitized where it is used ( model_to_columns(), the $meta array below ).
	$set     = json_decode( wp_unslash( isset( $_POST['set'] ) ? $_POST['set'] : '{}' ), true );
	$choices = json_decode( wp_unslash( isset( $_POST['choices'] ) ? $_POST['choices'] : '[]' ), true );
	$removed = json_decode( wp_unslash( isset( $_POST['removed'] ) ? $_POST['removed'] : '[]' ), true );
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( ! is_array( $set ) || ! is_array( $choices ) ) { wp_send_json_error( array( 'message' => __( 'Invalid payload.', 'wp-easycart' ) ) ); }

	$result = ecv2_option_save_set( $option_id, $set, $choices );
	if ( is_wp_error( $result ) ) {
		$data = array( 'message' => $result->get_error_message() );
		if ( 'pro_required' === $result->get_error_code() ) {
			$data['code'] = 'pro_required';
		}
		wp_send_json_error( $data );
	}
	wp_send_json_success( $result );
}

/** Impact of removing specific choices ( before save ). POST: ids[] */
add_action( 'wp_ajax_ecv2_option_choice_impact', 'ecv2_option_choice_impact' );
function ecv2_option_choice_impact() {
	ecv2_osv2_guard();
	global $wpdb;
	$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'intval', $_POST['ids'] ) : array();
	$ids = array_filter( $ids );
	if ( empty( $ids ) ) { wp_send_json_success( array( 'stock_rows' => 0, 'products' => 0 ) ); }
	$in = implode( ',', $ids );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of $ids, which is array_map( 'intval' ) + array_filter above.
	wp_send_json_success( array(
		'stock_rows' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_optionitemquantity WHERE optionitem_id_1 IN ($in) OR optionitem_id_2 IN ($in) OR optionitem_id_3 IN ($in) OR optionitem_id_4 IN ($in) OR optionitem_id_5 IN ($in)" ),
		'products'   => (int) $wpdb->get_var( "SELECT COUNT( DISTINCT product_id ) FROM ec_optionitemquantity WHERE optionitem_id_1 IN ($in) OR optionitem_id_2 IN ($in) OR optionitem_id_3 IN ($in) OR optionitem_id_4 IN ($in) OR optionitem_id_5 IN ($in)" ),
		'in_carts'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_tempcart WHERE optionitem_id_1 IN ($in) OR optionitem_id_2 IN ($in) OR optionitem_id_3 IN ($in) OR optionitem_id_4 IN ($in) OR optionitem_id_5 IN ($in)" ),
	) );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/** Paged "used by" list. POST: option_id, offset */
add_action( 'wp_ajax_ecv2_option_usage', 'ecv2_option_usage' );
function ecv2_option_usage() {
	ecv2_osv2_guard();
	$option_id = isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0;
	$offset    = isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0;
	wp_send_json_success( array( 'items' => wp_easycart_admin_option_editor_v2::usage_rows( $option_id, 25, $offset ) ) );
}

/** Products the set could be assigned to, with free-slot info. POST: option_id, q, category_id */
add_action( 'wp_ajax_ecv2_option_assign_search', 'ecv2_option_assign_search' );
function ecv2_option_assign_search() {
	ecv2_osv2_guard();
	global $wpdb;
	$option_id = isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0;
	$q   = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
	$cat = isset( $_POST['category_id'] ) ? (int) $_POST['category_id'] : 0;
	$type = $wpdb->get_var( $wpdb->prepare( 'SELECT option_type FROM ec_option WHERE option_id = %d', $option_id ) );
	if ( null === $type ) { wp_send_json_error( array( 'message' => __( 'Option set not found.', 'wp-easycart' ) ) ); }
	$modifier = wp_easycart_admin_option_editor_v2::is_modifier_type( $type );
	if ( $modifier && ! wp_easycart_admin_option_editor_v2::is_pro() ) {
		wp_send_json_error( array( 'message' => wp_easycart_admin_option_editor_v2::lock_message(), 'code' => 'pro_required' ) );
	}
	$limit = wp_easycart_admin_option_editor_v2::is_pro() ? 5 : (int) apply_filters( 'wp_easycart_admin_free_option_set_limit', 2 );
	$where = $wpdb->prepare( 'WHERE NOT ( p.option_id_1 = %d OR p.option_id_2 = %d OR p.option_id_3 = %d OR p.option_id_4 = %d OR p.option_id_5 = %d ) AND NOT EXISTS ( SELECT 1 FROM ec_option_to_product otp WHERE otp.product_id = p.product_id AND otp.option_id = %d )', $option_id, $option_id, $option_id, $option_id, $option_id, $option_id ) . wp_easycart_product_draft_sql( 'p' ); /* 6.0.4: never an unsaved new-product draft */
	if ( '' !== $q ) { $where .= $wpdb->prepare( ' AND ( p.title LIKE %s OR p.model_number LIKE %s )', '%' . $wpdb->esc_like( $q ) . '%', '%' . $wpdb->esc_like( $q ) . '%' ); }
	if ( $cat ) { $where .= $wpdb->prepare( ' AND EXISTS ( SELECT 1 FROM ec_categoryitem ci WHERE ci.product_id = p.product_id AND ci.category_id = %d )', $cat ); }
	// 6.0.2: a product whose option sets or variants its managing service owns ( e.g. a fulfillment partner ) is left out:
	// a new variation set would add a slot and replace every variant the service made. More rows are read so the list
	// still fills up.
	$lockable = ! $modifier && class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::any();
	$rows     = $wpdb->get_results( 'SELECT p.product_id, p.title, p.model_number, p.activate_in_store, ' . wp_easycart_admin_catalog_v2_thumb_select( 'p' ) . ", p.option_id_1, p.option_id_2, p.option_id_3, p.option_id_4, p.option_id_5 FROM ec_product p $where ORDER BY p.title ASC LIMIT " . ( $lockable ? 120 : 40 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- thumb_select() is a static column list; $where is assembled entirely from $wpdb->prepare() calls above; the limit is a literal.
	$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_product p $where" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is assembled entirely from $wpdb->prepare() calls above.
	$out      = array();
	$managed  = 0;
	foreach ( $rows as $r ) {
		if ( $lockable && wp_easycart_product_lock::is_locked( (int) $r->product_id, array( 'options', 'variants' ) ) ) {
			++$managed;
			continue;
		}
		if ( count( $out ) >= 40 ) {
			continue;
		}
		$used = 0; $names = array();
		for ( $n = 1; $n <= $limit; $n++ ) { if ( (int) $r->{ 'option_id_' . $n } ) { $used++; $names[] = (int) $r->{ 'option_id_' . $n }; } }
		$set_names = $names ? $wpdb->get_col( 'SELECT option_name FROM ec_option WHERE option_id IN ( ' . implode( ',', $names ) . ' )' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $names only holds (int)-cast option ids from the loop above.
		$out[] = array(
			'id' => (int) $r->product_id, 'title' => wp_unslash( $r->title ), 'sku' => $r->model_number,
			'image' => wp_easycart_admin_catalog_v2_product_thumb( $r ),
			'active' => (bool) $r->activate_in_store, 'slots_used' => $used, 'slots' => $limit, 'sets' => $set_names, 'full' => $modifier ? false : $used >= $limit,
		);
	}
	/* Modifiers don't use the variation slots: they are added to the product's modifier list, which has no limit. */
	wp_send_json_success(
		array(
			'items'    => $out,
			'total'    => max( count( $out ), $total - $managed ), /* 6.0.2: managed products left out */
			'slots'    => $limit,
			'advanced' => $modifier,
		)
	);
}

/**
 * Assign the set to products. Variation sets go in the first free slot ( option_id_1..N ) and get
 * the variant stock rows the product editor expects so stock tracking works immediately. Modifier
 * sets ( PRO ) are appended to the product's modifier list ( ec_option_to_product ).
 * POST: option_id, product_ids[]
 */
add_action( 'wp_ajax_ecv2_option_assign', 'ecv2_option_assign' );
function ecv2_option_assign() {
	ecv2_osv2_guard();
	global $wpdb;
	$option_id = isset( $_POST['option_id'] ) ? (int) $_POST['option_id'] : 0;
	$pids = isset( $_POST['product_ids'] ) && is_array( $_POST['product_ids'] ) ? array_map( 'intval', $_POST['product_ids'] ) : array();
	if ( ! $option_id || empty( $pids ) ) { wp_send_json_error( array( 'message' => __( 'Nothing to assign.', 'wp-easycart' ) ) ); }
	$type = $wpdb->get_var( $wpdb->prepare( 'SELECT option_type FROM ec_option WHERE option_id = %d', $option_id ) );
	if ( null === $type ) { wp_send_json_error( array( 'message' => __( 'Option set not found.', 'wp-easycart' ) ) ); }
	if ( wp_easycart_admin_option_editor_v2::is_modifier_type( $type ) ) {
		if ( ! wp_easycart_admin_option_editor_v2::is_pro() ) {
			wp_send_json_error( array( 'message' => wp_easycart_admin_option_editor_v2::lock_message(), 'code' => 'pro_required' ) );
		}
		$assigned = 0; $skipped = 0;
		foreach ( $pids as $pid ) {
			$p = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, use_advanced_optionset, use_both_option_types FROM ec_product WHERE product_id = %d', $pid ) );
			if ( ! $p ) { continue; }
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_option_to_product WHERE product_id = %d AND option_id = %d', $pid, $option_id ) ) ) { $skipped++; continue; }
			/* Same normalisation the product editor applies on open: products still on the one-model flag
			 * switch to "both", so the new modifier shows alongside any variation sets. */
			if ( ! (int) $p->use_both_option_types ) {
				if ( (int) $p->use_advanced_optionset ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET option_id_1 = 0, option_id_2 = 0, option_id_3 = 0, option_id_4 = 0, option_id_5 = 0, use_both_option_types = 1 WHERE product_id = %d', $pid ) );
				} else {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_option_to_product WHERE product_id = %d', $pid ) );
					$wpdb->query( $wpdb->prepare( 'UPDATE ec_product SET use_both_option_types = 1 WHERE product_id = %d', $pid ) );
				}
			}
			$order = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( option_order ) FROM ec_option_to_product WHERE product_id = %d', $pid ) );
			$wpdb->insert( 'ec_option_to_product', array( 'option_id' => $option_id, 'product_id' => $pid, 'option_order' => $order + 1 ) );
			$assigned++;
			do_action( 'wp_easycart_option_to_product_created', $option_id, $pid );
			do_action( 'wp_easycart_product_updated', $pid );
		}
		do_action( 'wp_easycart_optionset_updated', $option_id );
		wp_cache_flush();
		wp_send_json_success( array( 'assigned' => $assigned, 'skipped' => $skipped, 'stock_created' => 0 ) );
	}
	$limit = wp_easycart_admin_option_editor_v2::is_pro() ? 5 : (int) apply_filters( 'wp_easycart_admin_free_option_set_limit', 2 );
	$items = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order', $option_id ) ) );
	$assigned = 0; $skipped = 0; $stock_created = 0;
	// 6.0.2: products whose option sets or variants their managing service owns are skipped, and so are products the set
	// would give more variations than the store allows ( both said in the reply ).
	$lockable   = class_exists( 'wp_easycart_product_lock' ) && wp_easycart_product_lock::any();
	$managed_by = array();
	$managed    = 0;
	$too_many   = 0;
	foreach ( $pids as $pid ) {
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT product_id, option_id_1, option_id_2, option_id_3, option_id_4, option_id_5, use_optionitem_quantity_tracking FROM ec_product WHERE product_id = %d', $pid ) );
		if ( ! $p ) { continue; }
		if ( $lockable && wp_easycart_product_lock::is_locked( (int) $pid, array( 'options', 'variants' ) ) ) {
			++$skipped;
			++$managed;
			$managed_by[ wp_easycart_product_lock::label( wp_easycart_product_lock::managed_by( (int) $pid ) ) ] = true;
			continue;
		}
		$slot = 0;
		for ( $n = 1; $n <= $limit; $n++ ) {
			if ( (int) $p->{ 'option_id_' . $n } === $option_id ) { $slot = -1; break; }
			if ( ! $slot && ! (int) $p->{ 'option_id_' . $n } ) { $slot = $n; }
		}
		if ( $slot <= 0 ) { $skipped++; continue; }
		$slots = array();
		if ( $items && class_exists( 'wp_easycart_variants' ) ) {
			$slots          = wp_easycart_variants::option_ids( $pid );
			$slots[ $slot ] = $option_id;
			if ( is_wp_error( wp_easycart_variants::plan( $pid, $slots ) ) ) {
				++$skipped;
				++$too_many;
				continue;
			}
		}
		$wpdb->update( 'ec_product', array( 'option_id_' . $slot => $option_id ), array( 'product_id' => $pid ) );
		$assigned++;
		// 6.0.2: the variant rows follow the product's sets ( wp_easycart_variants::rebuild(): rows that are still a valid
		// combination keep their settings, missing combinations are added, and a combination that extends a row takes
		// its on / off and, as Assign always did, its stock; the product's stock follows its variants ).
		if ( $items && class_exists( 'wp_easycart_variants' ) ) {
			if ( true === wp_easycart_variants::rebuild( $pid, $slots, array( 'inherit_stock' => true ) ) ) {
				$rebuilt        = wp_easycart_variants::last();
				$stock_created += count( $rebuilt['added'] );
			}
		} else if ( $items ) {
			/* Build the cartesian stock rows for this product ( existing rows × new choices ) */
			$existing = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitemquantity WHERE product_id = %d', $pid ), ARRAY_A );
			if ( empty( $existing ) ) {
				foreach ( $items as $iid ) {
					$row = array( 'product_id' => $pid, 'optionitem_id_1' => 0, 'optionitem_id_2' => 0, 'optionitem_id_3' => 0, 'optionitem_id_4' => 0, 'optionitem_id_5' => 0, 'quantity' => 0 );
					$row[ 'optionitem_id_' . $slot ] = $iid;
					$wpdb->insert( 'ec_optionitemquantity', $row ); $stock_created++;
				}
			} else {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ec_optionitemquantity WHERE product_id = %d', $pid ) );
				foreach ( $existing as $row ) {
					foreach ( $items as $iid ) {
						$new = array( 'product_id' => $pid, 'optionitem_id_1' => (int) $row['optionitem_id_1'], 'optionitem_id_2' => (int) $row['optionitem_id_2'], 'optionitem_id_3' => (int) $row['optionitem_id_3'], 'optionitem_id_4' => (int) $row['optionitem_id_4'], 'optionitem_id_5' => (int) $row['optionitem_id_5'], 'quantity' => $row['quantity'] );
						$new[ 'optionitem_id_' . $slot ] = $iid;
						$wpdb->insert( 'ec_optionitemquantity', $new ); $stock_created++;
					}
				}
			}
		}
		do_action( 'wp_easycart_product_updated', $pid );
	}
	do_action( 'wp_easycart_optionset_updated', $option_id );
	$notes = array();
	if ( $managed ) {
		/* translators: 1: number of products, 2: the services that manage them ( e.g. Printful ). */
		$notes[] = sprintf( _n( '%1$d product was skipped: its options are managed by %2$s.', '%1$d products were skipped: their options are managed by %2$s.', $managed, 'wp-easycart' ), $managed, implode( ', ', array_keys( $managed_by ) ) );
	}
	if ( $too_many ) {
		/* translators: %d: number of products. */
		$notes[] = sprintf( _n( '%d product was skipped: this set would give it more variations than the store allows.', '%d products were skipped: this set would give them more variations than the store allows.', $too_many, 'wp-easycart' ), $too_many );
	}
	wp_send_json_success(
		array(
			'assigned'      => $assigned,
			'skipped'       => $skipped,
			'stock_created' => $stock_created,
			'message'       => implode( ' ', $notes ), /* 6.0.2: why products were skipped */
		)
	);
}
