<?php
/**
 * The name an option prints with the shopper's choice in the cart, emails and orders ( "Size: Small" ).
 *
 * An option set's label ( ec_option.option_label ) is what the product page shows: the heading above swatches and a dropdown's first
 * entry, so stores write it as a prompt ( "Select Shirt Size" ). Everywhere the choice is repeated, the cart, checkout, emails and the
 * order, it needs a name. Shopify, WooCommerce, BigCommerce, Magento and Squarespace all print one short name there ( "Size" ).
 *
 * The set can carry that name ( ec_option.option_cart_label, "Name in the cart and on orders", EC_UPGRADE_DB 134, step
 * wpeasycart_sql_6_0_6_option_cart_label ). Left empty, the name is worked out from the label: a leading prompt ( Select, Choose,
 * Please select, Wählen Sie, Selecciona … with a following your / a / the ) and a trailing colon or "…" come off, so stores set up
 * before 6.0.6 get clean names without opening a set; a label that is already a name is used as written. Labels written with the
 * store's language tags ( [EN]Select Size[/EN][ES]Seleccione la talla[/ES] ) keep them: each language's part loses its own prompt.
 *
 * The cart line and the order carry the name in the fields that held the label ( a variation's optionitem1_label … optionitem5_label,
 * an add-on's option_label, ec_orderdetail.optionitem_label_1 … 5, ec_order_option.option_label ), so every page, email, PDF, gateway
 * line, Zapier record and store copy of a template that prints them shows it. Orders placed before 6.0.6 keep the label they recorded;
 * recorded() takes the prompt off when they print ( the step keeps the last order line of that time in wp_easycart_option_names_cutover ).
 *
 * @package wp-easycart
 * @since 6.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'wp_easycart_option_names' ) ) :

	/**
	 * Option names for the cart and orders.
	 */
	class wp_easycart_option_names {

		/** The database version that holds ec_option.option_cart_label. */
		const DB = 134;

		/** The last order line ids recorded before names ( orderdetail, order_option ), written by the step. */
		const CUTOVER = 'wp_easycart_option_names_cutover';

		/**
		 * Option rows read this request, by id.
		 *
		 * @var array
		 */
		private static $rows = array();

		/**
		 * Whether the column exists ( the store's database is at 134 or later ).
		 *
		 * @return bool
		 */
		public static function ready() {
			return (int) get_option( 'ec_option_db_new_version' ) >= self::DB;
		}

		/**
		 * The name, with the store's language tags kept ( what an order records for an add-on ).
		 *
		 * @param object|array|int $option An ec_option row ( option_id, option_label, option_cart_label ), or its id.
		 * @return string
		 */
		public static function raw( $option ) {
			$row = self::row( $option );
			if ( ! $row ) {
				return '';
			}
			$label = isset( $row->option_label ) ? (string) $row->option_label : '';
			$set   = isset( $row->option_cart_label ) ? trim( (string) $row->option_cart_label ) : '';
			$name  = ( '' !== $set ) ? $set : self::from_label( $label );

			/**
			 * The name an option prints with the choice in the cart, emails and orders.
			 *
			 * @since 6.0.6
			 *
			 * @param string $name  The set's own name, else the one worked out from the label ( language tags kept ).
			 * @param object $row   The ec_option row.
			 * @param string $label The label on the product page.
			 */
			return (string) apply_filters( 'wp_easycart_option_cart_name', $name, $row, $label );
		}

		/**
		 * The name in the shopper's language, escaped as wp_easycart_language()->convert_text() returns it.
		 *
		 * @param object|array|int $option An ec_option row or its id.
		 * @return string
		 */
		public static function name( $option ) {
			$raw = self::raw( $option );
			return ( function_exists( 'wp_easycart_language' ) ) ? wp_easycart_language()->convert_text( $raw ) : $raw;
		}

		/**
		 * The name worked out from a label: each language's part loses a leading prompt and a trailing colon or "…".
		 *
		 * @param string $label The label ( language tags allowed ).
		 * @return string
		 */
		public static function from_label( $label ) {
			$label = (string) $label;
			if ( '' === trim( $label ) ) {
				return $label;
			}
			if ( preg_match( '/\[[a-zA-Z]{2}\]/', $label ) ) {
				$tagged = preg_replace_callback(
					'/(\[([a-zA-Z]{2})\])(.*?)(\[\/\2\])/su',
					function ( $m ) {
						return $m[1] . self::strip( $m[3] ) . $m[4];
					},
					$label
				);
				if ( is_string( $tagged ) ) {
					return $tagged;
				}
			}
			return self::strip( $label );
		}

		/**
		 * A label an order recorded, ready to print: orders placed before 6.0.6 recorded the product page label, so the prompt comes off.
		 *
		 * @param string $label The recorded label.
		 * @param int    $id    The order line's id ( ec_orderdetail.orderdetail_id or ec_order_option.order_option_id ).
		 * @param string $kind  orderdetail | order_option.
		 * @return string
		 */
		public static function recorded( $label, $id = 0, $kind = 'orderdetail' ) {
			$label = (string) $label;
			if ( '' === $label ) {
				return $label;
			}
			$cut = get_option( self::CUTOVER );
			if ( is_array( $cut ) && isset( $cut[ $kind ] ) && (int) $id > (int) $cut[ $kind ] ) {
				return $label;
			}
			return self::from_label( $label );
		}

		/**
		 * The recorded name of a variation choice on an order line, ready to print ( plain text ).
		 *
		 * @param object $line An order line ( optionitem_label_1 … 5 or optionitem1_label … 5, orderdetail_id ).
		 * @param int    $n    1 to 5.
		 * @return string
		 */
		public static function order_label( $line, $n ) {
			if ( ! is_object( $line ) ) {
				return '';
			}
			$label = '';
			if ( isset( $line->{'optionitem_label_' . $n} ) ) {
				$label = (string) $line->{'optionitem_label_' . $n};
			} elseif ( isset( $line->{'optionitem' . $n . '_label'} ) ) {
				$label = (string) $line->{'optionitem' . $n . '_label'};
			}
			$label = self::recorded( $label, isset( $line->orderdetail_id ) ? (int) $line->orderdetail_id : 0 );
			if ( function_exists( 'wp_easycart_language' ) ) {
				$label = wp_easycart_language()->convert_text( $label );
			}
			return trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * The prompts that start a label, as regular expressions ( no delimiters, case-insensitive, UTF-8 ). Hungarian, Latvian and
		 * Russian are left out: the noun after their prompt is in another case, so taking the prompt off would not leave a name.
		 *
		 * @return string[]
		 */
		public static function prompts() {
			$prompts = array(
				/* English */
				'(?:please\s+)?(?:select|choose)(?:\s+(?:your|a|an|the|one))?',
				'(?:please\s+)?pick\s+(?:your|a|an|the|one)',
				/* Spanish */
				'(?:por\s+favor,?\s+)?(?:selecciona|seleccione|seleccionar|elige|elija|elegir|escoge|escoja)(?:\s+(?:tu|su|un|una|el|la|los|las))?',
				/* French */
				'(?:veuillez\s+)?(?:choisissez|choisir|choisis|s[ée]lectionnez|s[ée]lectionner)(?:\s+(?:votre|vos|ton|ta|tes|un|une|le|la|les))?(?:\s+l[\'’])?',
				/* German */
				'(?:bitte\s+)?(?:w[äa]hlen\s+sie|w[äa]hle|ausw[äa]hlen)(?:\s+(?:ihre|ihren|ihr|deine|deinen|dein|eine|einen|ein|die|den|das|der))?',
				/* Dutch */
				'(?:kies|selecteer)(?:\s+(?:je|jouw|uw|een|de|het))?',
				/* Danish */
				'vælg(?:\s+(?:din|dit|dine|en|et))?',
				/* Greek */
				'(?:επιλέξτε|επίλεξε|διαλέξτε|διάλεξε)(?:\s+(?:το|τη|την|τον|τα|ένα|μία|μια))?',
			);

			/**
			 * The prompts taken off the start of a label to make an option's name.
			 *
			 * @since 6.0.6
			 *
			 * @param string[] $prompts Regular expressions without delimiters ( case-insensitive, UTF-8 ); the space after them is added.
			 */
			return (array) apply_filters( 'wp_easycart_option_name_prompts', $prompts );
		}

		/**
		 * One language's label without its prompt.
		 *
		 * @param string $text A label in one language.
		 * @return string
		 */
		public static function strip( $text ) {
			$text = (string) $text;
			$was  = trim( $text );
			if ( '' === $was ) {
				return $text;
			}
			$name = $was;
			$list = array_filter( array_map( 'strval', self::prompts() ) );
			if ( $list ) {
				$cut = preg_replace( '/^(?:' . implode( '|', $list ) . ')(?:\s+|(?<=[\'’]))/iu', '', $name, 1 );
				if ( is_string( $cut ) ) {
					$name = $cut;
				}
			}
			$cjk = preg_replace( '/^(?:請|请)?(?:選擇|选择)\s*/u', '', $name, 1 );
			if ( is_string( $cjk ) ) {
				$name = $cjk;
			}
			$end = preg_replace( '/\s*(?::|：|…|\.\.\.)+\s*$/u', '', $name );
			if ( is_string( $end ) ) {
				$name = $end;
			}
			$name = trim( $name );
			if ( '' === $name || ! preg_match( '/\p{L}/u', $name ) || preg_match( '/^(?:one|an?|the|your|options?)$/iu', $name ) ) {
				return $was;
			}
			if ( $name !== $was && function_exists( 'mb_substr' ) ) {
				$name = mb_strtoupper( mb_substr( $name, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $name, 1, null, 'UTF-8' );
			}
			return $name;
		}

		/**
		 * The option row: as given when it carries the name ( or the column does not exist yet ), else read whole by id.
		 *
		 * @param object|array|int $option An ec_option row or its id.
		 * @return object|null
		 */
		private static function row( $option ) {
			if ( is_array( $option ) ) {
				$option = (object) $option;
			}
			if ( is_numeric( $option ) ) {
				$option = (object) array( 'option_id' => (int) $option );
			}
			if ( ! is_object( $option ) ) {
				return null;
			}
			$id = isset( $option->option_id ) ? (int) $option->option_id : 0;
			if ( property_exists( $option, 'option_cart_label' ) && property_exists( $option, 'option_label' ) ) {
				return $option;
			}
			if ( $id <= 0 ) {
				return $option;
			}
			if ( ! array_key_exists( $id, self::$rows ) ) {
				$full = null;
				if ( isset( $GLOBALS['ec_options'] ) && is_object( $GLOBALS['ec_options'] ) && method_exists( $GLOBALS['ec_options'], 'get_option' ) ) {
					$full = $GLOBALS['ec_options']->get_option( $id );
				} else {
					global $wpdb;
					$full = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ec_option WHERE option_id = %d', $id ) );
				}
				self::$rows[ $id ] = is_object( $full ) ? $full : null;
			}
			$full = self::$rows[ $id ];
			if ( ! $full ) {
				return $option;
			}
			$merged = clone $full;
			if ( isset( $option->option_label ) && ! isset( $full->option_label ) ) {
				$merged->option_label = $option->option_label;
			}
			return $merged;
		}

		/**
		 * Forget the rows read this request ( after the editor saves a set ).
		 */
		public static function forget() {
			self::$rows = array();
		}
	}

endif;
