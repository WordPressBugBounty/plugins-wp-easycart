<?php
/**
 * WP EasyCart — option sets from code ( 6.0.7, for the WP EasyCart API's option sets ).
 *
 * The option set editor's save ( ecv2_option_save_set() ) and its choice model live here, so a REST request, which loads no admin
 * files, makes and changes option sets exactly as the editor does:
 *
 *   types(), type_key(), is_variation_type(), takes_list()   the kinds of option set
 *   model( $item ), columns( … )                             a choice as the editor's model, and a model as ec_optionitem columns
 *   fields( $row )                                           a set row as the editor's set fields
 *   save( $option_id, $set, $choices, $args )                the editor's whole-set save: the choices listed are the set's choices
 *   create( $set, $choices, $args )                          a shared set ( owner_product_id 0 ) saved through save()
 *   add_choice(), update_choice(), remove_choice()           one choice; the set's other choices are not written
 *   delete( $option_id, $args )                              through the admin's safe delete ( 30 days in Store Status › Recently deleted )
 *
 * Modifiers ( every type but basic-combo and basic-swatch ) are Pro: args pro ( default pro(), the admin's lock rule ) says whether
 * this request may write them; taking one off ( delete, remove_choice ) never needs it. Hooks: wp_easycart_optionset_created,
 * wp_easycart_optionset_updated, wp_easycart_optionitem_created, wp_easycart_optionitem_deleted, and the safe delete's
 * wp_easycart_optionset_deleting / _deleted.
 *
 * @package WP_EasyCart
 * @since   6.0.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_option_set_writer' ) ) :

	/**
	 * Option sets.
	 */
	class wp_easycart_option_set_writer {

		/** ec_option.option_name holds this many characters. */
		const NAME_LENGTH = 128;

		/** The types that make variations ( the rest are modifiers ). */
		const VARIATION_TYPES = array( 'basic-combo', 'basic-swatch' );

		// ---- Kinds ----.

		/**
		 * Every option set type: label, family ( variation | modifier ), list ( it has a list of choices; the others are a box the shopper
		 * fills in, with one hidden choice for its price ).
		 *
		 * @return array
		 */
		public static function types() {
			return array(
				'basic-combo'  => array(
					'label'  => __( 'Dropdown', 'wp-easycart' ),
					'family' => 'variation',
					'list'   => true,
				),
				'basic-swatch' => array(
					'label'  => __( 'Swatch', 'wp-easycart' ),
					'family' => 'variation',
					'list'   => true,
				),
				'combo'        => array(
					'label'  => __( 'Dropdown (modifier)', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => true,
				),
				'swatch'       => array(
					'label'  => __( 'Swatch (modifier)', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => true,
				),
				'radio'        => array(
					'label'  => __( 'Radio group', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => true,
				),
				'checkbox'     => array(
					'label'  => __( 'Checkbox group', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => true,
				),
				'grid'         => array(
					'label'  => __( 'Quantity grid', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => true,
				),
				'text'         => array(
					'label'  => __( 'Text input', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
				'textarea'     => array(
					'label'  => __( 'Text area', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
				'number'       => array(
					'label'  => __( 'Number', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
				'date'         => array(
					'label'  => __( 'Date', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
				'file'         => array(
					'label'  => __( 'File upload', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
				'dimensions1'  => array(
					'label'  => __( 'Dimensions (whole inch)', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
				'dimensions2'  => array(
					'label'  => __( 'Dimensions (sub-inch)', 'wp-easycart' ),
					'family' => 'modifier',
					'list'   => false,
				),
			);
		}

		/**
		 * A type as it is stored ( the older item list wrote dimension1 / dimension2 ).
		 *
		 * @param string $type Type.
		 * @return string
		 */
		public static function type_key( $type ) {
			$type = sanitize_text_field( (string) $type );
			if ( 'dimension1' === $type ) {
				return 'dimensions1';
			}
			if ( 'dimension2' === $type ) {
				return 'dimensions2';
			}
			return $type;
		}

		/**
		 * The type makes variations ( a Dropdown or Swatches variation set ).
		 *
		 * @param string $type Type.
		 * @return bool
		 */
		public static function is_variation_type( $type ) {
			return in_array( (string) $type, self::VARIATION_TYPES, true );
		}

		/**
		 * The type has a list of choices ( an unknown type counts as one, as the editor reads it ).
		 *
		 * @param string $type Type.
		 * @return bool
		 */
		public static function takes_list( $type ) {
			$types = self::types();
			$type  = self::type_key( $type );
			return isset( $types[ $type ] ) ? (bool) $types[ $type ]['list'] : true;
		}

		/**
		 * The admin's rule for writing modifiers: WP EasyCart PRO licensed ( it unlocks wp_easycart_admin_lock_icon ). A request that
		 * loads no admin answers false here: pass args pro.
		 *
		 * @return bool
		 */
		public static function pro() {
			return ( '' === apply_filters( 'wp_easycart_admin_lock_icon', 'locked' ) );
		}

		/**
		 * The args pro, else pro().
		 *
		 * @param array $args Args.
		 * @return bool
		 */
		private static function pro_from( $args ) {
			return isset( $args['pro'] ) ? (bool) $args['pro'] : self::pro();
		}

		/**
		 * Why modifiers can't be written here.
		 *
		 * @return WP_Error
		 */
		private static function pro_error() {
			$text = __( 'Changing modifiers needs WP EasyCart Pro.', 'wp-easycart' );
			if ( class_exists( 'wp_easycart_admin_option_editor_v2' ) ) {
				$text = wp_easycart_admin_option_editor_v2::lock_message();
			} elseif ( class_exists( 'wp_easycart_admin_edition' ) ) {
				$text = wp_easycart_admin_edition::requires_text( __( 'Modifier support', 'wp-easycart' ), 'pro' );
			}
			return new WP_Error( 'pro_required', $text );
		}

		// ---- Reading ----.

		/**
		 * An option set row, or null.
		 *
		 * @param int $option_id Option set.
		 * @return object|null
		 */
		public static function row( $option_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', (int) $option_id ) );
			return $row ? $row : null;
		}

		/**
		 * The set's choices, in the order shoppers see them.
		 *
		 * @param int $option_id Option set.
		 * @return object[]
		 */
		public static function items( $option_id ) {
			global $wpdb;
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order, optionitem_id', (int) $option_id ) );
		}

		/**
		 * Who keeps the set up to date outside WP EasyCart: 'square' ( Square's sync writes it again ), else ''.
		 *
		 * @param object $row ec_option row.
		 * @return string
		 */
		public static function managed_by( $row ) {
			return ( is_object( $row ) && isset( $row->square_id ) && '' !== (string) $row->square_id ) ? 'square' : '';
		}

		/**
		 * How many products use the set ( one of its five slots, or linked as a modifier ).
		 *
		 * @param int $option_id Option set.
		 * @return int
		 */
		public static function usage( $option_id ) {
			global $wpdb;
			$option_id = (int) $option_id;
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM ( SELECT product_id FROM ec_product WHERE option_id_1 = %d OR option_id_2 = %d OR option_id_3 = %d OR option_id_4 = %d OR option_id_5 = %d UNION SELECT product_id FROM ec_option_to_product WHERE option_id = %d ) used',
					$option_id,
					$option_id,
					$option_id,
					$option_id,
					$option_id,
					$option_id
				)
			);
		}

		/**
		 * A set row as the editor's set fields ( what save() takes ).
		 *
		 * @param object $row ec_option row.
		 * @return array type, name, label, required, error_text, meta, cart_label.
		 */
		public static function fields( $row ) {
			$meta = isset( $row->option_meta ) ? maybe_unserialize( $row->option_meta ) : array();
			return array(
				'type'       => self::type_key( isset( $row->option_type ) ? $row->option_type : '' ),
				'name'       => isset( $row->option_name ) ? (string) $row->option_name : '',
				'label'      => isset( $row->option_label ) ? (string) $row->option_label : '',
				'required'   => ! empty( $row->option_required ),
				'error_text' => isset( $row->option_error_text ) ? (string) $row->option_error_text : '',
				'meta'       => is_array( $meta ) ? $meta : array(),
				'cart_label' => isset( $row->option_cart_label ) ? (string) $row->option_cart_label : '',
			);
		}

		// ---- The choice model ----.

		/**
		 * A choice row as the editor's model ( one price and one weight "type" worked out from the five legacy columns ).
		 *
		 * @param object $it ec_optionitem row.
		 * @return array
		 */
		public static function model( $it ) {
			$price_type = 'add';
			$price      = (float) $it->optionitem_price;
			if ( -1 != (float) $it->optionitem_price_override ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- the column's "not set" is -1 in any decimal form.
				$price_type = 'override';
				$price      = (float) $it->optionitem_price_override;
			} elseif ( 0 != (float) $it->optionitem_price_multiplier ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- any non-zero factor.
				$price_type = 'multiply';
				$price      = (float) $it->optionitem_price_multiplier;
			} elseif ( 0 != (float) $it->optionitem_price_onetime ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- any non-zero amount.
				$price_type = 'onetime';
				$price      = (float) $it->optionitem_price_onetime;
			} elseif ( 0 != (float) $it->optionitem_price_per_character ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- any non-zero amount.
				$price_type = 'per_char';
				$price      = (float) $it->optionitem_price_per_character;
			}

			$weight_type = 'add';
			$weight      = (float) $it->optionitem_weight;
			if ( -1 != (float) $it->optionitem_weight_override ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- the column's "not set" is -1 in any decimal form.
				$weight_type = 'override';
				$weight      = (float) $it->optionitem_weight_override;
			} elseif ( 0 != (float) $it->optionitem_weight_multiplier ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- any non-zero factor.
				$weight_type = 'multiply';
				$weight      = (float) $it->optionitem_weight_multiplier;
			} elseif ( 0 != (float) $it->optionitem_weight_onetime ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- any non-zero amount.
				$weight_type = 'onetime';
				$weight      = (float) $it->optionitem_weight_onetime;
			}

			return array(
				'id'                 => (int) $it->optionitem_id,
				'name'               => wp_unslash( (string) $it->optionitem_name ),
				'sku'                => (string) $it->optionitem_model_number,
				'price_type'         => $price_type,
				'price'              => $price,
				'weight_type'        => $weight_type,
				'weight'             => $weight,
				'icon'               => self::icon_url( (string) $it->optionitem_icon ),
				'initially_selected' => (bool) $it->optionitem_initially_selected,
				'initial_value'      => (string) $it->optionitem_initial_value,
				'custom_label_on'    => (bool) $it->optionitem_enable_custom_price_label,
				'custom_label'       => wp_unslash( (string) $it->optionitem_custom_price_label ),
				'allow_download'     => (bool) $it->optionitem_allow_download,
				'disallow_shipping'  => (bool) $it->optionitem_disallow_shipping,
				'download_override'  => self::download_field_to_text( $it->optionitem_download_override_file, 'override' ),
				'download_addition'  => self::download_field_to_text( $it->optionitem_download_addition_file, 'additional' ),
				'order'              => (int) $it->optionitem_order,
			);
		}

		/**
		 * A stored swatch as the editor shows it: a colour as it is, an older image swatch's file name ( under
		 * wp-easycart-data/products/swatches ) as its address.
		 *
		 * @param string $icon Stored swatch.
		 * @return string
		 */
		public static function icon_url( $icon ) {
			$icon = trim( (string) $icon );
			if ( '' === $icon || self::swatch_colors( $icon ) || 0 === strpos( $icon, 'http' ) || ! defined( 'EC_PLUGIN_DATA_DIRECTORY' ) ) {
				return $icon;
			}
			return plugins_url( '/wp-easycart-data/products/swatches/' . ltrim( $icon, '/' ), EC_PLUGIN_DATA_DIRECTORY );
		}

		/**
		 * A swatch's colours ( "#rrggbb" or "#rrggbb,#rrggbb" ), or false.
		 *
		 * @param string $icon Swatch.
		 * @return array|false
		 */
		public static function swatch_colors( $icon ) {
			if ( class_exists( 'ec_optionitem' ) && method_exists( 'ec_optionitem', 'swatch_colors' ) ) {
				return ec_optionitem::swatch_colors( $icon );
			}
			$icon = trim( (string) $icon );
			if ( '' === $icon || '#' !== $icon[0] ) {
				return false;
			}
			$parts = array_map( 'trim', explode( ',', $icon ) );
			if ( count( $parts ) > 2 ) {
				return false;
			}
			$out = array();
			foreach ( $parts as $c ) {
				if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c ) ) {
					return false;
				}
				if ( 4 === strlen( $c ) ) {
					$c = '#' . $c[1] . $c[1] . $c[2] . $c[2] . $c[3] . $c[3];
				}
				$out[] = strtolower( $c );
			}
			return $out;
		}

		/**
		 * A swatch as it is saved: a colour on every store; a new image address only with Pro. An image swatch the choice already has
		 * ( as stored, or as icon_url() shows it ) is kept as stored on every store.
		 *
		 * @param string $icon          Swatch.
		 * @param bool   $pro           Pro features may be written.
		 * @param int    $optionitem_id The choice ( 0 for a new one ).
		 * @return string
		 */
		public static function sanitize_icon( $icon, $pro, $optionitem_id = 0 ) {
			$icon = trim( (string) $icon );
			if ( '' === $icon ) {
				return '';
			}
			$colors = self::swatch_colors( $icon );
			if ( $colors ) {
				return implode( ',', $colors );
			}
			if ( $optionitem_id ) {
				global $wpdb;
				$existing = trim( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT optionitem_icon FROM ec_optionitem WHERE optionitem_id = %d', (int) $optionitem_id ) ) );
				if ( '' !== $existing && ( $existing === $icon || self::icon_url( $existing ) === $icon ) ) {
					return $existing;
				}
			}
			return $pro ? esc_url_raw( $icon ) : '';
		}

		/**
		 * The older editor keeps a choice's download files as JSON; the V2 editor shows one text: a file name, an address, or "s3:key".
		 *
		 * @param string $raw  Stored value.
		 * @param string $kind override | additional.
		 * @return string
		 */
		public static function download_field_to_text( $raw, $kind ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw || '{}' === $raw || '{' === $raw ) {
				return '';
			}
			$o = json_decode( $raw, true );
			if ( ! is_array( $o ) ) {
				return $raw; /* a plain file name from an older version */
			}
			if ( empty( $o[ 'is_' . $kind . '_file' ] ) ) {
				return '';
			}
			if ( ! empty( $o[ 'is_' . $kind . '_amazon' ] ) ) {
				return 's3:' . (string) ( isset( $o[ $kind . '_amazon_key' ] ) ? $o[ $kind . '_amazon_key' ] : '' );
			}
			return (string) ( isset( $o[ $kind . '_file_name' ] ) ? $o[ $kind . '_file_name' ] : '' );
		}

		/**
		 * The text of download_field_to_text() as the stored JSON.
		 *
		 * @param string $text File name, address or "s3:key".
		 * @param string $kind override | additional.
		 * @return string
		 */
		public static function download_text_to_field( $text, $kind ) {
			$text = trim( (string) $text );
			$s3   = 0 === stripos( $text, 's3:' );
			return wp_json_encode(
				array(
					'is_' . $kind . '_file'   => '' !== $text ? 1 : 0,
					'is_' . $kind . '_amazon' => $s3 ? 1 : 0,
					$kind . '_amazon_key'     => $s3 ? trim( substr( $text, 3 ) ) : '',
					$kind . '_file_name'      => $s3 ? '' : $text,
				)
			);
		}

		/**
		 * A swatch size the storefront can draw: whole pixels in steps of 5, 5 to 200 ( none = 30 ).
		 *
		 * @param mixed $size Size.
		 * @return int
		 */
		public static function swatch_size( $size ) {
			$size = (float) $size;
			if ( $size <= 0 ) {
				return 30;
			}
			return (int) max( 5, min( 200, (int) round( $size / 5 ) * 5 ) );
		}

		/**
		 * An amount's digits ( the admin's filter_float(): digits, point and comma ). A number given as a number keeps its decimals
		 * ( 0.00005 is never read as 5 from its exponent ).
		 *
		 * @param mixed $value Amount.
		 * @return string
		 */
		public static function digits( $value ) {
			if ( is_string( $value ) && is_numeric( trim( $value ) ) && false !== stripos( $value, 'e' ) ) {
				$value = (float) trim( $value );
			}
			if ( is_int( $value ) || is_float( $value ) ) {
				if ( ! is_finite( (float) $value ) ) {
					return '';
				}
				$text = sprintf( '%.6F', abs( (float) $value ) );
				return rtrim( rtrim( $text, '0' ), '.' );
			}
			return preg_replace( '/[^0-9\.\,]/', '', trim( (string) $value ) );
		}

		/**
		 * A choice's price or weight adjustment, a leading minus kept when $signed ( Add and One-time may be negative; Override and
		 * Multiply stay positive, -1 is Override's "not set" ).
		 *
		 * @param mixed $value  Amount.
		 * @param bool  $signed It may be negative.
		 * @return string
		 */
		public static function adjustment( $value, $signed ) {
			$number = self::digits( $value );
			if ( $signed && '' !== $number && 0 != (float) $number && 0 === strpos( trim( (string) $value ), '-' ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- any non-zero amount.
				return '-' . $number;
			}
			return $number;
		}

		/**
		 * A model as ec_optionitem columns ( every adjustment column reset, then the chosen one set ).
		 *
		 * @param array $m         Model ( model() ).
		 * @param int   $option_id Option set.
		 * @param int   $order     Its place.
		 * @param bool  $pro       Pro features may be written ( a modifier's other price types, price labels, image swatches, downloads ).
		 * @param bool  $variation The set makes variations ( its choices only add ).
		 * @return array
		 */
		public static function columns( $m, $option_id, $order, $pro, $variation ) {
			$pt     = ( $pro && ! $variation && isset( $m['price_type'] ) ) ? sanitize_key( $m['price_type'] ) : 'add';
			$wt     = ( $pro && ! $variation && isset( $m['weight_type'] ) ) ? sanitize_key( $m['weight_type'] ) : 'add';
			$price  = self::adjustment( isset( $m['price'] ) ? $m['price'] : 0, in_array( $pt, array( 'add', 'onetime' ), true ) );
			$weight = self::adjustment( isset( $m['weight'] ) ? $m['weight'] : 0, in_array( $wt, array( 'add', 'onetime' ), true ) );
			return array(
				'option_id'                            => (int) $option_id,
				'optionitem_name'                      => sanitize_text_field( isset( $m['name'] ) ? $m['name'] : '' ),
				'optionitem_model_number'              => preg_replace( '/[^A-Za-z0-9\-_]/', '', isset( $m['sku'] ) ? (string) $m['sku'] : '' ),
				'optionitem_price'                     => 'add' === $pt ? $price : 0,
				'optionitem_price_onetime'             => 'onetime' === $pt ? $price : 0,
				'optionitem_price_override'            => 'override' === $pt ? $price : -1,
				'optionitem_price_multiplier'          => 'multiply' === $pt ? $price : 0,
				'optionitem_price_per_character'       => 'per_char' === $pt ? $price : 0,
				'optionitem_weight'                    => 'add' === $wt ? $weight : 0,
				'optionitem_weight_onetime'            => 'onetime' === $wt ? $weight : 0,
				'optionitem_weight_override'           => 'override' === $wt ? $weight : -1,
				'optionitem_weight_multiplier'         => 'multiply' === $wt ? $weight : 0,
				'optionitem_order'                     => (int) $order,
				'optionitem_icon'                      => self::sanitize_icon( isset( $m['icon'] ) ? $m['icon'] : '', $pro, isset( $m['id'] ) ? (int) $m['id'] : 0 ),
				'optionitem_initially_selected'        => ! empty( $m['initially_selected'] ) ? 1 : 0,
				'optionitem_initial_value'             => sanitize_text_field( isset( $m['initial_value'] ) ? $m['initial_value'] : '' ),
				'optionitem_enable_custom_price_label' => ( $pro && ! empty( $m['custom_label_on'] ) ) ? 1 : 0,
				'optionitem_custom_price_label'        => $pro ? sanitize_text_field( isset( $m['custom_label'] ) ? $m['custom_label'] : '' ) : '',
				'optionitem_allow_download'            => isset( $m['allow_download'] ) ? ( ! empty( $m['allow_download'] ) ? 1 : 0 ) : 1,
				'optionitem_disallow_shipping'         => ! empty( $m['disallow_shipping'] ) ? 1 : 0,
				'optionitem_download_override_file'    => self::download_text_to_field( $pro ? sanitize_text_field( isset( $m['download_override'] ) ? $m['download_override'] : '' ) : '', 'override' ),
				'optionitem_download_addition_file'    => self::download_text_to_field( $pro ? sanitize_text_field( isset( $m['download_addition'] ) ? $m['download_addition'] : '' ) : '', 'additional' ),
			);
		}

		/**
		 * The set's settings, cleaned: number and length limits, the address variable, the swatch size, the text rules and file types.
		 *
		 * @param array $meta_in Settings given.
		 * @return array
		 */
		public static function meta( $meta_in ) {
			$meta_in = is_array( $meta_in ) ? $meta_in : array();
			$meta    = array(
				'min'         => isset( $meta_in['min'] ) ? sanitize_text_field( (string) $meta_in['min'] ) : '',
				'max'         => isset( $meta_in['max'] ) ? sanitize_text_field( (string) $meta_in['max'] ) : '',
				'min_length'  => isset( $meta_in['min_length'] ) ? sanitize_text_field( (string) $meta_in['min_length'] ) : '',
				'max_length'  => isset( $meta_in['max_length'] ) ? sanitize_text_field( (string) $meta_in['max_length'] ) : '',
				'step'        => isset( $meta_in['step'] ) ? sanitize_text_field( (string) $meta_in['step'] ) : '',
				'url_var'     => isset( $meta_in['url_var'] ) ? preg_replace( '/[^a-zA-Z0-9\_]+/', '', sanitize_text_field( (string) $meta_in['url_var'] ) ) : '',
				'swatch_size' => isset( $meta_in['swatch_size'] ) ? self::swatch_size( $meta_in['swatch_size'] ) : 30,
			);
			/* 6.0.0 input rules ( text / textarea ): kept for every type so a type switch doesn't lose them. */
			if ( class_exists( 'wp_easycart_text_input_rules' ) ) {
				$meta = array_merge( $meta, wp_easycart_text_input_rules::sanitize_meta( $meta_in ) );
			}
			/* 6.0.0 file upload types: known, never-dangerous type keys only; empty = the store default list. */
			if ( class_exists( 'wp_easycart_customer_uploads' ) ) {
				$meta['file_types'] = wp_easycart_customer_uploads::sanitize_extensions( isset( $meta_in['file_types'] ) ? $meta_in['file_types'] : array() );
			}
			return $meta;
		}

		// ---- Writing ----.

		/**
		 * Save the whole set, as the option set editor does: choices with one of the set's ids are updated, the rest added, and the
		 * set's choices left out are removed with their variations and pictures. A type that takes no list keeps one hidden choice
		 * ( its price and default value ). Products that use the set as a variation set get a variation for each new choice
		 * ( wp_easycart_variants::rebuild_for_options() ).
		 *
		 * @param int   $option_id Option set.
		 * @param array $set       type, name, label, required, error_text, meta, cart_label ( fields() ).
		 * @param array $choices   Models ( model() ); a new one may carry tmp, answered in id_map.
		 * @param array $args      pro ( Pro features may be written; default pro() ), created ( create() is saving it: no update hook ).
		 * @return array|WP_Error option_id, kept ( choice ids in order ), added, removed, id_map, stock_deleted, rebuild_left.
		 */
		public static function save( $option_id, $set, $choices, $args = array() ) {
			global $wpdb;
			$option_id = (int) $option_id;
			$existing  = self::row( $option_id );
			if ( ! $existing ) {
				return new WP_Error( 'wp_easycart_option', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$pro = self::pro_from( $args );
			/* Modifier sets are Pro: without it they are read-only, whatever the payload asks for. */
			if ( ! $pro && ! self::is_variation_type( $existing->option_type ) ) {
				return self::pro_error();
			}
			if ( ! is_array( $set ) || ! is_array( $choices ) ) {
				return new WP_Error( 'wp_easycart_option', __( 'Invalid payload.', 'wp-easycart' ) );
			}

			$built = self::set_row( $existing, $set, $pro );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			$types      = self::types();
			$type       = $built['type'];
			$variation  = $built['variation'];
			$takes_list = $built['list'];
			$clean      = array();
			if ( $takes_list ) {
				foreach ( $choices as $c ) {
					if ( ! is_array( $c ) || '' === trim( isset( $c['name'] ) ? (string) $c['name'] : '' ) ) {
						continue;
					}
					$clean[] = $c;
				}
				if ( empty( $clean ) ) {
					return new WP_Error( 'wp_easycart_option_choices', __( 'Add at least one choice, or switch to an input type.', 'wp-easycart' ) );
				}
			}

			/* ---- Set row ---- */
			$wpdb->update( 'ec_option', $built['row'], array( 'option_id' => $option_id ) );
			self::forget( $option_id );

			/* ---- Choices ---- */
			$existing_ids  = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE option_id = %d', $option_id ) ) );
			$kept_ids      = array();
			$id_map        = array();
			$stock_deleted = 0;

			if ( $takes_list ) {
				$order        = 1;
				$default_seen = false;
				foreach ( $clean as $c ) {
					if ( ! empty( $c['initially_selected'] ) ) {
						if ( $default_seen ) {
							$c['initially_selected'] = 0;
						}
						$default_seen = true;
					}
					$cols = self::columns( $c, $option_id, $order++, $pro, $variation );
					$cid  = isset( $c['id'] ) ? (int) $c['id'] : 0;
					if ( $cid && in_array( $cid, $existing_ids, true ) && ! in_array( $cid, $kept_ids, true ) ) {
						$wpdb->update( 'ec_optionitem', $cols, array( 'optionitem_id' => $cid ) );
						$kept_ids[] = $cid;
					} else {
						$wpdb->insert( 'ec_optionitem', $cols );
						$new_id     = (int) $wpdb->insert_id;
						$kept_ids[] = $new_id;
						if ( isset( $c['tmp'] ) ) {
							$id_map[ (string) $c['tmp'] ] = $new_id;
						}
					}
				}
				/* Anything in the DB that wasn't in the payload is a removal. */
				$to_delete = array_values( array_diff( $existing_ids, $kept_ids ) );
			} else {
				/* Input types keep one hidden item row carrying the default value and price rules, like the older code. */
				$single         = ! empty( $clean ) ? $clean[0] : ( ! empty( $choices ) && is_array( $choices[0] ) ? $choices[0] : array() );
				$single['name'] = isset( $single['name'] ) && '' !== $single['name'] ? $single['name'] : $types[ $type ]['label'];
				$cols           = self::columns( $single, $option_id, 1, $pro, false );
				if ( count( $existing_ids ) ) {
					$wpdb->update( 'ec_optionitem', $cols, array( 'optionitem_id' => $existing_ids[0] ) );
					$kept_ids[] = $existing_ids[0];
					$to_delete  = array_slice( $existing_ids, 1 );
				} else {
					$wpdb->insert( 'ec_optionitem', $cols );
					$kept_ids[] = (int) $wpdb->insert_id;
					$to_delete  = array();
				}
			}
			$stock_deleted += self::delete_items( $to_delete );

			/* Type family change: variation -> modifier drops the variations of products using the set. */
			$was_variation = self::is_variation_type( $existing->option_type );
			if ( $was_variation && ! $variation ) {
				$stock_deleted += self::delete_variations( $kept_ids );
			}

			// 6.0.2: every product that uses the set as a variation set gets a variation for each new choice; its other variations keep
			// their id, SKU, price and stock. Only when choices were added ( or the set just became a variation set ). At most
			// wp_easycart_variant_rebuild_limit products per save; the rest get theirs when next opened or saved.
			$added_ids    = array_values( array_diff( $kept_ids, $existing_ids ) );
			$rebuild_left = 0;
			if ( $variation && ( ! empty( $added_ids ) || ! $was_variation ) && class_exists( 'wp_easycart_variants' ) ) {
				$stock_deleted += wp_easycart_variants::rebuild_for_options( array( $option_id ) );
				$batch          = method_exists( 'wp_easycart_variants', 'last_batch' ) ? wp_easycart_variants::last_batch() : array();
				$rebuild_left   = isset( $batch['left'] ) ? (int) $batch['left'] : 0;
			}

			wp_cache_delete( 'wpeasycart-settings', 'wpeasycart-settings' );
			if ( empty( $args['created'] ) ) { /* create() announces the new set itself */
				do_action( 'wp_easycart_optionset_updated', $option_id );
			}

			return array(
				'option_id'     => $option_id,
				'kept'          => $kept_ids,
				'added'         => $added_ids,
				'removed'       => $to_delete,
				'id_map'        => $id_map,
				'stock_deleted' => $stock_deleted,
				'rebuild_left'  => $rebuild_left,
			);
		}

		/**
		 * The set's own fields ( save()'s set row ), cleaned and checked.
		 *
		 * @param object $existing ec_option row.
		 * @param array  $set      type, name, label, required, error_text, meta, cart_label.
		 * @param bool   $pro      Pro features may be written.
		 * @return array|WP_Error row ( ec_option columns ), type, variation, list.
		 */
		private static function set_row( $existing, $set, $pro ) {
			$types = self::types();
			$type  = self::type_key( isset( $set['type'] ) ? $set['type'] : $existing->option_type );
			if ( ! isset( $types[ $type ] ) ) {
				return new WP_Error( 'wp_easycart_option_type', __( 'Unknown option type.', 'wp-easycart' ) );
			}
			$variation = self::is_variation_type( $type );
			if ( ! $pro && ! $variation && self::type_key( $existing->option_type ) !== $type ) {
				return self::pro_error();
			}
			$name = isset( $set['name'] ) ? sanitize_text_field( (string) $set['name'] ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_option_name', __( 'A name is required.', 'wp-easycart' ) );
			}
			$name  = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, self::NAME_LENGTH ) : substr( $name, 0, self::NAME_LENGTH );
			$label = isset( $set['label'] ) ? wp_easycart_escape_html( (string) $set['label'] ) : '';
			if ( '' === trim( $label ) ) {
				$label = $name;
			}
			$row = array(
				'option_name'       => $name,
				'option_label'      => $label,
				'option_type'       => $type,
				'option_required'   => ( $variation || ! empty( $set['required'] ) ) ? 1 : 0,
				'option_error_text' => isset( $set['error_text'] ) ? wp_easycart_escape_html( (string) $set['error_text'] ) : '',
				'option_meta'       => maybe_serialize( self::meta( isset( $set['meta'] ) ? $set['meta'] : array() ) ),
			);
			/* 6.0.6: the name in the cart and on orders ( empty = worked out from the label ); its column exists from EC_UPGRADE_DB 134. */
			if ( class_exists( 'wp_easycart_option_names' ) && wp_easycart_option_names::ready() && isset( $set['cart_label'] ) ) {
				$row['option_cart_label'] = trim( wp_easycart_escape_html( (string) $set['cart_label'] ) );
			}
			return array(
				'row'       => $row,
				'type'      => $type,
				'variation' => $variation,
				'list'      => (bool) $types[ $type ]['list'],
			);
		}

		/**
		 * Change the set's own fields and leave its choices as they are: name, label, cart name, required, error text, settings, and
		 * its type within its kind ( a variation set stays one, a set with a list keeps a list ). A move to another kind changes
		 * choices or variations: save() does that.
		 *
		 * @param int   $option_id Option set.
		 * @param array $set       type, name, label, required, error_text, meta, cart_label ( fields() with the changes ).
		 * @param array $args      pro.
		 * @return true|WP_Error
		 */
		public static function update_fields( $option_id, $set, $args = array() ) {
			global $wpdb;
			$existing = self::row( $option_id );
			if ( ! $existing ) {
				return new WP_Error( 'wp_easycart_option_not_found', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$pro = self::pro_from( $args );
			if ( ! $pro && ! self::is_variation_type( $existing->option_type ) ) {
				return self::pro_error();
			}
			$built = self::set_row( $existing, is_array( $set ) ? $set : array(), $pro );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			if ( self::is_variation_type( $existing->option_type ) !== $built['variation'] || self::takes_list( $existing->option_type ) !== $built['list'] ) {
				return new WP_Error( 'wp_easycart_option_type', __( 'The type can change only to another type of the same kind: a variation set stays a variation set, and a set with a list of choices keeps one.', 'wp-easycart' ) );
			}
			$wpdb->update( 'ec_option', $built['row'], array( 'option_id' => (int) $existing->option_id ) );
			self::forget( (int) $existing->option_id );
			do_action( 'wp_easycart_optionset_updated', (int) $existing->option_id );
			return true;
		}

		/**
		 * Make a shared option set ( one any product can use ) with its choices.
		 *
		 * @param array $set     type, name, label, required, error_text, meta, cart_label.
		 * @param array $choices Models ( model() ); for a type that takes no list, at most one ( its price and default value ).
		 * @param array $args    pro.
		 * @return array|WP_Error save()'s answer.
		 */
		public static function create( $set, $choices, $args = array() ) {
			global $wpdb;
			$set   = is_array( $set ) ? $set : array();
			$types = self::types();
			$type  = self::type_key( isset( $set['type'] ) ? $set['type'] : '' );
			if ( ! isset( $types[ $type ] ) ) {
				return new WP_Error( 'wp_easycart_option_type', __( 'Unknown option type.', 'wp-easycart' ) );
			}
			if ( ! self::is_variation_type( $type ) && ! self::pro_from( $args ) ) {
				return self::pro_error();
			}
			$name = isset( $set['name'] ) ? sanitize_text_field( (string) $set['name'] ) : '';
			if ( '' === $name ) {
				return new WP_Error( 'wp_easycart_option_name', __( 'A name is required.', 'wp-easycart' ) );
			}
			if ( self::takes_list( $type ) ) {
				$named = 0;
				foreach ( (array) $choices as $c ) {
					if ( is_array( $c ) && '' !== trim( isset( $c['name'] ) ? (string) $c['name'] : '' ) ) {
						++$named;
					}
				}
				if ( ! $named ) {
					return new WP_Error( 'wp_easycart_option_choices', __( 'Add at least one choice, or switch to an input type.', 'wp-easycart' ) );
				}
			}
			$inserted  = $wpdb->insert(
				'ec_option',
				array(
					'option_name'      => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, self::NAME_LENGTH ) : substr( $name, 0, self::NAME_LENGTH ),
					'option_type'      => $type,
					'option_label'     => '',
					'option_meta'      => maybe_serialize( array() ),
					'owner_product_id' => 0,
				)
			);
			$option_id = $inserted ? (int) $wpdb->insert_id : 0;
			if ( ! $option_id ) {
				return new WP_Error( 'wp_easycart_option_insert', __( 'The option set could not be saved.', 'wp-easycart' ) );
			}
			$set['type'] = $type;
			$saved       = self::save( $option_id, $set, (array) $choices, array_merge( (array) $args, array( 'created' => true ) ) );
			if ( is_wp_error( $saved ) ) {
				$wpdb->delete( 'ec_optionitem', array( 'option_id' => $option_id ) );
				$wpdb->delete( 'ec_option', array( 'option_id' => $option_id ) );
				return $saved;
			}
			foreach ( $saved['kept'] as $optionitem_id ) {
				do_action( 'wp_easycart_optionitem_created', (int) $optionitem_id, $option_id );
			}
			do_action( 'wp_easycart_optionset_created', $option_id );
			return $saved;
		}

		/**
		 * Add one choice ( a type with a list of choices only ). The set's other choices are not written.
		 *
		 * @param int   $option_id Option set.
		 * @param array $choice    Model; position ( 1 = first; default last ).
		 * @param array $args      pro.
		 * @return int|WP_Error The choice's id.
		 */
		public static function add_choice( $option_id, $choice, $args = array() ) {
			global $wpdb;
			$row = self::row( $option_id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_option', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$pro       = self::pro_from( $args );
			$variation = self::is_variation_type( $row->option_type );
			if ( ! $pro && ! $variation ) {
				return self::pro_error();
			}
			if ( ! self::takes_list( $row->option_type ) ) {
				return new WP_Error( 'wp_easycart_option_choices', __( 'This type of option set has no list of choices: the shopper types or picks a value.', 'wp-easycart' ) );
			}
			$choice = is_array( $choice ) ? $choice : array();
			if ( '' === trim( isset( $choice['name'] ) ? (string) $choice['name'] : '' ) ) {
				return new WP_Error( 'wp_easycart_option_choice_name', __( 'A choice needs a name.', 'wp-easycart' ) );
			}
			$count    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitem WHERE option_id = %d', (int) $row->option_id ) );
			$position = isset( $choice['position'] ) ? (int) $choice['position'] : 0;
			$position = ( $position >= 1 && $position <= $count ) ? $position : $count + 1;
			unset( $choice['id'] );
			self::reorder( (int) $row->option_id, 0, $position );
			$cols = self::columns( $choice, (int) $row->option_id, $position, $pro, $variation );
			if ( ! $wpdb->insert( 'ec_optionitem', $cols ) ) {
				return new WP_Error( 'wp_easycart_option_insert', __( 'The choice could not be saved.', 'wp-easycart' ) );
			}
			$optionitem_id = (int) $wpdb->insert_id;
			self::renumber( (int) $row->option_id );
			if ( ! empty( $cols['optionitem_initially_selected'] ) ) {
				self::only_default( (int) $row->option_id, $optionitem_id );
			}
			if ( $variation && class_exists( 'wp_easycart_variants' ) ) {
				wp_easycart_variants::rebuild_for_options( array( (int) $row->option_id ) );
			}
			self::forget( (int) $row->option_id );
			do_action( 'wp_easycart_optionitem_created', $optionitem_id, (int) $row->option_id );
			do_action( 'wp_easycart_optionset_updated', (int) $row->option_id );
			return $optionitem_id;
		}

		/**
		 * Change one choice: its model as stored with the keys given in place. The set's other choices are not written.
		 *
		 * @param int   $option_id     Option set.
		 * @param int   $optionitem_id Choice.
		 * @param array $changes       Model keys to change; position moves it ( 1 = first ).
		 * @param array $args          pro.
		 * @return true|WP_Error
		 */
		public static function update_choice( $option_id, $optionitem_id, $changes, $args = array() ) {
			global $wpdb;
			$row  = self::row( $option_id );
			$item = $row ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_optionitem WHERE optionitem_id = %d AND option_id = %d', (int) $optionitem_id, (int) $row->option_id ) ) : null;
			if ( ! $row || ! $item ) {
				return new WP_Error( 'wp_easycart_option_choice_not_found', __( 'Choice not found.', 'wp-easycart' ) );
			}
			$pro       = self::pro_from( $args );
			$variation = self::is_variation_type( $row->option_type );
			if ( ! $pro && ! $variation ) {
				return self::pro_error();
			}
			$model = array_merge( self::model( $item ), is_array( $changes ) ? $changes : array() );
			if ( '' === trim( (string) $model['name'] ) ) {
				return new WP_Error( 'wp_easycart_option_choice_name', __( 'A choice needs a name.', 'wp-easycart' ) );
			}
			$model['id'] = (int) $item->optionitem_id;
			$order       = (int) $item->optionitem_order;
			if ( isset( $changes['position'] ) && self::takes_list( $row->option_type ) ) {
				$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitem WHERE option_id = %d', (int) $row->option_id ) );
				$order = max( 1, min( $count, (int) $changes['position'] ) );
				self::reorder( (int) $row->option_id, (int) $item->optionitem_id, $order );
			}
			$cols = self::columns( $model, (int) $row->option_id, $order, $pro, $variation );
			$wpdb->update( 'ec_optionitem', $cols, array( 'optionitem_id' => (int) $item->optionitem_id ) );
			self::renumber( (int) $row->option_id );
			if ( ! empty( $cols['optionitem_initially_selected'] ) ) {
				self::only_default( (int) $row->option_id, (int) $item->optionitem_id );
			}
			self::forget( (int) $row->option_id );
			do_action( 'wp_easycart_optionset_updated', (int) $row->option_id );
			return true;
		}

		/**
		 * Remove one choice with its variations and pictures ( never the set's last choice, and never the hidden choice of a type that
		 * takes no list ).
		 *
		 * @param int $option_id     Option set.
		 * @param int $optionitem_id Choice.
		 * @return array|WP_Error stock_deleted ( variations removed ).
		 */
		public static function remove_choice( $option_id, $optionitem_id ) {
			global $wpdb;
			$row  = self::row( $option_id );
			$item = $row ? $wpdb->get_row( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE optionitem_id = %d AND option_id = %d', (int) $optionitem_id, (int) $row->option_id ) ) : null;
			if ( ! $row || ! $item ) {
				return new WP_Error( 'wp_easycart_option_choice_not_found', __( 'Choice not found.', 'wp-easycart' ) );
			}
			if ( ! self::takes_list( $row->option_type ) ) {
				return new WP_Error( 'wp_easycart_option_choices', __( 'This type of option set has no list of choices: the shopper types or picks a value.', 'wp-easycart' ) );
			}
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ec_optionitem WHERE option_id = %d', (int) $row->option_id ) );
			if ( $count <= 1 ) {
				return new WP_Error( 'wp_easycart_option_choices', __( 'An option set keeps at least one choice: delete the set instead.', 'wp-easycart' ) );
			}
			$stock_deleted = self::delete_items( array( (int) $item->optionitem_id ) );
			self::renumber( (int) $row->option_id );
			self::forget( (int) $row->option_id );
			do_action( 'wp_easycart_optionitem_deleted', (int) $item->optionitem_id, (int) $row->option_id );
			do_action( 'wp_easycart_optionset_updated', (int) $row->option_id );
			return array( 'stock_deleted' => $stock_deleted );
		}

		/**
		 * Delete a set through the admin's safe delete ( it can be put back for 30 days from Store Status › Recently deleted ).
		 *
		 * @param int   $option_id Option set.
		 * @param array $args      force ( take it off the products using it, with the variations it made ), replace_with ( a shared
		 *                         Dropdown or Swatches set the products get in its place; variations whose choice names match are kept ).
		 * @return array|WP_Error trash_id, message, products ( how many used it ).
		 */
		public static function delete( $option_id, $args = array() ) {
			$row = self::row( $option_id );
			if ( ! $row ) {
				return new WP_Error( 'wp_easycart_option_not_found', __( 'Option set not found.', 'wp-easycart' ) );
			}
			$args     = wp_parse_args(
				$args,
				array(
					'force'        => false,
					'replace_with' => 0,
				)
			);
			$used     = self::usage( (int) $row->option_id );
			$target   = (int) $args['replace_with'];
			$strategy = $target > 0 ? 'replace' : 'remove';
			if ( 'replace' === $strategy && ! $used ) {
				$strategy = 'remove'; /* no product to give the other set to */
				$target   = 0;
			}
			if ( 'remove' === $strategy && $used && empty( $args['force'] ) ) {
				return new WP_Error(
					'wp_easycart_option_in_use',
					/* translators: %d: number of products. */
					sprintf( _n( '%d product uses this option set.', '%d products use this option set.', $used, 'wp-easycart' ), $used ),
					array( 'products' => $used )
				);
			}
			if ( ! class_exists( 'wp_easycart_catalog_writer' ) ) {
				return new WP_Error( 'wp_easycart_delete_unavailable', __( 'Deleting is not available.', 'wp-easycart' ) );
			}
			$result = wp_easycart_catalog_writer::safe_delete(
				'option',
				(int) $row->option_id,
				array(
					'strategy'  => $strategy,
					'target_id' => $target,
					'redirect'  => false,
				)
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			self::forget( (int) $row->option_id );
			$result['products'] = $used;
			return $result;
		}

		// ---- Helpers ----.

		/**
		 * Remove choices with their variations and pictures.
		 *
		 * @param int[] $ids Choices.
		 * @return int Variations removed.
		 */
		private static function delete_items( $ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
			if ( ! $ids ) {
				return 0;
			}
			$deleted = self::delete_variations( $ids );
			$in      = implode( ',', $ids );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is an implode of (int) ids.
			$wpdb->query( "DELETE FROM ec_optionitemimage WHERE optionitem_id IN ( $in )" );
			$wpdb->query( "DELETE FROM ec_optionitem WHERE optionitem_id IN ( $in )" );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $deleted;
		}

		/**
		 * Remove the variations made with these choices.
		 *
		 * @param int[] $ids Choices.
		 * @return int Variations removed.
		 */
		private static function delete_variations( $ids ) {
			global $wpdb;
			$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
			if ( ! $ids ) {
				return 0;
			}
			$in    = implode( ',', $ids );
			$where = "optionitem_id_1 IN ( $in ) OR optionitem_id_2 IN ( $in ) OR optionitem_id_3 IN ( $in ) OR optionitem_id_4 IN ( $in ) OR optionitem_id_5 IN ( $in )";
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built from $in, an implode of (int) ids.
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ec_optionitemquantity WHERE $where" );
			if ( $count ) {
				$wpdb->query( "DELETE FROM ec_optionitemquantity WHERE $where" );
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $count;
		}

		/**
		 * Make room at a place: the choices from $position on move down one ( $except, the choice being moved, left out ).
		 *
		 * @param int $option_id Option set.
		 * @param int $except    Choice being moved ( 0 for a new one ).
		 * @param int $position  Its new place.
		 */
		private static function reorder( $option_id, $except, $position ) {
			global $wpdb;
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT optionitem_id FROM ec_optionitem WHERE option_id = %d AND optionitem_id != %d ORDER BY optionitem_order, optionitem_id', (int) $option_id, (int) $except ) ) );
			$n   = 1;
			foreach ( $ids as $id ) {
				if ( $n === (int) $position ) {
					++$n; /* the place kept for the choice */
				}
				$wpdb->update( 'ec_optionitem', array( 'optionitem_order' => $n ), array( 'optionitem_id' => $id ) );
				++$n;
			}
			if ( $except ) {
				$wpdb->update( 'ec_optionitem', array( 'optionitem_order' => (int) $position ), array( 'optionitem_id' => (int) $except ) );
			}
		}

		/**
		 * Number the choices 1, 2, 3 … in their order.
		 *
		 * @param int $option_id Option set.
		 */
		private static function renumber( $option_id ) {
			global $wpdb;
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT optionitem_id, optionitem_order FROM ec_optionitem WHERE option_id = %d ORDER BY optionitem_order, optionitem_id', (int) $option_id ) );
			$n    = 1;
			foreach ( $rows as $r ) {
				if ( (int) $r->optionitem_order !== $n ) {
					$wpdb->update( 'ec_optionitem', array( 'optionitem_order' => $n ), array( 'optionitem_id' => (int) $r->optionitem_id ) );
				}
				++$n;
			}
		}

		/**
		 * One choice is chosen when the page opens: the others are not.
		 *
		 * @param int $option_id     Option set.
		 * @param int $optionitem_id The default.
		 */
		private static function only_default( $option_id, $optionitem_id ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE ec_optionitem SET optionitem_initially_selected = 0 WHERE option_id = %d AND optionitem_id != %d', (int) $option_id, (int) $optionitem_id ) );
		}

		/**
		 * Forget what the store keeps of the set ( its cache, the cart and order names ).
		 *
		 * @param int $option_id Option set.
		 */
		private static function forget( $option_id ) {
			wp_cache_delete( 'wpeasycart-option-' . (int) $option_id, 'wpeasycart-options' );
			if ( class_exists( 'wp_easycart_option_names' ) && method_exists( 'wp_easycart_option_names', 'forget' ) ) {
				wp_easycart_option_names::forget();
			}
		}
	}

endif;
